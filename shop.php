<?php
/* 集市中心 —— 担保交易市场（列表页） */
declare(strict_types=1);
require __DIR__ . '/ui/inc.php';
require __DIR__ . '/ui/shop.php';
wx_shop_tables();

$me  = wx_me();
$uid = wx_uid();
$tbl = wx_shop_tables_ok();

$cat  = isset($_GET['cat']) ? trim((string) $_GET['cat']) : '';
$q    = isset($_GET['q']) ? trim((string) $_GET['q']) : '';
$page = isset($_GET['p']) ? (int) $_GET['p'] : 1;
$list = $tbl ? wx_shop_list($cat, $q, $page, 12) : ['rows' => [], 'total' => 0, 'pages' => 0, 'page' => 1];

/* 顺手把发货超过 N 天还没人确认的单结掉（虚拟主机没 cron，靠访问触发） */
if ($tbl) {
    wx_shop_ac_run();
}

wx_page_start('集市中心', 'me', ['right' => '<a href="./shop_my.php" style="display:inline-block;background:#FF6B00;color:#fff;'
    . 'font-size:12.5px;font-weight:600;text-decoration:none;padding:6px 14px;border-radius:15px;line-height:1.2">我的集市</a>']);
?>

<form method="get" action="./shop.php" style="margin:10px 12px 0;display:flex;gap:8px">
    <input type="text" name="q" value="<?php echo h($q); ?>" placeholder="搜标题 / 描述"
           style="flex:1;height:36px;border:0;border-radius:8px;padding:0 12px;font-size:13.5px;background:#fff;
                  outline:none;-webkit-appearance:none">
    <?php if ($cat !== ''): ?><input type="hidden" name="cat" value="<?php echo h($cat); ?>"><?php endif; ?>
    <button type="submit" style="border:0;background:#07C160;color:#fff;border-radius:8px;padding:0 16px;font-size:13.5px">搜索</button>
</form>

<div style="display:flex;gap:8px;overflow-x:auto;padding:10px 12px 2px;-webkit-overflow-scrolling:touch">
    <a href="./shop.php?q=<?php echo rawurlencode($q); ?>"
       style="flex:none;padding:6px 13px;border-radius:15px;font-size:12.5px;text-decoration:none;
              background:<?php echo $cat === '' ? '#07C160' : '#fff'; ?>;color:<?php echo $cat === '' ? '#fff' : '#555'; ?>">全部</a>
    <?php foreach (wx_shop_cats() as $c): ?>
        <a href="./shop.php?cat=<?php echo rawurlencode($c); ?>&q=<?php echo rawurlencode($q); ?>"
           style="flex:none;padding:6px 13px;border-radius:15px;font-size:12.5px;text-decoration:none;
                  background:<?php echo $cat === $c ? '#07C160' : '#fff'; ?>;color:<?php echo $cat === $c ? '#fff' : '#555'; ?>"><?php echo h($c); ?></a>
    <?php endforeach; ?>
</div>

<?php if (!$tbl): ?>
    <div style="margin:12px;background:#FFF4E5;border:1px solid #FFD8A8;border-radius:10px;padding:14px 16px;
                font-size:12.5px;color:#8A5300;line-height:1.8">
        <b>集市还没装好</b><br>服务器不给自动建表，需要先在 phpMyAdmin 执行 <b>LAN钱包建表.sql</b>（已含集市两张表）
    </div>
<?php elseif (!$list['rows']): ?>
    <div style="padding:50px 20px;text-align:center;color:#a8a8a8;font-size:13.5px;line-height:1.9">
        还没有人发布东西<br>
        <a href="./shop_post.php" style="color:#07C160;text-decoration:none">发第一个</a>
    </div>
<?php else: ?>
    <div style="display:grid;grid-template-columns:repeat(2,1fr);gap:10px;padding:12px">
        <?php foreach ($list['rows'] as $g): ?>
            <?php
            $im   = wx_shop_imgs($g['imgs'] ?? '', 1);
            $img  = $im ? $im[0] : '';
            $sold = ((int) $g['status']) !== 0;
            ?>
            <a href="./shop_detail.php?id=<?php echo (int) $g['id']; ?>"
               style="display:block;background:#fff;border-radius:12px;overflow:hidden;text-decoration:none;
                      position:relative;<?php echo $sold ? 'opacity:.72' : ''; ?>">
                <div style="position:relative;width:100%;padding-top:100%;background:#F2F3F5;overflow:hidden">
                    <?php if ($img !== ''): ?>
                        <img src="<?php echo h($img); ?>" alt="" style="position:absolute;left:0;top:0;width:100%;height:100%;object-fit:cover">
                    <?php else: ?>
                        <div style="position:absolute;left:0;top:0;width:100%;height:100%;background:linear-gradient(135deg,#8ED96F,#07A65A);
                                    color:#fff;display:flex;align-items:center;justify-content:center;font-size:26px;font-weight:600">
                            <?php echo h(mb_substr((string) $g['title'], 0, 1, 'UTF-8')); ?>
                        </div>
                    <?php endif; ?>
                    <?php if ($sold): ?>
                        <div style="position:absolute;right:8px;top:8px;background:rgba(0,0,0,.55);color:#fff;
                                    font-size:11px;padding:2px 8px;border-radius:9px">已售</div>
                    <?php endif; ?>
                </div>
                <div style="padding:9px 10px 11px">
                    <div style="font-size:13.5px;color:#111;line-height:1.4;height:38px;overflow:hidden"><?php echo h((string) $g['title']); ?></div>
                    <div style="display:flex;align-items:baseline;justify-content:space-between;margin-top:6px">
                        <span style="color:#FF5A1F;font-size:16px;font-weight:700">¥<?php echo wx_money((int) $g['price_fen']); ?></span>
                        <span style="color:#a8a8a8;font-size:11px"><?php echo h((string) $g['cat']); ?></span>
                    </div>
                </div>
            </a>
        <?php endforeach; ?>
    </div>

    <?php if ($list['pages'] > 1): ?>
        <div style="display:flex;justify-content:center;align-items:center;gap:18px;padding:6px 0 16px;font-size:13px">
            <?php if ($list['page'] > 1): ?>
                <a href="./shop.php?cat=<?php echo rawurlencode($cat); ?>&q=<?php echo rawurlencode($q); ?>&p=<?php echo $list['page'] - 1; ?>"
                   style="color:#576B95;text-decoration:none">上一页</a>
            <?php endif; ?>
            <span style="color:#a8a8a8"><?php echo (int) $list['page']; ?> / <?php echo (int) $list['pages']; ?></span>
            <?php if ($list['page'] < $list['pages']): ?>
                <a href="./shop.php?cat=<?php echo rawurlencode($cat); ?>&q=<?php echo rawurlencode($q); ?>&p=<?php echo $list['page'] + 1; ?>"
                   style="color:#576B95;text-decoration:none">下一页</a>
            <?php endif; ?>
        </div>
    <?php endif; ?>
<?php endif; ?>

<div style="padding:16px 12px 22px">
    <?php if ($me): ?>
        <a href="./shop_post.php" style="display:block;text-align:center;background:#07C160;color:#fff;text-decoration:none;
           font-size:16px;font-weight:600;padding:13px 0;border-radius:24px;letter-spacing:1px">我要发布</a>
    <?php else: ?>
        <a href="./login.php" style="display:block;text-align:center;background:#07C160;color:#fff;text-decoration:none;
           font-size:16px;font-weight:600;padding:13px 0;border-radius:24px">登录后才能发布 / 下单</a>
    <?php endif; ?>
</div>

<div style="padding:0 18px 24px;text-align:center;color:#b0b0b0;font-size:11.5px;line-height:1.9">
    平台担保：下单后钱先托管在平台，卖家发货、买家确认收货后才打给卖家<br>
    卖家发货后 <?php echo wx_shop_ac_days(); ?> 天买家没点确认，系统自动确认收货、钱打给卖家<br>
    下单后 <?php echo wx_shop_late_days(); ?> 天卖家一直不发货，系统自动取消订单、钱退回买家余额<br>
    卖家没发货前买家也可以随时自己取消，钱原路退回钱包余额
</div>

<?php wx_page_end(['tab' => 'me']); ?>
