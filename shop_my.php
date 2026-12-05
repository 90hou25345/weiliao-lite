<?php
/* 我的集市 —— 我发布的 / 我买到的 / 我卖出的（发货、确认收货、取消、下架都在这） */
declare(strict_types=1);
require __DIR__ . '/ui/inc.php';
require __DIR__ . '/ui/shop.php';
wx_shop_tables();

$me = wx_me();
if (!$me) {
    header('Location: ./login.php');
    exit;
}
$uid = wx_uid();
$tbl = wx_shop_tables_ok();

/* ---- 操作 ---- */
$code = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $tbl) {
    $act = isset($_POST['act']) ? (string) $_POST['act'] : '';
    $no  = isset($_POST['no']) ? (string) $_POST['no'] : '';
    if ($act === 'ship') {
        $r = wx_shop_ship($no, $uid, (string) ($_POST['kdgs'] ?? ''), (string) ($_POST['ydh'] ?? ''));
    } elseif ($act === 'confirm') {
        $r = wx_shop_confirm($no, $uid);
    } elseif ($act === 'cancel') {
        $r = wx_shop_cancel($no, $uid);
    } elseif ($act === 'off') {
        $gid = (int) ($_POST['gid'] ?? 0);
        $r = wx_shop_off($gid, $uid)
            ? ['ok' => true, 'msg' => '已下架']
            : ['ok' => false, 'msg' => '下架失败（可能已经卖掉了）'];
    } else {
        $r = ['ok' => false, 'msg' => '不认识的操作'];
    }
    $code = $r['ok'] ? 'ok' : 'bad';
}

$buys   = $tbl ? wx_shop_orders($uid, 'buyer', 40) : [];
$sells  = $tbl ? wx_shop_orders($uid, 'seller', 40) : [];
$mine   = $tbl ? wx_shop_mine($uid, 40) : [];
$okno   = isset($_GET['ok']) ? (string) $_GET['ok'] : '';

/* 进来先把发货超期、买家一直不管的单结掉 —— 卖家点开这一页就能拿到钱 */
$acDone = $tbl ? wx_shop_ac_run() : 0;
if ($acDone > 0) {
    $buys  = wx_shop_orders($uid, 'buyer', 40);
    $sells = wx_shop_orders($uid, 'seller', 40);
}

wx_page_start('我的集市', 'me', ['right' => '<a href="./shop.php" style="display:inline-block;background:#FF6B00;color:#fff;'
    . 'font-size:12.5px;font-weight:600;text-decoration:none;padding:6px 14px;border-radius:15px;line-height:1.2">去集市</a>']);
?>
<?php if (!$tbl): ?>
    <div style="margin:12px;background:#FFF4E5;border:1px solid #FFD8A8;border-radius:10px;padding:14px 16px;
                font-size:12.5px;color:#8A5300;line-height:1.8">
        <b>集市还没装好</b><br>先在 phpMyAdmin 执行 <b>LAN钱包建表.sql</b>
    </div>
<?php else: ?>

<?php if ($okno !== ''): ?>
    <div style="margin:12px;background:#EDFBF2;border:1px solid #B7EBC9;border-radius:10px;padding:12px 14px;
                font-size:13px;color:#0B7A43;line-height:1.8">
        下单成功，钱已托管在平台（等卖家发货）<br><span style="font-size:11.5px;color:#5c8f72">订单号 <?php echo h($okno); ?></span>
    </div>
<?php endif; ?>

<?php if ($code === 'ok'): ?>
    <div style="margin:12px;background:#EDFBF2;border:1px solid #B7EBC9;border-radius:10px;padding:11px 14px;font-size:13px;color:#0B7A43">操作成功</div>
<?php elseif ($code === 'bad'): ?>
    <div style="margin:12px;background:#FDECEC;border:1px solid #F5C2C2;border-radius:10px;padding:11px 14px;font-size:13px;color:#C4382F">
        没成功。可能是状态已经变了，刷新再看一眼
    </div>
<?php endif; ?>

<?php if ($acDone > 0): ?>
    <div style="margin:12px;background:#EDFBF2;border:1px solid #B7EBC9;border-radius:10px;padding:11px 14px;
                font-size:12.5px;color:#0B7A43;line-height:1.8">
        有 <?php echo (int) $acDone; ?> 笔发货超期还没人确认的订单，已自动确认收货<br>
        <span style="font-size:11px;color:#5c8f72">钱已打进卖家余额，不用再等了</span>
    </div>
<?php endif; ?>

<div class="wx-cells" style="margin-top:10px">
    <div class="wx-cell"><span class="lbl">我买到的</span><span class="val"><?php echo count($buys); ?> 单</span></div>
</div>

<?php if (!$buys): ?>
    <div style="padding:26px 16px;text-align:center;color:#a8a8a8;font-size:13px">还没买过东西</div>
<?php else: ?>
    <?php foreach ($buys as $o): ?>
        <?php
        $st   = (int) $o['status'];
        $amt  = wx_money((int) $o['price_fen']);
        $cTxt = ['1' => '#F5A623', '2' => '#3B82F6', '4' => '#07C160', '5' => '#999'][(string) $st] ?? '#999';
        ?>
        <div style="margin:8px 12px 0;background:#fff;border-radius:12px;padding:13px 15px">
            <div style="display:flex;align-items:center;justify-content:space-between;gap:8px">
                <a href="./shop_detail.php?id=<?php echo (int) $o['goods_id']; ?>" style="flex:1;min-width:0;font-size:14.5px;
                   color:#111;font-weight:600;text-decoration:none;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">
                    <?php echo h((string) $o['title']); ?>
                </a>
                <span style="flex:none;font-size:11.5px;color:#fff;background:<?php echo $cTxt; ?>;padding:2px 8px;border-radius:9px">
                    <?php echo h(wx_shop_st_txt($st)); ?>
                </span>
            </div>
            <div style="margin-top:7px;font-size:12px;color:#8a8a8a;line-height:1.8">
                卖家 <?php echo h((string) $o['seller']); ?> · ¥<b style="color:#FF5A1F"><?php echo $amt; ?></b><br>
                单号 <?php echo h((string) $o['no']); ?> · <?php echo h(date('Y-m-d H:i', (int) $o['created'])); ?>
                <?php if ((string) $o['ydh'] !== ''): ?><br>快递 <?php echo h((string) $o['kdgs']); ?> <?php echo h((string) $o['ydh']); ?><?php endif; ?>
                <?php if ($st === 2 && (int) $o['ship_time'] > 0): ?>
                    <br><span style="color:#FF7A18"><?php echo h(wx_shop_ac_txt($o)); ?>，到点钱自动打给卖家</span>
                <?php endif; ?>
                <?php if ($st === 1): $lt = wx_shop_late_txt($o); if ($lt !== ''): ?>
                    <br><span style="color:#FF7A18"><?php echo h($lt); ?></span>
                <?php endif; endif; ?>
            </div>
            <?php if ($st === 2 || $st === 1): ?>
                <div style="display:flex;gap:10px;margin-top:11px">
                    <a href="./shop_chat.php?g=<?php echo (int) $o['goods_id']; ?>"
                       style="flex:1;text-align:center;border:1px solid #07C160;background:#fff;color:#07C160;
                              font-size:14px;padding:9px 0;border-radius:8px;text-decoration:none;box-sizing:border-box">联系卖家</a>
                    <?php if ($st === 2): ?>
                        <form method="post" style="flex:1;margin:0" onsubmit="return confirm('确认收到货了？确认后钱会打给卖家，不能撤回');">
                            <input type="hidden" name="act" value="confirm">
                            <input type="hidden" name="no" value="<?php echo h((string) $o['no']); ?>">
                            <button type="submit" style="width:100%;border:0;background:#07C160;color:#fff;font-size:14px;
                                    padding:9px 0;border-radius:8px">确认收货</button>
                        </form>
                    <?php endif; ?>
                    <form method="post" style="flex:1;margin:0" onsubmit="return confirm('取消这一单？钱会退回你的钱包');">
                        <input type="hidden" name="act" value="cancel">
                        <input type="hidden" name="no" value="<?php echo h((string) $o['no']); ?>">
                        <button type="submit" style="width:100%;border:1px solid #DCDCDC;background:#fff;color:#666;
                                font-size:14px;padding:9px 0;border-radius:8px">取消订单</button>
                    </form>
                </div>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
<?php endif; ?>

<div class="wx-cells" style="margin-top:14px">
    <div class="wx-cell"><span class="lbl">我卖出的</span><span class="val"><?php echo count($sells); ?> 单</span></div>
</div>

<?php if (!$sells): ?>
    <div style="padding:26px 16px;text-align:center;color:#a8a8a8;font-size:13px">还没卖出过东西</div>
<?php else: ?>
    <?php foreach ($sells as $o): ?>
        <?php
        $st   = (int) $o['status'];
        $amt  = wx_money((int) $o['price_fen']);
        $cTxt = ['1' => '#F5A623', '2' => '#3B82F6', '4' => '#07C160', '5' => '#999'][(string) $st] ?? '#999';
        ?>
        <div style="margin:8px 12px 0;background:#fff;border-radius:12px;padding:13px 15px">
            <div style="display:flex;align-items:center;justify-content:space-between;gap:8px">
                <span style="flex:1;min-width:0;font-size:14.5px;color:#111;font-weight:600;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">
                    <?php echo h((string) $o['title']); ?>
                </span>
                <span style="flex:none;font-size:11.5px;color:#fff;background:<?php echo $cTxt; ?>;padding:2px 8px;border-radius:9px">
                    <?php echo h(wx_shop_st_txt($st)); ?>
                </span>
            </div>
            <div style="margin-top:7px;font-size:12px;color:#8a8a8a;line-height:1.8">
                买家 <?php echo h((string) $o['buyer']); ?> · ¥<b style="color:#FF5A1F"><?php echo $amt; ?></b><br>
                <?php if ($st === 1 || $st === 2): ?>
                    收货：<?php echo h((string) $o['xm']); ?> <?php echo h((string) $o['tel']); ?><br>
                    地址：<?php echo h((string) $o['dz']); ?>
                    <?php if (trim((string) $o['ly']) !== ''): ?><br>留言：<?php echo h((string) $o['ly']); ?><?php endif; ?>
                <?php endif; ?>
                <?php if ($st === 2 && (int) $o['ship_time'] > 0): ?>
                    <br>发货 <?php echo h(date('Y-m-d H:i', (int) $o['ship_time'])); ?>
                    <?php if ((string) $o['ydh'] !== ''): ?> · <?php echo h((string) $o['kdgs']); ?> <?php echo h((string) $o['ydh']); ?><?php endif; ?>
                    <br><span style="color:#FF7A18"><?php echo h(wx_shop_ac_txt($o)); ?>，钱自动到你余额</span>
                <?php endif; ?>
                <?php if ($st === 1): $lt = wx_shop_late_txt($o); if ($lt !== ''): ?>
                    <br><span style="color:#FF5A1F"><?php echo h($lt); ?>，请尽快发货</span>
                <?php endif; endif; ?>
            </div>
            <?php if ($st === 1 || $st === 2): ?>
                <div style="display:flex;gap:10px;margin-top:11px">
                    <?php if ($st === 1): ?>
                        <form method="post" style="flex:1;margin:0" onsubmit="return shipAsk(this)">
                            <input type="hidden" name="act" value="ship">
                            <input type="hidden" name="no" value="<?php echo h((string) $o['no']); ?>">
                            <input type="hidden" name="kdgs" value="">
                            <input type="hidden" name="ydh" value="">
                            <button type="submit" style="width:100%;border:0;background:#07C160;color:#fff;font-size:14px;
                                    padding:9px 0;border-radius:8px">发货（填快递公司 + 单号）</button>
                        </form>
                    <?php endif; ?>
                    <a href="./shop_chat.php?g=<?php echo (int) $o['goods_id']; ?>&u=<?php echo rawurlencode((string) $o['buyer']); ?>"
                       style="flex:0 0 32%;text-align:center;border:1px solid #07C160;background:#fff;color:#07C160;
                              font-size:14px;padding:9px 0;border-radius:8px;text-decoration:none;box-sizing:border-box">联系买家</a>
                </div>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
<?php endif; ?>

<div class="wx-cells" style="margin-top:14px">
    <div class="wx-cell"><span class="lbl">我发布的</span><span class="val"><?php echo count($mine); ?> 件</span></div>
</div>

<?php if (!$mine): ?>
    <div style="padding:26px 16px 8px;text-align:center;color:#a8a8a8;font-size:13px">还没发布过东西</div>
<?php else: ?>
    <?php foreach ($mine as $g): ?>
        <?php
        $st   = (int) $g['status'];
        $txt  = ['0' => '在售', '1' => '已售出', '2' => '已下架'][(string) $st] ?? '未知';
        $col  = ['0' => '#07C160', '1' => '#999', '2' => '#999'][(string) $st] ?? '#999';
        ?>
        <div style="margin:8px 12px 0;background:#fff;border-radius:12px;padding:13px 15px;display:flex;gap:11px;align-items:center">
            <div style="width:56px;height:56px;border-radius:9px;background:#F2F3F5;flex:none;overflow:hidden">
                <?php $im = wx_shop_imgs($g['imgs'] ?? '', 1); ?>
                <?php if ($im): ?>
                    <img src="<?php echo h($im[0]); ?>" alt="" style="width:100%;height:100%;object-fit:cover">
                <?php else: ?>
                    <div style="width:100%;height:100%;background:linear-gradient(135deg,#8ED96F,#07A65A);color:#fff;
                                display:flex;align-items:center;justify-content:center;font-size:18px;font-weight:600">
                        <?php echo h(mb_substr((string) $g['title'], 0, 1, 'UTF-8')); ?>
                    </div>
                <?php endif; ?>
            </div>
            <div style="flex:1;min-width:0">
                <a href="./shop_detail.php?id=<?php echo (int) $g['id']; ?>" style="font-size:14.5px;color:#111;font-weight:600;
                   text-decoration:none;display:block;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">
                    <?php echo h((string) $g['title']); ?>
                </a>
                <div style="margin-top:6px;font-size:12px;color:#8a8a8a">
                    ¥<b style="color:#FF5A1F"><?php echo wx_money((int) $g['price_fen']); ?></b>
                    · <span style="color:<?php echo $col; ?>"><?php echo $txt; ?></span>
                    · 浏览 <?php echo (int) $g['views']; ?>
                </div>
            </div>
            <a href="./shop_chat.php?g=<?php echo (int) $g['id']; ?>"
               style="flex:none;border:1px solid #07C160;background:#fff;color:#07C160;font-size:12.5px;
                      padding:7px 10px;border-radius:7px;text-decoration:none">留言</a>
            <?php if ($st === 0): ?>
                <form method="post" style="margin:0;flex:none" onsubmit="return confirm('下架这件？下架后别人看不到，随时能重新发布');">
                    <input type="hidden" name="act" value="off">
                    <input type="hidden" name="gid" value="<?php echo (int) $g['id']; ?>">
                    <button type="submit" style="border:1px solid #DCDCDC;background:#fff;color:#666;font-size:12.5px;
                            padding:7px 11px;border-radius:7px">下架</button>
                </form>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
<?php endif; ?>

<div style="padding:18px 12px 24px">
    <a href="./shop_post.php" style="display:block;text-align:center;background:#07C160;color:#fff;text-decoration:none;
       font-size:16px;font-weight:600;padding:13px 0;border-radius:24px;letter-spacing:1px">再发布一件</a>
</div>
<?php endif; ?>

<script>
function shipAsk(f){
    var k = prompt('快递公司（例：顺丰 / 中通 / 圆通）');
    if (!k) { return false; }
    var d = prompt('快递单号');
    if (!d) { return false; }
    f.kdgs.value = k;
    f.ydh.value = d;
    return true;
}
</script>

<?php wx_page_end(['tab' => 'me']); ?>
