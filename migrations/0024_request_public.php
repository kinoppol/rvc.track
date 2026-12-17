<?php
declare(strict_types=1);

return [
    'description' => 'เผยแพร่ผลสรุปของคำขอสู่สาธารณะ (หน้าแรกที่บุคคลทั่วไปดูได้โดยไม่ต้องเข้าสู่ระบบ)',
    'up' => function (PDO $pdo): void {
        $pdo->exec("ALTER TABLE requests
            ADD COLUMN is_public TINYINT(1) NOT NULL DEFAULT 0 AFTER link_mode,
            ADD COLUMN published_at DATETIME NULL AFTER is_public,
            ADD COLUMN public_note TEXT NULL AFTER published_at,
            ADD KEY requests_public_idx (is_public)");
    },
    'down' => function (PDO $pdo): void {
        $pdo->exec('ALTER TABLE requests DROP INDEX requests_public_idx, DROP COLUMN public_note, DROP COLUMN published_at, DROP COLUMN is_public');
    },
];
