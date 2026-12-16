<?php
declare(strict_types=1);

/* Download a request's source document (สำเนาต้นเรื่อง) with a permission check. */
require_login();
$id = input_int('id');
$f = q_one('SELECT * FROM request_files WHERE id = ?', [$id]);
if (!$f || !can_see_request_files((int) $f['request_id'])) {
    http_response_code(404);
    exit('ไม่พบไฟล์');
}
$real = realpath(UPLOAD_DIR . '/' . $f['stored_name']);
if ($real === false || !str_starts_with($real, realpath(UPLOAD_DIR) . DIRECTORY_SEPARATOR) || !is_file($real)) {
    http_response_code(404);
    exit('ไฟล์หายจากที่เก็บ');
}
audit('request.file_view', 'request', (int) $f['request_id'], ['file' => $id]);
$inline = in_array($f['mime'], ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'], true);
header('Content-Type: ' . $f['mime']);
header('Content-Length: ' . filesize($real));
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox");
header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . "; filename*=UTF-8''" . rawurlencode($f['original_name']));
header('Cache-Control: private, max-age=0');
readfile($real);
exit;
