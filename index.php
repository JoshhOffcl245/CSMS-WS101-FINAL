<?php
require_once __DIR__ . '/includes/auth.php';

if (is_logged_in()) {
    redirect('pages/dashboard.php');
}

$pageTitle = 'Welcome';
require __DIR__ . '/includes/header.php';
?>
<div class="auth-split">
    <?php require __DIR__ . '/includes/auth_panel.php'; ?>

    <section class="auth-card card">
        <h1>Every repair, from counter to pickup.</h1>
        <p class="muted">CSMS keeps customers, devices and repair tickets in one place so your technicians always know what's next.</p>
        <div class="stack-actions">
            <a class="btn btn-primary btn-block" href="<?= e(url('pages/login.php')) ?>">Log in <?= icon('arrow-right') ?></a>
            <a class="btn btn-block" href="<?= e(url('pages/register.php')) ?>">Create a technician account</a>
        </div>
    </section>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
