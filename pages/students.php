<?php
declare(strict_types=1);

require_role('admin', 'coordinator');

if (is_post()) {
    $action = (string) input('action');
    if ($action === 'import') {
        $files = [];
        $errors = [];
        $f = $_FILES['files'] ?? null;
        if ($f && is_array($f['name'])) {
            foreach ($f['name'] as $i => $name) {
                if (($f['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                    continue;
                }
                $name = basename((string) $name);
                if ($f['error'][$i] !== UPLOAD_ERR_OK) {
                    $errors[] = "อัปโหลด {$name} ไม่สำเร็จ (รหัส {$f['error'][$i]}) — ไฟล์อาจใหญ่เกิน upload_max_filesize";
                    continue;
                }
                $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
                $mime = (string) (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name'][$i]);
                $okXlsx = $ext === 'xlsx' && in_array($mime, ['application/zip', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/octet-stream'], true);
                $okCsv = $ext === 'csv' && in_array($mime, ['text/plain', 'text/csv', 'application/csv'], true);
                if (!$okXlsx && !$okCsv) {
                    $errors[] = "{$name}: รับเฉพาะ .xlsx (ส่งออกจาก ศธ.02) หรือ .csv — ไฟล์ .xls รุ่นเก่าให้เปิดแล้วบันทึกเป็น .xlsx ก่อน";
                    continue;
                }
                $files[] = ['path' => $f['tmp_name'][$i], 'name' => $name];
            }
        }
        if ($errors) {
            foreach ($errors as $e) {
                flash('error', $e);
            }
            redirect('students');
        }
        if (!$files) {
            flash('error', 'กรุณาเลือกไฟล์ ศธ.02 อย่างน้อย 1 ไฟล์');
            redirect('students');
        }
        @set_time_limit(300);
        @ini_set('memory_limit', '512M');
        try {
            $exported = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) input('exported_on')) ? (string) input('exported_on') : null;
            $r = sd02_import($files, $exported, trim((string) input('note')) ?: null, (bool) input('activate'));
            audit('students.import', 'student_import', $r['id'], ['rows' => $r['rows'], 'files' => array_column($r['files'], 'name')]);
            flash('ok', 'นำเข้าข้อมูล ' . number_format($r['rows']) . ' ระเบียนจาก ' . count($r['files']) . ' ไฟล์แล้ว (ชุดที่ ' . $r['id'] . ')' . (input('activate') ? ' และตั้งเป็นชุดที่ใช้คำนวณ' : ''));
            if ($r['warnings']) {
                flash('warn', 'มีข้อสังเกต ' . count($r['warnings']) . ' รายการ — ดูได้ในประวัติการนำเข้า');
            }
        } catch (Throwable $e) {
            flash('error', 'นำเข้าไม่สำเร็จ: ' . $e->getMessage());
        }
        redirect('students');
    }
    $iid = input_int('import_id');
    if ($action === 'activate' && $iid) {
        q('UPDATE student_imports SET is_active = (id = ?)', [$iid]);
        audit('students.activate', 'student_import', $iid);
        flash('ok', 'ตั้งชุดที่ ' . $iid . ' เป็นข้อมูลที่ใช้คำนวณตัวชี้วัดแล้ว');
        redirect('students');
    }
    if ($action === 'delete' && $iid && has_role('admin')) {
        q('DELETE FROM student_imports WHERE id = ?', [$iid]);
        audit('students.delete', 'student_import', $iid);
        flash('ok', 'ลบข้อมูลชุดที่ ' . $iid . ' แล้ว');
        redirect('students');
    }
    redirect('students');
}

$imports = q_all('SELECT i.*, u.full_name FROM student_imports i LEFT JOIN users u ON u.id = i.imported_by ORDER BY i.id DESC');
$active = active_student_import();
$summary = [];
if ($active) {
    foreach (q_all("SELECT level, COALESCE(status, '—') status, COUNT(*) n FROM students WHERE import_id = ? GROUP BY level, status", [$active['id']]) as $s) {
        $summary[$s['status']][$s['level']] = (int) $s['n'];
    }
    ksort($summary);
}
$levels = ['ปวช.', 'ปวส.', 'อื่น ๆ'];

layout_start('ข้อมูลนักเรียน ศธ.02', 'students');
page_head('ข้อมูลนักเรียน ศธ.02', 'แหล่งข้อมูลของตัวชี้วัดอัตโนมัติ', '<a class="btn btn-sm" href="' . url('indicators') . '">' . icon('sigma', 16) . ' ดูตัวชี้วัด</a>');
?>
<div class="cols cols-main">
  <div>
    <?php if ($active): ?>
    <section class="card card-pad">
      <div class="block-head"><h2 class="h2">ชุดที่ใช้คำนวณอยู่ · ชุดที่ <?= (int) $active['id'] ?></h2>
        <span class="chip chip-assign-accepted">ส่งออกจาก ศธ.02 <?= thai_date($active['exported_on'] ?: substr($active['imported_at'], 0, 10)) ?></span></div>
      <table class="grid">
        <thead><tr><th>สถานะนักเรียน</th><?php foreach ($levels as $l): ?><th class="n"><?= h($l) ?></th><?php endforeach; ?><th class="n">รวม</th></tr></thead>
        <tbody>
          <?php $col = []; foreach ($summary as $st => $byLevel): ?>
            <tr><td><?= h($st) ?></td><?php foreach ($levels as $l): $col[$l] = ($col[$l] ?? 0) + ($byLevel[$l] ?? 0); ?><td class="n"><?= number_format($byLevel[$l] ?? 0) ?></td><?php endforeach; ?><td class="n"><b><?= number_format(array_sum($byLevel)) ?></b></td></tr>
          <?php endforeach; ?>
        </tbody>
        <tfoot><tr><th>รวมทุกระเบียน</th><?php foreach ($levels as $l): ?><th class="n"><?= number_format($col[$l] ?? 0) ?></th><?php endforeach; ?><th class="n"><?= number_format((int) $active['row_count']) ?></th></tr></tfoot>
      </table>
      <p class="hint">ยอดนี้คือจำนวน “ระเบียน” ในไฟล์ ไม่ใช่จำนวนผู้เรียน ณ วันใดวันหนึ่ง — ตัวเลขที่ใช้รายงานให้ดูที่หน้าตัวชี้วัด ซึ่งคิดตามวันที่และกฎของ สอศ.</p>
    </section>
    <?php else: ?>
      <div class="empty"><h2>ยังไม่มีข้อมูลนักเรียน</h2><p>อัปโหลดไฟล์ส่งออกจาก ศธ.02 (Student List) ทั้ง 5 สถานะพร้อมกัน เพื่อให้ระบบคำนวณตัวชี้วัดได้ครบ</p></div>
    <?php endif; ?>

    <section class="block">
      <h2 class="h2">ประวัติการนำเข้า</h2>
      <?php if (!$imports): ?><p class="muted">ยังไม่เคยนำเข้า</p><?php endif; ?>
      <div class="ledger">
        <?php foreach ($imports as $im): $files = json_arr($im['files_json']); $warn = json_arr($im['warnings_json']); ?>
          <div class="ledger-row ledger-static">
            <span class="ledger-code">ชุด <?= (int) $im['id'] ?></span>
            <span class="ledger-title"><b><?= number_format((int) $im['row_count']) ?> ระเบียน · <?= count($files) ?> ไฟล์</b>
              <small>ส่งออก <?= thai_date($im['exported_on']) ?> · นำเข้า <?= thai_date($im['imported_at'], true) ?> โดย <?= h($im['full_name'] ?? '—') ?><?= $im['note'] ? ' · ' . h($im['note']) : '' ?></small>
              <small><?= h(implode(', ', array_map(static fn ($f) => $f['name'] . ' (' . number_format($f['rows']) . ')', $files))) ?></small>
              <?php if ($warn): ?><details class="drill"><summary>ข้อสังเกต <?= count($warn) ?> รายการ</summary><ul class="plain small"><?php foreach ($warn as $w): ?><li><?= h($w) ?></li><?php endforeach; ?></ul></details><?php endif; ?>
            </span>
            <span><?php if ($im['is_active']): ?><span class="chip chip-assign-accepted">ใช้คำนวณอยู่</span><?php else: ?>
              <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="import_id" value="<?= (int) $im['id'] ?>"><button class="btn btn-sm" name="action" value="activate">ใช้ชุดนี้</button>
              <?php if (has_role('admin')): ?><button class="btn btn-sm btn-ghost" name="action" value="delete" data-confirm="ลบข้อมูลนักเรียนชุดที่ <?= (int) $im['id'] ?> ทั้งหมด?"><?= icon('trash', 16) ?></button><?php endif; ?></form>
            <?php endif; ?></span>
          </div>
        <?php endforeach; ?>
      </div>
    </section>
  </div>

  <aside>
    <form method="post" enctype="multipart/form-data" class="card card-pad" data-busy-overlay="กำลังนำเข้าข้อมูล ศธ.02" data-busy-steps="อัปโหลดไฟล์ Excel|อ่านแถวข้อมูลนักเรียน|แฮชเลขบัตรประชาชน (ไม่เก็บเลขจริง)|บันทึกลงฐานข้อมูล">
      <?= csrf_field() ?><input type="hidden" name="action" value="import">
      <h3 class="h3"><?= icon('download', 16) ?> นำเข้าไฟล์ ศธ.02</h3>
      <p class="hint">เลือกได้หลายไฟล์พร้อมกัน เช่น กำลังศึกษา / พักการเรียน / พ้นสภาพ / ลาออก / สำเร็จการศึกษา — ระบบรวมเป็นชุดเดียว</p>
      <label class="drop"><input type="file" name="files[]" accept=".xlsx,.csv" multiple required><span>ลากไฟล์มาวาง หรือคลิกเพื่อเลือก (.xlsx)</span></label>
      <label class="field"><span>วันที่ส่งออกจาก ศธ.02</span><input class="input" type="date" name="exported_on" value="<?= date('Y-m-d') ?>"></label>
      <label class="field"><span>หมายเหตุ</span><input class="input" name="note" placeholder="เช่น ส่งออกหลังเปิดภาคเรียนที่ 2/2569"></label>
      <label class="check"><input type="checkbox" name="activate" value="1" checked> ใช้ชุดนี้คำนวณตัวชี้วัดทันที</label>
      <button class="btn btn-primary btn-block" type="submit">นำเข้า</button>
    </form>
    <section class="card card-pad privacy">
      <h3 class="h3"><?= icon('key', 16) ?> ข้อมูลส่วนบุคคล (PDPA)</h3>
      <ul class="plain small">
        <li>ระบบเก็บเฉพาะคอลัมน์ที่ใช้คำนวณ เช่น รหัส ระดับ สาขา วันที่เข้า/ออก สถานะ เกรดเฉลี่ย</li>
        <li><b>ไม่เก็บ</b> ชื่อ ที่อยู่ เบอร์โทร ข้อมูลผู้ปกครอง รายได้ ศาสนา</li>
        <li>เลขประจำตัวประชาชนเก็บเป็นค่าแฮช (HMAC-SHA256) ใช้จับคู่คนเดียวกันเท่านั้น ย้อนกลับเป็นเลขบัตรไม่ได้</li>
        <li>ไฟล์ที่อัปโหลดไม่ถูกเก็บไว้บนเซิร์ฟเวอร์ และหน้าที่ส่งออกจากระบบแสดงเฉพาะยอดรวม</li>
      </ul>
    </section>
  </aside>
</div>
<?php
layout_end();
