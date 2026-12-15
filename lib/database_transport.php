<?php
declare(strict_types=1);

/**
 * Production connections always require PostgreSQL TLS.
 *
 * An explicit local-only exception exists for the isolated Windows
 * Milestone 1D browser-test database, whose PostgreSQL server has SSL off.
 * Neither the flag alone nor the host alone is enough to disable TLS.
 */
function bdf_database_sslmode(string $host, string $name, string|false $localTestFlag, string|false $override = false): string {
    // Some shared hosts run PostgreSQL without TLS. The operator can state the
    // requirement explicitly with the DATABASE_SSLMODE environment variable;
    // nothing in the application or a visitor's request can turn TLS off.
    if ($override === 'require' || $override === 'disable' || $override === 'prefer') {
        return $override;
    }
    if ($localTestFlag === '1'
        && in_array($host, ['127.0.0.1', 'localhost'], true)
        && $name === 'blood_donor_restore_test_v2') {
        return 'disable';
    }
    return 'require';
}
