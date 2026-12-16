<?php
declare(strict_types=1);

/* CSV of every detailed answer (one row per person, tables flattened one row per table row). */
require_role('admin', 'coordinator', 'viewer');
$id = input_int('id');
$req = q_one('SELECT * FROM requests WHERE id = ?', [$id]);
if (!$req) {
    redirect('requests');
}
$fields = array_values(array_filter(request_fields($id), static fn ($f) => !in_array($f['type'], ['section', 'file'], true)));
$assignments = q_all('SELECT a.*, u.full_name, d.name AS dept FROM assignments a JOIN users u ON u.id = a.user_id LEFT JOIN departments d ON d.id = u.department_id WHERE a.request_id = ? ORDER BY u.full_name', [$id]);
audit('request.export', 'request', $id);

$fn = preg_replace('/[^A-Za-z0-9\-]/', '_', $req['code']) . '_detail_' . date('Ymd_His') . '.csv';
header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $fn . '"');
$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF"); // BOM so Excel reads Thai correctly

$head = ['รหัสงาน', 'ผู้ให้ข้อมูล', 'สังกัด', 'ขอบเขต', 'สถานะ', 'ส่งเมื่อ', 'ไฟล์หลักฐาน'];
foreach ($fields as $f) {
    if ($f['type'] === 'table') {
        $head[] = $f['field_key'] . ': แถวที่';
        foreach (table_columns($f) as $c) {
            $head[] = $f['field_key'] . '.' . $c['key'] . ' ' . $c['label'];
        }
    } else {
        $head[] = $f['field_key'] . ' ' . mb_strimwidth($f['label'], 0, 80, '…');
    }
}
function csv_safe(array $row): array
{
    return array_map(static function ($v) {
        $v = (string) ($v ?? '');
        return ($v !== '' && !is_numeric($v) && str_contains('=+-@', $v[0])) ? "'" . $v : $v;
    }, $row);
}

fputcsv($out, csv_safe($head));

foreach ($assignments as $a) {
    $ans = load_answers((int) $a['id']);
    $nFiles = (int) q_val('SELECT COUNT(*) FROM attachments WHERE assignment_id = ?', [$a['id']]);
    $base = [$a['id'], $a['full_name'], $a['dept'], $a['scope_label'], assignment_status_labels()[$a['status']], $a['submitted_at'], $nFiles];
    // how many lines does this person need? (max rows across table fields)
    $maxRows = 1;
    foreach ($fields as $f) {
        if ($f['type'] === 'table') {
            $maxRows = max($maxRows, count(json_arr($ans[(int) $f['id']]['value_text'] ?? null)));
        }
    }
    for ($i = 0; $i < $maxRows; $i++) {
        $line = $base;
        foreach ($fields as $f) {
            $v = $ans[(int) $f['id']]['value_text'] ?? '';
            if ($f['type'] === 'table') {
                $rows = json_arr($v);
                $row = $rows[$i] ?? null;
                $line[] = $row ? $i + 1 : '';
                foreach (table_columns($f) as $c) {
                    $line[] = $row[$c['key']] ?? '';
                }
            } elseif ($i > 0) {
                $line[] = '';
            } elseif ($f['type'] === 'multi') {
                $line[] = implode(', ', json_arr($v));
            } else {
                $line[] = $v;
            }
        }
        fputcsv($out, csv_safe($line));
    }
}
fclose($out);
exit;
