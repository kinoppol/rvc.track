<?php
declare(strict_types=1);

/*
 * rvc.track installer — safe to run again.
 *  - First run: check → database → migrate → admin → done
 *  - Re-run on an installed system requires an admin login (or the file config/reinstall.allow
 *    when the database itself is unreachable). Existing data is never dropped: only pending
 *    migrations run, and the admin step can add an admin or reset a password.
 */

require __DIR__ . '/src/bootstrap.php';
require_once __DIR__ . '/src/migrator.php';

session_boot();
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');

const STEPS = ['check' => 'ตรวจความพร้อม', 'database' => 'ฐานข้อมูล', 'migrate' => 'สร้างตาราง', 'admin' => 'ผู้ดูแลระบบ', 'done' => 'เสร็จสิ้น'];
const PHP_MIN = '8.2.0';
const PHP_RECOMMENDED = '8.4.0';

$S = &$_SESSION['installer'];
$S ??= ['step' => 'check', 'auth' => false];
$errors = [];
$notices = [];

$installed = app_is_installed();
$existingCfg = is_file(CONFIG_FILE) ? (require CONFIG_FILE) : null;

/* ---------------- helpers ---------------- */

function ok_row(string $label, string $state, string $detail = ''): array
{
    return ['label' => $label, 'state' => $state, 'detail' => $detail]; // state: ok | warn | fail
}

function writable_dir(string $dir): bool
{
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    if (!is_dir($dir) || !is_writable($dir)) {
        return false;
    }
    $probe = $dir . '/.write-test-' . bin2hex(random_bytes(4));
    $okw = @file_put_contents($probe, 'x') !== false;
    @unlink($probe);
    return $okw;
}

function requirement_checks(): array
{
    $rows = [];
    $v = PHP_VERSION;
    if (version_compare($v, PHP_MIN, '<')) {
        $rows[] = ok_row('PHP ' . PHP_MIN . ' ขึ้นไป', 'fail', "เครื่องนี้ใช้ {$v} — ต้องอัปเกรด (แนะนำ 8.4 ขึ้นไป)");
    } elseif (version_compare($v, PHP_RECOMMENDED, '<')) {
        $rows[] = ok_row('PHP ' . PHP_MIN . ' ขึ้นไป', 'warn', "ใช้ {$v} ได้ — แนะนำอัปเกรดเป็น PHP 8.4 ขึ้นไป เพื่อประสิทธิภาพและการรับแพตช์ความปลอดภัยที่ยาวกว่า");
    } else {
        $rows[] = ok_row('PHP ' . PHP_MIN . ' ขึ้นไป', 'ok', $v);
    }
    $required = [
        'pdo' => 'เชื่อมต่อฐานข้อมูล', 'pdo_mysql' => 'ไดรเวอร์ MariaDB/MySQL', 'mbstring' => 'ตัดคำ/นับอักษรภาษาไทย',
        'json' => 'เก็บคำตอบแบบตาราง', 'session' => 'ระบบเข้าสู่ระบบ', 'fileinfo' => 'ตรวจชนิดไฟล์หลักฐาน', 'openssl' => 'สุ่มรหัสผ่าน/โทเคน',
        'ctype' => 'ตรวจรูปแบบข้อมูล', 'filter' => 'ตรวจอีเมล/URL',
    ];
    foreach ($required as $ext => $why) {
        $rows[] = ok_row("ส่วนขยาย {$ext}", extension_loaded($ext) ? 'ok' : 'fail', $why . (extension_loaded($ext) ? '' : ' — เปิดใน php.ini: extension=' . $ext));
    }
    $optional = ['zip' => 'นำเข้าไฟล์ Excel ศธ.02 (.xlsx) — XAMPP: เปิด extension=zip ใน php.ini', 'xmlreader' => 'อ่านไฟล์ Excel ขนาดใหญ่แบบสตรีม', 'simplexml' => 'อ่านโครงสร้างไฟล์ Excel', 'intl' => 'จัดรูปแบบวันที่/ตัวเลขภาษาไทยขั้นสูง', 'gd' => 'ย่อรูปหลักฐานในรุ่นถัดไป'];
    foreach ($optional as $ext => $why) {
        $rows[] = ok_row("ส่วนขยาย {$ext} (แนะนำ)", extension_loaded($ext) ? 'ok' : 'warn', $why);
    }
    $rows[] = ok_row('อัปโหลดไฟล์ (file_uploads)', ini_get('file_uploads') ? 'ok' : 'fail', 'upload_max_filesize = ' . ini_get('upload_max_filesize') . ', post_max_size = ' . ini_get('post_max_size'));
    foreach (['config' => 'เขียนไฟล์ตั้งค่า config/config.php', 'storage' => 'โฟลเดอร์เก็บข้อมูล', 'storage/uploads' => 'เก็บไฟล์หลักฐาน', 'storage/logs' => 'บันทึกข้อผิดพลาด'] as $dir => $why) {
        $okw = writable_dir(APP_ROOT . '/' . $dir);
        $rows[] = ok_row("เขียนได้: /{$dir}", $okw ? 'ok' : 'fail', $why . ($okw ? '' : ' — ให้สิทธิ์เขียนแก่ผู้ใช้ของเว็บเซิร์ฟเวอร์ (Windows: Properties → Security, Linux: chown www-data)'));
    }
    foreach (['migrations', 'src', 'pages', 'assets'] as $dir) {
        $okr = is_dir(APP_ROOT . '/' . $dir) && is_readable(APP_ROOT . '/' . $dir);
        $rows[] = ok_row("อ่านได้: /{$dir}", $okr ? 'ok' : 'fail', $okr ? '' : 'ไฟล์ระบบไม่ครบ — คัดลอกโฟลเดอร์ใหม่ทั้งหมด');
    }
    foreach (['config/.htaccess', 'storage/.htaccess'] as $f) {
        $rows[] = ok_row("ป้องกันการเปิดตรง: /{$f}", is_file(APP_ROOT . '/' . $f) ? 'ok' : 'warn', is_file(APP_ROOT . '/' . $f) ? 'Apache จะปฏิเสธการเข้าถึงโฟลเดอร์นี้จากเว็บ' : 'ไม่พบไฟล์ — ไฟล์ตั้งค่า/หลักฐานอาจถูกเปิดจากเว็บได้ (ถ้าใช้ Nginx ให้ deny ในคอนฟิก)');
    }
    return $rows;
}

function has_fail(array $rows): bool
{
    foreach ($rows as $r) {
        if ($r['state'] === 'fail') {
            return true;
        }
    }
    return false;
}

function db_server_check(PDO $pdo): array
{
    $ver = (string) $pdo->query('SELECT VERSION()')->fetchColumn();
    $isMaria = stripos($ver, 'mariadb') !== false;
    preg_match('/^(\d+)\.(\d+)(?:\.(\d+))?/', $ver, $m);
    $num = sprintf('%d.%d.%d', $m[1] ?? 0, $m[2] ?? 0, $m[3] ?? 0);
    if ($isMaria) {
        if (version_compare($num, '10.0.0', '<')) {
            return ['fail', "MariaDB {$num} — ต้องใช้ 10.0 ขึ้นไป"];
        }
        if (version_compare($num, '10.6.0', '<')) {
            return ['warn', "MariaDB {$num} ใช้ได้ — แนะนำ 10.6 LTS ขึ้นไป"];
        }
        return ['ok', "MariaDB {$num}"];
    }
    if (version_compare($num, '5.7.0', '<')) {
        return ['fail', "MySQL {$num} — ต้องใช้ MariaDB 10+ (หรือ MySQL 5.7+)"];
    }
    return ['warn', "MySQL {$num} — ระบบออกแบบและทดสอบกับ MariaDB 10+ แต่ใช้ MySQL ได้"];
}

function write_config(array $db, string $appKey): void
{
    $cfg = ['db' => $db, 'app' => ['key' => $appKey, 'timezone' => 'Asia/Bangkok', 'installed_at' => date('c')]];
    $php = "<?php\n// สร้างโดย install.php เมื่อ " . date('Y-m-d H:i:s') . " — อย่าเผยแพร่ไฟล์นี้\nreturn " . var_export($cfg, true) . ";\n";
    $tmp = CONFIG_FILE . '.tmp';
    if (file_put_contents($tmp, $php, LOCK_EX) === false || !rename($tmp, CONFIG_FILE)) {
        throw new RuntimeException('เขียน config/config.php ไม่ได้ — ตรวจสิทธิ์โฟลเดอร์ /config');
    }
    @chmod(CONFIG_FILE, 0640);
    if (function_exists('opcache_invalidate')) {
        @opcache_invalidate(CONFIG_FILE, true);
    }
}

function installer_pdo(): PDO
{
    $cfg = $_SESSION['installer']['db'] ?? null;
    if (!$cfg) {
        throw new RuntimeException('ยังไม่ได้ตั้งค่าฐานข้อมูล');
    }
    return db_connect($cfg, true);
}

/* ---------------- re-run guard ---------------- */

if ($installed && empty($S['auth'])) {
    try {
        $u = current_user();
        if ($u && $u['role'] === 'admin') {
            $S['auth'] = true;
        }
    } catch (Throwable $e) {
        // DB unreachable with current config — fall through
    }
    if (empty($S['auth']) && is_file(APP_ROOT . '/config/reinstall.allow')) {
        $S['auth'] = true;
        $notices[] = 'เข้าโหมดซ่อมแซมด้วยไฟล์ config/reinstall.allow — ลบไฟล์นี้หลังติดตั้งเสร็จ';
    }
}

if (is_post() && !csrf_verify()) {
    $errors[] = 'แบบฟอร์มหมดอายุ ลองอีกครั้ง';
} elseif (is_post()) {
    $do = (string) ($_POST['do'] ?? '');

    if ($do === 'auth' && $installed) {
        try {
            $pdo = db_connect($existingCfg['db'], true);
            $st = $pdo->prepare("SELECT * FROM users WHERE username = ? AND role = 'admin' AND is_active = 1");
            $st->execute([trim((string) ($_POST['username'] ?? ''))]);
            $row = $st->fetch();
            if ($row && password_verify((string) ($_POST['password'] ?? ''), $row['password_hash'])) {
                $S['auth'] = true;
                session_regenerate_id(true);
            } else {
                $errors[] = 'ชื่อผู้ใช้หรือรหัสผ่านผู้ดูแลระบบไม่ถูกต้อง';
            }
        } catch (Throwable $e) {
            $errors[] = 'เชื่อมต่อฐานข้อมูลเดิมไม่ได้ (' . $e->getMessage() . ') — สร้างไฟล์ว่างชื่อ config/reinstall.allow บนเครื่องเซิร์ฟเวอร์ แล้วรีเฟรชหน้านี้เพื่อเข้าโหมดซ่อมแซม';
        }
    } elseif ($installed && empty($S['auth'])) {
        $errors[] = 'ต้องยืนยันตัวตนผู้ดูแลระบบก่อน';
    } elseif ($do === 'check') {
        $S['step'] = has_fail(requirement_checks()) ? 'check' : 'database';
        if ($S['step'] === 'check') {
            $errors[] = 'ยังมีรายการที่ไม่ผ่าน (สีแดง) แก้ไขแล้วกดตรวจอีกครั้ง';
        }
    } elseif ($do === 'database') {
        $db = [
            'host' => trim((string) ($_POST['host'] ?? '127.0.0.1')) ?: '127.0.0.1',
            'port' => (string) max(1, (int) ($_POST['port'] ?? 3306)),
            'name' => trim((string) ($_POST['name'] ?? '')),
            'user' => trim((string) ($_POST['user'] ?? '')),
            'pass' => (string) ($_POST['pass'] ?? ''),
        ];
        if ($db['pass'] === '' && !empty($_POST['keep_pass']) && $existingCfg) {
            $db['pass'] = (string) $existingCfg['db']['pass'];
        }
        if (!preg_match('/^[A-Za-z0-9_]{1,64}$/', $db['name']) || $db['user'] === '') {
            $errors[] = 'ชื่อฐานข้อมูลใช้ได้เฉพาะ A-Z a-z 0-9 _ และต้องระบุผู้ใช้';
        } else {
            try {
                $pdo = db_connect($db, false);
                [$state, $msg] = db_server_check($pdo);
                if ($state === 'fail') {
                    throw new RuntimeException($msg);
                }
                $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$db['name']}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
                $pdo = db_connect($db, true);
                $pdo->exec('CREATE TABLE IF NOT EXISTS _rvc_probe (id INT) ENGINE=InnoDB');
                $pdo->exec('DROP TABLE _rvc_probe');
                $S['db'] = $db;
                $S['db_msg'] = $msg . ($state === 'warn' ? ' (คำแนะนำ)' : '');
                write_config($db, $existingCfg['app']['key'] ?? bin2hex(random_bytes(32)));
                $S['step'] = 'migrate';
            } catch (Throwable $e) {
                $errors[] = 'เชื่อมต่อ/เตรียมฐานข้อมูลไม่สำเร็จ: ' . $e->getMessage();
                $S['step'] = 'database';
            }
        }
    } elseif ($do === 'migrate') {
        try {
            $m = new Migrator(installer_pdo(), APP_ROOT . '/migrations');
            $ran = $m->migrate();
            $S['migrated'] = $ran;
            $S['step'] = 'admin';
        } catch (Throwable $e) {
            $errors[] = $e->getMessage();
        }
    } elseif ($do === 'admin') {
        try {
            $pdo = installer_pdo();
            $skip = !empty($_POST['skip']);
            $set = $pdo->prepare('INSERT INTO settings (`key`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)');
            foreach (['college_name', 'app_name'] as $k) {
                $v = trim((string) ($_POST[$k] ?? ''));
                if ($v !== '') {
                    $set->execute([$k, mb_substr($v, 0, 191)]);
                }
            }
            if (!$skip) {
                $username = strtolower(trim((string) ($_POST['username'] ?? '')));
                $fullName = trim((string) ($_POST['full_name'] ?? ''));
                $pw = (string) ($_POST['password'] ?? '');
                if (!preg_match('/^[a-z0-9._\-]{3,64}$/', $username)) {
                    throw new RuntimeException('ชื่อผู้ใช้ต้องเป็น a-z 0-9 . _ - ยาว 3–64 ตัว');
                }
                if (mb_strlen($pw) < 10 || !preg_match('/[A-Za-z]/', $pw) || !preg_match('/\d/', $pw)) {
                    throw new RuntimeException('รหัสผ่านผู้ดูแลต้องยาวอย่างน้อย 10 ตัว มีทั้งตัวอักษรและตัวเลข');
                }
                if ($pw !== (string) ($_POST['password2'] ?? '')) {
                    throw new RuntimeException('ยืนยันรหัสผ่านไม่ตรงกัน');
                }
                $st = $pdo->prepare("INSERT INTO users (username, password_hash, full_name, role, position, must_change_password, is_active)
                    VALUES (?, ?, ?, 'admin', ?, 0, 1)
                    ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash), full_name = VALUES(full_name), role = 'admin', is_active = 1, failed_logins = 0, locked_until = NULL");
                $st->execute([$username, password_hash($pw, PASSWORD_DEFAULT), $fullName !== '' ? $fullName : 'ผู้ดูแลระบบ', 'ผู้ดูแลระบบ']);
                $S['admin_user'] = $username;
            } elseif (!(int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin' AND is_active = 1")->fetchColumn()) {
                throw new RuntimeException('ยังไม่มีผู้ดูแลระบบ ต้องสร้างอย่างน้อย 1 บัญชี');
            }
            if (!empty($_POST['sample'])) {
                require_once __DIR__ . '/src/samples.php';
                $uid = $pdo->query("SELECT id FROM users WHERE role = 'admin' ORDER BY id LIMIT 1")->fetchColumn();
                create_sample_request($uid ? (int) $uid : null);
            }
            if (file_put_contents(INSTALL_LOCK, date('c') . ' v' . APP_VERSION) === false) {
                throw new RuntimeException('เขียน config/install.lock ไม่ได้');
            }
            @unlink(APP_ROOT . '/config/reinstall.allow');
            $S['auth'] = true; // this session just finished the install
            $S['step'] = 'done';
        } catch (Throwable $e) {
            $errors[] = $e->getMessage();
        }
    } elseif ($do === 'goto') {
        $to = (string) ($_POST['to'] ?? '');
        $order = array_keys(STEPS);
        // only allow going back, or forward to a step whose prerequisites exist
        if (isset(STEPS[$to]) && (array_search($to, $order, true) <= array_search($S['step'], $order, true) || ($to === 'migrate' && !empty($S['db'])))) {
            $S['step'] = $to;
        }
    } elseif ($do === 'restart') {
        $S = ['step' => 'check', 'auth' => $S['auth'] ?? false];
    }
    if (!$errors) {
        header('Location: install.php');
        exit;
    }
}

$step = $S['step'] ?? 'check';
if ($installed && empty($S['auth'])) {
    $step = 'auth';
}
if (in_array($step, ['migrate', 'admin'], true) && empty($S['db'])) {
    $step = 'database';
}

/* ---------------- view ---------------- */
$order = array_keys(STEPS);
$cur = array_search($step, $order, true);
?><!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>ติดตั้ง rvc.track</title>
<link rel="stylesheet" href="<?= asset('css/fonts.css') ?>">
<link rel="stylesheet" href="<?= asset('css/app.css') ?>">
</head>
<body class="page-install">
<main class="install">
  <header class="install-head">
    <span class="brand"><span class="brand-mark" aria-hidden="true"><i></i><i></i><i></i></span><span class="brand-text"><b>rvc.track</b><small>ตัวติดตั้ง · v<?= APP_VERSION ?></small></span></span>
    <?php if ($installed): ?><span class="chip chip-req-open">ติดตั้งแล้ว — โหมดติดตั้งซ้ำ</span><?php endif; ?>
  </header>

  <?php if ($step !== 'auth'): ?>
  <ol class="steps">
    <?php foreach (STEPS as $k => $label): $i = array_search($k, $order, true); ?>
      <li class="<?= $i < $cur ? 'done' : ($i === $cur ? 'on' : '') ?>"><b><?= thai_digits($i + 1) ?></b><?= h($label) ?></li>
    <?php endforeach; ?>
  </ol>
  <?php endif; ?>

  <?php foreach ($errors as $e): ?><div class="flash flash-error"><?= h($e) ?></div><?php endforeach; ?>
  <?php foreach ($notices as $n): ?><div class="flash flash-info"><?= h($n) ?></div><?php endforeach; ?>

  <section class="card card-pad install-card">
  <?php if ($step === 'auth'): ?>
    <h1 class="h1">ระบบติดตั้งไว้แล้ว</h1>
    <p>การติดตั้งซ้ำจะ<b>ไม่ลบข้อมูลเดิม</b>: ตรวจความพร้อมใหม่ ปรับตั้งค่าฐานข้อมูล รัน migration ที่ค้าง และเพิ่ม/รีเซ็ตบัญชีผู้ดูแลได้ ต้องยืนยันตัวตนผู้ดูแลระบบก่อน</p>
    <form method="post" class="form-grid">
      <?= csrf_field() ?><input type="hidden" name="do" value="auth">
      <label class="field"><span>ชื่อผู้ใช้ผู้ดูแล</span><input class="input" name="username" required autocomplete="username"></label>
      <label class="field"><span>รหัสผ่าน</span><input class="input" type="password" name="password" required autocomplete="current-password"></label>
      <div class="span-2 btn-row"><button class="btn btn-primary">ยืนยันและเข้าสู่ตัวติดตั้ง</button><a class="btn btn-ghost" href="index.php">กลับเข้าระบบ</a></div>
    </form>
    <p class="hint">ลืมรหัสผ่านหรือฐานข้อมูลเชื่อมต่อไม่ได้: สร้างไฟล์ว่าง <code>config/reinstall.allow</code> บนเครื่องเซิร์ฟเวอร์ แล้วรีเฟรชหน้านี้</p>

  <?php elseif ($step === 'check'): $rows = requirement_checks(); ?>
    <h1 class="h1">ตรวจความพร้อมของเครื่อง</h1>
    <p>ต้องการ <b>PHP 8.2 ขึ้นไป (แนะนำ 8.4 ขึ้นไป)</b> และ <b>MariaDB 10 ขึ้นไป</b> (แนะนำ 10.6 LTS+) — XAMPP รุ่นปัจจุบันมีให้ครบ</p>
    <ul class="reqs">
      <?php foreach ($rows as $r): ?>
        <li class="req-<?= $r['state'] ?>"><i><?= ['ok' => '✓', 'warn' => '!', 'fail' => '×'][$r['state']] ?></i><b><?= h($r['label']) ?></b><span><?= h($r['detail']) ?></span></li>
      <?php endforeach; ?>
    </ul>
    <form method="post" class="btn-row"><?= csrf_field() ?><input type="hidden" name="do" value="check">
      <button class="btn btn-primary" <?= has_fail($rows) ? 'disabled' : '' ?>>ถัดไป: ตั้งค่าฐานข้อมูล →</button>
      <a class="btn btn-ghost" href="install.php">ตรวจอีกครั้ง</a>
    </form>

  <?php elseif ($step === 'database'): $d = $S['db'] ?? ($existingCfg['db'] ?? ['host' => '127.0.0.1', 'port' => '3306', 'name' => 'rvc_track', 'user' => 'root', 'pass' => '']); ?>
    <h1 class="h1">เชื่อมต่อฐานข้อมูล MariaDB</h1>
    <p>ถ้ายังไม่มีฐานข้อมูล ระบบจะสร้างให้ (ผู้ใช้ต้องมีสิทธิ์ CREATE) — แนะนำให้สร้างผู้ใช้ฐานข้อมูลแยกสำหรับระบบนี้ ไม่ใช้ root บนเครื่องจริง</p>
    <form method="post" class="form-grid">
      <?= csrf_field() ?><input type="hidden" name="do" value="database">
      <label class="field"><span>Host</span><input class="input" name="host" value="<?= h($d['host']) ?>" required></label>
      <label class="field"><span>Port</span><input class="input" type="number" name="port" value="<?= h($d['port']) ?>" required></label>
      <label class="field"><span>ชื่อฐานข้อมูล</span><input class="input mono" name="name" value="<?= h($d['name']) ?>" required pattern="[A-Za-z0-9_]+"></label>
      <label class="field"><span>ผู้ใช้</span><input class="input" name="user" value="<?= h($d['user']) ?>" required autocomplete="off"></label>
      <label class="field span-2"><span>รหัสผ่าน</span><input class="input" type="password" name="pass" value="" autocomplete="new-password" placeholder="<?= $existingCfg ? 'เว้นว่างเพื่อใช้รหัสเดิม' : 'XAMPP ค่าเริ่มต้นของ root คือว่าง' ?>"></label>
      <?php if ($existingCfg): ?><label class="check span-2"><input type="checkbox" name="keep_pass" value="1" checked> ถ้าช่องรหัสผ่านว่าง ให้ใช้รหัสผ่านเดิมจาก config</label><?php endif; ?>
      <div class="span-2 btn-row"><button class="btn btn-primary">ทดสอบและบันทึก →</button></div>
    </form>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="goto"><input type="hidden" name="to" value="check"><button class="link-btn">← กลับไปตรวจความพร้อม</button></form>

  <?php elseif ($step === 'migrate'):
      $m = new Migrator(installer_pdo(), APP_ROOT . '/migrations');
      $status = $m->status();
      $pending = array_filter($status, static fn ($r) => $r['status'] === 'pending'); ?>
    <h1 class="h1">สร้าง / ปรับปรุงตาราง</h1>
    <p class="muted">เชื่อมต่อสำเร็จ: <?= h($S['db_msg'] ?? '') ?> · ฐานข้อมูล <code><?= h($S['db']['name']) ?></code></p>
    <p><?= $pending ? 'จะรัน migration ที่ยังไม่เคยรัน ' . count($pending) . ' รายการ ตารางและข้อมูลเดิมจะไม่ถูกลบ' : 'โครงสร้างฐานข้อมูลเป็นรุ่นล่าสุดแล้ว' ?></p>
    <ul class="reqs reqs-compact">
      <?php foreach ($status as $r): ?>
        <li class="req-<?= $r['status'] === 'applied' ? 'ok' : 'warn' ?>"><i><?= $r['status'] === 'applied' ? '✓' : '+' ?></i><b><?= h($r['migration']) ?></b><span><?= h($r['description']) ?></span></li>
      <?php endforeach; ?>
    </ul>
    <form method="post" class="btn-row"><?= csrf_field() ?><input type="hidden" name="do" value="migrate">
      <button class="btn btn-primary"><?= $pending ? 'รัน migration แล้วไปต่อ →' : 'ไปต่อ →' ?></button></form>

  <?php elseif ($step === 'admin'):
      $pdo = installer_pdo();
      $admins = $pdo->query("SELECT username, full_name, last_login_at FROM users WHERE role = 'admin' AND is_active = 1 ORDER BY id")->fetchAll();
      $setting = static fn (string $k, string $d) => (string) ($pdo->query('SELECT `value` FROM settings WHERE `key` = ' . $pdo->quote($k))->fetchColumn() ?: $d);
      $hasSample = (int) $pdo->query("SELECT COUNT(*) FROM requests WHERE round_label = 'ตัวอย่าง'")->fetchColumn(); ?>
    <h1 class="h1">ตั้งค่าสถานศึกษาและบัญชีผู้ดูแลระบบ</h1>
    <?php if (!empty($S['migrated'])): ?><p class="muted">รัน migration แล้ว <?= count($S['migrated']) ?> รายการ</p><?php endif; ?>
    <form method="post" class="form-grid">
      <?= csrf_field() ?><input type="hidden" name="do" value="admin">
      <label class="field span-2"><span>ชื่อสถานศึกษา</span><input class="input" name="college_name" value="<?= h($setting('college_name', 'วิทยาลัยอาชีวศึกษาร้อยเอ็ด')) ?>"></label>
      <label class="field span-2"><span>ชื่อระบบ</span><input class="input" name="app_name" value="<?= h($setting('app_name', 'rvc.track')) ?>"></label>
      <?php if ($admins): ?>
        <div class="span-2 callout callout-info">มีผู้ดูแลระบบอยู่แล้ว: <?= h(implode(', ', array_map(static fn ($a) => $a['full_name'] . ' (' . $a['username'] . ')', $admins))) ?>
          <label class="check"><input type="checkbox" name="skip" value="1" checked data-toggle-target="#adminfields"> ใช้บัญชีเดิม ไม่ต้องสร้าง/รีเซ็ต</label></div>
      <?php endif; ?>
      <div id="adminfields" class="span-2 form-grid" <?= $admins ? 'hidden' : '' ?>>
        <label class="field span-2"><span>ชื่อ-สกุลผู้ดูแล</span><input class="input" name="full_name" placeholder="เช่น นายนพพล อินศร"></label>
        <label class="field"><span>ชื่อผู้ใช้ (a-z 0-9)</span><input class="input mono" name="username" value="admin" autocomplete="off"></label>
        <span class="field hint">ถ้าตั้งชื่อซ้ำกับบัญชีเดิม จะเป็นการรีเซ็ตรหัสผ่านของบัญชีนั้น</span>
        <label class="field"><span>รหัสผ่าน (≥ 10 ตัว มีตัวอักษรและตัวเลข)</span><input class="input" type="password" name="password" autocomplete="new-password" minlength="10"></label>
        <label class="field"><span>ยืนยันรหัสผ่าน</span><input class="input" type="password" name="password2" autocomplete="new-password" minlength="10"></label>
      </div>
      <?php if (!$hasSample): ?><label class="check span-2"><input type="checkbox" name="sample" value="1" <?= $installed ? '' : 'checked' ?>> สร้างคำขอตัวอย่าง “แบบสำรวจครุภัณฑ์คอมพิวเตอร์” เพื่อศึกษาวิธีใช้</label><?php endif; ?>
      <div class="span-2 btn-row"><button class="btn btn-primary">บันทึกและเสร็จสิ้น →</button></div>
    </form>

  <?php elseif ($step === 'done'): ?>
    <h1 class="h1">ติดตั้งเรียบร้อย</h1>
    <ul class="reqs">
      <li class="req-ok"><i>✓</i><b>ฐานข้อมูล</b><span><?= h($S['db']['name'] ?? '') ?> · <?= h($S['db_msg'] ?? '') ?></span></li>
      <li class="req-ok"><i>✓</i><b>ไฟล์ตั้งค่า</b><span>config/config.php และ config/install.lock</span></li>
      <?php if (!empty($S['admin_user'])): ?><li class="req-ok"><i>✓</i><b>ผู้ดูแลระบบ</b><span><?= h($S['admin_user']) ?></span></li><?php endif; ?>
      <?php if (PHP_VERSION_ID < 80400): ?><li class="req-warn"><i>!</i><b>แนะนำ</b><span>อัปเกรด PHP เป็น 8.4 ขึ้นไปเมื่อสะดวก</span></li><?php endif; ?>
      <li class="req-warn"><i>!</i><b>ความปลอดภัย</b><span>บนเครื่องที่เปิดให้ใช้จริง ควรเปลี่ยนชื่อหรือย้าย install.php ออก หรือจำกัดการเข้าถึงด้วย .htaccess — ตัวติดตั้งจะขอรหัสผู้ดูแลทุกครั้งอยู่แล้ว</span></li>
    </ul>
    <div class="btn-row"><a class="btn btn-primary" href="index.php?r=login">เข้าสู่ระบบ →</a>
      <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="do" value="restart"><button class="btn btn-ghost">เริ่มตัวติดตั้งใหม่</button></form></div>
  <?php endif; ?>
  </section>
  <footer class="install-foot">rvc.track · ระบบรวบรวมข้อมูลงานติดตามและประเมินผลการอาชีวศึกษา</footer>
</main>
<script src="<?= asset('js/app.js') ?>"></script>
</body>
</html>
