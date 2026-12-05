# 部署指南

## 一、宝塔面板（推荐，最省事）

### 1. 建站

1. 宝塔 → 网站 → 添加站点
   - 域名：你的域名
   - PHP 版本：**7.3**（7.4 / 8.0 / 8.1 / 8.2 也可以）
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

### Nginx 伪静态

```nginx
location / {
    index index.php index.html;
    try_files $uri $uri/ /index.php?$query_string;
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
- `curl`（支付网关、扫码登录回调）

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
少数虚拟主机系统时钟不准。用后台或 `/ui/timeset.php` 校准一次，偏移量存在 `ui/timefix.dat`，超过 366 天会自动忽略。
