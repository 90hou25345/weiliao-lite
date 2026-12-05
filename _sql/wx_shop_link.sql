-- LAN 站 · 集市中心建表（整个文件导一次就够，以后不用再导）
-- 用法：宝塔 → 数据库 → phpMyAdmin → 选中站点数据库 → 导入 → 选本文件 → 执行
--
-- 三张表全是 CREATE TABLE IF NOT EXISTS：
--   · 已经有的表（wx_shop / wx_shop_order）不会被改动，执行也不会报错
--   · 真正要新建的只有 wx_shop_link 这一张（买卖双方的交易关系）
--
-- 报 InnoDB 不支持就把 ENGINE=InnoDB 改成 ENGINE=MyISAM
/*
 * wx_shop_link 干什么用的：
 *   站点主消息模块规定「不是好友不能发消息」。加了这张表以后，
 *   只要两人是「某件东西的卖家 + 买过/问过的人」，就不再要求先加好友，
 *   聊天仍然写进主消息表 wx_chat —— 所以底部「消息」页的会话列表、
 *   未读数、表情、图片、语音、文件、位置、撤回、已读，全跟好友私聊一样。
 *   同一对买卖家只存一条（uq_pair 唯一键保证），重复点「聊一聊」不会插多条。
 *   表里没有业务数据，删了只会让非好友聊天重新被拦，不影响订单和钱。
 */

CREATE TABLE IF NOT EXISTS `wx_shop` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `uid` VARCHAR(64) NOT NULL DEFAULT '' COMMENT '卖家账号',
  `title` VARCHAR(120) NOT NULL DEFAULT '' COMMENT '标题',
  `price_fen` BIGINT NOT NULL DEFAULT 0 COMMENT '价格（分）',
  `cat` VARCHAR(20) NOT NULL DEFAULT '其他' COMMENT '分类',
  `descr` TEXT COMMENT '描述',
  `imgs` VARCHAR(600) NOT NULL DEFAULT '' COMMENT '图片，逗号分隔',
  `contact` VARCHAR(80) NOT NULL DEFAULT '' COMMENT '卖家留的联系方式',
  `status` TINYINT NOT NULL DEFAULT 0 COMMENT '0在售 1已售 2下架',
  `views` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT '浏览量',
  `created` INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `k_uid` (`uid`, `id`),
  KEY `k_st` (`status`, `id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `wx_shop_order` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `no` VARCHAR(40) NOT NULL DEFAULT '' COMMENT '订单号 S开头',
  `goods_id` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `title` VARCHAR(120) NOT NULL DEFAULT '',
  `buyer` VARCHAR(64) NOT NULL DEFAULT '',
  `seller` VARCHAR(64) NOT NULL DEFAULT '',
  `price_fen` BIGINT NOT NULL DEFAULT 0 COMMENT '成交价（分），平台托管',
  `status` TINYINT NOT NULL DEFAULT 1 COMMENT '1待发货 2已发货 4已完成 5已取消',
  `xm` VARCHAR(40) NOT NULL DEFAULT '' COMMENT '收货人',
  `tel` VARCHAR(40) NOT NULL DEFAULT '' COMMENT '电话',
  `dz` VARCHAR(200) NOT NULL DEFAULT '' COMMENT '地址',
  `ly` VARCHAR(200) NOT NULL DEFAULT '' COMMENT '留言',
  `kdgs` VARCHAR(40) NOT NULL DEFAULT '' COMMENT '快递公司',
  `ydh` VARCHAR(60) NOT NULL DEFAULT '' COMMENT '运单号',
  `created` INT UNSIGNED NOT NULL DEFAULT 0,
  `ship_time` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT '卖家发货时间（10 天自动确认从这里算）',
  `done_time` INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_no` (`no`),
  KEY `k_buyer` (`buyer`, `id`),
  KEY `k_seller` (`seller`, `id`),
  KEY `k_goods` (`goods_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 这张是这次新加的，要的就是它
CREATE TABLE IF NOT EXISTS `wx_shop_link` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `goods_id` BIGINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '哪件东西认识的两口子',
  `seller` VARCHAR(64) NOT NULL DEFAULT '' COMMENT '卖家账号',
  `buyer` VARCHAR(64) NOT NULL DEFAULT '' COMMENT '买家账号',
  `created` INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_pair` (`seller`, `buyer`),
  KEY `k_goods` (`goods_id`, `seller`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 顺带把上一版临时建的空表清掉（没有这张表也不会报错）
-- 只想保留数据就别执行下面这句；它只会删集市独立私聊的旧临时表，不碰订单和商品
DROP TABLE IF EXISTS `wx_shop_chat`;
