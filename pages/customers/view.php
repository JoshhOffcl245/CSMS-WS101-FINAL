<?php
require_once __DIR__ . '/../../includes/auth.php';
require_login();

$id = get_id();
try {
    $customer = find_record('customers', $id);
} catch (PDOException $e) {
    log_error("Loading customer #$id failed", $e);
    flash('error', 'Could not load the customer right now. Please try again.');
    redirect('pages/customers/index.php');
}
if (!$customer) {
    flash('error', 'Customer not found.');
    redirect('pages/customers/index.php');
}

$devices = $tickets = [];
try {
    $stmt = db()->prepare('SELECT d.*, COUNT(t.id) AS ticket_count
                           FROM devices d LEFT JOIN tickets t ON t.device_id = d.id AND t.archived_at IS NULL
                           WHERE d.customer_id = ? GROUP BY d.id ORDER BY d.created_at DESC');
    $stmt->execute([$id]);
    $devices = $stmt->fetchAll();

    $stmt = db()->prepare(ticket_list_sql() . ' WHERE c.id = ? AND t.archived_at IS NULL' . TICKET_ORDER);
    $stmt->execute([$id]);
    $tickets = $stmt->fetchAll();
} catch (PDOException $e) {
    log_error('Loading customer details failed', $e);
    $loadError = 'Some details could not be loaded.';
}

$totalSpent = 0;
foreach ($tickets as $t) {
    if ($t['status'] === 'released') {
        $totalSpent += (float) $t['total_cost'];
    }
}

$pageTitle = $customer['full_name'];
$activeNav = 'customers';
require __DIR__ . '/../../includes/header.php';
?>
<div class="page-head">
    <div>
        <p class="eyebrow"><a href="index.php">Customers</a> <?= icon('chevron-right') ?> <?= e($customer['customer_code']) ?></p>
        <h1><?= e($customer['full_name']) ?></h1>
        <p class="muted">
            <span class="mono"><?= e($customer['phone']) ?></span>
            <?= $customer['email'] ? ' · ' . e($customer['email']) : '' ?>
            <?= $customer['address'] ? ' · ' . e($customer['address']) : '' ?>
        </p>
    </div>
    <div class="actions">
        <?php if (is_admin()): ?>
            <?= delete_button('delete.php', $id, 'Delete customer ' . $customer['full_name'] . '? This cannot be undone.', false) ?>
        <?php endif; ?>
        <a class="btn" href="form.php?id=<?= $id ?>"><?= icon('pencil') ?>Edit</a>
    </div>
</div>

<?php if (!empty($loadError)): ?><div class="alert alert-error"><?= e($loadError) ?></div><?php endif; ?>

<section class="stat-grid stat-grid-3">
    <div class="stat card"><span class="stat-top"><span class="stat-label">Devices</span><span class="stat-icon"><?= icon('laptop') ?></span></span><strong class="stat-value"><?= count($devices) ?></strong></div>
    <div class="stat card"><span class="stat-top"><span class="stat-label">Tickets</span><span class="stat-icon tone-warn"><?= icon('ticket') ?></span></span><strong class="stat-value"><?= count($tickets) ?></strong></div>
    <div class="stat card"><span class="stat-top"><span class="stat-label">Total paid</span><span class="stat-icon tone-ok"><?= icon('cash') ?></span></span><strong class="stat-value"><?= format_money($totalSpent) ?></strong></div>
</section>

<section class="card">
    <div class="card-head">
        <h2>Devices</h2>
        <a class="btn btn-sm" href="<?= e(url('pages/devices/form.php?customer_id=' . $id)) ?>"><?= icon('plus') ?>Add device</a>
    </div>
    <?php if (!$devices): ?>
        <?= empty_state('laptop', 'No devices yet', 'Register this customer’s laptop, phone or other unit to open a ticket.') ?>
    <?php else: ?>
        <div class="device-grid">
            <?php foreach ($devices as $d): ?>
                <div class="device-card">
                    <span class="device-type"><?= e($d['device_code'] . ' · ' . $d['device_type']) ?></span>
                    <strong><?= e($d['brand'] . ' ' . $d['model']) ?></strong>
                    <small class="mono muted"><?= $d['serial_number'] ? 'S/N ' . e($d['serial_number']) : 'No serial' ?></small>
                    <small class="muted"><?= (int) $d['ticket_count'] ?> ticket(s)</small>
                    <a class="btn btn-sm" href="<?= e(url('pages/tickets/form.php?device_id=' . $d['id'])) ?>"><?= icon('plus') ?>New ticket</a>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<section class="card">
    <div class="card-head"><h2>Service history<span class="sub">All repairs for this customer</span></h2></div>
    <?php if (!$tickets): ?>
        <?= empty_state('clock', 'No repairs yet', 'Tickets for this customer’s devices will be listed here.') ?>
    <?php else: ?>
        <div class="table-wrap">
            <table data-table>
                <thead><tr><th>Ticket</th><th>Device</th><th>Service</th><th>Status</th><th>Received</th><th class="num">Cost</th></tr></thead>
                <tbody>
                <?php foreach ($tickets as $t): ?>
                    <tr>
                        <td><a class="code-tag" href="<?= e(url('pages/tickets/view.php?id=' . $t['id'])) ?>"><?= e($t['ticket_code']) ?></a></td>
                        <td><?= e($t['brand'] . ' ' . $t['model']) ?></td>
                        <td><?= e($t['service_name']) ?></td>
                        <td><?= status_badge($t['status']) ?></td>
                        <td data-sort="<?= e($t['date_received']) ?>"><?= format_date($t['date_received']) ?></td>
                        <td class="num" data-sort="<?= e($t['total_cost']) ?>"><?= format_money($t['total_cost']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
