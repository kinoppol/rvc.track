<?php
declare(strict_types=1);

require_role('admin', 'coordinator', 'viewer');
$search = (string) input('q');
$year = input_int('year');

$where = ['1=1'];
$params = [];
if ($year) {
    $where[] = 'r.fiscal_year = ?';
    $params[] = $year;
}
if ($search !== '') {
    $where[] = '(r.title LIKE ? OR r.tags LIKE ? OR r.ovec_source LIKE ? OR s.values_json LIKE ? OR s.note LIKE ?)';
    $like = '%' . $search . '%';
    array_push($params, $like, $like, $like, '%' . trim(json_encode($search, JSON_UNESCAPED_UNICODE), '"') . '%', $like);
}
$rows = q_all('SELECT s.*, r.title, r.code, r.fiscal_year, r.round_label, r.data_as_of, r.tags, r.id AS rid, u.full_name
    FROM rollup_snapshots s JOIN requests r ON r.id = s.request_id LEFT JOIN users u ON u.id = s.created_by
    WHERE ' . implode(' AND ', $where) . ' ORDER BY s.sent_on DESC, s.id DESC LIMIT 200', $params);
$years = q_all('SELECT DISTINCT r.fiscal_year FROM rollup_snapshots s JOIN requests r ON r.id = s.request_id ORDER BY 1 DESC');

layout_start('คลังข้อมูลที่ส่งแล้ว', 'library');
page_head('คลังข้อมูลที่ส่งแล้ว', 'ตัวเลขทุกชุดที่เคยส่ง สอศ. พร้อมที่มา', '', 'เมื่อถูกถามข้อมูลลักษณะเดิม ค้นที่นี่ก่อน — ดูได้ว่าเคยส่งเท่าไร เมื่อไร ใครให้ข้อมูล แล้วทำสำเนาคำขอเพื่อเก็บรอบใหม่โดยไม่ต้องเริ่มจากศูนย์');
?>
<form class="filters" method="get">
  <input type="hidden" name="r" value="library">
  <label class="search search-wide"><?= icon('search', 16) ?><input class="input" name="q" value="<?= h($search) ?>" placeholder="เช่น คอมพิวเตอร์, ผู้สำเร็จการศึกษา, ทวิภาคี, CEFR"></label>
  <select class="input" name="year"><option value="0">ทุกปีงบ</option><?php foreach ($years as $y): ?><option <?= $year === (int) $y['fiscal_year'] ? 'selected' : '' ?>><?= (int) $y['fiscal_year'] ?></option><?php endforeach; ?></select>
  <button class="btn" type="submit">ค้นหา</button>
</form>

<?php if (!$rows): ?>
  <div class="empty"><h2><?= $search !== '' ? 'ไม่พบข้อมูลที่ตรงกับ “' . h($search) . '”' : 'ยังไม่มีข้อมูลที่บันทึกการส่ง' ?></h2><p>เมื่อกด “บันทึกว่าส่ง สอศ. แล้ว” ในหน้าพร้อมส่ง ตัวเลขชุดนั้นจะถูกเก็บไว้ที่นี่</p></div>
<?php endif; ?>

<div class="library">
<?php foreach ($rows as $s): $vals = json_arr($s['values_json']); ?>
  <article class="libcard">
    <header>
      <div class="kicker"><?= h($s['code']) ?> · ปีงบ <?= (int) $s['fiscal_year'] ?><?= $s['round_label'] ? ' · ' . h($s['round_label']) : '' ?></div>
      <h2><a href="<?= url('sendout', ['id' => $s['rid']]) ?>"><?= h($s['title']) ?></a></h2>
      <p class="muted">ส่งเมื่อ <?= thai_date($s['sent_on']) ?><?= $s['channel'] ? ' ทาง ' . h($s['channel']) : '' ?> · ข้อมูล ณ <?= thai_date($s['data_as_of']) ?> · จาก <?= (int) $s['contributors'] ?> ชิ้นงาน · บันทึกโดย <?= h($s['full_name'] ?? '—') ?></p>
    </header>
    <table class="grid grid-compact">
      <?php foreach ($vals as $v):
          $hit = $search !== '' && mb_stripos($v['label'], $search) !== false; ?>
        <tr class="<?= $hit ? 'hit' : '' ?>"><td><?= h($v['label']) ?><?= !empty($v['is_estimate']) ? ' <span class="chip chip-est">ประมาณการ</span>' : '' ?></td>
          <td class="n nowrap"><b><?= h(rollup_value_text($v['value'] === null ? null : (float) $v['value'], (int) ($v['decimals'] ?? 0))) ?></b> <?= h($v['unit'] ?? '') ?></td></tr>
      <?php endforeach; ?>
    </table>
    <footer class="btn-row">
      <a class="btn btn-sm btn-ghost" href="<?= url('rollup', ['id' => $s['rid']]) ?>">ดูที่มารายบุคคล</a>
      <?php if (can_manage()): ?><a class="btn btn-sm btn-ghost" href="<?= url('request_form', ['id' => $s['rid']]) ?>#clone"><?= icon('repeat', 16) ?> ทำสำเนาเก็บรอบใหม่</a><?php endif; ?>
    </footer>
  </article>
<?php endforeach; ?>
</div>
<?php
layout_end();
