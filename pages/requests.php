<?php
declare(strict_types=1);

require_role('admin', 'coordinator', 'viewer');

$status = (string) input('status');
$year = input_int('year');
$search = (string) input('q');
$filter = (string) input('filter');

$where = [];
$params = [];
if ($status !== '' && isset(request_status_labels()[$status])) {
    $where[] = 'r.status = ?';
    $params[] = $status;
}
if ($year > 0) {
    $where[] = 'r.fiscal_year = ?';
    $params[] = $year;
}
if ($search !== '') {
    $where[] = '(r.title LIKE ? OR r.code LIKE ? OR r.ovec_source LIKE ? OR r.tags LIKE ?)';
    array_push($params, "%$search%", "%$search%", "%$search%", "%$search%");
}
$focus = [];
if ($filter === 'awaiting') {
    $where[] = "EXISTS (SELECT 1 FROM assignments x WHERE x.request_id = r.id AND x.status = 'submitted')";
    $where[] = "r.status IN ('open','closed')";
} elseif ($filter === 'overdue') {
    $where[] = "r.status = 'open' AND EXISTS (SELECT 1 FROM assignments x WHERE x.request_id = r.id AND x.status IN ('pending','draft','returned') AND COALESCE(x.due_date, r.due_date) < CURDATE())";
}
if ($filter === 'awaiting' || $filter === 'overdue') {
    // the individual pieces of work behind the number on the overview card
    $focus = q_all('SELECT a.id, a.status, a.scope_label, a.submitted_at, COALESCE(a.due_date, r.due_date) AS due, r.id AS rid, r.code, r.title, u.full_name, d.name AS dept
        FROM assignments a JOIN requests r ON r.id = a.request_id JOIN users u ON u.id = a.user_id LEFT JOIN departments d ON d.id = u.department_id
        WHERE ' . ($filter === 'awaiting'
            ? "r.status IN ('open','closed') AND a.status = 'submitted' ORDER BY a.submitted_at"
            : "r.status = 'open' AND a.status IN ('pending','draft','returned') AND COALESCE(a.due_date, r.due_date) < CURDATE() ORDER BY due, r.id"));
}
$sql = 'SELECT r.*, u.full_name AS creator FROM requests r LEFT JOIN users u ON u.id = r.created_by'
    . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
    . " ORDER BY FIELD(r.status,'open','closed','draft','sent'), r.id DESC";
$rows = q_all($sql, $params);

$counts = [];
foreach (q_all('SELECT request_id, status, COUNT(*) n FROM assignments GROUP BY request_id, status') as $c) {
    $counts[(int) $c['request_id']][$c['status']] = (int) $c['n'];
}
$years = q_all('SELECT DISTINCT fiscal_year FROM requests ORDER BY fiscal_year DESC');

layout_start('คำขอข้อมูล', 'requests');
page_head('คำขอข้อมูล', 'ทะเบียนเรื่องที่ สอศ. และหน่วยงานขอข้อมูล',
    can_manage() ? '<a class="btn btn-primary" href="' . url('request_form') . '">' . icon('plus', 16) . ' สร้างคำขอข้อมูล</a>' : '');
?>
<form class="filters" method="get">
  <input type="hidden" name="r" value="requests">
  <label class="search"><?= icon('search', 16) ?><input class="input" name="q" value="<?= h($search) ?>" placeholder="ค้นหาชื่อเรื่อง รหัส ต้นเรื่อง หรือแท็ก"></label>
  <select class="input" name="status"><option value="">ทุกสถานะ</option><?php foreach (request_status_labels() as $k => $v): ?><option value="<?= $k ?>" <?= $status === $k ? 'selected' : '' ?>><?= h($v) ?></option><?php endforeach; ?></select>
  <select class="input" name="year"><option value="0">ทุกปีงบ</option><?php foreach ($years as $y): ?><option <?= $year === (int) $y['fiscal_year'] ? 'selected' : '' ?>><?= (int) $y['fiscal_year'] ?></option><?php endforeach; ?></select>
  <button class="btn" type="submit">กรอง</button>
  <?php if ($filter === 'awaiting' || $filter === 'overdue'): ?><input type="hidden" name="filter" value="<?= h($filter) ?>"><?php endif; ?>
</form>
<?php if ($filter === 'awaiting' || $filter === 'overdue' || $status !== '' || $year > 0): ?>
  <div class="filter-note">
    <?= icon('search', 16) ?>
    <span>แสดงเฉพาะ: <?php
      $bits = [];
      if ($filter === 'awaiting') { $bits[] = 'เรื่องที่มีชิ้นงานส่งแล้ว รอตรวจรับ'; }
      if ($filter === 'overdue') { $bits[] = 'เรื่องที่มีชิ้นงานเลยกำหนดส่ง'; }
      if ($status !== '' && isset(request_status_labels()[$status])) { $bits[] = 'สถานะ «' . request_status_labels()[$status] . '»'; }
      if ($year > 0) { $bits[] = 'ปีงบ ' . $year; }
      echo h(implode(' · ', $bits)); ?> — <?= count($rows) ?> เรื่อง</span>
    <a class="link" href="<?= url('requests') ?>">ดูทั้งหมด</a>
  </div>
<?php endif; ?>

<?php if ($focus): ?>
  <section class="block">
    <h2 class="h2"><?= $filter === 'awaiting' ? 'ชิ้นงานที่ส่งแล้ว รอตรวจรับ' : 'ชิ้นงานที่เลยกำหนดส่ง' ?> <span class="count"><?= count($focus) ?></span></h2>
    <div class="tbl-wrap">
    <table class="grid grid-compact">
      <thead><tr><th>ผู้รับผิดชอบ</th><th>เรื่อง</th><th><?= $filter === 'awaiting' ? 'ส่งเมื่อ' : 'กำหนดส่ง' ?></th><th>สถานะ</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($focus as $f): ?>
        <tr>
          <td><b><?= h($f['full_name']) ?></b><small class="block-sm"><?= h($f['dept'] ?: '') ?><?= $f['scope_label'] ? ' · ' . h($f['scope_label']) : '' ?></small></td>
          <td><a href="<?= url('request', ['id' => $f['rid']]) ?>"><span class="mono small"><?= h($f['code']) ?></span> <?= h($f['title']) ?></a></td>
          <td class="nowrap"><?= $filter === 'awaiting' ? '<small>' . thai_date($f['submitted_at'], true) . '</small>' : due_label($f['due']) ?></td>
          <td><?= status_chip($f['status']) ?></td>
          <td class="actions"><a class="btn btn-sm btn-ghost" href="<?= url('submission', ['id' => $f['id']]) ?>"><?= $filter === 'awaiting' ? 'ตรวจ' : 'ดู' ?></a></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    </div>
  </section>
  <h2 class="h2">เรื่องที่เกี่ยวข้อง</h2>
<?php endif; ?>

<?php if (!$rows): ?>
  <div class="empty"><h2>ไม่พบคำขอข้อมูล</h2><?php if (can_manage()): ?><p>เริ่มจาก “สร้างคำขอข้อมูล” — ใส่ชื่อเรื่องตามที่ สอศ. ขอ แล้วออกแบบฟอร์มรายละเอียดที่บุคลากรจะกรอก</p><?php endif; ?></div>
<?php else: ?>
  <div class="ledger">
    <div class="ledger-row ledger-headrow"><span>รหัส</span><span>เรื่อง</span><span>ความคืบหน้า</span><span>กำหนดส่ง สอศ.</span><span>สถานะ</span></div>
    <?php foreach ($rows as $r):
        $c = $counts[(int) $r['id']] ?? [];
        $total = array_sum($c);
        $done = ($c['submitted'] ?? 0) + ($c['accepted'] ?? 0); ?>
      <a class="ledger-row" href="<?= url('request', ['id' => $r['id']]) ?>">
        <span class="ledger-code"><?= h($r['code']) ?></span>
        <span class="ledger-title"><b><?= h($r['title']) ?></b><small><?= h($r['ovec_source'] ?: 'ไม่ระบุต้นเรื่อง') ?> · ปีงบ <?= (int) $r['fiscal_year'] ?><?= $r['round_label'] ? ' · ' . h($r['round_label']) : '' ?></small></span>
        <span class="ledger-progress"><?= progress_strip($c, $total) ?><small><?= $done ?>/<?= $total ?> ส่งแล้ว<?= !empty($c['submitted']) ? ' · รอตรวจ ' . $c['submitted'] : '' ?></small></span>
        <span class="ledger-due"><?= $r['status'] === 'sent' ? '<span class="due">ส่งแล้ว</span>' : due_label($r['ovec_due_date']) ?></span>
        <span><?= status_chip($r['status'], 'req') ?></span>
      </a>
    <?php endforeach; ?>
  </div>
<?php endif; ?>
<?php
layout_end();
