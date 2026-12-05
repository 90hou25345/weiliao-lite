<?php
/* 建群：写个群名，勾几个好友 */
declare(strict_types=1);
require __DIR__ . '/ui/inc.php';
require __DIR__ . '/ui/friends.php';
require __DIR__ . '/ui/groups.php';
wx_tables();
wx_pagepass_gate();

$uid  = wx_uid();
$tip  = '';
$name = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $uid !== '') {
    $name = trim((string) ($_POST['name'] ?? ''));
    $sel  = isset($_POST['m']) && is_array($_POST['m']) ? $_POST['m'] : [];
    if (!wx_gnew_sw_get() && !wx_is_glyadmin()) {
        $tip = '管理员暂时关掉了「普通用户自己建群」，等管理员打开再来';
    } elseif (!$sel) {
        $tip = '至少勾一个好友，只有你自己的群没意义';
    } else {
        $gid = wx_g_new($uid, $name, $sel);
        if ($gid === '') {
            $tip = '建群失败了：要么群聊表没建好（先导入 wx_group.sql），要么勾的人还不是好友';
        } else {
            header('Location: ./group.php?g=' . rawurlencode($gid));
            exit;
        }
    }
}

wx_page_start('发起群聊', 'msg', [
    'left' => '<a class="wx-nav-btn" href="./groups.php">返回</a>',
]);

if ($uid === '') {
    echo '<div class="wx-empty">登录后才能建群<br><a class="wx-link" href="./login.php">去登录</a></div>';
    wx_page_end(['tab' => 'msg']);
    exit;
}

$friends = wx_friend_list($uid);
?>
<?php if (!wx_gnew_sw_get() && !wx_is_glyadmin()): ?>
    <div class="wx-note" style="padding:12px 16px;color:#C4382F">管理员暂时关掉了「普通用户自己建群」，下面就算填好也建不了。</div>
<?php endif; ?>
<div class="wx-form" style="padding-top:14px">
    <form method="post">
        <div style="font-size:14px;color:var(--sub);margin-bottom:8px">群名称</div>
        <input name="name" maxlength="30" value="<?php echo h($name); ?>" placeholder="比如：周末吃饭群"
               style="width:100%;height:44px;border:1px solid var(--line);border-radius:8px;padding:0 12px;font-size:15px;background:var(--card);color:var(--txt);outline:none">

        <div style="font-size:14px;color:var(--sub);margin:18px 0 6px">选人进群</div>
        <?php if (!$friends): ?>
            <div class="wx-note" style="padding:6px 0 0">你还没有好友，先去<a class="wx-link" href="./contacts.php">通讯录</a>加几个</div>
        <?php else: ?>
            <div class="wx-pick">
                <?php foreach ($friends as $f):
                    if (trim((string) $f['name']) === '') {
                        continue;
                    }
                    ?>
                    <label class="wx-pick-i">
                        <input type="checkbox" name="m[]" value="<?php echo h((string) $f['username']); ?>">
                        <?php echo wx_avatar_html((string) $f['img'], (string) $f['name'], 38); ?>
                        <span class="nm"><?php echo h((string) $f['name']); ?></span>
                        <span class="ck">✓</span>
                    </label>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <div class="wx-bar" style="padding:18px 0 4px">
            <button class="wx-btn" type="submit">建群</button>
        </div>
    </form>
</div>

<?php if ($tip !== ''): ?>
    <div style="margin:12px 16px;padding:11px 13px;border-radius:8px;font-size:13.5px;line-height:1.6;background:#FFF0EF;color:#C4382F">
        <?php echo h($tip); ?>
    </div>
<?php endif; ?>

<div class="wx-sect">说明</div>
<div class="wx-note" style="padding-top:0">群建好后，成员之间不用互为好友也能说话。想让更多人进来，进群后在右上角「···」里继续拉人。</div>
<?php
wx_page_end(['tab' => 'msg']);
