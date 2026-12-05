-- ============================================================
-- LAN 安装用建表脚本（共 22 张表）
-- 由 install/install.php 自动执行，不需要手动导入
-- 全部带 IF NOT EXISTS，重复执行不会报错、不会清数据
--
-- 编码说明：老 8 张表固定 latin1、新增 wx_* 表固定 utf8mb4，
-- 与实际运行的库完全一致（程序读库时钉死 latin1 客户端，
-- 老站中文是"Latin1→UTF8"双重编码，改字符集会变乱码，别动）。
-- ============================================================

-- ---------- 老表 1/8：站点配置 ----------
CREATE TABLE IF NOT EXISTS `admin` (
  `id` int(6) UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` text NOT NULL,
  `subtitle` text NOT NULL,
  `icon` text NOT NULL,
  `logo` text NOT NULL,
  `zt` text NOT NULL,
  `username` text NOT NULL,
  `homimg` text NOT NULL,
  `sign` text NOT NULL,
  `music` text NOT NULL,
  `essgs` text NOT NULL,
  `commgs` text NOT NULL,
  `lnkzt` text NOT NULL,
  `regqx` text NOT NULL,
  `kqsy` text NOT NULL,
  `comaud` text NOT NULL,
  `ptpaud` text NOT NULL,
  `ptpfan` text NOT NULL,
  `loginkg` text NOT NULL,
  `notname` text NOT NULL,
  `imgpres` text NOT NULL,
  `rosdomain` text NOT NULL,
  `daymode` text NOT NULL,
  `gotop` text NOT NULL,
  `search` text NOT NULL,
  `videoauplay` text NOT NULL,
  `regverify` text NOT NULL,
  `pagepass` text NOT NULL,
  `emydz` text NOT NULL,
  `emssl` text NOT NULL,
  `emduk` text NOT NULL,
  `emkey` text NOT NULL,
  `emzh` text NOT NULL,
  `emfs` text NOT NULL,
  `emfszm` text NOT NULL,
  `date` text NOT NULL,
  `copyright` text NOT NULL,
  `beian` text NOT NULL,
  `topes` text NOT NULL,
  `scfont` text NOT NULL,
  `viscomm` text NOT NULL,
  `musplay` text NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1;

-- ---------- 老表 2/8：文章 ----------
CREATE TABLE IF NOT EXISTS `essay` (
  `id` int(6) UNSIGNED NOT NULL AUTO_INCREMENT,
  `ptpuser` text NOT NULL,
  `ptpimg` text NOT NULL,
  `ptpname` text NOT NULL,
  `ptptext` text NOT NULL,
  `ptpimag` text NOT NULL,
  `ptpvideo` text NOT NULL,
  `ptpmusic` text NOT NULL,
  `ptplx` text NOT NULL,
  `ptpdw` text NOT NULL,
  `ptptime` text NOT NULL,
  `ptpgg` text NOT NULL,
  `ptpggurl` text NOT NULL,
  `ptpys` text NOT NULL,
  `commauth` text NOT NULL,
  `ptpaud` text NOT NULL,
  `ip` text NOT NULL,
  `cid` text NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1;

-- ---------- 老表 3/8：评论 ----------
CREATE TABLE IF NOT EXISTS `comm` (
  `id` int(6) UNSIGNED NOT NULL AUTO_INCREMENT,
  `couser` text NOT NULL,
  `coimg` text NOT NULL,
  `coname` text NOT NULL,
  `courl` text NOT NULL,
  `cotext` text NOT NULL,
  `bcouser` text NOT NULL,
  `bconame` text NOT NULL,
  `comaud` text NOT NULL,
  `cotime` text NOT NULL,
  `ip` text NOT NULL,
  `wzcid` text NOT NULL,
  `ecid` text NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1;

-- ---------- 老表 4/8：用户 ----------
CREATE TABLE IF NOT EXISTS `user` (
  `id` int(6) UNSIGNED NOT NULL AUTO_INCREMENT,
  `username` text NOT NULL,
  `password` text NOT NULL,
  `email` text NOT NULL,
  `name` text NOT NULL,
  `img` text NOT NULL,
  `url` text NOT NULL,
  `homeimg` text NOT NULL,
  `sign` text NOT NULL,
  `essqx` text NOT NULL,
  `esseam` text NOT NULL,
  `regtime` text NOT NULL,
  `regip` text NOT NULL,
  `logtime` text NOT NULL,
  `logip` text NOT NULL,
  `ban` text NOT NULL,
  `bantime` text NOT NULL,
  `passid` text NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1;

-- ---------- 老表 5/8：站内消息 ----------
CREATE TABLE IF NOT EXISTS `message` (
  `id` int(6) UNSIGNED NOT NULL AUTO_INCREMENT,
  `fuser` text NOT NULL,
  `fimg` text NOT NULL,
  `fname` text NOT NULL,
  `suser` text NOT NULL,
  `title` text NOT NULL,
  `text` text NOT NULL,
  `ftime` text NOT NULL,
  `msg` text NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1;

-- ---------- 老表 6/8：点赞 ----------
CREATE TABLE IF NOT EXISTS `lcke` (
  `id` int(6) UNSIGNED NOT NULL AUTO_INCREMENT,
  `luser` text NOT NULL,
  `lname` text NOT NULL,
  `limg` text NOT NULL,
  `lwz` text NOT NULL,
  `ltime` text NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1;

-- ---------- 老表 7/8：配置缓存 ----------
CREATE TABLE IF NOT EXISTS `configx` (
  `id` int(6) UNSIGNED NOT NULL AUTO_INCREMENT,
  `title` text NOT NULL,
  `text` text NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1;

-- ---------- 老表 8/8：友链 ----------
CREATE TABLE IF NOT EXISTS `link` (
  `id` int(6) UNSIGNED NOT NULL AUTO_INCREMENT,
  `url` text NOT NULL,
  `urls` text NOT NULL,
  `urlimg` text NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1;

-- ---------- 好友 1/3：好友关系 ----------
CREATE TABLE IF NOT EXISTS `wx_friend` (
  `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `uid` varchar(64) NOT NULL,
  `fid` varchar(64) NOT NULL,
  `status` tinyint(4) NOT NULL DEFAULT 0,
  `created` int(10) UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_pair` (`uid`,`fid`),
  KEY `k_fid` (`fid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------- 好友 2/3：私聊 ----------
CREATE TABLE IF NOT EXISTS `wx_chat` (
  `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `sender` varchar(64) NOT NULL,
  `receiver` varchar(64) NOT NULL,
  `body` varchar(1000) NOT NULL,
  `created` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `isread` tinyint(4) NOT NULL DEFAULT 0,
  `type` varchar(16) NOT NULL DEFAULT 'text',
  `meta` varchar(128) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`),
  KEY `k_pair` (`sender`,`receiver`,`id`),
  KEY `k_rev` (`receiver`,`sender`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------- 好友 3/3：好友申请 ----------
CREATE TABLE IF NOT EXISTS `wx_freq` (
  `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `uid` varchar(64) NOT NULL,
  `fid` varchar(64) NOT NULL,
  `note` varchar(120) NOT NULL DEFAULT '',
  `created` int(10) UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_fq` (`uid`,`fid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------- 备注 ----------
CREATE TABLE IF NOT EXISTS `wx_remark` (
  `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `uid` varchar(64) NOT NULL,
  `fid` varchar(64) NOT NULL,
  `remark` varchar(32) NOT NULL DEFAULT '',
  `created` int(10) UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_rm` (`uid`,`fid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------- 阅后即焚 ----------
CREATE TABLE IF NOT EXISTS `wx_burn` (
  `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `ukey` varchar(140) NOT NULL,
  `ttl` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `start` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `setter` varchar(64) NOT NULL DEFAULT '',
  `updated` int(10) UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_ukey` (`ukey`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------- 群 1/4：群资料 ----------
CREATE TABLE IF NOT EXISTS `wx_group` (
  `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `gid` varchar(32) NOT NULL,
  `name` varchar(60) NOT NULL DEFAULT '',
  `owner` varchar(64) NOT NULL DEFAULT '',
  `created` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `last_msg` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `status` tinyint(4) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_gid` (`gid`),
  KEY `k_owner` (`owner`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------- 群 2/4：群成员 ----------
CREATE TABLE IF NOT EXISTS `wx_gmem` (
  `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `gid` varchar(32) NOT NULL,
  `uid` varchar(64) NOT NULL,
  `role` tinyint(4) NOT NULL DEFAULT 0,
  `joined` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `last_read` bigint(20) UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_gm` (`gid`,`uid`),
  KEY `k_uid` (`uid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------- 群 3/4：群消息 ----------
CREATE TABLE IF NOT EXISTS `wx_gchat` (
  `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `gid` varchar(32) NOT NULL,
  `sender` varchar(64) NOT NULL,
  `body` varchar(1000) NOT NULL,
  `type` varchar(16) NOT NULL DEFAULT 'text',
  `meta` varchar(128) NOT NULL DEFAULT '',
  `created` int(10) UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `k_gid` (`gid`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------- 群 4/4：群头衔 ----------
CREATE TABLE IF NOT EXISTS `wx_gtitle` (
  `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `gid` varchar(32) NOT NULL,
  `uid` varchar(64) NOT NULL,
  `title` varchar(32) NOT NULL DEFAULT '',
  `setter` varchar(64) NOT NULL DEFAULT '',
  `updated` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `title_lv` tinyint(4) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_gt` (`gid`,`uid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------- 钱包 1/3：余额 ----------
CREATE TABLE IF NOT EXISTS `wx_wallet` (
  `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `uid` varchar(64) NOT NULL DEFAULT '',
  `money_fen` bigint(20) NOT NULL DEFAULT 0,
  `updated` int(10) UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_uid` (`uid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------- 钱包 2/3：充值订单 ----------
CREATE TABLE IF NOT EXISTS `wx_worder` (
  `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `no` varchar(40) NOT NULL DEFAULT '',
  `uid` varchar(64) NOT NULL DEFAULT '',
  `money_fen` bigint(20) NOT NULL DEFAULT 0,
  `pay_type` varchar(16) NOT NULL DEFAULT '',
  `status` tinyint(4) NOT NULL DEFAULT 0,
  `trade_no` varchar(64) NOT NULL DEFAULT '',
  `created` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `paid` int(10) UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_no` (`no`),
  KEY `k_uid` (`uid`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------- 钱包 3/3：提现申请 ----------
CREATE TABLE IF NOT EXISTS `wx_withdraw` (
  `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `no` varchar(40) NOT NULL DEFAULT '',
  `uid` varchar(64) NOT NULL DEFAULT '',
  `money_fen` bigint(20) NOT NULL DEFAULT 0,
  `fee_fen` bigint(20) NOT NULL DEFAULT 0,
  `net_fen` bigint(20) NOT NULL DEFAULT 0,
  `xy_link` varchar(400) NOT NULL DEFAULT '',
  `xy_acc` varchar(100) NOT NULL DEFAULT '',
  `contact` varchar(100) NOT NULL DEFAULT '',
  `status` tinyint(4) NOT NULL DEFAULT 0,
  `note` varchar(200) NOT NULL DEFAULT '',
  `created` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `done` int(10) UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_no` (`no`),
  KEY `k_uid` (`uid`,`id`),
  KEY `k_st` (`status`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------- 集市 1/2：商品 ----------
CREATE TABLE IF NOT EXISTS `wx_shop` (
  `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `uid` varchar(64) NOT NULL DEFAULT '',
  `title` varchar(120) NOT NULL DEFAULT '',
  `price_fen` bigint(20) NOT NULL DEFAULT 0,
  `cat` varchar(20) NOT NULL DEFAULT '',
  `descr` text,
  `imgs` varchar(600) NOT NULL DEFAULT '',
  `contact` varchar(80) NOT NULL DEFAULT '',
  `status` tinyint(4) NOT NULL DEFAULT 0,
  `views` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `created` int(10) UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `k_uid` (`uid`,`id`),
  KEY `k_st` (`status`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------- 集市 2/2：订单（担保交易） ----------
CREATE TABLE IF NOT EXISTS `wx_shop_order` (
  `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `no` varchar(40) NOT NULL DEFAULT '',
  `goods_id` bigint(20) UNSIGNED NOT NULL DEFAULT 0,
  `title` varchar(120) NOT NULL DEFAULT '',
  `buyer` varchar(64) NOT NULL DEFAULT '',
  `seller` varchar(64) NOT NULL DEFAULT '',
  `price_fen` bigint(20) NOT NULL DEFAULT 0,
  `status` tinyint(4) NOT NULL DEFAULT 1,
  `xm` varchar(40) NOT NULL DEFAULT '',
  `tel` varchar(40) NOT NULL DEFAULT '',
  `dz` varchar(200) NOT NULL DEFAULT '',
  `ly` varchar(200) NOT NULL DEFAULT '',
  `kdgs` varchar(40) NOT NULL DEFAULT '',
  `ydh` varchar(60) NOT NULL DEFAULT '',
  `created` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `ship_time` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `done_time` int(10) UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_no` (`no`),
  KEY `k_buyer` (`buyer`,`id`),
  KEY `k_seller` (`seller`,`id`),
  KEY `k_goods` (`goods_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------- 集市分享链接（补：与线上 lindonggg.bbroot.com 对齐） ----------
CREATE TABLE IF NOT EXISTS `wx_shop_link` (
  `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `goods_id` bigint(20) UNSIGNED NOT NULL DEFAULT '0',
  `seller` varchar(64) NOT NULL DEFAULT '',
  `buyer` varchar(64) NOT NULL DEFAULT '',
  `created` int(10) UNSIGNED NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_pair` (`seller`,`buyer`),
  KEY `k_goods` (`goods_id`,`seller`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
