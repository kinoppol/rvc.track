<?php
declare(strict_types=1);

require_role('admin', 'coordinator');
$id = input_int('id');
$req = load_request_or_404($id);

if (is_post()) {
    $action = (string) input('action');
    if ($action === 'add') {
        $userIds = array_map('intval', (array) ($_POST['users'] ?? []));
        $scopeMode = (string) input('scope_mode');
        $scope = mb_substr((string) input('scope_label'), 0, 191);
        $note = (string) input('note') ?: null;
        $due = (string) input('due_date') ?: null;
        $added = 0;
        $skipped = 0;
        foreach ($userIds as $uid) {
            $u = q_one('SELECT u.id, d.name AS dept FROM users u LEFT JOIN departments d ON d.id = u.department_id WHERE u.id = ? AND u.is_active = 1', [$uid]);
            if (!$u) {
                continue;
            }
            $sc = $scopeMode === 'dept' ? (string) ($u['dept'] ?? '') : $scope;
            if (q_val('SELECT 1 FROM assignments WHERE request_id = ? AND user_id = ? AND scope_label = ?', [$id, $uid, $sc])) {
                $skipped++;
                continue;
            }
            q('INSERT INTO assignments (request_id, user_id, scope_label, note, due_date, assigned_by) VALUES (?,?,?,?,?,?)', [$id, $uid, $sc, $note, $due, user_id()]);
            assignment_event((int) db()->lastInsertId(), 'assigned', $note);
            $added++;
        }
        audit('assignment.create', 'request', $id, ['count' => $added]);
        flash($added ? 'ok' : 'warn', "มอบหมายแล้ว {$added} คน" . ($skipped ? " (ข้าม {$skipped} คนที่มีงานขอบเขตเดียวกันอยู่แล้ว)" : '') . ($req['status'] === 'draft' && $added ? ' — คำขอยังเป็นร่าง ผู้รับมอบหมายจะเห็นงานเมื่อเปิดรับข้อมูล' : ''));
        redirect('assign', ['id' => $id]);
    }
    $aid = input_int('assignment_id');
    $a = q_one('SELECT * FROM assignments WHERE id = ? AND request_id = ?', [$aid, $id]);
    if ($a && $action === 'update') {
        $sc = mb_substr((string) input('scope_label'), 0, 191);
        if (q_val('SELECT 1 FROM assignments WHERE request_id = ? AND user_id = ? AND scope_label = ? AND id <> ?', [$id, $a['user_id'], $sc, $aid])) {
            flash('error', 'บุคคลนี้มีงานขอบเขตเดียวกันอยู่แล้ว');
        } else {
            q('UPDATE assignments SET scope_label = ?, due_date = ?, note = ? WHERE id = ?', [$sc, (string) input('due_date') ?: null, (string) input('note') ?: null, $aid]);
            flash('ok', 'บันทึกแล้ว');
        }
    }
    if ($a && $action === 'remove') {
        $hasData = (int) q_val('SELECT COUNT(*) FROM answers WHERE assignment_id = ? AND value_text IS NOT NULL', [$aid]) + (int) q_val('SELECT COUNT(*) FROM attachments WHERE assignment_id = ?', [$aid]);
        if ($hasData && input('force') !== '1') {
            flash('error', 'บุคคลนี้กรอกข้อมูลไปแล้ว — ติ๊กยืนยันก่อนยกเลิกการมอบหมาย (ข้อมูลและไฟล์จะถูกลบ)');
        } else {
            foreach (q_all('SELECT stored_name FROM attachments WHERE assignment_id = ?', [$aid]) as $at) {
                @unlink(UPLOAD_DIR . '/' . $at['stored_name']);
            }
            q('DELETE FROM assignments WHERE id = ?', [$aid]);
            audit('assignment.delete', 'request', $id, ['assignment' => $aid, 'user' => $a['user_id']]);
            flash('ok', 'ยกเลิกการมอบหมายแล้ว');
        }
    }
    redirect('assign', ['id' => $id]);
}

$existing = q_all('SELECT a.*, u.full_name, d.name AS dept FROM assignments a JOIN users u ON u.id = a.user_id LEFT JOIN departments d ON d.id = u.department_id WHERE a.request_id = ? ORDER BY u.full_name, a.scope_label', [$id]);
$assignedIds = array_map('intval', array_column($existing, 'user_id'));
$users = q_all("SELECT u.id, u.full_name, u.position, u.role, " . (users_have_rms_columns() ? 'u.oa_position, u.oa_duties' : 'NULL AS oa_position, NULL AS oa_duties') . ", d.name AS dept, p.name AS division
    FROM users u LEFT JOIN departments d ON d.id = u.department_id LEFT JOIN departments p ON p.id = d.parent_id
    WHERE u.is_active = 1 ORDER BY COALESCE(p.sort_order, d.sort_order, 9999), COALESCE(p.name, d.name), d.name, u.full_name");
$groups = [];
$roleCounts = array_fill_keys(array_keys(STAFF_ROLE_GROUPS), 0);
foreach ($users as &$u) {
    $u['cats'] = staff_role_groups($u);
    foreach ($u['cats'] as $c) {
        $roleCounts[$c]++;
    }
}
unset($u);
foreach ($users as $u) {
    $groups[$u['division'] ?: ($u['dept'] ?: 'ไม่ระบุสังกัด')][] = $u;
}

layout_start('มอบหมาย · ' . $req['title'], 'requests');
request_header($req, 'assign');
?>
<div class="cols cols-2 cols-assign">
  <form method="post" class="card card-pad">
    <?= csrf_field() ?><input type="hidden" name="action" value="add">
    <h2 class="h2">เลือกผู้ให้ข้อมูล</h2>
    <label class="search"><?= icon('search', 16) ?><input class="input" type="search" placeholder="ค้นหาชื่อ ตำแหน่ง หน้าที่ หรือสังกัด" data-filter-list="#userpick"></label>
    <div class="rolefilter" data-role-filter="#userpick" role="group" aria-label="กรองตามบทบาท">
      <button type="button" class="rf-chip is-on" data-role="">ทั้งหมด <b><?= count($users) ?></b></button>
      <?php foreach (STAFF_ROLE_GROUPS as $k => $lbl): ?>
        <button type="button" class="rf-chip" data-role="<?= $k ?>" <?= $roleCounts[$k] ? '' : 'disabled' ?><?= $k === 'officer' ? ' title="บุคลากรที่ไม่ใช่ครูและผู้บริหาร"' : '' ?>><?= h($lbl) ?> <b><?= $roleCounts[$k] ?></b></button>
      <?php endforeach; ?>
      <button type="button" class="link-btn small" data-role-checkall>เลือกทุกคนที่แสดง</button>
    </div>
    <?php if (!array_sum($roleCounts)): ?><p class="hint">ยังไม่มีข้อมูลตำแหน่ง/หน้าที่ — ซิงค์รายชื่อจาก RVC-ONE (เปิดสิทธิ์ “ตำแหน่งและหน้าที่รับผิดชอบ”) หรือกรอกตำแหน่งในหน้าผู้ใช้</p><?php endif; ?>
    <div class="userpick" id="userpick">
      <?php foreach ($groups as $g => $list): ?>
        <fieldset class="upgroup">
          <legend><label class="check"><input type="checkbox" data-check-group> <?= h($g) ?></label></legend>
          <?php foreach ($list as $u): ?>
            <?php $dl = user_duties_line($u); $pos = $u['oa_position'] ?: $u['position']; ?>
            <label class="upitem" data-text="<?= h($u['full_name'] . ' ' . $u['position'] . ' ' . $u['oa_position'] . ' ' . $dl . ' ' . $u['dept']) ?>" data-cats="<?= h(implode(' ', $u['cats'])) ?>">
              <input type="checkbox" name="users[]" value="<?= (int) $u['id'] ?>">
              <span><b><?= h($u['full_name']) ?></b><small><?= h(trim(($pos ?: '') . ($u['dept'] && $u['dept'] !== $g ? ' · ' . $u['dept'] : ''), ' ·')) ?></small><?php if ($dl !== ''): ?><small class="up-duty"><?= h($dl) ?></small><?php endif; ?></span>
              <?php if (in_array((int) $u['id'], $assignedIds, true)): ?><em>มอบหมายแล้ว</em><?php endif; ?>
            </label>
          <?php endforeach; ?>
        </fieldset>
      <?php endforeach; ?>
      <?php if (!$users): ?><p class="muted">ยังไม่มีผู้ใช้ — <a href="<?= url('users') ?>">เพิ่มผู้ใช้</a></p><?php endif; ?>
    </div>
    <fieldset class="field">
      <legend>ขอบเขตที่รับผิดชอบ</legend>
      <div class="opts">
        <label class="opt"><input type="radio" name="scope_mode" value="dept" checked><span>ตามสังกัดของแต่ละคน</span></label>
        <label class="opt"><input type="radio" name="scope_mode" value="text"><span>ระบุเอง</span></label>
      </div>
      <input class="input" name="scope_label" placeholder="เช่น อาคาร 3 ห้องปฏิบัติการคอมพิวเตอร์ / ปวช.1 ทุกห้อง">
      <small class="hint">ใช้แบ่งว่าใครนับส่วนไหน เพื่อไม่ให้ตัวเลขซ้ำซ้อน มอบหมายคนเดียวหลายขอบเขตได้</small>
    </fieldset>
    <div class="form-grid">
      <label class="field"><span>กำหนดส่ง (ถ้าต่างจากคำขอ)</span><input class="input" type="date" name="due_date" value=""></label>
    </div>
    <label class="field"><span>หมายเหตุถึงผู้ได้รับมอบหมาย</span><textarea class="input" name="note" rows="2" placeholder="เช่น ใช้ข้อมูลจากทะเบียนครุภัณฑ์ของแผนก ณ วันที่ 10 มิ.ย."></textarea></label>
    <button class="btn btn-primary" type="submit">มอบหมายผู้ที่เลือก</button>
  </form>

  <section>
    <h2 class="h2">มอบหมายแล้ว <span class="count"><?= count($existing) ?></span></h2>
    <?php if (!$existing): ?><div class="empty empty-sm"><p>ยังไม่มี</p></div><?php endif; ?>
    <ul class="assigned">
      <?php foreach ($existing as $a): ?>
        <li>
          <details>
            <summary><b><?= h($a['full_name']) ?></b> <span class="muted"><?= h($a['scope_label'] ?: '(ไม่ระบุขอบเขต)') ?></span> <?= status_chip($a['status']) ?></summary>
            <form method="post" class="form-grid">
              <?= csrf_field() ?><input type="hidden" name="assignment_id" value="<?= (int) $a['id'] ?>">
              <label class="field span-2"><span>ขอบเขต</span><input class="input" name="scope_label" value="<?= h($a['scope_label']) ?>"></label>
              <label class="field"><span>กำหนดส่ง</span><input class="input" type="date" name="due_date" value="<?= h($a['due_date']) ?>"></label>
              <label class="field span-2"><span>หมายเหตุ</span><textarea class="input" name="note" rows="2"><?= h($a['note']) ?></textarea></label>
              <div class="span-2 btn-row">
                <button class="btn btn-sm" name="action" value="update">บันทึก</button>
                <label class="check small"><input type="checkbox" name="force" value="1"> ยืนยันแม้กรอกแล้ว</label>
                <button class="btn btn-sm btn-ghost" name="action" value="remove" data-confirm="ยกเลิกการมอบหมายนี้?"><?= icon('trash', 16) ?> ยกเลิกการมอบหมาย</button>
              </div>
            </form>
          </details>
        </li>
      <?php endforeach; ?>
    </ul>
    <?php if ($existing): ?><a class="btn btn-block" href="<?= url('rollup', ['id' => $id]) ?>">ขั้นต่อไป: กำหนดข้อสรุปตามแบบ สอศ. →</a><?php endif; ?>
  </section>
</div>
<?php
layout_end();
