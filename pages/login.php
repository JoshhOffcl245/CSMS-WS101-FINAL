<?php
require_once __DIR__ . '/../includes/auth.php';

if (is_logged_in()) {
    redirect('pages/dashboard.php');
}

$data = ['username' => $_COOKIE['csms_remember_user'] ?? ''];
$remember = isset($_COOKIE['csms_remember_user']);
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $data = clean_input($_POST, ['username']);
    $password = (string) ($_POST['password'] ?? '');
    $remember = isset($_POST['remember']);

    $errors = validate($data + ['password' => $password], [
        'username' => ['required', 'max:30'],
        'password' => ['required'],
    ]);

    if (!$errors) {
        try {
            // Refuse to check the password at all while this username or IP is locked out.
            $lockMinutes = login_lock_minutes($data['username']);
            if ($lockMinutes > 0) {
                log_activity('Login blocked (locked) for username "' . $data['username'] . '"', 'guest');
                $errors['form'] = "Too many failed attempts. Try again in $lockMinutes minute(s).";
            } else {
                // Prepared statement: the username is sent separately from the SQL, so ' OR '1'='1 is just text.
                $stmt = db()->prepare('SELECT * FROM users WHERE username = ?');
                $stmt->execute([$data['username']]);
                $user = $stmt->fetch();

                // password_verify checks the typed password against the stored bcrypt hash.
                // The same message is shown for a wrong username or a wrong password.
                if ($user && password_verify($password, $user['password_hash'])) {
                    clear_failed_logins($user['username']);
                    if (!$user['is_active']) {
                        log_activity('Login refused, account inactive: "' . $user['username'] . '"', 'guest');
                        $errors['form'] = 'Your account is waiting for admin approval or has been disabled.';
                    } else {
                        login_user($user);
                        // Cookie: remember the username for 30 days, or delete the cookie if the box is unticked.
                        setcookie('csms_remember_user', $remember ? $user['username'] : '', cookie_options($remember ? time() + 60 * 60 * 24 * 30 : time() - 3600));
                        log_activity('Logged in');
                        flash('success', 'Welcome back, ' . $user['full_name'] . '!');
                        redirect('pages/dashboard.php');
                    }
                } else {
                    record_failed_login($data['username']);
                    log_activity('Failed login for username "' . $data['username'] . '"', 'guest');
                    $errors['form'] = 'Incorrect username or password.';
                }
            }
        } catch (PDOException $e) {
            log_error('Login query failed', $e);
            $errors['form'] = 'We could not log you in right now. Please try again later.';
        }
    }
}

$pageTitle = 'Log in';
require __DIR__ . '/../includes/header.php';
?>
<div class="auth-split">
    <?php require __DIR__ . '/../includes/auth_panel.php'; ?>

    <section class="auth-card card">
        <h1>Welcome back</h1>
        <p class="muted">Log in with your staff account to continue.</p>

        <?php if (!empty($errors['form'])): ?>
            <div class="alert alert-error"><?= e($errors['form']) ?></div>
        <?php endif; ?>

        <form method="post" novalidate class="form-stack">
            <?= csrf_field() ?>
            <?= form_input('username', 'Username', $data, $errors, 'text', 'autocomplete="username" maxlength="30" placeholder="Your username" autofocus') ?>
            <?= form_input('password', 'Password', [], $errors, 'password', 'autocomplete="current-password" placeholder="Your password"') ?>
            <label class="check"><input type="checkbox" name="remember" <?= $remember ? 'checked' : '' ?>> Remember my username</label>
            <button type="submit" class="btn btn-primary btn-block">Log in</button>
        </form>
        <p class="muted small">No account yet? <a href="register.php">Register as a technician</a></p>
    </section>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
