<?php
declare(strict_types=1);
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../lib/public_requests.php';
require_once __DIR__ . '/../lib/admin_requests.php';

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');

$adminId = bdf_admin_authenticate($pdo, $_SESSION['admin_id'] ?? null);
if ($adminId === null) {
    header('Location: login.php', true, 302);
    exit;
}

$notice = '';
$error = '';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    csrf_require();
    $action = $_POST['action'] ?? '';
    if (!is_string($action) || !in_array($action, ['enable', 'disable'], true)) {
        http_response_code(400);
        $error = 'Unknown action. Please reload the page and try again.';
    } else {
        try {
            if ($action === 'enable') {
                // Throttling needs a long random secret. Create one the first
                // time the feature is opened, so no environment variable is
                // required for it to work.
                $existing = bdf_feature_setting_state($pdo, 'request_rate_secret', 'BDF_REQUEST_RATE_SECRET');
                $haveSecret = (is_string($existing['stored']) && strlen($existing['stored']) >= 32)
                    || (is_string($existing['env']) && strlen($existing['env']) >= 32);
                if (!$haveSecret) {
                    bdf_feature_setting_put($pdo, 'request_rate_secret', bin2hex(random_bytes(32)));
                }
                bdf_feature_setting_put($pdo, 'requests_public_listing', '1');
                bdf_feature_setting_put($pdo, 'requests_operations_ready', '1');
                bdf_feature_setting_put($pdo, 'requests_submissions', '1');
                bdf_feature_setting_put($pdo, 'admin_requests_enabled', '1');
                $notice = 'Emergency blood requests are now open. The public form is live.';
            } else {
                bdf_feature_setting_put($pdo, 'requests_submissions', '0');
                $notice = 'Emergency blood requests are now closed. Approved requests stay visible.';
            }
        } catch (Throwable $e) {
            error_log('Feature settings update failed: ' . $e->getMessage());
            http_response_code(503);
            $error = 'Could not save the switch. Please try again.';
        }
    }
}

$open = false;
$listing = false;
$secretSet = false;
$states = [
    'requests_public_listing' => ['stored' => null, 'env' => null, 'env_name' => 'BDF_PUBLIC_REQUESTS_ENABLED'],
    'requests_submissions' => ['stored' => null, 'env' => null, 'env_name' => 'BDF_REQUEST_SUBMISSIONS_ENABLED'],
    'requests_operations_ready' => ['stored' => null, 'env' => null, 'env_name' => 'BDF_REQUEST_OPERATIONS_READY'],
    'admin_requests_enabled' => ['stored' => null, 'env' => null, 'env_name' => 'BDF_ADMIN_REQUESTS_ENABLED'],
    'request_rate_secret' => ['stored' => null, 'env' => null, 'env_name' => 'BDF_REQUEST_RATE_SECRET'],
];
try {
    $open = bdf_submission_enabled();
    $listing = bdf_public_feature_enabled();
    $secretSet = strlen(bdf_request_rate_secret()) >= 32;
    foreach ([
        'requests_public_listing' => 'BDF_PUBLIC_REQUESTS_ENABLED',
        'requests_submissions' => 'BDF_REQUEST_SUBMISSIONS_ENABLED',
        'requests_operations_ready' => 'BDF_REQUEST_OPERATIONS_READY',
        'admin_requests_enabled' => 'BDF_ADMIN_REQUESTS_ENABLED',
        'request_rate_secret' => 'BDF_REQUEST_RATE_SECRET',
    ] as $setting => $envName) {
        $states[$setting] = bdf_feature_setting_state($pdo, $setting, $envName) + ['env_name' => $envName];
    }
} catch (Throwable $e) {
    error_log('Feature settings read failed: ' . $e->getMessage());
    $error = $error !== '' ? $error : 'Could not read the current settings.';
}

/** Where a switch's effective value comes from, in plain words. */
function bdf_setting_origin(array $state, bool $isSecret = false): string
{
    if (is_string($state['stored']) && $state['stored'] !== '') {
        return 'Saved on this page';
    }
    if (is_string($state['env']) && $state['env'] !== '') {
        return 'Server environment (' . $state['env_name'] . ')';
    }
    return $isSecret ? 'Not set' : 'Default (off)';
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Emergency Request Settings - Admin</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="../style.css" rel="stylesheet">
</head>
<body>
<nav class="navbar navbar-expand-lg navbar-dark bg-danger shadow-sm">
    <div class="container">
        <a class="navbar-brand fw-bold" href="dashboard.php">🩸 Blood Donor Finder Admin</a>
        <div class="d-flex gap-2">
            <a class="btn btn-outline-light btn-sm" href="requests.php">Requests</a>
            <a class="btn btn-outline-light btn-sm" href="dashboard.php">Dashboard</a>
        </div>
    </div>
</nav>
<main class="container py-5" style="max-width:860px">
    <h1 class="fw-bold text-danger mb-2">Emergency blood requests</h1>
    <p class="text-muted">This switch opens or closes public request submissions. Changes take effect immediately — no redeploy needed.</p>

    <?php if ($notice !== ''): ?><div class="alert alert-success" role="status"><?= e($notice) ?></div><?php endif; ?>
    <?php if ($error !== ''): ?><div class="alert alert-danger" role="alert"><?= e($error) ?></div><?php endif; ?>

    <div class="card shadow-sm mb-4">
        <div class="card-body p-4">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">
                <div>
                    <p class="mb-1 small text-muted text-uppercase fw-semibold">Current status</p>
                    <p class="h4 mb-0">
                        <?php if ($open): ?>
                            <span class="badge text-bg-success">Open — accepting requests</span>
                        <?php else: ?>
                            <span class="badge text-bg-secondary">Closed — Coming Soon shown</span>
                        <?php endif; ?>
                    </p>
                    <p class="small text-muted mb-0 mt-2">
                        Public listings: <?= $listing ? 'visible' : 'hidden' ?> ·
                        Throttle secret: <?= $secretSet ? 'ready' : 'missing' ?>
                    </p>
                </div>
                <form method="post" action="feature-settings.php" class="m-0">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <?php if ($open): ?>
                        <input type="hidden" name="action" value="disable">
                        <button type="submit" class="btn btn-outline-danger rounded-pill px-4">Close requests</button>
                    <?php else: ?>
                        <input type="hidden" name="action" value="enable">
                        <button type="submit" class="btn btn-danger rounded-pill px-4">Turn on emergency requests</button>
                    <?php endif; ?>
                </form>
            </div>
        </div>
    </div>

    <div class="card shadow-sm">
        <div class="card-body">
            <h2 class="h6 fw-bold mb-3">How each part is currently set</h2>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead><tr><th>Setting</th><th>Value</th><th>Comes from</th></tr></thead>
                    <tbody>
                    <tr>
                        <td>Public listing</td>
                        <td><?= $listing ? 'On' : 'Off' ?></td>
                        <td><?= e(bdf_setting_origin($states['requests_public_listing'])) ?></td>
                    </tr>
                    <tr>
                        <td>Accept submissions</td>
                        <td><?= $open ? 'On' : 'Off' ?></td>
                        <td><?= e(bdf_setting_origin($states['requests_submissions'])) ?></td>
                    </tr>
                    <tr>
                        <td>Operations ready</td>
                        <td><?= (($states['requests_operations_ready']['stored'] ?? null) === '1' || ($states['requests_operations_ready']['env'] ?? '') === '1') ? 'On' : 'Off' ?></td>
                        <td><?= e(bdf_setting_origin($states['requests_operations_ready'])) ?></td>
                    </tr>
                    <tr>
                        <td>Admin review queue</td>
                        <td><?= (($states['admin_requests_enabled']['stored'] ?? null) === '1' || (($states['admin_requests_enabled']['stored'] ?? null) === null && ($states['admin_requests_enabled']['env'] ?? '') !== '0')) ? 'On' : 'Off' ?></td>
                        <td><?= e(bdf_setting_origin($states['admin_requests_enabled'])) ?></td>
                    </tr>
                    <tr>
                        <td>Throttle secret</td>
                        <td><?= $secretSet ? 'Set' : 'Missing' ?></td>
                        <td><?= e(bdf_setting_origin($states['request_rate_secret'], true)) ?></td>
                    </tr>
                    </tbody>
                </table>
            </div>
            <p class="small text-muted mt-3 mb-0">
                Requests submitted while this is open are queued for review and are not published until an administrator approves them.
            </p>
        </div>
    </div>
</main>
</body>
</html>
