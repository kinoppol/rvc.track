<?php
declare(strict_types=1);

/** Minimal line icons (24px grid, 1.6 stroke) — drawn for this app, no icon font. */
function icon(string $name, int $size = 18): string
{
    $paths = [
        'home' => '<path d="M4 11l8-6 8 6v8a1 1 0 0 1-1 1h-4v-6H9v6H5a1 1 0 0 1-1-1z"/>',
        'inbox' => '<path d="M4 13l2.5-7h11L20 13v6H4z"/><path d="M4 13h4.5l1 2h5l1-2H20"/>',
        'stack' => '<path d="M12 4l8 4-8 4-8-4z"/><path d="M4 12l8 4 8-4"/><path d="M4 16l8 4 8-4"/>',
        'archive' => '<rect x="4" y="5" width="16" height="4"/><path d="M5 9v10h14V9M10 13h4"/>',
        'users' => '<circle cx="9" cy="9" r="3.2"/><path d="M3.5 19c.6-3 2.8-4.6 5.5-4.6s4.9 1.6 5.5 4.6"/><path d="M15.5 6.2a3 3 0 0 1 0 5.6M17 14.6c1.8.5 3 1.9 3.5 4.4"/>',
        'building' => '<path d="M5 20V5l7-2v17M12 9l7 2v9M3 20h18M8 8h1M8 11h1M8 14h1M15 13h1M15 16h1"/>',
        'gear' => '<circle cx="12" cy="12" r="3"/><path d="M12 3v2.5M12 18.5V21M3 12h2.5M18.5 12H21M5.6 5.6l1.8 1.8M16.6 16.6l1.8 1.8M5.6 18.4l1.8-1.8M16.6 7.4l1.8-1.8"/>',
        'db' => '<ellipse cx="12" cy="6" rx="7" ry="2.5"/><path d="M5 6v12c0 1.4 3.1 2.5 7 2.5s7-1.1 7-2.5V6M5 12c0 1.4 3.1 2.5 7 2.5s7-1.1 7-2.5"/>',
        'log' => '<path d="M6 4h9l3 3v13H6z"/><path d="M9 10h6M9 13h6M9 16h4"/>',
        'logout' => '<path d="M14 5H5v14h9M10 12h10M17 9l3 3-3 3"/>',
        'key' => '<circle cx="8" cy="14" r="4"/><path d="M11 11l8-8M16 6l2 2M14 8l2 2"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'copy' => '<rect x="8" y="8" width="11" height="12" rx="1"/><path d="M5 16V4h11"/>',
        'check' => '<path d="M5 12.5l4.5 4.5L19 7.5"/>',
        'clip' => '<path d="M15.5 7.5l-6.8 6.8a2 2 0 0 0 2.8 2.8l7-7a4 4 0 0 0-5.6-5.6l-7 7a6 6 0 0 0 8.5 8.5l5.5-5.5"/>',
        'send' => '<path d="M4 12l16-8-6 16-2.5-6.5z"/><path d="M11.5 13.5L20 4"/>',
        'eye' => '<path d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12z"/><circle cx="12" cy="12" r="2.8"/>',
        'pen' => '<path d="M4 20l1-4.5L15.5 5a2.1 2.1 0 0 1 3 3L8 18.5z"/><path d="M13.5 7l3 3"/>',
        'trash' => '<path d="M5 7h14M10 7V4h4v3M7 7l1 13h8l1-13"/>',
        'download' => '<path d="M12 4v11M7 10.5l5 5 5-5M5 20h14"/>',
        'print' => '<path d="M7 9V4h10v5M7 17H4v-7h16v7h-3"/><rect x="7" y="14" width="10" height="6"/>',
        'sigma' => '<path d="M17 5H7l6 7-6 7h10"/>',
        'search' => '<circle cx="11" cy="11" r="6"/><path d="M20 20l-4.5-4.5"/>',
        'back' => '<path d="M10 6l-6 6 6 6M4 12h16"/>',
        'clock' => '<circle cx="12" cy="12" r="8"/><path d="M12 7.5V12l3 2"/>',
        'alert' => '<path d="M12 4l9 16H3z"/><path d="M12 10v4M12 17v.5"/>',
        'chat' => '<path d="M4 5h16v11H9l-5 4z"/>',
        'shield' => '<path d="M12 3l7 3v6c0 4.2-3 7.6-7 9-4-1.4-7-4.8-7-9V6z"/><path d="M8.8 12.2l2.2 2.2 4.2-4.4"/>',
        'chart' => '<path d="M4 20V4M4 20h16"/><path d="M8 16v-4M12 16V8M16 16v-6"/>',
        'people' => '<circle cx="8" cy="8" r="2.6"/><circle cx="16" cy="8" r="2.6"/><path d="M3.5 18c.4-2.8 2.2-4.3 4.5-4.3s4.1 1.5 4.5 4.3M11.5 18c.4-2.8 2.2-4.3 4.5-4.3s4.1 1.5 4.5 4.3"/>',
        // indicator stat icons
        'st-folder' => '<path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><path d="M3 10h18"/>',
        'st-inbox-check' => '<path d="M3 13l2.5-7h13l2.5 7v5a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><path d="M3 13h5l1 2h6l1-2h5M9.5 9.5l2 2 3.5-3.5"/>',
        'st-clock-alert' => '<circle cx="11" cy="12" r="8"/><path d="M11 8v4l2.5 2M20 4v4M20 11v.5"/>',
        'st-send-check' => '<path d="M21 3L10 14M21 3l-6.5 18-4-7.5L3 9.5z"/>',
        'st-shield-alert' => '<path d="M12 3l8 3v6c0 4.5-3.4 8.2-8 9-4.6-.8-8-4.5-8-9V6z"/><path d="M12 8v5M12 16v.5"/>',
        'st-list-check' => '<path d="M10 6h11M10 12h11M10 18h11"/><path d="M3 6l1.5 1.5L7 5M3 12l1.5 1.5L7 11M3 18l1.5 1.5L7 17"/>',
        'st-trend-up' => '<path d="M3 17l6-6 4 4 8-8"/><path d="M15 7h6v6"/>',
        'st-check-circle' => '<circle cx="12" cy="12" r="9"/><path d="M8 12.5l2.7 2.7L16.5 9.5"/>',
        'st-paperclip' => '<path d="M20 11.5l-7.8 7.8a5 5 0 0 1-7.1-7.1l8.5-8.5a3.3 3.3 0 0 1 4.7 4.7l-8.5 8.5a1.7 1.7 0 0 1-2.4-2.4l7.8-7.8"/>',
        'st-plug' => '<path d="M9 3v5M15 3v5M6 8h12v3a6 6 0 0 1-12 0z"/><path d="M12 17v4"/>',
        'st-user-x' => '<circle cx="10" cy="8" r="3.5"/><path d="M3.5 20a6.5 6.5 0 0 1 13 0M17 9l4 4M21 9l-4 4"/>',
        'st-user-key' => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 10.5-5.1"/><circle cx="17.5" cy="15.5" r="2.5"/><path d="M19.3 17.3L22 20M20.5 18.5l-1 1"/>',
        'st-db-check' => '<ellipse cx="11" cy="5.5" rx="7" ry="2.5"/><path d="M4 5.5v12c0 1.4 3.1 2.5 7 2.5M18 5.5v6M4 11.5c0 1.4 3.1 2.5 7 2.5"/><path d="M14.5 18l2 2 4-4"/>',
        'st-hourglass' => '<path d="M6 3h12M6 21h12M7 3c0 5 5 5 5 9s-5 4-5 9M17 3c0 5-5 5-5 9s5 4 5 9"/>',
        'st-layers' => '<path d="M12 3l9 5-9 5-9-5z"/><path d="M3 13l9 5 9-5"/>',
        'st-server' => '<rect x="3.5" y="4" width="17" height="7" rx="2"/><rect x="3.5" y="13" width="17" height="7" rx="2"/><path d="M7 7.5h.01M7 16.5h.01M11 7.5h6M11 16.5h6"/>',
        'st-commit' => '<circle cx="12" cy="12" r="3.5"/><path d="M3 12h5.5M15.5 12H21"/>',
        'st-branch' => '<circle cx="6" cy="5" r="2"/><circle cx="6" cy="19" r="2"/><circle cx="18" cy="7" r="2"/><path d="M6 7v10M18 9c0 5-6 4-11.5 8.5"/>',
        'st-file-edit' => '<path d="M14 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h5M14 3l5 5h-5zM19 8v3"/><path d="M14.5 21v-2.2l5-5 2.2 2.2-5 5z"/>',
        'st-tag' => '<path d="M3 12V4h8l10 10-8 8z"/><circle cx="7.5" cy="8.5" r="1.5"/>',
        'st-power' => '<path d="M12 3v8"/><path d="M6.3 6.3a8 8 0 1 0 11.4 0"/>',
        'st-cpu' => '<rect x="6" y="6" width="12" height="12" rx="2"/><rect x="9.5" y="9.5" width="5" height="5"/><path d="M9 3v3M15 3v3M9 18v3M15 18v3M3 9h3M3 15h3M18 9h3M18 15h3"/>',
        'st-chat' => '<path d="M4 5h16v11H9l-5 4z"/><path d="M8 9.5h8M8 12.5h5"/>',
        'st-group' => '<circle cx="9" cy="8" r="3"/><path d="M3.5 19a5.5 5.5 0 0 1 11 0"/><circle cx="17" cy="9" r="2.3"/><path d="M15.5 14.2A4.5 4.5 0 0 1 21 18.5"/>',
        'st-backpack' => '<path d="M6 9a6 6 0 0 1 12 0v10a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2z"/><path d="M9 5V4a3 3 0 0 1 6 0v1M9 13h6v4H9z"/>',
        'st-book' => '<path d="M4 5.5A2.5 2.5 0 0 1 6.5 3H20v15H6.5A2.5 2.5 0 0 0 4 20.5z"/><path d="M4 20.5A2.5 2.5 0 0 1 6.5 18H20v3H6.5M9 7h7M9 10.5h5"/>',
        'st-calendar' => '<rect x="3.5" y="5" width="17" height="15" rx="2"/><path d="M3.5 10h17M8 3v4M16 3v4M8 14h3"/>',
        'st-user-plus' => '<circle cx="10" cy="8" r="3.5"/><path d="M3.5 20a6.5 6.5 0 0 1 13 0M19 8v6M16 11h6"/>',
        'st-user-minus' => '<circle cx="10" cy="8" r="3.5"/><path d="M3.5 20a6.5 6.5 0 0 1 13 0M16 11h6"/>',
        'st-briefcase' => '<rect x="3" y="7" width="18" height="13" rx="2"/><path d="M9 7V5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v2M3 12.5h18M11 12.5v2h2v-2"/>',
        'st-link' => '<path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1"/><path d="M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1"/>',
        'st-gift' => '<rect x="3.5" y="8" width="17" height="4" rx="1"/><path d="M5 12v8h14v-8M12 8v12M12 8S10.5 3.5 8 4.5 9 8 12 8zM12 8s1.5-4.5 4-3.5S15 8 12 8z"/>',
        'st-cap' => '<path d="M2 9l10-5 10 5-10 5z"/><path d="M6 11v5c0 1.5 2.7 3 6 3s6-1.5 6-3v-5M22 9v6"/>',
        'st-target' => '<circle cx="12" cy="12" r="8.5"/><circle cx="12" cy="12" r="5"/><circle cx="12" cy="12" r="1.5"/>',
        'st-undo' => '<path d="M9 14L4 9l5-5"/><path d="M4 9h10.5a5.5 5.5 0 0 1 0 11H11"/>',
        'st-access' => '<circle cx="12" cy="4.5" r="1.8"/><path d="M12 7.5v6h5l2 5M12 10h5"/><path d="M9.3 11.2a5 5 0 1 0 6.4 6.6"/>',
        'st-trend-down' => '<path d="M3 6l6.5 6.5 4-4L21 16"/><path d="M21 10.5V16h-5.5"/>',
        'st-badge' => '<circle cx="12" cy="9" r="5.5"/><path d="M9 13.8L7.5 21l4.5-2.5 4.5 2.5-1.5-7.2"/><path d="M10 9l1.5 1.5L14.5 7.5"/>',
        'st-rocket' => '<path d="M5 15c-1.5 1.5-2 5-2 5s3.5-.5 5-2"/><path d="M9 15l-3-3c1-4 4.5-8.5 14-9-.5 9.5-5 13-9 14z"/><circle cx="14.5" cy="9.5" r="1.6"/>',
        'repeat' => '<path d="M4 9a7 7 0 0 1 12-3l2 2M20 15a7 7 0 0 1-12 3l-2-2"/><path d="M18 4v4h-4M6 20v-4h4"/>',
    ];
    $p = $paths[$name] ?? '';
    return '<svg class="ic" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $p . '</svg>';
}

function layout_start(string $title, string $active = '', array $opts = []): void
{
    $u = current_user();
    $pendingCount = 0;
    if ($u) {
        try {
            $pendingCount = (int) q_val("SELECT COUNT(*) FROM assignments a JOIN requests r ON r.id = a.request_id
                WHERE a.user_id = ? AND r.status = 'open' AND a.status IN ('pending','draft','returned')", [$u['id']]);
        } catch (Throwable $e) {
        }
    }
    $nav = [];
    if ($u) {
        foreach (nav_groups() as $g) {
            if ($g['sep'] ?? false) {
                $nav[] = ['-', '', $g['label'], null, []];
                continue;
            }
            $tabs = array_values(array_filter($g['tabs'], static fn ($t) => $t[3]));
            if (!$tabs) {
                continue;
            }
            $nav[] = [$tabs[0][0], $g['icon'], $g['label'], $g['badge'] ?? null, array_column($tabs, 0)];
        }
        // drop separators with nothing under them
        $nav = array_values(array_filter($nav, static fn ($n, $i) => $n[0] !== '-' || (isset($nav[$i + 1]) && $nav[$i + 1][0] !== '-'), ARRAY_FILTER_USE_BOTH));
        $badges = ['tasks' => $pendingCount ?: null];
        foreach ($nav as &$n) {
            $n[3] = $badges[$n[0]] ?? null;
        }
        unset($n);
    }
    $bodyClass = $opts['body_class'] ?? '';
    ?><!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="<?= h(csrf_token()) ?>">
<title><?= h($title) ?> · <?= h(app_name()) ?></title>
<link rel="stylesheet" href="<?= asset('css/fonts.css') ?>">
<link rel="stylesheet" href="<?= asset('css/app.css') ?>">
<script>try { if (localStorage.getItem('railMini') === '1') document.documentElement.classList.add('rail-mini'); } catch (e) {}</script>
<link rel="icon" href="data:image/svg+xml,<?= rawurlencode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 32 32"><rect width="32" height="32" fill="#1d1b16"/><path d="M8 9h16M8 16h16M8 23h10" stroke="#f4efe3" stroke-width="3"/><rect x="21" y="20" width="5" height="5" fill="#b3321f"/></svg>') ?>">
</head>
<body class="<?= h($bodyClass) ?>">
<?php if ($u): ?>
<div class="shell">
  <aside class="rail" id="rail">
    <a class="brand" href="<?= url('home') ?>">
      <span class="brand-mark" aria-hidden="true"><i></i><i></i><i></i></span>
      <span class="brand-text"><b><?= h(app_name()) ?></b><small><?= h(college_name()) ?></small></span>
    </a>
    <button class="rail-collapse" type="button" data-collapse-rail aria-label="ยุบ/ขยายเมนู" title="ยุบ/ขยายเมนู"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 6l-6 6 6 6"/></svg></button>
    <nav class="rail-nav">
      <?php foreach ($nav as [$r, $ic, $label, $badge, $routes]): ?>
        <?php if ($r === '-'): ?>
          <div class="rail-sep"><?= h($label) ?></div>
        <?php else: ?>
          <a href="<?= url($r) ?>" class="<?= in_array($active, $routes, true) ? 'on' : '' ?>" title="<?= h($label) ?>"><?= icon($ic) ?><span><?= h($label) ?></span><?php if ($badge): ?><em><?= (int) $badge ?></em><?php endif; ?></a>
        <?php endif; ?>
      <?php endforeach; ?>
    </nav>
    <div class="rail-user">
      <span class="avatar"><?= h(initials($u['full_name'])) ?></span>
      <div><b><?= h($u['full_name']) ?></b><small><?= h(role_labels()[$u['role']] ?? $u['role']) ?></small></div>
      <a href="<?= url('profile') ?>" title="ข้อมูลส่วนตัว / รหัสผ่าน"><?= icon('key', 16) ?></a>
      <a href="<?= url('logout') ?>" title="<?= impersonator_id() ? 'ลงชื่อออก — กลับเป็นผู้ดูแลระบบ' : 'ออกจากระบบ' ?>"><?= icon('logout', 16) ?></a>
    </div>
  </aside>
  <button class="rail-toggle" type="button" data-toggle-rail aria-label="เมนู"><span></span><span></span><span></span></button>
  <main class="main">
<?php else: ?>
<main class="main main-bare">
<?php endif; ?>
<?php if ($u && ($imp = impersonator())): ?>
    <div class="imp-bar" role="status"><?= icon('key', 16) ?><span>คุณ (<b><?= h($imp['full_name']) ?></b>) กำลังสวมสิทธิ์เป็น <b><?= h($u['full_name']) ?></b> · <?= h(role_labels()[$u['role']] ?? $u['role']) ?></span><a class="btn btn-sm" href="<?= url('logout') ?>"><?= icon('logout', 16) ?> ลงชื่อออก · กลับเป็นผู้ดูแลระบบ</a></div>
<?php endif; ?>
<?php if ($u) { echo section_tabs((string) ($_GET['r'] ?? 'home')); } ?>
<?php foreach (flashes() as $f): ?>
    <div class="flash flash-<?= h($f['type']) ?>" role="status"><?= h($f['msg']) ?></div>
<?php endforeach;
}

/**
 * Side menu groups. Each group is one menu item; when it holds more than one page the
 * pages appear as tabs at the top of each of them. Tab: [route, label, icon, visible].
 */
function nav_groups(): array
{
    $view = can_view_all();
    $manage = can_manage();
    $admin = has_role('admin');
    return [
        ['icon' => 'home', 'label' => 'ภาพรวม', 'tabs' => [['home', 'ภาพรวม', 'home', true]]],
        ['icon' => 'inbox', 'label' => 'งานของฉัน', 'tabs' => [['tasks', 'งานของฉัน', 'inbox', true]]],
        ['icon' => 'stack', 'label' => 'คำขอข้อมูล', 'tabs' => [
            ['requests', 'คำขอข้อมูล', 'stack', $view],
            ['library', 'คลังข้อมูลที่ส่งแล้ว', 'archive', $view],
        ]],
        ['sep' => true, 'label' => 'ข้อมูลกลาง'],
        ['icon' => 'chart', 'label' => 'ข้อมูลนักเรียน ศธ.02', 'tabs' => [
            ['indicators', 'ตัวชี้วัด', 'chart', $view],
            ['students', 'นำเข้าข้อมูลนักเรียน', 'people', $manage],
        ]],
        ['icon' => 'shield', 'label' => 'ควบคุมภายใน ปค.4/ปค.5', 'tabs' => [['ic', 'ควบคุมภายใน', 'shield', true]]],
        ['sep' => true, 'label' => 'ผู้ดูแลระบบ'],
        ['icon' => 'users', 'label' => 'ผู้ใช้และหน่วยงาน', 'tabs' => [
            ['users', 'ผู้ใช้งาน', 'users', $admin],
            ['departments', 'ฝ่าย / งาน', 'building', $admin],
            ['oa', 'RVC-ONE', 'key', $admin],
        ]],
        ['icon' => 'gear', 'label' => 'ตั้งค่า', 'tabs' => [
            ['settings', 'ตั้งค่าทั่วไป', 'gear', $admin],
            ['ai', 'ผู้ช่วย AI', 'chat', $admin],
        ]],
        ['icon' => 'repeat', 'label' => 'ดูแลระบบ', 'tabs' => [
            ['update', 'อัปเดตระบบ', 'repeat', $admin],
            ['migrations', 'Migrations', 'db', $admin],
            ['audit', 'บันทึกการใช้งาน', 'log', $admin],
        ]],
    ];
}

/** Tabs for the menu group that the current page belongs to (only on the group's own pages). */
function section_tabs(string $route): string
{
    foreach (nav_groups() as $g) {
        $tabs = array_values(array_filter($g['tabs'] ?? [], static fn ($t) => $t[3]));
        if (count($tabs) < 2 || !in_array($route, array_column($tabs, 0), true)) {
            continue;
        }
        $html = '<nav class="tabs section-tabs" aria-label="' . h($g['label']) . '">';
        foreach ($tabs as [$r, $label, $ic]) {
            $html .= '<a href="' . url($r) . '"' . ($r === $route ? ' class="on" aria-current="page"' : '') . '>' . icon($ic, 16) . '<span>' . h($label) . '</span></a>';
        }
        return $html . '</nav>';
    }
    return '';
}

function layout_end(): void
{
    $u = current_user();
    ?>
  </main>
<?php if ($u): ?>
</div>
<?php endif; ?>
<?php if ($u && function_exists('ai_widget_html')) { try { echo ai_widget_html(); } catch (Throwable $e) { } } ?>
<script src="<?= asset('js/app.js') ?>"></script>
</body>
</html>
<?php
}

/** Icon badge for a stat tile (.figure). */
function fig_ic(string $name): string
{
    return '<span class="fig-ic">' . icon($name, 24) . '</span>';
}

/** Page heading block with optional kicker and right-side actions html. */
function page_head(string $title, string $kicker = '', string $actions = '', string $sub = ''): void
{
    echo '<header class="page-head"><div>';
    if ($kicker !== '') {
        echo '<div class="kicker">' . $kicker . '</div>';
    }
    echo '<h1>' . h($title) . '</h1>';
    if ($sub !== '') {
        echo '<p class="sub">' . $sub . '</p>';
    }
    echo '</div>';
    if ($actions !== '') {
        echo '<div class="page-actions">' . $actions . '</div>';
    }
    echo '</header>';
}

/** Segmented progress: one block per assignment, coloured by status. */
function progress_strip(array $statusCounts, int $total): string
{
    if ($total === 0) {
        return '<div class="strip strip-empty"><span>ยังไม่ได้มอบหมายผู้ให้ข้อมูล</span></div>';
    }
    $order = ['accepted', 'submitted', 'returned', 'draft', 'pending'];
    $html = '<div class="strip" role="img" aria-label="ความคืบหน้า">';
    foreach ($order as $st) {
        $n = (int) ($statusCounts[$st] ?? 0);
        if ($n > 0) {
            $html .= '<i class="s-' . $st . '" style="flex:' . $n . '" title="' . h(assignment_status_labels()[$st]) . ' ' . $n . ' คน"></i>';
        }
    }
    return $html . '</div>';
}

function request_tabs(array $req, string $active): void
{
    $tabs = [
        'request' => 'ภาพรวม & ผู้ให้ข้อมูล',
        'builder' => 'แบบฟอร์มรายละเอียด',
        'assign' => 'มอบหมายรายบุคคล',
        'rollup' => 'สรุปตามแบบ สอศ.',
        'sendout' => 'พร้อมส่ง / ประวัติการส่ง',
    ];
    if (!can_manage()) {
        unset($tabs['builder'], $tabs['assign']);
    }
    echo '<nav class="tabs">';
    foreach ($tabs as $r => $label) {
        echo '<a href="' . url($r, ['id' => $req['id']]) . '" class="' . ($active === $r ? 'on' : '') . '">' . h($label) . '</a>';
    }
    echo '</nav>';
}

function request_header(array $req, string $active): void
{
    $kicker = h($req['code']) . ' · ปีงบประมาณ ' . h($req['fiscal_year']) . ($req['round_label'] ? ' · ' . h($req['round_label']) : '');
    $actions = status_chip($req['status'], 'req');
    if (can_manage()) {
        $actions = '<a class="btn btn-sm" href="' . url('respond', ['preview' => $req['id']]) . '" target="_blank" rel="noopener">' . icon('eye', 16) . ' ดูตัวอย่างแบบฟอร์ม</a> ' . $actions;
    }
    page_head($req['title'], $kicker, $actions, $req['ovec_source'] ? 'ต้นเรื่อง: ' . h($req['ovec_source']) . ($req['ovec_ref'] ? ' (' . h($req['ovec_ref']) . ')' : '') : '');
    request_tabs($req, $active);
}

function load_request_or_404(int $id): array
{
    $req = q_one('SELECT * FROM requests WHERE id = ?', [$id]);
    if (!$req) {
        http_response_code(404);
        layout_start('ไม่พบคำขอข้อมูล');
        echo '<div class="empty"><h2>ไม่พบคำขอข้อมูลนี้</h2><p><a href="' . url('requests') . '">กลับไปหน้ารายการ</a></p></div>';
        layout_end();
        exit;
    }
    return $req;
}
