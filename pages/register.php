<?php
require_once __DIR__ . '/../includes/auth.php';

if (is_logged_in()) {
    redirect('pages/dashboard.php');
}

$data = ['full_name' => '', 'username' => '', 'email' => ''];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $data = clean_input($_POST, array_keys($data));
    $password = (string) ($_POST['password'] ?? '');
    $confirm  = (string) ($_POST['confirm_password'] ?? '');

    $errors = validate($data + ['password' => $password], [
        'full_name' => ['required', 'max:100'],
        'username'  => ['required', 'username'],
        'email'     => ['required', 'email', 'max:120'],
        'password'  => ['required', 'password'],
    ]);
    if (!isset($errors['password']) && $password !== $confirm) {
        $errors['confirm_password'] = 'Passwords do not match.';
    }

    if (!$errors) {
        try {
            $stmt = db()->prepare('SELECT username, email FROM users WHERE username = ? OR email = ?');
            $stmt->execute([$data['username'], $data['email']]);
            foreach ($stmt->fetchAll() as $existing) {
                if (strcasecmp($existing['username'], $data['username']) === 0) {
                    $errors['username'] = 'This username is already taken.';
                }
                if (strcasecmp($existing['email'], $data['email']) === 0) {
                    $errors['email'] = 'This email is already registered.';
                }
            }

            if (!$errors) {
                // Passwords are stored only as a password_hash() result. New accounts are technicians
                // and stay inactive (is_active = 0) until an admin approves them.
                [, $code] = insert_with_code('users', 'INSERT INTO users (full_name, username, email, password_hash, role, is_active) VALUES (?, ?, ?, ?, ?, 0)',
                    [$data['full_name'], $data['username'], $data['email'], password_hash($password, PASSWORD_DEFAULT), 'technician']);

                log_activity("Registered new account $code \"" . $data['username'] . '" (pending approval)', 'guest');
                flash('success', 'Account created! An administrator must approve it before you can log in.');
                redirect('pages/login.php');
            }
        } catch (PDOException $e) {
            log_error('Registration failed', $e);
            $errors['form'] = 'We could not create your account right now. Please try again later.';
        }
    }
}

$pageTitle = 'Register';
require __DIR__ . '/../includes/header.php';
?>
<div class="auth-split">
    <?php require __DIR__ . '/../includes/auth_panel.php'; ?>

    <section class="auth-card card">
        <h1>Create your account</h1>
        <p class="muted">New technician accounts are activated after an admin approves them.</p>

        <?php if (!empty($errors['form'])): ?>
            <div class="alert alert-error"><?= e($errors['form']) ?></div>
        <?php endif; ?>

        <form method="post" novalidate class="form-stack">
            <?= csrf_field() ?>
            <?= form_input('full_name', 'Full name', $data, $errors, 'text', 'maxlength="100" placeholder="e.g. Juan Dela Cruz" autocomplete="name" autofocus') ?>
            <?= form_input('username', 'Username', $data, $errors, 'text', 'maxlength="30" autocomplete="username" placeholder="4-30 letters, numbers or _"') ?>
            <?= form_input('email', 'Email', $data, $errors, 'email', 'maxlength="120" placeholder="name@example.com" autocomplete="email"') ?>
            <?= form_input('password', 'Password', [], $errors, 'password', 'autocomplete="new-password" placeholder="At least 8 characters, letters and numbers"') ?>
            <?= form_input('confirm_password', 'Confirm password', [], $errors, 'password', 'autocomplete="new-password"') ?>
            <button type="submit" class="btn btn-primary btn-block">Create account</button>
        </form>
        <p class="muted small">Already registered? <a href="login.php">Log in</a></p>
    </section>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
