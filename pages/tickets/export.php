<?php
require_once __DIR__ . '/../../includes/auth.php';
require_admin();

$filters = clean_input($_GET, ['q', 'status', 'priority', 'mine']);
[$whereSql, $params] = ticket_filters($filters, current_user());

try {
    $stmt = db()->prepare(ticket_list_sql() . $whereSql . TICKET_ORDER);
    $stmt->execute($params);
    $tickets = $stmt->fetchAll();
} catch (PDOException $e) {
    log_error('CSV export failed', $e);
    flash('error', 'The report could not be exported. Please try again.');
    redirect('pages/tickets/index.php');
}

// File handling: stream a CSV download built from the same filters as the ticket list.
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="csms_tickets_' . date('Ymd_His') . '.csv"');

$out = fopen('php://output', 'w');
// UTF-8 byte order mark so Excel shows the peso sign and accented names correctly.
fwrite($out, "\xEF\xBB\xBF");
fputcsv($out, ['Ticket', 'Customer', 'Phone', 'Device', 'Service', 'Technician', 'Status', 'Priority', 'Received', 'Due', 'Total Cost'], ',', '"', '');

foreach ($tickets as $t) {
    fputcsv($out, [
        $t['ticket_code'], $t['customer_name'], $t['customer_phone'],
        "{$t['device_type']} - {$t['brand']} {$t['model']}", $t['service_name'],
        $t['technician_name'] ?? 'Unassigned', TICKET_STATUSES[$t['status']], PRIORITIES[$t['priority']],
        $t['date_received'], $t['due_date'] ?? '', $t['total_cost'],
    ], ',', '"', '');
}
fclose($out);

log_activity('Exported ' . count($tickets) . ' tickets to CSV');
exit;
