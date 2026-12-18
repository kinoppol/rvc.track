<?php
declare(strict_types=1);

/**
 * RVC-ONE (workspace.rvc.ac.th/oa) — SSO login and user sync.
 *
 * Settings live in config/config.php under 'oa' (never in git):
 *   'oa' => [
 *     'client_secret' => '...',            // or env OA_CLIENT_SECRET
 *     'client_id'     => 'cl_f1bdd9ab70',  // defaults below
 *     'base'          => 'https://workspace.rvc.ac.th/oa',
 *     'redirect_uri'  => 'https://track.rvc.ac.th/web/auth/callback.php',
 *     'sync_type'     => 'staff',          // staff | student | all
 *     'login_types'   => ['staff'],        // user_type values allowed to sign in (when the IdP sends user_type)
 *     'auto_create'   => true,             // create a local account on first SSO login
 *   ]
 * The secret is never logged, echoed or sent anywhere except to RVC-ONE over HTTPS (HTTP Basic).
 */

const OA_DEFAULTS = [
    'base' => 'https://workspace.rvc.ac.th/oa',
    'client_id' => 'cl_f1bdd9ab70',
    'client_secret' => '',
    'redirect_uri' => 'https://track.rvc.ac.th/web/auth/callback.php',
    'sync_type' => 'staff',
    'login_types' => ['staff'],
    'auto_create' => true,
    'timeout' => 20,
];

function oa_config(): array
{
    static $c = null;
    if ($c === null) {
        $c = array_merge(OA_DEFAULTS, (array) (app_config()['oa'] ?? []));
        $env = getenv('OA_CLIENT_SECRET');
        if (is_string($env) && $env !== '') {
            $c['client_secret'] = $env;
        }
        $c['base'] = rtrim((string) $c['base'], '/');
    }
    return $c;
}

function oa_enabled(): bool
{
    $c = oa_config();
    return $c['client_id'] !== '' && $c['client_secret'] !== '';
}

/**
 * Which sign-in methods are open: 'both' (RVC-ONE + password), 'password' (password only)
 * or 'sso' (RVC-ONE only; admins can still use a password via the break-glass link).
 * Without a working RVC-ONE connection it is always 'password', so nobody is locked out.
 */
const LOGIN_MODES = [
    'both'     => 'RVC-ONE และชื่อผู้ใช้/รหัสผ่าน',
    'password' => 'ชื่อผู้ใช้และรหัสผ่านเท่านั้น',
    'sso'      => 'RVC-ONE เท่านั้น',
];

function login_mode_setting(): string
{
    $m = (string) setting('login_mode', 'both');
    return isset(LOGIN_MODES[$m]) ? $m : 'both';
}

function login_mode(): string
{
    return oa_enabled() ? login_mode_setting() : 'password';
}

function sso_allowed(): bool
{
    return login_mode() !== 'password';
}

/** May this account sign in with a password under the current mode? Admins always may (break-glass). */
function password_login_allowed(array $u): bool
{
    return login_mode() !== 'sso' || $u['role'] === 'admin';
}

function oa_endpoint(string $which): string
{
    $c = oa_config();
    return $c['base'] . ['authorize' => '/index.php', 'verify' => '/api/verify_token.php', 'users' => '/api/users.php'][$which];
}

function oa_authorize_url(string $state): string
{
    $c = oa_config();
    return oa_endpoint('authorize') . '?' . http_build_query(['client_id' => $c['client_id'], 'redirect_uri' => $c['redirect_uri'], 'state' => $state]);
}

/** Base URL of this installation (folder that holds index.php), e.g. https://track.rvc.ac.th/web */
function app_base_url(): string
{
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
    if (!preg_match('/^[A-Za-z0-9.\-]+(:\d+)?$/', $host)) {
        $host = 'localhost';
    }
    $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
    $dir = rtrim(dirname($script), '/');
    if (str_ends_with($dir, '/auth')) {
        $dir = substr($dir, 0, -5);
    }
    return ($https ? 'https' : 'http') . '://' . $host . $dir;
}

/**
 * Server-to-server call with HTTP Basic client auth. Bounded retries on network errors / 5xx.
 * @return array{status:int, json:?array, error:?string}
 */
function oa_http(string $method, string $url, array $params = []): array
{
    $c = oa_config();
    $last = ['status' => 0, 'json' => null, 'error' => 'ยังไม่ได้เรียก'];
    for ($try = 1; $try <= 3; $try++) {
        $target = $method === 'GET' && $params ? $url . '?' . http_build_query($params) : $url;
        if (function_exists('curl_init')) {
            $ch = curl_init($target);
            $opts = [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 8,
                CURLOPT_TIMEOUT => (int) $c['timeout'],
                CURLOPT_HTTPAUTH => CURLAUTH_BASIC,
                CURLOPT_USERPWD => $c['client_id'] . ':' . $c['client_secret'],
                CURLOPT_HTTPHEADER => ['Accept: application/json'],
                CURLOPT_USERAGENT => 'rvc.track/' . APP_VERSION,
                CURLOPT_SSL_VERIFYPEER => true,
            ];
            if ($method === 'POST') {
                $opts[CURLOPT_POST] = true;
                $opts[CURLOPT_POSTFIELDS] = http_build_query($params);
            }
            curl_setopt_array($ch, $opts);
            $body = curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $err = $body === false ? curl_error($ch) : null;
            curl_close($ch);
        } else {
            $ctx = stream_context_create(['http' => [
                'method' => $method,
                'header' => "Authorization: Basic " . base64_encode($c['client_id'] . ':' . $c['client_secret']) . "\r\nAccept: application/json\r\n"
                    . ($method === 'POST' ? "Content-Type: application/x-www-form-urlencoded\r\n" : ''),
                'content' => $method === 'POST' ? http_build_query($params) : '',
                'timeout' => (int) $c['timeout'],
                'ignore_errors' => true,
            ]]);
            $body = @file_get_contents($target, false, $ctx);
            $status = 0;
            foreach ($http_response_header ?? [] as $h) {
                if (preg_match('#^HTTP/\S+\s+(\d{3})#', $h, $m)) {
                    $status = (int) $m[1];
                }
            }
            $err = $body === false ? 'เชื่อมต่อไม่ได้' : null;
        }
        $json = is_string($body) ? json_decode($body, true) : null;
        $last = ['status' => $status, 'json' => is_array($json) ? $json : null, 'error' => $err];
        if ($err === null && $status > 0 && $status < 500) {
            return $last;
        }
        if ($try < 3) {
            sleep($try);
        }
    }
    if ($last['error'] === null) {
        $last['error'] = 'RVC-ONE ตอบกลับผิดพลาด (HTTP ' . $last['status'] . ')';
    }
    return $last;
}

/**
 * Verify token_id/token_key with RVC-ONE. Never trust token_id by itself.
 * @return array{ok:bool, user?:array, error?:string}
 */
function oa_verify_token(string $tokenId, string $tokenKey): array
{
    if (!preg_match('/^\d{1,12}_\d{9,12}$/', $tokenId) || !preg_match('/^[A-Fa-f0-9]{64}$/', $tokenKey)) {
        return ['ok' => false, 'error' => 'รูปแบบโทเคนไม่ถูกต้อง'];
    }
    $r = oa_http('POST', oa_endpoint('verify'), ['token_id' => $tokenId, 'token_key' => $tokenKey]);
    if ($r['error'] !== null && $r['json'] === null) {
        return ['ok' => false, 'error' => 'ติดต่อ RVC-ONE เพื่อตรวจสอบการเข้าสู่ระบบไม่ได้ — ลองใหม่อีกครั้ง'];
    }
    $j = $r['json'] ?? [];
    if (($j['valid'] ?? false) !== true || !is_array($j['user'] ?? null) || empty($j['user']['id'])) {
        $e = (string) ($j['error'] ?? '');
        $msg = match (true) {
            str_contains($e, 'expired') || str_contains($e, 'invalid or expired') => 'การยืนยันตัวตนหมดอายุแล้ว (5 นาที) — กรุณาเข้าสู่ระบบใหม่',
            $e === 'invalid_client' => 'ระบบนี้ยังเชื่อมต่อ RVC-ONE ไม่ถูกต้อง (client_id/secret) — แจ้งผู้ดูแลระบบ',
            str_contains($e, 'not issued') => 'โทเคนนี้ไม่ได้ออกให้ระบบนี้',
            default => 'RVC-ONE ไม่ยืนยันการเข้าสู่ระบบนี้',
        };
        return ['ok' => false, 'error' => $msg];
    }
    if ((int) explode('_', $tokenId)[0] !== (int) $j['user']['id']) {
        return ['ok' => false, 'error' => 'ข้อมูลผู้ใช้ไม่ตรงกับโทเคน'];
    }
    return ['ok' => true, 'user' => $j['user']];
}

/* ---------- mapping RVC-ONE users to local accounts ---------- */

function oa_full_name(array $u): string
{
    $n = trim(trim((string) ($u['first_name'] ?? '')) . ' ' . trim((string) ($u['last_name'] ?? '')));
    return mb_substr($n !== '' ? $n : 'ผู้ใช้ RVC-ONE #' . (int) $u['id'], 0, 191);
}

function oa_department_id(?string $name): ?int
{
    $name = trim((string) $name);
    if ($name === '') {
        return null;
    }
    static $cache = [];
    if (!array_key_exists($name, $cache)) {
        $id = q_val('SELECT id FROM departments WHERE name = ? LIMIT 1', [$name]);
        $cache[$name] = $id ? (int) $id : null;
    }
    return $cache[$name];
}

/**
 * Idempotent upsert by RVC-ONE id. Updates $stats (added/updated/suspended/reactivated/linked/unchanged).
 * Never stores national_id, phones or birthdate (PDPA: not needed here).
 * @return int local user id
 */
function oa_upsert_user(array $u, array &$stats): int
{
    $oaId = (int) $u['id'];
    $name = oa_full_name($u);
    $dept = mb_substr(trim((string) ($u['department'] ?? '')), 0, 191) ?: null;
    $type = mb_substr((string) ($u['user_type'] ?? ''), 0, 20) ?: null;
    $status = ($u['status'] ?? 'active') === 'suspended' ? 'suspended' : 'active';
    $email = trim((string) ($u['email'] ?? $u['google_email'] ?? '')) ?: null;
    if ($email !== null && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $email = null;
    }
    $apiUsername = strtolower(trim((string) ($u['username'] ?? '')));
    $apiUsername = preg_match('/^[a-z0-9._\-]{3,64}$/', $apiUsername) ? $apiUsername : null; // same rule as the users page

    // position + duties[] arrive only when the app has the `duties` scope: leave stored values alone otherwise
    $rms = oa_rms_fields($u);

    $local = q_one('SELECT * FROM users WHERE oa_user_id = ?', [$oaId]);
    if (!$local && $apiUsername !== null) {
        // link an existing local (non-admin) account with the same username, once
        $cand = q_one("SELECT * FROM users WHERE username = ? AND oa_user_id IS NULL AND role <> 'admin'", [$apiUsername]);
        if ($cand) {
            q('UPDATE users SET oa_user_id = ? WHERE id = ?', [$oaId, $cand['id']]);
            $local = q_one('SELECT * FROM users WHERE id = ?', [$cand['id']]);
            $stats['linked'] = ($stats['linked'] ?? 0) + 1;
        }
    }

    if (!$local) {
        $username = $apiUsername !== null && !q_val('SELECT COUNT(*) FROM users WHERE username = ?', [$apiUsername]) ? $apiUsername : 'oa' . $oaId;
        q('INSERT INTO users (username, password_hash, full_name, department_id, role, email, is_active, must_change_password, oa_user_id, oa_user_type, oa_department, oa_status, oa_synced_at)
            VALUES (?,?,?,?,?,?,?,0,?,?,?,?,NOW())', [
            $username, password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT), $name, oa_department_id($dept), 'staff', $email,
            $status === 'active' ? 1 : 0, $oaId, $type, $dept, $status,
        ]);
        $stats['added'] = ($stats['added'] ?? 0) + 1;
        $newId = (int) db()->lastInsertId();
        if ($rms) {
            if (($rms['oa_position'] ?? null) !== null) {
                $rms['position'] = $rms['oa_position'];
            }
            $cols = implode(', ', array_map(static fn ($k) => "$k = ?", array_keys($rms)));
            q("UPDATE users SET $cols WHERE id = ?", [...array_values($rms), $newId]);
        }
        return $newId;
    }

    $sets = ['full_name' => $name, 'oa_user_type' => $type, 'oa_department' => $dept, 'oa_status' => $status];
    if ($rms) {
        // keep the local ตำแหน่ง in step with RMS unless an admin typed something different here
        if (array_key_exists('oa_position', $rms) && $rms['oa_position'] !== null
            && (trim((string) $local['position']) === '' || (string) $local['position'] === (string) ($local['oa_position'] ?? ''))) {
            $rms['position'] = $rms['oa_position'];
        }
        $sets += $rms;
    }
    if ($email !== null) {
        $sets['email'] = $email;
    }
    if (!$local['department_id'] && ($d = oa_department_id($dept))) {
        $sets['department_id'] = $d;
    }
    if ($status === 'suspended' && (int) $local['is_active'] === 1) {
        $sets['is_active'] = 0;
        $stats['suspended'] = ($stats['suspended'] ?? 0) + 1;
    } elseif ($status === 'active' && ($local['oa_status'] ?? '') === 'suspended' && (int) $local['is_active'] === 0) {
        // only re-enable accounts that RVC-ONE itself had suspended, not ones an admin disabled here
        $sets['is_active'] = 1;
        $stats['reactivated'] = ($stats['reactivated'] ?? 0) + 1;
    }
    $changed = false;
    foreach ($sets as $k => $v) {
        if ((string) ($local[$k] ?? '') !== (string) ($v ?? '')) {
            $changed = true;
            break;
        }
    }
    $cols = implode(', ', array_map(static fn ($k) => "$k = ?", array_keys($sets)));
    q("UPDATE users SET $cols, oa_synced_at = NOW() WHERE id = ?", [...array_values($sets), $local['id']]);
    if ($changed && !isset($sets['is_active'])) {
        $stats['updated'] = ($stats['updated'] ?? 0) + 1;
    } elseif (!$changed) {
        $stats['unchanged'] = ($stats['unchanged'] ?? 0) + 1;
    }
    return (int) $local['id'];
}

/** Does the users table have the RMS columns yet (migration 0023)? Cached per request. */
function users_have_rms_columns(): bool
{
    static $has = null;
    if ($has === null) {
        try {
            $has = (bool) q_one("SHOW COLUMNS FROM users LIKE 'oa_duties'");
        } catch (Throwable) {
            $has = false;
        }
    }
    return $has;
}

/**
 * RMS position/duties from an RVC-ONE user object → users columns. [] when the payload has neither
 * (the app lacks the `duties` scope), so stored values are never wiped by a payload that simply omits them.
 */
function oa_rms_fields(array $u): array
{
    if (!users_have_rms_columns() || (!array_key_exists('position', $u) && !array_key_exists('duties', $u))) {
        return [];
    }
    $out = [];
    if (array_key_exists('position', $u)) {
        $pos = trim((string) ($u['position'] ?? ''));
        $out['oa_position'] = $pos !== '' ? mb_substr($pos, 0, 191) : null;
    }
    if (array_key_exists('duties', $u)) {
        $list = [];
        foreach ((array) $u['duties'] as $d) {
            if (!is_array($d) || trim((string) ($d['role'] ?? '')) === '') {
                continue;
            }
            $clean = static fn ($v) => ($v = trim((string) ($v ?? ''))) !== '' ? mb_substr($v, 0, 191) : null;
            $list[] = ['role' => $clean($d['role']), 'unit' => $clean($d['unit'] ?? null), 'division' => $clean($d['division'] ?? null), 'unit_type' => $clean($d['unit_type'] ?? null)];
            if (count($list) >= 50) {
                break;
            }
        }
        $out['oa_duties'] = $list ? json_encode($list, JSON_UNESCAPED_UNICODE) : null;
    }
    return $out;
}

/** Stored duties of a user row: list of {role, unit, division, unit_type}. */
function user_duties(array $user): array
{
    $d = json_decode((string) ($user['oa_duties'] ?? ''), true);
    return is_array($d) ? $d : [];
}

/** Role groups used to filter people when assigning work. */
const STAFF_ROLE_GROUPS = [
    'head_unit' => 'หัวหน้างาน',
    'head_dept' => 'หัวหน้าแผนก',
    'deputy'    => 'รองผู้อำนวยการ',
    'teacher'   => 'ครู',
    'officer'   => 'เจ้าหน้าที่',
];

/**
 * Which STAFF_ROLE_GROUPS a person belongs to, from RMS position/duties (falls back to the local ตำแหน่ง).
 * เจ้าหน้าที่ = staff who are neither teachers nor executives. Someone with no position data at all gets [].
 */
function staff_role_groups(array $user): array
{
    $duties = user_duties($user);
    $pos = trim((string) (($user['oa_position'] ?? '') ?: ($user['position'] ?? '')));
    $roles = array_map(static fn ($d) => (string) $d['role'], $duties);
    $all = implode(' | ', array_merge([$pos], $roles));
    $g = [];
    $isDirector = false;
    foreach (array_merge([['role' => $pos, 'unit_type' => null]], $duties) as $d) {
        $role = trim((string) ($d['role'] ?? ''));
        if ($role === '') {
            continue;
        }
        $type = (string) ($d['unit_type'] ?? '');
        if (str_contains($role, 'รองผู้อำนวยการ')) {
            $g['deputy'] = true;
        } elseif (str_starts_with($role, 'ผู้อำนวยการ')) {
            $isDirector = true;
        } elseif (str_starts_with($role, 'หัวหน้า')) {
            if ($type === 'แผนกวิชา' || str_contains($role, 'แผนก') || str_contains($role, 'ภาควิชา')) {
                $g['head_dept'] = true;
            } elseif ($type === 'งาน' || str_starts_with($role, 'หัวหน้างาน')) {
                $g['head_unit'] = true;
            }
        }
    }
    if (preg_match('/ครู|อาจารย์/u', $all)) {
        $g['teacher'] = true;
    }
    if (!isset($g['teacher']) && !isset($g['deputy']) && !$isDirector && trim($all, ' |') !== '') {
        $g['officer'] = true;
    }
    return array_keys(array_intersect_key(STAFF_ROLE_GROUPS, $g));
}

/** Short duty summary for lists: "หัวหน้างาน งานติดตามฯ · ครูประจำ แผนกวิชา IT". */
function user_duties_line(array $user, int $max = 3): string
{
    $parts = [];
    foreach (user_duties($user) as $d) {
        $parts[] = trim($d['role'] . ' ' . ($d['unit'] ?? ''));
    }
    $more = count($parts) - $max;
    return implode(' · ', array_slice($parts, 0, $max)) . ($more > 0 ? " · +{$more}" : '');
}

/**
 * Pull users from RVC-ONE. Incremental from the stored `since` unless $full.
 * `since` moves to this round's server_time only after every page succeeded.
 */
function oa_sync(bool $full = false, string $by = 'manual'): array
{
    $c = oa_config();
    $started = microtime(true);
    $stats = ['added' => 0, 'updated' => 0, 'suspended' => 0, 'reactivated' => 0, 'linked' => 0, 'unchanged' => 0, 'pages' => 0, 'received' => 0];
    $since = $full ? null : (setting('oa_sync_since') ?: null);
    $result = ['ok' => false, 'mode' => $since === null ? 'full' : 'incremental', 'since' => $since, 'by' => $by, 'at' => date('c')];

    if (!oa_enabled()) {
        $result['error'] = 'ยังไม่ได้ตั้งค่า client_secret ของ RVC-ONE';
        return oa_sync_finish($result, $stats, $started);
    }
    $lock = APP_ROOT . '/storage/logs/oa-sync.lock';
    $fh = @fopen($lock, 'c');
    if ($fh && !flock($fh, LOCK_EX | LOCK_NB)) {
        $result['error'] = 'มีการซิงค์อีกรอบกำลังทำงานอยู่';
        return oa_sync_finish($result, $stats, $started, false);
    }

    $params = ['type' => $c['sync_type'], 'limit' => 500];
    if ($since !== null) {
        $params['since'] = $since;
    }
    $serverTime = null;
    $restarted = false;
    $cursor = null;
    while (true) {
        $q = $cursor !== null ? ['cursor' => $cursor, 'limit' => 500] : $params;
        $r = oa_http('GET', oa_endpoint('users'), $q);
        $j = $r['json'];
        if (!$j || ($j['ok'] ?? false) !== true) {
            $code = (string) ($j['error'] ?? '');
            if ($code === 'bad_cursor' && !$restarted) {
                $restarted = true;   // start this round again from the first page
                $cursor = null;
                $serverTime = null;
                continue;
            }
            $result['error'] = match ($code) {
                'invalid_client' => 'client_id / client_secret ไม่ถูกต้อง หรือแอปถูกปิดใช้งานใน RVC-ONE',
                'sync_disabled' => 'RVC-ONE ยังไม่เปิดสิทธิ์ User-sync API ให้แอปนี้',
                'type_not_allowed' => 'แอปนี้ไม่ได้รับอนุญาตให้ดึงผู้ใช้ประเภท “' . $c['sync_type'] . '”',
                'bad_since' => 'ค่า since ที่เก็บไว้ไม่ถูกต้อง — กด “ซิงค์ทั้งหมดใหม่”',
                '' => $r['error'] ?? ('RVC-ONE ตอบกลับผิดพลาด (HTTP ' . $r['status'] . ')'),
                default => 'RVC-ONE: ' . $code . (isset($j['message']) ? ' — ' . mb_substr((string) $j['message'], 0, 200) : ''),
            };
            break;
        }
        $stats['pages']++;
        $serverTime ??= (string) ($j['server_time'] ?? '');
        foreach ((array) ($j['users'] ?? []) as $u) {
            if (is_array($u) && !empty($u['id'])) {
                oa_upsert_user($u, $stats);
                $stats['received']++;
            }
        }
        if (empty($j['has_more']) || empty($j['next_cursor'])) {
            $result['ok'] = true;
            break;
        }
        $cursor = (string) $j['next_cursor'];
        if ($stats['pages'] > 2000) {
            $result['error'] = 'จำนวนหน้ามากผิดปกติ หยุดเพื่อความปลอดภัย';
            break;
        }
    }
    if ($result['ok'] && $serverTime) {
        setting_set('oa_sync_since', $serverTime);
        $result['next_since'] = $serverTime;
    }
    if ($fh) {
        flock($fh, LOCK_UN);
        fclose($fh);
    }
    return oa_sync_finish($result, $stats, $started);
}

function oa_sync_finish(array $result, array $stats, float $started, bool $record = true): array
{
    $result['stats'] = $stats;
    $result['seconds'] = round(microtime(true) - $started, 1);
    if ($record) {
        setting_set('oa_sync_last', json_encode($result, JSON_UNESCAPED_UNICODE));
        audit('oa.sync', 'users', null, ['ok' => $result['ok'], 'mode' => $result['mode'], 'by' => $result['by'], 'error' => $result['error'] ?? null] + $stats);
    }
    return $result;
}

/** Write the client secret into config/config.php (outside git). */
function oa_save_secret(string $secret): bool
{
    $cfg = require CONFIG_FILE;
    $cfg['oa'] = array_merge((array) ($cfg['oa'] ?? []), ['client_secret' => $secret]);
    $php = "<?php\n// สร้างโดย install.php / หน้า RVC-ONE — อย่าเผยแพร่ไฟล์นี้ และอย่า commit ขึ้น git\nreturn " . var_export($cfg, true) . ";\n";
    $tmp = CONFIG_FILE . '.tmp';
    if (@file_put_contents($tmp, $php, LOCK_EX) === false || !@rename($tmp, CONFIG_FILE)) {
        @unlink($tmp);
        return false;
    }
    if (function_exists('opcache_invalidate')) {
        @opcache_invalidate(CONFIG_FILE, true);
    }
    return true;
}

/** SSO: sign the RVC-ONE user in (creating/linking the local account). */
function oa_login_user(array $oaUser): array|string
{
    $c = oa_config();
    if (!sso_allowed()) {
        return 'ผู้ดูแลระบบปิดการเข้าสู่ระบบผ่าน RVC-ONE ไว้ — ใช้ชื่อผู้ใช้และรหัสผ่านของระบบนี้';
    }
    $type = (string) ($oaUser['user_type'] ?? '');
    if ($type !== '' && !in_array($type, (array) $c['login_types'], true)) {
        return 'บัญชีประเภทนี้ (' . $type . ') ยังไม่ได้รับอนุญาตให้ใช้ระบบนี้';
    }
    $local = q_one('SELECT * FROM users WHERE oa_user_id = ?', [(int) $oaUser['id']]);
    if (!$local) {
        if (!$c['auto_create']) {
            return 'ยังไม่มีบัญชีของคุณในระบบนี้ — แจ้งผู้ดูแลระบบให้ซิงค์รายชื่อจาก RVC-ONE';
        }
        $stats = [];
        $uid = oa_upsert_user($oaUser + ['status' => 'active'], $stats);
        $local = q_one('SELECT * FROM users WHERE id = ?', [$uid]);
    } else {
        $stats = [];
        oa_upsert_user($oaUser + ['status' => $local['oa_status'] ?: 'active'], $stats);
        $local = q_one('SELECT * FROM users WHERE id = ?', [$local['id']]);
    }
    if (!$local || !(int) $local['is_active']) {
        return 'บัญชีนี้ถูกระงับการใช้งานในระบบนี้ — ติดต่อผู้ดูแลระบบ';
    }
    q('UPDATE users SET failed_logins = 0, locked_until = NULL, last_login_at = NOW(), must_change_password = 0 WHERE id = ?', [$local['id']]);
    session_regenerate_id(true);
    unset($_SESSION['impersonator']);
    $_SESSION['uid'] = (int) $local['id'];
    return $local;
}
