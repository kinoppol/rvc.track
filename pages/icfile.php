<?php
declare(strict_types=1);

/* ไฟล์หลักฐานควบคุมภายใน — เปิดได้เฉพาะผู้ใช้ที่เข้าสู่ระบบ (ไฟล์ไม่อยู่ในพื้นที่เว็บ) */
require_login();
$e = q_one('SELECT * FROM ic_evidence WHERE id = ?', [input_int('id')]);
if (!$e || !$e['stored_name']) {
    http_response_code(404);
    exit('ไม่พบไฟล์');
}
$real = realpath(UPLOAD_DIR . '/' . $e['stored_name']);
if ($real === false || !str_starts_with($real, realpath(UPLOAD_DIR) . DIRECTORY_SEPARATOR) || !is_file($real)) {
    http_response_code(404);
    exit('ไฟล์หายจากที่เก็บ');
}
audit('ic.evidence.view', $e['target_type'], (int) $e['target_id'], ['evidence' => (int) $e['id']]);
$inline = in_array($e['mime'], ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'], true);
header('Content-Type: ' . $e['mime']);
header('Content-Length: ' . filesize($real));
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox");
header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . "; filename*=UTF-8''" . rawurlencode((string) $e['original_name']));
header('Cache-Control: private, max-age=0');
readfile($real);
exit;
