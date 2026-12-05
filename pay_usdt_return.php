<?php
/* 充值 · USDT 支付完成回跳页（redirect_url 指到这里）
 * 网关回调是服务器到服务器，LAN 站没对公网开放时打不进来，
 * 所以用户从收银台点「我已完成支付」回到这里时，主动查一次单，成功的当场入账。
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
$no  = isset($_GET['no']) ? trim((string) $_GET['no']) : '';

$msg = '正在确认支付结果…';
$ok  = false;

if ($no !== '') {
    $row = wx_worder_get($no);
    if ($row && (string) $row['uid'] === (string) $uid) {
        if ((int) $row['status'] === 1) {
            $ok  = true;
            $msg = '已到账，余额已增加 ' . wx_money((int) $row['money_fen']) . ' 元';
        } else {
            $tid = (string) ($row['trade_no'] ?? '');
            $st  = $tid !== '' ? wx_usdt_status($tid) : 0;
            if ($st === 2) {
                $res = wx_worder_paid($no, $tid);
                if ($res['r'] === 'ok' || $res['r'] === 'already') {
                    $ok  = true;
                    $msg = '已到账，余额已增加 ' . wx_money((int) $row['money_fen']) . ' 元';
                    wx_pay_log('USDT 回跳查单入账 no=' . $no . ' trade=' . $tid);
                } else {
                    $msg = '查到已支付，但入账失败（' . $res['r'] . '），请联系站长';
                }
            } elseif ($st === 3) {
                $msg = '这笔 USDT 单已过期，钱如果已经转了，请联系站长人工补单';
            } elseif ($st === 1) {
                $msg = '链上还没确认到账，等 1~3 分钟再来钱包页刷新一下就会自动补上';
            } else {
                $msg = '暂时没查到支付结果，稍后回钱包页刷新，会自动对账补齐';
            }
        }
    } else {
        $msg = '没找到这笔充值单，回钱包看看余额';
    }
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,maximum-scale=1,user-scalable=no">
<title>支付结果</title>
<style>
body{margin:0;background:#ededed;font:15px/1.7 -apple-system,BlinkMacSystemFont,"PingFang SC","Microsoft YaHei",sans-serif;
color:#222;display:flex;align-items:center;justify-content:center;min-height:100vh;padding:20px;box-sizing:border-box}
.card{background:#fff;border-radius:14px;padding:26px 20px;max-width:340px;width:100%;text-align:center;
box-shadow:0 6px 24px rgba(0,0,0,.06)}
.ico{font-size:38px;line-height:1;margin-bottom:10px}
.t{font-size:17px;font-weight:600;margin-bottom:8px}
.s{font-size:13px;color:#888;line-height:1.8}
.btn{display:block;margin-top:18px;background:#07c160;color:#fff;text-decoration:none;border-radius:10px;height:44px;line-height:44px;font-size:16px}
.btn2{display:block;margin-top:10px;color:#07c160;text-decoration:none;font-size:13px}
</style>
</head>
<body>
<div class="card">
    <div class="ico"><?php echo $ok ? '✅' : '⏳'; ?></div>
    <div class="t"><?php echo $ok ? '充值成功' : '支付结果确认中'; ?></div>
    <div class="s"><?php echo h($msg); ?></div>
    <a class="btn" href="./wallet.php">回钱包</a>
    <a class="btn2" href="./recharge.php">继续充值</a>
</div>
</body>
</html>
