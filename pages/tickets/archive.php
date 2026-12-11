<?php
require_once __DIR__ . '/../../includes/auth.php';
// Tickets are never hard-deleted. Archive and restore are admin only, like delete was; require_admin redirects everyone else.
require_admin();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('pages/tickets/index.php');
}
verify_csrf();

$id = (int) ($_POST['id'] ?? 0);
$restore = ($_POST['action'] ?? '') === 'restore';
$ticket = find_record('tickets', $id);
if (!$ticket) {
    flash('error', 'Ticket not found.');
    redirect('pages/tickets/index.php');
}
$code = $ticket['ticket_code'];

try {
    if ($restore) {
        $stmt = db()->prepare('UPDATE tickets SET archived_at = NULL, archived_by = NULL WHERE id = ? AND archived_at IS NOT NULL');
        $stmt->execute([$id]);
    } else {
        $stmt = db()->prepare('UPDATE tickets SET archived_at = NOW(), archived_by = ? WHERE id = ? AND archived_at IS NULL');
        $stmt->execute([current_user()['id'], $id]);
    }
    if ($stmt->rowCount() === 0) {
        flash('info', "Ticket $code is already " . ($restore ? 'active.' : 'archived.'));
    } else {
        log_activity(($restore ? 'Restored' : 'Archived') . " ticket $code");
        flash('success', "Ticket $code " . ($restore ? 'restored.' : 'archived. An admin can restore it from the Archived tab.'));
    }
} catch (PDOException $e) {
    log_error(($restore ? 'Restoring' : 'Archiving') . " ticket $code failed", $e);
    flash('error', 'Could not ' . ($restore ? 'restore' : 'archive') . ' the ticket. Please try again.');
}
redirect($restore ? "pages/tickets/view.php?id=$id" : 'pages/tickets/index.php');
