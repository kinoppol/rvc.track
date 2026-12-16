<?php
declare(strict_types=1);

/* ระบบควบคุมภายใน (ปค.4 / ปค.5) — helpers */

const PK4_LIMIT = 150;

function ic_scale_labels(): array
{
    return [1 => 'ต่ำ', 2 => 'ปานกลาง', 3 => 'สูง', 4 => 'สูงมาก'];
}

/** ระดับความเสี่ยงจากเมทริกซ์ 4×4 (โอกาส × ผลกระทบ) */
function ic_level(int $likelihood, int $impact): array
{
    $score = max(1, min(4, $likelihood)) * max(1, min(4, $impact));
    $lv = match (true) {
        $score <= 2 => 1,
        $score <= 4 => 2,
        $score <= 8 => 3,
        default => 4,
    };
    return ['score' => $score, 'level' => $lv, 'label' => ic_scale_labels()[$lv]];
}

function ic_level_chip(int $likelihood, int $impact): string
{
    $l = ic_level($likelihood, $impact);
    return '<span class="chip chip-risk-' . $l['level'] . '" title="โอกาส ' . $likelihood . ' × ผลกระทบ ' . $impact . ' = ' . $l['score'] . '">' . h($l['label']) . '</span>';
}

function ic_objective_labels(): array
{
    return [
        'operations' => 'ดำเนินงานให้บรรลุเป้าหมาย',
        'reporting' => 'รายงานผลการดำเนินงาน',
        'compliance' => 'เป็นไปตามระเบียบ',
    ];
}

function ic_assessment_labels(): array
{
    return ['adequate' => 'เพียงพอ', 'inadequate' => 'ไม่เพียงพอ / ต้องดำเนินการอย่างต่อเนื่อง'];
}

function ic_status_labels(): array
{
    return ['seed' => 'ร่าง — รอยืนยัน', 'draft' => 'กำลังทำ', 'confirmed' => 'ยืนยันแล้ว', 'approved' => 'อนุมัติแล้ว'];
}

function ic_status_chip(string $status): string
{
    return '<span class="chip chip-ic-' . h($status) . '">' . h(ic_status_labels()[$status] ?? $status) . '</span>';
}

function ic_impr_labels(): array
{
    return ['not_started' => 'ยังไม่เริ่ม', 'in_progress' => 'กำลังดำเนินการ', 'done' => 'เสร็จแล้ว'];
}

/** ไตรมาสของปีงบประมาณ (ต.ค.–ธ.ค. = 1) */
function fiscal_quarter(?string $date = null): int
{
    $m = (int) date('n', $date ? strtotime($date) : time());
    return intdiv(($m + 2) % 12, 3) + 1;
}

function quarter_label(int $q): string
{
    return 'ไตรมาส ' . $q . ' (' . [1 => 'ต.ค.–ธ.ค.', 2 => 'ม.ค.–มี.ค.', 3 => 'เม.ย.–มิ.ย.', 4 => 'ก.ค.–ก.ย.'][$q] . ')';
}

function ic_fiscal_years(): array
{
    $ys = [current_fiscal_year_be()];
    try {
        foreach (q_all('SELECT DISTINCT fiscal_year FROM ic_risks UNION SELECT DISTINCT fiscal_year FROM pk4_answers') as $r) {
            $ys[] = (int) $r['fiscal_year'];
        }
    } catch (Throwable $e) {
    }
    $ys = array_unique($ys);
    rsort($ys);
    return $ys;
}

function ic_selected_year(): int
{
    $fy = input_int('fy');
    if ($fy >= 2550 && $fy <= 2700) {
        $_SESSION['ic_fy'] = $fy;
        return $fy;
    }
    return (int) ($_SESSION['ic_fy'] ?? current_fiscal_year_be());
}

function ic_year_switch(int $fy, string $route, array $params = []): string
{
    $h = '<form method="get" class="inline yearpick"><input type="hidden" name="r" value="' . h($route) . '">';
    foreach ($params as $k => $v) {
        $h .= '<input type="hidden" name="' . h($k) . '" value="' . h($v) . '">';
    }
    $h .= '<label>ปีงบประมาณ <select class="input input-sm" name="fy" onchange="this.form.submit()">';
    $years = ic_fiscal_years();
    if (!in_array($fy, $years, true)) {
        $years[] = $fy;
        rsort($years);
    }
    foreach ($years as $y) {
        $h .= '<option value="' . $y . '"' . ($y === $fy ? ' selected' : '') . '>' . $y . '</option>';
    }
    return $h . '</select></label></form>';
}

function ic_tabs(string $active, int $fy): void
{
    $tabs = ['ic' => 'ภาพรวม', 'ic_risks' => 'ปค.5 ทะเบียนความเสี่ยง', 'pk4' => 'ปค.4 การประเมินองค์ประกอบ', 'ic_export' => 'คัดลอกไปกรอกระบบ สอศ.'];
    echo '<nav class="tabs">';
    foreach ($tabs as $r => $label) {
        echo '<a href="' . url($r, ['fy' => $fy]) . '" class="' . ($active === $r ? 'on' : '') . '">' . h($label) . '</a>';
    }
    echo '</nav>';
}

/** หน่วยงานที่ผู้ใช้รับผิดชอบ: งานของตนเอง (และทุกงานในฝ่าย หากผู้ใช้สังกัดระดับฝ่าย) */
function ic_user_unit_ids(): array
{
    $u = current_user();
    if (!$u || !$u['department_id']) {
        return [];
    }
    $ids = [(int) $u['department_id']];
    foreach (q_all('SELECT id FROM departments WHERE parent_id = ?', [$u['department_id']]) as $d) {
        $ids[] = (int) $d['id'];
    }
    return $ids;
}

function ic_can_edit_risk(array $risk): bool
{
    if ($risk['status'] === 'approved') {
        return false;
    }
    if (can_manage()) {
        return true;
    }
    return !has_role('viewer') && in_array((int) $risk['department_id'], ic_user_unit_ids(), true);
}

/** อนุมัติได้: ผู้ประสานงาน/ผู้ดูแล หรือผู้ที่สังกัดระดับฝ่ายของงานนั้น (รองผู้อำนวยการฝ่าย) */
function ic_can_approve(array $risk): bool
{
    if (can_manage()) {
        return true;
    }
    $u = current_user();
    if (!$u || has_role('viewer') || !$u['department_id']) {
        return false;
    }
    $parent = (int) q_val('SELECT parent_id FROM departments WHERE id = ?', [$risk['department_id']]);
    $mine = q_one('SELECT kind FROM departments WHERE id = ?', [$u['department_id']]);
    return $parent && $parent === (int) $u['department_id'] && ($mine['kind'] ?? '') === 'division';
}

function ic_load_risk(int $id): ?array
{
    return q_one('SELECT r.*, d.name AS unit_name, p.name AS division_name, p.id AS division_id, u.full_name AS approver_name
        FROM ic_risks r JOIN departments d ON d.id = r.department_id LEFT JOIN departments p ON p.id = d.parent_id
        LEFT JOIN users u ON u.id = r.approved_by WHERE r.id = ?', [$id]);
}

/* ---------- evidence ---------- */

/** บันทึกหลักฐาน (ไฟล์จาก $_FILES['ev_file'] หรือ ลิงก์) — คืนข้อความผิดพลาด หรือ null */
function ic_store_evidence(int $fy, string $type, int $targetId, string $title, string $url): ?string
{
    $title = trim($title);
    $url = trim($url);
    $f = $_FILES['ev_file'] ?? null;
    $hasFile = $f && ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
    if (!$hasFile && $url === '') {
        return 'แนบไฟล์หรือใส่ลิงก์ (เช่น Google Drive) อย่างน้อย 1 อย่าง';
    }
    if ($url !== '' && !preg_match('#^https?://#i', $url)) {
        return 'ลิงก์ต้องขึ้นต้นด้วย http:// หรือ https://';
    }
    $stored = null;
    $orig = null;
    $mime = null;
    $size = null;
    if ($hasFile) {
        if ($f['error'] !== UPLOAD_ERR_OK) {
            return 'อัปโหลดไม่สำเร็จ (รหัส ' . $f['error'] . ')';
        }
        $orig = basename((string) $f['name']);
        $ext = strtolower(pathinfo($orig, PATHINFO_EXTENSION));
        $types = allowed_upload_types();
        if (!isset($types[$ext])) {
            return 'ไม่รับไฟล์ชนิด .' . $ext;
        }
        $size = (int) $f['size'];
        if ($size > max(1, (int) setting('upload_max_mb', '10')) * 1048576) {
            return 'ไฟล์ใหญ่เกิน ' . setting('upload_max_mb', '10') . ' MB';
        }
        $mime = (string) (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
        if (!in_array($mime, $types[$ext], true)) {
            return 'เนื้อไฟล์ไม่ตรงกับนามสกุล (' . $mime . ')';
        }
        $sub = 'ic/' . date('Y/m');
        if (!is_dir(UPLOAD_DIR . '/' . $sub) && !mkdir(UPLOAD_DIR . '/' . $sub, 0775, true) && !is_dir(UPLOAD_DIR . '/' . $sub)) {
            return 'สร้างโฟลเดอร์เก็บไฟล์ไม่ได้ — ตรวจสิทธิ์ storage/uploads';
        }
        $stored = $sub . '/' . bin2hex(random_bytes(16)) . '.' . $ext;
        if (!move_uploaded_file($f['tmp_name'], UPLOAD_DIR . '/' . $stored)) {
            return 'บันทึกไฟล์ไม่สำเร็จ';
        }
    }
    if ($title === '') {
        $title = $orig ?? (parse_url($url, PHP_URL_HOST) ?: 'หลักฐาน');
    }
    q('INSERT INTO ic_evidence (fiscal_year, target_type, target_id, title, url, original_name, stored_name, mime, size_bytes, uploaded_by) VALUES (?,?,?,?,?,?,?,?,?,?)', [
        $fy, $type, $targetId, mb_substr($title, 0, 255), $url ?: null, $orig, $stored, $mime, $size, user_id(),
    ]);
    audit('ic.evidence.add', $type, $targetId, ['title' => $title]);
    return null;
}

function ic_delete_evidence(int $id): void
{
    $e = q_one('SELECT * FROM ic_evidence WHERE id = ?', [$id]);
    if (!$e) {
        return;
    }
    if ($e['stored_name']) {
        $path = realpath(UPLOAD_DIR . '/' . $e['stored_name']);
        if ($path && str_starts_with($path, realpath(UPLOAD_DIR) . DIRECTORY_SEPARATOR)) {
            @unlink($path);
        }
    }
    q('DELETE FROM ic_evidence WHERE id = ?', [$id]);
    audit('ic.evidence.delete', $e['target_type'], (int) $e['target_id'], ['title' => $e['title']]);
}

/** @return array<int, array[]> target_id => evidence list */
function ic_evidence_map(int $fy, string $type, array $ids = []): array
{
    $sql = 'SELECT * FROM ic_evidence WHERE fiscal_year = ? AND target_type = ?';
    $p = [$fy, $type];
    if ($ids) {
        $sql .= ' AND target_id IN (' . implode(',', array_map('intval', $ids)) . ')';
    }
    $m = [];
    foreach (q_all($sql . ' ORDER BY id', $p) as $e) {
        $m[(int) $e['target_id']][] = $e;
    }
    return $m;
}

function ic_evidence_list(array $list, bool $canDelete = false): string
{
    if (!$list) {
        return '';
    }
    $h = '<ul class="evlist">';
    foreach ($list as $e) {
        $href = $e['stored_name'] ? url('icfile', ['id' => $e['id']]) : $e['url'];
        $h .= '<li><a href="' . h($href) . '" target="_blank" rel="noopener noreferrer">' . icon($e['stored_name'] ? 'clip' : 'send', 14) . ' ' . h($e['title']) . '</a>';
        if ($e['stored_name'] && $e['url']) {
            $h .= ' · <a href="' . h($e['url']) . '" target="_blank" rel="noopener noreferrer">ลิงก์</a>';
        }
        $h .= ' <small class="muted">' . thai_date($e['created_at']) . '</small>';
        if ($canDelete) {
            $h .= ' <form method="post" class="inline">' . csrf_field() . '<input type="hidden" name="action" value="ev_delete"><input type="hidden" name="ev_id" value="' . (int) $e['id'] . '"><button class="link-btn" data-confirm="ลบหลักฐานนี้?">ลบ</button></form>';
        }
        $h .= '</li>';
    }
    return $h . '</ul>';
}

function ic_evidence_form(string $type, int $targetId, string $compact = ''): string
{
    return '<form method="post" enctype="multipart/form-data" class="evform ' . $compact . '">' . csrf_field()
        . '<input type="hidden" name="action" value="ev_add"><input type="hidden" name="ev_type" value="' . h($type) . '"><input type="hidden" name="ev_target" value="' . $targetId . '">'
        . '<input class="input input-sm" name="ev_title" placeholder="ชื่อหลักฐาน เช่น คำสั่งที่ 123/2570">'
        . '<input class="input input-sm" name="ev_url" placeholder="ลิงก์ Google Drive (ถ้ามี)">'
        . '<input class="input input-sm" type="file" name="ev_file" accept=".pdf,.jpg,.jpeg,.png,.webp,.xlsx,.docx,.csv" capture="environment">'
        . '<button class="btn btn-sm">' . icon('clip', 14) . ' แนบ</button></form>';
}

/* ---------- ปค.4 ---------- */

/** โครงสร้าง ปค.4 พร้อมคำตอบของปีงบประมาณ */
function pk4_tree(int $fy): array
{
    $comps = [];
    foreach (q_all('SELECT * FROM pk4_components ORDER BY no') as $c) {
        $comps[(int) $c['id']] = $c + ['principles' => [], 'comment' => null];
    }
    $prIndex = [];
    foreach (q_all('SELECT * FROM pk4_principles ORDER BY component_id, no') as $p) {
        $comps[(int) $p['component_id']]['principles'][(int) $p['id']] = $p + ['items' => []];
        $prIndex[(int) $p['id']] = (int) $p['component_id'];
    }
    $answers = [];
    foreach (q_all('SELECT * FROM pk4_answers WHERE fiscal_year = ?', [$fy]) as $a) {
        $answers[(int) $a['item_id']] = $a;
    }
    $ev = ic_evidence_map($fy, 'pk4_item');
    foreach (q_all('SELECT * FROM pk4_items ORDER BY principle_id, sort_order, id') as $it) {
        $cid = $prIndex[(int) $it['principle_id']] ?? null;
        if ($cid === null) {
            continue;
        }
        $it['answer'] = $answers[(int) $it['id']] ?? null;
        $it['evidence'] = $ev[(int) $it['id']] ?? [];
        $comps[$cid]['principles'][(int) $it['principle_id']]['items'][(int) $it['id']] = $it;
    }
    foreach (q_all('SELECT * FROM pk4_comments WHERE fiscal_year = ?', [$fy]) as $cm) {
        if (isset($comps[(int) $cm['component_id']])) {
            $comps[(int) $cm['component_id']]['comment'] = $cm;
        }
    }
    return $comps;
}

/** สถานะของหลักการ: confirmed เมื่อทุกรายการยืนยันแล้ว */
function pk4_principle_state(array $p): array
{
    $n = count($p['items']);
    $confirmed = $answered = $withEv = $over = 0;
    foreach ($p['items'] as $it) {
        $a = $it['answer'];
        if ($a && $a['result']) {
            $answered++;
        }
        if ($a && $a['status'] === 'confirmed') {
            $confirmed++;
        }
        if ($it['evidence']) {
            $withEv++;
        }
        if ($a && mb_strlen((string) $a['explanation']) > PK4_LIMIT) {
            $over++;
        }
    }
    return ['items' => $n, 'answered' => $answered, 'confirmed' => $confirmed, 'evidence' => $withEv, 'over' => $over, 'done' => $n > 0 && $confirmed === $n];
}

/* ---------- rollover ---------- */

/** ยกยอดข้อมูลปีก่อนเป็นจุดตั้งต้นของปีใหม่ (สถานะ "กำลังทำ" ทุกรายการ) */
function ic_rollover(int $from, int $to, bool $risks, bool $pk4): array
{
    $n = ['risks' => 0, 'pk4' => 0];
    $pdo = db();
    $pdo->beginTransaction();
    try {
        if ($risks) {
            foreach (q_all('SELECT * FROM ic_risks WHERE fiscal_year = ?', [$from]) as $r) {
                q("INSERT INTO ic_risks (fiscal_year, department_id, objectives_json, risk_option_id, risk_text, likelihood, impact, control_option_id,
                    existing_control, control_assessment, residual_risk, is_reported, status, note, owner_id, created_by)
                    VALUES (?,?,?,?,?,?,?,?,?,?,?,?,'draft',?,?,?)", [
                    $to, $r['department_id'], $r['objectives_json'], $r['risk_option_id'], $r['risk_text'], $r['likelihood'], $r['impact'], $r['control_option_id'],
                    $r['existing_control'], $r['control_assessment'], $r['residual_risk'], $r['is_reported'],
                    trim('ยกยอดจากปีงบประมาณ ' . $from . '. ' . (string) $r['note']), $r['owner_id'], user_id(),
                ]);
                $newId = (int) $pdo->lastInsertId();
                foreach (q_all("SELECT * FROM ic_improvements WHERE risk_id = ? ORDER BY sort_order, id", [$r['id']]) as $i) {
                    if ($i['status'] === 'done') {
                        continue; // มาตรการที่เสร็จแล้วไม่ต้องยกไป
                    }
                    q('INSERT INTO ic_improvements (risk_id, action, owner_name, due_date, status, sort_order) VALUES (?,?,?,?,?,?)', [
                        $newId, $i['action'], $i['owner_name'], null, $i['status'], $i['sort_order'],
                    ]);
                }
                $n['risks']++;
            }
        }
        if ($pk4) {
            foreach (q_all('SELECT * FROM pk4_answers WHERE fiscal_year = ?', [$from]) as $a) {
                q("INSERT IGNORE INTO pk4_answers (fiscal_year, item_id, result, explanation, status, updated_by) VALUES (?,?,?,?,'draft',?)", [
                    $to, $a['item_id'], $a['result'], $a['explanation'], user_id(),
                ]);
                $n['pk4']++;
            }
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    audit('ic.rollover', 'fiscal_year', $to, ['from' => $from] + $n);
    return $n;
}

/** หัวข้อแจ้งเตือนสำหรับหน้าแรก: มาตรการของงานผู้ใช้ที่ยังไม่บันทึกความคืบหน้าในไตรมาสนี้ */
function ic_pending_progress_for_user(): array
{
    $units = ic_user_unit_ids();
    if (!$units) {
        return [];
    }
    $fy = current_fiscal_year_be();
    $q = fiscal_quarter();
    try {
        return q_all('SELECT i.id, i.action, r.id AS risk_id, d.name AS unit_name FROM ic_improvements i
            JOIN ic_risks r ON r.id = i.risk_id JOIN departments d ON d.id = r.department_id
            WHERE r.fiscal_year = ? AND r.department_id IN (' . implode(',', $units) . ") AND i.status <> 'done'
            AND NOT EXISTS (SELECT 1 FROM ic_progress g WHERE g.improvement_id = i.id AND g.quarter = ?)", [$fy, $q]);
    } catch (Throwable $e) {
        return [];
    }
}
