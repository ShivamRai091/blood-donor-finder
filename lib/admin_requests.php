<?php
declare(strict_types=1);
require_once __DIR__ . '/blood_requests.php';
require_once __DIR__ . '/feature_settings.php';

/**
 * Admin request pages are individual pages behind administrator login, so they
 * are available by default and can be closed from admin/feature-settings.php
 * or with BDF_ADMIN_REQUESTS_ENABLED=0.
 */
function bdf_admin_requests_enabled(): bool {
    return bdf_feature_flag('admin_requests_enabled', 'BDF_ADMIN_REQUESTS_ENABLED', true);
}

/** Parse an admin session ID strictly; never cast attacker-controlled strings. */
function bdf_admin_session_id(mixed $raw): ?int {
    if (!is_int($raw) && !is_string($raw)) return null;
    $value = (string)$raw;
    if (!preg_match('/^[1-9][0-9]{0,17}$/D', $value)) return null;
    $id = filter_var($value, FILTER_VALIDATE_INT);
    return $id !== false && $id > 0 ? $id : null;
}

function bdf_admin_allowed_actions(string $status, string $neededBy, ?DateTimeImmutable $now = null): array {
    $allowed = BDF_TRANSITIONS[$status] ?? [];
    $now ??= new DateTimeImmutable();
    if ($status === 'pending' && new DateTimeImmutable($neededBy) <= $now) {
        // An overdue pending request cannot be approved. Permit rejection or cancellation.
        $allowed = array_values(array_diff($allowed, ['approved']));
    }
    return $allowed;
}

/** Full admin identity check, not merely presence of a session key. */
function bdf_admin_authenticate(PDO $pdo, mixed $sessionId): ?int {
    $id = bdf_admin_session_id($sessionId);
    if ($id === null) return null;
    $stmt = $pdo->prepare('SELECT id FROM admins WHERE id=:id');
    $stmt->execute(['id' => $id]);
    return $stmt->fetchColumn() !== false ? $id : null;
}

/** Private queue: accessible ONLY after bdf_admin_authenticate(). */
function bdf_admin_request_queue(PDO $pdo, string $status = 'pending'): array {
    if ($status !== 'all' && !array_key_exists($status, BDF_TRANSITIONS)) {
        throw new InvalidArgumentException('Invalid filter.');
    }
    if ($status === 'all') {
        $stmt = $pdo->query('SELECT id,requester_name,blood_group,units_required,hospital_name,city,needed_by,urgency,status,created_at
            FROM blood_requests ORDER BY created_at DESC,id DESC LIMIT 100');
    } else {
        $stmt = $pdo->prepare('SELECT id,requester_name,blood_group,units_required,hospital_name,city,needed_by,urgency,status,created_at
            FROM blood_requests WHERE status=:status ORDER BY created_at DESC,id DESC LIMIT 100');
        $stmt->execute(['status' => $status]);
    }
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/** Private details and audit events. Caller must verify admin authorization first. */
function bdf_admin_request_detail(PDO $pdo, int $id): ?array {
    if ($id < 1) return null;
    $stmt = $pdo->prepare('SELECT id,requester_name,contact_phone,blood_group,units_required,hospital_name,
        city,needed_by,urgency,status,notes,created_at,updated_at,reviewed_by,reviewed_at,closed_at
        FROM blood_requests WHERE id=:id');
    $stmt->execute(['id' => $id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

function bdf_admin_request_events(PDO $pdo, int $id): array {
    if ($id < 1) return [];
    $stmt = $pdo->prepare('SELECT e.old_status,e.new_status,e.reason,e.created_at,a.username AS admin_username
        FROM blood_request_events e LEFT JOIN admins a ON a.id=e.admin_id
        WHERE e.request_id=:id ORDER BY e.created_at ASC,e.id ASC LIMIT 200');
    $stmt->execute(['id' => $id]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function bdf_moderation_input(mixed $action, mixed $reason): array {
    if (!is_string($action) || !in_array($action,['approved','rejected','fulfilled','expired','cancelled'],true)) {
        throw new InvalidArgumentException('Invalid moderation action.');
    }
    if (!is_string($reason) || strlen(trim($reason)) > 500) {
        throw new InvalidArgumentException('Reason must be at most 500 bytes.');
    }
    $reason = trim($reason);
    if (in_array($action,['rejected','cancelled'],true) && strlen($reason) < 5) {
        throw new InvalidArgumentException('Please provide a short reason for rejection or cancellation.');
    }
    return [$action, $reason === '' ? null : $reason];
}
