<?php
declare(strict_types=1);

/*
 * RVC-ONE SSO — start. Put this page's URL (…/auth/start.php) in RVC-ONE's
 * “URL เริ่ม SSO ของแอป” so the Workspace tile signs people in with one click.
 */
require dirname(__DIR__) . '/src/bootstrap.php';
require dirname(__DIR__) . '/src/oa.php';

if (!app_is_installed()) {
    header('Location: ../install.php');
    exit;
}
session_boot();
if (!oa_enabled() || !sso_allowed()) {
    flash('error', oa_enabled() ? 'ผู้ดูแลระบบปิดการเข้าสู่ระบบผ่าน RVC-ONE ไว้ — ใช้ชื่อผู้ใช้และรหัสผ่าน' : 'ยังไม่ได้ตั้งค่าการเข้าสู่ระบบผ่าน RVC-ONE — แจ้งผู้ดูแลระบบ');
    header('Location: ../' . url('login'));
    exit;
}
if (current_user()) {
    $next = $_SESSION['after_login'] ?? '';
    unset($_SESSION['after_login']);
    header('Location: ../' . (is_string($next) && preg_match('#index\.php\?r=[a-z_]+#', $next) ? substr($next, strpos($next, 'index.php')) : url('home')));
    exit;
}
$state = bin2hex(random_bytes(16));
$_SESSION['oa_state'] = $state;
$_SESSION['oa_state_at'] = time();
header('Cache-Control: no-store');
header('Location: ' . oa_authorize_url($state));
exit;
