<?php
/* 后台 · 钱包管理
 *  ① 搜一个人 → 看他余额 → 直接加 / 减（手动调账，留日志）
 *  ② 待处理的提现申请 → 点「已打款」或「拒绝」（拒绝自动把钱退回余额）
 *  ③ 提现规则（费率 / 最低手续费 / 起提门槛 / 每天次数）在这里改，改完前台立刻生效
 */
error_reporting(E_ALL & ~E_NOTICE & ~E_DEPRECATED);
$iteace = "1";
if (is_file("../config.php")) {
    include "../config.php";
}
/* api/wz.php 会把 $username 覆盖成登录账号（L74），DB 凭证必须提前存下来，
 * 否则 PDO 拿账号当库用户，报 1045 */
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

require __DIR__ . '/../ui/wallet.php';

$msg  = '';
$msgT = 'success';

/* ---------------- 提交处理 ---------------- */
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $op = (string) ($_POST['op'] ?? '');

    if ($op === 'cfg') {
        wx_wd_conf_save([
            'rate'      => (float) ($_POST['rate'] ?? 1),
            'min_fee'   => (float) ($_POST['min_fee'] ?? 1),
            'min_money' => (float) ($_POST['min_money'] ?? 100),
            'per_day'   => (int) ($_POST['per_day'] ?? 1),
        ]);
        $msg = '提现规则已保存，前台立刻生效';
    } elseif ($op === 'adj') {
        $auid   = trim((string) ($_POST['uid'] ?? ''));
        $amount = (float) ($_POST['amount'] ?? 0);
        $dir    = ((string) ($_POST['dir'] ?? 'add')) === 'sub' ? 'sub' : 'add';
        $note   = trim((string) ($_POST['note'] ?? ''));
        $fen    = (int) round($amount * 100);
        if ($auid === '' || $fen <= 0) {
            $msg = '账号或金额不对（金额要大于 0）';
            $msgT = 'danger';
        } elseif ($dir === 'add') {
            if (wx_bal_add($auid, $fen)) {
                $msg = '已给「' . $auid . '」加 ¥' . wx_money($fen) . '，现有余额 ¥' . wx_bal_str($auid);
                wx_pay_log('ADMIN adj add uid=' . $auid . ' fen=' . $fen . ' note=' . $note . ' by=' . $user_zh);
            } else {
                $msg = '加钱失败，检查 wx_wallet 表在不在';
                $msgT = 'danger';
            }
        } else {
            if (wx_bal_cut($auid, $fen)) {
                $msg = '已从「' . $auid . '」扣 ¥' . wx_money($fen) . '，剩 ¥' . wx_bal_str($auid);
                wx_pay_log('ADMIN adj sub uid=' . $auid . ' fen=' . $fen . ' note=' . $note . ' by=' . $user_zh);
            } else {
                $msg = '扣不了：余额不足，或者这人的钱包记录还不存在';
                $msgT = 'danger';
            }
        }
    } elseif ($op === 'pass') {
        $no   = trim((string) ($_POST['no'] ?? ''));
        $note = trim((string) ($_POST['note'] ?? ''));
        $msg  = wx_wd_pass($no, $note) ? '已标记打款：' . $no : '标记失败，这条可能已经处理过了';
        if ($msgT === 'success' && strpos($msg, '失败') !== false) {
            $msgT = 'danger';
        }
    } elseif ($op === 'reject') {
        $no   = trim((string) ($_POST['no'] ?? ''));
        $note = trim((string) ($_POST['note'] ?? ''));
        $msg  = wx_wd_reject($no, $note) ? '已拒绝并原路退回余额：' . $no : '拒绝失败，这条可能已经处理过了';
        if ($msgT === 'success' && strpos($msg, '失败') !== false) {
            $msgT = 'danger';
        }
    }
}

/* ---------------- 数据 ---------------- */
$conf = wx_wd_conf();

$kw    = trim((string) ($_GET['kw'] ?? ''));
$users = [];
if ($kw !== '') {
    try {
        $st = wx_db()->prepare('SELECT id, username, name, email, regtime FROM user WHERE username LIKE ? OR name LIKE ? OR email LIKE ? ORDER BY id DESC LIMIT 20');
        $st->execute(['%' . $kw . '%', '%' . $kw . '%', '%' . $kw . '%']);
        $users = $st->fetchAll();
    } catch (Throwable $e) {
        $users = [];
    }
    foreach ($users as $i => $u) {
        $users[$i]['bal'] = wx_bal_fen((string) $u['username']);
    }
}

$wdPend = [];
$wdHist = [];
$wdOk   = wx_wd_tables_ok();
if ($wdOk) {
    try {
        $wdPend = wx_db()->query("SELECT * FROM wx_withdraw WHERE status = 0 ORDER BY id ASC")->fetchAll();
        $wdHist = wx_db()->query("SELECT * FROM wx_withdraw WHERE status <> 0 ORDER BY id DESC LIMIT 30")->fetchAll();
    } catch (Throwable $e) {
        $wdPend = [];
        $wdHist = [];
    }
}

$bx = $wdPend ? array_sum(array_map(function ($r) { return (int) $r['net_fen']; }, $wdPend)) : 0;
?>
<!DOCTYPE html>
<html lang="zh">
<head>
<meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=0, minimal-ui">
<title>钱包管理 - <?php echo $name; ?></title>
<link rel="shortcut icon" type="image/x-icon" href="<?php echo (strpos($icon, "http") !== false) ? $icon : "." . $icon; ?>">
<link rel="stylesheet" type="text/css" href="./assets/css/materialdesignicons.min.css">
<link rel="stylesheet" type="text/css" href="./assets/css/bootstrap.min.css">
<link rel="stylesheet" type="text/css" href="./assets/css/animate.min.css">
<link rel="stylesheet" type="text/css" href="./assets/css/style.min.css">
</head>
<body>
<div id="lyear-preloader" class="loading">
  <div class="ctn-preloader">
    <div class="round_spinner"><div class="spinner"></div>
      <img src="<?php echo (strpos($logo, "http") !== false) ? $logo : "." . $logo; ?>" alt="">
    </div>
  </div>
</div>
<div class="lyear-layout-web">
  <div class="lyear-layout-container">
    <aside class="lyear-layout-sidebar">
      <div id="logo" class="sidebar-header">
        <a href="./index.php"><img src="<?php echo (strpos($logo, "http") !== false) ? $logo : "." . $logo; ?>" title="<?php echo $name; ?>" alt="<?php echo $name; ?>" /></a>
      </div>
      <div class="lyear-layout-sidebar-info lyear-scroll">
        <nav class="sidebar-main">
          <ul class="nav-drawer">
            <li class="nav-item"> <a href="index.php"><i class="mdi mdi-home"></i> <span>后台首页</span></a> </li>
            <li class="nav-item nav-item-has-subnav">
              <a href="javascript:void(0)"><i class="mdi mdi-wan"></i> <span>网站设置</span></a>
              <ul class="nav nav-subnav">
                <li> <a href="./basic.php">基础设置</a> </li>
                <li> <a href="./authority.php">权限设置</a> </li>
                <li> <a href="./imgset.php">图像设置</a> </li>
                <li> <a href="./emailset.php">邮箱配置</a> </li>
                <li> <a href="./payset.php">支付配置</a> </li>
              </ul>
            </li>
            <li class="nav-item nav-item-has-subnav open active">
              <a href="javascript:void(0)"><i class="mdi mdi-account-multiple"></i> <span>用户管理</span></a>
              <ul class="nav nav-subnav">
                <li> <a href="./userlist.php">用户列表</a> </li>
                <li class="active"> <a href="./wallet.php">钱包管理</a> </li>
              </ul>
            </li>
            <li class="nav-item nav-item-has-subnav">
              <a href="javascript:void(0)"><i class="mdi mdi-stamper"></i> <span>审核中心</span></a>
              <ul class="nav nav-subnav">
                <li> <a href="./audites.php">审核文章</a> </li>
                <li> <a href="./auditco.php">审核评论</a> </li>
              </ul>
            </li>
            <li class="nav-item nav-item-has-subnav">
              <a href="javascript:void(0)"><i class="mdi mdi-link"></i> <span>友链管理</span></a>
              <ul class="nav nav-subnav"><li> <a href="./linkset.php">友链列表</a> </li></ul>
            </li>
            <li class="nav-item nav-item-has-subnav">
              <a href="javascript:void(0)"><i class="mdi mdi-folder-open-outline"></i> <span>资源管理</span></a>
              <ul class="nav nav-subnav">
                <li> <a href="./rm.php">资源列表</a> </li>
                <li> <a href="./wxchat.php">私信管理</a> </li>
                <li> <a href="./wxgroup.php">群聊管理</a> </li>
              </ul>
            </li>
          </ul>
        </nav>
        <div class="sidebar-footer">
          <p class="copyright">Copyright &copy; <?php echo date("Y"); ?>. <a target="_blank" href="<?php echo $_SERVER["REQUEST_SCHEME"] . "://" . $_SERVER["HTTP_HOST"]; ?>"><?php echo $glyname; ?></a></p>
        </div>
      </div>
    </aside>

    <header class="lyear-layout-header">
      <nav class="navbar">
        <div class="navbar-left">
          <div class="lyear-aside-toggler">
            <span class="lyear-toggler-bar"></span><span class="lyear-toggler-bar"></span><span class="lyear-toggler-bar"></span>
          </div>
        </div>
        <ul class="navbar-right d-flex align-items-center">
          <li class="dropdown dropdown-profile">
            <a href="javascript:void(0)" data-toggle="dropdown" class="dropdown-toggle">
              <img class="img-avatar img-avatar-48 m-r-10" src="<?php echo (strpos($user_img, "http") !== false) ? $user_img : "." . $user_img; ?>" alt="头像"/>
              <span><?php echo $user_name; ?></span>
            </a>
            <ul class="dropdown-menu dropdown-menu-right">
              <li><a class="dropdown-item" href="../index.php"><i class="mdi mdi-home-export-outline"></i> 回到首页</a></li>
              <li class="dropdown-divider"></li>
              <li><a class="dropdown-item" href="JavaScript:;" onclick="logut()"><i class="mdi mdi-logout-variant"></i> 退出登录</a></li>
            </ul>
          </li>
        </ul>
      </nav>
    </header>

    <main class="lyear-layout-content">
      <div class="container-fluid p-t-15">

        <?php if ($msg !== ''): ?>
        <div class="callout callout-<?php echo $msgT === 'danger' ? 'danger' : 'success'; ?>"><?php echo htmlspecialchars($msg, ENT_QUOTES, 'UTF-8'); ?></div>
        <?php endif; ?>

        <?php if (!$wdOk): ?>
        <div class="callout callout-warning">提现表 <b>wx_withdraw</b> 还没建，先在 phpMyAdmin 执行「钱包建表.sql」里那张表，否则提现申请提交不了。</div>
        <?php endif; ?>

        <!-- ① 搜人调余额 -->
        <div class="row">
          <div class="col-lg-12">
            <div class="card">
              <header class="card-header"><div class="card-title">用户余额 · 手动加款 / 扣款</div></header>
              <div class="card-body">
                <form class="form-inline" method="get" action="./wallet.php" style="margin-bottom:16px">
                  <div class="form-group mr-10" style="margin-right:10px">
                    <input type="text" class="form-control" name="kw" value="<?php echo htmlspecialchars($kw, ENT_QUOTES, 'UTF-8'); ?>"
                           placeholder="账号 / 昵称 / 邮箱" style="width:260px">
                  </div>
                  <button type="submit" class="btn btn-primary"><i class="mdi mdi-magnify"></i> 查这个人</button>
                  <?php if ($kw !== ''): ?>
                  <a class="btn btn-outline-secondary" href="./wallet.php" style="margin-left:6px">清空</a>
                  <?php endif; ?>
                </form>

                <?php if ($kw !== ''): ?>
                  <?php if (!$users): ?>
                  <div class="callout callout-warning">没搜到「<?php echo htmlspecialchars($kw, ENT_QUOTES, 'UTF-8'); ?>」这个人</div>
                  <?php else: ?>
                  <div class="table-responsive">
                  <table class="table table-borderless table-hover">
                    <thead><tr>
                      <th style="width:60px">ID</th><th>账号</th><th>昵称</th><th style="width:120px">余额</th><th>加 / 减</th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($users as $u): ?>
                      <tr>
                        <td><?php echo (int) $u['id']; ?></td>
                        <td><b><?php echo htmlspecialchars((string) $u['username'], ENT_QUOTES, 'UTF-8'); ?></b></td>
                        <td><?php echo htmlspecialchars((string) $u['name'], ENT_QUOTES, 'UTF-8'); ?></td>
                        <td><b style="color:#07C160">¥<?php echo wx_money((int) $u['bal']); ?></b></td>
                        <td>
                          <form method="post" action="./wallet.php?kw=<?php echo urlencode($kw); ?>" style="display:flex;gap:6px;align-items:center;flex-wrap:wrap">
                            <input type="hidden" name="op" value="adj">
                            <input type="hidden" name="uid" value="<?php echo htmlspecialchars((string) $u['username'], ENT_QUOTES, 'UTF-8'); ?>">
                            <input type="number" step="0.01" min="0.01" name="amount" class="form-control" placeholder="金额(元)" style="width:110px" required>
                            <input type="text" name="note" class="form-control" placeholder="备注(可空)" style="width:130px">
                            <button type="submit" name="dir" value="add" class="btn btn-success btn-sm"><i class="mdi mdi-plus"></i> 加</button>
                            <button type="submit" name="dir" value="sub" class="btn btn-danger btn-sm"
                                    onclick="return confirm('确定扣掉这个人的余额？扣错了要手动加回来。')"><i class="mdi mdi-minus"></i> 减</button>
                          </form>
                        </td>
                      </tr>
                    <?php endforeach; ?>
                    </tbody>
                  </table>
                  </div>
                  <div class="text-muted" style="font-size:12px">加减都会写进 <b>upload/wx_pay.log</b>，带上操作人和备注，事后能查。</div>
                  <?php endif; ?>
                <?php else: ?>
                  <div class="text-muted" style="font-size:13px;line-height:1.9">
                    上面搜账号或昵称，就会列出这个人的当前余额，右边可以直接加钱或扣钱。<br>
                    扣钱会先校验余额够不够，不够就扣不动（不会扣成负数）。集市订单的钱是下单就扣、确认收货才给卖家，别手动去动进行中订单的钱。
                  </div>
                <?php endif; ?>
              </div>
            </div>
          </div>
        </div>

        <!-- ② 待处理提现 -->
        <div class="row">
          <div class="col-lg-12">
            <div class="card">
              <header class="card-header">
                <div class="card-title">待处理的提现申请
                  <?php if ($wdPend): ?><span class="badge badge-danger" style="margin-left:8px"><?php echo count($wdPend); ?></span><?php endif; ?>
                </div>
                <ul class="card-actions">
                  <li><span class="text-muted" style="font-size:12.5px">合计要拍 ¥<?php echo wx_money((int) $bx); ?></span></li>
                </ul>
              </header>
              <div class="card-body">
                <?php if (!$wdPend): ?>
                  <div class="text-muted" style="font-size:13px">没有待处理的申请。用户提交后会出现在这里。</div>
                <?php else: ?>
                  <div class="table-responsive">
                  <table class="table table-borderless">
                    <thead><tr>
                      <th>申请时间</th><th>用户</th><th>提现 / 手续费 / 闲鱼挂价</th><th>闲鱼宝贝</th><th>闲鱼账号</th><th>联系方式</th><th style="width:180px">处理</th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($wdPend as $r): ?>
                      <tr>
                        <td style="white-space:nowrap"><?php echo (int) $r['created'] ? date('Y-m-d H:i', (int) $r['created']) : '—'; ?>
                          <div class="text-muted" style="font-size:11px"><?php echo htmlspecialchars((string) $r['no'], ENT_QUOTES, 'UTF-8'); ?></div></td>
                        <td><?php echo htmlspecialchars((string) $r['uid'], ENT_QUOTES, 'UTF-8'); ?>
                          <div class="text-muted" style="font-size:11px">余额 ¥<?php echo wx_bal_str((string) $r['uid']); ?></div></td>
                        <td>
                          <b>¥<?php echo wx_money((int) $r['money_fen']); ?></b>
                          <div class="text-muted" style="font-size:11.5px">手续费 ¥<?php echo wx_money((int) $r['fee_fen']); ?></div>
                          <div style="font-size:12px;color:#FF6B00">闲鱼拍 ¥<?php echo wx_money((int) $r['net_fen']); ?></div>
                        </td>
                        <td style="max-width:220px">
                          <a href="<?php echo htmlspecialchars((string) $r['xy_link'], ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener"
                             style="word-break:break-all;font-size:12px">去拍这个宝贝</a>
                        </td>
                        <td><?php echo htmlspecialchars((string) $r['xy_acc'], ENT_QUOTES, 'UTF-8'); ?></td>
                        <td><?php echo htmlspecialchars((string) $r['contact'], ENT_QUOTES, 'UTF-8'); ?></td>
                        <td>
                          <form method="post" action="./wallet.php" style="display:flex;gap:6px;flex-wrap:wrap">
                            <input type="hidden" name="no" value="<?php echo htmlspecialchars((string) $r['no'], ENT_QUOTES, 'UTF-8'); ?>">
                            <input type="text" name="note" class="form-control" placeholder="备注(可空)" style="width:100px">
                            <button type="submit" name="op" value="pass" class="btn btn-success btn-sm"
                                    onclick="return confirm('确认已经在闲鱼拍下并确认收货了？点了这笔就算结清。')">已打款</button>
                            <button type="submit" name="op" value="reject" class="btn btn-outline-danger btn-sm"
                                    onclick="return confirm('拒绝这单？钱会立刻全额退回他的余额。')">拒绝</button>
                          </form>
                        </td>
                      </tr>
                    <?php endforeach; ?>
                    </tbody>
                  </table>
                  </div>
                  <div class="callout callout-info" style="font-size:12.5px;line-height:1.9;margin-bottom:0">
                    操作顺序：先在闲鱼按「闲鱼拍 ¥xx」拍下并付款 → 让他发货或点无需物流 → 你确认收货 → 回来点「已打款」。<br>
                    他要是挂的宝贝不存在 / 金额对不上 / 明显是来套现的，就点「拒绝」，钱原路回他余额，一分别扣。
                  </div>
                <?php endif; ?>
              </div>
            </div>
          </div>
        </div>

        <!-- ③ 提现规则 -->
        <div class="row">
          <div class="col-lg-6">
            <div class="card">
              <header class="card-header"><div class="card-title">提现规则</div></header>
              <div class="card-body">
                <form method="post" action="./wallet.php">
                  <input type="hidden" name="op" value="cfg">
                  <div class="form-group">
                    <label>手续费率（%）</label>
                    <input type="number" step="0.01" min="0" max="30" name="rate" class="form-control"
                           value="<?php echo htmlspecialchars((string) $conf['rate'], ENT_QUOTES, 'UTF-8'); ?>">
                    <small class="text-muted">按提现金额算，比如 1 就是 1%</small>
                  </div>
                  <div class="form-group">
                    <label>最低手续费（元）</label>
                    <input type="number" step="0.01" min="0" name="min_fee" class="form-control"
                           value="<?php echo htmlspecialchars((string) $conf['min_fee'], ENT_QUOTES, 'UTF-8'); ?>">
                    <small class="text-muted">防止"提 100 扣 1 块"变成"提 100 扣 1 分"</small>
                  </div>
                  <div class="form-group">
                    <label>单笔起提（元）</label>
                    <input type="number" step="0.01" min="1" name="min_money" class="form-control"
                           value="<?php echo htmlspecialchars((string) $conf['min_money'], ENT_QUOTES, 'UTF-8'); ?>">
                    <small class="text-muted">低于这个数不让提交</small>
                  </div>
                  <div class="form-group">
                    <label>每人每天最多几次（0 = 不限）</label>
                    <input type="number" step="1" min="0" max="50" name="per_day" class="form-control"
                           value="<?php echo (int) $conf['per_day']; ?>">
                  </div>
                  <button type="submit" class="btn btn-primary">保存规则</button>
                </form>
              </div>
            </div>
          </div>

          <div class="col-lg-6">
            <div class="card">
              <header class="card-header"><div class="card-title">最近处理过的</div></header>
              <div class="card-body">
                <?php if (!$wdHist): ?>
                  <div class="text-muted" style="font-size:13px">还没有处理过的记录</div>
                <?php else: ?>
                  <div class="table-responsive">
                  <table class="table table-sm table-borderless">
                    <thead><tr><th>时间</th><th>用户</th><th>金额</th><th>状态</th><th>备注</th></tr></thead>
                    <tbody>
                    <?php foreach ($wdHist as $r): $st = (int) $r['status']; ?>
                      <tr>
                        <td style="white-space:nowrap;font-size:12px"><?php echo (int) $r['created'] ? date('m-d H:i', (int) $r['created']) : '—'; ?></td>
                        <td style="font-size:12.5px"><?php echo htmlspecialchars((string) $r['uid'], ENT_QUOTES, 'UTF-8'); ?></td>
                        <td style="font-size:12.5px">¥<?php echo wx_money((int) $r['money_fen']); ?></td>
                        <td style="font-size:12.5px"><span class="badge badge-<?php echo $st === 1 ? 'success' : 'secondary'; ?>"><?php echo $st === 1 ? '已打款' : '已拒绝'; ?></span></td>
                        <td style="font-size:12px;color:#888"><?php echo htmlspecialchars((string) $r['note'], ENT_QUOTES, 'UTF-8'); ?></td>
                      </tr>
                    <?php endforeach; ?>
                    </tbody>
                  </table>
                  </div>
                <?php endif; ?>
              </div>
            </div>
          </div>
        </div>

      </div>
    </main>
  </div>
</div>
<script type="text/javascript" src="./assets/js/jquery.min.js"></script>
<script type="text/javascript" src="./assets/js/popper.min.js"></script>
<script type="text/javascript" src="./assets/js/bootstrap.min.js"></script>
<script type="text/javascript" src="./assets/js/perfect-scrollbar.min.js"></script>
<script type="text/javascript" src="./assets/js/jquery.cookie.min.js"></script>
<script type="text/javascript" src="./assets/js/main.min.js"></script>
</body>
</html>
