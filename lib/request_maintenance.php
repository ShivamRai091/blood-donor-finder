<?php
declare(strict_types=1);

/**
 * Maintenance SQL used by the guarded CLI runner and rollback-only tests.
 * Caller owns the database transaction and must enforce target isolation.
 */
function bdf_maintenance_counts(PDO $pdo): array {
    $row = $pdo->query("SELECT
        (SELECT count(*) FROM blood_requests WHERE status = 'approved' AND needed_by <= now()) AS overdue_approved,
        (SELECT count(*) FROM blood_request_rate_limits WHERE window_start < now() - interval '48 hours') AS stale_rate_windows,
        (SELECT count(*) FROM blood_requests WHERE status IN ('rejected','fulfilled','expired','cancelled')
         AND closed_at <= now() - interval '90 days' AND anonymized_at IS NULL) AS retention_due")->fetch(PDO::FETCH_ASSOC);
    if (!is_array($row)) throw new RuntimeException('Maintenance count query failed.');
    return ['overdue_approved'=>(int)$row['overdue_approved'],
        'stale_rate_windows'=>(int)$row['stale_rate_windows'],
        'retention_due'=>(int)$row['retention_due']];
}

/**
 * Must run inside an existing transaction.
 * CTE status update and event insert are one SQL statement.
 */
function bdf_maintenance_apply(PDO $pdo): array {
    if (!$pdo->inTransaction()) throw new LogicException('Maintenance requires an active transaction.');
    $expired = $pdo->exec("WITH changed AS (
        UPDATE blood_requests
        SET status = 'expired', updated_at = now(), closed_at = now()
        WHERE status = 'approved' AND needed_by <= now()
        RETURNING id
    )
    INSERT INTO blood_request_events (request_id, admin_id, old_status, new_status, reason)
    SELECT id, NULL, 'approved', 'expired', 'Automatic expiry after requested deadline'
    FROM changed");
    $pruned = $pdo->exec("DELETE FROM blood_request_rate_limits
        WHERE window_start < now() - interval '48 hours'");
    // All retention mutations are in this same transaction. Preserve request IDs,
    // status history, event attribution and timestamps, but discard free text
    // in moderation reasons because it may contain personal information.
    $anonymized = $pdo->exec("WITH eligible AS (
        SELECT id FROM blood_requests
        WHERE status IN ('rejected','fulfilled','expired','cancelled')
          AND closed_at <= now() - interval '90 days'
          AND anonymized_at IS NULL
        FOR UPDATE
    ), scrub_events AS (
        UPDATE blood_request_events SET reason = NULL
        WHERE request_id IN (SELECT id FROM eligible)
        RETURNING id
    )
    UPDATE blood_requests AS r
    SET requester_name = NULL, contact_phone = NULL,
        hospital_name = NULL, city = NULL, notes = NULL,
        submission_key = NULL, anonymized_at = now(), updated_at = now()
    FROM eligible AS e WHERE r.id = e.id");
    if ($expired === false || $pruned === false || $anonymized === false)
        throw new RuntimeException('Maintenance update failed.');
    return ['expired'=>$expired, 'pruned'=>$pruned, 'anonymized'=>$anonymized];
}
