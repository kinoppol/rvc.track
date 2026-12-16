<?php
declare(strict_types=1);

return [
    'description' => 'สำเนาต้นเรื่องของคำขอข้อมูล (เช่น หนังสือ สอศ.) เก็บใน storage/uploads ดาวน์โหลดผ่านการตรวจสิทธิ์',
    'up' => function (PDO $pdo): void {
        $pdo->exec("CREATE TABLE request_files (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            request_id INT UNSIGNED NOT NULL,
            original_name VARCHAR(255) NOT NULL,
            stored_name VARCHAR(100) NOT NULL,
            mime VARCHAR(100) NOT NULL,
            size_bytes INT UNSIGNED NOT NULL,
            sha256 CHAR(64) NOT NULL,
            uploaded_by INT UNSIGNED NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY request_files_request_idx (request_id),
            CONSTRAINT request_files_request_fk FOREIGN KEY (request_id) REFERENCES requests(id) ON DELETE CASCADE,
            CONSTRAINT request_files_user_fk FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    },
    'down' => function (PDO $pdo): void {
        // ไฟล์จริงใน storage/uploads ไม่ถูกลบอัตโนมัติ
        $pdo->exec('DROP TABLE IF EXISTS request_files');
    },
];
