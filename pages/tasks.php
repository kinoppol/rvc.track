<?php
declare(strict_types=1);

$me = require_login();

$rows = q_all("SELECT a.*, r.title, r.code, r.status AS req_status, r.due_date AS req_due, r.fiscal_year, r.ovec_source
    FROM assignments a JOIN requests r ON r.id = a.request_id
    WHERE a.user_id = ? AND r.status <> 'draft'
    ORDER BY r.status = 'open' DESC, FIELD(a.status,'returned','pending','draft','submitted','accepted'), a.id DESC", [$me['id']]);

layout_start('งานของฉัน', 'tasks');
page_head('งานของฉัน', 'ข้อมูลที่ได้รับมอบหมายเป็นรายบุคคล', '', 'ทุกชิ้นงานบอกไว้ว่าข้อมูลนี้ใช้ทำอะไร ต้องส่งเมื่อไร และสถานะล่าสุดเป็นอย่างไร ข้อมูลที่ส่งแล้วจะเก็บไว้ในระบบ ไม่ต้องกรอกซ้ำเมื่อถูกถามเรื่องเดิม');

$groups = ['todo' => [], 'done' => [], 'closed' => []];
foreach ($rows as $r) {
    if ($r['req_status'] !== 'open') {
        $groups['closed'][] = $r;
    } elseif (in_array($r['status'], ['pending', 'draft', 'returned'], true)) {
        $groups['todo'][] = $r;
    } else {
        $groups['done'][] = $r;
    }
}
$titles = ['todo' => 'ต้องดำเนินการ', 'done' => 'ส่งแล้ว (ยังแก้ไขได้หากถูกส่งกลับ)', 'closed' => 'ปิดรับแล้ว / ส่ง สอศ. แล้ว'];
?>
<?php if (!$rows): ?>
  <div class="empty"><h2>ยังไม่มีงานที่ได้รับมอบหมาย</h2><p>เมื่องานติดตามฯ มอบหมายให้คุณกรอกข้อมูล รายการจะแสดงที่นี่</p></div>
<?php endif; ?>
<?php foreach ($groups as $g => $list): if (!$list) continue; ?>
<section class="block">
  <h2 class="h2"><?= h($titles[$g]) ?> <span class="count"><?= count($list) ?></span></h2>
  <ul class="tasklist">
    <?php foreach ($list as $t): $due = $t['due_date'] ?: $t['req_due']; ?>
      <li class="task <?= $t['status'] === 'returned' ? 'task-returned' : '' ?>">
        <a href="<?= url('respond', ['id' => $t['id']]) ?>">
          <span class="task-code"><?= h($t['code']) ?></span>
          <span class="task-title"><?= h($t['title']) ?><small><?= $t['scope_label'] ? 'ขอบเขต: ' . h($t['scope_label']) . ' · ' : '' ?>ปีงบ <?= h($t['fiscal_year']) ?></small></span>
          <span class="task-meta"><?= status_chip($t['status']) ?> <?= $g === 'todo' ? due_label($due) : '<span class="due">' . ($t['submitted_at'] ? 'ส่ง ' . thai_date($t['submitted_at']) : '') . '</span>' ?></span>
        </a>
      </li>
    <?php endforeach; ?>
  </ul>
</section>
<?php endforeach; ?>
<?php
layout_end();
