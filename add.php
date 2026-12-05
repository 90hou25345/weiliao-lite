<?php
/* 添加好友：输入对方好友号码（账号） */
declare(strict_types=1);
require __DIR__ . '/ui/inc.php';
require __DIR__ . '/ui/friends.php';
wx_tables();
wx_pagepass_gate();

$uid   = wx_uid();
$num   = '';
$tip   = '';
$okTag = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $uid !== '') {
    $num = trim((string) ($_POST['num'] ?? ''));
    $note = trim((string) ($_POST['note'] ?? ''));
    $note = mb_substr($note, 0, 40, 'UTF-8');
    if ($num === '') {
        $tip = '请输入好友号码';
    } elseif ($num === $uid) {
        $tip = '这是你自己的号码';
    } else {
        $st = wx_db()->prepare('SELECT username, name, img FROM user WHERE username = ? LIMIT 1');
        $st->execute([$num]);
        $u = $st->fetch();
        if (!$u) {
            $tip = '没有这个号码，确认一下对方发给你的是不是好友号码';
        } else {
            $before = wx_friend_state($uid, $num);
            if (wx_friend_add($uid, $num, $note)) {
                $after = wx_friend_state($uid, $num);
                $okTag = true;
                if ($after === 3) {
                    $tip = '已经和 ' . $u['name'] . ' 成为好友，去发消息吧';
                } elseif ($after === 1) {
                    $tip = '好友申请已发给 ' . $u['name'] . '，等对方同意';
                } else {
                    $tip = $before === 1 ? '已经发过申请了，等对方同意' : '已处理';
                }
            } else {
                $tip = '添加失败，稍后再试';
            }
        }
    }
}

wx_page_start('添加好友', 'contacts', [
    'left' => '<a class="wx-nav-btn" href="./contacts.php">返回</a>',
]);

if ($uid === '') {
    echo '<div class="wx-empty">登录后才能加好友<br><a class="wx-link" href="./login.php">去登录</a></div>';
} else {
    ?>
    <div class="wx-form" style="padding-top:16px">
        <form method="post">
            <div style="font-size:14px;color:var(--sub);margin-bottom:8px">好友号码</div>
            <input name="num" value="<?php echo h($num); ?>" placeholder="输入对方的好友号码，例如 user89092095"
                   style="width:100%;height:44px;border:1px solid var(--line);border-radius:8px;padding:0 12px;font-size:15px;background:var(--card);color:var(--txt);outline:none">
            <div class="wx-note" style="padding:10px 0 0">号码在对方「我的」页可以看到，就是一串账号</div>

            <div style="font-size:14px;color:var(--sub);margin:18px 0 8px">验证消息</div>
            <input name="note" maxlength="40" value="<?php echo h((string) ($_POST['note'] ?? ('我是 ' . wx_name()))); ?>"
                   placeholder="让对方知道你是谁，40 字以内"
                   style="width:100%;height:44px;border:1px solid var(--line);border-radius:8px;padding:0 12px;font-size:15px;background:var(--card);color:var(--txt);outline:none">
            <div class="wx-note" style="padding:10px 0 0">对方在「通讯录 · 新的朋友」里能看到这句话，写清楚来意更容易通过</div>

            <div class="wx-bar" style="padding:16px 0 4px">
                <button class="wx-btn" type="submit">添加</button>
            </div>
        </form>
    </div>

    <?php if ($tip !== ''): ?>
        <div style="margin:12px 16px;padding:11px 13px;border-radius:8px;font-size:13.5px;line-height:1.6;<?php echo $okTag ? 'background:#EAF9F0;color:#0A8F5B' : 'background:#FFF0EF;color:#C4382F'; ?>">
            <?php echo h($tip); ?>
        </div>
        <?php if ($okTag): ?>
            <div style="text-align:center;margin-top:6px">
                <a class="wx-link" href="./contacts.php">去通讯录</a>
                <?php if (isset($num) && $num !== ''): ?>
                    &nbsp;·&nbsp;<a class="wx-link" href="./msg.php?u=<?php echo rawurlencode($num); ?>">去聊两句</a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>

    <div class="wx-sect">说明</div>
    <div class="wx-note" style="padding-top:0">对方同意后，你就能在「消息」里和他收发消息；朋友圈、发现页的内容所有人可见。</div>
    <?php
}

wx_page_end(['tab' => 'contacts']);
