<?php
// Central configuration and the single database connection used by the whole app.
// Values come from config/local.php if it exists (online hosting), otherwise the XAMPP defaults below.
function config_value(string $key, string $default): string
{
    static $local = null;
    // local.php holds the online hosting settings, so skip it when running on XAMPP
    $isLocalhost = in_array(strtolower(explode(':', $_SERVER['HTTP_HOST'] ?? '')[0]), ['localhost', '127.0.0.1'], true);
    $local ??= !$isLocalhost && is_file(__DIR__ . '/local.php') ? (array) require __DIR__ . '/local.php' : [];
    if (isset($local[$key])) {
        return (string) $local[$key];
    }
    $env = getenv($key);
    return $env !== false ? $env : $default;
}

function detect_base_url(): string
{
    $docRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '';
    $appRoot = realpath(dirname(__DIR__)) ?: '';
    if ($docRoot === '' || !str_starts_with(strtolower($appRoot), strtolower($docRoot))) {
        return '/csms_ws101';
    }
    return rtrim(str_replace('\\', '/', substr($appRoot, strlen($docRoot))), '/');
}

define('DB_HOST', config_value('DB_HOST', 'localhost'));
define('DB_PORT', config_value('DB_PORT', '3306'));
define('DB_NAME', config_value('DB_NAME', 'csms_ws101_db'));
define('DB_USER', config_value('DB_USER', 'root'));
define('DB_PASS', config_value('DB_PASS', ''));

define('APP_NAME', 'CSMS');
define('BASE_URL', rtrim(config_value('APP_BASE_URL', detect_base_url()), '/'));
define('COOKIE_PATH', BASE_URL === '' ? '/' : BASE_URL);
define('FORCE_HTTPS', config_value('FORCE_HTTPS', '0') === '1');
define('IS_HTTPS', ($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
define('ROOT_PATH', dirname(__DIR__));
define('LOG_DIR', ROOT_PATH . '/logs');
define('UPLOAD_DIR', ROOT_PATH . '/uploads');
define('PROOF_DIR', UPLOAD_DIR . '/proofs');
define('MAX_UPLOAD_BYTES', 2 * 1024 * 1024);
define('MAX_PHOTO_BYTES', 5 * 1024 * 1024);
define('MAX_VIDEO_BYTES', 25 * 1024 * 1024);
define('SESSION_IDLE_SECONDS', 30 * 60);
define('LOGIN_MAX_ATTEMPTS', 5);
define('LOGIN_LOCK_MINUTES', 15);

date_default_timezone_set('Asia/Manila');

// Returns one shared PDO connection. Errors throw exceptions, results come back as associative arrays,
// and real prepared statements are used (EMULATE_PREPARES off).
function db(): PDO
{
    static $pdo = null;

    if ($pdo === null) {
        try {
            $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4';
            $pdo = new PDO($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
            $pdo->exec("SET time_zone = '+08:00'");
        } catch (PDOException $e) {
            log_error('Database connection failed', $e);
            show_error_page('We cannot reach the database right now. Make sure MySQL is running, then try again.');
        }
    }

    return $pdo;
}
