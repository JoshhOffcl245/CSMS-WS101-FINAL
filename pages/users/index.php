<?php
require_once __DIR__ . '/../../includes/auth.php';
require_admin();

$filters = clean_input($_GET, ['q', 'role']);
$users = [];

try {
    $where = [];
    $params = [];
    if ($filters['q'] !== '') {
        $where[] = '(u.user_code LIKE ? OR u.full_name LIKE ? OR u.username LIKE ? OR u.email LIKE ? OR u.id = ?)';
        array_push($params, ...array_fill(0, 4, '%' . $filters['q'] . '%'));
        $params[] = code_to_id($filters['q'], 'U-');
    }
    if (isset(ROLES[$filters['role']])) {
        $where[] = 'u.role = ?';
        $params[] = $filters['role'];
    }

    $sql = "SELECT u.id, u.user_code, u.full_name, u.username, u.email, u.role, u.is_active, u.profile_photo, u.created_at,
                   SUM(t.status IN ('pending','diagnosing','in_repair')) AS open_tickets
            FROM users u LEFT JOIN tickets t ON t.technician_id = u.id AND t.archived_at IS NULL"
        . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
        . ' GROUP BY u.id ORDER BY u.is_active, u.role, u.full_name';

    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $users = $stmt->fetchAll();
} catch (PDOException $e) {
    log_error('Loading users failed', $e);
    $loadError = 'Users could not be loaded right now.';
}

$pageTitle = 'Users';
$activeNav = 'users';
require __DIR__ . '/../../includes/header.php';
?>
<div class="page-head">
    <div>
        <h1>Users</h1>
        <p class="muted">Staff accounts, roles and approvals.</p>
    </div>
</div>

<form class="toolbar card" method="get">
    <label class="sr-only" for="user-q">Search users</label>
    <input id="user-q" type="search" name="q" value="<?= e($filters['q']) ?>" placeholder="Search code, name, username, email">
    <select name="role" aria-label="Filter by role">
        <option value="">All roles</option>
        <?php foreach (ROLES as $key => $label): ?>
            <option value="<?= e($key) ?>" <?= $filters['role'] === $key ? 'selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
    </select>
    <button class="btn" type="submit">Apply</button>
    <?php if (implode('', $filters) !== ''): ?><a class="btn btn-ghost" href="index.php"><?= icon('x') ?>Clear</a><?php endif; ?>
</form>

<?php if (!empty($loadError)): ?>
    <div class="alert alert-error"><?= e($loadError) ?></div>
<?php elseif (!$users): ?>
    <div class="card"><?= empty_state('search', 'No users found', 'Try a different name, username or role.', '<a class="btn btn-sm" href="index.php">Clear filters</a>') ?></div>
<?php else: ?>
    <p class="result-count"><?= count($users) ?> user<?= count($users) === 1 ? '' : 's' ?></p>
    <div class="table-wrap card">
        <table data-table>
            <thead><tr><th>Code</th><th>User</th><th>Username</th><th>Email</th><th>Role</th><th>Status</th><th class="num">Open jobs</th><th>Joined</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($users as $u): ?>
                <tr>
                    <td data-sort="<?= (int) $u['id'] ?>"><span class="code-tag"><?= e($u['user_code']) ?></span></td>
                    <td><span class="user-cell"><?= avatar($u, 'avatar avatar-sm') ?><strong><?= e($u['full_name']) ?></strong></span></td>
                    <td class="mono"><?= e($u['username']) ?></td>
                    <td><?= e($u['email']) ?></td>
                    <td><span class="role role-<?= e($u['role']) ?>"><?= e(ROLES[$u['role']]) ?></span></td>
                    <td><span class="account account-<?= $u['is_active'] ? 'active' : 'pending' ?>"><?= $u['is_active'] ? 'Active' : 'Pending / Disabled' ?></span></td>
                    <td class="num"><?= (int) $u['open_tickets'] ?></td>
                    <td data-sort="<?= e($u['created_at']) ?>"><?= format_date($u['created_at']) ?></td>
                    <td class="row-actions">
                        <?= edit_link('edit.php?id=' . (int) $u['id'], 'Edit user') ?>
                        <?php if ((int) $u['id'] !== current_user()['id']): ?>
                            <form method="post" action="toggle.php" class="inline"<?= $u['is_active'] ? ' data-confirm="Disable ' . e($u['username']) . '? They will be signed out on their next click." data-confirm-action="Disable"' : '' ?>>
                                <?= csrf_field() ?>
                                <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                                <?php if ($u['is_active']): ?>
                                    <button type="submit" class="btn-icon btn-icon-danger" title="Disable account" aria-label="Disable account"><?= icon('user-x') ?></button>
                                <?php else: ?>
                                    <button type="submit" class="btn btn-sm btn-primary"><?= icon('user-check') ?>Approve</button>
                                <?php endif; ?>
                            </form>
                            <?= delete_button('delete.php', (int) $u['id'], 'Delete user ' . $u['username'] . '? Their tickets will become unassigned.') ?>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
