<?php
require_once __DIR__ . '/../../includes/auth.php';
require_login();

$id = get_id();
$errors = [];
$update = ['status' => '', 'note' => ''];

function load_ticket(int $id): ?array
{
    $stmt = db()->prepare('SELECT t.*, d.device_type, d.brand, d.model, d.serial_number,
                                  c.id AS customer_id, c.full_name AS customer_name, c.phone, c.email,
                                  s.service_name, u.full_name AS technician_name, ab.full_name AS archived_by_name
                           FROM tickets t
                           INNER JOIN devices d   ON d.id = t.device_id
                           INNER JOIN customers c ON c.id = d.customer_id
                           INNER JOIN services s  ON s.id = t.service_id
                           LEFT JOIN users u      ON u.id = t.technician_id
                           LEFT JOIN users ab     ON ab.id = t.archived_by
                           WHERE t.id = ?');
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

$ticket = $id ? load_ticket($id) : null;
if (!$ticket) {
    flash('error', 'Ticket not found.');
    redirect('pages/tickets/index.php');
}
$update['status'] = $ticket['status'];
$canWork = can_work_on($ticket);
$archived = $ticket['archived_at'] !== null;

// Archived tickets are read-only: no claim, reassignment or status change until an admin restores them.
if ($archived && $_SERVER['REQUEST_METHOD'] === 'POST') {
    log_activity('Blocked change on archived ticket ' . $ticket['ticket_code']);
    flash('error', 'This ticket is archived. An admin must restore it before it can be changed.');
    redirect("pages/tickets/view.php?id=$id");
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'claim') {
    verify_csrf();
    if ($ticket['technician_id'] !== null || is_admin()) {
        flash('error', 'This ticket is already assigned.');
    } else {
        try {
            db()->prepare('UPDATE tickets SET technician_id = ? WHERE id = ? AND technician_id IS NULL')->execute([current_user()['id'], $id]);
            db()->prepare('INSERT INTO ticket_notes (ticket_id, user_id, note) VALUES (?, ?, ?)')
                ->execute([$id, current_user()['id'], 'Took this job.']);
            log_activity('Claimed ticket ' . $ticket['ticket_code']);
            flash('success', 'The ticket is now assigned to you.');
        } catch (PDOException $e) {
            log_error('Claiming ticket failed', $e);
            flash('error', 'Could not assign the ticket to you. Please try again.');
        }
    }
    redirect("pages/tickets/view.php?id=$id");
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'assign') {
    verify_csrf();
    if (!is_admin()) {
        log_activity('Blocked reassignment of ' . $ticket['ticket_code']);
        flash('error', 'Only an admin can reassign tickets.');
        redirect("pages/tickets/view.php?id=$id");
    }
    $newTech = (int) ($_POST['technician_id'] ?? 0);
    try {
        $techName = null;
        if ($newTech > 0) {
            $stmt = db()->prepare("SELECT full_name FROM users WHERE id = ? AND role = 'technician' AND is_active = 1");
            $stmt->execute([$newTech]);
            $techName = $stmt->fetchColumn() ?: null;
        }
        if ($newTech > 0 && $techName === null) {
            flash('error', 'Choose an active technician.');
        } elseif ($newTech === (int) $ticket['technician_id']) {
            flash('info', 'No change: the ticket already has that assignment.');
        } else {
            db()->prepare('UPDATE tickets SET technician_id = ? WHERE id = ?')->execute([$newTech ?: null, $id]);
            db()->prepare('INSERT INTO ticket_notes (ticket_id, user_id, note) VALUES (?, ?, ?)')
                ->execute([$id, current_user()['id'], $techName ? "Assigned to $techName." : 'Technician removed. Ticket is unassigned.']);
            log_activity('Reassigned ticket ' . $ticket['ticket_code'] . ' to ' . ($techName ?? 'nobody'));
            flash('success', $techName ? "Ticket assigned to $techName." : 'Ticket is now unassigned.');
        }
    } catch (PDOException $e) {
        log_error('Reassigning ticket failed', $e);
        flash('error', 'Could not change the technician. Please try again.');
    }
    redirect("pages/tickets/view.php?id=$id");
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    if (!$canWork) {
        log_activity('Blocked update on ' . $ticket['ticket_code']);
        flash('error', 'Only the assigned technician or an admin can update this ticket.');
        redirect("pages/tickets/view.php?id=$id");
    }
    $update = clean_input($_POST, ['status', 'note']);
    $errors = validate($update, [
        'status' => ['required', 'in:' . implode(',', array_keys(TICKET_STATUSES))],
        'note'   => ['max:500'],
    ]);
    $statusChanged = $update['status'] !== $ticket['status'];
    if (!$errors && !$statusChanged && $update['note'] === '') {
        $errors['note'] = 'Write a note or choose a new status.';
    }
    // A ticket cannot become Ready for Pickup or Released until proof of the finished work is uploaded.
    if (!$errors && $statusChanged && in_array($update['status'], PROOF_REQUIRED_STATUSES, true) && proof_count($id) === 0) {
        $errors['status'] = 'Upload at least one photo or video of the finished work before marking it ' . TICKET_STATUSES[$update['status']] . '.';
    }
    // Checked against saved ticket_proofs rows, so the form's default "Before repair" choice is not enough.
    if (!$errors && needs_before_photo($ticket['status'], $update['status']) && proof_count($id, 'before') === 0) {
        $errors['status'] = 'Upload a before-repair photo of the device before marking it ' . TICKET_STATUSES[$update['status']] . '.';
    }
    if (!$errors && $update['status'] === 'cancelled' && $statusChanged && $update['note'] === '') {
        $errors['note'] = 'Give a reason when cancelling a ticket.';
    }

    if (!$errors) {
        $note = $update['note'];
        if ($statusChanged) {
            $note = trim('Status changed: ' . TICKET_STATUSES[$ticket['status']] . ' → ' . TICKET_STATUSES[$update['status']] . '. ' . $note);
        }

        $pdo = db();
        try {
            // Transaction: the status change and its log note are saved together, or neither is saved.
            $pdo->beginTransaction();
            if ($statusChanged) {
                $pdo->prepare("UPDATE tickets SET status = ?, released_at = IF(? = 'released', NOW(), NULL) WHERE id = ?")
                    ->execute([$update['status'], $update['status'], $id]);
            }
            $pdo->prepare('INSERT INTO ticket_notes (ticket_id, user_id, note) VALUES (?, ?, ?)')
                ->execute([$id, current_user()['id'], $note]);
            $pdo->commit();

            log_activity('Updated ticket ' . $ticket['ticket_code'] . ($statusChanged ? ' to ' . $update['status'] : ' (note)'));
            flash('success', 'Update saved.');
            redirect("pages/tickets/view.php?id=$id");
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            log_error('Saving ticket update failed', $e);
            $errors['form'] = 'Could not save the update. Please try again.';
        }
    }
}

$notes = [];
try {
    $stmt = db()->prepare('SELECT n.note, n.created_at, u.full_name
                           FROM ticket_notes n LEFT JOIN users u ON u.id = n.user_id
                           WHERE n.ticket_id = ? ORDER BY n.created_at DESC, n.id DESC');
    $stmt->execute([$id]);
    $notes = $stmt->fetchAll();
} catch (PDOException $e) {
    log_error('Loading ticket notes failed', $e);
}

$proofs = [];
try {
    $stmt = db()->prepare('SELECT p.*, u.full_name FROM ticket_proofs p LEFT JOIN users u ON u.id = p.user_id
                           WHERE p.ticket_id = ? ORDER BY p.created_at DESC, p.id DESC');
    $stmt->execute([$id]);
    $proofs = $stmt->fetchAll();
} catch (PDOException $e) {
    log_error('Loading ticket proofs failed', $e);
}
$afterCount = count(array_filter($proofs, fn($p) => $p['stage'] === 'after'));
$beforeCount = count(array_filter($proofs, fn($p) => $p['stage'] === 'before' && $p['media_type'] === 'photo'));
$needsProof = !$afterCount && !in_array($ticket['status'], ['released', 'cancelled'], true);
$needsBefore = !$beforeCount && $ticket['status'] === 'pending';
// The badge names the photo the next step needs, so a Pending ticket is not told it lacks an after photo.
if ($afterCount) {
    $proofBadge = [true, $afterCount . ' after-repair file(s)'];
} elseif (in_array($ticket['status'], ['in_repair', 'ready'], true)) {
    $proofBadge = [false, 'After photo required'];
} elseif ($needsBefore) {
    $proofBadge = [false, 'Before photo required'];
} elseif ($beforeCount) {
    $proofBadge = [true, $beforeCount . ' before-repair photo(s)'];
} else {
    $proofBadge = null;
}
$nextStatus = next_status($ticket['status']);
$nextNeedsBefore = $nextStatus !== null && needs_before_photo($ticket['status'], $nextStatus) && !$beforeCount;
$nextBlocked = $nextNeedsBefore || ($nextStatus !== null && in_array($nextStatus, PROOF_REQUIRED_STATUSES, true) && !$afterCount);
$defaultStage = in_array($ticket['status'], ['pending', 'diagnosing'], true) ? 'before' : 'after';
$flowIndex = array_search($ticket['status'], STATUS_FLOW, true);

$technicians = [];
if (is_admin() && !$archived) {
    try {
        $technicians = db()->query("SELECT id, full_name FROM users WHERE role = 'technician' AND is_active = 1 ORDER BY full_name")->fetchAll(PDO::FETCH_KEY_PAIR);
    } catch (PDOException $e) {
        log_error('Loading technicians failed', $e);
    }
}

$pageTitle = $ticket['ticket_code'];
$activeNav = 'tickets';
require __DIR__ . '/../../includes/header.php';
?>
<div class="page-head">
    <div>
        <p class="eyebrow"><a href="index.php">Tickets</a> <?= icon('chevron-right') ?> Details</p>
        <h1><?= e($ticket['ticket_code']) ?></h1>
        <p class="muted"><?= e($ticket['customer_name']) ?> · <?= e($ticket['brand'] . ' ' . $ticket['model']) ?> · Received <?= format_date($ticket['date_received']) ?></p>
    </div>
    <div class="actions no-print">
        <?php if (is_admin()): ?>
            <?= archive_button($id, $ticket['ticket_code'], $archived, false) ?>
        <?php endif; ?>
        <button type="button" class="btn" data-print><?= icon('printer') ?>Print job slip</button>
        <?php if ($canWork): ?><a class="btn" href="form.php?id=<?= $id ?>"><?= icon('pencil') ?>Edit ticket</a><?php endif; ?>
    </div>
</div>

<div class="print-only print-head">
    <strong>CSMS · Computer Service Desk</strong>
    <span>Job order · printed <?= date('M j, Y g:i A') ?></span>
</div>

<?php if ($archived): ?>
    <div class="alert alert-info no-print" role="status"><strong>Archived</strong> on <?= format_date($ticket['archived_at'], 'M j, Y g:i A') ?> by <?= e($ticket['archived_by_name'] ?? 'a deleted user') ?>. This ticket is read-only<?= is_admin() ? '. Use Restore to make it active again.' : ' until an admin restores it.' ?></div>
<?php endif; ?>

<?php if ($ticket['status'] === 'cancelled'): ?>
    <div class="alert alert-error">This ticket was cancelled. See the progress log for the reason.</div>
<?php else: ?>
    <ol class="stepper card no-print" aria-label="Repair progress">
        <?php foreach (STATUS_FLOW as $i => $step): ?>
            <?php $done = $i < $flowIndex || ($i === $flowIndex && $i === count(STATUS_FLOW) - 1); ?>
            <?php $state = $done ? 'is-done' : ($i === $flowIndex ? 'is-current' : ''); ?>
            <li class="step <?= $state ?>"<?= $i === $flowIndex ? ' aria-current="step"' : '' ?>>
                <span class="step-dot"><?= $done ? icon('check') : $i + 1 ?></span>
                <span class="step-label"><?= e(TICKET_STATUSES[$step]) ?></span>
            </li>
        <?php endforeach; ?>
    </ol>
<?php endif; ?>

<div class="two-col wide-left">
    <div class="stack">
    <section class="card ticket-sheet">
        <div class="ticket-top">
            <?= status_badge($ticket['status']) ?>
            <?= priority_badge($ticket['priority']) ?>
            <?php if (is_overdue($ticket)): ?><span class="overdue">Overdue</span><?php endif; ?>
        </div>

        <h2><?= e($ticket['brand'] . ' ' . $ticket['model']) ?></h2>
        <p class="issue"><?= nl2br(e($ticket['issue_description'])) ?></p>

        <dl class="details">
            <div><dt>Customer</dt><dd><a href="<?= e(url('pages/customers/view.php?id=' . $ticket['customer_id'])) ?>"><?= e($ticket['customer_name']) ?></a></dd></div>
            <div><dt>Contact</dt><dd><?= e($ticket['phone']) ?><?= $ticket['email'] ? '<br>' . e($ticket['email']) : '' ?></dd></div>
            <div><dt>Device</dt><dd><?= e($ticket['device_type']) ?><?= $ticket['serial_number'] ? '<br><span class="mono small">S/N ' . e($ticket['serial_number']) . '</span>' : '' ?></dd></div>
            <div><dt>Service</dt><dd><?= e($ticket['service_name']) ?></dd></div>
            <div><dt>Technician</dt><dd><?= $ticket['technician_name'] ? e($ticket['technician_name']) : 'Unassigned' ?></dd></div>
            <div><dt>Total cost</dt><dd><?= format_money($ticket['total_cost']) ?></dd></div>
            <div><dt>Received</dt><dd><?= format_date($ticket['date_received']) ?></dd></div>
            <div><dt>Promised</dt><dd><?= format_date($ticket['due_date']) ?></dd></div>
            <?php if ($ticket['released_at']): ?>
                <div><dt>Released</dt><dd><?= format_date($ticket['released_at'], 'M j, Y g:i A') ?></dd></div>
            <?php endif; ?>
        </dl>
    </section>

    <section class="card proof-card no-print" id="proof">
        <div class="card-head">
            <h2>Repair photos<span class="sub">Device condition before repair and proof of the finished work</span></h2>
            <?php if ($proofBadge): ?><span class="proof-state <?= $proofBadge[0] ? 'is-ok' : 'is-missing' ?>"><?= e($proofBadge[1]) ?></span><?php endif; ?>
        </div>

        <?php if ($needsBefore && $canWork): ?>
            <div class="alert alert-info" role="status"><span><strong>Before-repair photo needed.</strong> Upload a photo of the device as it came in, with the stage set to <strong>Before repair</strong>. Videos do not count. The ticket cannot move to <strong>Diagnosing</strong> until one is saved.</span></div>
        <?php endif; ?>
        <?php if ($needsProof && $canWork): ?>
            <p class="muted small">Take a <strong>before</strong> photo when the device comes in, then add a photo or video of the finished repair. The ticket cannot be marked <strong>Ready for Pickup</strong> or <strong>Released</strong> without it.</p>
        <?php endif; ?>

        <?php if ($proofs): ?>
            <?php foreach (PROOF_STAGES as $stageKey => $stageLabel): ?>
            <?php $group = array_filter($proofs, fn($p) => $p['stage'] === $stageKey); ?>
            <?php if (!$group) continue; ?>
            <h3 class="proof-group-title"><?= e($stageLabel) ?> <span class="muted small">(<?= count($group) ?>)</span></h3>
            <div class="proof-grid">
                <?php foreach ($group as $proof): ?>
                    <?php $src = url('pages/tickets/media.php?id=' . (int) $proof['id']); ?>
                    <figure class="proof">
                        <?php if ($proof['media_type'] === 'video'): ?>
                            <video src="<?= e($src) ?>" controls preload="metadata" playsinline></video>
                        <?php else: ?>
                            <a href="<?= e($src) ?>" target="_blank" rel="noopener"><img src="<?= e($src) ?>" alt="<?= e($stageLabel) ?> photo for <?= e($ticket['ticket_code']) ?>" loading="lazy"></a>
                        <?php endif; ?>
                        <figcaption>
                            <span class="proof-kind"><?= icon($proof['media_type'] === 'video' ? 'play' : 'camera') ?><?= e(ucfirst($proof['media_type'])) ?> · <?= format_bytes((int) $proof['file_size']) ?></span>
                            <?php if ($proof['caption']): ?><span><?= e($proof['caption']) ?></span><?php endif; ?>
                            <small class="muted"><?= e($proof['full_name'] ?? 'Deleted user') ?> · <?= format_date($proof['created_at'], 'M j, g:i A') ?></small>
                            <?php if ($canWork && (is_admin() || (int) $proof['user_id'] === current_user()['id'])): ?>
                                <form method="post" action="proofs.php?ticket=<?= $id ?>" class="inline" data-confirm="Remove this proof file? This cannot be undone." data-confirm-action="Remove">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="proof_id" value="<?= (int) $proof['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-danger-ghost"><?= icon('trash') ?>Remove</button>
                                </form>
                            <?php endif; ?>
                        </figcaption>
                    </figure>
                <?php endforeach; ?>
            </div>
            <?php endforeach; ?>
        <?php elseif (!$canWork): ?>
            <?= empty_state('camera', 'No photos uploaded yet', 'The assigned technician adds before and after photos or videos.') ?>
        <?php endif; ?>

        <?php if ($canWork): ?>
            <form method="post" action="proofs.php?ticket=<?= $id ?>" enctype="multipart/form-data" class="proof-upload" data-proof-form>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="upload">
                <div class="drop-zone">
                    <?= icon('upload') ?>
                    <input type="file" name="proofs[]" accept="image/jpeg,image/png,image/webp,video/mp4,video/webm,video/quicktime" multiple required data-max-files="<?= MAX_PROOFS_PER_UPLOAD ?>">
                    <span class="drop-zone-row">
                        <strong>Take or choose photos / videos</strong>
                        <span class="drop-files" data-file-list></span>
                    </span>
                    <small>Photos up to <?= format_bytes(proof_size_limit('photo')) ?> · Videos up to <?= format_bytes(proof_size_limit('video')) ?> · <?= MAX_PROOFS_PER_UPLOAD ?> files at a time · Before repair takes photos only</small>
                </div>
                <fieldset class="field segment-field">
                    <legend>Stage</legend>
                    <?php foreach (PROOF_STAGES as $stageKey => $stageLabel): ?>
                        <label class="check"><input type="radio" name="stage" value="<?= e($stageKey) ?>" <?= $stageKey === $defaultStage ? 'checked' : '' ?>> <?= e($stageLabel) ?></label>
                    <?php endforeach; ?>
                </fieldset>
                <label class="field"><span>Caption (optional)</span>
                    <input type="text" name="caption" maxlength="200" placeholder="e.g. New screen installed, display test passed">
                </label>
                <button type="submit" class="btn btn-primary"><?= icon('camera') ?> Upload</button>
            </form>
        <?php endif; ?>
    </section>
    </div>

    <div class="stack">
    <?php if (is_admin() && !$archived): ?>
    <section class="card no-print">
        <div class="card-head"><h2>Assignment<span class="sub">Who is working on this repair</span></h2></div>
        <form method="post" class="assign-form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="assign">
            <label class="sr-only" for="assign-tech">Technician</label>
            <select id="assign-tech" name="technician_id">
                <option value="0">Unassigned</option>
                <?php foreach ($technicians as $techId => $techName): ?>
                    <option value="<?= (int) $techId ?>" <?= (int) $ticket['technician_id'] === (int) $techId ? 'selected' : '' ?>><?= e($techName) ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="btn">Assign</button>
        </form>
    </section>
    <?php endif; ?>

    <section class="card no-print">
        <div class="card-head"><h2>Add update<span class="sub">Change status or leave a note</span></h2></div>
        <?php if ($canWork && $nextStatus !== null): ?>
            <div class="next-step no-print">
                <?php if ($nextBlocked): ?>
                    <p><?= icon('camera') ?><span>Upload <?= $nextNeedsBefore ? 'a before-repair' : 'an after-repair' ?> photo before marking it <strong><?= e(TICKET_STATUSES[$nextStatus]) ?></strong>.</span></p>
                    <a class="btn btn-block" href="#proof"><?= icon('upload') ?>Go to proof upload</a>
                <?php else: ?>
                    <form method="post"<?= $nextStatus === 'released' ? ' data-confirm="Mark ' . e($ticket['ticket_code']) . ' as Released? Do this once the customer has picked up the device. Technicians can no longer change released tickets." data-confirm-action="Mark as Released" data-confirm-tone="neutral"' : '' ?>>
                        <?= csrf_field() ?>
                        <input type="hidden" name="status" value="<?= e($nextStatus) ?>">
                        <input type="hidden" name="note" value="">
                        <button type="submit" class="btn btn-primary btn-block"><?= icon('arrow-right') ?>Mark as <?= e(TICKET_STATUSES[$nextStatus]) ?></button>
                    </form>
                <?php endif; ?>
                <span class="divider-text">or post a detailed update</span>
            </div>
        <?php endif; ?>
        <?php if ($canWork): ?>
            <form method="post" novalidate class="form-stack no-print">
                <?= csrf_field() ?>
                <?php if (!empty($errors['form'])): ?><div class="alert alert-error"><?= e($errors['form']) ?></div><?php endif; ?>
                <?= form_select('status', 'Status', TICKET_STATUSES, $update, $errors) ?>
                <?= form_textarea('note', 'Note (required when cancelling)', $update, $errors, 'maxlength="500" rows="3" placeholder="e.g. Replaced RAM, running stress test"') ?>
                <button type="submit" class="btn btn-block"><?= icon('check') ?>Save update</button>
            </form>
        <?php else: ?>
            <div class="locked-note no-print">
                <?= icon('lock') ?>
                <?php if ($archived): ?>
                    <p>This ticket is <strong>archived</strong> and locked.</p>
                <?php elseif (in_array($ticket['status'], ['released', 'cancelled'], true)): ?>
                    <p>This ticket is <strong><?= e(TICKET_STATUSES[$ticket['status']]) ?></strong> and locked. Only an admin can change it.</p>
                <?php elseif ($ticket['technician_id'] === null): ?>
                    <p>This ticket has no technician yet. Take the job to start working on it.</p>
                    <form method="post">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="claim">
                        <button type="submit" class="btn btn-primary btn-block">Assign to me</button>
                    </form>
                <?php else: ?>
                    <p>Assigned to <strong><?= e($ticket['technician_name']) ?></strong>. Only they or an admin can update it.</p>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <h3 class="log-title">Progress log</h3>
        <?php if (!$notes): ?>
            <?= empty_state('clock', 'No updates yet', 'Status changes and notes will appear here.') ?>
        <?php else: ?>
            <ol class="timeline">
                <?php foreach ($notes as $note): ?>
                    <li>
                        <p><?= e($note['note']) ?></p>
                        <small class="muted"><?= e($note['full_name'] ?? 'Deleted user') ?> · <?= format_date($note['created_at'], 'M j, g:i A') ?></small>
                    </li>
                <?php endforeach; ?>
            </ol>
        <?php endif; ?>
    </section>
    </div>
</div>

<div class="print-only print-sign">
    <span>Customer signature</span>
    <span>Technician signature</span>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
