<?php
declare(strict_types=1);

return [
    'description' => 'คำขอข้อมูล (1 คำขอ = 1 เรื่องที่ สอศ./หน่วยงานขอ เช่น แบบสำรวจ Google Form หรือหน้า EMVS)',
    'up' => function (PDO $pdo): void {
        $pdo->exec("CREATE TABLE requests (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            code VARCHAR(32) NOT NULL,
            title VARCHAR(255) NOT NULL,
            description TEXT NULL,
            purpose TEXT NULL,
            ovec_source VARCHAR(255) NULL,
            ovec_ref VARCHAR(191) NULL,
            ovec_url VARCHAR(500) NULL,
            ovec_due_date DATE NULL,
            fiscal_year SMALLINT UNSIGNED NOT NULL,
            round_label VARCHAR(100) NULL,
            data_as_of DATE NULL,
            due_date DATE NULL,
            status ENUM('draft','open','closed','sent') NOT NULL DEFAULT 'draft',
            rollup_mode ENUM('submitted','accepted') NOT NULL DEFAULT 'submitted',
            tags VARCHAR(255) NULL,
            cloned_from INT UNSIGNED NULL,
            created_by INT UNSIGNED NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY requests_code_uq (code),
            KEY requests_status_idx (status),
            KEY requests_year_idx (fiscal_year),
            CONSTRAINT requests_clone_fk FOREIGN KEY (cloned_from) REFERENCES requests(id) ON DELETE SET NULL,
            CONSTRAINT requests_creator_fk FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    },
    'down' => function (PDO $pdo): void {
        $pdo->exec('DROP TABLE IF EXISTS requests');
    },
];
