<?php
declare(strict_types=1);

/**
 * Self-update from git: `git fetch` + `git reset --hard <upstream>`.
 *
 * - Every git argv is fixed in code and run as an array through proc_open (no shell).
 * - Files listed in .gitignore (config/config.php, install.lock, storage/uploads, storage/logs)
 *   are never touched by `reset --hard`.
 * - Refuses to update when this copy has local commits that the remote does not have,
 *   so a development checkout can never lose unpushed work.
 * - Turn off with 'self_update' => false under 'app' in config/config.php.
 */
final class SelfUpdate
{
    public function __construct(private string $root)
    {
    }

    public static function enabled(): bool
    {
        return (app_config()['app']['self_update'] ?? true) !== false;
    }

    /** null when the feature can run, otherwise a Thai explanation. */
    public function unavailable(): ?string
    {
        if (!self::enabled()) {
            return "ปิดการอัปเดตจากหน้าเว็บไว้ใน config/config.php ('self_update' => false)";
        }
        if (!is_dir($this->root . '/.git')) {
            return 'โฟลเดอร์ระบบไม่ได้ติดตั้งด้วย git clone (ไม่พบโฟลเดอร์ .git)';
        }
        if (!function_exists('proc_open') || in_array('proc_open', array_map('trim', explode(',', (string) ini_get('disable_functions'))), true)) {
            return 'ฟังก์ชัน proc_open ถูกปิดใน php.ini (disable_functions)';
        }
        $v = $this->git(['--version'], 20);
        if ($v['code'] !== 0) {
            return 'เรียกคำสั่ง git ไม่ได้ — ติดตั้ง Git และให้อยู่ใน PATH ของเว็บเซิร์ฟเวอร์'
                . (PHP_OS_FAMILY === 'Windows' ? " หรือระบุตำแหน่งใน config: 'git_path' => 'C:\\\\Program Files\\\\Git\\\\cmd\\\\git.exe'" : '');
        }
        return null;
    }

    /** Linux only: files the web account does not own (git would fail writing .git/*). */
    public function permissionProblem(): ?string
    {
        if (PHP_OS_FAMILY === 'Windows' || !function_exists('posix_geteuid')) {
            return null;
        }
        $uid = posix_geteuid();
        $bad = [];
        $it = new RecursiveIteratorIterator(
            new RecursiveCallbackFilterIterator(
                new RecursiveDirectoryIterator($this->root, FilesystemIterator::SKIP_DOTS),
                function (SplFileInfo $f): bool {
                    $rel = substr($f->getPathname(), strlen($this->root) + 1);
                    return !preg_match('#^storage[/\\\\](uploads|logs)#', $rel);
                }
            ),
            RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($it as $f) {
            if (@fileowner($f->getPathname()) !== $uid) {
                $bad[] = substr($f->getPathname(), strlen($this->root) + 1);
                if (count($bad) >= 5) {
                    break;
                }
            }
        }
        if (!$bad) {
            return null;
        }
        $who = function_exists('posix_getpwuid') ? (posix_getpwuid($uid)['name'] ?? (string) $uid) : (string) $uid;
        return "บัญชีเว็บ ($who) ไม่ได้เป็นเจ้าของบางไฟล์ เช่น " . implode(', ', $bad)
            . " — แก้ครั้งเดียวด้วย: sudo chown -R $who:$who " . $this->root;
    }

    /** Local-only status: no network, so the page loads fast. */
    public function status(): array
    {
        $log = $this->git(['log', '-1', '--format=%h%x09%cI%x09%s'], 20);
        [$hash, $date, $subject] = array_pad(explode("\t", trim($log['out']), 3), 3, '');
        $branch = trim($this->git(['rev-parse', '--abbrev-ref', 'HEAD'], 20)['out']);
        $dirty = $this->git(['status', '--porcelain', '--untracked-files=no'], 30);
        $files = [];
        foreach (preg_split('/\R/', trim($dirty['out'])) ?: [] as $line) {
            if (trim($line) !== '') {
                $files[] = trim(substr($line, 3));
            }
        }
        return [
            'hash' => $hash, 'date' => $date, 'subject' => $subject,
            'branch' => $branch, 'upstream' => $this->upstream(),
            'modified' => $files,
        ];
    }

    /** fetch, then list commits on the upstream that HEAD does not have. */
    public function check(): array
    {
        $f = $this->fetch();
        if (!$f['ok']) {
            return $f;
        }
        $up = $this->upstream();
        $new = $this->git(['log', '--format=%h%x09%cI%x09%an%x09%s', 'HEAD..' . $up], 30);
        $commits = [];
        foreach (preg_split('/\R/', trim($new['out'])) ?: [] as $line) {
            if (trim($line) !== '') {
                [$h, $d, $a, $s] = array_pad(explode("\t", $line, 4), 4, '');
                $commits[] = ['hash' => $h, 'date' => $d, 'author' => $a, 'subject' => $s];
            }
        }
        return ['ok' => true, 'commits' => $commits, 'ahead' => $this->ahead($up), 'output' => $f['output']];
    }

    /** fetch + reset --hard upstream + opcache reset. Migrations are run by the caller. */
    public function update(): array
    {
        $f = $this->fetch();
        if (!$f['ok']) {
            return $f;
        }
        $up = $this->upstream();
        $ahead = $this->ahead($up);
        if ($ahead > 0) {
            return ['ok' => false, 'output' => $f['output'],
                'message' => "เครื่องนี้มี $ahead commit ที่ยังไม่ได้ push ขึ้น $up — ยกเลิกการอัปเดตเพื่อไม่ให้งานนั้นหาย ให้ push ก่อนแล้วลองใหม่"];
        }
        $before = trim($this->git(['rev-parse', '--short', 'HEAD'], 20)['out']);
        $r = $this->git(['reset', '--hard', $up], 120);
        $out = $f['output'] . "\n$ git reset --hard $up\n" . $r['out'];
        if ($r['code'] !== 0) {
            return ['ok' => false, 'output' => $out, 'message' => $this->explain($r['out']) ?? 'git reset ไม่สำเร็จ'];
        }
        $after = trim($this->git(['rev-parse', '--short', 'HEAD'], 20)['out']);
        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }
        return ['ok' => true, 'before' => $before, 'after' => $after, 'output' => $out];
    }

    private function upstream(): string
    {
        $u = $this->git(['rev-parse', '--abbrev-ref', '--symbolic-full-name', '@{u}'], 20);
        $name = trim($u['out']);
        return ($u['code'] === 0 && preg_match('#^[\w.\-]+/[\w.\-/]+$#', $name)) ? $name : 'origin/main';
    }

    private function ahead(string $up): int
    {
        $r = $this->git(['rev-list', '--count', $up . '..HEAD'], 20);
        return $r['code'] === 0 ? (int) trim($r['out']) : 0;
    }

    /** fetch with up to 3 tries when DNS fails. */
    private function fetch(): array
    {
        $out = '';
        for ($i = 0; $i < 3; $i++) {
            $r = $this->git(['fetch', '--prune', 'origin'], 120);
            $out .= "$ git fetch --prune origin\n" . $r['out'];
            if ($r['code'] === 0) {
                return ['ok' => true, 'output' => $out];
            }
            if (!str_contains($r['out'], 'Could not resolve host')) {
                break;
            }
            sleep(2);
        }
        return ['ok' => false, 'output' => $out,
            'message' => $r['timeout'] ? 'git fetch ใช้เวลานานเกินกำหนด (ตรวจการเชื่อมต่อเครือข่าย)' : ($this->explain($r['out']) ?? 'git fetch ไม่สำเร็จ')];
    }

    private function explain(string $out): ?string
    {
        $map = [
            'Could not resolve host' => 'เครื่องเซิร์ฟเวอร์หา DNS ของ remote ไม่เจอ — ตรวจการเชื่อมต่ออินเทอร์เน็ต/DNS ของเครื่อง',
            'could not read Username' => 'repo เป็นแบบส่วนตัวและเซิร์ฟเวอร์ไม่มีสิทธิ์อ่าน — ตั้ง deploy key หรือ token แบบอ่านอย่างเดียว',
            'Permission denied (publickey)' => 'SSH key ของบัญชีเว็บไม่มีสิทธิ์อ่าน repo — ตั้ง deploy key แบบอ่านอย่างเดียว',
            'Authentication failed' => 'ข้อมูลเข้าสู่ระบบของ git ไม่ถูกต้องหรือหมดอายุ',
            'dubious ownership' => 'git ปฏิเสธเพราะเจ้าของโฟลเดอร์ไม่ตรงกับบัญชีเว็บ',
            'index.lock' => 'มี git อีกโปรเซสทำงานอยู่ (.git/index.lock) — รอสักครู่ หรือถ้าแน่ใจว่าไม่มี git รันอยู่ให้ลบไฟล์นั้น',
            'Permission denied' => 'บัญชีเว็บไม่มีสิทธิ์เขียนไฟล์ในโฟลเดอร์ระบบหรือ .git',
            'unable to access' => 'เชื่อมต่อ remote ไม่ได้ (เครือข่าย/proxy/ไฟร์วอลล์)',
        ];
        foreach ($map as $needle => $msg) {
            if (stripos($out, $needle) !== false) {
                return $msg;
            }
        }
        return null;
    }

    private function git(array $args, int $timeout): array
    {
        $bin = (string) (app_config()['app']['git_path'] ?? 'git');
        $home = getenv('HOME') ?: (getenv('USERPROFILE') ?: $this->root . '/storage/logs');
        return self::run(
            [$bin, '-c', 'safe.directory=' . str_replace('\\', '/', $this->root), '-c', 'core.quotepath=off', ...$args],
            $timeout,
            $this->root,
            ['GIT_TERMINAL_PROMPT' => '0', 'GCM_INTERACTIVE' => 'never', 'HOME' => $home, 'LC_ALL' => 'C']
        );
    }

    /** Run argv directly (no shell) with a timeout; stdout+stderr go to one temp file. */
    public static function run(array $argv, int $timeout, string $cwd, array $env = []): array
    {
        $tmp = tempnam(sys_get_temp_dir(), 'upd');
        $proc = @proc_open($argv, [0 => ['pipe', 'r'], 1 => ['file', $tmp, 'w'], 2 => ['redirect', 1]], $pipes, $cwd, array_merge(getenv(), $env), ['bypass_shell' => true]);
        if (!is_resource($proc)) {
            @unlink($tmp);
            return ['code' => -1, 'out' => 'start failed', 'timeout' => false];
        }
        fclose($pipes[0]);
        $deadline = microtime(true) + $timeout;
        $exit = -1;
        $timedOut = false;
        while (true) {
            $st = proc_get_status($proc);
            if (!$st['running']) {
                $exit = (int) $st['exitcode'];
                break;
            }
            if (microtime(true) > $deadline) {
                $timedOut = true;
                proc_terminate($proc);
                break;
            }
            usleep(50000);
        }
        proc_close($proc);
        $out = (string) @file_get_contents($tmp);
        @unlink($tmp);
        return ['code' => $timedOut ? -1 : $exit, 'out' => $out, 'timeout' => $timedOut];
    }
}
