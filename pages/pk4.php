<?php
declare(strict_types=1);

require_login();
$fy = ic_selected_year();
$canEdit = can_manage();
$canEv = !has_role('viewer');
$back = static function (string $anchor = '') use ($fy): never {
    header('Location: ' . url('pk4', ['fy' => $fy]) . ($anchor !== '' ? '#' . $anchor : ''), true, 303);
    exit;
};

if (is_post()) {
    $action = (string) input('action');
    $pid = input_int('principle_id');
    $items = $pid ? q_all('SELECT * FROM pk4_items WHERE principle_id = ? ORDER BY sort_order, id', [$pid]) : [];

    if (($action === 'save_principle' || $action === 'confirm_principle') && $canEdit && $items) {
        $results = (array) input('result', []);
        $expls = (array) input('expl', []);
        $over = 0;
        foreach ($items as $it) {
            $iid = (int) $it['id'];
            if (!array_key_exists($iid, $expls) && !array_key_exists($iid, $results)) {
                continue;
            }
            $res = (string) ($results[$iid] ?? '');
            $allowed = $it['item_type'] === 'focus' ? ['yes', 'no'] : ['done'];
            $res = in_array($res, $allowed, true) ? $res : null;
            $ex = trim(preg_replace('/\s+/u', ' ', (string) ($expls[$iid] ?? '')));
            if (mb_strlen($ex) > PK4_LIMIT) {
                $over++;
            }
            $old = q_one('SELECT * FROM pk4_answers WHERE fiscal_year = ? AND item_id = ?', [$fy, $iid]);
            if ($old) {
                $changed = $old['result'] !== $res || (string) $old['explanation'] !== $ex;
                q('UPDATE pk4_answers SET result = ?, explanation = ?, status = ?, updated_by = ? WHERE id = ?', [
                    $res, $ex !== '' ? $ex : null, $changed || $old['status'] === 'seed' ? 'draft' : $old['status'], user_id(), $old['id'],
                ]);
            } else {
                q("INSERT INTO pk4_answers (fiscal_year, item_id, result, explanation, status, updated_by) VALUES (?,?,?,?, 'draft', ?)", [$fy, $iid, $res, $ex !== '' ? $ex : null, user_id()]);
            }
        }
        audit('pk4.save', 'pk4_principle', $pid, ['fy' => $fy]);
        if ($action === 'confirm_principle') {
            $errs = [];
            $ans = [];
            foreach (q_all('SELECT a.* FROM pk4_answers a JOIN pk4_items i ON i.id = a.item_id WHERE a.fiscal_year = ? AND i.principle_id = ?', [$fy, $pid]) as $a) {
                $ans[(int) $a['item_id']] = $a;
            }
            foreach ($items as $it) {
                $a = $ans[(int) $it['id']] ?? null;
                $parentNo = $it['parent_id'] && ($ans[(int) $it['parent_id']]['result'] ?? null) === 'no';
                if ($it['item_type'] === 'focus' && !($a['result'] ?? null)) {
                    $errs[] = $it['code'] . ' ยังไม่เลือก ใช่/ไม่ใช่';
                }
                if ($it['item_type'] === 'sub' && !$parentNo && !($a['result'] ?? null)) {
                    $errs[] = $it['code'] . ' ยังไม่เลือก “ดำเนินการ”';
                }
                if (!$parentNo && trim((string) ($a['explanation'] ?? '')) === '') {
                    $errs[] = $it['code'] . ' ยังไม่มีคำอธิบาย';
                }
                if (mb_strlen((string) ($a['explanation'] ?? '')) > PK4_LIMIT) {
                    $errs[] = $it['code'] . ' คำอธิบายเกิน ' . PK4_LIMIT . ' ตัวอักษร';
                }
            }
            if ($errs) {
                flash('error', 'ยังยืนยันหลักการไม่ได้: ' . implode(' · ', array_slice($errs, 0, 8)) . (count($errs) > 8 ? ' …' : ''));
            } else {
                q("UPDATE pk4_answers a JOIN pk4_items i ON i.id = a.item_id SET a.status = 'confirmed', a.updated_by = ? WHERE a.fiscal_year = ? AND i.principle_id = ?", [user_id(), $fy, $pid]);
                audit('pk4.confirm', 'pk4_principle', $pid, ['fy' => $fy]);
                flash('ok', 'บันทึกยืนยันหลักการแล้ว');
            }
        } else {
            flash($over ? 'warn' : 'ok', $over ? "บันทึกแล้ว แต่มีคำอธิบายเกิน 150 ตัวอักษร {$over} ช่อง — ระบบ สอศ. จะรับไม่ได้" : 'บันทึกแล้ว');
        }
        $back('p' . $pid);
    }
    if ($action === 'unconfirm_principle' && $canEdit && $pid) {
        q("UPDATE pk4_answers a JOIN pk4_items i ON i.id = a.item_id SET a.status = 'draft' WHERE a.fiscal_year = ? AND i.principle_id = ?", [$fy, $pid]);
        audit('pk4.unconfirm', 'pk4_principle', $pid, ['fy' => $fy]);
        $back('p' . $pid);
    }

    $cid = input_int('component_id');
    if (in_array($action, ['comment_save', 'comment_lock'], true) && $canEdit && $cid) {
        $cur = q_one('SELECT * FROM pk4_comments WHERE fiscal_year = ? AND component_id = ?', [$fy, $cid]);
        if ($cur && $cur['locked']) {
            flash('error', 'ความคิดเห็นนี้ยืนยันแล้ว แก้ไขไม่ได้');
            $back('c' . $cid);
        }
        $text = trim((string) input('comment'));
        q('INSERT INTO pk4_comments (fiscal_year, component_id, comment, locked, updated_by) VALUES (?,?,?,?,?)
            ON DUPLICATE KEY UPDATE comment = VALUES(comment), locked = VALUES(locked), updated_by = VALUES(updated_by)', [
            $fy, $cid, $text ?: null, $action === 'comment_lock' && $text !== '' ? 1 : 0, user_id(),
        ]);
        audit($action === 'comment_lock' ? 'pk4.comment.lock' : 'pk4.comment.save', 'pk4_component', $cid, ['fy' => $fy]);
        flash('ok', $action === 'comment_lock' ? 'ยืนยันความคิดเห็นแล้ว (แก้ไขไม่ได้ เหมือนระบบ สอศ.)' : 'บันทึกความคิดเห็นแล้ว');
        $back('c' . $cid);
    }
    if ($action === 'comment_unlock' && has_role('admin') && $cid) {
        q('UPDATE pk4_comments SET locked = 0 WHERE fiscal_year = ? AND component_id = ?', [$fy, $cid]);
        audit('pk4.comment.unlock', 'pk4_component', $cid, ['fy' => $fy]);
        $back('c' . $cid);
    }
    if ($action === 'ev_add' && $canEv) {
        $iid = (int) q_val('SELECT id FROM pk4_items WHERE id = ?', [input_int('ev_target')]);
        if ($iid) {
            $err = ic_store_evidence($fy, 'pk4_item', $iid, (string) input('ev_title'), (string) input('ev_url'));
            flash($err ? 'error' : 'ok', $err ?? 'แนบหลักฐานแล้ว');
        }
        $back('i' . $iid);
    }
    if ($action === 'ev_delete' && $canEv) {
        $e = q_one("SELECT * FROM ic_evidence WHERE id = ? AND target_type = 'pk4_item'", [input_int('ev_id')]);
        if ($e && (can_manage() || (int) $e['uploaded_by'] === user_id())) {
            ic_delete_evidence((int) $e['id']);
        }
        $back();
    }
    $back();
}

$tree = pk4_tree($fy);
$onlyNoEv = (bool) input('noev');

layout_start('ปค.4 การประเมินองค์ประกอบการควบคุมภายใน', 'ic');
page_head('ปค.4 ปีงบประมาณ ' . $fy, 'ควบคุมภายใน · 5 องค์ประกอบ 17 หลักการ', ic_year_switch($fy, 'pk4'), 'จุดเน้นตอบ ใช่/ไม่ใช่ · จุดเน้นย่อยตอบ ดำเนินการ · คำอธิบายไม่เกิน 150 ตัวอักษร (นับสระและวรรณยุกต์) · แนบหลักฐานทุกข้อเพื่อให้ตรวจสอบย้อนกลับได้');
ic_tabs('pk4', $fy);
?>
<nav class="seg">
  <a href="<?= url('pk4', ['fy' => $fy]) ?>" class="<?= !$onlyNoEv ? 'on' : '' ?>">ทุกรายการ</a>
  <a href="<?= url('pk4', ['fy' => $fy, 'noev' => 1]) ?>" class="<?= $onlyNoEv ? 'on' : '' ?>">เฉพาะรายการที่ยังไม่มีหลักฐาน</a>
</nav>
<?php if (!$tree): ?><div class="empty"><h2>ยังไม่มีโครงสร้าง ปค.4</h2><p>รัน migration ล่าสุดที่เมนู Migrations</p></div><?php endif; ?>

<?php foreach ($tree as $cid => $c):
    $states = array_map('pk4_principle_state', $c['principles']);
    $allDone = $states && count(array_filter($states, static fn ($s) => $s['done'])) === count($states);
    $cm = $c['comment'];
    $hasSeed = false;
    foreach ($c['principles'] as $p) {
        foreach ($p['items'] as $it) {
            $hasSeed = $hasSeed || (($it['answer']['status'] ?? '') === 'seed');
        }
    }
?>
<section class="pk4-comp" id="c<?= (int) $cid ?>">
  <header class="pk4-comp-head">
    <span class="pk4-no"><?= (int) $c['no'] ?></span>
    <h2 class="h2"><?= h($c['name']) ?></h2>
    <span class="muted small">ยืนยัน <?= count(array_filter($states, static fn ($s) => $s['done'])) ?>/<?= count($states) ?> หลักการ · หลักฐาน <?= array_sum(array_column($states, 'evidence')) ?>/<?= array_sum(array_column($states, 'items')) ?> รายการ</span>
    <?php if ($hasSeed): ?><span class="chip chip-ic-seed">มีข้อความร่างที่ยังไม่ยืนยัน</span><?php endif; ?>
  </header>

  <?php foreach ($c['principles'] as $pid => $p): $st = pk4_principle_state($p); $formId = 'p' . $pid; ?>
    <?php $visibleItems = $onlyNoEv ? array_filter($p['items'], static fn ($it) => !$it['evidence']) : $p['items']; if (!$visibleItems) continue; ?>
    <details class="pk4-pr <?= $st['done'] ? 'is-done' : '' ?>" id="p<?= (int) $pid ?>" <?= !$st['done'] || $onlyNoEv ? 'open' : '' ?>>
      <summary>
        <span class="pk4-prno">หลักการ <?= (int) $p['no'] ?></span>
        <b><?= h($p['name']) ?></b>
        <span class="muted small"><?= $st['items'] ?> รายการ · หลักฐาน <?= $st['evidence'] ?>/<?= $st['items'] ?></span>
        <?= $st['done'] ? '<span class="chip chip-ic-confirmed">ยืนยันแล้ว</span>' : ($st['answered'] ? '<span class="chip chip-ic-draft">กำลังทำ</span>' : '<span class="chip chip-ic-seed">ยังไม่เริ่ม</span>') ?>
        <?php if ($st['over']): ?><span class="chip chip-alert">เกิน 150 ตัวอักษร <?= $st['over'] ?></span><?php endif; ?>
      </summary>
      <form method="post" id="<?= $formId ?>"><?= csrf_field() ?><input type="hidden" name="principle_id" value="<?= (int) $pid ?>"></form>
      <ol class="pk4-items">
        <?php foreach ($visibleItems as $iid => $it): $a = $it['answer']; $res = $a['result'] ?? null; $ex = (string) ($a['explanation'] ?? ''); ?>
          <li class="pk4-item pk4-<?= h($it['item_type']) ?>" id="i<?= (int) $iid ?>">
            <div class="pk4-item-head">
              <code class="key"><?= h($it['code']) ?></code>
              <span class="pk4-title"><?= h($it['title'] ?: ($it['item_type'] === 'focus' ? 'จุดเน้น ' . $it['code'] : 'จุดเน้นย่อย ' . $it['code'])) ?></span>
              <?php if (($a['status'] ?? '') === 'seed'): ?><span class="chip chip-ic-seed">ร่าง — รอยืนยัน</span><?php endif; ?>
              <span class="evbadge <?= $it['evidence'] ? 'has' : 'none' ?>" title="หลักฐาน"><?= icon('clip', 13) ?> <?= $it['evidence'] ? count($it['evidence']) : 'ไม่มีหลักฐาน' ?></span>
            </div>
            <div class="pk4-answer">
              <div class="opts opts-row">
                <?php if ($it['item_type'] === 'focus'): ?>
                  <label class="opt"><input form="<?= $formId ?>" type="radio" name="result[<?= (int) $iid ?>]" value="yes" <?= $res === 'yes' ? 'checked' : '' ?> <?= $canEdit ? '' : 'disabled' ?>> ใช่</label>
                  <label class="opt"><input form="<?= $formId ?>" type="radio" name="result[<?= (int) $iid ?>]" value="no" <?= $res === 'no' ? 'checked' : '' ?> <?= $canEdit ? '' : 'disabled' ?>> ไม่ใช่</label>
                <?php else: ?>
                  <label class="opt"><input form="<?= $formId ?>" type="checkbox" name="result[<?= (int) $iid ?>]" value="done" <?= $res === 'done' ? 'checked' : '' ?> <?= $canEdit ? '' : 'disabled' ?>> ดำเนินการ</label>
                <?php endif; ?>
              </div>
              <div class="pk4-expl">
                <textarea form="<?= $formId ?>" class="input" name="expl[<?= (int) $iid ?>]" rows="2" data-limit="<?= PK4_LIMIT ?>" <?= $canEdit ? '' : 'readonly' ?> placeholder="คำอธิบาย"><?= h($ex) ?></textarea>
                <span class="counter"><?= mb_strlen($ex) ?> / <?= PK4_LIMIT ?></span>
                <?php if ($ex !== ''): ?><button type="button" class="icon-btn" data-copy-text="<?= h($ex) ?>" title="คัดลอกคำอธิบาย"><?= icon('copy', 14) ?></button><?php endif; ?>
              </div>
            </div>
            <?= ic_evidence_list($it['evidence'], $canEv) ?>
            <?php if ($canEv): ?><details class="drill"><summary>แนบหลักฐาน</summary><?= ic_evidence_form('pk4_item', (int) $iid) ?></details><?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ol>
      <?php if ($canEdit && !$onlyNoEv): ?>
        <div class="btn-row pk4-actions">
          <button class="btn btn-sm" form="<?= $formId ?>" name="action" value="save_principle">บันทึก</button>
          <?php if (!$st['done']): ?><button class="btn btn-sm btn-ok" form="<?= $formId ?>" name="action" value="confirm_principle"><?= icon('check', 14) ?> บันทึกยืนยันหลักการ</button>
          <?php else: ?><button class="btn btn-sm btn-ghost" form="<?= $formId ?>" name="action" value="unconfirm_principle">ยกเลิกการยืนยันเพื่อแก้ไข</button><?php endif; ?>
        </div>
      <?php endif; ?>
    </details>
  <?php endforeach; ?>

  <?php if (!$onlyNoEv): ?>
  <div class="pk4-comment card card-pad">
    <h3 class="h3">ความคิดเห็นของสถานศึกษา — องค์ประกอบที่ <?= (int) $c['no'] ?></h3>
    <?php if ($cm && $cm['locked']): ?>
      <p class="prose"><?= nl2br(h($cm['comment'])) ?></p>
      <p class="hint"><?= icon('check', 14) ?> ยืนยันแล้ว แก้ไขไม่ได้ <button type="button" class="icon-btn" data-copy-text="<?= h($cm['comment']) ?>" title="คัดลอก"><?= icon('copy', 14) ?></button></p>
      <?php if (has_role('admin')): ?><form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="component_id" value="<?= (int) $cid ?>"><button class="link-btn" name="action" value="comment_unlock" data-confirm="ปลดล็อกความคิดเห็นที่ยืนยันแล้ว?">ปลดล็อก (ผู้ดูแลระบบ)</button></form><?php endif; ?>
    <?php elseif (!$allDone): ?>
      <?php if ($cm && $cm['comment']): ?><p class="prose muted"><?= nl2br(h($cm['comment'])) ?></p><?php endif; ?>
      <p class="hint">เปิดให้บันทึกเมื่อยืนยันครบทุกหลักการขององค์ประกอบนี้ (เหมือนระบบ สอศ.)</p>
    <?php elseif ($canEdit): ?>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="component_id" value="<?= (int) $cid ?>">
        <textarea class="input" name="comment" rows="4"><?= h($cm['comment'] ?? '') ?></textarea>
        <div class="btn-row"><button class="btn btn-sm" name="action" value="comment_save">บันทึกร่าง</button>
          <button class="btn btn-sm btn-ok" name="action" value="comment_lock" data-confirm="ยืนยันความคิดเห็น? ยืนยันแล้วแก้ไขไม่ได้">ยืนยันความคิดเห็น</button></div>
      </form>
    <?php endif; ?>
  </div>
  <?php endif; ?>
</section>
<?php endforeach; ?>
<?php
layout_end();
