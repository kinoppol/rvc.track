<?php
declare(strict_types=1);

return [
    'description' => 'ตารางผู้ใช้งาน (บทบาท: admin / coordinator / staff / viewer)',
    'up' => function (PDO $pdo): void {
        $pdo->exec("CREATE TABLE users (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            username VARCHAR(64) NOT NULL,
            password_hash VARCHAR(255) NOT NULL,
            full_name VARCHAR(191) NOT NULL,
            position VARCHAR(191) NULL,
            department_id INT UNSIGNED NULL,
            role ENUM('admin','coordinator','staff','viewer') NOT NULL DEFAULT 'staff',
            email VARCHAR(191) NULL,
            phone VARCHAR(32) NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            must_change_password TINYINT(1) NOT NULL DEFAULT 0,
            failed_logins INT UNSIGNED NOT NULL DEFAULT 0,
            locked_until DATETIME NULL,
            last_login_at DATETIME NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY users_username_uq (username),
            KEY users_department_idx (department_id),
            CONSTRAINT users_department_fk FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    },
    'down' => function (PDO $pdo): void {
        $pdo->exec('DROP TABLE IF EXISTS users');
    },
];
