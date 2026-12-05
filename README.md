# 微聊 Lite（Weiliao Lite）· PHP 微信风格聊天系统

> PHP + MySQL 写的开源即时通讯 / 社交站源码：私聊、朋友圈、群聊、担保集市、钱包与充值，微信风格界面。
> 没有框架、没有 Composer、没有 Redis、没有常驻进程——**传到共享虚拟主机上就能跑**。

![PHP](https://img.shields.io/badge/PHP-7.4%20%7C%208.x-777BB4?logo=php&logoColor=white)
![MySQL](https://img.shields.io/badge/MySQL-5.6%2B%20%2F%20MariaDB%2010.x-4479A1?logo=mysql&logoColor=white)
![Hosting](https://img.shields.io/badge/共享虚拟主机-可运行-07C160)
![Deps](https://img.shields.io/badge/Composer%20%2F%20Redis%20%2F%20Docker-不需要-brightgreen)
![License](https://img.shields.io/badge/license-MIT-blue)

> **不想折腾 git？** 直接到 [Releases](https://github.com/90hou25345/weiliao-lite/releases/latest) 下载 zip，
> 解压后把文件全部传到虚拟主机根目录，导入 `install/schema.sql` 就能跑。

| 项目状态 | 说明 |
| --- | --- |
| 可用性 | 演示站正在运行，代码与演示站一致 |
| 版本 | v1.0.0（Release 附件是打包快照，最新代码以 main 分支为准） |
| 压测 | 未做过并发压测，不建议当大站使用 |
| 维护 | 不定期更新，issue 不保证及时回复 |

---

## 在线演示

👉 **<https://lindonggg.bbroot.com/>**

手机浏览器打开效果最好。未登录可浏览「发现」页，聊天 / 集市 / 钱包需注册登录。

---

## 界面预览

| 发现 | 消息 | 通讯录 | 我的 |
|:---:|:---:|:---:|:---:|
| <img src="screenshots/discover.png" width="180"> | <img src="screenshots/msg.png" width="180"> | <img src="screenshots/contacts.png" width="180"> | <img src="screenshots/me.png" width="180"> |

| 群资料 | 集市中心 | 我的钱包 | 充值 |
|:---:|:---:|:---:|:---:|
| <img src="screenshots/group.png" width="180"> | <img src="screenshots/shop.png" width="180"> | <img src="screenshots/wallet.png" width="180"> | <img src="screenshots/recharge.png" width="180"> |

> 截图为演示站实拍，账号一栏已做马赛克处理。

---

## 一句话说清运行环境

**能装 PHP 7.4+ 和 MySQL 的共享虚拟主机就行**：不用 SSH、不用 root、不用命令行、不用伪静态、不用开任何端口。

判断依据（已按仓库代码逐项检查，不是估的）：

| 检查项 | 结果 | 含义 |
| --- | --- | --- |
| 是否调用 `exec` / `shell_exec` / `system` | 无（命中的都是 `curl_exec`、`PDO::exec`） | 虚拟主机禁用命令行函数也能跑 |
| 是否依赖 Redis / 消息队列 | 无 | 不需要额外服务 |
| 是否有 `vendor/` 与 `composer.json` | 无 | 上传源码即用，不装依赖 |
| 是否依赖 URL 重写（伪静态） | 不需要，根目录 33 个 `.php` 都是直链访问 | Apache / Nginx / 虚拟主机默认配置即可 |
| 是否使用 PHP 8 专属语法 | 无（无 `match`、`enum`、`str_contains`、联合类型） | 语法下限 PHP 7.0，推荐 7.4 / 8.x |
| 数据库特殊特性 | 只用 InnoDB + utf8mb4，无 JSON 列、无窗口函数、无存储过程 | MySQL 5.6+ / MariaDB 10.x 可直接导入 |

---

## 环境要求（明细）

| 项目 | 最低 | 推荐 / 已验证 | 说明 |
| --- | --- | --- | --- |
| PHP | 7.0 | **7.4 / 8.1 / 8.2** | 代码未用 PHP 8 专属语法；`7.0` 只是语法下限，未实测，建议 7.4 起 |
| 必需扩展 | `mysqli` | `mysqli` + `curl` + `mbstring` | `mysqli` 是数据库连接（46 个文件使用）；`curl` 用于支付网关 / 邮件 / IP 查询 |
| 建议扩展 | — | `gd` | 上传图片压缩用（`imagecreatefrom*` / `imagejpeg`），缺了图片不压缩但仍可上传 |
| 数据库 | MySQL 5.6 / MariaDB 10.1 | MySQL 5.7 / 8.0 | 字符集 `utf8mb4`，引擎 InnoDB，共 23 张表 |
| Web 服务器 | Apache / Nginx / 虚拟主机自带 | — | 不需要自定义 rewrite 规则 |
| 目录权限 | `upload/`、`user/`、`ui/`、站点根目录 | `755`（属主为 PHP 运行用户） | 根目录需可写，安装器要生成 `config.php` |
| 资源 | 1 核 1G 级别起步 | — | 无常驻进程，按 HTTP 请求运行，属于估算值 |
| 不需要 | SSH、root、Composer、Redis、Node、Docker、队列、cron | — | 与上表一致 |

### 主机兼容性

| 主机类型 | 能否运行 | 注意 |
| --- | --- | --- |
| 共享虚拟主机（cPanel / DirectAdmin / 宝塔 / 阿里云·腾讯云轻量） | ✅ | 用 FTP 上传 + phpMyAdmin 导 SQL + 手写 5 行 `config.php`，见下方「方式 A」 |
| VPS / 云服务器（Apache 或 Nginx + PHP-FPM） | ✅ | 可用安装向导，见「方式 B / C」 |
| 宝塔面板 | ✅ | 建站 → 传代码 → 建库 → 访问 `/install/` |
| 纯静态托管（GitHub Pages / Vercel / Netlify） | ❌ | 不支持 PHP |
| 只有 SQLite 的环境 | ❌ | 数据库层是 mysqli，必须是 MySQL / MariaDB |
| PHP 5.x | ❌ | 代码使用了 `??` 等 PHP 7 语法 |

---

## 部署

### 方式 A：共享虚拟主机（FTP，最省事）

1. **传代码**：把仓库内容解压，用 FTP 全部上传到网站根目录（`public_html` / `wwwroot`）。
2. **建库**：主机面板新建一个 MySQL 数据库，记下库名、用户名、密码、地址（多数是 `localhost`）。
3. **导表**：phpMyAdmin 选中该库 → 导入 → 选择 `install/schema.sql` → 执行，得到 23 张表。
4. **写配置**：在网站根目录新建 `config.php`，内容就 5 行（把引号里换成你自己的）：

```php
<?php
$servername = "localhost";   //数据库地址
$username   = "你的库用户名";  //数据库账号
$password   = "你的库密码";    //数据库密码
$dbname     = "你的库名";      //数据库名
```

5. **设权限**：`upload/`、`user/`、`ui/` 设为 755 且可写（面板里改权限或用 FTP 客户端）。
6. **进后台**：访问 `https://你的域名/admin/`，用 `install/schema.sql` 里写入的初始管理员账号登录（如密码不对，用 phpMyAdmin 改 `admin` 表），随后在后台「支付配置」填自己的通道。
7. **收尾**：删掉 `install/` 目录。
8. **处理首页**：根目录的 `index.html` 是项目介绍页，`index.php` 才是聊天站首页。Apache/Nginx 默认先读 `index.html`，所以装完把 `index.html` 改名成 `about.html`（想留着介绍页）或直接删掉，访问域名才会直接进聊天站。

> 虚拟主机一般跑不了安装向导的写文件步骤，所以方式是「手动导 SQL + 手写 config.php」，结果与向导完全一致。

### 方式 B：宝塔面板

```bash
# 1. 宝塔建站（PHP 7.4 或 8.1，记得装 mysqli / curl / gd 扩展）
# 2. 上传代码到站点根目录，属主设为 www
chown -R www:www /www/wwwroot/你的站点
# 3. 建库后浏览器访问
https://你的域名/install/
# 4. 完成后删除 install/ 目录
```

### 方式 C：命令行（Linux VPS）

```bash
git clone https://github.com/90hou25345/weiliao-lite.git /www/wwwroot/weiliao
chown -R www:www /www/wwwroot/weiliao
mysql -u root -p 你的库名 < /www/wwwroot/weiliao/install/schema.sql
# 再按「方式 A」第 4 步手写 config.php
```

详细步骤（宝塔建站参数、PHP 扩展、支付通道字段、USDT 网关回调）见 **[docs/deploy.md](docs/deploy.md)**。

---

## 功能

以下清单按仓库代码逐条核对，没写的功能就是没做。

**私聊**
会话列表、未读标记、文字 / 图片 / 文件消息、消息撤回、长时间不看自动清理、分页加载历史、限时消息（`wx_burn`）。

**朋友圈**
发布图文动态；视频用外链地址嵌入、封面可自定义；点赞、评论；个人主页与动态详情页。

**群聊**
建群（后台可关闭普通用户建群）、改群名、拉人、群公告、踢人、退群、解散（仅群主）。

**担保集市**
发布商品 → 下单 → 担保付款 → 发货 → 收货；买卖双方站内沟通页；分享链接记录来源（`wx_shop_link`）。

**钱包**
余额、充值单、提现申请；提现手续费率、起提金额、每日次数后台可配；易支付 / 收钱吧（码支付）异步回调入账；USDT-TRC20（epusdt / GMPay 2.0）网关下单。

**账号**
账号密码登录、注册、好友申请与备注、防重复注册、后台敏感词过滤。

**后台**
用户列表、站点与注册/登录开关、基本配置、图片与轮播、友链、支付配置与支付测试、钱包与提现审核、群管理、聊天记录、动态审核、评论审核。

---

## 没做的 / 已知限制

以下常见功能**这套代码里没有**，别按「微信全功能」预期：

- 扫码登录（只有账号密码登录）
- 群文件、群二维码、群成员禁言
- 好友分组、个人二维码
- 朋友圈可见范围设置
- 后台客服消息系统
- 语音通话、视频通话
- 视频上传（朋友圈视频填外链地址，不占服务器空间）

另外：`install/` 向导与 `deploy.sh` 是部署辅助工具，**尚未在全新干净机器上做完整回归**；向导若报错，按「方式 A」手动建库导 SQL 即可，结果一致。

---

## 常见问题

**Q：虚拟主机真的能跑？**
能。这是这套代码的主要部署方式：只要主机给 PHP 7.4+ 和 MySQL，就用 FTP 上传 + phpMyAdmin 导 SQL + 写 5 行 `config.php`（见「方式 A」）。不需要 SSH、不需要伪静态、不需要开任何函数。

**Q：需要配伪静态 / rewrite 吗？**
不需要。根目录 33 个入口全是 `.php` 直链，Apache / Nginx / 虚拟主机默认配置即可访问。

**Q：一定要装宝塔吗？**
不是。宝塔只是「有面板、能跑向导」时更省事；虚拟主机按方式 A 手动来，结果一样。

**Q：没有支付通道能用吗？**
能。私聊、朋友圈、群、集市都不依赖支付。钱包的充值 / 提现需要自己接易支付 / 收钱吧，或配 epusdt 的 USDT 网关，密钥在后台「支付配置」里填，不写进代码。

**Q：后台在哪？初始管理员从哪来？**
后台 `/admin/`。账号来自 `install/schema.sql` 写入的 `admin` 表；密码不确定就用 phpMyAdmin 改那张表。

**Q：包里会不会带别人的数据或密钥？**
不会。`schema.sql` 只建 23 张表结构和初始站点配置；`config.php`、`ui/payset.php` 都不在仓库里；截图里的账号已做马赛克。

**Q：能扛多少人同时在线？**
**没有做过压测，这个问题没有准确答案。** 它没有常驻进程、每次请求走 PHP + MySQL，按普通小站（几十人量级）的预期使用即可，不要当生产级大站。

---

## 数据表（23 张）

| 模块 | 表 |
| --- | --- |
| 账号 | `user` `admin` `wx_friend` `wx_remark` `wx_freq` |
| 消息 | `message` `wx_chat` `wx_burn` |
| 群聊 | `wx_group` `wx_gmem` `wx_gchat` `wx_gtitle` |
| 动态 | `essay` `lcke` `comm` |
| 集市 | `wx_shop` `wx_shop_order` `wx_shop_link` |
| 资金 | `wx_wallet` `wx_worder` `wx_withdraw` |
| 站点 | `configx` `link` |

---

## 目录结构

```
├── index.php / msg.php / contacts.php / me.php   前台四栏入口
├── home.php / setup.php / edit.php               个人中心 / 设置 / 发布动态
├── archives.php / view.php                       个人主页 / 动态详情
├── shop*.php                                     集市（列表 / 详情 / 发布 / 我的 / 聊天）
├── group*.php                                    群（列表 / 详情 / 建群 / 设置）
├── wallet.php / recharge.php / withdraw.php      钱包 / 充值 / 提现
├── pay_*.php / pay_usdt*.php                     支付回调与 USDT 网关
├── api/                                          接口层（登录、注册、消息、好友等）
├── admin/                                        后台（17 个页面）
├── ui/                                           公共逻辑（会话、群、钱包、阅后即焚）
├── install/                                      安装向导 + schema.sql
├── assets/                                       静态资源
├── screenshots/                                  界面截图
└── upload/                                       用户上传目录（需可写）
```

---

## 安全说明

- 数据库账号在根目录 `config.php`（安装器或手动生成），**仓库里没有**。
- 支付密钥（易支付 / 收钱吧 PID 与 KEY、USDT 网关地址与 Token）在后台「支付配置」填写，落盘到 `ui/payset.php`，**仓库里同样没有**。
- 部署后请务必：删除 `install/`、修改默认管理员密码、`upload/` 设可写但禁止执行 PHP。

---

## 协议

MIT License，可自由用于个人项目与商业部署。

> 本项目在公开的微信式社交系统实现思路基础上做了二次开发（消息、群管理、集市、钱包、USDT 通道等）。仅供学习与自用部署；接入第三方支付通道请自行确认合规性。

## 关键词

聊天系统 · 即时通讯（IM）· PHP 聊天源码 · 微信风格界面 · 仿微信聊天页 · 朋友圈 · 群聊 · 社交系统 · 开源 IM · MySQL · 虚拟主机建站 · 自建聊天服务器

> 说明：这里的「微信风格 / 仿微信」仅描述界面交互的参考对象，本项目与腾讯无任何关联，也不包含微信的任何代码或素材。

## 致谢

- 前台交互参考微信 / QQ 的公开设计语言
- USDT 网关对接 [epusdt](https://github.com/assimon/epusdt)（GMPay 2.0 协议）
