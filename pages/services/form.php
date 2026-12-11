<?php
require_once __DIR__ . '/../../includes/auth.php';
require_admin();

$id = get_id();
$isEdit = $id > 0;
$errors = [];
$data = ['service_name' => '', 'description' => '', 'base_price' => '', 'is_active' => '1'];

if ($isEdit) {
    $service = find_record('services', $id);
    if (!$service) {
        flash('error', 'Service not found.');
        redirect('pages/services/index.php');
    }
    foreach ($data as $field => $value) {
        $data[$field] = (string) $service[$field];
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $data = clean_input($_POST, ['service_name', 'description', 'base_price']);
    $data['is_active'] = isset($_POST['is_active']) ? '1' : '0';

    $errors = validate($data, [
        'service_name' => ['required', 'max:100'],
        'description'  => ['max:255'],
        'base_price'   => ['required', 'money'],
    ]);

    if (!$errors) {
        $params = [$data['service_name'], $data['description'] ?: null, $data['base_price'], (int) $data['is_active']];
        try {
            if ($isEdit) {
                $params[] = $id;
                db()->prepare('UPDATE services SET service_name = ?, description = ?, base_price = ?, is_active = ? WHERE id = ?')->execute($params);
                log_activity("Updated service {$service['service_code']}");
            } else {
                [, $code] = insert_with_code('services', 'INSERT INTO services (service_name, description, base_price, is_active) VALUES (?, ?, ?, ?)', $params);
                log_activity("Added service $code (" . $data['service_name'] . ')');
            }
            flash('success', 'Service saved.');
            redirect('pages/services/index.php');
        } catch (PDOException $e) {
            if (is_duplicate($e)) {
                $errors['service_name'] = 'A service with this name already exists.';
            } else {
                log_error('Saving service failed', $e);
                $errors['form'] = 'Could not save the service. Please try again.';
            }
        }
    }
}

$pageTitle = $isEdit ? 'Edit service' : 'New service';
$activeNav = 'services';
require __DIR__ . '/../../includes/header.php';
?>
<div class="page-head">
    <div>
        <p class="eyebrow"><a href="index.php">Services</a> <?= icon('chevron-right') ?> <?= $isEdit ? e($service['service_code']) : 'New' ?></p>
        <h1><?= e($pageTitle) ?></h1>
    </div>
</div>

<form method="post" class="card form-card" novalidate>
    <?= csrf_field() ?>
    <?php if (!empty($errors['form'])): ?><div class="alert alert-error"><?= e($errors['form']) ?></div><?php endif; ?>

    <div class="form-grid">
        <?= form_input('service_name', 'Service name', $data, $errors, 'text', 'maxlength="100" placeholder="e.g. Screen replacement"') ?>
        <?= form_input('base_price', 'Base price (₱)', $data, $errors, 'number', 'step="0.01" min="0" placeholder="0.00" inputmode="decimal"') ?>
        <?= form_textarea('description', 'Description (optional)', $data, $errors, 'maxlength="255" rows="3" placeholder="What the service includes"') ?>
        <label class="check field-wide"><input type="checkbox" name="is_active" <?= $data['is_active'] === '1' ? 'checked' : '' ?>> Active (available for new tickets)</label>
    </div>

    <div class="form-actions">
        <a class="btn btn-ghost" href="index.php">Cancel</a>
        <button type="submit" class="btn btn-primary"><?= $isEdit ? 'Save changes' : 'Add service' ?></button>
    </div>
</form>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
