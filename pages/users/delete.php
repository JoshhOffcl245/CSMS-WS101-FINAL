<?php
require_once __DIR__ . '/../../includes/auth.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('pages/users/index.php');
}
verify_csrf();

$id = (int) ($_POST['id'] ?? 0);
$account = find_record('users', $id);

if (!$account) {
    flash('error', 'User not found or already deleted.');
} elseif ($id === current_user()['id']) {
    flash('error', 'You cannot delete your own account.');
} else {
    try {
        db()->prepare('DELETE FROM users WHERE id = ?')->execute([$id]);

        if ($account['profile_photo'] && is_file(UPLOAD_DIR . '/' . $account['profile_photo'])) {
            unlink(UPLOAD_DIR . '/' . $account['profile_photo']);
        }
        log_activity("Deleted user {$account['user_code']} ({$account['username']})");
        flash('success', 'User deleted.');
    } catch (PDOException $e) {
        log_error("Deleting user #$id failed", $e);
        flash('error', 'Could not delete the user. Please try again.');
    }
}
redirect('pages/users/index.php');
