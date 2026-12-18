<?php
declare(strict_types=1);

require_role('admin', 'coordinator', 'viewer');
$id = input_int('id');
$req = load_request_or_404($id);
$fields = request_fields($id);
$fieldById = array_column($fields, null, 'id');

if (is_post() && can_manage()) {
    $action = (string) input('action');
    $iid = input_int('item_id');

    if ($action === 'add' || $action === 'update') {
        $agg = array_key_exists((string) input('agg'), agg_labels()) ? (string) input('agg') : 'sum';
        $fieldId = input_int('field_id') ?: null;
        if ($fieldId && !isset($fieldById[$fieldId])) {
            $fieldId = null;
        }
        $d = [
            'item_key' => strtoupper(slug_key((string) input('item_key'), '')),
            'label' => trim((string) input('label')),
            'unit' => (string) input('unit') ?: null,
            'agg' => $agg,
            'field_id' => in_array($agg, ['formula', 'manual', 'indicator'], true) ? null : $fieldId,
            'column_key' => (string) input('column_key') ?: null,
            'filter_json' => ($flt = rollup_parse_filter((string) input('filter'))) ? json_encode($flt, JSON_UNESCAPED_UNICODE) : null,
            'formula' => $agg === 'formula' ? (trim((string) input('formula')) ?: null) : null,
            'check_expr' => trim((string) input('check_expr')) ?: null,
            'manual_value' => $agg === 'manual' && is_numeric(str_replace(',', '', (string) input('manual_value'))) ? (float) str_replace(',', '', (string) input('manual_value')) : null,
            'is_estimate' => input('is_estimate') ? 1 : 0,
            'method_note' => (string) input('method_note') ?: null,
            'decimals' => max(0, min(4, input_int('decimals'))),
            'indicator_key' => null,
            'indicator_params' => null,
        ];
        if ($agg === 'indicator') {
            $ik = (string) input('indicator_key');
            if (!isset(ind_definitions()[$ik])) {
                flash('error', 'กรุณาเลือกตัวชี้วัด');
                redirect('rollup', ['id' => $id]);
            }
            $raw = (array) input('ip', []);
            $keep = array_flip(ind_definitions()[$ik]['params']);
            $d['indicator_key'] = $ik;
            $d['indicator_params'] = json_encode(array_intersect_key(ind_params($raw), $keep), JSON_UNESCAPED_UNICODE);
            $d['field_id'] = null;
            if ($ik === 'cohort_rate' && !$d['decimals']) {
                $d['decimals'] = 2;
            }
        }
        if ($d['label'] === '') {
            flash('error', 'กรุณาใส่ข้อความตามแบบของ สอศ.');
            redirect('rollup', ['id' => $id]);
        }
        foreach (['formula', 'check_expr'] as $k) {
            if ($d[$k]) {
                try {
                    Expr::evaluate($d[$k], static fn () => 1.0);
                } catch (Throwable $e) {
                    flash('error', ($k === 'formula' ? 'สูตร' : 'สูตรตรวจสอบ') . 'ไม่ถูกต้อง: ' . $e->getMessage());
                    redirect('rollup', ['id' => $id]);
                }
            }
        }
        if ($d['agg'] === 'manual' && !$d['method_note']) {
            flash('warn', 'ค่าที่กรอกเองควรมีหมายเหตุว่าได้ตัวเลขมาอย่างไร เพื่อให้ตรวจสอบย้อนหลังได้');
        }
        if ($d['item_key'] === '') {
            $n = (int) q_val('SELECT COUNT(*) FROM rollup_items WHERE request_id = ?', [$id]) + 1;
            do {
                $d['item_key'] = 'A' . $n++;
            } while (q_val('SELECT 1 FROM rollup_items WHERE request_id = ? AND item_key = ?', [$id, $d['item_key']]));
        }
        if (q_val('SELECT 1 FROM rollup_items WHERE request_id = ? AND item_key = ? AND id <> ?', [$id, $d['item_key'], $iid])) {
            flash('error', 'รหัสข้อสรุป ' . $d['item_key'] . ' ซ้ำ');
            redirect('rollup', ['id' => $id]);
        }
        if ($action === 'update' && $iid) {
            $sets = implode(', ', array_map(static fn ($k) => "$k = ?", array_keys($d)));
            q("UPDATE rollup_items SET $sets WHERE id = ? AND request_id = ?", [...array_values($d), $iid, $id]);
        } else {
            $d['request_id'] = $id;
            $d['sort_order'] = (int) q_val('SELECT COALESCE(MAX(sort_order),0) FROM rollup_items WHERE request_id = ?', [$id]) + 10;
            q('INSERT INTO rollup_items (' . implode(',', array_keys($d)) . ') VALUES (' . implode(',', array_fill(0, count($d), '?')) . ')', array_values($d));
        }
        audit('rollup.save', 'request', $id, ['key' => $d['item_key']]);
        flash('ok', 'บันทึกข้อสรุป ' . $d['item_key'] . ' แล้ว');
        redirect('rollup', ['id' => $id]);
    }
    if ($action === 'import') {
        $text = (string) input('spec');
        $fieldsByKey = array_column($fields, null, 'field_key');
        $res = rollup_items_from_text($text, $fieldsByKey);
        if ($res['errors'] || !$res['rows']) {
            $_SESSION['rollup_import_text'] = $text;
            flash('error', $res['errors'] ? 'ยังไม่ได้นำเข้า — แก้ไขแล้วลองใหม่: ' . implode(' · ', $res['errors']) : 'ไม่พบข้อสรุปในข้อความที่วาง');
            redirect('rollup', ['id' => $id, 'import' => 1]);
        }
        $added = $updated = 0;
        foreach ($res['rows'] as $d) {
            if ($d['item_key'] === '') {
                $n = (int) q_val('SELECT COUNT(*) FROM rollup_items WHERE request_id = ?', [$id]) + 1;
                do {
                    $d['item_key'] = 'A' . $n++;
                } while (q_val('SELECT 1 FROM rollup_items WHERE request_id = ? AND item_key = ?', [$id, $d['item_key']]));
            }
            $old = q_val('SELECT id FROM rollup_items WHERE request_id = ? AND item_key = ?', [$id, $d['item_key']]);
            if ($old) {
                $sets = implode(', ', array_map(static fn ($k) => "$k = ?", array_keys($d)));
                q("UPDATE rollup_items SET $sets, indicator_key = NULL, indicator_params = NULL WHERE id = ?", [...array_values($d), $old]);
                $updated++;
            } else {
                $d['request_id'] = $id;
                $d['sort_order'] = (int) q_val('SELECT COALESCE(MAX(sort_order),0) FROM rollup_items WHERE request_id = ?', [$id]) + 10;
                q('INSERT INTO rollup_items (' . implode(',', array_keys($d)) . ') VALUES (' . implode(',', array_fill(0, count($d), '?')) . ')', array_values($d));
                $added++;
            }
        }
        unset($_SESSION['rollup_import_text']);
        audit('rollup.import', 'request', $id, ['added' => $added, 'updated' => $updated]);
        flash('ok', 'นำเข้าข้อสรุปแล้ว — เพิ่มใหม่ ' . $added . ' ข้อ' . ($updated ? ' · แทนที่ข้อเดิมที่รหัสตรงกัน ' . $updated . ' ข้อ' : ''));
        redirect('rollup', ['id' => $id]);
    }
    if ($action === 'delete' && $iid) {
        q('DELETE FROM rollup_items WHERE id = ? AND request_id = ?', [$iid, $id]);
        flash('ok', 'ลบข้อสรุปแล้ว');
        redirect('rollup', ['id' => $id]);
    }
    if (($action === 'up' || $action === 'down') && $iid) {
        $ids = array_map('intval', array_column(q_all('SELECT id FROM rollup_items WHERE request_id = ? ORDER BY sort_order, id', [$id]), 'id'));
        $i = array_search($iid, $ids, true);
        $j = $action === 'up' ? $i - 1 : $i + 1;
        if ($i !== false && isset($ids[$j])) {
            [$ids[$i], $ids[$j]] = [$ids[$j], $ids[$i]];
        }
        foreach ($ids as $k => $v) {
            q('UPDATE rollup_items SET sort_order = ? WHERE id = ?', [($k + 1) * 10, $v]);
        }
        redirect('rollup', ['id' => $id]);
    }
    redirect('rollup', ['id' => $id]);
}

$calc = rollup_compute($id);
$tableCols = [];
foreach ($fields as $f) {
    if ($f['type'] === 'table') {
        foreach (table_columns($f) as $c) {
            $tableCols[$c['key']] = $c['label'];
        }
    }
}


function rollup_editor(array $it, string $action, int $reqId, array $fields, array $tableCols): void
{
    $agg = $it['agg'] ?? 'sum';
    ?>
    <form method="post" class="fe" data-rollup-editor>
      <?= csrf_field() ?><input type="hidden" name="action" value="<?= $action ?>"><input type="hidden" name="id" value="<?= $reqId ?>">
      <?php if (!empty($it['id'])): ?><input type="hidden" name="item_id" value="<?= (int) $it['id'] ?>"><?php endif; ?>
      <div class="fe-grid">
        <label class="field span-2"><span>ข้อความตามแบบของ สอศ. (คัดลอกจากแบบฟอร์มต้นทาง)</span><textarea class="input" name="label" rows="2" required><?= h($it['label'] ?? '') ?></textarea></label>
        <label class="field"><span>รหัส (ใช้ในสูตร)</span><input class="input mono" name="item_key" value="<?= h($it['item_key'] ?? '') ?>" placeholder="อัตโนมัติ เช่น A1"></label>
        <label class="field"><span>หน่วย</span><input class="input" name="unit" value="<?= h($it['unit'] ?? '') ?>" placeholder="เครื่อง, คน, บาท"></label>
        <label class="field"><span>วิธีได้ค่า</span>
          <select class="input" name="agg" data-agg-select><?php foreach (agg_labels() as $k => $v): ?><option value="<?= $k ?>" <?= $agg === $k ? 'selected' : '' ?>><?= h($v) ?></option><?php endforeach; ?></select></label>
        <label class="field" data-agg-show="sum count_rows count_assign avg min max"><span>จากคำถาม</span>
          <select class="input" name="field_id"><option value="">— เลือก —</option>
            <?php foreach ($fields as $f): if (in_array($f['type'], ['section', 'file', 'text', 'textarea', 'date'], true)) continue; ?>
              <option value="<?= (int) $f['id'] ?>" <?= (int) ($it['field_id'] ?? 0) === (int) $f['id'] ? 'selected' : '' ?>>[<?= h($f['field_key']) ?>] <?= h(mb_strimwidth($f['label'], 0, 60, '…')) ?> (<?= h(field_type_labels()[$f['type']]) ?>)</option>
            <?php endforeach; ?>
          </select></label>
        <label class="field" data-agg-show="sum avg min max"><span>คอลัมน์ตัวเลข (เฉพาะตาราง)</span>
          <select class="input" name="column_key"><option value="">—</option><?php $ck = (string) ($it['column_key'] ?? ''); if ($ck !== '' && !isset($tableCols[$ck])): ?><option value="<?= h($ck) ?>" selected><?= h($ck) ?> (รวมหลายคอลัมน์)</option><?php endif; ?><?php foreach ($tableCols as $k => $l): ?><option value="<?= h($k) ?>" <?= ($it['column_key'] ?? '') === $k ? 'selected' : '' ?>><?= h($k . ' — ' . $l) ?></option><?php endforeach; ?></select></label>
        <label class="field span-2" data-agg-show="sum count_rows count_assign avg min max"><span>เงื่อนไขกรองแถว — บรรทัดละ 1 เงื่อนไข: <code>รหัสคอลัมน์ = ค่า1, ค่า2</code> · <code>!=</code> ไม่ใช่ · ตัวเลข <code>qty &gt;= 1</code> · อายุจากปีที่ได้มา <code>อายุ:acquired &lt;= 5</code> (สำหรับนับผู้ตอบ: <code>ตอบ = มี</code>)</span>
          <textarea class="input mono" name="filter" rows="2" placeholder="owner = ครู/บุคลากร&#10;type = PC, All-in-One&#10;อายุ:acquired <= 5"><?= h(rollup_filter_text(json_arr($it['filter_json'] ?? null))) ?></textarea></label>
        <?php $ik = $it['indicator_key'] ?? 'snapshot'; $ip = ind_params(json_arr($it['indicator_params'] ?? null)); ?>
        <label class="field span-2" data-agg-show="indicator"><span>ตัวชี้วัด (คำนวณจากข้อมูล ศธ.02 ชุดที่ใช้งานอยู่)</span>
          <select class="input" name="indicator_key">
            <?php $g = null; foreach (ind_definitions() as $k => $def): if ($g !== $def['group']): if ($g !== null): ?></optgroup><?php endif; $g = $def['group']; ?><optgroup label="<?= h($g) ?>"><?php endif; ?>
              <option value="<?= h($k) ?>" <?= $ik === $k ? 'selected' : '' ?>><?= h($def['label']) ?> — ใช้: <?= h(implode(', ', array_map(static fn ($x) => ind_param_defs()[$x], $def['params']))) ?></option>
            <?php endforeach; ?></optgroup>
          </select></label>
        <label class="field" data-agg-show="indicator"><span>ปีการศึกษา (พ.ศ.)</span><input class="input" type="number" name="ip[year]" min="2500" max="2700" value="<?= (int) $ip['year'] ?>"></label>
        <label class="field" data-agg-show="indicator"><span>ณ วันที่ (สอศ. ใช้ 10 มิ.ย. / 10 พ.ย.)</span><input class="input" type="date" name="ip[date]" value="<?= h($ip['date']) ?>"></label>
        <label class="field" data-agg-show="indicator"><span>ระดับ</span><select class="input" name="ip[level]"><?php foreach (['' => 'ทุกระดับ', 'ปวช.' => 'ปวช.', 'ปวส.' => 'ปวส.'] as $k => $v): ?><option value="<?= h($k) ?>" <?= $ip['level'] === $k ? 'selected' : '' ?>><?= h($v) ?></option><?php endforeach; ?></select></label>
        <label class="field" data-agg-show="indicator"><span>ระบบ</span><select class="input" name="ip[system]"><?php foreach (['' => 'ทุกระบบ', 'ปกติ' => 'ปกติ', 'ทวิภาคี' => 'ทวิภาคี', 'ทวิศึกษา' => 'ทวิศึกษา'] as $k => $v): ?><option value="<?= h($k) ?>" <?= $ip['system'] === $k ? 'selected' : '' ?>><?= h($v) ?></option><?php endforeach; ?></select></label>
        <label class="field" data-agg-show="indicator"><span>ชั้นปี</span><select class="input" name="ip[class_year]"><?php foreach ([0 => 'ทุกชั้นปี', 1 => 'ปี 1', 2 => 'ปี 2', 3 => 'ปี 3'] as $k => $v): ?><option value="<?= $k ?>" <?= $ip['class_year'] === $k ? 'selected' : '' ?>><?= h($v) ?></option><?php endforeach; ?></select></label>
        <label class="field" data-agg-show="indicator"><span>นับค่าที่ไม่ซ้ำของ (เฉพาะตัวชี้วัดนับสาขา)</span><select class="input" name="ip[of]"><?php foreach (['major' => 'สาขาวิชา', 'dual_school' => 'โรงเรียนคู่ทวิศึกษา', 'class_group' => 'กลุ่มเรียน'] as $k => $v): ?><option value="<?= h($k) ?>" <?= $ip['of'] === $k ? 'selected' : '' ?>><?= h($v) ?></option><?php endforeach; ?></select></label>
        <label class="check" data-agg-show="indicator"><input type="checkbox" name="ip[include_transfer]" value="1" <?= $ip['include_transfer'] ? 'checked' : '' ?>> รวมผู้ย้ายสถานศึกษา/ศึกษาต่อ (ออกกลางคัน)</label>
        <label class="check" data-agg-show="indicator"><input type="checkbox" name="ip[scurve]" value="1" <?= $ip['scurve'] ? 'checked' : '' ?>> เฉพาะสาขา S-curve (สอบมาตรฐาน)</label>
        <label class="field span-2" data-agg-show="formula"><span>สูตร — อ้างข้อสรุปอื่นด้วย <code>{รหัส}</code> เช่น <code>{A2} + {A5}</code></span><input class="input mono" name="formula" value="<?= h($it['formula'] ?? '') ?>"></label>
        <label class="field" data-agg-show="manual"><span>ค่า</span><input class="input input-num" name="manual_value" value="<?= h(isset($it['manual_value']) ? rtrim(rtrim((string) $it['manual_value'], '0'), '.') : '') ?>"></label>
        <label class="field"><span>ทศนิยม</span><input class="input" type="number" name="decimals" min="0" max="4" value="<?= (int) ($it['decimals'] ?? 0) ?>"></label>
        <label class="field span-2"><span>ตรวจความสอดคล้อง (ไม่บังคับ): ค่านี้ควรเท่ากับ</span><input class="input mono" name="check_expr" value="<?= h($it['check_expr'] ?? '') ?>" placeholder="{A3} + {A4}"></label>
        <label class="field span-2"><span>วิธีคำนวณ / แหล่งข้อมูล (บันทึกไว้ตอบคำถามย้อนหลัง)</span><textarea class="input" name="method_note" rows="2"><?= h($it['method_note'] ?? '') ?></textarea></label>
        <label class="check span-2"><input type="checkbox" name="is_estimate" value="1" <?= !empty($it['is_estimate']) ? 'checked' : '' ?>> เป็นค่าประมาณการ (ยังไม่ได้มาจากข้อมูลจริง)</label>
      </div>
      <div class="btn-row">
        <button class="btn btn-primary btn-sm" type="submit"><?= $action === 'add' ? 'เพิ่มข้อสรุป' : 'บันทึก' ?></button>
        <?php if ($action !== 'add'): ?><button class="btn btn-ghost btn-sm" name="action" value="delete" data-confirm="ลบข้อสรุปนี้?"><?= icon('trash', 16) ?> ลบ</button><?php endif; ?>
      </div>
    </form>
    <?php
}

layout_start('สรุปตามแบบ สอศ. · ' . $req['title'], 'requests');
request_header($req, 'rollup');
$items = $calc['items'];
$problems = count(array_filter($items, static fn ($r) => $r['error'] || ($r['check'] && !$r['check']['ok'])));
?>
<div class="rollup-intro">
  <p>ข้อสรุปแต่ละข้อคือ “คำถามของ สอศ.” ระบบรวมยอดจากข้อมูลรายละเอียดของผู้ให้ข้อมูล <b><?= $calc['counted'] ?></b> ชิ้นงาน
    (นับเฉพาะที่<?= $req['rollup_mode'] === 'accepted' ? 'ตรวจรับแล้ว' : 'ส่งแล้ว' ?>) — กด “ที่มา” เพื่อดูว่าใครให้ตัวเลขเท่าไร</p>
  <?php if ($problems): ?><span class="chip chip-alert"><?= icon('alert', 14) ?> ต้องตรวจ <?= $problems ?> ข้อ</span><?php endif; ?>
</div>

<?php if (!$items): ?>
  <div class="empty empty-sm"><p>ยังไม่มีข้อสรุป — เพิ่มทีละข้อตามลำดับในแบบฟอร์มของ สอศ. เพื่อให้หน้า “พร้อมส่ง” เรียงตรงกับต้นทาง</p></div>
<?php endif; ?>

<ol class="rollups">
  <?php $no = 0; foreach ($items as $key => $r): $it = $r['item']; $no++;
      $bad = $r['error'] || ($r['check'] && !$r['check']['ok']); ?>
    <li class="ritem <?= $bad ? 'ritem-bad' : '' ?> <?= $it['is_estimate'] ? 'ritem-est' : '' ?>">
      <div class="ritem-row">
        <span class="ritem-no"><?= $no ?></span>
        <div class="ritem-main">
          <div class="ritem-label"><?= h($it['label']) ?></div>
          <div class="ritem-src"><code class="key"><?= h($key) ?></code> <?= h(rollup_source_text($it, $fieldById)) ?>
            <?php if ($it['is_estimate']): ?><span class="chip chip-est">ประมาณการ</span><?php endif; ?>
            <?php if ($r['missing']): ?><span class="chip chip-assign-draft">ไม่ได้ตอบข้อนี้ <?= count($r['missing']) ?> คน</span><?php endif; ?>
          </div>
          <?php if (!empty($r['indicator'])): ?><div class="ritem-ind"><?= icon('db', 14) ?> เงื่อนไข: <?= h($r['indicator']['desc']) ?>
            <?php if ($r['indicator']['import']): ?> · ข้อมูล ศธ.02 ชุดที่ <?= (int) $r['indicator']['import']['id'] ?> (ส่งออก <?= thai_date($r['indicator']['import']['exported_on'] ?: substr($r['indicator']['import']['imported_at'], 0, 10)) ?>)<?php endif; ?>
            <?php if (can_view_all()): ?> · <a href="<?= url('indicators', ['k' => $it['indicator_key']] + ['ip' => json_arr($it['indicator_params'])]) ?>">ดูรายละเอียด</a><?php endif; ?></div><?php endif; ?>
          <?php if ($r['error']): ?><div class="ritem-err"><?= icon('alert', 14) ?> <?= h($r['error']) ?></div><?php endif; ?>
          <?php if ($r['check']): ?>
            <div class="<?= $r['check']['ok'] ? 'ritem-ok' : 'ritem-err' ?>"><?= icon($r['check']['ok'] ? 'check' : 'alert', 14) ?>
              ตรวจ: ควรเท่ากับ <code><?= h($r['check']['expr']) ?></code> = <?= h(rollup_value_text($r['check']['expected'], (int) $it['decimals'])) ?><?= isset($r['check']['error']) ? ' (' . h($r['check']['error']) . ')' : '' ?></div>
          <?php endif; ?>
        </div>
        <div class="ritem-val"><b><?= h(rollup_value_text($r['value'], (int) $it['decimals'])) ?></b><small><?= h($it['unit'] ?? '') ?></small></div>
      </div>
      <div class="ritem-tools">
        <?php if ($r['contrib']): ?>
          <details class="drill"><summary>ที่มา (<?= count($r['contrib']) ?> คน)</summary>
            <table class="grid grid-compact">
              <?php foreach ($r['contrib'] as $aid => $v): $as = $calc['assignments'][$aid]; ?>
                <tr><td><a href="<?= url('submission', ['id' => $aid]) ?>"><?= h($as['full_name']) ?></a></td><td class="muted"><?= h($as['scope_label']) ?></td><td><?= status_chip($as['status']) ?></td><td class="n"><?= h(rollup_value_text($v, (int) $it['decimals'])) ?></td></tr>
              <?php endforeach; ?>
            </table>
          </details>
        <?php endif; ?>
        <?php if (can_manage()): ?>
          <details class="drill"><summary>แก้ไข</summary><?php rollup_editor($it, 'update', $id, $fields, $tableCols); ?></details>
          <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="item_id" value="<?= (int) $it['id'] ?>">
            <button class="icon-btn" name="action" value="up" title="เลื่อนขึ้น">↑</button><button class="icon-btn" name="action" value="down" title="เลื่อนลง">↓</button></form>
        <?php endif; ?>
      </div>
    </li>
  <?php endforeach; ?>
</ol>

<?php if (can_manage()):
    $importText = (string) ($_SESSION['rollup_import_text'] ?? '');
    $rawItems = array_map(static fn ($r) => $r['item'], $items);
    $exportText = rollup_items_to_text($rawItems, $fieldById); ?>
<details class="card card-pad rimport" id="import" <?= input('import') || $importText !== '' ? 'open' : '' ?>>
  <summary class="h2"><?= icon('copy') ?> นำเข้า / คัดลอกข้อสรุปเป็นข้อความ</summary>
  <p class="hint">วางข้อความ บรรทัดละ 1 ข้อสรุป คั่นช่องด้วย <code>|</code> — ใช้คัดลอกข้อสรุปจากคำขออื่น หรือเตรียมตามแบบฟอร์มของ สอศ. ไว้ล่วงหน้า ถ้ารหัสตรงกับข้อเดิม ระบบจะแทนที่ข้อเดิม</p>
  <pre class="rimport-fmt">รหัส | ข้อความตามแบบ สอศ. | วิธี | ที่มา | เงื่อนไข (คั่นด้วย ;) | หน่วย | ตรวจ (ควรเท่ากับ) | หมายเหตุ
วิธี: ผลรวม · นับแถว · นับผู้ตอบ · เฉลี่ย · ต่ำสุด · สูงสุด · สูตร · กรอกเอง
ที่มา: q1.qty  ·  q1.qty+qty_outofservice (รวมหลายคอลัมน์)  ·  {A2} + {A5} (สูตร)  ·  ตัวเลข (กรอกเอง)
เงื่อนไข: owner = นักเรียน นักศึกษา; type != Notebook; อายุ:acquired &lt;= 5; qty &gt;= 1</pre>
  <form method="post">
    <?= csrf_field() ?><input type="hidden" name="action" value="import">
    <textarea class="input mono" name="spec" rows="7" placeholder="B1 | จำนวนเครื่อง ที่มีอายุการใช้งานไม่เกิน 5 ปี | ผลรวม | q1.qty+qty_outofservice | อายุ:acquired &lt;= 5 | เครื่อง"><?= h($importText) ?></textarea>
    <div class="btn-row"><button class="btn btn-primary btn-sm" type="submit">นำเข้าข้อสรุป</button></div>
  </form>
  <?php unset($_SESSION['rollup_import_text']); if ($rawItems): ?>
    <h3 class="h3">ข้อสรุปของคำขอนี้ (คัดลอกไปวางในคำขออื่นได้)</h3>
    <div class="copybox"><textarea class="input mono" rows="<?= min(12, count($rawItems) + 2) ?>" readonly wrap="off" id="rexport"><?= h($exportText) ?></textarea><button class="btn btn-sm" type="button" data-copy="#rexport"><?= icon('copy', 16) ?> คัดลอก</button></div>
  <?php endif; ?>
</details>

<section class="card card-pad card-add">
  <h2 class="h2"><?= icon('sigma') ?> เพิ่มข้อสรุป</h2>
  <?php rollup_editor([], 'add', $id, $fields, $tableCols); ?>
</section>
<?php endif; ?>
<?php
layout_end();
