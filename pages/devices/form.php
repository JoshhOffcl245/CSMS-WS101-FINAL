<?php
require_once __DIR__ . '/../../includes/auth.php';
require_login();

$id = get_id();
$isEdit = $id > 0;
$errors = [];
$preselected = get_id('customer_id');
$data = ['customer_id' => $preselected ? (string) $preselected : '', 'device_type' => '', 'brand' => '', 'model' => '', 'serial_number' => ''];

if ($isEdit) {
    try {
        $device = find_record('devices', $id);
    } catch (PDOException $e) {
        log_error("Loading device #$id for editing failed", $e);
        flash('error', 'Could not load the device right now. Please try again.');
        redirect('pages/devices/index.php');
    }
    if (!$device) {
        flash('error', 'Device not found.');
        redirect('pages/devices/index.php');
    }
    foreach ($data as $field => $value) {
        $data[$field] = (string) $device[$field];
    }
}

$customerOptions = [];
try {
    $customerOptions = db()->query("SELECT id, CONCAT(customer_code, ' · ', full_name) FROM customers ORDER BY full_name")->fetchAll(PDO::FETCH_KEY_PAIR);
} catch (PDOException $e) {
    log_error('Loading customers for device form failed', $e);
    $errors['form'] = 'Customers could not be loaded. Please refresh the page.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $data = clean_input($_POST, array_keys($data));
    $errors = validate($data, [
        'customer_id'   => ['required:Owner', 'in:' . implode(',', array_keys($customerOptions))],
        'device_type'   => ['required:Device type', 'in:' . implode(',', DEVICE_TYPES)],
        'brand'         => ['required:Brand', 'max:50', 'brand'],
        'model'         => ['required:Model', 'max:80', 'model'],
        'serial_number' => ['max:80', 'serial_number'],
    ]);

    if (!$errors) {
        $params = [$data['customer_id'], $data['device_type'], $data['brand'], $data['model'], $data['serial_number'] ?: null];
        try {
            if ($isEdit) {
                $params[] = $id;
                db()->prepare('UPDATE devices SET customer_id = ?, device_type = ?, brand = ?, model = ?, serial_number = ? WHERE id = ?')->execute($params);
                log_activity("Updated device {$device['device_code']}");
            } else {
                [, $code] = insert_with_code('devices', 'INSERT INTO devices (customer_id, device_type, brand, model, serial_number) VALUES (?, ?, ?, ?, ?)', $params);
                log_activity("Added device $code ({$data['brand']} {$data['model']})");
            }
            flash('success', 'Device saved.');
            redirect('pages/customers/view.php?id=' . (int) $data['customer_id']);
        } catch (PDOException $e) {
            if (is_duplicate($e)) {
                $errors['serial_number'] = 'This serial number is already registered.';
            } else {
                log_error('Saving device failed', $e);
                $errors['form'] = 'Could not save the device. Please try again.';
            }
        }
    }
}

$pageTitle = $isEdit ? 'Edit device' : 'New device';
$activeNav = 'devices';
require __DIR__ . '/../../includes/header.php';
?>
<div class="page-head">
    <div>
        <p class="eyebrow"><a href="index.php">Devices</a> <?= icon('chevron-right') ?> <?= $isEdit ? e($device['device_code']) : 'New' ?></p>
        <h1><?= e($pageTitle) ?></h1>
    </div>
</div>

<form method="post" class="card form-card" novalidate data-validate>
    <?= csrf_field() ?>
    <?php if (!empty($errors['form'])): ?><div class="alert alert-error"><?= e($errors['form']) ?></div><?php endif; ?>

    <div class="form-grid">
        <?= form_select('customer_id', 'Owner', $customerOptions, $data, $errors, 'Select a customer', 'required') ?>
        <?= form_select('device_type', 'Device type', array_combine(DEVICE_TYPES, DEVICE_TYPES), $data, $errors, 'Select a type', 'required') ?>
        <?= form_input('brand', 'Brand', $data, $errors, 'text', 'maxlength="50" placeholder="e.g. Acer" required ' . rules_attr('brand')) ?>
        <?= form_input('model', 'Model', $data, $errors, 'text', 'maxlength="80" placeholder="e.g. Aspire 5" required ' . rules_attr('model')) ?>
        <?= form_input('serial_number', 'Serial number (optional)', $data, $errors, 'text', 'maxlength="80" placeholder="Found on the label underneath" autocapitalize="characters" ' . rules_attr('serial_number')) ?>
    </div>

    <div class="form-actions">
        <a class="btn btn-ghost" href="index.php">Cancel</a>
        <button type="submit" class="btn btn-primary"><?= $isEdit ? 'Save changes' : 'Add device' ?></button>
    </div>
</form>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
