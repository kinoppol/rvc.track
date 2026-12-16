<?php
declare(strict_types=1);

$me = require_role('admin');
$depts = q_all('SELECT d.id, d.name, p.name AS parent FROM departments d LEFT JOIN departments p ON p.id = d.parent_id ORDER BY COALESCE(p.sort_order, d.sort_order), COALESCE(p.name, d.name), d.parent_id IS NOT NULL, d.sort_order, d.name');
$deptByName = array_column($depts, 'id', 'name');
$created = [];

if (is_post()) {
    $action = (string) input('action');

    if ($action === 'save') {
        $uid = input_int('user_id');
        $d = [
            'username' => strtolower(trim((string) input('username'))),
            'full_name' => trim((string) input('full_name')),
            'position' => (string) input('position') ?: null,
            'department_id' => input_int('department_id') ?: null,
            'role' => array_key_exists((string) input('role'), role_labels()) ? (string) input('role') : 'staff',
            'email' => filter_var((string) input('email'), FILTER_VALIDATE_EMAIL) ?: null,
            'phone' => (string) input('phone') ?: null,
            'is_active' => input('is_active') ? 1 : 0,
        ];
        if (!preg_match('/^[a-z0-9._\-]{3,64}$/', $d['username']) || $d['full_name'] === '') {
            flash('error', 'ชื่อผู้ใช้ต้องเป็น a-z 0-9 . _ - อย่างน้อย 3 ตัว และต้องมีชื่อ-สกุล');
            redirect('users', $uid ? ['edit' => $uid] : []);
        }
        if (q_val('SELECT 1 FROM users WHERE username = ? AND id <> ?', [$d['username'], $uid])) {
            flash('error', 'ชื่อผู้ใช้ ' . $d['username'] . ' มีอยู่แล้ว');
            redirect('users', $uid ? ['edit' => $uid] : []);
        }
        if ($uid === (int) $me['id'] && ($d['role'] !== 'admin' || !$d['is_active'])) {
            flash('error', 'ไม่สามารถลดสิทธิ์หรือปิดบัญชีของตัวเองได้');
            redirect('users', ['edit' => $uid]);
        }
        if ($uid) {
            $sets = implode(', ', array_map(static fn ($k) => "$k = ?", array_keys($d)));
            q("UPDATE users SET $sets WHERE id = ?", [...array_values($d), $uid]);
            audit('user.update', 'user', $uid);
            flash('ok', 'บันทึกข้อมูล ' . $d['full_name'] . ' แล้ว');
        } else {
            $pw = random_password();
            $d['password_hash'] = password_hash($pw, PASSWORD_DEFAULT);
            $d['must_change_password'] = 1;
            q('INSERT INTO users (' . implode(',', array_keys($d)) . ') VALUES (' . implode(',', array_fill(0, count($d), '?')) . ')', array_values($d));
            audit('user.create', 'user', (int) db()->lastInsertId());
            $_SESSION['created_pw'] = [[$d['username'], $d['full_name'], $pw]];
        }
        redirect('users');
    }

    if ($action === 'bulk') {
        $out = [];
        $errs = [];
        foreach (lines((string) input('bulk')) as $ln => $line) {
            $p = array_map('trim', str_getcsv(str_replace("\t", ',', $line)));
            [$un, $fn, $pos, $dept, $role] = array_pad($p, 5, '');
            $un = strtolower($un);
            if (!preg_match('/^[a-z0-9._\-]{3,64}$/', $un) || $fn === '') {
                $errs[] = 'บรรทัด ' . ($ln + 1) . ': ข้อมูลไม่ครบหรือชื่อผู้ใช้ไม่ถูกต้อง';
                continue;
            }
            if (q_val('SELECT 1 FROM users WHERE username = ?', [$un])) {
                $errs[] = 'บรรทัด ' . ($ln + 1) . ": {$un} มีอยู่แล้ว";
                continue;
            }
            $deptId = $dept !== '' ? ($deptByName[$dept] ?? null) : null;
            if ($dept !== '' && !$deptId) {
                q('INSERT INTO departments (name, kind) VALUES (?, ?)', [$dept, 'unit']);
                $deptId = (int) db()->lastInsertId();
                $deptByName[$dept] = $deptId;
            }
            $pw = random_password();
            q('INSERT INTO users (username, password_hash, full_name, position, department_id, role, must_change_password) VALUES (?,?,?,?,?,?,1)', [
                $un, password_hash($pw, PASSWORD_DEFAULT), $fn, $pos ?: null, $deptId, array_key_exists($role, role_labels()) ? $role : 'staff',
            ]);
            $out[] = [$un, $fn, $pw];
        }
        audit('user.bulk_create', 'user', null, ['count' => count($out)]);
        foreach ($errs as $e) {
            flash('warn', $e);
        }
        $_SESSION['created_pw'] = $out;
        redirect('users');
    }

    $uid = input_int('user_id');
    if ($action === 'reset' && $uid) {
        $u = q_one('SELECT username, full_name FROM users WHERE id = ?', [$uid]);
        $pw = random_password();
        q('UPDATE users SET password_hash = ?, must_change_password = 1, failed_logins = 0, locked_until = NULL WHERE id = ?', [password_hash($pw, PASSWORD_DEFAULT), $uid]);
        audit('user.reset_password', 'user', $uid);
        $_SESSION['created_pw'] = [[$u['username'], $u['full_name'], $pw]];
        redirect('users');
    }
    redirect('users');
}

$created = $_SESSION['created_pw'] ?? [];
unset($_SESSION['created_pw']);
$editId = input_int('edit');
$edit = $editId ? q_one('SELECT * FROM users WHERE id = ?', [$editId]) : null;
$search = (string) input('q');
$params = [];
$sql = 'SELECT u.*, d.name AS dept, (SELECT COUNT(*) FROM assignments a WHERE a.user_id = u.id) AS tasks FROM users u LEFT JOIN departments d ON d.id = u.department_id';
$oaFilter = (string) input('oa');
$oaFilters = ['linked' => 'เชื่อมกับ RVC-ONE', 'suspended' => 'ถูกระงับตาม RVC-ONE', 'local' => 'บัญชีในระบบนี้อย่างเดียว'];
$conds = [];
if ($search !== '') {
    $conds[] = '(u.full_name LIKE ? OR u.username LIKE ? OR d.name LIKE ?)';
    $params = ["%$search%", "%$search%", "%$search%"];
}
if ($oaFilter === 'linked') {
    $conds[] = 'u.oa_user_id IS NOT NULL';
} elseif ($oaFilter === 'suspended') {
    $conds[] = 'u.oa_user_id IS NOT NULL AND u.is_active = 0';
} elseif ($oaFilter === 'local') {
    $conds[] = 'u.oa_user_id IS NULL';
}
if ($conds) {
    $sql .= ' WHERE ' . implode(' AND ', $conds);
}
$users = q_all($sql . ' ORDER BY u.is_active DESC, d.name, u.full_name', $params);

layout_start('ผู้ใช้งาน', 'users');
page_head('ผู้ใช้งาน', 'บุคลากรที่ได้รับมอบหมายให้ส่งข้อมูล', '<a class="btn btn-primary" href="#new">' . icon('plus', 16) . ' เพิ่มผู้ใช้</a>');

if ($created): ?>
  <section class="callout callout-info">
    <b>รหัสผ่านชั่วคราว — แสดงครั้งเดียว</b> คัดลอกแจกให้แต่ละคน ระบบจะบังคับให้ตั้งรหัสใหม่เมื่อเข้าครั้งแรก
    <?php $txt = implode("\n", array_map(static fn ($c) => "{$c[1]}\tผู้ใช้: {$c[0]}\tรหัสผ่าน: {$c[2]}", $created)); ?>
    <div class="copybox"><textarea class="input mono" rows="<?= min(10, count($created) + 1) ?>" readonly id="pwlist"><?= h($txt) ?></textarea><button class="btn btn-sm" type="button" data-copy="#pwlist"><?= icon('copy', 16) ?> คัดลอก</button></div>
  </section>
<?php endif; ?>

<form class="filters" method="get"><input type="hidden" name="r" value="users">
  <label class="search"><?= icon('search', 16) ?><input class="input" name="q" value="<?= h($search) ?>" placeholder="ค้นหาชื่อ ชื่อผู้ใช้ หรือสังกัด"></label><?php if (isset($oaFilters[$oaFilter])): ?><input type="hidden" name="oa" value="<?= h($oaFilter) ?>"><?php endif; ?><button class="btn">ค้นหา</button></form>
<?php if (isset($oaFilters[$oaFilter])): ?>
  <div class="filter-note"><?= icon('search', 16) ?><span>แสดงเฉพาะ: <?= h($oaFilters[$oaFilter]) ?> — <?= count($users) ?> คน</span><a class="link" href="<?= url('users') ?>">ดูทั้งหมด</a></div>
<?php endif; ?>

<div class="tbl-wrap">
<table class="grid">
  <thead><tr><th>ชื่อ-สกุล</th><th>ชื่อผู้ใช้</th><th>สังกัด</th><th>บทบาท</th><th class="n">งาน</th><th>เข้าใช้ล่าสุด</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($users as $u): ?>
    <tr class="<?= $u['is_active'] ? '' : 'row-off' ?>">
      <td><b><?= h($u['full_name']) ?></b><small class="block-sm"><?= h($u['position'] ?: '') ?></small></td>
      <td><code><?= h($u['username']) ?></code><?= $u['must_change_password'] ? ' <span class="chip chip-est">รหัสชั่วคราว</span>' : '' ?><?= !empty($u['oa_user_id']) ? ' <span class="chip chip-oa" title="RVC-ONE #' . (int) $u['oa_user_id'] . '">RVC-ONE</span>' : '' ?></td>
      <td><?= h($u['dept'] ?: ($u['oa_department'] ?? '') ?: '—') ?></td>
      <td><?= h(role_labels()[$u['role']] ?? $u['role']) ?><?= $u['is_active'] ? '' : ' · <b>ปิดใช้งาน</b>' ?></td>
      <td class="n"><?= (int) $u['tasks'] ?></td>
      <td><small><?= thai_date($u['last_login_at'], true) ?></small></td>
      <td class="actions">
        <a class="btn btn-sm btn-ghost" href="<?= url('users', ['edit' => $u['id']]) ?>#new">แก้ไข</a>
        <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>"><button class="btn btn-sm btn-ghost" name="action" value="reset" data-confirm="ตั้งรหัสผ่านชั่วคราวใหม่ให้ <?= h($u['full_name']) ?>?">รีเซ็ตรหัส</button></form>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>

<div class="cols cols-2" id="new">
  <form method="post" class="card card-pad form-grid">
    <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="user_id" value="<?= (int) ($edit['id'] ?? 0) ?>">
    <h2 class="h2 span-2"><?= $edit ? 'แก้ไข ' . h($edit['full_name']) : 'เพิ่มผู้ใช้ทีละคน' ?></h2>
    <label class="field"><span>ชื่อผู้ใช้ (a-z 0-9)</span><input class="input mono" name="username" value="<?= h($edit['username'] ?? '') ?>" required pattern="[a-zA-Z0-9._\-]{3,64}"></label>
    <label class="field"><span>ชื่อ-สกุล</span><input class="input" name="full_name" value="<?= h($edit['full_name'] ?? '') ?>" required></label>
    <label class="field"><span>ตำแหน่ง</span><input class="input" name="position" value="<?= h($edit['position'] ?? '') ?>" placeholder="ครู คศ.2 / หัวหน้างาน..."></label>
    <label class="field"><span>สังกัด</span><select class="input" name="department_id"><option value="">—</option><?php foreach ($depts as $d): ?><option value="<?= (int) $d['id'] ?>" <?= (int) ($edit['department_id'] ?? 0) === (int) $d['id'] ? 'selected' : '' ?>><?= $d['parent'] ? '— ' : '' ?><?= h($d['name']) ?></option><?php endforeach; ?></select></label>
    <label class="field"><span>บทบาท</span><select class="input" name="role"><?php foreach (role_labels() as $k => $v): ?><option value="<?= $k ?>" <?= ($edit['role'] ?? 'staff') === $k ? 'selected' : '' ?>><?= h($v) ?></option><?php endforeach; ?></select></label>
    <label class="field"><span>อีเมล</span><input class="input" type="email" name="email" value="<?= h($edit['email'] ?? '') ?>"></label>
    <label class="field"><span>โทรศัพท์</span><input class="input" name="phone" value="<?= h($edit['phone'] ?? '') ?>"></label>
    <label class="check"><input type="checkbox" name="is_active" value="1" <?= ($edit['is_active'] ?? 1) ? 'checked' : '' ?>> เปิดใช้งาน</label>
    <div class="span-2 btn-row"><button class="btn btn-primary" type="submit"><?= $edit ? 'บันทึก' : 'เพิ่มและสร้างรหัสชั่วคราว' ?></button><?php if ($edit): ?><a class="btn btn-ghost" href="<?= url('users') ?>">ยกเลิก</a><?php endif; ?></div>
  </form>
  <form method="post" class="card card-pad">
    <?= csrf_field() ?><input type="hidden" name="action" value="bulk">
    <h2 class="h2">เพิ่มหลายคนพร้อมกัน</h2>
    <p class="hint">วางจาก Excel ได้ บรรทัดละ 1 คน: <code>ชื่อผู้ใช้, ชื่อ-สกุล, ตำแหน่ง, สังกัด, บทบาท</code> — บทบาท: staff / coordinator / viewer / admin (เว้นว่าง = staff) สังกัดที่ยังไม่มีจะถูกสร้างให้</p>
    <textarea class="input mono" name="bulk" rows="8" placeholder="somchai.k, นายสมชาย ใจดี, ครู คศ.2, แผนกวิชาคอมพิวเตอร์ธุรกิจ, staff"></textarea>
    <button class="btn" type="submit">เพิ่มผู้ใช้</button>
  </form>
</div>
<?php
layout_end();
