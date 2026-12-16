<?php
declare(strict_types=1);

$me = require_login();
$id = input_int('id');
$a = q_one('SELECT a.*, u.full_name, u.position, u.phone, d.name AS dept FROM assignments a JOIN users u ON u.id = a.user_id LEFT JOIN departments d ON d.id = u.department_id WHERE a.id = ?', [$id]);
if (!$a || !can_see_assignment($a)) {
    flash('error', 'ไม่พบชิ้นงานนี้');
    redirect('home');
}
if (!can_view_all()) {
    redirect('respond', ['id' => $id]);
}
$req = q_one('SELECT * FROM requests WHERE id = ?', [$a['request_id']]);

if (is_post()) {
    if (!can_manage()) {
        redirect('submission', ['id' => $id]);
    }
    $action = (string) input('action');
    $note = trim((string) input('note'));
    if ($action === 'accept' && in_array($a['status'], ['submitted', 'returned'], true)) {
        q("UPDATE assignments SET status = 'accepted', reviewed_by = ?, reviewed_at = NOW(), review_note = ? WHERE id = ?", [$me['id'], $note ?: null, $id]);
        assignment_event($id, 'accepted', $note ?: null);
        audit('assignment.accept', 'assignment', $id);
        flash('ok', 'ตรวจรับข้อมูลของ ' . $a['full_name'] . ' แล้ว');
    } elseif ($action === 'return' && in_array($a['status'], ['submitted', 'accepted'], true)) {
        if ($note === '') {
            flash('error', 'กรุณาระบุสิ่งที่ต้องแก้ไข เพื่อให้ผู้ให้ข้อมูลรู้ว่าต้องทำอะไร');
            redirect('submission', ['id' => $id]);
        }
        q("UPDATE assignments SET status = 'returned', reviewed_by = ?, reviewed_at = NOW(), review_note = ? WHERE id = ?", [$me['id'], $note, $id]);
        assignment_event($id, $a['status'] === 'accepted' ? 'reopened' : 'returned', $note);
        audit('assignment.return', 'assignment', $id);
        flash('ok', 'ส่งกลับให้แก้ไขแล้ว — ผู้ให้ข้อมูลจะเห็นข้อความในหน้างานของตน');
    } elseif ($action === 'comment' && $note !== '') {
        assignment_event($id, 'comment', mb_substr($note, 0, 2000));
    }
    redirect('submission', ['id' => $id]);
}

$fields = request_fields((int) $req['id']);
$answers = load_answers($id);
$atts = load_attachments($id);
$events = q_all('SELECT e.*, u.full_name FROM assignment_events e LEFT JOIN users u ON u.id = e.user_id WHERE e.assignment_id = ? ORDER BY e.id', [$id]);

// neighbours for quick review navigation
$sib = q_all('SELECT a.id, u.full_name, a.status FROM assignments a JOIN users u ON u.id = a.user_id WHERE a.request_id = ? ORDER BY u.full_name, a.scope_label', [$req['id']]);
$pos = array_search($id, array_map('intval', array_column($sib, 'id')), true);
$prevA = $pos !== false && $pos > 0 ? $sib[$pos - 1] : null;
$nextA = $pos !== false && $pos < count($sib) - 1 ? $sib[$pos + 1] : null;

layout_start('ตรวจข้อมูล · ' . $a['full_name'], 'requests');
page_head($a['full_name'] . ($a['scope_label'] ? ' — ' . $a['scope_label'] : ''), '<a href="' . url('request', ['id' => $req['id']]) . '">' . h($req['code']) . ' ' . h($req['title']) . '</a>', status_chip($a['status']));
?>
<div class="respond">
  <div class="respond-main">
    <div class="review-meta">
      <span><?= h($a['position'] ?: '') ?><?= $a['dept'] ? ' · ' . h($a['dept']) : '' ?></span>
      <span>ส่งเมื่อ <?= thai_date($a['submitted_at'], true) ?></span>
      <span>แก้ไขล่าสุด <?= thai_date($a['last_saved_at'], true) ?></span>
    </div>
    <?= proxy_source_html($a) ?>
    <div class="qform qform-ro">
      <?php $n = 0; foreach ($fields as $f): $fid = (int) $f['id'];
          if ($f['type'] === 'section'): ?>
            <div class="q-section"><h2><?= h($f['label']) ?></h2></div>
          <?php continue; endif; $n++; ?>
        <div class="q">
          <div class="q-head"><span class="q-no"><?= $n ?></span><div><span class="q-label"><?= h($f['label']) ?></span> <code class="key"><?= h($f['field_key']) ?></code></div></div>
          <div class="q-body">
            <?= $f['type'] === 'file' ? '' : answer_html($f, $answers[$fid] ?? null) ?>
            <?php if (!empty($atts[$fid])): ?><div class="evidence"><div class="evidence-head"><?= icon('clip', 16) ?> หลักฐาน</div><?= attachments_html($atts[$fid]) ?></div>
            <?php elseif ($f['evidence'] === 'required' || $f['type'] === 'file'): ?><p class="q-msg">ไม่มีไฟล์หลักฐาน</p><?php endif; ?>
          </div>
        </div>
      <?php endforeach; ?>
      <?php if (!empty($atts[0])): ?><div class="q"><div class="q-head"><span class="q-no"><?= icon('clip', 16) ?></span><span class="q-label">เอกสารประกอบอื่น ๆ</span></div><div class="q-body"><?= attachments_html($atts[0]) ?></div></div><?php endif; ?>
    </div>
  </div>
  <aside class="respond-side">
    <?php if (can_manage()): ?>
    <form method="post" class="card card-pad review-box">
      <?= csrf_field() ?>
      <h3 class="h3">ผลการตรวจ</h3>
      <textarea class="input" name="note" rows="3" placeholder="ข้อความถึงผู้ให้ข้อมูล (จำเป็นเมื่อส่งกลับ)"></textarea>
      <div class="btn-row">
        <?php if (in_array($a['status'], ['submitted', 'returned'], true)): ?><button class="btn btn-ok" name="action" value="accept"><?= icon('check', 16) ?> ตรวจรับ</button><?php endif; ?>
        <?php if (in_array($a['status'], ['submitted', 'accepted'], true)): ?><button class="btn btn-warn" name="action" value="return"><?= icon('back', 16) ?> <?= $a['status'] === 'accepted' ? 'เปิดให้แก้ไข' : 'ส่งกลับแก้ไข' ?></button><?php endif; ?>
        <button class="btn btn-ghost" name="action" value="comment"><?= icon('chat', 16) ?> ส่งข้อความ</button>
      </div>
      <?php if (in_array($a['status'], ['pending', 'draft'], true)): ?><p class="hint">ผู้ให้ข้อมูลยังไม่ได้กดส่ง ตรวจรับได้หลังส่งแล้ว — <a href="<?= url('respond', ['id' => $id]) ?>">กรอกแทน</a></p><?php endif; ?>
    </form>
    <?php endif; ?>
    <nav class="pager">
      <?php if ($prevA): ?><a href="<?= url('submission', ['id' => $prevA['id']]) ?>">← <?= h($prevA['full_name']) ?></a><?php else: ?><span></span><?php endif; ?>
      <?php if ($nextA): ?><a href="<?= url('submission', ['id' => $nextA['id']]) ?>"><?= h($nextA['full_name']) ?> →</a><?php endif; ?>
    </nav>
    <section class="card card-pad">
      <h3 class="h3">ไทม์ไลน์</h3>
      <ul class="timeline timeline-compact">
        <?php foreach ($events as $e): ?>
          <li class="tl-<?= h($e['kind']) ?>"><time><?= thai_date($e['created_at'], true) ?></time>
            <div><b><?= h($e['full_name'] ?? 'ระบบ') ?></b> <?= h(['assigned' => 'มอบหมายงาน', 'saved' => 'บันทึก', 'submitted' => 'ส่งข้อมูล', 'returned' => 'ส่งกลับให้แก้ไข', 'accepted' => 'ตรวจรับแล้ว', 'reopened' => 'เปิดให้แก้ไขอีกครั้ง', 'comment' => '', 'prefilled' => 'ดึงคำตอบรอบก่อน'][$e['kind']] ?? '') ?>
            <?php if ($e['message']): ?><q><?= nl2br(h($e['message'])) ?></q><?php endif; ?></div></li>
        <?php endforeach; ?>
      </ul>
    </section>
  </aside>
</div>
<?php
layout_end();
