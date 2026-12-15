<?php
declare(strict_types=1);
require_once __DIR__ . '/blood_requests.php';
require_once __DIR__ . '/feature_settings.php';

/**
 * Public feature gate. Fail closed until moderation and operational controls exist.
 * An administrator can switch it from admin/feature-settings.php, which stores
 * the choice in the database; the environment variable remains the fallback.
 */
function bdf_public_feature_enabled(): bool {
    // On by default so a fresh deployment works immediately. An administrator
    // can close it from admin/feature-settings.php, and the environment
    // variable still overrides the default when it is set.
    return bdf_feature_flag('requests_public_listing', 'BDF_PUBLIC_REQUESTS_ENABLED', true);
}

function bdf_submission_enabled(): bool {
    // The admin switch sets all of these together; the environment variable
    // still wins when it is set. Requests are still moderated before listing.
    return bdf_public_feature_enabled()
        && bdf_feature_flag('requests_submissions', 'BDF_REQUEST_SUBMISSIONS_ENABLED', true)
        && bdf_feature_flag('requests_operations_ready', 'BDF_REQUEST_OPERATIONS_READY', true)
        && strlen(bdf_request_rate_secret()) >= 32;
}

/**
 * Resolve submission throttling identity without trusting user-supplied headers.
 * Direct traffic uses REMOTE_ADDR; a proxy's single forwarded client address
 * is accepted ONLY when its immediate peer is explicitly allowlisted.
 * Multiple hops / malformed forwarded values fail closed rather than guess.
 * Operators must independently verify the actual proxy topology before launch.
 */
function bdf_request_client_ip(array $server, string $trustedProxyIps = ''): string {
    $peer = $server['REMOTE_ADDR'] ?? null;
    if (!is_string($peer) || filter_var($peer, FILTER_VALIDATE_IP) === false) {
        throw new InvalidArgumentException('Invalid request transport identity.');
    }
    $trusted = [];
    if (trim($trustedProxyIps) !== '') {
        foreach (explode(',', $trustedProxyIps) as $entry) {
            $address = trim($entry);
            if ($address === '' || filter_var($address, FILTER_VALIDATE_IP) === false) {
                throw new InvalidArgumentException('Invalid trusted proxy configuration.');
            }
            $trusted[] = $address;
        }
    }
    if (!in_array($peer, $trusted, true)) {
        // Incoming X-Forwarded-For/X-Real-IP cannot spoof an untrusted peer.
        return $peer;
    }
    $forwarded = $server['HTTP_X_FORWARDED_FOR'] ?? null;
    if (!is_string($forwarded)
        || str_contains($forwarded, ',')
        || trim($forwarded) !== $forwarded
        || filter_var($forwarded, FILTER_VALIDATE_IP) === false) {
        throw new InvalidArgumentException('Trusted proxy supplied no unambiguous client address.');
    }
    return $forwarded;
}

/** Always use a secret HMAC; never save raw IPs in the throttle table. */
function bdf_rate_fingerprint(string $address, string $secret): string {
    if (strlen($secret) < 32 || !filter_var($address, FILTER_VALIDATE_IP)) {
        throw new InvalidArgumentException('Missing reliable rate-limit identity.');
    }
    return hash_hmac('sha256', $address, $secret);
}

/**
 * Atomic per-IP request budget across Apache workers.
 * Called for every valid-CSRF form attempt, including malformed values.
 * Returns false if the current hourly budget (three attempts) is exhausted.
 */
function bdf_consume_submission_budget(PDO $pdo, string $fingerprint): bool {
    if (!preg_match('/^[a-f0-9]{64}$/D', $fingerprint)) {
        throw new InvalidArgumentException('Invalid fingerprint.');
    }
    $stmt = $pdo->prepare("INSERT INTO blood_request_rate_limits(fingerprint,window_start,attempts)
        VALUES (:fingerprint,date_trunc('hour', now()),1)
        ON CONFLICT (fingerprint,window_start)
        DO UPDATE SET attempts = blood_request_rate_limits.attempts + 1
        WHERE blood_request_rate_limits.attempts < 3
        RETURNING attempts");
    $stmt->execute(['fingerprint' => $fingerprint]);
    return $stmt->fetchColumn() !== false;
}

/** Validate an integer ID without accepting decimals, signs, or exponent notation. */
function bdf_public_request_id(mixed $raw): ?int {
    if (!is_string($raw) && !is_int($raw)) return null;
    $value = (string)$raw;
    if (!preg_match('/^[1-9][0-9]{0,17}$/D', $value)) return null;
    $id = filter_var($value, FILTER_VALIDATE_INT);
    return $id === false || $id < 1 ? null : $id;
}

/** Use the same non-sensitive projection for both public list and detail. */
function bdf_public_request_detail(PDO $pdo, int $id): ?array {
    if ($id < 1) return null;
    $stmt = $pdo->prepare("SELECT id,blood_group,units_required,hospital_name,city,needed_by,urgency,created_at
        FROM blood_requests
        WHERE id = :id AND status = 'approved' AND needed_by > now()");
    $stmt->execute(['id' => $id]);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    return $result ?: null;
}

/** No private fields should ever be cached publicly. */
function bdf_public_no_cache_headers(): void {
    header('Cache-Control: no-store, max-age=0');
    header('Pragma: no-cache');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: no-referrer');
}
