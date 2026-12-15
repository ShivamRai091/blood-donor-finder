<?php
declare(strict_types=1);

/**
 * Administrator-controlled switches for the emergency blood request feature.
 *
 * Each switch keeps the environment variable it replaced as a fallback, so a
 * deployment can still be configured from Render's Environment tab. A value
 * saved from admin/feature-settings.php always takes precedence, which lets a
 * logged-in administrator open or close the feature without a redeploy.
 *
 * The settings table is created automatically on first use, so enabling the
 * feature does not require running SQL against the production database.
 */

/** Settings this module is allowed to read or write. */
const BDF_FEATURE_SETTING_KEYS = [
    'requests_public_listing',
    'requests_submissions',
    'requests_operations_ready',
    'admin_requests_enabled',
    'request_rate_secret',
];

/** The connection opened by db.php, when the current request has one. */
function bdf_feature_pdo(): ?PDO
{
    $pdo = $GLOBALS['pdo'] ?? null;
    return $pdo instanceof PDO ? $pdo : null;
}

/** Create the settings table on first use. */
function bdf_feature_settings_init(PDO $pdo): void
{
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS bdf_feature_settings ('
        . ' key text PRIMARY KEY,'
        . ' value text NOT NULL,'
        . ' updated_at timestamptz NOT NULL DEFAULT now()'
        . ')'
    );
}

/** Read one stored value, or null when no administrator has saved one yet. */
function bdf_feature_setting_get(PDO $pdo, string $key): ?string
{
    if (!in_array($key, BDF_FEATURE_SETTING_KEYS, true)) {
        throw new InvalidArgumentException('Unknown feature setting.');
    }
    $read = function () use ($pdo, $key): ?string {
        $stmt = $pdo->prepare('SELECT value FROM bdf_feature_settings WHERE key = :key');
        $stmt->execute(['key' => $key]);
        $value = $stmt->fetchColumn();
        return $value === false ? null : (string) $value;
    };
    try {
        return $read();
    } catch (Throwable $e) {
        // Table missing on a fresh database: create it once, then read again.
        bdf_feature_settings_init($pdo);
        return $read();
    }
}

/** Save one value, creating the table first if the database is new. */
function bdf_feature_setting_put(PDO $pdo, string $key, string $value): void
{
    if (!in_array($key, BDF_FEATURE_SETTING_KEYS, true)) {
        throw new InvalidArgumentException('Unknown feature setting.');
    }
    $write = function () use ($pdo, $key, $value): void {
        $stmt = $pdo->prepare(
            'INSERT INTO bdf_feature_settings (key, value, updated_at)
             VALUES (:key, :value, now())
             ON CONFLICT (key) DO UPDATE SET value = EXCLUDED.value, updated_at = now()'
        );
        $stmt->execute(['key' => $key, 'value' => $value]);
    };
    try {
        $write();
    } catch (Throwable $e) {
        bdf_feature_settings_init($pdo);
        $write();
    }
}

/**
 * Effective boolean for one switch: the administrator's saved choice when one
 * exists, otherwise the environment variable the deployment already sets.
 * Any database problem falls back to the environment variable, so a broken
 * settings table can never open the feature by accident.
 */
function bdf_feature_flag(string $setting, string $envName, bool $default = false): bool
{
    $pdo = bdf_feature_pdo();
    if ($pdo !== null) {
        try {
            $stored = bdf_feature_setting_get($pdo, $setting);
            if ($stored !== null) {
                return $stored === '1';
            }
        } catch (Throwable $e) {
            error_log('Feature setting read failed: ' . $e->getMessage());
        }
    }
    $env = getenv($envName);
    if ($env === false || $env === '') {
        return $default;
    }
    return $env === '1';
}

/** HMAC secret used to throttle submissions without storing raw addresses. */
function bdf_request_rate_secret(): string
{
    $pdo = bdf_feature_pdo();
    if ($pdo !== null) {
        try {
            $stored = bdf_feature_setting_get($pdo, 'request_rate_secret');
            if (is_string($stored) && strlen($stored) >= 32) {
                return $stored;
            }
        } catch (Throwable $e) {
            error_log('Rate secret read failed: ' . $e->getMessage());
        }
    }
    $env = (string) getenv('BDF_REQUEST_RATE_SECRET');
    if (strlen($env) >= 32) {
        return $env;
    }
    // Neither source has a secret yet: generate one and keep it, so throttling
    // works on a fresh deployment without any configuration.
    if ($pdo !== null) {
        try {
            $generated = bin2hex(random_bytes(32));
            bdf_feature_setting_put($pdo, 'request_rate_secret', $generated);
            return $generated;
        } catch (Throwable $e) {
            error_log('Rate secret creation failed: ' . $e->getMessage());
        }
    }
    return $env;
}

/**
 * Stored value plus where the effective answer comes from, for the admin page.
 * Returns ['stored' => ?string, 'env' => ?string].
 */
function bdf_feature_setting_state(PDO $pdo, string $setting, string $envName): array
{
    $stored = null;
    try {
        $stored = bdf_feature_setting_get($pdo, $setting);
    } catch (Throwable $e) {
        error_log('Feature setting read failed: ' . $e->getMessage());
    }
    $env = getenv($envName);
    return ['stored' => $stored, 'env' => $env === false ? null : (string) $env];
}
