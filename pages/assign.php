<?php
declare(strict_types=1);

require_role('admin', 'coordinator');
$id = input_int('id');
$req = load_request_or_404($id);

/** Has this assignment any entered answers or files? */
$assignmentHasData = static fn (int $aid): bool => (int) q_val('SELECT COUNT(*) FROM answers WHERE assignment_id = ? AND value_text IS NOT NULL', [$aid])
    + (int) q_val('SELECT COUNT(*) FROM attachments WHERE assignment_id = ?', [$aid]) > 0;
/** Delete an assignment with its uploaded files. */
$deleteAssignment = static function (array $a) use ($id): void {
    foreach (q_all('SELECT stored_name FROM attachments WHERE assignment_id = ?', [$a['id']]) as $at) {
        @unlink(UPLOAD_DIR . '/' . $at['stored_name']);
    }
    q('DELETE FROM assignments WHERE id = ?', [$a['id']]);
    audit('assignment.delete', 'request', $id, ['assignment' => (int) $a['id'], 'user' => (int) $a['user_id']]);
};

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

    // bulk actions on the ticked rows of the assigned list
    if ($action === 'bulk') {
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['ids'] ?? [])))));
        $op = (string) input('bulk_action');
        if (!$ids) {
            flash('warn', 'ยังไม่ได้ติ๊กเลือกผู้ได้รับมอบหมาย');
            redirect('assign', ['id' => $id]);
        }
        $rows = q_all('SELECT a.*, u.full_name, d.name AS dept FROM assignments a JOIN users u ON u.id = a.user_id LEFT JOIN departments d ON d.id = u.department_id
            WHERE a.request_id = ? AND a.id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', [$id, ...$ids]);
        $done = 0;
        $skipped = [];
        if ($op === 'scope') {
            $mode = (string) input('bulk_scope_mode');
            $text = trim(mb_substr((string) input('bulk_scope_label'), 0, 191));
            foreach ($rows as $a) {
                $sc = $mode === 'dept' ? (string) ($a['dept'] ?? '') : $text;
                if ($sc === $a['scope_label']) {
                    continue;
                }
                if (q_val('SELECT 1 FROM assignments WHERE request_id = ? AND user_id = ? AND scope_label = ? AND id <> ?', [$id, $a['user_id'], $sc, $a['id']])) {
                    $skipped[] = $a['full_name'];
                    continue;
                }
                q('UPDATE assignments SET scope_label = ? WHERE id = ?', [$sc, $a['id']]);
                $done++;
            }
            audit('assignment.bulk_scope', 'request', $id, ['count' => $done]);
            flash($done ? 'ok' : 'warn', "เปลี่ยนขอบเขตแล้ว {$done} รายการ" . ($skipped ? ' — ข้าม ' . count($skipped) . ' คนที่มีงานขอบเขตนั้นอยู่แล้ว: ' . implode(', ', array_slice($skipped, 0, 5)) : ''));
        } elseif ($op === 'due') {
            $due = input('bulk_due_clear') === '1' ? null : ((string) input('bulk_due_date') ?: null);
            if ($due !== null && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $due)) {
                flash('error', 'วันที่กำหนดส่งไม่ถูกต้อง');
                redirect('assign', ['id' => $id]);
            }
            foreach ($rows as $a) {
                q('UPDATE assignments SET due_date = ? WHERE id = ?', [$due, $a['id']]);
                $done++;
            }
            audit('assignment.bulk_due', 'request', $id, ['count' => $done, 'due' => $due]);
            flash('ok', ($due ? 'ตั้งกำหนดส่ง ' . thai_date($due) : 'ใช้กำหนดส่งตามคำขอ') . " แล้ว {$done} รายการ");
        } elseif ($op === 'remove') {
            $force = input('bulk_force') === '1';
            foreach ($rows as $a) {
                if (!$force && $assignmentHasData((int) $a['id'])) {
                    $skipped[] = $a['full_name'];
                    continue;
                }
                $deleteAssignment($a);
                $done++;
            }
            flash($done ? 'ok' : 'warn', "ยกเลิกการมอบหมายแล้ว {$done} รายการ" . ($skipped ? ' — ข้าม ' . count($skipped) . ' คนที่กรอกข้อมูลแล้ว (ติ๊ก “รวมคนที่กรอกข้อมูลแล้ว” ถ้าต้องการลบด้วย): ' . implode(', ', array_slice($skipped, 0, 5)) : ''));
        } else {
            flash('warn', 'เลือกคำสั่งที่จะทำกับรายการที่ติ๊กไว้');
        }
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
        if ($assignmentHasData($aid) && input('force') !== '1') {
            flash('error', 'บุคคลนี้กรอกข้อมูลไปแล้ว — ติ๊กยืนยันก่อนยกเลิกการมอบหมาย (ข้อมูลและไฟล์จะถูกลบ)');
        } else {
            $deleteAssignment($a);
            flash('ok', 'ยกเลิกการมอบหมายแล้ว');
        }
    }
    redirect('assign', ['id' => $id]);
}

$rmsCols = users_have_rms_columns() ? 'u.oa_position, u.oa_duties' : 'NULL AS oa_position, NULL AS oa_duties';
$existing = q_all("SELECT a.*, u.full_name, u.position, $rmsCols, d.name AS dept,
        (SELECT COUNT(*) FROM answers an WHERE an.assignment_id = a.id AND an.value_text IS NOT NULL AND an.value_text <> '') AS answered
    FROM assignments a JOIN users u ON u.id = a.user_id LEFT JOIN departments d ON d.id = u.department_id
    WHERE a.request_id = ? ORDER BY u.full_name, a.scope_label", [$id]);
$assignedIds = array_map('intval', array_column($existing, 'user_id'));
$users = q_all("SELECT u.id, u.full_name, u.position, u.role, $rmsCols, d.name AS dept, p.name AS division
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
$statusCounts = array_count_values(array_column($existing, 'status'));
$fieldCount = (int) q_val("SELECT COUNT(*) FROM request_fields WHERE request_id = ? AND type <> 'section'", [$id]);
$showAdd = !$existing || input('add') === '1';

layout_start('มอบหมาย · ' . $req['title'], 'requests');
request_header($req, 'assign');
?>
<section class="block">
  <div class="block-head">
    <h2 class="h2">มอบหมายแล้ว <span class="count"><?= count($existing) ?></span></h2>
    <div class="btn-row">
      <a class="btn btn-sm btn-primary" href="<?= url('assign', ['id' => $id, 'add' => 1]) ?>#add" data-toggle-panel="#add" aria-controls="add" aria-expanded="<?= $showAdd ? 'true' : 'false' ?>"><?= icon('plus', 16) ?> มอบหมายเพิ่ม</a>
      <?php if ($existing): ?><a class="btn btn-sm btn-ghost" href="<?= url('rollup', ['id' => $id]) ?>">ขั้นต่อไป: กำหนดข้อสรุปตามแบบ สอศ. →</a><?php endif; ?>
    </div>
  </div>

  <div class="assign-add" id="add" <?= $showAdd ? '' : 'hidden' ?>>
  <form method="post" class="card card-pad">
    <?= csrf_field() ?><input type="hidden" name="action" value="add">
    <div class="assign-add-head">
      <h3 class="h3">เลือกผู้ให้ข้อมูล</h3>
      <?php if ($existing): ?><button type="button" class="icon-btn" data-toggle-panel="#add" title="ปิด" aria-label="ปิดแบบฟอร์มมอบหมาย">✕</button><?php endif; ?>
    </div>
    <div class="cols cols-2 cols-assign">
      <div>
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
      </div>
      <div>
        <fieldset class="field">
          <legend>ขอบเขตที่รับผิดชอบ</legend>
          <div class="opts">
            <label class="opt"><input type="radio" name="scope_mode" value="dept" checked><span>ตามสังกัดของแต่ละคน</span></label>
            <label class="opt"><input type="radio" name="scope_mode" value="text"><span>ระบุเอง</span></label>
          </div>
          <input class="input" name="scope_label" placeholder="เช่น อาคาร 3 ห้องปฏิบัติการคอมพิวเตอร์ / ปวช.1 ทุกห้อง">
          <small class="hint">ใช้แบ่งว่าใครนับส่วนไหน เพื่อไม่ให้ตัวเลขซ้ำซ้อน มอบหมายคนเดียวหลายขอบเขตได้</small>
        </fieldset>
        <label class="field"><span>กำหนดส่ง (ถ้าต่างจากคำขอ)</span><input class="input" type="date" name="due_date" value=""></label>
        <label class="field"><span>หมายเหตุถึงผู้ได้รับมอบหมาย</span><textarea class="input" name="note" rows="3" placeholder="เช่น ใช้ข้อมูลจากทะเบียนครุภัณฑ์ของแผนก ณ วันที่ 10 มิ.ย."></textarea></label>
        <button class="btn btn-primary" type="submit">มอบหมายผู้ที่เลือก</button>
      </div>
    </div>
  </form>
  </div>

  <?php if (!$existing): ?>
    <div class="empty empty-sm"><p>ยังไม่ได้มอบหมายผู้ให้ข้อมูล — เลือกรายชื่อด้านบนแล้วกด “มอบหมายผู้ที่เลือก”</p></div>
  <?php else: ?>
  <div class="cdt" data-cdt>
    <div class="dt-toolbar">
      <label class="search dt-search"><?= icon('search', 16) ?><input class="input" type="search" data-cdt-search placeholder="ค้นหาชื่อ ตำแหน่ง สังกัด หรือขอบเขต"></label>
      <select class="input" data-cdt-filter="status" aria-label="สถานะ">
        <option value="">ทุกสถานะ</option>
        <?php foreach (assignment_status_labels() as $k => $v): ?><option value="<?= $k ?>"><?= h($v) ?> (<?= (int) ($statusCounts[$k] ?? 0) ?>)</option><?php endforeach; ?>
      </select>
    </div>

    <form method="post" id="bulkform" class="bulkbar" data-bulkbar>
      <?= csrf_field() ?><input type="hidden" name="action" value="bulk">
      <span class="bulk-count">เลือก <b data-bulk-count>0</b> รายการ</span>
      <select class="input input-sm" name="bulk_action" data-bulk-action aria-label="คำสั่งแบบกลุ่ม">
        <option value="">— จัดการรายการที่เลือก —</option>
        <option value="scope">เปลี่ยนขอบเขต</option>
        <option value="due">เปลี่ยนกำหนดส่ง</option>
        <option value="remove">ยกเลิกการมอบหมาย</option>
      </select>
      <span class="bulk-opt" data-bulk-for="scope" hidden>
        <label class="check small"><input type="radio" name="bulk_scope_mode" value="text" checked> ระบุ</label>
        <input class="input input-sm" name="bulk_scope_label" maxlength="191" placeholder="ขอบเขตใหม่ (เว้นว่าง = ไม่ระบุ)">
        <label class="check small"><input type="radio" name="bulk_scope_mode" value="dept"> ตามสังกัดของแต่ละคน</label>
      </span>
      <span class="bulk-opt" data-bulk-for="due" hidden>
        <input class="input input-sm" type="date" name="bulk_due_date">
        <label class="check small"><input type="checkbox" name="bulk_due_clear" value="1"> ใช้กำหนดส่งตามคำขอ</label>
      </span>
      <span class="bulk-opt" data-bulk-for="remove" hidden>
        <label class="check small"><input type="checkbox" name="bulk_force" value="1"> รวมคนที่กรอกข้อมูลแล้ว (ข้อมูลและไฟล์จะถูกลบ)</label>
      </span>
      <button class="btn btn-sm btn-primary" type="submit" data-bulk-submit disabled>ดำเนินการ</button>
      <button class="link-btn small" type="button" data-bulk-clear>ล้างที่เลือก</button>
    </form>

    <div class="dt-info">
      <span data-cdt-info></span>
      <label class="dt-per">แสดง <select class="input input-sm" data-cdt-per><option value="25">25</option><option value="50">50</option><option value="100">100</option><option value="0">ทั้งหมด</option></select> แถว/หน้า</label>
    </div>
    <div class="tbl-wrap">
    <table class="grid dt">
      <thead><tr>
        <th class="cb"><input type="checkbox" data-cdt-checkpage title="เลือกทุกแถวในหน้านี้" aria-label="เลือกทุกแถวในหน้านี้"></th>
        <th data-sort="text"><button type="button" class="th-sort">ชื่อ-สกุล <i>↕</i></button></th>
        <th data-sort="text"><button type="button" class="th-sort">สังกัด <i>↕</i></button></th>
        <th data-sort="text"><button type="button" class="th-sort">ขอบเขต <i>↕</i></button></th>
        <th data-sort="num"><button type="button" class="th-sort">สถานะ <i>↕</i></button></th>
        <th data-sort="text"><button type="button" class="th-sort">กำหนดส่ง <i>↕</i></button></th>
        <th data-sort="text"><button type="button" class="th-sort">ล่าสุด <i>↕</i></button></th>
        <th></th>
      </tr></thead>
      <tbody>
      <?php $statusOrder = array_flip(array_keys(assignment_status_labels()));
      foreach ($existing as $a): $pos = $a['oa_position'] ?: $a['position']; $last = $a['submitted_at'] ?: $a['last_saved_at']; ?>
        <tr data-row data-status="<?= h($a['status']) ?>" data-search="<?= h(mb_strtolower($a['full_name'] . ' ' . $pos . ' ' . $a['dept'] . ' ' . $a['scope_label'] . ' ' . user_duties_line($a, 9))) ?>">
          <td class="cb"><input type="checkbox" name="ids[]" value="<?= (int) $a['id'] ?>" form="bulkform" aria-label="เลือก <?= h($a['full_name']) ?>"></td>
          <td data-sort="<?= h($a['full_name']) ?>"><b><?= h($a['full_name']) ?></b><?php if ($pos): ?><small class="block-sm"><?= h($pos) ?></small><?php endif; ?></td>
          <td data-sort="<?= h($a['dept'] ?? '') ?>"><?= h($a['dept'] ?: '—') ?></td>
          <td data-sort="<?= h($a['scope_label']) ?>"><?= $a['scope_label'] !== '' ? h($a['scope_label']) : '<span class="muted">ไม่ระบุ</span>' ?></td>
          <td data-sort="<?= (int) ($statusOrder[$a['status']] ?? 9) ?>"><?= status_chip($a['status']) ?><small class="block-sm muted"><?= (int) $a['answered'] ?>/<?= $fieldCount ?> ข้อ</small></td>
          <td data-sort="<?= h($a['due_date'] ?: ($req['due_date'] ?? '')) ?>"><?= $a['due_date'] ? thai_date($a['due_date']) : '<span class="muted">ตามคำขอ</span>' ?></td>
          <td data-sort="<?= h((string) $last) ?>"><small><?= $last ? ($a['submitted_at'] ? 'ส่ง ' : 'บันทึก ') . thai_date($last, true) : '—' ?></small></td>
          <td class="actions">
            <details class="row-edit">
              <summary class="btn btn-sm btn-ghost">แก้ไข</summary>
              <form method="post" class="row-edit-pop form-grid">
                <?= csrf_field() ?><input type="hidden" name="assignment_id" value="<?= (int) $a['id'] ?>">
                <label class="field span-2"><span>ขอบเขต</span><input class="input" name="scope_label" value="<?= h($a['scope_label']) ?>"></label>
                <label class="field span-2"><span>กำหนดส่ง</span><input class="input" type="date" name="due_date" value="<?= h($a['due_date']) ?>"></label>
                <label class="field span-2"><span>หมายเหตุ</span><textarea class="input" name="note" rows="2"><?= h($a['note']) ?></textarea></label>
                <div class="span-2 btn-row">
                  <button class="btn btn-sm btn-primary" name="action" value="update">บันทึก</button>
                  <label class="check small"><input type="checkbox" name="force" value="1"> ยืนยันแม้กรอกแล้ว</label>
                  <button class="btn btn-sm btn-ghost" name="action" value="remove" data-confirm="ยกเลิกการมอบหมาย <?= h($a['full_name']) ?>?"><?= icon('trash', 16) ?> ยกเลิก</button>
                </div>
              </form>
            </details>
            <a class="btn btn-sm btn-ghost" href="<?= url('submission', ['id' => $a['id']]) ?>">ดู</a>
          </td>
        </tr>
      <?php endforeach; ?>
      <tr data-cdt-empty hidden><td colspan="8" class="dt-empty">ไม่พบรายการตามเงื่อนไข</td></tr>
      </tbody>
    </table>
    </div>
    <nav class="dt-pager" data-cdt-pager aria-label="เลือกหน้า"></nav>
  </div>
  <?php endif; ?>
</section>
<?php
layout_end();
