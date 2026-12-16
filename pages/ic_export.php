<?php
declare(strict_types=1);

require_login();
if (!can_view_all()) {
    require_role('admin', 'coordinator', 'viewer');
}
$fy = ic_selected_year();
$divisions = q_all("SELECT id, name FROM departments WHERE kind = 'division' ORDER BY sort_order, name");
$reported = [];
foreach (q_all('SELECT r.*, d.name AS unit_name, d.parent_id FROM ic_risks r JOIN departments d ON d.id = r.department_id WHERE r.fiscal_year = ? AND r.is_reported = 1 ORDER BY r.id', [$fy]) as $r) {
    $reported[(int) $r['parent_id']][] = $r;
}
$tree = pk4_tree($fy);
audit('ic.export.view', 'fiscal_year', $fy);

function copy_row(string $label, string $value, string $extra = ''): string
{
    $v = trim($value);
    return '<li><span class="cl-label">' . h($label) . $extra . '</span><span class="cl-text">' . ($v === '' ? '<span class="muted">—</span>' : nl2br(h($v))) . '</span>'
        . '<button class="icon-btn noprint" type="button" data-copy-text="' . h($v) . '" title="คัดลอก" ' . ($v === '' ? 'disabled' : '') . '>' . icon('copy', 16) . '</button></li>';
}

function improvements_text(int $riskId): string
{
    $out = [];
    foreach (q_all('SELECT * FROM ic_improvements WHERE risk_id = ? ORDER BY sort_order, id', [$riskId]) as $k => $i) {
        $meta = array_filter([$i['owner_name'] ? 'ผู้รับผิดชอบ: ' . $i['owner_name'] : '', $i['due_date'] ? 'กำหนดเสร็จ ' . thai_date($i['due_date']) : '']);
        $out[] = '(' . ($k + 1) . ') ' . $i['action'] . ($meta ? ' (' . implode(' ', $meta) . ')' : '');
    }
    return implode("\n", $out);
}

layout_start('คัดลอกไปกรอกระบบ สอศ.', 'ic');
page_head('คัดลอกไปกรอกระบบควบคุมภายใน สอศ.', 'ปีงบประมาณ ' . $fy, ic_year_switch($fy, 'ic_export') . ' <button class="btn btn-sm btn-ghost" type="button" onclick="window.print()">' . icon('print', 16) . ' พิมพ์</button>',
    'เรียงตามลำดับหน้าจอของระบบ สอศ. — กดปุ่มคัดลอกทีละช่องแล้ววางในระบบ');
ic_tabs('ic_export', $fy);
?>
<section class="sheet">
  <header class="sheet-head"><div><div class="kicker"><?= h(college_name()) ?></div><h2>แบบ ปค.5 — รายงานการประเมินผลและการปรับปรุงการควบคุมภายใน</h2></div></header>
  <?php foreach ($divisions as $d): $list = $reported[(int) $d['id']] ?? []; ?>
    <h3 class="h3 sheet-sec"><?= h($d['name']) ?></h3>
    <?php if (!$list): ?><p class="callout callout-warn callout-left noprint">ยังไม่ได้เลือกความเสี่ยงที่จะรายงานของฝ่ายนี้ — เลือกที่หน้าความเสี่ยง (ช่อง “เลือกเรื่องนี้รายงานในระบบ สอศ.”)</p><?php continue; endif; ?>
    <?php foreach ($list as $r): $lv = ic_level((int) $r['likelihood'], (int) $r['impact']); ?>
      <?php if ($r['status'] !== 'approved'): ?><p class="callout callout-warn callout-left noprint"><?= icon('alert', 14) ?> สถานะ “<?= h(ic_status_labels()[$r['status']]) ?>” — ยังไม่ได้อนุมัติภายใน <a href="<?= url('ic_risk', ['id' => $r['id']]) ?>">เปิดดู</a></p><?php endif; ?>
      <ol class="copylist copylist-text">
        <?= copy_row('งาน (ภารกิจ)', $r['unit_name']) ?>
        <?= copy_row('วัตถุประสงค์ (ติ๊ก)', implode("\n", array_map(static fn ($o) => '☑ ' . (ic_objective_labels()[$o] ?? $o), json_arr($r['objectives_json'])))) ?>
        <?= copy_row('ความเสี่ยง', $r['risk_text'], $r['risk_option_id'] ? '' : ' <small class="muted">(อื่น ๆ โปรดระบุ)</small>') ?>
        <?= copy_row('ระดับความเสี่ยง', $lv['label']) ?>
        <?= copy_row('ค่าคะแนนผลกระทบ', ic_scale_labels()[(int) $r['impact']]) ?>
        <?= copy_row('ค่าคะแนนโอกาส', ic_scale_labels()[(int) $r['likelihood']]) ?>
        <?= copy_row('การควบคุมที่มีอยู่', (string) $r['existing_control'], $r['control_option_id'] || !$r['existing_control'] ? '' : ' <small class="muted">(อื่น ๆ โปรดระบุ)</small>') ?>
        <?= copy_row('การประเมินผลการควบคุม', ic_assessment_labels()[$r['control_assessment']] ?? '') ?>
        <?= copy_row('ความเสี่ยงที่มีอยู่', (string) $r['residual_risk']) ?>
        <?= copy_row('การปรับปรุงการควบคุมภายใน', improvements_text((int) $r['id'])) ?>
      </ol>
    <?php endforeach; ?>
  <?php endforeach; ?>
</section>

<section class="sheet">
  <header class="sheet-head"><div><div class="kicker"><?= h(college_name()) ?></div><h2>แบบ ปค.4 — รายงานการประเมินองค์ประกอบของการควบคุมภายใน</h2></div></header>
  <?php foreach ($tree as $cid => $c): ?>
    <h3 class="h3 sheet-sec">องค์ประกอบที่ <?= (int) $c['no'] ?> <?= h($c['name']) ?></h3>
    <?php foreach ($c['principles'] as $p): $st = pk4_principle_state($p); ?>
      <h4 class="sheet-sub">หลักการ <?= (int) $p['no'] ?> <?= h($p['name']) ?> <?= $st['done'] ? '' : '<span class="chip chip-ic-draft noprint">ยังไม่ยืนยัน</span>' ?></h4>
      <ol class="copylist copylist-text">
        <?php foreach ($p['items'] as $it): $a = $it['answer'];
            $res = ['yes' => 'ใช่', 'no' => 'ไม่ใช่', 'done' => 'ดำเนินการ'][$a['result'] ?? ''] ?? '—';
            $ex = (string) ($a['explanation'] ?? '');
            $over = mb_strlen($ex) > PK4_LIMIT; ?>
          <li class="<?= $over ? 'cl-bad' : '' ?> <?= $it['item_type'] === 'sub' ? 'cl-sub' : '' ?>">
            <span class="cl-label"><code class="key"><?= h($it['code']) ?></code> <?= h($it['title'] ?? '') ?> <b class="cl-res"><?= h($res) ?></b><?php if ($over): ?> <small class="cl-diff">เกิน <?= mb_strlen($ex) ?>/150</small><?php endif; ?></span>
            <span class="cl-text"><?= $ex === '' ? '<span class="muted">—</span>' : h($ex) ?></span>
            <button class="icon-btn noprint" type="button" data-copy-text="<?= h($ex) ?>" title="คัดลอกคำอธิบาย" <?= $ex === '' ? 'disabled' : '' ?>><?= icon('copy', 16) ?></button>
          </li>
        <?php endforeach; ?>
      </ol>
    <?php endforeach; ?>
    <ol class="copylist copylist-text"><?= copy_row('ความคิดเห็นของสถานศึกษา', (string) ($c['comment']['comment'] ?? ''), ($c['comment']['locked'] ?? 0) ? '' : ' <small class="muted noprint">(ยังไม่ยืนยัน)</small>') ?></ol>
  <?php endforeach; ?>
  <footer class="sheet-foot">
    <div>ผู้จัดทำ ........................................ <br>ผู้รับผิดชอบงานควบคุมภายใน</div>
    <div>ผู้รับรอง ........................................ <br>ผู้อำนวยการ</div>
  </footer>
</section>
<?php
layout_end();
