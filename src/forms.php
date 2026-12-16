<?php
declare(strict_types=1);

/* Detailed-form helpers: fields, answers, evidence files. */

function request_fields(int $requestId): array
{
    $rows = q_all('SELECT * FROM request_fields WHERE request_id = ? ORDER BY sort_order, id', [$requestId]);
    foreach ($rows as &$f) {
        $f['options'] = json_arr($f['options_json']);
        $f['config'] = json_arr($f['config_json']);
    }
    return $rows;
}

function table_columns(array $field): array
{
    return $field['config']['columns'] ?? [];
}

/**
 * Column DSL, one per line:  key | หัวคอลัมน์ | number|text|choice|date | ตัวเลือก1, ตัวเลือก2 | หน่วย
 */
function parse_columns(string $text): array
{
    $cols = [];
    $seen = [];
    foreach (lines($text) as $i => $line) {
        $p = array_map('trim', explode('|', $line));
        $key = slug_key($p[0] ?? '', 'c' . ($i + 1));
        if (isset($seen[$key])) {
            $key .= '_' . ($i + 1);
        }
        $seen[$key] = true;
        $type = in_array($p[2] ?? '', ['number', 'text', 'choice', 'date'], true) ? $p[2] : 'text';
        $opts = $type === 'choice' ? array_values(array_filter(array_map('trim', explode(',', $p[3] ?? '')), static fn ($o) => $o !== '')) : [];
        $cols[] = ['key' => $key, 'label' => ($p[1] ?? '') !== '' ? $p[1] : $key, 'type' => $type, 'options' => $opts, 'unit' => $p[4] ?? ''];
    }
    return $cols;
}

function columns_text(array $cols): string
{
    return implode("\n", array_map(static fn ($c) => implode(' | ', [
        $c['key'], $c['label'], $c['type'], implode(', ', $c['options'] ?? []), $c['unit'] ?? '',
    ]), $cols));
}

function load_answers(int $assignmentId): array
{
    $out = [];
    foreach (q_all('SELECT * FROM answers WHERE assignment_id = ?', [$assignmentId]) as $a) {
        $out[(int) $a['field_id']] = $a;
    }
    return $out;
}

function load_attachments(int $assignmentId): array
{
    $out = [];
    foreach (q_all('SELECT * FROM attachments WHERE assignment_id = ? ORDER BY id', [$assignmentId]) as $a) {
        $out[(int) ($a['field_id'] ?? 0)][] = $a;
    }
    return $out;
}

/** Normalise one field's posted value → [value_text, value_num]. */
function normalise_answer(array $f, array $post): array
{
    $name = 'f' . $f['id'];
    switch ($f['type']) {
        case 'number':
            $raw = str_replace([',', ' '], '', (string) ($post[$name] ?? ''));
            if ($raw === '') {
                return [null, null];
            }
            return is_numeric($raw) ? [$raw, (float) $raw] : [$raw, null];
        case 'multi':
            $vals = array_values(array_intersect((array) ($post[$name] ?? []), $f['options']));
            return [$vals ? json_encode($vals, JSON_UNESCAPED_UNICODE) : null, null];
        case 'choice':
        case 'yesno':
            $v = (string) ($post[$name] ?? '');
            $allowed = $f['type'] === 'yesno' ? ['มี', 'ไม่มี'] : $f['options'];
            return [in_array($v, $allowed, true) ? $v : null, null];
        case 'table':
            $cols = table_columns($f);
            $rows = [];
            foreach ((array) ($post[$name] ?? []) as $r) {
                if (!is_array($r)) {
                    continue;
                }
                $clean = [];
                $nonEmpty = false;
                foreach ($cols as $c) {
                    $v = trim((string) ($r[$c['key']] ?? ''));
                    if ($c['type'] === 'number' && $v !== '') {
                        $v = str_replace([',', ' '], '', $v);
                    }
                    if ($c['type'] === 'choice' && $v !== '' && $c['options'] && !in_array($v, $c['options'], true)) {
                        $v = '';
                    }
                    if ($v !== '') {
                        $nonEmpty = true;
                    }
                    $clean[$c['key']] = ($c['type'] === 'number' && is_numeric($v)) ? $v + 0 : $v;
                }
                if ($nonEmpty) {
                    $rows[] = $clean;
                }
            }
            return [$rows ? json_encode($rows, JSON_UNESCAPED_UNICODE) : null, null];
        case 'date':
            $v = (string) ($post[$name] ?? '');
            return [preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : null, null];
        default:
            $v = trim((string) ($post[$name] ?? ''));
            return [$v === '' ? null : mb_substr($v, 0, 20000), null];
    }
}

/** @return string[] validation problems for submit (keyed by field id) */
function validate_answers(array $fields, array $answers, array $attachments): array
{
    $err = [];
    foreach ($fields as $f) {
        if ($f['type'] === 'section') {
            continue;
        }
        $a = $answers[(int) $f['id']] ?? null;
        $empty = !$a || $a['value_text'] === null || $a['value_text'] === '';
        if ($f['type'] === 'number' && !$empty && $a['value_num'] === null) {
            $err[$f['id']] = 'ต้องเป็นตัวเลข';
            continue;
        }
        if ($f['type'] === 'number' && !$empty) {
            $min = $f['config']['min'] ?? null;
            $max = $f['config']['max'] ?? null;
            if ($min !== null && $min !== '' && $a['value_num'] < (float) $min) {
                $err[$f['id']] = 'ต้องไม่น้อยกว่า ' . num($min);
                continue;
            }
            if ($max !== null && $max !== '' && $a['value_num'] > (float) $max) {
                $err[$f['id']] = 'ต้องไม่เกิน ' . num($max);
                continue;
            }
        }
        if ($f['type'] === 'table' && !$empty) {
            foreach (json_arr($a['value_text']) as $ri => $row) {
                foreach (table_columns($f) as $c) {
                    if ($c['type'] === 'number' && ($row[$c['key']] ?? '') !== '' && !is_numeric($row[$c['key']])) {
                        $err[$f['id']] = 'แถวที่ ' . ($ri + 1) . ' ช่อง "' . $c['label'] . '" ต้องเป็นตัวเลข';
                        continue 3;
                    }
                }
            }
        }
        $hasFiles = !empty($attachments[(int) $f['id']]);
        if ($f['type'] === 'file') {
            if ($f['is_required'] && !$hasFiles) {
                $err[$f['id']] = 'ต้องแนบไฟล์';
            }
            continue;
        }
        if ($f['is_required'] && $empty) {
            $err[$f['id']] = 'จำเป็นต้องตอบ';
            continue;
        }
        if ($f['evidence'] === 'required' && !$hasFiles) {
            $err[$f['id']] = 'ต้องแนบหลักฐานประกอบข้อนี้';
        }
    }
    return $err;
}

function allowed_upload_types(): array
{
    return [
        'pdf' => ['application/pdf'],
        'jpg' => ['image/jpeg'], 'jpeg' => ['image/jpeg'], 'png' => ['image/png'], 'webp' => ['image/webp'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip', 'application/octet-stream'],
        'xls' => ['application/vnd.ms-excel', 'application/octet-stream', 'application/CDFV2'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/octet-stream'],
        'csv' => ['text/csv', 'text/plain', 'application/csv'],
        'txt' => ['text/plain'],
    ];
}

/**
 * Store uploaded files from $_FILES[$input][fieldId][] .
 * @return string[] error messages
 */
function store_uploads(array $assignment, string $input = 'evidence'): array
{
    $errors = [];
    if (empty($_FILES[$input]['name']) || !is_array($_FILES[$input]['name'])) {
        return $errors;
    }
    $maxBytes = max(1, (int) setting('upload_max_mb', '10')) * 1048576;
    $types = allowed_upload_types();
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    foreach ($_FILES[$input]['name'] as $fieldId => $names) {
        foreach ((array) $names as $idx => $orig) {
            $err = $_FILES[$input]['error'][$fieldId][$idx] ?? UPLOAD_ERR_NO_FILE;
            if ($err === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $orig = basename((string) $orig);
            if ($err !== UPLOAD_ERR_OK) {
                $errors[] = "อัปโหลด \"{$orig}\" ไม่สำเร็จ (รหัส {$err}) — ไฟล์อาจใหญ่เกินที่เซิร์ฟเวอร์กำหนด";
                continue;
            }
            $tmp = $_FILES[$input]['tmp_name'][$fieldId][$idx];
            $size = (int) $_FILES[$input]['size'][$fieldId][$idx];
            $ext = strtolower(pathinfo($orig, PATHINFO_EXTENSION));
            if (!isset($types[$ext])) {
                $errors[] = "ไม่รับไฟล์ชนิด .{$ext} ({$orig}) — รับ " . implode(', ', array_keys($types));
                continue;
            }
            if ($size > $maxBytes) {
                $errors[] = "\"{$orig}\" ใหญ่เกิน " . setting('upload_max_mb', '10') . ' MB';
                continue;
            }
            $mime = (string) $finfo->file($tmp);
            if (!in_array($mime, $types[$ext], true)) {
                $errors[] = "\"{$orig}\" มีเนื้อไฟล์ไม่ตรงกับนามสกุล ({$mime})";
                continue;
            }
            $sub = date('Y/m');
            $dir = UPLOAD_DIR . '/' . $sub;
            if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
                $errors[] = 'สร้างโฟลเดอร์เก็บไฟล์ไม่ได้ — ตรวจสิทธิ์ storage/uploads';
                continue;
            }
            $stored = $sub . '/' . bin2hex(random_bytes(16)) . '.' . $ext;
            if (!move_uploaded_file($tmp, UPLOAD_DIR . '/' . $stored)) {
                $errors[] = "บันทึก \"{$orig}\" ไม่สำเร็จ";
                continue;
            }
            $fid = (int) $fieldId > 0 ? (int) $fieldId : null;
            q('INSERT INTO attachments (assignment_id, field_id, original_name, stored_name, mime, size_bytes, sha256, uploaded_by) VALUES (?,?,?,?,?,?,?,?)', [
                $assignment['id'], $fid, mb_substr($orig, 0, 255), $stored, $mime, $size, hash_file('sha256', UPLOAD_DIR . '/' . $stored), user_id(),
            ]);
        }
    }
    return $errors;
}

function delete_attachment(int $id, int $assignmentId): void
{
    $a = q_one('SELECT * FROM attachments WHERE id = ? AND assignment_id = ?', [$id, $assignmentId]);
    if (!$a) {
        return;
    }
    $path = UPLOAD_DIR . '/' . $a['stored_name'];
    if (is_file($path) && str_starts_with(realpath($path) ?: '', realpath(UPLOAD_DIR) ?: '//')) {
        @unlink($path);
    }
    q('DELETE FROM attachments WHERE id = ?', [$id]);
    audit('attachment.delete', 'attachment', $id, ['name' => $a['original_name'], 'assignment' => $assignmentId]);
}

function assignment_event(int $assignmentId, string $kind, ?string $message = null): void
{
    q('INSERT INTO assignment_events (assignment_id, user_id, kind, message) VALUES (?,?,?,?)', [$assignmentId, user_id() ?: null, $kind, $message]);
}

/** Can the current user see this assignment? */
function can_see_assignment(array $a): bool
{
    return can_view_all() || (int) $a['user_id'] === user_id();
}

/** Render one answer read-only (used in review / export). */
function answer_html(array $f, ?array $a): string
{
    if (!$a || $a['value_text'] === null || $a['value_text'] === '') {
        return '<span class="muted">ไม่ได้ตอบ</span>';
    }
    switch ($f['type']) {
        case 'number':
            return '<span class="numv">' . h(num($a['value_num'] ?? $a['value_text'])) . '</span>' . ($f['unit'] ? ' <span class="unit">' . h($f['unit']) . '</span>' : '');
        case 'multi':
            return implode('', array_map(static fn ($v) => '<span class="tag">' . h($v) . '</span>', json_arr($a['value_text'])));
        case 'date':
            return h(thai_date($a['value_text']));
        case 'table':
            $cols = table_columns($f);
            $rows = json_arr($a['value_text']);
            $html = '<div class="tbl-wrap"><table class="grid grid-compact"><thead><tr><th>#</th>';
            foreach ($cols as $c) {
                $html .= '<th>' . h($c['label']) . ($c['unit'] ? ' <small>(' . h($c['unit']) . ')</small>' : '') . '</th>';
            }
            $html .= '</tr></thead><tbody>';
            $sums = [];
            foreach ($rows as $i => $r) {
                $html .= '<tr><td class="muted">' . ($i + 1) . '</td>';
                foreach ($cols as $c) {
                    $v = $r[$c['key']] ?? '';
                    if ($c['type'] === 'number' && is_numeric($v)) {
                        $sums[$c['key']] = ($sums[$c['key']] ?? 0) + $v;
                        $html .= '<td class="n">' . h(num($v)) . '</td>';
                    } else {
                        $html .= '<td>' . h($c['type'] === 'date' ? thai_date((string) $v) : $v) . '</td>';
                    }
                }
                $html .= '</tr>';
            }
            if ($sums) {
                $html .= '<tr class="sum"><td>Σ</td>';
                foreach ($cols as $c) {
                    $html .= isset($sums[$c['key']]) ? '<td class="n">' . h(num($sums[$c['key']])) . '</td>' : '<td></td>';
                }
                $html .= '</tr>';
            }
            return $html . '</tbody></table></div>';
        case 'textarea':
            return '<div class="prose">' . nl2br(h($a['value_text'])) . '</div>';
        default:
            return h($a['value_text']);
    }
}

function attachments_html(array $list): string
{
    if (!$list) {
        return '';
    }
    $html = '<ul class="files">';
    foreach ($list as $a) {
        $html .= '<li>' . icon('clip', 14) . ' <a href="' . url('file', ['id' => $a['id']]) . '" target="_blank" rel="noopener">' . h($a['original_name']) . '</a> <small>' . format_bytes((int) $a['size_bytes']) . '</small></li>';
    }
    return $html . '</ul>';
}

function next_request_code(int $fiscalYear): string
{
    $n = (int) q_val('SELECT COUNT(*) FROM requests WHERE fiscal_year = ?', [$fiscalYear]) + 1;
    do {
        $code = sprintf('R%d-%03d', $fiscalYear, $n++);
    } while (q_val('SELECT 1 FROM requests WHERE code = ?', [$code]));
    return $code;
}

function current_fiscal_year_be(): int
{
    $y = (int) date('Y') + 543;
    return (int) date('n') >= 10 ? $y + 1 : $y;
}

/** Duplicate a request (fields, roll-up items, optionally assignments) for the next round. */
function clone_request(int $sourceId, bool $withAssignments, array $overrides = []): int
{
    $src = q_one('SELECT * FROM requests WHERE id = ?', [$sourceId]);
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $fy = (int) ($overrides['fiscal_year'] ?? $src['fiscal_year']);
        q('INSERT INTO requests (code, title, description, purpose, ovec_source, ovec_ref, ovec_url, fiscal_year, round_label, status, rollup_mode, tags, cloned_from, created_by)
           VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)', [
            next_request_code($fy), $overrides['title'] ?? $src['title'], $src['description'], $src['purpose'], $src['ovec_source'], null, $src['ovec_url'],
            $fy, $overrides['round_label'] ?? $src['round_label'], 'draft', $src['rollup_mode'], $src['tags'], $sourceId, user_id() ?: null,
        ]);
        $newId = (int) $pdo->lastInsertId();
        $map = [];
        foreach (q_all('SELECT * FROM request_fields WHERE request_id = ? ORDER BY sort_order, id', [$sourceId]) as $f) {
            q('INSERT INTO request_fields (request_id, field_key, type, label, help, unit, is_required, evidence, options_json, config_json, sort_order) VALUES (?,?,?,?,?,?,?,?,?,?,?)', [
                $newId, $f['field_key'], $f['type'], $f['label'], $f['help'], $f['unit'], $f['is_required'], $f['evidence'], $f['options_json'], $f['config_json'], $f['sort_order'],
            ]);
            $map[(int) $f['id']] = (int) $pdo->lastInsertId();
        }
        foreach (q_all('SELECT * FROM rollup_items WHERE request_id = ?', [$sourceId]) as $it) {
            q('INSERT INTO rollup_items (request_id, item_key, label, unit, agg, field_id, column_key, filter_json, formula, check_expr, manual_value, is_estimate, method_note, decimals, sort_order) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)', [
                $newId, $it['item_key'], $it['label'], $it['unit'], $it['agg'], $map[(int) $it['field_id']] ?? null, $it['column_key'], $it['filter_json'],
                $it['formula'], $it['check_expr'], $it['agg'] === 'manual' ? null : $it['manual_value'], $it['is_estimate'], $it['method_note'], $it['decimals'], $it['sort_order'],
            ]);
        }
        if ($withAssignments) {
            foreach (q_all('SELECT * FROM assignments WHERE request_id = ?', [$sourceId]) as $a) {
                q('INSERT INTO assignments (request_id, user_id, scope_label, note, assigned_by) VALUES (?,?,?,?,?)', [$newId, $a['user_id'], $a['scope_label'], $a['note'], user_id() ?: null]);
            }
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    audit('request.clone', 'request', $newId, ['from' => $sourceId]);
    return $newId;
}

/* ---------- source documents (สำเนาต้นเรื่อง) of a request ---------- */

function request_source_types(): array
{
    return array_intersect_key(allowed_upload_types(), array_flip(['pdf', 'jpg', 'jpeg', 'png', 'webp', 'docx', 'xlsx', 'xls']));
}

/** @return array{0: int, 1: string[]} [stored count, error messages] from $_FILES['source_files'][] */
function store_request_files(int $requestId): array
{
    $errors = [];
    $count = 0;
    $f = $_FILES['source_files'] ?? null;
    if (!$f || !is_array($f['name'] ?? null)) {
        return [0, []];
    }
    $maxBytes = max(1, (int) setting('upload_max_mb', '10')) * 1048576;
    $types = request_source_types();
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    foreach ($f['name'] as $i => $orig) {
        $err = $f['error'][$i] ?? UPLOAD_ERR_NO_FILE;
        if ($err === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        $orig = basename((string) $orig);
        if ($err !== UPLOAD_ERR_OK) {
            $errors[] = "อัปโหลด \"{$orig}\" ไม่สำเร็จ (รหัส {$err}) — ไฟล์อาจใหญ่เกินที่เซิร์ฟเวอร์กำหนด";
            continue;
        }
        $tmp = $f['tmp_name'][$i];
        $size = (int) $f['size'][$i];
        $ext = strtolower(pathinfo($orig, PATHINFO_EXTENSION));
        if (!isset($types[$ext])) {
            $errors[] = "ไม่รับไฟล์ชนิด .{$ext} ({$orig}) — รับ " . implode(', ', array_keys($types));
            continue;
        }
        if ($size > $maxBytes) {
            $errors[] = "\"{$orig}\" ใหญ่เกิน " . setting('upload_max_mb', '10') . ' MB';
            continue;
        }
        $mime = (string) $finfo->file($tmp);
        if (!in_array($mime, $types[$ext], true)) {
            $errors[] = "\"{$orig}\" มีเนื้อไฟล์ไม่ตรงกับนามสกุล ({$mime})";
            continue;
        }
        $sub = 'requests/' . date('Y/m');
        $dir = UPLOAD_DIR . '/' . $sub;
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            $errors[] = 'สร้างโฟลเดอร์เก็บไฟล์ไม่ได้ — ตรวจสิทธิ์ storage/uploads';
            continue;
        }
        $stored = $sub . '/' . bin2hex(random_bytes(16)) . '.' . $ext;
        if (!move_uploaded_file($tmp, UPLOAD_DIR . '/' . $stored)) {
            $errors[] = "บันทึก \"{$orig}\" ไม่สำเร็จ";
            continue;
        }
        q('INSERT INTO request_files (request_id, original_name, stored_name, mime, size_bytes, sha256, uploaded_by) VALUES (?,?,?,?,?,?,?)', [
            $requestId, mb_substr($orig, 0, 255), $stored, $mime, $size, hash_file('sha256', UPLOAD_DIR . '/' . $stored), user_id(),
        ]);
        $count++;
    }
    if ($count) {
        audit('request.file_add', 'request', $requestId, ['count' => $count]);
    }
    return [$count, $errors];
}

function request_files(int $requestId): array
{
    try {
        return q_all('SELECT * FROM request_files WHERE request_id = ? ORDER BY id', [$requestId]);
    } catch (Throwable $e) {
        return []; // table not migrated yet
    }
}

function delete_request_file(int $id, int $requestId): void
{
    $f = q_one('SELECT * FROM request_files WHERE id = ? AND request_id = ?', [$id, $requestId]);
    if (!$f) {
        return;
    }
    $path = UPLOAD_DIR . '/' . $f['stored_name'];
    if (is_file($path) && str_starts_with(realpath($path) ?: '', realpath(UPLOAD_DIR) ?: '//')) {
        @unlink($path);
    }
    q('DELETE FROM request_files WHERE id = ?', [$id]);
    audit('request.file_delete', 'request', $requestId, ['name' => $f['original_name']]);
}

/** Who may open a request's source documents: managers/viewers, or anyone assigned to it. */
function can_see_request_files(int $requestId): bool
{
    if (can_view_all()) {
        return true;
    }
    return (bool) q_val("SELECT COUNT(*) FROM assignments a JOIN requests r ON r.id = a.request_id
        WHERE a.request_id = ? AND a.user_id = ? AND r.status <> 'draft'", [$requestId, user_id()]);
}

function request_files_html(array $list): string
{
    if (!$list) {
        return '';
    }
    $html = '<ul class="files srcfiles">';
    foreach ($list as $f) {
        $ext = strtoupper(pathinfo($f['original_name'], PATHINFO_EXTENSION));
        $html .= '<li><span class="filetype filetype-' . h(strtolower($ext)) . '">' . h($ext) . '</span><a href="' . url('reqfile', ['id' => $f['id']]) . '" target="_blank" rel="noopener">'
            . h($f['original_name']) . '</a> <small>' . format_bytes((int) $f['size_bytes']) . '</small></li>';
    }
    return $html . '</ul>';
}

/* ---------- share link (ลิงก์ตอบแบบฟอร์ม) ---------- */

function new_share_token(): string
{
    return rtrim(strtr(base64_encode(random_bytes(12)), '+/', '-_'), '=');
}

/** Ensure the request has a share token; returns it (null when the column is not migrated yet). */
function request_share_token(array $req): ?string
{
    if (!array_key_exists('share_token', $req)) {
        return null;
    }
    if (!$req['share_token']) {
        $req['share_token'] = new_share_token();
        q('UPDATE requests SET share_token = ? WHERE id = ?', [$req['share_token'], $req['id']]);
    }
    return $req['share_token'];
}

/** Absolute URL of a route, for links that are copied and sent to people. */
function absolute_url(string $route, array $params = []): string
{
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
    if (!preg_match('/^[A-Za-z0-9.\-]+(:\d+)?$/', $host)) {
        $host = 'localhost';
    }
    $dir = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php'))), '/');
    return ($https ? 'https' : 'http') . '://' . $host . $dir . '/' . url($route, $params);
}

function share_url(string $token): string
{
    return absolute_url('answer', ['t' => $token]);
}

/** "Answering as" strip: makes clear which account is filling in the form. */
function identity_bar(array $me, ?array $assignee = null, ?string $token = null): string
{
    $u = q_one('SELECT u.full_name, u.username, u.position, d.name AS dept FROM users u LEFT JOIN departments d ON d.id = u.department_id WHERE u.id = ?', [$me['id']]);
    $meta = array_filter([$u['username'] ?? '', $u['position'] ?? '', $u['dept'] ?? '']);
    $switch = url('logout', $token ? ['t' => $token] : []);
    $html = '<div class="whoami' . ($assignee && (int) $assignee['user_id'] !== (int) $me['id'] ? ' whoami-proxy' : '') . '" role="note">'
        . '<span class="avatar">' . h(initials($me['full_name'])) . '</span><div class="whoami-text">';
    if ($assignee && (int) $assignee['user_id'] !== (int) $me['id']) {
        $html .= '<small>คุณกำลังกรอกแทน</small><b>' . h($assignee['full_name']) . '</b><span>โดยบัญชี ' . h($me['full_name']) . ' (' . h(implode(' · ', $meta)) . ') — ระบบบันทึกว่าคุณเป็นผู้แก้ไข</span>';
    } else {
        $html .= '<small>กำลังตอบในนามของ</small><b>' . h($me['full_name']) . '</b><span>' . h(implode(' · ', $meta)) . '</span>';
    }
    $html .= '</div><a class="btn btn-sm btn-ghost" href="' . h($switch) . '">' . icon('logout', 15) . ' ไม่ใช่คุณ? เปลี่ยนบัญชี</a></div>';
    return $html;
}

/* ---------- entering data on someone's behalf ---------- */

function source_methods(): array
{
    return ['interview' => 'สัมภาษณ์', 'survey' => 'ร่วมสำรวจ', 'paper' => 'แบบฟอร์มกระดาษ', 'phone' => 'โทรศัพท์ / ข้อความ', 'other' => 'อื่น ๆ'];
}

/** True when a coordinator (not the assignee) has keyed in this assignment's data. */
function is_proxy_entry(array $a): bool
{
    return !empty($a['entered_by']) && (int) $a['entered_by'] !== (int) $a['user_id'];
}

/** One-line provenance: "กรอกแทนโดย X · ข้อมูลจาก Y · วิธี: แบบฟอร์มกระดาษ · 16 ธ.ค. 2569". */
function proxy_source_line(array $a): string
{
    if (!is_proxy_entry($a)) {
        return '';
    }
    $by = (string) (q_val('SELECT full_name FROM users WHERE id = ?', [(int) $a['entered_by']]) ?: 'ผู้ประสาน');
    $parts = ['กรอกแทนโดย ' . $by];
    if (!empty($a['source_person'])) {
        $parts[] = 'ข้อมูลจาก ' . $a['source_person'];
    }
    if (!empty($a['source_method'])) {
        $parts[] = 'วิธี: ' . (source_methods()[$a['source_method']] ?? $a['source_method']);
    }
    if (!empty($a['source_date'])) {
        $parts[] = 'เมื่อ ' . thai_date($a['source_date']);
    }
    return implode(' · ', $parts);
}

function proxy_source_html(array $a): string
{
    $line = proxy_source_line($a);
    if ($line === '') {
        return '';
    }
    return '<div class="proxy-note">' . icon('pen', 16) . '<div><b>ข้อมูลชุดนี้กรอกแทนผู้ได้รับมอบหมาย</b><span>' . h($line) . '</span>'
        . (!empty($a['source_note']) ? '<small>' . h($a['source_note']) . '</small>' : '') . '</div></div>';
}

/** Save who keyed the data in and where it came from. Returns an error message for submit when incomplete. */
function save_proxy_source(array $a, array $me, array $post): ?string
{
    $method = (string) ($post['source_method'] ?? '');
    $method = isset(source_methods()[$method]) ? $method : null;
    $person = trim(mb_substr((string) ($post['source_person'] ?? ''), 0, 191));
    $date = (string) ($post['source_date'] ?? '');
    $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) && strtotime($date) ? $date : null;
    $note = trim(mb_substr((string) ($post['source_note'] ?? ''), 0, 500));
    q('UPDATE assignments SET entered_by = ?, source_person = ?, source_method = ?, source_date = ?, source_note = ? WHERE id = ?',
        [$me['id'], $person !== '' ? $person : null, $method, $date, $note !== '' ? $note : null, $a['id']]);
    if ($person === '' || $method === null) {
        return 'กรอกแทน: ระบุว่าข้อมูลได้มาจากใคร และได้มาด้วยวิธีใด';
    }
    return null;
}
