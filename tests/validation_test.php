<?php
// Self-check for the shared validation rules. Run: C:\xampp\php\php.exe tests/validation_test.php
if (PHP_SAPI !== 'cli') {
    exit;
}
require __DIR__ . '/../includes/functions.php';

$failed = 0;
function check(string $name, bool $ok): void
{
    global $failed;
    echo ($ok ? 'PASS ' : 'FAIL ') . $name . PHP_EOL;
    $failed += $ok ? 0 : 1;
}
function field_error_for(string $value, array $rules): ?string
{
    return validate(['f' => $value], ['f' => $rules])['f'] ?? null;
}

// New customer: email
foreach (['juan.dc@email.com', 'office@hcdc.local', "o'neil+tag@sub.example.ph", 'a_b-c@my-shop.com.ph', 'X@Y.IO'] as $email) {
    check("email accepted: $email", field_error_for($email, ['email', 'max:120']) === null);
}
foreach ([
    'jun@gmail.com12332', 'jun@gmail', '@gmail.com', 'jun@', 'jun@.com', 'jun@gmail.', 'j un@gmail.com', ' jun@gmail.com x',
    'jun@@gmail.com', 'jun@gmail@x.com', '.jun@gmail.com', 'jun.@gmail.com', 'ju..n@gmail.com', 'jun@gmail..com',
    'jun@-gmail.com', 'jun@gmail-.com', 'jun@gmail.c', 'jun@gmail.c0m', 'jun(at)gmail.com', 'jun@gma_il.com', 'plainaddress',
] as $email) {
    check("email rejected: $email", field_error_for($email, ['email', 'max:120']) !== null);
}
check('extra characters after extension gives a clear message',
    str_contains((string) field_error_for('jun@gmail.com12332', ['email']), 'letters-only extension'));
check('optional email left blank is allowed', field_error_for('', ['email']) === null);

// New device: brand / model / serial number
foreach (['Acer', 'HP', '3M', 'Hewlett-Packard', 'AT&T', "Levi's", 'Lenovo Inc.'] as $v) {
    check("brand accepted: $v", field_error_for($v, ['required:Brand', 'max:50', 'brand']) === null);
}
foreach (['', '12345', '@cer', 'Acer!', 'Acer<script>', '-Acer', str_repeat('A', 51)] as $v) {
    check("brand rejected: '$v'", field_error_for($v, ['required:Brand', 'max:50', 'brand']) !== null);
}
foreach (['Aspire 5', 'ThinkPad T14 Gen 3', 'XPS 15 (9520)', 'A515-56', 'LaserJet Pro M404dn', 'MB/2021', 'ThinkPad X1', 'HP-250 G8', 'Señal 5'] as $v) {
    check("model accepted: $v", field_error_for($v, ['required:Model', 'max:80', 'model']) === null);
}
foreach (['', '  ', '-Aspire', 'Aspire@5', 'Aspire;DROP', '<b>', str_repeat('M', 81), '5000', '44444', '123456', '!!!@@@', '2021/05'] as $v) {
    check("model rejected: '$v'", field_error_for(trim($v), ['required:Model', 'max:80', 'model']) !== null);
}
foreach (['', 'SN-12345', 'C02XK1ABJGH5', '5CD1234XYZ', '55555', 'LEN-M70-1102', 'ABC12345', 'ABC-123'] as $v) {
    check("serial accepted: '$v'", field_error_for($v, ['max:80', 'serial_number']) === null);
}
foreach (['SN 12345', 'SN#123', 'SN/123', 'ñ123', str_repeat('9', 81), 'gsdgsdsfsd', 'ABCDEFG', '---'] as $v) {
    check("serial rejected: $v", field_error_for($v, ['max:80', 'serial_number']) !== null);
}
check('serial without a digit gives a clear message',
    str_contains((string) field_error_for('ABCDEFG', ['serial_number']), 'at least one digit'));
check('numbers-only model gives a clear message',
    str_contains((string) field_error_for('44444', ['model']), 'at least one letter'));

// New customer: address / new ticket: reported issue
foreach (['123 Main Street', 'Purok 2, Barangay San Isidro', 'Block 5 Lot 10', 'Matina, Davao City', 'Sto. Niño', ''] as $v) {
    check("address accepted: '$v'", field_error_for($v, ['max:255', 'has_letter']) === null);
}
foreach (['777', '123456', '!!!@@@', '#12-34', str_repeat('a', 256)] as $v) {
    check("address rejected: '$v'", field_error_for($v, ['max:255', 'has_letter']) !== null);
}
foreach (['Laptop not turning on', 'Screen displays error 404', 'Battery is not charging', 'No POST, 3 beeps'] as $v) {
    check("issue accepted: $v", field_error_for($v, ['required', 'min:5', 'max:1000', 'has_letter']) === null);
}
foreach (['', '215632', '123456', '!!!@@@', '12345 67890 !!', 'Fan'] as $v) {
    check("issue rejected: '$v'", field_error_for($v, ['required', 'min:5', 'max:1000', 'has_letter']) !== null);
}
check('numbers-only issue gives the has_letter message',
    field_error_for('215632', ['required', 'min:5', 'max:1000', 'has_letter']) === FIELD_RULES['has_letter'][0][1]);

// Before-repair photo rule: which status changes need one
foreach ([['pending', 'diagnosing'], ['pending', 'in_repair'], ['pending', 'ready'], ['in_repair', 'diagnosing'], ['released', 'diagnosing']] as [$from, $to]) {
    check("before photo needed: $from -> $to", needs_before_photo($from, $to));
}
foreach ([['pending', 'cancelled'], ['pending', 'pending'], ['diagnosing', 'diagnosing'], ['diagnosing', 'in_repair'], ['in_repair', 'ready'], ['ready', 'released']] as [$from, $to]) {
    check("before photo not needed: $from -> $to", !needs_before_photo($from, $to));
}

check('device type outside the list is rejected', field_error_for('Toaster', ['required', 'in:' . implode(',', DEVICE_TYPES)]) !== null);
check('device type from the list is accepted', field_error_for('Laptop', ['required', 'in:' . implode(',', DEVICE_TYPES)]) === null);

// New ticket: dates
foreach (['2026-12-11', '2024-02-29', '1000-01-01', '9999-12-31'] as $d) {
    check("date accepted: $d", field_error_for($d, ['required', 'date']) === null);
}
foreach (['', '2026-02-30', '2025-02-29', '2026-13-01', '2026-00-10', '2026-04-31', '11/12/2026', '2026-1-5',
    '20266-01-01', '0999-12-31', '0001-01-01', '2026-12-11x', 'today', '2026/12/11'] as $d) {
    check("date rejected: '$d'", field_error_for($d, ['required', 'date']) !== null);
}
check('optional promised date left blank is allowed', field_error_for('', ['date']) === null);

// Display codes and code search
check('code is padded to 3 digits', format_code('T-', 5) === 'T-005');
check('code past 999 is not truncated', format_code('T-', 1000) === 'T-1000');
foreach (['T-005', 't-5', '5', 'T-0005', ' 005 '] as $q) {
    check("ticket search '$q' means id 5", code_to_id($q, 'T-') === 5);
}
check('customer search C-012 means id 12', code_to_id('C-012', 'C-') === 12);
foreach (['Acer', 'D-5', 'T-', '5a', '12-3', ''] as $q) {
    check("ticket search '$q' is not a ticket code", code_to_id($q, 'T-') === 0);
}

exit($failed ? 1 : 0);
