<?php
declare(strict_types=1);

require_role('admin', 'coordinator', 'viewer');
$id = input_int('id');
$req = load_request_or_404($id);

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
        </div>
      </div>
      <?= progress_strip($counts, $total) ?>
      <ul class="legend">
        <?php foreach (assignment_status_labels() as $k => $v): ?><li><i class="s-<?= $k ?>"></i><?= h($v) ?> <b><?= (int) ($counts[$k] ?? 0) ?></b></li><?php endforeach; ?>
      </ul>
      <?php if (!$rows): ?>
        <div class="empty empty-sm"><p>ยังไม่ได้มอบหมายผู้ให้ข้อมูล<?= can_manage() ? ' — <a href="' . url('assign', ['id' => $id]) . '">มอบหมายรายบุคคล</a>' : '' ?></p></div>
      <?php else: ?>
      <div class="tbl-wrap">
        <table class="grid">
          <thead><tr><th>ผู้ให้ข้อมูล</th><th>ขอบเขต</th><th>สถานะ</th><th class="n">ตอบแล้ว</th><th class="n">หลักฐาน</th><th>ล่าสุด</th><th></th></tr></thead>
          <tbody>
          <?php foreach ($rows as $r): ?>
            <tr>
              <td><b><?= h($r['full_name']) ?></b><small class="block-sm"><?= h($r['position'] ?: $r['dept'] ?: '') ?></small></td>
              <td><?= h($r['scope_label'] ?: '—') ?></td>
              <td><?= status_chip($r['status']) ?><?= in_array($r['status'], ['pending', 'draft', 'returned'], true) && ($r['due_date'] ?: $req['due_date']) ? '<br>' . due_label($r['due_date'] ?: $req['due_date']) : '' ?></td>
              <td class="n"><?= (int) $r['answered'] ?>/<?= $fieldCount ?></td>
              <td class="n"><?= (int) $r['files'] ?: '<span class="muted">0</span>' ?></td>
              <td><small><?= $r['submitted_at'] ? 'ส่ง ' . thai_date($r['submitted_at'], true) : ($r['last_saved_at'] ? 'บันทึก ' . thai_date($r['last_saved_at'], true) : '—') ?></small></td>
              <td class="actions"><a class="btn btn-sm <?= $r['status'] === 'submitted' ? 'btn-primary' : 'btn-ghost' ?>" href="<?= url('submission', ['id' => $r['id']]) ?>"><?= $r['status'] === 'submitted' ? 'ตรวจ' : 'ดู' ?></a></td>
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
