<?php $toastIcons = ['success' => 'check-circle', 'error' => 'alert', 'info' => 'info']; ?>
    <footer class="site-foot">
        <span>CSMS · Computer Service Management System</span>
        <span>WS101 &copy; <?= date('Y') ?></span>
    </footer>
</main>
<?php if (current_user()): ?>
    </div>
</div>
<?php endif; ?>

<div class="toast-region" aria-live="polite" aria-atomic="false">
    <?php if (!empty($flash)): ?>
        <div class="toast toast-<?= e($flash['type']) ?>" role="<?= $flash['type'] === 'error' ? 'alert' : 'status' ?>" data-toast>
            <?= icon($toastIcons[$flash['type']] ?? 'info') ?>
            <p><?= e($flash['message']) ?></p>
        </div>
    <?php endif; ?>
</div>

<script src="<?= e(url('assets/js/app.js')) . '?v=' . filemtime(ROOT_PATH . '/assets/js/app.js') ?>"></script>
</body>
</html>
