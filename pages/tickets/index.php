<?php
require_once __DIR__ . '/../../includes/auth.php';
require_login();

$filters = clean_input($_GET, ['q', 'status', 'priority', 'mine', 'archived']);
$showArchived = $filters['archived'] !== '' && is_admin();
if (!$showArchived) {
    $filters['archived'] = '';
}
[$whereSql, $params] = ticket_filters($filters, current_user());
$tickets = [];
$tabCounts = [];
$archivedCount = 0;

try {
    $stmt = db()->prepare(ticket_list_sql() . $whereSql . TICKET_ORDER);
    $stmt->execute($params);
    $tickets = $stmt->fetchAll();

    [$tabWhere, $tabParams] = ticket_filters(['status' => '', 'archived' => ''] + $filters, current_user());
    $stmt = db()->prepare('SELECT x.status, COUNT(*) FROM (' . ticket_list_sql() . $tabWhere . ') x GROUP BY x.status');
    $stmt->execute($tabParams);
    $tabCounts = array_map('intval', $stmt->fetchAll(PDO::FETCH_KEY_PAIR));

    if (is_admin()) {
        [$archWhere, $archParams] = ticket_filters(['status' => '', 'archived' => '1'] + $filters, current_user());
        $stmt = db()->prepare('SELECT COUNT(*) FROM (' . ticket_list_sql() . $archWhere . ') x');
        $stmt->execute($archParams);
        $archivedCount = (int) $stmt->fetchColumn();
    }
} catch (PDOException $e) {
    log_error('Loading tickets failed', $e);
    $loadError = 'Tickets could not be loaded right now.';
}

$hasFilters = implode('', $filters) !== '';
$tabLink = fn(string $status, string $archived = ''): string => 'index.php?' . http_build_query(array_filter(['status' => $status, 'archived' => $archived] + $filters, fn($v) => $v !== ''));
$pageTitle = 'Tickets';
$activeNav = 'tickets';
require __DIR__ . '/../../includes/header.php';
?>
<div class="page-head">
    <div>
        <h1>Tickets</h1>
        <p class="muted">Every repair job from intake to pickup.</p>
    </div>
    <div class="actions">
        <?php if (is_admin()): ?>
            <a class="btn" href="export.php?<?= e(http_build_query($filters)) ?>"><?= icon('download') ?>Export CSV</a>
        <?php endif; ?>
        <a class="btn btn-primary" href="form.php"><?= icon('plus') ?>New ticket</a>
    </div>
</div>

<nav class="tabs" aria-label="Filter by status">
    <?php $allActive = !$showArchived && !isset(TICKET_STATUSES[$filters['status']]); ?>
    <a class="tab<?= $allActive ? ' active' : '' ?>" href="<?= e($tabLink('')) ?>"<?= $allActive ? ' aria-current="page"' : '' ?>>All <span class="tab-count"><?= array_sum($tabCounts) ?></span></a>
    <?php foreach (TICKET_STATUSES as $key => $label): ?>
        <?php $isActive = !$showArchived && $filters['status'] === $key; ?>
        <a class="tab status-<?= e($key) ?><?= $isActive ? ' active' : '' ?>" href="<?= e($tabLink($key)) ?>"<?= $isActive ? ' aria-current="page"' : '' ?>><?= e($label) ?> <span class="tab-count"><?= $tabCounts[$key] ?? 0 ?></span></a>
    <?php endforeach; ?>
    <?php if (is_admin()): ?>
        <a class="tab<?= $showArchived ? ' active' : '' ?>" href="<?= e($tabLink('', '1')) ?>"<?= $showArchived ? ' aria-current="page"' : '' ?>>Archived <span class="tab-count"><?= $archivedCount ?></span></a>
    <?php endif; ?>
</nav>

<form class="toolbar card" method="get" data-auto-submit>
    <?php if (isset(TICKET_STATUSES[$filters['status']])): ?><input type="hidden" name="status" value="<?= e($filters['status']) ?>"><?php endif; ?>
    <?php if ($showArchived): ?><input type="hidden" name="archived" value="1"><?php endif; ?>
    <label class="sr-only" for="ticket-q">Search tickets</label>
    <input id="ticket-q" type="search" name="q" value="<?= e($filters['q']) ?>" placeholder="Search code, customer, brand, model">
    <select name="priority" aria-label="Filter by priority"<?= isset(PRIORITIES[$filters['priority']]) ? ' class="is-filtered"' : '' ?>>
        <option value="">Any priority</option>
        <?php foreach (PRIORITIES as $key => $label): ?>
            <option value="<?= e($key) ?>" <?= $filters['priority'] === $key ? 'selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
    </select>
    <label class="check"><input type="checkbox" name="mine" value="1" <?= $filters['mine'] ? 'checked' : '' ?>> Assigned to me</label>
    <?php if ($hasFilters): ?><a class="btn btn-ghost" href="index.php"><?= icon('x') ?>Clear</a><?php endif; ?>
</form>

<?php if (!empty($loadError)): ?>
    <div class="alert alert-error"><?= e($loadError) ?></div>
<?php elseif (!$tickets && $showArchived && $filters['q'] . $filters['priority'] . $filters['mine'] === ''): ?>
    <div class="card"><?= empty_state('archive', 'No archived tickets', 'Tickets you archive are kept here and can be restored.') ?></div>
<?php elseif (!$tickets): ?>
    <div class="card"><?= $hasFilters
        ? empty_state('search', 'No tickets match your filters', 'Try a different search term or clear the filters.', '<a class="btn btn-sm" href="index.php">Clear filters</a>')
        : empty_state('inbox', 'No tickets yet', 'Create the first repair ticket when a device comes in.', '<a class="btn btn-primary btn-sm" href="form.php">' . icon('plus') . 'New ticket</a>') ?></div>
<?php else: ?>
    <p class="result-count"><?= count($tickets) ?> ticket<?= count($tickets) === 1 ? '' : 's' ?><?= $hasFilters ? ' match your filters' : '' ?></p>
    <div class="table-wrap card">
        <table data-table>
            <thead>
            <tr>
                <th>Ticket</th><th>Customer</th><th>Device</th><th>Service</th>
                <th>Technician</th><th>Status</th>
                <?php if ($showArchived): ?><th>Archived</th><th>Archived by</th><?php else: ?><th>Due</th><?php endif; ?>
                <th class="num">Cost</th><th></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($tickets as $t): ?>
                <tr>
                    <td data-sort="<?= (int) $t['id'] ?>"><span class="cell-stack"><a class="code-tag" href="view.php?id=<?= (int) $t['id'] ?>"><?= e($t['ticket_code']) ?></a><?= priority_badge($t['priority']) ?></span></td>
                    <td><strong><?= e($t['customer_name']) ?></strong><br><small class="muted"><?= e($t['customer_phone']) ?></small></td>
                    <td><?= e($t['brand'] . ' ' . $t['model']) ?><br><small class="muted"><?= e($t['device_type']) ?></small></td>
                    <td><?= e($t['service_name']) ?></td>
                    <td><?= $t['technician_name'] ? e($t['technician_name']) : '<span class="muted">Unassigned</span>' ?></td>
                    <td><?= status_badge($t['status']) ?></td>
                    <?php if ($showArchived): ?>
                        <td class="nowrap" data-sort="<?= e($t['archived_at']) ?>"><?= format_date($t['archived_at'], 'M j, Y g:i A') ?></td>
                        <td><?= $t['archived_by_name'] ? e($t['archived_by_name']) : '<span class="muted">Deleted user</span>' ?></td>
                    <?php else: ?>
                        <td class="nowrap" data-sort="<?= e($t['due_date'] ?? '') ?>"><?= format_date($t['due_date']) ?><?= is_overdue($t) ? '<br><span class="overdue">Overdue</span>' : '' ?></td>
                    <?php endif; ?>
                    <td class="num" data-sort="<?= e($t['total_cost']) ?>"><?= format_money($t['total_cost']) ?></td>
                    <td class="row-actions">
                        <?php if ($showArchived): ?>
                            <?= archive_button((int) $t['id'], $t['ticket_code'], true, false) ?>
                        <?php else: ?>
                            <?= edit_link('form.php?id=' . (int) $t['id'], 'Edit ticket') ?>
                            <?php if (is_admin()): ?><?= archive_button((int) $t['id'], $t['ticket_code']) ?><?php endif; ?>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
