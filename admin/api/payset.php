<?php
/* 后台 · 保存易支付配置
 * 只写 ui/payset.php 这一个文件，不碰数据库、不建表、不加字段。
 * 校验方式照 admin/api/adminupdata.php：cookie 里的 username + passid 与 user 表比对，
 * 再比对站点管理员（config.php 的 $glyadmin，没配就取 admin 表第一行的账号）。
 */
$iteace = "adminapi";
$user_zh     = isset($_COOKIE['username']) ? (string) $_COOKIE['username'] : '';
$user_passid = isset($_COOKIE['passid']) ? (string) $_COOKIE['passid'] : '';
if ($user_zh === '' || $user_passid === '') {
    exit("<script language=\"JavaScript\">;alert(\"请先登录!\");location.href=\"../login.php\";</script>");
}

include "../../config.php";
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    exit("连接失败: " . $conn->connect_error);
}

$user_zhsg = addslashes(htmlspecialchars($user_zh));
$row = mysqli_fetch_array(mysqli_query($conn, "select * from user where username='{$user_zhsg}'"));
if (!$row || (string) $user_passid !== (string) ($row['passid'] ?? '')) {
    setcookie("username", "", time() + -1, "/");
    setcookie("passid", "", time() + -1, "/");
    exit("<script language=\"JavaScript\">;alert(\"账号信息异常,请重新登录!\");location.href=\"../login.php\";</script>");
}

$adm = mysqli_fetch_array(mysqli_query($conn, "SELECT * FROM admin ORDER BY id ASC LIMIT 1"));
$glyzh = (isset($glyadmin) && $glyadmin !== '') ? (string) $glyadmin : (string) ($adm['username'] ?? '');
if ($glyzh === '' || (string) $row['username'] !== $glyzh) {
    exit("<script language=\"JavaScript\">;alert(\"没有权限!\");location.href=\"../payset.php\";</script>");
}

require __DIR__ . '/../../ui/pay.php';

$in = [
    'yzf_type'      => (string) ($_POST['yzf_type'] ?? '0'),
    'yzf_id'        => (string) ($_POST['yzf_id'] ?? ''),
    'yzf_key'       => (string) ($_POST['yzf_key'] ?? ''),
    'yzf_url'       => (string) ($_POST['yzf_url'] ?? ''),
    'tx_zh'         => (string) ($_POST['tx_zh'] ?? ''),
    'tx_sm'         => (string) ($_POST['tx_sm'] ?? ''),
    'mzf_id'        => (string) ($_POST['mzf_id'] ?? ''),
    'mzf_key'       => (string) ($_POST['mzf_key'] ?? ''),
    /* 原站语义：0 = 开，1 = 关。勾上 = 0，不勾 = 1 */
    'zfb_zf'        => isset($_POST['zfb_zf']) ? 0 : 1,
    'qq_zf'         => isset($_POST['qq_zf']) ? 0 : 1,
    'wx_zf'         => isset($_POST['wx_zf']) ? 0 : 1,
    'usdt_open'     => isset($_POST['usdt_open']) ? 0 : 1,
    'usdt_apiurl'   => (string) ($_POST['usdt_apiurl'] ?? ''),
    'usdt_apitoken' => (string) ($_POST['usdt_apitoken'] ?? ''),
];
$ok = wx_pay_cfg_set($in);

$conn->close();
?><script language="JavaScript">;alert("<?php echo $ok ? '已保存' : '保存失败：ui 目录可能没有写权限'; ?>");location.href="../payset.php";</script>
