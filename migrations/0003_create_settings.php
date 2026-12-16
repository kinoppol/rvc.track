<?php
declare(strict_types=1);

return [
    'description' => 'ตารางค่าตั้งระบบ (key / value)',
    'up' => function (PDO $pdo): void {
        $pdo->exec("CREATE TABLE settings (
            `key` VARCHAR(64) NOT NULL PRIMARY KEY,
            `value` TEXT NULL,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    },
    'down' => function (PDO $pdo): void {
        $pdo->exec('DROP TABLE IF EXISTS settings');
    },
];
