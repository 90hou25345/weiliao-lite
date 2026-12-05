<?php
/* 登录 / 注册（写进原站 user 表，密码规则与 api/login.php 一致：md5）
 * 注册开关跟随后台 admin.regqx（-1 = 关闭注册）
 */
declare(strict_types=1);
require __DIR__ . '/ui/inc.php';
require __DIR__ . '/ui/friends.php';
wx_tables();
wx_pagepass_gate();

$err = '';
$tab = (isset($_GET['t']) && $_GET['t'] === 'reg') ? 'reg' : 'login';

function wx_login_success(array $u): void
{
    $upd = wx_db()->prepare('UPDATE user SET logtime = ?, logip = ? WHERE id = ?');
    $upd->execute([wx_now(), wx_ip(), $u['id']]);
    setcookie('username', (string) $u['username'], wx_ts() + 604800, '/');
    setcookie('passid', (string) $u['passid'], wx_ts() + 604800, '/');
    header('Location: ./me.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = (string) ($_POST['act'] ?? 'login');

    if ($act === 'login') {
        $zh = trim((string) ($_POST['zh'] ?? ''));
        $mm = (string) ($_POST['mm'] ?? '');

        if ($zh === '' || $mm === '') {
            $err = '账号和密码都要填';
        } else {
            $st = wx_db()->prepare('SELECT * FROM user WHERE username = ? LIMIT 1');
            $st->execute([$zh]);
            $u = $st->fetch();

            if (!$u) {
                $err = '账号不存在';
            } elseif (!hash_equals((string) $u['password'], md5($mm))) {
                $err = '密码错误';
            } else {
                $banTime = (string) ($u['bantime'] ?? 'false');
                if ((string) $u['ban'] === '-1' && $banTime === 'true') {
                    $err = '这个账号已被永久封禁';
                } elseif ((string) $u['ban'] === '-1' && $banTime !== 'false'
                    && str_replace(['-', ':', ' '], '', $banTime) > date('YmdHi')) {
                    $err = '账号被封禁，解封时间 ' . $banTime;
                } else {
                    wx_login_success($u);
                    exit;
                }
            }
        }
    }

    if ($act === 'reg') {
        $tab = 'reg';
        $zh = trim((string) ($_POST['zh'] ?? ''));
        $mm = (string) ($_POST['mm'] ?? '');
        $nc = trim((string) ($_POST['nc'] ?? ''));

        if (s('regqx') === '-1') {
            $err = '本站已关闭注册';
        } elseif (strlen($zh) < 5 || strlen($zh) > 32) {
            $err = '账号要 5~32 位';
        } elseif (strlen($mm) < 3 || strlen($mm) > 16) {
            $err = '密码要 3~16 位';
        } else {
            $chk = wx_db()->prepare('SELECT id FROM user WHERE username = ? LIMIT 1');
            $chk->execute([$zh]);
            if ($chk->fetch()) {
                $err = '这个账号已经被注册了';
            } else {
                if ($nc === '') {
                    $nc = '用户' . $zh;
                }
                $nc = mb_substr($nc, 0, 24, 'UTF-8');
                $passid = date('YmdHis') . random_int(100000, 999999);
                $ins = wx_db()->prepare('INSERT INTO user (username, password, email, name, img, url, homeimg, sign, essqx, esseam, regtime, regip, logtime, logip, ban, bantime, passid)
                    VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
                $ins->execute([
                    $zh, md5($mm), '', $nc, './assets/img/tx.png', '', '-1', '这里什么都没有哦!',
                    '1', '1', wx_now(), wx_ip(), wx_now(), wx_ip(), '0', 'false', $passid,
                ]);
                $row = ['username' => $zh, 'passid' => $passid, 'id' => wx_db()->lastInsertId()];
                wx_login_success($row);
                exit;
            }
        }
    }
}

wx_page_start($tab === 'reg' ? '注册' : '登录', 'me');
?>
<div style="padding:26px 20px 0">
    <div style="display:flex;gap:22px;justify-content:center;margin-bottom:26px">
        <a href="./login.php" style="font-size:16px;font-weight:<?php echo $tab === 'login' ? '600' : '400'; ?>;color:<?php echo $tab === 'login' ? 'var(--txt)' : 'var(--sub)'; ?>;text-decoration:none">登录</a>
        <a href="./login.php?t=reg" style="font-size:16px;font-weight:<?php echo $tab === 'reg' ? '600' : '400'; ?>;color:<?php echo $tab === 'reg' ? 'var(--txt)' : 'var(--sub)'; ?>;text-decoration:none">注册</a>
    </div>

    <?php if ($err !== ''): ?>
        <div style="background:#FFF0EF;color:#C4382F;font-size:13.5px;padding:10px 12px;border-radius:8px;margin-bottom:12px"><?php echo h($err); ?></div>
    <?php endif; ?>

    <form method="post">
        <input type="hidden" name="act" value="<?php echo $tab === 'reg' ? 'reg' : 'login'; ?>">
        <input name="zh" placeholder="账号" required autocomplete="username"
               style="width:100%;height:46px;border:1px solid var(--line);border-radius:8px;padding:0 12px;font-size:15px;background:var(--card);color:var(--txt);outline:none;margin-bottom:12px">
        <?php if ($tab === 'reg'): ?>
            <input name="nc" placeholder="昵称（不填自动生成）" maxlength="24"
                   style="width:100%;height:46px;border:1px solid var(--line);border-radius:8px;padding:0 12px;font-size:15px;background:var(--card);color:var(--txt);outline:none;margin-bottom:12px">
        <?php endif; ?>
        <input name="mm" type="password" placeholder="密码" required autocomplete="current-password"
               style="width:100%;height:46px;border:1px solid var(--line);border-radius:8px;padding:0 12px;font-size:15px;background:var(--card);color:var(--txt);outline:none">
        <button class="wx-btn" type="submit" style="margin-top:18px;width:100%;height:48px;display:block;font-size:16.5px"><?php echo $tab === 'reg' ? '注册并登录' : '登录'; ?></button>
    </form>

    <div class="wx-note" style="padding:14px 0 0;text-align:center">
        <?php if ($tab === 'reg'): ?>
            注册后自动登录，头像和昵称可以到「个人设置」里改
        <?php else: ?>
            没有账号？<a class="wx-link" href="./login.php?t=reg">注册一个</a>
        <?php endif; ?>
    </div>
    <div style="text-align:center;padding-top:28px"><a class="wx-link" href="./index.php" style="font-size:13px">先随便逛逛</a></div>
</div>
<?php wx_page_end(['tab' => 'me']); ?>
