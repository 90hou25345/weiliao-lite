<?php
/* 易支付 · 异步通知（服务器到服务器）
 * 易支付要求拿到 "success" 纯文本才算通知成功，否则会重试。
 * 业务：按 out_trade_no 找充值单 wx_worder → 幂等入账（重复通知不会重复加钱）。
 * 金额对不上、验签对不上且金额也对不上，一律 "fail"。
 * 日志在 upload/wx_pay.log。
 */
declare(strict_types=1);

require __DIR__ . '/ui/wallet.php';

/* 有些网关用 POST 通知，这里把 POST 并进 $_GET 再验签 */
$p = $_GET;
if (!empty($_POST)) {
    foreach ($_POST as $k => $v) {
        if (!isset($p[$k])) {
            $p[$k] = $v;
        }
    }
}

$no  = isset($p['out_trade_no']) ? (string) $p['out_trade_no'] : '';
$log = 'NOTIFY no=' . $no . ' money=' . (isset($p['money']) ? (string) $p['money'] : '') . ' raw=' . json_encode($p, JSON_UNESCAPED_UNICODE);

$res = wx_worder_settle($p);

switch ($res['r']) {
    case 'ok':
        wx_pay_log($log . ' 入账 +' . wx_money((int) $res['fen']));
        exit('success');
    case 'already':
        wx_pay_log($log . ' 已入账过，幂等回 success');
        exit('success');
    case 'nomem':
        wx_pay_log($log . ' 单号不存在（不是本站的钱包充值单），回 fail');
        exit('fail');
    case 'badsign':
        wx_pay_log($log . ' 验签失败，回 fail');
        exit('fail');
    case 'badmoney':
        wx_pay_log($log . ' 金额不符，回 fail');
        exit('fail');
    default:
        wx_pay_log($log . ' 入账失败(' . $res['r'] . ')，回 fail 让网关重试');
        exit('fail');
}
