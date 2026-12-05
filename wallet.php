<?php
/* 我的钱包：余额 + 充值入口 + 充值记录
 * 不做密保卡验证（用户要求：点进去就能充值）
 */
declare(strict_types=1);
require __DIR__ . '/ui/inc.php';
require __DIR__ . '/ui/wallet.php';
wx_wtables();

$me  = wx_me();
$uid = wx_uid();
if (!$me) {
    header('Location: ./login.php');
    exit;
}

/* USDT 兜底对账：网关回调打不进内网时，靠这里主动查单补齐（最多查最近 5 笔未付 USDT 单） */
wx_usdt_sync_pending($uid);

$fen  = wx_bal_fen($uid);
$logs = wx_wlog_list($uid, 30);
$wds  = wx_wd_tables_ok() ? wx_wd_list($uid, 20) : [];

wx_page_start('我的钱包', 'me');

$tbl_ok = wx_wtables_ok();
if (!$tbl_ok) {
    echo '<div style="margin:12px;background:#FFF4E5;border:1px solid #FFD8A8;border-radius:10px;padding:14px 16px;'
       . 'font-size:12.5px;color:#8A5300;line-height:1.8">'
       . '<b>钱包还没装好</b><br>服务器不给自动建表，需要你在 phpMyAdmin 手动执行 <b>钱包建表.sql</b>，'
       . '执行完刷新这一页就好了（执行一次即可）'
       . '</div>';
}
?>
<div style="padding:14px 12px 0">
    <div style="background:#fff;border-radius:14px;padding:22px 18px 20px">
        <div style="font-size:13px;color:#8a8a8a;letter-spacing:.5px">钱包余额（元）</div>
        <div style="margin-top:8px;font-size:34px;font-weight:700;color:#111;line-height:1.15;letter-spacing:-.5px">
            ¥<?php echo wx_money($fen); ?>
        </div>
        <div style="margin-top:12px;font-size:11.5px;color:#b0b0b0;line-height:1.6">站内消费可直接用；要提走走闲鱼担保交易</div>
        <div style="display:flex;gap:10px;margin-top:16px">
            <a href="./withdraw.php" style="flex:1;text-align:center;background:#fff;border:1px solid #07C160;
               color:#07C160;font-size:14px;font-weight:600;text-decoration:none;padding:10px 0;border-radius:22px;line-height:1.2">提 现</a>
            <a href="./recharge.php" style="flex:1;text-align:center;background:#07C160;
               color:#fff;font-size:14px;font-weight:600;text-decoration:none;padding:10px 0;border-radius:22px;line-height:1.2">充 值</a>
        </div>
    </div>
</div>

<div class="wx-cells" style="margin-top:12px">
    <div class="wx-cell"><span class="lbl">充值记录</span><span class="val"><?php echo count($logs); ?> 笔</span></div>
    <div class="wx-cell"><span class="lbl">提现记录</span><span class="val"><?php echo count($wds); ?> 笔</span></div>
</div>

<?php if (!$logs): ?>
    <div style="padding:34px 16px;text-align:center;color:#a8a8a8;font-size:13px">还没有充值记录</div>
<?php else: ?>
    <div style="margin:8px 12px 14px;background:#fff;border-radius:12px;overflow:hidden">
        <?php foreach ($logs as $i => $r): ?>
            <?php
            $paid = ((int) $r['status']) === 1;
            $t    = (int) $r['created'];
            ?>
            <div style="display:flex;align-items:center;padding:13px 16px;<?php echo $i > 0 ? 'border-top:1px solid #F2F2F2' : ''; ?>">
                <div style="width:34px;height:34px;border-radius:8px;background:#F5F6F7;display:flex;align-items:center;
                            justify-content:center;font-size:15px;color:#8a8a8a;flex-shrink:0">充</div>
                <div style="flex:1;min-width:0;margin-left:12px">
                    <div style="font-size:15px;color:#111">余额充值</div>
                    <div style="margin-top:3px;font-size:11.5px;color:#a0a0a0">
                        <?php echo h($t ? date('Y-m-d H:i', $t) : '—'); ?> · <?php echo $paid ? '已到账' : '未支付'; ?>
                    </div>
                </div>
                <div style="flex-shrink:0;margin-left:10px;font-size:15.5px;font-weight:600;color:<?php echo $paid ? '#07C160' : '#999'; ?>">
                    <?php echo ($paid ? '+' : '') . '¥' . wx_money((int) $r['money_fen']); ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php if ($wds): ?>
<div style="margin:8px 12px 6px;font-size:12px;color:#999">提现记录</div>
<div style="margin:0 12px 14px;background:#fff;border-radius:12px;overflow:hidden">
    <?php foreach ($wds as $i => $r): $st = (int) $r['status']; $t = (int) $r['created']; ?>
        <div style="display:flex;align-items:center;padding:13px 16px;<?php echo $i > 0 ? 'border-top:1px solid #F2F2F2' : ''; ?>">
            <div style="width:34px;height:34px;border-radius:8px;background:#FFF3E8;display:flex;align-items:center;
                        justify-content:center;font-size:15px;color:#FF8A2B;flex-shrink:0">提</div>
            <div style="flex:1;min-width:0;margin-left:12px">
                <div style="font-size:15px;color:#111">提现到闲鱼 · ¥<?php echo wx_money((int) $r['net_fen']); ?></div>
                <div style="margin-top:3px;font-size:11.5px;color:#a0a0a0">
                    <?php echo $t ? h(date('Y-m-d H:i', $t)) : '—'; ?> · 扣款 ¥<?php echo wx_money((int) $r['money_fen']); ?>
                    （手续费 ¥<?php echo wx_money((int) $r['fee_fen']); ?>）
                </div>
            </div>
            <div style="flex-shrink:0;margin-left:10px;font-size:12.5px;font-weight:600;color:
                <?php echo $st === 0 ? '#FF7A18' : ($st === 1 ? '#07C160' : '#999'); ?>">
                <?php echo h(wx_wd_st_txt($st)); ?>
            </div>
        </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<div style="padding:0 16px 20px;text-align:center;color:#b0b0b0;font-size:11px;line-height:1.8">
    到账有延迟时，付完返回这一页刷新一下；一直没有就联系管理员按订单号核对
</div>
<?php wx_page_end(['tab' => 'me']); ?>
