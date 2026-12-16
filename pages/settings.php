<?php
declare(strict_types=1);

require_role('admin');
require_once APP_ROOT . '/src/samples.php';

if (is_post()) {
    $action = (string) input('action');
    if ($action === 'save') {
        foreach (['app_name', 'college_name', 'owner_unit', 'privacy_notice'] as $k) {
            setting_set($k, mb_substr((string) input($k), 0, 5000));
        }
        setting_set('upload_max_mb', (string) max(1, min(100, input_int('upload_max_mb', 10))));
        audit('settings.update', 'settings');
        flash('ok', 'บันทึกค่าตั้งแล้ว');
    } elseif ($action === 'sample') {
        $rid = create_sample_request(user_id());
        flash('ok', 'สร้างคำขอตัวอย่างแล้ว (สถานะร่าง) — ลองดูการออกแบบฟอร์มและสูตรสรุป แล้วมอบหมายให้บุคลากร');
        redirect('request', ['id' => $rid]);
    }
    redirect('settings');
}

$maxServer = min(
    (int) ini_get('upload_max_filesize') ?: 2,
    (int) ini_get('post_max_size') ?: 8
);

layout_start('ตั้งค่าระบบ', 'settings');
page_head('ตั้งค่าระบบ', 'ผู้ดูแลระบบ');
?>
<div class="cols cols-main">
  <form method="post" class="card card-pad">
    <?= csrf_field() ?><input type="hidden" name="action" value="save">
    <label class="field"><span>ชื่อระบบ</span><input class="input" name="app_name" value="<?= h(setting('app_name', 'rvc.track')) ?>"></label>
    <label class="field"><span>ชื่อสถานศึกษา</span><input class="input" name="college_name" value="<?= h(setting('college_name')) ?>"></label>
    <label class="field"><span>หน่วยงานผู้รับผิดชอบระบบ</span><input class="input" name="owner_unit" value="<?= h(setting('owner_unit')) ?>"></label>
    <label class="field"><span>ข้อความคุ้มครองข้อมูลส่วนบุคคล (แสดงเหนือแบบฟอร์มทุกชุด)</span><textarea class="input" name="privacy_notice" rows="5"><?= h(setting('privacy_notice')) ?></textarea></label>
    <label class="field"><span>ขนาดไฟล์แนบสูงสุดต่อไฟล์ (MB)</span><input class="input" type="number" name="upload_max_mb" min="1" max="100" value="<?= h(setting('upload_max_mb', '10')) ?>">
      <small class="hint">PHP บนเครื่องนี้รับได้ไม่เกิน upload_max_filesize = <?= h(ini_get('upload_max_filesize')) ?>, post_max_size = <?= h(ini_get('post_max_size')) ?> (แก้ใน php.ini)<?= (int) setting('upload_max_mb', '10') > $maxServer ? ' — <b>ค่าที่ตั้งสูงกว่าที่ PHP รับได้</b>' : '' ?></small></label>
    <button class="btn btn-primary" type="submit">บันทึก</button>
  </form>
  <aside>
    <form method="post" class="card card-pad">
      <?= csrf_field() ?><input type="hidden" name="action" value="sample">
      <h3 class="h3">คำขอตัวอย่าง</h3>
      <p class="hint">สร้าง “แบบสำรวจครุภัณฑ์คอมพิวเตอร์” ที่ถามเป็นรายการรายห้อง แล้วรวมเป็น 7 ตัวเลขตามแบบ Google Form ของ สอศ. — ใช้ศึกษาวิธีออกแบบได้</p>
      <button class="btn btn-block" type="submit">สร้างคำขอตัวอย่าง</button>
    </form>
    <section class="card card-pad">
      <h3 class="h3">ข้อมูลระบบ</h3>
      <dl class="dl">
        <dt>เวอร์ชัน</dt><dd><?= APP_VERSION ?></dd>
        <dt>PHP</dt><dd><?= PHP_VERSION ?><?= PHP_VERSION_ID < 80400 ? ' <small>(แนะนำ 8.4+)</small>' : '' ?></dd>
        <dt>ฐานข้อมูล</dt><dd><?= h((string) db()->query('SELECT VERSION()')->fetchColumn()) ?></dd>
        <dt>ไฟล์หลักฐาน</dt><dd><?= (int) q_val('SELECT COUNT(*) FROM attachments') ?> ไฟล์ · <?= format_bytes((int) q_val('SELECT COALESCE(SUM(size_bytes),0) FROM attachments')) ?></dd>
      </dl>
      <p class="hint">ติดตั้งซ้ำ / ตรวจความพร้อม: <a href="install.php">install.php</a></p>
    </section>
  </aside>
</div>
<?php
layout_end();
