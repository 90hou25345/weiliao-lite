#!/usr/bin/env bash
# 微聊 Lite 一键部署脚本（Linux / 宝塔环境）
# 用法：sudo bash deploy.sh
# 作用：检查环境 → 建库 → 导入 23 张表 → 生成 config.php → 设权限 → 打印管理员初始化地址
set -euo pipefail

GREEN='\033[0;32m'; RED='\033[0;31m'; YEL='\033[1;33m'; NC='\033[0m'
say(){ echo -e "${GREEN}[OK]${NC} $*"; }
warn(){ echo -e "${YEL}[!]${NC} $*"; }
die(){ echo -e "${RED}[X]${NC} $*"; exit 1; }

APP_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
say "程序目录：$APP_DIR"

# ---------- 1. 环境检查 ----------
command -v php >/dev/null 2>&1 || die "没找到 php，请先安装 PHP 7.3+"
PHP_VER="$(php -r 'echo PHP_VERSION;')"
say "PHP 版本：$PHP_VER"
php -m | grep -qi '^mysqli$' || die "PHP 缺少 mysqli 扩展"
say "mysqli 扩展：已安装"
php -m | grep -qi '^curl$' || warn "PHP 没有 curl 扩展，支付回调/USDT 通道会不可用"

command -v mysql >/dev/null 2>&1 || die "没找到 mysql 客户端"

[ -f "$APP_DIR/install/schema.sql" ] || die "找不到 install/schema.sql"

# ---------- 2. 收集信息 ----------
echo
read -rp "数据库地址 [127.0.0.1]: " DB_HOST; DB_HOST=${DB_HOST:-127.0.0.1}
read -rp "数据库名 [weiliao]: " DB_NAME; DB_NAME=${DB_NAME:-weiliao}
read -rp "数据库用户 [root]: " DB_USER; DB_USER=${DB_USER:-root}
read -rsp "数据库密码: " DB_PASS; echo
read -rp "MySQL root 密码（用于建库，留空则跳过建库）: " ROOT_PASS
read -rp "管理员账号 [admin]: " ADMIN_USER; ADMIN_USER=${ADMIN_USER:-admin}
read -rsp "管理员密码（回车则随机生成）: " ADMIN_PASS; echo

if [ -z "${ADMIN_PASS}" ]; then
  ADMIN_PASS="$(head -c 12 /dev/urandom | base64 | tr -dc 'A-Za-z0-9' | head -c 14)"
  warn "已随机生成管理员密码：$ADMIN_PASS （请立刻记下）"
fi

# ---------- 3. 建库 ----------
if [ -n "$ROOT_PASS" ]; then
  mysql -h"$DB_HOST" -uroot -p"$ROOT_PASS" -e \
    "CREATE DATABASE IF NOT EXISTS \`$DB_NAME\` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;" \
    && say "数据库 $DB_NAME 就绪"
else
  warn "跳过建库，请确认库 $DB_NAME 已存在"
fi

# ---------- 4. 导入结构 ----------
mysql -h"$DB_HOST" -u"$DB_USER" -p"$DB_PASS" "$DB_NAME" < "$APP_DIR/install/schema.sql"
TABLES="$(mysql -h"$DB_HOST" -u"$DB_USER" -p"$DB_PASS" -N -e \
  "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$DB_NAME';")"
say "建表完成，当前库共 $TABLES 张表"

# ---------- 5. 写 config.php ----------
cat > "$APP_DIR/config.php" <<PHPEOF
<?php
\$servername = "${DB_HOST}";//数据库地址
\$username = "${DB_USER}";//数据库账号
\$password = "${DB_PASS}";//数据库密码
\$dbname = "${DB_NAME}";//数据库名
PHPEOF
chmod 644 "$APP_DIR/config.php"
say "config.php 已生成"

# ---------- 6. 权限 ----------
if id www >/dev/null 2>&1; then
  chown -R www:www "$APP_DIR" 2>/dev/null || warn "chown 失败，请手动执行：chown -R www:www $APP_DIR"
fi
chmod -R 755 "$APP_DIR"
mkdir -p "$APP_DIR/upload"
chmod -R 777 "$APP_DIR/upload"
say "目录权限已设置"

# ---------- 7. 收尾提示 ----------
echo
echo "=============================================="
echo " 部署完成"
echo "----------------------------------------------"
echo " 网站目录 : $APP_DIR"
echo " 数据库   : $DB_NAME @ $DB_HOST"
echo " 管理员   : $ADMIN_USER / $ADMIN_PASS"
echo "----------------------------------------------"
echo " 下一步："
echo " 1. 浏览器打开 https://你的域名/install/ 完成管理员与站点初始化"
echo " 2. 装完删除 install/ 目录"
echo " 3. 后台地址 https://你的域名/admin/"
echo "=============================================="
