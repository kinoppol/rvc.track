<?php
declare(strict_types=1);

require_role('admin');

if (is_post()) {
    $action = (string) input('action');
    $did = input_int('dept_id');
    $name = trim((string) input('name'));
    $parent = input_int('parent_id') ?: null;
    $kind = in_array(input('kind'), ['division', 'unit', 'program', 'other'], true) ? (string) input('kind') : 'unit';
    if ($action === 'save') {
        if ($name === '') {
            flash('error', 'กรุณาใส่ชื่อ');
        } elseif (q_val('SELECT 1 FROM departments WHERE name = ? AND id <> ?', [$name, $did])) {
            flash('error', 'มีชื่อนี้อยู่แล้ว');
        } elseif ($did && $parent === $did) {
            flash('error', 'สังกัดตัวเองไม่ได้');
        } elseif ($did) {
            q('UPDATE departments SET name = ?, parent_id = ?, kind = ?, sort_order = ? WHERE id = ?', [$name, $parent, $kind, input_int('sort_order'), $did]);
            flash('ok', 'บันทึกแล้ว');
        } else {
            q('INSERT INTO departments (name, parent_id, kind, sort_order) VALUES (?,?,?,?)', [$name, $parent, $kind, input_int('sort_order')]);
            flash('ok', 'เพิ่ม ' . $name . ' แล้ว');
        }
    } elseif ($action === 'delete' && $did) {
        q('DELETE FROM departments WHERE id = ?', [$did]);
        audit('department.delete', 'department', $did);
        flash('ok', 'ลบแล้ว (ผู้ใช้ในสังกัดนี้จะไม่มีสังกัด)');
    }
    redirect('departments');
}

$all = q_all('SELECT d.*, (SELECT COUNT(*) FROM users u WHERE u.department_id = d.id) AS people FROM departments d ORDER BY d.sort_order, d.name');
$children = [];
foreach ($all as $d) {
    $children[(int) ($d['parent_id'] ?? 0)][] = $d;
}
$kinds = ['division' => 'ฝ่าย', 'unit' => 'งาน', 'program' => 'แผนกวิชา', 'other' => 'อื่น ๆ'];

function dept_row(array $d, array $all, array $kinds, int $depth): void
{
    ?>
    <li class="dept depth-<?= $depth ?>">
      <details>
        <summary><span class="chip chip-kind"><?= h($kinds[$d['kind']]) ?></span> <b><?= h($d['name']) ?></b> <small class="muted"><?= (int) $d['people'] ?> คน</small></summary>
        <form method="post" class="form-grid">
          <?= csrf_field() ?><input type="hidden" name="dept_id" value="<?= (int) $d['id'] ?>">
          <label class="field span-2"><span>ชื่อ</span><input class="input" name="name" value="<?= h($d['name']) ?>"></label>
          <label class="field"><span>ประเภท</span><select class="input" name="kind"><?php foreach ($kinds as $k => $v): ?><option value="<?= $k ?>" <?= $d['kind'] === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></label>
          <label class="field"><span>อยู่ภายใต้</span><select class="input" name="parent_id"><option value="">— (ระดับบนสุด)</option><?php foreach ($all as $p): if ((int) $p['id'] === (int) $d['id']) continue; ?><option value="<?= (int) $p['id'] ?>" <?= (int) $d['parent_id'] === (int) $p['id'] ? 'selected' : '' ?>><?= h($p['name']) ?></option><?php endforeach; ?></select></label>
          <label class="field"><span>ลำดับ</span><input class="input" type="number" name="sort_order" value="<?= (int) $d['sort_order'] ?>"></label>
          <div class="btn-row span-2"><button class="btn btn-sm" name="action" value="save">บันทึก</button><button class="btn btn-sm btn-ghost" name="action" value="delete" data-confirm="ลบ <?= h($d['name']) ?>?">ลบ</button></div>
        </form>
      </details>
    </li>
    <?php
}

layout_start('ฝ่าย / งาน', 'departments');
page_head('ฝ่าย / งาน / แผนกวิชา', 'โครงสร้างสถานศึกษา', '', 'ใช้จัดกลุ่มผู้ใช้เวลามอบหมายงาน และเป็นขอบเขตอัตโนมัติของแต่ละคน');
?>
<div class="cols cols-main">
  <ul class="depts">
    <?php foreach ($children[0] ?? [] as $d): dept_row($d, $all, $kinds, 0);
        foreach ($children[(int) $d['id']] ?? [] as $c): dept_row($c, $all, $kinds, 1);
            foreach ($children[(int) $c['id']] ?? [] as $g): dept_row($g, $all, $kinds, 2); endforeach;
        endforeach;
    endforeach; ?>
  </ul>
  <form method="post" class="card card-pad">
    <?= csrf_field() ?><input type="hidden" name="action" value="save">
    <h2 class="h2">เพิ่ม</h2>
    <label class="field"><span>ชื่อ</span><input class="input" name="name" required placeholder="เช่น แผนกวิชาการบัญชี"></label>
    <label class="field"><span>ประเภท</span><select class="input" name="kind"><?php foreach ($kinds as $k => $v): ?><option value="<?= $k ?>" <?= $k === 'program' ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></label>
    <label class="field"><span>อยู่ภายใต้</span><select class="input" name="parent_id"><option value="">— (ระดับบนสุด)</option><?php foreach ($all as $p): ?><option value="<?= (int) $p['id'] ?>"><?= h($p['name']) ?></option><?php endforeach; ?></select></label>
    <label class="field"><span>ลำดับ</span><input class="input" type="number" name="sort_order" value="0"></label>
    <button class="btn btn-primary" type="submit">เพิ่ม</button>
  </form>
</div>
<?php
layout_end();
