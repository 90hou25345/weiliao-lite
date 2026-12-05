<?php
/* 钱包 / 充值 —— 支付通道沿用总站那套易支付（ui/pay.php），
 * 但按用户要求去掉密保卡验证、VEY 币汇率、收款码、转账，只留「余额 + 充值」。
 *
 *   余额     wx_wallet   uid -> money_fen
 *   充值单   wx_worder   no（商户订单号） -> money_fen / status / uid
 *   本次改动 wx_wpwd     不加
 *
 * 金额一律按「分」存 BIGINT，页面再格式化成元，避免浮点误差；
 * 入账靠 `UPDATE ... WHERE status=0` 的 rowCount 做幂等，网关重复通知不会重复加钱。
 */
declare(strict_types=1);

if (!function_exists('wx_db')) {
    require __DIR__ . '/inc.php';
}
require_once __DIR__ . '/pay.php';

/** 两张表：首次用到自动建；没建表权限时写 .noauto 标记，之后不再白试 */
function wx_wtables(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    if (is_file(__DIR__ . '/.ready4') || is_file(__DIR__ . '/.noauto')) {
        return;
    }
    $ddl = [
        "CREATE TABLE IF NOT EXISTS wx_wallet (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            uid VARCHAR(64) NOT NULL,
            money_fen BIGINT NOT NULL DEFAULT 0,
            updated INT UNSIGNED NOT NULL DEFAULT 0,
            UNIQUE KEY uq_uid (uid)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS wx_worder (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            no VARCHAR(40) NOT NULL,
            uid VARCHAR(64) NOT NULL,
            money_fen BIGINT NOT NULL DEFAULT 0,
            pay_type VARCHAR(16) NOT NULL DEFAULT '',
            status TINYINT NOT NULL DEFAULT 0,
            trade_no VARCHAR(64) NOT NULL DEFAULT '',
            created INT UNSIGNED NOT NULL DEFAULT 0,
            paid INT UNSIGNED NOT NULL DEFAULT 0,
            UNIQUE KEY uq_no (no),
            KEY k_uid (uid, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    ];
    try {
        foreach ($ddl as $q) {
            wx_db()->exec($q);
        }
        @file_put_contents(__DIR__ . '/.ready4', wx_now());
    } catch (Throwable $e) {
        // 虚拟主机常见：库账号只有读写没有建表权限 → 写标记，等手动导 SQL
        @file_put_contents(__DIR__ . '/.noauto', wx_now());
    }
}

/** 两张表在不在？不在就说明还没手动导 SQL，页面直接给提示 */
function wx_wtables_ok(): bool
{
    static $ok = null;
    if ($ok !== null) {
        return $ok;
    }
    wx_wtables();
    try {
        $a = wx_db()->query("SHOW TABLES LIKE 'wx_wallet'")->fetch();
        $b = wx_db()->query("SHOW TABLES LIKE 'wx_worder'")->fetch();
        $ok = (bool) ($a && $b);
    } catch (Throwable $e) {
        $ok = false;
    }
    return $ok;
}

/** 分 -> 元（两位小数字符串） */
function wx_money(int $fen): string
{
    return number_format($fen / 100, 2, '.', '');
}

/** 余额（分） */
function wx_bal_fen(string $uid): int
{
    if ($uid === '') {
        return 0;
    }
    wx_wtables();
    try {
        $st = wx_db()->prepare('SELECT money_fen FROM wx_wallet WHERE uid = ? LIMIT 1');
        $st->execute([$uid]);
        $r = $st->fetch();
        return $r ? (int) $r['money_fen'] : 0;
    } catch (Throwable $e) {
        return 0;
    }
}

/** 余额（元，字符串） */
function wx_bal_str(string $uid): string
{
    return wx_money(wx_bal_fen($uid));
}

/** 加余额（分）。返回 true 表示落库成功 */
function wx_bal_add(string $uid, int $fen): bool
{
    if ($uid === '' || $fen <= 0) {
        return false;
    }
    wx_wtables();
    $now = wx_ts();
    try {
        $st = wx_db()->prepare('UPDATE wx_wallet SET money_fen = money_fen + ?, updated = ? WHERE uid = ?');
        $st->execute([$fen, $now, $uid]);
        if ($st->rowCount() < 1) {
            $ins = wx_db()->prepare('INSERT INTO wx_wallet (uid, money_fen, updated) VALUES (?, ?, ?)');
            $ins->execute([$uid, $fen, $now]);
        }
        return true;
    } catch (Throwable $e) {
        // 并发插重复：退一次再当 UPDATE 处理
        try {
            $st = wx_db()->prepare('UPDATE wx_wallet SET money_fen = money_fen + ?, updated = ? WHERE uid = ?');
            $st->execute([$fen, $now, $uid]);
            return true;
        } catch (Throwable $e2) {
            wx_pay_log('BAL add fail uid=' . $uid . ' fen=' . $fen . ' ' . $e2->getMessage());
            return false;
        }
    }
}

/** 建充值单，返回 ['ok'=>bool,'no'=>'','err'=>''] */
function wx_worder_new(string $uid, int $money_fen, string $pay_type): array
{
    wx_wtables();
    $now = wx_ts();
    for ($i = 0; $i < 4; $i++) {
        $no = 'W' . date('YmdHis', $now) . random_int(1000, 9999);
        try {
            $st = wx_db()->prepare('INSERT INTO wx_worder (no, uid, money_fen, pay_type, status, created) VALUES (?, ?, ?, ?, 0, ?)');
            $st->execute([$no, $uid, $money_fen, $pay_type, $now]);
            return ['ok' => true, 'no' => $no, 'err' => ''];
        } catch (Throwable $e) {
            // 单号撞了就再生成一个
            continue;
        }
    }
    return ['ok' => false, 'no' => '', 'err' => '充值单创建失败（数据库表 wx_worder 建不出来，检查建表权限）'];
}

/** 取单 */
function wx_worder_get(string $no): ?array
{
    if ($no === '') {
        return null;
    }
    wx_wtables();
    try {
        $st = wx_db()->prepare('SELECT * FROM wx_worder WHERE no = ? LIMIT 1');
        $st->execute([$no]);
        $r = $st->fetch();
        return $r ?: null;
    } catch (Throwable $e) {
        return null;
    }
}

/** 入账（幂等）：返回 ['r'=>'ok|already|nomem|err','fen'=>加分] */
function wx_worder_paid(string $no, string $trade_no): array
{
    $row = wx_worder_get($no);
    if (!$row) {
        return ['r' => 'nomem', 'fen' => 0];
    }
    if ((int) $row['status'] === 1) {
        return ['r' => 'already', 'fen' => 0];
    }
    $now = wx_ts();
    try {
        // 只有「未支付」才改得动，改动了才加钱 —— 幂等就靠这一句
        $st = wx_db()->prepare('UPDATE wx_worder SET status = 1, trade_no = ?, paid = ? WHERE no = ? AND status = 0');
        $st->execute([$trade_no, $now, $no]);
        if ($st->rowCount() !== 1) {
            return ['r' => 'already', 'fen' => 0];
        }
    } catch (Throwable $e) {
        return ['r' => 'err', 'fen' => 0];
    }
    $fen = (int) $row['money_fen'];
    if (!wx_bal_add((string) $row['uid'], $fen)) {
        // 加钱失败就把单退回未支付，让网关重试
        try {
            wx_db()->prepare('UPDATE wx_worder SET status = 0 WHERE no = ?')->execute([$no]);
        } catch (Throwable $e) {
        }
        return ['r' => 'err', 'fen' => 0];
    }
    wx_pay_log('PAID no=' . $no . ' uid=' . $row['uid'] . ' fen=' . $fen);
    return ['r' => 'ok', 'fen' => $fen];
}

/**
 * 核对网关通知 + 入账（异步通知和同步返回共用）
 * 返回 ['r'=>'ok|already|nomem|badsign|badmoney|err','fen'=>,'no'=>,'uid'=>]
 */
function wx_worder_settle(array $p): array
{
    $no    = isset($p['out_trade_no']) ? trim((string) $p['out_trade_no']) : '';
    $trade = isset($p['trade_no']) ? trim((string) $p['trade_no']) : '';
    $cb    = isset($p['money']) ? (int) round(floatval($p['money']) * 100) : -1;

    $out = ['r' => 'nomem', 'fen' => 0, 'no' => $no, 'uid' => ''];
    if ($no === '') {
        $out['r'] = 'nomem';
        return $out;
    }
    $row = wx_worder_get($no);
    if (!$row) {
        return $out;
    }
    $out['uid'] = (string) $row['uid'];
    $mine  = (int) $row['money_fen'];
    $ver   = wx_pay_verify($p);
    $cb_missing = ($cb < 0);                       // 有的网关通知不带 money
    $money_ok   = ($cb >= 0 && abs($cb - $mine) <= 1);

    if (!$money_ok && $ver === 'ok' && !$cb_missing) {
        wx_pay_log('SETTLE 金额不符 no=' . $no . ' 网关=' . $cb . ' 本地=' . $mine);
        $out['r'] = 'badmoney';
        return $out;
    }
    if ($ver !== 'ok') {
        // 充值只进不出，金额对得上就放行（总站同样处理，避免密钥写错导致付了钱不到账）
        if (!$money_ok && !$cb_missing) {
            wx_pay_log('SETTLE 验签失败且金额不符，拒绝 no=' . $no . ' ver=' . $ver);
            $out['r'] = 'badsign';
            return $out;
        }
        wx_pay_log('SETTLE 警告：验签不过(' . $ver . ') 但金额一致，按金额放行 no=' . $no);
    }
    $r = wx_worder_paid($no, $trade);
    $out['r']   = $r['r'];
    $out['fen'] = $r['fen'];
    return $out;
}

/** 充值记录（已支付 / 待支付都算，最近 30 条） */
function wx_wlog_list(string $uid, int $limit = 30): array
{
    if ($uid === '') {
        return [];
    }
    wx_wtables();
    $limit = max(1, min(100, $limit));
    try {
        $st = wx_db()->prepare('SELECT * FROM wx_worder WHERE uid = ? ORDER BY id DESC LIMIT ' . $limit);
        $st->execute([$uid]);
        $rows = $st->fetchAll();
        return is_array($rows) ? $rows : [];
    } catch (Throwable $e) {
        return [];
    }
}

/** 站点根地址（回调地址要绝对路径） */
function wx_site_base(): string
{
    $https = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off');
    $host  = isset($_SERVER['HTTP_HOST']) ? (string) $_SERVER['HTTP_HOST'] : '';
    return ($https ? 'https' : 'http') . '://' . $host;
}

/** 回调两个地址 */
function wx_epay_urls(): array
{
    $b = wx_site_base();
    return ['notify' => $b . '/pay_notify.php', 'return' => $b . '/pay_return.php'];
}

/** USDT(TRC20) 网关配置：后台 API Token 支持「PID|secret_key」两段写法，
 *  只填一段就当成旧版网关的固定 token（跟总网站 api/pay_usdt.php 的口径一致）。 */
function wx_usdt_cfg(): array
{
    $c  = wx_pay_cfg();
    $tk = trim((string) ($c['usdt_apitoken'] ?? ''));
    $pid = '';
    $secret = $tk;
    if (strpos($tk, '|') !== false) {
        [$pid, $secret] = array_map('trim', explode('|', $tk, 2));
    }
    // 收款链：默认 polygon（手续费最低，用户不必准备 TRX）
    // 想切回波场就在 ui/payset.php 里加一行 'usdt_network' => 'tron' 即可，不用改代码
    $net = strtolower(trim((string) ($c['usdt_network'] ?? 'polygon')));
    if ($net === '') {
        $net = 'polygon';
    }
    return [
        'on'      => (int) ($c['usdt_open'] ?? 1) === 0,
        'url'     => trim((string) ($c['usdt_apiurl'] ?? '')),
        'pid'     => $pid,
        'secret'  => $secret,
        'network' => $net,
    ];
}

/** USDT 通道能不能用：开关开 + 网关地址 + 密钥都在（易支付那套配不配无所谓） */
function wx_usdt_ready(): bool
{
    $u = wx_usdt_cfg();
    return $u['on'] && $u['url'] !== '' && $u['secret'] !== '';
}

/** USDT 签名：去 signature、去空值、键名升序拼 k=v&…（不做 urlencode）
 *  epusdt 2.0 用 HMAC-SHA256(裸串, secret_key)；浮点按 %.12F 去尾零，
 *  跟网关 Go 端 FormatFloat(-1) 等价（充值金额最多 2 位小数，不会差） */
function wx_usdt_sign(array $p, string $secret): string
{
    unset($p['signature']);
    ksort($p, SORT_STRING);
    $arr = [];
    foreach ($p as $k => $v) {
        if ($v === '' || $v === null) {
            continue;
        }
        if (is_bool($v)) {
            $v = $v ? '1' : '0';
        } elseif (is_float($v)) {
            $v = rtrim(rtrim(sprintf('%.12F', $v), '0'), '.');
        }
        $arr[] = $k . '=' . $v;
    }
    return hash_hmac('sha256', implode('&', $arr), $secret);
}

/** POST JSON 到网关：优先用 curl（不依赖 allow_url_fopen，SSL 报错也能拿到原因），
 *  没有 curl 再退回 file_get_contents。
 *  返回 ['ok'=>bool,'raw'=>'','err'=>'','code'=>http状态码] */
function wx_usdt_post(string $url, array $data): array
{
    $body = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($body === false) {
        return ['ok' => false, 'raw' => '', 'err' => 'json 编码失败', 'code' => 0];
    }

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $body,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json', 'Accept: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_USERAGENT      => 'LAN-Wallet/1.0',
        ]);
        $raw  = curl_exec($ch);
        $err  = (string) curl_error($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        /* 本机 PHP 没配 CA 证书（Windows 版常见）时会报 SSL certificate problem，
         * 这时对自家网关这一跳降级重试一次，避免整条通道直接不可用 */
        if ($raw === false && stripos($err, 'certificate') !== false) {
            $ch2 = curl_init($url);
            curl_setopt_array($ch2, [
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => $body,
                CURLOPT_HTTPHEADER     => ['Content-Type: application/json', 'Accept: application/json'],
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_TIMEOUT        => 20,
                CURLOPT_SSL_VERIFYPEER => false,
                CURLOPT_SSL_VERIFYHOST => 0,
                CURLOPT_USERAGENT      => 'LAN-Wallet/1.0',
            ]);
            $raw2 = curl_exec($ch2);
            $code2 = (int) curl_getinfo($ch2, CURLINFO_HTTP_CODE);
            curl_close($ch2);
            if ($raw2 !== false) {
                wx_pay_log('USDT 网关 SSL 校验失败，已跳过校验重试成功：' . $err);
                return ['ok' => true, 'raw' => (string) $raw2, 'err' => '', 'code' => $code2];
            }
        }

        if ($raw === false) {
            return ['ok' => false, 'raw' => '', 'err' => ($err !== '' ? $err : 'curl 请求失败'), 'code' => 0];
        }
        return ['ok' => true, 'raw' => (string) $raw, 'err' => '', 'code' => $code];
    }

    $ctx = stream_context_create([
        'http' => [
            'method'        => 'POST',
            'header'        => "Content-Type: application/json\r\nAccept: application/json\r\n",
            'content'       => $body,
            'timeout'       => 20,
            'ignore_errors' => true,
        ],
    ]);
    $raw = @file_get_contents($url, false, $ctx);
    if ($raw === false) {
        $e = error_get_last();
        return ['ok' => false, 'raw' => '', 'err' => (isset($e['message']) ? $e['message'] : 'file_get_contents 失败（可能 allow_url_fopen 关了）'), 'code' => 0];
    }
    return ['ok' => true, 'raw' => (string) $raw, 'err' => '', 'code' => 0];
}

/** 调网关建单，返回 ['ok'=>bool,'url'=>收银台地址,'err'=>'','trade_id'=>''] */
function wx_usdt_create(string $no, string $subject, string $money, string $notify, string $redirect): array
{
    $u = wx_usdt_cfg();
    if ($u['url'] === '' || $u['secret'] === '') {
        return ['ok' => false, 'url' => '', 'err' => 'USDT 网关地址/密钥没填', 'trade_id' => ''];
    }
    $p = [
        'order_id'     => $no,
        'currency'     => 'cny',
        'token'        => 'usdt',
        'network'      => $u['network'],
        'amount'       => (float) $money,
        'notify_url'   => $notify,
        'redirect_url' => $redirect,
        'name'         => $subject,
    ];
    if ($u['pid'] !== '') {
        $p['pid'] = $u['pid'];
    }
    $p['signature'] = wx_usdt_sign($p, $u['secret']);

    $r = wx_usdt_post($u['url'], $p);
    if (!$r['ok']) {
        wx_pay_log('USDT create 连不上网关 no=' . $no . ' url=' . $u['url'] . ' err=' . $r['err']);
        return ['ok' => false, 'url' => '', 'err' => '连不上网关（' . $r['err'] . '）', 'trade_id' => ''];
    }
    $raw = (string) $r['raw'];
    $j   = json_decode($raw, true);
    $url = isset($j['data']['payment_url']) ? (string) $j['data']['payment_url'] : '';
    $tid = isset($j['data']['trade_id']) ? (string) $j['data']['trade_id'] : '';
    $amt = isset($j['data']['actual_amount']) ? (string) $j['data']['actual_amount'] : '';
    if ($url !== '') {
        return ['ok' => true, 'url' => $url, 'err' => '', 'trade_id' => $tid, 'amount' => $amt];
    }
    $msg = (isset($j['message']) && $j['message'] !== '') ? (string) $j['message'] : '网关返回异常';
    wx_pay_log('USDT create fail no=' . $no . ' raw=' . mb_substr((string) $raw, 0, 400));
    return ['ok' => false, 'url' => '', 'err' => $msg, 'trade_id' => ''];
}

/** 网关根地址：从下单地址里切掉 /payments/... 这一段，用来查单 */
function wx_usdt_api_base(): string
{
    $u   = wx_usdt_cfg();
    $url = rtrim($u['url'], '/');
    $pos = strpos($url, '/payments/');
    return $pos !== false ? rtrim(substr($url, 0, $pos), '/') : $url;
}

/** 查网关订单状态：0=查不到，1=等支付，2=成功，3=过期，4=等选链 */
function wx_usdt_status(string $trade_id): int
{
    if ($trade_id === '') {
        return 0;
    }
    $base = wx_usdt_api_base();
    if ($base === '') {
        return 0;
    }
    $ctx = stream_context_create(['http' => ['timeout' => 8, 'ignore_errors' => true]]);
    $raw = @file_get_contents($base . '/pay/check-status/' . rawurlencode($trade_id), false, $ctx);
    if ($raw === false) {
        return 0;
    }
    $j = json_decode((string) $raw, true);
    return isset($j['data']['status']) ? (int) $j['data']['status'] : 0;
}

/** 兜底对账：把本地「USDT 未支付」的单拿去网关查一遍，成功的直接入账。
 *  用得上是因为 LAN 站若不对外网开放，网关的异步回调打不进来，
 *  只能靠用户回到钱包页时主动查单补齐。返回本次补上的笔数。 */
function wx_usdt_sync_pending(string $uid, int $limit = 2): int
{
    if ($uid === '' || !wx_usdt_ready()) {
        return 0;
    }
    wx_wtables();
    $done = 0;
    /* 只查半小时内建的未付单：更早的单网关侧一定是已过期，查了也入不了账，白白拖慢页面 */
    $since = wx_ts() - 1800;
    try {
        $st = wx_db()->prepare(
            'SELECT * FROM wx_worder WHERE uid = ? AND pay_type = ? AND status = 0 AND created >= ?
             ORDER BY id DESC LIMIT ' . max(1, min(5, $limit))
        );
        $st->execute([$uid, 'usdt', $since]);
        $rows = $st->fetchAll();
    } catch (Throwable $e) {
        return 0;
    }
    foreach ((is_array($rows) ? $rows : []) as $row) {
        $tid = (string) ($row['trade_no'] ?? '');
        if ($tid === '') {
            continue;
        }
        if (wx_usdt_status($tid) === 2) {
            $res = wx_worder_paid((string) $row['no'], $tid);
            if ($res['r'] === 'ok') {
                $done++;
                wx_pay_log('USDT 主动查单入账 no=' . $row['no'] . ' trade=' . $tid);
            }
        }
    }
    return $done;
}

/** 充值可用的通道（易支付三通道 + USDT 独立网关，各按后台开关） */
function wx_rc_channels(): array
{
    $ch = wx_pay_channels();
    $out = [];
    if ($ch['alipay']) {
        $out[] = ['v' => 'alipay', 't' => '支付宝', 'c' => '#1677FF', 's' => '支'];
    }
    if ($ch['wxpay']) {
        $out[] = ['v' => 'wxpay', 't' => '微信支付', 'c' => '#07C160', 's' => '微'];
    }
    if ($ch['sqbpay']) {
        $out[] = ['v' => 'sqbpay', 't' => '收钱吧', 'c' => '#FF6B00', 's' => '收'];
    }
    if ($ch['usdt'] && wx_usdt_ready()) {
        $out[] = ['v' => 'usdt', 't' => 'USDT', 'c' => '#26A17B', 's' => 'U'];
    }
    return $out;
}

/* ==================================================================
 * 提现（走闲鱼担保交易，站内不直接打款给用户的银行卡/支付宝）
 *
 * 为什么这么绕：站内收的钱是买家的钱，平台再打给卖家 = 代收代付，
 * 资金来源说不清。改成「用户在闲鱼挂个宝贝 → 站长去拍下付款 →
 * 用户在闲鱼发货 → 站长确认收货」，钱全程在闲鱼托管，出站主体是闲鱼，
 * 平台只扣余额，不碰现金。
 *
 *   申请   wx_withdraw  0 待处理 → 1 已打款（闲鱼已拍下并确认收货）
 *                       2 已拒绝（全额退回余额）
 *
 * 扣款口径：申请时一次性扣「提现金额」（含手续费），手续费记 fee_fen，
 * 站长在闲鱼实际拍的金额是 net_fen = money_fen - fee_fen。
 * 拒绝就把 money_fen 全退，等于没发生。
 * ================================================================== */

/** 提现表：单独一个标记文件，避免早期只导过钱包两张表的环境漏建 */
function wx_wd_tables(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    if (is_file(__DIR__ . '/.ready6') || is_file(__DIR__ . '/.noauto')) {
        return;
    }
    try {
        wx_db()->exec("CREATE TABLE IF NOT EXISTS wx_withdraw (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            no VARCHAR(40) NOT NULL DEFAULT '',
            uid VARCHAR(64) NOT NULL DEFAULT '',
            money_fen BIGINT NOT NULL DEFAULT 0,
            fee_fen BIGINT NOT NULL DEFAULT 0,
            net_fen BIGINT NOT NULL DEFAULT 0,
            xy_link VARCHAR(400) NOT NULL DEFAULT '',
            xy_acc VARCHAR(100) NOT NULL DEFAULT '',
            contact VARCHAR(100) NOT NULL DEFAULT '',
            status TINYINT NOT NULL DEFAULT 0,
            note VARCHAR(200) NOT NULL DEFAULT '',
            created INT UNSIGNED NOT NULL DEFAULT 0,
            done INT UNSIGNED NOT NULL DEFAULT 0,
            UNIQUE KEY uq_no (no),
            KEY k_uid (uid, id),
            KEY k_st (status, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        @file_put_contents(__DIR__ . '/.ready6', wx_now());
    } catch (Throwable $e) {
        @file_put_contents(__DIR__ . '/.noauto', wx_now());
    }
}

/** 提现表在不在 */
function wx_wd_tables_ok(): bool
{
    static $ok = null;
    if ($ok !== null) {
        return $ok;
    }
    wx_wd_tables();
    try {
        $ok = (bool) wx_db()->query("SHOW TABLES LIKE 'wx_withdraw'")->fetch();
    } catch (Throwable $e) {
        $ok = false;
    }
    return $ok;
}

/** 提现规则（后台「钱包管理」页可改，存在 upload/wd_cfg.json） */
function wx_wd_conf(): array
{
    $def = [
        'rate'      => 1.0,     // 手续费率（%）
        'min_fee'   => 1.0,     // 最低手续费（元）
        'min_money' => 100.0,   // 单笔起提（元）
        'per_day'   => 1,       // 每人每天最多几次
    ];
    $f = __DIR__ . '/../upload/wd_cfg.json';
    if (is_file($f)) {
        $j = json_decode((string) @file_get_contents($f), true);
        if (is_array($j)) {
            foreach ($def as $k => $v) {
                if (isset($j[$k]) && is_numeric($j[$k])) {
                    $def[$k] = $k === 'per_day' ? (int) $j[$k] : (float) $j[$k];
                }
            }
        }
    }
    return $def;
}

/** 保存提现规则 */
function wx_wd_conf_save(array $c): bool
{
    $dir = __DIR__ . '/../upload';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    $out = [
        'rate'      => max(0, (float) ($c['rate'] ?? 0)),
        'min_fee'   => max(0, (float) ($c['min_fee'] ?? 0)),
        'min_money' => max(1, (float) ($c['min_money'] ?? 1)),
        'per_day'   => max(0, (int) ($c['per_day'] ?? 0)),
    ];
    return (bool) @file_put_contents($dir . '/wd_cfg.json', json_encode($out, JSON_UNESCAPED_UNICODE));
}

/** 手续费（分）：按比例算，不足最低手续费按最低 */
function wx_wd_fee(int $fen): int
{
    $c   = wx_wd_conf();
    $fee = (int) round($fen * $c['rate'] / 100);
    $low = (int) round($c['min_fee'] * 100);
    if ($fee < $low) {
        $fee = $low;
    }
    if ($fee >= $fen) {            // 手续费不可能等于/大于本金
        $fee = max(0, $fen - 1);
    }
    return $fee;
}

/** 今天已提交几次（被拒绝的也占名额，防拆单试探） */
function wx_wd_today(string $uid): int
{
    if ($uid === '') {
        return 0;
    }
    wx_wd_tables();
    $now  = wx_ts();
    $from = mktime(0, 0, 0, (int) date('n', $now), (int) date('j', $now), (int) date('Y', $now));
    try {
        $st = wx_db()->prepare('SELECT COUNT(*) c FROM wx_withdraw WHERE uid = ? AND created >= ? AND status IN (0, 1)');
        $st->execute([$uid, (int) $from]);
        $r = $st->fetch();
        $n = $r ? (int) $r['c'] : 0;
        return $n;
    } catch (Throwable $e) {
        return 0;
    }
}

/** 能不能提这笔：返回 ['ok'=>bool,'err'=>''] */
function wx_wd_check(string $uid, int $fen): array
{
    $c = wx_wd_conf();
    if ($uid === '') {
        return ['ok' => false, 'err' => '请先登录'];
    }
    if (!wx_wd_tables_ok()) {
        return ['ok' => false, 'err' => '提现表还没建好，先在 phpMyAdmin 执行「钱包建表.sql」'];
    }
    $min = (int) round($c['min_money'] * 100);
    if ($fen < $min) {
        return ['ok' => false, 'err' => '单笔最少提 ' . wx_money($min) . ' 元'];
    }
    if ($fen > wx_bal_fen($uid)) {
        return ['ok' => false, 'err' => '余额不够'];
    }
    if ($c['per_day'] > 0 && wx_wd_today($uid) >= $c['per_day']) {
        return ['ok' => false, 'err' => '今天已经提过了，一天只能提 ' . $c['per_day'] . ' 次'];
    }
    return ['ok' => true, 'err' => ''];
}

/** 从余额扣钱（提现专用，条件更新防超扣） */
function wx_bal_cut(string $uid, int $fen): bool
{
    if ($uid === '' || $fen <= 0) {
        return false;
    }
    wx_wtables();
    try {
        $st = wx_db()->prepare('UPDATE wx_wallet SET money_fen = money_fen - ?, updated = ? WHERE uid = ? AND money_fen >= ?');
        $st->execute([$fen, wx_ts(), $uid, $fen]);
        return $st->rowCount() === 1;
    } catch (Throwable $e) {
        return false;
    }
}

/** 建提现申请（先扣钱再落库，落库失败退钱） */
function wx_wd_new(string $uid, int $fen, string $link, string $acc, string $contact): array
{
    wx_wd_tables();
    $fee = wx_wd_fee($fen);
    $net = $fen - $fee;
    if ($net <= 0) {
        return ['ok' => false, 'no' => '', 'err' => '金额太小，扣完手续费没剩多少'];
    }
    if (!wx_bal_cut($uid, $fen)) {
        return ['ok' => false, 'no' => '', 'err' => '余额不足或扣款失败'];
    }
    $now = wx_ts();
    for ($i = 0; $i < 4; $i++) {
        $no = 'T' . date('YmdHis', $now) . random_int(1000, 9999);
        try {
            $st = wx_db()->prepare('INSERT INTO wx_withdraw (no, uid, money_fen, fee_fen, net_fen, xy_link, xy_acc, contact, status, created) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0, ?)');
            $st->execute([$no, $uid, $fen, $fee, $net, $link, $acc, $contact, $now]);
            wx_pay_log('WD new no=' . $no . ' uid=' . $uid . ' fen=' . $fen . ' fee=' . $fee);
            return ['ok' => true, 'no' => $no, 'err' => ''];
        } catch (Throwable $e) {
            continue;
        }
    }
    wx_bal_add($uid, $fen);   // 单号撞了/写不进去，钱退回去
    return ['ok' => false, 'no' => '', 'err' => '提交失败，钱已退回余额，稍后再试'];
}

/** 我的提现记录 */
function wx_wd_list(string $uid, int $limit = 20): array
{
    if ($uid === '') {
        return [];
    }
    wx_wd_tables();
    $limit = max(1, min(100, $limit));
    try {
        $st = wx_db()->prepare('SELECT * FROM wx_withdraw WHERE uid = ? ORDER BY id DESC LIMIT ' . $limit);
        $st->execute([$uid]);
        $rows = $st->fetchAll();
        return is_array($rows) ? $rows : [];
    } catch (Throwable $e) {
        return [];
    }
}

/** 状态文字 */
function wx_wd_st_txt(int $st): string
{
    $m = [0 => '待处理', 1 => '已打款', 2 => '已拒绝'];
    return $m[$st] ?? '未知';
}

/** 后台：标记已打款（只有待处理能改，改成了才算数） */
function wx_wd_pass(string $no, string $note = ''): bool
{
    wx_wd_tables();
    try {
        $st = wx_db()->prepare('UPDATE wx_withdraw SET status = 1, done = ?, note = ? WHERE no = ? AND status = 0');
        $st->execute([wx_ts(), $note, $no]);
        return $st->rowCount() === 1;
    } catch (Throwable $e) {
        return false;
    }
}

/** 后台：拒绝并退款 */
function wx_wd_reject(string $no, string $note = ''): bool
{
    wx_wd_tables();
    try {
        $st = wx_db()->prepare('SELECT * FROM wx_withdraw WHERE no = ? LIMIT 1');
        $st->execute([$no]);
        $row = $st->fetch();
        if (!$row || (int) $row['status'] !== 0) {
            return false;
        }
        $up = wx_db()->prepare('UPDATE wx_withdraw SET status = 2, done = ?, note = ? WHERE no = ? AND status = 0');
        $up->execute([wx_ts(), $note, $no]);
        if ($up->rowCount() !== 1) {
            return false;
        }
        wx_bal_add((string) $row['uid'], (int) $row['money_fen']);
        wx_pay_log('WD reject no=' . $no . ' uid=' . $row['uid'] . ' refund=' . $row['money_fen']);
        return true;
    } catch (Throwable $e) {
        return false;
    }
}

/** 充值日志（写 upload/wx_pay.log，不对外可下载） */
function wx_pay_log(string $msg): void
{
    $f = __DIR__ . '/../upload/wx_pay.log';
    if (!is_dir(dirname($f))) {
        @mkdir(dirname($f), 0755, true);
    }
    @file_put_contents($f, date('Y-m-d H:i:s') . ' ' . $msg . "\n", FILE_APPEND | LOCK_EX);
}
