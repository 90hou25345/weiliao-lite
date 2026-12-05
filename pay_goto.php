<?php
/* 充值下单 + 跳转易支付（对应总站的 api/vey_recharge.php + user/pay_goto.php 两步）
 * 入参(POST)：money(元) type(alipay|wxpay|sqbpay)  —— 收钱吧的通道名是 sqbpay
 * 校验通过就建充值单，直接把易支付的下单表单吐出来自动提交。
 */
declare(strict_types=1);
require __DIR__ . '/ui/inc.php';
require __DIR__ . '/ui/wallet.php';
wx_wtables();

$me = wx_me();
if (!$me) {
    header('Location: ./login.php');
    exit;
}
$uid = wx_uid();

$money = isset($_POST['money']) ? (float) $_POST['money'] : 0.0;
$type  = isset($_POST['type']) ? trim((string) $_POST['type']) : '';
$err   = '';

$chs = wx_pay_channels();
$ok_type = in_array($type, ['alipay', 'wxpay', 'sqbpay'], true) && !empty($chs[$type]);

if (!wx_wtables_ok()) {
    $err = '钱包表还没建：先在 phpMyAdmin 执行「钱包建表.sql」再来充值';
} elseif (!$ok_type) {
    $err = '这个支付方式没开通';
} elseif ($money < 1) {
    $err = '单笔最低充值 1 元';
} elseif ($money > 1000) {
    $err = '单笔最高充值 1000 元';
} elseif (!wx_pay_ready()) {
    $err = '支付还没配好：后台「支付配置」里易支付 PID / KEY / 网关地址要填全';
}

$fen = (int) round($money * 100);
$form = '';
$no   = '';

if ($err === '') {
    $r = wx_worder_new($uid, $fen, $type);
    if (!$r['ok']) {
        $err = $r['err'];
    } else {
        $no = $r['no'];
        $u  = wx_epay_urls();
        $form = wx_pay_form($no, '钱包充值 ' . wx_money($fen) . ' 元', wx_money($fen), $u['notify'], $u['return'], $type);
        if ($form === '') {
            $err = '生成支付表单失败，检查后台「支付配置」开关';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,maximum-scale=1,user-scalable=no">
<title>正在跳转支付</title>
<style>
body{margin:0;background:#ededed;font:15px/1.7 -apple-system,BlinkMacSystemFont,"PingFang SC","Microsoft YaHei",sans-serif;
color:#222;display:flex;align-items:center;justify-content:center;min-height:100vh;padding:20px;box-sizing:border-box}
.card{background:#fff;border-radius:14px;padding:26px 20px;max-width:340px;width:100%;text-align:center;
box-shadow:0 6px 24px rgba(0,0,0,.06)}
.ico{font-size:38px;line-height:1;margin-bottom:10px}
.t{font-size:17px;font-weight:600;margin-bottom:8px}
.s{font-size:13px;color:#888;word-break:break-all;line-height:1.7}
.btn{display:block;margin-top:18px;background:#07c160;color:#fff;text-decoration:none;border-radius:10px;height:44px;line-height:44px;font-size:16px}
</style>
</head>
<body>
<div class="card">
<?php if ($err !== ''): ?>
    <div class="ico">⚠️</div>
    <div class="t">没能发起支付</div>
    <div class="s"><?php echo h($err); ?></div>
    <a class="btn" href="./recharge.php">返回充值</a>
<?php else: ?>
    <div class="ico">💳</div>
    <div class="t">正在跳转支付…</div>
    <div class="s">订单号 <?php echo h($no); ?><br>金额 ¥<?php echo wx_money($fen); ?> · <?php echo h($type); ?><br>
        没反应就点下面的按钮回充值页重来</div>
    <?php echo $form; ?>
    <a class="btn" href="./wallet.php">回钱包看看</a>
<?php endif; ?>
</div>
</body>
</html>
