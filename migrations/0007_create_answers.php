<?php
declare(strict_types=1);

return [
    'description' => 'คำตอบรายข้อของผู้ให้ข้อมูลแต่ละคน (ตัวเลขเก็บแยกใน value_num เพื่อรวมยอด)',
    'up' => function (PDO $pdo): void {
        $pdo->exec("CREATE TABLE answers (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            assignment_id INT UNSIGNED NOT NULL,
            field_id INT UNSIGNED NOT NULL,
            value_text MEDIUMTEXT NULL,
            value_num DECIMAL(18,4) NULL,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY answers_uq (assignment_id, field_id),
            KEY answers_field_idx (field_id),
            CONSTRAINT answers_assignment_fk FOREIGN KEY (assignment_id) REFERENCES assignments(id) ON DELETE CASCADE,
            CONSTRAINT answers_field_fk FOREIGN KEY (field_id) REFERENCES request_fields(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    },
    'down' => function (PDO $pdo): void {
        $pdo->exec('DROP TABLE IF EXISTS answers');
    },
];
