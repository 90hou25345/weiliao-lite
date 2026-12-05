<?php
/* 集市中心 —— 交易聊天的入口页
 *
 * 真正的聊天界面是 msg.php，所以这里只做两件事：
 *   1) 记一条「这两人是买卖关系」，让主消息模块放行（不要求加好友）
 *   2) 卖家用来看「这件东西下有哪些买家来问过」
 *
 *   shop_chat.php?g=商品ID               买家：直接进与卖家的聊天
 *   shop_chat.php?g=商品ID&u=买家账号     卖家：进与该买家的聊天
 *   shop_chat.php?g=商品ID（卖家、不带 u） 卖家：列出这件东西的买家咨询
 */
declare(strict_types=1);
require __DIR__ . '/ui/inc.php';
require __DIR__ . '/ui/friends.php';
require __DIR__ . '/ui/shop.php';
wx_shop_tables();

$me  = wx_me();
$uid = wx_uid();
if (!$me || $uid === '') {
    header('Location: ./login.php');
    exit;
}

$gid = isset($_GET['g']) ? (int) $_GET['g'] : 0;
$g   = $gid > 0 ? wx_shop_get($gid) : null;

if (!$g) {
    wx_page_start('交易咨询', 'me');
    echo '<div style="padding:60px 20px;text-align:center;color:#a8a8a8;font-size:14px;line-height:2">'
       . '这件东西不在了（可能被卖家下架）<br><br>'
       . '<a href="./shop.php" style="color:#07C160;text-decoration:none">回集市中心</a></div>';
    wx_page_end(['tab' => 'me']);
    exit;
}

$seller   = (string) $g['uid'];
$isSeller = ($uid === $seller);
$target   = isset($_GET['u']) ? trim((string) $_GET['u']) : '';

/* 买家：记关系，直接进聊天（走主消息模块，消息页里同样有一条） */
if (!$isSeller) {
    wx_shop_link_add($gid, $seller, $uid);
    header('Location: ./msg.php?u=' . rawurlencode($seller) . '&t=' . $gid);
    exit;
}

/* 卖家指定了买家：记关系，进聊天 */
if ($target !== '') {
    wx_shop_link_add($gid, $seller, $target);
    header('Location: ./msg.php?u=' . rawurlencode($target) . '&t=' . $gid);
    exit;
}

/* ========== 卖家：这件东西下来的买家咨询 ========== */
$imgs  = wx_shop_imgs(isset($g['imgs']) ? (string) $g['imgs'] : '', 1);
$price = wx_money((int) $g['price_fen']);
$links = wx_shop_links_of($gid, $seller);

wx_page_start('买家咨询', 'me');
?>
<div style="margin:12px;background:#fff;border-radius:12px;padding:13px 15px;display:flex;gap:11px;align-items:center">
    <div style="width:52px;height:52px;border-radius:9px;background:#F2F3F5;flex:none;overflow:hidden">
        <?php if ($imgs): ?>
            <img src="<?php echo h($imgs[0]); ?>" alt="" style="width:100%;height:100%;object-fit:cover">
        <?php else: ?>
            <div style="width:100%;height:100%;background:linear-gradient(135deg,#8ED96F,#07A65A);color:#fff;
                        display:flex;align-items:center;justify-content:center;font-size:17px;font-weight:600">
                <?php echo h(mb_substr((string) $g['title'], 0, 1, 'UTF-8')); ?>
            </div>
        <?php endif; ?>
    </div>
    <div style="flex:1;min-width:0">
        <a href="./shop_detail.php?id=<?php echo $gid; ?>" style="display:block;font-size:14px;color:#111;font-weight:600;
           text-decoration:none;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?php echo h((string) $g['title']); ?></a>
        <div style="margin-top:5px;font-size:12px;color:#8a8a8a">¥<b style="color:#FF5A1F"><?php echo $price; ?></b>
            · <?php echo (int) $g['status'] === 0 ? '在售' : '已售出 / 已下架'; ?></div>
    </div>
</div>

<?php if (!$links): ?>
    <div style="padding:46px 20px;text-align:center;color:#a8a8a8;font-size:13.5px;line-height:2">
        还没有买家来问过这件东西<br>
        <span style="font-size:12px;color:#b8b8b8">买家在商品页点「聊一聊」，就会出现在这里</span>
    </div>
<?php else: ?>
    <div class="wx-cells" style="margin-top:6px">
        <div class="wx-cell"><span class="lbl">来问过的买家</span><span class="val"><?php echo count($links); ?> 人</span></div>
    </div>
    <?php foreach ($links as $t): ?>
        <?php
        $bn = (string) $t['buyer'];
        $nm = $bn;
        $av = '';
        try {
            $q = wx_db()->prepare('SELECT name, img FROM user WHERE username = ? LIMIT 1');
            $q->execute([$bn]);
            $r = $q->fetch();
            if ($r) {
                $nm = ((string) $r['name'] !== '') ? (string) $r['name'] : $bn;
                $av = (string) $r['img'];
            }
        } catch (Throwable $e) {
        }
        ?>
        <a href="./shop_chat.php?g=<?php echo $gid; ?>&u=<?php echo rawurlencode($bn); ?>"
           style="display:flex;gap:11px;align-items:center;margin:8px 12px 0;background:#fff;border-radius:12px;
                  padding:13px 15px;text-decoration:none;color:#111">
            <?php echo wx_avatar_html($av, $nm, 44); ?>
            <div style="flex:1;min-width:0">
                <div style="display:flex;justify-content:space-between;gap:10px;align-items:center">
                    <span style="font-size:14px;font-weight:600;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">
                        <?php echo h($nm); ?>
                    </span>
                    <?php if ((int) $t['unread'] > 0): ?>
                        <span style="flex:none;background:#FF5A1F;color:#fff;font-size:11px;padding:1px 7px;border-radius:9px">
                            <?php echo (int) $t['unread'] > 99 ? '99+' : (int) $t['unread']; ?>
                        </span>
                    <?php else: ?>
                        <span style="flex:none;font-size:11px;color:#b0b0b0">
                            <?php echo $t['time'] > 0 ? h(date('m-d H:i', (int) $t['time'])) : ''; ?>
                        </span>
                    <?php endif; ?>
                </div>
                <div style="margin-top:6px;font-size:12.5px;color:#8a8a8a;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">
                    <?php echo h((string) $t['last']); ?>
                </div>
            </div>
        </a>
    <?php endforeach; ?>
<?php endif; ?>

<div style="padding:20px 12px 26px;text-align:center;line-height:2.1">
    <a href="./msg.php" style="color:#07C160;text-decoration:none;font-size:13.5px">去「消息」看全部聊天</a><br>
    <a href="./shop_my.php" style="color:#8a8a8a;text-decoration:none;font-size:12.5px">回「我的集市」</a>
</div>
<?php wx_page_end(['tab' => 'me']); ?>
