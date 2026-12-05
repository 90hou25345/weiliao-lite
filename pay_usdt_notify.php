<?php
/* 充值 · USDT(TRC20) 异步回调（epusdt / GMPay 2.0）
 *
 * 网关行为：付款到账后向 notify_url POST 一段 JSON：
 *   {pid, trade_id, order_id, amount, actual_amount, receive_address, token,
 *    block_transaction_id, status, signature}
 *   签名 = HMAC-SHA256(去 signature 的裸串, API Key 的 secret_key)
 *   要求响应体是 ok 或 success（大小写不敏感），否则会按后台配置重试。
 *
 * 入账逻辑直接复用 wx_worder_paid()：靠 `UPDATE ... WHERE status=0` 做幂等，
 * 网关重复回调不会重复加钱。日志在 upload/wx_pay.log。
 */
declare(strict_types=1);

require __DIR__ . '/ui/wallet.php';

$raw = file_get_contents('php://input');
$p   = [];
if (is_string($raw) && trim($raw) !== '') {
    $j = json_decode($raw, true);
    if (is_array($j)) {
        $p = $j;
    }
}
if (!$p && !empty($_POST)) {
    $p = $_POST;
}

$log   = 'USDT NOTIFY raw=' . mb_substr(is_string($raw) ? $raw : '', 0, 600);
$u     = wx_usdt_cfg();
$no    = isset($p['order_id']) ? trim((string) $p['order_id']) : '';
$trade = isset($p['trade_id']) ? trim((string) $p['trade_id']) : '';

if ($u['secret'] === '') {
    wx_pay_log($log . ' 网关密钥没配，回 fail');
    http_response_code(500);
    exit('fail');
}

/* 验签：拿收到的字段原样重算，排除 signature */
$sig  = isset($p['signature']) ? strtolower(trim((string) $p['signature'])) : '';
$calc = wx_usdt_sign($p, $u['secret']);
if ($sig === '' || !hash_equals($calc, $sig)) {
    wx_pay_log($log . ' 验签失败 calc=' . $calc . ' 回 fail');
    http_response_code(400);
    exit('fail');
}

$status = isset($p['status']) ? (int) $p['status'] : 0;
if ($status !== 2) {
    // 等待支付 / 已过期 这类状态也回 success，别让网关白重试
    wx_pay_log($log . ' 非成功状态 status=' . $status . '，回 success');
    exit('success');
}

$row = wx_worder_get($no);
if (!$row) {
    wx_pay_log($log . ' 单号不在本站（order_id=' . $no . '），回 fail');
    exit('fail');
}

/* 金额核对：网关回的是法币金额（元），换算成分跟单子比 */
$cb_fen = isset($p['amount']) ? (int) round(((float) $p['amount']) * 100) : -1;
if ($cb_fen >= 0 && $cb_fen !== (int) $row['money_fen']) {
    wx_pay_log($log . ' 金额不符 db=' . $row['money_fen'] . ' cb=' . $cb_fen . '，回 fail');
    exit('fail');
}

$res = wx_worder_paid($no, $trade);
wx_pay_log($log . ' 入账结果=' . $res['r'] . ' fen=' . (int) $res['fen']);

if ($res['r'] === 'ok' || $res['r'] === 'already') {
    exit('success');
}
exit('fail');
