<?php
declare(strict_types=1);

/*
 * RVC-ONE SSO — callback. Must be reachable at the registered redirect_uri exactly
 * (https://track.rvc.ac.th/web/auth/callback.php). RVC-ONE POSTs token_id, token_key, state.
 * The token is verified server-side with client_id + client_secret before any session is created.
 */
require dirname(__DIR__) . '/src/bootstrap.php';
require dirname(__DIR__) . '/src/oa.php';

header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');

function oa_fail(int $code, string $title, string $msg): never
{
    http_response_code($code);
    $login = '../' . url('login');
    $retry = 'start.php';
    echo '<!DOCTYPE html><html lang="th"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>' . h($title) . '</title><link rel="stylesheet" href="../' . asset('css/fonts.css') . '"><link rel="stylesheet" href="../' . asset('css/app.css') . '"></head>'
        . '<body class="page-install"><div class="install"><div class="card card-pad install-card"><h1 class="h1">' . h($title) . '</h1><p>' . h($msg) . '</p>'
        . '<div class="btn-row"><a class="btn btn-primary" href="' . h($retry) . '">ลองเข้าสู่ระบบผ่าน RVC-ONE อีกครั้ง</a><a class="btn btn-ghost" href="' . h($login) . '">กลับหน้าเข้าสู่ระบบ</a></div>'
        . '</div></div></body></html>';
    exit;
}

if (!app_is_installed()) {
    oa_fail(503, 'ระบบยังไม่พร้อม', 'ระบบนี้ยังติดตั้งไม่เสร็จ');
}
session_boot();

// user pressed "do not allow" on RVC-ONE
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    unset($_SESSION['oa_state'], $_SESSION['oa_state_at']);
    if (($_GET['error'] ?? '') === 'access_denied') {
        oa_fail(200, 'ยกเลิกการเข้าสู่ระบบแล้ว', 'คุณไม่ได้อนุญาตให้ระบบนี้ใช้ข้อมูลจาก RVC-ONE จึงยังไม่ได้เข้าสู่ระบบ หากต้องการใช้งาน กดลองอีกครั้งแล้วเลือก “อนุญาต”');
    }
    oa_fail(400, 'คำขอไม่ถูกต้อง', 'หน้านี้ใช้รับผลการเข้าสู่ระบบจาก RVC-ONE เท่านั้น');
}
if (!oa_enabled()) {
    oa_fail(503, 'ยังไม่ได้ตั้งค่า RVC-ONE', 'ผู้ดูแลระบบยังไม่ได้ใส่ client_secret ของ RVC-ONE ในไฟล์ตั้งค่า');
}

$tokenId = (string) ($_POST['token_id'] ?? '');
$tokenKey = (string) ($_POST['token_key'] ?? '');
$state = (string) ($_POST['state'] ?? '');
$saved = (string) ($_SESSION['oa_state'] ?? '');
unset($_SESSION['oa_state'], $_SESSION['oa_state_at']); // one use only

if ($saved !== '') {
    if (!hash_equals($saved, $state)) {
        oa_fail(400, 'ตรวจสอบคำขอไม่ผ่าน', 'รหัสยืนยันคำขอ (state) ไม่ตรงกัน อาจเปิดหลายแท็บพร้อมกัน — กรุณาเข้าสู่ระบบใหม่');
    }
} elseif ($state !== '') {
    // we did not start this flow (or the session expired) but a state was sent: refuse
    oa_fail(400, 'หมดเวลาการเข้าสู่ระบบ', 'ไม่พบคำขอเข้าสู่ระบบที่เริ่มจากหน้านี้ (อาจรอนานเกินไป) — กรุณาเข้าสู่ระบบใหม่');
}
// $saved === '' && $state === '' : IdP-initiated login from the Workspace tile — allowed; the token check below is the real gate

$v = oa_verify_token($tokenId, $tokenKey);
if (!$v['ok']) {
    audit('auth.sso_fail', 'user', null, ['reason' => $v['error']]);
    oa_fail(401, 'เข้าสู่ระบบไม่สำเร็จ', $v['error']);
}
$res = oa_login_user($v['user']);
if (is_string($res)) {
    audit('auth.sso_fail', 'user', null, ['reason' => $res, 'oa_user' => (int) $v['user']['id']]);
    oa_fail(403, 'เข้าสู่ระบบไม่สำเร็จ', $res);
}
audit('auth.sso_login', 'user', (int) $res['id'], ['oa_user' => (int) $v['user']['id'], 'idp_initiated' => $saved === '']);

$next = $_SESSION['after_login'] ?? '';
unset($_SESSION['after_login']);
header('Location: ../' . (is_string($next) && preg_match('#index\.php\?r=[a-z_]+#', $next) ? substr($next, strpos($next, 'index.php')) : url('home')), true, 303);
exit;
