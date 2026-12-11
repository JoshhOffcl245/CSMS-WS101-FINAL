<?php
require_once __DIR__ . '/../includes/auth.php';
require_login();

$user = current_user();
$statusCounts = [];
$stats = ['customers' => 0, 'open' => 0, 'overdue' => 0, 'revenue' => 0];
$recentTickets = [];
$myQueue = [];
$activity = [];
$transactions = [];
$workload = [];
$monthly = month_series(date('Y-m-01', strtotime('first day of -5 month')), date('Y-m-d'));

try {
    $pdo = db();

    $statusCounts = $pdo->query('SELECT status, COUNT(*) FROM tickets WHERE archived_at IS NULL GROUP BY status')->fetchAll(PDO::FETCH_KEY_PAIR);

    $stats['customers'] = (int) $pdo->query('SELECT COUNT(*) FROM customers')->fetchColumn();
    $stats['open'] = (int) $pdo->query("SELECT COUNT(*) FROM tickets WHERE archived_at IS NULL AND status IN ('pending','diagnosing','in_repair')")->fetchColumn();
    $stats['overdue'] = (int) $pdo->query("SELECT COUNT(*) FROM tickets WHERE archived_at IS NULL AND status IN ('pending','diagnosing','in_repair') AND due_date < CURDATE()")->fetchColumn();
    $stats['revenue'] = (float) $pdo->query("SELECT COALESCE(SUM(total_cost), 0) FROM tickets
        WHERE archived_at IS NULL AND status = 'released' AND YEAR(released_at) = YEAR(CURDATE()) AND MONTH(released_at) = MONTH(CURDATE())")->fetchColumn();

    $stmt = $pdo->prepare("SELECT DATE_FORMAT(date_received, '%Y-%m') AS ym, COUNT(*) FROM tickets WHERE archived_at IS NULL AND date_received >= ? GROUP BY ym");
    $stmt->execute([array_key_first($monthly) . '-01']);
    foreach ($stmt->fetchAll(PDO::FETCH_KEY_PAIR) as $ym => $count) {
        if (isset($monthly[$ym])) {
            $monthly[$ym] = (int) $count;
        }
    }

    $recentTickets = $pdo->query(ticket_list_sql() . ' WHERE t.archived_at IS NULL ORDER BY t.created_at DESC, t.id DESC LIMIT 6')->fetchAll();

    $transactions = $pdo->query("SELECT t.id, t.ticket_code, t.total_cost, t.released_at, c.full_name AS customer_name, s.service_name
        FROM tickets t
        INNER JOIN devices d   ON d.id = t.device_id
        INNER JOIN customers c ON c.id = d.customer_id
        INNER JOIN services s  ON s.id = t.service_id
        WHERE t.archived_at IS NULL AND t.status = 'released' AND t.released_at IS NOT NULL
        ORDER BY t.released_at DESC, t.id DESC LIMIT 5")->fetchAll();

    $activity = $pdo->query('SELECT n.note, n.created_at, n.ticket_id, t.ticket_code, u.full_name, u.profile_photo
        FROM ticket_notes n
        INNER JOIN tickets t ON t.id = n.ticket_id AND t.archived_at IS NULL
        LEFT JOIN users u ON u.id = n.user_id
        ORDER BY n.created_at DESC, n.id DESC LIMIT 6')->fetchAll();

    if (is_admin()) {
        $workload = $pdo->query("SELECT u.id, u.full_name, u.profile_photo,
                SUM(t.status IN ('pending','diagnosing','in_repair')) AS open_jobs,
                SUM(t.status = 'ready') AS ready_jobs
            FROM users u LEFT JOIN tickets t ON t.technician_id = u.id AND t.archived_at IS NULL
            WHERE u.role = 'technician' AND u.is_active = 1
            GROUP BY u.id ORDER BY open_jobs DESC, u.full_name")->fetchAll();
    }

    $queueWhere = is_admin() ? 't.technician_id IS NULL' : 't.technician_id = ?';
    $stmt = $pdo->prepare(ticket_list_sql() . " WHERE $queueWhere AND t.archived_at IS NULL AND t.status IN ('pending','diagnosing','in_repair','ready')
        ORDER BY FIELD(t.priority, 'urgent', 'normal', 'low'), t.due_date IS NULL, t.due_date LIMIT 8");
    $stmt->execute(is_admin() ? [] : [$user['id']]);
    $myQueue = $stmt->fetchAll();
} catch (PDOException $e) {
    log_error('Dashboard query failed', $e);
    $loadError = 'Some dashboard data could not be loaded.';
}

$totalTickets = array_sum(array_map('intval', $statusCounts));
$completed = (int) ($statusCounts['released'] ?? 0);
$workloadMax = max(1, ...array_map(fn($w) => (int) $w['open_jobs'], $workload ?: [['open_jobs' => 0]]));
$hour = (int) date('G');
$greeting = $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening');

$pageTitle = 'Dashboard';
$activeNav = 'dashboard';
require __DIR__ . '/../includes/header.php';
?>
<div class="welcome">
    <div>
        <h1><?= $greeting ?>, <?= e(explode(' ', $user['full_name'])[0]) ?></h1>
        <p><?= date('l, F j, Y') ?> · Here's what's happening at the service desk.</p>
    </div>
    <div class="actions">
        <a class="btn" href="customers/form.php"><?= icon('user-plus') ?>New customer</a>
        <a class="btn btn-primary" href="tickets/form.php"><?= icon('plus') ?>New ticket</a>
    </div>
</div>

<?php if (!empty($loadError)): ?>
    <div class="alert alert-error"><?= e($loadError) ?></div>
<?php endif; ?>

<section class="stat-grid" aria-label="Key figures">
    <a class="stat card" href="tickets/index.php">
        <span class="stat-top"><span class="stat-label">Total service requests</span><span class="stat-icon"><?= icon('ticket') ?></span></span>
        <strong class="stat-value"><?= number_format($totalTickets) ?></strong>
        <small>All tickets on record</small>
    </a>
    <a class="stat card<?= $stats['overdue'] > 0 ? ' stat-alert' : '' ?>" href="tickets/index.php">
        <span class="stat-top"><span class="stat-label">Open requests</span><span class="stat-icon tone-warn"><?= icon('clock') ?></span></span>
        <strong class="stat-value"><?= number_format($stats['open']) ?></strong>
        <small class="<?= $stats['overdue'] > 0 ? 'trend-bad' : '' ?>"><?= $stats['overdue'] > 0 ? $stats['overdue'] . ' overdue' : 'None overdue' ?></small>
    </a>
    <a class="stat card" href="tickets/index.php?status=released">
        <span class="stat-top"><span class="stat-label">Completed services</span><span class="stat-icon tone-ok"><?= icon('check-circle') ?></span></span>
        <strong class="stat-value"><?= number_format($completed) ?></strong>
        <small><?= format_money($stats['revenue']) ?> earned this month</small>
    </a>
    <a class="stat card" href="customers/index.php">
        <span class="stat-top"><span class="stat-label">Total customers</span><span class="stat-icon tone-violet"><?= icon('users') ?></span></span>
        <strong class="stat-value"><?= number_format($stats['customers']) ?></strong>
        <small>On record</small>
    </a>
</section>

<div class="grid-3">
    <section class="card span-2">
        <div class="card-head">
            <h2>Service requests overview<span class="sub">Tickets received in the last 6 months</span></h2>
            <a class="card-link" href="tickets/index.php">View tickets <?= icon('arrow-right') ?></a>
        </div>
        <?= bar_chart($monthly, fn($n) => (string) $n) ?>
    </section>

    <section class="card">
        <div class="card-head">
            <h2>By status<span class="sub">Click a status to filter</span></h2>
        </div>
        <ul class="status-list">
            <?php foreach (TICKET_STATUSES as $key => $label): ?>
                <?php $n = (int) ($statusCounts[$key] ?? 0); ?>
                <li>
                    <a class="status-row status-<?= e($key) ?>" href="tickets/index.php?status=<?= e($key) ?>">
                        <span class="status-name"><?= e($label) ?></span>
                        <strong><?= $n ?></strong>
                        <span class="status-meter" aria-hidden="true"><span style="--w: <?= $totalTickets ? round($n / $totalTickets * 100) : 0 ?>%"></span></span>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>
    </section>
</div>

<div class="grid-3">
    <section class="card span-2">
        <div class="card-head">
            <h2><?= is_admin() ? 'Needs a technician' : 'My queue' ?><span class="sub"><?= is_admin() ? 'Open tickets with no one assigned' : 'Open tickets assigned to you, most urgent first' ?></span></h2>
            <a class="card-link" href="tickets/index.php<?= is_admin() ? '' : '?mine=1' ?>"><?= is_admin() ? 'All tickets' : 'View all mine' ?> <?= icon('arrow-right') ?></a>
        </div>
        <?php if (!$myQueue): ?>
            <?= empty_state('check-circle', is_admin() ? 'All caught up' : 'Your queue is clear', is_admin() ? 'Every open ticket has a technician.' : 'No open tickets are assigned to you right now.') ?>
        <?php else: ?>
            <ul class="queue">
                <?php foreach ($myQueue as $ticket): ?>
                    <li>
                        <a href="tickets/view.php?id=<?= (int) $ticket['id'] ?>" class="queue-item">
                            <span class="code-tag"><?= e($ticket['ticket_code']) ?></span>
                            <span class="queue-main">
                                <strong><?= e($ticket['brand'] . ' ' . $ticket['model']) ?></strong>
                                <small class="muted"><?= e($ticket['service_name']) ?> · <?= e($ticket['customer_name']) ?></small>
                            </span>
                            <span class="queue-meta">
                                <?= status_badge($ticket['status']) ?>
                                <?php if (is_overdue($ticket)): ?><span class="overdue">Overdue</span><?php elseif ($ticket['priority'] === 'urgent'): ?><?= priority_badge('urgent') ?><?php endif; ?>
                            </span>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>

    <div class="stack">
    <section class="card">
        <div class="card-head"><h2>Quick actions</h2></div>
        <div class="quick-actions">
            <a class="quick-action" href="tickets/form.php"><?= icon('plus') ?><span>New ticket</span></a>
            <a class="quick-action" href="customers/form.php"><?= icon('user-plus') ?><span>Add customer</span></a>
            <a class="quick-action" href="devices/form.php"><?= icon('laptop') ?><span>Register device</span></a>
            <a class="quick-action" href="tickets/index.php?mine=1"><?= icon('ticket') ?><span>My tickets</span></a>
            <?php if (is_admin()): ?>
                <a class="quick-action" href="users/index.php"><?= icon('user-check') ?><span>Approve users</span></a>
                <a class="quick-action" href="tickets/export.php"><?= icon('download') ?><span>Export CSV</span></a>
            <?php else: ?>
                <a class="quick-action" href="services/index.php"><?= icon('wrench') ?><span>Price list</span></a>
                <a class="quick-action" href="profile.php"><?= icon('user') ?><span>My profile</span></a>
            <?php endif; ?>
        </div>
    </section>

    <?php if (is_admin()): ?>
    <section class="card">
        <div class="card-head">
            <h2>Technician workload<span class="sub">Open jobs per active technician</span></h2>
            <a class="card-link" href="reports.php">Reports <?= icon('arrow-right') ?></a>
        </div>
        <?php if (!$workload): ?>
            <?= empty_state('users', 'No active technicians', 'Approve technician accounts on the Users page.') ?>
        <?php else: ?>
            <ul class="workload">
                <?php foreach ($workload as $w): ?>
                    <li>
                        <?= avatar($w, 'avatar avatar-sm') ?>
                        <div class="workload-main">
                            <span class="workload-top"><strong><?= e($w['full_name']) ?></strong><span><?= (int) $w['open_jobs'] ?> open<?= (int) $w['ready_jobs'] ? ' · ' . (int) $w['ready_jobs'] . ' ready' : '' ?></span></span>
                            <span class="status-meter" aria-hidden="true"><span style="--w: <?= round((int) $w['open_jobs'] / $workloadMax * 100) ?>%"></span></span>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
    <?php endif; ?>
    </div>
</div>

<div class="grid-3">
    <section class="card">
        <div class="card-head">
            <h2>Recent activity<span class="sub">Latest ticket updates</span></h2>
        </div>
        <?php if (!$activity): ?>
            <?= empty_state('pulse', 'No activity yet', 'Status changes and notes will show up here.') ?>
        <?php else: ?>
            <ul class="activity">
                <?php foreach ($activity as $a): ?>
                    <li>
                        <?= avatar(['full_name' => $a['full_name'] ?? 'Deleted user', 'profile_photo' => $a['profile_photo'] ?? null], 'avatar avatar-sm') ?>
                        <div class="activity-body">
                            <p><a href="tickets/view.php?id=<?= (int) $a['ticket_id'] ?>"><?= e($a['ticket_code']) ?></a> · <?= e(mb_strimwidth($a['note'], 0, 110, '…')) ?></p>
                            <small><?= e($a['full_name'] ?? 'Deleted user') ?> · <?= format_date($a['created_at'], 'M j, g:i A') ?></small>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>

    <section class="card">
        <div class="card-head">
            <h2>Recent transactions<span class="sub">Released and paid repairs</span></h2>
            <a class="card-link" href="tickets/index.php?status=released">All <?= icon('arrow-right') ?></a>
        </div>
        <?php if (!$transactions): ?>
            <?= empty_state('cash', 'No transactions yet', 'Released tickets will appear here with their amount.') ?>
        <?php else: ?>
            <ul class="queue">
                <?php foreach ($transactions as $tx): ?>
                    <li>
                        <a href="tickets/view.php?id=<?= (int) $tx['id'] ?>" class="queue-item">
                            <span class="queue-main">
                                <strong><?= e($tx['customer_name']) ?></strong>
                                <small class="muted"><?= e($tx['service_name']) ?> · <?= format_date($tx['released_at'], 'M j') ?></small>
                            </span>
                            <span class="queue-amount"><?= format_money($tx['total_cost']) ?></span>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>

    <section class="card">
        <div class="card-head">
            <h2>Latest tickets<span class="sub">Newest intake first</span></h2>
            <a class="card-link" href="tickets/index.php">All <?= icon('arrow-right') ?></a>
        </div>
        <?php if (!$recentTickets): ?>
            <?= empty_state('inbox', 'No tickets yet', 'Create the first repair ticket to get started.', '<a class="btn btn-primary btn-sm" href="tickets/form.php">' . icon('plus') . 'New ticket</a>') ?>
        <?php else: ?>
            <ul class="queue">
                <?php foreach ($recentTickets as $ticket): ?>
                    <li>
                        <a href="tickets/view.php?id=<?= (int) $ticket['id'] ?>" class="queue-item">
                            <span class="queue-main">
                                <strong><?= e($ticket['customer_name']) ?></strong>
                                <small class="muted"><?= e($ticket['ticket_code'] . ' · ' . $ticket['brand'] . ' ' . $ticket['model']) ?></small>
                            </span>
                            <span class="queue-meta"><?= status_badge($ticket['status']) ?></span>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
