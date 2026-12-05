<?php
/* 时间显示统一：本程序不做任何时间叠加或偏移，一律以服务器时间为准。
 *
 * 这里只处理一件事：php.ini 里 date.timezone 为空时，PHP 默认按 UTC 走，
 * date() 出来会比北京时间少 8 小时，写进库的消息时间就对不上。
 * 已在 php.ini 配好时区的主机，这里完全不干预（不覆盖你的设置）。
 *
 * 注意：这不是时间补正。服务器系统时钟本身走快了/走慢了（比如少好几年），
 * 程序不会去加减秒数，请在主机面板里校时或找主机商处理。
 */
if (!ini_get('date.timezone')) {
    @date_default_timezone_set('Asia/Shanghai');
}