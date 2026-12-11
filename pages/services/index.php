<?php
require_once __DIR__ . '/../../includes/auth.php';
require_login();

$q = trim((string) ($_GET['q'] ?? ''));
$services = [];

try {
    $sql = 'SELECT s.*, COUNT(t.id) AS times_used
            FROM services s LEFT JOIN tickets t ON t.service_id = s.id AND t.archived_at IS NULL';
    $params = [];
    if ($q !== '') {
        $sql .= ' WHERE s.service_code LIKE ? OR s.service_name LIKE ? OR s.description LIKE ? OR s.id = ?';
        $params = ["%$q%", "%$q%", "%$q%", code_to_id($q, 'S-')];
    }
    $sql .= ' GROUP BY s.id ORDER BY s.is_active DESC, s.service_name';

    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $services = $stmt->fetchAll();
} catch (PDOException $e) {
    log_error('Loading services failed', $e);
    $loadError = 'Services could not be loaded right now.';
}

$pageTitle = 'Services';
$activeNav = 'services';
require __DIR__ . '/../../includes/header.php';
?>
<div class="page-head">
    <div>
        <h1>Services</h1>
        <p class="muted">Repair services and their base prices.</p>
    </div>
    <?php if (is_admin()): ?>
        <div class="actions"><a class="btn btn-primary" href="form.php"><?= icon('plus') ?>New service</a></div>
    <?php endif; ?>
</div>

<form class="toolbar card" method="get">
    <label class="sr-only" for="service-q">Search services</label>
    <input id="service-q" type="search" name="q" value="<?= e($q) ?>" placeholder="Search code or service name">
    <button class="btn" type="submit">Search</button>
    <?php if ($q !== ''): ?><a class="btn btn-ghost" href="index.php"><?= icon('x') ?>Clear</a><?php endif; ?>
</form>

<?php if (!empty($loadError)): ?>
    <div class="alert alert-error"><?= e($loadError) ?></div>
<?php elseif (!$services): ?>
    <div class="card"><?= $q !== ''
        ? empty_state('search', 'No services match "' . $q . '"', 'Try a shorter search term.', '<a class="btn btn-sm" href="index.php">Clear search</a>')
        : empty_state('wrench', 'No services yet', is_admin() ? 'Add the repairs your shop offers so tickets can be priced.' : 'An admin has not added any services yet.', is_admin() ? '<a class="btn btn-primary btn-sm" href="form.php">' . icon('plus') . 'New service</a>' : '') ?></div>
<?php else: ?>
    <div class="service-grid">
        <?php foreach ($services as $s): ?>
            <article class="card service-card<?= $s['is_active'] ? '' : ' is-inactive' ?>">
                <div class="service-top">
                    <h3><span class="code-tag"><?= e($s['service_code']) ?></span> <?= e($s['service_name']) ?></h3>
                    <?php if (!$s['is_active']): ?><span class="badge">Inactive</span><?php endif; ?>
                </div>
                <p class="muted"><?= $s['description'] ? e($s['description']) : 'No description.' ?></p>
                <div class="service-foot">
                    <strong class="price"><?= format_money($s['base_price']) ?></strong>
                    <small class="muted">used in <?= (int) $s['times_used'] ?> ticket(s)</small>
                </div>
                <?php if (is_admin()): ?>
                    <div class="row-actions">
                        <?= edit_link('form.php?id=' . (int) $s['id'], 'Edit service') ?>
                        <?= delete_button('delete.php', (int) $s['id'], 'Delete service "' . $s['service_name'] . '"?') ?>
                    </div>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
