<?php
/* LAN 微信式前台 —— 公共引导
 * 复用原站的 config.php 与 admin/essay/comm/lcke/message/user 表，
 * 不碰 api/ 原来的 26 个接口（登录仍然走 api/login.php，后台完全不变）。
 */
declare(strict_types=1);
mb_internal_encoding('UTF-8');
date_default_timezone_set('Asia/Shanghai');

/* ================= 服务器时间补正 =================
 * 少数虚拟主机的系统时钟不准（例如停在 2011 年），PHP 改不了系统时间，
 * 所以在本程序内部统一补偿：凡是要"真实时间"的地方都用 wx_ts()，不要用 time()。
 * 偏移量存在 ui/timefix.dat（一个整数秒）；服务器时间正常时该文件写 0（或不建）。
 * 用 ./ui/timeset.php 可以按手机时间重新校准，或点"清零"恢复按服务器时间走。
 *
 * 安全阈值：|偏移| 超过 366 天一律视为脏数据忽略（返 0）。
 * 原因：在老主机上校准过的 timefix.dat 会被整包拷到时间正常的新主机，
 * 一加就是几十年，时间直接飙到未来。有这道闸就不会再犯。
 */
function wx_time_offset(): int
{
    static $c = null;
    if ($c !== null) {
        return $c;
    }
    $c = 0;
    $f = __DIR__ . '/timefix.dat';
    if (is_file($f)) {
        $raw = trim((string) @file_get_contents($f));
        if ($raw !== '' && preg_match('/^-?\d{1,12}$/', $raw)) {
            $v = (int) $raw;
            if (abs($v) <= 31622400) { // 366 天
                $c = $v;
            }
        }
    }
    return $c;
}

/** 真实当前时间戳（秒） */
function wx_ts(): int
{
    return time() + wx_time_offset();
}

if (!is_file(__DIR__ . '/../config.php')) {
    exit('未检测到 config.php，请先完成安装（/install）。');
}
require __DIR__ . '/../config.php';

function wx_db(): PDO
{
    static $p = null;
    if ($p === null) {
        global $servername, $username, $password, $dbname;
        /* 关键：老站所有页面都是 new mysqli(...) 且从不 set_charset，
         * 也就是客户端字符集走服务端默认（Latin1）。老库里的中文因此是
         * “Latin1 转 UTF8”的双重编码，必须用同样的 Latin1 客户端读，才能还原成
         * 正确的 UTF-8 字节。改成 utf8mb4 会把这层拆开，昵称/签名/版权全变乱码。
         * 所以这里显式钉死 latin1，与老页面完全对齐（读写都走它，保证回环一致）。 */
        $p = new PDO(
            'mysql:host=' . $servername . ';dbname=' . $dbname . ';charset=latin1',
            $username,
            $password,
            [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]
        );
    }
    return $p;
}

/** 站点设置（admin 表第一行） */
function wx_S(): array
{
    static $s = null;
    if ($s === null) {
        $row = wx_db()->query('SELECT * FROM admin ORDER BY id ASC LIMIT 1')->fetch();
        $s = $row ?: [];
    }
    return $s;
}

function s(string $key, string $def = ''): string
{
    $S = wx_S();
    $v = isset($S[$key]) ? (string) $S[$key] : '';
    return $v === '' ? $def : $v;
}

function h($v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
}

/** 老站个人主页的地址签名：archives.php?user=md5(md5(账号))，传明文账号会被它判“此用户不存在”。 */
function wx_user_key(string $username): string
{
    return md5(md5($username));
}

function wx_ip(): string
{
    return (string) ($_SERVER['REMOTE_ADDR'] ?? '');
}

/** 聊天附件：存到老站同一个 ./upload/ 目录（后台「资源列表」rm.php 能直接看到并删除）
 *  返回 ['ok'=>bool, 'url'=>'./upload/wx?xxx.jpg', 'type'=>'image|voice|video|file', 'meta'=>'', 'err'=>'']
 */
/** 从 $_FILES 里挑出真正选中的那个文件：同页多个 file 输入、或同名输入被合并成数组，都能兜住 */
function wx_pick_upload(string $kind): array
{
    $keys = ['f', 'f_' . $kind, 'f_img', 'f_cam', 'f_file'];
    foreach ($keys as $k) {
        if (!isset($_FILES[$k])) {
            continue;
        }
        $v = $_FILES[$k];
        if (isset($v['error']) && is_array($v['error'])) {
            foreach (array_keys($v['error']) as $i) {
                if ((int) $v['error'][$i] !== UPLOAD_ERR_NO_FILE) {
                    return [
                        'name' => $v['name'][$i],
                        'type' => $v['type'][$i],
                        'tmp_name' => $v['tmp_name'][$i],
                        'error' => (int) $v['error'][$i],
                        'size' => (int) $v['size'][$i],
                    ];
                }
            }
            continue;
        }
        if ((int) $v['error'] !== UPLOAD_ERR_NO_FILE) {
            return $v;
        }
    }
    return [];
}

function wx_chat_upload(array $f, string $kind): array
{
    $kind = in_array($kind, ['image', 'voice', 'video', 'file'], true) ? $kind : 'file';
    $out  = ['ok' => false, 'url' => '', 'type' => $kind, 'meta' => '', 'err' => ''];

    if (!isset($f['error']) || is_array($f['error'])) {
        $out['err'] = '没收到文件（上传字段丢失）';
        return $out;
    }
    if ($f['error'] !== UPLOAD_ERR_OK) {
        $code = (int) $f['error'];
        if ($code === UPLOAD_ERR_INI_SIZE || $code === UPLOAD_ERR_FORM_SIZE) {
            $out['err'] = '文件太大：服务器单文件上限 ' . ini_get('upload_max_filesize');
        } elseif ($code === UPLOAD_ERR_PARTIAL) {
            $out['err'] = '上传中断了，再传一次';
        } elseif ($code === UPLOAD_ERR_NO_FILE) {
            $out['err'] = '没收到文件（没选上）';
        } elseif ($code === UPLOAD_ERR_NO_TMP_DIR) {
            $out['err'] = '服务器缺少临时目录';
        } elseif ($code === UPLOAD_ERR_CANT_WRITE) {
            $out['err'] = '服务器写临时文件失败';
        } else {
            $out['err'] = '上传失败（错误码 ' . $code . '）';
        }
        return $out;
    }
    if ((int) $f['size'] <= 0) {
        $out['err'] = '空文件';
        return $out;
    }

    $limit = ['image' => 8388608, 'voice' => 8388608, 'video' => 20971520, 'file' => 20971520];
    if ((int) $f['size'] > $limit[$kind]) {
        $out['err'] = '超过大小限制（' . (int) ($limit[$kind] / 1048576) . 'MB）';
        return $out;
    }

    $allow = [
        'image' => ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp'],
        'voice' => ['webm', 'm4a', 'mp4', 'ogg', 'mp3', 'wav', 'amr', 'aac'],
        'video' => ['mp4', 'webm', 'mov'],
        'file'  => ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'zip', 'rar', '7z', 'txt', 'csv', 'apk'],
    ];
    $ext = strtolower((string) pathinfo((string) ($f['name'] ?? ''), PATHINFO_EXTENSION));
    if ($ext === '' && $kind === 'voice') {
        $ext = 'webm';
    }
    if (!in_array($ext, $allow[$kind], true)) {
        $out['err'] = '不支持这种格式（' . ($ext === '' ? '未知' : $ext) . '）';
        return $out;
    }

    $tmp = (string) $f['tmp_name'];
    if (!is_uploaded_file($tmp)) {
        $out['err'] = '服务器没拿到临时文件';
        return $out;
    }
    if ($kind === 'image' && @getimagesize($tmp) === false) {
        $out['err'] = '这不是一张有效的图片';
        return $out;
    }

    $dir = __DIR__ . '/../upload';
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
        $out['err'] = '服务器没有写权限（upload 目录）';
        return $out;
    }
    $prefix = ['image' => 'wxi_', 'voice' => 'wxv_', 'video' => 'wxm_', 'file' => 'wxf_'][$kind];
    $name   = $prefix . date('YmdHis', wx_ts()) . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    if (!@move_uploaded_file($tmp, $dir . '/' . $name)) {
        $out['err'] = '保存失败，检查 upload 目录权限';
        return $out;
    }
    @chmod($dir . '/' . $name, 0644);

    $out['ok']   = true;
    $out['url']  = './upload/' . $name;
    $out['meta'] = $kind === 'file' ? mb_substr((string) ($f['name'] ?? ''), 0, 40, 'UTF-8') : '';
    return $out;
}

function wx_now(): string
{
    return date('Y-m-d H:i:s', wx_ts());
}

function wx_cid(): string
{
    return (string) (round(microtime(true) * 1000)) . random_int(100000, 999999);
}

/** 当前登录用户（不额外写库，只读 cookie + 校验 passid） */
function wx_me(): ?array
{
    static $u = false;
    if ($u !== false) {
        return $u;
    }
    $zh  = isset($_COOKIE['username']) ? (string) $_COOKIE['username'] : '';
    $pid = isset($_COOKIE['passid']) ? (string) $_COOKIE['passid'] : '';
    if ($zh === '' || $pid === '') {
        return $u = null;
    }
    $st = wx_db()->prepare('SELECT * FROM user WHERE username = ? LIMIT 1');
    $st->execute([$zh]);
    $row = $st->fetch();
    if (!$row) {
        return $u = null;
    }
    if (!hash_equals((string) $row['passid'], $pid)) {
        return $u = null;
    }
    if (($row['ban'] ?? '0') === '-1') {
        $bt = (string) ($row['bantime'] ?? 'false');
        if ($bt === 'true') {
            return $u = null;
        }
        $now = date('YmdHi');
        $until = str_replace(['-', ':', ' '], '', $bt);
        if ($until !== '' && $until <= $now) {
            // 已到解封时间，按已解封处理
        } else {
            return $u = null;
        }
    }
    return $u = $row;
}

function wx_uid(): string
{
    $m = wx_me();
    return $m ? (string) $m['username'] : '';
}

function wx_name(): string
{
    $m = wx_me();
    return $m ? (string) $m['name'] : '游客';
}

function wx_avatar(): string
{
    $m = wx_me();
    $img = $m ? trim((string) $m['img']) : '';
    return $img === '' ? './assets/img/tx.png' : $img;
}

/** 未读私信数 */
function wx_unread(): int
{
    $zh = wx_uid();
    if ($zh === '') {
        return 0;
    }
    $st = wx_db()->prepare("SELECT COUNT(*) c FROM message WHERE suser = ? AND msg = '0'");
    $st->execute([$zh]);
    return (int) ($st->fetch()['c'] ?? 0);
}

function wx_time_ago(string $t): string
{
    $ts = strtotime($t);
    if (!$ts) {
        return $t;
    }
    $d = wx_ts() - $ts;
    if ($d < 60) {
        return '刚刚';
    }
    if ($d < 3600) {
        return intdiv($d, 60) . '分钟前';
    }
    if ($d < 86400) {
        return intdiv($d, 3600) . '小时前';
    }
    if ($d < 86400 * 3) {
        return intdiv($d, 86400) . '天前';
    }
    return date('Y-m-d', $ts);
}

function wx_json($v): void
{
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/** 页面密码（复用原站 pagepass 逻辑与 cookie） */
function wx_pagepass_ok(): bool
{
    $pp = s('pagepass');
    if ($pp === '') {
        return true;
    }
    $ck = isset($_COOKIE['pagepass']) ? (string) $_COOKIE['pagepass'] : '';
    return $ck !== '' && $ck === md5(md5($pp));
}

function wx_pagepass_gate(): void
{
    if (wx_pagepass_ok()) {
        return;
    }
    $err = '';
    if (($_POST['wx_pp'] ?? '') !== '') {
        $pp = s('pagepass');
        if ((string) $_POST['wx_pp'] === $pp) {
            setcookie('pagepass', md5(md5($pp)), wx_ts() + 86400 * 30, '/');
            header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?'));
            exit;
        }
        $err = '密码不对';
    }
    wx_page_start('访问密码', '', ['hide_tab' => true]);
    echo '<div class="wx-gate">';
    echo '<div class="gate-t">这个站点加了访问密码</div>';
    echo '<div class="gate-s">输入后 30 天内不用再输</div>';
    if ($err !== '') {
        echo '<div class="gate-e">' . h($err) . '</div>';
    }
    echo '<form method="post" class="gate-f"><input type="password" name="wx_pp" placeholder="访问密码" autofocus required>';
    echo '<button type="submit">进入</button></form></div>';
    wx_page_end();
    exit;
}

/* ============ 布局 ============ */

function wx_icon(string $name, bool $active = false): string
{
    $c = $active ? '#16B364' : '#7A7E83';
    $f = $active ? '#16B364' : 'none';
    switch ($name) {
        case 'msg':
            return '<svg viewBox="0 0 24 24" width="24" height="24"><path d="M4 5h16a1 1 0 0 1 1 1v9a1 1 0 0 1-1 1H9l-4 3v-3H4a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1z" fill="' . $f . '" stroke="' . $c . '" stroke-width="1.6"/></svg>';
        case 'contacts':
            return '<svg viewBox="0 0 24 24" width="24" height="24"><circle cx="9" cy="8" r="3.2" fill="' . $f . '" stroke="' . $c . '" stroke-width="1.6"/><path d="M3 20c0-3.3 2.7-5.6 6-5.6s6 2.3 6 5.6" fill="none" stroke="' . $c . '" stroke-width="1.6"/><path d="M17 6.5a3 3 0 0 1 0 6M18 14.6c2.2.5 4 2.6 4 5.4" fill="none" stroke="' . $c . '" stroke-width="1.6"/></svg>';
        case 'feed':
            return '<svg viewBox="0 0 24 24" width="24" height="24"><circle cx="12" cy="12" r="9" fill="' . $f . '" stroke="' . $c . '" stroke-width="1.6"/><path d="M12 3.5v17M3.6 12h16.8M6.4 6.4l11.2 11.2M17.6 6.4L6.4 17.6" stroke="' . $c . '" stroke-width="1.2" opacity=".8"/></svg>';
        case 'me':
            return '<svg viewBox="0 0 24 24" width="24" height="24"><circle cx="12" cy="8" r="4" fill="' . $f . '" stroke="' . $c . '" stroke-width="1.6"/><path d="M4 21c0-4.2 3.6-7 8-7s8 2.8 8 7" fill="none" stroke="' . $c . '" stroke-width="1.6"/></svg>';
    }
    return '';
}

function wx_avatar_html(string $img, string $name, int $size = 44, string $cls = ''): string
{
    $img = trim($img);
    if ($img === '') {
        $img = './assets/img/tx.png';
    }
    $initial = mb_substr(trim($name) === '' ? '?' : trim($name), 0, 1, 'UTF-8');
    return '<span class="wx-av ' . h($cls) . '" style="width:' . $size . 'px;height:' . $size . 'px">'
        . '<span class="wx-av-f">' . h($initial) . '</span>'
        . '<img src="' . h($img) . '" alt="" onload="this.classList.add(\'ok\')" onerror="this.remove()">'
        . '</span>';
}

/**
 * 群头像：群没有自己的图片，就是一个带颜色的圆角方块 + 白字「群」
 *   $seed 传群号，同一个群永远是同一个色；不传就是主绿色（用在「群聊」入口那种地方）
 */
function wx_group_avatar(int $size = 44, string $seed = '', bool $official = false): string
{
    $palette = [
        ['#22C16F', '#0E9E56'], // 主绿
        ['#4A9DF0', '#2F7FD6'], // 蓝
        ['#F2A93B', '#D98A16'], // 橙
        ['#E86A8E', '#CE4C72'], // 粉
        ['#8B7BEF', '#6C5AD8'], // 紫
        ['#3FBFB5', '#2A9E96'], // 青
    ];
    $i = 0;
    if ($seed !== '') {
        $i = (int) (crc32($seed) % count($palette));
        if ($i < 0) {
            $i += count($palette);
        }
    }
    $a  = $palette[$i][0];
    $b  = $palette[$i][1];
    $fs = max(12, (int) round($size * 0.4));
    $rd = max(4, (int) round($size * 0.16));
    /* 官方群写「官」，私人群写「群」，一眼就能分出来 */
    $ch = $official ? '官' : '群';
    $cl = $official ? ' wx-gav-off' : '';
    return '<span class="wx-gav' . $cl . '" style="width:' . $size . 'px;height:' . $size . 'px;font-size:' . $fs . 'px;border-radius:' . $rd . 'px;background:linear-gradient(135deg,' . $a . ',' . $b . ')">' . $ch . '</span>';
}

function wx_page_start(string $title, string $active, array $opts = []): void
{
    if (!wx_pagepass_ok() && ($opts['gate'] ?? '') !== 'off') {
        // 首次进入时拦一次（gate 页自己会调用 wx_pagepass_gate）
    }
    $site = s('name', 'LAN');
    $dark = (($_COOKIE['dark_theme'] ?? '') === 'dark-theme') ? ' dark' : '';
    echo '<!DOCTYPE html><html lang="zh-CN"><head><meta charset="utf-8">';
    echo '<meta name="viewport" content="width=device-width,initial-scale=1,maximum-scale=1,user-scalable=no,viewport-fit=cover">';
    echo '<title>' . h($title) . ' · ' . h($site) . '</title>';
    echo '<link rel="icon" href="' . h(s('icon', './assets/img/favicon.png')) . '">';
    echo '<link rel="stylesheet" href="./ui/app.css?v=51">';
    echo '</head><body class="wx-body' . $dark . '">';
    echo '<div class="wx-app">';
    if (($opts['hide_head'] ?? false) !== true) {
        echo '<header class="wx-head"><div class="wx-head-l">' . ($opts['left'] ?? '') . '</div>';
        echo '<div class="wx-head-t">' . h($title) . '</div>';
        echo '<div class="wx-head-r">' . ($opts['right'] ?? '') . '</div></header>';
    }
    echo '<main class="wx-main">';
}

function wx_page_end(array $opts = []): void
{
    echo '</main>';
    if (($opts['hide_tab'] ?? false) !== true) {
        wx_tabbar($opts['tab'] ?? '');
    }
    echo '</div>';
    echo '<script src="./ui/app.js?v=51"></script>';
    echo '</body></html>';
}

function wx_tabbar(string $active): void
{
    $items = [
        ['msg', '消息', './msg.php'],
        ['contacts', '通讯录', './contacts.php'],
        ['feed', '发现', './index.php'],
        ['me', '我的', './me.php'],
    ];
    $unread = 0;
    if (wx_uid() !== '') {
        /* 私信未读 + 原站的系统通知未读，两个都算「消息」 */
        $unread = wx_unread();
        if (function_exists('wx_chat_unread_total')) {
            $unread += wx_chat_unread_total(wx_uid());
        }
    }
    echo '<nav class="wx-tabbar">';
    foreach ($items as $it) {
        $on = $it[0] === $active;
        echo '<a class="wx-tab' . ($on ? ' on' : '') . '" href="' . $it[2] . '">';
        echo '<span class="wx-tab-i">' . wx_icon($it[0], $on);
        if ($it[0] === 'msg' && $unread > 0) {
            echo '<em class="wx-dot">' . ($unread > 99 ? '99+' : $unread) . '</em>';
        }
        echo '</span><span class="wx-tab-n">' . $it[1] . '</span></a>';
    }
    echo '</nav>';
}
