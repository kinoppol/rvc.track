<?php
declare(strict_types=1);

return [
    'description' => 'ไฟล์หลักฐาน (เก็บใน storage/uploads ที่เปิดตรงจากเว็บไม่ได้ ดาวน์โหลดผ่านการตรวจสิทธิ์)',
    'up' => function (PDO $pdo): void {
        $pdo->exec("CREATE TABLE attachments (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            assignment_id INT UNSIGNED NOT NULL,
            field_id INT UNSIGNED NULL,
            original_name VARCHAR(255) NOT NULL,
            stored_name VARCHAR(100) NOT NULL,
            mime VARCHAR(100) NOT NULL,
            size_bytes INT UNSIGNED NOT NULL,
            sha256 CHAR(64) NOT NULL,
            uploaded_by INT UNSIGNED NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY attachments_assignment_idx (assignment_id, field_id),
            CONSTRAINT attachments_assignment_fk FOREIGN KEY (assignment_id) REFERENCES assignments(id) ON DELETE CASCADE,
            CONSTRAINT attachments_field_fk FOREIGN KEY (field_id) REFERENCES request_fields(id) ON DELETE SET NULL,
            CONSTRAINT attachments_user_fk FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    },
    'down' => function (PDO $pdo): void {
        $pdo->exec('DROP TABLE IF EXISTS attachments');
    },
];
