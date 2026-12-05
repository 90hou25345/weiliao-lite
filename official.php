<?php
/* 官方群：管理员建的群，谁都能看见、谁都能自己进 */
declare(strict_types=1);
require __DIR__ . '/ui/inc.php';
require __DIR__ . '/ui/friends.php';
require __DIR__ . '/ui/groups.php';
wx_tables();
wx_pagepass_gate();

$uid = wx_uid();

/* 点「加入」：直接进群再跳到聊天页 */
$go = isset($_GET['join']) ? trim((string) $_GET['join']) : '';
$bad = '';
if ($go !== '') {
    if ($uid === '') {
        header('Location: ./login.php');
        exit;
    }
    if (wx_g_is_kicked($go, $uid)) {
        $bad = '你被这个群的群主移出去过，想回去只能让群主再拉你';
    } elseif (wx_g_join($go, $uid)) {
        header('Location: ./group.php?g=' . rawurlencode($go));
        exit;
    } else {
        $bad = '进不去：这个群可能已经解散，或者不是官方群';
    }
}

$list = wx_g_official_list();

wx_page_start('官方群', 'msg', [
    'left'  => '<a class="wx-nav-btn" href="./msg.php">返回</a>',
    'right' => '',
]);
?>
<div class="wx-note" style="padding:12px 16px;font-size:12.5px">
    这里是管理员建的官方群，不用邀请、不用等同意，点哪个都能直接进去反馈问题。
</div>
<?php if (!empty($bad)): ?>
    <div style="background:#FFF0EF;color:#C4382F;font-size:13px;padding:9px 16px"><?php echo h($bad); ?></div>
<?php endif; ?>

<?php if (!$list): ?>
    <div class="wx-empty">
        管理员还没建官方群<br>
        <span style="font-size:12px;color:#9A9A9A">（管理员账号：<?php echo h(implode(' / ', wx_g_official_owners())); ?>）</span>
    </div>
<?php else: ?>
    <?php foreach ($list as $g):
        $gid  = (string) $g['gid'];
        $nm   = trim((string) $g['name']);
        if ($nm === '') {
            $nm = $gid;
        }
        $cnt  = wx_g_count($gid);
        $in   = $uid !== '' && wx_g_is_member($gid, $uid);
        $pv   = wx_g_preview($gid);
        ?>
        <a class="wx-row" href="./<?php echo $in ? 'group.php?g=' . rawurlencode($gid) : 'official.php?join=' . rawurlencode($gid); ?>">
            <?php echo wx_group_avatar(46, $gid, true); ?>
            <div class="wx-row-main">
                <div class="wx-row-top">
                    <span class="wx-row-nm"><?php echo h($nm); ?></span>
                    <span class="wx-row-tm"><?php echo $cnt; ?> 人</span>
                </div>
                <div class="wx-row-pv"><?php echo $pv !== '' ? '最新：' . h($pv) : '群里还没人说话'; ?></div>
            </div>
            <?php if ($in): ?>
                <span class="wx-row-tm">在群里</span>
            <?php else: ?>
                <span class="wx-join">加入</span>
            <?php endif; ?>
        </a>
    <?php endforeach; ?>
<?php endif; ?>
<?php
wx_page_end(['tab' => 'msg']);
