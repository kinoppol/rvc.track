<?php
declare(strict_types=1);

return [
    'description' => 'สำเนาค่าที่ส่ง สอศ. แต่ละครั้ง (ใช้ตอบคำถามซ้ำและตรวจย้อนหลัง)',
    'up' => function (PDO $pdo): void {
        $pdo->exec("CREATE TABLE rollup_snapshots (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            request_id INT UNSIGNED NOT NULL,
            sent_on DATE NOT NULL,
            channel VARCHAR(191) NULL,
            note TEXT NULL,
            values_json MEDIUMTEXT NOT NULL,
            contributors INT UNSIGNED NOT NULL DEFAULT 0,
            created_by INT UNSIGNED NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY rollup_snapshots_request_idx (request_id),
            CONSTRAINT rollup_snapshots_request_fk FOREIGN KEY (request_id) REFERENCES requests(id) ON DELETE CASCADE,
            CONSTRAINT rollup_snapshots_user_fk FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    },
    'down' => function (PDO $pdo): void {
        $pdo->exec('DROP TABLE IF EXISTS rollup_snapshots');
    },
];
