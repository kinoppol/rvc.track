<?php
declare(strict_types=1);

/*
 * ตัวชี้วัดอัตโนมัติจากข้อมูล ศธ.02 ตามกฎใน EMVS_Requirements หัวข้อ 3.3
 * ทุกตัวชี้วัดคืน "เงื่อนไข" เป็นข้อความ เพื่อให้ตอบได้ว่าตัวเลขมาจากไหน (traceable)
 */

const IND_STD_DAYS = [['06-10', '10 มิ.ย. (ภาคเรียนที่ 1)'], ['11-10', '10 พ.ย. (ภาคเรียนที่ 2)']];

/** ปีการศึกษา (พ.ศ.) ของวันที่ ค.ศ. — 1 พ.ค. ถึง 30 เม.ย. */
function academic_year_of(string $date): int
{
    $y = (int) substr($date, 0, 4);
    $m = (int) substr($date, 5, 2);
    return ($m >= 5 ? $y : $y - 1) + 543;
}

/** @return array{0:string,1:string} ช่วงวันที่ ค.ศ. ของปีการศึกษา Y (พ.ศ.) */
function academic_year_range(int $yBe): array
{
    $y = $yBe - 543;
    return [sprintf('%04d-05-01', $y), sprintf('%04d-04-30', $y + 1)];
}

function current_academic_year_be(): int
{
    return academic_year_of(date('Y-m-d'));
}

/** ชั้นปี ณ ปีการศึกษา Y = Y − ปีที่เข้าเรียน + 1 (ปวช. ≤ 3, ปวส. ≤ 2) */
function class_year_at(array $r, int $yBe): int
{
    if (!$r['entry_year']) {
        return 0;
    }
    $n = $yBe - (int) $r['entry_year'] + 1;
    $max = $r['level'] === 'ปวส.' ? 2 : 3;
    return max(1, min($max, $n));
}

function scurve_groups(): array
{
    return [
        'ท่องเที่ยว' => ['การโรงแรม', 'การท่องเที่ยว'],
        'อาหารแห่งอนาคต' => ['อาหารและโภชนาการ'],
        'ดิจิทัล' => ['คอมพิวเตอร์ธุรกิจ', 'เทคโนโลยีธุรกิจดิจิทัล', 'ดิจิทัลกราฟิก', 'คอมพิวเตอร์กราฟิก', 'เทคโนโลยีสารสนเทศ'],
        'โลจิสติกส์' => ['โลจิสติกส์', 'การจัดการโลจิสติกส์และซัพพลายเชน'],
    ];
}

function scurve_group_of(?string $major): ?string
{
    $m = trim((string) $major);
    if ($m === '') {
        return null;
    }
    foreach (scurve_groups() as $g => $list) {
        if (in_array($m, $list, true)) {
            return $g;
        }
    }
    return null;
}

function ind_rows(?int $importId): array
{
    static $cache = [];
    if (!$importId) {
        return [];
    }
    if (!isset($cache[$importId])) {
        $cache[$importId] = q_all('SELECT student_code, citizen_hash, level, student_type, `system`, edu_mode, major, class_group, entry_year, entry_date,
            status, exit_reason, exit_date, left_on, grad_year, grad_term, grad_type, gpax, std_exam_date, dual_school, disability, is_duplicate
            FROM students WHERE import_id = ?', [$importId]);
    }
    return $cache[$importId];
}

function ind_in_school(array $r, string $d): bool
{
    return $r['entry_date'] !== null && $r['entry_date'] <= $d && ($r['left_on'] === null || $r['left_on'] > $d);
}

function ind_is_left(array $r): bool
{
    $s = (string) $r['status'];
    return str_contains($s, 'พ้นสภาพ') || str_contains($s, 'ลาออก');
}

function ind_is_grad(array $r): bool
{
    return str_contains((string) $r['status'], 'สำเร็จ');
}

function ind_no_disability(?string $v): bool
{
    $v = trim((string) $v);
    return $v === '' || in_array($v, ['ไม่มี', 'ไม่พิการ', 'ปกติ', '-', 'ไม่ระบุ'], true);
}

function ind_param_defs(): array
{
    return [
        'year' => 'ปีการศึกษา (พ.ศ.)',
        'date' => 'ณ วันที่',
        'level' => 'ระดับ',
        'system' => 'ระบบ',
        'class_year' => 'ชั้นปี',
        'include_transfer' => 'รวมผู้ย้ายสถานศึกษา/ศึกษาต่อ',
        'scurve' => 'เฉพาะสาขา S-curve',
        'of' => 'นับค่าที่ไม่ซ้ำของ',
    ];
}

/** Normalise and fill default parameters. */
function ind_params(array $p): array
{
    $out = [];
    $year = (int) ($p['year'] ?? 0);
    $date = (string) ($p['date'] ?? '');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        $date = '';
    }
    if ($year < 2400) {
        $year = $date !== '' ? academic_year_of($date) : current_academic_year_be();
    }
    $out['year'] = $year;
    $out['date'] = $date !== '' ? $date : sprintf('%04d-06-10', $year - 543);
    $out['level'] = in_array($p['level'] ?? '', ['ปวช.', 'ปวส.'], true) ? $p['level'] : '';
    $out['system'] = in_array($p['system'] ?? '', ['ปกติ', 'ทวิภาคี', 'ทวิศึกษา'], true) ? $p['system'] : '';
    $out['class_year'] = max(0, min(3, (int) ($p['class_year'] ?? 0)));
    $out['include_transfer'] = !empty($p['include_transfer']) ? 1 : 0;
    $out['scurve'] = !empty($p['scurve']) ? 1 : 0;
    $out['of'] = in_array($p['of'] ?? '', ['major', 'dual_school', 'class_group'], true) ? $p['of'] : 'major';
    return $out;
}

/** Common filters: level / system / class year (ณ ปีการศึกษา Y). */
function ind_filter(array $rows, array $p, bool $byClass = true): array
{
    return array_values(array_filter($rows, static function ($r) use ($p, $byClass) {
        if ($p['level'] !== '' && $r['level'] !== $p['level']) {
            return false;
        }
        if ($p['system'] !== '' && $r['system'] !== $p['system']) {
            return false;
        }
        if ($byClass && $p['class_year'] > 0 && class_year_at($r, $p['year']) !== $p['class_year']) {
            return false;
        }
        return true;
    }));
}

function ind_common_desc(array $p, bool $byClass = true): string
{
    $s = [];
    if ($p['level'] !== '') {
        $s[] = 'ระดับ ' . $p['level'];
    }
    if ($p['system'] !== '') {
        $s[] = 'ระบบ' . $p['system'];
    }
    if ($byClass && $p['class_year'] > 0) {
        $s[] = 'ชั้นปีที่ ' . $p['class_year'] . ' (คิดจาก ' . $p['year'] . ' − ปีที่เข้าเรียน + 1)';
    }
    return $s ? ' · ' . implode(' · ', $s) : '';
}

/**
 * Indicator registry.
 * run(rows, p) → ['rows' => matched rows, 'den' => denominator rows (rate only)]
 */
function ind_definitions(): array
{
    $cohortPrefix = static fn (array $r, int $y) => sprintf('%02d', ($r['level'] === 'ปวส.' ? $y - 1 : $y - 2) % 100);
    $inCohort = static function (array $r, int $y) use ($cohortPrefix): bool {
        return in_array($r['level'], ['ปวช.', 'ปวส.'], true) && !$r['is_duplicate']
            && !str_contains((string) $r['edu_mode'], 'นอกระบบ')
            && str_starts_with($r['student_code'], $cohortPrefix($r, $y));
    };
    return [
        'snapshot' => [
            'label' => 'ผู้เรียนทั้งหมด ณ วันที่',
            'group' => 'จำนวนผู้เรียน',
            'params' => ['date', 'level', 'system', 'class_year'],
            'by_class' => true,
            'desc' => static fn ($p) => 'วันที่เข้าเรียน ≤ ' . thai_date($p['date']) . ' และ (ยังไม่ออก หรือออกหลังวันนั้น)' . ind_common_desc($p),
            'run' => static fn ($rows, $p) => ['rows' => ind_filter(array_filter($rows, static fn ($r) => ind_in_school($r, $p['date'])), $p)],
        ],
        'new_entrants' => [
            'label' => 'ผู้เรียนแรกเข้า (รับเข้า) ปีการศึกษา',
            'group' => 'จำนวนผู้เรียน',
            'params' => ['year', 'date', 'level', 'system'],
            'by_class' => false,
            'desc' => static fn ($p) => 'ปีที่เข้าเรียน = ' . $p['year'] . ' และยังเรียนอยู่ ณ ' . thai_date($p['date']) . ' (ไม่นับผู้ที่ลาออกก่อนเปิดภาค)' . ind_common_desc($p, false),
            'run' => static fn ($rows, $p) => ['rows' => ind_filter(array_filter($rows, static fn ($r) => (int) $r['entry_year'] === $p['year'] && ind_in_school($r, $p['date'])), $p, false)],
        ],
        'free15' => [
            'label' => 'ผู้เรียน ปวช. ที่ได้รับเรียนฟรี 15 ปี ณ วันที่',
            'group' => 'จำนวนผู้เรียน',
            'params' => ['date', 'system', 'class_year'],
            'by_class' => true,
            'desc' => static fn ($p) => 'ผู้เรียนระดับ ปวช. ที่เรียนอยู่ ณ ' . thai_date($p['date']) . ' (เรียนฟรี 15 ปี ครอบคลุมเฉพาะ ปวช.)' . ind_common_desc(['level' => ''] + $p),
            'run' => static fn ($rows, $p) => ['rows' => ind_filter(array_filter($rows, static fn ($r) => $r['level'] === 'ปวช.' && ind_in_school($r, $p['date'])), $p)],
        ],
        'snapshot_distinct' => [
            'label' => 'จำนวนสาขา / โรงเรียนคู่ / กลุ่มเรียน ที่มีผู้เรียน ณ วันที่',
            'group' => 'จำนวนผู้เรียน',
            'params' => ['date', 'level', 'system', 'of'],
            'by_class' => false,
            'mode' => 'distinct',
            'desc' => static fn ($p) => 'นับ' . ['major' => 'สาขาวิชา', 'dual_school' => 'โรงเรียนคู่ (ทวิศึกษา)', 'class_group' => 'กลุ่มเรียน'][$p['of']] . 'ที่ไม่ซ้ำกัน ของผู้เรียน ณ ' . thai_date($p['date']) . ind_common_desc($p, false),
            'run' => static fn ($rows, $p) => ['rows' => ind_filter(array_filter($rows, static fn ($r) => ind_in_school($r, $p['date'])), $p, false)],
        ],
        'graduates' => [
            'label' => 'ผู้สำเร็จการศึกษา ปีการศึกษา',
            'group' => 'ผู้สำเร็จการศึกษา',
            'params' => ['year', 'level', 'system'],
            'by_class' => false,
            'desc' => static fn ($p) => 'สถานะสำเร็จการศึกษา และปีการศึกษาที่จบ = ' . $p['year'] . ' (รวมภาคฤดูร้อนและจบไม่พร้อมรุ่น)' . ind_common_desc($p, false),
            'run' => static fn ($rows, $p) => ['rows' => ind_filter(array_filter($rows, static fn ($r) => ind_is_grad($r) && (int) $r['grad_year'] === $p['year']), $p, false)],
        ],
        'cohort_entrants' => [
            'label' => 'ผู้เรียนแรกเข้าของรุ่นที่ครบหลักสูตรในปีการศึกษา',
            'group' => 'ผู้สำเร็จการศึกษา',
            'params' => ['year', 'level', 'system'],
            'by_class' => false,
            'desc' => static fn ($p) => 'ทุกระเบียนในระบบที่รหัสรุ่น ปวช. = ' . sprintf('%02d', ($p['year'] - 2) % 100) . ' / ปวส. = ' . sprintf('%02d', ($p['year'] - 1) % 100) . ' (ตัดระเบียนผู้เข้าเรียนที่เปลี่ยนสภาพ ไม่นับนอกระบบ)' . ind_common_desc($p, false),
            'run' => static fn ($rows, $p) => ['rows' => ind_filter(array_filter($rows, static fn ($r) => $inCohort($r, $p['year'])), $p, false)],
        ],
        'cohort_graduates' => [
            'label' => 'ผู้สำเร็จการศึกษาของรุ่น (จบในปีการศึกษา)',
            'group' => 'ผู้สำเร็จการศึกษา',
            'params' => ['year', 'level', 'system'],
            'by_class' => false,
            'desc' => static fn ($p) => 'ผู้เรียนแรกเข้าของรุ่น (ดูตัวชี้วัดก่อนหน้า) ที่สำเร็จการศึกษาในปีการศึกษา ' . $p['year'] . ind_common_desc($p, false),
            'run' => static fn ($rows, $p) => ['rows' => ind_filter(array_filter($rows, static fn ($r) => $inCohort($r, $p['year']) && ind_is_grad($r) && (int) $r['grad_year'] === $p['year']), $p, false)],
        ],
        'cohort_rate' => [
            'label' => 'อัตราการสำเร็จการศึกษารายรุ่น (ร้อยละ)',
            'group' => 'ผู้สำเร็จการศึกษา',
            'params' => ['year', 'level', 'system'],
            'by_class' => false,
            'mode' => 'rate',
            'desc' => static fn ($p) => 'ผู้สำเร็จของรุ่น ÷ ผู้เรียนแรกเข้าของรุ่น × 100 (ปีการศึกษา ' . $p['year'] . ')' . ind_common_desc($p, false),
            'run' => static function ($rows, $p) use ($inCohort) {
                $den = ind_filter(array_filter($rows, static fn ($r) => $inCohort($r, $p['year'])), $p, false);
                return ['rows' => array_values(array_filter($den, static fn ($r) => ind_is_grad($r) && (int) $r['grad_year'] === $p['year'])), 'den' => $den];
            },
        ],
        'dropouts' => [
            'label' => 'ผู้ออกกลางคัน ปีการศึกษา',
            'group' => 'Zero Drop Out',
            'params' => ['year', 'level', 'system', 'class_year', 'include_transfer'],
            'by_class' => true,
            'desc' => static function ($p) {
                [$a, $b] = academic_year_range($p['year']);
                return 'สถานะพ้นสภาพ/ลาออก และวันที่ออกอยู่ระหว่าง ' . thai_date($a) . ' – ' . thai_date($b)
                    . ($p['include_transfer'] ? ' (รวมผู้ย้ายสถานศึกษา/ศึกษาต่อ)' : ' ไม่นับเหตุ "ศึกษาต่อ" และ "ย้ายสถานศึกษา"')
                    . ' · ตัดระเบียนผู้เข้าเรียนที่เปลี่ยนสภาพ' . ind_common_desc($p);
            },
            'run' => static function ($rows, $p) {
                [$a, $b] = academic_year_range($p['year']);
                return ['rows' => ind_filter(array_filter($rows, static function ($r) use ($a, $b, $p) {
                    if ($r['is_duplicate'] || !ind_is_left($r) || $r['exit_date'] === null || $r['exit_date'] < $a || $r['exit_date'] > $b) {
                        return false;
                    }
                    $why = (string) $r['exit_reason'];
                    return $p['include_transfer'] || (!str_contains($why, 'ศึกษาต่อ') && !str_contains($why, 'ย้ายสถานศึกษา'));
                }), $p)];
            },
        ],
        'returned' => [
            'label' => 'ผู้ที่กลับเข้าสู่ระบบ ปีการศึกษา',
            'group' => 'Zero Drop Out',
            'params' => ['year', 'level', 'system', 'class_year'],
            'by_class' => true,
            'desc' => static function ($p) {
                [$a, $b] = academic_year_range($p['year']);
                return 'เลขบัตร (แฮช) เดียวกันเคยพ้นสภาพ/ลาออก แล้วมีระเบียนใหม่ระดับเดียวกัน เข้าเรียนหลังวันที่ออก โดยเข้าเรียนระหว่าง ' . thai_date($a) . ' – ' . thai_date($b) . ' (นับรายคน)' . ind_common_desc($p);
            },
            'run' => static function ($rows, $p) {
                [$a, $b] = academic_year_range($p['year']);
                $left = [];
                foreach ($rows as $r) {
                    if ($r['citizen_hash'] && !$r['is_duplicate'] && ind_is_left($r) && $r['exit_date']) {
                        $k = $r['citizen_hash'] . '|' . $r['level'];
                        $left[$k] = min($left[$k] ?? '9999', $r['exit_date']);
                    }
                }
                $seen = [];
                $out = [];
                foreach ($rows as $r) {
                    $k = $r['citizen_hash'] . '|' . $r['level'];
                    if ($r['citizen_hash'] && isset($left[$k]) && !isset($seen[$r['citizen_hash']]) && $r['entry_date']
                        && $r['entry_date'] > $left[$k] && $r['entry_date'] >= $a && $r['entry_date'] <= $b) {
                        $seen[$r['citizen_hash']] = true;
                        $out[] = $r;
                    }
                }
                return ['rows' => ind_filter($out, $p)];
            },
        ],
        'disabled' => [
            'label' => 'ผู้เรียนพิการ ณ วันที่',
            'group' => 'การเข้าถึงโอกาส',
            'params' => ['date', 'level', 'system', 'class_year'],
            'by_class' => true,
            'desc' => static fn ($p) => 'ผู้เรียน ณ ' . thai_date($p['date']) . ' ที่ระบุประเภทความพิการ' . ind_common_desc($p),
            'run' => static fn ($rows, $p) => ['rows' => ind_filter(array_filter($rows, static fn ($r) => ind_in_school($r, $p['date']) && !ind_no_disability($r['disability'])), $p)],
        ],
        'gpax_risk' => [
            'label' => 'ผู้เรียนกลุ่มเสี่ยง GPAX ต่ำกว่า 2.00 (กำลังศึกษา)',
            'group' => 'การเข้าถึงโอกาส',
            'params' => ['year', 'level', 'system', 'class_year'],
            'by_class' => true,
            'desc' => static fn ($p) => 'สถานะกำลังศึกษา และ 0 < คะแนนเฉลี่ยสะสม < 2.00 (ข้อมูล ณ วันที่ส่งออกไฟล์)' . ind_common_desc($p),
            'run' => static fn ($rows, $p) => ['rows' => ind_filter(array_filter($rows, static fn ($r) => str_contains((string) $r['status'], 'กำลังศึกษา') && $r['gpax'] !== null && (float) $r['gpax'] > 0 && (float) $r['gpax'] < 2), $p)],
        ],
        'std_exam' => [
            'label' => 'ผู้เข้าสอบมาตรฐานวิชาชีพ ปีการศึกษา',
            'group' => 'มาตรฐานวิชาชีพ / S-curve',
            'params' => ['year', 'level', 'system', 'scurve'],
            'by_class' => false,
            'desc' => static function ($p) {
                [$a, $b] = academic_year_range($p['year']);
                return 'มีวันที่สอบมาตรฐานวิชาชีพระหว่าง ' . thai_date($a) . ' – ' . thai_date($b)
                    . ($p['scurve'] ? ' และสาขาอยู่ในกลุ่ม S-curve (ท่องเที่ยว/อาหาร/ดิจิทัล/โลจิสติกส์)' : '') . ind_common_desc($p, false);
            },
            'run' => static function ($rows, $p) {
                [$a, $b] = academic_year_range($p['year']);
                return ['rows' => ind_filter(array_filter($rows, static fn ($r) => $r['std_exam_date'] !== null && $r['std_exam_date'] >= $a && $r['std_exam_date'] <= $b
                    && (!$p['scurve'] || scurve_group_of($r['major']) !== null)), $p, false)];
            },
        ],
    ];
}

/**
 * Compute one indicator on the active (or given) import.
 * @return array{value:?float, rows:array, den:?array, desc:string, error:?string, import:?array, params:array, def:?array}
 */
function indicator_compute(string $key, array $params, ?int $importId = null): array
{
    $defs = ind_definitions();
    $p = ind_params($params);
    $def = $defs[$key] ?? null;
    $imp = $importId ? q_one('SELECT * FROM student_imports WHERE id = ?', [$importId]) : active_student_import();
    $res = ['value' => null, 'rows' => [], 'den' => null, 'desc' => '', 'error' => null, 'import' => $imp, 'params' => $p, 'def' => $def];
    if (!$def) {
        $res['error'] = 'ไม่รู้จักตัวชี้วัด "' . $key . '"';
        return $res;
    }
    $res['desc'] = ($def['desc'])($p);
    if (!$imp) {
        $res['error'] = 'ยังไม่มีข้อมูล ศธ.02 ที่ใช้งานอยู่ — นำเข้าที่เมนู "ข้อมูลนักเรียน ศธ.02"';
        return $res;
    }
    $out = ($def['run'])(ind_rows((int) $imp['id']), $p);
    $res['rows'] = array_values($out['rows']);
    $res['den'] = isset($out['den']) ? array_values($out['den']) : null;
    $mode = $def['mode'] ?? 'count';
    if ($mode === 'rate') {
        $res['value'] = $res['den'] ? round(count($res['rows']) / count($res['den']) * 100, 2) : null;
        if (!$res['den']) {
            $res['error'] = 'ไม่มีผู้เรียนแรกเข้าของรุ่นนี้ในข้อมูล';
        }
    } elseif ($mode === 'distinct') {
        $vals = array_filter(array_map(static fn ($r) => $r[$p['of']] ?? null, $res['rows']), static fn ($v) => $v !== null && $v !== '');
        $res['value'] = (float) count(array_unique($vals));
    } else {
        $res['value'] = (float) count($res['rows']);
    }
    return $res;
}

/** Breakdown: [level][class_year or 0][system] => count */
function ind_breakdown(array $rows, int $yBe, bool $byClass): array
{
    $b = [];
    foreach ($rows as $r) {
        $cy = $byClass ? class_year_at($r, $yBe) : 0;
        $b[$r['level']][$cy][$r['system']] = ($b[$r['level']][$cy][$r['system']] ?? 0) + 1;
    }
    ksort($b);
    foreach ($b as &$x) {
        ksort($x);
    }
    return $b;
}

function ind_params_text(string $key, array $p): string
{
    $def = ind_definitions()[$key] ?? null;
    if (!$def) {
        return '';
    }
    $s = [];
    foreach ($def['params'] as $k) {
        $v = $p[$k] ?? null;
        $s[] = match ($k) {
            'date' => 'ณ ' . thai_date((string) $v),
            'year' => 'ปีการศึกษา ' . $v,
            'level' => $v ? (string) $v : 'ทุกระดับ',
            'system' => $v ? 'ระบบ' . $v : 'ทุกระบบ',
            'class_year' => $v ? 'ชั้นปีที่ ' . $v : '',
            'include_transfer' => $v ? 'รวมผู้ย้าย' : '',
            'scurve' => $v ? 'เฉพาะ S-curve' : '',
            'of' => ['major' => 'นับสาขา', 'dual_school' => 'นับโรงเรียนคู่', 'class_group' => 'นับกลุ่มเรียน'][$v] ?? '',
            default => '',
        };
    }
    return implode(' · ', array_filter($s));
}
