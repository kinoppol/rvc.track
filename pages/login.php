<?php
declare(strict_types=1);

if (current_user()) {
    redirect('home');
}

$mode = login_mode();
$adminDoor = $mode === 'sso' && (input('admin') === '1' || (string) ($_POST['admin'] ?? '') === '1');
$showPassword = $mode !== 'sso' || $adminDoor;
$error = '';
$username = '';
if (is_post() && $showPassword) {
    $username = (string) input('username');
    $result = attempt_login($username, (string) ($_POST['password'] ?? ''));
    if (is_array($result)) {
        audit('auth.login', 'user', (int) $result['id']);
        $next = $_SESSION['after_login'] ?? '';
        if ((int) $result['must_change_password'] === 1) {
            $_SESSION['after_password'] = $next; // continue there once the temporary password is replaced
            $next = '';
        }
        unset($_SESSION['after_login']);
        if (is_string($next) && preg_match('#index\.php\?r=[a-z_]+#', $next)) {
            header('Location: ' . substr($next, strpos($next, 'index.php')));
            exit;
        }
        redirect('home');
    }
    $error = $result;
    audit('auth.fail', 'user', null, ['username' => mb_substr($username, 0, 64)]);
}

layout_start('เข้าสู่ระบบ', '', ['body_class' => 'page-login']);
?>
<div class="login">
  <section class="login-cover">
    <div class="login-cover-inner">
      <div class="kicker"><?= h(setting('owner_unit', 'งานติดตามและประเมินผลการอาชีวศึกษา')) ?></div>
      <h1>เก็บละเอียด<br>ส่งเป็นยอดรวม<br><span>ย้อนดูได้ทุกตัวเลข</span></h1>
      <p>ระบบรวบรวมข้อมูลจากบุคลากรรายบุคคล พร้อมหลักฐาน ก่อนสรุปเป็นตัวเลขตามแบบที่ สอศ. ขอ — ใครต้องทำอะไร ส่งแล้วหรือยัง และตัวเลขที่ส่งไปมาจากไหน ดูได้ในที่เดียว</p>
      <ol class="login-steps">
        <li><b>๑</b> งานติดตามฯ สร้างคำขอข้อมูลตามที่ สอศ. ขอ</li>
        <li><b>๒</b> มอบหมายให้บุคลากรเป็นรายคน พร้อมกำหนดส่ง</li>
        <li><b>๓</b> แต่ละคนกรอกรายละเอียดและแนบหลักฐาน</li>
        <li><b>๔</b> ระบบรวมยอดเป็นคำตอบพร้อมคัดลอกไปกรอกระบบ สอศ.</li>
      </ol>
    </div>
    <div class="login-foot"><?= h(college_name()) ?></div>
  </section>
  <section class="login-form">
    <form method="post" class="card card-pad" autocomplete="on">
      <?= csrf_field() ?>
      <div class="brand brand-lg"><span class="brand-mark" aria-hidden="true"><i></i><i></i><i></i></span><span class="brand-text"><b><?= h(app_name()) ?></b><small>เข้าสู่ระบบด้วยบัญชีที่ได้รับจากงานติดตามฯ</small></span></div>
      <?php
      $linkReq = null;
      if (preg_match('/[?&]r=answer&t=([A-Za-z0-9_\-]{8,32})/', (string) ($_SESSION['after_login'] ?? ''), $lm)) {
          try { $linkReq = q_one('SELECT code, title FROM requests WHERE share_token = ?', [$lm[1]]); } catch (Throwable $e) { $linkReq = null; }
      }
      if ($linkReq): ?>
        <div class="login-target"><?= icon('pen', 16) ?><div><small>เข้าสู่ระบบเพื่อตอบแบบฟอร์ม</small><b><?= h($linkReq['title']) ?></b></div></div>
      <?php endif; ?>
      <?php if ($error): ?><div class="flash flash-error"><?= h($error) ?></div><?php endif; ?>
      <?php if ($adminDoor): ?>
        <div class="admin-door"><?= icon('key', 16) ?><div><b>ทางเข้าสำหรับผู้ดูแลระบบ</b><small>ใช้เมื่อ RVC-ONE มีปัญหา — รับเฉพาะบัญชีผู้ดูแลระบบ</small></div></div>
      <?php endif; ?>
      <?php if ($mode !== 'password' && !$adminDoor): ?>
        <a class="btn btn-block btn-sso<?= $mode === 'sso' ? ' btn-sso-main' : '' ?>" href="auth/start.php"><span class="sso-mark" aria-hidden="true">R1</span> ลงชื่อเข้าใช้ผ่านระบบ RVC-ONE</a>
        <?php if ($mode === 'both'): ?><div class="or-sep"><span>หรือใช้ชื่อผู้ใช้ของระบบนี้</span></div><?php endif; ?>
      <?php endif; ?>
      <?php if ($showPassword): ?>
        <?php if ($adminDoor): ?><input type="hidden" name="admin" value="1"><?php endif; ?>
        <label class="field"><span>ชื่อผู้ใช้</span><input class="input" name="username" value="<?= h($username) ?>" required <?= $mode === 'both' ? '' : 'autofocus' ?> autocomplete="username"></label>
        <label class="field"><span>รหัสผ่าน</span><input class="input" type="password" name="password" required autocomplete="current-password"></label>
        <button class="btn <?= $mode === 'both' ? '' : 'btn-primary ' ?>btn-block" type="submit">เข้าสู่ระบบ</button>
      <?php endif; ?>
      <?php if ($mode === 'sso' && !$adminDoor): ?>
        <p class="hint">ใช้บัญชี RVC-ONE ของวิทยาลัย (รหัสผ่าน + OTP) · <a class="admin-link" href="<?= h(url('login', ['admin' => 1])) ?>">ผู้ดูแลระบบเข้าด้วยรหัสผ่าน</a></p>
      <?php elseif ($adminDoor): ?>
        <p class="hint"><a href="<?= h(url('login')) ?>">← กลับไปเข้าสู่ระบบผ่าน RVC-ONE</a></p>
      <?php else: ?>
        <p class="hint">ลืมรหัสผ่าน? ติดต่อผู้ดูแลระบบเพื่อตั้งรหัสใหม่</p>
      <?php endif; ?>
      <p class="hint login-public"><a href="<?= h(url('public')) ?>"><?= icon('chart', 15) ?> ดูผลการรวบรวมข้อมูลที่เผยแพร่ (ไม่ต้องเข้าสู่ระบบ)</a></p>
    </form>
  </section>
</div>
<?php
layout_end();
