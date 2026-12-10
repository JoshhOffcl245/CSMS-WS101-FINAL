<?php
require_once __DIR__ . '/../../includes/auth.php';
handle_delete('tickets', 'Ticket', 'pages/tickets/index.php', function (int $id): array {
    $stmt = db()->prepare('SELECT file_name FROM ticket_proofs WHERE ticket_id = ?');
    $stmt->execute([$id]);
    return array_map(fn(string $name): string => PROOF_DIR . '/' . $name, $stmt->fetchAll(PDO::FETCH_COLUMN));
});
