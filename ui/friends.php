<?php
/* 好友关系 + 好友私信（两张独立小表，不动原站表结构）
 *   wx_friend   好友关系（含待同意）
 *   wx_chat     好友之间的聊天记录
 */

function wx_tables(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    $mark = __DIR__ . '/.ready';
    if (!is_file($mark)) {
        $ddl = [
            "CREATE TABLE IF NOT EXISTS wx_friend (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                uid VARCHAR(64) NOT NULL,
                fid VARCHAR(64) NOT NULL,
                status TINYINT NOT NULL DEFAULT 0,
                created INT UNSIGNED NOT NULL DEFAULT 0,
                UNIQUE KEY uq_pair (uid, fid),
                KEY k_fid (fid)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
            "CREATE TABLE IF NOT EXISTS wx_chat (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                sender VARCHAR(64) NOT NULL,
                receiver VARCHAR(64) NOT NULL,
                body VARCHAR(1000) NOT NULL,
                type VARCHAR(16) NOT NULL DEFAULT 'text',
                meta VARCHAR(128) NOT NULL DEFAULT '',
                created INT UNSIGNED NOT NULL DEFAULT 0,
                isread TINYINT NOT NULL DEFAULT 0,
                KEY k_pair (sender, receiver, id),
                KEY k_rev (receiver, sender, id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        ];
        try {
            foreach ($ddl as $q) {
                wx_db()->exec($q);
            }
            @file_put_contents($mark, wx_now());
        } catch (Throwable $e) {
            // 建表失败就静默降级（很可能数据库账号没有建表权限，可手动执行说明里的 SQL）
        }
    }
    wx_upgrade();
    wx_table_remark();
}

/** 好友备注表（第三张小表，第一次用到时自动建） */
function wx_table_remark(): void
{
    $mark = __DIR__ . '/.ready3';
    if (is_file($mark)) {
        return;
    }
    try {
        wx_db()->exec("CREATE TABLE IF NOT EXISTS wx_remark (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            uid VARCHAR(64) NOT NULL,
            fid VARCHAR(64) NOT NULL,
            remark VARCHAR(100) NOT NULL DEFAULT '',
            created INT UNSIGNED NOT NULL DEFAULT 0,
            UNIQUE KEY uq_rm (uid, fid)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        @file_put_contents($mark, wx_now());
    } catch (Throwable $e) {
        // 没建表权限就静默：备注功能降级，不影响聊天
    }
}

/** 看某个人在自己这边的备注（空串 = 没备注） */
function wx_remark_of(string $me, string $peer): string
{
    if ($me === '' || $peer === '' || $me === $peer) {
        return '';
    }
    try {
        $st = wx_db()->prepare('SELECT remark FROM wx_remark WHERE uid = ? AND fid = ? LIMIT 1');
        $st->execute([$me, $peer]);
        $r = $st->fetch();
        return $r ? (string) $r['remark'] : '';
    } catch (Throwable $e) {
        return '';
    }
}

/** 一次取出自己所有备注：fid => remark，列表页批量用 */
function wx_remark_map(string $me): array
{
    if ($me === '') {
        return [];
    }
    $out = [];
    try {
        $st = wx_db()->prepare("SELECT fid, remark FROM wx_remark WHERE uid = ? AND remark <> ''");
        $st->execute([$me]);
        foreach ($st->fetchAll() as $r) {
            $out[(string) $r['fid']] = (string) $r['remark'];
        }
    } catch (Throwable $e) {
    }
    return $out;
}

/** 存备注：传空串就是删掉备注，恢复显示昵称 */
function wx_remark_set(string $me, string $peer, string $remark): bool
{
    if ($me === '' || $peer === '' || $me === $peer) {
        return false;
    }
    $remark = trim($remark);
    $remark = mb_substr($remark, 0, 20, 'UTF-8');
    try {
        if ($remark === '') {
            $st = wx_db()->prepare('DELETE FROM wx_remark WHERE uid = ? AND fid = ?');
            $st->execute([$me, $peer]);
            return true;
        }
        $st = wx_db()->prepare('INSERT INTO wx_remark (uid, fid, remark, created) VALUES (?,?,?,?)
            ON DUPLICATE KEY UPDATE remark = VALUES(remark)');
        $st->execute([$me, $peer, $remark, wx_ts()]);
        return true;
    } catch (Throwable $e) {
        return false;
    }
}

/** 老库升级：给已存在的 wx_chat 补上 type / meta 两列（只跑一次） */
function wx_upgrade(): void
{
    $mark = __DIR__ . '/.ready2';
    if (is_file($mark)) {
        return;
    }
    try {
        $cols = [];
        $st = wx_db()->query('SHOW COLUMNS FROM wx_chat');
        foreach ($st->fetchAll() as $r) {
            $cols[strtolower((string) $r['Field'])] = true;
        }
        if (!isset($cols['type'])) {
            wx_db()->exec("ALTER TABLE wx_chat ADD COLUMN type VARCHAR(16) NOT NULL DEFAULT 'text'");
        }
        if (!isset($cols['meta'])) {
            wx_db()->exec("ALTER TABLE wx_chat ADD COLUMN meta VARCHAR(128) NOT NULL DEFAULT ''");
        }
        @file_put_contents($mark, wx_now());
    } catch (Throwable $e) {
        // 没权限就算了：新表本身已带这两列
    }
}

/** 0 陌生人 / 1 我已申请 / 2 对方申请我 / 3 已是好友 */
function wx_friend_state(string $me, string $other): int
{
    if ($me === '' || $other === '') {
        return 0;
    }
    if ($me === $other) {
        return 3;
    }
    $st = wx_db()->prepare('SELECT uid, fid, status FROM wx_friend WHERE (uid = ? AND fid = ?) OR (uid = ? AND fid = ?)');
    $st->execute([$me, $other, $other, $me]);
    $rows = $st->fetchAll();
    if (!$rows) {
        return 0;
    }
    foreach ($rows as $r) {
        if ((int) $r['status'] === 1) {
            return 3;
        }
    }
    foreach ($rows as $r) {
        if ((int) $r['status'] === 0) {
            return $r['uid'] === $me ? 1 : 2;
        }
    }
    return 0;
}

/** 好友申请留言表（第五张小表，第一次用到时自动建；建不了就降级成无留言） */
function wx_table_freq(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    try {
        wx_db()->exec("CREATE TABLE IF NOT EXISTS wx_freq (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            uid VARCHAR(64) NOT NULL,
            fid VARCHAR(64) NOT NULL,
            note VARCHAR(120) NOT NULL DEFAULT '',
            created INT UNSIGNED NOT NULL DEFAULT 0,
            UNIQUE KEY uq_fq (uid, fid)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    } catch (Throwable $e) {
        // 没建表权限：留言直接不存，加好友照旧可用
    }
}

/** 存一句申请留言（同一对只留最后一次） */
function wx_freq_set(string $me, string $other, string $note): void
{
    $note = trim($note);
    if ($note === '' || $me === '' || $other === '') {
        return;
    }
    $note = mb_substr($note, 0, 40, 'UTF-8');
    wx_table_freq();
    try {
        $st = wx_db()->prepare('REPLACE INTO wx_freq (uid, fid, note, created) VALUES (?,?,?,?)');
        $st->execute([$me, $other, $note, wx_ts()]);
    } catch (Throwable $e) {
        // 静默
    }
}

function wx_friend_add(string $me, string $other, string $note = ''): bool
{
    if ($me === '' || $other === '' || $me === $other) {
        return false;
    }
    $st = wx_db()->prepare('SELECT id FROM user WHERE username = ? LIMIT 1');
    $st->execute([$other]);
    if (!$st->fetch()) {
        return false;
    }
    $state = wx_friend_state($me, $other);
    if ($state === 1 || $state === 3) {
        return true;
    }
    if ($state === 2) {
        return wx_friend_accept($me, $other);
    }
    $ins = wx_db()->prepare('INSERT INTO wx_friend (uid, fid, status, created) VALUES (?,?,0,?)');
    $ins->execute([$me, $other, wx_ts()]);
    wx_freq_set($me, $other, $note);
    return true;
}

function wx_friend_accept(string $me, string $other): bool
{
    $st = wx_db()->prepare("UPDATE wx_friend SET status = 1 WHERE uid = ? AND fid = ? AND status = 0");
    $st->execute([$other, $me]);
    if ($st->rowCount() > 0) {
        // 双向都写一条，方便按方向查询
        $chk = wx_db()->prepare('SELECT id FROM wx_friend WHERE uid = ? AND fid = ? LIMIT 1');
        $chk->execute([$me, $other]);
        if (!$chk->fetch()) {
            $ins = wx_db()->prepare('INSERT INTO wx_friend (uid, fid, status, created) VALUES (?,?,1,?)');
            $ins->execute([$me, $other, wx_ts()]);
        }
        return true;
    }
    $st2 = wx_db()->prepare('SELECT status FROM wx_friend WHERE uid = ? AND fid = ? LIMIT 1');
    $st2->execute([$me, $other]);
    $r = $st2->fetch();
    return $r && (int) $r['status'] === 1;
}

function wx_friend_list(string $me): array
{
    if ($me === '') {
        return [];
    }
    $st = wx_db()->prepare("SELECT f.fid AS username, u.name, u.img, u.sign
        FROM wx_friend f LEFT JOIN user u ON u.username = f.fid
        WHERE f.uid = ? AND f.status = 1 ORDER BY u.name ASC");
    $st->execute([$me]);
    $rows = $st->fetchAll();
    /* 有备注的显示备注，通讯录/会话列表口径一致 */
    $rm = wx_remark_map($me);
    foreach ($rows as &$r) {
        if (isset($rm[(string) $r['username']])) {
            $r['name'] = $rm[(string) $r['username']];
        }
    }
    unset($r);
    return $rows;
}

function wx_friend_requests(string $me): array
{
    if ($me === '') {
        return [];
    }
    $st = wx_db()->prepare("SELECT f.uid AS username, u.name, u.img, f.created
        FROM wx_friend f LEFT JOIN user u ON u.username = f.uid
        WHERE f.fid = ? AND f.status = 0 ORDER BY f.id DESC");
    $st->execute([$me]);
    $rows = $st->fetchAll();
    /* 带上申请人写的验证消息（没有就是空串） */
    if ($rows) {
        wx_table_freq();
        try {
            $st2 = wx_db()->prepare('SELECT uid, note FROM wx_freq WHERE fid = ?');
            $st2->execute([$me]);
            $notes = [];
            foreach ($st2->fetchAll() as $x) {
                $notes[(string) $x['uid']] = (string) $x['note'];
            }
            foreach ($rows as &$r) {
                $r['note'] = $notes[(string) $r['username']] ?? '';
            }
            unset($r);
        } catch (Throwable $e) {
            foreach ($rows as &$r) {
                $r['note'] = '';
            }
            unset($r);
        }
    }
    return $rows;
}

function wx_friend_count(string $me): int
{
    if ($me === '') {
        return 0;
    }
    $st = wx_db()->prepare('SELECT COUNT(*) c FROM wx_friend WHERE uid = ? AND status = 1');
    $st->execute([$me]);
    return (int) ($st->fetch()['c'] ?? 0);
}

/* ---------- 聊天 ---------- */

function wx_chat_send(string $from, string $to, string $body, string $type = 'text', string $meta = ''): bool
{
    $body = trim($body);
    if ($from === '' || $to === '' || $body === '') {
        return false;
    }
    if ($type === 'text') {
        $body = mb_substr($body, 0, 500, 'UTF-8');
        $meta = '';
    } else {
        $meta = mb_substr($meta, 0, 40, 'UTF-8');
    }
    $ins = wx_db()->prepare('INSERT INTO wx_chat (sender, receiver, body, type, meta, created, isread) VALUES (?,?,?,?,?,?,0)');
    $ins->execute([$from, $to, $body, $type, $meta, wx_ts()]);
    return true;
}

/** 会话列表里的一行预览文案 */
function wx_chat_preview(array $r): string
{
    $type = (string) ($r['type'] ?? 'text');
    if ($type === 'revoke') {
        return '[撤回了一条消息]';
    }
    if ($type === 'image') {
        return '[图片]';
    }
    if ($type === 'voice') {
        return '[语音]';
    }
    if ($type === 'video') {
        return '[视频]';
    }
    if ($type === 'file') {
        return '[文件]';
    }
    if ($type === 'loc') {
        return '[位置]';
    }
    $body = (string) ($r['body'] ?? '');
    if (strpos($body, 'upload/') !== false) {
        if (strpos($body, 'wxi_') !== false) {
            return '[图片]';
        }
        if (strpos($body, 'wxv_') !== false) {
            return '[语音]';
        }
        if (strpos($body, 'wxm_') !== false) {
            return '[视频]';
        }
        if (strpos($body, 'wxf_') !== false) {
            return '[文件]';
        }
    }
    return mb_substr($body, 0, 30, 'UTF-8');
}

/**
 * 撤回一条自己发的消息（微信口径：只能撤自己的，2 分钟内）
 *   返回 ok / late（超过 2 分钟）/ no（不存在或不是自己发的）/ db（写不进去）
 *   撤回后这一行改成 type='revoke'，双方看到同一句"撤回了一条消息"，原附件顺手删掉
 */
function wx_chat_revoke(string $me, int $id): string
{
    if ($me === '' || $id <= 0) {
        return 'no';
    }
    $st = wx_db()->prepare('SELECT id, sender, body, type, created FROM wx_chat WHERE id = ? LIMIT 1');
    $st->execute([$id]);
    $r = $st->fetch();
    if (!$r || (string) $r['sender'] !== $me) {
        return 'no';
    }
    if ((string) $r['type'] === 'revoke') {
        return 'ok';
    }
    if (wx_ts() - (int) $r['created'] > 120) {
        return 'late';
    }
    try {
        $up = wx_db()->prepare("UPDATE wx_chat SET type = 'revoke', body = '', meta = '' WHERE id = ? AND sender = ?");
        $up->execute([$id, $me]);
    } catch (Throwable $e) {
        return 'db';
    }
    /* 照片/语音/视频/文件一起删掉，别在 upload 里留垃圾 */
    $body = (string) $r['body'];
    if (preg_match('#upload/((?:wxi_|wxv_|wxm_|wxf_)[A-Za-z0-9_\-]+(?:\.[A-Za-z0-9]{1,6})?)#', $body, $mm)) {
        $p = __DIR__ . '/../upload/' . $mm[1];
        if (is_file($p)) {
            @unlink($p);
        }
    }
    return 'ok';
}

function wx_chat_unread_total(string $me): int
{
    if ($me === '') {
        return 0;
    }
    $st = wx_db()->prepare('SELECT COUNT(*) c FROM wx_chat WHERE receiver = ? AND isread = 0');
    $st->execute([$me]);
    return (int) ($st->fetch()['c'] ?? 0);
}

/** 会话列表：每个对端取最后一条 + 未读数 */
function wx_chat_threads(string $me): array
{
    if ($me === '') {
        return [];
    }
    $st = wx_db()->prepare('SELECT * FROM wx_chat WHERE sender = ? OR receiver = ? ORDER BY id DESC LIMIT 400');
    $st->execute([$me, $me]);
    $rows = $st->fetchAll();

    $un = [];
    $st2 = wx_db()->prepare('SELECT sender AS peer, COUNT(*) c FROM wx_chat WHERE receiver = ? AND isread = 0 GROUP BY sender');
    $st2->execute([$me]);
    foreach ($st2->fetchAll() as $r) {
        $un[$r['peer']] = (int) $r['c'];
    }

    $seen = [];
    $out  = [];
    $rm   = wx_remark_map($me);
    foreach ($rows as $r) {
        $peer = $r['sender'] === $me ? $r['receiver'] : $r['sender'];
        if (isset($seen[$peer])) {
            continue;
        }
        $seen[$peer] = true;
        $st3 = wx_db()->prepare('SELECT name, img FROM user WHERE username = ? LIMIT 1');
        $st3->execute([$peer]);
        $u = $st3->fetch() ?: ['name' => $peer, 'img' => ''];
        /* 会话列表也吃备注：和聊天页标题、通讯录同名 */
        if (isset($rm[$peer])) {
            $u['name'] = $rm[$peer];
        }
        $out[] = [
            'peer'    => $peer,
            'name'    => $u['name'],
            'img'     => $u['img'],
            'body'    => $r['body'],
            'type'    => (string) ($r['type'] ?? 'text'),
            'meta'    => (string) ($r['meta'] ?? ''),
            'created' => (int) $r['created'],
            'unread'  => $un[$peer] ?? 0,
            'mine'    => $r['sender'] === $me,
        ];
    }
    return $out;
}

function wx_chat_history(string $me, string $peer, int $limit = 100): array
{
    $st = wx_db()->prepare('SELECT * FROM wx_chat WHERE (sender = ? AND receiver = ?) OR (sender = ? AND receiver = ?) ORDER BY id DESC LIMIT ' . $limit);
    $st->execute([$me, $peer, $peer, $me]);
    $rows = $st->fetchAll();
    return array_reverse($rows);
}

/** 进聊天页把对方的消息标已读；语音除外（语音要真听了才算已读） */
function wx_chat_mark_read(string $me, string $peer): void
{
    $st = wx_db()->prepare("UPDATE wx_chat SET isread = 1 WHERE receiver = ? AND sender = ? AND isread = 0 AND type <> 'voice'");
    $st->execute([$me, $peer]);
}

/** 听了这条语音 → 标已读（红点消失） */
function wx_voice_read(string $me, int $id): bool
{
    if ($me === '' || $id <= 0) {
        return false;
    }
    $st = wx_db()->prepare("UPDATE wx_chat SET isread = 1 WHERE id = ? AND receiver = ? AND type = 'voice' AND isread = 0");
    $st->execute([$id, $me]);
    return true;
}

/** 按昵称或账号找人（加好友用） */
function wx_search_users(string $kw, string $me, int $limit = 20): array
{
    $kw = trim($kw);
    if ($kw === '') {
        return [];
    }
    $like = '%' . $kw . '%';
    $st = wx_db()->prepare('SELECT username, name, img, sign FROM user WHERE (name LIKE ? OR username LIKE ?) AND username <> ? ORDER BY id DESC LIMIT ' . $limit);
    $st->execute([$like, $like, $me]);
    return $st->fetchAll();
}
