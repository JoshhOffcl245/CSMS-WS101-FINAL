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
    flash('error', 'User not found.');
} elseif ($id === current_user()['id']) {
    flash('error', 'You cannot disable your own account.');
} else {
    $active = $account['is_active'] ? 0 : 1;
    try {
        db()->prepare('UPDATE users SET is_active = ? WHERE id = ?')->execute([$active, $id]);
        log_activity(($active ? 'Approved' : 'Disabled') . " user {$account['user_code']} ({$account['username']})");
        flash('success', $account['username'] . ($active ? ' can now log in.' : ' has been disabled and signed out.'));
    } catch (PDOException $e) {
        log_error('Toggling user status failed', $e);
        flash('error', 'Could not change the account status. Please try again.');
    }
}
redirect('pages/users/index.php');
