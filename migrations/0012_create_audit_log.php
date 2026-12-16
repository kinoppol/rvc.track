<?php
declare(strict_types=1);

return [
    'description' => 'บันทึกการใช้งานระบบ (สำหรับการควบคุมภายในและ PDPA)',
    'up' => function (PDO $pdo): void {
        $pdo->exec("CREATE TABLE audit_log (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            user_id INT UNSIGNED NULL,
            action VARCHAR(64) NOT NULL,
            entity VARCHAR(64) NULL,
            entity_id INT UNSIGNED NULL,
            detail_json TEXT NULL,
            ip VARCHAR(45) NULL,
            created_at DATETIME NOT NULL,
            KEY audit_log_created_idx (created_at),
            KEY audit_log_entity_idx (entity, entity_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    },
    'down' => function (PDO $pdo): void {
        $pdo->exec('DROP TABLE IF EXISTS audit_log');
    },
];
