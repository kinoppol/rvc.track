<?php
declare(strict_types=1);

return [
    'description' => 'ข้อมูลนักเรียนจาก ศธ.02 (เก็บเฉพาะฟิลด์ที่ใช้คำนวณตัวชี้วัด เลขบัตรเก็บเป็นค่าแฮช) และประวัติการนำเข้า',
    'up' => function (PDO $pdo): void {
        $pdo->exec("CREATE TABLE student_imports (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            exported_on DATE NULL,
            note VARCHAR(255) NULL,
            files_json TEXT NULL,
            row_count INT UNSIGNED NOT NULL DEFAULT 0,
            warnings_json TEXT NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 0,
            imported_by INT UNSIGNED NULL,
            imported_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY student_imports_active (is_active),
            CONSTRAINT student_imports_user_fk FOREIGN KEY (imported_by) REFERENCES users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE students (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            import_id INT UNSIGNED NOT NULL,
            student_code VARCHAR(20) NOT NULL,
            citizen_hash CHAR(64) NULL,
            level VARCHAR(16) NOT NULL DEFAULT '',
            student_type VARCHAR(64) NULL,
            `system` VARCHAR(16) NOT NULL DEFAULT 'ปกติ',
            edu_mode VARCHAR(32) NULL,
            faculty VARCHAR(120) NULL,
            major VARCHAR(160) NULL,
            track VARCHAR(160) NULL,
            career_group VARCHAR(160) NULL,
            class_group VARCHAR(64) NULL,
            entry_year SMALLINT UNSIGNED NULL,
            entry_term VARCHAR(4) NULL,
            entry_date DATE NULL,
            status VARCHAR(48) NULL,
            exit_reason VARCHAR(255) NULL,
            exit_date DATE NULL,
            left_on DATE NULL,
            grad_year SMALLINT UNSIGNED NULL,
            grad_term VARCHAR(4) NULL,
            grad_type VARCHAR(64) NULL,
            gpax DECIMAL(4,2) NULL,
            credits DECIMAL(6,1) NULL,
            std_exam_date DATE NULL,
            dual_school VARCHAR(160) NULL,
            disability VARCHAR(120) NULL,
            dual_degree VARCHAR(64) NULL,
            is_duplicate TINYINT(1) NOT NULL DEFAULT 0,
            source_file VARCHAR(160) NULL,
            UNIQUE KEY students_import_code (import_id, student_code),
            KEY students_hash (import_id, citizen_hash),
            KEY students_level (import_id, level),
            CONSTRAINT students_import_fk FOREIGN KEY (import_id) REFERENCES student_imports(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    },
    'down' => function (PDO $pdo): void {
        $pdo->exec('DROP TABLE IF EXISTS students');
        $pdo->exec('DROP TABLE IF EXISTS student_imports');
    },
];
