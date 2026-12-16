<?php
declare(strict_types=1);

return [
    'description' => 'ข้อสรุปตามแบบ สอศ. ดึงค่าจากตัวชี้วัดอัตโนมัติ (ข้อมูล ศธ.02) ได้',
    'up' => function (PDO $pdo): void {
        $pdo->exec("ALTER TABLE rollup_items
            MODIFY agg ENUM('sum','count_rows','count_assign','avg','min','max','formula','manual','indicator') NOT NULL DEFAULT 'sum',
            ADD COLUMN indicator_key VARCHAR(48) NULL AFTER formula,
            ADD COLUMN indicator_params VARCHAR(500) NULL AFTER indicator_key");
    },
    'down' => function (PDO $pdo): void {
        $pdo->exec("UPDATE rollup_items SET agg = 'manual', method_note = CONCAT(COALESCE(method_note, ''), ' [เดิมเป็นตัวชี้วัดอัตโนมัติ ', COALESCE(indicator_key, ''), ']') WHERE agg = 'indicator'");
        $pdo->exec("ALTER TABLE rollup_items DROP COLUMN indicator_params, DROP COLUMN indicator_key,
            MODIFY agg ENUM('sum','count_rows','count_assign','avg','min','max','formula','manual') NOT NULL DEFAULT 'sum'");
    },
];
