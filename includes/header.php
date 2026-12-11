<?php
$user  = current_user();
$flash = get_flash();
$theme = current_theme();
$navBadges = [];

if ($user) {
    try {
        if (is_admin()) {
            $navBadges['users'] = (int) db()->query('SELECT COUNT(*) FROM users WHERE is_active = 0')->fetchColumn();
            $navBadges['tickets'] = (int) db()->query("SELECT COUNT(*) FROM tickets WHERE archived_at IS NULL AND technician_id IS NULL AND status IN ('pending','diagnosing','in_repair')")->fetchColumn();
        } else {
            $stmt = db()->prepare("SELECT COUNT(*) FROM tickets WHERE archived_at IS NULL AND technician_id = ? AND status IN ('pending','diagnosing','in_repair')");
            $stmt->execute([$user['id']]);
            $navBadges['tickets'] = (int) $stmt->fetchColumn();
        }
    } catch (PDOException $e) {
        log_error('Loading navigation counts failed', $e);
    }
}
$badgeHints = is_admin()
    ? ['users' => 'Accounts waiting for approval', 'tickets' => 'Open tickets without a technician']
    : ['tickets' => 'Open tickets assigned to you'];

$navGroups = [
    'Overview' => [
        ['key' => 'dashboard', 'icon' => 'dashboard', 'label' => 'Dashboard',    'path' => 'pages/dashboard.php',       'admin' => false],
        ['key' => 'tickets',   'icon' => 'ticket',    'label' => 'Tickets',      'path' => 'pages/tickets/index.php',   'admin' => false],
    ],
    'Records' => [
        ['key' => 'customers', 'icon' => 'users',     'label' => 'Customers',    'path' => 'pages/customers/index.php', 'admin' => false],
        ['key' => 'devices',   'icon' => 'laptop',    'label' => 'Devices',      'path' => 'pages/devices/index.php',   'admin' => false],
        ['key' => 'services',  'icon' => 'wrench',    'label' => 'Services',     'path' => 'pages/services/index.php',  'admin' => false],
    ],
    'Administration' => [
        ['key' => 'users',     'icon' => 'shield',    'label' => 'Users',        'path' => 'pages/users/index.php',     'admin' => true],
        ['key' => 'reports',   'icon' => 'chart',     'label' => 'Reports',      'path' => 'pages/reports.php',         'admin' => true],
        ['key' => 'activity',  'icon' => 'pulse',     'label' => 'Activity Log', 'path' => 'pages/activity.php',        'admin' => true],
    ],
];
?>
<!doctype html>
<html lang="en" data-theme="<?= $theme ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="<?= $theme ?>">
    <title><?= e($pageTitle ?? 'Welcome') ?> · CSMS</title>
    <link rel="icon" type="image/svg+xml" href="<?= e(url('assets/images/logo.svg')) ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(url('assets/css/style.css')) . '?v=' . filemtime(ROOT_PATH . '/assets/css/style.css') ?>">
</head>
<body class="<?= $user ? 'has-app' : 'has-auth' ?>">
<a class="skip-link" href="#content">Skip to content</a>
<div class="page-progress" aria-hidden="true"></div>
<?php if ($user): ?>
<div class="app-shell">
    <aside class="sidebar" id="sidebar" aria-label="Sidebar">
        <div class="sidebar-head">
            <a class="brand" href="<?= e(url('pages/dashboard.php')) ?>">
                <span class="brand-mark" aria-hidden="true"><?= icon('monitor-cog') ?></span>
                <span class="brand-text"><strong>CSMS</strong><small>Service Desk</small></span>
            </a>
            <button type="button" class="btn-icon sidebar-close" data-sidebar-close aria-label="Close menu"><?= icon('x') ?></button>
        </div>

        <nav class="nav" aria-label="Main">
            <?php foreach ($navGroups as $groupLabel => $items): ?>
                <?php $visible = array_filter($items, fn($item) => !$item['admin'] || is_admin()); ?>
                <?php if (!$visible) continue; ?>
                <div class="nav-group">
                    <p class="nav-label"><?= e($groupLabel) ?></p>
                    <?php foreach ($visible as $item): ?>
                        <?php $isActive = ($activeNav ?? '') === $item['key']; ?>
                        <a class="nav-link<?= $isActive ? ' active' : '' ?>" href="<?= e(url($item['path'])) ?>"<?= $isActive ? ' aria-current="page"' : '' ?>>
                            <?= icon($item['icon']) ?><span><?= e($item['label']) ?></span>
                            <?php if (!empty($navBadges[$item['key']])): ?>
                                <span class="nav-badge<?= $item['key'] === 'users' ? ' is-alert' : '' ?>" title="<?= e($badgeHints[$item['key']] . ': ' . $navBadges[$item['key']]) ?>"><?= $navBadges[$item['key']] ?><span class="sr-only">, <?= e(strtolower($badgeHints[$item['key']])) ?></span></span>
                            <?php endif; ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endforeach; ?>
        </nav>

        <div class="sidebar-foot">
            <a class="user-chip<?= ($activeNav ?? '') === 'profile' ? ' active' : '' ?>" href="<?= e(url('pages/profile.php')) ?>" title="My profile">
                <?= avatar($user) ?>
                <span class="user-meta"><strong><?= e($user['full_name']) ?></strong><small><?= e(ROLES[$user['role']]) ?></small></span>
            </a>
            <a class="btn-icon" href="<?= e(url('pages/logout.php')) ?>" title="Log out" aria-label="Log out"><?= icon('logout') ?></a>
        </div>
    </aside>
    <div class="sidebar-backdrop" data-sidebar-close></div>

    <div class="app-main">
        <header class="topbar">
            <button type="button" class="btn-icon menu-toggle" data-sidebar-toggle aria-controls="sidebar" aria-expanded="false" aria-label="Open menu"><?= icon('menu') ?></button>

            <form class="topbar-search" method="get" action="<?= e(url('pages/tickets/index.php')) ?>" role="search">
                <?= icon('search') ?>
                <label class="sr-only" for="global-search">Search tickets</label>
                <input id="global-search" type="search" name="q" placeholder="Search tickets by code, customer or device" autocomplete="off">
                <kbd aria-hidden="true">/</kbd>
            </form>

            <div class="topbar-tools">
                <a class="btn btn-primary btn-sm topbar-cta" href="<?= e(url('pages/tickets/form.php')) ?>"><?= icon('plus') ?><span>New ticket</span></a>
                <form method="post" action="<?= e(url('pages/theme.php')) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="return" value="<?= e($_SERVER['REQUEST_URI']) ?>">
                    <button type="submit" class="btn-icon" title="<?= $theme === 'dark' ? 'Switch to light mode' : 'Switch to dark mode' ?>" aria-label="<?= $theme === 'dark' ? 'Switch to light mode' : 'Switch to dark mode' ?>">
                        <?= icon($theme === 'dark' ? 'sun' : 'moon') ?>
                    </button>
                </form>
                <details class="menu" data-menu>
                    <summary class="topbar-avatar" aria-label="Account menu"><?= avatar($user, 'avatar avatar-sm') ?><?= icon('chevron-down') ?></summary>
                    <div class="menu-panel">
                        <div class="menu-head">
                            <strong><?= e($user['full_name']) ?></strong>
                            <small>@<?= e($user['username'] ?? '') ?> · <?= e(ROLES[$user['role']]) ?></small>
                        </div>
                        <a class="menu-item" href="<?= e(url('pages/profile.php')) ?>"><?= icon('user') ?>My profile</a>
                        <a class="menu-item" href="<?= e(url('pages/tickets/index.php?mine=1')) ?>"><?= icon('ticket') ?>My tickets</a>
                        <a class="menu-item is-danger" href="<?= e(url('pages/logout.php')) ?>"><?= icon('logout') ?>Log out</a>
                    </div>
                </details>
            </div>
        </header>

        <main class="main" id="content">
<?php else: ?>
<main class="auth-main" id="content">
<?php endif; ?>
