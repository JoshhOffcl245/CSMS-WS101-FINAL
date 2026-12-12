<?php
require_once __DIR__ . '/../../includes/auth.php';
require_login();


// One form for both actions: no ?id creates a customer, ?id=5 edits customer 5.
$id = get_id();
$isEdit = $id > 0;
$errors = [];
$data = ['full_name' => '', 'phone' => '', 'email' => '', 'address' => ''];


// Fields that must not already exist in the database, with the message shown when they do.
// Address is deliberately not listed: family members and offices often share one address.
$uniqueFields = [
    'full_name' => 'A customer with this full name already exists.',
    'phone'     => 'This mobile number is already registered to another customer.',
    'email'     => 'This email is already used by another customer.',
];


/**
 * Check every unique field against the database.
 * On edit, the customer being edited is ignored so unchanged values are not reported as duplicates.
 * Empty optional values (email, address) are skipped.
 * Returns an array of field => error message.
 */
function find_duplicates(array $data, array $uniqueFields, int $ignoreId): array
{
    $found = [];
    foreach ($uniqueFields as $field => $message) {
        $value = trim((string) ($data[$field] ?? ''));
        if ($value === '') {
            continue;
        }
        // $field comes from the fixed list above, never from user input, so it is safe in the query.
        $stmt = db()->prepare("SELECT id FROM customers WHERE LOWER($field) = LOWER(?) AND id <> ? LIMIT 1");
        $stmt->execute([$value, $ignoreId]);
        if ($stmt->fetchColumn() !== false) {
            $found[$field] = $message;
        }
    }
    return $found;
}


/**
 * Work out which field a database "duplicate entry" error is about,
 * for example: Duplicate entry 'x@y.com' for key 'customers.email'.
 */
function duplicate_field(PDOException $e, array $fields): ?string
{
    $message = $e->errorInfo[2] ?? $e->getMessage();
    foreach ($fields as $field) {
        if (stripos($message, $field) !== false) {
            return $field;
        }
    }
    return null;
}


if ($isEdit) {
    try {
        $customer = find_record('customers', $id);
    } catch (PDOException $e) {
        log_error("Loading customer #$id for editing failed", $e);
        flash('error', 'Could not load the customer right now. Please try again.');
        redirect('pages/customers/index.php');
    }
    if (!$customer) {
        flash('error', 'Customer not found.');
        redirect('pages/customers/index.php');
    }
    foreach ($data as $field => $value) {
        $data[$field] = (string) $customer[$field];
    }
}


if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $data = clean_input($_POST, array_keys($data));
    $errors = validate($data, [
        'full_name' => ['required:Full name', 'min:2', 'max:100', 'person_name'],
        'phone'     => ['required:Mobile number', 'phone'],
        'email'     => ['email', 'max:120'],
        'address'   => ['max:255', 'has_letter'],
    ]);


    // Step 1: reject anything that already exists in the database.
    if (!$errors) {
        try {
            $errors = find_duplicates($data, $uniqueFields, $id);
        } catch (PDOException $e) {
            log_error('Checking for duplicate customer failed', $e);
            $errors['form'] = 'Could not check the customer details. Please try again.';
        }
    }


    // Step 2: save. The database unique keys (if any) are the safety net when two people save at the same moment.
    if (!$errors) {
        $params = [$data['full_name'], $data['phone'], $data['email'] ?: null, $data['address'] ?: null];
        try {
            if ($isEdit) {
                $params[] = $id;
                db()->prepare('UPDATE customers SET full_name = ?, phone = ?, email = ?, address = ? WHERE id = ?')->execute($params);
                log_activity("Updated customer {$customer['customer_code']}");
            } else {
                [$id, $code] = insert_with_code('customers', 'INSERT INTO customers (full_name, phone, email, address) VALUES (?, ?, ?, ?)', $params);
                log_activity("Added customer $code ({$data['full_name']})");
            }
            flash('success', 'Customer saved.');
            redirect("pages/customers/view.php?id=$id");
        } catch (PDOException $e) {
            if (is_duplicate($e)) {
                $field = duplicate_field($e, array_keys($uniqueFields));
                if ($field !== null) {
                    $errors[$field] = $uniqueFields[$field];
                } else {
                    $errors['form'] = 'These customer details already exist in the database.';
                }
            } else {
                log_error('Saving customer failed', $e);
                $errors['form'] = 'Could not save the customer. Please try again.';
            }
        }
    }
}


$pageTitle = $isEdit ? 'Edit customer' : 'New customer';
$activeNav = 'customers';
require __DIR__ . '/../../includes/header.php';
?>
<div class="page-head">
    <div>
        <p class="eyebrow"><a href="index.php">Customers</a> <?= icon('chevron-right') ?> <?= $isEdit ? e($customer['customer_code']) : 'New' ?></p>
        <h1><?= e($pageTitle) ?></h1>
    </div>
</div>


<form method="post" class="card form-card" novalidate data-validate>
    <?= csrf_field() ?>
    <?php if (!empty($errors['form'])): ?><div class="alert alert-error"><?= e($errors['form']) ?></div><?php endif; ?>


    <div class="form-grid">
        <?= form_input('full_name', 'Full name', $data, $errors, 'text', 'maxlength="100" placeholder="e.g. Maria Santos" autocomplete="name" required ' . rules_attr('person_name')) ?>
        <?= form_input('phone', 'Mobile number', $data, $errors, 'tel', 'inputmode="numeric" autocomplete="tel" placeholder="09171234567" required ' . rules_attr('phone')) ?>
        <?= form_input('email', 'Email (optional)', $data, $errors, 'email', 'maxlength="120" placeholder="name@example.com" autocomplete="email" ' . rules_attr('email')) ?>
        <?= form_input('address', 'Address (optional)', $data, $errors, 'text', 'maxlength="255" placeholder="Street, barangay, city" ' . rules_attr('has_letter')) ?>
    </div>


    <div class="form-actions">
        <a class="btn btn-ghost" href="<?= $isEdit ? 'view.php?id=' . $id : 'index.php' ?>">Cancel</a>
        <button type="submit" class="btn btn-primary"><?= $isEdit ? 'Save changes' : 'Add customer' ?></button>
    </div>
</form>
<?php require __DIR__ . '/../../includes/footer.php'; ?>