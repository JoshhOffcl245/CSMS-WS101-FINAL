<?php
// Checks chk_tickets_cost and chk_tickets_due on a throwaway copy of the database.
// 1) Create a scratch database, e.g. csms_ws101_test, and import database/csms_ws101.sql into it
//    (or a dump of your data, then database/migrations/2026_12_12_ticket_check_constraints.sql).
// 2) Run: C:\xampp\php\php.exe tests/db_constraint_test.php csms_ws101_test
// Every write runs inside a transaction that is rolled back. Uses the local XAMPP root account.
if (PHP_SAPI !== 'cli') {
    exit;
}
$dbName = $argv[1] ?? '';
// Only a database named *_test, so this can never run against the real or hosted database.
if (!preg_match('/^\w+_test$/', $dbName)) {
    fwrite(STDERR, "usage: php tests/db_constraint_test.php <scratch database ending in _test>\n");
    exit(2);
}
$pdo = new PDO("mysql:host=127.0.0.1;port=3306;dbname=$dbName;charset=utf8mb4", 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

$failed = 0;
function check(string $name, bool $ok, string $detail = ''): void
{
    global $failed;
    if (!$ok) {
        $failed++;
    }
    echo ($ok ? 'PASS ' : 'FAIL ') . $name . ($detail !== '' ? "  [$detail]" : '') . PHP_EOL;
}
function attempt(PDO $pdo, string $sql, array $params): array
{
    $pdo->beginTransaction();
    try {
        $pdo->prepare($sql)->execute($params);
        $pdo->rollBack();
        return [true, 'accepted'];
    } catch (PDOException $e) {
        $pdo->rollBack();
        return [false, $e->errorInfo[1] . ' ' . $e->errorInfo[2]];
    }
}

$checks = $pdo->query("SELECT CONSTRAINT_NAME, CHECK_CLAUSE FROM information_schema.CHECK_CONSTRAINTS
                       WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'tickets'")->fetchAll(PDO::FETCH_KEY_PAIR);
check('chk_tickets_cost exists', isset($checks['chk_tickets_cost']), $checks['chk_tickets_cost'] ?? '');
check('chk_tickets_due exists', isset($checks['chk_tickets_due']), $checks['chk_tickets_due'] ?? '');
check('exactly two CHECK constraints on tickets', count($checks) === 2, (string) count($checks));

$id = (int) $pdo->query('SELECT MIN(id) FROM tickets')->fetchColumn();
$row = $pdo->query("SELECT device_id, service_id FROM tickets WHERE id = $id")->fetch(PDO::FETCH_ASSOC);

foreach (['0' => true, '100' => true, '1500.50' => true, '-1' => false, '-500' => false] as $cost => $accept) {
    [$ok, $msg] = attempt($pdo, 'UPDATE tickets SET total_cost = ? WHERE id = ?', [$cost, $id]);
    check("UPDATE total_cost = $cost " . ($accept ? 'accepted' : 'rejected'), $ok === $accept, $msg);
}

// total_cost is NOT NULL: strict sql_mode rejects NULL; XAMPP's non-strict default stores 0.00 with a warning.
$strict = str_contains((string) $pdo->query('SELECT @@SESSION.sql_mode')->fetchColumn(), 'STRICT');
$pdo->beginTransaction();
try {
    $pdo->prepare('UPDATE tickets SET total_cost = NULL WHERE id = ?')->execute([$id]);
    $stored = $pdo->query("SELECT total_cost FROM tickets WHERE id = $id")->fetchColumn();
    $detail = "accepted, stored as $stored";
} catch (PDOException $e) {
    $stored = 'error';
    $detail = $e->errorInfo[1] . ' ' . $e->errorInfo[2];
}
$pdo->rollBack();
check('UPDATE total_cost = NULL never stores NULL (' . ($strict ? 'strict: rejected' : 'non-strict: becomes 0.00') . ')',
    $strict ? $stored === 'error' : $stored === '0.00', $detail);

foreach ([['2026-12-01', '2026-12-01', true], ['2026-12-01', '2026-12-05', true], ['2026-12-01', '2026-11-30', false], ['2026-12-01', null, true]] as [$received, $due, $accept]) {
    [$ok, $msg] = attempt($pdo, 'UPDATE tickets SET date_received = ?, due_date = ? WHERE id = ?', [$received, $due, $id]);
    check("UPDATE received $received due " . ($due ?? 'NULL') . ' ' . ($accept ? 'accepted' : 'rejected'), $ok === $accept, $msg);
}

$insert = 'INSERT INTO tickets (ticket_code, device_id, service_id, issue_description, total_cost, date_received, due_date) VALUES (?, ?, ?, ?, ?, ?, ?)';
foreach ([['-1', '2026-12-01', null, false], ['0', '2026-12-01', '2026-12-01', true], ['250', '2026-12-01', '2026-11-30', false]] as [$cost, $received, $due, $accept]) {
    [$ok, $msg] = attempt($pdo, $insert, ['CHK-TEST', $row['device_id'], $row['service_id'], 'Constraint test row', $cost, $received, $due]);
    check("INSERT cost $cost received $received due " . ($due ?? 'NULL') . ' ' . ($accept ? 'accepted' : 'rejected'), $ok === $accept, $msg);
}
check('no test row left behind', (int) $pdo->query("SELECT COUNT(*) FROM tickets WHERE ticket_code = 'CHK-TEST'")->fetchColumn() === 0);

echo PHP_EOL . ($failed ? "$failed check(s) failed" : 'All checks passed') . PHP_EOL;
exit($failed ? 1 : 0);
