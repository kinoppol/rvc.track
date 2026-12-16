<?php
declare(strict_types=1);

require_role('admin');
require_once APP_ROOT . '/src/migrator.php';

$migrator = new Migrator(db(), APP_ROOT . '/migrations');

if (is_post()) {
    $action = (string) input('action');
    try {
        if ($action === 'migrate') {
            $ran = $migrator->migrate();
            audit('migrations.run', 'migrations', null, ['ran' => $ran]);
            flash($ran ? 'ok' : 'info', $ran ? 'ปรับโครงสร้างฐานข้อมูลแล้ว ' . count($ran) . ' รายการ: ' . implode(', ', $ran) : 'ไม่มี migration ค้าง');
        } elseif ($action === 'rollback') {
            if (input('confirm') !== 'ROLLBACK') {
                flash('error', 'พิมพ์ ROLLBACK เพื่อยืนยันการย้อนกลับ');
            } else {
                $done = $migrator->rollbackLastBatch();
                audit('migrations.rollback', 'migrations', null, ['rolled_back' => $done]);
                flash($done ? 'ok' : 'info', $done ? 'ย้อนกลับแล้ว: ' . implode(', ', $done) : 'ไม่มี batch ให้ย้อนกลับ');
            }
        } elseif ($action === 'view') {
            // handled below
        }
    } catch (Throwable $e) {
        flash('error', $e->getMessage());
    }
    redirect('migrations');
}

$status = $migrator->status();
$pending = array_filter($status, static fn ($r) => $r['status'] === 'pending');
$lastBatch = max([0, ...array_map(static fn ($r) => (int) $r['batch'], $status)]);
$view = (string) input('view');
$viewSrc = null;
if ($view !== '' && preg_match('/^[A-Za-z0-9_\-]+$/', $view) && is_file(APP_ROOT . '/migrations/' . $view . '.php')) {
    $viewSrc = file_get_contents(APP_ROOT . '/migrations/' . $view . '.php');
}
$ver = (string) db()->query('SELECT VERSION()')->fetchColumn();

layout_start('Migrations', 'migrations');
page_head('Migrations', 'การปรับปรุงโครงสร้างฐานข้อมูล', '', 'เมื่ออัปเดตไฟล์ระบบรุ่นใหม่ (มีไฟล์ใหม่ในโฟลเดอร์ <code>/migrations</code>) ให้กด “รัน migration ที่ค้าง” — ควรสำรองฐานข้อมูลก่อนทุกครั้ง');
?>
<section class="figures">
  <a class="figure fig-green" href="#mig-list"><?= fig_ic('st-db-check') ?><b><?= count($status) - count($pending) ?></b><span>ปรับแล้ว</span></a>
  <a class="figure fig-amber <?= $pending ? 'figure-warn' : '' ?>" href="#mig-list"><?= fig_ic('st-hourglass') ?><b><?= count($pending) ?></b><span>รอปรับ</span></a>
  <a class="figure fig-blue" href="#mig-list"><?= fig_ic('st-layers') ?><b><?= $lastBatch ?></b><span>batch ล่าสุด</span></a>
  <a class="figure fig-violet" href="#mig-list"><?= fig_ic('st-server') ?><b class="small-fig"><?= h(preg_replace('/-.*/', '', $ver)) ?></b><span><?= stripos($ver, 'mariadb') !== false ? 'MariaDB' : 'MySQL' ?> · PHP <?= h(PHP_VERSION) ?></span></a>
</section>

<div class="btn-row block">
  <form method="post" class="inline" data-busy-overlay="กำลังปรับโครงสร้างฐานข้อมูล" data-busy-steps="อ่านไฟล์ migration ที่ค้าง|ปรับโครงสร้างตาราง|บันทึกผลการปรับ"><?= csrf_field() ?><button class="btn btn-primary" name="action" value="migrate" <?= $pending ? '' : 'disabled' ?>><?= icon('db', 16) ?> รัน migration ที่ค้าง (<?= count($pending) ?>)</button></form>
  <details class="drill inline-drill">
    <summary class="btn btn-ghost">ย้อนกลับ batch ล่าสุด…</summary>
    <form method="post" class="card card-pad card-danger" data-busy-overlay="กำลังย้อนกลับ migration" data-busy-steps="เรียกส่วน down ของแต่ละไฟล์|บันทึกผล">
      <?= csrf_field() ?><input type="hidden" name="action" value="rollback">
      <p class="hint">เรียกส่วน <code>down</code> ของทุกไฟล์ใน batch <?= $lastBatch ?> — อาจลบตารางและข้อมูล ใช้เมื่อจำเป็นเท่านั้น</p>
      <label class="field"><span>พิมพ์ <code>ROLLBACK</code> เพื่อยืนยัน</span><input class="input mono" name="confirm" autocomplete="off"></label>
      <button class="btn btn-danger btn-sm" type="submit">ย้อนกลับ</button>
    </form>
  </details>
</div>

<div class="tbl-wrap" id="mig-list">
<table class="grid">
  <thead><tr><th>Migration</th><th>คำอธิบาย</th><th>สถานะ</th><th class="n">Batch</th><th>เวลาที่รัน</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($status as $r): ?>
    <tr>
      <td><code><?= h($r['migration']) ?></code></td>
      <td><?= h($r['description']) ?></td>
      <td><span class="chip chip-mig-<?= h($r['status']) ?>"><?= ['applied' => 'ปรับแล้ว', 'pending' => 'รอปรับ', 'orphan' => 'ไม่พบไฟล์'][$r['status']] ?></span></td>
      <td class="n"><?= $r['batch'] ?? '—' ?></td>
      <td><small><?= thai_date($r['applied_at'], true) ?></small></td>
      <td><?php if ($r['status'] !== 'orphan'): ?><a class="link" href="<?= url('migrations', ['view' => $r['migration']]) ?>#src">ดูไฟล์</a><?php endif; ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>

<?php if ($viewSrc !== null): ?>
  <section class="block" id="src"><h2 class="h2"><?= h($view) ?>.php</h2><pre class="code"><?= h($viewSrc) ?></pre></section>
<?php endif; ?>

<section class="block">
  <h2 class="h2">เพิ่ม migration ใหม่</h2>
  <p class="hint">สร้างไฟล์ <code>migrations/NNNN_คำอธิบาย.php</code> (เลขลำดับต่อจากไฟล์ล่าสุด) ที่คืนค่า array มี <code>description</code>, <code>up</code> และ <code>down</code> แล้วกลับมาที่หน้านี้</p>
  <pre class="code">&lt;?php
return [
    'description' =&gt; 'เพิ่มคอลัมน์ ... ในตาราง requests',
    'up' =&gt; function (PDO $pdo): void {
        $pdo-&gt;exec("ALTER TABLE requests ADD COLUMN contact_phone VARCHAR(32) NULL");
    },
    'down' =&gt; function (PDO $pdo): void {
        $pdo-&gt;exec("ALTER TABLE requests DROP COLUMN contact_phone");
    },
];</pre>
</section>
<?php
layout_end();
