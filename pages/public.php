<?php
declare(strict_types=1);

/*
 * Public landing page: anyone can see the totals of requests that were published.
 * No login. Shows roll-up totals only — no names, per-person numbers, notes or files.
 */

$me = current_user();
$id = input_int('id');
$req = $id ? public_request($id) : null;
if ($id && !$req) {
    http_response_code(404);
}

layout_start($req ? $req['title'] : 'ผลการรวบรวมข้อมูล', '', ['body_class' => 'page-public']);

$topbar = static function () use ($me): void { ?>
  <header class="pub-top">
    <a class="brand" href="<?= url('public') ?>">
      <span class="brand-mark" aria-hidden="true"><i></i><i></i><i></i></span>
      <span class="brand-text"><b><?= h(app_name()) ?></b><small><?= h(college_name()) ?></small></span>
    </a>
    <?php if ($me): ?>
      <a class="btn btn-sm" href="<?= url('home') ?>"><?= icon('home', 16) ?> เข้าสู่ระบบงาน</a>
    <?php else: ?>
      <a class="btn btn-sm btn-primary" href="<?= url('login') ?>"><?= icon('key', 16) ?> เข้าสู่ระบบ (บุคลากร)</a>
    <?php endif; ?>
  </header>
<?php };

$foot = static function (): void { ?>
  <footer class="pub-foot">
    <span><?= h(setting('owner_unit', 'งานติดตามและประเมินผลการอาชีวศึกษา')) ?> · <?= h(college_name()) ?></span>
    <span class="muted">แสดงเฉพาะยอดรวม ไม่เปิดเผยข้อมูลรายบุคคล</span>
  </footer>
<?php };

if ($id && !$req) {
    $topbar(); ?>
  <div class="pub-wrap">
    <div class="empty"><h2>ไม่พบผลข้อมูลนี้</h2><p>อาจยังไม่ได้เผยแพร่ หรือยกเลิกการเผยแพร่แล้ว</p><p><a class="btn" href="<?= url('public') ?>">← ดูผลข้อมูลทั้งหมด</a></p></div>
  </div>
<?php $foot(); layout_end(); return;
}

/* ---------- one request ---------- */
if ($req) {
    $res = public_rollup((int) $req['id']);
    [$stText, $stCls] = public_status_text($req);
    $nAssign = (int) q_val('SELECT COUNT(*) FROM assignments WHERE request_id = ?', [$req['id']]);
    $lastSent = q_val('SELECT MAX(sent_on) FROM rollup_snapshots WHERE request_id = ?', [$req['id']]);
    // bar length: compare items that share a unit
    $maxByUnit = [];
    foreach ($res['items'] as $it) {
        if ($it['value'] !== null && $it['value'] > 0) {
            $maxByUnit[$it['unit']] = max($maxByUnit[$it['unit']] ?? 0, (float) $it['value']);
        }
    }
    $topbar(); ?>
  <div class="pub-wrap">
    <a class="pub-back" href="<?= url('public') ?>">← ผลข้อมูลทั้งหมด</a>
    <header class="pub-head">
      <div class="kicker"><?= h($req['code']) ?> · ปีงบประมาณ <?= (int) $req['fiscal_year'] ?><?= $req['round_label'] ? ' · ' . h($req['round_label']) : '' ?></div>
      <h1><?= h($req['title']) ?></h1>
      <div class="pub-chips">
        <?php if ($stText): ?><span class="chip <?= $stCls ?>"><?= h($stText) ?></span><?php endif; ?>
        <?php if ($req['data_as_of']): ?><span class="chip"><?= icon('clock', 14) ?> ข้อมูล ณ <?= thai_date($req['data_as_of']) ?></span><?php endif; ?>
        <span class="chip"><?= icon('users', 14) ?> รวมจากผู้ให้ข้อมูล <?= (int) $res['counted'] ?><?= $nAssign ? ' / ' . $nAssign : '' ?> ราย</span>
        <?php if ($lastSent): ?><span class="chip"><?= icon('send', 14) ?> ส่ง สอศ. <?= thai_date((string) $lastSent) ?></span><?php endif; ?>
      </div>
    </header>

    <?php if ($req['purpose'] || $req['public_note'] || $req['ovec_source']): ?>
    <section class="pub-about">
      <?php if ($req['public_note']): ?><p><?= nl2br(h($req['public_note'])) ?></p><?php endif; ?>
      <?php if ($req['purpose']): ?><p><b>ใช้เพื่อ</b> <?= nl2br(h($req['purpose'])) ?></p><?php endif; ?>
      <?php if ($req['ovec_source']): ?><p class="muted small">ต้นเรื่อง: <?= h($req['ovec_source']) ?></p><?php endif; ?>
    </section>
    <?php endif; ?>

    <?php if ($req['status'] === 'open'): ?>
      <p class="pub-note"><?= icon('alert', 16) ?> ยังเปิดรับข้อมูลอยู่ ตัวเลขด้านล่างเป็นยอดรวมเบื้องต้นจากผู้ที่ส่งแล้ว และอาจเปลี่ยนแปลงได้</p>
    <?php endif; ?>

    <?php if (!$res['items']): ?>
      <div class="empty empty-sm"><p>ยังไม่มีผลสรุปสำหรับเรื่องนี้</p></div>
    <?php else: ?>
    <ol class="pub-items">
      <?php foreach ($res['items'] as $n => $it):
          $pct = ($it['value'] !== null && ($maxByUnit[$it['unit']] ?? 0) > 0) ? max(0, min(100, $it['value'] / $maxByUnit[$it['unit']] * 100)) : 0; ?>
        <li class="pub-item">
          <span class="pub-no"><?= $n + 1 ?></span>
          <div class="pub-label"><?= h($it['label']) ?><?php if ($it['estimate']): ?> <span class="chip chip-est">ประมาณการ</span><?php endif; ?>
            <span class="pub-bar" aria-hidden="true"><i style="width: <?= round($pct, 1) ?>%"></i></span></div>
          <div class="pub-val"><b><?= h($it['text']) ?></b><small><?= h($it['unit']) ?></small></div>
        </li>
      <?php endforeach; ?>
    </ol>
    <?php endif; ?>

    <div class="pub-actions">
      <button class="btn btn-sm" type="button" data-copy-text="<?= h(absolute_url('public', ['id' => $req['id']])) ?>"><?= icon('copy', 15) ?> คัดลอกลิงก์หน้านี้</button>
      <button class="btn btn-sm btn-ghost" type="button" onclick="window.print()">พิมพ์</button>
    </div>
  </div>
<?php $foot(); layout_end(); return;
}

/* ---------- landing ---------- */
$list = public_requests();
$cards = [];
$totalCounted = 0;
foreach ($list as $r) {
    $res = public_rollup((int) $r['id']);
    $totalCounted += $res['counted'];
    $cards[] = ['req' => $r, 'items' => array_slice($res['items'], 0, 3), 'more' => max(0, count($res['items']) - 3), 'counted' => $res['counted']];
}
$years = array_values(array_unique(array_map(static fn ($c) => (int) $c['req']['fiscal_year'], $cards)));
rsort($years);
$lastUpdate = $list ? max(array_map(static fn ($r) => (string) ($r['published_at'] ?? $r['updated_at']), $list)) : null;
$topbar(); ?>
  <div class="pub-wrap">
    <section class="pub-hero">
      <div class="kicker"><?= h(setting('owner_unit', 'งานติดตามและประเมินผลการอาชีวศึกษา')) ?></div>
      <h1>ผลการรวบรวมข้อมูล<br><span><?= h(college_name()) ?></span></h1>
      <p>ยอดรวมของข้อมูลที่วิทยาลัยรวบรวมจากบุคลากรและหน่วยงานภายใน เพื่อรายงานต่อสำนักงานคณะกรรมการการอาชีวศึกษา (สอศ.) และหน่วยงานที่เกี่ยวข้อง — ดูได้โดยไม่ต้องเข้าสู่ระบบ</p>
      <div class="pub-figs">
        <div><b><?= count($cards) ?></b><small>เรื่องที่เผยแพร่</small></div>
        <div><b><?= number_format($totalCounted) ?></b><small>ชิ้นข้อมูลที่นำมารวม</small></div>
        <div><b><?= $lastUpdate ? thai_date(substr($lastUpdate, 0, 10)) : '—' ?></b><small>อัปเดตล่าสุด</small></div>
      </div>
    </section>

    <?php if (!$cards): ?>
      <div class="empty"><h2>ยังไม่มีผลข้อมูลที่เผยแพร่</h2><p>เมื่องานติดตามฯ เผยแพร่ผลสรุปของเรื่องใด จะปรากฏที่หน้านี้</p></div>
    <?php else: ?>
    <div class="pub-tools" data-pub-filter>
      <input class="input" type="search" placeholder="ค้นหาเรื่อง…" data-pub-q aria-label="ค้นหาเรื่อง">
      <?php if (count($years) > 1): ?>
        <select class="input" data-pub-year aria-label="ปีงบประมาณ"><option value="">ทุกปีงบประมาณ</option><?php foreach ($years as $y): ?><option value="<?= $y ?>">ปีงบประมาณ <?= $y ?></option><?php endforeach; ?></select>
      <?php endif; ?>
    </div>
    <div class="pub-grid">
      <?php foreach ($cards as $c): $r = $c['req']; [$stText, $stCls] = public_status_text($r); ?>
        <a class="pub-card" href="<?= url('public', ['id' => $r['id']]) ?>" data-pub-card data-year="<?= (int) $r['fiscal_year'] ?>" data-search="<?= h(mb_strtolower($r['title'] . ' ' . $r['code'] . ' ' . ($r['ovec_source'] ?? '') . ' ' . ($r['tags'] ?? ''))) ?>">
          <div class="pub-card-top"><span class="kicker"><?= h($r['code']) ?> · ปีงบ <?= (int) $r['fiscal_year'] ?></span><?php if ($stText): ?><span class="chip <?= $stCls ?>"><?= h($stText) ?></span><?php endif; ?></div>
          <h2><?= h($r['title']) ?></h2>
          <?php if ($c['items']): ?>
            <ul class="pub-mini">
              <?php foreach ($c['items'] as $it): ?><li><span><?= h(mb_strimwidth($it['label'], 0, 90, '…')) ?></span><b><?= h($it['text']) ?> <small><?= h($it['unit']) ?></small></b></li><?php endforeach; ?>
            </ul>
          <?php else: ?><p class="muted small">ยังไม่มีผลสรุป</p><?php endif; ?>
          <div class="pub-card-foot">
            <span><?= $r['data_as_of'] ? 'ข้อมูล ณ ' . thai_date($r['data_as_of']) : '' ?></span>
            <span>ดูทั้งหมด<?= $c['more'] ? ' (' . (count($c['items']) + $c['more']) . ' ข้อ)' : '' ?> →</span>
          </div>
        </a>
      <?php endforeach; ?>
    </div>
    <p class="dt-empty" data-pub-none hidden>ไม่พบเรื่องที่ค้นหา</p>
    <?php endif; ?>
  </div>
<?php $foot();
layout_end();
