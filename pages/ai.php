<?php
declare(strict_types=1);

require_role('admin');

$pid = input_int('provider_id');
$prov = $pid ? q_one('SELECT * FROM ai_providers WHERE id = ?', [$pid]) : null;
$back = static function (?int $anchor = null): never {
    header('Location: ' . url('ai') . ($anchor ? '#p' . $anchor : ''), true, 303);
    exit;
};
$validUrl = static fn (string $u): bool => (bool) preg_match('#^https?://[^\s/$.?\#][^\s]*$#i', $u) && mb_strlen($u) <= 255;

if (is_post()) {
    $action = (string) input('action');

    if ($action === 'settings') {
        setting_set('ai_enabled', input('ai_enabled') === '1' ? '1' : '0');
        setting_set('ai_roles', input('ai_roles') === 'manage' ? 'manage' : 'all');
        setting_set('ai_default_model', (string) input_int('ai_default_model'));
        audit('ai.settings', 'settings');
        flash('ok', 'บันทึกการตั้งค่าผู้ช่วย AI แล้ว');
        $back();
    }

    if ($action === 'add') {
        $preset = (string) input('preset');
        $pre = ai_presets()[$preset] ?? ai_presets()['custom'];
        $name = trim((string) input('name')) ?: $pre['name'];
        $base = rtrim(trim((string) input('base_url')), '/');
        $auth = (string) input('auth_style');
        if (!$validUrl($base)) {
            flash('error', 'base URL ต้องขึ้นต้นด้วย http:// หรือ https://');
            $back();
        }
        q('INSERT INTO ai_providers (name, preset, base_url, auth_style, is_external, is_enabled, sort_order) VALUES (?,?,?,?,?,1,?)', [
            mb_substr($name, 0, 100), isset(ai_presets()[$preset]) ? $preset : 'custom', $base,
            isset(ai_auth_styles()[$auth]) ? $auth : $pre['auth_style'], input('is_external') === '1' ? 1 : 0,
            (int) q_val('SELECT COALESCE(MAX(sort_order),0)+1 FROM ai_providers'),
        ]);
        $newId = (int) db()->lastInsertId();
        $key = trim((string) ($_POST['api_key'] ?? ''));
        if ($key !== '' && !ai_save_key($newId, $key)) {
            flash('error', 'เขียนคีย์ลง config/config.php ไม่ได้ — ตรวจสิทธิ์เขียนโฟลเดอร์ config');
        }
        audit('ai.provider_add', 'ai_provider', $newId, ['preset' => $preset]);
        flash('ok', 'เพิ่ม ' . $name . ' แล้ว — กด “ทดสอบและดึงรายชื่อโมเดล” แล้วเลือกโมเดลที่จะเปิดใช้');
        $back($newId);
    }

    if (!$prov) {
        flash('error', 'ไม่พบผู้ให้บริการนี้');
        $back();
    }
    $pid = (int) $prov['id'];

    if ($action === 'update') {
        $base = rtrim(trim((string) input('base_url')), '/');
        if (!$validUrl($base)) {
            flash('error', 'base URL ต้องขึ้นต้นด้วย http:// หรือ https://');
            $back($pid);
        }
        $auth = (string) input('auth_style');
        q('UPDATE ai_providers SET name = ?, base_url = ?, auth_style = ?, is_external = ?, is_enabled = ? WHERE id = ?', [
            mb_substr(trim((string) input('name')) ?: $prov['name'], 0, 100), $base, isset(ai_auth_styles()[$auth]) ? $auth : $prov['auth_style'],
            input('is_external') === '1' ? 1 : 0, input('is_enabled') === '1' ? 1 : 0, $pid,
        ]);
        $key = trim((string) ($_POST['api_key'] ?? ''));
        if (input('remove_key') === '1') {
            ai_save_key($pid, null);
        } elseif ($key !== '' && !ai_save_key($pid, $key)) {
            flash('error', 'เขียนคีย์ลง config/config.php ไม่ได้ — ตรวจสิทธิ์เขียนโฟลเดอร์ config');
        }
        audit('ai.provider_update', 'ai_provider', $pid, ['key_changed' => $key !== '' || input('remove_key') === '1']);
        flash('ok', 'บันทึก ' . $prov['name'] . ' แล้ว');
        $back($pid);
    }

    if ($action === 'test') {
        $prov = q_one('SELECT * FROM ai_providers WHERE id = ?', [$pid]);
        $r = ai_fetch_models($prov);
        q('UPDATE ai_providers SET last_test_at = NOW(), last_test_ok = ?, last_test_msg = ? WHERE id = ?', [$r['ok'] ? 1 : 0, mb_substr($r['ok'] ? 'พบ ' . count($r['models']) . ' โมเดล' : $r['error'], 0, 255), $pid]);
        $added = 0;
        foreach ($r['models'] as $mid) {
            $added += q('INSERT IGNORE INTO ai_models (provider_id, model_id) VALUES (?, ?)', [$pid, $mid])->rowCount();
        }
        audit('ai.provider_test', 'ai_provider', $pid, ['ok' => $r['ok'], 'models' => count($r['models'])]);
        flash($r['ok'] ? 'ok' : 'error', $r['ok']
            ? 'เชื่อมต่อ ' . $prov['name'] . ' ได้ · พบ ' . count($r['models']) . ' โมเดล' . ($added ? ' (ใหม่ ' . $added . ')' : '') . ($r['error'] ? ' — ' . $r['error'] : '') . ' · เลือกโมเดลที่จะเปิดใช้ด้านล่าง'
            : 'เชื่อมต่อ ' . $prov['name'] . ' ไม่สำเร็จ: ' . $r['error']);
        $back($pid);
    }

    if ($action === 'models') {
        $on = array_map('intval', (array) input('enabled', []));
        q('UPDATE ai_models SET is_enabled = 0 WHERE provider_id = ?', [$pid]);
        if ($on) {
            q('UPDATE ai_models SET is_enabled = 1 WHERE provider_id = ? AND id IN (' . implode(',', array_fill(0, count($on), '?')) . ')', array_merge([$pid], $on));
        }
        foreach ((array) input('label', []) as $mid => $lbl) {
            q('UPDATE ai_models SET label = ? WHERE id = ? AND provider_id = ?', [trim((string) $lbl) !== '' ? mb_substr(trim((string) $lbl), 0, 191) : null, (int) $mid, $pid]);
        }
        $manual = trim((string) input('manual_model'));
        if ($manual !== '' && mb_strlen($manual) <= 191) {
            q('INSERT INTO ai_models (provider_id, model_id, is_enabled) VALUES (?, ?, 1) ON DUPLICATE KEY UPDATE is_enabled = 1', [$pid, $manual]);
        }
        if (input('reset_tools') === '1') {
            q('UPDATE ai_models SET supports_tools = 1 WHERE provider_id = ?', [$pid]);
        }
        audit('ai.models', 'ai_provider', $pid, ['enabled' => count($on) + ($manual !== '' ? 1 : 0)]);
        flash('ok', 'บันทึกโมเดลที่เปิดใช้ของ ' . $prov['name'] . ' แล้ว');
        $back($pid);
    }

    if ($action === 'delete') {
        q('DELETE FROM ai_providers WHERE id = ?', [$pid]);
        ai_save_key($pid, null);
        audit('ai.provider_delete', 'ai_provider', $pid);
        flash('ok', 'ลบ ' . $prov['name'] . ' และคีย์ของบริการนี้แล้ว');
        $back();
    }
    $back();
}

$providers = q_all('SELECT * FROM ai_providers ORDER BY sort_order, id');
$models = [];
foreach (q_all('SELECT * FROM ai_models ORDER BY is_enabled DESC, model_id') as $m) {
    $models[(int) $m['provider_id']][] = $m;
}
$available = ai_available_models();
$presets = ai_presets();
$enabled = ai_enabled();
$uses = (int) q_val("SELECT COUNT(*) FROM audit_log WHERE action = 'ai.chat' AND created_at >= NOW() - INTERVAL 30 DAY");

layout_start('ผู้ช่วย AI', 'ai');
page_head('ผู้ช่วย AI', 'ไอคอนลอยมุมจอ · ทำงานตามสิทธิ์ของผู้ใช้', '', 'เชื่อม LLM ได้หลายเจ้า (OpenRouter, Google AI Studio, ThaiLLM, Ollama หรือเซิร์ฟเวอร์ที่รองรับ OpenAI API) เปิดได้ทีละตัวหรือหลายตัวให้ผู้ใช้เลือก คีย์ API เก็บใน <code>config/config.php</code> เท่านั้น ไม่อยู่ในฐานข้อมูลหรือ git');
?>
<section class="figures">
  <a class="figure fig-green <?= $enabled && $available ? '' : 'figure-warn' ?>" href="#ai-settings"><?= fig_ic('st-power') ?><b class="small-fig"><?= $enabled ? ($available ? 'เปิดอยู่' : 'ยังไม่มีโมเดล') : 'ปิดอยู่' ?></b><span>สถานะผู้ช่วย AI</span></a>
  <a class="figure fig-blue" href="#ai-providers"><?= fig_ic('st-server') ?><b><?= count($providers) ?></b><span>ผู้ให้บริการ API</span></a>
  <a class="figure fig-violet" href="#ai-providers"><?= fig_ic('st-cpu') ?><b><?= count($available) ?></b><span>โมเดลที่ผู้ใช้เลือกได้</span></a>
  <a class="figure fig-amber" href="<?= url('audit', ['a' => 'ai.chat']) ?>"><?= fig_ic('st-chat') ?><b><?= $uses ?></b><span>ข้อความใน 30 วัน</span></a>
</section>

<form method="post" class="card card-pad ai-settings" id="ai-settings">
  <?= csrf_field() ?><input type="hidden" name="action" value="settings">
  <label class="check"><input type="checkbox" name="ai_enabled" value="1" <?= $enabled ? 'checked' : '' ?>> <b>เปิดใช้ผู้ช่วย AI</b> (แสดงไอคอนลอยทุกหน้า)</label>
  <label class="field"><span>ผู้ที่ใช้ได้</span><select class="input" name="ai_roles">
    <option value="all" <?= setting('ai_roles', 'all') === 'all' ? 'selected' : '' ?>>ผู้ใช้ทุกคน</option>
    <option value="manage" <?= setting('ai_roles', 'all') === 'manage' ? 'selected' : '' ?>>เฉพาะผู้ประสานและผู้ดูแลระบบ</option></select></label>
  <label class="field"><span>โมเดลเริ่มต้น</span><select class="input" name="ai_default_model"><option value="0">— ตัวแรกในรายการ —</option>
    <?php foreach ($available as $m): ?><option value="<?= (int) $m['id'] ?>" <?= (int) setting('ai_default_model', '0') === (int) $m['id'] ? 'selected' : '' ?>><?= h($m['provider'] . ' · ' . ($m['label'] ?: $m['model_id'])) ?></option><?php endforeach; ?></select></label>
  <button class="btn btn-primary btn-sm" type="submit"><?= icon('check', 16) ?> บันทึก</button>
</form>

<div class="callout callout-info ai-pdpa"><b>PDPA</b> ผู้ช่วยเห็นเฉพาะสิ่งที่ผู้ใช้คนนั้นมีสิทธิ์เห็น บันทึกได้แค่ร่าง (ส่งข้อมูลและแนบหลักฐานต้องทำเองในหน้าเว็บ) ตัวชี้วัดได้เฉพาะยอดรวม
  และถ้าผู้ให้บริการติดป้าย “นอกวิทยาลัย” ระบบจะไม่ส่งรายชื่อบุคคลออกไป และเตือนผู้ใช้ไม่ให้พิมพ์ข้อมูลส่วนบุคคล · บันทึกการใช้งานเก็บเฉพาะว่าใครใช้โมเดลใดและเครื่องมือใด ไม่เก็บข้อความสนทนา</div>

<div id="ai-providers"></div>
<?php foreach ($providers as $p): $pid = (int) $p['id']; $ms = $models[$pid] ?? []; $on = count(array_filter($ms, static fn ($m) => $m['is_enabled'])); $hasKey = ai_has_key($pid); ?>
<section class="block ai-prov" id="p<?= $pid ?>">
  <div class="block-head">
    <h2 class="h2"><?= icon('chat') ?> <?= h($p['name']) ?>
      <?= $p['is_enabled'] ? '<span class="chip chip-mig-applied">เปิด</span>' : '<span class="chip">ปิด</span>' ?>
      <?= $p['is_external'] ? '<span class="chip chip-ext">นอกวิทยาลัย</span>' : '<span class="chip chip-int">ในวิทยาลัย</span>' ?></h2>
    <form method="post" class="inline" data-busy-overlay="กำลังทดสอบการเชื่อมต่อ" data-busy-steps="เชื่อมต่อ <?= h($p['name']) ?>|ดึงรายชื่อโมเดล|บันทึกผล">
      <?= csrf_field() ?><input type="hidden" name="provider_id" value="<?= $pid ?>">
      <button class="btn btn-sm btn-primary" name="action" value="test" <?= !$hasKey && $p['auth_style'] !== 'none' ? 'disabled title="ใส่คีย์ก่อน"' : '' ?>><?= icon('repeat', 16) ?> ทดสอบและดึงรายชื่อโมเดล</button></form>
  </div>
  <div class="cols cols-2">
    <form method="post" class="card card-pad ai-pform">
      <?= csrf_field() ?><input type="hidden" name="action" value="update"><input type="hidden" name="provider_id" value="<?= $pid ?>">
      <label class="field"><span>ชื่อ</span><input class="input" name="name" value="<?= h($p['name']) ?>" maxlength="100"></label>
      <label class="field"><span>Base URL</span><input class="input mono" name="base_url" value="<?= h($p['base_url']) ?>"></label>
      <div class="proxy-grid">
        <label class="field"><span>วิธีส่งคีย์</span><select class="input" name="auth_style"><?php foreach (ai_auth_styles() as $k => $v): ?><option value="<?= $k ?>" <?= $p['auth_style'] === $k ? 'selected' : '' ?>><?= h($v) ?></option><?php endforeach; ?></select></label>
        <label class="field"><span>คีย์ API <?= $hasKey ? '<span class="chip chip-mig-applied">ตั้งแล้ว</span>' : ($p['auth_style'] === 'none' ? '' : '<span class="chip chip-mig-orphan">ยังไม่มี</span>') ?></span>
          <input class="input mono" type="password" name="api_key" autocomplete="off" placeholder="<?= $hasKey ? 'เว้นว่าง = ใช้คีย์เดิม' : 'วางคีย์ที่นี่' ?>"></label>
      </div>
      <label class="check"><input type="checkbox" name="is_enabled" value="1" <?= $p['is_enabled'] ? 'checked' : '' ?>> เปิดให้ผู้ใช้เลือกบริการนี้</label>
      <label class="check"><input type="checkbox" name="is_external" value="1" <?= $p['is_external'] ? 'checked' : '' ?>> ส่งข้อมูลออกนอกวิทยาลัย (ไม่ส่งรายชื่อบุคคล + เตือนผู้ใช้)</label>
      <?php if ($hasKey): ?><label class="check small"><input type="checkbox" name="remove_key" value="1"> ลบคีย์ออกจาก config</label><?php endif; ?>
      <?php if ($p['last_test_at']): ?><p class="hint">ทดสอบล่าสุด <?= thai_date($p['last_test_at'], true) ?> · <?= $p['last_test_ok'] ? '<b class="ok-text">สำเร็จ</b>' : '<b class="warn-text">ไม่สำเร็จ</b>' ?> <?= h((string) $p['last_test_msg']) ?></p><?php endif; ?>
      <div class="btn-row"><button class="btn btn-sm" type="submit"><?= icon('check', 16) ?> บันทึก</button>
        <button class="btn btn-sm btn-ghost" name="action" value="delete" data-confirm="ลบ <?= h($p['name']) ?> พร้อมคีย์และรายการโมเดล?"><?= icon('trash', 16) ?> ลบ</button></div>
    </form>

    <form method="post" class="card card-pad ai-models">
      <?= csrf_field() ?><input type="hidden" name="action" value="models"><input type="hidden" name="provider_id" value="<?= $pid ?>">
      <h3 class="h3">โมเดลที่เปิดให้ใช้ <span class="count"><?= $on ?>/<?= count($ms) ?></span></h3>
      <?php if ($ms): ?>
        <input class="input input-sm" type="search" placeholder="ค้นหาโมเดล…" data-filter-list="#ml<?= $pid ?>">
        <ul class="ai-mlist" id="ml<?= $pid ?>">
          <?php foreach ($ms as $m): ?>
            <li data-filter-text="<?= h(mb_strtolower($m['model_id'] . ' ' . $m['label'])) ?>"><label class="check"><input type="checkbox" name="enabled[]" value="<?= (int) $m['id'] ?>" <?= $m['is_enabled'] ? 'checked' : '' ?>>
              <code><?= h($m['model_id']) ?></code><?= $m['supports_tools'] ? '' : ' <small class="muted" title="โมเดลนี้เรียกเครื่องมือไม่ได้ จะตอบได้แต่ทำงานในระบบไม่ได้">คุยอย่างเดียว</small>' ?></label>
              <?php if ($m['is_enabled']): ?><input class="input input-sm" name="label[<?= (int) $m['id'] ?>]" value="<?= h((string) $m['label']) ?>" placeholder="ชื่อที่ผู้ใช้เห็น (ถ้าไม่ใส่ใช้ชื่อโมเดล)"><?php endif; ?></li>
          <?php endforeach; ?>
        </ul>
      <?php else: ?><p class="muted small">ยังไม่มีรายการ — กด “ทดสอบและดึงรายชื่อโมเดล” หรือพิมพ์ชื่อโมเดลเองด้านล่าง</p><?php endif; ?>
      <label class="field"><span>เพิ่มชื่อโมเดลเอง <small class="muted">(เช่น /model ของ ThaiLLM)</small></span><input class="input input-sm mono" name="manual_model" maxlength="191"></label>
      <?php if (array_filter($ms, static fn ($m) => !$m['supports_tools'])): ?><label class="check small"><input type="checkbox" name="reset_tools" value="1"> ลองให้โมเดล “คุยอย่างเดียว” ใช้เครื่องมืออีกครั้ง</label><?php endif; ?>
      <button class="btn btn-sm" type="submit"><?= icon('check', 16) ?> บันทึกโมเดลที่เปิดใช้</button>
    </form>
  </div>
</section>
<?php endforeach; ?>

<section class="block">
  <h2 class="h2"><?= icon('plus') ?> เพิ่มผู้ให้บริการ API</h2>
  <form method="post" class="card card-pad ai-pform" data-ai-preset-form>
    <?= csrf_field() ?><input type="hidden" name="action" value="add">
    <div class="opts ai-presets">
      <?php $first = true; foreach ($presets as $k => $pr): ?>
        <label class="opt"><input type="radio" name="preset" value="<?= $k ?>" <?= $first ? 'checked' : '' ?> data-name="<?= h($pr['name']) ?>" data-base="<?= h($pr['base_url']) ?>" data-auth="<?= $pr['auth_style'] ?>" data-ext="<?= $pr['is_external'] ?>" data-hint="<?= h($pr['hint']) ?>"><span><?= h($pr['name']) ?></span></label>
      <?php $first = false; endforeach; ?>
    </div>
    <p class="hint" data-preset-hint><?= h($presets['openrouter']['hint']) ?></p>
    <div class="proxy-grid">
      <label class="field"><span>ชื่อ</span><input class="input" name="name" value="<?= h($presets['openrouter']['name']) ?>" maxlength="100"></label>
      <label class="field"><span>วิธีส่งคีย์</span><select class="input" name="auth_style"><?php foreach (ai_auth_styles() as $k => $v): ?><option value="<?= $k ?>" <?= $k === 'bearer' ? 'selected' : '' ?>><?= h($v) ?></option><?php endforeach; ?></select></label>
    </div>
    <label class="field"><span>Base URL</span><input class="input mono" name="base_url" value="<?= h($presets['openrouter']['base_url']) ?>" required></label>
    <label class="field"><span>คีย์ API <small class="muted">(เก็บใน config/config.php เท่านั้น)</small></span><input class="input mono" type="password" name="api_key" autocomplete="off"></label>
    <label class="check"><input type="checkbox" name="is_external" value="1" checked> ส่งข้อมูลออกนอกวิทยาลัย</label>
    <button class="btn btn-primary btn-sm" type="submit"><?= icon('plus', 16) ?> เพิ่ม</button>
  </form>
</section>
<?php
layout_end();
