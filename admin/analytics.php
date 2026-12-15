<?php
declare(strict_types=1);
require_once __DIR__ . '/../db.php';
header_remove('X-Powered-By');
require_once __DIR__ . '/../lib/admin_analytics.php';

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');

// Disabled by default everywhere; production access requires separately approved opt-in flags.
if (!bdf_admin_analytics_ui_enabled()) {
    http_response_code(503);
    exit('Analytics dashboard is not enabled.');
}
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    exit('Method not allowed.');
}
$adminId = bdf_admin_authenticate($pdo, $_SESSION['admin_id'] ?? null);
if ($adminId === null) {
    header('Location: login.php', true, 302);
    exit;
}
try {
    $data = bdf_admin_analytics_snapshot($pdo, $adminId);
} catch (Throwable $error) {
    error_log('Admin analytics dashboard query failed.');
    http_response_code(503);
    exit('Analytics dashboard temporarily unavailable.');
}
$summary = $data['summary'];
$groups = $data['blood_groups'];
$months = $data['monthly'];
$maxDemand = max(1, ...array_column($groups, 'units_required'));
$maxMonthly = max(1, ...array_column($months, 'request_count'));
$statuses = [
    'pending' => ['Pending','warning'],
    'approved' => ['Approved','primary'],
    'fulfilled' => ['Fulfilled','success'],
    'rejected' => ['Rejected','danger'],
    'expired' => ['Expired','secondary'],
    'cancelled' => ['Cancelled','secondary'],
];
function bdf_bar_percent(int $count, int $max): int {
    return $max > 0 ? (int) round(($count / $max) * 100) : 0;
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>Request Analytics | Blood Donor Finder Admin</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="../style.css" rel="stylesheet">
<link href="../analytics.css" rel="stylesheet">
</head>
<body class="analytics-page">
<a class="visually-hidden-focusable position-absolute top-0 start-0 bg-white p-2" href="#main-content">Skip to analytics</a>
<nav class="navbar navbar-expand-lg navbar-dark bg-danger shadow-sm" aria-label="Admin navigation">
<div class="container">
  <a class="navbar-brand fw-bold" href="dashboard.php">🩸 Blood Donor Finder</a>
  <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#analyticsNav" aria-controls="analyticsNav" aria-expanded="false" aria-label="Toggle navigation"><span class="navbar-toggler-icon"></span></button>
  <div class="collapse navbar-collapse" id="analyticsNav">
    <div class="navbar-nav ms-auto">
      <a class="nav-link" href="dashboard.php">Admin home</a>
      <?php if (bdf_admin_requests_enabled()): ?><a class="nav-link" href="requests.php">Manage requests</a><?php endif; ?>
      <a class="nav-link active" aria-current="page" href="analytics.php">Analytics</a>
      <form method="post" action="../logout.php" class="m-0"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><button type="submit" class="nav-link border-0 bg-transparent">Logout</button></form>
    </div>
  </div>
</div>
</nav>
<main id="main-content" class="container py-4 py-lg-5">
  <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
    <div>
      <p class="analytics-eyebrow mb-2">ADMIN · REQUEST INTELLIGENCE</p>
      <h1 class="fw-bold mb-2">Blood Request Analytics</h1>
      <p class="text-muted mb-0">A read-only view of current request statuses and reported blood demand.</p>
    </div>
    <?php if (getenv('BDF_LOCAL_TEST_DB') === '1'): ?>
    <span class="analytics-label" aria-label="Local test environment">LOCAL TEST ONLY</span>
    <?php else: ?>
    <span class="analytics-label" aria-label="Private administrator dashboard">ADMIN ONLY</span>
    <?php endif; ?>
  </div>
  <div class="row g-3 mb-4" aria-label="Summary metrics">
    <?php foreach ([
        ['Total requests', $summary['total'], 'All recorded requests', 'total'],
        ['Pending review', $summary['pending'], 'Awaiting moderation', 'pending'],
        ['Fulfilled requests', $summary['fulfilled'], 'Marked fulfilled', 'fulfilled'],
        ['Open units requested', $summary['open_units'], 'Pending + approved units', 'units'],
    ] as [$label,$value,$description,$tone]): ?>
    <div class="col-sm-6 col-xl-3">
      <section class="analytics-stat analytics-stat-<?= e($tone) ?> h-100" aria-label="<?= e($label) ?>">
        <p class="analytics-stat-name mb-2"><?= e($label) ?></p>
        <p class="analytics-stat-number mb-1"><?= e((string)$value) ?></p>
        <p class="analytics-stat-note mb-0"><?= e($description) ?></p>
      </section>
    </div>
    <?php endforeach; ?>
  </div>
  <div class="row g-4 mb-4">
    <div class="col-lg-7">
      <section class="analytics-panel h-100" aria-labelledby="demand-title">
        <div class="analytics-section-head">
          <div><h2 class="h5 fw-bold mb-1" id="demand-title">Blood-group demand</h2>
            <p class="small text-muted mb-0">Units requested in pending and approved records</p></div>
          <span class="analytics-chip">8 groups</span>
        </div>
        <div class="analytics-bars">
          <?php foreach ($groups as $group): ?>
          <div class="analytics-bar-row">
            <span class="analytics-group-label"><?= e($group['blood_group']) ?></span>
            <div class="analytics-track" role="img" aria-label="<?= e($group['blood_group']) ?>: <?= e((string)$group['units_required']) ?> unit(s) from <?= e((string)$group['request_count']) ?> request(s)">
              <div class="analytics-fill" style="width:<?= bdf_bar_percent((int)$group['units_required'], $maxDemand) ?>%"></div>
            </div>
            <span class="analytics-bar-value"><?= e((string)$group['units_required']) ?></span>
          </div>
          <?php endforeach; ?>
        </div>
        <p class="analytics-footnote mt-4 mb-0">Values represent submitted demand, not verified clinical requirements or collected donations.</p>
      </section>
    </div>
    <div class="col-lg-5">
      <section class="analytics-panel h-100" aria-labelledby="status-title">
        <div class="analytics-section-head"><div><h2 class="h5 fw-bold mb-1" id="status-title">Request status</h2>
          <p class="small text-muted mb-0">Current all-time distribution</p></div></div>
        <dl class="analytics-status-list">
        <?php foreach ($statuses as $key=>[$label,$color]): ?>
          <div class="analytics-status-row">
            <dt><span class="analytics-status-dot dot-<?= e($color) ?>"></span><?= e($label) ?></dt>
            <dd><?= e((string)$summary[$key]) ?></dd>
          </div>
        <?php endforeach; ?>
        </dl>
        <p class="analytics-footnote mt-3 mb-0">Closed, anonymized requests remain in aggregate totals.</p>
      </section>
    </div>
  </div>
  <section class="analytics-panel" aria-labelledby="trend-title">
    <div class="analytics-section-head">
      <div><h2 class="h5 fw-bold mb-1" id="trend-title">Six-month request trend</h2>
        <p class="small text-muted mb-0">Request creation month · Asia/Kolkata time</p></div>
      <span class="analytics-chip">Last 6 months</span>
    </div>
    <div class="analytics-month-grid" aria-label="Monthly request counts">
      <?php foreach ($months as $month): ?>
      <div class="analytics-month">
        <strong class="analytics-month-count"><?= e((string)$month['request_count']) ?></strong>
        <div class="analytics-month-track" role="img" aria-label="<?= e($month['month']) ?>: <?= e((string)$month['request_count']) ?> requests; <?= e((string)$month['fulfilled_count']) ?> currently fulfilled">
          <div class="analytics-month-fill" style="height:<?= bdf_bar_percent((int)$month['request_count'], $maxMonthly) ?>%"></div>
        </div>
        <span class="analytics-month-name"><span class="analytics-month-desktop"><?= e($month['month']) ?></span><span class="analytics-month-mobile" aria-hidden="true"><?= e(date('M', strtotime($month['month'] . '-01'))) ?></span></span>
        <small class="analytics-month-sub"><?= e((string)$month['fulfilled_count']) ?> fulfilled</small>
      </div>
      <?php endforeach; ?>
    </div>
    <p class="analytics-footnote mt-3 mb-0">Fulfilled counts reflect current request status, not the date of fulfillment.</p>
  </section>
  <div class="d-flex flex-wrap align-items-center gap-2 mt-4">
    <a href="dashboard.php" class="btn btn-outline-secondary">Back to admin home</a>
    <?php if (bdf_admin_requests_enabled()): ?><a href="requests.php" class="btn btn-danger">Review pending requests</a><?php endif; ?>
  </div>
</main>
<footer class="text-center text-muted small py-4"><div class="container">Blood Donor Finder · Protected administrator reporting</div></footer>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
