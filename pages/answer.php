<?php
declare(strict_types=1);

/* Share link: index.php?r=answer&t=<token>. Login first, then open the user's own assignment. */
$token = (string) ($_GET['t'] ?? '');
$req = preg_match('/^[A-Za-z0-9_\-]{8,32}$/', $token) ? q_one('SELECT * FROM requests WHERE share_token = ?', [$token]) : null;

if (!$req) {
    http_response_code(404);
    layout_start('ไม่พบแบบฟอร์ม');
    echo '<div class="empty"><h2>ลิงก์นี้ใช้ไม่ได้</h2><p>ลิงก์อาจพิมพ์ไม่ครบ หรือถูกยกเลิกแล้ว โปรดขอลิงก์ใหม่จากงานติดตามและประเมินผลฯ</p></div>';
    layout_end();
    exit;
}

$me = require_login();
$mine = q_all('SELECT * FROM assignments WHERE request_id = ? AND user_id = ? ORDER BY id', [$req['id'], $me['id']]);

if (is_post() && (string) input('action') === 'start' && !$mine && $req['link_mode'] === 'open' && $req['status'] === 'open') {
    q("INSERT INTO assignments (request_id, user_id, scope_label, note, assigned_by) VALUES (?,?,'','เริ่มตอบผ่านลิงก์',NULL)", [$req['id'], $me['id']]);
    $aid = (int) db()->lastInsertId();
    assignment_event($aid, 'assigned', 'เริ่มตอบผ่านลิงก์แบบฟอร์ม');
    audit('assignment.self_start', 'assignment', $aid, ['request' => (int) $req['id']]);
    redirect('respond', ['id' => $aid]);
}

// one assignment and the form can be answered → go straight in
if (count($mine) === 1 && ($req['status'] !== 'draft' || can_manage())) {
    audit('request.link_open', 'request', (int) $req['id']);
    redirect('respond', ['id' => $mine[0]['id']]);
}
// open link, not yet a respondent, ordinary staff → start right away (managers get a confirm step)
if (!$mine && $req['link_mode'] === 'open' && $req['status'] === 'open' && !can_manage()) {
    q("INSERT INTO assignments (request_id, user_id, scope_label, note, assigned_by) VALUES (?,?,'','เริ่มตอบผ่านลิงก์',NULL)", [$req['id'], $me['id']]);
    $aid = (int) db()->lastInsertId();
    assignment_event($aid, 'assigned', 'เริ่มตอบผ่านลิงก์แบบฟอร์ม');
    audit('assignment.self_start', 'assignment', $aid, ['request' => (int) $req['id']]);
    redirect('respond', ['id' => $aid]);
}

layout_start($req['title'], 'tasks');
page_head($req['title'], h($req['code']) . ' · แบบฟอร์มจากลิงก์', '', $req['ovec_source'] ? 'ต้นเรื่อง: ' . h($req['ovec_source']) : '');
echo identity_bar($me, null, $token);
?>
<div class="card card-pad answer-gate">
<?php if ($req['status'] === 'draft'): ?>
  <h2 class="h2"><?= icon('clock') ?> แบบฟอร์มนี้ยังไม่เปิดรับข้อมูล</h2>
  <p>งานติดตามฯ ยังเตรียมแบบฟอร์มอยู่ เมื่อเปิดรับแล้วเปิดลิงก์เดิมนี้อีกครั้งได้เลย</p>
<?php elseif (count($mine) > 1): ?>
  <h2 class="h2">คุณได้รับมอบหมายเรื่องนี้ <?= count($mine) ?> ส่วน — เลือกส่วนที่จะตอบ</h2>
  <ul class="tasklist">
    <?php foreach ($mine as $m): ?>
      <li class="task"><a href="<?= url('respond', ['id' => $m['id']]) ?>"><span class="task-code"><?= h($req['code']) ?></span><span class="task-title"><?= h($m['scope_label'] ?: 'ส่วนหลัก') ?><small><?= h((string) $m['note']) ?></small></span><span class="task-meta"><?= status_chip($m['status']) ?></span></a></li>
    <?php endforeach; ?>
  </ul>
<?php elseif ($req['status'] !== 'open'): ?>
  <h2 class="h2">แบบฟอร์มนี้ปิดรับข้อมูลแล้ว</h2>
  <p>หากยังมีข้อมูลที่ต้องส่ง โปรดติดต่องานติดตามและประเมินผลฯ</p>
<?php elseif ($req['link_mode'] === 'open'): ?>
  <h2 class="h2">เริ่มตอบแบบฟอร์มนี้</h2>
  <p>ลิงก์นี้เปิดให้บุคลากรทุกคนตอบได้ คุณเป็นผู้ดูแล/ผู้ประสานงาน การกดเริ่มตอบจะเพิ่มชื่อคุณเป็นผู้ให้ข้อมูล 1 คนและนับรวมในยอดสรุป</p>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="start">
    <button class="btn btn-primary"><?= icon('pen', 16) ?> เริ่มตอบในนามของ <?= h($me['full_name']) ?></button>
    <a class="btn btn-ghost" href="<?= url('request', ['id' => $req['id']]) ?>">ไปหน้าจัดการคำขอแทน</a>
  </form>
<?php else: ?>
  <h2 class="h2"><?= icon('alert') ?> บัญชีนี้ไม่ได้รับมอบหมายให้ตอบเรื่องนี้</h2>
  <p>ลิงก์นี้ใช้ได้เฉพาะบุคลากรที่ได้รับมอบหมาย หากคุณเข้าสู่ระบบผิดบัญชี กด “เปลี่ยนบัญชี” ด้านบน หรือติดต่องานติดตามฯ เพื่อขอให้มอบหมาย</p>
  <?php if (can_manage()): ?><a class="btn" href="<?= url('assign', ['id' => $req['id']]) ?>"><?= icon('plus', 16) ?> มอบหมายผู้ให้ข้อมูล</a><?php endif; ?>
<?php endif; ?>
</div>
<?php
layout_end();
