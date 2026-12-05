<?php
/* 集市中心 —— 商品详情 + 担保下单 */
declare(strict_types=1);
require __DIR__ . '/ui/inc.php';
require __DIR__ . '/ui/shop.php';
wx_shop_tables();

$me  = wx_me();
$uid = wx_uid();
$id  = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$g   = wx_shop_get($id);
$msg = '';
$tbl = wx_shop_tables_ok();

if (!$g) {
    wx_page_start('商品不存在', 'me');
    echo '<div style="padding:60px 20px;text-align:center;color:#a8a8a8;font-size:14px">'
       . '这件东西不在了（可能被卖家下架）<br><br>'
       . '<a href="./shop.php" style="color:#07C160;text-decoration:none">回集市中心</a></div>';
    wx_page_end(['tab' => 'me']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['act']) && $_POST['act'] === 'buy') {
    if (!$me) {
        $msg = '先登录再买';
    } else {
        $r = wx_shop_buy($g, $uid, $_POST);
        if ($r['r'] === 'ok') {
            header('Location: ./shop_my.php?ok=' . rawurlencode((string) $r['no']));
            exit;
        }
        $msg = (string) $r['msg'];
    }
}

$imgs  = wx_shop_imgs(isset($g['imgs']) ? $g['imgs'] : '', 5);
$mine  = ($uid !== '' && (string) $g['uid'] === $uid);
$sold  = ((int) $g['status']) !== 0;
$price = wx_money((int) $g['price_fen']);

/* 顺手结掉发货超期的单（详情页也是入口之一） */
if ($tbl) {
    wx_shop_ac_run();
}
$bal   = $uid !== '' ? wx_bal_fen($uid) : 0;

wx_page_start('商品详情', 'me');
?>
<div style="background:#fff;padding-bottom:4px">
<?php if ($imgs): ?>
    <div style="display:flex;overflow-x:auto;-webkit-overflow-scrolling:touch">
        <?php foreach ($imgs as $u): ?>
            <img src="<?php echo h($u); ?>" alt=""
                 style="width:100%;flex:0 0 100%;max-height:78vw;object-fit:contain;background:#F7F8FA">
        <?php endforeach; ?>
    </div>
<?php else: ?>
    <div style="width:100%;height:58vw;max-height:320px;background:linear-gradient(135deg,#8ED96F,#07A65A);
                color:#fff;display:flex;align-items:center;justify-content:center;font-size:34px;font-weight:600">
        <?php echo h(mb_substr((string) $g['title'], 0, 1, 'UTF-8')); ?>
    </div>
<?php endif; ?>

    <div style="padding:14px 16px 12px">
        <div style="display:flex;align-items:baseline;gap:10px">
            <span style="color:#FF5A1F;font-size:24px;font-weight:700;letter-spacing:-.5px">¥<?php echo $price; ?></span>
            <span style="font-size:11.5px;color:#a8a8a8"><?php echo h((string) $g['cat']); ?></span>
            <?php if ($sold): ?><span style="font-size:11.5px;color:#fff;background:#B0B0B0;padding:2px 8px;border-radius:9px">已售出</span><?php endif; ?>
        </div>
        <div style="margin-top:8px;font-size:16px;font-weight:600;color:#111;line-height:1.45"><?php echo h((string) $g['title']); ?></div>
        <div style="margin-top:8px;font-size:11.5px;color:#a8a8a8">
            卖家 <?php echo h((string) $g['uid']); ?> · <?php echo h(date('Y-m-d H:i', (int) $g['created'])); ?>
            · 浏览 <?php echo (int) $g['views']; ?>
        </div>
    </div>
</div>

<?php if (trim((string) $g['descr']) !== ''): ?>
<div style="background:#fff;margin-top:8px;padding:14px 16px">
    <div style="font-size:13px;color:#8a8a8a;margin-bottom:8px">商品描述</div>
    <div style="font-size:14px;color:#222;line-height:1.85;white-space:pre-wrap;word-break:break-word"><?php echo h((string) $g['descr']); ?></div>
</div>
<?php endif; ?>

<?php if (trim((string) $g['contact']) !== ''): ?>
<div class="wx-cells" style="margin-top:8px">
    <div class="wx-cell"><span class="lbl">联系方式</span><span class="val"><?php echo h((string) $g['contact']); ?></span></div>
</div>
<?php endif; ?>

<div style="margin:8px 0 0;background:#FFF9EC;border-top:.5px solid #F3E6C8;border-bottom:.5px solid #F3E6C8;
            padding:12px 16px;font-size:12px;color:#8A6A1F;line-height:1.85">
    担保说明：下单后钱先托管在平台，卖家发货、你确认收货后才打给卖家；卖家没发货前你随时能取消，钱原路退回钱包
</div>

<?php if ($msg !== ''): ?>
<div style="margin:10px 16px 0;background:#FDECEC;border:1px solid #F5C2C2;border-radius:10px;padding:12px 14px;
            font-size:13px;color:#C4382F;line-height:1.7"><?php echo h($msg); ?></div>
<?php endif; ?>

<?php if ($sold): ?>
    <div style="padding:18px 16px 26px">
        <div style="text-align:center;background:#D8D8D8;color:#fff;font-size:16px;font-weight:600;padding:13px 0;border-radius:24px">已售出 / 已下架</div>
        <div style="text-align:center;margin-top:14px"><a href="./shop.php" style="color:#07C160;text-decoration:none;font-size:14px">看看别的</a></div>
    </div>
<?php elseif ($mine): ?>
    <div style="padding:18px 16px 26px">
        <div style="text-align:center;background:#EDEDED;color:#888;font-size:15px;padding:13px 0;border-radius:24px">这是你自己发布的东西</div>
        <div style="text-align:center;margin-top:14px"><a href="./shop_my.php" style="color:#07C160;text-decoration:none;font-size:14px">去「我的集市」管理</a></div>
    </div>
<?php elseif (!$me): ?>
    <div style="padding:18px 16px 26px">
        <a href="./login.php" style="display:block;text-align:center;background:#07C160;color:#fff;text-decoration:none;
           font-size:16px;font-weight:600;padding:13px 0;border-radius:24px">登录后购买</a>
        <div style="text-align:center;margin-top:14px">
            <a href="./shop_chat.php?g=<?php echo (int) $g['id']; ?>" style="color:#07C160;text-decoration:none;font-size:14px">
                想先问问卖家？点这里聊一聊 ›
            </a>
        </div>
    </div>
<?php else: ?>
    <div id="buyWrap" style="display:none;margin:10px 12px 0;background:#fff;border-radius:12px;padding:14px 16px">
        <div style="font-size:14px;font-weight:600;color:#111;margin-bottom:10px">收货信息</div>
        <form method="post" action="./shop_detail.php?id=<?php echo (int) $g['id']; ?>" style="margin:0">
            <input type="hidden" name="act" value="buy">
            <div style="display:flex;align-items:center;gap:8px;border-bottom:.5px solid #F0F0F0;padding:9px 0">
                <span style="width:88px;flex:none;font-size:13px;color:#666">收货人</span>
                <input type="text" name="xm" placeholder="姓名" required
                       style="flex:1;min-width:0;border:0;outline:none;font-size:14px;background:transparent;padding:6px 0">
            </div>
            <div style="display:flex;align-items:center;gap:8px;border-bottom:.5px solid #F0F0F0;padding:9px 0">
                <span style="width:88px;flex:none;font-size:13px;color:#666">手机号</span>
                <input type="tel" name="tel" placeholder="方便卖家联系" required
                       style="flex:1;min-width:0;border:0;outline:none;font-size:14px;background:transparent;padding:6px 0">
            </div>
            <div style="display:flex;align-items:center;gap:8px;border-bottom:.5px solid #F0F0F0;padding:9px 0">
                <span style="width:88px;flex:none;font-size:13px;color:#666">收货地址</span>
                <input type="text" name="dz" placeholder="省市区 + 详细地址" required
                       style="flex:1;min-width:0;border:0;outline:none;font-size:14px;background:transparent;padding:6px 0">
            </div>
            <div style="display:flex;align-items:center;gap:8px;border-bottom:.5px solid #F0F0F0;padding:9px 0">
                <span style="width:88px;flex:none;font-size:13px;color:#666">留言</span>
                <input type="text" name="ly" placeholder="跟卖家说两句（选填）"
                       style="flex:1;min-width:0;border:0;outline:none;font-size:14px;background:transparent;padding:6px 0">
            </div>
            <div style="margin-top:12px;font-size:12px;color:#8a8a8a">
                钱包余额 ¥<?php echo wx_money($bal); ?><?php echo $bal < (int) $g['price_fen'] ? '（不够，先充值）' : ''; ?>
            </div>
            <button type="submit" style="width:100%;margin-top:12px;border:0;background:#07C160;color:#fff;font-size:16px;
                    font-weight:600;padding:13px 0;border-radius:24px">确认下单 ¥<?php echo $price; ?></button>
        </form>
    </div>
    <div style="padding:16px 12px 26px;display:flex;gap:10px;align-items:stretch">
        <a href="./shop_chat.php?g=<?php echo (int) $g['id']; ?>"
           style="flex:0 0 36%;text-align:center;background:#fff;color:#07C160;border:1px solid #07C160;
           font-size:15px;font-weight:600;padding:12px 0;border-radius:24px;text-decoration:none;
           box-sizing:border-box;line-height:1.4">聊一聊</a>
        <a onclick="showBuy()" id="buyBtn" style="flex:1;text-align:center;background:#07C160;color:#fff;
           font-size:16px;font-weight:600;padding:13px 0;border-radius:24px;text-decoration:none">立即购买（平台担保）</a>
    </div>
<?php endif; ?>

<script>
function showBuy(){
    var w = document.getElementById('buyWrap');
    var b = document.getElementById('buyBtn');
    if (w) { w.style.display = 'block'; }
    if (b) { b.style.display = 'none'; }
    if (w) { try { w.scrollIntoView({block:'center'}); } catch (e) { w.scrollIntoView(); } }
}
</script>

<?php wx_page_end(['tab' => 'me']); ?>
