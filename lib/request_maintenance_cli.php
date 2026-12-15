<?php
declare(strict_types=1);

/**
 * Isolated Milestone 1D maintenance runner.
 * CLI only. Dry-run by default; writes require --execute --confirm-local-test.
 * 90-day post-closure anonymization runs only after the local test migration is applied.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden');
}

$options = array_slice($argv, 1);
if (array_diff($options, ['--dry-run', '--execute', '--confirm-local-test', '--help'])) {
    fwrite(STDERR, "Unknown argument. Use --help.\n");
    exit(2);
}
if (in_array('--help', $options, true)) {
    echo "Usage: php lib/request_maintenance_cli.php [--dry-run | --execute --confirm-local-test]\n";
    exit(0);
}
$execute = in_array('--execute', $options, true);
if ($execute && (in_array('--dry-run', $options, true) || !in_array('--confirm-local-test', $options, true))) {
    fwrite(STDERR, "Execution requires --execute --confirm-local-test (no --dry-run).\n");
    exit(2);
}
if (!$execute && in_array('--confirm-local-test', $options, true)) {
    fwrite(STDERR, "Confirmation is only valid with --execute.\n");
    exit(2);
}

$url = getenv('DATABASE_URL');
$db = is_string($url) && $url !== '' ? parse_url($url) : false;
if (!is_array($db) || !isset($db['host'], $db['path'], $db['user'], $db['pass'])) {
    fwrite(STDERR, "DATABASE_URL is missing or invalid.\n");
    exit(2);
}
$host = $db['host'];
$name = ltrim($db['path'], '/');
$port = $db['port'] ?? 5432;

// Fail closed even for dry runs: this command must never target production.
if (!in_array($host, ['127.0.0.1', 'localhost'], true)
    || $name !== 'blood_donor_restore_test_v2'
    || getenv('BDF_LOCAL_TEST_DB') !== '1'
    || $port !== 5432) {
    fwrite(STDERR, "Refusing non-isolated database target.\n");
    exit(2);
}

require_once __DIR__ . '/database_transport.php';
require_once __DIR__ . '/request_maintenance.php';
$sslMode = bdf_database_sslmode($host, $name, getenv('BDF_LOCAL_TEST_DB'));
$dsn = "pgsql:host=$host;port=$port;dbname=$name;sslmode=$sslMode";
$stage = 'connection';
try {
    $pdo = new PDO($dsn, rawurldecode($db['user']), rawurldecode($db['pass']), [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    // Protect against deceptive connection strings and unusual PostgreSQL routing.
    $stage = 'database identity';
    $identity = $pdo->query("SELECT current_database() AS name, host(inet_server_addr()) AS address")->fetch();
    $stage = 'database identity validation';
    // PostgreSQL may report IPv4 or an equivalent IPv6 loopback address.
    // Never accept a non-loopback server merely because the connection URL
    // happens to contain localhost.
    $serverAddress = is_array($identity) ? ($identity['address'] ?? null) : null;
    $loopbackAddresses = ['127.0.0.1', '::1', '::ffff:127.0.0.1'];
    $nameOk = is_array($identity) && ($identity['name'] ?? null) === 'blood_donor_restore_test_v2';
    $addressOk = is_string($serverAddress) && in_array(strtolower($serverAddress), $loopbackAddresses, true);
    if (!$nameOk || !$addressOk) {
        // Output only booleans; never disclose credentials, DSN or unexpected DB names.
        fwrite(STDERR, "Identity checks: database=" . ($nameOk ? 'match' : 'mismatch')
            . ", address=" . ($addressOk ? 'match' : 'mismatch') . "\n");
        throw new RuntimeException('Database identity mismatch.');
    }

    if (!$execute) {
        $stage = 'dry-run counts';
        $counts = bdf_maintenance_counts($pdo);
        echo "DRY RUN — no rows changed.\n";
        echo "Overdue approved requests: " . $counts['overdue_approved'] . "\n";
        echo "Rate-limit windows older than 48 hours: " . $counts['stale_rate_windows'] . "\n";
        echo "Closed requests due for 90-day anonymization: " . $counts['retention_due'] . "\n";
        exit(0);
    }

    $stage = 'transaction start';
    $pdo->beginTransaction();
    try {
        // One atomic statement: change status and write a system-attributed event.
        // The UPDATE condition avoids duplicate events on repeated runs.
        $stage = 'expiry update';
        $result = bdf_maintenance_apply($pdo);
        $expired = $result['expired'];
        $pruned = $result['pruned'];
        $anonymized = $result['anonymized'];

        $stage = 'commit';
        $pdo->commit();
        echo "LOCAL TEST EXECUTION COMPLETE. Expired: $expired; rate windows pruned: $pruned; requests anonymized: $anonymized.\n";
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
} catch (Throwable $e) {
    // Avoid printing credentials or full connection strings.
    // Only a fixed stage label and SQLSTATE are disclosed; never show exception
    // messages, DSNs, usernames or passwords (PDO can include connection details).
    $knownStages = ['connection', 'database identity', 'database identity validation', 'dry-run counts',
        'transaction start', 'expiry update', 'rate-limit pruning', 'commit'];
    $safeStage = in_array($stage, $knownStages, true) ? $stage : 'unknown';
    $state = $e instanceof PDOException ? (string)$e->getCode() : '';
    $safeState = preg_match('/^[A-Z0-9]{5}$/D', $state) ? " (SQLSTATE $state)" : '';
    fwrite(STDERR, "Maintenance failed at $safeStage$safeState. No error details or credentials displayed.\n");
    exit(1);
}
