<?php
declare(strict_types=1);

/**
 * Roll-up engine: turns detailed, per-person answers into the totals สอศ. asks for,
 * while keeping a per-person breakdown so every number can be traced back.
 */

/** Safe arithmetic evaluator: numbers, {KEY} refs, + - * / ( ), unary minus. No eval(). */
final class Expr
{
    private array $t = [];
    private int $i = 0;

    /** @param callable(string):?float $resolve */
    public static function evaluate(string $expr, callable $resolve): ?float
    {
        $e = new self();
        $e->t = self::tokenize($expr);
        $e->i = 0;
        $v = $e->parseSum($resolve);
        if ($e->i < count($e->t)) {
            throw new InvalidArgumentException('สูตรไม่ถูกต้องใกล้ "' . $e->t[$e->i][1] . '"');
        }
        return $v;
    }

    /** @return string[] keys referenced in an expression */
    public static function refs(string $expr): array
    {
        preg_match_all('/\{([A-Za-z0-9_]+)\}/', $expr, $m);
        return array_values(array_unique($m[1]));
    }

    private static function tokenize(string $s): array
    {
        $out = [];
        $len = strlen($s);
        for ($i = 0; $i < $len;) {
            $c = $s[$i];
            if (ctype_space($c)) {
                $i++;
            } elseif (ctype_digit($c) || $c === '.') {
                $j = $i;
                while ($j < $len && (ctype_digit($s[$j]) || $s[$j] === '.' || $s[$j] === ',')) {
                    $j++;
                }
                $out[] = ['n', (float) str_replace(',', '', substr($s, $i, $j - $i))];
                $i = $j;
            } elseif ($c === '{') {
                $j = strpos($s, '}', $i);
                if ($j === false) {
                    throw new InvalidArgumentException('ไม่มีวงเล็บปีกกาปิด }');
                }
                $out[] = ['r', strtoupper(trim(substr($s, $i + 1, $j - $i - 1)))];
                $i = $j + 1;
            } elseif (str_contains('+-*/()', $c)) {
                $out[] = ['o', $c];
                $i++;
            } else {
                throw new InvalidArgumentException('สูตรมีอักขระที่ไม่รองรับ: ' . $c);
            }
        }
        return $out;
    }

    private function peek(): ?array
    {
        return $this->t[$this->i] ?? null;
    }

    private function parseSum(callable $r): ?float
    {
        $v = $this->parseTerm($r);
        while (($p = $this->peek()) && $p[0] === 'o' && ($p[1] === '+' || $p[1] === '-')) {
            $this->i++;
            $w = $this->parseTerm($r);
            $v = ($v === null || $w === null) ? null : ($p[1] === '+' ? $v + $w : $v - $w);
        }
        return $v;
    }

    private function parseTerm(callable $r): ?float
    {
        $v = $this->parseUnary($r);
        while (($p = $this->peek()) && $p[0] === 'o' && ($p[1] === '*' || $p[1] === '/')) {
            $this->i++;
            $w = $this->parseUnary($r);
            if ($v === null || $w === null) {
                $v = null;
            } elseif ($p[1] === '*') {
                $v *= $w;
            } else {
                $v = $w == 0.0 ? null : $v / $w;
            }
        }
        return $v;
    }

    private function parseUnary(callable $r): ?float
    {
        $p = $this->peek();
        if ($p && $p[0] === 'o' && $p[1] === '-') {
            $this->i++;
            $v = $this->parseUnary($r);
            return $v === null ? null : -$v;
        }
        return $this->parseAtom($r);
    }

    private function parseAtom(callable $r): ?float
    {
        $p = $this->peek();
        if (!$p) {
            throw new InvalidArgumentException('สูตรจบไม่สมบูรณ์');
        }
        $this->i++;
        if ($p[0] === 'n') {
            return $p[1];
        }
        if ($p[0] === 'r') {
            return $r($p[1]);
        }
        if ($p[1] === '(') {
            $v = $this->parseSum($r);
            $c = $this->peek();
            if (!$c || $c[1] !== ')') {
                throw new InvalidArgumentException('วงเล็บไม่ครบคู่');
            }
            $this->i++;
            return $v;
        }
        throw new InvalidArgumentException('สูตรไม่ถูกต้องใกล้ "' . $p[1] . '"');
    }
}

/**
 * Parse row-filter text, one condition per line:
 *   owner = อาจารย์/บุคลากร, นักเรียน      (cell is one of the values)
 *   type != Notebook                       (cell is none of the values)
 *   qty >= 1                               (number comparison: = != > >= < <=)
 *   อายุ:acquired <= 5                     (age in years from a พ.ศ./ค.ศ. year cell, as of the request's data date)
 * @return array<int,array{col:string,values?:string[],op?:string,num?:float,age?:bool}>
 */
function rollup_parse_filter(string $text): array
{
    $out = [];
    foreach (preg_split('/\R|;/u', $text) ?: [] as $line) {
        $line = trim($line);
        if ($line === '' || !preg_match('/^(อายุ:|age:)?\s*([^\s=!<>]+)\s*(>=|<=|!=|<>|=|>|<)\s*(.+)$/u', $line, $m)) {
            continue;
        }
        $age = $m[1] !== '';
        $col = trim($m[2]);
        $op = $m[3] === '<>' ? '!=' : $m[3];
        $rhs = trim($m[4]);
        $num = str_replace(',', '', $rhs);
        if ($age || in_array($op, ['>', '>=', '<', '<='], true)) {
            if (!is_numeric($num)) {
                continue;
            }
            $out[] = ['col' => $col, 'op' => $op, 'num' => (float) $num, 'age' => $age];
            continue;
        }
        $values = array_values(array_filter(array_map('trim', explode(',', $rhs)), static fn ($v) => $v !== ''));
        if ($col !== '' && $values) {
            $out[] = $op === '!=' ? ['col' => $col, 'op' => '!=', 'values' => $values] : ['col' => $col, 'values' => $values];
        }
    }
    return $out;
}

function rollup_filter_line(array $f): string
{
    if (isset($f['num'])) {
        return (!empty($f['age']) ? 'อายุ:' : '') . $f['col'] . ' ' . $f['op'] . ' ' . (fmod((float) $f['num'], 1.0) == 0.0 ? (string) (int) $f['num'] : (string) $f['num']);
    }
    return $f['col'] . (($f['op'] ?? '=') === '!=' ? ' != ' : ' = ') . implode(', ', $f['values'] ?? []);
}

function rollup_filter_text(array $filter): string
{
    return implode("\n", array_map('rollup_filter_line', $filter));
}

/** Human-readable form of one condition, for "ที่มา" lines. */
function rollup_filter_desc(array $f): string
{
    if (isset($f['num'])) {
        return (!empty($f['age']) ? 'อายุจาก ' . $f['col'] . ' (ปี)' : $f['col']) . ' ' . str_replace(['>=', '<=', '!='], ['≥', '≤', '≠'], $f['op']) . ' ' . num($f['num']);
    }
    return $f['col'] . (($f['op'] ?? '=') === '!=' ? ' ∉ {' : ' ∈ {') . implode(', ', $f['values'] ?? []) . '}';
}

/** A year typed in a cell (พ.ศ. or ค.ศ., maybe with text around it) as a พ.ศ. number, or null. */
function rollup_year_be(mixed $cell): ?int
{
    if (!preg_match('/\d{4}/', (string) $cell, $m)) {
        return null;
    }
    $y = (int) $m[0];
    return $y < 2400 ? $y + 543 : $y;
}

function rollup_row_matches(array $row, array $filter, ?int $refYearBe = null): bool
{
    foreach ($filter as $f) {
        $cell = $row[$f['col']] ?? '';
        if (isset($f['num'])) {
            if (!empty($f['age'])) {
                $y = rollup_year_be($cell);
                if ($y === null) {
                    return false;
                }
                $v = (float) (($refYearBe ?? ((int) date('Y') + 543)) - $y);
            } else {
                $c = str_replace(',', '', (string) $cell);
                if (!is_numeric($c)) {
                    return false;
                }
                $v = (float) $c;
            }
            $n = (float) $f['num'];
            $ok = match ($f['op']) {
                '>' => $v > $n, '>=' => $v >= $n, '<' => $v < $n, '<=' => $v <= $n,
                '!=' => abs($v - $n) > 1e-9, default => abs($v - $n) < 1e-9,
            };
            if (!$ok) {
                return false;
            }
            continue;
        }
        $cellVals = array_map('strval', is_array($cell) ? $cell : [(string) $cell]);
        $hit = (bool) array_intersect($cellVals, $f['values'] ?? []);
        if (($f['op'] ?? '=') === '!=' ? $hit : !$hit) {
            return false;
        }
    }
    return true;
}

/** Sum of the numeric cells named by a column spec: "qty" or "qty+qty_outofservice". */
function rollup_cell_sum(array $row, string $colSpec): ?float
{
    $s = 0.0;
    $has = false;
    foreach (array_filter(array_map('trim', explode('+', $colSpec))) as $c) {
        $v = str_replace(',', '', (string) ($row[$c] ?? ''));
        if ($v !== '' && is_numeric($v)) {
            $s += (float) $v;
            $has = true;
        }
    }
    return $has ? $s : null;
}

/**
 * Compute every roll-up item of a request.
 * @return array{items: array<int,array>, assignments: array<int,array>, counted: int}
 */
function rollup_compute(int $requestId): array
{
    $req = q_one('SELECT * FROM requests WHERE id = ?', [$requestId]);
    $statuses = ($req['rollup_mode'] ?? 'submitted') === 'accepted' ? ['accepted'] : ['submitted', 'accepted'];

    $assignments = [];
    foreach (q_all('SELECT a.*, u.full_name FROM assignments a JOIN users u ON u.id = a.user_id WHERE a.request_id = ? ORDER BY u.full_name, a.scope_label', [$requestId]) as $a) {
        $assignments[(int) $a['id']] = $a;
    }
    $counted = array_filter($assignments, static fn ($a) => in_array($a['status'], $statuses, true));
    // "age" filters count years up to the request's data date (or today)
    $refYearBe = (int) substr((string) ($req['data_as_of'] ?: date('Y-m-d')), 0, 4) + 543;

    $fields = [];
    foreach (q_all('SELECT * FROM request_fields WHERE request_id = ?', [$requestId]) as $f) {
        $fields[(int) $f['id']] = $f;
    }

    $answers = []; // [assignment_id][field_id] => row
    if ($counted) {
        $ids = implode(',', array_map('intval', array_keys($counted)));
        foreach (q_all("SELECT * FROM answers WHERE assignment_id IN ($ids)") as $an) {
            $answers[(int) $an['assignment_id']][(int) $an['field_id']] = $an;
        }
    }

    $items = [];
    foreach (q_all('SELECT * FROM rollup_items WHERE request_id = ? ORDER BY sort_order, id', [$requestId]) as $it) {
        $items[$it['item_key']] = ['item' => $it, 'value' => null, 'contrib' => [], 'error' => null, 'check' => null, 'missing' => []];
    }

    // pass 1: aggregates over answers
    foreach ($items as $key => &$res) {
        $it = $res['item'];
        $agg = $it['agg'];
        if ($agg === 'formula') {
            continue;
        }
        if ($agg === 'manual') {
            $res['value'] = $it['manual_value'] !== null ? (float) $it['manual_value'] : null;
            continue;
        }
        if ($agg === 'indicator') {
            $ind = indicator_compute((string) $it['indicator_key'], json_arr($it['indicator_params'] ?? null));
            $res['value'] = $ind['value'];
            $res['error'] = $ind['error'];
            $res['indicator'] = [
                'desc' => $ind['desc'],
                'import' => $ind['import'] ? ['id' => (int) $ind['import']['id'], 'exported_on' => $ind['import']['exported_on'], 'imported_at' => $ind['import']['imported_at']] : null,
            ];
            continue;
        }
        $field = $fields[(int) $it['field_id']] ?? null;
        if (!$field) {
            $res['error'] = 'ยังไม่ได้เลือกคำถามที่ใช้คำนวณ';
            continue;
        }
        $filter = json_arr($it['filter_json']);
        $col = (string) ($it['column_key'] ?? '');
        $values = []; // flat list for avg/min/max
        $total = 0.0;
        $any = false;
        foreach ($counted as $aid => $a) {
            $an = $answers[$aid][(int) $field['id']] ?? null;
            $part = null;
            if ($field['type'] === 'table') {
                $allRows = json_arr($an['value_text'] ?? null);
                $rows = array_filter($allRows, static fn ($r) => is_array($r) && rollup_row_matches($r, $filter, $refYearBe));
                if ($agg === 'count_rows') {
                    $part = $allRows ? (float) count($rows) : null;
                } else {
                    if ($col === '') {
                        $res['error'] = 'ต้องระบุคอลัมน์ตัวเลขของตาราง';
                        break;
                    }
                    $s = 0.0;
                    $has = false;
                    foreach ($rows as $r) {
                        $v = rollup_cell_sum($r, $col);
                        if ($v !== null) {
                            $s += $v;
                            $values[] = $v;
                            $has = true;
                        }
                    }
                    $part = $has ? $s : ($allRows ? 0.0 : null);
                }
            } elseif ($agg === 'count_assign') {
                $raw = $an['value_text'] ?? null;
                $given = $field['type'] === 'multi' ? json_arr($raw) : ($raw === null || $raw === '' ? [] : [$raw]);
                $match = $filter ? (bool) array_intersect($given, $filter[0]['values'] ?? []) : (bool) $given;
                $part = $match ? 1.0 : 0.0;
            } else {
                if ($an && $an['value_num'] !== null) {
                    $part = (float) $an['value_num'];
                    $values[] = $part;
                }
            }
            if ($part === null) {
                $res['missing'][] = $aid;
                continue;
            }
            $res['contrib'][$aid] = $part;
            $total += $part;
            $any = true;
        }
        if ($res['error']) {
            continue;
        }
        $res['value'] = match ($agg) {
            'avg' => $values ? array_sum($values) / count($values) : null,
            'min' => $values ? min($values) : null,
            'max' => $values ? max($values) : null,
            default => $any ? $total : ($counted ? 0.0 : null),
        };
    }
    unset($res);

    // pass 2: formulas (with cycle detection)
    $resolving = [];
    $resolve = function (string $k) use (&$items, &$resolve, &$resolving): ?float {
        if (!isset($items[$k])) {
            throw new InvalidArgumentException('ไม่พบข้อสรุปรหัส {' . $k . '}');
        }
        $it = $items[$k]['item'];
        if ($it['agg'] !== 'formula' || array_key_exists('_done', $items[$k])) {
            return $items[$k]['value'];
        }
        if (isset($resolving[$k])) {
            throw new InvalidArgumentException('สูตรอ้างอิงวนกลับ {' . $k . '}');
        }
        $resolving[$k] = true;
        try {
            $items[$k]['value'] = Expr::evaluate((string) $it['formula'], $resolve);
        } finally {
            unset($resolving[$k]);
            $items[$k]['_done'] = true;
        }
        return $items[$k]['value'];
    };
    foreach ($items as $k => $res) {
        if ($res['item']['agg'] === 'formula') {
            try {
                if (trim((string) $res['item']['formula']) === '') {
                    throw new InvalidArgumentException('ยังไม่ได้กรอกสูตร');
                }
                $resolve($k);
            } catch (Throwable $e) {
                $items[$k]['error'] = $e->getMessage();
                $items[$k]['_done'] = true;
            }
        }
    }

    // pass 3: consistency checks
    foreach ($items as $k => &$res) {
        unset($res['_done']);
        $expr = trim((string) $res['item']['check_expr']);
        if ($expr === '') {
            continue;
        }
        try {
            $expected = Expr::evaluate($expr, static fn ($rk) => isset($items[$rk]) ? $items[$rk]['value'] : throw new InvalidArgumentException('ไม่พบ {' . $rk . '}'));
            $ok = $expected !== null && $res['value'] !== null && abs($expected - $res['value']) < 0.00001;
            $res['check'] = ['expected' => $expected, 'ok' => $ok, 'expr' => $expr];
        } catch (Throwable $e) {
            $res['check'] = ['expected' => null, 'ok' => false, 'expr' => $expr, 'error' => $e->getMessage()];
        }
    }
    unset($res);

    return ['items' => $items, 'assignments' => $assignments, 'counted' => count($counted), 'statuses' => $statuses];
}

/** One-line description of where a roll-up item's number comes from. */
function rollup_source_text(array $it, array $fieldById): string
{
    $f = $fieldById[(int) $it['field_id']] ?? null;
    $filter = json_arr($it['filter_json']);
    $ftxt = $filter ? ' เมื่อ ' . implode(' และ ', array_map('rollup_filter_desc', $filter)) : '';
    return match ($it['agg']) {
        'formula' => 'สูตร ' . $it['formula'],
        'manual' => 'กรอกเอง' . ($it['method_note'] ? ' — ' . $it['method_note'] : ''),
        'indicator' => 'ตัวชี้วัด ศธ.02: ' . (ind_definitions()[$it['indicator_key']]['label'] ?? '?') . ' — ' . ind_params_text((string) $it['indicator_key'], ind_params(json_arr($it['indicator_params'] ?? null))),
        'count_rows' => 'นับแถวใน [' . ($f['field_key'] ?? '?') . ']' . $ftxt,
        'count_assign' => 'นับผู้ตอบข้อ [' . ($f['field_key'] ?? '?') . ']' . ($filter ? ' ที่ตอบ ' . implode(', ', $filter[0]['values'] ?? []) : ' ที่ตอบแล้ว'),
        default => agg_labels()[$it['agg']] . ' ของ [' . ($f['field_key'] ?? '?') . ($it['column_key'] ? '.' . $it['column_key'] : '') . ']' . $ftxt,
    };
}

function rollup_value_text(?float $v, int $decimals = 0): string
{
    if ($v === null) {
        return '—';
    }
    return number_format($v, $decimals, '.', ',');
}


/*
 * Roll-up items as plain text, one item per line, so they can be copied between requests
 * or pasted from a prepared list:
 *   รหัส | ข้อความตามแบบ สอศ. | วิธี | ที่มา | เงื่อนไข (คั่นด้วย ;) | หน่วย | ตรวจ (ควรเท่ากับ) | หมายเหตุ
 * วิธี: ผลรวม, นับแถว, นับผู้ตอบ, เฉลี่ย, ต่ำสุด, สูงสุด, สูตร, กรอกเอง
 * ที่มา: คำถาม.คอลัมน์ (เช่น q1.qty หรือ q1.qty+qty_outofservice) · สูตร {A1} + {A2} · หรือตัวเลขสำหรับกรอกเอง
 */
function rollup_method_words(): array
{
    return [
        'sum' => ['ผลรวม', 'รวม', 'sum'], 'count_rows' => ['นับแถว', 'count_rows'], 'count_assign' => ['นับผู้ตอบ', 'count_assign'],
        'avg' => ['เฉลี่ย', 'avg'], 'min' => ['ต่ำสุด', 'min'], 'max' => ['สูงสุด', 'max'],
        'formula' => ['สูตร', 'formula'], 'manual' => ['กรอกเอง', 'manual'],
    ];
}

function rollup_items_to_text(array $items, array $fieldById): string
{
    $words = rollup_method_words();
    $out = ['# รหัส | ข้อความตามแบบ สอศ. | วิธี | ที่มา | เงื่อนไข (คั่นด้วย ;) | หน่วย | ตรวจ (ควรเท่ากับ) | หมายเหตุ'];
    foreach ($items as $it) {
        if (!isset($words[$it['agg']])) {
            continue; // indicator items are set up in the editor
        }
        $src = match ($it['agg']) {
            'formula' => (string) $it['formula'],
            'manual' => $it['manual_value'] !== null ? rtrim(rtrim((string) $it['manual_value'], '0'), '.') : '',
            default => ($fieldById[(int) $it['field_id']]['field_key'] ?? '') . ($it['column_key'] ? '.' . $it['column_key'] : ''),
        };
        $cells = [
            $it['item_key'], preg_replace('/\s+/u', ' ', (string) $it['label']), $words[$it['agg']][0], $src,
            implode('; ', array_map('rollup_filter_line', json_arr($it['filter_json']))),
            (string) ($it['unit'] ?? ''), (string) ($it['check_expr'] ?? ''), preg_replace('/\s+/u', ' ', (string) ($it['method_note'] ?? '')),
        ];
        while ($cells && end($cells) === '') {
            array_pop($cells);
        }
        $out[] = implode(' | ', array_map(static fn ($c) => str_replace('|', '/', (string) $c), $cells));
    }
    return implode("\n", $out);
}

/**
 * Parse pasted item lines.
 * @return array{rows: array<int,array>, errors: string[]}
 */
function rollup_items_from_text(string $text, array $fieldsByKey): array
{
    $lookup = [];
    foreach (rollup_method_words() as $agg => $ws) {
        foreach ($ws as $w) {
            $lookup[mb_strtolower($w)] = $agg;
        }
    }
    $rows = [];
    $errors = [];
    foreach (preg_split('/\R/u', $text) ?: [] as $n => $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }
        $c = array_map('trim', explode('|', $line)) + array_fill(0, 8, '');
        $no = 'บรรทัด ' . ($n + 1) . ': ';
        $agg = $lookup[mb_strtolower($c[2])] ?? null;
        if ($c[1] === '') {
            $errors[] = $no . 'ไม่มีข้อความข้อสรุป';
            continue;
        }
        if (!$agg) {
            $errors[] = $no . 'ไม่รู้จักวิธี “' . $c[2] . '” (ใช้: ผลรวม, นับแถว, นับผู้ตอบ, เฉลี่ย, ต่ำสุด, สูงสุด, สูตร, กรอกเอง)';
            continue;
        }
        $d = [
            'item_key' => strtoupper(slug_key($c[0], '')), 'label' => $c[1], 'agg' => $agg, 'unit' => $c[5] ?: null,
            'field_id' => null, 'column_key' => null, 'filter_json' => null, 'formula' => null, 'manual_value' => null,
            'check_expr' => $c[6] ?: null, 'method_note' => $c[7] ?: null,
        ];
        if ($agg === 'formula') {
            $d['formula'] = $c[3];
        } elseif ($agg === 'manual') {
            $v = str_replace(',', '', $c[3]);
            if ($v !== '' && !is_numeric($v)) {
                $errors[] = $no . 'ค่าที่กรอกเองต้องเป็นตัวเลข';
                continue;
            }
            $d['manual_value'] = $v === '' ? null : (float) $v;
        } else {
            [$fk, $col] = array_pad(explode('.', $c[3], 2), 2, '');
            $f = $fieldsByKey[trim($fk)] ?? null;
            if (!$f) {
                $errors[] = $no . 'ไม่พบคำถามรหัส “' . $fk . '” ในแบบฟอร์มของคำขอนี้';
                continue;
            }
            $d['field_id'] = (int) $f['id'];
            $col = preg_replace('/\s+/', '', $col);
            if ($f['type'] === 'table') {
                $known = array_column(table_columns($f), 'key');
                $need = array_filter(explode('+', $col));
                $bad = array_diff($need, $known);
                if (in_array($agg, ['sum', 'avg', 'min', 'max'], true) && !$need) {
                    $errors[] = $no . 'ต้องระบุคอลัมน์ตัวเลข เช่น ' . $fk . '.qty';
                    continue;
                }
                $filter = rollup_parse_filter(str_replace(';', "\n", $c[4]));
                $bad = array_merge($bad, array_diff(array_column($filter, 'col'), $known));
                if ($bad) {
                    // name the closest real column, to catch typos such as qty_outofservice / qty_outoffservice
                    $hints = [];
                    foreach (array_unique($bad) as $b) {
                        $best = null;
                        $bestD = PHP_INT_MAX;
                        foreach ($known as $k) {
                            $dist = levenshtein($b, $k);
                            if ($dist < $bestD) {
                                [$best, $bestD] = [$k, $dist];
                            }
                        }
                        $hints[] = $b . ($best !== null && $bestD <= max(2, intdiv(strlen($b), 4)) ? ' (หมายถึง ' . $best . ' ?)' : '');
                    }
                    $errors[] = $no . 'ไม่พบคอลัมน์ ' . implode(', ', $hints) . ' ในตาราง ' . $fk . ' (มี: ' . implode(', ', $known) . ')';
                    continue;
                }
                $d['column_key'] = $col ?: null;
                $d['filter_json'] = $filter ? json_encode($filter, JSON_UNESCAPED_UNICODE) : null;
            } else {
                $filter = rollup_parse_filter(str_replace(';', "\n", $c[4]));
                $d['filter_json'] = $filter ? json_encode($filter, JSON_UNESCAPED_UNICODE) : null;
            }
        }
        foreach (['formula', 'check_expr'] as $k) {
            if ($d[$k]) {
                try {
                    Expr::evaluate($d[$k], static fn () => 1.0);
                } catch (Throwable $e) {
                    $errors[] = $no . ($k === 'formula' ? 'สูตร' : 'สูตรตรวจ') . 'ไม่ถูกต้อง: ' . $e->getMessage();
                    continue 2;
                }
            }
        }
        $rows[] = $d;
    }
    return ['rows' => $rows, 'errors' => $errors];
}
