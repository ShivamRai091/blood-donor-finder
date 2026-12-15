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
$id = bdf_admin_session_id($_GET['id'] ?? null);
if ($id === null) { http_response_code(404); exit('Request not found.'); }
try {
    $request = bdf_admin_request_detail($pdo, $id);
    $events = $request ? bdf_admin_request_events($pdo, $id) : [];
} catch (Throwable $e) {
    error_log('Admin request detail failed: '.$e->getMessage());
    http_response_code(503); exit('Request temporarily unavailable.');
}
if (!$request) { http_response_code(404); exit('Request not found.'); }
$actions = bdf_admin_allowed_actions($request['status'], $request['needed_by']);
$notice = $_SESSION['bdf_admin_request_notice'] ?? '';
unset($_SESSION['bdf_admin_request_notice']);
?>
<!doctype html><html lang="en"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Review Blood Request #<?= e((string)$id) ?> - Admin</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="../style.css" rel="stylesheet"></head><body>
<nav class="navbar navbar-dark bg-danger"><div class="container"><a class="navbar-brand" href="dashboard.php">Blood Donor Finder Admin</a><a class="btn btn-outline-light" href="requests.php">Back to Requests</a></div></nav>
<main class="container py-5">
<h1 class="text-danger">Review Request #<?= e((string)$id) ?></h1>
<?php if (is_string($notice) && $notice !== ''): ?><div class="alert alert-info" role="status"><?= e($notice) ?></div><?php endif; ?>
<div class="card shadow-sm mb-4"><div class="card-body p-4">
<h2 class="h5">Private request details</h2>
<p class="alert alert-warning small">Confidential requester information. Do not copy it to public pages. Confirm the hospital and legitimacy of the request before approval.</p>
<dl class="row">
<?php foreach ([
'Status'=>ucfirst($request['status']),
'Requester'=>$request['requester_name'],
'Contact phone'=>$request['contact_phone'],
'Blood group'=>$request['blood_group'],
'Units'=>$request['units_required'],
'Hospital'=>$request['hospital_name'],
'City'=>$request['city'],
'Deadline (IST)'=>(new DateTimeImmutable($request['needed_by']))->setTimezone(new DateTimeZone('Asia/Kolkata'))->format('d M Y, h:i A'),
'Reported urgency'=>ucfirst($request['urgency']),
'Private notes'=>$request['notes'] ?? 'Not provided',
] as $label=>$value): ?>
<dt class="col-sm-4"><?= e($label) ?></dt><dd class="col-sm-8 text-break"><?= e((string)$value) ?></dd>
<?php endforeach; ?>
</dl></div></div>
<div class="card shadow-sm mb-4"><div class="card-body p-4">
<h2 class="h5">Moderation action</h2>
<?php if (!$actions): ?>
<p class="alert alert-secondary">No further transitions are available for this request.</p>
<?php else: ?>
<p class="small text-muted">Approval makes the request visible publicly, but never reveals the private phone or requester name. Urgency is self-reported. Rejection and cancellation require a reason.</p>
<form method="post" action="request-status.php">
<input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
<input type="hidden" name="id" value="<?= e((string)$id) ?>">
<input type="hidden" name="expected_status" value="<?= e($request['status']) ?>">
<div class="mb-3"><label class="form-label" for="action">Choose action</label>
<select class="form-select" name="action" id="action" required>
<option value="">Select an action</option>
<?php foreach ($actions as $action): ?><option value="<?= e($action) ?>"><?= e(ucfirst($action)) ?></option><?php endforeach; ?>
</select></div>
<div class="mb-3"><label class="form-label" for="reason">Reason / verification notes (up to 500 characters)</label>
<textarea class="form-control" rows="3" id="reason" name="reason" maxlength="500" placeholder="Record verification evidence or reason for closing the request. Avoid sensitive patient details."></textarea></div>
<div class="form-check mb-3"><input class="form-check-input" type="checkbox" id="hospital_verified" name="hospital_verified" value="1"><label class="form-check-label" for="hospital_verified">I contacted or independently verified the hospital details before approving this request. Required for approval only.</label></div>
<p class="small text-muted">Approval requires this verification checkbox and at least 12 characters describing the verification method. Do not record patient information.</p>
<button type="submit" class="btn btn-danger" onclick="return confirm('Confirm this status change?');">Save moderation decision</button>
</form>
<?php endif; ?>
</div></div>
<div class="card shadow-sm"><div class="card-body p-4"><h2 class="h5">Audit history</h2>
<div class="table-responsive"><table class="table table-sm align-middle">
<thead><tr><th>Time (IST)</th><th>Previous</th><th>New status</th><th>Administrator</th><th>Reason</th></tr></thead><tbody>
<?php foreach ($events as $event): ?><tr>
<td><?= e((new DateTimeImmutable($event['created_at']))->setTimezone(new DateTimeZone('Asia/Kolkata'))->format('d M Y, h:i A')) ?></td>
<td><?= e($event['old_status'] ?? 'New') ?></td><td><?= e($event['new_status']) ?></td>
<td><?= e($event['admin_username'] ?? 'System') ?></td>
<td class="text-break"><?= e($event['reason'] ?? '—') ?></td>
</tr><?php endforeach; ?>
<?php if (!$events): ?><tr><td colspan="5">No events recorded.</td></tr><?php endif; ?>
</tbody></table></div>
</div></div>
</main></body></html>
