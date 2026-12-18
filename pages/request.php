<?php
declare(strict_types=1);

require_role('admin', 'coordinator', 'viewer');
$id = input_int('id');
$req = load_request_or_404($id);

if (is_post() && can_manage() && in_array((string) input('share'), ['mode', 'reset'], true)) {
    if (input('share') === 'reset') {
        q('UPDATE requests SET share_token = ? WHERE id = ?', [new_share_token(), $id]);
        audit('request.link_reset', 'request', $id);
        flash('ok', 'สร้างลิงก์ใหม่แล้ว ลิงก์เดิมใช้ไม่ได้อีก');
    } else {
        $mode = input('link_mode') === 'open' ? 'open' : 'assigned';
        q('UPDATE requests SET link_mode = ? WHERE id = ?', [$mode, $id]);
        audit('request.link_mode', 'request', $id, ['mode' => $mode]);
        flash('ok', $mode === 'open' ? 'ลิงก์นี้เปิดให้บุคลากรทุกคนที่เข้าสู่ระบบตอบได้แล้ว' : 'ลิงก์นี้ใช้ได้เฉพาะผู้ได้รับมอบหมาย');
    }
    redirect('request', ['id' => $id]);
}
// publish / unpublish the roll-up totals on the public landing page
if (is_post() && can_manage() && input('action') === 'publish' && requests_have_public_column()) {
    $on = input('is_public') === '1';
    $note = trim((string) input('public_note'));
    q('UPDATE requests SET is_public = ?, public_note = ?, published_at = ' . ($on ? 'COALESCE(published_at, NOW())' : 'NULL') . ' WHERE id = ?', [$on ? 1 : 0, $note !== '' ? mb_substr($note, 0, 2000) : null, $id]);
    audit($on ? 'request.publish' : 'request.unpublish', 'request', $id);
    flash('ok', $on ? 'เผยแพร่ผลสรุปบนหน้าสาธารณะแล้ว' : 'ยกเลิกการเผยแพร่แล้ว');
    redirect('request', ['id' => $id]);
}
// the request's coordinator keys in data themselves, naming whose data it is (creates the assignment if needed)
if (is_post() && can_manage() && input('action') === 'fill_for') {
    if ($req['status'] !== 'open') {
        flash('error', 'เปิดรับข้อมูลก่อน จึงจะกรอกข้อมูลได้');
        redirect('request', ['id' => $id]);
    }
    $uid = input_int('provider_id');
    $u = q_one('SELECT u.id, u.full_name, d.name AS dept FROM users u LEFT JOIN departments d ON d.id = u.department_id WHERE u.id = ? AND u.is_active = 1', [$uid]);
    if (!$u) {
        flash('error', 'เลือกผู้ให้ข้อมูลก่อน');
        redirect('request', ['id' => $id]);
    }
    $scope = trim(mb_substr((string) input('scope_label'), 0, 191));
    if ($scope === '' && input('scope_mode') === 'dept') {
        $scope = (string) ($u['dept'] ?? '');
    }
    $a = q_one('SELECT id, status FROM assignments WHERE request_id = ? AND user_id = ? AND scope_label = ?', [$id, $uid, $scope]);
    if (!$a) {
        q('INSERT INTO assignments (request_id, user_id, scope_label, assigned_by) VALUES (?,?,?,?)', [$id, $uid, $scope, user_id()]);
        $aid = (int) db()->lastInsertId();
        $self = $uid === user_id();
        assignment_event($aid, 'assigned', $self ? 'ผู้จัดทำคำขอกรอกข้อมูลเอง' : 'ผู้จัดทำคำขอกรอกข้อมูลแทน ' . $u['full_name']);
        audit('assignment.create', 'request', $id, ['count' => 1, 'via' => 'fill_for', 'user' => $uid]);
        redirect('respond', ['id' => $aid]);
    }
    if (!in_array($a['status'], ['pending', 'draft', 'returned'], true)) {
        flash('warn', $u['full_name'] . ' ส่งข้อมูลขอบเขตนี้แล้ว — เปิดดูหรือส่งกลับให้แก้ไขได้จากหน้าตรวจ');
        redirect('submission', ['id' => $a['id']]);
    }
    redirect('respond', ['id' => $a['id']]);
}
if (is_post() && can_manage()) {
    $to = (string) input('set_status');
    if (in_array($to, ['open', 'closed', 'draft'], true)) {
        if ($to === 'open' && !(int) q_val('SELECT COUNT(*) FROM request_fields WHERE request_id = ? AND type <> \'section\'', [$id])) {
            flash('error', 'ยังไม่มีคำถามในแบบฟอร์ม — ออกแบบฟอร์มก่อนเปิดรับข้อมูล');
            redirect('builder', ['id' => $id]);
        }
        q('UPDATE requests SET status = ? WHERE id = ?', [$to, $id]);
        audit('request.status', 'request', $id, ['to' => $to]);
        flash('ok', 'เปลี่ยนสถานะเป็น “' . request_status_labels()[$to] . '” แล้ว');
    }
    redirect('request', ['id' => $id]);
}

$rows = q_all("SELECT a.*, u.full_name, u.position, d.name AS dept,
        (SELECT COUNT(*) FROM attachments t WHERE t.assignment_id = a.id) AS files,
        (SELECT COUNT(*) FROM answers an WHERE an.assignment_id = a.id AND an.value_text IS NOT NULL AND an.value_text <> '') AS answered
    FROM assignments a JOIN users u ON u.id = a.user_id LEFT JOIN departments d ON d.id = u.department_id
    WHERE a.request_id = ? ORDER BY FIELD(a.status,'submitted','returned','draft','pending','accepted'), u.full_name", [$id]);
$fieldCount = (int) q_val("SELECT COUNT(*) FROM request_fields WHERE request_id = ? AND type <> 'section'", [$id]);
$counts = [];
foreach ($rows as $r) {
    $counts[$r['status']] = ($counts[$r['status']] ?? 0) + 1;
}
$total = count($rows);
$pendingPeople = array_filter($rows, static fn ($r) => in_array($r['status'], ['pending', 'draft', 'returned'], true));
$providerGroups = [];
if (can_manage()) {
    $assignedIds = array_map('intval', array_column($rows, 'user_id'));
    foreach (q_all("SELECT u.id, u.full_name, u.position, d.name AS dept, p.name AS division
        FROM users u LEFT JOIN departments d ON d.id = u.department_id LEFT JOIN departments p ON p.id = d.parent_id
        WHERE u.is_active = 1 AND u.id <> ? ORDER BY COALESCE(p.sort_order, d.sort_order, 9999), COALESCE(p.name, d.name), d.name, u.full_name", [user_id()]) as $u) {
        $u['assigned'] = in_array((int) $u['id'], $assignedIds, true);
        $providerGroups[$u['division'] ?: ($u['dept'] ?: 'ไม่ระบุสังกัด')][] = $u;
    }
}

layout_start($req['title'], 'requests');
request_header($req, 'request');
?>
<div class="cols cols-main">
  <div>
    <section class="block">
      <div class="block-head">
        <h2 class="h2">ผู้ให้ข้อมูล <span class="count"><?= $total ?></span></h2>
        <div class="btn-row">
          <?php if (can_manage()): ?><a class="btn btn-sm" href="<?= url('assign', ['id' => $id]) ?>"><?= icon('plus', 16) ?> มอบหมายเพิ่ม</a><?php endif; ?>
          <a class="btn btn-sm btn-ghost" href="<?= url('export', ['id' => $id]) ?>"><?= icon('download', 16) ?> ส่งออกข้อมูลรายละเอียด (CSV)</a>
          <?php if (array_filter(request_fields($id), static fn ($f) => $f['type'] === 'table')): ?><a class="btn btn-sm btn-ghost" href="<?= url('export_items', ['id' => $id]) ?>"><?= icon('download', 16) ?> ส่งออกสำหรับไฟล์ Excel ของ สอศ.</a><?php endif; ?>
          <a class="btn btn-sm btn-ghost" href="<?= url('printform', ['id' => $id]) ?>" target="_blank" rel="noopener"><?= icon('print', 16) ?> พิมพ์แบบฟอร์มเปล่า</a>
          <?php if ($pendingPeople): ?><a class="btn btn-sm btn-ghost" href="<?= url('printform', ['id' => $id, 'all' => 'pending']) ?>" target="_blank" rel="noopener" title="พิมพ์แบบฟอร์มพร้อมชื่อ คนละแผ่น สำหรับผู้ที่ยังไม่ส่ง"><?= icon('print', 16) ?> พิมพ์ให้ผู้ที่ยังไม่ส่ง (<?= count($pendingPeople) ?>)</a><?php endif; ?>
        </div>
      </div>
      <?php if (can_manage()): ?>
      <details class="fillfor" id="fillfor" <?= !$rows && $req['status'] === 'open' ? 'open' : '' ?>>
        <summary><?= icon('pen', 16) ?> <b>กรอกข้อมูลเอง</b> <span class="muted">แทนผู้ให้ข้อมูล — จากการสัมภาษณ์ ร่วมสำรวจ แบบฟอร์มกระดาษ หรือข้อมูลที่ได้รับมา</span></summary>
        <?php if ($req['status'] !== 'open'): ?>
          <p class="hint warn-text">ต้อง “เปิดรับข้อมูล” ก่อน จึงจะกรอกข้อมูลได้</p>
        <?php else: ?>
        <form method="post" class="fillfor-form">
          <?= csrf_field() ?><input type="hidden" name="action" value="fill_for">
          <label class="field"><span>ใครเป็นผู้ให้ข้อมูล <i class="req">*</i></span>
            <select class="input" name="provider_id" required data-combo="พิมพ์ชื่อ ตำแหน่ง หรือสังกัด…">
              <option value="">— เลือกบุคลากร —</option>
              <option value="<?= (int) user_id() ?>">ตัวฉันเอง (<?= h(current_user()['full_name'] ?? '') ?>)</option>
              <?php foreach ($providerGroups as $g => $list): ?>
                <optgroup label="<?= h($g) ?>">
                  <?php foreach ($list as $u): ?><option value="<?= (int) $u['id'] ?>"><?= h($u['full_name']) ?><?= $u['position'] ? ' · ' . h($u['position']) : '' ?><?= $u['assigned'] ? ' (มอบหมายแล้ว)' : '' ?></option><?php endforeach; ?>
                </optgroup>
              <?php endforeach; ?>
            </select>
          </label>
          <label class="field"><span>ขอบเขต <small class="muted">(ถ้ามี เช่น อาคาร 3 / ปวช.1)</small></span>
            <input class="input" name="scope_label" maxlength="191" placeholder="เว้นว่าง = ตามสังกัดของผู้ให้ข้อมูล">
            <input type="hidden" name="scope_mode" value="dept">
          </label>
          <button class="btn btn-primary" type="submit"><?= icon('pen', 16) ?> เริ่มกรอก</button>
        </form>
        <p class="hint">ถ้าผู้นี้ยังไม่ได้รับมอบหมาย ระบบจะมอบหมายให้อัตโนมัติ แล้วเปิดแบบฟอร์มในชื่อของเขา — หน้ากรอกจะให้ระบุที่มาของข้อมูล (ได้จากใคร วิธีใด เมื่อไร) และบันทึกว่าคุณเป็นผู้กรอกแทน</p>
        <?php endif; ?>
      </details>
      <?php endif; ?>
      <?= progress_strip($counts, $total) ?>
      <ul class="legend">
        <?php foreach (assignment_status_labels() as $k => $v): ?><li><i class="s-<?= $k ?>"></i><?= h($v) ?> <b><?= (int) ($counts[$k] ?? 0) ?></b></li><?php endforeach; ?>
      </ul>
      <?php if (!$rows): ?>
        <div class="empty empty-sm"><p>ยังไม่ได้มอบหมายผู้ให้ข้อมูล<?= can_manage() ? ' — <a href="' . url('assign', ['id' => $id]) . '">มอบหมายรายบุคคล</a> หรือ <a href="#fillfor">กรอกข้อมูลเอง</a>' : '' ?></p></div>
      <?php else: ?>
      <div class="tbl-wrap">
        <table class="grid">
          <thead><tr><th>ผู้ให้ข้อมูล</th><th>ขอบเขต</th><th>สถานะ</th><th class="n">ตอบแล้ว</th><th class="n">หลักฐาน</th><th>ล่าสุด</th><th></th></tr></thead>
          <tbody>
          <?php foreach ($rows as $r): ?>
            <tr>
              <td><b><?= h($r['full_name']) ?></b><small class="block-sm"><?= h($r['position'] ?: $r['dept'] ?: '') ?></small></td>
              <td><?= h($r['scope_label'] ?: '—') ?><?php if (is_proxy_entry($r)): ?><br><span class="chip chip-proxy" title="<?= h(proxy_source_line($r)) ?>">กรอกแทน<?= $r['source_method'] ? ' · ' . h(source_methods()[$r['source_method']] ?? '') : '' ?></span><?php endif; ?></td>
              <td><?= status_chip($r['status']) ?><?= in_array($r['status'], ['pending', 'draft', 'returned'], true) && ($r['due_date'] ?: $req['due_date']) ? '<br>' . due_label($r['due_date'] ?: $req['due_date']) : '' ?></td>
              <td class="n"><?= (int) $r['answered'] ?>/<?= $fieldCount ?></td>
              <td class="n"><?= (int) $r['files'] ?: '<span class="muted">0</span>' ?></td>
              <td><small><?= $r['submitted_at'] ? 'ส่ง ' . thai_date($r['submitted_at'], true) : ($r['last_saved_at'] ? 'บันทึก ' . thai_date($r['last_saved_at'], true) : '—') ?></small></td>
              <td class="actions"><?php if (can_manage() && $req['status'] === 'open' && in_array($r['status'], ['pending', 'draft', 'returned'], true)): ?><a class="btn btn-sm btn-ghost" href="<?= url('respond', ['id' => $r['id']]) ?>" title="<?= (int) $r['user_id'] === user_id() ? 'กรอกข้อมูลของคุณ' : 'กรอกข้อมูลแทนผู้นี้ (จากการสัมภาษณ์ ร่วมสำรวจ หรือแบบฟอร์มกระดาษ)' ?>"><?= icon('pen', 15) ?> <?= (int) $r['user_id'] === user_id() ? 'กรอก' : 'กรอกแทน' ?></a> <?php endif; ?><a class="btn btn-sm <?= $r['status'] === 'submitted' ? 'btn-primary' : 'btn-ghost' ?>" href="<?= url('submission', ['id' => $r['id']]) ?>"><?= $r['status'] === 'submitted' ? 'ตรวจ' : 'ดู' ?></a></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php endif; ?>
    </section>

    <?php if ($pendingPeople && $req['status'] === 'open'): ?>
    <section class="block">
      <h2 class="h2">ข้อความติดตามงาน</h2>
      <p class="hint">คัดลอกไปส่งในกลุ่ม LINE หรือบันทึกข้อความ — ระบุชื่อเฉพาะคนที่ยังไม่ส่ง ไม่ต้องถามทั้งกลุ่ม</p>
      <?php
      $due = $req['due_date'] ? thai_date($req['due_date']) : 'โดยเร็ว';
      $msg = "เรียน คณะครูและบุคลากร\nงานติดตามและประเมินผลฯ ขอความอนุเคราะห์กรอกข้อมูล “{$req['title']}” ในระบบ " . app_name() . " ภายใน {$due}\n";
      if ($req['purpose']) {
          $msg .= 'ข้อมูลนี้ใช้เพื่อ: ' . preg_replace('/\s+/u', ' ', $req['purpose']) . "\n";
      }
      $msg .= "\nรายชื่อที่ยังไม่ได้ส่ง:\n";
      foreach (array_values($pendingPeople) as $i => $p) {
          $msg .= ($i + 1) . '. ' . $p['full_name'] . ($p['scope_label'] ? ' (' . $p['scope_label'] . ')' : '') . ($p['status'] === 'returned' ? ' — มีจุดต้องแก้ไข' : '') . "\n";
      }
      $msg .= "\nเข้าระบบแล้วดูที่เมนู “งานของฉัน” ขอบคุณครับ/ค่ะ";
      ?>
      <div class="copybox"><textarea class="input mono" rows="8" readonly id="remind"><?= h($msg) ?></textarea><button class="btn btn-sm" type="button" data-copy="#remind"><?= icon('copy', 16) ?> คัดลอก</button></div>
    </section>
    <?php endif; ?>
  </div>

  <aside>
    <?php if (can_manage() && ($shareToken = request_share_token($req))): $link = share_url($shareToken); ?>
    <section class="card card-pad sharecard">
      <h3 class="h3"><?= icon('send') ?> ลิงก์ตอบแบบฟอร์ม</h3>
      <p class="hint">ส่งลิงก์นี้ทาง LINE หรืออีเมลได้เหมือน Google Form ผู้รับต้องเข้าสู่ระบบก่อน ถ้าเข้าอยู่แล้วจะเข้าหน้ากรอกของตัวเองทันที และเห็นชัดว่ากำลังตอบในนามใคร</p>
      <div class="sharelink">
        <input class="input input-sm mono" id="sharelink" value="<?= h($link) ?>" readonly onclick="this.select()">
        <button class="btn btn-sm btn-primary" type="button" data-copy="#sharelink"><?= icon('copy', 15) ?> คัดลอก</button>
      </div>
      <?php if ($req['status'] === 'draft'): ?><p class="hint warn-text">คำขอยังเป็น “ร่าง” — ผู้เปิดลิงก์จะเห็นว่ายังไม่เปิดรับ จนกว่าจะกดเปิดรับข้อมูล</p><?php endif; ?>
      <form method="post" class="share-mode">
        <?= csrf_field() ?><input type="hidden" name="share" value="mode">
        <label class="opt"><input type="radio" name="link_mode" value="assigned" <?= $req['link_mode'] === 'assigned' ? 'checked' : '' ?> onchange="this.form.submit()"><span>เฉพาะผู้ได้รับมอบหมาย</span></label>
        <label class="opt"><input type="radio" name="link_mode" value="open" <?= $req['link_mode'] === 'open' ? 'checked' : '' ?> onchange="this.form.submit()"><span>บุคลากรทุกคนที่มีบัญชี</span></label>
        <noscript><button class="btn btn-sm">บันทึก</button></noscript>
      </form>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="share" value="reset">
        <button class="link-btn small" data-confirm="สร้างลิงก์ใหม่? ลิงก์เดิมที่ส่งไปแล้วจะใช้ไม่ได้">ยกเลิกลิงก์เดิมและสร้างใหม่</button></form>
    </section>
    <?php endif; ?>
    <?php if (can_manage() && requests_have_public_column()):
        $isPub = (int) ($req['is_public'] ?? 0) === 1;
        $nItems = (int) q_val('SELECT COUNT(*) FROM rollup_items WHERE request_id = ?', [$id]); ?>
    <section class="card card-pad pubcard<?= $isPub ? ' is-on' : '' ?>">
      <h3 class="h3"><?= icon('chart') ?> เผยแพร่ผลสู่สาธารณะ</h3>
      <p class="hint">แสดง<b>เฉพาะยอดรวม</b>จากหน้า “สรุปตามแบบ สอศ.” บนหน้าแรกที่บุคคลทั่วไปดูได้โดยไม่ต้องเข้าสู่ระบบ — ไม่แสดงชื่อผู้ให้ข้อมูล ตัวเลขรายคน หมายเหตุ หรือไฟล์หลักฐาน</p>
      <?php if (!$nItems): ?><p class="hint warn-text">ยังไม่มีข้อสรุป — <a href="<?= url('rollup', ['id' => $id]) ?>">เพิ่มข้อสรุป</a> ก่อน หน้าสาธารณะจึงจะมีตัวเลขให้ดู</p><?php endif; ?>
      <?php if ($req['status'] === 'draft'): ?><p class="hint warn-text">คำขอยังเป็น “ร่าง” — จะปรากฏบนหน้าสาธารณะเมื่อเปิดรับข้อมูลแล้ว</p><?php endif; ?>
      <form method="post" class="pub-form">
        <?= csrf_field() ?><input type="hidden" name="action" value="publish">
        <label class="check"><input type="checkbox" name="is_public" value="1" <?= $isPub ? 'checked' : '' ?>> เผยแพร่ผลสรุปของคำขอนี้</label>
        <label class="field"><span>คำอธิบายสำหรับบุคคลทั่วไป <small class="muted">(ไม่บังคับ)</small></span>
          <textarea class="input" name="public_note" rows="2" maxlength="2000" placeholder="เช่น ข้อมูลนี้ใช้ประกอบการจัดสรรงบประมาณ…"><?= h($req['public_note'] ?? '') ?></textarea></label>
        <button class="btn btn-sm btn-primary" type="submit">บันทึก</button>
      </form>
      <?php if ($isPub): $pl = absolute_url('public', ['id' => $id]); ?>
        <div class="sharelink">
          <input class="input input-sm mono" id="publink" value="<?= h($pl) ?>" readonly onclick="this.select()">
          <a class="btn btn-sm" href="<?= h(url('public', ['id' => $id])) ?>" target="_blank" rel="noopener"><?= icon('eye', 15) ?> ดู</a>
        </div>
      <?php endif; ?>
    </section>
    <?php endif; ?>
    <section class="card card-pad">
      <h3 class="h3">รายละเอียดคำขอ</h3>
      <dl class="dl">
        <dt>ข้อมูล ณ วันที่</dt><dd><?= thai_date($req['data_as_of']) ?></dd>
        <dt>กำหนดส่งภายใน</dt><dd><?= due_label($req['due_date']) ?></dd>
        <dt>กำหนดส่ง สอศ.</dt><dd><?= due_label($req['ovec_due_date']) ?></dd>
        <dt>คำถามในแบบฟอร์ม</dt><dd><?= $fieldCount ?> ข้อ</dd>
        <dt>นับยอดจาก</dt><dd><?= $req['rollup_mode'] === 'accepted' ? 'ที่ตรวจรับแล้ว' : 'ที่ส่งแล้ว' ?></dd>
        <?php if ($req['ovec_url']): ?><dt>ระบบปลายทาง</dt><dd><a href="<?= h($req['ovec_url']) ?>" target="_blank" rel="noopener noreferrer">เปิดลิงก์ ↗</a></dd><?php endif; ?>
        <?php if ($req['cloned_from']): $src = q_one('SELECT id, code FROM requests WHERE id = ?', [$req['cloned_from']]); ?>
          <?php if ($src): ?><dt>สำเนาจาก</dt><dd><a href="<?= url('request', ['id' => $src['id']]) ?>"><?= h($src['code']) ?></a></dd><?php endif; ?>
        <?php endif; ?>
      </dl>
      <?php if ($req['purpose']): ?><p class="small"><b>ใช้เพื่อ</b> <?= nl2br(h($req['purpose'])) ?></p><?php endif; ?>
      <?php if ($srcFiles = request_files((int) $req['id'])): ?><div class="srcbox"><small class="muted">สำเนาต้นเรื่อง</small><?= request_files_html($srcFiles) ?></div><?php endif; ?>
      <?php if (can_manage()): ?>
        <div class="btn-row">
          <a class="btn btn-sm btn-ghost" href="<?= url('request_form', ['id' => $id]) ?>"><?= icon('pen', 16) ?> แก้ไข / ทำสำเนา</a>
        </div>
        <form method="post" class="btn-row">
          <?= csrf_field() ?>
          <?php if ($req['status'] === 'draft'): ?><button class="btn btn-sm btn-primary" name="set_status" value="open">เปิดรับข้อมูล</button><?php endif; ?>
          <?php if ($req['status'] === 'open'): ?><button class="btn btn-sm" name="set_status" value="closed" data-confirm="ปิดรับข้อมูล? ผู้ที่ยังไม่ส่งจะแก้ไขไม่ได้">ปิดรับข้อมูล</button><?php endif; ?>
          <?php if ($req['status'] === 'closed' || $req['status'] === 'sent'): ?><button class="btn btn-sm btn-ghost" name="set_status" value="open">เปิดรับอีกครั้ง</button><?php endif; ?>
        </form>
      <?php endif; ?>
    </section>
  </aside>
</div>
<?php
layout_end();
