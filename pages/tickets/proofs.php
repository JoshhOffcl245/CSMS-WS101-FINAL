<?php
require_once __DIR__ . '/../../includes/auth.php';
require_login();

$ticketId = get_id('ticket');
$ticket = find_record('tickets', $ticketId);
if (!$ticket) {
    flash('error', 'Ticket not found.');
    redirect('pages/tickets/index.php');
}
$back = "pages/tickets/view.php?id=$ticketId#proof";

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect($back);
}
if (empty($_POST) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    flash('error', 'The upload is bigger than the server allows (' . format_bytes(min(ini_bytes('post_max_size'), ini_bytes('upload_max_filesize'))) . ' total). Upload fewer or smaller files.');
    redirect($back);
}
verify_csrf();

if (!can_work_on($ticket)) {
    log_activity('Blocked proof change on ' . $ticket['ticket_code']);
    flash('error', 'Only the assigned technician or an admin can change proof for this ticket.');
    redirect($back);
}

function add_note(int $ticketId, string $note): void
{
    db()->prepare('INSERT INTO ticket_notes (ticket_id, user_id, note) VALUES (?, ?, ?)')
        ->execute([$ticketId, current_user()['id'], $note]);
}

$action = $_POST['action'] ?? '';

if ($action === 'upload') {
    $files = uploaded_files($_FILES['proofs'] ?? []);
    $caption = mb_substr(trim((string) ($_POST['caption'] ?? '')), 0, 200);
    $stage = isset(PROOF_STAGES[$_POST['stage'] ?? '']) ? $_POST['stage'] : 'after';

    if (!$files) {
        flash('error', 'Choose at least one photo or video.');
        redirect($back);
    }
    if (count($files) > MAX_PROOFS_PER_UPLOAD) {
        flash('error', 'Upload up to ' . MAX_PROOFS_PER_UPLOAD . ' files at a time.');
        redirect($back);
    }

    $saved = [];
    $problems = [];
    foreach ($files as $file) {
        $result = upload_proof($file, $stage);
        if (!$result['ok']) {
            $problems[] = basename((string) $file['name']) . ': ' . $result['error'];
            continue;
        }
        try {
            db()->prepare('INSERT INTO ticket_proofs (ticket_id, user_id, file_name, media_type, stage, mime_type, file_size, caption)
                           VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$ticketId, current_user()['id'], $result['file_name'], $result['media_type'], $stage, $result['mime_type'], $result['file_size'], $caption ?: null]);
            $saved[] = $result['media_type'];
        } catch (PDOException $e) {
            unlink(PROOF_DIR . '/' . $result['file_name']);
            log_error('Saving proof record failed', $e);
            $problems[] = basename((string) $file['name']) . ': could not be saved.';
        }
    }

    if ($saved) {
        $counts = array_count_values($saved);
        $summary = implode(' and ', array_map(fn($type, $n) => "$n $type" . ($n > 1 ? 's' : ''), array_keys($counts), $counts));
        $label = $stage === 'before' ? 'Before-repair' : 'Proof of work';
        add_note($ticketId, "$label added: $summary." . ($caption ? " $caption" : ''));
        log_activity("Uploaded $stage proof ($summary) to {$ticket['ticket_code']}");
    }
    $message = $saved ? count($saved) . ' file(s) uploaded.' : 'Nothing was uploaded.';
    flash($problems ? 'error' : 'success', $message . ($problems ? ' Skipped — ' . implode(' ', $problems) : ''));
    redirect($back);
}

if ($action === 'delete') {
    $stmt = db()->prepare('SELECT * FROM ticket_proofs WHERE id = ? AND ticket_id = ?');
    $stmt->execute([(int) ($_POST['proof_id'] ?? 0), $ticketId]);
    $proof = $stmt->fetch();

    if (!$proof) {
        flash('error', 'That file was already removed.');
    } elseif (!is_admin() && (int) $proof['user_id'] !== current_user()['id']) {
        flash('error', 'You can only remove files you uploaded.');
    } elseif ($proof['stage'] === 'after' && in_array($ticket['status'], PROOF_REQUIRED_STATUSES, true) && proof_count($ticketId) <= 1) {
        flash('error', 'This ticket is marked ' . TICKET_STATUSES[$ticket['status']] . ', so it must keep at least one proof file.');
    } elseif ($proof['stage'] === 'before' && $proof['media_type'] === 'photo' && !in_array($ticket['status'], ['pending', 'cancelled'], true) && proof_count($ticketId, 'before') <= 1) {
        flash('error', 'This ticket is already past Pending, so it must keep at least one before-repair photo.');
    } else {
        try {
            db()->prepare('DELETE FROM ticket_proofs WHERE id = ?')->execute([$proof['id']]);
            if (is_file(PROOF_DIR . '/' . $proof['file_name'])) {
                unlink(PROOF_DIR . '/' . $proof['file_name']);
            }
            add_note($ticketId, 'Removed a ' . $proof['stage'] . '-repair ' . $proof['media_type'] . '.');
            log_activity("Removed proof #{$proof['id']} from {$ticket['ticket_code']}");
            flash('success', 'Proof file removed.');
        } catch (PDOException $e) {
            log_error('Removing proof failed', $e);
            flash('error', 'Could not remove the file. Please try again.');
        }
    }
}

redirect($back);
