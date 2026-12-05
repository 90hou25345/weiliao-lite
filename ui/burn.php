<?php
/* 私聊「消息自焚」（照 Telegram 那套口径）
 *   一个会话一套设置，双方共享；只对开启之后的新消息生效；到期服务器真删。
 *   虚拟主机没有常驻定时器，清理靠访问触发：挂在聊天页 3 秒轮询上，
 *   但内部节流 600 秒一次（不然每 3 秒扫一遍全表，小机器扛不住）。
 *
 *   wx_burn(id, ukey '小|大', ttl 秒, start 开启时刻, setter 谁设的, updated)
 *   ttl = 0 表示关闭
 */

/** 可选的周期（秒 => 文案），0 = 关闭 */
function wx_burn_ttls(): array
{
    return [
        0         => '关闭',
        86400     => '24 小时',
        259200    => '3 天',
        604800    => '7 天',
        2592000   => '30 天',
        15552000  => '180 天',
        31536000  => '365 天',
    ];
}

function wx_burn_label(int $ttl): string
{
    $t = wx_burn_ttls();
    return (string) ($t[$ttl] ?? '关闭');
}

/** 会话短码：两个人不论谁先谁后，算同一个会话 */
function wx_burn_ukey(string $a, string $b): string
{
    return ($a < $b) ? ($a . '|' . $b) : ($b . '|' . $a);
}

function wx_burn_table(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    try {
        wx_db()->exec("CREATE TABLE IF NOT EXISTS wx_burn (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            ukey VARCHAR(140) NOT NULL,
            ttl INT UNSIGNED NOT NULL DEFAULT 0,
            start INT UNSIGNED NOT NULL DEFAULT 0,
            setter VARCHAR(64) NOT NULL DEFAULT '',
            updated INT UNSIGNED NOT NULL DEFAULT 0,
            UNIQUE KEY uq_ukey (ukey)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        @file_put_contents(__DIR__ . '/.ready4', wx_now());
    } catch (Throwable $e) {
        // 没建表权限就静默降级：自焚不可用，聊天照旧
    }
}

/** 读这个会话现在的自焚设置 */
function wx_burn_get(string $me, string $peer): array
{
    wx_burn_table();
    try {
        $st = wx_db()->prepare('SELECT ttl, start, setter FROM wx_burn WHERE ukey = ? LIMIT 1');
        $st->execute([wx_burn_ukey($me, $peer)]);
        $r = $st->fetch();
    } catch (Throwable $e) {
        /* 表不存在（虚拟主机没给建表权限）：标出来，页面上提示去导 wx_burn.sql */
        return ['ttl' => 0, 'start' => 0, 'setter' => '', 'nodb' => true];
    }
    return [
        'ttl'    => (int) ($r['ttl'] ?? 0),
        'start'  => (int) ($r['start'] ?? 0),
        'setter' => (string) ($r['setter'] ?? ''),
    ];
}

/** 设置周期。返回设置后的 ttl；-1 = 周期不支持；-2 = 数据库写不进去 */
function wx_burn_set(string $me, string $peer, int $ttl): int
{
    $all = wx_burn_ttls();
    if (!isset($all[$ttl])) {
        return -1;
    }
    wx_burn_table();
    $ukey = wx_burn_ukey($me, $peer);
    $now  = wx_ts();
    $cur  = wx_burn_get($me, $peer);
    try {
        if ($ttl === 0) {
            /* 关闭：起点一起清掉，下次重开从新时刻算 */
            $st = wx_db()->prepare('UPDATE wx_burn SET ttl = 0, start = 0, setter = ?, updated = ? WHERE ukey = ?');
            $st->execute([$me, $now, $ukey]);
            return 0;
        }
        if ($cur['ttl'] > 0) {
            /* 改周期：起点不重置，还按最初开启那一刻算 */
            $st = wx_db()->prepare('UPDATE wx_burn SET ttl = ?, setter = ?, updated = ? WHERE ukey = ?');
            $st->execute([$ttl, $me, $now, $ukey]);
        } else {
            $st = wx_db()->prepare('INSERT INTO wx_burn (ukey, ttl, start, setter, updated) VALUES (?,?,?,?,?)');
            $st->execute([$ukey, $ttl, $now, $me, $now]);
        }
    } catch (Throwable $e) {
        return -2;
    }
    return $ttl;
}

/** 消息里的上传文件路径（只有 wxi_/wxv_/wxm_/wxf_ 四类才纳管） */
function wx_burn_file(string $body): string
{
    if ($body === '' || strpos($body, 'upload/') === false) {
        return '';
    }
    if (!preg_match('#upload/((?:wxi_|wxv_|wxm_|wxf_)[A-Za-z0-9_\-]+(?:\.[A-Za-z0-9]{1,6})?)#', $body, $m)) {
        return '';
    }
    return __DIR__ . '/../upload/' . $m[1];
}

/**
 * 到期真删。挂到聊天轮询里，内部 10 分钟节流。
 * 用表里 ukey='@gc' 那一行存上次跑的时间（虚拟主机上比写文件稳）。
 * 只删「开启之后发的、且已过期」的消息，历史一条不动。
 */
function wx_burn_gc(): int
{
    wx_burn_table();
    $now = time();
    try {
        $st = wx_db()->prepare('SELECT ttl FROM wx_burn WHERE ukey = ? LIMIT 1');
        $st->execute(['@gc']);
        $r = $st->fetch();
        $last = (int) ($r['ttl'] ?? 0);
        if ($last > 0 && $now - $last < 600) {
            return 0;
        }
        $up = wx_db()->prepare('REPLACE INTO wx_burn (ukey, ttl, start, setter, updated) VALUES (?,?,0,?,?)');
        $up->execute(['@gc', $now, 'gc', $now]);
    } catch (Throwable $e) {
        // 连节流都写不进去就别跑了，免得每 3 秒扫全表
        return 0;
    }

    try {
        $rows = wx_db()->query("SELECT ukey, ttl, start FROM wx_burn WHERE ttl > 0 AND ukey <> '@gc'")->fetchAll();
    } catch (Throwable $e) {
        return 0;
    }
    $ts = wx_ts();
    $n = 0;

    foreach ($rows as $b) {
        $ttl = (int) $b['ttl'];
        if ($ttl <= 0) {
            continue;
        }
        $p = explode('|', (string) $b['ukey']);
        if (count($p) !== 2) {
            continue;
        }
        $u1 = $p[0];
        $u2 = $p[1];
        $start = (int) $b['start'];
        $cut = $ts - $ttl;
        if ($cut <= $start) {
            continue; // 还没到期的
        }
        try {
            $st = wx_db()->prepare(
                'SELECT id, body FROM wx_chat
                 WHERE ((sender = ? AND receiver = ?) OR (sender = ? AND receiver = ?))
                   AND created >= ? AND created < ?
                 LIMIT 400'
            );
            $st->execute([$u1, $u2, $u2, $u1, $start, $cut]);
            $got = $st->fetchAll();
        } catch (Throwable $e) {
            continue;
        }
        if (!$got) {
            continue;
        }
        /* 先把媒体文件干掉，再删行，免得留下孤儿文件占空间 */
        foreach ($got as $g) {
            $f = wx_burn_file((string) $g['body']);
            if ($f !== '' && is_file($f)) {
                @unlink($f);
            }
        }
        $ids = array_map('intval', array_column($got, 'id'));
        try {
            wx_db()->exec('DELETE FROM wx_chat WHERE id IN (' . implode(',', $ids) . ')');
            $n += count($ids);
        } catch (Throwable $e) {
            // 单条失败不影响下一轮
        }
    }
    return $n;
}

/** 会话列表里用的提示（开着就返回一句人话） */
function wx_burn_note(int $ttl): string
{
    if ($ttl <= 0) {
        return '';
    }
    return '消息 ' . wx_burn_label($ttl) . '后自动消失';
}
