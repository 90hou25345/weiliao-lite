<?php

//decode by nige112
$iteace = "1";
if (is_file("../config.php")) {
	include "../config.php";
}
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
require __DIR__ . '/../ui/pay.php';
$P = wx_pay_cfg();
?><!DOCTYPE html>
<html lang="zh">
<head>
<meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
<meta http-equiv="X-UA-Compatible" content="IE=edge">
<meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=0, minimal-ui">
<meta name="keywords" content="<?php echo $name;?>">
<meta name="description" content="<?php echo $name . " ," . $subtitle;?>">
<meta name="author" content="<?php echo $name;?>">
<title>支付配置 - <?php echo $name;?></title>
<link rel="shortcut icon" type="image/x-icon" href="<?php 
if (strpos($icon, "http") !== false) {
	echo $icon;
} else {
	echo "." . $icon;
}
?>">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-touch-fullscreen" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<meta name="format-detection" content="telephone=no">
<meta http-equiv="x-rim-auto-match" content="none">
<link rel="stylesheet" type="text/css" href="./assets/css/materialdesignicons.min.css">
<link rel="stylesheet" type="text/css" href="./assets/css/bootstrap.min.css">
<link rel="stylesheet" type="text/css" href="./assets/css/animate.min.css">
<link rel="stylesheet" type="text/css" href="./assets/css/style.min.css">
</head>

<body>
<!--页面loading-->
<div id="lyear-preloader" class="loading">
  <div class="ctn-preloader">
    <div class="round_spinner">
      <div class="spinner"></div>
      <img src="<?php 
if (strpos($logo, "http") !== false) {
	echo $logo;
} else {
	echo "." . $logo;
}
?>" alt="">
    </div>
  </div>
</div>
<!--页面loading end-->
<div class="lyear-layout-web">
  <div class="lyear-layout-container">
    <!--左侧导航-->
    <aside class="lyear-layout-sidebar">
      
      <!-- logo -->
      <div id="logo" class="sidebar-header">
        <a href="./index.php"><img src="<?php 
if (strpos($logo, "http") !== false) {
	echo $logo;
} else {
	echo "." . $logo;
}
?>" title="<?php echo $name;?>" alt="<?php echo $name;?>" /></a>
      </div>
      <div class="lyear-layout-sidebar-info lyear-scroll"> 
        
        <nav class="sidebar-main">
          <ul class="nav-drawer">
            <li class="nav-item"> <a href="index.php"><i class="mdi mdi-home"></i> <span>后台首页</span></a> </li>
            <li class="nav-item nav-item-has-subnav open active">
              <a href="javascript:void(0)"><i class="mdi mdi-wan"></i> <span>网站设置</span></a>
              <ul class="nav nav-subnav">
                <li> <a href="./basic.php">基础设置</a> </li>
                <li> <a href="./authority.php">权限设置</a> </li>
                <li> <a href="./imgset.php">图像设置</a> </li>
                <li> <a href="./emailset.php">邮箱配置</a> </li>
                <li class="active"> <a href="./payset.php">支付配置</a> </li>
              </ul>
            </li>
            <li class="nav-item nav-item-has-subnav">
              <a href="javascript:void(0)"><i class="mdi mdi-account-multiple"></i> <span>用户管理</span></a>
              <ul class="nav nav-subnav">
                <li> <a href="./userlist.php">用户列表</a> </li>
              </ul>
            </li>
            <li class="nav-item nav-item-has-subnav">
              <a href="javascript:void(0)"><i class="mdi mdi-stamper"></i> <span>审核中心</span>
              <?php 
$Query = "Select count(*) as AllNum from essay WHERE ptpaud='0'";
$aes = mysqli_query($conn, $Query);
$escount = mysqli_fetch_assoc($aes);
$essl = $escount["AllNum"];
$Query = "Select count(*) as AllNum from comm WHERE comaud='0'";
$aco = mysqli_query($conn, $Query);
$cocount = mysqli_fetch_assoc($aco);
$cosl = $cocount["AllNum"];
$dshzl = $essl + $cosl;
echo "              ";
if ($dshzl != 0 && $dshzl != "") {
	echo "<span class=\"badge badge-danger\" style=\"margin-left: 10px;\">" . $dshzl . "</span>";
}
?>              </a>
              <ul class="nav nav-subnav">
                <li> <a href="./audites.php">审核文章<?php 
if ($essl != 0 && $essl != "") {
	echo "<span class=\"badge badge-danger\" style=\"margin-left: 10px;\">" . $essl . "</span>";
}
?></a></li>
                <li> <a href="./auditco.php">审核评论<?php 
if ($cosl != 0 && $cosl != "") {
	echo "<span class=\"badge badge-danger\" style=\"margin-left: 10px;\">" . $cosl . "</span>";
}
?></a></li>
              </ul>
            </li>
            <li class="nav-item nav-item-has-subnav">
              <a href="javascript:void(0)"><i class="mdi mdi-link"></i> <span>友链管理</span></a>
              <ul class="nav nav-subnav">
                    <li> <a href="./linkset.php">友链列表</a> </li>
              </ul>
            </li>
            <li class="nav-item nav-item-has-subnav">
              <a href="javascript:void(0)"><i class="mdi mdi-folder-open-outline"></i> <span>资源管理</span></a>
              <ul class="nav nav-subnav">
                <li> <a href="./rm.php">资源列表</a> </li>
                <!--li> <a href="./rmnew.php">新增资源</a> </li-->
              </ul>
            </li>
          </ul>
        </nav>
        
        <div class="sidebar-footer">
          <p class="copyright">Copyright &copy; <?php echo date("Y");?>. <a target="_blank" href="<?php echo $_SERVER["REQUEST_SCHEME"] . "://" . $_SERVER["HTTP_HOST"];?>"><?php echo $glyname;?></a> All rights reserved.</p>
        </div>
      </div>
      
    </aside>
    <!--End 左侧导航-->
    
    <!--头部信息-->
    <header class="lyear-layout-header">
      
      <nav class="navbar">
      
        <div class="navbar-left">
          <div class="lyear-aside-toggler">
            <span class="lyear-toggler-bar"></span>
            <span class="lyear-toggler-bar"></span>
            <span class="lyear-toggler-bar"></span>
          </div>
        </div>
        
        <ul class="navbar-right d-flex align-items-center">
            <li onclick='window.location.href = "../edit.php"'>
                <span class="icon-item"><i class="mdi mdi-pencil-box-outline"></i></span>
		    </li>
          <!--切换主题配色-->
		  <li class="dropdown dropdown-skin">
		    <span data-toggle="dropdown" class="icon-item"><i class="mdi mdi-palette"></i></span>
			<ul class="dropdown-menu dropdown-menu-right" data-stopPropagation="true">
              <li class="drop-title"><p>主题</p></li>
              <li class="drop-skin-li clearfix">
                <span class="inverse">
                  <input type="radio" name="site_theme" value="default" id="site_theme_1" checked>
                  <label for="site_theme_1"></label>
                </span>
                <span>
                  <input type="radio" name="site_theme" value="dark" id="site_theme_2">
                  <label for="site_theme_2"></label>
                </span>
                <span>
                  <input type="radio" name="site_theme" value="translucent" id="site_theme_3">
                  <label for="site_theme_3"></label>
                </span>
              </li>
			  <li class="drop-title"><p>LOGO</p></li>
			  <li class="drop-skin-li clearfix">
                <span class="inverse">
                  <input type="radio" name="logo_bg" value="default" id="logo_bg_1" checked>
                  <label for="logo_bg_1"></label>
                </span>
                <span>
                  <input type="radio" name="logo_bg" value="color_2" id="logo_bg_2">
                  <label for="logo_bg_2"></label>
                </span>
                <span>
                  <input type="radio" name="logo_bg" value="color_3" id="logo_bg_3">
                  <label for="logo_bg_3"></label>
                </span>
                <span>
                  <input type="radio" name="logo_bg" value="color_4" id="logo_bg_4">
                  <label for="logo_bg_4"></label>
                </span>
                <span>
                  <input type="radio" name="logo_bg" value="color_5" id="logo_bg_5">
                  <label for="logo_bg_5"></label>
                </span>
                <span>
                  <input type="radio" name="logo_bg" value="color_6" id="logo_bg_6">
                  <label for="logo_bg_6"></label>
                </span>
                <span>
                  <input type="radio" name="logo_bg" value="color_7" id="logo_bg_7">
                  <label for="logo_bg_7"></label>
                </span>
                <span>
                  <input type="radio" name="logo_bg" value="color_8" id="logo_bg_8">
                  <label for="logo_bg_8"></label>
                </span>
			  </li>
			  <li class="drop-title"><p>头部</p></li>
			  <li class="drop-skin-li clearfix">
                <span class="inverse">
                  <input type="radio" name="header_bg" value="default" id="header_bg_1" checked>
                  <label for="header_bg_1"></label>                      
                </span>                                                    
                <span>                                                     
                  <input type="radio" name="header_bg" value="color_2" id="header_bg_2">
                  <label for="header_bg_2"></label>                      
                </span>                                                    
                <span>                                                     
                  <input type="radio" name="header_bg" value="color_3" id="header_bg_3">
                  <label for="header_bg_3"></label>
                </span>
                <span>
                  <input type="radio" name="header_bg" value="color_4" id="header_bg_4">
                  <label for="header_bg_4"></label>                      
                </span>                                                    
                <span>                                                     
                  <input type="radio" name="header_bg" value="color_5" id="header_bg_5">
                  <label for="header_bg_5"></label>                      
                </span>                                                    
                <span>                                                     
                  <input type="radio" name="header_bg" value="color_6" id="header_bg_6">
                  <label for="header_bg_6"></label>                      
                </span>                                                    
                <span>                                                     
                  <input type="radio" name="header_bg" value="color_7" id="header_bg_7">
                  <label for="header_bg_7"></label>
                </span>
                <span>
                  <input type="radio" name="header_bg" value="color_8" id="header_bg_8">
                  <label for="header_bg_8"></label>
                </span>
				</li>
			  <li class="drop-title"><p>侧边栏</p></li>
			  <li class="drop-skin-li clearfix">
                <span class="inverse">
                  <input type="radio" name="sidebar_bg" value="default" id="sidebar_bg_1" checked>
                  <label for="sidebar_bg_1"></label>
                </span>
                <span>
                  <input type="radio" name="sidebar_bg" value="color_2" id="sidebar_bg_2">
                  <label for="sidebar_bg_2"></label>
                </span>
                <span>
                  <input type="radio" name="sidebar_bg" value="color_3" id="sidebar_bg_3">
                  <label for="sidebar_bg_3"></label>
                </span>
                <span>
                  <input type="radio" name="sidebar_bg" value="color_4" id="sidebar_bg_4">
                  <label for="sidebar_bg_4"></label>
                </span>
                <span>
                  <input type="radio" name="sidebar_bg" value="color_5" id="sidebar_bg_5">
                  <label for="sidebar_bg_5"></label>
                </span>
                <span>
                  <input type="radio" name="sidebar_bg" value="color_6" id="sidebar_bg_6">
                  <label for="sidebar_bg_6"></label>
                </span>
                <span>
                  <input type="radio" name="sidebar_bg" value="color_7" id="sidebar_bg_7">
                  <label for="sidebar_bg_7"></label>
                </span>
                <span>
                  <input type="radio" name="sidebar_bg" value="color_8" id="sidebar_bg_8">
                  <label for="sidebar_bg_8"></label>
                </span>
			  </li>
		    </ul>
		  </li>
          <!--切换主题配色-->
          <li class="dropdown dropdown-profile">
            <a href="javascript:void(0)" data-toggle="dropdown" class="dropdown-toggle">
              <img class="img-avatar img-avatar-48 m-r-10" src="<?php 
if (strpos($user_img, "http") !== false) {
	echo $user_img;
} else {
	echo "." . $user_img;
}
?>" alt="头像" />
              <span><?php echo $user_name;?></span>
            </a>
            <ul class="dropdown-menu dropdown-menu-right">
              <li>
                <a class="dropdown-item" href="../index.php"><i class="mdi mdi-home-export-outline"></i> 回到首页</a>
              </li>
              <li class="dropdown-divider"></li>
              <li>
                <a class="dropdown-item" href="JavaScript:;" onclick="logut()"><i class="mdi mdi-logout-variant"></i> 退出登录</a>
              </li>
            </ul>
          </li>
        </ul>
        
      </nav>
      
    </header>
    <!--End 头部信息-->
    
    <!--页面主要内容-->
    <main class="lyear-layout-content">
      
      <div class="container-fluid p-t-15">
        
        <div class="row">
          <div class="col-lg-12">
            <div class="card">
                            <header class="card-header"><div class="card-title">支付配置</div></header>
              <div class="card-body">

                <?php $payRoot = ((isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost'); ?>
                <div class="alert alert-info" role="alert" style="margin-bottom:16px;line-height:1.9">
                  系统目前只支持对接易支付。把下面两个地址填到易支付商户后台的回调设置里：<br>
                  异步通知：<code><?php echo htmlspecialchars($payRoot . '/pay_notify.php', ENT_QUOTES, 'UTF-8'); ?></code><br>
                  同步返回：<code><?php echo htmlspecialchars($payRoot . '/pay_return.php', ENT_QUOTES, 'UTF-8'); ?></code>
                </div>

                <form class="form-horizontal" action="./api/payset.php" method="post">
                  <div class="form-group">
                    <label>支付类型</label>
                    <select class="form-control" id="type" name="yzf_type" style="max-width:300px">
                      <option value="0" <?php if ((int) $P['yzf_type'] === 0) { echo 'selected'; } ?>>易支付接口</option>
                    </select>
                  </div>

                  <div id="zf1">
                    <div class="form-group">
                      <label>支付ID</label>
                      <input type="text" class="form-control" name="yzf_id" value="<?php echo htmlspecialchars((string) $P['yzf_id'], ENT_QUOTES, 'UTF-8'); ?>" placeholder="请输入易支付ID">
                    </div>
                    <div class="form-group">
                      <label>支付KEY</label>
                      <input type="text" class="form-control" name="yzf_key" value="<?php echo htmlspecialchars((string) $P['yzf_key'], ENT_QUOTES, 'UTF-8'); ?>" placeholder="请输入易支付KEY">
                    </div>
                    <div class="form-group">
                      <label>支付网关</label>
                      <input type="text" class="form-control" name="yzf_url" value="<?php echo htmlspecialchars((string) $P['yzf_url'], ENT_QUOTES, 'UTF-8'); ?>" placeholder="请输入易支付API">
                    </div>
                  </div>

                  <div id="zf2" style="display:none">
                    <div class="form-group">
                      <label>提现支付宝帐号</label>
                      <input type="text" class="form-control" name="tx_zh" value="<?php echo htmlspecialchars((string) $P['tx_zh'], ENT_QUOTES, 'UTF-8'); ?>" placeholder="请输入提现支付宝帐号">
                    </div>
                    <div class="form-group">
                      <label>支付宝账号实名</label>
                      <input type="text" class="form-control" name="tx_sm" value="<?php echo htmlspecialchars((string) $P['tx_sm'], ENT_QUOTES, 'UTF-8'); ?>" placeholder="请输入支付宝账号实名">
                    </div>
                  </div>

                  <div id="zf3" style="display:none">
                    <div class="form-group">
                      <label>收钱吧（码支付）ID</label>
                      <input type="text" class="form-control" name="mzf_id" value="<?php echo htmlspecialchars((string) $P['mzf_id'], ENT_QUOTES, 'UTF-8'); ?>" placeholder="码支付ID">
                    </div>
                    <div class="form-group">
                      <label>收钱吧（码支付）秘钥</label>
                      <input type="text" class="form-control" name="mzf_key" value="<?php echo htmlspecialchars((string) $P['mzf_key'], ENT_QUOTES, 'UTF-8'); ?>" placeholder="码支付秘钥">
                    </div>
                  </div>

                  <div class="form-group">
                    <label>支付宝支付</label>
                    <div class="custom-control custom-switch">
                      <input type="checkbox" class="custom-control-input" id="sw_zfb" name="zfb_zf" value="1" <?php if ((int) $P['zfb_zf'] === 0) { echo 'checked'; } ?>>
                      <label class="custom-control-label" for="sw_zfb">开关（亮着就是能用）</label>
                    </div>
                  </div>
                  <div class="form-group">
                    <label>收钱吧支付</label>
                    <div class="custom-control custom-switch">
                      <input type="checkbox" class="custom-control-input" id="sw_qq" name="qq_zf" value="1" <?php if ((int) $P['qq_zf'] === 0) { echo 'checked'; } ?>>
                      <label class="custom-control-label" for="sw_qq">开关（亮着就是能用，下单通道名 sqbpay）</label>
                    </div>
                  </div>
                  <div class="form-group">
                    <label>微信扫码支付</label>
                    <div class="custom-control custom-switch">
                      <input type="checkbox" class="custom-control-input" id="sw_wx" name="wx_zf" value="1" <?php if ((int) $P['wx_zf'] === 0) { echo 'checked'; } ?>>
                      <label class="custom-control-label" for="sw_wx">开关（亮着就是能用）</label>
                    </div>
                  </div>

                  <hr>
                  <div class="form-group">
                    <label>USDT支付</label>
                    <div class="custom-control custom-switch">
                      <input type="checkbox" class="custom-control-input" id="sw_usdt" name="usdt_open" value="1" <?php if ((int) $P['usdt_open'] === 0) { echo 'checked'; } ?>>
                      <label class="custom-control-label" for="sw_usdt">USDT(TRC20) 通道，需自行部署 epusdt 网关</label>
                    </div>
                  </div>
                  <div class="form-group">
                    <label>USDT网关</label>
                    <input type="text" class="form-control" name="usdt_apiurl" value="<?php echo htmlspecialchars((string) $P['usdt_apiurl'], ENT_QUOTES, 'UTF-8'); ?>" placeholder="如 http://你的网关域名/api/v1/order/create-transaction">
                  </div>
                  <div class="form-group">
                    <label>USDT Token</label>
                    <input type="text" class="form-control" name="usdt_apitoken" value="<?php echo htmlspecialchars((string) $P['usdt_apitoken'], ENT_QUOTES, 'UTF-8'); ?>" placeholder="epusdt 后台生成的 API Token">
                  </div>

                  <input type="hidden" value="payset" name="lx">
                  <button type="submit" class="btn btn-primary">保 存</button>
                  <a class="btn btn-success" href="./paytest.php">测试下单</a>
                </form>                
              </div>
            </div>
            
            
            
          </div>
        </div>

          
        
        
        
        
      </div>
      
    </main>
    <!--End 页面主要内容-->
  </div>
</div>

<script type="text/javascript" src="./assets/js/jquery.min.js"></script>
<script type="text/javascript" src="./assets/js/popper.min.js"></script>
<script type="text/javascript" src="./assets/js/bootstrap.min.js"></script>
<script type="text/javascript" src="./assets/js/perfect-scrollbar.min.js"></script>
<script type="text/javascript" src="./assets/js/jquery.cookie.min.js"></script>
<script type="text/javascript" src="./assets/js/main.min.js"></script>
<script type="text/javascript" src="./assets/js/Chart.min.js"></script>
</body>
</html>



