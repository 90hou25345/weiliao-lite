<?php
/* 易支付 · 同步返回页（用户付完被跳回来看到的这一页）
 * 顺带把账记了：能确认金额就直接入账（异步通知可能比这一跳更慢，先到先入，幂等）。
 */
declare(strict_types=1);
require __DIR__ . '/ui/wallet.php';

$p   = $_GET;
$no  = isset($p['out_trade_no']) ? (string) $p['out_trade_no'] : '';
$res = wx_worder_settle($p);
$ok  = in_array($res['r'], ['ok', 'already'], true);

$bal = '';
if ($res['uid'] !== '') {
    $bal = wx_bal_str((string) $res['uid']);
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>支付结果</title>
<style>
body{margin:0;background:#ededed;font:15px/1.7 -apple-system,"Microsoft YaHei",sans-serif;color:#222;
     display:flex;align-items:center;justify-content:center;min-height:100vh;padding:24px;box-sizing:border-box}
.card{background:#fff;border-radius:14px;padding:26px 20px;max-width:340px;width:100%;text-align:center;
      box-shadow:0 6px 24px rgba(0,0,0,.06)}
.ico{font-size:44px;line-height:1;margin-bottom:10px}
.t{font-size:18px;font-weight:600;margin-bottom:6px}
.s{font-size:13px;color:#888;word-break:break-all;line-height:1.8}
.amt{font-size:26px;font-weight:700;color:#111;margin:6px 0 2px}
.btn{display:block;margin-top:18px;background:#07c160;color:#fff;text-decoration:none;border-radius:10px;
     height:44px;line-height:44px;font-size:16px}
.btn2{display:block;margin-top:10px;background:#f2f2f2;color:#666;text-decoration:none;border-radius:10px;
     height:42px;line-height:42px;font-size:15px}
</style>
</head>
<body>
<div class="card">
    <?php if ($ok): ?>
        <div class="ico">✅</div>
        <div class="t">充值成功</div>
        <?php if ($res['r'] === 'ok' && $res['fen'] > 0): ?>
            <div class="amt">+¥<?php echo wx_money((int) $res['fen']); ?></div>
        <?php endif; ?>
        <div class="s">
            <?php if ($bal !== ''): ?>当前余额 <b style="color:#07c160">¥<?php echo h($bal); ?></b><br><?php endif; ?>
            订单号 <?php echo h($no); ?>
        </div>
        <a class="btn" href="./wallet.php">回钱包</a>
    <?php else: ?>
        <div class="ico">⚠️</div>
        <div class="t">这笔还没确认到账</div>
        <div class="s">
            <?php
            $why = [
                'nomem'    => '没找到这个订单号，可能不是本站的充值单',
                'badsign'  => '签名校验没过，可能是支付密钥填错了',
                'badmoney' => '支付金额和订单金额对不上',
                'err'      => '入账时数据库报错',
            ];
            echo isset($why[$res['r']]) ? h($why[$res['r']]) : '支付状态还没确认';
            ?><br>
            订单号 <?php echo h($no); ?><br>
            如果钱已经扣了，稍等几秒刷新这一页；一直没有就联系管理员按订单号核对
        </div>
        <a class="btn" href="./recharge.php">回充值页</a>
        <a class="btn2" href="./wallet.php">回钱包</a>
    <?php endif; ?>
</div>
</body>
</html>
