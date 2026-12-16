<?php
declare(strict_types=1);

/*
 * นำเข้าข้อมูลนักเรียนจากไฟล์ส่งออก ศธ.02 (Student List)
 * PDPA: เก็บเฉพาะฟิลด์ที่ใช้คำนวณตัวชี้วัด — ไม่เก็บชื่อ ที่อยู่ เบอร์โทร ข้อมูลผู้ปกครอง รายได้ ศาสนา
 * เลขประจำตัวประชาชนเก็บเป็น HMAC-SHA256 (คีย์ของระบบใน config) ใช้จับคู่คนเดียวกันข้ามระเบียนเท่านั้น
 */

/** หัวคอลัมน์ ศธ.02 → ฟิลด์ในระบบ (ชื่อซ้ำถูกเปลี่ยนเป็น _2 ตอนอ่าน) */
function sd02_column_map(): array
{
    return [
        'รหัสประจำตัว' => 'student_code',
        'เลขประจำตัวประชาชน' => 'citizen_id',
        'ระดับชั้น' => 'class_level',
        'ประเภทนักเรียน' => 'student_type',
        'รูปแบบการศึกษา' => 'edu_mode',
        'ประเภทวิชา' => 'faculty',
        'สาขาวิชา_2' => 'major',
        'สาขาวิชา' => 'major_coded',
        'สาขางาน_2' => 'track',
        'สาขางาน' => 'track_coded',
        'กลุ่มอาชีพ' => 'career_group',
        'กลุ่มเรียน' => 'class_group',
        'ปีที่เข้าเรียน' => 'entry_year',
        'เทอมที่เข้าเรียน' => 'entry_term',
        'วันที่เข้าเรียน' => 'entry_date',
        'สถานะนักเรียน' => 'status',
        'เหตุที่ออก' => 'exit_reason',
        'วันที่ออกจากสถานศึกษา' => 'exit_date',
        'ปีการศึกษาที่จบ' => 'grad_year',
        'เทอมที่สำเร็จการศึกษา' => 'grad_term',
        'สถานะการสำเร็จ' => 'grad_type',
        'คะแนนเฉลี่ยสะสม' => 'gpax',
        'หน่วยกิตสะสม' => 'credits',
        'วันที่สอบมาตรฐานวิชาชีพ' => 'std_exam_date',
        'ชื่อสถานศึกษาที่เรียนคู่ทวิศึกษา' => 'dual_school',
        'ประเภทความพิการ' => 'disability',
        'การศึกษาทวิวุฒิ' => 'dual_degree',
    ];
}

/** คอลัมน์ที่ต้องมีจึงจะนำเข้าได้ */
function sd02_required(): array
{
    return ['รหัสประจำตัว', 'ประเภทนักเรียน', 'ปีที่เข้าเรียน', 'วันที่เข้าเรียน', 'สถานะนักเรียน'];
}

/** แปลงวันที่ ศธ.02 (dd/mm/yyyy พ.ศ., Y-m-d, หรือ Excel serial) → Y-m-d ค.ศ. */
function sd02_date(mixed $v): ?string
{
    if ($v === null) {
        return null;
    }
    if (is_float($v) || is_int($v)) {
        return $v > 0 ? excel_serial_to_date((float) $v) : null;
    }
    $s = trim((string) $v);
    if ($s === '' || $s === '-') {
        return null;
    }
    if (preg_match('#^(\d{1,2})[/.-](\d{1,2})[/.-](\d{4})#', $s, $m)) {
        [$d, $mo, $y] = [(int) $m[1], (int) $m[2], (int) $m[3]];
    } elseif (preg_match('#^(\d{4})-(\d{1,2})-(\d{1,2})#', $s, $m)) {
        [$y, $mo, $d] = [(int) $m[1], (int) $m[2], (int) $m[3]];
    } elseif (is_numeric($s)) {
        return excel_serial_to_date((float) $s);
    } else {
        return null;
    }
    if ($y > 2400) {
        $y -= 543;
    }
    return checkdate($mo, $d, $y) ? sprintf('%04d-%02d-%02d', $y, $mo, $d) : null;
}

function sd02_text(mixed $v, int $max = 255): ?string
{
    if ($v === null) {
        return null;
    }
    if (is_float($v) && floor($v) === $v) {
        $v = (string) (int) $v;
    }
    $s = trim(preg_replace('/\s+/u', ' ', (string) $v));
    return $s === '' || $s === '-' ? null : mb_substr($s, 0, $max);
}

function citizen_hash(?string $id): ?string
{
    $digits = preg_replace('/\D/', '', (string) $id);
    if ($digits === '') {
        return null;
    }
    $key = (string) (app_config()['app']['key'] ?? '');
    if ($key === '') {
        throw new RuntimeException('ไม่พบคีย์ของระบบใน config — รัน install.php ใหม่');
    }
    return hash_hmac('sha256', $digits, $key);
}

/** ระดับจากหลักที่ 3 ของรหัสประจำตัว (2 = ปวช., 3 = ปวส.) หรือจากระดับชั้น */
function sd02_level(string $code, ?string $classLevel): string
{
    $d = $code[2] ?? '';
    if ($d === '2') {
        return 'ปวช.';
    }
    if ($d === '3') {
        return 'ปวส.';
    }
    $cl = (string) $classLevel;
    foreach (['ปวช.', 'ปวส.', 'ป.ตรี', 'ทล.บ.'] as $l) {
        if (str_contains($cl, rtrim($l, '.'))) {
            return $l;
        }
    }
    return 'อื่น ๆ';
}

function sd02_system(?string $type): string
{
    $t = (string) $type;
    if (str_contains($t, 'ทวิภาคี')) {
        return 'ทวิภาคี';
    }
    if (str_contains($t, 'ทวิศึกษา')) {
        return 'ทวิศึกษา';
    }
    return 'ปกติ';
}

/** วันที่จบโดยประมาณ (ใช้เมื่อไฟล์ไม่ระบุวันที่ออก) — สิ้นภาคเรียนที่จบ */
function sd02_grad_left_on(?int $gradYearBe, ?string $term): ?string
{
    if (!$gradYearBe) {
        return null;
    }
    $y = $gradYearBe - 543;
    return match (strtoupper((string) $term)) {
        '1' => sprintf('%04d-10-31', $y),
        'S', '3' => sprintf('%04d-05-31', $y + 1),
        default => sprintf('%04d-03-31', $y + 1),
    };
}

/**
 * อ่านไฟล์ ศธ.02 หนึ่งไฟล์ → แถวที่ทำความสะอาดแล้ว
 * @return array{rows: array<int,array>, warnings: string[], sheet: string, header_row: int}
 */
function sd02_read_file(string $path, string $originalName): array
{
    $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
    $warnings = [];
    if ($ext === 'csv') {
        $gen = (static function () use ($path): Generator {
            $fh = fopen($path, 'r');
            $n = 0;
            while (($r = fgetcsv($fh, 0, ',', '"', '')) !== false) {
                if ($n === 0 && isset($r[0])) {
                    $r[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $r[0]);
                }
                yield ++$n => $r;
            }
            fclose($fh);
        })();
        $sheet = 'CSV';
    } else {
        $x = new XlsxReader($path);
        $names = $x->sheetNames();
        $sheet = in_array('Student List', $names, true) ? 'Student List' : ($names[0] ?? '');
        if ($sheet !== 'Student List') {
            $warnings[] = "ไม่พบชีต Student List ใช้ชีต \"{$sheet}\" แทน";
        }
        $gen = $x->rows($sheet);
    }

    $header = null;
    $headerRow = 0;
    $idx = [];
    $out = [];
    $map = sd02_column_map();
    foreach ($gen as $rn => $cells) {
        if ($header === null) {
            $first = null;
            foreach ($cells as $c) {
                if ($c !== null && trim((string) $c) !== '') {
                    $first = trim((string) $c);
                    break;
                }
            }
            if ($first === 'ลำดับ') {
                $header = [];
                $seen = [];
                foreach ($cells as $i => $c) {
                    $name = trim((string) $c);
                    if ($name === '') {
                        continue;
                    }
                    $seen[$name] = ($seen[$name] ?? 0) + 1;
                    $header[$i] = $seen[$name] > 1 ? $name . '_' . $seen[$name] : $name;
                }
                $headerRow = (int) $rn;
                $missing = array_diff(sd02_required(), $header);
                if ($missing) {
                    throw new RuntimeException('ไฟล์ ' . $originalName . ' ไม่มีคอลัมน์ที่จำเป็น: ' . implode(', ', $missing));
                }
                foreach ($header as $i => $name) {
                    if (isset($map[$name])) {
                        $idx[$map[$name]] = $i;
                    }
                }
                foreach (['เลขประจำตัวประชาชน', 'วันที่ออกจากสถานศึกษา', 'ปีการศึกษาที่จบ'] as $opt) {
                    if (!in_array($opt, $header, true)) {
                        $warnings[] = "{$originalName}: ไม่มีคอลัมน์ {$opt} — ตัวชี้วัดที่ใช้คอลัมน์นี้จะไม่ครบ";
                    }
                }
            } elseif ($rn > 30) {
                throw new RuntimeException('ไม่พบแถวหัวคอลัมน์ (แถวที่ขึ้นต้นด้วย "ลำดับ") ในไฟล์ ' . $originalName);
            }
            continue;
        }
        $get = static fn (string $f) => isset($idx[$f]) ? ($cells[$idx[$f]] ?? null) : null;
        $code = sd02_text($get('student_code'), 20);
        if ($code === null) {
            continue;
        }
        $code = preg_replace('/\s+/', '', $code);
        $type = sd02_text($get('student_type'), 64);
        $status = sd02_text($get('status'), 48);
        $exitReason = sd02_text($get('exit_reason'));
        $entryYear = (int) preg_replace('/\D/', '', (string) sd02_text($get('entry_year'), 8));
        if ($entryYear < 2400 && preg_match('/^\d{2}/', $code, $m)) {
            $entryYear = 2500 + (int) $m[0];
        }
        $gradYear = (int) preg_replace('/\D/', '', (string) sd02_text($get('grad_year'), 8)) ?: null;
        $exitDate = sd02_date($get('exit_date'));
        $gradTerm = sd02_text($get('grad_term'), 4);
        $major = sd02_text($get('major'), 160);
        if ($major === null && ($mc = sd02_text($get('major_coded'), 160))) {
            $major = trim((string) preg_replace('/^\d+\s*-\s*/u', '', $mc));
        }
        $track = sd02_text($get('track'), 160);
        if ($track === null && ($tc = sd02_text($get('track_coded'), 160))) {
            $track = trim((string) preg_replace('/^\d+\s*-\s*/u', '', $tc));
        }
        $gpax = $get('gpax');
        $credits = $get('credits');
        $isGrad = $status !== null && str_contains($status, 'สำเร็จ');
        $out[] = [
            'student_code' => $code,
            'citizen_hash' => citizen_hash(sd02_text($get('citizen_id'), 32)),
            'level' => sd02_level($code, sd02_text($get('class_level'))),
            'student_type' => $type,
            'system' => sd02_system($type),
            'edu_mode' => sd02_text($get('edu_mode'), 32),
            'faculty' => sd02_text($get('faculty'), 120),
            'major' => $major,
            'track' => $track,
            'career_group' => sd02_text($get('career_group'), 160),
            'class_group' => sd02_text($get('class_group'), 64),
            'entry_year' => $entryYear ?: null,
            'entry_term' => sd02_text($get('entry_term'), 4),
            'entry_date' => sd02_date($get('entry_date')),
            'status' => $status,
            'exit_reason' => $exitReason,
            'exit_date' => $exitDate,
            'left_on' => $exitDate ?? ($isGrad ? sd02_grad_left_on($gradYear, $gradTerm) : null),
            'grad_year' => $gradYear,
            'grad_term' => $gradTerm,
            'grad_type' => sd02_text($get('grad_type'), 64),
            'gpax' => is_numeric($gpax) ? round((float) $gpax, 2) : null,
            'credits' => is_numeric($credits) ? (float) $credits : null,
            'std_exam_date' => sd02_date($get('std_exam_date')),
            'dual_school' => sd02_text($get('dual_school'), 160),
            'disability' => sd02_text($get('disability'), 120),
            'dual_degree' => sd02_text($get('dual_degree'), 64),
            'is_duplicate' => ($type === 'ผู้เข้าเรียน' && $exitReason !== null && str_contains($exitReason, 'เปลี่ยนสภาพ')) ? 1 : 0,
            'source_file' => mb_substr($originalName, 0, 160),
        ];
    }
    if ($header === null) {
        throw new RuntimeException('ไม่พบแถวหัวคอลัมน์ (แถวที่ขึ้นต้นด้วย "ลำดับ") ในไฟล์ ' . $originalName);
    }
    return ['rows' => $out, 'warnings' => $warnings, 'sheet' => $sheet, 'header_row' => $headerRow];
}

/**
 * นำเข้าหลายไฟล์เป็นชุดเดียว (เช่น กำลังศึกษา + พักการเรียน + พ้นสภาพ + ลาออก + สำเร็จการศึกษา)
 * @param array<int,array{path:string,name:string}> $files
 */
function sd02_import(array $files, ?string $exportedOn, ?string $note, bool $activate): array
{
    $all = [];
    $warnings = [];
    $fileInfo = [];
    foreach ($files as $f) {
        $r = sd02_read_file($f['path'], $f['name']);
        $warnings = array_merge($warnings, $r['warnings']);
        $fileInfo[] = ['name' => $f['name'], 'rows' => count($r['rows']), 'sheet' => $r['sheet'], 'header_row' => $r['header_row']];
        foreach ($r['rows'] as $row) {
            if (isset($all[$row['student_code']])) {
                $warnings[] = 'รหัส ' . $row['student_code'] . ' ซ้ำในไฟล์ ' . $row['source_file'] . ' (ใช้ระเบียนล่าสุด)';
            }
            $all[$row['student_code']] = $row;
        }
    }
    if (!$all) {
        throw new RuntimeException('ไม่พบข้อมูลนักเรียนในไฟล์ที่อัปโหลด');
    }

    // กฎ: ระเบียนผู้เข้าเรียนที่เปลี่ยนสภาพ → จัดระบบ (ปกติ/ทวิภาคี/ทวิศึกษา) ตามระเบียนใหม่ของคนเดียวกัน
    $byHash = [];
    foreach ($all as $code => $r) {
        if ($r['citizen_hash'] && !$r['is_duplicate']) {
            $byHash[$r['citizen_hash'] . '|' . $r['level']][] = $code;
        }
    }
    foreach ($all as $code => $r) {
        if ($r['is_duplicate'] && $r['citizen_hash']) {
            foreach ($byHash[$r['citizen_hash'] . '|' . $r['level']] ?? [] as $succ) {
                if ($all[$succ]['entry_date'] && (!$r['exit_date'] || $all[$succ]['entry_date'] >= $r['exit_date'])) {
                    $all[$code]['system'] = $all[$succ]['system'];
                    break;
                }
            }
        }
    }
    if (count(array_filter($all, static fn ($r) => $r['citizen_hash'] === null)) === count($all)) {
        $warnings[] = 'ไม่มีเลขประจำตัวประชาชนในไฟล์ — ตัวชี้วัด "กลับเข้าสู่ระบบ" คำนวณไม่ได้';
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        q('INSERT INTO student_imports (exported_on, note, files_json, row_count, warnings_json, imported_by) VALUES (?,?,?,?,?,?)', [
            $exportedOn, $note, json_encode($fileInfo, JSON_UNESCAPED_UNICODE), count($all),
            json_encode(array_slice($warnings, 0, 200), JSON_UNESCAPED_UNICODE), user_id() ?: null,
        ]);
        $importId = (int) $pdo->lastInsertId();
        $cols = array_keys(reset($all));
        $chunk = [];
        $flush = static function () use (&$chunk, $cols, $importId): void {
            if (!$chunk) {
                return;
            }
            $ph = '(' . implode(',', array_fill(0, count($cols) + 1, '?')) . ')';
            $sql = 'INSERT INTO students (import_id,`' . implode('`,`', $cols) . '`) VALUES ' . implode(',', array_fill(0, count($chunk), $ph));
            $params = [];
            foreach ($chunk as $r) {
                $params[] = $importId;
                foreach ($cols as $c) {
                    $params[] = $r[$c];
                }
            }
            q($sql, $params);
            $chunk = [];
        };
        foreach ($all as $r) {
            $chunk[] = $r;
            if (count($chunk) >= 300) {
                $flush();
            }
        }
        $flush();
        if ($activate) {
            q('UPDATE student_imports SET is_active = (id = ?)', [$importId]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    return ['id' => $importId, 'rows' => count($all), 'warnings' => $warnings, 'files' => $fileInfo];
}

function active_student_import(): ?array
{
    static $cache = false;
    if ($cache === false) {
        try {
            $cache = q_one('SELECT * FROM student_imports WHERE is_active = 1 ORDER BY id DESC LIMIT 1') ?: null;
        } catch (Throwable $e) {
            $cache = null;
        }
    }
    return $cache;
}

/**
 * Import observations, made readable: duplicate student codes are grouped by file
 * into a table with the codes as chips; anything else is a short list.
 */
function import_warnings_html(array $warn): string
{
    $dups = [];
    $other = [];
    foreach ($warn as $w) {
        if (preg_match('/^รหัส (\S+) ซ้ำในไฟล์ (.+) \(ใช้ระเบียนล่าสุด\)$/u', (string) $w, $m)) {
            $dups[$m[2]][] = $m[1];
        } else {
            $other[] = (string) $w;
        }
    }
    $nDup = array_sum(array_map('count', $dups));
    $parts = [];
    if ($other) {
        $parts[] = 'อื่น ๆ ' . count($other);
    }
    if ($nDup) {
        $parts[] = 'รหัสซ้ำ ' . $nDup;
    }
    $html = '<details class="iwarn"><summary>' . icon('alert', 15) . ' ข้อสังเกต ' . count($warn) . ' รายการ <small>(' . h(implode(' · ', $parts)) . ')</small></summary><div class="iwarn-body">';
    if ($other) {
        $html .= '<ul class="iwarn-list">';
        foreach ($other as $o) {
            $html .= '<li>' . h($o) . '</li>';
        }
        $html .= '</ul>';
    }
    if ($dups) {
        $html .= '<p class="iwarn-sub"><b>รหัสนักเรียนซ้ำในไฟล์เดียวกัน</b> — ระบบนับระเบียนล่าสุดของแต่ละรหัสเพียงครั้งเดียว ตรวจใน ศธ.02 ว่าเป็นการบันทึกซ้ำหรือไม่</p>'
            . '<div class="tbl-wrap"><table class="grid grid-compact iwarn-tbl"><thead><tr><th>ไฟล์</th><th class="n">จำนวน</th><th>รหัสที่ซ้ำ</th></tr></thead><tbody>';
        foreach ($dups as $file => $codes) {
            $codes = array_values(array_unique($codes));
            sort($codes);
            $html .= '<tr><td class="iwarn-file">' . h($file) . '</td><td class="n">' . count($codes) . '</td><td><div class="code-chips">';
            foreach ($codes as $c) {
                $html .= '<code>' . h($c) . '</code>';
            }
            $html .= '</div></td></tr>';
        }
        $html .= '</tbody></table></div>';
    }
    return $html . '</div></details>';
}
