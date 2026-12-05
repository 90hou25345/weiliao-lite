<?php
/* 群聊天页：群聊天的气泡、输入栏七个入口都跟私聊一样，只是收发都按群号走
 *   文字 / 表情 / 相册 / 拍照 / 视频 / 文件 / 语音 / 位置
 */
declare(strict_types=1);
require __DIR__ . '/ui/inc.php';
require __DIR__ . '/ui/friends.php';
require __DIR__ . '/ui/groups.php';
wx_tables();

$me  = wx_me();
$uid = wx_uid();
$err = '';

$gid = isset($_GET['g']) ? trim((string) $_GET['g']) : '';
$g   = $gid !== '' ? wx_g_get($gid) : null;

function wx_bub_path(string $url): string
{
    return __DIR__ . '/' . ltrim(preg_replace('#^\./#', '', $url), '/');
}

function wx_bub_size(string $url): string
{
    $p = wx_bub_path($url);
    if (!is_file($p)) {
        return '';
    }
    $n = (int) filesize($p);
    if ($n < 1024) {
        return $n . 'B';
    }
    if ($n < 1048576) {
        return round($n / 1024, 1) . 'KB';
    }
    return round($n / 1048576, 1) . 'MB';
}

/** 群里的一个气泡：跟私聊同一套 class，只是多了发送者昵称 */
function wx_g_bubble(string $uid, array $m, array $users): string
{
    $sp   = (string) $m['sender'];
    $mine = $sp === $uid;
    $type = (string) ($m['type'] ?? 'text');
    $body = (string) $m['body'];
    $meta = (string) ($m['meta'] ?? '');
    $u    = $users[$sp] ?? ['name' => $sp, 'img' => ''];
    $live = in_array($type, ['text', 'loc'], true) ? true : is_file(wx_bub_path($body));

    /* 撤回过的：整行换成一句灰字，不留气泡 */
    if ($type === 'revoke') {
        $nm = trim((string) ($u['name'] ?? ''));
        if ($nm === '') {
            $nm = $sp;
        }
        return '<div class="wx-bubble-tm wx-rev" data-id="' . (int) $m['id'] . '">'
            . ($mine ? '你' : h($nm)) . '撤回了一条消息</div>';
    }

    if (!$live) {
        $inner = '<span class="wx-bub-dead">［该消息已过期或被清理］</span>';
    } elseif ($type === 'image') {
        $inner = '<a href="' . h($body) . '" target="_blank" rel="noreferrer">'
            . '<img class="wx-bub-img" src="' . h($body) . '" alt="图片" loading="lazy"></a>';
    } elseif ($type === 'video') {
        $inner = '<video class="wx-bub-video" src="' . h($body) . '" controls playsinline preload="metadata"></video>';
    } elseif ($type === 'voice') {
        $dur   = (int) $meta;
        $inner = '<div class="wx-bub-voice" data-src="' . h($body) . '" data-dur="' . $dur . '" '
            . 'style="width:' . min(200, 76 + $dur * 6) . 'px">'
            . '<span class="wv">)))</span><span class="wd">' . $dur . '"</span></div>';
    } elseif ($type === 'loc') {
        $parts = explode(',', $body);
        $lat   = isset($parts[0]) ? trim($parts[0]) : '';
        $lng   = isset($parts[1]) ? trim($parts[1]) : '';
        $map   = 'https://uri.amap.com/marker?position=' . $lng . ',' . $lat;
        $inner = '<a class="wx-bub-loc" href="' . h($map) . '" target="_blank" rel="noreferrer">'
            . '<div class="loc-h">📍 我的位置</div>'
            . '<div class="loc-m">' . h($lat) . ', ' . h($lng) . '</div>'
            . '<div class="loc-s">点击在地图上查看 ›</div></a>';
    } elseif ($type === 'file') {
        $fn    = $meta !== '' ? $meta : basename($body);
        $inner = '<a class="wx-bub-file" href="' . h($body) . '" target="_blank" rel="noreferrer">'
            . '<span class="fi">📄</span><span class="fn">' . h($fn) . '</span>'
            . '<span class="fs">' . h(wx_bub_size($body)) . '</span></a>';
    } else {
        $inner = nl2br(h(trim($body)));
    }

    $cls  = 'wx-bubble-row' . ($mine ? ' mine' : '');
    $tag  = wx_g_tt_tag((int) ($u['role'] ?? 0), (int) ($u['lv'] ?? 0), (string) ($u['tt'] ?? ''));
    $name = $mine ? '' : '<div class="wx-gname">' . $tag
        . '<span class="wx-gn-t">' . h((string) $u['name']) . '</span></div>';

    /* 自己发的、2 分钟内的：气泡旁边给一个「撤回」小字（网页上右键/长按都不方便） */
    $rev = '';
    if ($mine && (wx_ts() - (int) $m['created']) <= 120) {
        $rev = '<div class="wx-revbar"><button type="button" class="wx-rev-txt" data-id="'
            . (int) $m['id'] . '">撤回</button></div>';
    }

    return '<div class="' . $cls . '" data-id="' . (int) $m['id'] . '"' . ($mine ? ' data-mine="1"' : '') . '>'
        . wx_avatar_html((string) $u['img'], (string) $u['name'], 34)
        . '<div class="wx-bub-wrap">' . $name
        . '<div class="wx-bubble' . ($type === 'text' ? '' : ' wx-bubble-media') . '">' . $inner . '</div>'
        . $rev
        . '</div></div>';
}

/** 本群历史上出现过的发送者信息，一次查完，省得每条消息都查一次 users */
function wx_g_users(string $gid): array
{
    $out = [];
    try {
        $st = wx_db()->prepare('SELECT DISTINCT sender FROM wx_gchat WHERE gid = ? LIMIT 200');
        $st->execute([$gid]);
        $ids = [];
        foreach ($st->fetchAll() as $r) {
            $ids[] = (string) $r['sender'];
        }
        if (!$ids) {
            return $out;
        }
        $in = implode(',', array_map(function ($x) {
            return "'" . str_replace("'", "", $x) . "'";
        }, $ids));
        $rows = wx_db()->query('SELECT username, name, img FROM user WHERE username IN (' . $in . ')')->fetchAll();
        foreach ($rows as $u) {
            $out[(string) $u['username']] = ['name' => (string) $u['name'], 'img' => (string) $u['img']];
        }
    } catch (Throwable $e) {
        return $out;
    }
    /* 角色 + 头衔：各查一次，挂到每个发送者身上，避免逐条查库 */
    $rls = wx_g_roles($gid);
    $tts = wx_g_tt_map($gid);
    foreach ($out as $k => $v) {
        $out[$k]['role'] = $rls[$k] ?? 0;
        $out[$k]['lv']   = $tts[$k]['lv'] ?? 0;
        $out[$k]['tt']   = $tts[$k]['title'] ?? '';
    }
    return $out;
}

wx_pagepass_gate();

/* ---------- 群不存在 / 没登录 ---------- */
if ($uid === '') {
    wx_page_start('群聊', 'msg', ['left' => '<a class="wx-nav-btn" href="./groups.php">返回</a>']);
    echo '<div class="wx-empty">登录后才能进群<br><a class="wx-link" href="./login.php">去登录</a></div>';
    wx_page_end(['tab' => 'msg']);
    exit;
}
if (!$g) {
    wx_page_start('群聊', 'msg', ['left' => '<a class="wx-nav-btn" href="./groups.php">返回</a>']);
    echo '<div class="wx-empty">这个群不存在，或者被删了<br><a class="wx-link" href="./groups.php">回群聊列表</a></div>';
    wx_page_end(['tab' => 'msg']);
    exit;
}

$gid      = (string) $g['gid'];
$gname    = (string) $g['name'];
$dead     = (int) $g['status'] !== 0;
$isMember = wx_g_is_member($gid, $uid);

/* ---------- 发消息 / 传文件 ---------- */
$act = (string) ($_POST['act'] ?? '');
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $isMember && !$dead) {
    $ajax = (string) ($_POST['ajax'] ?? '') === '1';

    /* 文字 */
    if ($act === 'send') {
        $text = trim((string) ($_POST['text'] ?? ''));
        if ($text === '') {
            if ($ajax) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['ok' => false, 'err' => '空消息发不出去'], JSON_UNESCAPED_UNICODE);
                exit;
            }
        } elseif (wx_g_send($gid, $uid, $text)) {
            wx_g_read($gid, $uid);
            if ($ajax) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['ok' => true], JSON_UNESCAPED_UNICODE);
                exit;
            }
            header('Location: ./group.php?g=' . rawurlencode($gid));
            exit;
        } else {
            $err = '消息没发出去，再试一次';
        }
    }

    /* 位置 */
    if ($act === 'loc') {
        $lat = (float) ($_POST['lat'] ?? 0);
        $lng = (float) ($_POST['lng'] ?? 0);
        $ok  = false;
        if ($lat > -90 && $lat < 90 && $lng > -180 && $lng < 180 && !($lat === 0.0 && $lng === 0.0)) {
            $ok = wx_g_send($gid, $uid, sprintf('%.6F,%.6F', $lat, $lng), 'loc', '');
        }
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => $ok, 'err' => $ok ? '' : '位置没发出去'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    /* 图片 / 语音 / 视频 / 文件 */
    if ($act === 'media') {
        $kind = (string) ($_POST['kind'] ?? 'image');
        $card = wx_chat_upload(wx_pick_upload($kind), $kind);
        if (!$card['ok']) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'err' => $card['err']], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $meta = (string) ($_POST['dur'] ?? '');
        if ($kind === 'file') {
            $meta = $card['meta'];
        }
        $ok = wx_g_send($gid, $uid, (string) $card['url'], (string) $card['type'], $meta);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => $ok, 'err' => $ok ? '' : '存不进去，再试一次'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    /* 撤回：只能撤自己发的，2 分钟内 */
    if ($act === 'revoke') {
        $r   = wx_g_revoke($gid, $uid, (int) ($_POST['id'] ?? 0));
        $msg = [
            'ok'   => '已撤回',
            'late' => '超过 2 分钟了，撤不回来',
            'no'   => '撤不了这条',
            'db'   => '服务器没反应过来，再试一次',
        ][$r] ?? '撤不了这条';
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => $r === 'ok', 'msg' => $msg, 'id' => (int) ($_POST['id'] ?? 0)], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

/* ---------- 3 秒轮询：只拿增量 ---------- */
if ((string) ($_GET['ajax'] ?? '') === '1' && $isMember) {
    $since   = (int) ($_GET['since'] ?? 0);
    $lastDay = (string) ($_GET['day'] ?? '');
    try {
        $st = wx_db()->prepare('SELECT * FROM wx_gchat WHERE gid = ? AND id > ? ORDER BY id ASC LIMIT 50');
        $st->execute([$gid, $since]);
        $rows = $st->fetchAll();
    } catch (Throwable $e) {
        $rows = [];
    }
    $users = wx_g_users($gid);
    $items = [];
    $max   = $since;
    $today = date('Y-m-d', wx_ts());
    foreach ($rows as $m) {
        if (!isset($users[(string) $m['sender']])) {
            $users[(string) $m['sender']] = ['name' => (string) $m['sender'], 'img' => ''];
        }
        $max = max($max, (int) $m['id']);
        $day = date('Y-m-d', (int) $m['created']);
        $items[] = [
            'id'   => (int) $m['id'],
            'date' => $day,
            'day'  => $day !== $lastDay ? ($day === $today ? '今天' : date('M月d日', (int) $m['created'])) : '',
            'html' => wx_g_bubble($uid, $m, $users),
        ];
        $lastDay = $day;
    }
    if ($rows) {
        wx_g_read($gid, $uid);
    }
    /* 群里刚被撤回的：把屏幕上还挂着的那条换成灰字 */
    $rv = [];
    if ($rows) {
        try {
            $st2 = wx_db()->prepare("SELECT id, sender FROM wx_gchat
                WHERE gid = ? AND type = 'revoke' AND id <= ?
                ORDER BY id DESC LIMIT 100");
            $st2->execute([$gid, $max]);
            foreach ($st2->fetchAll() as $x) {
                $rv[] = ['id' => (int) $x['id'], 'mine' => ((string) $x['sender'] === $uid)];
            }
        } catch (Throwable $e) {
            $rv = [];
        }
    }
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => true, 'last' => $max, 'items' => $items, 'purge' => 0, 'revoked' => $rv], JSON_UNESCAPED_UNICODE);
    exit;
}

/* ---------- 首屏 ---------- */
if ($isMember && !$dead) {
    wx_g_read($gid, $uid);
}

$hist  = $isMember || $dead ? wx_g_history($gid, 120) : [];
$users = $hist ? wx_g_users($gid) : [];
$lastMsg = $hist ? $hist[count($hist) - 1] : null;
$lastId  = $lastMsg ? (int) $lastMsg['id'] : 0;
$lastDay = $lastMsg ? date('Y-m-d', (int) $lastMsg['created']) : '';
$count   = wx_g_count($gid);
$isOwner = (string) $g['owner'] === $uid;

wx_page_start($gname, 'msg', [
    'left'  => '<a class="wx-nav-btn" href="./groups.php">返回</a>',
    'right' => '<a class="wx-nav-btn" href="./group_set.php?g=' . rawurlencode($gid) . '">设置</a>',
    'hide_tab' => true,
]);
?>
<div class="wx-chat<?php echo ($isMember && !$dead) ? ' has-bar' : ''; ?>" id="wxChat"
     data-peer="<?php echo h($gid); ?>" data-kind="group"
     data-last="<?php echo (int) $lastId; ?>" data-day="<?php echo h($lastDay); ?>">
    <?php
    $gnotice = wx_g_notice_get($gid);
    if ($gnotice !== '') {
        /* 公告：淡黄横条，文字自己往上滚（显示两行，内容复制一份做无缝循环） */
        $glen = function_exists('mb_strlen') ? mb_strlen($gnotice, 'UTF-8') : strlen($gnotice);
        $grows = max(1, (int) ceil($glen / 22));          /* 大概占几行 */
        $gsec  = max(6, min(40, $grows * 5));             /* 行数越多给的时间越长 */
        echo '<div class="wx-notice">'
            . '<span class="ni">📢</span>'
            . '<div class="wx-nwrap"><div class="wx-nroll" style="animation-duration:' . $gsec . 's">'
            . h($gnotice) . "\n" . h($gnotice)
            . '</div></div></div>';
    } elseif ($isOwner && !$dead) {
        echo '<a class="wx-notice wx-notice-empty" href="./group_set.php?g=' . rawurlencode($gid) . '">'
            . '<span class="ni">📢</span><span class="nt">还没有群公告，点这里写一条</span></a>';
    }
    ?>
    <?php if ($dead): ?>
        <div class="wx-empty">该群已被群主解散<?php echo $hist ? '<br>下面还能看历史消息' : ''; ?></div>
    <?php elseif (!$isMember): ?>
        <div class="wx-empty">你不在这个群里了，看不到消息</div>
    <?php elseif (!$hist): ?>
        <div class="wx-empty">群里还没有人说话<br>说一句打个招呼</div>
    <?php else: ?>
        <?php
        $lastDay = '';
        $todayStr = date('Y-m-d', wx_ts());
        foreach ($hist as $m):
            if (!isset($users[(string) $m['sender']])) {
                $users[(string) $m['sender']] = ['name' => (string) $m['sender'], 'img' => ''];
            }
            $day = date('Y-m-d', (int) $m['created']);
            if ($day !== $lastDay) {
                $lastDay = $day;
                echo '<div class="wx-bubble-tm">'
                    . ($day === $todayStr ? '今天' : h(date('M月d日', (int) $m['created'])))
                    . '</div>';
            }
            echo wx_g_bubble($uid, $m, $users);
        endforeach;
        ?>
    <?php endif; ?>
</div>

<?php if ($isMember && !$dead): ?>
    <?php if ($err !== ''): ?>
        <div class="wx-err" id="wxErr"><?php echo h($err); ?></div>
    <?php endif; ?>

    <form class="wx-cb" id="wxForm" method="post" enctype="multipart/form-data" autocomplete="off">
        <input type="hidden" name="act" value="send" id="wxAct">
        <input type="hidden" name="kind" id="wxKind" value="">

        <button type="button" class="wx-cb-b" id="wxVoiceBtn" aria-label="语音">🎤</button>
        <input class="wx-cb-t" name="text" id="wxText" maxlength="500" placeholder="发消息…" autocomplete="off">
        <button type="button" class="wx-cb-b" id="wxEmojiBtn" aria-label="表情">🙂</button>
        <button type="button" class="wx-cb-b" id="wxPlusBtn" aria-label="更多">＋</button>
        <button type="submit" class="wx-cb-s" id="wxSend">发送</button>

        <div class="wx-hold" id="wxHold" hidden>按住 说话</div>

        <input type="file" name="f_img" id="wxImgPick" accept="image/*" hidden>
        <input type="file" name="f_cam" id="wxCamPick" accept="image/*" capture="environment" hidden>
        <input type="file" name="f_video" id="wxVideoPick" accept="video/*" hidden>
        <input type="file" name="f_file" id="wxFilePick" hidden>
    </form>

    <div class="wx-panel" id="wxEmojiPanel" hidden>
        <?php
        $emos = ['😀','😃','😄','😁','😆','😅','😂','🙂','😊','😍','😘','😜','🤪','😎','🤗','🤔','😐','😴','😭','😡','😱','🥺','👍','👌','🙏','💪','🎉','❤️','💔','🌹','🔥','⭐','🍜','🍉','☕','🎁','🌈','☀️','🌙','⚡','🐶','🐱','🐟','🌸','✅','❌','💯'];
        foreach ($emos as $e) {
            echo '<span class="wx-emo" data-e="' . h($e) . '">' . h($e) . '</span>';
        }
        ?>
        <span class="wx-emo-del" id="wxEmoBack">⌫</span>
    </div>

    <div class="wx-panel" id="wxPlusPanel" hidden>
        <div class="wx-plus-i" data-pick="img"><i>🖼</i><span>相册</span></div>
        <div class="wx-plus-i" data-pick="cam"><i>📷</i><span>拍照</span></div>
        <div class="wx-plus-i" data-pick="video"><i>🎬</i><span>视频</span></div>
        <div class="wx-plus-i" data-pick="file"><i>📎</i><span>文件</span></div>
        <div class="wx-plus-i" data-pick="loc"><i>📍</i><span>位置</span></div>
    </div>

    <div class="wx-rec" id="wxRec" hidden>
        <span class="wx-rec-dot"></span><span id="wxRecT">0.0"</span><span class="wx-rec-tip">松开发送 · 上滑取消</span>
    </div>
<?php endif; ?>
<?php
wx_page_end(['hide_tab' => true]);
