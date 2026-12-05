<?php
declare(strict_types=1);

/* 服务器时间校准（仅管理员可进）
 * 这台虚拟主机的系统时钟不准，PHP 改不了系统时间，所以把「补偿秒数」写进
 * ui/timefix.dat，前台所有时间走 wx_ts()。打开本页点一下按钮即可按手机的
 * 真实时间重新校准；服务器时钟修好后点「清零」即可。
 */

include __DIR__ . '/../config.php';
include __DIR__ . '/../api/wz.php';

if ((int) $userdlzt === 0) {
    header('location: ../login.php');
    exit;
}
if ((string) $user_zh !== (string) $glyadmin) {
    exit('没有权限');
}
if ((string) $user_passid !== (string) $passid) {
    exit('账号信息异常，请重新登录');
}

$fixFile = __DIR__ . '/timefix.dat';
$msg     = '';
$msgType  = 'ok';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ((string) ($_POST['reset'] ?? '') === '1') {
        @file_put_contents($fixFile, '0');
        $msg = '已清零，恢复按服务器时间走';
    } else {
        $mine = (int) ($_POST['mine'] ?? 0);
        if ($mine > 1000000000 && $mine < 4000000000) {
            $off = $mine - time();
            if (abs($off) <= 31622400) { // 与 inc.php 阈值一致：366 天
                if (@file_put_contents($fixFile, (string) $off) !== false) {
                    $msg = '校准完成，补偿 ' . $off . ' 秒';
                } else {
                    $msg = '写入失败，ui 目录不可写';
                    $msgType = 'err';
                }
            } else {
                $msg = '和手机时间差了约 ' . round(abs($off) / 31536000, 1)
                     . ' 年，超出本程序能补偿的范围（上限 366 天）。这种机器只能让主机商把系统时间改对。';
                $msgType = 'err';
            }
        } else {
            $msg = '没拿到手机时间，再点一次';
            $msgType = 'err';
        }
    }
}

$off       = 0;
$ignored   = '';
if (is_file($fixFile)) {
    $rawOff = trim((string) @file_get_contents($fixFile));
    if ($rawOff !== '' && preg_match('/^-?\d{1,12}$/', $rawOff)) {
        $v = (int) $rawOff;
        if (abs($v) <= 31622400) { // 与 inc.php 的阈值一致：366 天
            $off = $v;
        } else {
            $ignored = '文件里是 ' . $v . ' 秒（约 ' . round(abs($v) / 31536000, 1) . ' 年），超过 366 天安全阈值，已按 0 处理。多半是旧主机的补正文件被拷到了时间正常的新主机，点下面「清零」即可。';
        }
    }
}
$serverNow = date('Y-m-d H:i:s');
$fixedNow  = date('Y-m-d H:i:s', time() + $off);
$gapDays   = round(abs($off) / 86400, 1);
$usable    = is_writable(__DIR__) || is_file($fixFile) && is_writable($fixFile);
?>
<!doctype html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<title>服务器时间校准</title>
<style>
    body{margin:0;padding:20px 14px 40px;background:#f3f4f6;color:#111;
         font:15px/1.7 -apple-system,BlinkMacSystemFont,"PingFang SC","Microsoft YaHei",sans-serif}
    .box{max-width:560px;margin:0 auto}
    .card{background:#fff;border-radius:14px;padding:16px 16px 18px;margin-bottom:14px;
          box-shadow:0 1px 2px rgba(0,0,0,.04)}
    h1{font-size:18px;margin:0 0 4px}
    .sub{color:#888;font-size:13px}
    dl{margin:12px 0 0;font-size:14px}
    dt{color:#888;font-size:12.5px;margin-top:10px}
    dd{margin:2px 0 0;font-variant-numeric:tabular-nums;word-break:break-all}
    .warn{color:#b45309;background:#fffbeb;border:1px solid #fde68a;border-radius:10px;
          padding:10px 12px;font-size:13px;line-height:1.6;margin-top:12px}
    .ok{color:#065f46;background:#ecfdf5;border:1px solid #a7f3d0;border-radius:10px;
        padding:10px 12px;font-size:13.5px;margin-bottom:14px}
    .err{color:#b91c1c;background:#fef2f2;border:1px solid #fecaca;border-radius:10px;
         padding:10px 12px;font-size:13.5px;margin-bottom:14px}
    button{appearance:none;border:0;border-radius:10px;padding:12px 16px;font-size:15px;
           background:#16B364;color:#fff;font-weight:600;width:100%;margin-top:10px}
    button.ghost{background:#fff;color:#666;border:1px solid #e5e7eb;font-weight:400}
    a{color:#16B364;text-decoration:none;font-size:13.5px}
</style>
</head>
<body>
<div class="box">
  <div class="card">
    <h1>服务器时间校准</h1>
    <p class="sub">只有当这台主机的系统时钟不准时才需要动它。服务器时间正常，这里保持 0 就对了。</p>

    <?php if ($msg !== ''): ?>
      <div class="<?php echo $msgType === 'err' ? 'err' : 'ok'; ?>"><?php echo htmlspecialchars($msg, ENT_QUOTES, 'UTF-8'); ?></div>
    <?php endif; ?>

    <?php if ($ignored !== ''): ?>
      <div class="warn"><?php echo htmlspecialchars($ignored, ENT_QUOTES, 'UTF-8'); ?></div>
    <?php endif; ?>

    <dl>
      <dt>服务器原始时间</dt>
      <dd><?php echo htmlspecialchars($serverNow, ENT_QUOTES, 'UTF-8'); ?></dd>
      <dt>当前补偿</dt>
      <dd><?php echo (int) $off; ?> 秒（约 <?php echo $gapDays; ?> 天）</dd>
      <dt>补偿后（前台看到的时间）</dt>
      <dd><b><?php echo htmlspecialchars($fixedNow, ENT_QUOTES, 'UTF-8'); ?></b></dd>
    </dl>

    <?php if (!$usable): ?>
      <div class="warn">ui 目录不可写，校准结果存不下来。请在宝塔里把 ui 目录权限调到可写，或用文件管理器手动改 ui/timefix.dat。</div>
    <?php endif; ?>

    <form method="post" id="calForm">
      <input type="hidden" name="mine" id="mine" value="">
      <button type="submit">用这台手机的当前时间校准</button>
    </form>
    <form method="post">
      <input type="hidden" name="reset" value="1">
      <button type="submit" class="ghost">清零（服务器时间已正常时用）</button>
    </form>

    <div class="warn">
      校准只影响本程序页面上的时间显示和新消息的记时。原站的发现页/发布页是别人写的，时间仍按服务器走；
      证书自动续签也不受此影响，那个必须由主机那边把系统时间改对。
    </div>
  </div>
  <a href="../msg.php">← 回消息</a>
</div>
<script>
    document.getElementById('calForm').addEventListener('submit', function () {
        document.getElementById('mine').value = Math.round(Date.now() / 1000);
    });
</script>
</body>
</html>
