<?php
require_once __DIR__ . '/../includes/auth.php';
require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $newTheme = current_theme() === 'dark' ? 'light' : 'dark';
    setcookie('csms_theme', $newTheme, [
        'expires'  => time() + 60 * 60 * 24 * 365,
        'path'     => COOKIE_PATH,
        'secure'   => IS_HTTPS,
        'samesite' => 'Lax',
    ]);
}

$return = (string) ($_POST['return'] ?? '');
if (str_starts_with($return, BASE_URL . '/') && !str_contains($return, '//') && !str_contains($return, "\\")) {
    header('Location: ' . $return);
    exit;
}
redirect('pages/dashboard.php');
