<?php
declare(strict_types=1);

return [
    'description' => 'ผู้ช่วย AI: ผู้ให้บริการ API (หลายตัว) และโมเดลที่เปิดให้ใช้ — คีย์ API เก็บใน config/config.php ไม่อยู่ในฐานข้อมูล',
    'up' => function (PDO $pdo): void {
        $pdo->exec("CREATE TABLE IF NOT EXISTS ai_providers (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(100) NOT NULL,
            preset VARCHAR(30) NOT NULL DEFAULT 'custom',
            base_url VARCHAR(255) NOT NULL,
            auth_style ENUM('bearer','apikey','both','none') NOT NULL DEFAULT 'bearer',
            is_external TINYINT(1) NOT NULL DEFAULT 1,
            is_enabled TINYINT(1) NOT NULL DEFAULT 0,
            sort_order INT NOT NULL DEFAULT 0,
            last_test_at DATETIME NULL,
            last_test_ok TINYINT(1) NULL,
            last_test_msg VARCHAR(255) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS ai_models (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            provider_id INT UNSIGNED NOT NULL,
            model_id VARCHAR(191) NOT NULL,
            label VARCHAR(191) NULL,
            is_enabled TINYINT(1) NOT NULL DEFAULT 0,
            supports_tools TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY ai_models_uq (provider_id, model_id),
            CONSTRAINT ai_models_provider_fk FOREIGN KEY (provider_id) REFERENCES ai_providers (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    },
    'down' => function (PDO $pdo): void {
        $pdo->exec('DROP TABLE IF EXISTS ai_models');
        $pdo->exec('DROP TABLE IF EXISTS ai_providers');
    },
];
