<?php
/* 我的：个人资料卡 + 进入原站已有的个人中心 / 设置 / 我的主页
 * 不重写个人资料编辑逻辑，直接指向原站页面
 */
declare(strict_types=1);
require __DIR__ . '/ui/inc.php';
require __DIR__ . '/ui/friends.php';
require __DIR__ . '/ui/wallet.php';
wx_tables();
wx_pagepass_gate();

$me  = wx_me();
$uid = wx_uid();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['act'] ?? '') === 'logout') {
    setcookie('username', '', time() - 3600, '/');
    setcookie('passid', '', time() - 3600, '/');
    header('Location: ./login.php');
    exit;
}

$dark = (($_COOKIE['dark_theme'] ?? '') === 'dark-theme');

/** 「我的」每行前面那个小图标：彩色圆角方块 + 白色线性图形（照微信设置页那套） */
function wx_me_icon(string $k): string
{
    $p = [
        'user'    => '<circle cx="12" cy="8.3" r="3.3"/><path d="M6 19.2c0-3.3 2.7-5.6 6-5.6s6 2.3 6 5.6"/>',
        'set'     => '<path d="M4 6.8h6.6M14.6 6.8H20M4 12h2.6M10.6 12H20M4 17.2h8.6M16.6 17.2H20"/><circle cx="12.6" cy="6.8" r="2"/><circle cx="8.6" cy="12" r="2"/><circle cx="14.6" cy="17.2" r="2"/>',
        'home'    => '<path d="M4.4 10.6 12 4.4l7.6 6.2"/><path d="M6.4 9.8V19h11.2V9.8"/>',
        'edit'    => '<path d="M4.4 19.4h4.2L19.2 9.4 14.6 4.8 4.4 15.2z"/><path d="M13.2 6.2 17.8 10.8"/>',
        'wallet'  => '<rect x="3.6" y="6.4" width="16.8" height="12" rx="2.6"/><path d="M3.6 10.2h16.8"/><circle cx="17" cy="14.2" r="1.3"/>',
        'shop'    => '<path d="M4.6 9.4h14.8l1.2 10H3.4z"/><path d="M8.6 9.4V7.4a3.4 3.4 0 0 1 6.8 0v2"/><path d="M9.4 13v2.6M14.6 13v2.6"/>',
        'moon'    => '<path d="M19 13.4A7.7 7.7 0 1 1 10.6 5a5.9 5.9 0 0 0 8.4 8.4z"/>',
        'friends' => '<circle cx="9" cy="8.5" r="3"/><path d="M3.8 18.6c0-2.9 2.4-5 5.2-5s5.2 2.1 5.2 5"/><path d="M15.2 6.2a3 3 0 0 1 0 5.4"/><path d="M16.8 14c2 .4 3.4 2.2 3.4 4.4"/>',
        'out'     => '<path d="M10 5.4H6.8a1.6 1.6 0 0 0-1.6 1.6v10.4a1.6 1.6 0 0 0 1.6 1.6H10"/><path d="M14.6 8.2 18.4 12l-3.8 3.8"/><path d="M8.6 12h9.4"/>',
    ];
    $d = $p[$k] ?? $p['user'];
    return '<svg viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' . $d . '</svg>';
}

wx_page_start('我的', 'me');

if (!$me) {
    echo '<div class="wx-me-top" style="display:block;text-align:center;padding:44px 16px">';
    echo '<div style="font-size:15px;color:var(--sub);margin-bottom:16px">还没登录</div>';
    echo '<a class="wx-btn" href="./login.php" style="display:inline-flex;align-items:center;justify-content:center;max-width:220px;margin:0 auto;text-decoration:none">登录 / 注册</a>';
    echo '</div>';
    wx_page_end(['tab' => 'me']);
    exit;
}

$fc = wx_friend_count($uid);
$un = wx_chat_unread_total($uid);
?>
<a class="wx-me-top" href="./home.php">
    <?php echo wx_avatar_html((string) $me['img'], (string) $me['name'], 64); ?>
    <div class="wx-me-info">
        <div class="wx-me-name"><?php echo h((string) $me['name']); ?></div>
        <div class="wx-me-sub">好友 <?php echo $fc; ?> · <?php echo $un > 0 ? $un . ' 条未读' : '没有未读'; ?></div>
        <div class="wx-me-sub" style="margin-top:2px">号码 <?php echo h($uid); ?></div>
    </div>
    <span class="wx-cell-arw" style="color:#C7C7CC;font-size:16px">›</span>
</a>

<div class="wx-cells">
    <a class="wx-cell" href="./home.php"><span class="wx-cell-ic" style="background:#07C160"><?php echo wx_me_icon('user'); ?></span><span class="lbl">个人中心</span><span class="val">资料 / 我的动态</span><span class="arw">›</span></a>
    <a class="wx-cell" href="./setup.php"><span class="wx-cell-ic" style="background:#3B82F6"><?php echo wx_me_icon('set'); ?></span><span class="lbl">个人设置</span><span class="val">头像 / 昵称 / 签名</span><span class="arw">›</span></a>
    <a class="wx-cell" href="./archives.php?user=<?php echo rawurlencode(wx_user_key($uid)); ?>"><span class="wx-cell-ic" style="background:#14B8A6"><?php echo wx_me_icon('home'); ?></span><span class="lbl">我的主页</span><span class="val">别人看到的你</span><span class="arw">›</span></a>
    <a class="wx-cell" href="./edit.php"><span class="wx-cell-ic" style="background:#FF8C1A"><?php echo wx_me_icon('edit'); ?></span><span class="lbl">发表动态</span><span class="val">图文 / 视频 / 音乐</span><span class="arw">›</span></a>
</div>

<div class="wx-cells">
    <a class="wx-cell" href="./wallet.php"><span class="wx-cell-ic" style="background:#F5A623"><?php echo wx_me_icon('wallet'); ?></span><span class="lbl">我的钱包</span><span class="val">¥<?php echo wx_bal_str($uid); ?></span><span class="arw">›</span></a>
    <a class="wx-cell" href="./shop.php"><span class="wx-cell-ic" style="background:#FF6B00"><?php echo wx_me_icon('shop'); ?></span><span class="lbl">集市中心</span><span class="val">担保交易</span><span class="arw">›</span></a>
    <div class="wx-cell" data-row="dark" style="cursor:pointer">
        <span class="wx-cell-ic" style="background:#7C6CF5"><?php echo wx_me_icon('moon'); ?></span>
        <span class="lbl">深色模式</span>
        <span class="wx-sw<?php echo $dark ? ' on' : ''; ?>" data-dark><i></i></span>
    </div>
    <a class="wx-cell" href="./contacts.php"><span class="wx-cell-ic" style="background:#42B550"><?php echo wx_me_icon('friends'); ?></span><span class="lbl">我的好友</span><span class="val"><?php echo $fc; ?> 位</span><span class="arw">›</span></a>
</div>

<div class="wx-cells">
    <form method="post" style="margin:0">
        <input type="hidden" name="act" value="logout">
        <button class="wx-cell" type="submit" style="width:100%;background:none;border:0;text-align:left;color:#E64340;justify-content:center;font-size:15px">退出登录</button>
    </form>
</div>

<div style="text-align:center;color:var(--sub);font-size:12px;padding:22px 0 10px">
    <?php echo h(s('name', 'LAN')); ?><?php $beian = trim(s('beian')); echo $beian !== '' ? ' · ' . h($beian) : ''; ?>
</div>

<?php wx_page_end(['tab' => 'me']); ?>
