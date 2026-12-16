<?php
declare(strict_types=1);

return [
    'description' => 'เชื่อมบัญชีผู้ใช้กับ RVC-ONE (SSO + ซิงค์รายชื่อ): oa_user_id เป็นคีย์ภายนอก',
    'up' => function (PDO $pdo): void {
        $pdo->exec("ALTER TABLE users
            ADD COLUMN oa_user_id INT UNSIGNED NULL AFTER id,
            ADD COLUMN oa_user_type VARCHAR(20) NULL AFTER oa_user_id,
            ADD COLUMN oa_department VARCHAR(191) NULL AFTER oa_user_type,
            ADD COLUMN oa_status VARCHAR(16) NULL AFTER oa_department,
            ADD COLUMN oa_synced_at DATETIME NULL AFTER oa_status,
            ADD UNIQUE KEY users_oa_user_uq (oa_user_id)");
    },
    'down' => function (PDO $pdo): void {
        $pdo->exec('ALTER TABLE users DROP INDEX users_oa_user_uq, DROP COLUMN oa_synced_at, DROP COLUMN oa_status,
            DROP COLUMN oa_department, DROP COLUMN oa_user_type, DROP COLUMN oa_user_id');
    },
];
