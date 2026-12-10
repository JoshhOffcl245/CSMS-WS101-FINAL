<?php
require_once __DIR__ . '/../includes/auth.php';

if (is_logged_in()) {
    log_activity('Logged out');
}
logout_user();

session_start();
session_regenerate_id(true);
flash('success', 'You have been logged out.');
redirect('pages/login.php');
