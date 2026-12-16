<?php
declare(strict_types=1);

/*
 * Sync users from RVC-ONE (command line / scheduler).
 *   php bin/oa-sync.php          incremental (changes since the last successful round)
 *   php bin/oa-sync.php --full   pull everyone again
 * Windows Task Scheduler: C:\xampp\php\php.exe C:\xampp\htdocs\rvc.track\bin\oa-sync.php
 * cron (Linux):           *\/30 * * * * www-data php /var/www/rvc.track/bin/oa-sync.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/src/bootstrap.php';
require dirname(__DIR__) . '/src/oa.php';

if (!app_is_installed()) {
    fwrite(STDERR, "rvc.track is not installed\n");
    exit(2);
}
$r = oa_sync(in_array('--full', $argv, true), 'cli');
$s = $r['stats'];
$line = sprintf('[%s] %s %s: received %d, added %d, updated %d, suspended %d, reactivated %d, linked %d, pages %d, %.1fs',
    date('Y-m-d H:i:s'), $r['ok'] ? 'OK' : 'FAIL', $r['mode'], $s['received'], $s['added'], $s['updated'], $s['suspended'], $s['reactivated'], $s['linked'], $s['pages'], $r['seconds']);
if (!$r['ok']) {
    $line .= ' — ' . ($r['error'] ?? '');
}
echo $line, PHP_EOL;
@file_put_contents(APP_ROOT . '/storage/logs/oa-sync.log', $line . PHP_EOL, FILE_APPEND | LOCK_EX);
exit($r['ok'] ? 0 : 1);
