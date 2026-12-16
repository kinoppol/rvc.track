<?php
declare(strict_types=1);

require_role('admin', 'coordinator', 'viewer');

$y = input_int('y') ?: current_academic_year_be();
$y = max(2550, min(2700, $y));
$active = active_student_import();
$defs = ind_definitions();
$key = (string) input('k');
$detail = isset($defs[$key]) ? indicator_compute($key, (array) input('ip', []) + ['year' => $y]) : null;
if ($detail) {
    $y = $detail['params']['year'];
}
$jun = sprintf('%04d-06-10', $y - 543);
$nov = sprintf('%04d-11-10', $y - 543);

/** Dashboard presets: [label, key, params, hint] */
$presets = [
    ['ผู้เรียนทั้งหมด ณ 10 มิ.ย. ' . $y, 'snapshot', ['date' => $jun], 'st-group', 'blue'],
    ['ปวช. ณ 10 มิ.ย. ' . $y, 'snapshot', ['date' => $jun, 'level' => 'ปวช.'], 'st-backpack', 'blue'],
    ['ปวส. ณ 10 มิ.ย. ' . $y, 'snapshot', ['date' => $jun, 'level' => 'ปวส.'], 'st-book', 'violet'],
    ['ผู้เรียนทั้งหมด ณ 10 พ.ย. ' . $y, 'snapshot', ['date' => $nov], 'st-calendar', 'blue'],
    ['รับเข้า ปีการศึกษา ' . $y . ' (ณ 10 มิ.ย.)', 'new_entrants', ['year' => $y, 'date' => $jun], 'st-user-plus', 'green'],
    ['ทวิภาคี ณ 10 มิ.ย. ' . $y, 'snapshot', ['date' => $jun, 'system' => 'ทวิภาคี'], 'st-briefcase', 'violet'],
    ['ทวิศึกษา ณ 10 มิ.ย. ' . $y, 'snapshot', ['date' => $jun, 'system' => 'ทวิศึกษา'], 'st-link', 'violet'],
    ['ผู้เรียน ปวช. ได้รับเรียนฟรี ณ 10 มิ.ย.', 'free15', ['date' => $jun], 'st-gift', 'green'],
    ['ผู้สำเร็จการศึกษา ปีการศึกษา ' . $y, 'graduates', ['year' => $y], 'st-cap', 'green'],
    ['อัตราสำเร็จรุ่น ปวช. (%)', 'cohort_rate', ['year' => $y, 'level' => 'ปวช.'], 'st-target', 'green'],
    ['อัตราสำเร็จรุ่น ปวส. (%)', 'cohort_rate', ['year' => $y, 'level' => 'ปวส.'], 'st-target', 'green'],
    ['ออกกลางคัน ปีการศึกษา ' . $y, 'dropouts', ['year' => $y], 'st-user-minus', 'red'],
    ['กลับเข้าสู่ระบบ ปีการศึกษา ' . $y, 'returned', ['year' => $y], 'st-undo', 'green'],
    ['ผู้เรียนพิการ ณ 10 มิ.ย.', 'disabled', ['date' => $jun], 'st-access', 'blue'],
    ['กลุ่มเสี่ยง GPAX < 2.00', 'gpax_risk', ['year' => $y], 'st-trend-down', 'amber'],
    ['ผู้สอบมาตรฐานวิชาชีพ ' . $y, 'std_exam', ['year' => $y], 'st-badge', 'amber'],
    ['  └ สาขา S-curve', 'std_exam', ['year' => $y, 'scurve' => 1], 'st-rocket', 'amber'],
];

layout_start('ตัวชี้วัดอัตโนมัติ', 'indicators');
page_head('ตัวชี้วัดอัตโนมัติจากข้อมูล ศธ.02', $active ? 'ข้อมูลชุดที่ ' . (int) $active['id'] . ' · ส่งออก ' . thai_date($active['exported_on'] ?: substr($active['imported_at'], 0, 10)) . ' · ' . number_format((int) $active['row_count']) . ' ระเบียน' : 'ยังไม่มีข้อมูล',
    '<form class="inline" method="get"><input type="hidden" name="r" value="indicators"><label class="field field-inline"><span>ปีการศึกษา</span><input class="input input-sm" type="number" name="y" value="' . $y . '" min="2550" max="2700"></label> <button class="btn btn-sm">แสดง</button></form>');

if (!$active): ?>
  <div class="empty"><h2>ยังไม่มีข้อมูลนักเรียนที่ใช้คำนวณ</h2>
    <p><?= can_manage() ? '<a href="' . url('students') . '">นำเข้าไฟล์ ศธ.02</a> ก่อน แล้วตัวชี้วัดจะคำนวณให้อัตโนมัติ' : 'รอผู้ประสานงานนำเข้าไฟล์ ศธ.02' ?></p></div>
<?php layout_end(); return; endif; ?>

<?php if ($detail):
    $def = $detail['def'];
    $p = $detail['params'];
    $isRate = ($def['mode'] ?? 'count') === 'rate';
    $bd = ind_breakdown($isRate ? $detail['den'] : $detail['rows'], $p['year'], $def['by_class']);
    $bdNum = $isRate ? ind_breakdown($detail['rows'], $p['year'], $def['by_class']) : null;
    $systems = ['ปกติ', 'ทวิภาคี', 'ทวิศึกษา'];
?>
<section class="card card-pad ind-detail" id="detail">
  <div class="block-head">
    <div><div class="kicker"><?= h($def['group']) ?></div><h2 class="h2"><?= h($def['label']) ?></h2></div>
    <a class="btn btn-sm btn-ghost" href="<?= url('indicators', ['y' => $y]) ?>">ปิด</a>
  </div>
  <form method="get" class="fe-grid ind-form">
    <input type="hidden" name="r" value="indicators">
    <label class="field span-2"><span>ตัวชี้วัด</span><select class="input" name="k"><?php foreach ($defs as $k => $d): ?><option value="<?= h($k) ?>" <?= $k === $key ? 'selected' : '' ?>><?= h($d['group'] . ' › ' . $d['label']) ?></option><?php endforeach; ?></select></label>
    <?php if (in_array('year', $def['params'], true)): ?><label class="field"><span>ปีการศึกษา</span><input class="input" type="number" name="ip[year]" value="<?= (int) $p['year'] ?>"></label><?php endif; ?>
    <?php if (in_array('date', $def['params'], true)): ?><label class="field"><span>ณ วันที่</span><input class="input" type="date" name="ip[date]" value="<?= h($p['date']) ?>"></label><?php endif; ?>
    <?php if (in_array('level', $def['params'], true)): ?><label class="field"><span>ระดับ</span><select class="input" name="ip[level]"><?php foreach (['' => 'ทุกระดับ', 'ปวช.' => 'ปวช.', 'ปวส.' => 'ปวส.'] as $k => $v): ?><option value="<?= h($k) ?>" <?= $p['level'] === $k ? 'selected' : '' ?>><?= h($v) ?></option><?php endforeach; ?></select></label><?php endif; ?>
    <?php if (in_array('system', $def['params'], true)): ?><label class="field"><span>ระบบ</span><select class="input" name="ip[system]"><?php foreach (['' => 'ทุกระบบ', 'ปกติ' => 'ปกติ', 'ทวิภาคี' => 'ทวิภาคี', 'ทวิศึกษา' => 'ทวิศึกษา'] as $k => $v): ?><option value="<?= h($k) ?>" <?= $p['system'] === $k ? 'selected' : '' ?>><?= h($v) ?></option><?php endforeach; ?></select></label><?php endif; ?>
    <?php if (in_array('class_year', $def['params'], true)): ?><label class="field"><span>ชั้นปี</span><select class="input" name="ip[class_year]"><?php foreach ([0 => 'ทุกชั้นปี', 1 => 'ปี 1', 2 => 'ปี 2', 3 => 'ปี 3'] as $k => $v): ?><option value="<?= $k ?>" <?= $p['class_year'] === $k ? 'selected' : '' ?>><?= h($v) ?></option><?php endforeach; ?></select></label><?php endif; ?>
    <?php if (in_array('of', $def['params'], true)): ?><label class="field"><span>นับค่าไม่ซ้ำของ</span><select class="input" name="ip[of]"><?php foreach (['major' => 'สาขาวิชา', 'dual_school' => 'โรงเรียนคู่', 'class_group' => 'กลุ่มเรียน'] as $k => $v): ?><option value="<?= h($k) ?>" <?= $p['of'] === $k ? 'selected' : '' ?>><?= h($v) ?></option><?php endforeach; ?></select></label><?php endif; ?>
    <?php if (in_array('include_transfer', $def['params'], true)): ?><label class="check"><input type="checkbox" name="ip[include_transfer]" value="1" <?= $p['include_transfer'] ? 'checked' : '' ?>> รวมผู้ย้าย/ศึกษาต่อ</label><?php endif; ?>
    <?php if (in_array('scurve', $def['params'], true)): ?><label class="check"><input type="checkbox" name="ip[scurve]" value="1" <?= $p['scurve'] ? 'checked' : '' ?>> เฉพาะ S-curve</label><?php endif; ?>
    <div class="btn-row span-2"><button class="btn btn-primary btn-sm">คำนวณ</button></div>
  </form>

  <div class="ind-result">
    <div class="ind-value"><b><?= $detail['value'] === null ? '—' : h(num($detail['value'], 2)) ?></b><small><?= $isRate ? 'ร้อยละ (' . count($detail['rows']) . ' / ' . count((array) $detail['den']) . ')' : (($def['mode'] ?? '') === 'distinct' ? 'รายการ' : 'คน') ?></small></div>
    <div class="ind-cond"><span class="kicker">เงื่อนไขที่ใช้นับ</span><p><?= h($detail['desc']) ?></p>
      <?php if ($detail['error']): ?><p class="ritem-err"><?= icon('alert', 14) ?> <?= h($detail['error']) ?></p><?php endif; ?>
      <p class="hint">ใช้ในข้อสรุปตามแบบ สอศ.: เลือกวิธีได้ค่า “ตัวชี้วัดอัตโนมัติจาก ศธ.02” → <?= h($def['label']) ?> · <?= h(ind_params_text($key, $p)) ?></p></div>
  </div>

  <?php if ($bd): ?>
  <h3 class="h3">แยกตามระดับ<?= $def['by_class'] ? ' / ชั้นปี (ณ ปีการศึกษา ' . $p['year'] . ')' : '' ?> / ระบบ<?= $isRate ? ' — สำเร็จ / แรกเข้า' : '' ?></h3>
  <div class="tbl-wrap"><table class="grid">
    <thead><tr><th>ระดับ</th><?php if ($def['by_class']): ?><th>ชั้นปี</th><?php endif; ?><?php foreach ($systems as $s): ?><th class="n"><?= h($s) ?></th><?php endforeach; ?><th class="n">รวม</th></tr></thead>
    <tbody>
    <?php foreach ($bd as $lv => $byCy): foreach ($byCy as $cy => $bySys): ?>
      <tr><td><?= h($lv) ?></td><?php if ($def['by_class']): ?><td><?= $cy ? 'ปี ' . $cy : '—' ?></td><?php endif; ?>
        <?php foreach ($systems as $s): $n = $bySys[$s] ?? 0; $num = $bdNum[$lv][$cy][$s] ?? 0; ?>
          <td class="n"><?= $isRate ? ($n ? $num . ' / ' . $n . ' <small class="muted">(' . number_format($num / $n * 100, 2) . '%)</small>' : '—') : ($n ? number_format($n) : '—') ?></td>
        <?php endforeach; $tot = array_sum($bySys); $totNum = $isRate ? array_sum($bdNum[$lv][$cy] ?? []) : 0; ?>
        <td class="n"><b><?= $isRate ? $totNum . ' / ' . $tot . ' <small class="muted">(' . ($tot ? number_format($totNum / $tot * 100, 2) : '0') . '%)</small>' : number_format($tot) ?></b></td></tr>
    <?php endforeach; endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>

  <?php if (($def['mode'] ?? '') === 'distinct' && $detail['rows']):
      $vals = [];
      foreach ($detail['rows'] as $r) {
          $v = $r[$p['of']] ?? null;
          if ($v !== null && $v !== '') {
              $vals[$v] = ($vals[$v] ?? 0) + 1;
          }
      }
      arsort($vals); ?>
    <h3 class="h3">รายการที่นับ</h3>
    <table class="grid grid-compact"><?php foreach ($vals as $v => $n): ?><tr><td><?= h($v) ?></td><td class="n"><?= number_format($n) ?> คน</td></tr><?php endforeach; ?></table>
  <?php endif; ?>

  <?php if (can_manage() && $detail['rows'] && ($def['mode'] ?? '') !== 'distinct'): ?>
    <details class="drill"><summary>รายการระเบียนที่นับ (<?= number_format(count($detail['rows'])) ?>) — สำหรับตรวจสอบภายในเท่านั้น</summary>
      <p class="hint">แสดงเฉพาะรหัสประจำตัวและข้อมูลที่ใช้นับ ไม่มีชื่อหรือเลขบัตร — ใช้ตรวจย้อนกับ ศธ.02 ห้ามส่งออกนอกวิทยาลัย</p>
      <div class="tbl-wrap"><table class="grid grid-compact">
        <thead><tr><th>รหัส</th><th>ระดับ</th><th>ระบบ</th><th>สาขา</th><th>ปีเข้า</th><th>วันที่เข้า</th><th>สถานะ</th><th>วันที่ออก/จบ</th><th>เหตุที่ออก</th></tr></thead>
        <?php foreach (array_slice($detail['rows'], 0, 500) as $r): ?>
          <tr><td class="mono"><?= h($r['student_code']) ?></td><td><?= h($r['level']) ?></td><td><?= h($r['system']) ?></td><td><?= h($r['major']) ?></td><td><?= h($r['entry_year']) ?></td><td><?= thai_date($r['entry_date']) ?></td><td><?= h($r['status']) ?><?= $r['is_duplicate'] ? ' <span class="chip chip-est">ระเบียนซ้ำ</span>' : '' ?></td><td><?= thai_date($r['left_on']) ?></td><td class="small"><?= h($r['exit_reason']) ?></td></tr>
        <?php endforeach; ?>
      </table></div>
      <?php if (count($detail['rows']) > 500): ?><p class="hint">แสดง 500 รายการแรก</p><?php endif; ?>
    </details>
  <?php endif; ?>
</section>
<?php endif; ?>

<p class="muted">ตัวเลขทุกช่องคำนวณจากข้อมูลนักเรียนชุดที่ใช้งานอยู่ตามกฎของ สอศ. (วันเก็บข้อมูล 10 มิ.ย. / 10 พ.ย., ชั้นปีคิดจากปีที่เข้าเรียน, ตัดระเบียนผู้เข้าเรียนที่เปลี่ยนสภาพ) — กดตัวเลขเพื่อดูเงื่อนไขและรายละเอียด</p>
<section class="figures figures-ind">
  <?php foreach ($presets as [$label, $k, $ip, $ic, $tone]): $r = indicator_compute($k, $ip); ?>
    <a class="figure fig-<?= $r['error'] ? 'red' : $tone ?>" href="<?= url('indicators', ['k' => $k, 'ip' => $ip, 'y' => $y]) ?>#detail" title="<?= h($r['desc']) ?>">
      <span class="fig-ic"><?= icon($ic, 24) ?></span>
      <b><?= $r['value'] === null ? '—' : h(num($r['value'], 2)) ?></b><span><?= h($label) ?></span></a>
  <?php endforeach; ?>
</section>
<?php
layout_end();
