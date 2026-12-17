<?php
declare(strict_types=1);

$me = require_login();
$id = input_int('id');
// preview: the form creator sees exactly what respondents will see; nothing is saved
$preview = input_int('preview') > 0;
if ($preview) {
    if (!can_manage()) {
        redirect('tasks');
    }
    $req = load_request_or_404(input_int('preview'));
    if (is_post()) {
        flash('info', 'นี่คือหน้าตัวอย่าง — ข้อมูลที่กรอกไม่ถูกบันทึก');
        redirect('respond', ['preview' => $req['id']]);
    }
    $id = 0;
    $a = ['id' => 0, 'request_id' => $req['id'], 'user_id' => $me['id'], 'full_name' => $me['full_name'], 'position' => '', 'scope_label' => '',
        'note' => null, 'due_date' => null, 'status' => 'pending', 'last_saved_at' => null, 'review_note' => null, 'reviewed_at' => null];
} else {
$a = q_one('SELECT a.*, u.full_name, u.position FROM assignments a JOIN users u ON u.id = a.user_id WHERE a.id = ?', [$id]);
if (!$a || !can_see_assignment($a)) {
    flash('error', 'ไม่พบงานนี้ หรือคุณไม่มีสิทธิ์เปิด');
    redirect('tasks');
}
$req = q_one('SELECT * FROM requests WHERE id = ?', [$a['request_id']]);
}
if (!$preview && $req['status'] === 'draft' && !can_manage()) {
    flash('warn', 'คำขอนี้ยังไม่เปิดรับข้อมูล');
    redirect('tasks');
}

$isOwner = (int) $a['user_id'] === (int) $me['id'];
$editable = $preview || $req['status'] === 'open' && in_array($a['status'], ['pending', 'draft', 'returned'], true) && ($isOwner || can_manage());
$fields = request_fields((int) $req['id']);
// a coordinator keying in data for the assignee (interview, joint survey, paper form …)
$onBehalf = !$preview && !$isOwner && can_manage();

// previous round, for "pull last answers"
$prev = null;
if (!$preview && $req['cloned_from']) {
    $prev = q_one("SELECT a.id, a.submitted_at, r.title, r.code FROM assignments a JOIN requests r ON r.id = a.request_id
        WHERE a.request_id = ? AND a.user_id = ? AND a.scope_label = ? AND a.status IN ('submitted','accepted')", [$req['cloned_from'], $a['user_id'], $a['scope_label']]);
}

if (is_post()) {
    $action = (string) input('action');

    if ($action === 'comment') {
        $msg = trim((string) input('message'));
        if ($msg !== '') {
            assignment_event($id, 'comment', mb_substr($msg, 0, 2000));
        }
        redirect('respond', ['id' => $id]);
    }

    if (!$editable) {
        flash('error', 'ชิ้นงานนี้แก้ไขไม่ได้ในสถานะปัจจุบัน');
        redirect('respond', ['id' => $id]);
    }

    if ($action === 'prefill' && $prev) {
        $copied = 0;
        $prevAnswers = q_all('SELECT an.*, f.field_key FROM answers an JOIN request_fields f ON f.id = an.field_id WHERE an.assignment_id = ?', [$prev['id']]);
        $byKey = array_column($fields, null, 'field_key');
        $current = load_answers($id);
        foreach ($prevAnswers as $pa) {
            $f = $byKey[$pa['field_key']] ?? null;
            if (!$f || isset($current[(int) $f['id']]) || $pa['value_text'] === null) {
                continue;
            }
            q('INSERT INTO answers (assignment_id, field_id, value_text, value_num) VALUES (?,?,?,?)', [$id, $f['id'], $pa['value_text'], $pa['value_num']]);
            $copied++;
        }
        if ($a['status'] === 'pending') {
            q("UPDATE assignments SET status = 'draft', last_saved_at = NOW() WHERE id = ?", [$id]);
        }
        assignment_event($id, 'prefilled', 'ดึงคำตอบจาก ' . $prev['code'] . ' จำนวน ' . $copied . ' ข้อ');
        flash('ok', "ดึงคำตอบจากรอบก่อนแล้ว {$copied} ข้อ — โปรดตรวจทานให้เป็นข้อมูลปัจจุบัน และแนบหลักฐานใหม่ก่อนส่ง");
        redirect('respond', ['id' => $id]);
    }

    if ($action === 'save' || $action === 'submit') {
        $pdo = db();
        $pdo->beginTransaction();
        $up = $pdo->prepare('INSERT INTO answers (assignment_id, field_id, value_text, value_num) VALUES (?,?,?,?)
            ON DUPLICATE KEY UPDATE value_text = VALUES(value_text), value_num = VALUES(value_num)');
        foreach ($fields as $f) {
            if (in_array($f['type'], ['section', 'file'], true)) {
                continue;
            }
            [$text, $numv] = normalise_answer($f, $_POST);
            $up->execute([$id, $f['id'], $text, $numv]);
        }
        foreach ((array) ($_POST['del_att'] ?? []) as $attId) {
            delete_attachment((int) $attId, $id);
        }
        $newStatus = $a['status'] === 'pending' ? 'draft' : $a['status'];
        q('UPDATE assignments SET status = ?, last_saved_at = NOW() WHERE id = ?', [$newStatus, $id]);
        $proxyErr = $onBehalf ? save_proxy_source($a, $me, $_POST) : null;
        $pdo->commit();

        if (($_SERVER['HTTP_X_AUTOSAVE'] ?? '') === '1' && $action === 'save') {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => true, 'at' => date('H:i')]);
            exit;
        }
        $uploadErrors = store_uploads($a);
        foreach ($uploadErrors as $ue) {
            flash('error', $ue);
        }
        if (!$isOwner) {
            audit('assignment.edit_on_behalf', 'assignment', $id);
        }

        if ($action === 'submit' && $proxyErr) {
            flash('error', 'บันทึกร่างไว้แล้ว แต่ยังส่งไม่ได้ — ' . $proxyErr);
            redirect('respond', ['id' => $id]);
        }
        if ($action === 'submit') {
            $errs = validate_answers($fields, load_answers($id), load_attachments($id));
            if ($errs) {
                $_SESSION['field_errors'][$id] = $errs;
                flash('error', 'บันทึกร่างไว้แล้ว แต่ยังส่งไม่ได้: มี ' . count($errs) . ' ข้อที่ต้องแก้ไข (ทำเครื่องหมายไว้ด้านล่าง)');
                redirect('respond', ['id' => $id]);
            }
            q("UPDATE assignments SET status = 'submitted', submitted_at = NOW() WHERE id = ?", [$id]);
            $subMsg = trim((string) input('submit_note'));
            if ($onBehalf) {
                $fresh = q_one('SELECT * FROM assignments WHERE id = ?', [$id]);
                $subMsg = trim(proxy_source_line($fresh) . ($subMsg !== '' ? "\n" . $subMsg : ''));
            }
            assignment_event($id, 'submitted', $subMsg !== '' ? mb_substr($subMsg, 0, 2000) : null);
            audit('assignment.submit', 'assignment', $id);
            flash('ok', 'ส่งข้อมูลแล้ว ขอบคุณครับ/ค่ะ — งานติดตามฯ จะตรวจรับ หากต้องแก้ไขจะแจ้งกลับในหน้านี้');
            redirect($isOwner ? 'tasks' : 'request', $isOwner ? [] : ['id' => $req['id']]);
        }
        flash('ok', 'บันทึกร่างแล้ว ' . date('H:i') . ' น. — ยังไม่ถือว่าส่ง จนกว่าจะกด "ส่งข้อมูล"');
        redirect('respond', ['id' => $id]);
    }
    redirect('respond', ['id' => $id]);
}

$answers = load_answers($id);
$atts = load_attachments($id);
$fieldErrors = $_SESSION['field_errors'][$id] ?? [];
unset($_SESSION['field_errors'][$id]);
$events = $preview ? [] : q_all('SELECT e.*, u.full_name FROM assignment_events e LEFT JOIN users u ON u.id = e.user_id WHERE e.assignment_id = ? ORDER BY e.id', [$id]);
$qCount = count(array_filter($fields, static fn ($f) => $f['type'] !== 'section'));
$qDone = 0;
foreach ($fields as $f) {
    if ($f['type'] === 'section') {
        continue;
    }
    $v = $answers[(int) $f['id']]['value_text'] ?? '';
    if ($f['type'] === 'file' ? !empty($atts[(int) $f['id']]) : ($v !== '' && $v !== '[]' && $v !== null)) {
        $qDone++;
    }
}
$due = $a['due_date'] ?: $req['due_date'];

layout_start($req['title'], $onBehalf ? 'requests' : 'tasks');
if ($preview) {
    page_head($req['title'], h($req['code']) . ' · ตัวอย่างแบบฟอร์ม', '<a class="btn btn-sm" href="' . url('builder', ['id' => $req['id']]) . '">' . icon('back', 16) . ' กลับไปแก้แบบฟอร์ม</a>');
    echo '<div class="preview-bar" role="note">' . icon('eye', 18) . '<div><b>โหมดตัวอย่าง</b> หน้านี้คือสิ่งที่ผู้ให้ข้อมูลจะเห็น ลองกรอก เพิ่มแถว หรือกดปุ่มได้ แต่ข้อมูลจะไม่ถูกบันทึก</div></div>';
} else {
    page_head($req['title'], h($req['code']) . ' · ' . ($isOwner ? 'งานของฉัน' : 'กรอกแทน ' . h($a['full_name'])), status_chip($a['status'])
        . ' <a class="btn btn-sm btn-ghost hide-sm" href="' . url('printform', ['id' => $req['id'], 'a' => $id]) . '" target="_blank" rel="noopener">' . icon('print', 16) . ' พิมพ์แบบฟอร์มกระดาษ</a>');
    echo identity_bar($me, $a, $req['share_token'] ?? null);
}
?>
<div class="respond">
  <div class="respond-main">
    <section class="brief">
      <div class="brief-grid">
        <div><small>ข้อมูลนี้ใช้ทำอะไร</small><p><?= nl2br(h($req['purpose'] ?: $req['description'] ?: 'งานติดตามฯ รวบรวมเพื่อรายงานหน่วยงานต้นสังกัด')) ?></p></div>
        <div><small>ต้นเรื่อง</small><p><?= h($req['ovec_source'] ?: '—') ?><?= $req['ovec_ref'] ? '<br><span class="muted">' . h($req['ovec_ref']) . '</span>' : '' ?></p></div>
        <div><small>ข้อมูล ณ วันที่</small><p><?= thai_date($req['data_as_of']) ?></p></div>
        <div><small>กำหนดส่งในระบบนี้</small><p><?= due_label($due) ?></p></div>
        <?php if ($a['scope_label']): ?><div><small>ขอบเขตที่คุณรับผิดชอบ</small><p><b><?= h($a['scope_label']) ?></b></p></div><?php endif; ?>
      </div>
      <?php if ($srcFiles = request_files((int) $req['id'])): ?><div class="srcbox"><small>สำเนาต้นเรื่อง</small><?= request_files_html($srcFiles) ?></div><?php endif; ?>
      <?php if ($a['note']): ?><div class="brief-note"><small>หมายเหตุจากผู้มอบหมาย</small><?= nl2br(h($a['note'])) ?></div><?php endif; ?>
      <?php if ($req['description'] && $req['purpose']): ?><details class="brief-more"><summary>คำชี้แจงเพิ่มเติม</summary><div class="prose"><?= nl2br(h($req['description'])) ?></div></details><?php endif; ?>
    </section>

    <?php if ($a['status'] === 'returned' && $a['review_note']): ?>
      <div class="callout callout-returned"><b>ส่งกลับให้แก้ไข</b> <?= thai_date($a['reviewed_at'], true) ?><p><?= nl2br(h($a['review_note'])) ?></p></div>
    <?php endif; ?>

    <?php if (!$onBehalf && !$preview): ?><?= proxy_source_html($a) ?><?php endif; ?>

    <?php if ($editable && $prev && !$answers): ?>
      <form method="post" class="callout callout-info">
        <?= csrf_field() ?><input type="hidden" name="action" value="prefill">
        <div><b>เคยตอบเรื่องนี้ในรอบก่อน</b> (<?= h($prev['code']) ?> ส่งเมื่อ <?= thai_date($prev['submitted_at']) ?>) — ดึงคำตอบเดิมมาเป็นต้นร่าง แล้วแก้เฉพาะส่วนที่เปลี่ยน</div>
        <button class="btn btn-sm" type="submit"><?= icon('repeat', 16) ?> ดึงคำตอบรอบก่อน</button>
      </form>
    <?php endif; ?>

    <?php if ($editable): ?>
    <form method="post" enctype="multipart/form-data" class="qform" id="qform" <?= $preview ? '' : 'data-dirty-guard data-autosave' ?>>
      <?= csrf_field() ?>
      <?php if ($onBehalf): $sm = (string) ($a['source_method'] ?? ''); ?>
        <fieldset class="proxy-box">
          <legend><?= icon('pen', 16) ?> กรอกแทน <?= h($a['full_name']) ?></legend>
          <p class="small">ระบุที่มาของข้อมูล เพื่อให้ตรวจสอบย้อนกลับได้ว่าตัวเลขชุดนี้ได้มาจากใครและด้วยวิธีใด (จำเป็นก่อนกดส่ง)</p>
          <div class="proxy-grid">
            <label class="field"><span>ได้ข้อมูลจาก <i class="req">*</i></span><input class="input" name="source_person" maxlength="191" value="<?= h($a['source_person'] ?? $a['full_name']) ?>" placeholder="ชื่อผู้ให้ข้อมูล"></label>
            <label class="field"><span>วันที่ได้ข้อมูล</span><input class="input" type="date" name="source_date" value="<?= h($a['source_date'] ?? date('Y-m-d')) ?>"></label>
          </div>
          <div class="field"><span>วิธีได้ข้อมูล <i class="req">*</i></span>
            <div class="opts">
              <?php foreach (source_methods() as $k => $lbl): ?>
                <label class="opt"><input type="radio" name="source_method" value="<?= $k ?>" <?= $sm === $k ? 'checked' : '' ?>><span><?= h($lbl) ?></span></label>
              <?php endforeach; ?>
            </div>
          </div>
          <label class="field"><span>หมายเหตุ <small class="muted">(เช่น เลขที่แบบฟอร์มกระดาษ สถานที่สำรวจ ผู้ร่วมสำรวจ)</small></span><input class="input" name="source_note" maxlength="500" value="<?= h($a['source_note'] ?? '') ?>"></label>
          <p class="hint">ถ้าได้ข้อมูลจากแบบฟอร์มกระดาษ แนบภาพถ่ายหรือสแกนแบบฟอร์มไว้ที่ “เอกสารประกอบอื่น ๆ” ท้ายหน้า · <a href="<?= url('printform', ['id' => $req['id'], 'a' => $id]) ?>" target="_blank" rel="noopener">พิมพ์แบบฟอร์มกระดาษของคนนี้</a></p>
        </fieldset>
      <?php endif; ?>
      <?php if (setting('privacy_notice')): ?><div class="privacy"><b>PDPA</b> <?= nl2br(h(setting('privacy_notice'))) ?></div><?php endif; ?>
    <?php else: ?>
    <div class="qform qform-ro">
    <?php endif; ?>

      <?php $n = 0; foreach ($fields as $f):
          $fid = (int) $f['id'];
          $ans = $answers[$fid] ?? null;
          $val = $ans['value_text'] ?? '';
          $err = $fieldErrors[$fid] ?? null;
          if ($f['type'] === 'section'): ?>
            <div class="q-section"><h2><?= h($f['label']) ?></h2><?php if ($f['help']): ?><p><?= nl2br(h($f['help'])) ?></p><?php endif; ?></div>
          <?php continue; endif; $n++; ?>
        <div class="q <?= $err ? 'q-err' : '' ?>" id="q<?= $fid ?>">
          <div class="q-head">
            <span class="q-no"><?= $n ?></span>
            <div>
              <label class="q-label" for="f<?= $fid ?>"><?= h($f['label']) ?><?= $f['is_required'] ? ' <i class="req" title="จำเป็น">*</i>' : '' ?><?= $f['unit'] ? ' <span class="unit">(' . h($f['unit']) . ')</span>' : '' ?></label>
              <?php if ($f['help']): ?><p class="q-help"><?= nl2br(h($f['help'])) ?></p><?php endif; ?>
            </div>
          </div>
          <?php if ($err): ?><p class="q-msg"><?= h($err) ?></p><?php endif; ?>
          <div class="q-body">
          <?php if (!$editable): ?>
            <?= $f['type'] === 'file' ? '' : answer_html($f, $ans) ?>
          <?php else: switch ($f['type']):
              case 'number': ?>
                <div class="num-input"><input class="input input-num" type="text" inputmode="decimal" id="f<?= $fid ?>" name="f<?= $fid ?>" value="<?= h($val) ?>" autocomplete="off"><?php if ($f['unit']): ?><span><?= h($f['unit']) ?></span><?php endif; ?></div>
              <?php break; case 'text': ?>
                <input class="input" id="f<?= $fid ?>" name="f<?= $fid ?>" value="<?= h($val) ?>" maxlength="500">
              <?php break; case 'textarea': ?>
                <textarea class="input" id="f<?= $fid ?>" name="f<?= $fid ?>" rows="4"><?= h($val) ?></textarea>
              <?php break; case 'date': ?>
                <input class="input input-date" type="date" id="f<?= $fid ?>" name="f<?= $fid ?>" value="<?= h($val) ?>">
              <?php break; case 'choice': case 'yesno':
                  $opts = $f['type'] === 'yesno' ? ['มี', 'ไม่มี'] : $f['options']; ?>
                <div class="opts">
                  <?php foreach ($opts as $o): ?>
                    <label class="opt"><input type="radio" name="f<?= $fid ?>" value="<?= h($o) ?>" <?= $val === $o ? 'checked' : '' ?>><span><?= h($o) ?></span></label>
                  <?php endforeach; ?>
                  <?php if (!$f['is_required']): ?><label class="opt opt-clear"><input type="radio" name="f<?= $fid ?>" value="" <?= $val === '' ? 'checked' : '' ?>><span>ไม่ระบุ</span></label><?php endif; ?>
                </div>
              <?php break; case 'multi': $sel = json_arr($val); ?>
                <div class="opts">
                  <?php foreach ($f['options'] as $o): ?>
                    <label class="opt opt-multi"><input type="checkbox" name="f<?= $fid ?>[]" value="<?= h($o) ?>" <?= in_array($o, $sel, true) ? 'checked' : '' ?>><span><?= h($o) ?></span></label>
                  <?php endforeach; ?>
                </div>
              <?php break; case 'table':
                  $cols = table_columns($f);
                  $rows = json_arr($val);
                  if (!$rows) { $rows = [[]]; } ?>
                <div class="tbl-wrap">
                <table class="grid grid-edit" data-table-editor="f<?= $fid ?>">
                  <thead><tr><th class="rowno">#</th>
                    <?php foreach ($cols as $c): ?><th data-col="<?= h($c['key']) ?>" class="<?= $c['type'] === 'number' ? 'n' : '' ?>"><?= h($c['label']) ?><?= $c['unit'] ? '<small>' . h($c['unit']) . '</small>' : '' ?></th><?php endforeach; ?>
                    <th></th></tr></thead>
                  <tbody>
                    <?php foreach ($rows as $ri => $r): ?>
                      <tr>
                        <td class="rowno"><?= $ri + 1 ?></td>
                        <?php foreach ($cols as $c): $cv = $r[$c['key']] ?? ''; $nm = 'f' . $fid . '[' . $ri . '][' . $c['key'] . ']'; ?>
                          <td class="<?= $c['type'] === 'number' ? 'n' : '' ?>" data-label="<?= h($c['label'] . ($c['unit'] ? ' (' . $c['unit'] . ')' : '')) ?>">
                            <?php if ($c['type'] === 'choice'): ?>
                              <select class="input" name="<?= h($nm) ?>"><option value=""></option><?php foreach ($c['options'] as $o): ?><option <?= (string) $cv === $o ? 'selected' : '' ?>><?= h($o) ?></option><?php endforeach; ?></select>
                            <?php elseif ($c['type'] === 'number'): ?>
                              <input class="input input-num" inputmode="decimal" name="<?= h($nm) ?>" value="<?= h($cv) ?>" data-sum="<?= h($c['key']) ?>">
                            <?php elseif ($c['type'] === 'date'): ?>
                              <input class="input" type="date" name="<?= h($nm) ?>" value="<?= h($cv) ?>">
                            <?php else: ?>
                              <input class="input" name="<?= h($nm) ?>" value="<?= h($cv) ?>" data-suggest autocomplete="off" title="เลือกจากที่กรอกในแถวก่อนหน้า หรือพิมพ์ใหม่">
                            <?php endif; ?>
                          </td>
                        <?php endforeach; ?>
                        <td><button type="button" class="icon-btn" data-row-del title="ลบแถว"><?= icon('trash', 16) ?></button></td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                  <tfoot><tr><td class="rowno">Σ</td>
                    <?php foreach ($cols as $c): ?><td class="n<?= $c['type'] === 'number' ? '' : ' tf-empty' ?>" data-label="รวม<?= h($c['label']) ?>"><?= $c['type'] === 'number' ? '<output data-total="' . h($c['key']) . '">0</output>' : '' ?></td><?php endforeach; ?>
                    <td></td></tr></tfoot>
                </table>
                </div>
                <button type="button" class="btn btn-ghost btn-sm" data-row-add="f<?= $fid ?>"><?= icon('plus', 16) ?> เพิ่มแถว</button>
              <?php break; case 'file': break; endswitch; endif; ?>

            <?php // evidence / file uploads
            $showFiles = $f['type'] === 'file' || $f['evidence'] !== 'none';
            if ($showFiles): ?>
              <div class="evidence <?= $f['evidence'] === 'required' || ($f['type'] === 'file' && $f['is_required']) ? 'evidence-req' : '' ?>">
                <div class="evidence-head"><?= icon('clip', 16) ?> <?= $f['type'] === 'file' ? 'ไฟล์แนบ' : 'หลักฐานประกอบ' . ($f['evidence'] === 'required' ? ' (ต้องแนบ)' : ' (ถ้ามี)') ?></div>
                <?php if (!empty($atts[$fid])): ?>
                  <ul class="files">
                    <?php foreach ($atts[$fid] as $at): ?>
                      <li><?= icon('clip', 14) ?> <a href="<?= url('file', ['id' => $at['id']]) ?>" target="_blank" rel="noopener"><?= h($at['original_name']) ?></a> <small><?= format_bytes((int) $at['size_bytes']) ?></small>
                        <?php if ($editable): ?><label class="del"><input type="checkbox" name="del_att[]" value="<?= (int) $at['id'] ?>"> ลบ</label><?php endif; ?></li>
                    <?php endforeach; ?>
                  </ul>
                <?php elseif (!$editable): ?><p class="muted">ไม่มีไฟล์แนบ</p><?php endif; ?>
                <?php if ($editable): ?>
                  <label class="drop"><input type="file" name="evidence[<?= $fid ?>][]" multiple accept=".pdf,.jpg,.jpeg,.png,.webp,.xlsx,.xls,.docx,.csv,.txt"><span>เลือกไฟล์ หรือวางไฟล์ที่นี่ · PDF รูปภาพ Excel Word ไม่เกิน <?= h(setting('upload_max_mb', '10')) ?> MB ต่อไฟล์</span></label>
                <?php endif; ?>
              </div>
            <?php endif; ?>
          </div>
        </div>
      <?php endforeach; ?>

      <div class="q q-general">
        <div class="q-head"><span class="q-no"><?= icon('clip', 16) ?></span><div><span class="q-label">เอกสารประกอบอื่น ๆ</span><p class="q-help">เช่น บันทึกข้อความ ภาพถ่าย ทะเบียนคุม ที่ใช้ยืนยันตัวเลขข้างต้น</p></div></div>
        <div class="q-body">
          <?= !empty($atts[0]) ? '' : (!$editable ? '<p class="muted">ไม่มีไฟล์แนบ</p>' : '') ?>
          <?php if (!empty($atts[0])): ?>
            <ul class="files"><?php foreach ($atts[0] as $at): ?>
              <li><?= icon('clip', 14) ?> <a href="<?= url('file', ['id' => $at['id']]) ?>" target="_blank" rel="noopener"><?= h($at['original_name']) ?></a> <small><?= format_bytes((int) $at['size_bytes']) ?></small>
              <?php if ($editable): ?><label class="del"><input type="checkbox" name="del_att[]" value="<?= (int) $at['id'] ?>"> ลบ</label><?php endif; ?></li>
            <?php endforeach; ?></ul>
          <?php endif; ?>
          <?php if ($editable): ?><label class="drop"><input type="file" name="evidence[0][]" multiple accept=".pdf,.jpg,.jpeg,.png,.webp,.xlsx,.xls,.docx,.csv,.txt"><span>เลือกไฟล์ หรือวางไฟล์ที่นี่</span></label><?php endif; ?>
        </div>
      </div>

    <?php if ($editable): ?>
      <div class="actionbar">
        <span class="actionbar-info"><span class="answered-meter" title="ข้อที่ตอบแล้ว"><b><?= $qDone ?></b>/<?= $qCount ?> ข้อ</span>
          <span data-save-status><?= $preview ? 'ตัวอย่าง · ไม่บันทึก' : ($a['last_saved_at'] ? 'บันทึกล่าสุด ' . thai_date($a['last_saved_at'], true) : 'ยังไม่เคยบันทึก') ?></span></span>
        <input class="input input-sm" name="submit_note" placeholder="ข้อความถึงผู้ตรวจ (ถ้ามี)">
        <button class="btn" type="submit" name="action" value="save" title="เก็บคำตอบเท่าที่กรอกไว้ กลับมาทำต่อได้ ยังไม่ถือว่าส่ง"><?= icon('check', 16) ?> บันทึกไว้ก่อน (ยังไม่ส่ง)</button>
        <button class="btn btn-primary" type="submit" name="action" value="submit" data-confirm="ยืนยันส่งข้อมูล? หลังส่งจะแก้ไขได้เมื่อผู้ตรวจส่งกลับเท่านั้น"><?= icon('send', 16) ?> ส่งข้อมูล</button>
      </div>
    </form>
    <?php else: ?>
    </div>
    <?php if ($req['status'] !== 'open'): ?><p class="hint">คำขอนี้<?= $req['status'] === 'sent' ? 'ส่ง สอศ. แล้ว' : 'ปิดรับข้อมูลแล้ว' ?> ข้อมูลของคุณถูกเก็บไว้เป็นหลักฐาน</p><?php endif; ?>
    <?php endif; ?>
  </div>

  <aside class="respond-side">
    <?php if ($preview): ?>
    <section class="card card-pad">
      <h3 class="h3"><?= icon('eye') ?> ตัวอย่างสำหรับผู้สร้าง</h3>
      <p class="small">ผู้ให้ข้อมูลจะเห็นแถบชื่อบัญชีของตัวเองด้านบน ประวัติการส่ง และช่องส่งข้อความถึงผู้ประสานตรงนี้</p>
      <p class="small">คำถามทั้งหมด <b><?= $qCount ?></b> ข้อ · จำเป็น <b><?= count(array_filter($fields, static fn ($f) => $f['type'] !== 'section' && $f['is_required'])) ?></b> ข้อ</p>
      <a class="btn btn-sm btn-block" href="<?= url('builder', ['id' => $req['id']]) ?>"><?= icon('pen', 16) ?> แก้แบบฟอร์ม</a>
      <a class="btn btn-sm btn-ghost btn-block" href="<?= url('printform', ['id' => $req['id']]) ?>" target="_blank" rel="noopener"><?= icon('print', 16) ?> พิมพ์แบบฟอร์มเปล่า</a>
    </section>
    <?php else: ?>
    <section class="card card-pad">
      <h3 class="h3">ประวัติ & ข้อความ</h3>
      <?php if (!$events): ?><p class="muted">ยังไม่มีความเคลื่อนไหว</p><?php endif; ?>
      <ul class="timeline timeline-compact">
        <?php foreach ($events as $e): ?>
          <li class="tl-<?= h($e['kind']) ?>"><time><?= thai_date($e['created_at'], true) ?></time>
            <div><b><?= h($e['full_name'] ?? 'ระบบ') ?></b> <?= h(['assigned' => 'มอบหมายงาน', 'saved' => 'บันทึก', 'submitted' => 'ส่งข้อมูล', 'returned' => 'ส่งกลับให้แก้ไข', 'accepted' => 'ตรวจรับแล้ว', 'reopened' => 'เปิดให้แก้ไขอีกครั้ง', 'comment' => '', 'prefilled' => 'ดึงคำตอบรอบก่อน'][$e['kind']] ?? '') ?>
            <?php if ($e['message']): ?><q><?= nl2br(h($e['message'])) ?></q><?php endif; ?></div></li>
        <?php endforeach; ?>
      </ul>
      <form method="post" class="comment-form">
        <?= csrf_field() ?><input type="hidden" name="action" value="comment">
        <textarea class="input" name="message" rows="2" placeholder="สอบถาม / แจ้งผู้ประสาน"></textarea>
        <button class="btn btn-sm" type="submit"><?= icon('chat', 16) ?> ส่งข้อความ</button>
      </form>
    </section>
    <a class="btn btn-ghost btn-block" href="<?= url('printform', ['id' => $req['id'], 'a' => $id]) ?>" target="_blank" rel="noopener"><?= icon('print', 16) ?> พิมพ์แบบฟอร์มกระดาษ</a>
    <?php if (can_manage()): ?><a class="btn btn-ghost btn-block" href="<?= url('submission', ['id' => $id]) ?>"><?= icon('eye', 16) ?> มุมมองผู้ตรวจ</a><?php endif; ?>
    <?php endif; ?>
  </aside>
</div>
<template id="row-tpl-helper"></template>
<?php
layout_end();
