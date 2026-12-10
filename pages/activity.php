<?php
require_once __DIR__ . '/../includes/auth.php';
require_admin();

$q = trim((string) ($_GET['q'] ?? ''));
$lines = read_log_lines(LOG_DIR . '/activity.log', 300);

if ($q !== '') {
    $lines = array_filter($lines, fn(string $line): bool => stripos($line, $q) !== false);
}

$pageTitle = 'Activity log';
$activeNav = 'activity';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head">
    <div>
        <h1>Activity log</h1>
        <p class="muted">Sign-ins and changes made by staff, newest first (last 300 entries).</p>
    </div>
</div>

<form class="toolbar card" method="get">
    <label class="sr-only" for="activity-q">Filter activity</label>
    <input id="activity-q" type="search" name="q" value="<?= e($q) ?>" placeholder="Filter by user, action, ticket code">
    <button class="btn" type="submit">Apply</button>
    <?php if ($q !== ''): ?><a class="btn btn-ghost" href="activity.php"><?= icon('x') ?>Clear</a><?php endif; ?>
</form>

<?php if (!$lines): ?>
    <div class="card"><?= empty_state($q !== '' ? 'search' : 'pulse', $q !== '' ? 'No activity matches "' . $q . '"' : 'No activity recorded', $q !== '' ? 'Try a username or a ticket code.' : 'Sign-ins and changes will be listed here.') ?></div>
<?php else: ?>
    <p class="result-count"><?= count($lines) ?> entr<?= count($lines) === 1 ? 'y' : 'ies' ?></p>
    <div class="table-wrap card">
        <table class="log-table" data-table data-page-size="25">
            <thead><tr><th>Time</th><th>User</th><th>Action</th><th>IP address</th></tr></thead>
            <tbody>
            <?php foreach ($lines as $line): ?>
                <?php if (preg_match('/^\[(.+?)\] (.*?) \| (.*) \| (\S+)$/', $line, $m)): ?>
                    <tr>
                        <td data-sort="<?= e($m[1]) ?>"><?= e(format_date($m[1], 'M j, Y g:i A')) ?></td>
                        <td class="log-actor"><?= e($m[2]) ?></td>
                        <td><?= e($m[3]) ?></td>
                        <td class="log-ip"><?= e($m[4]) ?></td>
                    </tr>
                <?php else: ?>
                    <tr><td></td><td></td><td><?= e($line) ?></td><td></td></tr>
                <?php endif; ?>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
