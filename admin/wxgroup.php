<?php
/* 后台 · 群聊管理
 *   看所有群：群名、群号、群主、人数、最后说话时间
 *   手动解散某个群 / 按「N 天没人说话」批量解散
 * 用的表：wx_group / wx_gmem / wx_gchat（群聊那三张，见 ui/groups.php）
 */
$iteace = "1";
include "../config.php";
$dbHost = $servername;
$dbUser = $username;
$dbPass = $password;
$dbName = $dbname;
include "../api/wz.php";

if ($userdlzt == 0) {
    header("location: ./login.php");
    exit;
}
if ($user_zh == $glyadmin) {
    if ($user_passid != $passid) {
        exit('<script>alert("登录状态异常，请重新登录");location.href="./login.php";</script>');
    }
} else {
    exit('<script>alert("没有权限");location.href="./index.php";</script>');
}

$ok  = '';
$bad = '';

/* ---------- 普通用户建群开关 ----------
 * 状态就写在 upload/gn_switch.txt（'1' 开 / '0' 关 / 文件不在算开），不建表不加字段，
 * 站点前台 group_new.php 用 ui/groups.php 里的 wx_gnew_sw_get() 读同一个文件。 */
$swFile = dirname(__DIR__) . '/upload/gn_switch.txt';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array((string) ($_POST['act'] ?? ''), ['gnew_on', 'gnew_off'], true)) {
    $on  = (string) $_POST['act'] === 'gnew_on';
    $dir = dirname($swFile);
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    if (@file_put_contents($swFile, $on ? '1' : '0') !== false) {
        $ok = $on ? '已打开：普通用户可以自己建群了' : '已关闭：普通用户现在建不了群（管理员不受影响）';
    } else {
        $bad = '写不进去：upload 目录没有写权限';
    }
}
$swOn = !is_file($swFile) ? true : (trim((string) @file_get_contents($swFile)) !== '0');

$pdo = null;
try {
    $pdo = new PDO("mysql:host=" . $dbHost . ";dbname=" . $dbName . ";charset=latin1", $dbUser, $dbPass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $bad = '连不上数据库：' . $e->getMessage();
}

function wxh($s)
{
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}

/* ---------- 解散 / 清理 ---------- */
/* 解散 = 真删：群、成员、头衔、聊天记录四张表一起清干净，不留只读历史 */
$purge = function (string $gid) use ($pdo): void {
    if ($gid === '') {
        return;
    }
    foreach (['wx_gchat', 'wx_gmem', 'wx_gtitle', 'wx_group'] as $tb) {
        try {
            $st = $pdo->prepare('DELETE FROM ' . $tb . ' WHERE gid = ?');
            $st->execute([$gid]);
        } catch (Throwable $e) {
            // 表不存在就跳过
        }
    }
};

if ($pdo && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = (string) ($_POST['act'] ?? '');
    if ($act === 'one') {
        $gid = trim((string) ($_POST['gid'] ?? ''));
        if ($gid !== '') {
            try {
                $purge($gid);
                $ok = '已解散并清空群 ' . $gid . '（成员和聊天记录都删了）';
            } catch (Throwable $e) {
                $bad = '解散失败：' . $e->getMessage();
            }
        }
    }
    if ($act === 'clean') {
        $day = (int) ($_POST['day'] ?? 0);
        if ($day < 1) {
            $bad = '天数要填 1 以上';
        } else {
            $cut = time() - $day * 86400;
            try {
                /* 只清「开了但这么多天没人说话」的，从没说过话的按建群时间算 */
                $st = $pdo->prepare('SELECT gid FROM wx_group WHERE status = 0
                    AND (CASE WHEN last_msg > 0 THEN last_msg ELSE created END) < ?');
                $st->execute([$cut]);
                $ids = $st->fetchAll();
                $n = 0;
                foreach ($ids as $r) {
                    $purge((string) $r['gid']);
                    $n++;
                }
                $ok = '按「' . $day . ' 天没说话」清理：删掉了 ' . $n . ' 个群';
            } catch (Throwable $e) {
                $bad = '清理失败：' . $e->getMessage();
            }
        }
    }
    if ($act === 'dead') {
        try {
            $st = $pdo->query('SELECT gid FROM wx_group WHERE status <> 0');
            $n = 0;
            foreach ($st->fetchAll() as $r) {
                $purge((string) $r['gid']);
                $n++;
            }
            $ok = '清掉了 ' . $n . ' 个已解散群的残留数据';
        } catch (Throwable $e) {
            $bad = '清理失败：' . $e->getMessage();
        }
    }
}

/* ---------- 列表 ---------- */
$rows = [];
if ($pdo) {
    try {
        $rows = $pdo->query('SELECT g.gid, g.name, g.owner, g.created, g.last_msg, g.status,
                (SELECT COUNT(*) FROM wx_gmem m WHERE m.gid = g.gid AND m.role >= 0) AS cnt,
                (SELECT name FROM user u WHERE u.username = g.owner LIMIT 1) AS oname
            FROM wx_group g ORDER BY (CASE WHEN g.last_msg > 0 THEN g.last_msg ELSE g.created END) DESC LIMIT 300')->fetchAll();
    } catch (Throwable $e) {
        $bad = $bad !== '' ? $bad : ('读不到群列表：' . $e->getMessage());
    }
}
?><!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>群聊管理</title>
<style>
body{margin:0;padding:18px;background:#f4f6f9;font:14px/1.6 -apple-system,"Microsoft YaHei",sans-serif;color:#222}
h1{font-size:17px;margin:0 0 4px}
.sub{color:#888;font-size:12.5px;margin-bottom:14px}
.card{background:#fff;border-radius:10px;padding:14px 16px;box-shadow:0 1px 3px rgba(0,0,0,.06);margin-bottom:14px}
table{width:100%;border-collapse:collapse;font-size:13px}
th,td{padding:8px 6px;border-bottom:1px solid #eee;text-align:left;vertical-align:middle}
th{color:#888;font-weight:500;font-size:12px}
.tag{display:inline-block;padding:1px 7px;border-radius:9px;font-size:11.5px}
.on{background:#EAF9F0;color:#0A8F5B}
.off{background:#F0F0F0;color:#999}
.btn{border:0;border-radius:6px;padding:6px 12px;font-size:12.5px;cursor:pointer;background:#16B364;color:#fff}
.btn-red{background:#E64340}
.gray{color:#999;font-size:12px}
input[type=number]{width:70px;height:30px;border:1px solid #ddd;border-radius:6px;padding:0 8px}
</style>
</head>
<body>
<h1>群聊管理</h1>
<div class="sub">共 <?php echo count($rows); ?> 个群 · 解散 / 清理 = 群和聊天记录一起删除，不可恢复</div>

<?php if ($ok !== ''): ?><div class="card" style="color:#0A8F5B"><?php echo wxh($ok); ?></div><?php endif; ?>
<?php if ($bad !== ''): ?><div class="card" style="color:#C4382F"><?php echo wxh($bad); ?></div><?php endif; ?>

<div class="card">
  <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">
    <b>普通用户自己建群</b>
    <span class="tag <?php echo $swOn ? 'on' : 'off'; ?>"><?php echo $swOn ? '已允许' : '已关闭'; ?></span>
    <span class="gray">关掉后，普通用户进「发起群聊」建不了群；管理员账号不受影响，随时可以再打开</span>
  </div>
  <form method="post" style="margin-top:10px">
    <?php if ($swOn): ?>
      <input type="hidden" name="act" value="gnew_off">
      <button class="btn btn-red" type="submit" onclick="return confirm('关掉后普通用户就不能自己建群了，确定？')">关掉普通用户建群</button>
    <?php else: ?>
      <input type="hidden" name="act" value="gnew_on">
      <button class="btn" type="submit">放开普通用户建群</button>
    <?php endif; ?>
  </form>
  <div class="gray" style="margin-top:8px">状态写在 upload/gn_switch.txt，不建表不加字段；官方群凭号加入不受这个开关影响。</div>
</div>

<div class="card">
  <form method="post" style="display:flex;gap:10px;align-items:center;flex-wrap:wrap">
    <input type="hidden" name="act" value="clean">
    <span>把超过</span><input type="number" name="day" value="30" min="1" max="9999"><span>天没人说话的群自动解散</span>
    <button class="btn btn-red" type="submit" onclick="return confirm('这会解散所有符合条件的群，确定？')">开始清理</button>
  </form>
  <div class="gray" style="margin-top:8px">从没说过话的群，按建群时间算。解散 = 连聊天记录一起删，删了找不回。</div>
</div>

<div class="card">
  <form method="post" style="display:flex;gap:10px;align-items:center;flex-wrap:wrap">
    <input type="hidden" name="act" value="dead">
    <span>清掉以前「解散了但数据还在」的残留群</span>
    <button class="btn btn-red" type="submit" onclick="return confirm('会把这些群和它们的聊天记录一起删掉，确定？')">清理残留</button>
  </form>
</div>

<div class="card">
<table>
  <tr><th>群名</th><th>群号</th><th>群主</th><th>人数</th><th>最后说话</th><th>状态</th><th></th></tr>
  <?php if (!$rows): ?>
    <tr><td colspan="7" class="gray">还没有群</td></tr>
  <?php endif; ?>
  <?php foreach ($rows as $r):
      $dead = (int) $r['status'] !== 0;
      $t = (int) $r['last_msg'] > 0 ? (int) $r['last_msg'] : (int) $r['created'];
      ?>
    <tr>
      <td><?php echo wxh($r['name']); ?></td>
      <td class="gray"><?php echo wxh($r['gid']); ?></td>
      <td><?php echo wxh($r['oname'] !== '' ? $r['oname'] : $r['owner']); ?></td>
      <td><?php echo (int) $r['cnt']; ?></td>
      <td class="gray"><?php echo wxh(date('Y-m-d H:i', $t)); ?></td>
      <td><span class="tag <?php echo $dead ? 'off' : 'on'; ?>"><?php echo $dead ? '已解散' : '正常'; ?></span></td>
      <td>
        <?php if (!$dead): ?>
        <form method="post" onsubmit="return confirm('解散会把这个群、成员和全部聊天记录一起删掉，不可恢复。确定？');">
          <input type="hidden" name="act" value="one">
          <input type="hidden" name="gid" value="<?php echo wxh($r['gid']); ?>">
          <button class="btn btn-red" type="submit">解散</button>
        </form>
        <?php else: ?>
        <form method="post" onsubmit="return confirm('删掉这个残留群和它的聊天记录？');">
          <input type="hidden" name="act" value="one">
          <input type="hidden" name="gid" value="<?php echo wxh($r['gid']); ?>">
          <button class="btn btn-red" type="submit">清理</button>
        </form>
        <?php endif; ?>
      </td>
    </tr>
  <?php endforeach; ?>
</table>
</div>

<div class="gray">表：wx_group / wx_gmem / wx_gchat。如果这里提示表不存在，先把 wx_group.sql 导进数据库。</div>
</body>
</html>
