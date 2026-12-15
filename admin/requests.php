<?php
declare(strict_types=1);
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../lib/admin_requests.php';
header('Cache-Control: no-store, max-age=0');
header('Referrer-Policy: no-referrer');
if (!bdf_admin_requests_enabled()) {
    http_response_code(503);
    exit('Request management is not enabled yet.');
}
$adminId = bdf_admin_authenticate($pdo, $_SESSION['admin_id'] ?? null);
if ($adminId === null) {
    header('Location: login.php', true, 302);
    exit;
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET'); http_response_code(405); exit('Method not allowed.');
}
$status = $_GET['status'] ?? 'pending';
if (!is_string($status) || ($status !== 'all' && !array_key_exists($status, BDF_TRANSITIONS))) {
    http_response_code(400); exit('Invalid status filter.');
}
try {
    $requests = bdf_admin_request_queue($pdo, $status);
    $counts = $pdo->query("SELECT status, COUNT(*) AS total FROM blood_requests GROUP BY status")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    error_log('Admin request queue failed: '.$e->getMessage());
    http_response_code(503); exit('Request queue temporarily unavailable.');
}
$totals = array_fill_keys(array_keys(BDF_TRANSITIONS), 0);
foreach ($counts as $row) $totals[$row['status']] = (int)$row['total'];
?>
<!doctype html><html lang="en"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Manage Blood Requests - Admin</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="../style.css" rel="stylesheet"></head><body>
<nav class="navbar navbar-dark bg-danger"><div class="container"><a class="navbar-brand fw-bold" href="dashboard.php">Blood Donor Finder Admin</a><a class="btn btn-outline-light" href="dashboard.php">Dashboard</a></div></nav>
<main class="container py-5">
<h1 class="text-danger">Blood Request Management</h1>
<p class="text-muted">All requests are private until approved. Contact information is restricted to authenticated administrators.</p>
<div class="row g-3 mb-4">
<?php foreach ($totals as $key=>$count): ?><div class="col-6 col-md-4 col-lg-2"><div class="card shadow-sm"><div class="card-body">
<small class="text-muted"><?= e(ucfirst($key)) ?></small><div class="h3 mb-0"><?= e((string)$count) ?></div>
</div></div></div><?php endforeach; ?>
</div>
<form method="get" action="requests.php" class="row g-2 mb-4">
<div class="col-sm-5"><label for="status" class="form-label">Filter by status</label>
<select name="status" id="status" class="form-select">
<option value="all" <?= $status === 'all' ? 'selected' : '' ?>>All requests</option>
<?php foreach (array_keys(BDF_TRANSITIONS) as $key): ?><option value="<?= e($key) ?>" <?= $status === $key ? 'selected' : '' ?>><?= e(ucfirst($key)) ?></option><?php endforeach; ?></select></div>
<div class="col-sm-3 d-flex align-items-end"><button class="btn btn-danger w-100" type="submit">Filter</button></div>
</form>
<div class="card shadow-sm"><div class="card-body"><div class="table-responsive"><table class="table table-striped align-middle">
<thead><tr><th>ID</th><th>Request</th><th>Hospital</th><th>City</th><th>Deadline (IST)</th><th>Status</th><th>Action</th></tr></thead><tbody>
<?php if (!$requests): ?><tr><td colspan="7" class="text-center text-muted">No requests found.</td></tr><?php endif; ?>
<?php foreach ($requests as $request): ?><tr>
<td><?= e((string)$request['id']) ?></td>
<td><?= e($request['blood_group']) ?> · <?= e((string)$request['units_required']) ?> unit(s)</td>
<td><?= e($request['hospital_name']) ?></td><td><?= e($request['city']) ?></td>
<td><?= e((new DateTimeImmutable($request['needed_by']))->setTimezone(new DateTimeZone('Asia/Kolkata'))->format('d M Y, h:i A')) ?></td>
<td><?= e(ucfirst($request['status'])) ?></td>
<td><a class="btn btn-outline-danger btn-sm" href="request-review.php?id=<?= e((string)$request['id']) ?>">Review</a></td></tr><?php endforeach; ?>
</tbody></table></div></div></div>
<p class="small text-muted mt-3">Showing at most 100 recent requests per filter. Reported urgency is not medical verification.</p>
</main></body></html>
