<?php
declare(strict_types=1);

require_role('admin', 'coordinator');
$id = input_int('id');
$req = load_request_or_404($id);

function builder_collect(array $post, ?array $existing): array
{
    $type = array_key_exists((string) ($post['type'] ?? ''), field_type_labels()) ? (string) $post['type'] : 'number';
    $options = in_array($type, ['choice', 'multi'], true) ? lines((string) ($post['options'] ?? '')) : [];
    $config = [];
    if ($type === 'table') {
        $config['columns'] = parse_columns((string) ($post['columns'] ?? ''));
    }
    if ($type === 'number') {
        foreach (['min', 'max'] as $k) {
            $v = trim((string) ($post[$k] ?? ''));
            if ($v !== '' && is_numeric($v)) {
                $config[$k] = $v + 0;
            }
        }
    }
    return [
        'type' => $type,
        'label' => trim((string) ($post['label'] ?? '')),
        'help' => trim((string) ($post['help'] ?? '')) ?: null,
        'unit' => trim((string) ($post['unit'] ?? '')) ?: null,
        // a file question has its own "ต้องแนบไฟล์" box; both boxes are in the form, so read only the one for this type
        'is_required' => !empty($post[$type === 'file' ? 'is_required_file' : 'is_required']) ? 1 : 0,
        'evidence' => in_array($post['evidence'] ?? '', ['none', 'optional', 'required'], true) ? $post['evidence'] : 'none',
        'options_json' => $options ? json_encode($options, JSON_UNESCAPED_UNICODE) : null,
        'config_json' => $config ? json_encode($config, JSON_UNESCAPED_UNICODE) : null,
        'field_key' => slug_key((string) ($post['field_key'] ?? ''), $existing['field_key'] ?? ''),
    ];
}

if (is_post()) {
    $action = (string) input('action');
    $fid = input_int('field_id');

    if ($action === 'add' || $action === 'update') {
        $existing = $fid ? q_one('SELECT * FROM request_fields WHERE id = ? AND request_id = ?', [$fid, $id]) : null;
        $d = builder_collect($_POST, $existing);
        if ($d['label'] === '') {
            flash('error', 'กรุณาใส่ข้อความคำถาม');
            redirect('builder', ['id' => $id]);
        }
        if ($d['type'] === 'table' && !(json_arr($d['config_json'])['columns'] ?? [])) {
            flash('error', 'ตารางรายการต้องมีอย่างน้อย 1 คอลัมน์');
            redirect('builder', ['id' => $id]);
        }
        if (in_array($d['type'], ['choice', 'multi'], true) && count(json_arr($d['options_json'])) < 2) {
            flash('error', 'คำถามแบบเลือกต้องมีอย่างน้อย 2 ตัวเลือก (บรรทัดละ 1 ตัวเลือก)');
            redirect('builder', ['id' => $id]);
        }
        if ($d['field_key'] === '') {
            $n = (int) q_val('SELECT COUNT(*) FROM request_fields WHERE request_id = ?', [$id]) + 1;
            do {
                $d['field_key'] = ($d['type'] === 'section' ? 's' : 'q') . $n++;
            } while (q_val('SELECT 1 FROM request_fields WHERE request_id = ? AND field_key = ?', [$id, $d['field_key']]));
        }
        $dupe = q_val('SELECT id FROM request_fields WHERE request_id = ? AND field_key = ? AND id <> ?', [$id, $d['field_key'], $fid]);
        if ($dupe) {
            flash('error', 'รหัสคำถาม “' . $d['field_key'] . '” ซ้ำกับข้ออื่น');
            redirect('builder', ['id' => $id]);
        }
        if ($existing) {
            q('UPDATE request_fields SET type=?, label=?, help=?, unit=?, is_required=?, evidence=?, options_json=?, config_json=?, field_key=? WHERE id = ?', [...array_values($d), $fid]);
            audit('field.update', 'request', $id, ['field' => $fid]);
            flash('ok', 'บันทึกคำถามแล้ว');
            redirect('builder', ['id' => $id]);
        }
        $sort = (int) q_val('SELECT COALESCE(MAX(sort_order),0) FROM request_fields WHERE request_id = ?', [$id]) + 10;
        q('INSERT INTO request_fields (type, label, help, unit, is_required, evidence, options_json, config_json, field_key, request_id, sort_order) VALUES (?,?,?,?,?,?,?,?,?,?,?)', [...array_values($d), $id, $sort]);
        audit('field.create', 'request', $id);
        flash('ok', 'เพิ่มคำถามแล้ว');
        redirect('builder', ['id' => $id]);
    }

    if ($action === 'delete' && $fid) {
        $used = (int) q_val("SELECT COUNT(*) FROM answers WHERE field_id = ? AND value_text IS NOT NULL", [$fid]);
        if ($used && input('force') !== '1') {
            flash('error', "ข้อนี้มีผู้ตอบแล้ว {$used} คน — กดลบอีกครั้งในหน้าแก้ไขพร้อมติ๊กยืนยัน");
            redirect('builder', ['id' => $id]);
        }
        q('DELETE FROM request_fields WHERE id = ? AND request_id = ?', [$fid, $id]);
        audit('field.delete', 'request', $id, ['field' => $fid]);
        flash('ok', 'ลบคำถามแล้ว');
        redirect('builder', ['id' => $id]);
    }

    if (($action === 'up' || $action === 'down') && $fid) {
        $list = q_all('SELECT id FROM request_fields WHERE request_id = ? ORDER BY sort_order, id', [$id]);
        $ids = array_map('intval', array_column($list, 'id'));
        $i = array_search($fid, $ids, true);
        $j = $action === 'up' ? $i - 1 : $i + 1;
        if ($i !== false && isset($ids[$j])) {
            [$ids[$i], $ids[$j]] = [$ids[$j], $ids[$i]];
        }
        foreach ($ids as $k => $v) {
            q('UPDATE request_fields SET sort_order = ? WHERE id = ?', [($k + 1) * 10, $v]);
        }
        redirect('builder', ['id' => $id]);
    }
    redirect('builder', ['id' => $id]);
}

$fields = request_fields($id);
$answerCounts = [];
foreach (q_all('SELECT an.field_id, COUNT(*) n FROM answers an JOIN assignments a ON a.id = an.assignment_id WHERE a.request_id = ? AND an.value_text IS NOT NULL GROUP BY an.field_id', [$id]) as $r) {
    $answerCounts[(int) $r['field_id']] = (int) $r['n'];
}

function field_editor(array $f, string $action, int $reqId, int $answered = 0): void
{
    $isNew = $action === 'add';
    $type = $f['type'] ?? 'number';
    ?>
    <form method="post" class="fe" data-field-editor>
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="<?= $action ?>">
      <input type="hidden" name="id" value="<?= $reqId ?>">
      <?php if (!$isNew): ?><input type="hidden" name="field_id" value="<?= (int) $f['id'] ?>"><?php endif; ?>
      <div class="fe-grid">
        <label class="field"><span>ชนิด</span>
          <select class="input" name="type" data-type-select>
            <?php foreach (field_type_labels() as $k => $v): ?><option value="<?= $k ?>" <?= $type === $k ? 'selected' : '' ?>><?= h($v) ?></option><?php endforeach; ?>
          </select>
        </label>
        <label class="field"><span>รหัสข้อ (ใช้ในสูตร)</span><input class="input mono" name="field_key" value="<?= h($f['field_key'] ?? '') ?>" placeholder="อัตโนมัติ" pattern="[A-Za-z0-9_]*"></label>
        <label class="field span-2"><span data-label-text>ข้อความคำถาม</span><textarea class="input" name="label" rows="2" required><?= h($f['label'] ?? '') ?></textarea></label>
        <label class="field span-2"><span>คำอธิบาย / นิยาม (แสดงใต้คำถาม)</span><textarea class="input" name="help" rows="2"><?= h($f['help'] ?? '') ?></textarea></label>
        <label class="field" data-show="number text table"><span>หน่วย</span><input class="input" name="unit" value="<?= h($f['unit'] ?? '') ?>" placeholder="คน, เครื่อง, บาท"></label>
        <label class="field" data-show="number"><span>ค่าต่ำสุด / สูงสุด</span><span class="pair"><input class="input" name="min" value="<?= h($f['config']['min'] ?? '0') ?>" placeholder="ต่ำสุด"><input class="input" name="max" value="<?= h($f['config']['max'] ?? '') ?>" placeholder="สูงสุด"></span></label>
        <label class="field span-2" data-show="choice multi"><span>ตัวเลือก (บรรทัดละ 1 ตัวเลือก)</span><textarea class="input" name="options" rows="4"><?= h(implode("\n", $f['options'] ?? [])) ?></textarea></label>
        <label class="field span-2" data-show="table"><span>คอลัมน์ของตาราง — บรรทัดละ 1 คอลัมน์: <code>รหัส | หัวคอลัมน์ | ชนิด(text/number/choice/date) | ตัวเลือก, คั่นด้วยจุลภาค | หน่วย</code></span>
          <textarea class="input mono" name="columns" rows="5" placeholder="type | ประเภทเครื่อง | choice | PC, All-in-One, Notebook&#10;owner | ผู้ใช้งาน | choice | ครู/บุคลากร, นักเรียน&#10;qty | จำนวน | number | | เครื่อง&#10;room | ห้อง / สถานที่ | text"><?= h(columns_text($f['config']['columns'] ?? [])) ?></textarea></label>
        <div class="field span-2 fe-flags" data-hide="section">
          <label class="check" data-hide="file"><input type="checkbox" name="is_required" value="1" <?= !empty($f['is_required']) ? 'checked' : '' ?>> ต้องตอบ</label>
          <label class="check" data-show="file"><input type="checkbox" name="is_required_file" value="1" <?= !empty($f['is_required']) ? 'checked' : '' ?>> ต้องแนบไฟล์</label>
          <span class="seg" data-hide="file">
            <span class="seg-label">หลักฐาน</span>
            <?php foreach (['none' => 'ไม่ต้องแนบ', 'optional' => 'แนบได้', 'required' => 'ต้องแนบ'] as $k => $v): ?>
              <label><input type="radio" name="evidence" value="<?= $k ?>" <?= ($f['evidence'] ?? 'none') === $k ? 'checked' : '' ?>><span><?= $v ?></span></label>
            <?php endforeach; ?>
          </span>
        </div>
      </div>
      <div class="btn-row">
        <button class="btn btn-primary btn-sm" type="submit"><?= $isNew ? 'เพิ่มคำถาม' : 'บันทึก' ?></button>
        <?php if (!$isNew): ?>
          <?php if ($answered): ?><label class="check small"><input type="checkbox" name="force" value="1"> ยืนยันลบแม้มีคำตอบแล้ว (<?= $answered ?>)</label><?php endif; ?>
          <button class="btn btn-ghost btn-sm" type="submit" name="action" value="delete" data-confirm="ลบคำถามนี้? คำตอบในข้อนี้จะถูกลบด้วย"><?= icon('trash', 16) ?> ลบ</button>
        <?php endif; ?>
      </div>
    </form>
    <?php
}

layout_start('แบบฟอร์ม · ' . $req['title'], 'requests');
request_header($req, 'builder');
$hasAnswers = array_sum($answerCounts) > 0;
?>
<div class="cols cols-main">
  <div>
    <?php if ($hasAnswers): ?><div class="callout callout-warn">มีผู้กรอกข้อมูลแล้ว — การเปลี่ยนชนิดคำถามหรือรหัสคอลัมน์อาจทำให้คำตอบเดิมแสดงผลไม่ครบ ควรเพิ่มข้อใหม่แทนการแก้ข้อเดิม</div><?php endif; ?>
    <?php if (!$fields): ?>
      <div class="empty empty-sm"><p>ยังไม่มีคำถาม — แนะนำให้ถามรายละเอียดที่ “นับได้และตรวจสอบได้” แล้วให้ระบบรวมยอดเอง แทนการถามยอดรวมตรง ๆ</p></div>
    <?php endif; ?>
    <ol class="fields">
      <?php $n = 0; foreach ($fields as $i => $f): $isSec = $f['type'] === 'section'; if (!$isSec) $n++; ?>
        <li class="fitem <?= $isSec ? 'fitem-section' : '' ?>">
          <details>
            <summary>
              <span class="fitem-no"><?= $isSec ? '§' : $n ?></span>
              <span class="fitem-main"><b><?= h($f['label']) ?></b>
                <small><?= h(field_type_labels()[$f['type']]) ?><?= $f['unit'] ? ' · ' . h($f['unit']) : '' ?><?= $f['is_required'] ? ' · ต้องตอบ' : '' ?><?= $f['evidence'] !== 'none' ? ' · หลักฐาน' . ($f['evidence'] === 'required' ? 'บังคับ' : '') : '' ?><?= $f['type'] === 'table' ? ' · ' . count(table_columns($f)) . ' คอลัมน์' : '' ?><?= !empty($answerCounts[(int) $f['id']]) ? ' · ตอบแล้ว ' . $answerCounts[(int) $f['id']] : '' ?></small></span>
              <code class="key"><?= h($f['field_key']) ?></code>
            </summary>
            <?php field_editor($f, 'update', $id, $answerCounts[(int) $f['id']] ?? 0); ?>
          </details>
          <form method="post" class="fitem-move">
            <?= csrf_field() ?><input type="hidden" name="field_id" value="<?= (int) $f['id'] ?>">
            <button class="icon-btn" name="action" value="up" title="เลื่อนขึ้น" <?= $i === 0 ? 'disabled' : '' ?>>↑</button>
            <button class="icon-btn" name="action" value="down" title="เลื่อนลง" <?= $i === count($fields) - 1 ? 'disabled' : '' ?>>↓</button>
          </form>
        </li>
      <?php endforeach; ?>
    </ol>
    <section class="card card-pad card-add">
      <h2 class="h2"><?= icon('plus') ?> เพิ่มคำถาม</h2>
      <?php field_editor([], 'add', $id); ?>
    </section>
  </div>
  <aside>
    <section class="card card-pad sticky">
      <h3 class="h3">หลักคิดในการออกแบบฟอร์ม</h3>
      <ul class="tips">
        <li><b>ถามรายการ ไม่ถามยอดรวม</b> — เช่น แทนที่จะถาม “มีคอมพิวเตอร์กี่เครื่อง” ให้ใช้ <i>ตารางรายการ</i> แยกห้อง ประเภท ผู้ใช้ แล้วให้หน้า “สรุปตามแบบ สอศ.” รวมให้</li>
        <li><b>หนึ่งคนหนึ่งขอบเขต</b> — มอบหมายตามแผนกหรือห้องที่ดูแล ตัวเลขจะไม่ซ้ำซ้อน</li>
        <li><b>ขอหลักฐานเฉพาะข้อที่ตรวจสอบได้</b> — ภาพถ่าย ทะเบียนคุม คำสั่ง</li>
        <li><b>PDPA</b> — ไม่ต้องถามเลขบัตรประชาชนหรือข้อมูลส่วนบุคคลของนักเรียน ใช้จำนวนแทน</li>
        <li><b>รหัสข้อ</b> ใช้อ้างอิงในสูตรสรุป เปลี่ยนได้ก่อนเริ่มเก็บข้อมูล</li>
      </ul>
      <a class="btn btn-block" href="<?= url('assign', ['id' => $id]) ?>">ขั้นต่อไป: มอบหมายรายบุคคล →</a>
    </section>
  </aside>
</div>
<?php
layout_end();
