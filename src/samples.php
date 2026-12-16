<?php
declare(strict_types=1);

require_once __DIR__ . '/forms.php';

/**
 * Example request modelled on สอศ.'s Google Form "แบบสำรวจครุภัณฑ์คอมพิวเตอร์":
 * staff list machines room by room; the 7 totals สอศ. asks for are computed.
 */
function create_sample_request(?int $userId): int
{
    $fy = current_fiscal_year_be();
    q('INSERT INTO requests (code, title, description, purpose, ovec_source, fiscal_year, round_label, data_as_of, due_date, ovec_due_date, status, tags, created_by)
       VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)', [
        next_request_code($fy),
        'แบบสำรวจครุภัณฑ์คอมพิวเตอร์ ของสถานศึกษาภาครัฐ สังกัด สอศ.',
        "นับเฉพาะเครื่องที่ใช้งานได้จริง ณ วันที่ข้อมูล (PC / All-in-One / Notebook)\nเครื่องของครู = ใช้ในงานสอนหรืองานสำนักงาน / เครื่องของนักเรียน = ห้องปฏิบัติการ ห้องสมุด ห้องเรียน\nแยกบันทึกทีละห้อง ห้องละหลายแถวได้ถ้ามีหลายประเภท",
        'สอศ. สำรวจภาพรวมครุภัณฑ์คอมพิวเตอร์ของสถานศึกษาเพื่อวางแผนจัดสรรงบประมาณ — ข้อมูลรายห้องที่ท่านกรอกจะถูกรวมเป็นยอดของวิทยาลัย และเก็บไว้ใช้ตอบคำถามเรื่องเดียวกันในครั้งต่อไป',
        'สำนักงานคณะกรรมการการอาชีวศึกษา (สอศ.) — Google Form',
        $fy, 'ตัวอย่าง', date('Y-m-d'), date('Y-m-d', strtotime('+7 days')), date('Y-m-d', strtotime('+10 days')), 'draft', 'ครุภัณฑ์, คอมพิวเตอร์, ICT', $userId,
    ]);
    $rid = (int) db()->lastInsertId();

    $fields = [
        ['s1', 'section', 'รายการเครื่องคอมพิวเตอร์ในพื้นที่ที่ท่านรับผิดชอบ', 'บันทึกทีละห้อง/สถานที่ ถ้าห้องเดียวมีหลายประเภทให้แยกแถว', null, 0, 'none', null, null],
        ['q1', 'table', 'รายการเครื่องคอมพิวเตอร์ แยกตามห้อง / สถานที่', 'ระบุจำนวนเครื่องที่ใช้งานได้เท่านั้น', null, 1, 'optional', null, ['columns' => parse_columns(
            "room | ห้อง / สถานที่ | text\n"
            . "type | ประเภทเครื่อง | choice | PC, All-in-One, Notebook\n"
            . "owner | ผู้ใช้งานหลัก | choice | อาจารย์/บุคลากร, นักเรียน นักศึกษา\n"
            . "qty | จำนวน | number | | เครื่อง\n"
            . "acquired | ปีที่ได้มา (พ.ศ.) | text\n"
            . "source | แหล่งงบ | choice | งบประมาณ สอศ., เงินรายได้สถานศึกษา, เงินบริจาค, อื่น ๆ"
        )]],
        ['q2', 'number', 'จำนวนเครื่องที่ชำรุด / รอจำหน่าย (ไม่นับรวมในตารางข้างต้น)', null, 'เครื่อง', 0, 'none', null, ['min' => 0]],
        ['q3', 'yesno', 'มีทะเบียนคุมครุภัณฑ์คอมพิวเตอร์ของพื้นที่นี้หรือไม่', null, null, 1, 'optional', null, null],
        ['q4', 'textarea', 'ปัญหา / ความต้องการเพิ่มเติม', null, null, 0, 'none', null, null],
    ];
    $map = [];
    foreach ($fields as $i => [$key, $type, $label, $help, $unit, $req, $ev, $opts, $cfg]) {
        q('INSERT INTO request_fields (request_id, field_key, type, label, help, unit, is_required, evidence, options_json, config_json, sort_order) VALUES (?,?,?,?,?,?,?,?,?,?,?)', [
            $rid, $key, $type, $label, $help, $unit, $req, $ev, $opts ? json_encode($opts, JSON_UNESCAPED_UNICODE) : null,
            $cfg ? json_encode($cfg, JSON_UNESCAPED_UNICODE) : null, ($i + 1) * 10,
        ]);
        $map[$key] = (int) db()->lastInsertId();
    }

    $t = 'อาจารย์/บุคลากร';
    $s = 'นักเรียน นักศึกษา';
    $items = [
        ['A1', 'จำนวนครุภัณฑ์คอมพิวเตอร์ทั้งหมดในสถานศึกษา (เครื่อง) นับรวมทั้งของอาจารย์+นักเรียน (PC / All-in-One + Notebook)', 'formula', null, null, '{A2} + {A5}', null],
        ['A2', 'จำนวนครุภัณฑ์คอมพิวเตอร์ทั้งหมด "ของอาจารย์/บุคลากรทางการศึกษา" (เครื่อง)', 'sum', 'qty', [['col' => 'owner', 'values' => [$t]]], null, '{A3} + {A4}'],
        ['A3', 'จำนวน PC / All-in-One "ของอาจารย์/บุคลากรทางการศึกษา" (เครื่อง)', 'sum', 'qty', [['col' => 'owner', 'values' => [$t]], ['col' => 'type', 'values' => ['PC', 'All-in-One']]], null, null],
        ['A4', 'จำนวน Notebook "ของอาจารย์/บุคลากรทางการศึกษา" (เครื่อง)', 'sum', 'qty', [['col' => 'owner', 'values' => [$t]], ['col' => 'type', 'values' => ['Notebook']]], null, null],
        ['A5', 'จำนวนครุภัณฑ์คอมพิวเตอร์ทั้งหมด "ของนักเรียน นักศึกษา" (เครื่อง)', 'sum', 'qty', [['col' => 'owner', 'values' => [$s]]], null, '{A6} + {A7}'],
        ['A6', 'จำนวน PC / All-in-One "ของนักเรียนนักศึกษา" (เครื่อง)', 'sum', 'qty', [['col' => 'owner', 'values' => [$s]], ['col' => 'type', 'values' => ['PC', 'All-in-One']]], null, null],
        ['A7', 'จำนวน Notebook "ของนักเรียนนักศึกษา" (เครื่อง)', 'sum', 'qty', [['col' => 'owner', 'values' => [$s]], ['col' => 'type', 'values' => ['Notebook']]], null, null],
    ];
    foreach ($items as $i => [$key, $label, $agg, $col, $filter, $formula, $check]) {
        q('INSERT INTO rollup_items (request_id, item_key, label, unit, agg, field_id, column_key, filter_json, formula, check_expr, method_note, sort_order) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)', [
            $rid, $key, $label, 'เครื่อง', $agg, $agg === 'formula' ? null : $map['q1'], $col,
            $filter ? json_encode($filter, JSON_UNESCAPED_UNICODE) : null, $formula, $check,
            $agg === 'formula' ? 'ผลรวมของข้อย่อย' : 'รวมจำนวนเครื่องจากตารางรายห้องของผู้ให้ข้อมูลทุกคน', ($i + 1) * 10,
        ]);
    }
    audit('request.sample', 'request', $rid);
    return $rid;
}
