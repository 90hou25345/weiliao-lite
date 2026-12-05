<?php
/* 消息：只做好友之间的私信（不加好友不能发）
 *   msg.php          会话列表
 *   msg.php?u=账号    与某位好友的聊天（文字 / 表情 / 图片 / 拍照 / 语音 / 文件）
 */
declare(strict_types=1);
require __DIR__ . '/ui/inc.php';
require __DIR__ . '/ui/friends.php';
require __DIR__ . '/ui/burn.php';
require __DIR__ . '/ui/groups.php';
wx_tables();
wx_pagepass_gate();

$me  = wx_me();
$uid = wx_uid();
$err = '';

$peer = isset($_GET['u']) ? trim((string) $_GET['u']) : '';

/** 气泡里用的本地路径（判断文件还在不在） */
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

/** 单条消息的气泡行：首屏渲染和 3 秒轮询共用，保证追加进来的和原来一模一样
 *  $nm：气泡上方显示的名字（没备注就是对方昵称，跟群聊同一套样式） */
function wx_bubble_row(string $uid, array $me, array $pu, array $m, string $nm = ''): string
{
    $mine = ((string) $m['sender']) === $uid;
    $type = (string) ($m['type'] ?? 'text');
    $body = (string) $m['body'];
    $meta = (string) ($m['meta'] ?? '');

    /* 撤回：不再气泡，整行换成一句居中的灰字 */
    if ($type === 'revoke') {
        return '<div class="wx-bubble-tm wx-rev" data-id="' . (int) $m['id'] . '">'
            . ($mine ? '你' : '对方') . '撤回了一条消息</div>';
    }

    $live = in_array($type, ['text', 'loc'], true) ? true : is_file(wx_bub_path($body));

    if ($mine) {
        $av = wx_avatar_html((string) $me['img'], (string) $me['name'], 34);
    } else {
        /* 点对方头像 → 进 TA 的朋友圈（备注功能挪到右上角 ···） */
        $av = '<a class="wx-av-link" href="./archives.php?user=' . rawurlencode(wx_user_key((string) $pu['username'])) . '">'
            . wx_avatar_html((string) $pu['img'], (string) $pu['name'], 34) . '</a>';
    }
    $cls = 'wx-bubble-row' . ($mine ? ' mine' : '');

    if (!$live) {
        $inner = '<span class="wx-bub-dead">［该消息已过期或被清理］</span>';
    } elseif ($type === 'image') {
        $inner = '<a href="' . h($body) . '" target="_blank" rel="noreferrer">'
            . '<img class="wx-bub-img" src="' . h($body) . '" alt="图片" loading="lazy"></a>';
    } elseif ($type === 'video') {
        $inner = '<video class="wx-bub-video" src="' . h($body) . '" controls playsinline preload="metadata"></video>';
    } elseif ($type === 'voice') {
        $dur   = (int) $meta;
        $dot   = (!$mine && (int) ($m['isread'] ?? 0) === 0) ? '<span class="wx-vdot"></span>' : '';
        $inner = '<div class="wx-bub-voice" data-src="' . h($body) . '" data-dur="' . $dur . '" data-vid="' . (int) $m['id'] . '" '
            . 'style="width:' . min(200, 76 + $dur * 6) . 'px">'
            . '<span class="wv">)))</span><span class="wd">' . $dur . '"</span></div>' . $dot;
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

    if ($nm === '') {
        $nm = trim((string) $pu['name']) !== '' ? (string) $pu['name'] : (string) $pu['username'];
    }
    $who = $mine ? '' : '<div class="wx-gname">' . h($nm) . '</div>';

    /* 自己发的、2 分钟内的：气泡旁边给一个「撤回」小字（网页上用右键/长按都不方便） */
    $rev = '';
    if ($mine && (wx_ts() - (int) $m['created']) <= 120) {
        $rev = '<div class="wx-revbar"><button type="button" class="wx-rev-txt" data-id="'
            . (int) $m['id'] . '">撤回</button></div>';
    }

    return '<div class="' . $cls . '" data-id="' . (int) $m['id'] . '"' . ($mine ? ' data-mine="1"' : '') . '>' . $av
        . '<div class="wx-bub-wrap">' . $who
        . '<div class="wx-bubble' . ($type === 'text' ? '' : ' wx-bubble-media') . '">' . $inner . '</div>'
        . $rev
        . '</div></div>';
}

/* ---------- 底部导航未读数（导航栏红点用，2 秒级别不必，10 秒轮一次就够） ---------- */
if ((string) ($_GET['ajax'] ?? '') === 'badge') {
    $n = 0;
    if (wx_uid() !== '') {
        $n = (int) wx_chat_unread_total(wx_uid()) + (int) wx_unread() + (int) wx_g_unread_total(wx_uid());
    }
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => true, 'n' => $n], JSON_UNESCAPED_UNICODE);
    exit;
}

/* ---------- 备注映射：md5(md5(账号)) => 备注名
 *   发现页是老页面（没重写），前端拿这张表把作者昵称换成备注名
 */
if ((string) ($_GET['ajax'] ?? '') === 'remarks') {
    $map = [];
    if (wx_uid() !== '') {
        foreach (wx_remark_map(wx_uid()) as $fid => $rm) {
            $map[wx_user_key((string) $fid)] = (string) $rm;
        }
    }
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => true, 'map' => $map], JSON_UNESCAPED_UNICODE);
    exit;
}

/* ---------- 聊天页 ---------- */
if ($peer !== '' && $uid !== '') {
    $st = wx_db()->prepare('SELECT username, name, img FROM user WHERE username = ? LIMIT 1');
    $st->execute([$peer]);
    $pu = $st->fetch();

    if (!$pu) {
        wx_page_start('消息', 'msg', ['left' => '<a class="wx-nav-btn" href="./msg.php">返回</a>']);
        echo '<div class="wx-empty">这个账号不存在</div>';
        wx_page_end(['tab' => 'msg']);
        exit;
    }

    /* 备注存不进库（多半是数据库账号没建表权限）时给出明确提示 */
    if (isset($_GET['rm'])) {
        $err = '备注没存进去：数据库里还没有 wx_remark 表，先在后台导入 wx_remark.sql';
    }
    if (isset($_GET['bf']) && (string) $_GET['bf'] === '0') {
        $err = '自焚没存进去：数据库里应该还没有 wx_burn 表，先导入 wx_burn.sql 再设置';
    }

    $state = wx_friend_state($uid, $peer);

    /* 集市交易放行：从商品页「聊一聊」过来会带 t=商品ID，或两人本来就有交易关系，
       不必是好友也能聊。内容照旧写 wx_chat，所以「消息」页一样列出来、一样有未读数。 */
    $tgid  = isset($_GET['t']) ? (int) $_GET['t'] : 0;
    $trade = false;
    $tg    = null;
    if ($peer !== '' && $uid !== '' && $peer !== $uid) {
        require_once __DIR__ . '/ui/shop.php';
        if ($tgid > 0) {
            $tg = wx_shop_get($tgid);
            if ($tg) {
                $tseller = (string) $tg['uid'];
                if ($tseller === $peer || $tseller === $uid) {
                    $trade = true;
                    wx_shop_link_add($tgid, $tseller, $tseller === $uid ? $peer : $uid);
                }
            }
        }
        if (!$trade && wx_shop_link_has($uid, $peer)) {
            $trade = true;
        }
    }
    if ($trade && $state !== 3) {
        $state = 3;   // 交易关系按好友同等对待：只影响能不能发消息，不动别的
    }
    /* 请求体超过 post_max_size 时 PHP 会清空 $_POST/$_FILES，这里给个能看懂的回话 */
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && empty($_POST) && empty($_FILES) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'err' => '文件太大：服务器单次上限 ' . ini_get('post_max_size')], JSON_UNESCAPED_UNICODE);
        exit;
    }
        /* 3 秒轮询：只取增量，返回拼好的气泡 HTML，前端直接追加，不整页刷新 */
    if ((string) ($_GET['ajax'] ?? '') === '1' && $state === 3) {
        /* 到期自焚的消息在这里真删（wx_burn_gc 内部 10 分钟节流，不会每次轮询都扫表） */
        $purged  = wx_burn_gc();
        $rnm     = wx_remark_of($uid, $peer);
        $rnm     = $rnm !== '' ? $rnm : (string) $pu['name'];
        $since   = (int) ($_GET['since'] ?? 0);
        $lastDay = (string) ($_GET['day'] ?? '');
        $st = wx_db()->prepare(
            'SELECT * FROM wx_chat WHERE id > ? AND ((sender = ? AND receiver = ?) OR (sender = ? AND receiver = ?)) ORDER BY id ASC LIMIT 50'
        );
        $st->execute([$since, $uid, $peer, $peer, $uid]);
        $rows = $st->fetchAll();

        $today = date('Y-m-d', wx_ts());
        $items = [];
        $max   = $since;
        foreach ($rows as $m) {
            $max = max($max, (int) $m['id']);
            $day = date('Y-m-d', (int) $m['created']);
            $items[] = [
                'id'   => (int) $m['id'],
                'date' => $day,
                'day'  => $day !== $lastDay ? ($day === $today ? '今天' : date('M月d日', (int) $m['created'])) : '',
                'html' => wx_bubble_row($uid, $me, $pu, $m, $rnm),
            ];
            $lastDay = $day;
        }
        if ($rows) {
            wx_chat_mark_read($uid, $peer);
        }
        /* 对方刚撤回的消息：把屏幕上还挂着的那条换成灰字 */
        $rv = [];
        try {
            $st2 = wx_db()->prepare(
                "SELECT id, sender FROM wx_chat
                 WHERE ((sender = ? AND receiver = ?) OR (sender = ? AND receiver = ?))
                   AND type = 'revoke' AND id <= ?
                 ORDER BY id DESC LIMIT 100"
            );
            $st2->execute([$uid, $peer, $peer, $uid, $max]);
            foreach ($st2->fetchAll() as $x) {
                $rv[] = ['id' => (int) $x['id'], 'mine' => ((string) $x['sender'] === $uid)];
            }
        } catch (Throwable $e) {
            $rv = [];
        }
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => true, 'last' => $max, 'items' => $items, 'purge' => (int) $purged, 'revoked' => $rv], JSON_UNESCAPED_UNICODE);
        exit;
    }
$act   = (string) ($_POST['act'] ?? '');

    /* 听了语音 → 这条标已读，红点消失 */
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && $act === 'voice_read') {
        wx_voice_read($uid, (int) ($_POST['id'] ?? 0));
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => true], JSON_UNESCAPED_UNICODE);
        exit;
    }

    /* 撤回：只能撤自己发的，2 分钟内 */
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && $act === 'revoke') {
        $r = wx_chat_revoke($uid, (int) ($_POST['id'] ?? 0));
        $msg = [
            'ok'   => 'ok',
            'late' => '超过 2 分钟了，撤不回来',
            'no'   => '撤不了这条',
            'db'   => '服务器没反应过来，再试一次',
        ][$r] ?? '撤不了这条';
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => $r === 'ok', 'msg' => $msg, 'id' => (int) ($_POST['id'] ?? 0)], JSON_UNESCAPED_UNICODE);
        exit;
    }

    /* 设置备注：只影响自己这边显示的名字，不改 TA 的昵称 */
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && $act === 'remark') {
        $ok = wx_remark_set($uid, $peer, (string) ($_POST['remark'] ?? ''));
        header('Location: ./msg.php?u=' . rawurlencode($peer) . ($ok ? '' : '&rm=0'));
        exit;
    }

    /* 消息自焚：一个会话一套设置，双方共享 */
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && $act === 'burn' && $state === 3) {
        $ttl = (int) ($_POST['ttl'] ?? 0);
        $r   = wx_burn_set($uid, $peer, $ttl);
        header('Location: ./msg.php?u=' . rawurlencode($peer) . ($r < 0 ? '&bf=0' : '&bf=1'));
        exit;
    }

    /* 发位置：只收经纬度，不带附件 */
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && $act === 'loc' && $state === 3) {
        $ajax = (string) ($_POST['ajax'] ?? '') === '1';
        $lat  = (float) ($_POST['lat'] ?? 0);
        $lng  = (float) ($_POST['lng'] ?? 0);
        $out  = ['ok' => false, 'err' => '定位坐标不对'];
        if ($lat > -90 && $lat < 90 && $lng > -180 && $lng < 180 && !($lat === 0.0 && $lng === 0.0)) {
            $out = wx_chat_send($uid, $peer, sprintf('%.6F,%.6F', $lat, $lng), 'loc', '')
                ? ['ok' => true]
                : ['ok' => false, 'err' => '位置没存进去，再试一次'];
        }
        if ($ajax) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode($out, JSON_UNESCAPED_UNICODE);
            exit;
        }
        header('Location: ./msg.php?u=' . rawurlencode($peer));
        exit;
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && $act === 'add') {
        if (wx_friend_add($uid, $peer)) {
            header('Location: ./msg.php?u=' . rawurlencode($peer));
            exit;
        }
        $err = '加好友失败';
    } elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && $state !== 3) {
        if ((string) ($_POST['ajax'] ?? '') === '1') {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'err' => '还不是好友，先加好友再聊'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $err = '还不是好友，先加好友再聊';
    } elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && $act === 'send') {
        $text = (string) ($_POST['text'] ?? '');
        if (trim($text) === '') {
            $err = '说点什么再发';
        } elseif (wx_chat_send($uid, $peer, $text)) {
            header('Location: ./msg.php?u=' . rawurlencode($peer));
            exit;
        } else {
            $err = '消息没发出去，再试一次';
        }
    } elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && $act === 'media') {
        $ajax = (string) ($_POST['ajax'] ?? '') === '1';
        $kind = (string) ($_POST['kind'] ?? 'file');
        $up   = wx_chat_upload(wx_pick_upload($kind), $kind);
        if (!$up['ok']) {
            if ($ajax) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['ok' => false, 'err' => $up['err']], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $err = $up['err'];
        } else {
            $meta = $up['meta'];
            if ($up['type'] === 'voice') {
                $meta = (string) max(1, (int) ($_POST['dur'] ?? 0));
            }
            if (wx_chat_send($uid, $peer, $up['url'], $up['type'], $meta)) {
                if ($ajax) {
                    header('Content-Type: application/json; charset=utf-8');
                    echo json_encode(['ok' => true, 'url' => $up['url']], JSON_UNESCAPED_UNICODE);
                    exit;
                }
                header('Location: ./msg.php?u=' . rawurlencode($peer));
                exit;
            }
            if ($ajax) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['ok' => false, 'err' => '消息没存进去，再试一次'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $err = '消息没发出去，再试一次';
        }
    }

    if ($state === 3) {
        wx_chat_mark_read($uid, $peer);
    }

    $hist = $state === 3 ? wx_chat_history($uid, $peer, 120) : [];
    $lastMsg = $hist ? $hist[count($hist) - 1] : null;
    $lastId  = $lastMsg ? (int) $lastMsg['id'] : 0;
    $lastDay = $lastMsg ? date('Y-m-d', (int) $lastMsg['created']) : '';

    $rm  = wx_remark_of($uid, $peer);
    $who = $pu['name'] !== '' ? (string) $pu['name'] : $peer;

    $burn = $state === 3 ? wx_burn_get($uid, $peer) : ['ttl' => 0, 'start' => 0, 'setter' => ''];
    $burnTtl  = (int) $burn['ttl'];
    $burnNodb = !empty($burn['nodb']);
    if ($burnNodb && $err === '') {
        $err = '自焚还没装好：数据库里没有 wx_burn 表，先把 wx_burn.sql 导进去';
    }

    wx_page_start($rm !== '' ? $rm : $who, 'msg', [
        'left'  => '<a class="wx-nav-btn" href="./msg.php">返回</a>',
        'right' => '<button class="wx-nav-btn" type="button" id="wxMore">设置</button>',
        'hide_tab' => true,
    ]);
    ?>
    <?php if ($trade && is_array($tg)): ?>
        <div class="wx-burnbar" id="wxTradeBar" style="background:#FFF9EC;color:#8A6A1F">
            正在咨询「<?php echo h(mb_substr((string) $tg['title'], 0, 18, 'UTF-8')); ?>」· 谈好再下单，钱在平台托管
        </div>
    <?php endif; ?>
    <?php if ($burnTtl > 0): ?>
        <div class="wx-burnbar" id="wxBurnBar"><?php echo h(wx_burn_note($burnTtl)); ?></div>
    <?php endif; ?>
    <div class="wx-chat<?php echo $state === 3 ? ' has-bar' : ''; ?>" id="wxChat" data-peer="<?php echo h($peer); ?>" data-last="<?php echo (int) $lastId; ?>" data-day="<?php echo h($lastDay); ?>">
        <?php if ($state !== 3): ?>
            <div class="wx-empty">
                还不是好友，加一下才能发消息
                <form method="post" style="margin-top:14px">
                    <input type="hidden" name="act" value="add">
                    <button class="wx-btn" type="submit" style="max-width:200px;margin:0 auto">加为好友</button>
                </form>
            </div>
        <?php elseif (!$hist): ?>
            <div class="wx-empty">还没有聊天记录<br>发一句打个招呼</div>
        <?php else: ?>
            <?php
            $lastDay = '';
            $todayStr = date('Y-m-d', wx_ts());
            foreach ($hist as $m):
                $day = date('Y-m-d', (int) $m['created']);
                if ($day !== $lastDay) {
                    $lastDay = $day;
                    echo '<div class="wx-bubble-tm">'
                        . ($day === $todayStr ? '今天' : h(date('M月d日', (int) $m['created'])))
                        . '</div>';
                }
                echo wx_bubble_row($uid, $me, $pu, $m, $rm !== '' ? $rm : (string) $pu['name']);
            endforeach;
            ?>
        <?php endif; ?>
    </div>

    <!-- 右上「···」菜单：备注 / 消息自焚 -->
    <div class="wx-mask" id="wxMoreMask" hidden>
        <div class="wx-sheet wx-menu">
            <div class="wx-menu-i" data-open="wxRmMask">备注</div>
            <?php if ($state === 3): ?>
                <div class="wx-menu-i" data-open="wxBfMask">消息自焚
                    <span class="wx-menu-s"><?php
                    if ($burnNodb) {
                        echo '未装';
                    } else {
                        echo $burnTtl > 0 ? '已开 · ' . h(wx_burn_label($burnTtl)) : '未开';
                    }
                    ?></span>
                </div>
            <?php endif; ?>
            <div class="wx-menu-i wx-menu-c" data-close>取消</div>
        </div>
    </div>

    <!-- 备注弹层 -->
    <div class="wx-mask" id="wxRmMask" hidden>
        <div class="wx-sheet">
            <div class="wx-sheet-t">设置备注</div>
            <form method="post">
                <input type="hidden" name="act" value="remark">
                <input class="wx-rm-in" name="remark" maxlength="20" value="<?php echo h($rm); ?>" placeholder="给 TA 起个名字" autocomplete="off">
                <div class="wx-sheet-note">只改你自己看到的称呼，TA 那边还是原昵称。留空保存就是去掉备注。</div>
                <div class="wx-sheet-b">
                    <button type="button" class="wx-btn ghost" data-close>取消</button>
                    <button type="submit" class="wx-btn">保存</button>
                </div>
            </form>
        </div>
    </div>

    <?php if ($state === 3): ?>
    <!-- 消息自焚弹层 -->
    <div class="wx-mask" id="wxBfMask" hidden>
        <div class="wx-sheet">
            <div class="wx-sheet-t">消息自焚</div>
            <div class="wx-sheet-note">开启后你和对方的消息到期都会自动消失。只对开启之后发的新消息生效，以前的记录不动；对方那边也能看到，任一方都能改。</div>
            <form method="post">
                <input type="hidden" name="act" value="burn">
                <div class="wx-bf-list">
                    <?php foreach (wx_burn_ttls() as $t => $lb): ?>
                        <button class="wx-bf-i<?php echo $burnTtl === (int) $t ? ' on' : ''; ?>" type="submit" name="ttl" value="<?php echo (int) $t; ?>">
                            <span><?php echo h($lb); ?></span><em>✓</em>
                        </button>
                    <?php endforeach; ?>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>
    <script>
    (function () {
        var b = document.getElementById('wxMore');
        var menu = document.getElementById('wxMoreMask');
        if (!b || !menu) return;

        function open(id) {
            var el = document.getElementById(id);
            if (!el) return;
            el.hidden = false;
            if (id === 'wxRmMask') {
                var i = el.querySelector('.wx-rm-in');
                if (i) {
                    setTimeout(function () {
                        i.focus();
                        try { i.setSelectionRange(i.value.length, i.value.length); } catch (e) { }
                    }, 60);
                }
            }
        }

        b.addEventListener('click', function () { menu.hidden = false; });

        menu.addEventListener('click', function (e) {
            var t = e.target.closest ? e.target.closest('[data-open],[data-close]') : null;
            if (!t) {
                if (e.target === menu) menu.hidden = true;
                return;
            }
            menu.hidden = true;
            if (t.hasAttribute('data-open')) {
                setTimeout(function () { open(t.getAttribute('data-open')); }, 180);
            }
        });

        document.querySelectorAll('.wx-mask').forEach(function (m) {
            if (m === menu) return;
            m.addEventListener('click', function (e) {
                if (e.target === m || (e.target.closest && e.target.closest('[data-close]'))) {
                    m.hidden = true;
                }
            });
        });
    })();
    </script>

    <?php if ($state === 3): ?>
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
    exit;
}

/* ---------- 会话列表 ---------- */
wx_page_start('消息', 'msg');

if ($uid === '') {
    echo '<div class="wx-empty">登录后才能收发消息<br><a class="wx-link" href="./login.php">去登录</a></div>';
    wx_page_end(['tab' => 'msg']);
    exit;
}

$threads = wx_chat_threads($uid);
/* 打开「消息」列表也顺手跑一趟到期清理（内部 10 分钟节流） */
wx_burn_gc();

/* 官方群入口：管理员建的群，谁都能看见、谁都能进，单独排在最上面 */
$ofs = wx_g_official_list();
if ($ofs) {
    $opv = wx_g_preview((string) $ofs[0]['gid']);
    echo '<a class="wx-row" href="./official.php">';
    echo wx_group_avatar(46, '', true);
    echo '<div class="wx-row-main">';
    echo '<div class="wx-row-top"><em class="wx-tt wx-tt-owner">官方</em><span class="wx-row-nm">官方群</span>';
    echo '<span class="wx-row-tm">' . count($ofs) . ' 个</span></div>';
    echo '<div class="wx-row-pv">' . ($opv !== '' ? '最新：' . h($opv) : '管理员建的群，有问题直接进去说') . '</div>';
    echo '</div>';
    echo '<span class="wx-join">看看</span>';
    echo '</a>';
}

/* 群聊入口：放在会话列表最上面，未读数一起带上 */
$gl = wx_g_list($uid);
$gc = count($gl);
$gn = 0;
foreach ($gl as $x) {
    if ((int) $x['status'] === 0) {
        $gn += (int) $x['unread'];
    }
}
echo '<a class="wx-row" href="./groups.php">';
echo wx_group_avatar(46);
echo '<div class="wx-row-main">';
echo '<div class="wx-row-top"><span class="wx-row-nm">群聊</span>';
echo '<span class="wx-row-tm">' . ($gc > 0 ? $gc . ' 个' : '还没建') . '</span></div>';
echo '<div class="wx-row-pv">' . ($gc > 0 ? '点进去看我的群聊' : '自己建一个，把好友拉进来') . '</div>';
echo '</div>';
if ($gn > 0) {
    echo '<span class="wx-row-bg">' . ($gn > 99 ? '99+' : $gn) . '</span>';
}
echo '</a>';

if (!$threads) {
    $fc = wx_friend_count($uid);
    echo '<div class="wx-empty">';
    echo $fc > 0 ? '还没有聊天，去通讯录找好友说两句' : '还没有好友，先去通讯录加一个';
    echo '<div style="margin-top:16px"><a class="wx-link" href="./contacts.php">去通讯录</a></div>';
    echo '</div>';
} else {
    foreach ($threads as $t) {
        echo '<a class="wx-row" href="./msg.php?u=' . rawurlencode((string) $t['peer']) . '">';
        echo wx_avatar_html((string) $t['img'], (string) $t['name'], 46);
        echo '<div class="wx-row-main">';
        echo '<div class="wx-row-top"><span class="wx-row-nm">' . h($t['name']) . '</span>';
        echo '<span class="wx-row-tm">' . h(wx_time_ago(date('Y-m-d H:i:s', (int) $t['created']))) . '</span></div>';
        echo '<div class="wx-row-pv">' . ($t['mine'] ? '你：' : '') . h(wx_chat_preview($t)) . '</div>';
        echo '</div>';
        if ((int) $t['unread'] > 0) {
            echo '<span class="wx-row-bg">' . ((int) $t['unread'] > 99 ? '99+' : (int) $t['unread']) . '</span>';
        }
        echo '</a>';
    }
}

wx_page_end(['tab' => 'msg']);
