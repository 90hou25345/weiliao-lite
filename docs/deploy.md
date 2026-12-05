# 部署指南

## 零、共享虚拟主机（无 SSH，最常见）

适用：cPanel / DirectAdmin / 宝塔共享主机 / 阿里云·腾讯云虚拟主机。只要面板给 **PHP 7.4+** 和 **MySQL** 就能装，全程不需要命令行。

### 1. 上传代码

FTP 连上去，把仓库全部文件传到 `public_html`（或 `wwwroot` / `htdocs`），确认 `index.php` 就在根层，不是多套一层文件夹。

### 2. 建库并导入

1. 主机面板 → MySQL 数据库 → 新建库，记下**库名、用户名、密码、地址**（多数是 `localhost`）。
2. 打开 phpMyAdmin → 左侧选中该库 → 顶部「导入」→ 选择 `install/schema.sql` → 执行。
3. 成功后会看到 **23 张表**。

### 3. 写 config.php

网站根目录新建 `config.php`，内容就 5 行：

```php
<?php
$servername = "localhost";   //数据库地址
$username   = "你的库用户名";  //数据库账号
$password   = "你的库密码";    //数据库密码
$dbname     = "你的库名";      //数据库名
```

### 4. 目录权限

用面板文件管理或 FTP 的「更改权限」，把 `upload/`、`user/`、`ui/` 设为 **755 且可写**（部分主机显示为 777）。根目录也要可写，个别主机需要在面板放开。

### 5. 登录后台

访问 `https://你的域名/admin/`。初始管理员账号来自 `install/schema.sql` 写入的 `admin` 表；若密码不确定，用 phpMyAdmin 直接改 `admin` 表。

### 6. 删除 install/

装好后把 `install/` 整个删掉（安装器虽会写 `ins.bak` 上锁，但删掉最干净）。

### 附：面板设置要点

| 项 | 设置 |
| --- | --- |
| PHP 版本 | 7.4 / 8.1 / 8.2（语法下限 7.0，未实测） |
| PHP 扩展 | 勾选 `mysqli`、`curl`；建议 `gd` |
| 伪静态 | 不需要，入口都是 `.php` 直链 |
| 数据库 | MySQL 5.6+ / 8.0，字符集 utf8mb4 |
| 禁用函数 | 无需放开 `exec` 等函数，本程序不调用 |

---

## 一、宝塔面板（推荐，最省事）

### 1. 建站

1. 宝塔 → 网站 → 添加站点
   - 域名：你的域名
   - PHP 版本：**7.4**（7.3 / 8.0 / 8.1 / 8.2 也可以）
   - 数据库：MySQL，字符集 `utf8mb4`，记下库名 / 用户名 / 密码

2. 上传代码

   把本仓库所有文件解压后上传到站点根目录（就是 `index.php` 所在的那一层）。

3. 目录权限

   ```bash
   chown -R www:www /www/wwwroot/你的目录
   chmod -R 755 /www/wwwroot/你的目录
   chmod -R 777 /www/wwwroot/你的目录/upload
   ```

### 2. 跑安装向导

浏览器打开：

```
https://你的域名/install/
```

按提示填写：

- 数据库地址（本机就是 `127.0.0.1` 或 `localhost`）
- 库名、用户名、密码
- 管理员账号、密码

提交后安装器会：

1. 写入 `config.php`
2. 自动执行 `install/schema.sql`，建好 23 张表（全部带 `IF NOT EXISTS`，重复跑不会清数据）
3. 写入初始站点配置

### 3. 收尾

- **删除 `install/` 目录**（重要，避免被人重装）
- 后台地址：`https://你的域名/admin/`
- 首次登录后立刻改管理员密码

---

## 二、手动 LNMP

```bash
# 1. 建库
mysql -uroot -p -e "CREATE DATABASE weiliao DEFAULT CHARSET utf8mb4 COLLATE utf8mb4_unicode_ci;"

# 2. 放代码
git clone https://github.com/<your-account>/weiliao-lite.git /www/wwwroot/weiliao
chown -R www:www /www/wwwroot/weiliao

# 3. 建表（二选一）
#    a. 走安装向导：浏览器打开 /install/
#    b. 直接导 SQL：
mysql -uroot -p weiliao < /www/wwwroot/weiliao/install/schema.sql
#    然后手动创建 config.php（参考 install/install.php 里的模板）
```

### Nginx 参考配置（可选，非必需）

所有页面都是 `.php` 直链，**不依赖 URL 重写**。下面这段只在你想统一入口 / 加强安全时参考：

```nginx
location / {
    index index.php index.html;
}

location ~ \.php$ {
    fastcgi_pass unix:/tmp/php-cgi-73.sock;   # 按实际 PHP 版本改
    fastcgi_index index.php;
    include fastcgi.conf;
}

# 上传目录禁止执行 PHP
location ~* ^/upload/.*\.(php|php5|phtml)$ {
    deny all;
}
```

### PHP 扩展

只依赖两个：

- `mysqli`（数据库）
- `curl`（支付网关回调）

`fileinfo`、`gd` 建议开启（图片处理）。

---

## 三、支付配置

### 易支付 / 码支付

后台 → 支付配置 → 填：

| 字段 | 说明 |
| --- | --- |
| `yzf_type` | 通道类型 |
| `yzf_id` | 商户 PID |
| `yzf_key` | 商户密钥 |
| `yzf_url` | 网关地址（`https://xxx.com/`，结尾带斜杠） |

异步通知地址填：`https://你的域名/pay_notify.php`
同步跳转地址填：`https://你的域名/pay_return.php`

### USDT-TRC20（epusdt）

后台 → 支付配置 → 填网关地址与 API Token。

- 下单入口：`/pay_usdt.php`
- 异步通知：`/pay_usdt_notify.php`
- 自检页面：`/usdt_check.php`（登录后打开，会逐项检查 curl、开关、网关连通性、签名）

---

## 四、常见问题

**装完打开是白屏**
PHP 版本太低或没装 `mysqli`。看 `/www/wwwlogs/` 下的错误日志。

**中文全是问号 / 乱码**
库字符集建错了。老表固定 `latin1`、新表固定 `utf8mb4`，`install/schema.sql` 已经按这个写死，别手动改成统一字符集。

**后台登录后提示无权限**
管理员判定走 `is_super_admin`，检查 `admin` 表里的账号是否与你登录的一致。

**充值回调不生效**
1. `pay_notify.php` 必须能被公网访问（不能有登录拦截）
2. 网关后台的异步地址要带完整域名
3. 看 `upload/wx_pay.log` 有没有请求记录

**上传图片失败**
`upload/` 没写权限，或用 `www` 用户跑 PHP 而目录属主是 root。

**时间不对**
本程序不做任何时间叠加，一律以服务器时间为准。如果时间不对，是主机层面的问题，按顺序排查：

1. **差 8 小时**：`php.ini` 里的 `date.timezone` 没配，PHP 默认走 UTC。程序会在未配置时兜底设成 `Asia/Shanghai`；如果主机禁用了这个设置，就在面板里把 PHP 时区改成 `Asia/Shanghai`（或 `PRC`）。
2. **差好几年**：服务器系统时钟跑偏了，程序补不了。在主机面板找"服务器时间 / NTP 同步"校时，或直接找主机商。
