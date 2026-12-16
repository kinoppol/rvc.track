<?php
declare(strict_types=1);

/* JSON endpoint for the floating AI assistant. POST {model, messages[]} with X-CSRF-Token. */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$out = static function (array $data, int $code = 200): never {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
};
$me = current_user();
if (!$me) {
    $out(['ok' => false, 'error' => 'หมดเวลาการเข้าสู่ระบบ — โหลดหน้าใหม่แล้วเข้าสู่ระบบอีกครั้ง'], 401);
}
if (!is_post()) {
    $out(['ok' => false, 'error' => 'POST only'], 405);
}
if (!ai_user_allowed()) {
    $out(['ok' => false, 'error' => 'ผู้ดูแลระบบยังไม่เปิดผู้ช่วย AI ให้บัญชีนี้'], 403);
}
// simple per-session rate limit: 20 messages / 5 minutes
$now = time();
$hits = array_values(array_filter((array) ($_SESSION['ai_hits'] ?? []), static fn ($t) => $t > $now - 300));
if (count($hits) >= 20) {
    $out(['ok' => false, 'error' => 'ส่งข้อความถี่เกินไป รอสักครู่แล้วลองใหม่'], 429);
}
$hits[] = $now;
$_SESSION['ai_hits'] = $hits;
session_write_close(); // a model can take a while; don't block the user's other tabs

$in = json_decode((string) file_get_contents('php://input'), true);
$modelId = (int) ($in['model'] ?? 0);
$model = null;
foreach (ai_available_models() as $m) {
    if ((int) $m['id'] === $modelId) {
        $model = $m;
    }
}
if (!$model) {
    $out(['ok' => false, 'error' => 'โมเดลนี้ไม่ได้เปิดใช้งานแล้ว — โหลดหน้าใหม่'], 400);
}
@set_time_limit(180);
$res = ai_chat($model, (array) ($in['messages'] ?? []));
// audit who used which model and which tools — never the conversation text
audit('ai.chat', 'ai_model', (int) $model['id'], ['tools' => array_values(array_unique($res['tools'])), 'ok' => $res['ok']]);
if (!$res['ok']) {
    error_log('[rvc.track ai] ' . $model['provider'] . '/' . $model['model_id'] . ': ' . ($res['error'] ?? ''));
}
$links = [];
foreach ($res['links'] as $l) {
    $links[$l['url']] = $l;
}
$out(['ok' => $res['ok'], 'reply' => $res['reply'], 'links' => array_values($links), 'error' => $res['error'] ?? null, 'changed' => in_array('save_answers', $res['tools'], true)]);
