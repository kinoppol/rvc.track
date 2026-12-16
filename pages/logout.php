<?php
declare(strict_types=1);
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
