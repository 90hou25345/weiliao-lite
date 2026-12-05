<?php
/* USDT 通道自检页（仅登录用户可见，配完或报错时打开看）
 * 打开方式：https://你的站/usdt_check.php
 */
declare(strict_types=1);
require __DIR__ . '/ui/inc.php';
require __DIR__ . '/ui/wallet.php';

$me = wx_me();
if (!$me) {
    header('Location: ./login.php');
    exit;
}

$u    = wx_usdt_cfg();
$base = wx_usdt_api_base();
$rows = [];

$rows[] = ['PHP curl 扩展', function_exists('curl_init') ? '有' : '没有（只能用 file_get_contents）'];
$rows[] = ['allow_url_fopen', ini_get('allow_url_fopen') ? '开' : '关（没有 curl 时会失败）'];
$rows[] = ['USDT 开关', $u['on'] ? '开' : '关'];
$rows[] = ['网关地址', $u['url'] === '' ? '（空，没配）' : $u['url']];
$rows[] = ['PID', $u['pid'] === '' ? '（没填，Token 里没有竖线）' : $u['pid']];
$rows[] = ['密钥', $u['secret'] === '' ? '（空）' : '长度 ' . strlen($u['secret']) . ' 位'];
$rows[] = ['网关根地址', $base === '' ? '（推导不出来）' : $base];

/* 1) GET 公开配置接口，验证"服务器能不能连到网关" */
$cfgBody = '';
$cfgCode = '未请求';
if ($base !== '') {
    $ctx = stream_context_create(['http' => ['timeout' => 10, 'ignore_errors' => true], 'ssl' => ['verify_peer' => false, 'verify_peer_name' => false]]);
    $raw = @file_get_contents($base . '/payments/gmpay/v1/config', false, $ctx);
    if ($raw === false) {
        $e = error_get_last();
        $cfgCode = '连不上' . (isset($e['message']) ? '（' . mb_substr($e['message'], 0, 120) . '）' : '');
    } else {
        $cfgBody = mb_substr((string) $raw, 0, 400);
        $cfgCode = '有响应';
    }
}

/* 2) POST 下单接口，故意用错签名：能收到"签名错误"就说明链路通了 */
$postCode = '未请求';
$postBody = '';
if ($u['url'] !== '') {
    $probe = ['pid' => ($u['pid'] !== '' ? $u['pid'] : '1000'), 'order_id' => 'PROBE' . time(), 'currency' => 'cny',
              'token' => 'usdt', 'network' => 'tron', 'amount' => 0.01,
              'notify_url' => 'https://example.com/n', 'signature' => 'probe'];
    $r = wx_usdt_post($u['url'], $probe);
    if (!$r['ok']) {
        $postCode = '连不上（' . $r['err'] . '）';
    } else {
        $postCode = 'HTTP ' . $r['code'];
        $postBody = mb_substr($r['raw'], 0, 400);
    }
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>USDT 通道自检</title>
<style>
body{margin:0;background:#f4f4f4;font:14px/1.7 -apple-system,"PingFang SC","Microsoft YaHei",sans-serif;color:#222;padding:16px}
h2{font-size:16px;margin:0 0 12px}
.card{background:#fff;border-radius:10px;padding:14px 16px;margin-bottom:12px;box-shadow:0 2px 8px rgba(0,0,0,.05)}
table{width:100%;border-collapse:collapse}
td{padding:6px 0;vertical-align:top;word-break:break-all}
td:first-child{width:130px;color:#888}
pre{background:#f7f7f7;border-radius:6px;padding:10px;overflow:auto;font-size:12px;margin:8px 0 0;white-space:pre-wrap;word-break:break-all}
.bad{color:#e03e2d}.good{color:#07c160}
</style>
</head>
<body>
<h2>USDT 通道自检</h2>

<div class="card">
<table>
<?php foreach ($rows as $r): ?>
<tr><td><?php echo h($r[0]); ?></td><td><?php echo h((string) $r[1]); ?></td></tr>
<?php endforeach; ?>
<tr><td>GET /config</td><td class="<?php echo strpos((string) $cfgCode, '有响应') !== false ? 'good' : 'bad'; ?>"><?php echo h((string) $cfgCode); ?></td></tr>
<tr><td>POST 下单探测</td><td class="<?php echo strpos((string) $postCode, 'HTTP') !== false ? 'good' : 'bad'; ?>"><?php echo h((string) $postCode); ?></td></tr>
</table>
<?php if ($cfgBody !== ''): ?>
<pre>config 响应：<?php echo h($cfgBody); ?></pre>
<?php endif; ?>
<?php if ($postBody !== ''): ?>
<pre>下单探测响应：<?php echo h($postBody); ?></pre>
<?php endif; ?>
</div>

<div class="card" style="color:#666;font-size:12.5px">
判读：<br>
· 「连不上」→ 服务器到 payusdt 这一跳不通（DNS / 防火墙 / 没外网），跟开关配置无关<br>
· 「HTTP 401 / 签名错误」→ 链路是通的，问题在密钥或 PID 写法<br>
· 「HTTP 200 / unsupported asset」→ 链路通，去 epusdt 后台把 Tron + USDT 打开、加钱包<br>
· config 有响应但下单连不上 → 多半是 POST 被拦，检查防火墙出站 443
</div>
</body>
</html>
