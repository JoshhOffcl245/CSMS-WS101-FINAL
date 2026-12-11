<?php
require_once __DIR__ . '/../../includes/auth.php';
require_login();

$id = get_id();
$isEdit = $id > 0;
$errors = [];
$today = date('Y-m-d');
$futureMessage = 'Date received cannot be in the future. Use today or an earlier date.';
$orderMessage = 'Promised date cannot be earlier than the date received.';
$data = [
    'device_id' => (string) get_id('device_id'), 'service_id' => '', 'technician_id' => '',
    'priority' => 'normal', 'issue_description' => '', 'total_cost' => '',
    'date_received' => date('Y-m-d'), 'due_date' => '',
];
if ($data['device_id'] === '0') {
    $data['device_id'] = '';
}

if ($isEdit) {
    try {
        $ticket = find_record('tickets', $id);
    } catch (PDOException $e) {
        log_error("Loading ticket #$id for editing failed", $e);
        flash('error', 'Could not load the ticket right now. Please try again.');
        redirect('pages/tickets/index.php');
    }
    if (!$ticket) {
        flash('error', 'Ticket not found.');
        redirect('pages/tickets/index.php');
    }
    if (!can_work_on($ticket)) {
        log_activity('Blocked edit of ' . $ticket['ticket_code']);
        flash('error', 'Only the assigned technician or an admin can edit this ticket.');
        redirect("pages/tickets/view.php?id=$id");
    }
    foreach ($data as $field => $value) {
        $data[$field] = (string) $ticket[$field];
    }
}

$deviceOptions = $serviceOptions = $servicePrices = [];
$technicianOptions = [];
try {
    $rows = db()->query('SELECT d.id, d.device_type, d.brand, d.model, c.full_name
                         FROM devices d INNER JOIN customers c ON c.id = d.customer_id
                         ORDER BY c.full_name, d.brand')->fetchAll();
    foreach ($rows as $row) {
        $deviceOptions[$row['id']] = "{$row['full_name']} — {$row['device_type']} · {$row['brand']} {$row['model']}";
    }

    $stmt = db()->prepare('SELECT id, service_name, base_price FROM services WHERE is_active = 1 OR id = ? ORDER BY service_name');
    $stmt->execute([(int) $data['service_id']]);
    foreach ($stmt->fetchAll() as $row) {
        $serviceOptions[$row['id']] = $row['service_name'] . ' (' . format_money($row['base_price']) . ')';
        $servicePrices[$row['id']] = $row['base_price'];
    }

    $stmt = db()->prepare("SELECT id, full_name FROM users WHERE role = 'technician' AND (is_active = 1 OR id = ?) ORDER BY full_name");
    $stmt->execute([(int) $data['technician_id']]);
    $technicianOptions = is_admin() ? $stmt->fetchAll(PDO::FETCH_KEY_PAIR) : [current_user()['id'] => current_user()['full_name'] . ' (me)'];
    if (!$isEdit && !is_admin()) {
        $data['technician_id'] = (string) current_user()['id'];
    }
} catch (PDOException $e) {
    log_error('Loading ticket form options failed', $e);
    $errors['form'] = 'Some options could not be loaded. Please refresh the page.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $data = clean_input($_POST, array_keys($data));

    $errors = validate($data, [
        'device_id'         => ['required', 'in:' . implode(',', array_keys($deviceOptions))],
        'service_id'        => ['required', 'in:' . implode(',', array_keys($serviceOptions))],
        'technician_id'     => ['in:' . implode(',', array_keys($technicianOptions))],
        'priority'          => ['required', 'in:' . implode(',', array_keys(PRIORITIES))],
        'issue_description' => ['required', 'min:5', 'max:1000'],
        'total_cost'        => ['money'],
        'date_received'     => ['required:Date received', 'date'],
        'due_date'          => ['date:Promised date'],
    ]);
    // Y-m-d strings compare correctly as text once both have passed the date rule.
    if (!isset($errors['date_received']) && $data['date_received'] > $today) {
        $errors['date_received'] = $futureMessage;
    }
    if (!isset($errors['date_received']) && !isset($errors['due_date']) && $data['due_date'] !== '' && $data['due_date'] < $data['date_received']) {
        $errors['due_date'] = $orderMessage;
    }

    if (!$errors) {
        $cost = $data['total_cost'] !== '' ? $data['total_cost'] : $servicePrices[$data['service_id']];
        $params = [
            $data['device_id'], $data['service_id'], $data['technician_id'] ?: null, $data['priority'],
            $data['issue_description'], $cost, $data['date_received'], $data['due_date'] ?: null,
        ];

        try {
            if ($isEdit) {
                $params[] = $id;
                db()->prepare('UPDATE tickets SET device_id = ?, service_id = ?, technician_id = ?, priority = ?,
                               issue_description = ?, total_cost = ?, date_received = ?, due_date = ? WHERE id = ?')->execute($params);
                log_activity('Updated ticket ' . $ticket['ticket_code']);
            } else {
                // The code comes from the new auto-increment id, so insert with a placeholder and set it in the same transaction.
                $pdo = db();
                $pdo->beginTransaction();
                $pdo->prepare('INSERT INTO tickets (device_id, service_id, technician_id, priority, issue_description,
                               total_cost, date_received, due_date, ticket_code) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
                    ->execute([...$params, 'TMP-' . bin2hex(random_bytes(6))]);
                $id = (int) $pdo->lastInsertId();
                $code = ticket_code($id);
                $pdo->prepare('UPDATE tickets SET ticket_code = ? WHERE id = ?')->execute([$code, $id]);
                $pdo->commit();
                log_activity("Created ticket $code");
            }
            flash('success', 'Ticket saved.');
            redirect("pages/tickets/view.php?id=$id");
        } catch (PDOException $e) {
            if (db()->inTransaction()) {
                db()->rollBack();
            }
            log_error('Saving ticket failed', $e);
            $errors['form'] = 'Could not save the ticket. Please try again.';
        }
    }
}

$pageTitle = $isEdit ? 'Edit ticket' : 'New ticket';
$activeNav = 'tickets';
require __DIR__ . '/../../includes/header.php';
?>
<div class="page-head">
    <div>
        <p class="eyebrow"><a href="index.php">Tickets</a> <?= icon('chevron-right') ?> <?= $isEdit ? e($ticket['ticket_code']) : 'New' ?></p>
        <h1><?= e($pageTitle) ?></h1>
    </div>
</div>

<?php if (!$deviceOptions && !$isEdit): ?>
    <div class="alert alert-info">Add a customer and their device first. <a href="<?= e(url('pages/customers/form.php')) ?>">Add customer</a></div>
<?php endif; ?>

<form method="post" class="card form-card" novalidate data-validate data-prices="<?= e(json_encode(array_map('floatval', $servicePrices))) ?>">
    <?= csrf_field() ?>
    <?php if (!empty($errors['form'])): ?><div class="alert alert-error"><?= e($errors['form']) ?></div><?php endif; ?>

    <div class="form-section">
        <div class="form-section-head">
            <h2>Device &amp; issue</h2>
            <p>Which unit came in and what the customer reported.</p>
            <p class="section-links">Not listed? <a href="<?= e(url('pages/customers/form.php')) ?>">Add customer</a> · <a href="<?= e(url('pages/devices/form.php')) ?>">Add device</a></p>
        </div>
        <div class="form-grid">
            <div class="field-wide"><?= form_select('device_id', 'Customer device', $deviceOptions, $data, $errors, 'Select a device', 'required') ?></div>
            <?= form_textarea('issue_description', 'Reported issue', $data, $errors, 'required maxlength="1000" placeholder="e.g. Laptop does not power on after a liquid spill"') ?>
        </div>
    </div>

    <div class="form-section">
        <div class="form-section-head">
            <h2>Service &amp; assignment</h2>
            <p>The repair to perform and who will handle it.</p>
        </div>
        <div class="form-grid">
            <div class="field-wide"><?= form_select('service_id', 'Service', $serviceOptions, $data, $errors, 'Select a service', 'required') ?></div>
            <?= form_select('technician_id', 'Assigned technician', $technicianOptions, $data, $errors, 'Unassigned') ?>
            <?= form_select('priority', 'Priority', PRIORITIES, $data, $errors) ?>
        </div>
    </div>

    <div class="form-section">
        <div class="form-section-head">
            <h2>Pricing &amp; schedule</h2>
            <p>Leave the cost blank to use the service's base price.</p>
        </div>
        <div class="form-grid">
            <?= form_input('total_cost', 'Total cost (₱)', $data, $errors, 'number', 'step="0.01" min="0" placeholder="Uses service price" inputmode="decimal"') ?>
            <span class="grid-spacer" aria-hidden="true"></span>
            <?= form_input('date_received', 'Date received', $data, $errors, 'date', 'required max="' . $today . '" data-max-msg="' . e($futureMessage) . '"') ?>
            <?= form_input('due_date', 'Promised date (optional)', $data, $errors, 'date', 'min="' . e($data['date_received']) . '" data-after="date_received" data-after-msg="' . e($orderMessage) . '"') ?>
        </div>
    </div>

    <div class="form-actions">
        <a class="btn btn-ghost" href="<?= $isEdit ? 'view.php?id=' . $id : 'index.php' ?>">Cancel</a>
        <button type="submit" class="btn btn-primary"><?= $isEdit ? 'Save changes' : 'Create ticket' ?></button>
    </div>
</form>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
