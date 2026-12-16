<?php
declare(strict_types=1);

return [
    'description' => 'ข้อมูลตั้งต้น ปค.4 (5 องค์ประกอบ 17 หลักการ 96 รายการ) และ ปค.5 ปีงบ 2569 — สถานะ "ร่าง — รอยืนยัน"',
    'up' => function (PDO $pdo): void {
        require_once dirname(__DIR__) . '/src/ic_seed.php';
        $fy = IC_SEED_FISCAL_YEAR;

        // ---- ปค.4 structure + draft answers
        $insC = $pdo->prepare('INSERT IGNORE INTO pk4_components (no, name) VALUES (?, ?)');
        $insP = $pdo->prepare('INSERT IGNORE INTO pk4_principles (component_id, no, name) VALUES (?, ?, ?)');
        $insI = $pdo->prepare('INSERT IGNORE INTO pk4_items (principle_id, parent_id, code, item_type, title, sort_order) VALUES (?, ?, ?, ?, ?, ?)');
        $insA = $pdo->prepare("INSERT IGNORE INTO pk4_answers (fiscal_year, item_id, result, explanation, status) VALUES (?, ?, ?, ?, 'seed')");
        $id = static function (string $sql, array $p) use ($pdo): int {
            $s = $pdo->prepare($sql);
            $s->execute($p);
            return (int) $s->fetchColumn();
        };
        foreach (ic_seed_pk4() as $c) {
            $insC->execute([$c['no'], $c['name']]);
            $cid = $id('SELECT id FROM pk4_components WHERE no = ?', [$c['no']]);
            foreach ($c['principles'] as $p) {
                $insP->execute([$cid, $p['no'], $p['name']]);
                $pid = $id('SELECT id FROM pk4_principles WHERE component_id = ? AND no = ?', [$cid, $p['no']]);
                $lastFocus = null;
                foreach ($p['items'] as $k => $it) {
                    $parent = $it['type'] === 'sub' ? $lastFocus : null;
                    $insI->execute([$pid, $parent, $it['code'], $it['type'], $it['title'] !== '' ? $it['title'] : null, $k + 1]);
                    $iid = $id('SELECT id FROM pk4_items WHERE principle_id = ? AND code = ?', [$pid, $it['code']]);
                    if ($it['type'] === 'focus') {
                        $lastFocus = $iid;
                    }
                    $insA->execute([$fy, $iid, $it['type'] === 'focus' ? 'yes' : 'done', $it['expl']]);
                }
            }
            if ($c['comment_hint'] !== '') {
                $pdo->prepare('INSERT IGNORE INTO pk4_comments (fiscal_year, component_id, comment, locked) VALUES (?, ?, ?, 0)')
                    ->execute([$fy, $cid, 'ประเด็นที่ควรพัฒนา: ' . $c['comment_hint']]);
            }
        }

        // ---- ปค.5 options + reported risks
        foreach (ic_seed_pk5() as $r) {
            $div = $id("SELECT id FROM departments WHERE name = ? AND kind = 'division'", [$r['division']]);
            if (!$div) {
                $pdo->prepare("INSERT INTO departments (parent_id, name, kind, sort_order) VALUES (NULL, ?, 'division', 90)")->execute([$r['division']]);
                $div = (int) $pdo->lastInsertId();
            }
            $unit = $id('SELECT id FROM departments WHERE name = ?', [$r['unit']]);
            if (!$unit) {
                $pdo->prepare("INSERT INTO departments (parent_id, name, kind, sort_order) VALUES (?, ?, 'unit', 99)")->execute([$div, $r['unit']]);
                $unit = (int) $pdo->lastInsertId();
            }
            if ($id('SELECT COUNT(*) FROM ic_risks WHERE fiscal_year = ? AND department_id = ?', [$fy, $unit]) > 0) {
                continue; // already seeded / entered
            }
            $riskOptId = null;
            $ctrlOptId = null;
            $o = 0;
            foreach ($r['risk_options'] as $riskText => $controls) {
                $pdo->prepare("INSERT INTO ic_options (department_id, kind, parent_id, text, sort_order) VALUES (?, 'risk', NULL, ?, ?)")->execute([$unit, $riskText, ++$o]);
                $rid = (int) $pdo->lastInsertId();
                if ($riskText === $r['risk']) {
                    $riskOptId = $rid;
                }
                $c = 0;
                foreach ($controls as $ct) {
                    $pdo->prepare("INSERT INTO ic_options (department_id, kind, parent_id, text, sort_order) VALUES (?, 'control', ?, ?, ?)")->execute([$unit, $rid, $ct, ++$c]);
                    if ($ct === $r['control']) {
                        $ctrlOptId = (int) $pdo->lastInsertId();
                    }
                }
            }
            $pdo->prepare("INSERT INTO ic_risks (fiscal_year, department_id, objectives_json, risk_option_id, risk_text, likelihood, impact,
                    control_option_id, existing_control, control_assessment, residual_risk, is_reported, status, note)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, 'seed', ?)")
                ->execute([$fy, $unit, json_encode($r['objectives']), $riskOptId, $r['risk'], $r['likelihood'], $r['impact'],
                    $ctrlOptId, $r['control'], $r['control_assessment'], $r['residual'], $r['control_note'] ?? null]);
            $riskId = (int) $pdo->lastInsertId();
            foreach ($r['improvements'] as $k => $a) {
                $pdo->prepare('INSERT INTO ic_improvements (risk_id, action, due_date, sort_order) VALUES (?, ?, ?, ?)')->execute([$riskId, $a, $r['due_date'], $k + 1]);
            }
        }
    },
    'down' => function (PDO $pdo): void {
        // ลบเฉพาะข้อมูลที่ยังเป็นร่างจาก seed (ไม่แตะข้อมูลที่ผู้ใช้ยืนยัน/บันทึกเองแล้ว)
        $pdo->exec("DELETE FROM ic_risks WHERE status = 'seed'");
        $pdo->exec("DELETE FROM pk4_answers WHERE status = 'seed'");
    },
];
