<?php
require_once __DIR__ . '/../includes/auth.php';
require_admin();

$presets = [
    '30d'  => ['Last 30 days', date('Y-m-d', strtotime('-29 days')), date('Y-m-d')],
    '6m'   => ['Last 6 months', date('Y-m-01', strtotime('first day of -5 month')), date('Y-m-d')],
    'year' => ['This year', date('Y-01-01'), date('Y-m-d')],
];

$range = clean_input($_GET, ['from', 'to', 'preset']);
$preset = isset($presets[$range['preset']]) ? $range['preset'] : '';
$errors = [];

if ($preset !== '') {
    [, $from, $to] = $presets[$preset];
} elseif ($range['from'] !== '' || $range['to'] !== '') {
    $from = $range['from'];
    $to = $range['to'];
    if (!is_valid_date($from)) {
        $errors['from'] = 'Enter a valid start date.';
    }
    if (!is_valid_date($to)) {
        $errors['to'] = 'Enter a valid end date.';
    }
    if (!$errors && $from > $to) {
        $errors['to'] = 'The end date cannot be before the start date.';
    }
    if ($errors) {
        $preset = '6m';
        [, $from, $to] = $presets[$preset];
    }
} else {
    $preset = '6m';
    [, $from, $to] = $presets[$preset];
}

$summary = ['received' => 0, 'released' => 0, 'cancelled' => 0, 'revenue' => 0.0, 'turnaround' => null];
$receivedByMonth = month_series($from, $to);
$revenueByMonth = $receivedByMonth;
$services = $technicians = $deviceTypes = [];

try {
    $pdo = db();
    $window = [$from, $to];
    $toEnd = $to . ' 23:59:59';

    $stmt = $pdo->prepare('SELECT COUNT(*) AS received, SUM(status = \'cancelled\') AS cancelled
        FROM tickets WHERE archived_at IS NULL AND date_received BETWEEN ? AND ?');
    $stmt->execute($window);
    $row = $stmt->fetch();
    $summary['received'] = (int) $row['received'];
    $summary['cancelled'] = (int) $row['cancelled'];

    $stmt = $pdo->prepare("SELECT COUNT(*) AS released, COALESCE(SUM(total_cost), 0) AS revenue,
            AVG(DATEDIFF(released_at, date_received)) AS turnaround
        FROM tickets WHERE archived_at IS NULL AND status = 'released' AND released_at BETWEEN ? AND ?");
    $stmt->execute([$from, $toEnd]);
    $row = $stmt->fetch();
    $summary['released'] = (int) $row['released'];
    $summary['revenue'] = (float) $row['revenue'];
    $summary['turnaround'] = $row['turnaround'] !== null ? (float) $row['turnaround'] : null;

    $stmt = $pdo->prepare("SELECT DATE_FORMAT(date_received, '%Y-%m') AS ym, COUNT(*) FROM tickets
        WHERE archived_at IS NULL AND date_received BETWEEN ? AND ? GROUP BY ym");
    $stmt->execute($window);
    foreach ($stmt->fetchAll(PDO::FETCH_KEY_PAIR) as $ym => $n) {
        if (isset($receivedByMonth[$ym])) {
            $receivedByMonth[$ym] = (int) $n;
        }
    }

    $stmt = $pdo->prepare("SELECT DATE_FORMAT(released_at, '%Y-%m') AS ym, SUM(total_cost) FROM tickets
        WHERE archived_at IS NULL AND status = 'released' AND released_at BETWEEN ? AND ? GROUP BY ym");
    $stmt->execute([$from, $toEnd]);
    foreach ($stmt->fetchAll(PDO::FETCH_KEY_PAIR) as $ym => $sum) {
        if (isset($revenueByMonth[$ym])) {
            $revenueByMonth[$ym] = (float) $sum;
        }
    }

    $stmt = $pdo->prepare("SELECT s.service_name, COUNT(t.id) AS tickets,
            SUM(t.status = 'released') AS completed,
            COALESCE(SUM(CASE WHEN t.status = 'released' THEN t.total_cost END), 0) AS revenue
        FROM tickets t INNER JOIN services s ON s.id = t.service_id
        WHERE t.archived_at IS NULL AND t.date_received BETWEEN ? AND ?
        GROUP BY s.id ORDER BY tickets DESC, revenue DESC");
    $stmt->execute($window);
    $services = $stmt->fetchAll();

    $stmt = $pdo->prepare("SELECT u.full_name, u.profile_photo, u.is_active,
            COUNT(t.id) AS assigned,
            SUM(t.status = 'released') AS completed,
            SUM(t.status IN ('pending','diagnosing','in_repair')) AS open_jobs,
            COALESCE(SUM(CASE WHEN t.status = 'released' THEN t.total_cost END), 0) AS revenue,
            AVG(CASE WHEN t.status = 'released' THEN DATEDIFF(t.released_at, t.date_received) END) AS turnaround
        FROM users u
        LEFT JOIN tickets t ON t.technician_id = u.id AND t.archived_at IS NULL AND t.date_received BETWEEN ? AND ?
        WHERE u.role = 'technician'
        GROUP BY u.id ORDER BY completed DESC, assigned DESC, u.full_name");
    $stmt->execute($window);
    $technicians = $stmt->fetchAll();

    $stmt = $pdo->prepare('SELECT d.device_type, COUNT(*) AS n FROM tickets t
        INNER JOIN devices d ON d.id = t.device_id
        WHERE t.archived_at IS NULL AND t.date_received BETWEEN ? AND ? GROUP BY d.device_type ORDER BY n DESC');
    $stmt->execute($window);
    $deviceTypes = $stmt->fetchAll();
} catch (PDOException $e) {
    log_error('Loading reports failed', $e);
    $loadError = 'The report could not be loaded right now.';
}

$completionRate = $summary['received'] ? round($summary['released'] / $summary['received'] * 100) : 0;
$deviceTotal = array_sum(array_map(fn($d) => (int) $d['n'], $deviceTypes));
$rangeLabel = format_date($from) . ' – ' . format_date($to);

$pageTitle = 'Reports';
$activeNav = 'reports';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head">
    <div>
        <h1>Reports</h1>
        <p class="muted">Shop performance for <strong><?= e($rangeLabel) ?></strong>.</p>
    </div>
    <div class="actions no-print">
        <button type="button" class="btn" data-print><?= icon('printer') ?>Print report</button>
        <a class="btn" href="tickets/export.php"><?= icon('download') ?>Export tickets CSV</a>
    </div>
</div>

<div class="print-only print-head">
    <strong>CSMS · Shop performance report</strong>
    <span><?= e($rangeLabel) ?> · printed <?= date('M j, Y g:i A') ?></span>
</div>

<form class="toolbar card range-bar no-print" method="get">
    <div class="segmented" role="group" aria-label="Quick ranges">
        <?php foreach ($presets as $key => [$label]): ?>
            <a class="segment<?= $preset === $key ? ' active' : '' ?>" href="?preset=<?= e($key) ?>"<?= $preset === $key ? ' aria-current="true"' : '' ?>><?= e($label) ?></a>
        <?php endforeach; ?>
    </div>
    <div class="range-fields">
        <label class="field<?= isset($errors['from']) ? ' is-invalid' : '' ?>"><span>From</span>
            <input type="date" name="from" value="<?= e($from) ?>" max="<?= date('Y-m-d') ?>"<?= field_aria($errors, 'from') ?>>
            <?= field_error($errors, 'from') ?>
        </label>
        <label class="field<?= isset($errors['to']) ? ' is-invalid' : '' ?>"><span>To</span>
            <input type="date" name="to" value="<?= e($to) ?>"<?= field_aria($errors, 'to') ?>>
            <?= field_error($errors, 'to') ?>
        </label>
        <button class="btn" type="submit"><?= icon('calendar') ?>Apply range</button>
    </div>
</form>

<?php if (!empty($loadError)): ?>
    <div class="alert alert-error"><?= e($loadError) ?></div>
<?php endif; ?>

<section class="stat-grid" aria-label="Summary">
    <div class="stat card">
        <span class="stat-top"><span class="stat-label">Tickets received</span><span class="stat-icon"><?= icon('ticket') ?></span></span>
        <strong class="stat-value"><?= number_format($summary['received']) ?></strong>
        <small><?= $summary['cancelled'] ?> cancelled</small>
    </div>
    <div class="stat card">
        <span class="stat-top"><span class="stat-label">Repairs completed</span><span class="stat-icon tone-ok"><?= icon('check-circle') ?></span></span>
        <strong class="stat-value"><?= number_format($summary['released']) ?></strong>
        <small><?= $completionRate ?>% of tickets received</small>
    </div>
    <div class="stat card">
        <span class="stat-top"><span class="stat-label">Revenue</span><span class="stat-icon tone-violet"><?= icon('cash') ?></span></span>
        <strong class="stat-value"><?= format_money($summary['revenue']) ?></strong>
        <small>From released tickets</small>
    </div>
    <div class="stat card">
        <span class="stat-top"><span class="stat-label">Average turnaround</span><span class="stat-icon tone-warn"><?= icon('timer') ?></span></span>
        <strong class="stat-value"><?= $summary['turnaround'] === null ? '—' : number_format($summary['turnaround'], 1) . ' d' ?></strong>
        <small>Received to released</small>
    </div>
</section>

<div class="two-col">
    <section class="card">
        <div class="card-head"><h2>Tickets received<span class="sub">By month received</span></h2></div>
        <?= bar_chart($receivedByMonth, fn($n) => (string) $n) ?>
    </section>
    <section class="card">
        <div class="card-head"><h2>Revenue<span class="sub">By month released</span></h2></div>
        <?= bar_chart($revenueByMonth, fn($n) => compact_money((float) $n), '') ?>
    </section>
</div>

<section class="card report-section">
    <div class="card-head"><h2>Technician performance<span class="sub">Tickets received in this range, by assigned technician</span></h2></div>
    <?php if (!$technicians): ?>
        <?= empty_state('users', 'No technicians yet', 'Technician accounts will appear here once approved.') ?>
    <?php else: ?>
        <div class="table-wrap">
            <table data-table>
                <thead><tr><th>Technician</th><th class="num">Assigned</th><th class="num">Open</th><th class="num">Completed</th><th class="num">Avg. turnaround</th><th class="num">Revenue</th></tr></thead>
                <tbody>
                <?php foreach ($technicians as $t): ?>
                    <tr>
                        <td><span class="user-cell"><?= avatar($t, 'avatar avatar-sm') ?><strong><?= e($t['full_name']) ?></strong><?= $t['is_active'] ? '' : ' <span class="account account-pending">Inactive</span>' ?></span></td>
                        <td class="num"><?= (int) $t['assigned'] ?></td>
                        <td class="num"><?= (int) $t['open_jobs'] ?></td>
                        <td class="num"><?= (int) $t['completed'] ?></td>
                        <td class="num" data-sort="<?= $t['turnaround'] === null ? '' : e($t['turnaround']) ?>"><?= $t['turnaround'] === null ? '—' : number_format((float) $t['turnaround'], 1) . ' days' ?></td>
                        <td class="num" data-sort="<?= e($t['revenue']) ?>"><?= format_money($t['revenue']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<div class="grid-3">
    <section class="card span-2 report-section">
        <div class="card-head"><h2>Services<span class="sub">Most requested repairs in this range</span></h2></div>
        <?php if (!$services): ?>
            <?= empty_state('wrench', 'No tickets in this range', 'Pick a wider date range to see service figures.') ?>
        <?php else: ?>
            <div class="table-wrap">
                <table data-table>
                    <thead><tr><th>Service</th><th class="num">Tickets</th><th class="num">Completed</th><th class="num">Revenue</th></tr></thead>
                    <tbody>
                    <?php foreach ($services as $s): ?>
                        <tr>
                            <td><strong><?= e($s['service_name']) ?></strong></td>
                            <td class="num"><?= (int) $s['tickets'] ?></td>
                            <td class="num"><?= (int) $s['completed'] ?></td>
                            <td class="num" data-sort="<?= e($s['revenue']) ?>"><?= format_money($s['revenue']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <section class="card report-section">
        <div class="card-head"><h2>Device types<span class="sub">Share of tickets received</span></h2></div>
        <?php if (!$deviceTypes): ?>
            <?= empty_state('laptop', 'No devices in this range') ?>
        <?php else: ?>
            <ul class="status-list">
                <?php foreach ($deviceTypes as $d): ?>
                    <?php $pct = $deviceTotal ? round($d['n'] / $deviceTotal * 100) : 0; ?>
                    <li>
                        <div class="status-row status-diagnosing">
                            <span class="status-name"><?= e($d['device_type']) ?></span>
                            <strong><?= (int) $d['n'] ?> <span class="muted small">· <?= $pct ?>%</span></strong>
                            <span class="status-meter" aria-hidden="true"><span style="--w: <?= $pct ?>%"></span></span>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
