<?php
// Reusable helpers shared by every page: output escaping, validation, form fields,
// CSRF protection, logging, file uploads and common database queries.

// Lookup arrays: database value => label shown to users.
const TICKET_STATUSES = [
    'pending'    => 'Pending',
    'diagnosing' => 'Diagnosing',
    'in_repair'  => 'In Repair',
    'ready'      => 'Ready for Pickup',
    'released'   => 'Released',
    'cancelled'  => 'Cancelled',
];

const PRIORITIES = ['low' => 'Low', 'normal' => 'Normal', 'urgent' => 'Urgent'];

const DEVICE_TYPES = ['Laptop', 'Desktop', 'Printer', 'Monitor', 'Smartphone', 'Tablet', 'Other'];

const ROLES = ['admin' => 'Admin', 'technician' => 'Technician'];

const PROOF_TYPES = [
    'image/jpeg'      => ['photo', 'jpg', 'image/jpeg'],
    'image/png'       => ['photo', 'png', 'image/png'],
    'image/webp'      => ['photo', 'webp', 'image/webp'],
    'video/mp4'       => ['video', 'mp4', 'video/mp4'],
    'video/x-m4v'     => ['video', 'mp4', 'video/mp4'],
    'video/webm'      => ['video', 'webm', 'video/webm'],
    'video/quicktime' => ['video', 'mov', 'video/quicktime'],
];

const PROOF_REQUIRED_STATUSES = ['ready', 'released'];

// Diagnosing (or skipping past it) needs a photo of the device as it came in.
function needs_before_photo(string $from, string $to): bool
{
    return $from !== $to && ($to === 'diagnosing' || ($from === 'pending' && $to !== 'cancelled'));
}

// The normal order a repair moves through; used for the progress stepper and the "next step" button.
const STATUS_FLOW = ['pending', 'diagnosing', 'in_repair', 'ready', 'released'];

const OPEN_STATUSES = ['pending', 'diagnosing', 'in_repair'];

const MAX_PROOFS_PER_UPLOAD = 5;

// Format rules shared by validate() on the server and data-rules in the browser, so both give the same message.
// Each rule is [regex, message, live]; live rules are also checked while typing, the rest on leaving the field.
const FIELD_RULES = [
    'person_name' => [
        ['^\D*$', 'Name cannot contain numbers.', true],
        ["^\\p{L}[\\p{L} .'-]*$", "Name can only use letters, spaces, hyphens (-), apostrophes (') and periods (.), starting with a letter.", true],
    ],
    'phone' => [
        ['^\d*$', 'Mobile number can only contain digits (0-9), with no letters, spaces or symbols.', true],
        ['^\d{0,11}$', 'Mobile number cannot be more than 11 digits.', true],
        ['^09\d{9}$', 'Enter an 11-digit mobile number starting with 09, like 09171234567.', false],
    ],
    // FILTER_VALIDATE_EMAIL alone accepts "jun@gmail.com12332" (a digit-ending label is valid RFC syntax), so the extension is checked here.
    'email' => [
        ['^\S*$', 'Email cannot contain spaces.', true],
        ['^[^@]+@[^@]+$', 'Email needs exactly one @ with a name before it and a domain after it, like name@example.com.', false],
        ['^[A-Za-z0-9!#$%&\'*+=?^_{|}~-]+(\.[A-Za-z0-9!#$%&\'*+=?^_{|}~-]+)*@', 'The part before @ can only use letters, numbers and . _ - +, and cannot start or end with a dot or have two dots in a row.', false],
        ['@[^@]+\.[^@]+$', 'Email needs a domain name and an extension after the @, like @gmail.com.', false],
        ['\.[A-Za-z]{2,}$', 'The email must end with a letters-only extension such as .com or .ph, with nothing after it.', false],
        ['@([A-Za-z0-9]([A-Za-z0-9-]*[A-Za-z0-9])?\.)+[A-Za-z]{2,}$', 'The domain can only use letters, numbers and hyphens, with no dots next to each other, like gmail.com.', false],
    ],
    'brand' => [
        ['^[\p{L}\p{N} .&\'+-]*$', 'Brand can only use letters, numbers, spaces and . & \' + -', true],
        ['^[\p{L}\p{N}]', 'Brand must start with a letter or number.', false],
        ['\p{L}', 'Brand must include at least one letter, like Acer or HP.', false],
    ],
    'model' => [
        ['^[\p{L}\p{N} .()\/+_#-]*$', 'Model can only use letters, numbers, spaces and . ( ) / + _ # -', true],
        ['^[\p{L}\p{N}]', 'Model must start with a letter or number.', false],
        ['\p{L}', 'Model must include at least one letter, like Aspire 5.', false],
    ],
    'serial_number' => [
        ['^\S*$', 'Serial number cannot contain spaces.', true],
        ['^[A-Za-z0-9-]*$', 'Serial number can only use letters, numbers and hyphens (-).', true],
        ['\d', 'Serial number must include at least one digit, like 55555 or LEN-M70-1102.', false],
    ],
    'has_letter' => [
        ['\p{L}', 'Use at least one letter, not only numbers or symbols.', false],
    ],
];

const PROOF_STAGES = ['before' => 'Before repair', 'after' => 'After repair'];
const PROOF_BEFORE_PHOTO_ONLY = 'Before-repair evidence must be a photo. Videos are only allowed for other supported repair stages.';

// Display-code prefix and the column that stores it, per table.
const CODE_COLUMNS = [
    'tickets'   => ['T-', 'ticket_code'],
    'customers' => ['C-', 'customer_code'],
    'devices'   => ['D-', 'device_code'],
    'services'  => ['S-', 'service_code'],
    'users'     => ['U-', 'user_code'],
];

// Open urgent tickets first, then newest received.
const TICKET_ORDER = " ORDER BY (t.priority = 'urgent' AND t.status NOT IN ('released', 'cancelled')) DESC, t.date_received DESC, t.id DESC";

// Escapes user data before it is printed in HTML, so injected tags show as text (prevents XSS).
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function url(string $path = ''): string
{
    return BASE_URL . '/' . ltrim($path, '/');
}

function redirect(string $path): never
{
    header('Location: ' . url($path));
    exit;
}

// Stores a one-time message in the session; footer.php shows it as a toast on the next page.
function flash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function get_flash(): ?array
{
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $flash;
}

function format_money(float|string|null $amount): string
{
    return '₱' . number_format((float) $amount, 2);
}

function format_date(?string $date, string $format = 'M j, Y'): string
{
    return $date ? date($format, strtotime($date)) : '—';
}

function status_badge(string $status): string
{
    return '<span class="badge badge-' . e($status) . '">' . e(TICKET_STATUSES[$status] ?? $status) . '</span>';
}

function priority_badge(string $priority): string
{
    return '<span class="priority priority-' . e($priority) . '">' . e(PRIORITIES[$priority] ?? $priority) . '</span>';
}

function is_overdue(array $ticket): bool
{
    $open = in_array($ticket['status'], OPEN_STATUSES, true);
    return $open && !empty($ticket['due_date']) && $ticket['due_date'] < date('Y-m-d');
}

function avatar(array $user, string $class = 'avatar'): string
{
    if (!empty($user['profile_photo'])) {
        return '<img class="' . e($class) . '" src="' . e(url('uploads/' . $user['profile_photo'])) . '" alt="">';
    }
    $initials = '';
    foreach (array_slice(explode(' ', trim($user['full_name'])), 0, 2) as $word) {
        $initials .= mb_strtoupper(mb_substr($word, 0, 1));
    }
    return '<span class="' . e($class) . '">' . e($initials) . '</span>';
}

function icon(string $name): string
{
    $paths = [
        'dashboard' => '<rect x="3" y="3" width="7" height="9" rx="1"/><rect x="14" y="3" width="7" height="5" rx="1"/><rect x="14" y="12" width="7" height="9" rx="1"/><rect x="3" y="16" width="7" height="5" rx="1"/>',
        'ticket'    => '<path d="M2 9a3 3 0 0 1 0 6v2a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-2a3 3 0 0 1 0-6V7a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2Z"/><path d="M13 5v2M13 11v2M13 17v2"/>',
        'users'     => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>',
        'laptop'    => '<rect x="4" y="4" width="16" height="11" rx="1.5"/><path d="M2 19h20l-2-4H4Z"/>',
        'wrench'    => '<path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76Z"/>',
        'monitor-cog' => '<path d="M12 17v4"/><path d="m14.305 7.53.923-.382"/><path d="m15.228 4.852-.923-.383"/><path d="m16.852 3.228-.383-.924"/><path d="m16.852 8.772-.383.923"/><path d="m19.148 3.228.383-.924"/><path d="m19.53 9.696-.382-.924"/><path d="m20.772 4.852.924-.383"/><path d="m20.772 7.148.924.383"/><path d="M22 13v2a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h7"/><path d="M8 21h8"/><circle cx="18" cy="6" r="3"/>',
        'shield'    => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10Z"/><path d="m9 12 2 2 4-4"/>',
        'pulse'     => '<path d="M22 12h-4l-3 9L9 3l-3 9H2"/>',
        'sun'       => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41"/>',
        'moon'      => '<path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z"/>',
        'logout'    => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/>',
        'camera'    => '<path d="M14.5 4h-5L7 7H4a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2h-3Z"/><circle cx="12" cy="13" r="3.5"/>',
        'lock'      => '<rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
        'play'      => '<path d="m7 4 13 8-13 8Z"/>',
        'plus'      => '<path d="M5 12h14M12 5v14"/>',
        'search'    => '<circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/>',
        'pencil'    => '<path d="M21.17 6.81a2.83 2.83 0 0 0-4-4L3.84 16.17a2 2 0 0 0-.5.83l-1.32 4.35a.5.5 0 0 0 .62.62l4.35-1.32a2 2 0 0 0 .83-.5Z"/><path d="m15 5 4 4"/>',
        'trash'     => '<path d="M3 6h18M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2M10 11v6M14 11v6"/>',
        'menu'      => '<path d="M4 6h16M4 12h16M4 18h16"/>',
        'x'         => '<path d="M18 6 6 18M6 6l12 12"/>',
        'check'     => '<path d="M20 6 9 17l-5-5"/>',
        'check-circle' => '<circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/>',
        'alert'     => '<path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3"/><path d="M12 9v4M12 17h.01"/>',
        'info'      => '<circle cx="12" cy="12" r="10"/><path d="M12 16v-4M12 8h.01"/>',
        'inbox'     => '<path d="M22 12h-6l-2 3h-4l-2-3H2"/><path d="M5.45 5.11 2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.45-6.89A2 2 0 0 0 16.76 4H7.24a2 2 0 0 0-1.79 1.11"/>',
        'arrow-right' => '<path d="M5 12h14M12 5l7 7-7 7"/>',
        'download'  => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M7 10l5 5 5-5M12 15V3"/>',
        'clock'     => '<circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/>',
        'cash'      => '<rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2"/><path d="M6 12h.01M18 12h.01"/>',
        'chart'     => '<path d="M3 3v18h18"/><path d="M18 17V9M13 17V5M8 17v-3"/>',
        'user-plus' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M19 8v6M22 11h-6"/>',
        'user-check' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="m16 11 2 2 4-4"/>',
        'user-x'    => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="m17 8 5 5M22 8l-5 5"/>',
        'chevron-left'  => '<path d="m15 18-6-6 6-6"/>',
        'chevron-right' => '<path d="m9 18 6-6-6-6"/>',
        'upload'    => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M17 8l-5-5-5 5M12 3v12"/>',
        'user'      => '<path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
        'printer'   => '<path d="M6 9V2h12v7M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8" rx="1"/>',
        'chevron-down' => '<path d="m6 9 6 6 6-6"/>',
        'trending-up' => '<path d="m22 7-8.5 8.5-5-5L2 17"/><path d="M16 7h6v6"/>',
        'timer'     => '<path d="M10 2h4M12 14l3-3"/><circle cx="12" cy="14" r="8"/>',
        'calendar'  => '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
        'archive'   => '<rect x="2" y="3" width="20" height="5" rx="1"/><path d="M4 8v11a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8M10 12h4"/>',
        'rotate-ccw' => '<path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/>',
        'x-circle'  => '<circle cx="12" cy="12" r="10"/><path d="m15 9-6 6M9 9l6 6"/>',
    ];
    return '<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
        . ($paths[$name] ?? '') . '</svg>';
}

function next_status(string $status): ?string
{
    $index = array_search($status, STATUS_FLOW, true);
    return $index === false ? null : (STATUS_FLOW[$index + 1] ?? null);
}

function month_series(string $from, string $to): array
{
    $series = [];
    $cursor = new DateTime(date('Y-m-01', strtotime($from)));
    $end = new DateTime(date('Y-m-01', strtotime($to)));
    while ($cursor <= $end && count($series) < 36) {
        $series[$cursor->format('Y-m')] = 0;
        $cursor->modify('+1 month');
    }
    return $series;
}

function bar_chart(array $values, callable $display, string $unit = 'ticket'): string
{
    $max = max(1, max($values ?: [0]));
    $spansYears = count(array_unique(array_map(fn($ym) => substr($ym, 0, 4), array_keys($values)))) > 1;
    $summary = [];
    $bars = '';
    foreach ($values as $ym => $value) {
        $month = strtotime("$ym-01");
        $title = date('F Y', $month) . ': ' . $display($value) . ($unit !== '' ? ' ' . $unit . ((float) $value === 1.0 ? '' : 's') : '');
        $summary[] = $title;
        $bars .= '<div class="bar-col' . ($ym === date('Y-m') ? ' is-current' : '') . '" title="' . e($title) . '">'
            . '<div class="bar-track" style="--h: ' . round($value / $max * 100) . '%">'
            . '<span class="bar-value">' . e($display($value)) . '</span><div class="bar"></div></div>'
            . '<span class="bar-label">' . date($spansYears ? "M 'y" : 'M', $month) . '</span></div>';
    }
    return '<div class="bar-chart' . (count($values) > 8 ? ' is-dense' : '') . '" role="img" aria-label="' . e(implode('; ', $summary)) . '">' . $bars . '</div>';
}

function compact_money(float $amount): string
{
    return $amount >= 1000 ? '₱' . rtrim(rtrim(number_format($amount / 1000, 1), '0'), '.') . 'k' : '₱' . number_format($amount);
}

function empty_state(string $iconName, string $title, string $text = '', string $actionHtml = ''): string
{
    return '<div class="empty-state">'
        . '<span class="empty-icon">' . icon($iconName) . '</span>'
        . '<strong>' . e($title) . '</strong>'
        . ($text !== '' ? '<p>' . e($text) . '</p>' : '')
        . $actionHtml . '</div>';
}

function current_theme(): string
{
    return ($_COOKIE['csms_theme'] ?? 'light') === 'dark' ? 'dark' : 'light';
}

function show_error_page(string $message, int $code = 500): never
{
    http_response_code($code);
    echo '<!doctype html><html lang="en" data-theme="' . current_theme() . '"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1"><title>Something went wrong</title>'
        . '<link rel="stylesheet" href="' . e(url('assets/css/style.css')) . '"></head>'
        . '<body class="error-body"><main class="card error-card"><p class="eyebrow">Error ' . $code . '</p>'
        . '<h1>Something went wrong</h1><p>' . e($message) . '</p>'
        . '<a class="btn btn-primary" href="' . e(url('index.php')) . '">Back to home</a></main></body></html>';
    exit;
}

// Copies only the expected fields from $_POST/$_GET and trims them, ignoring anything else sent.
function clean_input(array $source, array $fields): array
{
    $clean = [];
    foreach ($fields as $field) {
        $value = $source[$field] ?? '';
        $clean[$field] = is_string($value) ? trim($value) : '';
    }
    return $clean;
}

// Reads a record id from the URL; anything that is not a positive whole number becomes 0.
function get_id(string $key = 'id'): int
{
    return (int) filter_var($_GET[$key] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'default' => 0]]);
}

function is_valid_date(string $value): bool
{
    $date = DateTime::createFromFormat('Y-m-d', $value);
    // Round-trip check rejects rollover (2026-02-30 -> 03-02); the floor is MySQL DATE's supported minimum.
    return $date !== false && $date->format('Y-m-d') === $value && $value >= '1000-01-01';
}

// Server-side validation. $rules maps each field to a list like ['required', 'max:100', 'email'].
// Returns [field => message] for the first rule each field fails; an empty array means the data is valid.
function validate(array $data, array $rules): array
{
    $errors = [];

    foreach ($rules as $field => $fieldRules) {
        $value = (string) ($data[$field] ?? '');
        $label = ucfirst(str_replace(['_id', '_'], ['', ' '], $field));

        foreach ($fieldRules as $rule) {
            [$name, $param] = array_pad(explode(':', $rule, 2), 2, '');

            // Optional fields that are left blank skip the format checks.
            if ($name !== 'required' && $value === '') {
                continue;
            }

            $error = match ($name) {
                'required' => $value === '' ? ($param ?: $label) . ' is required.' : null,
                'max'      => mb_strlen($value) > (int) $param ? "$label must be $param characters or less." : null,
                'min'      => mb_strlen($value) < (int) $param ? "$label must be at least $param characters." : null,
                'email'    => format_error($value, 'email') ?? (filter_var($value, FILTER_VALIDATE_EMAIL) ? null : 'Enter a valid email address, like name@example.com.'),
                'username' => preg_match('/^[A-Za-z0-9_]{4,30}$/', $value) ? null : 'Use 4-30 letters, numbers or underscores.',
                'password' => preg_match('/^(?=.*[A-Za-z])(?=.*\d).{8,}$/', $value) ? null : 'Use at least 8 characters with letters and numbers.',
                'money'    => is_numeric($value) && $value >= 0 && $value <= 999999.99 ? null : "$label must be an amount from 0 to 999,999.99.",
                'date'     => is_valid_date($value) ? null : ($param ?: $label) . " must be a real calendar date with a 4-digit year.",
                'in'       => in_array($value, explode(',', $param), true) ? null : "Select a valid $label.",
                default    => isset(FIELD_RULES[$name]) ? format_error($value, $name) : null,
            };

            if ($error !== null) {
                $errors[$field] = $error;
                break;
            }
        }
    }

    return $errors;
}

function format_error(string $value, string $rule): ?string
{
    foreach (FIELD_RULES[$rule] as [$pattern, $message]) {
        if (preg_match("/$pattern/u", $value) !== 1) {
            return $message;
        }
    }
    return null;
}

// Hands a FIELD_RULES entry to the browser so assets/js/app.js checks the same patterns while typing.
function rules_attr(string $rule): string
{
    return 'data-rules="' . e(json_encode(FIELD_RULES[$rule], JSON_UNESCAPED_UNICODE)) . '"';
}

function field_error(array $errors, string $field): string
{
    return isset($errors[$field]) ? '<small class="field-error" id="err-' . e($field) . '">' . e($errors[$field]) . '</small>' : '';
}

function field_aria(array $errors, string $field): string
{
    return isset($errors[$field]) ? ' aria-invalid="true" aria-describedby="err-' . e($field) . '"' : '';
}

// Builds a labelled input that keeps the submitted value and shows its error message after a failed submit.
function form_input(string $name, string $label, array $data, array $errors, string $type = 'text', string $attrs = ''): string
{
    $invalid = isset($errors[$name]) ? ' is-invalid' : '';
    return '<label class="field' . $invalid . '"><span>' . e($label) . '</span>'
        . '<input type="' . e($type) . '" name="' . e($name) . '" value="' . e($data[$name] ?? '') . '" ' . $attrs . field_aria($errors, $name) . '>'
        . field_error($errors, $name) . '</label>';
}

function form_select(string $name, string $label, array $options, array $data, array $errors, string $placeholder = '', string $attrs = ''): string
{
    $invalid = isset($errors[$name]) ? ' is-invalid' : '';
    $html = '<label class="field' . $invalid . '"><span>' . e($label) . '</span><select name="' . e($name) . '" ' . $attrs . field_aria($errors, $name) . '>';
    if ($placeholder !== '') {
        $html .= '<option value="">' . e($placeholder) . '</option>';
    }
    foreach ($options as $value => $text) {
        $selected = (string) $value === (string) ($data[$name] ?? '') ? ' selected' : '';
        $html .= '<option value="' . e($value) . '"' . $selected . '>' . e($text) . '</option>';
    }
    return $html . '</select>' . field_error($errors, $name) . '</label>';
}

function form_textarea(string $name, string $label, array $data, array $errors, string $attrs = ''): string
{
    $invalid = isset($errors[$name]) ? ' is-invalid' : '';
    return '<label class="field field-wide' . $invalid . '"><span>' . e($label) . '</span>'
        . '<textarea name="' . e($name) . '" rows="4" ' . $attrs . field_aria($errors, $name) . '>' . e($data[$name] ?? '') . '</textarea>'
        . field_error($errors, $name) . '</label>';
}

// Delete is a POST form with a CSRF token; data-confirm makes app.js ask "Are you sure?" before it submits.
function delete_button(string $action, int $id, string $confirmText, bool $compact = true): string
{
    $button = $compact
        ? '<button type="submit" class="btn-icon btn-icon-danger" title="Delete" aria-label="Delete">' . icon('trash') . '</button>'
        : '<button type="submit" class="btn btn-danger-ghost">' . icon('trash') . 'Delete</button>';
    return '<form method="post" action="' . e($action) . '" class="inline" data-confirm="' . e($confirmText) . '" data-confirm-action="Delete">'
        . csrf_field() . '<input type="hidden" name="id" value="' . $id . '">' . $button . '</form>';
}

function edit_link(string $href, string $label = 'Edit'): string
{
    return '<a class="btn-icon" href="' . e($href) . '" title="' . e($label) . '" aria-label="' . e($label) . '">' . icon('pencil') . '</a>';
}

// CSRF protection: every POST form carries a random token tied to the session,
// so another website cannot submit forms on behalf of a logged-in user.
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . csrf_token() . '">';
}

function verify_csrf(): void
{
    // hash_equals compares in constant time so the token cannot be guessed by timing.
    if (!hash_equals($_SESSION['csrf_token'] ?? '', (string) ($_POST['csrf_token'] ?? ''))) {
        log_error('CSRF token mismatch on ' . ($_SERVER['REQUEST_URI'] ?? ''));
        flash('error', 'Your session expired. Please try again.');
        redirect('pages/dashboard.php');
    }
}

// Writes technical details to logs/error.log; users only ever see a friendly message.
function log_error(string $message, ?Throwable $e = null): void
{
    $detail = $e ? ' | ' . get_class($e) . ': ' . $e->getMessage() . ' in ' . basename($e->getFile()) . ':' . $e->getLine() : '';
    $line = '[' . date('Y-m-d H:i:s') . '] ' . $message . $detail . ' | ' . ($_SERVER['REQUEST_URI'] ?? 'cli') . PHP_EOL;
    file_put_contents(LOG_DIR . '/error.log', $line, FILE_APPEND | LOCK_EX);
}

// Audit trail of who did what, written to logs/activity.log and shown on the Activity Log page.
function log_activity(string $action, ?string $actor = null): void
{
    $actor ??= isset($_SESSION['user']) ? $_SESSION['user']['username'] . ' (' . $_SESSION['user']['role'] . ')' : 'guest';
    $line = '[' . date('Y-m-d H:i:s') . '] ' . $actor . ' | ' . $action . ' | ' . ($_SERVER['REMOTE_ADDR'] ?? '-') . PHP_EOL;
    file_put_contents(LOG_DIR . '/activity.log', $line, FILE_APPEND | LOCK_EX);
}

function read_log_lines(string $file, int $limit = 200): array
{
    if (!is_readable($file)) {
        return [];
    }
    $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    return array_slice(array_reverse($lines), 0, $limit);
}

// Profile photo upload. Checks the upload error code and size, confirms the file is a real image,
// then saves it under a random name so users cannot choose or overwrite file names.
function upload_image(array $file, string $prefix): array
{
    if ($file['error'] === UPLOAD_ERR_NO_FILE) {
        return ['ok' => false, 'error' => 'Please choose an image to upload.'];
    }
    if (in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || $file['size'] > MAX_UPLOAD_BYTES) {
        return ['ok' => false, 'error' => 'Image is too large. Maximum size is 2 MB.'];
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'Upload failed. Please try again.'];
    }

    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    // getimagesize reads the file contents, so a renamed .txt or .php file is rejected.
    $info = @getimagesize($file['tmp_name']);
    if ($info === false || !isset($allowed[$info['mime']])) {
        return ['ok' => false, 'error' => 'Only JPG, PNG or WEBP images are allowed.'];
    }

    $filename = $prefix . '_' . bin2hex(random_bytes(8)) . '.' . $allowed[$info['mime']];
    if (!move_uploaded_file($file['tmp_name'], UPLOAD_DIR . '/' . $filename)) {
        log_error('move_uploaded_file failed for ' . $filename);
        return ['ok' => false, 'error' => 'Upload failed. Please try again.'];
    }

    return ['ok' => true, 'filename' => $filename];
}

function ini_bytes(string $key): int
{
    $value = trim((string) ini_get($key));
    $number = (int) $value;
    $bytes = match (strtolower(substr($value, -1))) {
        'g'     => $number * 1024 ** 3,
        'm'     => $number * 1024 ** 2,
        'k'     => $number * 1024,
        default => $number,
    };
    return $bytes > 0 ? $bytes : PHP_INT_MAX;
}

function proof_size_limit(string $mediaType): int
{
    $serverLimit = min(ini_bytes('upload_max_filesize'), ini_bytes('post_max_size'));
    return min($mediaType === 'video' ? MAX_VIDEO_BYTES : MAX_PHOTO_BYTES, $serverLimit);
}

function format_bytes(int $bytes): string
{
    return $bytes >= 1024 ** 2 ? round($bytes / 1024 ** 2, 1) . ' MB' : max(1, round($bytes / 1024)) . ' KB';
}

// PHP groups multi-file uploads by attribute (name[], size[], ...); this regroups them into one array per file.
function uploaded_files(array $field): array
{
    if (!isset($field['name']) || !is_array($field['name'])) {
        return [];
    }
    $files = [];
    foreach (array_keys($field['name']) as $i) {
        $file = [];
        foreach ($field as $key => $values) {
            $file[$key] = $values[$i];
        }
        if ($file['error'] !== UPLOAD_ERR_NO_FILE) {
            $files[] = $file;
        }
    }
    return $files;
}

// Proof-of-completion upload (photo or video). The real file type is detected from its contents with finfo,
// not from the extension, and the file is stored in uploads/proofs/, which blocks direct browser access.
function upload_proof(array $file, string $stage = 'after'): array
{
    if (in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
        return ['ok' => false, 'error' => 'file is larger than the server allows.'];
    }
    if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        return ['ok' => false, 'error' => 'upload failed.'];
    }

    $detected = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    if (!isset(PROOF_TYPES[$detected])) {
        return ['ok' => false, 'error' => 'only JPG, PNG, WEBP photos or MP4, WEBM, MOV videos are allowed.'];
    }
    [$mediaType, $extension, $mime] = PROOF_TYPES[$detected];
    // Checked on the detected type before the file is moved, so a rejected video leaves no file or row behind.
    if ($stage === 'before' && $mediaType !== 'photo') {
        return ['ok' => false, 'error' => PROOF_BEFORE_PHOTO_ONLY];
    }

    $limit = proof_size_limit($mediaType);
    if ($file['size'] > $limit) {
        return ['ok' => false, 'error' => "$mediaType is too large (max " . format_bytes($limit) . ').'];
    }
    if ($mediaType === 'photo' && @getimagesize($file['tmp_name']) === false) {
        return ['ok' => false, 'error' => 'photo is damaged or not a real image.'];
    }

    if (!is_dir(PROOF_DIR) && !mkdir(PROOF_DIR, 0755, true)) {
        log_error('Could not create proof folder');
        return ['ok' => false, 'error' => 'upload failed.'];
    }
    $fileName = 'proof_' . bin2hex(random_bytes(12)) . '.' . $extension;
    if (!move_uploaded_file($file['tmp_name'], PROOF_DIR . '/' . $fileName)) {
        log_error('move_uploaded_file failed for ' . $fileName);
        return ['ok' => false, 'error' => 'upload failed.'];
    }

    return ['ok' => true, 'file_name' => $fileName, 'media_type' => $mediaType, 'mime_type' => $mime, 'file_size' => (int) $file['size']];
}

// After-repair proof may be a photo or video; the before-repair requirement counts photos only.
function proof_count(int $ticketId, string $stage = 'after'): int
{
    $stmt = db()->prepare('SELECT COUNT(*) FROM ticket_proofs WHERE ticket_id = ? AND stage = ?' . ($stage === 'before' ? " AND media_type = 'photo'" : ''));
    $stmt->execute([$ticketId, $stage]);
    return (int) $stmt->fetchColumn();
}

// Fetches one row by id. Table names cannot be bound as parameters, so only names in this list are allowed.
function find_record(string $table, int $id): ?array
{
    $allowedTables = ['users', 'customers', 'devices', 'services', 'tickets'];
    if (!in_array($table, $allowedTables, true) || $id < 1) {
        return null;
    }
    $stmt = db()->prepare("SELECT * FROM {$table} WHERE id = ?");
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

// MySQL error 1062 means a UNIQUE column (username, email, serial number...) already has this value.
function is_duplicate(PDOException $e): bool
{
    return ($e->errorInfo[1] ?? null) === 1062;
}

// Display code = prefix + id padded to 3 digits: id 5 becomes T-005, id 1000 stays T-1000 (never truncated).
function format_code(string $prefix, int $id): string
{
    return $prefix . str_pad((string) $id, 3, '0', STR_PAD_LEFT);
}

// "C-012", "c-12" and "12" all mean id 12. Returns 0 (no record has it) when the search is not a code.
function code_to_id(string $q, string $prefix): int
{
    return preg_match('/^(?:' . preg_quote($prefix, '/') . ')?0*(\d{1,9})$/i', trim($q), $m) ? (int) $m[1] : 0;
}

// The code needs the new auto-increment id, so the row is inserted first and its code set in the same transaction.
function insert_with_code(string $table, string $sql, array $params): array
{
    [$prefix, $column] = CODE_COLUMNS[$table];
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $pdo->prepare($sql)->execute($params);
        $id = (int) $pdo->lastInsertId();
        $code = format_code($prefix, $id);
        $pdo->prepare("UPDATE {$table} SET {$column} = ? WHERE id = ?")->execute([$code, $id]);
        $pdo->commit();
        return [$id, $code];
    } catch (PDOException $e) {
        $pdo->rollBack();
        throw $e;
    }
}

// Shared delete logic for every module: admin only, POST only, CSRF checked, record must exist.
// MySQL error 1451 means a foreign key still points to this row (ON DELETE RESTRICT).
function handle_delete(string $table, string $label, string $redirectTo): never
{
    require_admin();
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        redirect($redirectTo);
    }
    verify_csrf();

    $id = (int) ($_POST['id'] ?? 0);
    $record = find_record($table, $id);
    if (!$record) {
        flash('error', "$label not found or already deleted.");
        redirect($redirectTo);
    }

    try {
        db()->prepare("DELETE FROM {$table} WHERE id = ?")->execute([$id]);
        log_activity("Deleted $label " . $record[CODE_COLUMNS[$table][1]]);
        flash('success', "$label deleted.");
    } catch (PDOException $e) {
        if (($e->errorInfo[1] ?? null) === 1451) {
            flash('error', "This $label cannot be deleted because other records still use it.");
        } else {
            log_error("Deleting $label #$id failed", $e);
            flash('error', "Could not delete the $label. Please try again.");
        }
    }
    redirect($redirectTo);
}

// Base JOIN query for ticket lists: each ticket with its device, the device's customer,
// the service, and the assigned technician (LEFT JOIN because a ticket may be unassigned).
function ticket_list_sql(): string
{
    return 'SELECT t.id, t.ticket_code, t.status, t.priority, t.total_cost, t.date_received, t.due_date, t.archived_at,
                   c.id AS customer_id, c.full_name AS customer_name, c.phone AS customer_phone,
                   d.device_type, d.brand, d.model, s.service_name, u.full_name AS technician_name,
                   ab.full_name AS archived_by_name
            FROM tickets t
            INNER JOIN devices d   ON d.id = t.device_id
            INNER JOIN customers c ON c.id = d.customer_id
            INNER JOIN services s  ON s.id = t.service_id
            LEFT JOIN users u      ON u.id = t.technician_id
            LEFT JOIN users ab     ON ab.id = t.archived_by';
}

// Archive replaces delete: POST + CSRF like delete_button, and app.js asks for confirmation first.
function archive_button(int $id, string $code, bool $restore = false, bool $compact = true): string
{
    $label = $restore ? 'Restore' : 'Archive';
    $iconName = $restore ? 'rotate-ccw' : 'archive';
    $confirm = $restore
        ? "Restore ticket $code? It will show in lists, counts and reports again."
        : "Archive ticket $code? It will be hidden from lists, counts and reports. An admin can restore it later.";
    $button = $compact
        ? '<button type="submit" class="btn-icon" title="' . $label . '" aria-label="' . $label . ' ticket ' . e($code) . '">' . icon($iconName) . '</button>'
        : '<button type="submit" class="btn">' . icon($iconName) . $label . '</button>';
    return '<form method="post" action="' . e(url('pages/tickets/archive.php')) . '" class="inline" data-confirm="' . e($confirm)
        . '" data-confirm-action="' . $label . '" data-confirm-tone="neutral">' . csrf_field()
        . '<input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="action" value="' . strtolower($label) . '">'
        . $button . '</form>';
}

// Turns the search/filter inputs into a WHERE clause with ? placeholders and a matching parameter list.
// Status and priority are only used if they exist in the lookup arrays.
function ticket_filters(array $input, array $user): array
{
    $where = [];
    $params = [];

    // Archived tickets are hidden everywhere except the admin-only Archived tab.
    $where[] = !empty($input['archived']) && is_admin() ? 't.archived_at IS NOT NULL' : 't.archived_at IS NULL';

    $q = trim((string) ($input['q'] ?? ''));
    if ($q !== '') {
        $where[] = '(t.ticket_code LIKE ? OR c.full_name LIKE ? OR d.brand LIKE ? OR d.model LIKE ? OR t.id = ?)';
        array_push($params, ...array_fill(0, 4, "%$q%"));
        $params[] = code_to_id($q, 'T-');
    }
    if (isset(TICKET_STATUSES[$input['status'] ?? ''])) {
        $where[] = 't.status = ?';
        $params[] = $input['status'];
    }
    if (isset(PRIORITIES[$input['priority'] ?? ''])) {
        $where[] = 't.priority = ?';
        $params[] = $input['priority'];
    }
    if (!empty($input['mine'])) {
        $where[] = 't.technician_id = ?';
        $params[] = $user['id'];
    }

    return [' WHERE ' . implode(' AND ', $where), $params];
}
