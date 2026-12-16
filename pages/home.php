<?php
declare(strict_types=1);

$me = require_login();

$myTasks = q_all("SELECT a.*, r.title, r.code, r.due_date AS req_due, r.status AS req_status
    FROM assignments a JOIN requests r ON r.id = a.request_id
    WHERE a.user_id = ? AND r.status = 'open' AND a.status IN ('pending','draft','returned')
    ORDER BY (a.status = 'returned') DESC, COALESCE(a.due_date, r.due_date) IS NULL, COALESCE(a.due_date, r.due_date)", [$me['id']]);

layout_start('ภาพรวม', 'home');

$hour = (int) date('G');
$greet = $hour < 12 ? 'สวัสดีตอนเช้า' : ($hour < 17 ? 'สวัสดีตอนบ่าย' : 'สวัสดีตอนเย็น');
page_head($greet . ' ' . $me['full_name'], thai_date(date('Y-m-d')) . ' · ปีงบประมาณ ' . current_fiscal_year_be());
?>

<section class="block">
  <div class="block-head">
    <h2 class="h2">สิ่งที่ต้องทำของคุณ</h2>
    <a class="link" href="<?= url('tasks') ?>">ดูงานทั้งหมดของฉัน →</a>
  </div>
  <?php if (!$myTasks): ?>
    <div class="empty empty-sm"><p>ไม่มีงานค้าง — ข้อมูลที่คุณรับผิดชอบส่งครบแล้ว</p></div>
  <?php else: ?>
    <ul class="tasklist">
      <?php foreach ($myTasks as $t): $due = $t['due_date'] ?: $t['req_due']; ?>
        <li class="task <?= $t['status'] === 'returned' ? 'task-returned' : '' ?>">
          <a href="<?= url('respond', ['id' => $t['id']]) ?>">
            <span class="task-code"><?= h($t['code']) ?></span>
            <span class="task-title"><?= h($t['title']) ?><?php if ($t['scope_label']): ?><small>ขอบเขต: <?= h($t['scope_label']) ?></small><?php endif; ?></span>
            <span class="task-meta"><?= status_chip($t['status']) ?> <?= due_label($due) ?></span>
          </a>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
</section>

<?php $icPending = ic_pending_progress_for_user(); if ($icPending): ?>
<section class="callout callout-warn ic-remind">
  <?= icon('shield', 18) ?>
  <div><b>ควบคุมภายใน: มาตรการของงานคุณยังไม่บันทึกความคืบหน้า<?= h(quarter_label(fiscal_quarter())) ?> <?= count($icPending) ?> ข้อ</b>
    <ul class="plain small"><?php foreach (array_slice($icPending, 0, 5) as $p): ?><li><a href="<?= url('ic_risk', ['id' => $p['risk_id']]) ?>"><?= h(mb_strimwidth($p['action'], 0, 90, '…')) ?></a> <span class="muted">— <?= h($p['unit_name']) ?></span></li><?php endforeach; ?></ul></div>
</section>
<?php endif; ?>

<?php if (can_view_all()):
    $open = q_all("SELECT * FROM requests WHERE status IN ('open','closed') ORDER BY status = 'closed', COALESCE(ovec_due_date, due_date) IS NULL, COALESCE(ovec_due_date, due_date)");
    $counts = [];
    foreach (q_all("SELECT a.request_id, a.status, COUNT(*) n FROM assignments a JOIN requests r ON r.id = a.request_id WHERE r.status IN ('open','closed') GROUP BY a.request_id, a.status") as $c) {
        $counts[(int) $c['request_id']][$c['status']] = (int) $c['n'];
    }
    $awaiting = (int) q_val("SELECT COUNT(*) FROM assignments a JOIN requests r ON r.id = a.request_id WHERE r.status IN ('open','closed') AND a.status = 'submitted'");
    $overdue = (int) q_val("SELECT COUNT(*) FROM assignments a JOIN requests r ON r.id = a.request_id WHERE r.status = 'open' AND a.status IN ('pending','draft','returned') AND COALESCE(a.due_date, r.due_date) < CURDATE()");
    $sentYear = (int) q_val("SELECT COUNT(*) FROM requests WHERE status = 'sent' AND fiscal_year = ?", [current_fiscal_year_be()]);
    $recent = q_all("SELECT e.*, u.full_name, r.title, r.id AS request_id, a.id AS aid FROM assignment_events e
        JOIN assignments a ON a.id = e.assignment_id JOIN requests r ON r.id = a.request_id LEFT JOIN users u ON u.id = e.user_id
        WHERE e.kind IN ('submitted','returned','accepted','comment') ORDER BY e.id DESC LIMIT 8");
?>
<section class="figures">
  <a class="figure fig-blue" href="<?= url('requests', ['status' => 'open']) ?>"><?= fig_ic('st-folder') ?><b><?= count(array_filter($open, static fn ($r) => $r['status'] === 'open')) ?></b><span>คำขอที่เปิดรับข้อมูล</span></a>
  <a class="figure fig-violet <?= $awaiting ? 'figure-hot' : '' ?>" href="<?= url('requests', ['filter' => 'awaiting']) ?>"><?= fig_ic('st-inbox-check') ?><b><?= $awaiting ?></b><span>ชิ้นงานส่งแล้ว รอตรวจรับ</span></a>
  <a class="figure fig-amber <?= $overdue ? 'figure-warn' : '' ?>" href="<?= url('requests', ['filter' => 'overdue']) ?>"><?= fig_ic('st-clock-alert') ?><b><?= $overdue ?></b><span>ชิ้นงานเลยกำหนดส่ง</span></a>
  <a class="figure fig-green" href="<?= url('requests', ['status' => 'sent', 'year' => current_fiscal_year_be()]) ?>"><?= fig_ic('st-send-check') ?><b><?= $sentYear ?></b><span>เรื่องที่ส่ง สอศ. แล้วในปีงบนี้</span></a>
</section>

<section class="block">
  <div class="block-head">
    <h2 class="h2">คำขอข้อมูลที่กำลังดำเนินการ</h2>
    <?php if (can_manage()): ?><a class="btn btn-primary btn-sm" href="<?= url('request_form') ?>"><?= icon('plus', 16) ?> สร้างคำขอข้อมูล</a><?php endif; ?>
  </div>
  <?php if (!$open): ?>
    <div class="empty empty-sm"><p>ยังไม่มีคำขอที่เปิดอยู่<?= can_manage() ? ' — เริ่มจากสร้างคำขอใหม่ หรือทำสำเนาจากเรื่องที่เคยส่ง' : '' ?></p></div>
  <?php else: ?>
    <div class="ledger">
      <?php foreach ($open as $r):
          $c = $counts[(int) $r['id']] ?? [];
          $total = array_sum($c);
          $done = ($c['submitted'] ?? 0) + ($c['accepted'] ?? 0);
      ?>
        <a class="ledger-row" href="<?= url('request', ['id' => $r['id']]) ?>">
          <span class="ledger-code"><?= h($r['code']) ?></span>
          <span class="ledger-title"><b><?= h($r['title']) ?></b><small><?= h($r['ovec_source'] ?: 'ไม่ระบุต้นเรื่อง') ?></small></span>
          <span class="ledger-progress"><?= progress_strip($c, $total) ?><small><?= $done ?>/<?= $total ?> ส่งแล้ว</small></span>
          <span class="ledger-due"><small>ส่ง สอศ.</small><?= due_label($r['ovec_due_date'] ?: $r['due_date']) ?></span>
          <span><?= status_chip($r['status'], 'req') ?></span>
        </a>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>

<?php if ($recent): ?>
<section class="block">
  <h2 class="h2">ความเคลื่อนไหวล่าสุด</h2>
  <ul class="timeline">
    <?php foreach ($recent as $e): ?>
      <li class="tl-<?= h($e['kind']) ?>">
        <time><?= thai_date($e['created_at'], true) ?></time>
        <div><b><?= h($e['full_name'] ?? 'ระบบ') ?></b> <?= h(['submitted' => 'ส่งข้อมูล', 'returned' => 'ส่งกลับให้แก้ไข', 'accepted' => 'ตรวจรับข้อมูล', 'comment' => 'แสดงความเห็นใน'][$e['kind']] ?? $e['kind']) ?>
          <a href="<?= url('submission', ['id' => $e['aid']]) ?>"><?= h($e['title']) ?></a>
          <?php if ($e['message']): ?><q><?= h(mb_strimwidth($e['message'], 0, 140, '…')) ?></q><?php endif; ?>
        </div>
      </li>
    <?php endforeach; ?>
  </ul>
</section>
<?php endif; ?>
<?php endif; ?>
<?php
layout_end();
