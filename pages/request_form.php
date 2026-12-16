<?php
declare(strict_types=1);

$me = require_role('admin', 'coordinator');
$id = input_int('id');
$req = $id ? q_one('SELECT * FROM requests WHERE id = ?', [$id]) : null;
if ($id && !$req) {
    redirect('requests');
}

if (is_post()) {
    $action = (string) input('action', 'save');

    if ($action === 'clone' && $req) {
        $newId = clone_request($id, (bool) input('with_assignments'), [
            'fiscal_year' => input_int('fiscal_year', (int) $req['fiscal_year']),
            'round_label' => (string) input('round_label'),
        ]);
        flash('ok', 'ทำสำเนาแล้ว — ตรวจวันที่และกำหนดส่ง แล้วเปิดรับข้อมูล ผู้ให้ข้อมูลรายเดิมจะดึงคำตอบรอบก่อนมาเป็นต้นร่างได้');
        redirect('request_form', ['id' => $newId]);
    }

    if ($action === 'delete' && $req) {
        $hasData = (int) q_val('SELECT COUNT(*) FROM answers an JOIN assignments a ON a.id = an.assignment_id WHERE a.request_id = ?', [$id]);
        if ($hasData && !has_role('admin')) {
            flash('error', 'คำขอนี้มีข้อมูลที่บุคลากรกรอกแล้ว เฉพาะผู้ดูแลระบบเท่านั้นที่ลบได้');
            redirect('request_form', ['id' => $id]);
        }
        if ((string) input('confirm_code') !== $req['code']) {
            flash('error', 'พิมพ์รหัสคำขอให้ตรงเพื่อยืนยันการลบ');
            redirect('request_form', ['id' => $id]);
        }
        foreach (q_all('SELECT at.* FROM attachments at JOIN assignments a ON a.id = at.assignment_id WHERE a.request_id = ?', [$id]) as $at) {
            @unlink(UPLOAD_DIR . '/' . $at['stored_name']);
        }
        foreach (request_files($id) as $rf) {
            @unlink(UPLOAD_DIR . '/' . $rf['stored_name']);
        }
        q('DELETE FROM requests WHERE id = ?', [$id]);
        audit('request.delete', 'request', $id, ['code' => $req['code'], 'title' => $req['title']]);
        flash('ok', 'ลบคำขอ ' . $req['code'] . ' แล้ว');
        redirect('requests');
    }

    $data = [
        'title' => mb_substr((string) input('title'), 0, 255),
        'description' => (string) input('description') ?: null,
        'purpose' => (string) input('purpose') ?: null,
        'ovec_source' => (string) input('ovec_source') ?: null,
        'ovec_ref' => (string) input('ovec_ref') ?: null,
        'ovec_url' => filter_var((string) input('ovec_url'), FILTER_VALIDATE_URL) ?: null,
        'ovec_due_date' => (string) input('ovec_due_date') ?: null,
        'fiscal_year' => input_int('fiscal_year', current_fiscal_year_be()),
        'round_label' => (string) input('round_label') ?: null,
        'data_as_of' => (string) input('data_as_of') ?: null,
        'due_date' => (string) input('due_date') ?: null,
        'status' => isset(request_status_labels()[(string) input('status')]) ? (string) input('status') : 'draft',
        'rollup_mode' => input('rollup_mode') === 'accepted' ? 'accepted' : 'submitted',
        'tags' => (string) input('tags') ?: null,
    ];
    if ($data['title'] === '') {
        flash('error', 'กรุณาระบุชื่อเรื่อง');
        redirect('request_form', $id ? ['id' => $id] : []);
    }
    $fileNote = static function (int $rid): void {
        [$n, $errs] = store_request_files($rid);
        foreach ($errs as $e) {
            flash('warn', $e);
        }
        if ($n) {
            flash('info', 'แนบสำเนาต้นเรื่องแล้ว ' . $n . ' ไฟล์');
        }
    };
    if ($req) {
        $sets = implode(', ', array_map(static fn ($k) => "$k = ?", array_keys($data)));
        q("UPDATE requests SET $sets WHERE id = ?", [...array_values($data), $id]);
        audit('request.update', 'request', $id, ['status' => $data['status']]);
        foreach ((array) ($_POST['remove_file'] ?? []) as $fid) {
            delete_request_file((int) $fid, $id);
        }
        $fileNote($id);
        if ($req['status'] !== $data['status'] && $data['status'] === 'open') {
            flash('ok', 'เปิดรับข้อมูลแล้ว ผู้ได้รับมอบหมายจะเห็นงานนี้ในหน้า “งานของฉัน”');
        } else {
            flash('ok', 'บันทึกแล้ว');
        }
        redirect('request', ['id' => $id]);
    }
    $data['code'] = next_request_code($data['fiscal_year']);
    $data['created_by'] = $me['id'];
    $cols = implode(', ', array_keys($data));
    $qs = implode(', ', array_fill(0, count($data), '?'));
    q("INSERT INTO requests ($cols) VALUES ($qs)", array_values($data));
    $newId = (int) db()->lastInsertId();
    audit('request.create', 'request', $newId);
    $fileNote($newId);
    flash('ok', 'สร้างคำขอแล้ว ขั้นต่อไป: ออกแบบฟอร์มรายละเอียดที่บุคลากรจะกรอก');
    redirect('builder', ['id' => $newId]);
}

$r = $req ?? ['title' => '', 'description' => '', 'purpose' => '', 'ovec_source' => 'สำนักงานคณะกรรมการการอาชีวศึกษา (สอศ.)', 'ovec_ref' => '', 'ovec_url' => '',
    'ovec_due_date' => '', 'fiscal_year' => current_fiscal_year_be(), 'round_label' => '', 'data_as_of' => '', 'due_date' => '', 'status' => 'draft', 'rollup_mode' => 'submitted', 'tags' => ''];

layout_start($req ? 'แก้ไขคำขอ' : 'สร้างคำขอข้อมูล', 'requests');
if ($req) {
    request_header($req, '');
} else {
    page_head('สร้างคำขอข้อมูล', 'ขั้นที่ ๑ จาก ๔ · บันทึกต้นเรื่อง', '', 'บันทึกว่าใครขอ ขอเพื่ออะไร และต้องส่งเมื่อไร — ข้อความ “ข้อมูลนี้ใช้ทำอะไร” จะแสดงให้ผู้กรอกทุกคนเห็น');
}
?>
<form method="post" enctype="multipart/form-data" class="card card-pad form-grid">
  <?= csrf_field() ?>
  <input type="hidden" name="id" value="<?= (int) $id ?>">
  <label class="field span-2"><span>ชื่อเรื่อง (ตามที่ สอศ. ใช้) *</span><input class="input input-lg" name="title" value="<?= h($r['title']) ?>" required placeholder="เช่น แบบสำรวจครุภัณฑ์คอมพิวเตอร์ของสถานศึกษาภาครัฐ"></label>
  <label class="field"><span>ต้นเรื่อง / หน่วยงานที่ขอ</span><input class="input" name="ovec_source" value="<?= h($r['ovec_source']) ?>"></label>
  <label class="field"><span>เลขที่หนังสือ / อ้างอิง</span><input class="input" name="ovec_ref" value="<?= h($r['ovec_ref']) ?>" placeholder="ศธ 0601/ว..."></label>
  <label class="field span-2"><span>ลิงก์แบบฟอร์มหรือระบบของ สอศ.</span><input class="input" type="url" name="ovec_url" value="<?= h($r['ovec_url']) ?>" placeholder="https://forms.gle/... หรือ ลิงก์ระบบ EMVS"></label>
  <div class="field span-2">
    <span>สำเนาต้นเรื่อง (หนังสือ สอศ. / ไฟล์แนบจากต้นเรื่อง)</span>
    <?php $srcFiles = $req ? request_files((int) $id) : []; if ($srcFiles): ?>
      <ul class="files srcfiles">
        <?php foreach ($srcFiles as $sf): $ext = strtoupper(pathinfo($sf['original_name'], PATHINFO_EXTENSION)); ?>
          <li><span class="filetype filetype-<?= h(strtolower($ext)) ?>"><?= h($ext) ?></span><a href="<?= url('reqfile', ['id' => $sf['id']]) ?>" target="_blank" rel="noopener"><?= h($sf['original_name']) ?></a> <small><?= format_bytes((int) $sf['size_bytes']) ?></small>
            <label class="del"><input type="checkbox" name="remove_file[]" value="<?= (int) $sf['id'] ?>"> ลบไฟล์นี้</label></li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
    <label class="drop drop-src"><input type="file" name="source_files[]" multiple accept=".pdf,.jpg,.jpeg,.png,.webp,.docx,.xlsx,.xls"><span><?= icon('clip', 16) ?> เลือกไฟล์ หรือลากมาวางที่นี่ · PDF รูปภาพ Word Excel ไม่เกิน <?= h(setting('upload_max_mb', '10')) ?> MB ต่อไฟล์</span></label>
    <small class="hint">ผู้ได้รับมอบหมายจะเปิดอ่านสำเนานี้ได้จากหน้ากรอกข้อมูล (เมื่อคำขอเปิดรับข้อมูลแล้ว) — ไม่ควรแนบเอกสารที่มีข้อมูลส่วนบุคคล</small>
  </div>
  <label class="field span-2"><span>ข้อมูลนี้ใช้ทำอะไร (แสดงให้ผู้กรอกเห็น)</span><textarea class="input" name="purpose" rows="3" placeholder="เช่น สอศ. ใช้วางแผนจัดสรรงบครุภัณฑ์คอมพิวเตอร์ปีงบ 2571 — ตัวเลขที่ส่งจะมีผลต่อการได้รับจัดสรร"><?= h($r['purpose']) ?></textarea></label>
  <label class="field span-2"><span>คำชี้แจงการกรอก</span><textarea class="input" name="description" rows="3" placeholder="นิยามที่ต้องใช้ เช่น นับเฉพาะเครื่องที่ใช้งานได้ ณ วันที่ข้อมูล"><?= h($r['description']) ?></textarea></label>
  <label class="field"><span>ปีงบประมาณ (พ.ศ.)</span><input class="input" type="number" name="fiscal_year" value="<?= (int) $r['fiscal_year'] ?>" min="2560" max="2700"></label>
  <label class="field"><span>รอบ / ภาคเรียน</span><input class="input" name="round_label" value="<?= h($r['round_label']) ?>" placeholder="เช่น รอบที่ 1, ภาคเรียนที่ 2/2569"></label>
  <label class="field"><span>ข้อมูล ณ วันที่</span><input class="input" type="date" name="data_as_of" value="<?= h($r['data_as_of']) ?>"></label>
  <label class="field"><span>กำหนดส่งภายใน (สำหรับผู้กรอก)</span><input class="input" type="date" name="due_date" value="<?= h($r['due_date']) ?>"></label>
  <label class="field"><span>กำหนดส่ง สอศ.</span><input class="input" type="date" name="ovec_due_date" value="<?= h($r['ovec_due_date']) ?>"></label>
  <label class="field"><span>แท็ก (คั่นด้วยจุลภาค)</span><input class="input" name="tags" value="<?= h($r['tags']) ?>" placeholder="ครุภัณฑ์, ICT, EMVS"></label>
  <fieldset class="field span-2">
    <legend>สถานะ</legend>
    <div class="opts">
      <?php foreach (request_status_labels() as $k => $v): ?>
        <label class="opt"><input type="radio" name="status" value="<?= $k ?>" <?= $r['status'] === $k ? 'checked' : '' ?>><span><?= h($v) ?></span></label>
      <?php endforeach; ?>
    </div>
    <small class="hint">“ร่าง” ผู้กรอกยังไม่เห็น · “เปิดรับข้อมูล” ผู้ได้รับมอบหมายกรอกได้ · “ปิดรับ” หยุดแก้ไข · “ส่ง สอศ. แล้ว” ตั้งให้อัตโนมัติเมื่อบันทึกการส่ง</small>
  </fieldset>
  <fieldset class="field span-2">
    <legend>นับยอดสรุปจาก</legend>
    <div class="opts">
      <label class="opt"><input type="radio" name="rollup_mode" value="submitted" <?= $r['rollup_mode'] === 'submitted' ? 'checked' : '' ?>><span>ข้อมูลที่ส่งแล้ว (รวมที่ยังไม่ตรวจ)</span></label>
      <label class="opt"><input type="radio" name="rollup_mode" value="accepted" <?= $r['rollup_mode'] === 'accepted' ? 'checked' : '' ?>><span>เฉพาะข้อมูลที่ตรวจรับแล้ว</span></label>
    </div>
  </fieldset>
  <div class="span-2 btn-row">
    <button class="btn btn-primary" type="submit"><?= $req ? 'บันทึก' : 'สร้างและไปออกแบบฟอร์ม →' ?></button>
    <?php if ($req): ?><a class="btn btn-ghost" href="<?= url('request', ['id' => $id]) ?>">ยกเลิก</a><?php endif; ?>
  </div>
</form>

<?php if ($req): ?>
<div class="cols cols-2">
  <form method="post" class="card card-pad">
    <?= csrf_field() ?><input type="hidden" name="action" value="clone"><input type="hidden" name="id" value="<?= (int) $id ?>">
    <h2 class="h2"><?= icon('repeat') ?> ทำสำเนาสำหรับรอบถัดไป</h2>
    <p class="hint">ใช้เมื่อ สอศ. ถามเรื่องเดิมอีกครั้ง: คัดลอกแบบฟอร์ม สูตรสรุป (และผู้รับผิดชอบ) ไปเป็นคำขอใหม่สถานะร่าง ผู้กรอกรายเดิมกด “ดึงคำตอบรอบก่อน” แล้วแก้เฉพาะส่วนที่เปลี่ยนได้</p>
    <div class="form-grid">
      <label class="field"><span>ปีงบประมาณ</span><input class="input" type="number" name="fiscal_year" value="<?= (int) $req['fiscal_year'] ?>"></label>
      <label class="field"><span>รอบ</span><input class="input" name="round_label" value="<?= h($req['round_label']) ?>"></label>
    </div>
    <label class="check"><input type="checkbox" name="with_assignments" value="1" checked> มอบหมายให้ผู้รับผิดชอบชุดเดิม</label>
    <button class="btn" type="submit">ทำสำเนา</button>
  </form>
  <form method="post" class="card card-pad card-danger">
    <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $id ?>">
    <h2 class="h2"><?= icon('trash') ?> ลบคำขอนี้</h2>
    <p class="hint">ลบแบบฟอร์ม คำตอบ ไฟล์หลักฐาน และประวัติการส่งทั้งหมดของเรื่องนี้ ย้อนกลับไม่ได้ หากเป็นเรื่องที่ส่งไปแล้วควรเก็บไว้เป็นหลักฐาน</p>
    <label class="field"><span>พิมพ์ <code><?= h($req['code']) ?></code> เพื่อยืนยัน</span><input class="input" name="confirm_code" autocomplete="off"></label>
    <button class="btn btn-danger" type="submit">ลบถาวร</button>
  </form>
</div>
<?php endif; ?>
<?php
layout_end();
