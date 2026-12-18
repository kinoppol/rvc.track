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
    if ($action === 'impersonate' && $uid) {
        $ok = impersonate_start($uid);
        if ($ok !== true) {
            flash('error', $ok);
            redirect('users');
        }
        $as = q_val('SELECT full_name FROM users WHERE id = ?', [$uid]);
        flash('info', 'กำลังสวมสิทธิ์เป็น ' . $as . ' — ลงชื่อออกเพื่อกลับเป็นผู้ดูแลระบบ');
        redirect('home');
    }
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
/* ---------- list: server-side datatable (filters · sort · paging), state kept in the query string ---------- */
$search = trim((string) input('q'));
$oaFilter = (string) input('oa');
$oaFilters = ['linked' => 'เชื่อมกับ RVC-ONE', 'suspended' => 'ถูกระงับตาม RVC-ONE', 'local' => 'บัญชีในระบบนี้อย่างเดียว'];
$roleFilter = (string) input('role');
$statusFilter = (string) input('status');
$statusFilters = ['active' => 'เปิดใช้งาน', 'inactive' => 'ปิดใช้งาน', 'temp' => 'ยังใช้รหัสชั่วคราว', 'never' => 'ยังไม่เคยเข้าใช้'];
$grpFilter = (string) input('grp');
$deptFilter = input_int('dept');
$sortCols = [
    'name' => 'u.full_name', 'username' => 'u.username', 'dept' => "COALESCE(d.name, u.oa_department, '')",
    'role' => 'u.role', 'tasks' => 'tasks', 'login' => 'u.last_login_at',
];
$sort = isset($sortCols[(string) input('sort')]) ? (string) input('sort') : 'name';
$dir = input('dir') === 'desc' ? 'desc' : 'asc';
$perOptions = [25, 50, 100, 0];
$per = input_int('per', 25);
$per = in_array($per, $perOptions, true) ? $per : 25;
$page = max(1, input_int('page'));

$conds = [];
$params = [];
if ($search !== '') {
    $like = '%' . $search . '%';
    $conds[] = '(u.full_name LIKE ? OR u.username LIKE ? OR d.name LIKE ? OR u.oa_department LIKE ? OR u.position LIKE ? OR u.email LIKE ?'
        . (users_have_rms_columns() ? ' OR u.oa_position LIKE ? OR u.oa_duties LIKE ?' : '') . ')';
    $params = array_merge($params, array_fill(0, users_have_rms_columns() ? 8 : 6, $like));
}
if ($oaFilter === 'linked') {
    $conds[] = 'u.oa_user_id IS NOT NULL';
} elseif ($oaFilter === 'suspended') {
    $conds[] = 'u.oa_user_id IS NOT NULL AND u.is_active = 0';
} elseif ($oaFilter === 'local') {
    $conds[] = 'u.oa_user_id IS NULL';
}
if (isset(role_labels()[$roleFilter])) {
    $conds[] = 'u.role = ?';
    $params[] = $roleFilter;
}
if ($statusFilter === 'active') {
    $conds[] = 'u.is_active = 1';
} elseif ($statusFilter === 'inactive') {
    $conds[] = 'u.is_active = 0';
} elseif ($statusFilter === 'temp') {
    $conds[] = 'u.must_change_password = 1';
} elseif ($statusFilter === 'never') {
    $conds[] = 'u.last_login_at IS NULL';
}
if ($deptFilter) {
    $conds[] = '(u.department_id = ? OR d.parent_id = ?)';
    array_push($params, $deptFilter, $deptFilter);
}
$sql = 'SELECT u.*, d.name AS dept, (SELECT COUNT(*) FROM assignments a WHERE a.user_id = u.id) AS tasks
    FROM users u LEFT JOIN departments d ON d.id = u.department_id'
    . ($conds ? ' WHERE ' . implode(' AND ', $conds) : '')
    . ' ORDER BY ' . $sortCols[$sort] . ($sort === 'login' ? ($dir === 'asc' ? ' IS NULL, u.last_login_at ASC' : ' DESC') : ' ' . strtoupper($dir))
    . ', u.full_name';
$all = q_all($sql, $params);
// role groups come from RMS duties/position (PHP), so that filter runs after SQL
if (isset(STAFF_ROLE_GROUPS[$grpFilter])) {
    $all = array_values(array_filter($all, static fn ($u) => in_array($grpFilter, staff_role_groups($u), true)));
}
$total = count($all);
$pages = $per ? max(1, (int) ceil($total / $per)) : 1;
$page = min($page, $pages);
$users = $per ? array_slice($all, ($page - 1) * $per, $per) : $all;
$from = $total ? ($per ? ($page - 1) * $per + 1 : 1) : 0;
$to = $per ? min($total, $page * $per) : $total;
$totalAll = (int) q_val('SELECT COUNT(*) FROM users');

$state = array_filter(['q' => $search, 'oa' => isset($oaFilters[$oaFilter]) ? $oaFilter : '', 'role' => isset(role_labels()[$roleFilter]) ? $roleFilter : '',
    'status' => isset($statusFilters[$statusFilter]) ? $statusFilter : '', 'grp' => isset(STAFF_ROLE_GROUPS[$grpFilter]) ? $grpFilter : '',
    'dept' => $deptFilter ?: '', 'sort' => $sort !== 'name' ? $sort : '', 'dir' => $dir !== 'asc' ? $dir : '', 'per' => $per !== 25 ? (string) $per : ''], static fn ($v) => $v !== '');
$link = static fn (array $over = []) => url('users', array_filter(array_merge($state, $over), static fn ($v) => $v !== '' && $v !== null));
$sortTh = static function (string $key, string $label, string $cls = '') use ($sort, $dir, $link): string {
    $on = $sort === $key;
    $next = $on && $dir === 'asc' ? 'desc' : 'asc';
    $arrow = $on ? ($dir === 'asc' ? '▲' : '▼') : '↕';
    return '<th class="' . $cls . ($on ? ' th-sorted' : '') . '" aria-sort="' . ($on ? ($dir === 'asc' ? 'ascending' : 'descending') : 'none') . '">'
        . '<a class="th-sort" href="' . h($link(['sort' => $key === 'name' && $next === 'asc' ? '' : $key, 'dir' => $next === 'asc' ? '' : 'desc', 'page' => ''])) . '">'
        . h($label) . ' <i>' . $arrow . '</i></a></th>';
};
$activeFilters = count(array_intersect_key($state, array_flip(['q', 'oa', 'role', 'status', 'grp', 'dept'])));

layout_start('ผู้ใช้งาน', 'users');
page_head('ผู้ใช้งาน', 'บุคลากรที่ได้รับมอบหมายให้ส่งข้อมูล', '<a class="btn btn-primary" href="#new">' . icon('plus', 16) . ' เพิ่มผู้ใช้</a>');

if ($created): ?>
  <section class="callout callout-info">
    <b>รหัสผ่านชั่วคราว — แสดงครั้งเดียว</b> คัดลอกแจกให้แต่ละคน ระบบจะบังคับให้ตั้งรหัสใหม่เมื่อเข้าครั้งแรก
    <?php $txt = implode("\n", array_map(static fn ($c) => "{$c[1]}\tผู้ใช้: {$c[0]}\tรหัสผ่าน: {$c[2]}", $created)); ?>
    <div class="copybox"><textarea class="input mono" rows="<?= min(10, count($created) + 1) ?>" readonly id="pwlist"><?= h($txt) ?></textarea><button class="btn btn-sm" type="button" data-copy="#pwlist"><?= icon('copy', 16) ?> คัดลอก</button></div>
  </section>
<?php endif; ?>

<form class="dt-toolbar" method="get" data-dt-form>
  <input type="hidden" name="r" value="users">
  <?php foreach (['sort', 'dir', 'per'] as $k): if (isset($state[$k])): ?><input type="hidden" name="<?= $k ?>" value="<?= h($state[$k]) ?>"><?php endif; endforeach; ?>
  <label class="search dt-search"><?= icon('search', 16) ?><input class="input" type="search" name="q" value="<?= h($search) ?>" placeholder="ค้นหาชื่อ ชื่อผู้ใช้ ตำแหน่ง หน้าที่ สังกัด หรืออีเมล"></label>
  <select class="input" name="grp" aria-label="ตำแหน่ง/หน้าที่"><option value="">ทุกตำแหน่ง/หน้าที่</option><?php foreach (STAFF_ROLE_GROUPS as $k => $v): ?><option value="<?= $k ?>" <?= $grpFilter === $k ? 'selected' : '' ?>><?= h($v) ?></option><?php endforeach; ?></select>
  <select class="input" name="dept" aria-label="สังกัด"><option value="">ทุกสังกัด</option><?php foreach ($depts as $d): ?><option value="<?= (int) $d['id'] ?>" <?= $deptFilter === (int) $d['id'] ? 'selected' : '' ?>><?= $d['parent'] ? '— ' : '' ?><?= h($d['name']) ?></option><?php endforeach; ?></select>
  <select class="input" name="role" aria-label="บทบาท"><option value="">ทุกบทบาท</option><?php foreach (role_labels() as $k => $v): ?><option value="<?= $k ?>" <?= $roleFilter === $k ? 'selected' : '' ?>><?= h($v) ?></option><?php endforeach; ?></select>
  <select class="input" name="status" aria-label="สถานะ"><option value="">ทุกสถานะ</option><?php foreach ($statusFilters as $k => $v): ?><option value="<?= $k ?>" <?= $statusFilter === $k ? 'selected' : '' ?>><?= h($v) ?></option><?php endforeach; ?></select>
  <select class="input" name="oa" aria-label="ที่มาของบัญชี"><option value="">ทุกที่มา</option><?php foreach ($oaFilters as $k => $v): ?><option value="<?= $k ?>" <?= $oaFilter === $k ? 'selected' : '' ?>><?= h($v) ?></option><?php endforeach; ?></select>
  <button class="btn">กรอง</button>
  <?php if ($activeFilters): ?><a class="btn btn-ghost" href="<?= h(url('users', array_intersect_key($state, array_flip(['sort', 'dir', 'per'])))) ?>">ล้างตัวกรอง</a><?php endif; ?>
</form>

<div class="dt-info">
  <span><?= $total ? 'แสดง <b>' . number_format($from) . '–' . number_format($to) . '</b> จาก <b>' . number_format($total) . '</b> คน' : 'ไม่พบผู้ใช้ตามเงื่อนไข' ?><?= $activeFilters ? ' <span class="muted">(กรองจากทั้งหมด ' . number_format($totalAll) . ' คน)</span>' : '' ?></span>
  <form method="get" class="dt-per" data-dt-form>
    <?php foreach ($state as $k => $v): if ($k !== 'per'): ?><input type="hidden" name="<?= h($k) ?>" value="<?= h((string) $v) ?>"><?php endif; endforeach; ?>
    <input type="hidden" name="r" value="users">
    <label>แสดง <select class="input input-sm" name="per"><?php foreach ($perOptions as $n): ?><option value="<?= $n ?>" <?= $per === $n ? 'selected' : '' ?>><?= $n ?: 'ทั้งหมด' ?></option><?php endforeach; ?></select> แถว/หน้า</label>
  </form>
</div>

<div class="tbl-wrap">
<table class="grid dt">
  <thead><tr><?= $sortTh('name', 'ชื่อ-สกุล') ?><?= $sortTh('username', 'ชื่อผู้ใช้') ?><?= $sortTh('dept', 'สังกัด') ?><?= $sortTh('role', 'บทบาท') ?><?= $sortTh('tasks', 'งาน', 'n') ?><?= $sortTh('login', 'เข้าใช้ล่าสุด') ?><th></th></tr></thead>
  <tbody>
  <?php if (!$users): ?><tr><td colspan="7" class="dt-empty">ไม่พบผู้ใช้ตามเงื่อนไข<?= $activeFilters ? ' — <a href="' . h(url('users')) . '">ล้างตัวกรอง</a>' : '' ?></td></tr><?php endif; ?>
  <?php foreach ($users as $u): $pos = ($u['oa_position'] ?? '') ?: ($u['position'] ?? ''); $dl = user_duties_line($u, 2); ?>
    <tr class="<?= $u['is_active'] ? '' : 'row-off' ?>">
      <td><b><?= h($u['full_name']) ?></b><?php if ($pos): ?><small class="block-sm"><?= h($pos) ?></small><?php endif; ?><?php if ($dl !== ''): ?><small class="block-sm up-duty"><?= h($dl) ?></small><?php endif; ?></td>
      <td><code><?= h($u['username']) ?></code><?= $u['must_change_password'] ? ' <span class="chip chip-est">รหัสชั่วคราว</span>' : '' ?><?= !empty($u['oa_user_id']) ? ' <span class="chip chip-oa" title="RVC-ONE #' . (int) $u['oa_user_id'] . '">RVC-ONE</span>' : '' ?></td>
      <td class="dt-dept"><?= h($u['dept'] ?: ($u['oa_department'] ?? '') ?: '—') ?></td>
      <td><?= h(role_labels()[$u['role']] ?? $u['role']) ?><?= $u['is_active'] ? '' : ' · <b>ปิดใช้งาน</b>' ?></td>
      <td class="n"><?= (int) $u['tasks'] ?></td>
      <td><small><?= $u['last_login_at'] ? thai_date($u['last_login_at'], true) : '—' ?></small></td>
      <td class="actions">
        <a class="btn btn-sm btn-ghost" href="<?= h($link(['edit' => $u['id'], 'page' => $page > 1 ? $page : ''])) ?>#new">แก้ไข</a>
        <?php if ($u['is_active'] && (int) $u['id'] !== (int) $me['id'] && !impersonator_id()): ?><form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>"><button class="btn btn-sm btn-ghost" name="action" value="impersonate" title="เข้าใช้ระบบในฐานะผู้ใช้นี้ — ลงชื่อออกเพื่อกลับเป็นผู้ดูแลระบบ" data-confirm="สวมสิทธิ์เป็น <?= h($u['full_name']) ?>? ทุกการกระทำจะบันทึกในนามผู้ใช้นี้ (ระบุว่าคุณเป็นผู้สวมสิทธิ์) — ลงชื่อออกเพื่อกลับเป็นผู้ดูแลระบบ">สวมสิทธิ์</button></form><?php endif; ?>
        <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>"><button class="btn btn-sm btn-ghost" name="action" value="reset" data-confirm="ตั้งรหัสผ่านชั่วคราวใหม่ให้ <?= h($u['full_name']) ?>?">รีเซ็ตรหัส</button></form>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>

<?php if ($pages > 1): ?>
<nav class="dt-pager" aria-label="เลือกหน้า">
  <?php
  $win = array_unique(array_filter([1, $page - 2, $page - 1, $page, $page + 1, $page + 2, $pages], static fn ($p) => $p >= 1 && $p <= $pages));
  sort($win);
  $pg = static fn (int $p) => $link(['page' => $p > 1 ? $p : '']);
  ?>
  <?php if ($page > 1): ?><a class="pg" href="<?= h($pg($page - 1)) ?>" rel="prev">‹ ก่อนหน้า</a><?php else: ?><span class="pg pg-off">‹ ก่อนหน้า</span><?php endif; ?>
  <?php $prevP = 0; foreach ($win as $p): ?>
    <?php if ($p - $prevP > 1): ?><span class="pg-gap">…</span><?php endif; ?>
    <?php if ($p === $page): ?><span class="pg pg-on" aria-current="page"><?= $p ?></span><?php else: ?><a class="pg" href="<?= h($pg($p)) ?>"><?= $p ?></a><?php endif; ?>
  <?php $prevP = $p; endforeach; ?>
  <?php if ($page < $pages): ?><a class="pg" href="<?= h($pg($page + 1)) ?>" rel="next">ถัดไป ›</a><?php else: ?><span class="pg pg-off">ถัดไป ›</span><?php endif; ?>
</nav>
<?php endif; ?>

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
