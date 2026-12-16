<?php
declare(strict_types=1);

return [
    'description' => 'ลิงก์ตอบแบบฟอร์มของคำขอ (แบบ Google Form แต่ต้องเข้าสู่ระบบ) และโหมดผู้ที่ตอบได้',
    'up' => function (PDO $pdo): void {
        $pdo->exec("ALTER TABLE requests
            ADD COLUMN share_token VARCHAR(32) NULL AFTER tags,
            ADD COLUMN link_mode ENUM('assigned','open') NOT NULL DEFAULT 'assigned' AFTER share_token,
            ADD UNIQUE KEY requests_share_token_uq (share_token)");
        $st = $pdo->prepare('UPDATE requests SET share_token = ? WHERE id = ?');
        foreach ($pdo->query('SELECT id FROM requests WHERE share_token IS NULL')->fetchAll(PDO::FETCH_COLUMN) as $id) {
            $st->execute([rtrim(strtr(base64_encode(random_bytes(12)), '+/', '-_'), '='), $id]);
        }
    },
    'down' => function (PDO $pdo): void {
        $pdo->exec('ALTER TABLE requests DROP INDEX requests_share_token_uq, DROP COLUMN link_mode, DROP COLUMN share_token');
    },
];
