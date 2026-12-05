# 微聊 Lite

> 一套能直接用的微信式社交系统：即时通讯、朋友圈、群聊、担保集市、钱包与 USDT 充值，全部在一个 PHP 程序里。

不需要 Redis，不需要消息队列，不需要 Docker，不需要 Composer。一台 1 核 1G 的机器，装个宝塔，传上去，访问 `/install/` 就完事。

![PHP](https://img.shields.io/badge/PHP-7.3%2B-777BB4?logo=php&logoColor=white)
![MySQL](https://img.shields.io/badge/MySQL-5.6%2B-4479A1?logo=mysql&logoColor=white)
![License](https://img.shields.io/badge/license-MIT-07C160)
![Deps](https://img.shields.io/badge/dependencies-0-brightgreen)

---

## 在线演示

👉 **<https://lindonggg.bbroot.com/>**

手机上打开效果最好。未登录也能浏览「发现」页，聊天、集市、钱包需要注册登录。

---

## 界面预览

| 发现 | 消息 | 通讯录 | 我的 |
|:---:|:---:|:---:|:---:|
| <img src="screenshots/discover.png" width="180"> | <img src="screenshots/msg.png" width="180"> | <img src="screenshots/contacts.png" width="180"> | <img src="screenshots/me.png" width="180"> |

---

## 它有什么

**即时通讯**
单聊会话列表、未读红点、图片与文件消息、消息撤回、长时不读自动清理、下拉加载历史。

**朋友圈**
图文 / 视频发布、点赞、评论、可见范围、个人主页时间线。

**群聊**
建群、拉人、群公告、群文件、群二维码；管理员、单人禁言、全员禁言，权限分级。

**担保集市**
发布商品 → 下单 → 付款 → 发货 → 收货 → 完成。分享链接绑定买卖双方，纠纷可追溯。

**钱包**
余额、充值单、提现申请。支持易支付 / 码支付异步回调入账，也支持 USDT-TRC20（epusdt）网关下单。

**账号体系**
账号密码登录、扫码登录、好友申请与备注、好友分组、个人二维码、防重复注册、敏感词过滤。

**阅后即焚**
限时消息、看完即毁，聊天记录可一键清理。

**后台管理**
用户、内容、评论、公告、轮播、支付配置、提现审核、客服消息，一个后台全管住。

---

## 环境要求

| 项目 | 要求 |
| --- | --- |
| PHP | 7.3 及以上（8.x 可跑），需 `mysqli`、`curl` |
| MySQL | 5.6 及以上 / MariaDB 10.x，utf8mb4 |
| Web 服务器 | Nginx 或 Apache（伪静态见 `docs/deploy.md`） |
| 内存 / CPU | 1 核 1G 起步 |
| 不需要 | Redis、消息队列、Node、Docker、Composer |

---

## 快速开始

```bash
# 1. 拉到网站根目录
git clone https://github.com/<your-account>/weiliao-lite.git /www/wwwroot/weiliao
chown -R www:www /www/wwwroot/weiliao

# 2. 浏览器打开安装向导，填数据库与管理员账号
#    https://你的域名/install/

# 3. 安装完成后删除 install/ 目录，用管理员账号进后台
```

不想用向导，也可以直接导 SQL：

```bash
mysql -u root -p 你的库名 < install/schema.sql
```

安装器会自动建好 **23 张表**，并写入初始站点配置。详细步骤（宝塔 / 手动 LNMP / 伪静态 / 支付配置）见 [docs/deploy.md](docs/deploy.md)。

---

## 数据表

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
├── wallet.php / recharge.php / withdraw.php      钱包 / 充值 / 提现
├── pay_*.php / pay_usdt*.php                     支付回调与 USDT 网关
├── api/                                          接口层（登录、消息、好友等）
├── admin/                                        后台
├── ui/                                           公共引导、样式、脚本、钱包逻辑
├── install/                                      安装向导 + schema.sql
├── assets/                                       静态资源
└── upload/                                       用户上传目录（需可写）
```

---

## 安全说明

- 数据库账号写在根目录 `config.php`（安装器生成），**仓库里不带**。
- 支付密钥（易支付 PID/KEY、USDT 网关地址与 Token）在后台「支付配置」填写，落盘到 `ui/payset.php`，**仓库里同样不带**，都是空模板。
- 部署后请务必：删除 `install/`、修改默认管理员账号、给 `upload/` 设好可写但不可执行。

---

## 协议

MIT License。可自由用于个人项目与商业部署。

> 本项目在公开的微信式社交系统实现思路基础上做了大量二次开发（消息、群管理、集市、钱包、USDT 通道等）。仅供学习与自用部署，请勿用于违反当地法律法规的用途；接入第三方支付通道请自行确认合规性。

---

## 致谢

- 前台骨架与交互参考微信 / QQ 的公开设计语言
- USDT 网关对接 [epusdt](https://github.com/assimon/epusdt)（GMPay 2.0 协议）
