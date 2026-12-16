<?php
declare(strict_types=1);

require_login();
$fy = ic_selected_year();
$myUnits = ic_user_unit_ids();

if (is_post() && input('action') === 'add') {
    $dept = input_int('department_id');
    $unit = q_one("SELECT * FROM departments WHERE id = ?", [$dept]);
    if (!$unit || has_role('viewer') || (!can_manage() && !in_array($dept, $myUnits, true))) {
        flash('error', 'เพิ่มความเสี่ยงได้เฉพาะงานที่ตนเองสังกัด');
        redirect('ic_risks', ['fy' => $fy]);
    }
    $text = trim((string) input('risk_text'));
    q("INSERT INTO ic_risks (fiscal_year, department_id, objectives_json, risk_text, likelihood, impact, status, owner_id, created_by) VALUES (?,?,?,?,1,1,'draft',?,?)", [
        $fy, $dept, json_encode(array_keys(ic_objective_labels())), $text !== '' ? $text : 'ความเสี่ยงใหม่ (รอระบุ)', user_id(), user_id(),
    ]);
    $id = (int) db()->lastInsertId();
    audit('ic.risk.create', 'ic_risk', $id, ['unit' => $unit['name']]);
    redirect('ic_risk', ['id' => $id]);
}

$filter = (string) input('f');
$where = 'r.fiscal_year = ?';
$params = [$fy];
if ($filter === 'mine' && $myUnits) {
    $where .= ' AND r.department_id IN (' . implode(',', $myUnits) . ')';
} elseif ($filter === 'reported') {
    $where .= ' AND r.is_reported = 1';
}
$risks = q_all("SELECT r.*, d.name AS unit_name, p.name AS division_name, p.id AS division_id,
        (SELECT COUNT(*) FROM ic_improvements i WHERE i.risk_id = r.id) AS n_impr,
        (SELECT COUNT(*) FROM ic_improvements i WHERE i.risk_id = r.id AND i.status = 'done') AS n_done,
        (SELECT COUNT(*) FROM ic_evidence e WHERE e.fiscal_year = r.fiscal_year AND ((e.target_type = 'risk' AND e.target_id = r.id) OR (e.target_type = 'improvement' AND e.target_id IN (SELECT id FROM ic_improvements WHERE risk_id = r.id)))) AS n_ev
    FROM ic_risks r JOIN departments d ON d.id = r.department_id LEFT JOIN departments p ON p.id = d.parent_id
    WHERE $where ORDER BY p.sort_order, p.name, d.sort_order, d.name, r.is_reported DESC, r.id", $params);
$grouped = [];
foreach ($risks as $r) {
    $grouped[$r['division_name'] ?? 'อื่น ๆ'][] = $r;
}
$units = q_all("SELECT d.id, d.name, p.name AS division_name FROM departments d LEFT JOIN departments p ON p.id = d.parent_id WHERE d.kind = 'unit' ORDER BY p.sort_order, d.sort_order, d.name");
if (!can_manage()) {
    $units = array_values(array_filter($units, static fn ($u) => in_array((int) $u['id'], $myUnits, true)));
}

layout_start('ปค.5 ทะเบียนความเสี่ยง', 'ic');
page_head('ปค.5 ทะเบียนความเสี่ยง ปีงบประมาณ ' . $fy, 'ควบคุมภายใน', ic_year_switch($fy, 'ic_risks'), 'ภายในวิทยาลัยบันทึกได้หลายความเสี่ยงต่องาน แล้วเลือก 1 เรื่องต่อฝ่ายเพื่อรายงานในระบบ สอศ.');
ic_tabs('ic_risks', $fy);
?>
<nav class="seg">
  <a href="<?= url('ic_risks', ['fy' => $fy]) ?>" class="<?= $filter === '' ? 'on' : '' ?>">ทั้งหมด</a>
  <?php if ($myUnits): ?><a href="<?= url('ic_risks', ['fy' => $fy, 'f' => 'mine']) ?>" class="<?= $filter === 'mine' ? 'on' : '' ?>">งานของฉัน</a><?php endif; ?>
  <a href="<?= url('ic_risks', ['fy' => $fy, 'f' => 'reported']) ?>" class="<?= $filter === 'reported' ? 'on' : '' ?>">เลือกรายงาน สอศ.</a>
</nav>

<div class="cols cols-main">
  <div>
    <?php if (!$risks): ?><div class="empty"><h2>ยังไม่มีความเสี่ยง</h2><p>เริ่มจากเพิ่มความเสี่ยงของงานที่รับผิดชอบ หรือยกยอดจากปีก่อนที่หน้าภาพรวม</p></div><?php endif; ?>
    <?php foreach ($grouped as $div => $list): ?>
      <section class="block">
        <h2 class="h3"><?= h($div) ?></h2>
        <div class="ledger">
          <?php foreach ($list as $r): $lv = ic_level((int) $r['likelihood'], (int) $r['impact']); ?>
            <a class="ledger-row risk-row" href="<?= url('ic_risk', ['id' => $r['id']]) ?>">
              <span class="risk-score risk-<?= $lv['level'] ?>" title="โอกาส <?= (int) $r['likelihood'] ?> × ผลกระทบ <?= (int) $r['impact'] ?>"><?= $lv['score'] ?></span>
              <span class="ledger-title"><b><?= h(mb_strimwidth($r['risk_text'], 0, 140, '…')) ?></b>
                <small><?= h($r['unit_name']) ?> · มาตรการ <?= (int) $r['n_done'] ?>/<?= (int) $r['n_impr'] ?> เสร็จ · หลักฐาน <?= (int) $r['n_ev'] ?></small></span>
              <span><?= $r['is_reported'] ? '<span class="chip chip-kind">รายงาน สอศ.</span>' : '' ?></span>
              <span><?= ic_status_chip($r['status']) ?></span>
            </a>
          <?php endforeach; ?>
        </div>
      </section>
    <?php endforeach; ?>
  </div>
  <aside>
    <?php if ($units && !has_role('viewer')): ?>
    <form method="post" class="card card-pad">
      <?= csrf_field() ?><input type="hidden" name="action" value="add">
      <h3 class="h3"><?= icon('plus', 16) ?> เพิ่มความเสี่ยง</h3>
      <label class="field"><span>งาน</span><select class="input" name="department_id" required>
        <?php $g = null; foreach ($units as $u): if ($g !== $u['division_name']): if ($g !== null): ?></optgroup><?php endif; $g = $u['division_name']; ?><optgroup label="<?= h($g ?? 'อื่น ๆ') ?>"><?php endif; ?>
          <option value="<?= (int) $u['id'] ?>"><?= h($u['name']) ?></option>
        <?php endforeach; ?></optgroup></select></label>
      <label class="field"><span>ความเสี่ยง (แก้ไขรายละเอียดได้ในหน้าถัดไป)</span><textarea class="input" name="risk_text" rows="3"></textarea></label>
      <button class="btn btn-primary btn-block">เพิ่ม</button>
    </form>
    <?php elseif (!can_manage()): ?>
      <section class="card card-pad"><p class="hint">บัญชีของคุณยังไม่ได้ผูกกับงาน — แจ้งผู้ดูแลระบบให้ระบุ “ฝ่าย/งาน” ในข้อมูลผู้ใช้ เพื่อบันทึกความเสี่ยงของงานตนเอง</p></section>
    <?php endif; ?>
    <section class="card card-pad">
      <h3 class="h3">เกณฑ์ระดับความเสี่ยง</h3>
      <p class="hint">คะแนน = โอกาส × ผลกระทบ (1–4)</p>
      <ul class="plain small legend-risk">
        <li><span class="risk-score risk-1">1–2</span> ต่ำ</li><li><span class="risk-score risk-2">3–4</span> ปานกลาง</li>
        <li><span class="risk-score risk-3">6–8</span> สูง</li><li><span class="risk-score risk-4">9–16</span> สูงมาก</li>
      </ul>
    </section>
  </aside>
</div>
<?php
layout_end();
