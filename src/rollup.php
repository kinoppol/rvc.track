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

/** Parse "Column = a, b" style filter text into [['col'=>..,'values'=>[..]], ...] */
function rollup_parse_filter(string $text): array
{
    $out = [];
    foreach (lines($text) as $line) {
        if (!str_contains($line, '=')) {
            continue;
        }
        [$col, $vals] = array_map('trim', explode('=', $line, 2));
        $values = array_values(array_filter(array_map('trim', explode(',', $vals)), static fn ($v) => $v !== ''));
        if ($col !== '' && $values) {
            $out[] = ['col' => $col, 'values' => $values];
        }
    }
    return $out;
}

function rollup_filter_text(array $filter): string
{
    return implode("\n", array_map(static fn ($f) => $f['col'] . ' = ' . implode(', ', $f['values']), $filter));
}

function rollup_row_matches(array $row, array $filter): bool
{
    foreach ($filter as $f) {
        $cell = $row[$f['col']] ?? '';
        $cellVals = is_array($cell) ? $cell : [(string) $cell];
        if (!array_intersect(array_map('strval', $cellVals), $f['values'])) {
            return false;
        }
    }
    return true;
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
                $rows = array_filter($allRows, static fn ($r) => is_array($r) && rollup_row_matches($r, $filter));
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
                        if (isset($r[$col]) && is_numeric($r[$col])) {
                            $s += (float) $r[$col];
                            $values[] = (float) $r[$col];
                            $has = true;
                        }
                    }
                    $part = $has ? $s : ($allRows ? 0.0 : null);
                }
            } elseif ($agg === 'count_assign') {
                $raw = $an['value_text'] ?? null;
                $given = $field['type'] === 'multi' ? json_arr($raw) : ($raw === null || $raw === '' ? [] : [$raw]);
                $match = $filter ? (bool) array_intersect($given, $filter[0]['values']) : (bool) $given;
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
    $ftxt = $filter ? ' เมื่อ ' . implode(' และ ', array_map(static fn ($x) => $x['col'] . ' ∈ {' . implode(', ', $x['values']) . '}', $filter)) : '';
    return match ($it['agg']) {
        'formula' => 'สูตร ' . $it['formula'],
        'manual' => 'กรอกเอง' . ($it['method_note'] ? ' — ' . $it['method_note'] : ''),
        'indicator' => 'ตัวชี้วัด ศธ.02: ' . (ind_definitions()[$it['indicator_key']]['label'] ?? '?') . ' — ' . ind_params_text((string) $it['indicator_key'], ind_params(json_arr($it['indicator_params'] ?? null))),
        'count_rows' => 'นับแถวใน [' . ($f['field_key'] ?? '?') . ']' . $ftxt,
        'count_assign' => 'นับผู้ตอบข้อ [' . ($f['field_key'] ?? '?') . ']' . ($filter ? ' ที่ตอบ ' . implode(', ', $filter[0]['values']) : ' ที่ตอบแล้ว'),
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
