<?php
declare(strict_types=1);

require_role('admin');
require_once APP_ROOT . '/src/selfupdate.php';
require_once APP_ROOT . '/src/migrator.php';

$su = new SelfUpdate(APP_ROOT);

if (is_post()) {
    $action = (string) input('action');
    $blocked = $su->unavailable() ?? $su->permissionProblem();
    if ($blocked !== null) {
        flash('error', $blocked);
        redirect('update');
    }
    @set_time_limit(300);
    ignore_user_abort(true);
    // let the admin's other tabs keep working while git runs
    session_write_close();

    if ($action === 'check') {
        $r = $su->check();
        $result = ['kind' => 'check', 'at' => date('c')] + $r;
    } elseif ($action === 'run') {
        $r = $su->update();
        $result = ['kind' => 'run', 'at' => date('c')] + $r;
        if ($r['ok']) {
            try {
                $result['migrated'] = (new Migrator(db(), APP_ROOT . '/migrations'))->migrate();
            } catch (Throwable $e) {
                $result['ok'] = false;
                $result['message'] = 'อัปเดตไฟล์แล้ว แต่ migration ผิดพลาด: ' . $e->getMessage() . ' — เปิดหน้า Migrations เพื่อตรวจสอบ';
            }
        }
    } else {
        redirect('update');
    }

    session_boot();
    if ($action === 'run' || !$result['ok']) {
        audit('system.update' . ($action === 'check' ? '_check' : ''), 'system', null, [
            'ok' => $result['ok'],
            'before' => $result['before'] ?? null,
            'after' => $result['after'] ?? null,
            'migrated' => $result['migrated'] ?? [],
            'message' => $result['message'] ?? null,
            'output' => mb_substr((string) ($result['output'] ?? ''), -3000),
        ]);
    }
    $_SESSION['update_result'] = $result;
    redirect('update');
}

$result = $_SESSION['update_result'] ?? null;
unset($_SESSION['update_result']);

$unavailable = $su->unavailable();
$permission = $unavailable ? null : $su->permissionProblem();
$st = $unavailable ? null : $su->status();
$history = q_all("SELECT l.created_at, l.detail_json, u.full_name FROM audit_log l LEFT JOIN users u ON u.id = l.user_id
    WHERE l.action = 'system.update' ORDER BY l.id DESC LIMIT 10");

layout_start('อัปเดตระบบ', 'update');
page_head('อัปเดตระบบ', 'ระบบ · v' . APP_VERSION, '', 'ดึงโค้ดรุ่นล่าสุดจาก GitHub มาแทนที่ไฟล์ระบบ แล้วปรับโครงสร้างฐานข้อมูลให้อัตโนมัติ ไฟล์ตั้งค่า (<code>config/</code>) และไฟล์แนบใน <code>storage/</code> จะไม่ถูกแตะ');

if ($result):
    $ok = !empty($result['ok']);
    ?>
  <div class="flash flash-<?= $ok ? 'ok' : 'error' ?>" role="status">
    <?php if (!$ok): ?>
      <?= h($result['message'] ?? 'ไม่สำเร็จ') ?>
    <?php elseif ($result['kind'] === 'check'): ?>
      <?= $result['commits'] ? 'มีรุ่นใหม่ ' . count($result['commits']) . ' commit รออัปเดต' : 'ระบบเป็นรุ่นล่าสุดแล้ว' ?>
      <?= !empty($result['ahead']) ? ' · เครื่องนี้มี ' . (int) $result['ahead'] . ' commit ที่ยังไม่ได้ push จึงอัปเดตจากหน้าเว็บไม่ได้' : '' ?>
    <?php else: ?>
      <?= $result['before'] === $result['after'] ? 'ระบบเป็นรุ่นล่าสุดอยู่แล้ว (' . h($result['after']) . ')' : 'อัปเดตจาก ' . h($result['before']) . ' เป็น ' . h($result['after']) . ' แล้ว' ?>
      <?= !empty($result['migrated']) ? ' · ปรับฐานข้อมูล ' . count($result['migrated']) . ' รายการ' : '' ?>
    <?php endif; ?>
  </div>
<?php endif; ?>

<?php if ($unavailable): ?>
  <div class="callout callout-warn"><div class="callout-left"><b>อัปเดตจากหน้าเว็บไม่ได้</b><p><?= h($unavailable) ?></p>
    <p class="small">อัปเดตเองได้โดยเปิดเทอร์มินัลในโฟลเดอร์ระบบแล้วรัน <code>git pull</code> จากนั้นกด “รัน migration ที่ค้าง” ในหน้า <a href="<?= url('migrations') ?>">Migrations</a></p></div></div>
<?php else: ?>
  <?php if ($permission): ?>
    <div class="callout callout-warn"><div class="callout-left"><b>สิทธิ์ไฟล์ไม่พร้อม</b><p><?= h($permission) ?></p></div></div>
  <?php endif; ?>

  <section class="figures">
    <a class="figure fig-blue" href="#history"><?= fig_ic('st-commit') ?><b class="small-fig"><?= h($st['hash'] ?: '—') ?></b><span>รุ่นปัจจุบัน · <?= $st['date'] ? thai_date($st['date'], true) : '' ?></span></a>
    <a class="figure fig-violet" href="#history"><?= fig_ic('st-branch') ?><b class="small-fig"><?= h($st['branch']) ?></b><span>ติดตาม <?= h($st['upstream']) ?></span></a>
    <a class="figure fig-amber <?= $st['modified'] ? 'figure-warn' : '' ?>" href="#modified"><?= fig_ic('st-file-edit') ?><b><?= count($st['modified']) ?></b><span>ไฟล์ที่แก้บนเครื่องนี้ (จะถูกทับ)</span></a>
    <a class="figure fig-green" href="#history"><?= fig_ic('st-tag') ?><b class="small-fig">v<?= h(APP_VERSION) ?></b><span><?= h(mb_strimwidth($st['subject'], 0, 60, '…')) ?></span></a>
  </section>

  <div class="update-actions block">
    <form method="post" data-busy-overlay="กำลังตรวจหาอัปเดต"
          data-busy-steps="เชื่อมต่อ GitHub|ดึงข้อมูล commit ล่าสุด (git fetch)|เปรียบเทียบกับรุ่นปัจจุบัน">
      <?= csrf_field() ?>
      <button class="btn" name="action" value="check" <?= $permission ? 'disabled' : '' ?>><?= icon('search', 16) ?> ตรวจอัปเดต</button>
    </form>
    <form method="post" data-busy-overlay="กำลังอัปเดตระบบ"
          data-busy-steps="ดึงโค้ดล่าสุด (git fetch)|อัปเดตไฟล์ระบบ (git reset --hard)|ล้างแคช OPcache|ปรับโครงสร้างฐานข้อมูล (migration)|บันทึกประวัติการอัปเดต">
      <?= csrf_field() ?>
      <button class="btn btn-primary" name="action" value="run" <?= $permission ? 'disabled' : '' ?>
        data-confirm="<?= h(($st['modified'] ? 'ไฟล์ที่แก้บนเครื่องนี้ ' . count($st['modified']) . ' ไฟล์จะถูกทับ' : 'ระบบจะดึงโค้ดล่าสุดมาแทนที่') . ' — ควรสำรองฐานข้อมูลก่อน ยืนยันอัปเดตตอนนี้?') ?>"><?= icon('repeat', 16) ?> อัปเดตตอนนี้</button>
    </form>
    <span class="muted small">ระหว่างอัปเดตจะแสดงสถานะบนหน้าจอ อาจใช้เวลาหลายสิบวินาทีถึงไม่กี่นาที</span>
  </div>

  <?php if ($result && $result['kind'] === 'check' && !empty($result['commits'])): ?>
    <section class="block">
      <h2 class="h2">รุ่นใหม่ที่รออัปเดต <span class="count"><?= count($result['commits']) ?></span></h2>
      <ul class="ledger commit-list">
        <?php foreach ($result['commits'] as $c): ?>
          <li class="commit-row"><code><?= h($c['hash']) ?></code><span><b><?= h($c['subject']) ?></b><small class="muted"><?= h($c['author']) ?> · <?= thai_date($c['date'], true) ?></small></span></li>
        <?php endforeach; ?>
      </ul>
    </section>
  <?php endif; ?>

  <?php if ($st['modified']): ?>
    <details class="block drill" id="modified">
      <summary class="link">ไฟล์ที่แก้บนเครื่องนี้และจะถูกทับ (<?= count($st['modified']) ?>)</summary>
      <ul class="plain mono"><?php foreach ($st['modified'] as $f): ?><li><?= h($f) ?></li><?php endforeach; ?></ul>
    </details>
  <?php endif; ?>
<?php endif; ?>

<?php if ($result && !empty($result['output'])): ?>
  <details class="block drill">
    <summary class="link">ผลลัพธ์จาก git</summary>
    <pre class="code"><?= h(trim((string) $result['output'])) ?></pre>
  </details>
<?php endif; ?>

<section class="block" id="history">
  <h2 class="h2">ประวัติการอัปเดต</h2>
  <?php if (!$history): ?>
    <div class="empty empty-sm"><p>ยังไม่เคยอัปเดตจากหน้านี้</p></div>
  <?php else: ?>
    <div class="tbl-wrap">
    <table class="grid">
      <thead><tr><th>เวลา</th><th>ผู้ดำเนินการ</th><th>ผล</th><th>รุ่น</th><th class="n">migration</th></tr></thead>
      <tbody>
      <?php foreach ($history as $hrow): $d = json_arr($hrow['detail_json']); ?>
        <tr>
          <td class="nowrap"><small><?= thai_date($hrow['created_at'], true) ?></small></td>
          <td><?= h($hrow['full_name'] ?? '—') ?></td>
          <td><?= !empty($d['ok']) ? '<span class="chip chip-mig-applied">สำเร็จ</span>' : '<span class="chip chip-mig-orphan">ไม่สำเร็จ</span> <small class="muted">' . h((string) ($d['message'] ?? '')) . '</small>' ?></td>
          <td class="mono"><?= h(($d['before'] ?? '') . (($d['after'] ?? '') && ($d['after'] ?? '') !== ($d['before'] ?? '') ? ' → ' . $d['after'] : '')) ?></td>
          <td class="n"><?= count($d['migrated'] ?? []) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    </div>
  <?php endif; ?>
</section>
<?php
layout_end();
