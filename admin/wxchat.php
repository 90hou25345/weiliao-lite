<?php
/* 后台 · 私信管理
 * 看全站好友之间的私信（wx_chat），能删单条、清空某个会话、清空全部文字记录。
 * 只读老表结构，不改任何字段；不需要新建表。
 */
error_reporting(E_ALL & ~E_NOTICE & ~E_DEPRECATED);
/* 后台页固定这一句：api/wz.php 里没它就 exit("请设置状态!") */
$iteace = "1";
if (is_file("../config.php")) {
	include "../config.php";
}
/* 注意：api/wz.php 会把 $username 覆盖成登录账号（L74），
 * 所以数据库这套凭证必须在 include 它之前先存下来，否则 PDO 拿账号去当库用户，报 1045。 */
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
		exit("<script language=\"JavaScript\">;alert(\"账号信息异常,请重新登录!\");location.href=\"./login.php\";</script>;");
	}
} else {
	exit("<script language=\"JavaScript\">;alert(\"没有权限!\");location.href=\"../index.php\";</script>;");
}

date_default_timezone_set('Asia/Shanghai');

function wxh($s) {
	return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}

try {
	$pdo = new PDO("mysql:host=" . $dbHost . ";dbname=" . $dbName . ";charset=latin1", $dbUser, $dbPass);
	$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (Throwable $e) {
	exit("<p style='font:14px/1.6 system-ui;padding:20px'>连不上数据库：" . wxh($e->getMessage()) . "</p>");
}

$uploadDir = realpath("../upload");
$msg = '';

/** 删掉一条消息，顺手清掉它引用的媒体文件 */
function wx_del_one(PDO $pdo, string $uploadDir, $id, $withFile)
{
	$st = $pdo->prepare("SELECT body, type FROM wx_chat WHERE id = ? LIMIT 1");
	$st->execute([$id]);
	$r = $st->fetch(PDO::FETCH_ASSOC);
	if (!$r) {
		return false;
	}
	$type = (string) $r['type'];
	$body = (string) $r['body'];
	if ($withFile && $uploadDir && !in_array($type, ['text', 'loc'], true)) {
		$name = basename($body);
		if (preg_match('/^(wxi_|wxv_|wxm_|wxf_)/', $name)) {
			$p = $uploadDir . DIRECTORY_SEPARATOR . $name;
			if (is_file($p)) {
				@unlink($p);
			}
		}
	}
	$d = $pdo->prepare("DELETE FROM wx_chat WHERE id = ?");
	$d->execute([$id]);
	return true;
}

/* ---------- 处理动作 ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
	$act = isset($_POST['act']) ? (string) $_POST['act'] : '';
	$pair = isset($_POST['pair']) ? (string) $_POST['pair'] : '';
	$parts = array_pad(explode('|', $pair, 2), 2, '');
	$a = trim($parts[0]);
	$b = trim($parts[1]);

	if ($act === 'delmsg') {
		$id = (int) ($_POST['id'] ?? 0);
		$withFile = isset($_POST['withfile']);
		if ($id > 0 && wx_del_one($pdo, (string) $uploadDir, $id, $withFile)) {
			$msg = '已删除 1 条';
		}
	} elseif ($act === 'clearpair' && $a !== '' && $b !== '') {
		/* 清空前先把这一对消息里引用的媒体全删 */
		$st = $pdo->prepare("SELECT id FROM wx_chat WHERE (sender = ? AND receiver = ?) OR (sender = ? AND receiver = ?)");
		$st->execute([$a, $b, $b, $a]);
		$n = 0;
		foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
			if (wx_del_one($pdo, (string) $uploadDir, $row['id'], true)) {
				$n++;
			}
		}
		$msg = '清空了这个会话，共 ' . $n . ' 条（含媒体文件）';
	} elseif ($act === 'clearall') {
		$keep = isset($_POST['keepfile']);
		$n = 0;
		if ($keep) {
			$n = (int) $pdo->query("SELECT COUNT(*) FROM wx_chat")->fetchColumn();
			$pdo->exec("DELETE FROM wx_chat");
		} else {
			$rows = $pdo->query("SELECT id FROM wx_chat")->fetchAll(PDO::FETCH_ASSOC);
			foreach ($rows as $row) {
				if (wx_del_one($pdo, (string) $uploadDir, $row['id'], true)) {
					$n++;
				}
			}
		}
		$msg = '清空全部私信记录，共 ' . $n . ' 条' . ($keep ? '（媒体文件保留）' : '（媒体文件一并删除）');
	}

	$back = './wxchat.php' . ($a !== '' && $b !== '' && $act !== 'clearall' ? '?pair=' . urlencode($a . '|' . $b) : '');
	header("Location: " . $back . ($msg !== '' ? (strpos($back, '?') === false ? '?' : '&') . 'ok=' . urlencode($msg) : ''));
	exit;
}
if (isset($_GET['ok'])) {
	$msg = (string) $_GET['ok'];
}

$pair = isset($_GET['pair']) ? (string) $_GET['pair'] : '';
$parts = array_pad(explode('|', $pair, 2), 2, '');
$curA = trim($parts[0]);
$curB = trim($parts[1]);

$total = (int) $pdo->query("SELECT COUNT(*) FROM wx_chat")->fetchColumn();
$people = (int) $pdo->query("SELECT COUNT(DISTINCT sender) FROM wx_chat")->fetchColumn();

/* 用户名 => 昵称 */
function wx_names(PDO $pdo, array $users)
{
	$out = [];
	if (!$users) {
		return $out;
	}
	$in = implode(',', array_map(function ($u) use ($pdo) { return $pdo->quote($u); }, $users));
	$st = $pdo->query("SELECT username, name FROM user WHERE username IN (" . $in . ")");
	foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
		$out[(string) $r['username']] = (string) $r['name'];
	}
	return $out;
}

function wx_type_text($type, $body, $meta)
{
	$type = (string) $type;
	if ($type === 'revoke') {
		return '［消息已撤回］';
	}
	if ($type === 'image') {
		return '［图片］';
	}
	if ($type === 'voice') {
		return '［语音 ' . (int) $meta . '"］';
	}
	if ($type === 'video') {
		return '［视频］';
	}
	if ($type === 'file') {
		return '［文件］' . ($meta !== '' ? $meta : basename($body));
	}
	if ($type === 'loc') {
		return '［位置］' . $body;
	}
	$t = trim((string) $body);
	return $t === '' ? '（空）' : $t;
}

?><!DOCTYPE html>
<html lang="zh">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>私信管理 - <?php echo wxh($name); ?></title>
<style>
body{margin:0;padding:16px;font:14px/1.6 -apple-system,"Microsoft YaHei",sans-serif;background:#f5f6f8;color:#222}
a{color:#0a7f52;text-decoration:none}
.wrap{max-width:960px;margin:0 auto}
h1{font-size:19px;margin:0 0 4px}
.sub{color:#888;font-size:12.5px;margin-bottom:14px}
.bar{display:flex;gap:10px;flex-wrap:wrap;margin-bottom:14px}
.bar a,.bar button{border:1px solid #ddd;background:#fff;border-radius:8px;padding:7px 12px;font-size:13px;cursor:pointer}
.msg{background:#eaf7ef;color:#0a7f52;border:1px solid #bfe6cf;border-radius:8px;padding:9px 12px;margin-bottom:14px;font-size:13px}
.card{background:#fff;border:1px solid #e6e6e6;border-radius:10px;overflow:hidden;margin-bottom:16px}
table{width:100%;border-collapse:collapse}
th,td{padding:9px 12px;text-align:left;font-size:13px;border-bottom:1px solid #f0f0f0;vertical-align:top}
th{background:#fafafa;color:#666;font-weight:600;font-size:12.5px}
tr:last-child td{border-bottom:0}
.dot{color:#bbb;padding:0 4px}
.acts{white-space:nowrap}
.acts form{display:inline}
.btn{border:0;border-radius:6px;padding:5px 10px;font-size:12.5px;cursor:pointer}
.btn-red{background:#fdecec;color:#c4382f}
.btn-gray{background:#eee;color:#555}
.empty{padding:26px;text-align:center;color:#999;font-size:13px}
.type{color:#888;font-size:12px;margin-right:6px}
.body{white-space:pre-line;word-break:break-word}
.pager{margin:10px 0 0;font-size:13px;display:flex;gap:12px}
</style>
</head>
<body>
<div class="wrap">
	<h1>私信管理</h1>
	<div class="sub">全站好友之间的私信记录；共 <?php echo $total; ?> 条，<?php echo $people; ?> 人发过消息</div>

	<div class="bar">
		<a href="./index.php">← 后台首页</a>
		<a href="./rm.php">资源列表</a>
		<a href="../msg.php" target="_blank">前台消息页</a>
		<form method="post" onsubmit="return confirm('确定清空全部私信记录？这个动作不可撤销。')">
			<input type="hidden" name="act" value="clearall">
			<label style="font-size:12.5px;color:#666"><input type="checkbox" name="keepfile"> 保留媒体文件</label>
			<button class="btn btn-red" type="submit">清空全部记录</button>
		</form>
	</div>

	<?php if ($msg !== ''): ?>
		<div class="msg"><?php echo wxh($msg); ?></div>
	<?php endif; ?>

<?php if ($curA !== '' && $curB !== ''):
	$page = max(1, (int) ($_GET['page'] ?? 1));
	$size = 40;
	$offset = ($page - 1) * $size;
	$st = $pdo->prepare("SELECT COUNT(*) FROM wx_chat WHERE (sender = ? AND receiver = ?) OR (sender = ? AND receiver = ?)");
	$st->execute([$curA, $curB, $curB, $curA]);
	$cnt = (int) $st->fetchColumn();
	$st = $pdo->prepare("SELECT * FROM wx_chat WHERE (sender = ? AND receiver = ?) OR (sender = ? AND receiver = ?) ORDER BY id ASC LIMIT " . $size . " OFFSET " . $offset);
	$st->execute([$curA, $curB, $curB, $curA]);
	$rows = $st->fetchAll(PDO::FETCH_ASSOC);
	$nm = wx_names($pdo, [$curA, $curB]);
	$titleA = $nm[$curA] ?? $curA;
	$titleB = $nm[$curB] ?? $curB;
?>
	<div class="card">
		<table>
			<tr><th colspan="4">
				<?php echo wxh($titleA); ?> <span class="dot">↔</span> <?php echo wxh($titleB); ?>
				<span style="color:#999;font-weight:400">（<?php echo wxh($curA); ?> / <?php echo wxh($curB); ?>，共 <?php echo $cnt; ?> 条）</span>
			</th></tr>
			<?php if (!$rows): ?>
				<tr><td colspan="4" class="empty">这一段没有消息了</td></tr>
			<?php else: foreach ($rows as $r): ?>
			<tr>
				<td style="width:120px;color:#888;font-size:12px"><?php echo date('Y-m-d H:i', (int) $r['created']); ?></td>
				<td style="width:150px"><?php echo wxh(($r['sender'] === $curA ? $titleA : $titleB)); ?>
					<div style="color:#aaa;font-size:11.5px"><?php echo $r['isread'] ? '已读' : '未读'; ?></div></td>
				<td><span class="type"><?php echo wxh((string) $r['type']); ?></span>
					<div class="body"><?php echo wxh(wx_type_text($r['type'], $r['body'], $r['meta'])); ?></div></td>
				<td class="acts">
					<form method="post" onsubmit="return confirm('删除这条消息？')">
						<input type="hidden" name="act" value="delmsg">
						<input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>">
						<input type="hidden" name="pair" value="<?php echo wxh($pair); ?>">
						<input type="hidden" name="withfile" value="1">
						<button class="btn btn-red" type="submit">删除</button>
					</form>
				</td>
			</tr>
			<?php endforeach; endif; ?>
		</table>
	</div>
	<div class="pager">
		<?php $pages = max(1, (int) ceil($cnt / $size)); ?>
		<?php if ($page > 1): ?><a href="./wxchat.php?pair=<?php echo urlencode($pair); ?>&page=<?php echo $page - 1; ?>">← 上一页</a><?php endif; ?>
		<span style="color:#999">第 <?php echo $page; ?> / <?php echo $pages; ?> 页</span>
		<?php if ($page < $pages): ?><a href="./wxchat.php?pair=<?php echo urlencode($pair); ?>&page=<?php echo $page + 1; ?>">下一页 →</a><?php endif; ?>
	</div>
	<div class="bar" style="margin-top:14px">
		<form method="post" onsubmit="return confirm('清空这两个人的全部私信（含媒体文件）？')">
			<input type="hidden" name="act" value="clearpair">
			<input type="hidden" name="pair" value="<?php echo wxh($pair); ?>">
			<button class="btn btn-red" type="submit">清空这个会话</button>
		</form>
		<a href="./wxchat.php">← 回到会话列表</a>
	</div>
<?php else:
	$page = max(1, (int) ($_GET['page'] ?? 1));
	$size = 30;
	$offset = ($page - 1) * $size;
	$st = $pdo->query("SELECT LEAST(sender,receiver) AS a, GREATEST(sender,receiver) AS b, COUNT(*) AS c, MAX(id) AS mid, MAX(created) AS last
		FROM wx_chat GROUP BY a, b ORDER BY mid DESC LIMIT " . $size . " OFFSET " . $offset);
	$pairs = $st->fetchAll(PDO::FETCH_ASSOC);
	$all = [];
	foreach ($pairs as $p) { $all[] = (string) $p['a']; $all[] = (string) $p['b']; }
	$nm = wx_names($pdo, array_values(array_unique($all)));
	$pcnt = (int) $pdo->query("SELECT COUNT(*) FROM (SELECT LEAST(sender,receiver) AS a, GREATEST(sender,receiver) AS b FROM wx_chat GROUP BY a,b) t")->fetchColumn();
?>
	<div class="card">
		<table>
			<tr><th>会话</th><th style="width:80px">条数</th><th style="width:150px">最后一条</th><th style="width:150px">操作</th></tr>
			<?php if (!$pairs): ?>
				<tr><td colspan="4" class="empty">还没有私信记录</td></tr>
			<?php else: foreach ($pairs as $p):
				$key = $p['a'] . '|' . $p['b'];
				$na = $nm[(string) $p['a']] ?? $p['a'];
				$nb = $nm[(string) $p['b']] ?? $p['b'];
			?>
			<tr>
				<td><?php echo wxh($na); ?> <span class="dot">↔</span> <?php echo wxh($nb); ?>
					<div style="color:#aaa;font-size:11.5px"><?php echo wxh($p['a']); ?> / <?php echo wxh($p['b']); ?></div></td>
				<td><?php echo (int) $p['c']; ?></td>
				<td style="color:#888;font-size:12px"><?php echo date('Y-m-d H:i', (int) $p['last']); ?></td>
				<td class="acts">
					<a class="btn btn-gray" href="./wxchat.php?pair=<?php echo urlencode($key); ?>">查看</a>
					<form method="post" onsubmit="return confirm('清空这两个人的全部私信（含媒体文件）？')">
						<input type="hidden" name="act" value="clearpair">
						<input type="hidden" name="pair" value="<?php echo wxh($key); ?>">
						<button class="btn btn-red" type="submit">清空</button>
					</form>
				</td>
			</tr>
			<?php endforeach; endif; ?>
		</table>
	</div>
	<div class="pager">
		<?php $pages = max(1, (int) ceil($pcnt / $size)); ?>
		<?php if ($page > 1): ?><a href="./wxchat.php?page=<?php echo $page - 1; ?>">← 上一页</a><?php endif; ?>
		<span style="color:#999">第 <?php echo $page; ?> / <?php echo $pages; ?> 页</span>
		<?php if ($page < $pages): ?><a href="./wxchat.php?page=<?php echo $page + 1; ?>">下一页 →</a><?php endif; ?>
	</div>
<?php endif; ?>
</div>
</body>
</html>
