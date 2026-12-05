<?php

//decode by 敏感又自卑
$file = "ins.bak";
if (file_exists($file)) {
	?>你已经安装过了!若您是首次使用请先进行安装,删除文件夹 <span style="color: red;">[install/]</span> 下的 <span style="color: red;">[ins.bak]</span> 文件后进行安装。<?php 
	exit;
}
$iteace = 2;
if (is_file("../config.php")) {
	include "../config.php";
}
?><!DOCTYPE html>
<html lang="zh">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no" />
<title>安装程序 - Lan - 更简洁，更优雅</title>
<link rel="icon" href="../assets/img/favicon.png" type="image/ico">
<meta name="keywords" content="安装程序 - Lan - 更简洁，更优雅">
<meta name="description" content="安装程序 - Lan - 更简洁，更优雅">
<meta name="author" content="yinqi">
<link href="../admin/assets/css/bootstrap.min.css" rel="stylesheet">
<link href="../admin/assets/css/materialdesignicons.min.css" rel="stylesheet">
<link href="../admin/assets/css/style.min.css" rel="stylesheet">
</head>
<body>
<div class="lyear-layout-web">
  <div class="lyear-layout-container">
    <!--页面主要内容-->
    <main class="lyear-layout-content">
      <div class="container-fluid">
        <div class="row">
          <div class="col-md-10">
            <div class="card">
              <div class="card-header"><h4>Lan 安装程序</h4></div>
              <div class="card-body">

                <div class="callout callout-info" style="font-size:13px;line-height:1.9;margin-bottom:18px">
                  <b>安装前先确认三件事：</b><br>
                  1. 数据库已经建好一个<b>空库</b>（程序不会替你建库），记下库名、账号、密码；<br>
                  2. 服务器 PHP 版本 <b>7.4 或以上</b>，当前是 <b><?php echo PHP_VERSION; ?></b>
                     <?php if (version_compare(PHP_VERSION, '7.4.0', '<')): ?>
                       <span style="color:#c62828">（版本偏低，可能跑不起来）</span>
                     <?php endif; ?>；<br>
                  3. 网站根目录<b>可写</b>（安装要生成 config.php）。<br>
                  点「安装」会一次建好 <b>22 张表</b>（博客 + 好友私信 + 群聊 + 钱包 + 集市 + 提现），不用再手动导 SQL。
                </div>

                <form class="form-horizontal" action="install.php" method="post" enctype="multipart/form-data">
                  <div class="form-group">
                    <label class="col-xs-12" for="example-text-input">数据库地址</label>
                    <div class="col-xs-12">
                      <input class="form-control" type="text" id="example-text-input" name="servername" placeholder="一般是 localhost" value="localhost" required="required">
                    </div>
                  </div>
                  <div class="form-group">
                    <label class="col-xs-12" for="example-text-input">数据库名</label>
                    <div class="col-xs-12">
                      <input class="form-control" type="text" id="example-text-input" name="dbname" placeholder="宝塔里看到的库名" required="required">
                    </div>
                  </div>
                  <div class="form-group">
                    <label class="col-xs-12" for="example-text-input">数据库账号</label>
                    <div class="col-xs-12">
                      <input class="form-control" type="text" id="example-text-input" name="username" placeholder="" required="required">
                    </div>
                  </div>
                  <div class="form-group">
                    <label class="col-xs-12" for="example-text-input">数据库密码</label>
                    <div class="col-xs-12">
                      <input class="form-control" type="text" id="example-text-input" name="password" placeholder="" required="required">
                    </div>
                  </div>
                  <div class="form-group">
                    <label class="col-xs-12" for="example-disabled-input">设置管理员账号</label>
                    <div class="col-xs-12">
                      <input class="form-control" type="text" id="example-disabled-input" name="admin" placeholder="5-32 位，只能用字母/数字/下划线，例 admin123" required="required" minlength="5" maxlength="32" onKeyUp="value=value.replace(/[^A-Za-z0-9_]/g,'')">
                    </div>
                    <div class="col-xs-12">
                      <small class="text-muted">密码不用填 —— 安装时会随机生成 12 位，装完在结果页显示一次，登录后请立刻改。</small>
                    </div>
                  </div>
                  <div class="form-group">
                    <div class="col-xs-12">
                      <button class="btn btn-primary" type="submit">安装</button>
                    </div>
                  </div>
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
</body>
</html>