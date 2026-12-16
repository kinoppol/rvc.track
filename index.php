<?php
declare(strict_types=1);

require __DIR__ . '/src/bootstrap.php';

if (!app_is_installed()) {
    header('Location: install.php');
    exit;
}

require __DIR__ . '/src/forms.php';
require __DIR__ . '/src/rollup.php';
require __DIR__ . '/src/xlsx.php';
require __DIR__ . '/src/students.php';
require __DIR__ . '/src/indicators.php';
require __DIR__ . '/src/ic.php';
require __DIR__ . '/src/oa.php';
require __DIR__ . '/src/ai.php';

session_boot();
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: same-origin');

$route = (string) ($_GET['r'] ?? 'home');
if (!preg_match('/^[a-z][a-z0-9_]*$/', $route) || !is_file(__DIR__ . '/pages/' . $route . '.php')) {
    http_response_code(404);
    $route = 'notfound';
}

if (is_post() && !csrf_verify()) {
    http_response_code(419);
    if ($route === 'ai_chat') {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => 'หน้านี้เปิดไว้นานเกินไป — โหลดหน้าใหม่แล้วลองอีกครั้ง'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    flash('error', 'แบบฟอร์มหมดอายุ กรุณาลองอีกครั้ง');
    redirect_back();
}

try {
    require __DIR__ . '/pages/' . $route . '.php';
} catch (Throwable $e) {
    error_log('[rvc.track] ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    http_response_code(500);
    if (!headers_sent()) {
        layout_start('เกิดข้อผิดพลาด');
    }
    echo '<div class="empty"><h2>เกิดข้อผิดพลาดในระบบ</h2><p>' . (has_role('admin') ? h($e->getMessage()) : 'โปรดแจ้งผู้ดูแลระบบ') . '</p></div>';
    layout_end();
}
