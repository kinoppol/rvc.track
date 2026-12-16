<?php
declare(strict_types=1);

return [
    'description' => 'ตารางฝ่าย / งาน / แผนกวิชา',
    'up' => function (PDO $pdo): void {
        $pdo->exec("CREATE TABLE departments (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            parent_id INT UNSIGNED NULL,
            name VARCHAR(191) NOT NULL,
            kind ENUM('division','unit','program','other') NOT NULL DEFAULT 'unit',
            sort_order INT NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY departments_name_uq (name),
            KEY departments_parent_idx (parent_id),
            CONSTRAINT departments_parent_fk FOREIGN KEY (parent_id) REFERENCES departments(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    },
    'down' => function (PDO $pdo): void {
        $pdo->exec('DROP TABLE IF EXISTS departments');
    },
];
