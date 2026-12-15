<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/lib/public_requests.php';
bdf_public_no_cache_headers();
if (!bdf_public_feature_enabled()) {
    http_response_code(503); header('Retry-After: 3600');
    exit('Blood request details are not available yet.');
}
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET'); http_response_code(405); exit('Method not allowed.');
}
$id = bdf_public_request_id($_GET['id'] ?? null);
if ($id === null) { http_response_code(404); exit('Request not found.'); }
try {
    $request = bdf_public_request_detail($pdo, $id);
} catch (Throwable $e) {
    error_log('Request details failed: ' . $e->getMessage());
    http_response_code(503); exit('Request temporarily unavailable.');
}
if (!$request) { http_response_code(404); exit('Request not found.'); }
?>
<!doctype html>
<html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Blood Request Details - Blood Donor Finder</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="style.css" rel="stylesheet"></head><body>
<nav class="navbar navbar-dark bg-danger"><div class="container"><a class="navbar-brand" href="index.php">Blood Donor Finder</a><a class="btn btn-outline-light" href="requests.php">All Requests</a></div></nav>
<main class="container py-5">
<h1 class="h2">Approved blood request</h1>
<div class="card shadow-sm col-lg-8"><div class="card-body p-4">
<span class="blood-badge"><?= e($request['blood_group']) ?></span>
<h2 class="h4 mt-3"><?= e($request['hospital_name']) ?></h2>
<dl class="row">
<dt class="col-sm-4">City</dt><dd class="col-sm-8"><?= e($request['city']) ?></dd>
<dt class="col-sm-4">Units requested</dt><dd class="col-sm-8"><?= e((string)$request['units_required']) ?></dd>
<dt class="col-sm-4">Needed by</dt><dd class="col-sm-8"><?= e((new DateTimeImmutable($request['needed_by']))->setTimezone(new DateTimeZone('Asia/Kolkata'))->format('d M Y, h:i A')) ?> IST</dd>
<dt class="col-sm-4">Reported urgency</dt><dd class="col-sm-8"><?= e(ucfirst($request['urgency'])) ?> (not medically verified)</dd>
</dl>
<p class="alert alert-info">Private requester contact details are not public. For donation or transfusion, contact the hospital or an authorized blood bank directly to confirm the request and eligibility. This platform does not verify medical suitability.</p>
<a class="btn btn-outline-danger" href="requests.php">Back to requests</a>
</div></div></main></body></html>
