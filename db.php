<?php
/* Shared PostgreSQL connection, secure session and form helpers. */
ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
ini_set('log_errors', '1');

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'
            || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function csrf_token(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_verify(): bool {
    $submitted = $_POST['csrf_token'] ?? null;
    return is_string($submitted)
        && hash_equals(csrf_token(), $submitted);
}

function csrf_require(): void {
    if (!csrf_verify()) {
        http_response_code(403);
        exit('Invalid or expired form. Please reload the page and try again.');
    }
}

if (!function_exists('e')) {
    function e($text): string {
        return htmlspecialchars((string) ($text ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

$database_url = getenv('DATABASE_URL');
if (!$database_url) {
    error_log('DATABASE_URL environment variable is missing.');
    http_response_code(500);
    exit('Database configuration is missing.');
}
$db = parse_url($database_url);
if (!$db || empty($db['host']) || empty($db['path']) || !isset($db['user'], $db['pass'])) {
    error_log('Invalid PostgreSQL database URL.');
    http_response_code(500);
    exit('Invalid database configuration.');
}
$host = $db['host'];
$port = $db['port'] ?? 5432;
$name = ltrim($db['path'], '/');
$user = rawurldecode($db['user']);
$pass = rawurldecode($db['pass']);

try {
    require_once __DIR__ . '/lib/database_transport.php';
    $sslMode = bdf_database_sslmode($host, $name, getenv('BDF_LOCAL_TEST_DB'), getenv('DATABASE_SSLMODE'));
    $dsn = "pgsql:host=$host;port=$port;dbname=$name;sslmode=$sslMode";
    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
} catch (PDOException $ex) {
    error_log('PostgreSQL connection error: ' . $ex->getMessage());
    http_response_code(500);
    exit('Database connection failed. Please try again later.');
}

// A brand-new database (new host, new Postgres) gets its tables on the first
// request, so deploying never requires running SQL by hand. On an existing
// database this does nothing. A failure here is logged and the page continues.
try {
    require_once __DIR__ . '/lib/db_bootstrap.php';
    bdf_bootstrap_schema($pdo);
} catch (Throwable $schemaError) {
    error_log('Schema bootstrap skipped: ' . $schemaError->getMessage());
}
