<?php
require_once __DIR__ . '/../includes/auth.php';
require_login();

$userId = current_user()['id'];
$account = find_record('users', $userId);
if (!$account) {
    logout_user();
    redirect('pages/login.php');
}

$errors = [];
$data = ['full_name' => $account['full_name'], 'email' => $account['email']];
$action = $_POST['action'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    try {
        if ($action === 'details') {
            $data = clean_input($_POST, ['full_name', 'email']);
            $errors = validate($data, ['full_name' => ['required', 'max:100'], 'email' => ['required', 'email', 'max:120']]);
            if (!$errors) {
                db()->prepare('UPDATE users SET full_name = ?, email = ? WHERE id = ?')->execute([$data['full_name'], $data['email'], $userId]);
                $_SESSION['user']['full_name'] = $data['full_name'];
                log_activity('Updated own profile');
                flash('success', 'Profile updated.');
                redirect('pages/profile.php');
            }
        } elseif ($action === 'photo') {
            $result = upload_image($_FILES['photo'] ?? ['error' => UPLOAD_ERR_NO_FILE], 'user' . $userId);
            if (!$result['ok']) {
                $errors['photo'] = $result['error'];
            } else {
                db()->prepare('UPDATE users SET profile_photo = ? WHERE id = ?')->execute([$result['filename'], $userId]);

                if ($account['profile_photo'] && is_file(UPLOAD_DIR . '/' . $account['profile_photo'])) {
                    unlink(UPLOAD_DIR . '/' . $account['profile_photo']);
                }
                $_SESSION['user']['profile_photo'] = $result['filename'];
                log_activity('Uploaded a new profile photo');
                flash('success', 'Photo updated.');
                redirect('pages/profile.php');
            }
        } elseif ($action === 'password') {
            $pw = ['current_password' => (string) ($_POST['current_password'] ?? ''), 'new_password' => (string) ($_POST['new_password'] ?? '')];
            $errors = validate($pw, ['current_password' => ['required'], 'new_password' => ['required', 'password']]);
            if (!$errors && !password_verify($pw['current_password'], $account['password_hash'])) {
                $errors['current_password'] = 'Current password is incorrect.';
            }
            if (!$errors && $pw['new_password'] !== ($_POST['confirm_password'] ?? '')) {
                $errors['confirm_password'] = 'Passwords do not match.';
            }
            if (!$errors) {
                db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($pw['new_password'], PASSWORD_DEFAULT), $userId]);
                log_activity('Changed own password');
                flash('success', 'Password changed.');
                redirect('pages/profile.php');
            }
        }
    } catch (PDOException $e) {
        if (is_duplicate($e)) {
            $errors['email'] = 'This email is already used by another account.';
        } else {
            log_error('Profile update failed', $e);
            $errors['form'] = 'Could not save your changes. Please try again.';
        }
    }
}

$pageTitle = 'My profile';
$activeNav = 'profile';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head">
    <div>
        <h1>My profile</h1>
        <p class="muted"><span class="code-tag"><?= e($account['user_code']) ?></span> Manage your personal details, photo and password.</p>
    </div>
</div>

<?php if (!empty($errors['form'])): ?><div class="alert alert-error"><?= e($errors['form']) ?></div><?php endif; ?>

<section class="card profile-card">
    <?= avatar($account, 'avatar avatar-lg') ?>
    <div>
        <h2><?= e($account['full_name']) ?></h2>
        <p class="muted">@<?= e($account['username']) ?> · <?= e($account['email']) ?></p>
        <p><span class="role role-<?= e($account['role']) ?>"><?= e(ROLES[$account['role']]) ?></span></p>
    </div>
</section>

<div class="card form-card">
    <form method="post" novalidate class="form-section">
        <div class="form-section-head">
            <h2>Personal details</h2>
            <p>Your name appears on tickets and the progress log.</p>
        </div>
        <div class="form-stack">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="details">
            <?= form_input('full_name', 'Full name', $data, $errors, 'text', 'maxlength="100" autocomplete="name"') ?>
            <?= form_input('email', 'Email', $data, $errors, 'email', 'maxlength="120" autocomplete="email"') ?>
            <div><button class="btn btn-primary" type="submit">Save details</button></div>
        </div>
    </form>

    <form method="post" enctype="multipart/form-data" class="form-section">
        <div class="form-section-head">
            <h2>Profile photo</h2>
            <p>JPG, PNG or WEBP, up to 2 MB.</p>
        </div>
        <div class="form-stack">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="photo">
            <label class="field<?= isset($errors['photo']) ? ' is-invalid' : '' ?>">
                <span>Choose an image</span>
                <input type="file" name="photo" accept="image/jpeg,image/png,image/webp"<?= field_aria($errors, 'photo') ?>>
                <?= field_error($errors, 'photo') ?>
            </label>
            <div><button class="btn" type="submit"><?= icon('upload') ?>Upload photo</button></div>
        </div>
    </form>

    <form method="post" novalidate class="form-section">
        <div class="form-section-head">
            <h2>Change password</h2>
            <p>Use at least 8 characters with letters and numbers.</p>
        </div>
        <div class="form-stack">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="password">
            <?= form_input('current_password', 'Current password', [], $errors, 'password', 'autocomplete="current-password"') ?>
            <?= form_input('new_password', 'New password', [], $errors, 'password', 'autocomplete="new-password"') ?>
            <?= form_input('confirm_password', 'Confirm new password', [], $errors, 'password', 'autocomplete="new-password"') ?>
            <div><button class="btn" type="submit">Change password</button></div>
        </div>
    </form>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
