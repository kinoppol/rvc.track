<?php
declare(strict_types=1);

/**
 * File-based migration runner (same contract as hru.form).
 *
 * Each file in /migrations is named NNNN_description.php and returns:
 *   return [
 *       'description' => 'ข้อความอธิบาย (ไม่บังคับ)',
 *       'up'   => function (PDO $pdo): void { ... },
 *       'down' => function (PDO $pdo): void { ... },   // ไม่บังคับ
 *   ];
 */
final class Migrator
{
    public function __construct(private PDO $pdo, private string $path)
    {
        $this->path = rtrim($path, '/\\');
        $this->pdo->exec("
            CREATE TABLE IF NOT EXISTS migrations (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                migration VARCHAR(191) NOT NULL UNIQUE,
                batch INT UNSIGNED NOT NULL,
                applied_at DATETIME NOT NULL,
                KEY migrations_batch_idx (batch)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }

    /** @return string[] */
    public function files(): array
    {
        $files = glob($this->path . '/*.php') ?: [];
        sort($files, SORT_STRING);
        return array_map(static fn ($f) => basename($f, '.php'), $files);
    }

    /** @return string[] */
    public function applied(): array
    {
        return $this->pdo->query('SELECT migration FROM migrations ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
    }

    /** @return string[] */
    public function pending(): array
    {
        return array_values(array_diff($this->files(), $this->applied()));
    }

    public function load(string $name): array
    {
        if (!preg_match('/^[A-Za-z0-9_\-]+$/', $name)) {
            throw new RuntimeException('ชื่อ migration ไม่ถูกต้อง');
        }
        $file = $this->path . '/' . $name . '.php';
        if (!is_file($file)) {
            throw new RuntimeException("ไม่พบไฟล์ migration: {$name}");
        }
        $def = require $file;
        if (!is_array($def) || !isset($def['up']) || !is_callable($def['up'])) {
            throw new RuntimeException("migration {$name} ต้องคืนค่า array ที่มี 'up'");
        }
        return $def;
    }

    /** @return string[] names that ran */
    public function migrate(): array
    {
        $pending = $this->pending();
        if (!$pending) {
            return [];
        }
        $batch = (int) $this->pdo->query('SELECT COALESCE(MAX(batch),0) FROM migrations')->fetchColumn() + 1;
        $ran = [];
        foreach ($pending as $name) {
            $def = $this->load($name);
            try {
                // DDL causes implicit commits in MariaDB, so no transaction wrapper.
                ($def['up'])($this->pdo);
                $this->pdo->prepare('INSERT INTO migrations (migration, batch, applied_at) VALUES (?, ?, NOW())')
                    ->execute([$name, $batch]);
                $ran[] = $name;
            } catch (Throwable $e) {
                throw new RuntimeException("migration {$name} ล้มเหลว: " . $e->getMessage(), 0, $e);
            }
        }
        return $ran;
    }

    /** @return string[] names rolled back */
    public function rollbackLastBatch(): array
    {
        $batch = (int) $this->pdo->query('SELECT COALESCE(MAX(batch),0) FROM migrations')->fetchColumn();
        if ($batch === 0) {
            return [];
        }
        $st = $this->pdo->prepare('SELECT migration FROM migrations WHERE batch = ? ORDER BY id DESC');
        $st->execute([$batch]);
        $done = [];
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $name) {
            $def = $this->load($name);
            try {
                if (isset($def['down']) && is_callable($def['down'])) {
                    ($def['down'])($this->pdo);
                }
                $this->pdo->prepare('DELETE FROM migrations WHERE migration = ?')->execute([$name]);
                $done[] = $name;
            } catch (Throwable $e) {
                throw new RuntimeException("ย้อนกลับ {$name} ล้มเหลว: " . $e->getMessage(), 0, $e);
            }
        }
        return $done;
    }

    public function status(): array
    {
        $applied = [];
        foreach ($this->pdo->query('SELECT migration, batch, applied_at FROM migrations') as $r) {
            $applied[$r['migration']] = $r;
        }
        $rows = [];
        foreach ($this->files() as $name) {
            $desc = '';
            try {
                $def = $this->load($name);
                $desc = (string) ($def['description'] ?? '');
                $hasDown = isset($def['down']);
            } catch (Throwable $e) {
                $desc = 'อ่านไฟล์ไม่ได้: ' . $e->getMessage();
                $hasDown = false;
            }
            $a = $applied[$name] ?? null;
            $rows[] = [
                'migration' => $name,
                'description' => $desc,
                'has_down' => $hasDown,
                'status' => $a ? 'applied' : 'pending',
                'batch' => $a ? (int) $a['batch'] : null,
                'applied_at' => $a['applied_at'] ?? null,
            ];
            unset($applied[$name]);
        }
        // applied in DB but file is gone
        foreach ($applied as $name => $a) {
            $rows[] = ['migration' => $name, 'description' => 'ไม่พบไฟล์ในโฟลเดอร์ /migrations', 'has_down' => false,
                'status' => 'orphan', 'batch' => (int) $a['batch'], 'applied_at' => $a['applied_at']];
        }
        return $rows;
    }
}
