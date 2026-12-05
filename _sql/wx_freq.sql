-- LAN 站「好友申请验证消息」表 wx_freq（导入一次）
-- 不导也能用，只是加好友时那句验证消息存不下来
CREATE TABLE IF NOT EXISTS `wx_freq` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `uid` VARCHAR(64) NOT NULL COMMENT '申请人账号',
  `fid` VARCHAR(64) NOT NULL COMMENT '被申请人账号',
  `note` VARCHAR(120) NOT NULL DEFAULT '' COMMENT '验证消息',
  `created` INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_fq` (`uid`, `fid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
