<?php
declare(strict_types=1);

$me = current_user();
if (!$me) {
    redirect('login');
}

if (is_post()) {
    $current = (string) ($_POST['current'] ?? '');
    $new = (string) ($_POST['new'] ?? '');
    $confirm = (string) ($_POST['confirm'] ?? '');
    $row = q_one('SELECT password_hash FROM users WHERE id = ?', [$me['id']]);
    if (!password_verify($current, $row['password_hash'])) {
        flash('error', 'รหัสผ่านปัจจุบันไม่ถูกต้อง');
    } elseif (mb_strlen($new) < 8) {
        flash('error', 'รหัสผ่านใหม่ต้องยาวอย่างน้อย 8 ตัวอักษร');
    } elseif ($new !== $confirm) {
        flash('error', 'ยืนยันรหัสผ่านไม่ตรงกัน');
    } elseif ($new === $current) {
        flash('error', 'รหัสผ่านใหม่ต้องไม่ซ้ำกับรหัสเดิม');
    } else {
        q('UPDATE users SET password_hash = ?, must_change_password = 0 WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $me['id']]);
        audit('user.password', 'user', (int) $me['id']);
        flash('ok', 'เปลี่ยนรหัสผ่านแล้ว');
        $next = $_SESSION['after_password'] ?? '';
        unset($_SESSION['after_password']);
        if (is_string($next) && preg_match('#index\.php\?r=[a-z_]+#', $next)) {
            header('Location: ' . substr($next, strpos($next, 'index.php')));
            exit;
        }
        redirect('home');
    }
    redirect('profile');
}

layout_start('ข้อมูลส่วนตัว');
page_head('ข้อมูลส่วนตัว', 'บัญชีผู้ใช้');
?>
<div class="cols cols-2">
  <section class="card card-pad">
    <h2 class="h2">ข้อมูลบัญชี</h2>
    <dl class="dl">
      <dt>ชื่อ-สกุล</dt><dd><?= h($me['full_name']) ?></dd>
      <dt>ชื่อผู้ใช้</dt><dd><code><?= h($me['username']) ?></code></dd>
      <dt>ตำแหน่ง</dt><dd><?= h($me['position'] ?: '—') ?></dd>
      <dt>สังกัด</dt><dd><?= h($me['department_name'] ?: '—') ?></dd>
      <dt>บทบาท</dt><dd><?= h(role_labels()[$me['role']] ?? $me['role']) ?></dd>
    </dl>
    <p class="hint">ต้องการแก้ไขชื่อ ตำแหน่ง หรือสังกัด แจ้งผู้ดูแลระบบ</p>
  </section>
  <form method="post" class="card card-pad">
    <?= csrf_field() ?>
    <h2 class="h2">ตั้งรหัสผ่านใหม่</h2>
    <?php if ((int) $me['must_change_password']): ?><p class="flash flash-warn">บัญชีนี้ใช้รหัสผ่านชั่วคราว กรุณาตั้งรหัสใหม่ที่จำได้เอง</p><?php endif; ?>
    <label class="field"><span>รหัสผ่านปัจจุบัน</span><input class="input" type="password" name="current" required autocomplete="current-password"></label>
    <label class="field"><span>รหัสผ่านใหม่ (อย่างน้อย 8 ตัวอักษร)</span><input class="input" type="password" name="new" minlength="8" required autocomplete="new-password"></label>
    <label class="field"><span>ยืนยันรหัสผ่านใหม่</span><input class="input" type="password" name="confirm" minlength="8" required autocomplete="new-password"></label>
    <button class="btn btn-primary" type="submit">บันทึกรหัสผ่าน</button>
  </form>
</div>
<?php
layout_end();
