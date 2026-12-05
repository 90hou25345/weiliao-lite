-- LAN 站「群头衔」表 wx_gtitle —— 整个文件导一次就够，以后不用再导
-- 报 InnoDB 不支持就把 ENGINE=InnoDB 改成 ENGINE=MyISAM
/*
 * 下面两条按顺序执行：
 *   第 1 条：表还没有就建一张带等级的（表已存在会自动跳过）
 *   第 2 条：表已经有了、但缺 title_lv 这一列的，补上这一列
 * 如果你看到「Duplicate column name 'title_lv'」这种报错，说明列已经有了，
 * 表结构是新的，直接忽略，不用管，头衔功能已经能用了。
 */
CREATE TABLE IF NOT EXISTS `wx_gtitle` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `gid` VARCHAR(32) NOT NULL COMMENT '群号',
  `uid` VARCHAR(64) NOT NULL COMMENT '成员账号',
  `title_lv` TINYINT NOT NULL DEFAULT 0 COMMENT '等级 0萌新 1初中生 2高中生 3大学生 4实习生 5上班族 6创业者 7BOSS',
  `title` VARCHAR(32) NOT NULL DEFAULT '' COMMENT '群主给的自定义名，空就用等级默认名',
  `setter` VARCHAR(64) NOT NULL DEFAULT '' COMMENT '谁颁的',
  `updated` INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_gt` (`gid`, `uid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE `wx_gtitle` ADD COLUMN `title_lv` TINYINT NOT NULL DEFAULT 0 COMMENT '头衔等级';
