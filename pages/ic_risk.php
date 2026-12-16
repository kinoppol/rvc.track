<?php
declare(strict_types=1);

require_login();
$id = input_int('id');
$risk = ic_load_risk($id);
if (!$risk) {
    http_response_code(404);
    layout_start('ไม่พบความเสี่ยง', 'ic');
    echo '<div class="empty"><h2>ไม่พบรายการนี้</h2><p><a href="' . url('ic_risks') . '">กลับทะเบียนความเสี่ยง</a></p></div>';
    layout_end();
    return;
}
$fy = (int) $risk['fiscal_year'];
$canEdit = ic_can_edit_risk($risk);
$canWork = !has_role('viewer') && (can_manage() || in_array((int) $risk['department_id'], ic_user_unit_ids(), true));
$canApprove = ic_can_approve($risk);
$back = static fn () => redirect('ic_risk', ['id' => $id]);

if (is_post()) {
    $action = (string) input('action');

    if ($action === 'save' && $canEdit) {
        $ropt = (string) input('risk_option_id');
        $riskText = trim((string) input('risk_other'));
        $riskOptId = null;
        if ($ropt !== '' && $ropt !== 'other') {
            $o = q_one("SELECT * FROM ic_options WHERE id = ? AND department_id = ? AND kind = 'risk'", [(int) $ropt, $risk['department_id']]);
            if ($o) {
                $riskOptId = (int) $o['id'];
                $riskText = $o['text'];
            }
        }
        if ($riskText === '') {
            flash('error', 'กรุณาเลือกหรือระบุความเสี่ยง');
            $back();
        }
        if ($ropt === 'other' && input('save_risk_option')) {
            q("INSERT INTO ic_options (department_id, kind, text, sort_order) VALUES (?, 'risk', ?, 99)", [$risk['department_id'], mb_substr($riskText, 0, 500)]);
            $riskOptId = (int) db()->lastInsertId();
        }
        $copt = (string) input('control_option_id');
        $ctrlText = trim((string) input('control_other'));
        $ctrlOptId = null;
        if ($copt !== '' && $copt !== 'other') {
            $o = q_one("SELECT * FROM ic_options WHERE id = ? AND department_id = ? AND kind = 'control'", [(int) $copt, $risk['department_id']]);
            if ($o) {
                $ctrlOptId = (int) $o['id'];
                $ctrlText = $o['text'];
            }
        }
        if ($copt === 'other' && $ctrlText !== '' && input('save_control_option') && $riskOptId) {
            q("INSERT INTO ic_options (department_id, kind, parent_id, text, sort_order) VALUES (?, 'control', ?, ?, 99)", [$risk['department_id'], $riskOptId, mb_substr($ctrlText, 0, 500)]);
            $ctrlOptId = (int) db()->lastInsertId();
        }
        $obj = array_values(array_intersect((array) input('objectives', []), array_keys(ic_objective_labels())));
        $assess = in_array(input('control_assessment'), ['adequate', 'inadequate'], true) ? (string) input('control_assessment') : null;
        $reported = input('is_reported') ? 1 : 0;
        q('UPDATE ic_risks SET objectives_json = ?, risk_option_id = ?, risk_text = ?, likelihood = ?, impact = ?, control_option_id = ?, existing_control = ?,
            control_assessment = ?, residual_risk = ?, is_reported = ?, note = ?, status = IF(status = \'seed\', \'draft\', status) WHERE id = ?', [
            json_encode($obj), $riskOptId, $riskText, max(1, min(4, input_int('likelihood', 1))), max(1, min(4, input_int('impact', 1))),
            $ctrlOptId, $ctrlText !== '' ? $ctrlText : null, $assess, trim((string) input('residual_risk')) ?: null, $reported,
            trim((string) input('note')) ?: null, $id,
        ]);
        if ($reported) {
            $others = q_all('SELECT r.id FROM ic_risks r JOIN departments d ON d.id = r.department_id
                WHERE r.fiscal_year = ? AND r.is_reported = 1 AND r.id <> ? AND d.parent_id <=> ?', [$fy, $id, $risk['division_id']]);
            if ($others) {
                q('UPDATE ic_risks SET is_reported = 0 WHERE id IN (' . implode(',', array_map('intval', array_column($others, 'id'))) . ')');
                flash('info', 'ระบบ สอศ. รับ 1 เรื่องต่อฝ่าย — ยกเลิกการเลือกรายงานของเรื่องอื่นในฝ่ายเดียวกันแล้ว ' . count($others) . ' เรื่อง');
            }
        }
        audit('ic.risk.save', 'ic_risk', $id);
        flash('ok', 'บันทึกแล้ว');
        $back();
    }

    if ($action === 'confirm' && $canEdit) {
        $r = ic_load_risk($id);
        $errs = [];
        if (!json_arr($r['objectives_json'])) {
            $errs[] = 'เลือกวัตถุประสงค์อย่างน้อย 1 ข้อ';
        }
        if (!$r['existing_control']) {
            $errs[] = 'ระบุการควบคุมที่มีอยู่';
        }
        if (!$r['control_assessment']) {
            $errs[] = 'ประเมินผลการควบคุม (เพียงพอ / ไม่เพียงพอ)';
        }
        if ($r['control_assessment'] === 'inadequate') {
            if (!(int) q_val('SELECT COUNT(*) FROM ic_improvements WHERE risk_id = ?', [$id])) {
                $errs[] = 'การควบคุมไม่เพียงพอ ต้องมีมาตรการปรับปรุงอย่างน้อย 1 ข้อ';
            }
            if (!$r['residual_risk']) {
                $errs[] = 'ระบุความเสี่ยงที่มีอยู่';
            }
            if ((int) q_val('SELECT COUNT(*) FROM ic_improvements WHERE risk_id = ? AND (owner_name IS NULL OR due_date IS NULL)', [$id])) {
                $errs[] = 'ทุกมาตรการควรระบุผู้รับผิดชอบและกำหนดเสร็จ';
            }
        }
        if ($errs) {
            flash('error', 'ยังยืนยันไม่ได้: ' . implode(' · ', $errs));
        } else {
            q("UPDATE ic_risks SET status = 'confirmed' WHERE id = ?", [$id]);
            audit('ic.risk.confirm', 'ic_risk', $id);
            flash('ok', 'ยืนยันข้อมูลแล้ว — รออนุมัติจากรองผู้อำนวยการฝ่าย/ผู้รับผิดชอบงานควบคุมภายใน');
        }
        $back();
    }
    if ($action === 'approve' && $canApprove && $risk['status'] === 'confirmed') {
        q("UPDATE ic_risks SET status = 'approved', approved_by = ?, approved_at = NOW() WHERE id = ?", [user_id(), $id]);
        audit('ic.risk.approve', 'ic_risk', $id);
        flash('ok', 'อนุมัติและล็อกข้อมูลแล้ว');
        $back();
    }
    if ($action === 'unlock' && can_manage() && in_array($risk['status'], ['approved', 'confirmed'], true)) {
        q("UPDATE ic_risks SET status = 'draft', approved_by = NULL, approved_at = NULL WHERE id = ?", [$id]);
        audit('ic.risk.unlock', 'ic_risk', $id, ['reason' => (string) input('reason')]);
        flash('ok', 'ปลดล็อกให้แก้ไขได้แล้ว');
        $back();
    }
    if ($action === 'delete' && $canEdit && (can_manage() || $risk['status'] !== 'confirmed')) {
        q('DELETE FROM ic_risks WHERE id = ?', [$id]);
        audit('ic.risk.delete', 'ic_risk', $id, ['text' => mb_substr($risk['risk_text'], 0, 100)]);
        flash('ok', 'ลบความเสี่ยงแล้ว');
        redirect('ic_risks', ['fy' => $fy]);
    }

    // ---- improvements & progress (ทำได้ตลอดปี แม้อนุมัติแล้ว)
    $iid = input_int('impr_id');
    $impr = $iid ? q_one('SELECT * FROM ic_improvements WHERE id = ? AND risk_id = ?', [$iid, $id]) : null;
    if ($action === 'impr_add' && $canEdit) {
        $a = trim((string) input('action_text'));
        if ($a !== '') {
            q('INSERT INTO ic_improvements (risk_id, action, owner_name, due_date, sort_order) VALUES (?,?,?,?,?)', [
                $id, $a, trim((string) input('owner_name')) ?: null,
                preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) input('due_date')) ? input('due_date') : null,
                (int) q_val('SELECT COALESCE(MAX(sort_order),0)+1 FROM ic_improvements WHERE risk_id = ?', [$id]),
            ]);
            audit('ic.impr.add', 'ic_risk', $id);
        }
        $back();
    }
    if ($action === 'impr_update' && $impr && $canWork) {
        $status = array_key_exists((string) input('status'), ic_impr_labels()) ? (string) input('status') : $impr['status'];
        if ($canEdit) {
            q('UPDATE ic_improvements SET action = ?, owner_name = ?, due_date = ?, status = ? WHERE id = ?', [
                trim((string) input('action_text')) ?: $impr['action'], trim((string) input('owner_name')) ?: null,
                preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) input('due_date')) ? input('due_date') : null, $status, $iid,
            ]);
        } else {
            q('UPDATE ic_improvements SET status = ? WHERE id = ?', [$status, $iid]);
        }
        audit('ic.impr.update', 'ic_risk', $id, ['impr' => $iid, 'status' => $status]);
        flash('ok', 'บันทึกมาตรการแล้ว');
        $back();
    }
    if ($action === 'impr_delete' && $impr && $canEdit) {
        q('DELETE FROM ic_improvements WHERE id = ?', [$iid]);
        audit('ic.impr.delete', 'ic_risk', $id, ['impr' => $iid]);
        $back();
    }
    if ($action === 'progress_add' && $impr && $canWork) {
        $note = trim((string) input('note'));
        if ($note !== '') {
            q('INSERT INTO ic_progress (improvement_id, quarter, note, created_by) VALUES (?,?,?,?)', [$iid, max(1, min(4, input_int('quarter', fiscal_quarter()))), $note, user_id()]);
            if (input('status') && array_key_exists((string) input('status'), ic_impr_labels())) {
                q('UPDATE ic_improvements SET status = ? WHERE id = ?', [(string) input('status'), $iid]);
            }
            audit('ic.progress.add', 'ic_risk', $id, ['impr' => $iid]);
            flash('ok', 'บันทึกความคืบหน้าแล้ว');
        }
        $back();
    }
    if ($action === 'progress_delete' && $canWork) {
        $pid = input_int('progress_id');
        q('DELETE g FROM ic_progress g JOIN ic_improvements i ON i.id = g.improvement_id WHERE g.id = ? AND i.risk_id = ? AND (g.created_by = ? OR ?)', [$pid, $id, user_id(), can_manage() ? 1 : 0]);
        $back();
    }
    if ($action === 'ev_add' && $canWork) {
        $type = input('ev_type') === 'improvement' ? 'improvement' : 'risk';
        $target = $type === 'risk' ? $id : (int) q_val('SELECT id FROM ic_improvements WHERE id = ? AND risk_id = ?', [input_int('ev_target'), $id]);
        if ($target) {
            $err = ic_store_evidence($fy, $type, $target, (string) input('ev_title'), (string) input('ev_url'));
            flash($err ? 'error' : 'ok', $err ?? 'แนบหลักฐานแล้ว');
        }
        $back();
    }
    if ($action === 'ev_delete' && $canWork) {
        $e = q_one('SELECT * FROM ic_evidence WHERE id = ?', [input_int('ev_id')]);
        $ok = $e && (($e['target_type'] === 'risk' && (int) $e['target_id'] === $id)
            || ($e['target_type'] === 'improvement' && q_val('SELECT 1 FROM ic_improvements WHERE id = ? AND risk_id = ?', [$e['target_id'], $id])));
        if ($ok && (can_manage() || (int) $e['uploaded_by'] === user_id())) {
            ic_delete_evidence((int) $e['id']);
        }
        $back();
    }
    $back();
}

$riskOpts = q_all("SELECT * FROM ic_options WHERE department_id = ? AND kind = 'risk' AND is_active = 1 ORDER BY sort_order, id", [$risk['department_id']]);
$ctrlOpts = q_all("SELECT * FROM ic_options WHERE department_id = ? AND kind = 'control' AND is_active = 1 ORDER BY sort_order, id", [$risk['department_id']]);
$imprs = q_all('SELECT * FROM ic_improvements WHERE risk_id = ? ORDER BY sort_order, id', [$id]);
$progress = [];
foreach ($imprs ? q_all('SELECT g.*, u.full_name FROM ic_progress g LEFT JOIN users u ON u.id = g.created_by WHERE g.improvement_id IN (' . implode(',', array_map('intval', array_column($imprs, 'id'))) . ') ORDER BY g.quarter, g.id') : [] as $g) {
    $progress[(int) $g['improvement_id']][] = $g;
}
$evRisk = ic_evidence_map($fy, 'risk', [$id])[$id] ?? [];
$evImpr = $imprs ? ic_evidence_map($fy, 'improvement', array_column($imprs, 'id')) : [];
$history = q_all("SELECT a.*, u.full_name FROM audit_log a LEFT JOIN users u ON u.id = a.user_id WHERE a.entity = 'ic_risk' AND a.entity_id = ? ORDER BY a.id DESC LIMIT 20", [$id]);
$obj = json_arr($risk['objectives_json']);
$lv = ic_level((int) $risk['likelihood'], (int) $risk['impact']);
$curRiskOpt = $risk['risk_option_id'] ? (string) $risk['risk_option_id'] : ($risk['risk_text'] ? 'other' : '');
$curCtrlOpt = $risk['control_option_id'] ? (string) $risk['control_option_id'] : ($risk['existing_control'] ? 'other' : '');
$q = fiscal_quarter();

layout_start('ความเสี่ยง · ' . $risk['unit_name'], 'ic');
$actions = ic_status_chip($risk['status']) . ' ' . ic_level_chip((int) $risk['likelihood'], (int) $risk['impact']);
page_head(mb_strimwidth($risk['risk_text'], 0, 160, '…'), '<a href="' . url('ic_risks', ['fy' => $fy]) . '">ปค.5 ปีงบ ' . $fy . '</a> › ' . h(($risk['division_name'] ?? '') . ' › ' . $risk['unit_name']), $actions);
?>
<?php if ($risk['status'] === 'seed'): ?>
  <div class="callout callout-warn callout-left"><?= icon('alert', 16) ?><div>ข้อมูลนี้เป็น <b>ร่างที่นำเข้าจากการกรอกปี 2569</b> จัดทำจากข้อมูลทั่วไป ไม่ใช่ข้อมูลที่ฝ่ายงานยืนยัน — ผู้รับผิดชอบงานต้องตรวจ แก้ไข และกดยืนยันก่อนใช้เป็นข้อมูลจริง</div></div>
<?php endif; ?>
<?php if ($risk['status'] === 'approved'): ?>
  <div class="callout callout-info callout-left"><?= icon('check', 16) ?><div>อนุมัติแล้วโดย <?= h($risk['approver_name'] ?? '—') ?> เมื่อ <?= thai_date($risk['approved_at'], true) ?> — ข้อมูลการประเมินถูกล็อก แต่ยังบันทึกความคืบหน้าและหลักฐานรายไตรมาสได้</div></div>
<?php endif; ?>
<?php if ($risk['note']): ?><div class="callout callout-info callout-left"><div><?= nl2br(h($risk['note'])) ?></div></div><?php endif; ?>

<div class="cols cols-main">
  <div>
    <form method="post" class="card card-pad qform <?= $canEdit ? '' : 'qform-ro' ?>" data-ic-form>
      <?= csrf_field() ?><input type="hidden" name="action" value="save">
      <fieldset <?= $canEdit ? '' : 'disabled' ?>>
      <div class="q"><div class="q-head"><span class="q-label">วัตถุประสงค์</span></div>
        <div class="opts"><?php foreach (ic_objective_labels() as $k => $v): ?><label class="opt"><input type="checkbox" name="objectives[]" value="<?= $k ?>" <?= in_array($k, $obj, true) ? 'checked' : '' ?>> <?= h($v) ?></label><?php endforeach; ?></div></div>

      <div class="q"><div class="q-head"><span class="q-label">ความเสี่ยง</span></div>
        <select class="input" name="risk_option_id" data-ic-risk>
          <option value="">— เลือก —</option>
          <?php foreach ($riskOpts as $o): ?><option value="<?= (int) $o['id'] ?>" <?= $curRiskOpt === (string) $o['id'] ? 'selected' : '' ?>><?= h($o['text']) ?></option><?php endforeach; ?>
          <option value="other" <?= $curRiskOpt === 'other' ? 'selected' : '' ?>>อื่น ๆ (โปรดระบุ)</option>
        </select>
        <div data-show-when="risk_option_id=other"><textarea class="input" name="risk_other" rows="2" placeholder="ระบุความเสี่ยง"><?= $curRiskOpt === 'other' ? h($risk['risk_text']) : '' ?></textarea>
          <label class="check small"><input type="checkbox" name="save_risk_option" value="1"> เพิ่มเป็นตัวเลือกของงานนี้</label></div>
      </div>

      <div class="q q-grid2">
        <div><div class="q-head"><span class="q-label">โอกาสที่จะเกิด</span></div>
          <div class="opts opts-row"><?php foreach (ic_scale_labels() as $k => $v): ?><label class="opt"><input type="radio" name="likelihood" value="<?= $k ?>" <?= (int) $risk['likelihood'] === $k ? 'checked' : '' ?> data-ic-calc> <?= h($v) ?></label><?php endforeach; ?></div></div>
        <div><div class="q-head"><span class="q-label">ผลกระทบ</span></div>
          <div class="opts opts-row"><?php foreach (ic_scale_labels() as $k => $v): ?><label class="opt"><input type="radio" name="impact" value="<?= $k ?>" <?= (int) $risk['impact'] === $k ? 'checked' : '' ?> data-ic-calc> <?= h($v) ?></label><?php endforeach; ?></div></div>
      </div>
      <div class="q"><span class="q-label">ระดับความเสี่ยง (คำนวณอัตโนมัติ)</span> <output class="risk-score risk-<?= $lv['level'] ?>" data-ic-level><?= $lv['score'] ?> · <?= h($lv['label']) ?></output>
        <p class="q-help">ในระบบ สอศ. ให้เลือกระดับความเสี่ยงให้ตรงกับค่านี้</p></div>

      <div class="q"><div class="q-head"><span class="q-label">การควบคุมที่มีอยู่</span></div>
        <select class="input" name="control_option_id" data-ic-control>
          <option value="">— เลือก —</option>
          <?php foreach ($ctrlOpts as $o): ?><option value="<?= (int) $o['id'] ?>" data-parent="<?= (int) $o['parent_id'] ?>" <?= $curCtrlOpt === (string) $o['id'] ? 'selected' : '' ?>><?= h($o['text']) ?></option><?php endforeach; ?>
          <option value="other" <?= $curCtrlOpt === 'other' ? 'selected' : '' ?>>อื่น ๆ (โปรดระบุ)</option>
        </select>
        <div data-show-when="control_option_id=other"><textarea class="input" name="control_other" rows="2" placeholder="ระบุการควบคุมที่มีอยู่"><?= $curCtrlOpt === 'other' ? h($risk['existing_control']) : '' ?></textarea>
          <label class="check small"><input type="checkbox" name="save_control_option" value="1"> เพิ่มเป็นตัวเลือกของความเสี่ยงนี้</label></div>
      </div>

      <div class="q"><div class="q-head"><span class="q-label">การประเมินผลการควบคุม</span></div>
        <div class="opts"><?php foreach (ic_assessment_labels() as $k => $v): ?><label class="opt"><input type="radio" name="control_assessment" value="<?= $k ?>" <?= $risk['control_assessment'] === $k ? 'checked' : '' ?>> <?= h($v) ?></label><?php endforeach; ?></div></div>

      <div class="q"><div class="q-head"><span class="q-label">ความเสี่ยงที่มีอยู่</span></div>
        <textarea class="input" name="residual_risk" rows="3" placeholder="ถ้าการควบคุมเพียงพอ ใส่ - ได้"><?= h($risk['residual_risk']) ?></textarea></div>

      <label class="check"><input type="checkbox" name="is_reported" value="1" <?= $risk['is_reported'] ? 'checked' : '' ?>> เลือกเรื่องนี้รายงานในระบบ สอศ. (1 เรื่องต่อฝ่าย)</label>
      <label class="field"><span>หมายเหตุภายใน</span><textarea class="input" name="note" rows="2"><?= h($risk['note']) ?></textarea></label>
      </fieldset>
      <?php if ($canEdit): ?><div class="btn-row"><button class="btn btn-primary">บันทึก</button></div><?php endif; ?>
    </form>

    <section class="block">
      <div class="block-head"><h2 class="h2">การปรับปรุงการควบคุมภายใน</h2><span class="muted small">ติดตามรายไตรมาส · ตอนนี้ <?= h(quarter_label($q)) ?></span></div>
      <?php if (!$imprs): ?><p class="muted">ยังไม่มีมาตรการ</p><?php endif; ?>
      <ol class="imprs">
        <?php foreach ($imprs as $k => $i): $logs = $progress[(int) $i['id']] ?? []; $hasQ = (bool) array_filter($logs, static fn ($g) => (int) $g['quarter'] === $q); ?>
          <li class="impr impr-<?= h($i['status']) ?>">
            <div class="impr-head">
              <span class="impr-no">(<?= $k + 1 ?>)</span>
              <div class="impr-main"><b><?= h($i['action']) ?></b>
                <small>ผู้รับผิดชอบ: <?= h($i['owner_name'] ?: 'ยังไม่ระบุ') ?> · กำหนดเสร็จ <?= $i['due_date'] ? thai_date($i['due_date']) : 'ยังไม่ระบุ' ?></small></div>
              <span class="chip chip-impr-<?= h($i['status']) ?>"><?= h(ic_impr_labels()[$i['status']]) ?></span>
              <?php if ($fy === current_fiscal_year_be() && $i['status'] !== 'done' && !$hasQ): ?><span class="chip chip-alert">ยังไม่บันทึกไตรมาสนี้</span><?php endif; ?>
            </div>
            <?php if ($logs): ?>
              <ul class="timeline timeline-compact"><?php foreach ($logs as $g): ?>
                <li><time>ไตรมาส <?= (int) $g['quarter'] ?></time><div><?= nl2br(h($g['note'])) ?> <small class="muted">— <?= h($g['full_name'] ?? '') ?> <?= thai_date($g['created_at']) ?></small>
                  <?php if ($canWork && (can_manage() || (int) $g['created_by'] === user_id())): ?><form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="progress_delete"><input type="hidden" name="progress_id" value="<?= (int) $g['id'] ?>"><button class="link-btn" data-confirm="ลบบันทึกนี้?">ลบ</button></form><?php endif; ?></div></li>
              <?php endforeach; ?></ul>
            <?php endif; ?>
            <?= ic_evidence_list($evImpr[(int) $i['id']] ?? [], $canWork) ?>
            <?php if ($canWork): ?>
              <details class="drill"><summary>บันทึกความคืบหน้า / แนบหลักฐาน</summary>
                <form method="post" class="progress-form"><?= csrf_field() ?><input type="hidden" name="action" value="progress_add"><input type="hidden" name="impr_id" value="<?= (int) $i['id'] ?>">
                  <select class="input input-sm" name="quarter"><?php for ($x = 1; $x <= 4; $x++): ?><option value="<?= $x ?>" <?= $x === $q ? 'selected' : '' ?>><?= h(quarter_label($x)) ?></option><?php endfor; ?></select>
                  <textarea class="input" name="note" rows="2" placeholder="ทำอะไรไปแล้ว ผลเป็นอย่างไร" required></textarea>
                  <select class="input input-sm" name="status"><option value="">สถานะเดิม</option><?php foreach (ic_impr_labels() as $sk => $sv): ?><option value="<?= $sk ?>"><?= h($sv) ?></option><?php endforeach; ?></select>
                  <button class="btn btn-sm btn-primary">บันทึก</button></form>
                <?= ic_evidence_form('improvement', (int) $i['id']) ?>
                <form method="post" class="impr-edit"><?= csrf_field() ?><input type="hidden" name="action" value="impr_update"><input type="hidden" name="impr_id" value="<?= (int) $i['id'] ?>">
                  <?php if ($canEdit): ?>
                    <input class="input input-sm" name="action_text" value="<?= h($i['action']) ?>">
                    <input class="input input-sm" name="owner_name" value="<?= h($i['owner_name']) ?>" placeholder="ผู้รับผิดชอบ">
                    <input class="input input-sm" type="date" name="due_date" value="<?= h($i['due_date']) ?>">
                  <?php endif; ?>
                  <select class="input input-sm" name="status"><?php foreach (ic_impr_labels() as $sk => $sv): ?><option value="<?= $sk ?>" <?= $i['status'] === $sk ? 'selected' : '' ?>><?= h($sv) ?></option><?php endforeach; ?></select>
                  <button class="btn btn-sm">บันทึกมาตรการ</button>
                  <?php if ($canEdit): ?><button class="btn btn-sm btn-ghost" name="action" value="impr_delete" data-confirm="ลบมาตรการนี้และบันทึกความคืบหน้าทั้งหมด?"><?= icon('trash', 14) ?></button><?php endif; ?>
                </form>
              </details>
            <?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ol>
      <?php if ($canEdit): ?>
        <form method="post" class="card card-pad impr-add"><?= csrf_field() ?><input type="hidden" name="action" value="impr_add">
          <h3 class="h3"><?= icon('plus', 16) ?> เพิ่มมาตรการ</h3>
          <div class="fe-grid">
            <label class="field span-2"><span>มาตรการ</span><input class="input" name="action_text" required></label>
            <label class="field"><span>ผู้รับผิดชอบ</span><input class="input" name="owner_name"></label>
            <label class="field"><span>กำหนดเสร็จ</span><input class="input" type="date" name="due_date" value="<?= ($fy - 543) ?>-09-30"></label>
          </div>
          <button class="btn btn-sm btn-primary">เพิ่ม</button>
        </form>
      <?php endif; ?>
    </section>
  </div>

  <aside>
    <section class="card card-pad">
      <h3 class="h3">สถานะ</h3>
      <ol class="steps steps-ic">
        <?php foreach (['draft' => 'บันทึก/แก้ไข', 'confirmed' => 'หัวหน้างานยืนยัน', 'approved' => 'รองฯ ฝ่าย / ผู้รับผิดชอบอนุมัติ'] as $s => $label):
            $order = ['seed' => 0, 'draft' => 1, 'confirmed' => 2, 'approved' => 3]; ?>
          <li class="<?= $order[$risk['status']] >= $order[$s] ? 'done' : '' ?>"><?= h($label) ?></li>
        <?php endforeach; ?>
      </ol>
      <form method="post" class="btn-col"><?= csrf_field() ?>
        <?php if ($canEdit && in_array($risk['status'], ['seed', 'draft'], true)): ?><button class="btn btn-ok btn-block" name="action" value="confirm"><?= icon('check', 16) ?> ยืนยันข้อมูล</button><?php endif; ?>
        <?php if ($canApprove && $risk['status'] === 'confirmed'): ?><button class="btn btn-primary btn-block" name="action" value="approve" data-confirm="อนุมัติและล็อกข้อมูลความเสี่ยงนี้?">อนุมัติ</button><?php endif; ?>
        <?php if (can_manage() && in_array($risk['status'], ['approved', 'confirmed'], true)): ?><button class="btn btn-ghost btn-block" name="action" value="unlock" data-confirm="ปลดล็อกให้แก้ไข? สถานะจะกลับเป็น “กำลังทำ”">ปลดล็อกให้แก้ไข</button><?php endif; ?>
        <?php if ($canEdit && (can_manage() || $risk['status'] !== 'confirmed')): ?><button class="btn btn-ghost btn-block" name="action" value="delete" data-confirm="ลบความเสี่ยงนี้ทั้งหมด รวมมาตรการและความคืบหน้า?"><?= icon('trash', 16) ?> ลบ</button><?php endif; ?>
      </form>
    </section>
    <section class="card card-pad">
      <h3 class="h3"><?= icon('clip', 16) ?> หลักฐานของความเสี่ยงนี้</h3>
      <?= ic_evidence_list($evRisk, $canWork) ?: '<p class="muted small">ยังไม่มีหลักฐาน</p>' ?>
      <?php if ($canWork): ?><?= ic_evidence_form('risk', $id, 'evform-stack') ?><?php endif; ?>
    </section>
    <?php if ($history): ?>
    <section class="card card-pad">
      <h3 class="h3">ประวัติการแก้ไข</h3>
      <ul class="plain small"><?php foreach ($history as $hst): ?><li><?= thai_date($hst['created_at'], true) ?> · <?= h($hst['full_name'] ?? 'ระบบ') ?> · <?= h(str_replace('ic.', '', $hst['action'])) ?></li><?php endforeach; ?></ul>
    </section>
    <?php endif; ?>
  </aside>
</div>
<?php
layout_end();
