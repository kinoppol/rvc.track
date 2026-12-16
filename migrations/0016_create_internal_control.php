<?php
declare(strict_types=1);

return [
    'description' => 'ระบบควบคุมภายใน: ทะเบียนความเสี่ยง ปค.5 แผนปรับปรุงรายไตรมาส ปค.4 และคลังหลักฐาน',
    'up' => function (PDO $pdo): void {
        $t = ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
        $pdo->exec("CREATE TABLE ic_options (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            department_id INT UNSIGNED NOT NULL,
            kind ENUM('risk','control') NOT NULL,
            parent_id INT UNSIGNED NULL,
            text VARCHAR(500) NOT NULL,
            sort_order INT NOT NULL DEFAULT 0,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            KEY ic_options_dept (department_id, kind),
            CONSTRAINT ic_options_dept_fk FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE CASCADE,
            CONSTRAINT ic_options_parent_fk FOREIGN KEY (parent_id) REFERENCES ic_options(id) ON DELETE CASCADE
        )$t");
        $pdo->exec("CREATE TABLE ic_risks (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            fiscal_year SMALLINT UNSIGNED NOT NULL,
            department_id INT UNSIGNED NOT NULL,
            objectives_json VARCHAR(255) NULL,
            risk_option_id INT UNSIGNED NULL,
            risk_text TEXT NOT NULL,
            likelihood TINYINT UNSIGNED NOT NULL DEFAULT 1,
            impact TINYINT UNSIGNED NOT NULL DEFAULT 1,
            control_option_id INT UNSIGNED NULL,
            existing_control TEXT NULL,
            control_assessment ENUM('adequate','inadequate') NULL,
            residual_risk TEXT NULL,
            is_reported TINYINT(1) NOT NULL DEFAULT 0,
            status ENUM('seed','draft','confirmed','approved') NOT NULL DEFAULT 'draft',
            note TEXT NULL,
            owner_id INT UNSIGNED NULL,
            approved_by INT UNSIGNED NULL,
            approved_at DATETIME NULL,
            created_by INT UNSIGNED NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            KEY ic_risks_year (fiscal_year, department_id),
            CONSTRAINT ic_risks_dept_fk FOREIGN KEY (department_id) REFERENCES departments(id),
            CONSTRAINT ic_risks_ropt_fk FOREIGN KEY (risk_option_id) REFERENCES ic_options(id) ON DELETE SET NULL,
            CONSTRAINT ic_risks_copt_fk FOREIGN KEY (control_option_id) REFERENCES ic_options(id) ON DELETE SET NULL,
            CONSTRAINT ic_risks_owner_fk FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE SET NULL,
            CONSTRAINT ic_risks_appr_fk FOREIGN KEY (approved_by) REFERENCES users(id) ON DELETE SET NULL,
            CONSTRAINT ic_risks_creator_fk FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
        )$t");
        $pdo->exec("CREATE TABLE ic_improvements (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            risk_id INT UNSIGNED NOT NULL,
            action TEXT NOT NULL,
            owner_name VARCHAR(160) NULL,
            due_date DATE NULL,
            status ENUM('not_started','in_progress','done') NOT NULL DEFAULT 'not_started',
            sort_order INT NOT NULL DEFAULT 0,
            KEY ic_impr_risk (risk_id),
            CONSTRAINT ic_impr_risk_fk FOREIGN KEY (risk_id) REFERENCES ic_risks(id) ON DELETE CASCADE
        )$t");
        $pdo->exec("CREATE TABLE ic_progress (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            improvement_id INT UNSIGNED NOT NULL,
            quarter TINYINT UNSIGNED NOT NULL,
            note TEXT NOT NULL,
            created_by INT UNSIGNED NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY ic_progress_impr (improvement_id),
            CONSTRAINT ic_progress_impr_fk FOREIGN KEY (improvement_id) REFERENCES ic_improvements(id) ON DELETE CASCADE,
            CONSTRAINT ic_progress_user_fk FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
        )$t");
        $pdo->exec("CREATE TABLE pk4_components (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            no TINYINT UNSIGNED NOT NULL UNIQUE,
            name VARCHAR(160) NOT NULL
        )$t");
        $pdo->exec("CREATE TABLE pk4_principles (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            component_id INT UNSIGNED NOT NULL,
            no TINYINT UNSIGNED NOT NULL,
            name VARCHAR(255) NOT NULL,
            UNIQUE KEY pk4_principles_uq (component_id, no),
            CONSTRAINT pk4_principles_comp_fk FOREIGN KEY (component_id) REFERENCES pk4_components(id) ON DELETE CASCADE
        )$t");
        $pdo->exec("CREATE TABLE pk4_items (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            principle_id INT UNSIGNED NOT NULL,
            parent_id INT UNSIGNED NULL,
            code VARCHAR(16) NOT NULL,
            item_type ENUM('focus','sub') NOT NULL,
            title VARCHAR(500) NULL,
            sort_order INT NOT NULL DEFAULT 0,
            UNIQUE KEY pk4_items_uq (principle_id, code),
            CONSTRAINT pk4_items_pr_fk FOREIGN KEY (principle_id) REFERENCES pk4_principles(id) ON DELETE CASCADE,
            CONSTRAINT pk4_items_parent_fk FOREIGN KEY (parent_id) REFERENCES pk4_items(id) ON DELETE CASCADE
        )$t");
        $pdo->exec("CREATE TABLE pk4_answers (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            fiscal_year SMALLINT UNSIGNED NOT NULL,
            item_id INT UNSIGNED NOT NULL,
            result ENUM('yes','no','done') NULL,
            explanation TEXT NULL,
            status ENUM('seed','draft','confirmed') NOT NULL DEFAULT 'draft',
            updated_by INT UNSIGNED NULL,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY pk4_answers_uq (fiscal_year, item_id),
            CONSTRAINT pk4_answers_item_fk FOREIGN KEY (item_id) REFERENCES pk4_items(id) ON DELETE CASCADE,
            CONSTRAINT pk4_answers_user_fk FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
        )$t");
        $pdo->exec("CREATE TABLE pk4_comments (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            fiscal_year SMALLINT UNSIGNED NOT NULL,
            component_id INT UNSIGNED NOT NULL,
            comment TEXT NULL,
            locked TINYINT(1) NOT NULL DEFAULT 0,
            updated_by INT UNSIGNED NULL,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY pk4_comments_uq (fiscal_year, component_id),
            CONSTRAINT pk4_comments_comp_fk FOREIGN KEY (component_id) REFERENCES pk4_components(id) ON DELETE CASCADE,
            CONSTRAINT pk4_comments_user_fk FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
        )$t");
        $pdo->exec("CREATE TABLE ic_evidence (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            fiscal_year SMALLINT UNSIGNED NOT NULL,
            target_type ENUM('pk4_item','risk','improvement') NOT NULL,
            target_id INT UNSIGNED NOT NULL,
            title VARCHAR(255) NOT NULL,
            url VARCHAR(1000) NULL,
            original_name VARCHAR(255) NULL,
            stored_name VARCHAR(255) NULL,
            mime VARCHAR(120) NULL,
            size_bytes INT UNSIGNED NULL,
            uploaded_by INT UNSIGNED NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY ic_evidence_target (fiscal_year, target_type, target_id),
            CONSTRAINT ic_evidence_user_fk FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE SET NULL
        )$t");
    },
    'down' => function (PDO $pdo): void {
        foreach (['ic_evidence', 'pk4_comments', 'pk4_answers', 'pk4_items', 'pk4_principles', 'pk4_components', 'ic_progress', 'ic_improvements', 'ic_risks', 'ic_options'] as $tb) {
            $pdo->exec("DROP TABLE IF EXISTS $tb");
        }
    },
];
