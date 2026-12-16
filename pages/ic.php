<?php
declare(strict_types=1);

require_login();
$fy = ic_selected_year();

if (is_post() && can_manage() && input('action') === 'rollover') {
    $from = input_int('from');
    $res = ic_rollover($from, $fy, (bool) input('risks'), (bool) input('pk4'));
    flash('ok', "ยกยอดจากปีงบประมาณ {$from}: ความเสี่ยง {$res['risks']} เรื่อง, คำอธิบาย ปค.4 {$res['pk4']} รายการ — ทุกรายการอยู่ในสถานะ “กำลังทำ” รอผู้รับผิดชอบทบทวน");
    redirect('ic', ['fy' => $fy]);
}

$risks = q_all('SELECT r.*, d.name AS unit_name, p.name AS division_name, p.id AS division_id FROM ic_risks r
    JOIN departments d ON d.id = r.department_id LEFT JOIN departments p ON p.id = d.parent_id
    WHERE r.fiscal_year = ? ORDER BY p.sort_order, d.sort_order, r.id', [$fy]);
$heat = [];
foreach ($risks as $r) {
    $heat[(int) $r['likelihood']][(int) $r['impact']][] = $r;
}
$impr = [];
foreach (q_all('SELECT i.status, COUNT(*) n FROM ic_improvements i JOIN ic_risks r ON r.id = i.risk_id WHERE r.fiscal_year = ? GROUP BY i.status', [$fy]) as $x) {
    $impr[$x['status']] = (int) $x['n'];
}
$imprTotal = array_sum($impr);
$q = fiscal_quarter();
$isCurrentFy = $fy === current_fiscal_year_be();
$progressedThisQ = $isCurrentFy ? (int) q_val('SELECT COUNT(DISTINCT i.id) FROM ic_improvements i JOIN ic_risks r ON r.id = i.risk_id JOIN ic_progress g ON g.improvement_id = i.id WHERE r.fiscal_year = ? AND g.quarter = ?', [$fy, $q]) : 0;

$tree = pk4_tree($fy);
$pk = ['principles' => 0, 'pdone' => 0, 'items' => 0, 'answered' => 0, 'evidence' => 0, 'over' => 0];
foreach ($tree as $c) {
    foreach ($c['principles'] as $p) {
        $s = pk4_principle_state($p);
        $pk['principles']++;
        $pk['pdone'] += $s['done'] ? 1 : 0;
        $pk['items'] += $s['items'];
        $pk['answered'] += $s['answered'];
        $pk['evidence'] += $s['evidence'];
        $pk['over'] += $s['over'];
    }
}
$commentsLocked = (int) q_val('SELECT COUNT(*) FROM pk4_comments WHERE fiscal_year = ? AND locked = 1', [$fy]);

$divisions = q_all("SELECT id, name FROM departments WHERE kind = 'division' ORDER BY sort_order, name");
$byDiv = [];
foreach ($risks as $r) {
    $byDiv[(int) $r['division_id']][] = $r;
}
$prevHas = (int) q_val('SELECT (SELECT COUNT(*) FROM ic_risks WHERE fiscal_year = ?) + (SELECT COUNT(*) FROM pk4_answers WHERE fiscal_year = ?)', [$fy - 1, $fy - 1]);

layout_start('ควบคุมภายใน', 'ic');
page_head('ระบบควบคุมภายใน ปีงบประมาณ ' . $fy, 'ปค.4 · ปค.5 · หลักฐาน', ic_year_switch($fy, 'ic'), 'บันทึกความเสี่ยง ความคืบหน้า และหลักฐานตลอดปี เมื่อระบบ สอศ. เปิด (ปกติเดือนตุลาคม) คัดลอกไปกรอกได้ทันที');
ic_tabs('ic', $fy);
?>
<section class="figures">
  <a class="figure fig-red" href="<?= url('ic_risks', ['fy' => $fy]) ?>"><?= fig_ic('st-shield-alert') ?><b><?= count($risks) ?></b><span>ความเสี่ยงที่บันทึก (<?= count(array_filter($risks, static fn ($r) => $r['is_reported'])) ?> เรื่องเลือกรายงาน สอศ.)</span></a>
  <a class="figure fig-green" href="<?= url('ic_risks', ['fy' => $fy]) ?>"><?= fig_ic('st-list-check') ?><b><?= ($impr['done'] ?? 0) ?>/<?= $imprTotal ?></b><span>มาตรการปรับปรุงที่เสร็จแล้ว</span></a>
  <?php if ($isCurrentFy): ?><a class="figure fig-blue <?= $imprTotal && $progressedThisQ < $imprTotal - ($impr['done'] ?? 0) ? 'figure-warn' : '' ?>" href="<?= url('ic_risks', ['fy' => $fy]) ?>"><?= fig_ic('st-trend-up') ?><b><?= $progressedThisQ ?></b><span>มาตรการที่บันทึกความคืบหน้าแล้วใน<?= h(quarter_label($q)) ?></span></a><?php endif; ?>
  <a class="figure fig-violet <?= $pk['over'] ? 'figure-warn' : '' ?>" href="<?= url('pk4', ['fy' => $fy]) ?>"><?= fig_ic('st-check-circle') ?><b><?= $pk['pdone'] ?>/<?= $pk['principles'] ?></b><span>หลักการ ปค.4 ที่ยืนยันแล้ว<?= $pk['over'] ? ' · คำอธิบายเกิน 150 ตัวอักษร ' . $pk['over'] . ' ช่อง' : '' ?></span></a>
  <a class="figure fig-amber" href="<?= url('pk4', ['fy' => $fy, 'noev' => 1]) ?>"><?= fig_ic('st-paperclip') ?><b><?= $pk['evidence'] ?>/<?= $pk['items'] ?></b><span>รายการ ปค.4 ที่มีหลักฐาน</span></a>
</section>

<?php if (can_manage() && !$risks && !$pk['answered'] && $prevHas): ?>
<form method="post" class="callout callout-info">
  <?= csrf_field() ?><input type="hidden" name="action" value="rollover"><input type="hidden" name="from" value="<?= $fy - 1 ?>">
  <div><b>ปีงบประมาณ <?= $fy ?> ยังไม่มีข้อมูล</b> — ยกยอดจากปี <?= $fy - 1 ?> มาเป็นจุดตั้งต้นได้ (ความเสี่ยง มาตรการที่ยังไม่เสร็จ และคำอธิบาย ปค.4) ผู้รับผิดชอบต้องทบทวนและยืนยันใหม่ทุกรายการ
    <div class="checks-inline"><label class="check"><input type="checkbox" name="risks" value="1" checked> ปค.5 ความเสี่ยง</label> <label class="check"><input type="checkbox" name="pk4" value="1" checked> ปค.4 คำอธิบาย</label></div></div>
  <button class="btn btn-primary btn-sm"><?= icon('repeat', 16) ?> ยกยอดจากปี <?= $fy - 1 ?></button>
</form>
<?php endif; ?>

<div class="cols cols-2">
  <section class="card card-pad">
    <h2 class="h2">แผนภาพความเสี่ยง (โอกาส × ผลกระทบ)</h2>
    <div class="heat" role="table" aria-label="แผนภาพความเสี่ยง">
      <div class="heat-ylab">โอกาส →</div>
      <?php for ($l = 4; $l >= 1; $l--): ?>
        <div class="heat-row">
          <span class="heat-axis"><?= h(ic_scale_labels()[$l]) ?></span>
          <?php for ($i = 1; $i <= 4; $i++): $cell = $heat[$l][$i] ?? []; $lv = ic_level($l, $i)['level']; ?>
            <span class="heat-cell risk-<?= $lv ?>" title="โอกาส <?= $l ?> × ผลกระทบ <?= $i ?> = <?= $l * $i ?>">
              <?php if ($cell): ?><b><?= count($cell) ?></b><small><?= h(implode(', ', array_map(static fn ($r) => mb_strimwidth($r['unit_name'], 0, 22, '…'), $cell))) ?></small><?php endif; ?>
            </span>
          <?php endfor; ?>
        </div>
      <?php endfor; ?>
      <div class="heat-row heat-foot"><span class="heat-axis"></span><?php for ($i = 1; $i <= 4; $i++): ?><span><?= h(ic_scale_labels()[$i]) ?></span><?php endfor; ?></div>
      <div class="heat-xlab">ผลกระทบ →</div>
    </div>
  </section>

  <section class="card card-pad">
    <h2 class="h2">ความพร้อมรายงาน สอศ.</h2>
    <ul class="checks">
      <?php foreach ($divisions as $d):
          $list = $byDiv[(int) $d['id']] ?? [];
          $rep = array_values(array_filter($list, static fn ($r) => $r['is_reported']));
          $ok = count($rep) === 1 && $rep[0]['status'] === 'approved';
          $msg = !$list ? 'ยังไม่มีความเสี่ยง' : (count($rep) === 0 ? 'ยังไม่เลือกเรื่องที่จะรายงาน' : (count($rep) > 1 ? 'เลือกรายงานไว้ ' . count($rep) . ' เรื่อง (สอศ. รับ 1 ต่อฝ่าย)' : ic_status_labels()[$rep[0]['status']])); ?>
        <li class="<?= $ok ? 'ok' : 'warn' ?>"><?= icon($ok ? 'check' : 'alert', 16) ?> ปค.5 <?= h($d['name']) ?> — <?= h($msg) ?></li>
      <?php endforeach; ?>
      <li class="<?= $pk['pdone'] === $pk['principles'] && $pk['principles'] ? 'ok' : 'warn' ?>"><?= icon($pk['pdone'] === $pk['principles'] && $pk['principles'] ? 'check' : 'alert', 16) ?> ปค.4 ยืนยันหลักการ <?= $pk['pdone'] ?>/<?= $pk['principles'] ?></li>
      <li class="<?= $commentsLocked === count($tree) && $tree ? 'ok' : 'warn' ?>"><?= icon($commentsLocked === count($tree) && $tree ? 'check' : 'alert', 16) ?> ความคิดเห็นของสถานศึกษา ยืนยันแล้ว <?= $commentsLocked ?>/<?= count($tree) ?> องค์ประกอบ</li>
      <li class="<?= $pk['over'] ? 'warn' : 'ok' ?>"><?= icon($pk['over'] ? 'alert' : 'check', 16) ?> คำอธิบาย ปค.4 ไม่เกิน 150 ตัวอักษร<?= $pk['over'] ? ' (เกิน ' . $pk['over'] . ' ช่อง)' : '' ?></li>
    </ul>
    <p class="hint">หนังสือนำส่งในระบบ สอศ. ออกได้เมื่อ ปค.4 อนุมัติผลโดยรวม และ ปค.5 อนุมัติครบทุกฝ่าย</p>
    <a class="btn btn-sm" href="<?= url('ic_export', ['fy' => $fy]) ?>"><?= icon('copy', 16) ?> หน้าคัดลอกไปกรอกระบบ สอศ.</a>
  </section>
</div>

<section class="block">
  <h2 class="h2">ความเสี่ยงรายฝ่าย</h2>
  <div class="ledger">
    <?php foreach ($risks as $r): ?>
      <a class="ledger-row" href="<?= url('ic_risk', ['id' => $r['id']]) ?>">
        <span class="ledger-code"><?= $r['is_reported'] ? '<span class="chip chip-kind">รายงาน สอศ.</span>' : '' ?></span>
        <span class="ledger-title"><b><?= h(mb_strimwidth($r['risk_text'], 0, 120, '…')) ?></b><small><?= h($r['division_name'] . ' › ' . $r['unit_name']) ?></small></span>
        <span><?= ic_level_chip((int) $r['likelihood'], (int) $r['impact']) ?></span>
        <span><?= ic_status_chip($r['status']) ?></span>
      </a>
    <?php endforeach; ?>
    <?php if (!$risks): ?><div class="empty empty-sm"><p>ยังไม่มีความเสี่ยงในปีงบประมาณนี้ — <a href="<?= url('ic_risks', ['fy' => $fy]) ?>">เพิ่มที่ทะเบียนความเสี่ยง</a></p></div><?php endif; ?>
  </div>
</section>
<?php
layout_end();
