<?php
/* 群聊列表：我建的 + 我进的，点进去进群聊天页 */
declare(strict_types=1);
require __DIR__ . '/ui/inc.php';
require __DIR__ . '/ui/friends.php';
require __DIR__ . '/ui/groups.php';
wx_tables();
wx_pagepass_gate();

$uid = wx_uid();

$right = '<a class="wx-add-btn" href="./group_new.php"><span class="p">＋</span>建群</a>';
wx_page_start('群聊', 'msg', [
    'left'  => '<a class="wx-nav-btn" href="./msg.php">返回</a>',
    'right' => $right,
]);

if ($uid === '') {
    echo '<div class="wx-empty">登录后才能用群聊<br><a class="wx-link" href="./login.php">去登录</a></div>';
    wx_page_end(['tab' => 'msg']);
    exit;
}

$list = wx_g_list($uid);

/* 群表没建起来（虚拟主机常见）：直接说清楚，别让人以为是功能坏了 */
$noTable = false;
try {
    wx_db()->query('SELECT 1 FROM wx_group LIMIT 1');
} catch (Throwable $e) {
    $noTable = true;
}

if ($noTable) {
    echo '<div class="wx-empty">群聊还没装好：数据库里没有群聊表<br>先导入 wx_group.sql，再回来看</div>';
    wx_page_end(['tab' => 'msg']);
    exit;
}

if (!$list) {
    echo '<div class="wx-empty">还没有群聊<br>点右上角 ＋ 建一个，把好友拉进来</div>';
    wx_page_end(['tab' => 'msg']);
    exit;
}

foreach ($list as $g) {
    $dead = (int) $g['status'] !== 0;
    $off  = wx_g_is_official(['owner' => (string) $g['owner']]);
    echo '<a class="wx-row' . ($dead ? ' wx-row-dead' : '') . '" href="./group.php?g=' . rawurlencode($g['gid']) . '">';
    echo wx_group_avatar(46, (string) $g['gid'], $off);
    echo '<div class="wx-row-main">';
    echo '<div class="wx-row-top">' . ($off ? '<em class="wx-tt wx-tt-owner">官方</em>' : '')
        . '<span class="wx-row-nm">' . h((string) $g['name'])
        . '<em class="wx-gcnt">(' . (int) $g['count'] . ')</em>' . '</span>';
    $t = (int) $g['created'];
    if ($g['last']) {
        $t = (int) $g['last']['created'];
    }
    echo '<span class="wx-row-tm">' . h(wx_time_ago(date('Y-m-d H:i:s', $t))) . '</span></div>';

    if ($dead) {
        echo '<div class="wx-row-pv">该群已解散</div>';
    } elseif ($g['last']) {
        $nm = '';
        if ((string) $g['last']['sender'] !== $uid) {
            $st = wx_db()->prepare('SELECT name FROM user WHERE username = ? LIMIT 1');
            $st->execute([(string) $g['last']['sender']]);
            $nm = trim((string) (($st->fetch() ?: ['name' => ''])['name']));
            $nm = $nm !== '' ? $nm . '：' : '';
        }
        echo '<div class="wx-row-pv">' . h($nm . wx_chat_preview($g['last'])) . '</div>';
    } else {
        echo '<div class="wx-row-pv">还没有人说话</div>';
    }
    echo '</div>';
    if (!$dead && (int) $g['unread'] > 0) {
        echo '<span class="wx-row-bg">' . ((int) $g['unread'] > 99 ? '99+' : (int) $g['unread']) . '</span>';
    }
    echo '</a>';
}

echo '<div class="wx-note">群里所有人都能说话；群主能解散，谁都能自己退群</div>';
wx_page_end(['tab' => 'msg']);
