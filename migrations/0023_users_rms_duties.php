<?php
declare(strict_types=1);

return [
    'description' => 'ตำแหน่ง/วิทยฐานะ และหน้าที่รับผิดชอบของบุคลากรจาก RMS (ผ่าน RVC-ONE สิทธิ์ duties) ใช้กรองผู้ให้ข้อมูลตามบทบาท',
    'up' => function (PDO $pdo): void {
        $pdo->exec("ALTER TABLE users
            ADD COLUMN oa_position VARCHAR(191) NULL AFTER oa_department,
            ADD COLUMN oa_duties TEXT NULL AFTER oa_position");
    },
    'down' => function (PDO $pdo): void {
        $pdo->exec('ALTER TABLE users DROP COLUMN oa_duties, DROP COLUMN oa_position');
    },
];
