<?php
/* 定时清理聊天媒体（给宝塔计划任务用）
 *
 * 用法：计划任务 → 访问 URL，每天跑一次：
 *   https://你的域名/api/cron_clean.php?k=<口令>&day=30
 *
 * 只删 upload 下 wxi_/wxv_/wxm_/wxf_ 开头、且最后修改时间早于 N 天的文件，
 * 老站动态的图片、头像、封面一律不碰。数据库里的聊天记录不删
 * （对应的气泡会显示「内容已被删除」）。口令在 ui/cleankey.php 里。
 */
header('Content-Type: application/json; charset=utf-8');
error_reporting(E_ALL & ~E_NOTICE & ~E_DEPRECATED);

@include __DIR__ . '/../ui/cleankey.php';

$key = defined('WX_CLEAN_KEY') ? (string) WX_CLEAN_KEY : '';
$got = isset($_GET['k']) ? (string) $_GET['k'] : '';

if ($key === '' || $got === '' || !hash_equals($key, $got)) {
	http_response_code(403);
	echo json_encode(['ok' => false, 'err' => 'token 不对'], JSON_UNESCAPED_UNICODE);
	exit;
}

$days = isset($_GET['day']) ? (int) $_GET['day'] : 30;
if ($days < 1) {
	$days = 30;
}
if ($days > 3650) {
	$days = 3650;
}

$dir = realpath(__DIR__ . '/../upload');
if (!$dir) {
	echo json_encode(['ok' => false, 'err' => 'upload 目录不存在'], JSON_UNESCAPED_UNICODE);
	exit;
}

$limit = time() - $days * 86400;
$cnt = 0;
$free = 0;
$fail = 0;

foreach ((array) glob($dir . '/wxi_*') as $f) { wx_clean_try($f, $limit, $cnt, $free, $fail); }
foreach ((array) glob($dir . '/wxv_*') as $f) { wx_clean_try($f, $limit, $cnt, $free, $fail); }
foreach ((array) glob($dir . '/wxm_*') as $f) { wx_clean_try($f, $limit, $cnt, $free, $fail); }
foreach ((array) glob($dir . '/wxf_*') as $f) { wx_clean_try($f, $limit, $cnt, $free, $fail); }

function wx_clean_try($f, $limit, &$cnt, &$free, &$fail)
{
	if (!is_file($f)) {
		return;
	}
	$mt = @filemtime($f);
	if ($mt === false || $mt >= $limit) {
		return;
	}
	$sz = (int) @filesize($f);
	if (@unlink($f)) {
		$cnt++;
		$free += $sz;
	} else {
		$fail++;
	}
}

echo json_encode([
	'ok'      => true,
	'days'    => $days,
	'deleted' => $cnt,
	'freed'   => $free,
	'failed'  => $fail,
], JSON_UNESCAPED_UNICODE);
