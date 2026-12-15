<?php
declare(strict_types=1);
require_once __DIR__ . '/admin_requests.php';

/**
 * Analytics is disabled by default, including on Render.
 * Test previews retain the isolated localhost identity gate.
 * A non-test deployment requires TWO explicit enable flags and a remote DB.
 * The HTTP route also enforces database-backed administrator identity.
 * Never set either production flag until request schema, privacy and operations
 * have been approved through a separate release gate.
 */
function bdf_admin_analytics_ui_enabled(): bool {
    if (getenv('BDF_ADMIN_ANALYTICS_ENABLED') !== '1') return false;
    $url = getenv('DATABASE_URL');
    $parts = is_string($url) ? parse_url($url) : false;
    if (!is_array($parts) || empty($parts['host']) || empty($parts['path'])
        || !isset($parts['user'], $parts['pass'])) return false;

    $host = strtolower((string)$parts['host']);
    $name = ltrim((string)$parts['path'], '/');
    $port = $parts['port'] ?? 5432;
    if (getenv('BDF_LOCAL_TEST_DB') === '1') {
        return in_array($host, ['127.0.0.1', 'localhost'], true)
            && $port === 5432
            && $name === 'blood_donor_restore_test_v2';
    }
    return getenv('BDF_ANALYTICS_PRODUCTION_READY') === '1'
        && !in_array($host, ['127.0.0.1', 'localhost', '::1'], true)
        && $name !== '';
}

/**
 * Milestone 2A: read-only admin analytics.
 * Every entry point authenticates the administrator against the database.
 * No HTTP route, public access, writes, or requester-identifying fields.
 */
function bdf_analytics_require_admin(PDO $pdo, mixed $sessionId): int {
    $adminId = bdf_admin_authenticate($pdo, $sessionId);
    if ($adminId === null) {
        throw new RuntimeException('Admin authentication required.');
    }
    return $adminId;
}

/** Current status snapshot. Counts are all-time, including retained redacted requests. */
function bdf_admin_analytics_summary(PDO $pdo, mixed $sessionId): array {
    bdf_analytics_require_admin($pdo, $sessionId);
    $row = $pdo->query("SELECT
        COUNT(*) AS total,
        COUNT(*) FILTER (WHERE status='pending') AS pending,
        COUNT(*) FILTER (WHERE status='approved') AS approved,
        COUNT(*) FILTER (WHERE status='fulfilled') AS fulfilled,
        COUNT(*) FILTER (WHERE status='rejected') AS rejected,
        COUNT(*) FILTER (WHERE status='expired') AS expired,
        COUNT(*) FILTER (WHERE status='cancelled') AS cancelled,
        COALESCE(SUM(units_required) FILTER (
            WHERE status IN ('pending','approved')),0) AS open_units
        FROM blood_requests")->fetch(PDO::FETCH_ASSOC);
    if (!is_array($row)) throw new RuntimeException('Analytics query failed.');
    return array_map(static fn($n): int => (int)$n, $row);
}

/**
 * Requested units by blood group, including zero-demand groups.
 * Demand includes pending and approved requests only, not fulfilled or closed.
 */
function bdf_admin_analytics_blood_groups(PDO $pdo, mixed $sessionId): array {
    bdf_analytics_require_admin($pdo, $sessionId);
    $groups = BDF_GROUPS;
    $stmt = $pdo->query("SELECT blood_group,
        COUNT(*) AS request_count,
        COALESCE(SUM(units_required),0) AS units_required
        FROM blood_requests
        WHERE status IN ('pending','approved')
        GROUP BY blood_group");
    $lookup = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $lookup[$row['blood_group']] = [
            'blood_group'=>$row['blood_group'],
            'request_count'=>(int)$row['request_count'],
            'units_required'=>(int)$row['units_required'],
        ];
    }
    $result = [];
    foreach ($groups as $group) {
        $result[] = $lookup[$group] ?? [
            'blood_group'=>$group, 'request_count'=>0, 'units_required'=>0,
        ];
    }
    return $result;
}

/**
 * Last 6 calendar months (including current month) in Asia/Kolkata.
 * UTC timestamps are grouped according to the site's local reporting calendar.
 */
function bdf_admin_analytics_monthly(PDO $pdo, mixed $sessionId): array {
    bdf_analytics_require_admin($pdo, $sessionId);
    $stmt = $pdo->query("WITH months AS (
        SELECT generate_series(
            date_trunc('month', now() AT TIME ZONE 'Asia/Kolkata') - interval '5 months',
            date_trunc('month', now() AT TIME ZONE 'Asia/Kolkata'),
            interval '1 month'
        ) AS month_start
    )
    SELECT to_char(m.month_start,'YYYY-MM') AS month,
           COUNT(r.id) AS request_count,
           COUNT(r.id) FILTER (WHERE r.status='fulfilled') AS fulfilled_count
    FROM months m
    LEFT JOIN blood_requests r
       ON (r.created_at AT TIME ZONE 'Asia/Kolkata') >= m.month_start
      AND (r.created_at AT TIME ZONE 'Asia/Kolkata') < m.month_start + interval '1 month'
    GROUP BY m.month_start
    ORDER BY m.month_start");
    return array_map(static fn(array $r): array => [
        'month'=>$r['month'],
        'request_count'=>(int)$r['request_count'],
        'fulfilled_count'=>(int)$r['fulfilled_count'],
    ], $stmt->fetchAll(PDO::FETCH_ASSOC));
}

/** Dedicated backend entry point for the future admin dashboard. */
function bdf_admin_analytics_snapshot(PDO $pdo, mixed $sessionId): array {
    bdf_analytics_require_admin($pdo, $sessionId);
    return [
        'summary'=>bdf_admin_analytics_summary($pdo, $sessionId),
        'blood_groups'=>bdf_admin_analytics_blood_groups($pdo, $sessionId),
        'monthly'=>bdf_admin_analytics_monthly($pdo, $sessionId),
    ];
}
