<?php
/* 集市中心（担保交易）—— 按总站 ershou/ 那套流程重做，但结算改用 LAN 自己的钱包余额（元）
 *
 *   商品  wx_shop        发布 / 在售 / 已售
 *   订单  wx_shop_order  1 待发货（钱已托管） → 2 已发货 → 4 已完成（打给卖家）
 *                        5 已取消（退回买家）
 *
 * 钱怎么走：
 *   买家下单  → 从买家余额扣下（wx_bal_sub），钱记在订单里，谁也不动 = 平台托管
 *   买家确认  → 全额加给卖家（wx_bal_add）
 *   买家取消  → 全额退回买家
 *   所以卖家在买家确认之前一分钱都拿不到，这就是「担保」。
 */
declare(strict_types=1);

if (!function_exists('wx_db')) {
    require __DIR__ . '/inc.php';
}
require_once __DIR__ . '/wallet.php';

/** 两张集市表：首次用到自动建；没权限就等手动导 SQL */
function wx_shop_tables(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    if (is_file(__DIR__ . '/.ready5') || is_file(__DIR__ . '/.noauto')) {
        return;
    }
    $ddl = [
        "CREATE TABLE IF NOT EXISTS wx_shop (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            uid VARCHAR(64) NOT NULL DEFAULT '',
            title VARCHAR(120) NOT NULL DEFAULT '',
            price_fen BIGINT NOT NULL DEFAULT 0,
            cat VARCHAR(20) NOT NULL DEFAULT '其他',
            descr TEXT,
            imgs VARCHAR(600) NOT NULL DEFAULT '',
            contact VARCHAR(80) NOT NULL DEFAULT '',
            status TINYINT NOT NULL DEFAULT 0,
            views INT UNSIGNED NOT NULL DEFAULT 0,
            created INT UNSIGNED NOT NULL DEFAULT 0,
            KEY k_uid (uid, id),
            KEY k_st (status, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS wx_shop_order (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            no VARCHAR(40) NOT NULL DEFAULT '',
            goods_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            title VARCHAR(120) NOT NULL DEFAULT '',
            buyer VARCHAR(64) NOT NULL DEFAULT '',
            seller VARCHAR(64) NOT NULL DEFAULT '',
            price_fen BIGINT NOT NULL DEFAULT 0,
            status TINYINT NOT NULL DEFAULT 1,
            xm VARCHAR(40) NOT NULL DEFAULT '',
            tel VARCHAR(40) NOT NULL DEFAULT '',
            dz VARCHAR(200) NOT NULL DEFAULT '',
            ly VARCHAR(200) NOT NULL DEFAULT '',
            kdgs VARCHAR(40) NOT NULL DEFAULT '',
            ydh VARCHAR(60) NOT NULL DEFAULT '',
            created INT UNSIGNED NOT NULL DEFAULT 0,
            ship_time INT UNSIGNED NOT NULL DEFAULT 0,
            done_time INT UNSIGNED NOT NULL DEFAULT 0,
            UNIQUE KEY uq_no (no),
            KEY k_buyer (buyer, id),
            KEY k_seller (seller, id),
            KEY k_goods (goods_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    ];
    try {
        foreach ($ddl as $q) {
            wx_db()->exec($q);
        }
        @file_put_contents(__DIR__ . '/.ready5', wx_now());
    } catch (Throwable $e) {
        @file_put_contents(__DIR__ . '/.noauto', wx_now());
    }
}

/** 集市表在不在 */
function wx_shop_tables_ok(): bool
{
    static $ok = null;
    if ($ok !== null) {
        return $ok;
    }
    wx_shop_tables();
    try {
        $a = wx_db()->query("SHOW TABLES LIKE 'wx_shop'")->fetch();
        $b = wx_db()->query("SHOW TABLES LIKE 'wx_shop_order'")->fetch();
        $ok = (bool) ($a && $b);
    } catch (Throwable $e) {
        $ok = false;
    }
    return $ok;
}

/** 分类 */
function wx_shop_cats(): array
{
    return ['数码', '服饰', '图书', '日用', '其他'];
}

/** 订单状态文字 */
function wx_shop_st_txt(int $st): string
{
    $m = [
        1 => '待发货（钱在平台）',
        2 => '卖家已发货',
        4 => '已完成',
        5 => '已取消',
    ];
    return $m[$st] ?? '未知';
}

/* ==================================================================
 * 自动确认收货
 *
 * 起因：买家下完单就不管了，钱一直卡在订单里，卖家永远等不到。
 * 所以加个期限：卖家发货后 N 天，买家没点确认就系统替他确认，钱打给卖家。
 *
 * 天数默认 10 天（和闲鱼、淘宝一个量级：快递 3-5 天，给足验货时间，
 * 又不至于让卖家等太久）。要改就建一个 upload/shop_cfg.json：
 *     {"auto_days": 10}
 *
 * 虚拟主机没有计划任务，所以不靠 cron —— 打成「惰性执行」：
 * 只要有人打开集市 / 我的集市 / 商品详情，就顺手把到期的单结掉。
 * 卖家想看钱到没到，自己点一下「我的集市」就会触发，不影响他拿钱。
 * ================================================================== */

/** 自动确认收货：发货后几天 */
function wx_shop_ac_days(): int
{
    static $d = null;
    if ($d !== null) {
        return $d;
    }
    $d = 10;
    $f = __DIR__ . '/../upload/shop_cfg.json';
    if (is_file($f)) {
        $j = json_decode((string) @file_get_contents($f), true);
        if (is_array($j) && isset($j['auto_days']) && is_numeric($j['auto_days'])) {
            $d = max(1, min(60, (int) $j['auto_days']));
        }
    }
    return $d;
}

/** 这单什么时候自动确认（0 = 还没发货，不参与） */
function wx_shop_ac_at(array $o): int
{
    $t = (int) ($o['ship_time'] ?? 0);
    return $t > 0 ? $t + wx_shop_ac_days() * 86400 : 0;
}

/** 还剩多少秒（<=0 表示已经到点） */
function wx_shop_ac_left(array $o): int
{
    $at = wx_shop_ac_at($o);
    return $at > 0 ? $at - wx_ts() : 0;
}

/** 给页面看的倒计时文字 */
function wx_shop_ac_txt(array $o): string
{
    if ((int) ($o['ship_time'] ?? 0) <= 0) {
        return '';
    }
    $left = wx_shop_ac_left($o);
    if ($left <= 0) {
        return '马上自动确认收货';
    }
    $days = (int) ceil($left / 86400);
    return $days . ' 天后自动确认收货';
}

/**
 * 把到期的已发货订单自动确认并打款给卖家。
 * 返回这次结掉几笔（幂等：靠 UPDATE ... WHERE status = 2 的 rowCount）。
 */
function wx_shop_ac_run(): int
{
    static $done = false;
    if ($done) {
        return 0;
    }
    $done = true;
    if (!wx_shop_tables_ok()) {
        return 0;
    }
    $cut = wx_ts() - wx_shop_ac_days() * 86400;
    try {
        $st = wx_db()->prepare('SELECT * FROM wx_shop_order WHERE status = 2 AND ship_time > 0 AND ship_time <= ? ORDER BY id ASC LIMIT 30');
        $st->execute([$cut]);
        $rows = $st->fetchAll();
    } catch (Throwable $e) {
        return 0;
    }
    if (!$rows) {
        // 没有「发货超期没人确认」的单，也要顺手结掉「卖家一直不发货」的单
        wx_shop_late_run();
        return 0;
    }
    $n = 0;
    foreach ($rows as $o) {
        $no = (string) $o['no'];
        try {
            $up = wx_db()->prepare('UPDATE wx_shop_order SET status = 4, done_time = ? WHERE no = ? AND status = 2');
            $up->execute([wx_ts(), $no]);
            if ($up->rowCount() !== 1) {
                continue;   // 买家自己刚点过，或者别的请求抢先了
            }
        } catch (Throwable $e) {
            continue;
        }
        if (!wx_bal_add((string) $o['seller'], (int) $o['price_fen'])) {
            // 打款失败就退回待确认，下次访问再试
            try {
                wx_db()->prepare('UPDATE wx_shop_order SET status = 2 WHERE no = ?')->execute([$no]);
            } catch (Throwable $e) {
            }
            wx_pay_log('SHOP auto 打款失败已回滚 no=' . $no);
            continue;
        }
        wx_pay_log('SHOP auto done no=' . $no . ' 超期自动确认 打给卖家 ' . $o['seller'] . ' fen=' . $o['price_fen']);
        $n++;
    }
    // 顺手结掉「卖家超时一直不发货」的单
    wx_shop_late_run();
    return $n;
}

/* ==================================================================
 * 卖家超时未发货 → 自动取消退款
 *
 * 起因：卖家挂完东西就不管了，买家钱扣了、货没影，币一直卡在平台，
 * 还得买家自己想起来去点取消。所以加个期限：下单 N 天卖家还没发货，
 * 系统自动取消订单、钱退回买家余额、商品重新上架。
 *
 * 天数默认 3 天（对面站已经那么跑了，保持一致）。要改就在
 * upload/shop_cfg.json 里加 late_days：{"auto_days": 10, "late_days": 3}
 *
 * 同样是惰性执行，挂在 wx_shop_ac_run() 里，打开集市任一页面就会触发。
 * ================================================================== */

/** 卖家超时未发货：下单后几天自动取消 */
function wx_shop_late_days(): int
{
    static $d = null;
    if ($d !== null) {
        return $d;
    }
    $d = 3;
    $f = __DIR__ . '/../upload/shop_cfg.json';
    if (is_file($f)) {
        $j = json_decode((string) @file_get_contents($f), true);
        if (is_array($j) && isset($j['late_days']) && is_numeric($j['late_days'])) {
            $d = max(1, min(30, (int) $j['late_days']));
        }
    }
    return $d;
}

/** 这单什么时候自动取消（0 = 不参与，比如已发货/已完成） */
function wx_shop_late_at(array $o): int
{
    if ((int) ($o['status'] ?? 0) !== 1) {
        return 0;
    }
    $c = (int) ($o['created'] ?? 0);
    return $c > 0 ? $c + wx_shop_late_days() * 86400 : 0;
}

/** 给页面看的倒计时文字（只对待发货的单有用） */
function wx_shop_late_txt(array $o): string
{
    $at = wx_shop_late_at($o);
    if ($at <= 0) {
        return '';
    }
    $left = $at - wx_ts();
    if ($left <= 0) {
        return '卖家未发货，即将自动取消退款';
    }
    return (int) ceil($left / 86400) . ' 天后卖家未发货将自动退款';
}

/**
 * 把「卖家超时未发货」的订单自动取消并退款。
 * 状态机与买家手动取消完全一致：status=5、钱退回买家、商品重新上架。
 * 幂等靠 UPDATE ... WHERE status = 1 的 rowCount，不会退两次。
 * 返回这次处理几笔。
 */
function wx_shop_late_run(): int
{
    static $done = false;
    if ($done) {
        return 0;
    }
    $done = true;
    if (!wx_shop_tables_ok()) {
        return 0;
    }
    $cut = wx_ts() - wx_shop_late_days() * 86400;
    try {
        $st = wx_db()->prepare('SELECT * FROM wx_shop_order WHERE status = 1 AND created > 0 AND created <= ? ORDER BY id ASC LIMIT 30');
        $st->execute([$cut]);
        $rows = $st->fetchAll();
    } catch (Throwable $e) {
        return 0;
    }
    if (!$rows) {
        return 0;
    }
    $n = 0;
    foreach ($rows as $o) {
        $no = (string) $o['no'];
        try {
            $up = wx_db()->prepare('UPDATE wx_shop_order SET status = 5, done_time = ? WHERE no = ? AND status = 1');
            $up->execute([wx_ts(), $no]);
            if ($up->rowCount() !== 1) {
                continue;   // 卖家刚好发货了，或者买家抢先取消了
            }
        } catch (Throwable $e) {
            continue;
        }
        if (!wx_bal_add((string) $o['buyer'], (int) $o['price_fen'])) {
            // 退款失败就退回待发货，下次访问再试
            try {
                wx_db()->prepare('UPDATE wx_shop_order SET status = 1 WHERE no = ?')->execute([$no]);
            } catch (Throwable $e) {
            }
            wx_pay_log('SHOP late 退款失败已回滚 no=' . $no);
            continue;
        }
        try {
            wx_db()->prepare('UPDATE wx_shop SET status = 0 WHERE id = ? AND status = 1')->execute([(int) $o['goods_id']]);
        } catch (Throwable $e) {
        }
        wx_pay_log('SHOP late cancel no=' . $no . ' 卖家超时未发货 退回买家 ' . $o['buyer'] . ' fen=' . $o['price_fen']);
        $n++;
    }
    return $n;
}

/* ==================================================================
 * 集市交易关系（wx_shop_link）
 *
 * 目的：让买卖双方的聊天直接进「消息」页，而不是缩在集市里另开一套
 * 只能自己看得到的聊天。
 *
 * 做法：主消息模块规定「不是好友不能发消息」，加这张表就是为了放行这一类：
 *   买家点「聊一聊」→ 记一条（卖家, 买家）关系 → msg.php 认这条关系就放行。
 * 聊天内容本身还是走 wx_chat 表，所以消息页的会话列表、未读数、表情、
 * 图片、拍照、语音、文件、位置、撤回、已读，全部和好友私聊一模一样，
 * 不用另写一份。
 *
 * 同一对买卖家只存一条（重复点不会插多条），关系建好就一直有效，
 * 所以从「消息」页点进去照样能继续聊，不受商品下架影响。
 * ================================================================== */

/** 建表：首次用到自动建，没权限就落失败标记，不反复试 */
function wx_shop_link_tables(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    $flag = __DIR__ . '/.linkre';
    $fail = __DIR__ . '/.nolinkre';
    if (is_file($flag) || is_file($fail)) {
        return;
    }
    try {
        wx_db()->exec("CREATE TABLE IF NOT EXISTS wx_shop_link (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            goods_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            seller VARCHAR(64) NOT NULL DEFAULT '',
            buyer VARCHAR(64) NOT NULL DEFAULT '',
            created INT UNSIGNED NOT NULL DEFAULT 0,
            UNIQUE KEY uq_pair (seller, buyer),
            KEY k_goods (goods_id, seller)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        @file_put_contents($flag, wx_now());
    } catch (Throwable $e) {
        @file_put_contents($fail, wx_now());
    }
}

/** 记一条交易关系（幂等：同一对买卖家只留最早那条，不重复插） */
function wx_shop_link_add(int $gid, string $seller, string $buyer): bool
{
    wx_shop_link_tables();
    if ($seller === '' || $buyer === '' || $seller === $buyer) {
        return false;
    }
    try {
        $st = wx_db()->prepare('INSERT IGNORE INTO wx_shop_link (goods_id, seller, buyer, created) VALUES (?,?,?,?)');
        $st->execute([$gid, $seller, $buyer, wx_ts()]);
        return true;
    } catch (Throwable $e) {
        return false;
    }
}

/** 这两人是否存在集市交易关系（谁买谁卖都算） */
function wx_shop_link_has(string $a, string $b): bool
{
    wx_shop_link_tables();
    if ($a === '' || $b === '' || $a === $b) {
        return false;
    }
    try {
        $st = wx_db()->prepare('SELECT COUNT(*) c FROM wx_shop_link
            WHERE (seller = ? AND buyer = ?) OR (seller = ? AND buyer = ?)');
        $st->execute([$a, $b, $b, $a]);
        $r = $st->fetch();
    } catch (Throwable $e) {
        return false;
    }
    return $r ? ((int) $r['c'] > 0) : false;
}

/** 卖家视角：这件商品下来问过的买家，带上最后一句、时间和未读数，按最近说话排前 */
function wx_shop_links_of(int $gid, string $seller): array
{
    wx_shop_link_tables();
    if ($gid <= 0 || $seller === '') {
        return [];
    }
    try {
        $st = wx_db()->prepare('SELECT buyer FROM wx_shop_link WHERE goods_id = ? AND seller = ? ORDER BY id DESC LIMIT 100');
        $st->execute([$gid, $seller]);
        $rs = $st->fetchAll();
    } catch (Throwable $e) {
        return [];
    }
    if (!is_array($rs)) {
        return [];
    }
    $out = [];
    foreach ($rs as $r) {
        $buyer = (string) $r['buyer'];
        if ($buyer === '') {
            continue;
        }
        $last = '';
        $time = 0;
        $un   = 0;
        try {
            $q1 = wx_db()->prepare('SELECT body, type, created FROM wx_chat
                WHERE (sender = ? AND receiver = ?) OR (sender = ? AND receiver = ?)
                ORDER BY id DESC LIMIT 1');
            $q1->execute([$buyer, $seller, $seller, $buyer]);
            $m = $q1->fetch();
            if ($m) {
                $type = (string) ($m['type'] ?? 'text');
                $ph   = ['image' => '［图片］', 'voice' => '［语音］', 'video' => '［视频］',
                         'file' => '［文件］', 'loc' => '［位置］', 'revoke' => '［撤回了一条消息］'];
                $last = isset($ph[$type]) ? $ph[$type] : (string) $m['body'];
                $time = (int) $m['created'];
            }
            $q2 = wx_db()->prepare('SELECT COUNT(*) c FROM wx_chat WHERE sender = ? AND receiver = ? AND isread = 0');
            $q2->execute([$buyer, $seller]);
            $c = $q2->fetch();
            $un = $c ? (int) $c['c'] : 0;
        } catch (Throwable $e) {
        }
        $out[] = ['buyer' => $buyer, 'last' => $last, 'time' => $time, 'unread' => $un];
    }
    usort($out, function (array $x, array $y): int {
        return $y['time'] <=> $x['time'];
    });
    return $out;
}

/** 从余额里扣钱：余额够才扣得动，返回 true 表示扣成功 */
function wx_bal_sub(string $uid, int $fen): bool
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

/** 商品列表（只列在售 + 已售，按下架不出） */
function wx_shop_list(string $cat = '', string $q = '', int $page = 1, int $per = 12): array
{
    if (!wx_shop_tables_ok()) {
        return ['rows' => [], 'total' => 0, 'pages' => 0, 'page' => 1];
    }
    $w = "status IN (0, 1)";
    $p = [];
    if ($cat !== '' && in_array($cat, wx_shop_cats(), true)) {
        $w .= ' AND cat = ?';
        $p[] = $cat;
    }
    if ($q !== '') {
        $w .= ' AND (title LIKE ? OR descr LIKE ?)';
        $p[] = '%' . $q . '%';
        $p[] = '%' . $q . '%';
    }
    $page = max(1, $page);
    $per  = max(1, min(40, $per));
    try {
        $cst = wx_db()->prepare('SELECT COUNT(*) c FROM wx_shop WHERE ' . $w);
        $cst->execute($p);
        $total = (int) ($cst->fetch()['c'] ?? 0);
        $off = ($page - 1) * $per;
        $st  = wx_db()->prepare('SELECT * FROM wx_shop WHERE ' . $w . ' ORDER BY status ASC, id DESC LIMIT ' . $off . ',' . $per);
        $st->execute($p);
        $rows = $st->fetchAll() ?: [];
        return [
            'rows'  => $rows,
            'total' => $total,
            'pages' => (int) ceil($total / $per),
            'page'  => $page,
        ];
    } catch (Throwable $e) {
        return ['rows' => [], 'total' => 0, 'pages' => 0, 'page' => 1];
    }
}

/** 单个商品 */
function wx_shop_get(int $id): ?array
{
    if ($id < 1 || !wx_shop_tables_ok()) {
        return null;
    }
    try {
        $st = wx_db()->prepare('SELECT * FROM wx_shop WHERE id = ? LIMIT 1');
        $st->execute([$id]);
        $r = $st->fetch();
        return $r ?: null;
    } catch (Throwable $e) {
        return null;
    }
}

/** 商品图（逗号分隔存） */
function wx_shop_imgs(?string $s, int $max = 3): array
{
    $out = [];
    foreach (explode(',', (string) $s) as $u) {
        $u = trim($u);
        if ($u !== '') {
            $out[] = $u;
        }
        if (count($out) >= $max) {
            break;
        }
    }
    return $out;
}

/** 发布商品 */
function wx_shop_new(string $uid, array $d): array
{
    if (!wx_shop_tables_ok()) {
        return ['ok' => false, 'err' => '集市表还没建，先在 phpMyAdmin 执行建表 SQL'];
    }
    $title = trim((string) ($d['title'] ?? ''));
    $price = (int) ($d['price_fen'] ?? 0);
    $cat   = (string) ($d['cat'] ?? '其他');
    if (mb_strlen($title, 'UTF-8') < 2) {
        return ['ok' => false, 'err' => '标题至少 2 个字'];
    }
    if (mb_strlen($title, 'UTF-8') > 60) {
        $title = mb_substr($title, 0, 60, 'UTF-8');
    }
    if ($price < 1) {
        return ['ok' => false, 'err' => '价格要大于 0'];
    }
    if ($price > 9999999) {
        return ['ok' => false, 'err' => '价格太大了'];
    }
    if (!in_array($cat, wx_shop_cats(), true)) {
        $cat = '其他';
    }
    try {
        $st = wx_db()->prepare('INSERT INTO wx_shop (uid, title, price_fen, cat, descr, imgs, contact, status, created)
                                VALUES (?, ?, ?, ?, ?, ?, ?, 0, ?)');
        $st->execute([
            $uid,
            $title,
            $price,
            $cat,
            mb_substr(trim((string) ($d['descr'] ?? '')), 0, 2000, 'UTF-8'),
            (string) ($d['imgs'] ?? ''),
            mb_substr(trim((string) ($d['contact'] ?? '')), 0, 40, 'UTF-8'),
            wx_ts(),
        ]);
        return ['ok' => true, 'id' => (int) wx_db()->lastInsertId(), 'err' => ''];
    } catch (Throwable $e) {
        return ['ok' => false, 'err' => '发布失败：' . $e->getMessage()];
    }
}

/** 卖家下架自己的商品 */
function wx_shop_off(int $id, string $uid): bool
{
    if ($id < 1 || $uid === '') {
        return false;
    }
    try {
        $st = wx_db()->prepare('UPDATE wx_shop SET status = 2 WHERE id = ? AND uid = ? AND status = 0');
        $st->execute([$id, $uid]);
        return $st->rowCount() === 1;
    } catch (Throwable $e) {
        return false;
    }
}

/** 下单（钱先托管在订单里） */
function wx_shop_buy(array $g, string $buyer, array $d): array
{
    $price = (int) $g['price_fen'];
    if ((int) $g['status'] !== 0) {
        return ['r' => 'nosale', 'no' => '', 'msg' => '这件已经卖掉/下架了'];
    }
    if ((string) $g['uid'] === $buyer) {
        return ['r' => 'self', 'no' => '', 'msg' => '自己发的东西不能自己买'];
    }
    $xm = trim((string) ($d['xm'] ?? ''));
    $tel = trim((string) ($d['tel'] ?? ''));
    $dz = trim((string) ($d['dz'] ?? ''));
    if ($xm === '' || $tel === '' || $dz === '') {
        return ['r' => 'bad', 'no' => '', 'msg' => '收货人、电话、地址都要填'];
    }
    if (!wx_bal_sub($buyer, $price)) {
        return ['r' => 'nomoney', 'no' => '', 'msg' => '余额不够，先去充值'];
    }
    $now = wx_ts();
    $no  = 'S' . date('YmdHis', $now) . random_int(1000, 9999);
    try {
        $st = wx_db()->prepare('INSERT INTO wx_shop_order
            (no, goods_id, title, buyer, seller, price_fen, status, xm, tel, dz, ly, created)
            VALUES (?, ?, ?, ?, ?, ?, 1, ?, ?, ?, ?, ?)');
        $st->execute([
            $no, (int) $g['id'], (string) $g['title'], $buyer, (string) $g['uid'], $price,
            mb_substr($xm, 0, 20, 'UTF-8'),
            mb_substr($tel, 0, 20, 'UTF-8'),
            mb_substr($dz, 0, 100, 'UTF-8'),
            mb_substr(trim((string) ($d['ly'] ?? '')), 0, 100, 'UTF-8'),
            $now,
        ]);
    } catch (Throwable $e) {
        // 建单失败要把钱退回去
        wx_bal_add($buyer, $price);
        return ['r' => 'err', 'no' => '', 'msg' => '下单失败，钱已退回'];
    }
    try {
        wx_db()->prepare('UPDATE wx_shop SET status = 1, views = views WHERE id = ? AND status = 0')->execute([(int) $g['id']]);
    } catch (Throwable $e) {
    }
    wx_pay_log('SHOP buy no=' . $no . ' goods=' . $g['id'] . ' buyer=' . $buyer . ' fen=' . $price);
    return ['r' => 'ok', 'no' => $no, 'msg' => '下单成功，钱先放在平台'];
}

/** 订单（按单号） */
function wx_shop_order(?string $no): ?array
{
    if (!$no || !wx_shop_tables_ok()) {
        return null;
    }
    try {
        $st = wx_db()->prepare('SELECT * FROM wx_shop_order WHERE no = ? LIMIT 1');
        $st->execute([$no]);
        $r = $st->fetch();
        return $r ?: null;
    } catch (Throwable $e) {
        return null;
    }
}

/** 我买的 / 我卖的 */
function wx_shop_orders(string $uid, string $as = 'buyer', int $limit = 40): array
{
    if ($uid === '' || !wx_shop_tables_ok()) {
        return [];
    }
    $col = ($as === 'seller') ? 'seller' : 'buyer';
    try {
        $st = wx_db()->prepare('SELECT * FROM wx_shop_order WHERE ' . $col . ' = ? ORDER BY id DESC LIMIT ' . max(1, min(100, $limit)));
        $st->execute([$uid]);
        return $st->fetchAll() ?: [];
    } catch (Throwable $e) {
        return [];
    }
}

/** 我发布的东西 */
function wx_shop_mine(string $uid, int $limit = 40): array
{
    if ($uid === '' || !wx_shop_tables_ok()) {
        return [];
    }
    try {
        $st = wx_db()->prepare('SELECT * FROM wx_shop WHERE uid = ? ORDER BY id DESC LIMIT ' . max(1, min(100, $limit)));
        $st->execute([$uid]);
        return $st->fetchAll() ?: [];
    } catch (Throwable $e) {
        return [];
    }
}

/** 卖家发货 */
function wx_shop_ship(string $no, string $uid, string $kdgs, string $ydh): array
{
    $o = wx_shop_order($no);
    if (!$o) {
        return ['ok' => false, 'msg' => '订单不存在'];
    }
    if ((string) $o['seller'] !== $uid) {
        return ['ok' => false, 'msg' => '这不是你的订单'];
    }
    if ((int) $o['status'] !== 1) {
        return ['ok' => false, 'msg' => '这单现在不能发货（' . wx_shop_st_txt((int) $o['status']) . '）'];
    }
    if (trim($kdgs) === '' || trim($ydh) === '') {
        return ['ok' => false, 'msg' => '快递公司和单号都要填'];
    }
    try {
        $st = wx_db()->prepare('UPDATE wx_shop_order SET status = 2, kdgs = ?, ydh = ?, ship_time = ? WHERE no = ? AND status = 1');
        $st->execute([mb_substr(trim($kdgs), 0, 20, 'UTF-8'), mb_substr(trim($ydh), 0, 40, 'UTF-8'), wx_ts(), $no]);
        if ($st->rowCount() !== 1) {
            return ['ok' => false, 'msg' => '状态已经变了，刷新再试'];
        }
        return ['ok' => true, 'msg' => '发货成功'];
    } catch (Throwable $e) {
        return ['ok' => false, 'msg' => '发货失败'];
    }
}

/** 买家确认收货 → 钱打给卖家 */
function wx_shop_confirm(string $no, string $uid): array
{
    $o = wx_shop_order($no);
    if (!$o) {
        return ['ok' => false, 'msg' => '订单不存在'];
    }
    if ((string) $o['buyer'] !== $uid) {
        return ['ok' => false, 'msg' => '这不是你的订单'];
    }
    if ((int) $o['status'] !== 2) {
        return ['ok' => false, 'msg' => '卖家还没发货，或者已经处理过了'];
    }
    $now = wx_ts();
    try {
        $st = wx_db()->prepare('UPDATE wx_shop_order SET status = 4, done_time = ? WHERE no = ? AND status = 2');
        $st->execute([$now, $no]);
        if ($st->rowCount() !== 1) {
            return ['ok' => false, 'msg' => '状态已经变了，刷新再试'];
        }
    } catch (Throwable $e) {
        return ['ok' => false, 'msg' => '确认失败'];
    }
    // 钱给卖家
    if (!wx_bal_add((string) $o['seller'], (int) $o['price_fen'])) {
        try {
            wx_db()->prepare('UPDATE wx_shop_order SET status = 2 WHERE no = ?')->execute([$no]);
        } catch (Throwable $e) {
        }
        return ['ok' => false, 'msg' => '给卖家打款失败，已撤销，稍后再试'];
    }
    wx_pay_log('SHOP done no=' . $no . ' 打给卖家 ' . $o['seller'] . ' fen=' . $o['price_fen']);
    return ['ok' => true, 'msg' => '已确认收货，钱已打给卖家'];
}

/** 取消（买家未确认前都可以，钱退回买家；已发货的也能取消但需卖家同意——这里按总站简化：只要没确认就能退） */
function wx_shop_cancel(string $no, string $uid): array
{
    $o = wx_shop_order($no);
    if (!$o) {
        return ['ok' => false, 'msg' => '订单不存在'];
    }
    if ((string) $o['buyer'] !== $uid && (string) $o['seller'] !== $uid) {
        return ['ok' => false, 'msg' => '这不是你的订单'];
    }
    if (!in_array((int) $o['status'], [1, 2], true)) {
        return ['ok' => false, 'msg' => '这单不能取消了（' . wx_shop_st_txt((int) $o['status']) . '）'];
    }
    try {
        $st = wx_db()->prepare('UPDATE wx_shop_order SET status = 5, done_time = ? WHERE no = ? AND status IN (1,2)');
        $st->execute([wx_ts(), $no]);
        if ($st->rowCount() !== 1) {
            return ['ok' => false, 'msg' => '状态已经变了，刷新再试'];
        }
    } catch (Throwable $e) {
        return ['ok' => false, 'msg' => '取消失败'];
    }
    wx_bal_add((string) $o['buyer'], (int) $o['price_fen']);
    try {
        wx_db()->prepare('UPDATE wx_shop SET status = 0 WHERE id = ? AND status = 1')->execute([(int) $o['goods_id']]);
    } catch (Throwable $e) {
    }
    wx_pay_log('SHOP cancel no=' . $no . ' 退回买家 fen=' . $o['price_fen']);
    return ['ok' => true, 'msg' => '已取消，钱退回买家余额'];
}
