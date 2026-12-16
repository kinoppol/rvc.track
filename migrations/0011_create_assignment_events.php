<?php
declare(strict_types=1);

return [
    'description' => 'ไทม์ไลน์ของงานแต่ละชิ้น: บันทึก ส่ง ตีกลับ ตรวจรับ และข้อความโต้ตอบ',
    'up' => function (PDO $pdo): void {
        $pdo->exec("CREATE TABLE assignment_events (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            assignment_id INT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NULL,
            kind ENUM('assigned','saved','submitted','returned','accepted','reopened','comment','prefilled') NOT NULL,
            message TEXT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY assignment_events_idx (assignment_id, created_at),
            CONSTRAINT assignment_events_assignment_fk FOREIGN KEY (assignment_id) REFERENCES assignments(id) ON DELETE CASCADE,
            CONSTRAINT assignment_events_user_fk FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    },
    'down' => function (PDO $pdo): void {
        $pdo->exec('DROP TABLE IF EXISTS assignment_events');
    },
];
