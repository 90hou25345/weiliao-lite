-- LAN 站「群聊」三张表（导入一次）
-- 报 InnoDB 报错就把三处 ENGINE=InnoDB 全改成 ENGINE=MyISAM
CREATE TABLE IF NOT EXISTS `wx_group` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `gid` VARCHAR(32) NOT NULL COMMENT '群号',
  `name` VARCHAR(60) NOT NULL DEFAULT '' COMMENT '群名',
  `owner` VARCHAR(64) NOT NULL DEFAULT '' COMMENT '群主账号',
  `created` INT UNSIGNED NOT NULL DEFAULT 0,
  `last_msg` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT '最后一条消息时间，用来排序',
  `status` TINYINT NOT NULL DEFAULT 0 COMMENT '0正常 1已解散',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_gid` (`gid`),
  KEY `k_owner` (`owner`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `wx_gmem` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `gid` VARCHAR(32) NOT NULL,
  `uid` VARCHAR(64) NOT NULL,
  `role` TINYINT NOT NULL DEFAULT 0 COMMENT '1群主 0成员',
  `joined` INT UNSIGNED NOT NULL DEFAULT 0,
  `last_read` BIGINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '读到哪条消息id，用来算未读',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_gm` (`gid`, `uid`),
  KEY `k_uid` (`uid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `wx_gchat` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `gid` VARCHAR(32) NOT NULL,
  `sender` VARCHAR(64) NOT NULL,
  `body` VARCHAR(1000) NOT NULL,
  `type` VARCHAR(16) NOT NULL DEFAULT 'text' COMMENT 'text/image/video/voice/file/loc',
  `meta` VARCHAR(128) NOT NULL DEFAULT '',
  `created` INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `k_gid` (`gid`, `id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
