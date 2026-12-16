<?php
declare(strict_types=1);

/*
 * AI assistant: OpenAI-compatible chat providers (OpenRouter, Google AI Studio,
 * ThaiLLM, Ollama/LM Studio/vLLM or any other server), chosen per message by the user.
 * API keys live in config/config.php ('ai_keys' => [provider id => key]) — never in
 * the database, never in git, never sent to the browser.
 * The model acts only through the tools below, and each tool re-checks the signed-in
 * user's own permissions, so the assistant can never do more than the user could.
 */

function ai_presets(): array
{
    return [
        'openrouter' => ['name' => 'OpenRouter', 'base_url' => 'https://openrouter.ai/api/v1', 'auth_style' => 'bearer', 'is_external' => 1,
            'hint' => 'สร้างคีย์ที่ openrouter.ai/keys · ใช้ได้หลายค่าย (Claude, GPT, Gemini, Llama, Qwen …)'],
        'google' => ['name' => 'Google AI Studio (Gemini)', 'base_url' => 'https://generativelanguage.googleapis.com/v1beta/openai', 'auth_style' => 'bearer', 'is_external' => 1,
            'hint' => 'สร้างคีย์ที่ aistudio.google.com/apikey · ใช้ endpoint แบบ OpenAI-compatible ของ Gemini'],
        'thaillm' => ['name' => 'ThaiLLM', 'base_url' => 'http://thaillm.or.th/api/v1', 'auth_style' => 'both', 'is_external' => 1,
            'hint' => 'ขอคีย์ที่ playground.thaillm.or.th · บางโมเดลมี path ของตัวเอง เช่น http://thaillm.or.th/api/typhoon/v1 ถ้าดึงรายชื่อโมเดลไม่ได้ ให้พิมพ์ชื่อโมเดลเอง'],
        'ollama' => ['name' => 'Ollama (เครื่องในวิทยาลัย)', 'base_url' => 'http://localhost:11434/v1', 'auth_style' => 'none', 'is_external' => 0,
            'hint' => 'LLM ที่รันในเครือข่ายวิทยาลัย ข้อมูลไม่ออกนอกวิทยาลัย'],
        'custom' => ['name' => 'LLM server อื่น ๆ (OpenAI-compatible)', 'base_url' => 'http://', 'auth_style' => 'bearer', 'is_external' => 1,
            'hint' => 'เช่น LM Studio, vLLM, LiteLLM, OpenAI, Typhoon — ใส่ base URL ที่ลงท้ายด้วย /v1'],
    ];
}

function ai_auth_styles(): array
{
    return ['bearer' => 'Authorization: Bearer', 'apikey' => 'header apikey', 'both' => 'ทั้งสองแบบ', 'none' => 'ไม่ต้องใช้คีย์'];
}

/* ---------- keys (config/config.php only) ---------- */

function ai_key(int $providerId): string
{
    $k = (string) ((app_config()['ai_keys'] ?? [])[$providerId] ?? '');
    if (str_starts_with($k, 'env:')) {
        $k = (string) getenv(substr($k, 4));
    }
    return $k;
}

function ai_has_key(int $providerId): bool
{
    return ai_key($providerId) !== '';
}

/** Rewrite config/config.php with one provider's key set (null removes it). */
function ai_save_key(int $providerId, ?string $key): bool
{
    $cfg = require CONFIG_FILE;
    $keys = (array) ($cfg['ai_keys'] ?? []);
    if ($key === null || $key === '') {
        unset($keys[$providerId]);
    } else {
        $keys[$providerId] = $key;
    }
    $cfg['ai_keys'] = $keys;
    $php = "<?php\n// สร้างโดย install.php / หน้า RVC-ONE / หน้าผู้ช่วย AI — อย่าเผยแพร่ไฟล์นี้ และอย่า commit ขึ้น git\nreturn " . var_export($cfg, true) . ";\n";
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

/* ---------- HTTP ---------- */

/** @return array{0:int,1:?array,2:string} [http code, decoded json, error text] */
function ai_http(array $p, string $method, string $path, ?array $body = null, int $timeout = 90): array
{
    $url = rtrim((string) $p['base_url'], '/') . $path;
    $key = ai_key((int) $p['id']);
    $h = ['Accept: application/json'];
    if ($body !== null) {
        $h[] = 'Content-Type: application/json';
    }
    if ($key !== '' && in_array($p['auth_style'], ['bearer', 'both'], true)) {
        $h[] = 'Authorization: Bearer ' . $key;
    }
    if ($key !== '' && in_array($p['auth_style'], ['apikey', 'both'], true)) {
        $h[] = 'apikey: ' . $key;
    }
    if (str_contains($url, 'openrouter.ai')) {
        $h[] = 'X-Title: ' . app_name();
    }
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => $h,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_FOLLOWLOCATION => false,
    ]);
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_UNICODE));
    }
    $raw = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $err = $raw === false ? curl_error($ch) : '';
    curl_close($ch);
    if ($raw === false) {
        return [0, null, 'เชื่อมต่อไม่ได้: ' . $err];
    }
    $json = json_decode((string) $raw, true);
    if ($code >= 400 || !is_array($json)) {
        $msg = is_array($json) ? (string) ($json['error']['message'] ?? $json['error'] ?? $json['message'] ?? $json['detail'] ?? '') : '';
        if ($msg === '' && is_array($json['error'] ?? null)) {
            $msg = json_encode($json['error'], JSON_UNESCAPED_UNICODE);
        }
        $msg = $msg !== '' ? $msg : mb_substr(trim(strip_tags((string) $raw)), 0, 160);
        $map = [401 => 'คีย์ API ไม่ถูกต้อง', 403 => 'คีย์นี้ไม่มีสิทธิ์', 404 => 'ไม่พบ endpoint (ตรวจ base URL)', 429 => 'เรียกใช้ถี่เกินไป / โควตาหมด'];
        return [$code, is_array($json) ? $json : null, trim(($map[$code] ?? ('HTTP ' . $code)) . ($msg !== '' ? ' — ' . $msg : ''))];
    }
    return [$code, $json, ''];
}

/** Test the connection and fetch the model list. @return array{ok:bool,models:string[],error:string} */
function ai_fetch_models(array $p): array
{
    [$code, $json, $err] = ai_http($p, 'GET', '/models', null, 25);
    if ($err !== '') {
        return ['ok' => false, 'models' => [], 'error' => $err];
    }
    $list = $json['data'] ?? $json['models'] ?? (array_is_list($json) ? $json : []);
    $ids = [];
    foreach ((array) $list as $m) {
        $id = is_array($m) ? (string) ($m['id'] ?? $m['name'] ?? $m['model'] ?? '') : (string) $m;
        $id = preg_replace('#^models/#', '', $id);
        if ($id !== '' && mb_strlen($id) <= 191) {
            $ids[] = $id;
        }
    }
    $ids = array_values(array_unique($ids));
    sort($ids, SORT_NATURAL | SORT_FLAG_CASE);
    return ['ok' => true, 'models' => $ids, 'error' => $ids ? '' : 'เชื่อมต่อได้ แต่ไม่พบรายชื่อโมเดล — เพิ่มชื่อโมเดลเองได้'];
}

/* ---------- who can use which model ---------- */

function ai_enabled(): bool
{
    return setting('ai_enabled', '0') === '1';
}

/** Enabled models of enabled providers that have a key (or need none). */
function ai_available_models(): array
{
    try {
        $rows = q_all("SELECT m.id, m.model_id, m.label, m.supports_tools, p.id AS provider_id, p.name AS provider, p.is_external, p.auth_style
            FROM ai_models m JOIN ai_providers p ON p.id = m.provider_id
            WHERE m.is_enabled = 1 AND p.is_enabled = 1 ORDER BY p.sort_order, p.id, m.label, m.model_id");
    } catch (Throwable $e) {
        return [];
    }
    return array_values(array_filter($rows, static fn ($r) => $r['auth_style'] === 'none' || ai_has_key((int) $r['provider_id'])));
}

function ai_user_allowed(): bool
{
    if (!ai_enabled() || !current_user()) {
        return false;
    }
    return setting('ai_roles', 'all') === 'all' || can_manage();
}

/* ---------- tools: everything runs with the signed-in user's own permissions ---------- */

function ai_tool_defs(): array
{
    $fn = static fn (string $name, string $desc, array $props = [], array $req = []) => ['type' => 'function', 'function' => [
        'name' => $name, 'description' => $desc,
        'parameters' => ['type' => 'object', 'properties' => (object) $props, 'required' => $req],
    ]];
    $tools = [
        $fn('my_tasks', 'รายการงานกรอกข้อมูลที่มอบหมายให้ผู้ใช้คนนี้ (สถานะ กำหนดส่ง ลิงก์)'),
        $fn('get_form', 'ดูคำถามทั้งหมดของงานหนึ่งชิ้น พร้อมคำตอบที่บันทึกไว้ ใช้ก่อน save_answers ทุกครั้ง', ['assignment_id' => ['type' => 'integer']], ['assignment_id']),
        $fn('save_answers', 'บันทึกคำตอบเป็นร่าง (ยังไม่ส่ง) ให้งานชิ้นหนึ่ง answers คือ object ที่ key = field_key ค่า: ตัวเลข/ข้อความ/วันที่ YYYY-MM-DD/ตัวเลือก (ตรงตามตัวเลือก)/array ของตัวเลือก (multi)/array ของ object ต่อแถว (table, key = คอลัมน์) — คำตอบที่ส่งมาจะแทนคำตอบเดิมของข้อนั้น',
            ['assignment_id' => ['type' => 'integer'], 'answers' => ['type' => 'object']], ['assignment_id', 'answers']),
        $fn('open_page', 'สร้างลิงก์ไปยังหน้าหนึ่งของระบบให้ผู้ใช้กดเปิด route เช่น tasks, respond, request, requests, indicators, students, ic, pk4, library, profile',
            ['route' => ['type' => 'string'], 'id' => ['type' => 'integer'], 'label' => ['type' => 'string']], ['route']),
    ];
    if (can_view_all()) {
        $tools[] = $fn('list_requests', 'รายการคำขอข้อมูล (code ชื่อ สถานะ กำหนดส่ง ความคืบหน้า) กรองสถานะได้: draft, open, closed, sent', ['status' => ['type' => 'string']]);
        $tools[] = $fn('request_progress', 'ความคืบหน้าของคำขอหนึ่ง: จำนวนตามสถานะ และผู้ที่ยังไม่ส่ง', ['request_id' => ['type' => 'integer']], ['request_id']);
        $tools[] = $fn('indicator', 'คำนวณตัวชี้วัดจากข้อมูล ศธ.02 (ได้เฉพาะยอดรวม) ไม่ใส่ key เพื่อดูรายการตัวชี้วัดและพารามิเตอร์ params เช่น {"date":"2026-11-10","level":"ปวช."}',
            ['key' => ['type' => 'string'], 'params' => ['type' => 'object']]);
    }
    return $tools;
}

/** Run one tool call for the current user. Returns a JSON-able result. */
function ai_run_tool(string $name, array $args, bool $external, array &$links): array
{
    $me = current_user();
    $uid = (int) $me['id'];
    switch ($name) {
        case 'my_tasks':
            $rows = q_all("SELECT a.id, a.status, a.scope_label, COALESCE(a.due_date, r.due_date) AS due, r.code, r.title, r.status AS req_status
                FROM assignments a JOIN requests r ON r.id = a.request_id WHERE a.user_id = ? AND r.status <> 'draft'
                ORDER BY FIELD(a.status,'returned','pending','draft','submitted','accepted'), due IS NULL, due LIMIT 40", [$uid]);
            return ['tasks' => array_map(static fn ($r) => [
                'assignment_id' => (int) $r['id'], 'code' => $r['code'], 'title' => $r['title'], 'scope' => $r['scope_label'],
                'status' => assignment_status_labels()[$r['status']] ?? $r['status'], 'request_open' => $r['req_status'] === 'open',
                'due' => $r['due'], 'url' => url('respond', ['id' => $r['id']]),
            ], $rows)];

        case 'get_form':
        case 'save_answers':
            $a = q_one('SELECT a.*, u.full_name FROM assignments a JOIN users u ON u.id = a.user_id WHERE a.id = ?', [(int) ($args['assignment_id'] ?? 0)]);
            if (!$a || !can_see_assignment($a)) {
                return ['error' => 'ไม่พบงานนี้ หรือผู้ใช้ไม่มีสิทธิ์เปิด'];
            }
            $req = q_one('SELECT * FROM requests WHERE id = ?', [$a['request_id']]);
            $isOwner = (int) $a['user_id'] === $uid;
            $editable = $req['status'] === 'open' && in_array($a['status'], ['pending', 'draft', 'returned'], true) && ($isOwner || can_manage());
            $fields = request_fields((int) $req['id']);
            if ($name === 'get_form') {
                $ans = load_answers((int) $a['id']);
                $qs = [];
                foreach ($fields as $f) {
                    if ($f['type'] === 'section') {
                        $qs[] = ['section' => $f['label']];
                        continue;
                    }
                    $v = $ans[(int) $f['id']]['value_text'] ?? null;
                    $q = ['field_key' => $f['field_key'], 'label' => $f['label'], 'type' => $f['type'], 'required' => (bool) $f['is_required']];
                    if ($f['help']) { $q['help'] = $f['help']; }
                    if ($f['unit']) { $q['unit'] = $f['unit']; }
                    if (in_array($f['type'], ['choice', 'multi'], true)) { $q['options'] = $f['options']; }
                    if ($f['type'] === 'yesno') { $q['options'] = ['มี', 'ไม่มี']; }
                    if ($f['type'] === 'table') { $q['columns'] = array_map(static fn ($c) => array_filter(['key' => $c['key'], 'label' => $c['label'], 'type' => $c['type'], 'options' => $c['options'] ?: null, 'unit' => $c['unit'] ?: null]), table_columns($f)); }
                    if ($f['evidence'] !== 'none' || $f['type'] === 'file') { $q['evidence'] = $f['type'] === 'file' ? 'แนบไฟล์ในหน้าเว็บ' : ($f['evidence'] === 'required' ? 'ต้องแนบหลักฐานในหน้าเว็บ' : 'แนบหลักฐานได้ในหน้าเว็บ'); }
                    $q['current'] = in_array($f['type'], ['table', 'multi'], true) ? json_arr($v) : $v;
                    $qs[] = $q;
                }
                $links[] = ['url' => url('respond', ['id' => $a['id']]), 'label' => 'เปิดแบบฟอร์ม ' . $req['code']];
                return ['assignment_id' => (int) $a['id'], 'code' => $req['code'], 'title' => $req['title'], 'purpose' => $req['purpose'],
                    'respondent' => $isOwner ? 'ผู้ใช้เอง' : ($external ? 'ผู้อื่น (กรอกแทน)' : $a['full_name']), 'scope' => $a['scope_label'],
                    'status' => assignment_status_labels()[$a['status']] ?? $a['status'], 'editable' => $editable, 'questions' => $qs];
            }
            if (!$editable) {
                return ['error' => 'งานนี้แก้ไขไม่ได้ (คำขอปิดแล้ว ส่งแล้ว หรือไม่ใช่งานของผู้ใช้)'];
            }
            $byKey = array_column($fields, null, 'field_key');
            $post = [];
            $saved = [];
            $unknown = [];
            foreach ((array) ($args['answers'] ?? []) as $k => $v) {
                $f = $byKey[$k] ?? null;
                if (!$f || in_array($f['type'], ['section', 'file'], true)) {
                    $unknown[] = (string) $k;
                    continue;
                }
                $post['f' . $f['id']] = $f['type'] === 'table' ? array_values(array_filter((array) $v, 'is_array')) : $v;
                [$text, $num] = normalise_answer($f, $post);
                if ($text === null && $v !== null && $v !== '' && $v !== []) {
                    $unknown[] = $k . ' (ค่าไม่ตรงรูปแบบ/ตัวเลือก)';
                    continue;
                }
                q('INSERT INTO answers (assignment_id, field_id, value_text, value_num) VALUES (?,?,?,?)
                    ON DUPLICATE KEY UPDATE value_text = VALUES(value_text), value_num = VALUES(value_num)', [$a['id'], $f['id'], $text, $num]);
                $saved[] = $k;
            }
            if ($saved) {
                q('UPDATE assignments SET status = ?, last_saved_at = NOW() WHERE id = ?', [$a['status'] === 'pending' ? 'draft' : $a['status'], $a['id']]);
                assignment_event((int) $a['id'], 'saved', 'บันทึกร่างผ่านผู้ช่วย AI: ' . implode(', ', $saved));
                audit($isOwner ? 'assignment.ai_save' : 'assignment.edit_on_behalf', 'assignment', (int) $a['id'], ['fields' => count($saved), 'via' => 'ai']);
            }
            $links[] = ['url' => url('respond', ['id' => $a['id']]), 'label' => 'ตรวจทานและกดส่ง ' . $req['code']];
            return ['saved' => $saved, 'skipped' => $unknown, 'note' => 'บันทึกเป็นร่างเท่านั้น ผู้ใช้ต้องตรวจทาน แนบหลักฐาน และกด "ส่งข้อมูล" เองในหน้าเว็บ'];

        case 'open_page':
            $route = (string) ($args['route'] ?? '');
            if (!preg_match('/^[a-z][a-z0-9_]*$/', $route) || !is_file(APP_ROOT . '/pages/' . $route . '.php') || in_array($route, ['logout', 'file', 'icfile', 'reqfile'], true)) {
                return ['error' => 'ไม่มีหน้านี้'];
            }
            $params = !empty($args['id']) ? ['id' => (int) $args['id']] : [];
            $label = mb_substr(trim((string) ($args['label'] ?? '')), 0, 60) ?: 'เปิดหน้า';
            $links[] = ['url' => url($route, $params), 'label' => $label];
            return ['ok' => true, 'url' => url($route, $params)];

        case 'list_requests':
            if (!can_view_all()) {
                return ['error' => 'ไม่มีสิทธิ์'];
            }
            $st = (string) ($args['status'] ?? '');
            $rows = q_all("SELECT r.id, r.code, r.title, r.status, r.due_date,
                    (SELECT COUNT(*) FROM assignments a WHERE a.request_id = r.id) AS total,
                    (SELECT COUNT(*) FROM assignments a WHERE a.request_id = r.id AND a.status IN ('submitted','accepted')) AS done
                FROM requests r " . (isset(request_status_labels()[$st]) ? 'WHERE r.status = ? ' : '') . 'ORDER BY r.id DESC LIMIT 40', isset(request_status_labels()[$st]) ? [$st] : []);
            return ['requests' => array_map(static fn ($r) => ['request_id' => (int) $r['id'], 'code' => $r['code'], 'title' => $r['title'],
                'status' => request_status_labels()[$r['status']] ?? $r['status'], 'due' => $r['due_date'], 'submitted' => (int) $r['done'], 'assigned' => (int) $r['total'],
                'url' => url('request', ['id' => $r['id']])], $rows)];

        case 'request_progress':
            if (!can_view_all()) {
                return ['error' => 'ไม่มีสิทธิ์'];
            }
            $req = q_one('SELECT * FROM requests WHERE id = ?', [(int) ($args['request_id'] ?? 0)]);
            if (!$req) {
                return ['error' => 'ไม่พบคำขอนี้'];
            }
            $rows = q_all('SELECT a.status, a.scope_label, u.full_name FROM assignments a JOIN users u ON u.id = a.user_id WHERE a.request_id = ?', [$req['id']]);
            $counts = [];
            $waiting = [];
            foreach ($rows as $r) {
                $lbl = assignment_status_labels()[$r['status']] ?? $r['status'];
                $counts[$lbl] = ($counts[$lbl] ?? 0) + 1;
                if (in_array($r['status'], ['pending', 'draft', 'returned'], true)) {
                    $waiting[] = $r['full_name'] . ($r['scope_label'] ? ' (' . $r['scope_label'] . ')' : '');
                }
            }
            $links[] = ['url' => url('request', ['id' => $req['id']]), 'label' => 'เปิดคำขอ ' . $req['code']];
            $out = ['code' => $req['code'], 'title' => $req['title'], 'status' => request_status_labels()[$req['status']] ?? $req['status'], 'due' => $req['due_date'], 'counts' => $counts, 'not_submitted' => count($waiting)];
            if ($external) {
                $out['names'] = 'ไม่แสดงรายชื่อ เพราะโมเดลนี้อยู่นอกวิทยาลัย — ดูรายชื่อได้ในหน้าคำขอ';
            } else {
                $out['not_submitted_names'] = $waiting;
            }
            return $out;

        case 'indicator':
            if (!can_view_all()) {
                return ['error' => 'ไม่มีสิทธิ์'];
            }
            $key = (string) ($args['key'] ?? '');
            if ($key === '') {
                $list = [];
                foreach (ind_definitions() as $k => $d) {
                    $list[] = ['key' => $k, 'label' => $d['label'], 'group' => $d['group'], 'params' => $d['params']];
                }
                return ['indicators' => $list, 'param_help' => ind_param_defs()];
            }
            $res = indicator_compute($key, (array) ($args['params'] ?? []));
            if ($res['error']) {
                return ['error' => $res['error']];
            }
            $links[] = ['url' => url('indicators'), 'label' => 'เปิดหน้าตัวชี้วัด'];
            return ['indicator' => $res['def']['label'], 'value' => $res['value'], 'unit' => ($res['def']['mode'] ?? 'count') === 'rate' ? '%' : 'คน/ระเบียน',
                'definition' => $res['desc'], 'params' => ind_params_text($key, $res['params']), 'data_exported_on' => $res['import']['exported_on'] ?? null];
    }
    return ['error' => 'ไม่รู้จักเครื่องมือ ' . $name];
}

function ai_system_prompt(bool $external): string
{
    $me = current_user();
    $role = role_labels()[$me['role']] ?? $me['role'];
    return 'คุณคือ "ผู้ช่วย ' . app_name() . '" ของ' . setting('owner_unit', 'งานติดตามและประเมินผลการอาชีวศึกษา') . ' ' . college_name() . "\n"
        . 'ระบบนี้ใช้รวบรวมข้อมูลรายละเอียดจากบุคลากรที่ได้รับมอบหมาย พร้อมหลักฐาน แล้วสรุปเป็นยอดรวมส่ง สอศ.' . "\n"
        . 'ผู้ใช้ที่คุยด้วย: ' . $me['full_name'] . ' บทบาท ' . $role . ' · วันนี้ ' . thai_date(date('Y-m-d')) . ' (' . date('Y-m-d') . ")\n"
        . "กติกา:\n"
        . "- ตอบเป็นภาษาไทย สั้น ชัด สุภาพ ใช้รายการเมื่อช่วยให้อ่านง่าย\n"
        . "- ข้อมูลในระบบให้ได้มาจากเครื่องมือ (tools) เท่านั้น ห้ามเดาตัวเลข ถ้าเครื่องมือไม่มีข้อมูล ให้บอกตรง ๆ\n"
        . "- ทำได้เท่าที่เครื่องมือให้ทำ และเครื่องมือตรวจสิทธิ์ของผู้ใช้ทุกครั้ง ถ้าถูกปฏิเสธ ให้อธิบายว่าเพราะสิทธิ์\n"
        . "- ก่อนบันทึกคำตอบ ให้เรียก get_form ดู field_key และตัวเลือกก่อน ถ้าข้อมูลยังไม่ครบหรือกำกวม ให้ถามผู้ใช้ก่อน และสรุปสิ่งที่จะบันทึกให้ผู้ใช้ยืนยันก่อนเรียก save_answers\n"
        . "- คุณบันทึกได้แค่ร่าง การส่งข้อมูลและการแนบไฟล์หลักฐาน ผู้ใช้ต้องทำเองในหน้าเว็บ ให้ใส่ลิงก์ไปหน้านั้น\n"
        . "- ห้ามขอหรือบันทึกเลขบัตรประชาชน ที่อยู่ เบอร์โทร หรือข้อมูลสุขภาพของนักเรียน\n"
        . ($external ? "- โมเดลนี้อยู่นอกวิทยาลัย: อย่าขอให้ผู้ใช้พิมพ์ข้อมูลส่วนบุคคล\n" : '')
        . '- เส้นทางในระบบ: งานของฉัน=tasks, แบบฟอร์ม=respond&id=<assignment_id>, คำขอ=request&id=<id>, ตัวชี้วัด=indicators, นำเข้า ศธ.02=students, ควบคุมภายใน=ic / pk4';
}

/**
 * One chat turn. $history: [['role'=>'user'|'assistant','content'=>string], …] from the browser.
 * @return array{ok:bool,reply:string,links:array,tools:array,error?:string}
 */
function ai_chat(array $model, array $history): array
{
    $p = q_one('SELECT * FROM ai_providers WHERE id = ?', [$model['provider_id']]);
    $external = (bool) $model['is_external'];
    $msgs = [['role' => 'system', 'content' => ai_system_prompt($external)]];
    foreach (array_slice($history, -16) as $m) {
        if (in_array($m['role'] ?? '', ['user', 'assistant'], true) && is_string($m['content'] ?? null) && trim($m['content']) !== '') {
            $msgs[] = ['role' => $m['role'], 'content' => mb_substr($m['content'], 0, 6000)];
        }
    }
    $useTools = (bool) $model['supports_tools'];
    $links = [];
    $toolsUsed = [];
    for ($round = 0; $round < 6; $round++) {
        $body = ['model' => $model['model_id'], 'messages' => $msgs, 'temperature' => 0.3, 'max_tokens' => 1500];
        if ($useTools) {
            $body['tools'] = ai_tool_defs();
            $body['tool_choice'] = 'auto';
        }
        [$code, $json, $err] = ai_http($p, 'POST', '/chat/completions', $body);
        if ($err !== '' && $useTools && $round === 0 && in_array($code, [400, 404, 422, 500], true) && preg_match('/tool|function/i', $err)) {
            // this model cannot call tools: remember that and answer as plain chat
            q('UPDATE ai_models SET supports_tools = 0 WHERE id = ?', [$model['id']]);
            $useTools = false;
            $round--;
            continue;
        }
        if ($err !== '') {
            return ['ok' => false, 'reply' => '', 'links' => $links, 'tools' => $toolsUsed, 'error' => $err];
        }
        $msg = $json['choices'][0]['message'] ?? null;
        if (!is_array($msg)) {
            return ['ok' => false, 'reply' => '', 'links' => $links, 'tools' => $toolsUsed, 'error' => 'คำตอบจากโมเดลไม่อยู่ในรูปแบบที่รู้จัก'];
        }
        $calls = $msg['tool_calls'] ?? [];
        if (!$calls) {
            $text = is_string($msg['content'] ?? null) ? $msg['content'] : '';
            $text = trim(preg_replace('#<think>.*?</think>#s', '', $text));
            return ['ok' => true, 'reply' => $text !== '' ? $text : '(โมเดลไม่ได้ตอบข้อความ)', 'links' => $links, 'tools' => $toolsUsed];
        }
        $msgs[] = ['role' => 'assistant', 'content' => $msg['content'] ?? null, 'tool_calls' => $calls];
        foreach ($calls as $c) {
            $name = (string) ($c['function']['name'] ?? '');
            $args = json_decode((string) ($c['function']['arguments'] ?? '{}'), true);
            try {
                $result = ai_run_tool($name, is_array($args) ? $args : [], $external, $links);
            } catch (Throwable $e) {
                error_log('[rvc.track ai] tool ' . $name . ': ' . $e->getMessage());
                $result = ['error' => 'เครื่องมือทำงานผิดพลาด'];
            }
            $toolsUsed[] = $name;
            $msgs[] = ['role' => 'tool', 'tool_call_id' => (string) ($c['id'] ?? $name), 'name' => $name,
                'content' => mb_substr(json_encode($result, JSON_UNESCAPED_UNICODE), 0, 24000)];
        }
    }
    return ['ok' => false, 'reply' => '', 'links' => $links, 'tools' => $toolsUsed, 'error' => 'ใช้เครื่องมือหลายรอบเกินไป ลองถามให้แคบลง'];
}

/** Floating button + chat panel, added to every signed-in page. */
function ai_widget_html(): string
{
    if (!ai_user_allowed()) {
        return '';
    }
    $models = ai_available_models();
    if (!$models) {
        return '';
    }
    $default = (int) setting('ai_default_model', '0');
    $opts = '';
    foreach ($models as $m) {
        $opts .= '<option value="' . (int) $m['id'] . '" data-ext="' . (int) $m['is_external'] . '"' . ((int) $m['id'] === $default ? ' selected' : '') . '>'
            . h($m['provider'] . ' · ' . ($m['label'] ?: $m['model_id'])) . '</option>';
    }
    $one = count($models) === 1;
    return '<div class="ai" id="ai" data-endpoint="' . h(url('ai_chat')) . '" data-uid="' . user_id() . '">'
        . '<button class="ai-fab" type="button" data-ai-toggle aria-label="ผู้ช่วย AI" title="ผู้ช่วย AI">' . ai_spark_svg() . '</button>'
        . '<section class="ai-panel" hidden role="dialog" aria-label="ผู้ช่วย AI">'
        . '<header class="ai-head"><span class="ai-badge">' . ai_spark_svg(18) . '</span><div><b>ผู้ช่วย AI</b><small>ทำได้ตามสิทธิ์ของคุณ · บันทึกได้แค่ร่าง</small></div>'
        . '<button type="button" class="ai-x" data-ai-clear title="เริ่มบทสนทนาใหม่">↺</button><button type="button" class="ai-x" data-ai-toggle title="ปิด">✕</button></header>'
        . '<div class="ai-model' . ($one ? ' ai-model-one' : '') . '"><label>ใช้ <select data-ai-model>' . $opts . '</select></label></div>'
        . '<div class="ai-log" data-ai-log aria-live="polite"><div class="ai-msg ai-bot"><p>สวัสดีครับ ถามเรื่องงานที่ต้องกรอก ความคืบหน้าคำขอ หรือตัวชี้วัดได้เลย ให้ช่วยกรอกร่างคำตอบจากที่คุณเล่าก็ได้ (กดไมค์เพื่อพูดแทนพิมพ์)</p>'
        . '<div class="ai-chips"><button type="button" data-ai-ask="งานที่ฉันต้องกรอกมีอะไรบ้าง">งานที่ต้องกรอก</button>'
        . (can_view_all() ? '<button type="button" data-ai-ask="คำขอข้อมูลที่เปิดอยู่ คืบหน้าเท่าไร">ความคืบหน้าคำขอ</button>' : '')
        . '<button type="button" data-ai-ask="ช่วยอธิบายวิธีใช้ระบบนี้สั้น ๆ">วิธีใช้ระบบ</button></div></div></div>'
        . '<p class="ai-ext" data-ai-ext hidden>ข้อความจะถูกส่งไปยังผู้ให้บริการภายนอก — อย่าพิมพ์ข้อมูลส่วนบุคคลของนักเรียน</p>'
        . '<form class="ai-form" data-ai-form><button type="button" class="ai-mic" data-ai-mic title="พูดแทนพิมพ์" hidden>'
        . '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><rect x="9" y="3" width="6" height="11" rx="3"/><path d="M5 11a7 7 0 0 0 14 0M12 18v3"/></svg></button>'
        . '<textarea rows="1" data-ai-input placeholder="พิมพ์หรือกดไมค์เพื่อพูด…" maxlength="4000"></textarea>'
        . '<button type="submit" class="ai-send" title="ส่ง"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 12l16-8-6 16-2-7z"/></svg></button></form>'
        . '</section></div>';
}

function ai_spark_svg(int $size = 26): string
{
    return '<svg viewBox="0 0 24 24" width="' . $size . '" height="' . $size . '" fill="currentColor" aria-hidden="true"><path d="M12 2l1.9 5.6L19.5 9.5l-5.6 1.9L12 17l-1.9-5.6L4.5 9.5l5.6-1.9z"/><path d="M19 14l.9 2.6 2.6.9-2.6.9L19 21l-.9-2.6-2.6-.9 2.6-.9z" opacity=".75"/></svg>';
}
