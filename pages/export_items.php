<?php
declare(strict_types=1);

/*
 * Export a table question (e.g. computers by room) shaped for an attached สอศ. Excel template,
 * so an AI add-in in Excel (Claude for Excel) can fill the template: rows grouped by the choice
 * columns + year acquired + age band, with a ready-made instruction prompt.
 */
require_role('admin', 'coordinator', 'viewer');
$id = input_int('id');
$req = load_request_or_404($id);
$tables = array_values(array_filter(request_fields($id), static fn ($f) => $f['type'] === 'table'));

if (!$tables) {
    layout_start('ส่งออกสำหรับไฟล์ Excel · ' . $req['title'], 'requests');
    request_header($req, 'request');
    echo '<div class="empty"><p>แบบฟอร์มนี้ไม่มีคำถามแบบตารางรายการ</p></div>';
    layout_end();
    return;
}

$field = $tables[0];
foreach ($tables as $t) {
    if ((int) $t['id'] === input_int('f')) {
        $field = $t;
    }
}
$cols = table_columns($field);
$byKey = array_column($cols, null, 'key');
$numCols = array_values(array_filter($cols, static fn ($c) => $c['type'] === 'number'));
$choiceCols = array_values(array_filter($cols, static fn ($c) => $c['type'] === 'choice'));
$textCols = array_values(array_filter($cols, static fn ($c) => $c['type'] !== 'number'));

// sensible defaults: the year column mentions "ปี"; the "can't use" count mentions "ไม่ได้"
$guessYear = '';
foreach ($cols as $c) {
    if ($c['type'] !== 'number' && (str_contains($c['label'], 'ปี') || in_array($c['key'], ['acquired', 'year'], true))) {
        $guessYear = $c['key'];
        break;
    }
}
$guessBad = '';
$guessOk = $numCols[0]['key'] ?? '';
foreach ($numCols as $c) {
    $t = $c['label'] . ' ' . $c['unit'];
    if (str_contains($t, 'ไม่ได้')) {
        $guessBad = $c['key'];
    } elseif (str_contains($t, 'ใช้ได้')) {
        $guessOk = $c['key'];
    }
}
if ($guessBad === $guessOk) {
    $guessBad = '';
}

$pick = static fn (string $name, string $default, array $allowed) => in_array((string) input($name, $default), $allowed, true) ? (string) input($name, $default) : $default;
$numKeys = array_column($numCols, 'key');
$yearCol = $pick('year', $guessYear, array_merge([''], array_column($textCols, 'key'), $numKeys));
$okCol = $pick('ok', $guessOk, array_merge([''], $numKeys));
$badCol = $pick('bad', $guessBad, array_merge([''], $numKeys));
$limit = max(1, min(50, input_int('age') ?: 5));
$submitted = isset($_GET['sent']);
// default grouping: who uses it, then machine type (the สอศ. workbook has one sheet per pair)
$defaultGroups = array_column(array_filter($choiceCols, static fn ($c) => str_contains($c['label'], 'ผู้ใช้') || str_contains($c['label'], 'ประเภท')), 'key') ?: array_column($choiceCols, 'key');
$groupCols = $submitted ? array_values(array_intersect((array) input('g', []), array_column($choiceCols, 'key'))) : $defaultGroups;
usort($groupCols, static fn ($a, $b) => (str_contains($byKey[$b]['label'], 'ผู้ใช้') <=> str_contains($byKey[$a]['label'], 'ผู้ใช้')));
$province = trim((string) input('province', ''));
$school = trim((string) input('school', college_name()));

// rows from the submissions that the roll-up counts
$statuses = $req['rollup_mode'] === 'accepted' ? ['accepted'] : ['submitted', 'accepted'];
$in = implode(',', array_fill(0, count($statuses), '?'));
$assignments = q_all("SELECT a.*, u.full_name, d.name AS dept FROM assignments a JOIN users u ON u.id = a.user_id LEFT JOIN departments d ON d.id = u.department_id
    WHERE a.request_id = ? AND a.status IN ($in) ORDER BY d.name, u.full_name", [$id, ...$statuses]);
// the year column is shown once, already converted to พ.ศ.
$lineCols = array_values(array_filter($textCols, static fn ($c) => $c['key'] !== $yearCol));
$refYearBe = (int) substr((string) ($req['data_as_of'] ?: date('Y-m-d')), 0, 4) + 543;

$band = static function (?int $age, bool $usable) use ($limit): string {
    if ($age === null) {
        return 'ไม่ระบุปีที่ได้มา';
    }
    if ($age <= $limit) {
        return 'ไม่เกิน ' . $limit . ' ปี';
    }
    return 'เกิน ' . $limit . ' ปี ' . ($usable ? 'ใช้งานได้' : 'ใช้งานไม่ได้');
};
$num = static fn ($v) => is_numeric(str_replace(',', '', (string) $v)) ? (float) str_replace(',', '', (string) $v) : 0.0;

$detail = []; // one line per table row and condition
$groups = [];
foreach ($assignments as $a) {
    $an = q_one('SELECT value_text FROM answers WHERE assignment_id = ? AND field_id = ?', [$a['id'], $field['id']]);
    foreach (json_arr($an['value_text'] ?? null) as $ri => $row) {
        if (!is_array($row)) {
            continue;
        }
        $year = $yearCol !== '' ? rollup_year_be($row[$yearCol] ?? '') : null;
        $age = $year !== null ? $refYearBe - $year : null;
        foreach ([[true, $okCol], [false, $badCol]] as [$usable, $qc]) {
            if ($qc === '') {
                continue;
            }
            $qty = $num($row[$qc] ?? '');
            if ($qty <= 0) {
                continue;
            }
            $b = $band($age, $usable);
            $line = ['provider' => $a['full_name'], 'dept' => (string) $a['dept'], 'scope' => (string) $a['scope_label'], 'row' => $ri + 1];
            foreach ($lineCols as $c) {
                $line['c_' . $c['key']] = is_array($row[$c['key']] ?? null) ? implode(', ', $row[$c['key']]) : (string) ($row[$c['key']] ?? '');
            }
            $line += ['year' => $year, 'age' => $age, 'usable' => $usable ? 'ใช้งานได้' : 'ใช้งานไม่ได้', 'band' => $b, 'qty' => $qty];
            $detail[] = $line;

            $gk = [];
            foreach ($groupCols as $g) {
                $gk[] = $line['c_' . $g] ?? '';
            }
            $key = implode("\x1f", [...$gk, (string) $year, $b]);
            $groups[$key] ??= ['g' => $gk, 'year' => $year, 'age' => $age, 'band' => $b, 'qty' => 0.0];
            $groups[$key]['qty'] += $qty;
        }
    }
}
// order: group columns, then year (newest first), then band
uasort($groups, static function ($x, $y) {
    return [$x['g'], -($x['year'] ?? 0), $x['band']] <=> [$y['g'], -($y['year'] ?? 0), $y['band']];
});
$sheetTotals = [];
foreach ($groups as $g) {
    $k = implode(' · ', array_filter($g['g'], static fn ($v) => $v !== '')) ?: 'ทั้งหมด';
    $sheetTotals[$k] = ($sheetTotals[$k] ?? 0) + $g['qty'];
}
$fmt = static fn (float $v) => fmod($v, 1.0) == 0.0 ? (string) (int) $v : (string) $v;
$groupHead = [...array_map(static fn ($g) => $byKey[$g]['label'], $groupCols), 'ปีที่ได้มา (พ.ศ.)', 'อายุ (ปี)', 'อายุการใช้งาน', 'จำนวน (เครื่อง)'];
$groupRows = array_map(static fn ($g) => [...$g['g'], $g['year'] ?? '', $g['age'] ?? '', $g['band'], $fmt($g['qty'])], array_values($groups));
$detailHead = ['ผู้ให้ข้อมูล', 'สังกัด', 'ขอบเขต', 'แถวที่', ...array_map(static fn ($c) => $c['label'], $lineCols), 'ปีที่ได้มา (พ.ศ.)', 'อายุ (ปี)', 'สภาพ', 'อายุการใช้งาน', 'จำนวน (เครื่อง)'];
$detailRows = array_map(static fn ($l) => array_map(static fn ($v) => is_float($v) ? $fmt($v) : (string) ($v ?? ''), array_values($l)), $detail);

// downloads
$dl = (string) input('dl');
if ($dl === 'group' || $dl === 'detail') {
    audit('request.export_items', 'request', $id, ['kind' => $dl]);
    $fn = preg_replace('/[^A-Za-z0-9\-]/', '_', $req['code']) . '_' . $dl . '_' . date('Ymd_His') . '.csv';
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $fn . '"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    $safe = static fn (array $r) => array_map(static fn ($v) => ($v !== '' && !is_numeric($v) && str_contains('=+-@', $v[0])) ? "'" . $v : $v, array_map('strval', $r));
    fputcsv($out, $safe($dl === 'group' ? $groupHead : $detailHead));
    foreach ($dl === 'group' ? $groupRows : $detailRows as $r) {
        fputcsv($out, $safe($r));
    }
    fclose($out);
    exit;
}

$tsv = implode("\n", array_map(static fn ($r) => implode("\t", array_map(static fn ($v) => str_replace(["\t", "\n", "\r"], ' ', (string) $v), $r)), [$groupHead, ...$groupRows]));
$totalLines = implode("\n", array_map(static fn ($k, $v) => '   - ' . $k . ': ' . $fmt($v) . ' เครื่อง', array_keys($sheetTotals), $sheetTotals));
$headText = implode(' | ', $groupHead);
$groupText = implode(' + ', array_map(static fn ($g) => $byKey[$g]['label'], $groupCols)) ?: 'กลุ่ม';
$provText = $province !== '' ? $province : '(ใส่ชื่อจังหวัด)';
$prompt = <<<TXT
ในเวิร์กบุ๊กนี้มีแบบฟอร์ม Excel ของ สอศ. สำหรับรายงานครุภัณฑ์คอมพิวเตอร์ แต่ละชีตคือกลุ่มเครื่องหนึ่งกลุ่ม (ดูจากชื่อหัวชีต เช่น "ของอาจารย์หรือบุคลากรทางการศึกษา : PC / All-in-One")
ข้อมูลที่รวบรวมแล้วอยู่ในชีต "ข้อมูลจากระบบ" (หัวตาราง: {$headText})
แต่ละแถวคือจำนวนเครื่องที่มี {$groupText} ปีที่ได้มา และอายุการใช้งานเดียวกัน

ช่วยกรอกทุกชีตของแบบฟอร์มดังนี้
1. ช่องสถานศึกษา = "{$school}" และช่องจังหวัด = "{$provText}"
2. เลือกเฉพาะแถวใน "ข้อมูลจากระบบ" ที่ตรงกับกลุ่มของชีตนั้น (ผู้ใช้งานหลัก และประเภทเครื่อง — ชีต "PC / All-in-One" รวมทั้ง PC และ All-in-One ส่วน Notebook แยกชีต)
3. กรอกเริ่มที่ลำดับที่ 1 ใต้แถวตัวอย่าง "ตย." (ห้ามเขียนทับแถวตัวอย่าง หัวตาราง หรือสูตร) แถวละ 1 กลุ่มสเปก
   - คอลัมน์ "อายุการใช้งาน" ใช้ข้อความจากคอลัมน์ "อายุการใช้งาน" ของข้อมูลตรงตัว: "ไม่เกิน {$limit} ปี" / "เกิน {$limit} ปี ใช้งานได้" / "เกิน {$limit} ปี ใช้งานไม่ได้"
   - คอลัมน์ "จำนวน (เครื่อง)" ใช้ตัวเลขจากข้อมูล
4. CPU / RAM / GPU (การ์ดจอ) / ความจุ (Storage): ไม่มีในข้อมูล ให้ประมาณจาก "ปีที่ได้มา (พ.ศ.)" ตามคุณลักษณะเครื่องที่หน่วยงานรัฐของไทยมักจัดซื้อในปีนั้น (อ้างอิงเกณฑ์ราคากลางและคุณลักษณะพื้นฐานครุภัณฑ์คอมพิวเตอร์ของกระทรวงดิจิทัลเพื่อเศรษฐกิจและสังคม ปีนั้น) เขียนรูปแบบเดียวกับแถวตัวอย่าง เช่น Intel Core i5 · 16GB DDR4 · กราฟิกในตัว CPU · 1TB
   - Notebook และ All-in-One ใช้สเปกระดับเครื่องประเภทนั้น
   - แถวที่ไม่ระบุปีที่ได้มา ให้ใส่สเปกเป็น "ไม่ทราบ" และอายุการใช้งานตามที่ผู้ใช้กำหนดภายหลัง พร้อมไฮไลต์สีเหลือง
5. ถ้าหลายแถวได้สเปกและอายุการใช้งานเหมือนกัน รวมเป็นแถวเดียวโดยบวกจำนวน
6. ตรวจว่า "รวมจำนวนเครื่อง" ของแต่ละชีตเท่ากับยอดจากระบบ (ชีต PC / All-in-One = ยอด PC + All-in-One ของกลุ่มผู้ใช้เดียวกัน):
{$totalLines}
7. ใส่หมายเหตุ (comment) ที่หัวคอลัมน์ CPU ว่า "สเปกประมาณจากปีที่ได้มา" แล้วสรุปให้ฉันว่ากรอกชีตไหนกี่แถว และมีแถวไหนที่ต้องตรวจเพิ่ม
TXT;

layout_start('ส่งออกสำหรับไฟล์ Excel · ' . $req['title'], 'requests');
request_header($req, 'request');
$q = ['id' => $id, 'f' => $field['id'], 'year' => $yearCol, 'ok' => $okCol, 'bad' => $badCol, 'age' => $limit, 'school' => $school, 'province' => $province, 'sent' => 1, 'g' => $groupCols];
?>
<section class="block">
  <div class="block-head"><h2 class="h2"><?= icon('download') ?> ส่งออกสำหรับไฟล์ Excel ของ สอศ. (ใช้กับ Claude ใน Excel)</h2></div>
  <p class="hint">รวมข้อมูลจากตาราง “<?= h($field['label']) ?>” ของผู้ให้ข้อมูล <b><?= count($assignments) ?></b> คน (นับเฉพาะที่<?= $req['rollup_mode'] === 'accepted' ? 'ตรวจรับแล้ว' : 'ส่งแล้ว' ?>)
    แยกตามกลุ่ม ปีที่ได้มา และอายุการใช้งาน (อายุนับถึงวันที่ข้อมูล <?= thai_date($req['data_as_of'] ?: date('Y-m-d')) ?>) แล้วใช้คำสั่งด้านล่างให้ Claude ใน Excel กรอกแบบฟอร์มและประมาณสเปก CPU / RAM / GPU / ความจุ จากปีที่ได้มา</p>

  <form method="get" class="card card-pad xi-form">
    <input type="hidden" name="r" value="export_items"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="sent" value="1">
    <?php if (count($tables) > 1): ?>
      <label class="field"><span>ตาราง</span><select class="input" name="f"><?php foreach ($tables as $t): ?><option value="<?= (int) $t['id'] ?>" <?= (int) $t['id'] === (int) $field['id'] ? 'selected' : '' ?>>[<?= h($t['field_key']) ?>] <?= h(mb_strimwidth($t['label'], 0, 60, '…')) ?></option><?php endforeach; ?></select></label>
    <?php endif; ?>
    <label class="field"><span>คอลัมน์ปีที่ได้มา</span><select class="input" name="year"><option value="">— ไม่มี —</option><?php foreach ($cols as $c): ?><option value="<?= h($c['key']) ?>" <?= $yearCol === $c['key'] ? 'selected' : '' ?>><?= h($c['key'] . ' — ' . $c['label']) ?></option><?php endforeach; ?></select></label>
    <label class="field"><span>จำนวนที่ใช้งานได้</span><select class="input" name="ok"><option value="">—</option><?php foreach ($numCols as $c): ?><option value="<?= h($c['key']) ?>" <?= $okCol === $c['key'] ? 'selected' : '' ?>><?= h($c['key'] . ' — ' . $c['label'] . ' ' . $c['unit']) ?></option><?php endforeach; ?></select></label>
    <label class="field"><span>จำนวนที่ใช้งานไม่ได้</span><select class="input" name="bad"><option value="">—</option><?php foreach ($numCols as $c): ?><option value="<?= h($c['key']) ?>" <?= $badCol === $c['key'] ? 'selected' : '' ?>><?= h($c['key'] . ' — ' . $c['label'] . ' ' . $c['unit']) ?></option><?php endforeach; ?></select></label>
    <label class="field"><span>เกณฑ์อายุ (ปี)</span><input class="input" type="number" name="age" min="1" max="50" value="<?= $limit ?>"></label>
    <label class="field"><span>ชื่อสถานศึกษา</span><input class="input" name="school" value="<?= h($school) ?>"></label>
    <label class="field"><span>จังหวัด</span><input class="input" name="province" value="<?= h($province) ?>" placeholder="เช่น ร้อยเอ็ด"></label>
    <div class="field xi-groups"><span>แยกกลุ่มตาม</span>
      <?php foreach ($choiceCols as $c): ?><label class="check"><input type="checkbox" name="g[]" value="<?= h($c['key']) ?>" <?= in_array($c['key'], $groupCols, true) ? 'checked' : '' ?>> <?= h($c['label']) ?></label><?php endforeach; ?>
    </div>
    <div class="btn-row"><button class="btn btn-sm" type="submit">ปรับผลลัพธ์</button></div>
  </form>

  <h3 class="h3">1. ข้อมูลสำหรับวางลงชีต “ข้อมูลจากระบบ” (<?= count($groupRows) ?> แถว · รวม <?= $fmt(array_sum(array_column($groups, 'qty'))) ?> เครื่อง)</h3>
  <div class="btn-row">
    <textarea id="xi-tsv" hidden><?= h($tsv) ?></textarea>
    <button class="btn btn-sm btn-primary" type="button" data-copy="#xi-tsv" <?= $groupRows ? '' : 'disabled' ?>><?= icon('copy', 15) ?> คัดลอกตาราง (วางใน Excel ได้ทันที)</button>
    <a class="btn btn-sm" href="<?= h(url('export_items', $q + ['dl' => 'group'])) ?>"><?= icon('download', 15) ?> ดาวน์โหลด CSV (สรุปตามกลุ่ม)</a>
    <a class="btn btn-sm btn-ghost" href="<?= h(url('export_items', $q + ['dl' => 'detail'])) ?>"><?= icon('download', 15) ?> CSV รายแถว (ระบุผู้ให้ข้อมูล/ห้อง)</a>
  </div>
  <?php if ($sheetTotals): ?>
    <ul class="xi-totals"><?php foreach ($sheetTotals as $k => $v): ?><li><span><?= h($k) ?></span><b><?= $fmt($v) ?></b> เครื่อง</li><?php endforeach; ?></ul>
  <?php endif; ?>
  <div class="tbl-wrap">
    <table class="grid grid-compact">
      <thead><tr><?php foreach ($groupHead as $i => $hd): ?><th class="<?= $i >= count($groupHead) - 1 || $hd === 'อายุ (ปี)' || $hd === 'ปีที่ได้มา (พ.ศ.)' ? 'n' : '' ?>"><?= h($hd) ?></th><?php endforeach; ?></tr></thead>
      <tbody>
        <?php foreach ($groupRows as $r): ?><tr class="<?= str_starts_with((string) $r[count($r) - 2], 'ไม่ระบุ') ? 'xi-warn' : '' ?>"><?php foreach ($r as $i => $v): ?><td class="<?= $i >= count($r) - 4 && $i !== count($r) - 2 ? 'n' : '' ?>"><?= h((string) $v) ?></td><?php endforeach; ?></tr><?php endforeach; ?>
        <?php if (!$groupRows): ?><tr><td colspan="<?= count($groupHead) ?>" class="muted">ยังไม่มีข้อมูลที่ส่งแล้ว</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>

  <h3 class="h3">2. คำสั่งสำหรับ Claude ใน Excel</h3>
  <p class="hint">เปิดไฟล์ Excel ของ สอศ. → เพิ่มชีตใหม่ชื่อ <b>ข้อมูลจากระบบ</b> → วางตารางจากข้อ 1 ที่เซลล์ A1 → เปิด Claude ใน Excel แล้ววางคำสั่งนี้ · ตรวจผลก่อนส่ง เพราะสเปกเป็นค่าประมาณ</p>
  <div class="copybox"><textarea class="input" rows="14" readonly id="xi-prompt"><?= h($prompt) ?></textarea><button class="btn btn-sm" type="button" data-copy="#xi-prompt"><?= icon('copy', 16) ?> คัดลอกคำสั่ง</button></div>
</section>
<?php
layout_end();
