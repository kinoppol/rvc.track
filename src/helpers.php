<?php
declare(strict_types=1);

function h(mixed $v): string
{
    return htmlspecialchars((string) ($v ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function url(string $route = 'home', array $params = []): string
{
    $q = array_merge(['r' => $route], $params);
    return 'index.php?' . http_build_query($q);
}

function asset(string $path): string
{
    $file = APP_ROOT . '/assets/' . $path;
    $v = is_file($file) ? (string) filemtime($file) : APP_VERSION;
    return 'assets/' . $path . '?v=' . $v;
}

function redirect(string $route = 'home', array $params = []): never
{
    header('Location: ' . url($route, $params));
    exit;
}

function redirect_back(string $fallbackRoute = 'home', array $params = []): never
{
    $ref = $_SERVER['HTTP_REFERER'] ?? '';
    if ($ref !== '' && str_contains($ref, 'index.php?') && parse_url($ref, PHP_URL_HOST) === ($_SERVER['HTTP_HOST'] ?? '')) {
        header('Location: ' . $ref);
        exit;
    }
    redirect($fallbackRoute, $params);
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function input(string $key, mixed $default = ''): mixed
{
    $v = $_POST[$key] ?? $_GET[$key] ?? $default;
    return is_string($v) ? trim($v) : $v;
}

function input_int(string $key, int $default = 0): int
{
    $v = $_POST[$key] ?? $_GET[$key] ?? null;
    return is_numeric($v) ? (int) $v : $default;
}

/* ---------- flash messages ---------- */

function flash(string $type, string $message): void
{
    $_SESSION['_flash'][] = ['type' => $type, 'msg' => $message];
}

function flashes(): array
{
    $f = $_SESSION['_flash'] ?? [];
    unset($_SESSION['_flash']);
    return $f;
}

/* ---------- CSRF ---------- */

function csrf_token(): string
{
    if (empty($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . h(csrf_token()) . '">';
}

function csrf_verify(): bool
{
    $sent = $_POST['_csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    return is_string($sent) && $sent !== '' && hash_equals(csrf_token(), $sent);
}

/* ---------- settings ---------- */

function setting(string $key, ?string $default = null): ?string
{
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        try {
            foreach (q_all('SELECT `key`, `value` FROM settings') as $r) {
                $cache[$r['key']] = $r['value'];
            }
        } catch (Throwable $e) {
            // table not ready (fresh install)
        }
    }
    return $cache[$key] ?? $default;
}

function setting_set(string $key, ?string $value): void
{
    q('INSERT INTO settings (`key`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)', [$key, $value]);
}

function app_name(): string
{
    return setting('app_name', 'rvc.track') ?: 'rvc.track';
}

function college_name(): string
{
    return setting('college_name', 'วิทยาลัยอาชีวศึกษาร้อยเอ็ด') ?: '';
}

/* ---------- Thai formatting ---------- */

const THAI_MONTHS_SHORT = ['', 'ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];
const THAI_DIGITS = ['๐', '๑', '๒', '๓', '๔', '๕', '๖', '๗', '๘', '๙'];

function thai_date(?string $value, bool $withTime = false): string
{
    if ($value === null || $value === '' || str_starts_with($value, '0000')) {
        return '—';
    }
    $ts = strtotime($value);
    if ($ts === false) {
        return h($value);
    }
    $s = (int) date('j', $ts) . ' ' . THAI_MONTHS_SHORT[(int) date('n', $ts)] . ' ' . ((int) date('Y', $ts) + 543);
    if ($withTime) {
        $s .= ' ' . date('H:i', $ts) . ' น.';
    }
    return $s;
}

function thai_digits(int|string $n): string
{
    return strtr((string) $n, array_combine(range(0, 9), THAI_DIGITS));
}

/** Days from today to $date (negative = overdue). */
function days_until(?string $date): ?int
{
    if (!$date) {
        return null;
    }
    $d = new DateTimeImmutable(substr($date, 0, 10));
    $today = new DateTimeImmutable('today');
    return (int) $today->diff($d)->format('%r%a');
}

function due_label(?string $date): string
{
    $d = days_until($date);
    if ($d === null) {
        return '<span class="due due-none">ไม่กำหนด</span>';
    }
    if ($d < 0) {
        return '<span class="due due-over">เลยกำหนด ' . abs($d) . ' วัน</span>';
    }
    if ($d === 0) {
        return '<span class="due due-soon">ครบกำหนดวันนี้</span>';
    }
    if ($d <= 3) {
        return '<span class="due due-soon">อีก ' . $d . ' วัน</span>';
    }
    return '<span class="due">' . thai_date($date) . '</span>';
}

function num(mixed $v, int $maxDecimals = 2): string
{
    if ($v === null || $v === '') {
        return '—';
    }
    $f = (float) $v;
    $dec = (floor($f) == $f) ? 0 : $maxDecimals;
    return number_format($f, $dec);
}

/* ---------- labels ---------- */

function role_labels(): array
{
    return [
        'admin' => 'ผู้ดูแลระบบ',
        'coordinator' => 'งานติดตามฯ (ผู้ประสาน)',
        'staff' => 'บุคลากรผู้ให้ข้อมูล',
        'viewer' => 'ผู้บริหาร / ผู้ตรวจ (ดูอย่างเดียว)',
    ];
}

function request_status_labels(): array
{
    return [
        'draft' => 'ร่าง',
        'open' => 'เปิดรับข้อมูล',
        'closed' => 'ปิดรับ / กำลังสรุป',
        'sent' => 'ส่ง สอศ. แล้ว',
    ];
}

function assignment_status_labels(): array
{
    return [
        'pending' => 'ยังไม่เริ่ม',
        'draft' => 'กำลังกรอก',
        'submitted' => 'ส่งแล้ว รอตรวจ',
        'returned' => 'ส่งกลับให้แก้ไข',
        'accepted' => 'ตรวจรับแล้ว',
    ];
}

function status_chip(string $status, string $kind = 'assign'): string
{
    $labels = $kind === 'assign' ? assignment_status_labels() : request_status_labels();
    return '<span class="chip chip-' . h($kind) . '-' . h($status) . '">' . h($labels[$status] ?? $status) . '</span>';
}

function field_type_labels(): array
{
    return [
        'section' => 'หัวข้อ / คำชี้แจง',
        'number' => 'ตัวเลข',
        'text' => 'ข้อความสั้น',
        'textarea' => 'ข้อความยาว',
        'choice' => 'เลือก 1 ตัวเลือก',
        'multi' => 'เลือกได้หลายตัวเลือก',
        'yesno' => 'มี / ไม่มี',
        'date' => 'วันที่',
        'table' => 'ตารางรายการ (หลายแถว)',
        'file' => 'แนบไฟล์หลักฐาน',
    ];
}

function agg_labels(): array
{
    return [
        'sum' => 'ผลรวม (Σ)',
        'count_rows' => 'นับจำนวนแถวในตาราง',
        'count_assign' => 'นับจำนวนผู้ตอบตามเงื่อนไข',
        'avg' => 'ค่าเฉลี่ย',
        'min' => 'ค่าต่ำสุด',
        'max' => 'ค่าสูงสุด',
        'formula' => 'สูตรจากข้อสรุปอื่น',
        'manual' => 'กรอกเอง (มีหมายเหตุวิธีได้มา)',
        'indicator' => 'ตัวชี้วัดอัตโนมัติจาก ศธ.02',
    ];
}

/* ---------- audit ---------- */

function audit(string $action, string $entity = '', ?int $entityId = null, array $detail = []): void
{
    // actions taken while an admin is impersonating are logged as the user, tagged with the admin
    if (function_exists('impersonator_id') && impersonator_id()) {
        $detail['impersonated_by'] = impersonator_id();
    }
    try {
        q('INSERT INTO audit_log (user_id, action, entity, entity_id, detail_json, ip, created_at) VALUES (?,?,?,?,?,?,NOW())', [
            current_user()['id'] ?? null,
            $action,
            $entity,
            $entityId,
            $detail ? json_encode($detail, JSON_UNESCAPED_UNICODE) : null,
            substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45),
        ]);
    } catch (Throwable $e) {
        error_log('audit failed: ' . $e->getMessage());
    }
}

/* ---------- misc ---------- */

function slug_key(string $s, string $fallback = 'f'): string
{
    $s = strtolower(preg_replace('/[^A-Za-z0-9_]+/', '_', $s) ?? '');
    $s = trim($s, '_');
    return $s === '' ? $fallback : substr($s, 0, 40);
}

function json_arr(?string $json): array
{
    if ($json === null || $json === '') {
        return [];
    }
    $v = json_decode($json, true);
    return is_array($v) ? $v : [];
}

function lines(string $text): array
{
    return array_values(array_filter(array_map('trim', preg_split('/\R/u', $text) ?: []), static fn ($l) => $l !== ''));
}

function format_bytes(int $b): string
{
    if ($b < 1024) {
        return $b . ' B';
    }
    if ($b < 1048576) {
        return round($b / 1024) . ' KB';
    }
    return round($b / 1048576, 1) . ' MB';
}

function initials(string $name): string
{
    $name = preg_replace('/^(นาย|นางสาว|นาง|ว่าที่\s*ร\.ต\.|ดร\.|ครู)\s*/u', '', trim($name)) ?? $name;
    return mb_substr($name, 0, 1);
}
