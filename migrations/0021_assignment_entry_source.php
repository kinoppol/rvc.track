<?php
declare(strict_types=1);

return [
    'description' => 'บันทึกที่มาของข้อมูลเมื่อผู้ประสานกรอกแทนผู้ได้รับมอบหมาย (ได้จากใคร วิธีใด เมื่อไร)',
    'up' => function (PDO $pdo): void {
        $pdo->exec("ALTER TABLE assignments
            ADD COLUMN entered_by INT UNSIGNED NULL AFTER assigned_by,
            ADD COLUMN source_person VARCHAR(191) NULL AFTER entered_by,
            ADD COLUMN source_method VARCHAR(20) NULL AFTER source_person,
            ADD COLUMN source_date DATE NULL AFTER source_method,
            ADD COLUMN source_note VARCHAR(500) NULL AFTER source_date");
    },
    'down' => function (PDO $pdo): void {
        $pdo->exec('ALTER TABLE assignments DROP COLUMN source_note, DROP COLUMN source_date, DROP COLUMN source_method, DROP COLUMN source_person, DROP COLUMN entered_by');
    },
];
