<?php
declare(strict_types=1);

/*
 * rvc.track — ระบบรวบรวมข้อมูลงานติดตามและประเมินผลการอาชีวศึกษา
 * Shared bootstrap: constants, autoload of helpers, timezone.
 */

if (PHP_VERSION_ID < 80200) {
    http_response_code(500);
    exit('rvc.track ต้องใช้ PHP 8.2 ขึ้นไป (แนะนำ 8.4) — เครื่องนี้ใช้ ' . PHP_VERSION);
}

define('APP_ROOT', dirname(__DIR__));
define('APP_VERSION', '1.13.0');
define('CONFIG_FILE', APP_ROOT . '/config/config.php');
define('INSTALL_LOCK', APP_ROOT . '/config/install.lock');
define('UPLOAD_DIR', APP_ROOT . '/storage/uploads');

date_default_timezone_set('Asia/Bangkok');
mb_internal_encoding('UTF-8');

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/view.php';

function app_is_installed(): bool
{
    return is_file(CONFIG_FILE) && is_file(INSTALL_LOCK);
}

function app_config(): array
{
    static $config = null;
    if ($config === null) {
        if (!is_file(CONFIG_FILE)) {
            throw new RuntimeException('ยังไม่ได้ติดตั้งระบบ');
        }
        $config = require CONFIG_FILE;
    }
    return $config;
}
