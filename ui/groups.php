<?php
/* 群聊：三张独立表，完全不动私聊那套（wx_friend / wx_chat / wx_burn）
 *
 *   wx_group  群本身（群号、群名、群主、最后发言时间、状态）
 *   wx_gmem   群成员（角色、入群时间、读到哪条）
 *   wx_gchat  群消息（结构和 wx_chat 一样，只是按群号分组，没有逐条已读）
 *
 * 规则：
 *   - 谁都能自己建群，建群时至少拉 1 个好友
 *   - 群主能解散，谁都能自己退群
 *   - 群主不能退（要结就解散）
 *   - 后台能手动解散，也能按「N 天没说话」批量清理
 */

function wx_g_tables(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    try {
        wx_db()->exec("CREATE TABLE IF NOT EXISTS wx_group (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            gid VARCHAR(32) NOT NULL,
            name VARCHAR(60) NOT NULL DEFAULT '',
            owner VARCHAR(64) NOT NULL DEFAULT '',
            created INT UNSIGNED NOT NULL DEFAULT 0,
            last_msg INT UNSIGNED NOT NULL DEFAULT 0,
            status TINYINT NOT NULL DEFAULT 0,
            UNIQUE KEY uq_gid (gid),
            KEY k_owner (owner)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        wx_db()->exec("CREATE TABLE IF NOT EXISTS wx_gmem (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            gid VARCHAR(32) NOT NULL,
            uid VARCHAR(64) NOT NULL,
            role TINYINT NOT NULL DEFAULT 0,
            joined INT UNSIGNED NOT NULL DEFAULT 0,
            last_read BIGINT UNSIGNED NOT NULL DEFAULT 0,
            UNIQUE KEY uq_gm (gid, uid),
            KEY k_uid (uid)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        wx_db()->exec("CREATE TABLE IF NOT EXISTS wx_gchat (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            gid VARCHAR(32) NOT NULL,
            sender VARCHAR(64) NOT NULL,
            body VARCHAR(1000) NOT NULL,
            type VARCHAR(16) NOT NULL DEFAULT 'text',
            meta VARCHAR(128) NOT NULL DEFAULT '',
            created INT UNSIGNED NOT NULL DEFAULT 0,
            KEY k_gid (gid, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        wx_db()->exec("CREATE TABLE IF NOT EXISTS wx_gtitle (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            gid VARCHAR(32) NOT NULL,
            uid VARCHAR(64) NOT NULL,
            title_lv TINYINT NOT NULL DEFAULT 0,
            title VARCHAR(32) NOT NULL DEFAULT '',
            setter VARCHAR(64) NOT NULL DEFAULT '',
            updated INT UNSIGNED NOT NULL DEFAULT 0,
            UNIQUE KEY uq_gt (gid, uid)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    } catch (Throwable $e) {
        // 建表失败（虚拟主机没权限）：群聊整体不可用，私聊不受影响
    }
}

/** 群号：g + 秒 + 4 位随机，短到能塞进链接 */
function wx_g_make_gid(): string
{
    return 'g' . base_convert((string) wx_ts(), 10, 36) . substr(md5(uniqid('', true)), 0, 4);
}

function wx_g_get(string $gid): ?array
{
    if ($gid === '') {
        return null;
    }
    wx_g_tables();
    try {
        $st = wx_db()->prepare('SELECT * FROM wx_group WHERE gid = ? LIMIT 1');
        $st->execute([$gid]);
        $r = $st->fetch();
        if (!$r) {
            return null;
        }
        /* 解散的群一律当不存在：不给看历史、不给发言 */
        if ((int) $r['status'] !== 0) {
            return null;
        }
        return $r;
    } catch (Throwable $e) {
        return null;
    }
}

function wx_g_is_member(string $gid, string $uid): bool
{
    if ($gid === '' || $uid === '') {
        return false;
    }
    wx_g_tables();
    try {
        $st = wx_db()->prepare('SELECT id FROM wx_gmem WHERE gid = ? AND uid = ? AND role >= 0 LIMIT 1');
        $st->execute([$gid, $uid]);
        return (bool) $st->fetch();
    } catch (Throwable $e) {
        return false;
    }
}

function wx_g_members(string $gid): array
{
    wx_g_tables();
    try {
        $st = wx_db()->prepare('SELECT m.uid, m.role, m.joined, u.name, u.img
            FROM wx_gmem m LEFT JOIN user u ON u.username = m.uid
            WHERE m.gid = ? AND m.role >= 0 ORDER BY m.role DESC, m.id ASC');
        $st->execute([$gid]);
        return $st->fetchAll();
    } catch (Throwable $e) {
        return [];
    }
}

function wx_g_count(string $gid): int
{
    wx_g_tables();
    try {
        $st = wx_db()->prepare('SELECT COUNT(*) c FROM wx_gmem WHERE gid = ? AND role >= 0');
        $st->execute([$gid]);
        return (int) ($st->fetch()['c'] ?? 0);
    } catch (Throwable $e) {
        return 0;
    }
}

/* ---------- 群头衔（8 档彩签，抄总网站那套，去掉成长值） ---------- */

/** 8 档等级：名字 + 文字色 + 底色 + 边框色。0 最基础，7 是黑底金字 BOSS */
function wx_g_tt_levels(): array
{
    return [
        0 => ['name' => '萌新',   'fg' => '#9AA0A6', 'bg' => '#F2F3F5', 'bd' => '#DCDFE3'],
        1 => ['name' => '初中生', 'fg' => '#4CAF50', 'bg' => '#EFF9F2', 'bd' => '#A8E0B5'],
        2 => ['name' => '高中生', 'fg' => '#26C6DA', 'bg' => '#E9F9FC', 'bd' => '#A5E7F1'],
        3 => ['name' => '大学生', 'fg' => '#4B7BEC', 'bg' => '#EEF3FE', 'bd' => '#B8CDFB'],
        4 => ['name' => '实习生', 'fg' => '#8E5CF5', 'bg' => '#F3EFFF', 'bd' => '#CDB8FA'],
        5 => ['name' => '上班族', 'fg' => '#F79C1E', 'bg' => '#FFF5E8', 'bd' => '#FBCD94'],
        6 => ['name' => '创业者', 'fg' => '#E9A400', 'bg' => '#FFFBE6', 'bd' => '#F3D98A'],
        7 => ['name' => 'BOSS',   'fg' => '#FFD666', 'bg' => '#232323', 'bd' => '#FFD666'],
    ];
}

/** 群头衔名字规范化：压空白、最多 10 个字 */
function wx_g_title_clean(string $t): string
{
    $t = str_replace(["\r", "\n", "\t"], ' ', $t);
    $t = trim(preg_replace('/\s+/u', ' ', $t) ?? '');
    if ($t === '') {
        return '';
    }
    if (!preg_match('/^.{1,10}$/u', $t)) {
        $t = function_exists('mb_substr') ? mb_substr($t, 0, 10, 'UTF-8') : substr($t, 0, 10);
    }
    return $t;
}

/** 全群头衔：uid => ['lv' => 0-7, 'title' => 自定义名]（没建表返回空数组） */
function wx_g_tt_map(string $gid): array
{
    if ($gid === '') {
        return [];
    }
    wx_g_tables();
    try {
        $st = wx_db()->prepare('SELECT uid, title_lv, title FROM wx_gtitle WHERE gid = ?');
        $st->execute([$gid]);
        $out = [];
        foreach ($st->fetchAll() as $r) {
            $lv = (int) $r['title_lv'];
            if ($lv < 0 || $lv > 7) {
                $lv = 0;
            }
            $out[(string) $r['uid']] = ['lv' => $lv, 'title' => wx_g_title_clean((string) $r['title'])];
        }
        return $out;
    } catch (Throwable $e) {
        return [];
    }
}

/** 全群角色：只认 wx_group.owner（建群的那个人），其他一律普通成员 */
function wx_g_roles(string $gid): array
{
    if ($gid === '') {
        return [];
    }
    wx_g_tables();
    $out = [];
    $owner = '';
    try {
        $st = wx_db()->prepare('SELECT uid FROM wx_gmem WHERE gid = ? AND role >= 0');
        $st->execute([$gid]);
        foreach ($st->fetchAll() as $r) {
            $out[(string) $r['uid']] = 0;
        }
    } catch (Throwable $e) {
        return $out;
    }
    $g = wx_g_get($gid);
    if ($g) {
        $owner = (string) $g['owner'];
    }
    if ($owner !== '') {
        $out[$owner] = 1;
    }
    return $out;
}

/**
 * 颁头衔。只有群主（建群的人）能颁，成员不能给自己改。
 * 返回：ok / denied（不是群主）/ nosql（表或列还没建好）/ nomem（人不在群里）/ bad（写库失败）
 */
function wx_g_title_set(string $gid, string $uid, int $lv, string $title, string $by): string
{
    if ($gid === '' || $uid === '' || $by === '') {
        return 'bad';
    }
    $g = wx_g_get($gid);
    if (!$g || (int) $g['status'] !== 0) {
        return 'nomem';
    }
    if ((string) $g['owner'] !== $by) {
        return 'denied';
    }
    if (!wx_g_title_ready()) {
        return 'nosql';
    }
    if (!wx_g_is_member($gid, $uid)) {
        return 'nomem';
    }
    if ($lv < 0 || $lv > 7) {
        $lv = 0;
    }
    try {
        $st = wx_db()->prepare('REPLACE INTO wx_gtitle (gid, uid, title_lv, title, setter, updated) VALUES (?, ?, ?, ?, ?, ?)');
        $st->execute([$gid, $uid, $lv, wx_g_title_clean($title), $by, wx_ts()]);
        return 'ok';
    } catch (Throwable $e) {
        return 'nosql';
    }
}

/** 头衔表建好没有：要能查到 title_lv 这一列（旧版表缺列会在这里拦住） */
function wx_g_title_ready(): bool
{
    static $ok = null;
    if ($ok !== null) {
        return $ok;
    }
    wx_g_tables();
    try {
        wx_db()->query('SELECT title_lv, title FROM wx_gtitle LIMIT 1');
        $ok = true;
    } catch (Throwable $e) {
        $ok = false;
    }
    return $ok;
}

/**
 * 生成彩签。群主永远是橙框「群主」（设了自定义名就显示自定义名）。
 * 没建表时返回空串，功能自动隐身。
 */
function wx_g_tt_tag(int $role, int $lv, string $title = ''): string
{
    $nm = wx_g_title_clean($title);
    /* 群主标记无条件显示，跟头衔表有没有建无关 */
    if ($role === 1) {
        return '<em class="wx-tt wx-tt-owner">' . h($nm !== '' ? $nm : '群主') . '</em>';
    }
    if (!wx_g_title_ready()) {
        return '';
    }
    $all = wx_g_tt_levels();
    if (!isset($all[$lv])) {
        $lv = 0;
    }
    if ($nm === '') {
        $nm = $all[$lv]['name'];
    }
    return '<em class="wx-tt" data-lv="' . $lv . '">' . h($nm) . '</em>';
}


/** 建群：$members 是好友账号数组（不含自己）。返回群号，失败返回空串 */
function wx_g_new(string $me, string $name, array $members): string
{
    if ($me === '') {
        return '';
    }
    wx_g_tables();
    $name = trim($name);
    $name = $name === '' ? '新的群聊' : mb_substr($name, 0, 30, 'UTF-8');

    /* 成员只留真实好友，最多 199 个（加自己 200） */
    $ok  = [];
    $cnt = 0;
    foreach ($members as $m) {
        $m = trim((string) $m);
        if ($m === '' || $m === $me || isset($ok[$m]) || $cnt >= 199) {
            continue;
        }
        if (wx_friend_state($me, $m) !== 3) {
            continue;
        }
        $ok[$m] = true;
        $cnt++;
    }
    if ($cnt < 1) {
        return '';
    }

    $gid = wx_g_make_gid();
    try {
        $ins = wx_db()->prepare('INSERT INTO wx_group (gid, name, owner, created, last_msg, status) VALUES (?,?,?,?,0,0)');
        $ins->execute([$gid, $name, $me, wx_ts()]);
        $m1 = wx_db()->prepare('INSERT INTO wx_gmem (gid, uid, role, joined, last_read) VALUES (?,?,1,?,0)');
        $m1->execute([$gid, $me, wx_ts()]);
        $m2 = wx_db()->prepare('INSERT INTO wx_gmem (gid, uid, role, joined, last_read) VALUES (?,?,0,?,0)');
        foreach ($ok as $u => $v) {
            $m2->execute([$gid, $u, wx_ts()]);
        }
    } catch (Throwable $e) {
        return '';
    }
    return $gid;
}

/** 拉人进群（只拉真实好友） */
function wx_g_add(string $gid, string $me, array $members): int
{
    $g = wx_g_get($gid);
    if (!$g || (int) $g['status'] !== 0) {
        return 0;
    }
    wx_g_tables();
    $n = 0;
    $st = wx_db()->prepare('REPLACE INTO wx_gmem (gid, uid, role, joined, last_read) VALUES (?,?,0,?,0)');
    foreach ($members as $m) {
        $m = trim((string) $m);
        if ($m === '' || $m === $me || !wx_g_is_member($gid, $me)) {
            continue;
        }
        if (wx_g_is_member($gid, $m)) {
            continue;
        }
        if (wx_friend_state($me, $m) !== 3) {
            continue;
        }
        try {
            $st->execute([$gid, $m, wx_ts()]);
            $n++;
        } catch (Throwable $e) {
            // 跳过
        }
    }
    return $n;
}

function wx_g_touch(string $gid, int $when): void
{
    try {
        $st = wx_db()->prepare('UPDATE wx_group SET last_msg = ? WHERE gid = ?');
        $st->execute([$when, $gid]);
    } catch (Throwable $e) {
        // 静默：只影响排序
    }
}

function wx_g_send(string $gid, string $from, string $body, string $type = 'text', string $meta = ''): bool
{
    $body = trim($body);
    if ($gid === '' || $from === '' || $body === '') {
        return false;
    }
    if ($type === 'text') {
        $body = mb_substr($body, 0, 500, 'UTF-8');
        $meta = '';
    } else {
        $meta = mb_substr($meta, 0, 40, 'UTF-8');
    }
    wx_g_tables();
    try {
        $ins = wx_db()->prepare('INSERT INTO wx_gchat (gid, sender, body, type, meta, created) VALUES (?,?,?,?,?,?)');
        $ins->execute([$gid, $from, $body, $type, $meta, wx_ts()]);
    } catch (Throwable $e) {
        return false;
    }
    wx_g_touch($gid, wx_ts());
    return true;
}

/** 撤回群消息：只能撤自己发的、2 分钟内；换成灰字占位，附件一起删掉 */
function wx_g_revoke(string $gid, string $uid, int $id): string
{
    if ($gid === '' || $uid === '' || $id <= 0) {
        return 'no';
    }
    wx_g_tables();
    try {
        $st = wx_db()->prepare('SELECT id, gid, sender, body, type, created FROM wx_gchat WHERE id = ? LIMIT 1');
        $st->execute([$id]);
        $r = $st->fetch();
    } catch (Throwable $e) {
        return 'db';
    }
    if (!$r || (string) $r['gid'] !== $gid || (string) $r['sender'] !== $uid) {
        return 'no';
    }
    if ((string) $r['type'] === 'revoke') {
        return 'ok';
    }
    if (wx_ts() - (int) $r['created'] > 120) {
        return 'late';
    }
    try {
        $up = wx_db()->prepare("UPDATE wx_gchat SET type = 'revoke', body = '', meta = '' WHERE id = ? AND sender = ?");
        $up->execute([$id, $uid]);
    } catch (Throwable $e) {
        return 'db';
    }
    /* 撤回的是图/语音/视频/文件，顺手把 upload 里的文件删了 */
    $body = (string) $r['body'];
    if (preg_match('#upload/((?:wxi_|wxv_|wxm_|wxf_)[A-Za-z0-9_\-]+(?:\.[A-Za-z0-9]{1,6})?)#', $body, $mm)) {
        $p = dirname(__DIR__) . '/upload/' . $mm[1];
        if (is_file($p)) {
            @unlink($p);
        }
    }
    return 'ok';
}

function wx_g_history(string $gid, int $limit = 100): array
{
    wx_g_tables();
    try {
        $st = wx_db()->prepare('SELECT * FROM wx_gchat WHERE gid = ? ORDER BY id DESC LIMIT ' . $limit);
        $st->execute([$gid]);
        return array_reverse($st->fetchAll());
    } catch (Throwable $e) {
        return [];
    }
}

/** 我进的群列表：带上最后一条预览和未读数 */
function wx_g_list(string $uid): array
{
    if ($uid === '') {
        return [];
    }
    wx_g_tables();
    try {
        $st = wx_db()->prepare('SELECT g.*, m.role, m.last_read
            FROM wx_gmem m INNER JOIN wx_group g ON g.gid = m.gid
            WHERE m.uid = ? AND g.status = 0 AND m.role >= 0
            ORDER BY (CASE WHEN g.last_msg > 0 THEN g.last_msg ELSE g.created END) DESC LIMIT 100');
        $st->execute([$uid]);
        $rows = $st->fetchAll();
    } catch (Throwable $e) {
        return [];
    }
    $out = [];
    foreach ($rows as $g) {
        $last = null;
        try {
            $s2 = wx_db()->prepare('SELECT * FROM wx_gchat WHERE gid = ? ORDER BY id DESC LIMIT 1');
            $s2->execute([$g['gid']]);
            $last = $s2->fetch() ?: null;
        } catch (Throwable $e) {
            $last = null;
        }
        $unread = 0;
        try {
            $s3 = wx_db()->prepare('SELECT COUNT(*) c FROM wx_gchat WHERE gid = ? AND id > ?');
            $s3->execute([$g['gid'], (int) $g['last_read']]);
            $unread = (int) ($s3->fetch()['c'] ?? 0);
        } catch (Throwable $e) {
            $unread = 0;
        }
        $out[] = [
            'gid'     => (string) $g['gid'],
            'name'    => (string) $g['name'],
            'owner'   => (string) $g['owner'],
            'role'    => (int) $g['role'],
            'status'  => (int) $g['status'],
            'count'   => wx_g_count((string) $g['gid']),
            'created' => (int) $g['created'],
            'last'    => $last,
            'unread'  => $unread,
        ];
    }
    return $out;
}

/** 进群就把这个群标读到最新，红点清零 */
function wx_g_read(string $gid, string $uid): void
{
    try {
        $st = wx_db()->prepare('SELECT MAX(id) mx FROM wx_gchat WHERE gid = ?');
        $st->execute([$gid]);
        $mx = (int) (($st->fetch()['mx'] ?? 0));
        $up = wx_db()->prepare('UPDATE wx_gmem SET last_read = ? WHERE gid = ? AND uid = ?');
        $up->execute([$mx, $gid, $uid]);
    } catch (Throwable $e) {
        // 静默
    }
}

/** 消息页底部「消息」红点要算上群的未读 */
function wx_g_unread_total(string $uid): int
{
    if ($uid === '') {
        return 0;
    }
    $n = 0;
    foreach (wx_g_list($uid) as $g) {
        if ((int) $g['status'] === 0) {
            $n += (int) $g['unread'];
        }
    }
    return $n;
}

/** 退群。群主不能退（要结就解散） */
function wx_g_quit(string $gid, string $uid): string
{
    $g = wx_g_get($gid);
    if (!$g) {
        return 'no';
    }
    if ((string) $g['owner'] === $uid) {
        return 'owner';
    }
    try {
        $st = wx_db()->prepare('DELETE FROM wx_gmem WHERE gid = ? AND uid = ?');
        $st->execute([$gid, $uid]);
    } catch (Throwable $e) {
        return 'db';
    }
    return 'ok';
}

/** 解散：只有群主能点。解散 = 真删（群、成员、头衔、聊天记录一起清），不给看历史 */
function wx_g_dismantle(string $gid, string $uid): bool
{
    $g = wx_g_get($gid);
    if (!$g || (string) $g['owner'] !== $uid) {
        return false;
    }
    return wx_g_purge($gid);
}

/** 彻底删掉一个群（四张表全清）。后台解散也走这个 */
/* ================= 群公告 =================
 * 存成一个纯文本文件（upload/gn_<gid>.txt），不改数据库表结构，
 * 免得为了一个字段又得手动导 SQL。群被删（purge）时文件一起删。
 */
function wx_g_notice_file(string $gid): string
{
    $safe = preg_replace('/[^A-Za-z0-9]/', '', $gid);
    if ($safe === '') {
        $safe = 'x';
    }
    return dirname(__DIR__) . '/upload/gn_' . $safe . '.txt';
}

function wx_g_notice_get(string $gid): string
{
    $p = wx_g_notice_file($gid);
    if (!is_file($p)) {
        return '';
    }
    $t = @file_get_contents($p);
    return $t === false ? '' : trim((string) $t);
}

/** 写公告：空字符串 = 清空。返回是否成功 */
function wx_g_notice_set(string $gid, string $txt): bool
{
    $txt = str_replace("\r\n", "\n", trim($txt));
    $txt = str_replace("\r", "\n", $txt);
    if (function_exists('mb_substr')) {
        $txt = mb_substr($txt, 0, 200, 'UTF-8');
    } else {
        $txt = substr($txt, 0, 200);
    }
    $p = wx_g_notice_file($gid);
    if ($txt === '') {
        if (is_file($p)) {
            @unlink($p);
        }
        return true;
    }
    $dir = dirname($p);
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    return @file_put_contents($p, $txt, LOCK_EX) !== false;
}

/** 群删了，公告文件也别留着 */
function wx_g_notice_clear(string $gid): void
{
    $p = wx_g_notice_file($gid);
    if (is_file($p)) {
        @unlink($p);
    }
}

function wx_g_purge(string $gid): bool
{
    if ($gid === '') {
        return false;
    }
    wx_g_tables();
    $ok = false;
    foreach (['wx_gchat', 'wx_gmem', 'wx_gtitle', 'wx_group'] as $tb) {
        try {
            $st = wx_db()->prepare('DELETE FROM ' . $tb . ' WHERE gid = ?');
            $st->execute([$gid]);
            $ok = true;
        } catch (Throwable $e) {
            // 表不存在这类情况跳过，继续删别的
        }
    }
    wx_g_notice_clear($gid);   /* 公告存的是文件，群删了一起删 */
    return $ok;
}

/** 清掉所有「已解散」的残留群（老数据里已经标成解散的） */
function wx_g_purge_dead(): int
{
    wx_g_tables();
    $n = 0;
    try {
        $st = wx_db()->query('SELECT gid FROM wx_group WHERE status <> 0');
        $rows = $st->fetchAll();
    } catch (Throwable $e) {
        return 0;
    }
    foreach ($rows as $r) {
        if (wx_g_purge((string) $r['gid'])) {
            $n++;
        }
    }
    return $n;
}

/* ============================================================
 * 官方群：管理员账号建的群
 *   - 头像写「官」不写「群」，跟私人建的群区分
 *   - 消息首页单独一个入口，谁都能看见
 *   - 谁都能自己点进去（不用邀请、不用群主同意）
 * 管理员账号白名单改这里，或者定义常量 WX_OFFICIAL_OWNERS
 * ============================================================ */

function wx_g_official_owners(): array
{
    static $out = null;
    if ($out !== null) {
        return $out;
    }
    $list = ['admin', 'Edmond'];
    if (!empty($GLOBALS['glyadmin'])) {
        $list[] = (string) $GLOBALS['glyadmin'];
    }
    if (defined('WX_OFFICIAL_OWNERS')) {
        foreach ((array) WX_OFFICIAL_OWNERS as $x) {
            $list[] = (string) $x;
        }
    }
    $out = [];
    foreach ($list as $x) {
        $x = trim($x);
        if ($x !== '' && !in_array($x, $out, true)) {
            $out[] = $x;
        }
    }
    return $out;
}

/** 这个群是不是官方群（按群主账号判定） */
function wx_g_is_official(?array $g): bool
{
    if (!$g) {
        return false;
    }
    $ow = (string) ($g['owner'] ?? '');
    if ($ow === '') {
        return false;
    }
    foreach (wx_g_official_owners() as $x) {
        if (strcasecmp($ow, $x) === 0) {
            return true;
        }
    }
    return false;
}

/** 这个人在这个群里是不是被群主踢过（被踢的留在表里标记 role=-1，凭群号也进不来） */
function wx_g_is_kicked(string $gid, string $uid): bool
{
    if ($gid === '' || $uid === '') {
        return false;
    }
    wx_g_tables();
    try {
        $st = wx_db()->prepare('SELECT role FROM wx_gmem WHERE gid = ? AND uid = ? LIMIT 1');
        $st->execute([$gid, $uid]);
        $r = $st->fetch();
        return $r && (int) $r['role'] < 0;
    } catch (Throwable $e) {
        return false;
    }
}

/** 群主踢人：标记 role=-1（人从群列表和成员里消失，也不能再凭群号自己回来） */
function wx_g_kick(string $gid, string $uid, string $target): string
{
    $target = trim($target);
    if ($gid === '' || $uid === '' || $target === '') {
        return 'no';
    }
    $g = wx_g_get($gid);
    if (!$g) {
        return 'no';
    }
    if ((string) $g['owner'] !== $uid) {
        return 'denied';
    }
    if ($target === $uid) {
        return 'owner';    /* 群主踢不动自己 */
    }
    wx_g_tables();
    try {
        $st = wx_db()->prepare('UPDATE wx_gmem SET role = -1 WHERE gid = ? AND uid = ? AND role >= 0');
        $st->execute([$gid, $target]);
        return $st->rowCount() > 0 ? 'ok' : 'nomem';
    } catch (Throwable $e) {
        return 'db';
    }
}

/** 输群号进群：官方群谁都能自己进；私建群只能群主拉，给个提示不让硬塞 */
function wx_g_join_code(string $code, string $uid): string
{
    $code = trim($code);
    if ($code === '' || $uid === '') {
        return 'empty';
    }
    $g = wx_g_get($code);
    if (!$g) {
        return 'none';
    }
    if (wx_g_is_member($code, $uid)) {
        return 'ok';
    }
    if (wx_g_is_kicked($code, $uid)) {
        return 'kicked';
    }
    if (!wx_g_is_official($g)) {
        return 'invite';
    }
    return wx_g_join($code, $uid) ? 'ok' : 'invite';
}

/** 所有官方群（解散的不列），按最后发言时间倒序 */
function wx_g_official_list(): array
{
    wx_g_tables();
    $owners = wx_g_official_owners();
    if (!$owners) {
        return [];
    }
    try {
        $in = [];
        foreach ($owners as $o) {
            $in[] = "'" . str_replace("'", '', $o) . "'";
        }
        $st = wx_db()->query('SELECT * FROM wx_group WHERE status = 0 AND owner IN (' . implode(',', $in) . ') ORDER BY last_msg DESC, id DESC');
        return $st->fetchAll();
    } catch (Throwable $e) {
        return [];
    }
}

/** 官方群里最后一条消息，给首页入口当预览用 */
function wx_g_preview(string $gid): string
{
    try {
        $st = wx_db()->prepare('SELECT sender, body, type FROM wx_gchat WHERE gid = ? ORDER BY id DESC LIMIT 1');
        $st->execute([$gid]);
        $r = $st->fetch();
        if (!$r) {
            return '';
        }
        $b = (string) $r['body'];
        if ((string) $r['type'] === 'text') {
            return mb_substr(trim($b), 0, 24, 'UTF-8');
        }
        $map = ['image' => '[图片]', 'video' => '[视频]', 'voice' => '[语音]', 'file' => '[文件]', 'loc' => '[位置]'];
        return $map[(string) $r['type']] ?? '[消息]';
    } catch (Throwable $e) {
        return '';
    }
}

/** 自己进官方群（只有官方群允许随便进，私人群还是要靠群主拉） */
function wx_g_join(string $gid, string $uid): bool
{
    if ($gid === '' || $uid === '') {
        return false;
    }
    $g = wx_g_get($gid);
    if (!$g || (int) $g['status'] !== 0 || !wx_g_is_official($g)) {
        return false;
    }
    if (wx_g_is_member($gid, $uid)) {
        return true;
    }
    if (wx_g_is_kicked($gid, $uid)) {
        return false;   /* 被群主踢过的人不能自己回来 */
    }
    wx_g_tables();
    try {
        $st = wx_db()->prepare('REPLACE INTO wx_gmem (gid, uid, role, joined, last_read) VALUES (?, ?, 0, ?, 0)');
        $st->execute([$gid, $uid, wx_ts()]);
        return true;
    } catch (Throwable $e) {
        return false;
    }
}


/* ================= 2026-11-23 · 改群名 / 建群开关 =================
 * 两件都不碰表结构：
 *   改群名 —— UPDATE wx_group.name，仅群主；
 *   建群开关 —— 一个纯文本文件 upload/gn_switch.txt（1 开 / 0 关 / 文件不在视为开），
 *   不建表、不加字段，虚拟主机只给 ALTER 权限也照样用。
 */

/** 改群名（只有群主能改）。返回 ok / denied / empty / nomem / bad */
function wx_g_rename(string $gid, string $uid, string $name): string
{
    $g = wx_g_get($gid);
    if (!$g || (int) $g['status'] !== 0) {
        return 'nomem';
    }
    if ((string) $g['owner'] !== $uid) {
        return 'denied';
    }
    $name = trim((string) preg_replace('/\s+/u', ' ', $name));
    $name = mb_substr($name, 0, 30, 'UTF-8');
    if ($name === '') {
        return 'empty';
    }
    try {
        $st = wx_db()->prepare('UPDATE wx_group SET name = ? WHERE gid = ? AND owner = ?');
        $st->execute([$name, $gid, $uid]);
        return 'ok';
    } catch (Throwable $e) {
        return 'bad';
    }
}

/** 建群开关文件（站点侧与后台 admin/wxgroup.php 共用这一个路径） */
function wx_gnew_sw_file(): string
{
    return dirname(__DIR__) . '/upload/gn_switch.txt';
}

/** 普通用户现在能不能自己建群：默认开，写 '0' 才关 */
function wx_gnew_sw_get(): bool
{
    $f = wx_gnew_sw_file();
    if (!is_file($f)) {
        return true;
    }
    return trim((string) @file_get_contents($f)) !== '0';
}

function wx_gnew_sw_set(bool $on): bool
{
    $f = wx_gnew_sw_file();
    $d = dirname($f);
    if (!is_dir($d)) {
        @mkdir($d, 0755, true);
    }
    return @file_put_contents($f, $on ? '1' : '0') !== false;
}

/** 当前登录的人是不是站点管理员：跟 admin 后台同一套 $glyadmin 白名单 */
function wx_is_glyadmin(): bool
{
    $u = wx_uid();
    if ($u === '') {
        return false;
    }
    $g = $GLOBALS['glyadmin'] ?? null;
    if (is_array($g)) {
        foreach ($g as $v) {
            if ((string) $v === $u) {
                return true;
            }
        }
        return false;
    }
    if (is_string($g) && $g !== '') {
        foreach (preg_split('/[,\s]+/', $g) ?: [] as $v) {
            if ($v !== '' && $v === $u) {
                return true;
            }
        }
        return false;
    }
    return in_array($u, ['admin', 'Edmond'], true);
}

