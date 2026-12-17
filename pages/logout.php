<?php
declare(strict_types=1);
// signing out while impersonating returns to the admin's own account
if (impersonator_id()) {
    $as = current_user()['full_name'] ?? '';
    impersonate_stop();
    flash('ok', 'เลิกสวมสิทธิ์' . ($as !== '' ? ' ' . $as : '') . ' แล้ว — กลับเป็นผู้ดูแลระบบ');
    redirect('users');
}
if (current_user()) {
    audit('auth.logout', 'user', user_id());
}
logout();
// "not you? switch account" from a share link: come back to the same form after the next login
$t = (string) ($_GET['t'] ?? '');
if (preg_match('/^[A-Za-z0-9_\-]{8,32}$/', $t)) {
    session_boot();
    session_regenerate_id(true);
    $_SESSION['after_login'] = url('answer', ['t' => $t]);
}
header('Location: ' . url('login'));
exit;
