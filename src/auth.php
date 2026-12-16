<?php
declare(strict_types=1);

function session_boot(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $secure = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    session_name('rvctrack_sid');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'httponly' => true,
        'secure' => $secure,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function current_user(): ?array
{
    static $user = false;
    if ($user !== false) {
        return $user;
    }
    $id = $_SESSION['uid'] ?? null;
    if (!$id) {
        return $user = null;
    }
    $row = q_one('SELECT u.*, d.name AS department_name FROM users u LEFT JOIN departments d ON d.id = u.department_id WHERE u.id = ? AND u.is_active = 1', [$id]);
    return $user = $row ?: null;
}

function user_id(): int
{
    return (int) (current_user()['id'] ?? 0);
}

function has_role(string ...$roles): bool
{
    $u = current_user();
    return $u !== null && in_array($u['role'], $roles, true);
}

/** admin or coordinator: create requests, assign people, review, roll up. */
function can_manage(): bool
{
    return has_role('admin', 'coordinator');
}

/** can see every request and summary (read-only for viewers). */
function can_view_all(): bool
{
    return has_role('admin', 'coordinator', 'viewer');
}

function require_login(): array
{
    $u = current_user();
    if (!$u) {
        $_SESSION['after_login'] = $_SERVER['REQUEST_URI'] ?? '';
        redirect('login');
    }
    if ((int) $u['must_change_password'] === 1 && ($_GET['r'] ?? '') !== 'profile' && ($_GET['r'] ?? '') !== 'logout') {
        flash('warn', 'กรุณาตั้งรหัสผ่านใหม่ก่อนเริ่มใช้งาน');
        redirect('profile');
    }
    return $u;
}

function require_role(string ...$roles): array
{
    $u = require_login();
    if (!in_array($u['role'], $roles, true)) {
        http_response_code(403);
        layout_start('ไม่มีสิทธิ์เข้าถึง');
        echo '<div class="empty"><h2>ไม่มีสิทธิ์เข้าถึงหน้านี้</h2><p>หากคิดว่าเป็นความผิดพลาด โปรดติดต่องานติดตามและประเมินผลฯ</p></div>';
        layout_end();
        exit;
    }
    return $u;
}

function attempt_login(string $username, string $password): array|string
{
    $u = q_one('SELECT * FROM users WHERE username = ?', [$username]);
    if (!$u || !(int) $u['is_active']) {
        password_verify($password, password_hash('timing-equaliser', PASSWORD_DEFAULT));
        return 'ชื่อผู้ใช้หรือรหัสผ่านไม่ถูกต้อง';
    }
    if ($u['locked_until'] && strtotime($u['locked_until']) > time()) {
        return 'บัญชีถูกล็อกชั่วคราวเนื่องจากใส่รหัสผิดหลายครั้ง ลองใหม่หลัง ' . date('H:i', strtotime($u['locked_until'])) . ' น.';
    }
    if (!password_verify($password, $u['password_hash'])) {
        $fails = (int) $u['failed_logins'] + 1;
        $lock = $fails >= 5 ? date('Y-m-d H:i:s', time() + 15 * 60) : null;
        q('UPDATE users SET failed_logins = ?, locked_until = ? WHERE id = ?', [$lock ? 0 : $fails, $lock, $u['id']]);
        return 'ชื่อผู้ใช้หรือรหัสผ่านไม่ถูกต้อง';
    }
    if (function_exists('password_login_allowed') && !password_login_allowed($u)) {
        q('UPDATE users SET failed_logins = 0, locked_until = NULL WHERE id = ?', [$u['id']]);
        return 'ระบบนี้เข้าสู่ระบบผ่าน RVC-ONE เท่านั้น — กดปุ่ม «ลงชื่อเข้าใช้ผ่านระบบ RVC-ONE»';
    }
    if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) {
        q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $u['id']]);
    }
    q('UPDATE users SET failed_logins = 0, locked_until = NULL, last_login_at = NOW() WHERE id = ?', [$u['id']]);
    session_regenerate_id(true);
    $_SESSION['uid'] = (int) $u['id'];
    return $u;
}

function logout(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

function random_password(int $len = 10): string
{
    $alphabet = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $s = '';
    for ($i = 0; $i < $len; $i++) {
        $s .= $alphabet[random_int(0, strlen($alphabet) - 1)];
    }
    return $s;
}
