<?php
/* 群设置：成员、拉人、退群、解散（只有群主能解散，群主不能退） */
declare(strict_types=1);
require __DIR__ . '/ui/inc.php';
require __DIR__ . '/ui/friends.php';
require __DIR__ . '/ui/groups.php';
wx_tables();
wx_pagepass_gate();

$uid = wx_uid();

/* ---------- 群不存在 / 没登录 ---------- */
if ($uid === '') {
    wx_page_start('群设置', 'msg', ['left' => '<a class="wx-nav-btn" href="./groups.php">返回</a>']);
    echo '<div class="wx-empty">请先<a class="wx-link" href="./login.php">登录</a></div>';
    wx_page_end(['tab' => 'msg']);
    exit;
}
/* 群号从 URL（GET 优先，其次 POST）拿 */
$gid = isset($_GET['g']) ? trim((string) $_GET['g']) : '';
if ($gid === '' && isset($_POST['g'])) {
    $gid = trim((string) $_POST['g']);
}
$g = $gid !== '' ? wx_g_get($gid) : null;

$tit = '群设置';
wx_page_start($tit, 'msg', ['left' => '<a class="wx-nav-btn" href="./groups.php">返回</a>']);

if (!$g) {
    echo '<div class="wx-empty">这个群不存在，或者被删了</div>';
    wx_page_end(['tab' => 'msg']);
    exit;
}

$gid2  = (string) $g['gid'];
$gname = (string) $g['name'];
$dead  = (int) $g['status'] !== 0;

if (!wx_g_is_member($gid2, $uid) && !$dead) {
    echo '<div class="wx-empty">你不在这个群里</div>';
    wx_page_end(['tab' => 'msg']);
    exit;
}

$isOwner = (string) $g['owner'] === $uid;
$msg     = '';
$bad     = '';

/* ---------- 改群名（只有群主能改） ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['act'] ?? '') === 'rename' && !$dead) {
    $rst = wx_g_rename($gid2, $uid, (string) ($_POST['name'] ?? ''));
    if ($rst === 'ok') {
        $g     = wx_g_get($gid2) ?: $g;
        $gname = (string) $g['name'];
        $msg   = '群名已改好，群里所有人看到的就是新名字';
    } elseif ($rst === 'denied') {
        $bad = '只有群主能改群名';
    } elseif ($rst === 'empty') {
        $bad = '群名不能空着';
    } elseif ($rst === 'nomem') {
        $bad = '这个群已经解散了，改不了';
    } else {
        $bad = '改不了，再试一次';
    }
}

/* ---------- 踢人（只有群主能踢） ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['act'] ?? '') === 'kick' && !$dead) {
    $ku  = trim((string) ($_POST['u'] ?? ''));
    $rst = wx_g_kick($gid2, $uid, $ku);
    if ($rst === 'ok') {
        $msg = '已把这个人移出群，TA 看不到群消息，也不能凭群号自己回来';
    } elseif ($rst === 'denied') {
        $bad = '只有群主能踢人';
    } elseif ($rst === 'owner') {
        $bad = '群主踢不了自己，要结束就解散群';
    } elseif ($rst === 'nomem') {
        $bad = '这个人已经不在群里了';
    } else {
        $bad = '踢不出去，再试一次';
    }
}

/* ---------- 群公告（只有群主能改） ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['act'] ?? '') === 'notice' && !$dead) {
    if (!$isOwner) {
        $bad = '只有群主能改群公告';
    } else {
        $nt = (string) ($_POST['notice'] ?? '');
        if (wx_g_notice_set($gid2, $nt)) {
            $msg = trim($nt) === '' ? '公告已清空' : '公告已保存，群里的人都能看到了';
        } else {
            $bad = '保存失败：upload 目录写不进去';
        }
    }
}

/* ---------- 颁头衔（只有群主能颁） ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['act'] ?? '') === 'title' && !$dead) {
    $tu  = trim((string) ($_POST['u'] ?? ''));
    $tl  = (int) ($_POST['lv'] ?? 0);
    $tt  = (string) ($_POST['title'] ?? '');
    $rst = $tu === '' ? 'bad' : wx_g_title_set($gid2, $tu, $tl, $tt, $uid);
    if ($rst === 'ok') {
        $lvnm = wx_g_tt_levels()[$tl]['name'] ?? '萌新';
        $msg  = '头衔已颁好：' . $lvnm . (wx_g_title_clean($tt) !== '' ? ' · ' . wx_g_title_clean($tt) : '');
    } elseif ($rst === 'denied') {
        $bad = '你不是这个群的群主，颁不了（只认建群那个人）';
    } elseif ($rst === 'nosql') {
        $bad = '头衔表还没装好：数据库里导一次 wx_gtitle.sql 再来';
    } elseif ($rst === 'nomem') {
        $bad = '这个人不在群里，或者群已解散';
    } else {
        $bad = '没选人';
    }
}

$tts   = wx_g_tt_map($gid2);
$roles = wx_g_roles($gid2);

/* ---------- 拉人 ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['act'] ?? '') === 'invite' && !$dead) {
    $sel = isset($_POST['m']) && is_array($_POST['m']) ? $_POST['m'] : [];
    $n   = $sel ? wx_g_add($gid2, $uid, $sel) : 0;
    $msg = $n > 0 ? '已拉进 ' . $n . ' 个人' : '没拉成：勾的人可能已经在群里，或者不是你的好友';
    if ($n > 0) {
        $g = wx_g_get($gid2) ?: $g;
    }
}

/* ---------- 退群 ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['act'] ?? '') === 'quit' && !$dead) {
    $r = wx_g_quit($gid2, $uid);
    if ($r === 'ok') {
        header('Location: ./groups.php');
        exit;
    }
    $bad = $r === 'owner' ? '群主不能退群，只能解散' : '退群失败，再试一次';
}

/* ---------- 解散 ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['act'] ?? '') === 'dismantle') {
    if (wx_g_dismantle($gid2, $uid)) {
        $msg = '群已解散：成员和全部聊天记录都清掉了';
        $g   = wx_g_get($gid2) ?: $g;
        $dead = true;
    } else {
        $bad = '解散失败：只有群主能解散这个群';
    }
}

$members = wx_g_members($gid2);
$ownNm   = '';
foreach ($members as $mm) {
    if ((string) $mm['uid'] === (string) $g['owner']) {
        $ownNm = trim((string) $mm['name']);
        if ($ownNm === '') {
            $ownNm = (string) $mm['uid'];
        }
        break;
    }
}
?>
<div class="wx-sect">群资料</div>
<div class="wx-row">
    <?php echo wx_group_avatar(46, $gid2, wx_g_is_official($g)); ?>
    <div class="wx-row-main">
        <div class="wx-row-top"><?php if (wx_g_is_official($g)): ?><em class="wx-tt wx-tt-owner">官方群</em><?php endif; ?><span class="wx-row-nm"><?php echo h($gname); ?></span></div>
        <div class="wx-row-pv">群号 <span class="wx-gid"><?php echo h($gid2); ?></span><button type="button" class="wx-copy" data-copy="<?php echo h($gid2); ?>">复制</button> · <?php echo count($members); ?> 人 · 群主 <?php echo h($ownNm !== '' ? $ownNm : (string) $g['owner']); ?><?php echo $dead ? ' · 已解散' : ''; ?></div>
    </div>
</div>

<?php if ($msg !== ''): ?>
    <div style="background:#EAF9F0;color:#0A8F5B;font-size:13px;padding:9px 16px"><?php echo h($msg); ?></div>
<?php endif; ?>
<?php if ($bad !== ''): ?>
    <div style="background:#FFF0EF;color:#C4382F;font-size:13px;padding:9px 16px"><?php echo h($bad); ?></div>
<?php endif; ?>

<?php if ($isOwner && !$dead): ?>
<div class="wx-sect">群名称</div>
<div style="padding:10px 16px 14px">
    <form method="post" style="display:flex;gap:8px;align-items:center">
        <input type="hidden" name="act" value="rename">
        <input type="hidden" name="g" value="<?php echo h($gid2); ?>">
        <input name="name" maxlength="30" value="<?php echo h($gname); ?>" placeholder="群名字最多 30 字"
               style="flex:1;min-width:0;height:42px;border:1px solid var(--line);border-radius:8px;padding:0 12px;font-size:15px;background:var(--card);color:var(--txt);outline:none">
        <button class="wx-btn" type="submit" style="flex:none;width:auto;padding:0 18px;height:42px">保存</button>
    </form>
    <div class="wx-note" style="padding:6px 0 0">只有群主能改。改完群里所有人看到的都是新名字，聊天记录不受影响。</div>
</div>
<?php endif; ?>

<?php $gnotice = wx_g_notice_get($gid2); ?>
<div class="wx-sect">群公告</div>
<?php if ($isOwner && !$dead): ?>
<div style="padding:10px 16px 14px">
    <form method="post">
        <input type="hidden" name="act" value="notice">
        <textarea class="wx-notice-edit" name="notice" maxlength="200" rows="4"
                  placeholder="写点给群里所有人看的话，比如群规、活动时间…"><?php echo h($gnotice); ?></textarea>
        <div class="wx-note" style="padding:6px 0 0">最多 200 字，可以换行。群里的人进聊天页，会在最上面看到一条淡黄横条，文字自动往上滚着显示，不用点。</div>
        <button class="wx-btn" type="submit" style="margin-top:10px">保存公告</button>
    </form>
</div>
<?php elseif ($gnotice !== ''): ?>
<div class="wx-row">
    <div class="wx-row-main">
        <div class="wx-row-pv" style="color:#8a6d1f">📢 <?php echo nl2br(h($gnotice)); ?></div>
    </div>
</div>
<?php else: ?>
<div class="wx-note" style="padding:8px 16px;font-size:12px">群主还没写公告</div>
<?php endif; ?>

<div class="wx-sect">成员 · <?php echo count($members); ?></div>
<?php if ($isOwner && !wx_g_title_ready()): ?>
    <div class="wx-note" style="padding:8px 16px;font-size:12px">头衔功能还没启用：在数据库里导一次 <b>wx_gtitle.sql</b> 就能用了（只导这一次，以后不用再导）。</div>
<?php endif; ?>
<?php foreach ($members as $m):
    $nm = trim((string) $m['name']);
    if ($nm === '') {
        $nm = (string) $m['uid'];
    }
    $mu  = (string) $m['uid'];
    $mr  = $roles[$mu] ?? (int) $m['role'];
    $mlv = $tts[$mu]['lv'] ?? 0;
    $mtt = $tts[$mu]['title'] ?? '';
    ?>
    <div class="wx-row">
        <?php echo wx_avatar_html((string) $m['img'], $nm, 44); ?>
        <div class="wx-row-main">
            <div class="wx-row-top"><?php echo wx_g_tt_tag($mr, $mlv, $mtt); ?><span class="wx-row-nm"><?php echo h($nm); ?></span></div>
            <div class="wx-row-pv"><?php echo h($mu); ?></div>
        </div>
        <?php if (!$dead && $isOwner): ?>
            <button type="button" class="wx-ttl-set" data-u="<?php echo h($mu); ?>"
                    data-nm="<?php echo h($nm); ?>" data-lv="<?php echo $mlv; ?>"
                    data-cur="<?php echo h($mtt); ?>">颁头衔</button>
        <?php endif; ?>
        <?php if (!$dead && $isOwner && $mu !== (string) $g['owner']): ?>
            <form method="post" style="flex:none;display:flex;margin:0"
                  onsubmit="return confirm('把 TA 移出这个群？移出后 TA 看不到群消息，也不能凭群号自己回来。');">
                <input type="hidden" name="act" value="kick">
                <input type="hidden" name="u" value="<?php echo h($mu); ?>">
                <button type="submit" class="wx-kick">踢出</button>
            </form>
        <?php endif; ?>
    </div>
<?php endforeach; ?>

<?php if (!$dead): ?>
    <?php
    /* 还能拉谁：自己的好友里还没进群的那些 */
    $friends = wx_friend_list($uid);
    $in = [];
    foreach ($members as $m) {
        $in[(string) $m['uid']] = true;
    }
    $can = [];
    foreach ($friends as $f) {
        if (trim((string) $f['name']) === '') {
            continue;
        }
        if (isset($in[(string) $f['username']])) {
            continue;
        }
        $can[] = $f;
    }
    ?>
    <?php if ($can): ?>
        <div class="wx-sect">拉好友进来</div>
        <div class="wx-form">
            <form method="post">
                <input type="hidden" name="act" value="invite">
                <input type="hidden" name="g" value="<?php echo h($gid2); ?>">
                <div class="wx-pick">
                    <?php foreach ($can as $f): ?>
                        <label class="wx-pick-i">
                            <input type="checkbox" name="m[]" value="<?php echo h((string) $f['username']); ?>">
                            <?php echo wx_avatar_html((string) $f['img'], (string) $f['name'], 38); ?>
                            <span class="nm"><?php echo h((string) $f['name']); ?></span>
                            <span class="ck">✓</span>
                        </label>
                    <?php endforeach; ?>
                </div>
                <div class="wx-bar" style="padding:14px 0 4px">
                    <button class="wx-btn" type="submit">拉进群</button>
                </div>
            </form>
        </div>
    <?php endif; ?>

    <div class="wx-sect">群操作</div>
    <div class="wx-form">
        <form method="post" onsubmit="return confirm('确定要退出这个群吗？');">
            <input type="hidden" name="act" value="quit">
            <input type="hidden" name="g" value="<?php echo h($gid2); ?>">
            <button class="wx-btn" type="submit">退出群聊</button>
        </form>

        <?php if ($isOwner): ?>
            <form method="post" style="margin-top:10px" onsubmit="return confirm('解散会把这个群、成员和全部聊天记录一起删掉，删了找不回来。确定？');">
                <input type="hidden" name="act" value="dismantle">
                <input type="hidden" name="g" value="<?php echo h($gid2); ?>">
                <button class="wx-btn" type="submit" style="background:#E64340">解散这个群</button>
            </form>
        <?php endif; ?>
    </div>
    <div class="wx-note">群主不能退群，要结束只能解散。解散 = 群和聊天记录一起删掉，不可恢复。</div>
<?php else: ?>
    <div class="wx-note">这个群已经解散，数据已清空。</div>
<?php endif; ?>

<div class="wx-bar" style="padding:16px">
    <a class="wx-btn" href="./group.php?g=<?php echo rawurlencode($gid2); ?>">返回聊天</a>
</div>

<div class="wx-mask" id="wxTtlMask" hidden>
    <div class="wx-sheet">
        <div class="wx-sheet-t" id="wxTtlT">颁头衔</div>
        <form method="post" id="wxTtlForm">
            <input type="hidden" name="act" value="title">
            <input type="hidden" name="g" value="<?php echo h($gid2); ?>">
            <input type="hidden" name="u" id="wxTtlU" value="">
            <input type="hidden" name="lv" id="wxTtlLv" value="0">
            <div class="wx-tt-lbl" style="padding:0 2px 8px">群主自带七彩签，不用颁；下面这些给普通成员挑。</div>
            <div class="wx-tt-grid">
                <?php foreach (wx_g_tt_levels() as $k => $L): ?>
                    <button type="button" class="wx-tt-pick" data-lv="<?php echo (int) $k; ?>"><?php echo h($L['name']); ?></button>
                <?php endforeach; ?>
            </div>
            <div class="wx-tt-lbl">自定义名字：留空就用等级默认名，最多 10 字</div>
            <input class="wx-ttl-in" id="wxTtlIn" name="title" maxlength="10" placeholder="比如：资源组、翻译官">
            <div class="wx-bar" style="padding:14px 0 4px">
                <button type="button" class="wx-btn ghost" data-x>关闭</button>
                <button type="submit" class="wx-btn" style="background:#FF8A00">保存</button>
            </div>
        </form>
    </div>
</div>
<script>
    (function () {
        var m = document.getElementById('wxTtlMask');
        if (!m) { return; }
        var fu = document.getElementById('wxTtlU'),
            flv = document.getElementById('wxTtlLv'),
            fin = document.getElementById('wxTtlIn'),
            ft = document.getElementById('wxTtlT');
        var picks = m.querySelectorAll('.wx-tt-pick');
        function pick(lv) {
            flv.value = lv;
            for (var i = 0; i < picks.length; i++) {
                var on = picks[i].getAttribute('data-lv') === String(lv);
                picks[i].className = on ? 'wx-tt-pick on' : 'wx-tt-pick';
            }
        }
        for (var i = 0; i < picks.length; i++) {
            picks[i].addEventListener('click', function () {
                pick(this.getAttribute('data-lv'));
            });
        }
        var list = document.querySelectorAll('.wx-ttl-set');
        for (var j = 0; j < list.length; j++) {
            list[j].addEventListener('click', function () {
                fu.value = this.getAttribute('data-u') || '';
                fin.value = this.getAttribute('data-cur') || '';
                ft.textContent = '给 ' + (this.getAttribute('data-nm') || '') + ' 颁头衔';
                pick(this.getAttribute('data-lv') || '0');
                m.hidden = false;
            });
        }
        m.addEventListener('click', function (e) {
            if (e.target === m || (e.target.hasAttribute && e.target.hasAttribute('data-x'))) {
                m.hidden = true;
            }
        });
    })();
</script>
<?php
wx_page_end(['tab' => 'msg']);
