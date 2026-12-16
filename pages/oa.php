<?php
declare(strict_types=1);

require_role('admin');
require_once APP_ROOT . '/src/oa.php';

if (is_post()) {
    $action = (string) input('action');
    if ($action === 'secret') {
        $secret = trim((string) ($_POST['client_secret'] ?? ''));
        if ($secret === '' || !preg_match('/^[\x21-\x7E]{8,200}$/', $secret)) {
            flash('error', 'client_secret ไม่ถูกต้อง — คัดลอกจากหน้าแก้ไขแอปใน RVC-ONE แท็บ «การเชื่อมต่อ SSO»');
        } elseif (!oa_save_secret($secret)) {
            flash('error', 'เขียนไฟล์ config/config.php ไม่ได้ — ตรวจสิทธิ์เขียนโฟลเดอร์ config หรือใส่ค่าในไฟล์เอง');
        } else {
            audit('oa.secret_set', 'settings');
            flash('ok', 'บันทึก client_secret ลง config/config.php แล้ว (ไฟล์นี้ไม่อยู่ใน git)');
        }
        redirect('oa');
    }
    if ($action === 'mode') {
        $m = (string) input('login_mode');
        if (!isset(LOGIN_MODES[$m])) {
            flash('error', 'เลือกวิธีเข้าสู่ระบบไม่ถูกต้อง');
        } elseif ($m !== 'password' && !oa_enabled()) {
            flash('error', 'ต้องใส่ client_secret ให้การเชื่อมต่อ RVC-ONE พร้อมใช้ก่อน จึงจะเปิดการเข้าสู่ระบบผ่าน RVC-ONE ได้');
        } elseif ($m === 'sso' && (int) q_val("SELECT COUNT(*) FROM users WHERE role = 'admin' AND is_active = 1") < 1) {
            flash('error', 'ต้องมีบัญชีผู้ดูแลระบบที่ใช้งานอยู่อย่างน้อย 1 บัญชี ก่อนตั้งเป็น RVC-ONE เท่านั้น');
        } else {
            $old = login_mode_setting();
            setting_set('login_mode', $m);
            audit('settings.login_mode', 'settings', null, ['from' => $old, 'to' => $m]);
            flash('ok', 'ตั้งวิธีเข้าสู่ระบบเป็น «' . LOGIN_MODES[$m] . '» แล้ว' . ($m === 'sso' ? ' — ผู้ดูแลระบบยังเข้าด้วยรหัสผ่านได้ทางลิงก์สำรองในหน้าเข้าสู่ระบบ' : ''));
        }
        redirect('oa');
    }
    if ($action === 'sync' || $action === 'full') {
        @set_time_limit(600);
        session_write_close();
        $r = oa_sync($action === 'full', 'web');
        session_boot();
        $s = $r['stats'];
        flash($r['ok'] ? 'ok' : 'error', $r['ok']
            ? sprintf('ซิงค์%sเสร็จ: ได้รับ %d คน · เพิ่ม %d · อัปเดต %d · ระงับ %d · เปิดใช้คืน %d · จับคู่บัญชีเดิม %d', $r['mode'] === 'full' ? 'ทั้งหมด' : 'ส่วนที่เปลี่ยน', $s['received'], $s['added'], $s['updated'], $s['suspended'], $s['reactivated'], $s['linked'])
            : 'ซิงค์ไม่สำเร็จ: ' . ($r['error'] ?? '') . ' — ยังไม่ขยับจุดเริ่มรอบถัดไป');
        redirect('oa');
    }
    redirect('oa');
}

$c = oa_config();
$enabled = oa_enabled();
$modeSet = login_mode_setting();
$modeNow = login_mode();
$adminDoorUrl = app_base_url() . '/' . url('login', ['admin' => 1]);
$secretFromEnv = is_string(getenv('OA_CLIENT_SECRET')) && getenv('OA_CLIENT_SECRET') !== '';
$last = json_arr(setting('oa_sync_last'));
$since = setting('oa_sync_since');
$linked = (int) q_val('SELECT COUNT(*) FROM users WHERE oa_user_id IS NOT NULL');
$suspended = (int) q_val("SELECT COUNT(*) FROM users WHERE oa_user_id IS NOT NULL AND is_active = 0");
$localOnly = (int) q_val('SELECT COUNT(*) FROM users WHERE oa_user_id IS NULL');
$startUrl = app_base_url() . '/auth/start.php';
$cbUrl = app_base_url() . '/auth/callback.php';
$cliCmd = PHP_OS_FAMILY === 'Windows'
    ? '"' . PHP_BINARY . '" "' . str_replace('/', '\\', APP_ROOT) . '\\bin\\oa-sync.php"'
    : 'php ' . APP_ROOT . '/bin/oa-sync.php';

layout_start('RVC-ONE', 'oa');
page_head('RVC-ONE', 'เข้าสู่ระบบด้วยบัญชีกลาง & ซิงค์รายชื่อ', '', 'ให้บุคลากรเข้าสู่ระบบด้วยบัญชี RVC-ONE ของวิทยาลัย (รหัสผ่าน + OTP) และดึงรายชื่อครูและบุคลากรมาเป็นผู้ใช้ของระบบนี้อัตโนมัติ — ไม่เก็บเลขบัตรประชาชน เบอร์โทร หรือวันเกิด');
?>
<section class="figures">
  <a class="figure fig-green <?= $enabled ? '' : 'figure-warn' ?>" href="#oa-conn"><?= fig_ic('st-plug') ?><b class="small-fig"><?= $enabled ? 'พร้อมใช้' : 'ยังไม่ตั้งค่า' ?></b><span>การเชื่อมต่อ (client_secret <?= $enabled ? ($secretFromEnv ? 'จาก env' : 'ใน config') : 'ยังไม่มี' ?>)</span></a>
  <a class="figure fig-blue" href="<?= url('users', ['oa' => 'linked']) ?>"><?= fig_ic('st-link') ?><b><?= $linked ?></b><span>ผู้ใช้ที่เชื่อมกับ RVC-ONE</span></a>
  <a class="figure fig-red" href="<?= url('users', ['oa' => 'suspended']) ?>"><?= fig_ic('st-user-x') ?><b><?= $suspended ?></b><span>ถูกระงับตาม RVC-ONE</span></a>
  <a class="figure fig-violet" href="<?= url('users', ['oa' => 'local']) ?>"><?= fig_ic('st-user-key') ?><b><?= $localOnly ?></b><span>บัญชีในระบบนี้อย่างเดียว</span></a>
</section>

<div class="cols cols-2" id="oa-conn">
  <section class="card card-pad">
    <h2 class="h2"><?= icon('key') ?> การเชื่อมต่อ</h2>
    <dl class="dl">
      <dt>client_id</dt><dd><code><?= h($c['client_id']) ?></code></dd>
      <dt>RVC-ONE</dt><dd><code><?= h($c['base']) ?></code></dd>
      <dt>redirect_uri</dt><dd><code><?= h($c['redirect_uri']) ?></code></dd>
      <dt>ประเภทที่ซิงค์</dt><dd><?= h(['staff' => 'ครูและบุคลากร', 'student' => 'นักเรียนนักศึกษา', 'all' => 'ทุกประเภทที่ได้รับอนุญาต'][$c['sync_type']] ?? $c['sync_type']) ?></dd>
      <dt>client_secret</dt><dd><?= $enabled ? '<span class="chip chip-mig-applied">ตั้งค่าแล้ว</span>' : '<span class="chip chip-mig-orphan">ยังไม่มี</span>' ?></dd>
    </dl>
    <?php if ($cbUrl !== $c['redirect_uri']): ?>
      <p class="hint warn-text">หน้านี้เปิดจาก <code><?= h($cbUrl) ?></code> ซึ่งไม่ตรงกับ redirect_uri ที่ลงทะเบียนไว้ — SSO จะใช้ได้บนเครื่องที่ตอบที่ URL ที่ลงทะเบียนเท่านั้น</p>
    <?php endif; ?>
    <?php if (!$secretFromEnv): ?>
    <form method="post" class="secret-form">
      <?= csrf_field() ?><input type="hidden" name="action" value="secret">
      <label class="field"><span><?= $enabled ? 'เปลี่ยน client_secret' : 'ใส่ client_secret' ?> <small class="muted">(คัดลอกจาก RVC-ONE › แก้ไขแอป › แท็บ «การเชื่อมต่อ SSO»)</small></span>
        <input class="input mono" type="password" name="client_secret" autocomplete="off" spellcheck="false" placeholder="วางค่า secret ที่นี่"></label>
      <button class="btn btn-sm" type="submit"><?= icon('check', 16) ?> บันทึกลง config/config.php</button>
      <small class="hint">เก็บในไฟล์ <code>config/config.php</code> เท่านั้น (ไม่อยู่ใน git ไม่เก็บในฐานข้อมูล ไม่แสดงกลับบนหน้าจอ)</small>
    </form>
    <?php endif; ?>
  </section>

  <section class="card card-pad">
    <h2 class="h2"><?= icon('send') ?> ตั้งค่าฝั่ง RVC-ONE</h2>
    <p class="small">กรอกช่อง <b>“URL เริ่ม SSO ของแอป”</b> ในหน้าแก้ไขแอปของ RVC-ONE เพื่อให้ไทล์ในหน้า Workspace พาเข้าระบบนี้ได้ในคลิกเดียว:</p>
    <div class="sharelink"><input class="input input-sm mono" id="ssostart" value="<?= h(preg_replace('#/auth/start\.php$#', '', $c['redirect_uri']) === $c['redirect_uri'] ? $startUrl : preg_replace('#/auth/callback\.php$#', '/auth/start.php', $c['redirect_uri'])) ?>" readonly onclick="this.select()">
      <button class="btn btn-sm" type="button" data-copy="#ssostart"><?= icon('copy', 15) ?> คัดลอก</button></div>
    <p class="small">ผู้ใช้ที่เข้าสู่ระบบด้วย RVC-ONE ครั้งแรกจะได้บัญชีบทบาท “บุคลากรผู้ให้ข้อมูล” อัตโนมัติ ผู้ดูแลเปลี่ยนบทบาทได้ที่หน้าผู้ใช้งาน บัญชีเดิมที่ชื่อผู้ใช้ตรงกับ RVC-ONE (ยกเว้นผู้ดูแลระบบ) จะถูกจับคู่ให้เอง</p>
  </section>
</div>

<section class="block">
  <div class="block-head"><h2 class="h2"><?= icon('key') ?> วิธีเข้าสู่ระบบ</h2>
    <span class="chip <?= $modeNow === 'password' ? '' : 'chip-oa' ?>">ใช้อยู่ตอนนี้: <?= h(LOGIN_MODES[$modeNow]) ?></span></div>
  <form method="post" class="card card-pad login-modes">
    <?= csrf_field() ?><input type="hidden" name="action" value="mode">
    <?php foreach ([
        'both' => ['แสดงปุ่ม RVC-ONE และช่องชื่อผู้ใช้/รหัสผ่านคู่กัน ทุกคนเลือกได้', true],
        'password' => ['ซ่อนปุ่ม RVC-ONE และไม่รับการเข้าจาก RVC-ONE (รวมถึงไทล์ใน Workspace)', true],
        'sso' => ['บุคลากรเข้าผ่าน RVC-ONE ได้ทางเดียว · ผู้ดูแลระบบยังเข้าด้วยรหัสผ่านได้ทางลิงก์สำรอง เผื่อ RVC-ONE มีปัญหา', false],
    ] as $m => [$desc, $_]): $off = $m !== 'password' && !$enabled; ?>
      <label class="mode-opt<?= $modeSet === $m ? ' is-on' : '' ?><?= $off ? ' is-off' : '' ?>">
        <input type="radio" name="login_mode" value="<?= $m ?>" <?= $modeSet === $m ? 'checked' : '' ?> <?= $off ? 'disabled' : '' ?>>
        <span><b><?= h(LOGIN_MODES[$m]) ?></b><small><?= h($desc) ?><?= $off ? ' — ต้องตั้งค่า client_secret ก่อน' : '' ?></small></span>
      </label>
    <?php endforeach; ?>
    <?php if (!$enabled && $modeSet !== 'password'): ?>
      <p class="hint warn-text">การเชื่อมต่อ RVC-ONE ยังไม่พร้อม ระบบจึงใช้ชื่อผู้ใช้/รหัสผ่านไปก่อน เพื่อไม่ให้ใครเข้าระบบไม่ได้</p>
    <?php endif; ?>
    <div class="admin-door-box">
      <div><b>ลิงก์สำรองสำหรับผู้ดูแลระบบ</b> <small class="muted">เก็บไว้ใช้เมื่อ RVC-ONE ล่ม · รับเฉพาะบัญชีบทบาทผู้ดูแลระบบ · ใช้ได้ทุกโหมด</small></div>
      <div class="sharelink"><input class="input input-sm mono" id="admindoor" value="<?= h($adminDoorUrl) ?>" readonly onclick="this.select()"><button class="btn btn-sm" type="button" data-copy="#admindoor"><?= icon('copy', 15) ?> คัดลอก</button></div>
    </div>
    <div><button class="btn btn-primary btn-sm" type="submit" data-confirm="เปลี่ยนวิธีเข้าสู่ระบบ? ผู้ที่เข้าระบบอยู่แล้วจะไม่ถูกออกจากระบบ"><?= icon('check', 16) ?> บันทึกวิธีเข้าสู่ระบบ</button></div>
  </form>
</section>

<section class="block">
  <div class="block-head"><h2 class="h2"><?= icon('repeat') ?> ซิงค์รายชื่อผู้ใช้</h2>
    <div class="btn-row">
      <form method="post" class="inline" data-busy-overlay="กำลังซิงค์รายชื่อจาก RVC-ONE" data-busy-steps="เชื่อมต่อ RVC-ONE|ดึงรายชื่อที่เปลี่ยนแปลง|ปรับปรุงบัญชีผู้ใช้|บันทึกผลการซิงค์">
        <?= csrf_field() ?><button class="btn btn-primary" name="action" value="sync" <?= $enabled ? '' : 'disabled' ?>><?= icon('repeat', 16) ?> ซิงค์ส่วนที่เปลี่ยน</button></form>
      <form method="post" class="inline" data-busy-overlay="กำลังซิงค์รายชื่อทั้งหมด" data-busy-steps="เชื่อมต่อ RVC-ONE|ดึงรายชื่อทั้งหมดทีละหน้า|ปรับปรุงบัญชีผู้ใช้|บันทึกผลการซิงค์">
        <?= csrf_field() ?><button class="btn" name="action" value="full" <?= $enabled ? '' : 'disabled' ?> data-confirm="ดึงรายชื่อทั้งหมดจาก RVC-ONE ใหม่? (ไม่ลบผู้ใช้ ไม่ทับบทบาท)">ซิงค์ทั้งหมดใหม่</button></form>
    </div>
  </div>
  <div class="card card-pad">
    <dl class="dl">
      <dt>รอบถัดไปดึงตั้งแต่</dt><dd><?= $since ? h($since) . ' <small class="muted">(server_time ของ RVC-ONE)</small>' : 'ยังไม่เคยซิงค์สำเร็จ — รอบแรกจะดึงทั้งหมด' ?></dd>
      <?php if ($last): ?>
        <dt>รอบล่าสุด</dt><dd><?= thai_date((string) $last['at'], true) ?> · <?= $last['mode'] === 'full' ? 'ทั้งหมด' : 'ส่วนที่เปลี่ยน' ?> · <?= h(['web' => 'สั่งจากหน้าเว็บ', 'cli' => 'ตั้งเวลา/คำสั่ง'][$last['by']] ?? $last['by']) ?> · <?= h((string) $last['seconds']) ?> วินาที</dd>
        <dt>ผล</dt><dd><?= $last['ok'] ? '<span class="chip chip-mig-applied">สำเร็จ</span>' : '<span class="chip chip-mig-orphan">ไม่สำเร็จ</span> ' . h((string) ($last['error'] ?? '')) ?></dd>
        <dt>จำนวน</dt><dd><?php $s = $last['stats'] ?? []; ?>ได้รับ <?= (int) ($s['received'] ?? 0) ?> · เพิ่ม <?= (int) ($s['added'] ?? 0) ?> · อัปเดต <?= (int) ($s['updated'] ?? 0) ?> · ระงับ <?= (int) ($s['suspended'] ?? 0) ?> · เปิดใช้คืน <?= (int) ($s['reactivated'] ?? 0) ?> · จับคู่ <?= (int) ($s['linked'] ?? 0) ?> · <?= (int) ($s['pages'] ?? 0) ?> หน้า</dd>
      <?php endif; ?>
    </dl>
    <h3 class="h3">ตั้งเวลาให้ซิงค์อัตโนมัติ</h3>
    <p class="small">Windows (XAMPP): เปิด Task Scheduler › Create Basic Task › ทำซ้ำทุก 30 นาที › Start a program แล้วใส่คำสั่งนี้ (ใส่ <code>--full</code> ท้ายคำสั่งเพื่อดึงทั้งหมด):</p>
    <div class="sharelink"><input class="input input-sm mono" id="clicmd" value="<?= h($cliCmd) ?>" readonly onclick="this.select()"><button class="btn btn-sm" type="button" data-copy="#clicmd"><?= icon('copy', 15) ?> คัดลอก</button></div>
    <p class="small">Linux: <code>*/30 * * * * php <?= h(APP_ROOT) ?>/bin/oa-sync.php</code> · ผลแต่ละรอบบันทึกที่ <code>storage/logs/oa-sync.log</code> และบันทึกการใช้งาน</p>
  </div>
</section>
<?php
layout_end();
