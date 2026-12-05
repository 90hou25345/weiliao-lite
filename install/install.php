<?php
/* LAN 安装程序（v51 完整版）
 *
 * 与老版区别：老版只建了 8 张老表，后来加的好友/群/钱包/集市/提现 14 张表
 * 都得手动导 SQL。这版把 22 张表统一放进 schema.sql，安装时一次建完，
 * 装好就能直接用（不用再进 phpMyAdmin）。
 *
 * 三件事：建表 → 写初始数据（管理员 + 站点配置 + 欢迎文）→ 生成 config.php
 * 密码现场随机生成，只在安装结果页显示一次。
 */
error_reporting(E_ALL & ~E_NOTICE & ~E_DEPRECATED & ~E_WARNING);

$LOCK = __DIR__ . '/ins.bak';
if (is_file($LOCK)) {
    exit('<!DOCTYPE html><meta charset="utf-8"><body style="font:15px/1.9 system-ui;padding:40px 24px;color:#333">'
        . '<h3>这个站已经装过了</h3>'
        . '<p>要重装，请先删掉 <b>install/ins.bak</b>，以及根目录的 <b>config.php</b>（重装会重建它）。<br>'
        . '不重装就直接访问站点首页即可。</p></body>');
}

$host  = trim((string) ($_POST['servername'] ?? ''));
$dbn   = trim((string) ($_POST['dbname'] ?? ''));
$user  = trim((string) ($_POST['username'] ?? ''));
$pass  = (string) ($_POST['password'] ?? '');
$adm   = trim((string) ($_POST['admin'] ?? ''));

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || $dbn === '' || $user === '' || $adm === '') {
    header('Location: ./index.php');
    exit;
}

/** 出错就停在一张干净的提示页上 */
function fail(string $title, string $detail): void
{
    echo '<!DOCTYPE html><meta charset="utf-8"><body style="font:15px/1.9 system-ui;padding:40px 24px;color:#333">'
        . '<h3 style="color:#c62828">' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</h3>'
        . '<div style="background:#fff5f5;border:1px solid #f5c2c2;border-radius:8px;padding:14px 16px;'
        . 'font:13px/1.9 Consolas,monospace;white-space:pre-wrap;word-break:break-all">'
        . htmlspecialchars($detail, ENT_QUOTES, 'UTF-8') . '</div>'
        . '<p style="margin-top:18px"><a href="./index.php" style="color:#1677ff">返回重填</a></p></body>';
    exit;
}

if ($host === '') {
    $host = 'localhost';
}
if (strlen($adm) < 5) {
    fail('管理员账号太短', '管理员账号至少 5 位，建议只用字母和数字（比如 admin123）。');
}
if (!preg_match('/^[A-Za-z0-9_]{5,32}$/', $adm)) {
    fail('管理员账号格式不对', '只能用字母、数字、下划线，5-32 位。中文和符号登录后台会出问题。');
}

/* ---------- 1. 连数据库 ---------- */
mysqli_report(MYSQLI_REPORT_OFF);
$conn = @new mysqli($host, $user, $pass, $dbn);
if ($conn->connect_error) {
    fail('连不上数据库', $conn->connect_error . "\n\n检查：地址/库名/账号/密码是否和宝塔面板里一致；库是否已经建好（程序不会替你建库）。");
}
/* 关键：客户端字符集钉死 latin1，和运行时 PDO 完全一致。
 * 老站中文是 Latin1→UTF8 双重编码，这里若用 utf8mb4 写初始数据，
 * 装完昵称、站点名会变成乱码。 */
@$conn->set_charset('latin1');

/* ---------- 2. 建表 ---------- */
$schemaFile = __DIR__ . '/schema.sql';
if (!is_file($schemaFile)) {
    fail('缺少建表脚本', 'install/schema.sql 不见了，请重新解压完整安装包。');
}
$raw = (string) file_get_contents($schemaFile);
/* 去掉 "--" 注释行，再按分号切语句 */
$clean = preg_replace('/^[ \t]*--.*$/m', '', $raw);
$stmts = [];
foreach (explode(';', $clean) as $q) {
    $q = trim($q);
    if ($q !== '') {
        $stmts[] = $q;
    }
}

$okTbl  = 0;
$failes = [];
foreach ($stmts as $q) {
    if ($conn->query($q)) {
        $okTbl++;
    } else {
        $failes[] = '第 ' . ($okTbl + count($failes) + 1) . " 段失败：" . $conn->error . "\n" . mb_substr($q, 0, 90, 'UTF-8') . '…';
    }
}
if ($failes) {
    fail('建表没成功（' . count($failes) . ' 处）', implode("\n\n", $failes)
        . "\n\n常见原因：数据库账号没有建表权限（虚拟主机常见），或库名填错了。");
}

/* ---------- 3. 初始数据 ---------- */
$sj = date('Y-m-d H:i:s');
$ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');
$e  = function (string $v) use ($conn): string {
    return $conn->real_escape_string($v);
};

$admE = $e($adm);
$sjE  = $e($sj);
$ipE  = $e($ip);

$msg = [];

/* 3.1 站点配置：只在 admin 表为空时插一行 */
$cnt = $conn->query('SELECT COUNT(*) AS c FROM admin');
$row = $cnt ? $cnt->fetch_assoc() : ['c' => 0];
if ((int) $row['c'] === 0) {
    $sql = "INSERT INTO admin
        (name, subtitle, icon, logo, zt, username, homimg, sign, music, essgs, commgs,
         lnkzt, regqx, kqsy, comaud, ptpaud, ptpfan, loginkg, notname, imgpres, rosdomain,
         daymode, gotop, search, videoauplay, regverify, pagepass, emydz, emssl, emduk,
         emkey, emzh, emfs, emfszm, date, copyright, beian, topes, scfont, viscomm, musplay)
        VALUES
        ('Lan - 更简洁，更优雅', 'Lan - 更简洁，更优雅', './assets/img/favicon.png', './assets/img/logo.png', '1',
         '{$admE}', './assets/img/homeimg.jpg', 'Miaoo - 更简洁，更优雅', '-1', '10', '10',
         '0', '0', '0', '0', '1', '1', '1', '0', '0', '0',
         '1', '1', '1', '1', '0', '', 'smtp.qq.com', 'ssl', '465',
         '', '', '', '', '{$sjE}', 'Lan', '', '', '', '-1', '1')";
    if (!$conn->query($sql)) {
        fail('写站点配置失败', $conn->error);
    }
    $msg[] = '站点配置已写入（站名、图标、开关都是默认值，之后在后台「基础设置」改）';
} else {
    $msg[] = 'admin 表里已有配置，跳过（重装不覆盖你原来的设置）';
}

/* 3.2 管理员账号：随机 12 位密码 */
$pwdPool = 'abcdefghijkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
$initpwd = '';
for ($i = 0; $i < 12; $i++) {
    $initpwd .= $pwdPool[random_int(0, strlen($pwdPool) - 1)];
}
$exists = $conn->query("SELECT COUNT(*) AS c FROM user WHERE username = '" . $e($adm) . "'");
$urow   = $exists ? $exists->fetch_assoc() : ['c' => 0];
if ((int) $urow['c'] > 0) {
    $msg[] = '管理员账号「' . $adm . '」已存在，没覆盖（密码保持原样）';
    $initpwd = '';
} else {
    $pwdE  = $e(md5($initpwd));
    $nameE = $e('管理员' . $adm);
    $passE = $e(substr(str_shuffle(str_repeat($pwdPool, 3)), 0, 64));
    $sql = "INSERT INTO user
        (username, password, email, name, img, url, homeimg, sign, essqx, esseam,
         regtime, regip, logtime, logip, ban, bantime, passid)
        VALUES
        ('{$admE}', '{$pwdE}', '', '{$nameE}', './assets/img/tx.png', '', '-1',
         'Lan - 更简洁，更优雅', '1', '1', '{$sjE}', '{$ipE}', '{$sjE}', '{$ipE}',
         '0', 'false', '{$passE}')";
    if (!$conn->query($sql)) {
        fail('写管理员账号失败', $conn->error);
    }
    $msg[] = '管理员账号已创建';
}

/* 3.3 一篇欢迎文章 + 一条示例评论（纯占位，登录后可以直接删） */
$ecnt = $conn->query('SELECT COUNT(*) AS c FROM essay');
$erow = $ecnt ? $ecnt->fetch_assoc() : ['c' => 0];
if ((int) $erow['c'] === 0) {
    $cid = $e(substr(str_shuffle(str_repeat('0123456789abcdef', 4)), 0, 32));
    $txt = $e('欢迎使用《Lan》。这条是安装时自动生成的占位内容，删掉它就能开始发自己的东西了。');
    $sql = "INSERT INTO essay
        (ptpuser, ptpimg, ptpname, ptptext, ptpimag, ptpvideo, ptpmusic, ptplx, ptpdw,
         ptptime, ptpgg, ptpggurl, ptpys, commauth, ptpaud, ip, cid)
        VALUES
        ('{$admE}', './assets/img/tx.png', '管理员', '{$txt}', '', '', '', 'only', '',
         '{$sjE}', '0', '', '1', '1', '1', '{$ipE}', '{$cid}')";
    if ($conn->query($sql)) {
        $msg[] = '写了一篇欢迎文章（可在后台删）';
    }
}

/* ---------- 4. 生成 config.php ---------- */
$cfgPath = dirname(__DIR__) . '/config.php';
$cfgBody = "<?php\n"
    . "\$servername = \"" . str_replace(['\\', '"', '$'], ['\\\\', '\\"', '\\$'], $host) . "\";//数据库地址\n"
    . "\$username = \"" . str_replace(['\\', '"', '$'], ['\\\\', '\\"', '\\$'], $user) . "\";//数据库账号\n"
    . "\$password = \"" . str_replace(['\\', '"', '$'], ['\\\\', '\\"', '\\$'], $pass) . "\";//数据库密码\n"
    . "\$dbname = \"" . str_replace(['\\', '"', '$'], ['\\\\', '\\"', '\\$'], $dbn) . "\";//数据库名\n";
if (@file_put_contents($cfgPath, $cfgBody) === false) {
    fail('config.php 写不进去', "数据库和表都建好了，但根目录 config.php 没写成功（目录不可写）。\n"
        . "请手动在网站根目录新建 config.php，内容如下：\n\n" . $cfgBody);
}
@chmod($cfgPath, 0644);

/* ---------- 5. 上锁 ---------- */
@file_put_contents($LOCK, 'installed at ' . $sj);
@file_put_contents(__DIR__ . '/.htaccess', "Order allow,deny\nDeny from all\n");

/* 顺手清掉运行期的建表标记，让程序自己确认表都在 */
foreach (['.ready4', '.ready5', '.ready6', '.noauto'] as $mk) {
    $p = dirname(__DIR__) . '/ui/' . $mk;
    if (is_file($p)) {
        @unlink($p);
    }
}

$conn->close();

/* ---------- 6. 结果页 ---------- */
$siteUrl = ((!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') ? 'https' : 'http')
    . '://' . (string) ($_SERVER['HTTP_HOST'] ?? '') . rtrim(dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/install/install.php')), '/install');
?>
<!DOCTYPE html>
<html lang="zh">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>安装完成</title>
<style>
body{margin:0;background:#f2f4f7;font:15px/1.9 -apple-system,BlinkMacSystemFont,"PingFang SC","Microsoft YaHei",sans-serif;color:#222;}
.wrap{max-width:640px;margin:0 auto;padding:28px 16px 60px;}
.card{background:#fff;border-radius:12px;padding:24px;box-shadow:0 2px 12px rgba(0,0,0,.06);}
h2{margin:0 0 4px;font-size:19px;color:#07C160;}
.sub{color:#888;font-size:12.5px;margin-bottom:18px;}
.li{font-size:13px;color:#444;padding:5px 0 5px 20px;position:relative;}
.li::before{content:"✓";position:absolute;left:0;color:#07C160;font-weight:700;}
.box{background:#f7f9fc;border:1px solid #e4ebf5;border-radius:10px;padding:14px 16px;margin:16px 0;}
.box .k{font-size:12px;color:#7c8698;margin-bottom:4px;}
.box .v{font:700 19px/1.5 Consolas,monospace;color:#111;word-break:break-all;}
.box .v.pwd{color:#e0402d;letter-spacing:1px;}
.warn{background:#fff7e6;border:1px solid #ffe0a3;border-radius:10px;padding:13px 16px;font-size:12.5px;color:#8a5300;line-height:1.9;margin-top:16px;}
a.btn{display:block;text-align:center;background:#07C160;color:#fff;text-decoration:none;border-radius:24px;padding:12px 0;font-weight:600;margin-top:20px;}
a.btn2{display:block;text-align:center;color:#555;text-decoration:none;font-size:13px;margin-top:12px;}
</style>
</head>
<body>
<div class="wrap">
  <div class="card">
    <h2>安装完成</h2>
    <div class="sub">22 张表已建好，站点配置和管理员账号已写入</div>

    <?php foreach ($msg as $m): ?>
      <div class="li"><?php echo htmlspecialchars($m, ENT_QUOTES, 'UTF-8'); ?></div>
    <?php endforeach; ?>

    <?php if ($initpwd !== ''): ?>
    <div class="box">
      <div class="k">管理员账号（后台登录用）</div>
      <div class="v"><?php echo htmlspecialchars($adm, ENT_QUOTES, 'UTF-8'); ?></div>
      <div class="k" style="margin-top:12px">初始密码（只显示这一次，现在就抄下来）</div>
      <div class="v pwd"><?php echo htmlspecialchars($initpwd, ENT_QUOTES, 'UTF-8'); ?></div>
    </div>
    <?php endif; ?>

    <div class="warn">
      <b>装完请立刻做两件事：</b><br>
      1. 打开后台 <b>/admin/</b> 登录，马上去改密码；<br>
      2. <b>删掉网站根目录的 install 文件夹</b>（里面是安装程序，留着别人能重装）。
    </div>

    <a class="btn" href="<?php echo htmlspecialchars($siteUrl . '/admin/', ENT_QUOTES, 'UTF-8'); ?>">去后台登录</a>
    <a class="btn2" href="<?php echo htmlspecialchars($siteUrl . '/index.php', ENT_QUOTES, 'UTF-8'); ?>">看看前台首页</a>
  </div>
</div>
</body>
</html>
