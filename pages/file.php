<?php
declare(strict_types=1);

/* Evidence download with permission check (files are not web-accessible). */
require_login();
$id = input_int('id');
$att = q_one('SELECT t.*, a.user_id FROM attachments t JOIN assignments a ON a.id = t.assignment_id WHERE t.id = ?', [$id]);
if (!$att || !can_see_assignment($att)) {
    http_response_code(404);
    exit('ไม่พบไฟล์');
}
$path = UPLOAD_DIR . '/' . $att['stored_name'];
$real = realpath($path);
if ($real === false || !str_starts_with($real, realpath(UPLOAD_DIR) . DIRECTORY_SEPARATOR) || !is_file($real)) {
    http_response_code(404);
    exit('ไฟล์หายจากที่เก็บ');
}
audit('attachment.view', 'attachment', $id);
$inline = in_array($att['mime'], ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'], true);
header('Content-Type: ' . $att['mime']);
header('Content-Length: ' . filesize($real));
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox");
header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . "; filename*=UTF-8''" . rawurlencode($att['original_name']));
header('Cache-Control: private, max-age=0');
readfile($real);
exit;
