<?php
/* 易支付（epay）配置与接口 —— 字段与总网站后台「支付配置」1:1 对齐：
 *   yzf_type / yzf_id / yzf_key / yzf_url    易支付
 *   tx_zh / tx_sm                            提现支付宝帐号、实名
 *   mzf_id / mzf_key                         码支付（原站保留，未启用）
 *   zfb_zf / qq_zf / wx_zf / usdt_open       四个开关（原站语义：0 = 开，1 = 关）
 *   usdt_apiurl / usdt_apitoken              USDT(TRC20) epusdt 网关
 *
 * 配置存在 ui/payset.php（<?php return array(...); ?>）：不建表不加字段；
 * 直接访问只执行到 return，PID/KEY 不会被人下载成明文。
 */
declare(strict_types=1);

/** 配置文件路径 */
function wx_pay_file(): string
{
    return __DIR__ . '/payset.php';
}

/** 读配置（缺键补默认；开关默认值按原站语义，0 = 开） */
function wx_pay_cfg(): array
{
    static $c = null;
    if ($c !== null) {
        return $c;
    }
    $def = [
        'yzf_type'      => 0,
        'yzf_id'        => '',
        'yzf_key'       => '',
        'yzf_url'       => '',
        'tx_zh'         => '',
        'tx_sm'         => '',
        'mzf_id'        => '',
        'mzf_key'       => '',
        'zfb_zf'        => 0,
        'qq_zf'         => 1,
        'wx_zf'         => 0,
        'usdt_open'     => 1,
        'usdt_apiurl'   => '',
        'usdt_apitoken' => '',
        'updated'       => 0,
    ];
    $f = wx_pay_file();
    if (is_file($f)) {
        $r = @include $f;
        $c = is_array($r) ? array_merge($def, $r) : $def;
    } else {
        $c = $def;
    }
    return $c;
}

/** 写配置：后台「支付配置」保存时调用 */
function wx_pay_cfg_set(array $in): bool
{
    $cfg = array_merge(wx_pay_cfg(), $in);
    foreach (['yzf_id', 'yzf_key', 'yzf_url', 'tx_zh', 'tx_sm', 'mzf_id', 'mzf_key', 'usdt_apiurl', 'usdt_apitoken'] as $k) {
        $cfg[$k] = trim((string) ($cfg[$k] ?? ''));
    }
    $cfg['yzf_type'] = (int) ($cfg['yzf_type'] ?? 0) === 0 ? 0 : (int) $cfg['yzf_type'];
    foreach (['zfb_zf', 'qq_zf', 'wx_zf', 'usdt_open'] as $k) {
        $cfg[$k] = (int) ($cfg[$k] ?? 1) === 0 ? 0 : 1;
    }
    $cfg['updated'] = time();

    $php = "<?php\n/* 易支付 / 码支付 / USDT 配置：后台「支付配置」自动写入，别手改。 */\nreturn "
        . var_export($cfg, true) . ";\n";
    return @file_put_contents(wx_pay_file(), $php, LOCK_EX) !== false;
}

/** 易支付配齐了没有：类型是易支付 + 三个必填都在 */
function wx_pay_ready(): bool
{
    $c = wx_pay_cfg();
    return (int) $c['yzf_type'] === 0 && $c['yzf_url'] !== '' && $c['yzf_id'] !== '' && $c['yzf_key'] !== '';
}

/** 四个开关现在各是什么状态：true = 可用
 *  注意通道名：收钱吧在网关里叫 sqbpay（不是 qqpay）——码支付系统 / 易支付
 *  都认 sqbpay；传 qqpay 网关会回「创建订单失败」。 */
function wx_pay_channels(): array
{
    $c = wx_pay_cfg();
    return [
        'alipay' => (int) $c['zfb_zf'] === 0,
        'sqbpay' => (int) $c['qq_zf'] === 0,
        'wxpay'  => (int) $c['wx_zf'] === 0,
        'usdt'   => (int) $c['usdt_open'] === 0,
    ];
}

/** 易支付签名：去掉 sign/sign_type 与空值，按键名升序拼 k=v&…，末尾接 KEY，md5 */
function wx_pay_sign(array $p, string $key): string
{
    unset($p['sign'], $p['sign_type']);
    $s = [];
    foreach ($p as $k => $v) {
        $v = trim((string) $v);
        if ($v === '') {
            continue;
        }
        $s[(string) $k] = $v;
    }
    ksort($s);
    $str = '';
    foreach ($s as $k => $v) {
        $str .= $k . '=' . $v . '&';
    }
    return md5(rtrim($str, '&') . $key);
}

/** 下单参数（表单提交和后台下单诊断共用同一套，保证两边一致） */
function wx_pay_params(
    string $outTradeNo,
    string $name,
    string $money,
    string $notifyUrl,
    string $returnUrl,
    string $type
): array {
    $c = wx_pay_cfg();
    if ($type === '' || $type === 'qqpay') {
        $type = 'sqbpay';
    }
    $p = [
        'pid'          => (string) $c['yzf_id'],
        'type'         => $type,
        'out_trade_no' => $outTradeNo,
        'notify_url'   => $notifyUrl,
        'return_url'   => $returnUrl,
        'name'         => $name,
        'money'        => number_format((float) $money, 2, '.', ''),
        'sitename'     => isset($_SERVER['HTTP_HOST']) ? (string) $_SERVER['HTTP_HOST'] : '',
    ];
    $p['sign']      = wx_pay_sign($p, (string) $c['yzf_key']);
    $p['sign_type'] = 'MD5';
    return $p;
}

/**
 * 生成跳转易支付的下单表单（自动提交）。
 * $type 留空时取第一个已开启的通道（支付宝 → 微信 → 收钱吧）；四个开关全关就返回空串。
 * 提交方式用 POST：mpay / 多数易支付网关的 submit.php 只认 POST，GET 会当成没带参数。
 */
function wx_pay_form(
    string $outTradeNo,
    string $name,
    string $money,
    string $notifyUrl,
    string $returnUrl,
    string $type = ''
): string {
    if (!wx_pay_ready() || $outTradeNo === '' || $name === '' || $money === '') {
        return '';
    }
    if ($type === '') {
        $ch = wx_pay_channels();
        if ($ch['alipay']) {
            $type = 'alipay';
        } elseif ($ch['wxpay']) {
            $type = 'wxpay';
        } elseif ($ch['sqbpay']) {
            $type = 'sqbpay';
        } else {
            return '';
        }
    }
    $c = wx_pay_cfg();
    $p = wx_pay_params($outTradeNo, $name, $money, $notifyUrl, $returnUrl, $type);

    $act  = rtrim((string) $c['yzf_url'], '/') . '/submit.php';
    $html = '<form id="wxEpayForm" action="' . htmlspecialchars($act, ENT_QUOTES, 'UTF-8') . '" method="post">';
    foreach ($p as $k => $v) {
        $html .= '<input type="hidden" name="' . htmlspecialchars((string) $k, ENT_QUOTES, 'UTF-8')
            . '" value="' . htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8') . '">';
    }
    $html .= '</form><script>document.getElementById("wxEpayForm").submit();</script>';
    return $html;
}

/** 回调验签：返回 ok / nocfg / nosign / badsign / notpay */
function wx_pay_verify(array $g): string
{
    $c = wx_pay_cfg();
    if ($c['yzf_key'] === '' || $c['yzf_id'] === '') {
        return 'nocfg';
    }
    $sign = isset($g['sign']) ? (string) $g['sign'] : '';
    if ($sign === '') {
        return 'nosign';
    }
    if (strtolower(wx_pay_sign($g, (string) $c['yzf_key'])) !== strtolower($sign)) {
        return 'badsign';
    }
    if (isset($g['pid']) && (string) $g['pid'] !== (string) $c['yzf_id']) {
        return 'badsign';
    }
    $st = isset($g['trade_status']) ? (string) $g['trade_status'] : '';
    if ($st !== '' && $st !== 'TRADE_SUCCESS') {
        return 'notpay';
    }
    return 'ok';
}
