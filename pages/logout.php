<?php
declare(strict_types=1);
if (current_user()) {
    audit('auth.logout', 'user', user_id());
}
logout();
header('Location: ' . url('login'));
exit;
