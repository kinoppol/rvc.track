<?php
declare(strict_types=1);

/*
 * Public results: requests a coordinator has chosen to publish show their roll-up totals
 * (สรุปตามแบบ สอศ.) to anyone, without logging in. Only totals are shown — never who gave
 * which number, method notes, or evidence files.
 */

/** True once migration 0024 has run (pages must keep working right after a code update). */
function requests_have_public_column(): bool
{
    static $has = null;
    if ($has === null) {
        try {
            $has = (bool) q_one("SHOW COLUMNS FROM requests LIKE 'is_public'");
        } catch (Throwable $e) {
            $has = false;
        }
    }
    return $has;
}

/** Published requests, newest first. */
function public_requests(): array
{
    if (!requests_have_public_column()) {
        return [];
    }
    return q_all("SELECT r.*,
            (SELECT COUNT(*) FROM assignments a WHERE a.request_id = r.id) AS n_assign,
            (SELECT COUNT(*) FROM assignments a WHERE a.request_id = r.id AND a.status IN ('submitted','accepted')) AS n_done,
            (SELECT COUNT(*) FROM rollup_items i WHERE i.request_id = r.id) AS n_items,
            (SELECT MAX(s.sent_on) FROM rollup_snapshots s WHERE s.request_id = r.id) AS last_sent
        FROM requests r
        WHERE r.is_public = 1 AND r.status <> 'draft'
        ORDER BY COALESCE(r.published_at, r.updated_at) DESC, r.id DESC");
}

function public_request(int $id): ?array
{
    if (!requests_have_public_column() || $id <= 0) {
        return null;
    }
    return q_one("SELECT * FROM requests WHERE id = ? AND is_public = 1 AND status <> 'draft'", [$id]);
}

/** Roll-up totals stripped down to what may be shown publicly. */
function public_rollup(int $requestId): array
{
    $calc = rollup_compute($requestId);
    $out = [];
    foreach ($calc['items'] as $key => $r) {
        $it = $r['item'];
        $out[] = [
            'key' => (string) $key,
            'label' => (string) $it['label'],
            'unit' => (string) ($it['unit'] ?? ''),
            'value' => $r['error'] ? null : $r['value'],
            'text' => $r['error'] ? '—' : rollup_value_text($r['value'], (int) $it['decimals']),
            'estimate' => (bool) $it['is_estimate'],
        ];
    }
    return ['items' => $out, 'counted' => (int) $calc['counted']];
}

function public_status_text(array $req): array
{
    return match ($req['status']) {
        'open' => ['ข้อมูลเบื้องต้น · ยังเปิดรับข้อมูล', 'chip-assign-draft'],
        'closed' => ['ปิดรับข้อมูลแล้ว', 'chip-assign-submitted'],
        'sent' => ['ส่ง สอศ. แล้ว', 'chip-assign-accepted'],
        default => ['', ''],
    };
}
