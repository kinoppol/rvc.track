<?php
declare(strict_types=1);

return [
    'description' => 'การมอบหมายรายบุคคล: ใครต้องตอบคำขอไหน ในขอบเขตอะไร ภายในวันไหน',
    'up' => function (PDO $pdo): void {
        $pdo->exec("CREATE TABLE assignments (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            request_id INT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NOT NULL,
            scope_label VARCHAR(191) NOT NULL DEFAULT '',
            note TEXT NULL,
            due_date DATE NULL,
            status ENUM('pending','draft','submitted','returned','accepted') NOT NULL DEFAULT 'pending',
            last_saved_at DATETIME NULL,
            submitted_at DATETIME NULL,
            reviewed_by INT UNSIGNED NULL,
            reviewed_at DATETIME NULL,
            review_note TEXT NULL,
            assigned_by INT UNSIGNED NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY assignments_uq (request_id, user_id, scope_label),
            KEY assignments_user_idx (user_id, status),
            CONSTRAINT assignments_request_fk FOREIGN KEY (request_id) REFERENCES requests(id) ON DELETE CASCADE,
            CONSTRAINT assignments_user_fk FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            CONSTRAINT assignments_reviewer_fk FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL,
            CONSTRAINT assignments_assigner_fk FOREIGN KEY (assigned_by) REFERENCES users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    },
    'down' => function (PDO $pdo): void {
        $pdo->exec('DROP TABLE IF EXISTS assignments');
    },
];
