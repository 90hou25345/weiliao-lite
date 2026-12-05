<?php
/* 后台 · 易支付测试下单
 * 用 0.01 元走一遍真实网关：能跳到支付页就说明 网关/PID/KEY 都是对的。
 * 回来时看 pay_return.php 那页的提示，服务端到账看 pay_notify.php。
 */
$iteace = "1";
if (is_file("../config.php")) {
    include "../config.php";
}
include "../api/wz.php";
if ($userdlzt == 0) {
    header("location: ./login.php");
    exit;
}
if ($user_zh == $glyadmin) {
    if ($user_passid != $passid) {
        exit("<script language=\"JavaScript\">;alert(\"账号信息异常,请重新登录!\");location.href=\"./login.php\";</script>;");
    }
} else {
    exit("<script language=\"JavaScript\">;alert(\"没有权限!\");location.href=\"../index.php\";</script>;");
}

require __DIR__ . '/../ui/pay.php';

$root  = ((isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http') . '://'
    . (isset($_SERVER['HTTP_HOST']) ? (string) $_SERVER['HTTP_HOST'] : 'localhost');
$ready = wx_pay_ready();
$cfg   = wx_pay_cfg();
$ch    = wx_pay_channels();
$no    = 'TEST' . date('YmdHis') . mt_rand(1000, 9999);
$chTx  = [];
foreach (['alipay' => '支付宝', 'sqbpay' => '收钱吧', 'wxpay' => '微信', 'usdt' => 'USDT'] as $k => $nm) {
    if ($ch[$k]) {
        $chTx[] = $nm;
    }
}
$chTx = $chTx ? implode(' / ', $chTx) : '四个开关全关着（谁也用不了）';

/* ---- 下单诊断：真的往网关 POST 一次，把网关的回应原样显示出来 ---- */
$diag     = isset($_GET['diag']) ? (string) $_GET['diag'] : '';
$diag_out = null;
if ($diag !== '' && $ready) {
    $dtype = in_array($diag, ['alipay', 'wxpay', 'sqbpay'], true) ? $diag : 'sqbpay';
    $no2   = 'DIAG' . date('YmdHis') . mt_rand(1000, 9999);
    $p2    = wx_pay_params($no2, '诊断订单', '0.01', $root . '/pay_notify.php', $root . '/pay_return.php', $dtype);
    $act   = rtrim((string) $cfg['yzf_url'], '/') . '/submit.php';
    $post  = http_build_query($p2);
    $http  = 0;
    $loc   = '';
    $body  = '';
    $cerr  = '';
    if (function_exists('curl_init')) {
        $curl = curl_init($act);
        curl_setopt_array($curl, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $post,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER         => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT        => 12,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
        ]);
        $raw = curl_exec($curl);
        if ($raw === false) {
            $cerr = curl_error($curl);
        }
        $http = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $hsz  = (int) curl_getinfo($curl, CURLINFO_HEADER_SIZE);
        if (is_string($raw)) {
            $body = substr($raw, $hsz);
            $head = substr($raw, 0, $hsz);
            if (preg_match('/^Location:\s*(.+)$/mi', $head, $m)) {
                $loc = trim($m[1]);
            }
        }
        curl_close($curl);
    } else {
        $ctx  = stream_context_create(['http' => [
            'method'  => 'POST',
            'header'  => "Content-Type: application/x-www-form-urlencoded\r\n",
            'content' => $post,
            'timeout' => 12,
            'ignore_errors' => true,
        ]]);
        $body = @file_get_contents($act, false, $ctx);
        if ($body === false) {
            $cerr = '请求失败（可能是 allow_url_fopen 关了）';
        }
        if (!empty($http_response_header)) {
            foreach ($http_response_header as $hh) {
                if (preg_match('/^Location:\s*(.+)$/i', $hh, $m)) {
                    $loc = trim($m[1]);
                }
                if (preg_match('#HTTP/\S+\s+(\d{3})#', $hh, $m2)) {
                    $http = (int) $m2[1];
                }
            }
        }
    }
    $diag_out = [
        'type' => $dtype,
        'url'  => $act,
        'http' => $http,
        'loc'  => $loc,
        'body' => mb_substr((string) $body, 0, 1200),
        'err'  => $cerr,
        'post' => $post,
    ];
}
?><!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>支付测试</title>
<style>
body{margin:0;background:#f4f6f9;font:14px/1.7 -apple-system,"Microsoft YaHei",sans-serif;color:#222;padding:24px}
.card{background:#fff;border-radius:10px;padding:18px;max-width:520px;margin:0 auto;box-shadow:0 1px 3px rgba(0,0,0,.06)}
.t{font-size:16px;font-weight:600;margin-bottom:10px}
.s{font-size:13px;color:#888;word-break:break-all}
.bad{color:#C4382F}
a{color:#16B364}
</style>
</head>
<body>
<div class="card">
    <div class="t">易支付测试下单（0.01 元）</div>
    <?php if (!$ready): ?>
        <div class="bad">还没配齐：支付类型要是「易支付接口」，并且支付ID、支付KEY、支付网关都不能空。</div>
        <p><a href="./payset.php">去「支付配置」补上</a></p>
    <?php elseif ($chTx === '四个开关全关着（谁也用不了）'): ?>
        <div class="bad">四个支付开关全关着，先至少打开一个再测。</div>
        <p><a href="./payset.php">去「支付配置」开一个</a></p>
    <?php else: ?>
        <div class="s">网关：<?php echo htmlspecialchars((string) $cfg['yzf_url'], ENT_QUOTES, 'UTF-8'); ?><br>
            支付ID：<?php echo htmlspecialchars((string) $cfg['yzf_id'], ENT_QUOTES, 'UTF-8'); ?><br>
            已开通道：<?php echo htmlspecialchars($chTx, ENT_QUOTES, 'UTF-8'); ?><br>
            订单号：<?php echo htmlspecialchars($no, ENT_QUOTES, 'UTF-8'); ?><br>
            通知地址：<?php echo htmlspecialchars($root . '/pay_notify.php', ENT_QUOTES, 'UTF-8'); ?><br>
            返回地址：<?php echo htmlspecialchars($root . '/pay_return.php', ENT_QUOTES, 'UTF-8'); ?></div>
        <p class="s">马上会跳到支付页；付 0.01 元后回来看结果。</p>
        <?php echo wx_pay_form($no, '测试订单', '0.01', $root . '/pay_notify.php', $root . '/pay_return.php'); ?>
        <p class="s" style="margin-top:16px">下面三个按钮不会跳转，直接问网关“这一单你能不能建”，失败时把网关的原话显示出来：</p>
        <p><a href="./paytest.php?diag=alipay">诊断 支付宝</a> ·
           <a href="./paytest.php?diag=wxpay">诊断 微信</a> ·
           <a href="./paytest.php?diag=sqbpay">诊断 收钱吧</a></p>
    <?php endif; ?>
    <p><a href="./payset.php">返回支付配置</a></p>
</div>

<?php if ($diag_out): ?>
<div class="card" style="margin-top:14px">
    <div class="t">下单诊断 · <?php echo htmlspecialchars($diag_out['type'], ENT_QUOTES, 'UTF-8'); ?></div>
    <div class="s">
        网关：<?php echo htmlspecialchars($diag_out['url'], ENT_QUOTES, 'UTF-8'); ?><br>
        HTTP 状态：<?php echo (int) $diag_out['http']; ?>
        <?php if ($diag_out['loc'] !== ''): ?><br>跳转地址：<?php echo htmlspecialchars($diag_out['loc'], ENT_QUOTES, 'UTF-8'); ?><?php endif; ?>
        <?php if ($diag_out['err'] !== ''): ?><br><span class="bad">错误：<?php echo htmlspecialchars($diag_out['err'], ENT_QUOTES, 'UTF-8'); ?></span><?php endif; ?>
    </div>
    <div class="t" style="font-size:13px;margin-top:14px">网关原话</div>
    <pre style="background:#f7f8fa;border-radius:8px;padding:10px;font-size:11px;line-height:1.6;max-height:280px;overflow:auto;white-space:pre-wrap;word-break:break-all"><?php echo htmlspecialchars($diag_out['body'], ENT_QUOTES, 'UTF-8'); ?></pre>
    <div class="t" style="font-size:13px;margin-top:14px">我们发出去的参数</div>
    <pre style="background:#f7f8fa;border-radius:8px;padding:10px;font-size:11px;line-height:1.6;max-height:220px;overflow:auto;white-space:pre-wrap;word-break:break-all"><?php echo htmlspecialchars($diag_out['post'], ENT_QUOTES, 'UTF-8'); ?></pre>
    <p class="s">诊断单是 0.01 元建的真单，不付钱就让它自己过期（几分钟），不用管。</p>
</div>
<?php endif; ?>
</body>
</html>

