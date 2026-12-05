<?php
/* 通讯录：我的好友 + 新的朋友（待同意）
 * 右上角 ＋ 进添加好友页
 */
declare(strict_types=1);
require __DIR__ . '/ui/inc.php';
require __DIR__ . '/ui/friends.php';
require __DIR__ . '/ui/groups.php';
wx_tables();
wx_pagepass_gate();

$uid = wx_uid();
$msg = '';
$joinErr = '';
$joinCode = '';

/* 输群号加群：官方群直接进；私建群只能被群主拉 */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['act'] ?? '') === 'join' && $uid !== '') {
    $joinCode = trim((string) ($_POST['code'] ?? ''));
    $r = wx_g_join_code($joinCode, $uid);
    if ($r === 'ok') {
        $g = wx_g_get($joinCode);
        header('Location: ./group.php?g=' . rawurlencode((string) ($g['gid'] ?? $joinCode)));
        exit;
    }
    $joinErr = [
        'empty'  => '先填群号',
        'none'   => '没这个群，群号再看一眼（解散的群也搜不到）',
        'invite' => '这个群是私建的，只能被群主拉进去，不能凭号自己进',
        'kicked' => '你被这个群的群主移出去过，想回去只能让群主再拉你',
        'bad'    => '加不进去，再试一次',
    ][$r] ?? '加不进去，再试一次';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['act'] ?? '') === 'accept' && $uid !== '') {
    $who = trim((string) ($_POST['u'] ?? ''));
    if ($who !== '' && wx_friend_accept($uid, $who)) {
        $msg = '已同意';
    }
}

$right = '<a class="wx-add-btn wx-add-btn-m" href="#join" id="wxJoinOpen"><span class="p">＋</span>加群</a>'
    . '<a class="wx-add-btn" href="./add.php"><span class="p">＋</span>加好友</a>';
wx_page_start('通讯录', 'contacts', ['right' => $right]);

if ($uid === '') {
    echo '<div class="wx-empty">登录后才能加好友<br><a class="wx-link" href="./login.php">去登录</a></div>';
    wx_page_end(['tab' => 'contacts']);
    exit;
}

if ($msg !== '') {
    echo '<div style="background:#EAF9F0;color:#0A8F5B;font-size:13.5px;padding:9px 16px">' . h($msg) . '</div>';
}

/* 新的朋友 */
$req = wx_friend_requests($uid);
if ($req) {
    echo '<div class="wx-idx">新的朋友</div>';
    foreach ($req as $r) {
        $note = trim((string) ($r['note'] ?? ''));
        echo '<div class="wx-row">';
        echo wx_avatar_html((string) $r['img'], (string) $r['name'], 44);
        echo '<div class="wx-row-main"><div class="wx-row-top"><span class="wx-row-nm">' . h($r['name']) . '</span></div>';
        echo '<div class="wx-row-pv">' . ($note !== '' ? h($note) : h((string) $r['username']) . ' 请求加你为好友') . '</div></div>';
        echo '<form method="post" style="flex:none"><input type="hidden" name="act" value="accept"><input type="hidden" name="u" value="' . h((string) $r['username']) . '"><button type="submit" style="height:30px;padding:0 12px;border:0;border-radius:5px;background:#16B364;color:#fff;font-size:13px">接受</button></form>';
        echo '</div>';
    }
}

/* 好友列表 */
$list = wx_friend_list($uid);
if (!$list) {
    echo '<div class="wx-empty">还没有好友<br><a class="wx-link" href="./add.php">输入好友号码加一个</a></div>';
} else {
    echo '<div class="wx-idx">好友 ' . count($list) . ' 位</div>';
    foreach ($list as $f) {
        if (trim((string) $f['name']) === '') {
            continue;
        }
        echo '<a class="wx-row" href="./msg.php?u=' . rawurlencode((string) $f['username']) . '">';
        echo wx_avatar_html((string) $f['img'], (string) $f['name'], 44);
        echo '<div class="wx-row-main"><div class="wx-row-top"><span class="wx-row-nm">' . h($f['name']) . '</span></div>';
        $sign = trim((string) ($f['sign'] ?? ''));
        echo '<div class="wx-row-pv">' . h($sign !== '' ? $sign : '点这里发消息') . '</div></div>';
        echo '</a>';
    }
}

echo '<div class="wx-note">加好友：点右上角 ＋，输入对方的好友号码（账号）<br>加群：点右上角「＋ 加群」，输入群号（官方群谁都能进，私建群只能被群主拉）</div>';

/* 加群弹层：输群号，POST 回来处理；有错就自动带出来 */
echo '<div class="wx-mask" id="wxJoin"' . ($joinErr === '' ? ' hidden' : '') . '>';
echo '<form class="wx-sheet" method="post" autocomplete="off">';
echo '<input type="hidden" name="act" value="join">';
echo '<div class="wx-sheet-t">加入群聊</div>';
echo '<div class="wx-join-s">群号就是「群设置」页顶上那一串，好比 gtow7rm8fdb</div>';
if ($joinErr !== '') {
    echo '<div class="wx-join-err">' . h($joinErr) . '</div>';
}
echo '<input class="wx-join-in" name="code" placeholder="输入群号" value="' . h($joinCode) . '" maxlength="40">';
echo '<div class="wx-sheet-b"><button class="wx-btn" type="submit">加入</button>'
    . '<button class="wx-btn wx-btn-gray" type="button" data-close>取消</button></div>';
echo '</form></div>';

echo '<script>(function(){var m=document.getElementById("wxJoin"),o=document.getElementById("wxJoinOpen");'
    . 'if(!m)return;'
    . 'function show(e){if(e)e.preventDefault();m.hidden=false;'
    . 'var i=m.querySelector(".wx-join-in");if(i)setTimeout(function(){try{i.focus();}catch(x){}},80);}'
    . 'function hide(){m.hidden=true;}'
    . 'if(o)o.addEventListener("click",show);'
    . 'm.addEventListener("click",function(e){if(e.target===m||(e.target.closest&&e.target.closest("[data-close]")))hide();});'
    . '})();</script>';

wx_page_end(['tab' => 'contacts']);
