<?php
declare(strict_types=1);

return [
    'description' => 'ข้อมูลตั้งต้น: โครงสร้างฝ่าย/งานของสถานศึกษาอาชีวะ และค่าตั้งระบบ (ไม่ทับของเดิม)',
    'up' => function (PDO $pdo): void {
        $divisions = [
            'ฝ่ายบริหารทรัพยากร' => ['งานบริหารงานทั่วไป', 'งานบุคลากร', 'งานการเงิน', 'งานบัญชี', 'งานพัสดุ', 'งานอาคารสถานที่', 'งานทะเบียน', 'งานประชาสัมพันธ์'],
            'ฝ่ายยุทธศาสตร์และแผนงาน' => ['งานพัฒนายุทธศาสตร์ แผนงานและงบประมาณ', 'งานมาตรฐานและการประกันคุณภาพ', 'งานศูนย์ข้อมูลสารสนเทศ', 'งานติดตามและประเมินผลการอาชีวศึกษา', 'งานวิจัย พัฒนา นวัตกรรมและสิ่งประดิษฐ์'],
            'ฝ่ายพัฒนากิจการนักเรียน นักศึกษา' => ['งานกิจกรรมนักเรียน นักศึกษา', 'งานครูที่ปรึกษา', 'งานปกครอง', 'งานแนะแนวอาชีพและการจัดหางาน', 'งานสวัสดิการนักเรียน นักศึกษา'],
            'ฝ่ายวิชาการ' => ['งานพัฒนาหลักสูตรการเรียนการสอน', 'งานวัดผลและประเมินผล', 'งานวิทยบริการและเทคโนโลยีการศึกษา', 'งานอาชีวศึกษาระบบทวิภาคี', 'งานการศึกษาพิเศษและความเป็นเลิศ'],
        ];
        $insert = $pdo->prepare('INSERT IGNORE INTO departments (parent_id, name, kind, sort_order) VALUES (?, ?, ?, ?)');
        $find = $pdo->prepare('SELECT id FROM departments WHERE name = ?');
        $i = 0;
        foreach ($divisions as $division => $units) {
            $insert->execute([null, $division, 'division', ++$i * 10]);
            $find->execute([$division]);
            $pid = (int) $find->fetchColumn();
            $j = 0;
            foreach ($units as $u) {
                $insert->execute([$pid, $u, 'unit', ++$j]);
            }
        }
        $defaults = [
            'app_name' => 'rvc.track',
            'college_name' => 'วิทยาลัยอาชีวศึกษาร้อยเอ็ด',
            'owner_unit' => 'งานติดตามและประเมินผลการอาชีวศึกษา',
            'upload_max_mb' => '10',
            'privacy_notice' => "ข้อมูลที่บันทึกในระบบนี้ใช้เพื่อรายงานต่อสำนักงานคณะกรรมการการอาชีวศึกษา (สอศ.) ในรูปยอดรวมเท่านั้น\nห้ามบันทึกเลขประจำตัวประชาชน ที่อยู่ เบอร์โทร หรือข้อมูลสุขภาพรายบุคคลของนักเรียน นักศึกษา ลงในช่องข้อความหรือไฟล์แนบ หากจำเป็นให้ปิดบังข้อมูลก่อนแนบ",
        ];
        $s = $pdo->prepare('INSERT IGNORE INTO settings (`key`, `value`) VALUES (?, ?)');
        foreach ($defaults as $k => $v) {
            $s->execute([$k, $v]);
        }
    },
    'down' => function (PDO $pdo): void {
        // seed data is left in place on rollback (it may already be referenced by users)
    },
];
