-- LAN 站「消息自焚」表 wx_burn（导入一次）
-- 报 InnoDB 不支持就把 ENGINE=InnoDB 改成 MyISAM
CREATE TABLE IF NOT EXISTS `wx_burn` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `ukey` VARCHAR(140) NOT NULL COMMENT '会话短码：小账号|大账号',
  `ttl` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT '周期秒数，0=关闭',
  `start` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT '开启时刻',
  `setter` VARCHAR(64) NOT NULL DEFAULT '',
  `updated` INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_ukey` (`ukey`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
