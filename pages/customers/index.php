<?php
require_once __DIR__ . '/../../includes/auth.php';
require_login();

$q = trim((string) ($_GET['q'] ?? ''));
$customers = [];

try {
    $sql = 'SELECT c.id, c.customer_code, c.full_name, c.phone, c.email, c.address,
                   COUNT(DISTINCT d.id) AS device_count, COUNT(t.id) AS ticket_count, MAX(t.date_received) AS last_visit
            FROM customers c
            LEFT JOIN devices d ON d.customer_id = c.id
            LEFT JOIN tickets t ON t.device_id = d.id AND t.archived_at IS NULL';
    $params = [];
    if ($q !== '') {
        $sql .= ' WHERE c.customer_code LIKE ? OR c.full_name LIKE ? OR c.phone LIKE ? OR c.email LIKE ? OR c.id = ?';
        $params = [...array_fill(0, 4, "%$q%"), code_to_id($q, 'C-')];
    }
    $sql .= ' GROUP BY c.id ORDER BY c.full_name';

    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $customers = $stmt->fetchAll();
} catch (PDOException $e) {
    log_error('Loading customers failed', $e);
    $loadError = 'Customers could not be loaded right now.';
}

$pageTitle = 'Customers';
$activeNav = 'customers';
require __DIR__ . '/../../includes/header.php';
?>
<div class="page-head">
    <div>
        <h1>Customers</h1>
        <p class="muted">People who bring devices in for repair.</p>
    </div>
    <div class="actions"><a class="btn btn-primary" href="form.php"><?= icon('user-plus') ?>New customer</a></div>
</div>

<form class="toolbar card" method="get">
    <label class="sr-only" for="customer-q">Search customers</label>
    <input id="customer-q" type="search" name="q" value="<?= e($q) ?>" placeholder="Search code, name, phone or email">
    <button class="btn" type="submit">Search</button>
    <?php if ($q !== ''): ?><a class="btn btn-ghost" href="index.php"><?= icon('x') ?>Clear</a><?php endif; ?>
</form>

<?php if (!empty($loadError)): ?>
    <div class="alert alert-error"><?= e($loadError) ?></div>
<?php elseif (!$customers): ?>
    <div class="card"><?= $q !== ''
        ? empty_state('search', 'No customers match "' . $q . '"', 'Check the spelling or search by phone number instead.', '<a class="btn btn-sm" href="index.php">Clear search</a>')
        : empty_state('users', 'No customers yet', 'Add a customer before registering their device.', '<a class="btn btn-primary btn-sm" href="form.php">' . icon('user-plus') . 'New customer</a>') ?></div>
<?php else: ?>
    <p class="result-count"><?= count($customers) ?> customer<?= count($customers) === 1 ? '' : 's' ?></p>
    <div class="table-wrap card">
        <table data-table>
            <thead><tr><th>Code</th><th>Name</th><th>Phone</th><th>Email</th><th>Address</th><th class="num">Devices</th><th class="num">Tickets</th><th>Last visit</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($customers as $c): ?>
                <tr>
                    <td data-sort="<?= (int) $c['id'] ?>"><span class="code-tag"><?= e($c['customer_code']) ?></span></td>
                    <td><a class="user-cell" href="view.php?id=<?= (int) $c['id'] ?>"><?= avatar(['full_name' => $c['full_name']], 'avatar avatar-sm') ?><strong><?= e($c['full_name']) ?></strong></a></td>
                    <td class="mono"><?= e($c['phone']) ?></td>
                    <td><?= $c['email'] ? e($c['email']) : '<span class="muted">—</span>' ?></td>
                    <td><?= $c['address'] ? e($c['address']) : '<span class="muted">—</span>' ?></td>
                    <td class="num"><?= (int) $c['device_count'] ?></td>
                    <td class="num"><?= (int) $c['ticket_count'] ?></td>
                    <td data-sort="<?= e($c['last_visit'] ?? '') ?>"><?= $c['last_visit'] ? format_date($c['last_visit']) : '<span class="muted">Never</span>' ?></td>
                    <td class="row-actions">
                        <?= edit_link('form.php?id=' . (int) $c['id'], 'Edit customer') ?>
                        <?php if (is_admin()): ?>
                            <?= delete_button('delete.php', (int) $c['id'], 'Delete customer ' . $c['full_name'] . '?') ?>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
