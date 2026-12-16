<?php
declare(strict_types=1);

return [
    'description' => 'คำถามในแบบฟอร์มรายละเอียดของแต่ละคำขอ (รวมตารางรายการ และการแนบหลักฐาน)',
    'up' => function (PDO $pdo): void {
        $pdo->exec("CREATE TABLE request_fields (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            request_id INT UNSIGNED NOT NULL,
            field_key VARCHAR(48) NOT NULL,
            type ENUM('section','number','text','textarea','choice','multi','yesno','date','table','file') NOT NULL,
            label TEXT NOT NULL,
            help TEXT NULL,
            unit VARCHAR(48) NULL,
            is_required TINYINT(1) NOT NULL DEFAULT 0,
            evidence ENUM('none','optional','required') NOT NULL DEFAULT 'none',
            options_json TEXT NULL,
            config_json TEXT NULL,
            sort_order INT NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY request_fields_key_uq (request_id, field_key),
            KEY request_fields_order_idx (request_id, sort_order),
            CONSTRAINT request_fields_request_fk FOREIGN KEY (request_id) REFERENCES requests(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    },
    'down' => function (PDO $pdo): void {
        $pdo->exec('DROP TABLE IF EXISTS request_fields');
    },
];
