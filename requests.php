<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/lib/public_requests.php';
bdf_public_no_cache_headers();

if (!bdf_public_feature_enabled()) {
    http_response_code(503);
    header('Retry-After: 3600');
    exit('Blood request listings are not available yet.');
}
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    exit('Method not allowed.');
}
$filterGroup = $_GET['blood_group'] ?? '';
$filterCity = $_GET['city'] ?? '';
$filterGroup = is_string($filterGroup) && in_array($filterGroup, BDF_GROUPS, true) ? $filterGroup : '';
$filterCity = is_string($filterCity) && strlen($filterCity) <= 100 ? trim($filterCity) : '';
try {
    $stmt = $pdo->prepare("SELECT id,blood_group,units_required,hospital_name,city,needed_by,urgency,created_at
        FROM blood_requests WHERE status='approved' AND needed_by > now()
        AND (:blood_group = '' OR blood_group = :blood_group_value)
        AND (:city = '' OR city ILIKE :city_value)
        ORDER BY needed_by ASC,id ASC LIMIT 50");
    $stmt->execute(['blood_group'=>$filterGroup,'blood_group_value'=>$filterGroup,
        'city'=>$filterCity,'city_value'=>$filterCity === '' ? '' : '%' . str_replace(['%','_','\\'], ['\\%','\\_','\\\\'], $filterCity) . '%']);
    $requests = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    error_log('Request listing failed: ' . $e->getMessage());
    http_response_code(503);
    exit('Requests are temporarily unavailable.');
}
?>
<!doctype html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Approved Blood Requests - Blood Donor Finder</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="style.css" rel="stylesheet"></head>
<body>
<nav class="navbar navbar-dark bg-danger"><div class="container"><a class="navbar-brand fw-bold" href="index.php">Blood Donor Finder</a><a class="btn btn-outline-light" href="request-blood.php">Request Blood</a></div></nav>
<main class="container py-5">
<h1>Approved Blood Requests</h1>
<p class="text-muted">Requests are reviewed before publication. Contact your hospital or licensed blood bank for medically verified guidance. Urgency labels are requester-reported.</p>
<form method="get" action="requests.php" class="row g-3 mb-4">
<div class="col-md-4"><label for="blood_group" class="form-label">Blood group</label><select id="blood_group" name="blood_group" class="form-select"><option value="">All groups</option>
<?php foreach (BDF_GROUPS as $group): ?><option value="<?= e($group) ?>" <?= $filterGroup === $group ? 'selected' : '' ?>><?= e($group) ?></option><?php endforeach; ?>
</select></div>
<div class="col-md-5"><label for="city" class="form-label">City</label><input id="city" name="city" maxlength="100" class="form-control" value="<?= e($filterCity) ?>" placeholder="Search city"></div>
<div class="col-md-3 d-flex align-items-end"><button class="btn btn-danger w-100">Filter requests</button></div></form>
<div class="row g-3">
<?php if (!$requests): ?><div class="col-12"><p class="alert alert-info">No approved active requests match your filters.</p></div><?php endif; ?>
<?php foreach ($requests as $request): ?>
<div class="col-md-6 col-lg-4"><article class="card shadow-sm h-100"><div class="card-body">
<div class="d-flex justify-content-between align-items-center"><span class="blood-badge"><?= e($request['blood_group']) ?></span><span class="badge bg-secondary"><?= e(ucfirst($request['urgency'])) ?> (reported)</span></div>
<h2 class="h5 mt-3"><?= e($request['hospital_name']) ?></h2>
<p><?= e($request['city']) ?> · <?= e((string)$request['units_required']) ?> unit(s)</p>
<p class="small text-muted">Needed by: <?= e((new DateTimeImmutable($request['needed_by']))->setTimezone(new DateTimeZone('Asia/Kolkata'))->format('d M Y, h:i A')) ?> IST</p>
<a class="btn btn-outline-danger" href="request-details.php?id=<?= e((string)$request['id']) ?>">View details</a>
</div></article></div>
<?php endforeach; ?>
</div></main>
<footer class="bg-light py-4 text-center text-muted"><small>Blood Donor Finder · Never share private medical information publicly.</small></footer>
</body></html>
