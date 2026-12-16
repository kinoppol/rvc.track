<?php
declare(strict_types=1);

/*
 * Paper version of a request's form, for people who find typing on a computer or
 * phone hard. A coordinator later keys the answers in with “กรอกแทน”, noting
 * that the data came from a paper form.
 *   ?r=printform&id=<request>                  blank form
 *   ?r=printform&id=<request>&a=<assignment>   form with that person's name and scope
 *   ?r=printform&id=<request>&all=pending      one named form per person who has not submitted
 */
$me = require_login();
$req = q_one('SELECT * FROM requests WHERE id = ?', [input_int('id')]);
if (!$req) {
    flash('error', 'ไม่พบคำขอข้อมูลนี้');
    redirect('tasks');
}

$people = [];
if (input_int('a') > 0) {
    $one = q_one('SELECT a.*, u.full_name, u.position, d.name AS dept FROM assignments a JOIN users u ON u.id = a.user_id
        LEFT JOIN departments d ON d.id = u.department_id WHERE a.id = ? AND a.request_id = ?', [input_int('a'), $req['id']]);
    if (!$one || !can_see_assignment($one)) {
        flash('error', 'ไม่พบงานนี้ หรือคุณไม่มีสิทธิ์เปิด');
        redirect('tasks');
    }
    $people[] = $one;
} elseif (can_view_all()) {
    if (input('all') === 'pending') {
        $people = q_all("SELECT a.*, u.full_name, u.position, d.name AS dept FROM assignments a JOIN users u ON u.id = a.user_id
            LEFT JOIN departments d ON d.id = u.department_id
            WHERE a.request_id = ? AND a.status IN ('pending','draft','returned') ORDER BY u.full_name, a.scope_label", [$req['id']]);
    }
} else {
    // a respondent printing a blank copy of a form assigned to them
    $mine = q_one('SELECT a.*, u.full_name, u.position, d.name AS dept FROM assignments a JOIN users u ON u.id = a.user_id
        LEFT JOIN departments d ON d.id = u.department_id WHERE a.request_id = ? AND a.user_id = ? ORDER BY a.id LIMIT 1', [$req['id'], $me['id']]);
    if (!$mine) {
        flash('error', 'คุณไม่มีสิทธิ์พิมพ์แบบฟอร์มนี้');
        redirect('tasks');
    }
    $people[] = $mine;
}
if (!$people) {
    $people[] = null; // one blank sheet
}

$fields = request_fields((int) $req['id']);
$rowsPerTable = max(3, min(30, input_int('rows') ?: 8));
$wide = false;
foreach ($fields as $f) {
    if ($f['type'] === 'table' && count(table_columns($f)) > 5) {
        $wide = true;
    }
}
$token = $req['share_token'] ?? null;
$online = $token ? share_url((string) $token) : absolute_url('tasks');
$req['due_date'] = $req['due_date'] ?? null;

audit('request.print', 'request', (int) $req['id'], ['sheets' => count($people)]);

$dots = static fn (int $n = 1): string => str_repeat('<div class="pf-line"></div>', $n);
$box = '<span class="pf-box"></span>';

header('Content-Type: text/html; charset=utf-8');
?><!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>แบบฟอร์มกระดาษ · <?= h($req['code']) ?> <?= h($req['title']) ?></title>
<link rel="stylesheet" href="<?= asset('css/fonts.css') ?>">
<style>
  :root { --ink: #1b2235; --muted: #5b6275; --rule: #9aa0ad; --accent: #e8355f; }
  * { box-sizing: border-box; }
  body { margin: 0; font-family: Anuphan, "Noto Sans Thai", Tahoma, sans-serif; color: var(--ink); background: #eef0f5; font-size: 14px; line-height: 1.5; }
  .pf-tools { position: sticky; top: 0; z-index: 2; display: flex; flex-wrap: wrap; gap: 8px; align-items: center; padding: 10px 16px; background: #fff; box-shadow: 0 4px 18px -10px rgba(27, 34, 53, .5); }
  .pf-tools b { margin-right: auto; }
  .pf-tools a, .pf-tools button, .pf-tools select { font: inherit; font-size: 14px; padding: 7px 14px; border-radius: 999px; border: 1.5px solid #d5d8e1; background: #fff; color: var(--ink); text-decoration: none; cursor: pointer; }
  .pf-tools button.primary { background: linear-gradient(135deg, #e8355f, #ff7a45); color: #fff; border-color: transparent; font-weight: 600; }
  .pf-sheet { width: 210mm; min-height: 297mm; margin: 18px auto; padding: 14mm 14mm 16mm; background: #fff; box-shadow: 0 10px 40px -20px rgba(27, 34, 53, .45); }
  .pf-sheet.wide { width: 297mm; min-height: 210mm; }
  .pf-head { display: grid; grid-template-columns: 1fr auto; gap: 4px 16px; border-bottom: 2.5px solid var(--ink); padding-bottom: 8px; margin-bottom: 10px; }
  .pf-org { font-size: 12px; color: var(--muted); }
  .pf-code { font-family: "IBM Plex Mono", monospace; font-size: 12px; text-align: right; }
  .pf-title { grid-column: 1 / -1; font-size: 19px; font-weight: 700; margin: 2px 0 0; line-height: 1.35; }
  .pf-meta { grid-column: 1 / -1; display: flex; flex-wrap: wrap; gap: 4px 18px; font-size: 12.5px; color: var(--muted); }
  .pf-meta b { color: var(--ink); font-weight: 600; }
  .pf-who { display: grid; grid-template-columns: 1fr 1fr; gap: 6px 18px; border: 1.5px solid var(--ink); border-radius: 6px; padding: 8px 12px; margin-bottom: 10px; font-size: 13.5px; }
  .pf-who .full { grid-column: 1 / -1; }
  .pf-fill { display: inline-block; min-width: 55%; border-bottom: 1px dotted var(--ink); padding: 0 4px; font-weight: 600; }
  .pf-how { display: flex; flex-wrap: wrap; gap: 4px 16px; }
  .pf-note { font-size: 12.5px; background: #f5f6fa; border-left: 3px solid var(--accent); padding: 6px 10px; margin-bottom: 12px; }
  .pf-purpose { font-size: 12.5px; margin: 0 0 10px; }
  .pf-q { break-inside: avoid; page-break-inside: avoid; padding: 6px 0 9px; border-bottom: 1px solid #e3e5ec; }
  .pf-q-label { font-weight: 600; font-size: 14.5px; }
  .pf-no { display: inline-block; min-width: 24px; font-weight: 700; color: var(--accent); }
  .pf-req { color: var(--accent); }
  .pf-help { font-size: 12.5px; color: var(--muted); margin: 1px 0 0 24px; }
  .pf-ans { margin: 6px 0 0 24px; }
  .pf-line { border-bottom: 1px dotted var(--ink); height: 26px; }
  .pf-num { display: inline-block; width: 46mm; height: 26px; border: 1.3px solid var(--ink); border-radius: 4px; vertical-align: middle; margin-right: 6px; }
  .pf-box { display: inline-block; width: 15px; height: 15px; border: 1.4px solid var(--ink); border-radius: 3px; vertical-align: -2px; margin-right: 6px; }
  .pf-opts { display: flex; flex-wrap: wrap; gap: 6px 22px; }
  .pf-hint { font-size: 12px; color: var(--muted); font-weight: 400; }
  .pf-section { break-after: avoid; margin: 12px 0 2px; padding-bottom: 3px; border-bottom: 2px solid var(--ink); font-size: 16px; font-weight: 700; }
  table.pf-tbl { width: 100%; border-collapse: collapse; table-layout: fixed; font-size: 12px; }
  .pf-tbl th, .pf-tbl td { border: 1px solid var(--ink); padding: 3px 5px; vertical-align: top; }
  .pf-tbl th { background: #f0f1f5; font-weight: 600; text-align: center; line-height: 1.3; }
  .pf-tbl th small { display: block; font-weight: 400; color: var(--muted); font-size: 10.5px; }
  .pf-tbl td { height: 9mm; }
  .pf-tbl .rn { width: 9mm; text-align: center; color: var(--muted); }
  .pf-tbl tfoot td { background: #f7f7fa; font-weight: 600; height: 8mm; }
  .pf-ev { margin-top: 5px; font-size: 12.5px; }
  .pf-sign { display: grid; grid-template-columns: 1fr 1fr; gap: 18px; margin-top: 18px; font-size: 13px; break-inside: avoid; }
  .pf-sign div { text-align: center; }
  .pf-sign .pf-line { margin: 22px 10% 2px; }
  .pf-office { margin-top: 12px; border: 1px dashed var(--rule); border-radius: 6px; padding: 6px 10px; font-size: 12px; color: var(--muted); display: flex; flex-wrap: wrap; gap: 4px 18px; break-inside: avoid; }
  .pf-foot { margin-top: 10px; font-size: 10.5px; color: var(--muted); display: flex; justify-content: space-between; gap: 10px; }
  .pf-foot code { font-family: "IBM Plex Mono", monospace; word-break: break-all; }
  @page { size: A4; margin: 10mm; }
  @page wide { size: A4 landscape; margin: 10mm; }
  @media print {
    body { background: #fff; }
    .pf-tools { display: none; }
    .pf-sheet { width: auto; min-height: 0; margin: 0; padding: 0; box-shadow: none; break-after: page; page-break-after: always; }
    .pf-sheet:last-child { break-after: auto; page-break-after: auto; }
    .pf-sheet.wide { page: wide; }
  }
  @media (max-width: 820px) { .pf-sheet, .pf-sheet.wide { width: auto; min-height: 0; margin: 10px; padding: 16px; } .pf-who { grid-template-columns: 1fr; } }
</style>
</head>
<body>
<div class="pf-tools">
  <b><?= count($people) > 1 || $people[0] ? 'แบบฟอร์มกระดาษ ' . count($people) . ' ชุด' : 'แบบฟอร์มกระดาษ (เปล่า)' ?></b>
  <form method="get" style="display:contents">
    <input type="hidden" name="r" value="printform"><input type="hidden" name="id" value="<?= (int) $req['id'] ?>">
    <?php if (input_int('a')): ?><input type="hidden" name="a" value="<?= input_int('a') ?>"><?php endif; ?>
    <?php if (input('all') === 'pending'): ?><input type="hidden" name="all" value="pending"><?php endif; ?>
    <?php if (array_filter($fields, static fn ($f) => $f['type'] === 'table')): ?>
      <label>แถวว่างในตาราง <select name="rows" onchange="this.form.submit()"><?php foreach ([5, 8, 10, 15, 20, 30] as $n): ?><option <?= $n === $rowsPerTable ? 'selected' : '' ?>><?= $n ?></option><?php endforeach; ?></select></label>
    <?php endif; ?>
  </form>
  <a href="<?= can_view_all() ? url('request', ['id' => $req['id']]) : url('tasks') ?>">กลับ</a>
  <button class="primary" type="button" onclick="window.print()">พิมพ์</button>
</div>

<?php foreach ($people as $p): $due = ($p['due_date'] ?? null) ?: $req['due_date']; ?>
<section class="pf-sheet<?= $wide ? ' wide' : '' ?>">
  <header class="pf-head">
    <div class="pf-org"><?= h(college_name()) ?> · <?= h(setting('owner_unit', 'งานติดตามและประเมินผลการอาชีวศึกษา')) ?></div>
    <div class="pf-code"><?= h($req['code']) ?></div>
    <h1 class="pf-title"><?= h($req['title']) ?></h1>
    <div class="pf-meta">
      <span>ข้อมูล ณ วันที่ <b><?= thai_date($req['data_as_of'] ?? null) ?></b></span>
      <span>ส่งคืนภายใน <b><?= thai_date($due) ?></b></span>
      <?php if (!empty($req['ovec_source'])): ?><span>ต้นเรื่อง <b><?= h($req['ovec_source']) ?></b></span><?php endif; ?>
    </div>
  </header>

  <div class="pf-who">
    <div>ชื่อผู้ให้ข้อมูล <span class="pf-fill"><?= $p ? h($p['full_name']) : '&nbsp;' ?></span></div>
    <div>ตำแหน่ง / งาน <span class="pf-fill"><?= $p ? h($p['position'] ?: ($p['dept'] ?? '')) : '&nbsp;' ?></span></div>
    <?php if (!$p || $p['scope_label']): ?><div class="full">ขอบเขตที่รับผิดชอบ <span class="pf-fill"><?= $p ? h($p['scope_label']) : '&nbsp;' ?></span></div><?php endif; ?>
    <div class="full pf-how">วิธีได้ข้อมูล:
      <?php foreach (['ผู้ให้ข้อมูลกรอกเอง', 'สัมภาษณ์', 'ร่วมสำรวจ'] as $m): ?><span><?= $box ?><?= h($m) ?></span><?php endforeach; ?>
      <span>วันที่ ............/............/............</span></div>
  </div>

  <?php if (!empty($req['purpose'])): ?><p class="pf-purpose"><b>ข้อมูลนี้ใช้ทำอะไร:</b> <?= h(mb_strimwidth((string) $req['purpose'], 0, 400, '…')) ?></p><?php endif; ?>
  <div class="pf-note">เขียนให้อ่านง่าย ทำเครื่องหมาย ✓ ในช่อง <?= $box ?>ที่เลือก ข้อที่มีเครื่องหมาย <span class="pf-req">*</span> ต้องตอบ แนบสำเนาหลักฐานมากับแบบฟอร์มนี้ แล้วส่งคืนงานติดตามฯ — งานติดตามฯ จะนำข้อมูลเข้าระบบแทน</div>

  <?php $n = 0; foreach ($fields as $f):
      if ($f['type'] === 'section'): ?>
        <div class="pf-section"><?= h($f['label']) ?></div>
        <?php if ($f['help']): ?><p class="pf-help" style="margin-left:0"><?= nl2br(h($f['help'])) ?></p><?php endif; ?>
      <?php continue; endif; $n++; ?>
    <div class="pf-q">
      <div class="pf-q-label"><span class="pf-no"><?= $n ?>.</span><?= h($f['label']) ?><?= $f['is_required'] ? ' <span class="pf-req">*</span>' : '' ?>
        <?php if ($f['type'] === 'choice' || $f['type'] === 'yesno'): ?><span class="pf-hint">(เลือก 1 ข้อ)</span><?php elseif ($f['type'] === 'multi'): ?><span class="pf-hint">(เลือกได้มากกว่า 1 ข้อ)</span><?php endif; ?></div>
      <?php if ($f['help']): ?><p class="pf-help"><?= nl2br(h($f['help'])) ?></p><?php endif; ?>
      <div class="pf-ans">
        <?php switch ($f['type']):
          case 'number': ?><span class="pf-num"></span><?= h((string) $f['unit']) ?><?php break;
          case 'text': ?><?= $dots(1) ?><?php break;
          case 'textarea': ?><?= $dots(4) ?><?php break;
          case 'date': ?>วันที่ ............ เดือน ...................................... พ.ศ. ...............<?php break;
          case 'choice': case 'yesno': case 'multi':
            $opts = $f['type'] === 'yesno' ? ['มี', 'ไม่มี'] : (array) $f['options']; ?>
            <div class="pf-opts"><?php foreach ($opts as $o): ?><span><?= $box ?><?= h((string) $o) ?></span><?php endforeach; ?></div><?php break;
          case 'table':
            $cols = table_columns($f);
            $hasNum = (bool) array_filter($cols, static fn ($c) => $c['type'] === 'number'); ?>
            <table class="pf-tbl">
              <thead><tr><th class="rn">ที่</th>
                <?php foreach ($cols as $c): ?><th><?= h($c['label']) ?><?php if ($c['unit']): ?><small>(<?= h($c['unit']) ?>)</small><?php endif; ?>
                  <?php if ($c['type'] === 'choice' && $c['options']): ?><small><?= h(implode(' / ', $c['options'])) ?></small><?php elseif ($c['type'] === 'date'): ?><small>วว/ดด/ปปปป</small><?php endif; ?></th><?php endforeach; ?></tr></thead>
              <tbody><?php for ($i = 1; $i <= $rowsPerTable; $i++): ?><tr><td class="rn"><?= $i ?></td><?php foreach ($cols as $c): ?><td></td><?php endforeach; ?></tr><?php endfor; ?></tbody>
              <?php if ($hasNum): ?><tfoot><tr><td class="rn">รวม</td><?php foreach ($cols as $c): ?><td></td><?php endforeach; ?></tr></tfoot><?php endif; ?>
            </table>
            <div class="pf-hint">ถ้าแถวไม่พอ เขียนต่อด้านหลังหรือแนบแผ่นเพิ่ม</div>
            <?php break;
          case 'file': ?><span><?= $box ?>แนบเอกสารมาด้วย จำนวน ........ แผ่น</span><?php break;
        endswitch; ?>
        <?php if ($f['type'] !== 'file' && $f['evidence'] !== 'none'): ?>
          <div class="pf-ev"><?= $box ?>แนบหลักฐานประกอบ<?= $f['evidence'] === 'required' ? ' <b>(ต้องแนบ)</b>' : ' (ถ้ามี)' ?> จำนวน ........ แผ่น</div>
        <?php endif; ?>
      </div>
    </div>
  <?php endforeach; ?>

  <div class="pf-q">
    <div class="pf-q-label"><span class="pf-no">✎</span>หมายเหตุ / ข้อมูลเพิ่มเติม</div>
    <div class="pf-ans"><?= $dots(2) ?></div>
  </div>

  <div class="pf-sign">
    <div><div class="pf-line"></div>(<?= $p ? h($p['full_name']) : str_repeat('&nbsp;', 40) ?>)<br>ผู้ให้ข้อมูล · วันที่ ......../......../........</div>
    <div><div class="pf-line"></div>(<?= str_repeat('&nbsp;', 40) ?>)<br>ผู้เก็บ/บันทึกข้อมูลเข้าระบบ · วันที่ ......../......../........</div>
  </div>
  <div class="pf-office"><b>สำหรับงานติดตามฯ</b><span><?= $box ?>บันทึกเข้าระบบแล้ว (กรอกแทน · แบบฟอร์มกระดาษ)</span><span><?= $box ?>แนบภาพแบบฟอร์มนี้ในระบบแล้ว</span></div>
  <footer class="pf-foot"><span>กรอกออนไลน์ได้ที่ <code><?= h($online) ?></code></span><span>พิมพ์ <?= thai_date(date('Y-m-d H:i:s'), true) ?></span></footer>
</section>
<?php endforeach; ?>
</body>
</html>
<?php
exit;
