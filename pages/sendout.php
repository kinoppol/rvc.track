<?php
declare(strict_types=1);

require_role('admin', 'coordinator', 'viewer');
$id = input_int('id');
$req = load_request_or_404($id);

if (is_post() && can_manage() && input('action') === 'mark_sent') {
    $calc = rollup_compute($id);
    $values = [];
    foreach ($calc['items'] as $key => $r) {
        $values[] = [
            'key' => $key, 'label' => $r['item']['label'], 'unit' => $r['item']['unit'],
            'value' => $r['value'], 'decimals' => (int) $r['item']['decimals'],
            'is_estimate' => (int) $r['item']['is_estimate'], 'method' => $r['item']['method_note'] ?: ($r['indicator']['desc'] ?? null),
            'source' => isset($r['indicator']) ? ['indicator' => $r['item']['indicator_key'], 'student_import' => $r['indicator']['import']['id'] ?? null] : null,
            'contributors' => count($r['contrib']),
            'check_ok' => $r['check'] ? $r['check']['ok'] : null,
        ];
    }
    $sentOn = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) input('sent_on')) ? (string) input('sent_on') : date('Y-m-d');
    q('INSERT INTO rollup_snapshots (request_id, sent_on, channel, note, values_json, contributors, created_by) VALUES (?,?,?,?,?,?,?)', [
        $id, $sentOn, (string) input('channel') ?: null, (string) input('note') ?: null,
        json_encode($values, JSON_UNESCAPED_UNICODE), $calc['counted'], user_id(),
    ]);
    q("UPDATE requests SET status = 'sent' WHERE id = ?", [$id]);
    audit('request.sent', 'request', $id, ['snapshot' => (int) db()->lastInsertId()]);
    flash('ok', 'บันทึกการส่งแล้ว ตัวเลขชุดนี้ถูกเก็บไว้ในคลังข้อมูล ค้นย้อนหลังได้');
    redirect('sendout', ['id' => $id]);
}

$calc = rollup_compute($id);
$fieldById = array_column(request_fields($id), null, 'id');
$snaps = q_all('SELECT s.*, u.full_name FROM rollup_snapshots s LEFT JOIN users u ON u.id = s.created_by WHERE s.request_id = ? ORDER BY s.id DESC', [$id]);
$lastSnap = $snaps ? array_column(json_arr($snaps[0]['values_json']), null, 'key') : [];
$problems = array_filter($calc['items'], static fn ($r) => $r['error'] || ($r['check'] && !$r['check']['ok']));
$estimates = array_filter($calc['items'], static fn ($r) => (int) $r['item']['is_estimate'] === 1);
$waiting = array_filter($calc['assignments'], static fn ($a) => !in_array($a['status'], $calc['statuses'], true));

layout_start('พร้อมส่ง · ' . $req['title'], 'requests');
request_header($req, 'sendout');
?>
<div class="cols cols-main">
  <div>
    <section class="sheet" id="sheet">
      <header class="sheet-head">
        <div>
          <div class="kicker"><?= h(college_name()) ?></div>
          <h2><?= h($req['title']) ?></h2>
          <p>ข้อมูล ณ วันที่ <?= thai_date($req['data_as_of']) ?> · รวมจากผู้ให้ข้อมูล <?= $calc['counted'] ?> ชิ้นงาน · พิมพ์เมื่อ <?= thai_date(date('Y-m-d H:i:s'), true) ?></p>
        </div>
        <div class="btn-row noprint">
          <?php if ($req['ovec_url']): ?><a class="btn btn-sm" href="<?= h($req['ovec_url']) ?>" target="_blank" rel="noopener noreferrer">เปิดระบบ สอศ. ↗</a><?php endif; ?>
          <button class="btn btn-sm btn-ghost" type="button" onclick="window.print()"><?= icon('print', 16) ?> พิมพ์</button>
        </div>
      </header>
      <?php if (!$calc['items']): ?>
        <div class="empty empty-sm"><p>ยังไม่มีข้อสรุป — <a href="<?= url('rollup', ['id' => $id]) ?>">กำหนดข้อสรุปตามแบบ สอศ.</a></p></div>
      <?php endif; ?>
      <?php if ($calc['items']): ?><p class="cl-hint noprint">คลิกที่ตัวเลขเพื่อดูที่มาของยอดรวม</p><?php endif; ?>
      <ol class="copylist">
        <?php $no = 0; foreach ($calc['items'] as $key => $r): $it = $r['item']; $no++;
            $txt = $r['value'] === null ? '' : number_format($r['value'], (int) $it['decimals'], '.', '');
            $prev = $lastSnap[$key]['value'] ?? null;
            $changed = $snaps && $prev !== null && $r['value'] !== null && abs((float) $prev - $r['value']) > 0.00001; ?>
          <li class="<?= ($r['error'] || ($r['check'] && !$r['check']['ok'])) ? 'cl-bad' : '' ?>">
            <span class="cl-no"><?= $no ?></span>
            <span class="cl-label"><?= h($it['label']) ?><?php if ($it['is_estimate']): ?> <span class="chip chip-est">ประมาณการ</span><?php endif; ?>
              <?php if ($changed): ?><small class="cl-diff">ส่งครั้งก่อน <?= h(rollup_value_text((float) $prev, (int) $it['decimals'])) ?></small><?php endif; ?></span>
            <span class="cl-val"><button type="button" class="cl-val-btn" data-src-toggle="src-<?= h($key) ?>" aria-expanded="false" aria-controls="src-<?= h($key) ?>" title="คลิกดูที่มาของยอดนี้"><output id="v<?= h($key) ?>"><?= h($txt === '' ? '—' : $txt) ?></output></button> <small><?= h($it['unit'] ?? '') ?></small></span>
            <button class="icon-btn noprint" type="button" data-copy-text="<?= h($txt) ?>" title="คัดลอกตัวเลข" <?= $txt === '' ? 'disabled' : '' ?>><?= icon('copy', 16) ?></button>
            <div class="cl-src noprint" id="src-<?= h($key) ?>" hidden>
              <div class="cl-src-how"><?= icon('sigma', 14) ?> <code class="key"><?= h($key) ?></code> <?= h(rollup_source_text($it, $fieldById)) ?></div>
              <?php if ($r['error']): ?><div class="ritem-err"><?= icon('alert', 14) ?> <?= h($r['error']) ?></div><?php endif; ?>
              <?php if ($it['agg'] === 'formula' && preg_match_all('/\{([A-Za-z0-9_]+)\}/', (string) $it['formula'], $refs)): ?>
                <table class="grid grid-compact">
                  <?php foreach (array_unique($refs[1]) as $rk): $ref = $calc['items'][$rk] ?? null; ?>
                    <tr><td><code class="key"><?= h($rk) ?></code></td><td><?= $ref ? h(mb_strimwidth($ref['item']['label'], 0, 110, '…')) : '<span class="muted">ไม่พบข้อสรุปนี้</span>' ?></td><td class="n"><?= $ref ? h(rollup_value_text($ref['value'], (int) $ref['item']['decimals'])) : '—' ?></td></tr>
                  <?php endforeach; ?>
                </table>
              <?php elseif ($it['agg'] === 'manual'): ?>
                <p class="small"><?= $it['method_note'] ? nl2br(h($it['method_note'])) : '<span class="muted">ไม่มีหมายเหตุว่าได้ตัวเลขมาอย่างไร</span>' ?></p>
              <?php elseif ($it['agg'] === 'indicator' && !empty($r['indicator'])): ?>
                <p class="small">เงื่อนไข: <?= h($r['indicator']['desc']) ?><?php if (can_view_all()): ?> · <a href="<?= url('indicators', ['k' => $it['indicator_key']] + ['ip' => json_arr($it['indicator_params'])]) ?>">ดูรายละเอียด</a><?php endif; ?></p>
              <?php elseif ($r['contrib']): $sumC = 0.0; ?>
                <table class="grid grid-compact cl-src-tbl">
                  <thead><tr><th>ผู้ให้ข้อมูล</th><th>ขอบเขต</th><th>สถานะ</th><th class="n">ค่า</th></tr></thead>
                  <tbody>
                  <?php foreach ($r['contrib'] as $aid => $v): $as = $calc['assignments'][$aid]; $sumC += (float) $v; ?>
                    <tr><td><a href="<?= url('submission', ['id' => $aid]) ?>"><?= h($as['full_name']) ?></a></td><td class="muted"><?= h($as['scope_label']) ?></td><td><?= status_chip($as['status']) ?></td><td class="n"><?= h(rollup_value_text((float) $v, (int) $it['decimals'])) ?></td></tr>
                  <?php endforeach; ?>
                  </tbody>
                  <?php if (in_array($it['agg'], ['sum', 'count_rows', 'count_assign'], true)): ?><tfoot><tr><td colspan="3">รวม <?= count($r['contrib']) ?> ชิ้นงาน</td><td class="n"><?= h(rollup_value_text($sumC, (int) $it['decimals'])) ?></td></tr></tfoot><?php endif; ?>
                </table>
              <?php else: ?>
                <p class="small muted">ยังไม่มีผู้ให้ข้อมูลที่ถูกนับในยอดนี้</p>
              <?php endif; ?>
              <?php if ($r['missing']): ?><p class="small muted">ไม่ได้ตอบข้อนี้ <?= count($r['missing']) ?> คน: <?= h(implode(', ', array_map(static fn ($a) => $calc['assignments'][$a]['full_name'] ?? '?', array_slice($r['missing'], 0, 12)))) ?><?= count($r['missing']) > 12 ? ' …' : '' ?></p><?php endif; ?>
              <?php if ($it['method_note'] && $it['agg'] !== 'manual'): ?><p class="small muted">หมายเหตุ: <?= h($it['method_note']) ?></p><?php endif; ?>
            </div>
          </li>
        <?php endforeach; ?>
      </ol>
      <footer class="sheet-foot">
        <div>ผู้รวบรวม ........................................ <br><?= h(setting('owner_unit', 'งานติดตามและประเมินผลการอาชีวศึกษา')) ?></div>
        <div>ผู้รับรองข้อมูล ........................................ <br>ผู้อำนวยการ / รองผู้อำนวยการ</div>
      </footer>
    </section>
  </div>

  <aside class="noprint">
    <section class="card card-pad">
      <h3 class="h3">ตรวจก่อนส่ง</h3>
      <ul class="checks">
        <li class="<?= $waiting ? 'warn' : 'ok' ?>"><?= icon($waiting ? 'alert' : 'check', 16) ?> <?= $waiting ? 'ยังไม่นับ ' . count($waiting) . ' ชิ้นงาน (ยังไม่ส่ง/ไม่ผ่านตรวจ)' : 'นับครบทุกชิ้นงานที่มอบหมาย' ?></li>
        <li class="<?= $problems ? 'warn' : 'ok' ?>"><?= icon($problems ? 'alert' : 'check', 16) ?> <?= $problems ? count($problems) . ' ข้อสรุปขัดกฎตรวจสอบหรือคำนวณไม่ได้' : 'ผ่านการตรวจความสอดคล้อง' ?></li>
        <li class="<?= $estimates ? 'warn' : 'ok' ?>"><?= icon($estimates ? 'alert' : 'check', 16) ?> <?= $estimates ? count($estimates) . ' ข้อยังเป็นค่าประมาณการ' : 'ไม่มีค่าประมาณการ' ?></li>
      </ul>
      <?php if ($waiting): ?><details class="drill"><summary>ดูรายชื่อ</summary><ul class="plain"><?php foreach ($waiting as $w): ?><li><?= h($w['full_name']) ?> — <?= h(assignment_status_labels()[$w['status']]) ?></li><?php endforeach; ?></ul></details><?php endif; ?>
    </section>
    <?php if (can_manage() && $calc['items']): ?>
    <form method="post" class="card card-pad">
      <?= csrf_field() ?><input type="hidden" name="action" value="mark_sent">
      <h3 class="h3"><?= icon('send', 16) ?> บันทึกว่าส่ง สอศ. แล้ว</h3>
      <p class="hint">เก็บสำเนาตัวเลขชุดนี้ไว้ เมื่อถูกถามซ้ำจะค้นได้จาก “คลังข้อมูลที่ส่งแล้ว” พร้อมที่มารายบุคคล</p>
      <label class="field"><span>วันที่ส่ง</span><input class="input" type="date" name="sent_on" value="<?= date('Y-m-d') ?>"></label>
      <label class="field"><span>ช่องทาง</span><input class="input" name="channel" placeholder="Google Form / ระบบ EMVS / หนังสือราชการ"></label>
      <label class="field"><span>หมายเหตุ</span><textarea class="input" name="note" rows="2" placeholder="เลขที่หนังสือนำส่ง / ผู้ลงนาม"></textarea></label>
      <button class="btn btn-primary btn-block" type="submit" <?= $problems ? 'data-confirm="ยังมีข้อสรุปที่ขัดกฎตรวจสอบ ยืนยันบันทึกการส่ง?"' : '' ?>>บันทึกการส่ง</button>
    </form>
    <?php endif; ?>
    <?php if ($snaps): ?>
    <section class="card card-pad">
      <h3 class="h3">ประวัติการส่ง</h3>
      <?php foreach ($snaps as $s): ?>
        <details class="drill snap">
          <summary><b><?= thai_date($s['sent_on']) ?></b> <?= h($s['channel'] ?: '') ?> <small>โดย <?= h($s['full_name'] ?? '—') ?></small></summary>
          <?php if ($s['note']): ?><p class="small"><?= nl2br(h($s['note'])) ?></p><?php endif; ?>
          <table class="grid grid-compact"><?php foreach (json_arr($s['values_json']) as $v): ?>
            <tr><td><code class="key"><?= h($v['key']) ?></code></td><td><?= h(mb_strimwidth($v['label'], 0, 70, '…')) ?></td><td class="n"><?= h(rollup_value_text($v['value'] === null ? null : (float) $v['value'], (int) $v['decimals'])) ?> <?= h($v['unit'] ?? '') ?></td></tr>
          <?php endforeach; ?></table>
        </details>
      <?php endforeach; ?>
    </section>
    <?php endif; ?>
  </aside>
</div>
<?php
layout_end();
