<?php
declare(strict_types=1);

require_role('admin');
$action = (string) input('a');
$params = [];
$where = '';
if ($action !== '') {
    $where = 'WHERE l.action LIKE ?';
    $params[] = $action . '%';
}
$rows = q_all("SELECT l.*, u.full_name FROM audit_log l LEFT JOIN users u ON u.id = l.user_id $where ORDER BY l.id DESC LIMIT 400", $params);
$actions = q_all('SELECT DISTINCT SUBSTRING_INDEX(action, ".", 1) AS grp FROM audit_log ORDER BY 1');

layout_start('บันทึกการใช้งาน', 'audit');
page_head('บันทึกการใช้งาน', 'ร่องรอยการเข้าถึงและแก้ไขข้อมูล', '', 'ใช้เป็นหลักฐานการควบคุมภายใน และตรวจสอบการเข้าถึงไฟล์ตาม PDPA — แสดง 400 รายการล่าสุด');
?>
<form class="filters" method="get"><input type="hidden" name="r" value="audit">
  <select class="input" name="a" onchange="this.form.submit()"><option value="">ทุกประเภท</option><?php foreach ($actions as $g): ?><option <?= $action === $g['grp'] ? 'selected' : '' ?>><?= h($g['grp']) ?></option><?php endforeach; ?></select>
</form>
<?php if (str_contains($action, '.')): ?>
  <div class="filter-note"><?= icon('search', 16) ?><span>แสดงเฉพาะการกระทำ <code><?= h($action) ?></code> — <?= count($rows) ?> รายการ</span><a class="link" href="<?= url('audit') ?>">ดูทั้งหมด</a></div>
<?php endif; ?>
<div class="tbl-wrap">
<table class="grid grid-compact">
  <thead><tr><th>เวลา</th><th>ผู้ใช้</th><th>การกระทำ</th><th>รายการ</th><th>รายละเอียด</th><th>IP</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): ?>
    <tr><td class="nowrap"><small><?= thai_date($r['created_at'], true) ?></small></td><td><?= h($r['full_name'] ?? '—') ?></td><td><code><?= h($r['action']) ?></code></td>
      <td><?= h($r['entity']) ?><?= $r['entity_id'] ? ' #' . (int) $r['entity_id'] : '' ?></td><td><small class="mono"><?= h(mb_strimwidth((string) $r['detail_json'], 0, 120, '…')) ?></small></td><td><small><?= h($r['ip']) ?></small></td></tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?php
layout_end();
