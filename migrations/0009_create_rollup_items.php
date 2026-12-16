<?php
declare(strict_types=1);

return [
    'description' => 'ข้อสรุปตามแบบของ สอศ. — สูตรรวมยอดจากข้อมูลรายละเอียด',
    'up' => function (PDO $pdo): void {
        $pdo->exec("CREATE TABLE rollup_items (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            request_id INT UNSIGNED NOT NULL,
            item_key VARCHAR(32) NOT NULL,
            label TEXT NOT NULL,
            unit VARCHAR(48) NULL,
            agg ENUM('sum','count_rows','count_assign','avg','min','max','formula','manual') NOT NULL DEFAULT 'sum',
            field_id INT UNSIGNED NULL,
            column_key VARCHAR(48) NULL,
            filter_json TEXT NULL,
            formula VARCHAR(500) NULL,
            check_expr VARCHAR(500) NULL,
            manual_value DECIMAL(18,4) NULL,
            is_estimate TINYINT(1) NOT NULL DEFAULT 0,
            method_note TEXT NULL,
            decimals TINYINT UNSIGNED NOT NULL DEFAULT 0,
            sort_order INT NOT NULL DEFAULT 0,
            UNIQUE KEY rollup_items_key_uq (request_id, item_key),
            CONSTRAINT rollup_items_request_fk FOREIGN KEY (request_id) REFERENCES requests(id) ON DELETE CASCADE,
            CONSTRAINT rollup_items_field_fk FOREIGN KEY (field_id) REFERENCES request_fields(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    },
    'down' => function (PDO $pdo): void {
        $pdo->exec('DROP TABLE IF EXISTS rollup_items');
    },
];
