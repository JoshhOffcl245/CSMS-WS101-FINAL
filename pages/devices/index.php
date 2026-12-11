<?php
require_once __DIR__ . '/../../includes/auth.php';
require_login();

$filters = clean_input($_GET, ['q', 'type']);
$devices = [];

try {
    $where = [];
    $params = [];
    if ($filters['q'] !== '') {
        $where[] = '(d.device_code LIKE ? OR d.brand LIKE ? OR d.model LIKE ? OR d.serial_number LIKE ? OR c.full_name LIKE ? OR d.id = ?)';
        array_push($params, ...array_fill(0, 5, '%' . $filters['q'] . '%'));
        $params[] = code_to_id($filters['q'], 'D-');
    }
    if (in_array($filters['type'], DEVICE_TYPES, true)) {
        $where[] = 'd.device_type = ?';
        $params[] = $filters['type'];
    }

    $sql = 'SELECT d.*, c.customer_code, c.full_name AS customer_name, COUNT(t.id) AS ticket_count
            FROM devices d
            INNER JOIN customers c ON c.id = d.customer_id
            LEFT JOIN tickets t ON t.device_id = d.id AND t.archived_at IS NULL'
        . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
        . ' GROUP BY d.id ORDER BY d.created_at DESC, d.id DESC';

    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $devices = $stmt->fetchAll();
} catch (PDOException $e) {
    log_error('Loading devices failed', $e);
    $loadError = 'Devices could not be loaded right now.';
}

$hasFilters = implode('', $filters) !== '';
$pageTitle = 'Devices';
$activeNav = 'devices';
require __DIR__ . '/../../includes/header.php';
?>
<div class="page-head">
    <div>
        <h1>Devices</h1>
        <p class="muted">Every unit registered to a customer.</p>
    </div>
    <div class="actions"><a class="btn btn-primary" href="form.php"><?= icon('plus') ?>New device</a></div>
</div>

<form class="toolbar card" method="get">
    <label class="sr-only" for="device-q">Search devices</label>
    <input id="device-q" type="search" name="q" value="<?= e($filters['q']) ?>" placeholder="Search code, brand, model, serial, owner">
    <select name="type" aria-label="Filter by device type">
        <option value="">All types</option>
        <?php foreach (DEVICE_TYPES as $type): ?>
            <option value="<?= e($type) ?>" <?= $filters['type'] === $type ? 'selected' : '' ?>><?= e($type) ?></option>
        <?php endforeach; ?>
    </select>
    <button class="btn" type="submit">Apply</button>
    <?php if ($hasFilters): ?><a class="btn btn-ghost" href="index.php"><?= icon('x') ?>Clear</a><?php endif; ?>
</form>

<?php if (!empty($loadError)): ?>
    <div class="alert alert-error"><?= e($loadError) ?></div>
<?php elseif (!$devices): ?>
    <div class="card"><?= $hasFilters
        ? empty_state('search', 'No devices match your filters', 'Try another brand, model or serial number.', '<a class="btn btn-sm" href="index.php">Clear filters</a>')
        : empty_state('laptop', 'No devices yet', 'Register a customer\'s device to start a repair ticket.', '<a class="btn btn-primary btn-sm" href="form.php">' . icon('plus') . 'New device</a>') ?></div>
<?php else: ?>
    <p class="result-count"><?= count($devices) ?> device<?= count($devices) === 1 ? '' : 's' ?></p>
    <div class="table-wrap card">
        <table data-table>
            <thead><tr><th>Code</th><th>Device</th><th>Type</th><th>Serial no.</th><th>Owner</th><th class="num">Tickets</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($devices as $d): ?>
                <tr>
                    <td data-sort="<?= (int) $d['id'] ?>"><span class="code-tag"><?= e($d['device_code']) ?></span></td>
                    <td><strong><?= e($d['brand'] . ' ' . $d['model']) ?></strong></td>
                    <td><span class="device-type"><?= e($d['device_type']) ?></span></td>
                    <td class="mono"><?= $d['serial_number'] ? e($d['serial_number']) : '<span class="muted">—</span>' ?></td>
                    <td><a href="<?= e(url('pages/customers/view.php?id=' . $d['customer_id'])) ?>"><?= e($d['customer_code'] . ' · ' . $d['customer_name']) ?></a></td>
                    <td class="num"><?= (int) $d['ticket_count'] ?></td>
                    <td class="row-actions">
                        <a class="btn btn-sm btn-ghost" href="<?= e(url('pages/tickets/form.php?device_id=' . $d['id'])) ?>"><?= icon('plus') ?>Ticket</a>
                        <?= edit_link('form.php?id=' . (int) $d['id'], 'Edit device') ?>
                        <?php if (is_admin()): ?>
                            <?= delete_button('delete.php', (int) $d['id'], 'Delete device ' . $d['brand'] . ' ' . $d['model'] . '?') ?>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
