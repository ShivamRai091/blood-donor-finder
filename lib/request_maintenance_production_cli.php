<?php
declare(strict_types=1);

/**
 * Prepared production maintenance runner. NOT scheduled or activated.
 * CLI only; default is a read-only count. Live use requires separately
 * approved operations, environment opt-ins and exact DB identity checks.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden');
}
$args = array_slice($argv, 1);
$usage = "Usage: php lib/request_maintenance_production_cli.php [--dry-run | --execute --confirm-production]\n";
if (in_array('--help', $args, true) && count($args) === 1) {
    echo $usage;
    exit(0);
}
if (array_diff($args, ['--dry-run', '--execute', '--confirm-production'])
    || count(array_unique($args)) !== count($args)) {
    fwrite(STDERR, "Invalid arguments. " . $usage);
    exit(2);
}
$execute = in_array('--execute', $args, true);
if (($execute && (!in_array('--confirm-production', $args, true)
        || in_array('--dry-run', $args, true)))
    || (!$execute && in_array('--confirm-production', $args, true))) {
    fwrite(STDERR, "Execution requires --execute --confirm-production without --dry-run.\n");
    exit(2);
}
// This runner must NEVER silently become active because code was deployed.
if (getenv('BDF_MAINTENANCE_PRODUCTION_READY') !== '1'
    || getenv('BDF_LOCAL_TEST_DB') === '1'
    || getenv('BDF_CI_MAINTENANCE_TEST') === '1') {
    fwrite(STDERR, "Production maintenance is not explicitly authorized.\n");
    exit(2);
}
if ($execute && getenv('BDF_MAINTENANCE_WRITES_ENABLED') !== '1') {
    fwrite(STDERR, "Production maintenance writes are disabled.\n");
    exit(2);
}

$url = getenv('DATABASE_URL');
$db = is_string($url) && $url !== '' ? parse_url($url) : false;
$expectedHost = getenv('BDF_MAINTENANCE_EXPECTED_HOST');
$expectedName = getenv('BDF_MAINTENANCE_EXPECTED_DATABASE');
if (!is_array($db) || !isset($db['host'], $db['user'], $db['pass'], $db['path'])
    || !is_string($expectedHost) || !is_string($expectedName)
    || $expectedHost === '' || $expectedName === ''
    || preg_match('/^[A-Za-z0-9][A-Za-z0-9.-]{0,250}$/D', $expectedHost) !== 1
    || preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,62}$/D', $expectedName) !== 1
    || !hash_equals($expectedHost, (string)$db['host'])
    || !hash_equals($expectedName, ltrim((string)$db['path'], '/'))
    || ($db['port'] ?? 5432) !== 5432
    || in_array(strtolower((string)$db['host']),
        ['localhost','127.0.0.1','::1','bdf-ci-pg'], true)
    || in_array($expectedName, ['blood_donor_restore_test_v2','bdf_ci_requests'], true)) {
    fwrite(STDERR, "Exact remote database target configuration is missing or mismatched.\n");
    exit(2);
}
// Verify the server hostname against an explicitly installed trusted CA.
$ca = getenv('BDF_MAINTENANCE_SSL_ROOT_CERT');
if (!is_string($ca)
    || preg_match('~^/[A-Za-z0-9_./-]+$~D', $ca) !== 1
    || !is_file($ca) || !is_readable($ca)) {
    fwrite(STDERR, "Trusted PostgreSQL CA certificate is not configured.\\n");
    exit(2);
}
require_once __DIR__ . '/request_maintenance.php';

$pdo = null;
try {
    // Require TLS plus CA and hostname verification. Fail closed without trust anchor.
    $pdo = new PDO(
        'pgsql:host=' . $db['host'] . ';port=5432;dbname=' . $expectedName . ';sslmode=verify-full;sslrootcert=' . $ca,
        rawurldecode((string)$db['user']), rawurldecode((string)$db['pass']),
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
         PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
         PDO::ATTR_EMULATE_PREPARES => false]
    );
    $identity = $pdo->query(
        "SELECT current_database() AS dbname,
                (SELECT ssl FROM pg_stat_ssl WHERE pid = pg_backend_pid()) AS encrypted"
    )->fetch(PDO::FETCH_ASSOC);
    if (!is_array($identity)
        || !hash_equals($expectedName, (string)($identity['dbname'] ?? ''))
        || !in_array($identity['encrypted'] ?? null, [true,'t','1',1], true)) {
        throw new RuntimeException('Database identity / TLS check failed.');
    }
    $schema = $pdo->query("SELECT
        to_regclass('public.blood_requests') IS NOT NULL AS requests,
        to_regclass('public.blood_request_events') IS NOT NULL AS events,
        to_regclass('public.blood_request_rate_limits') IS NOT NULL AS limits,
        EXISTS (SELECT 1 FROM information_schema.columns
          WHERE table_schema='public' AND table_name='blood_requests'
            AND column_name='anonymized_at') AS retention")->fetch(PDO::FETCH_ASSOC);
    if (!is_array($schema)
        || count(array_filter($schema, static fn($v): bool => in_array($v, [true,'t','1',1], true))) !== 4) {
        throw new RuntimeException('Required request and retention schema is absent.');
    }

    $pdo->beginTransaction();
    try {
        // One maintenance operator at a time; do not accidentally race jobs.
        $lock = $pdo->query('SELECT pg_try_advisory_xact_lock(829131, 20261117)')->fetchColumn();
        if (!in_array($lock, [true,'t','1',1], true)) {
            throw new RuntimeException('Another maintenance transaction holds the lock.');
        }
        $before = bdf_maintenance_counts($pdo);
        echo "Eligible overdue approved: {$before['overdue_approved']}\n";
        echo "Eligible stale rate windows: {$before['stale_rate_windows']}\n";
        echo "Eligible 90-day redactions: {$before['retention_due']}\n";
        if ($execute) {
            $result = bdf_maintenance_apply($pdo);
            $pdo->commit();
            echo "EXECUTION SUCCEEDED: expired={$result['expired']}, pruned={$result['pruned']}, anonymized={$result['anonymized']}\n";
        } else {
            $pdo->rollBack();
            echo "DRY RUN COMPLETE: no changes committed.\n";
        }
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
} catch (Throwable $error) {
    if ($pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
    // Never log DSNs, exception messages, contact data or connection secrets.
    fwrite(STDERR, "Production maintenance refused or failed; no secret details disclosed.\n");
    exit(1);
}
