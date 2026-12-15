<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/lib/public_requests.php';
bdf_public_no_cache_headers();

if (!bdf_submission_enabled()) {
    http_response_code(503);
    header('Retry-After: 3600');
    exit('Blood request submissions are not available yet.');
}
if (!in_array($_SERVER['REQUEST_METHOD'] ?? '', ['GET','POST'], true)) {
    http_response_code(405); header('Allow: GET, POST'); exit('Method not allowed.');
}

$fields = ['requester_name','contact_phone','blood_group','units_required','hospital_name','city','needed_by','urgency','notes'];
$values = array_fill_keys($fields, '');
$values['urgency'] = 'normal'; $values['units_required'] = '1';
$errors = []; $success = false;

if (empty($_SESSION['bdf_request_token'])) {
    $_SESSION['bdf_request_token'] = bin2hex(random_bytes(32));
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    // Form token is generated server-side and bound to the current session.
    $submitted = $_POST['request_token'] ?? null;
    if (!is_string($submitted) || !hash_equals($_SESSION['bdf_request_token'], $submitted)) {
        http_response_code(403);
        exit('Invalid or expired submission token. Reload the form.');
    }
    if (isset($_SERVER['CONTENT_LENGTH']) && (int)$_SERVER['CONTENT_LENGTH'] > 12000) {
        http_response_code(413); exit('Form too large.');
    }
    // Explicit consent for private admin review. Reject before storing any PII.
    if (($_POST['privacy_acknowledged'] ?? null) !== '1') {
        http_response_code(400);
        exit('Please acknowledge how your request information will be handled.');
    }
    // Honeypot bots should receive no additional information.
    $honeypot = $_POST['website'] ?? '';
    if (!is_string($honeypot) || $honeypot !== '') {
        http_response_code(400); exit('Invalid request.');
    }
    foreach ($fields as $name) {
        $values[$name] = is_string($_POST[$name] ?? null) ? $_POST[$name] : '';
    }
    try {
        // Ignore untrusted forwarding headers. Proxy identity must be verified
        // before setting BDF_REQUEST_TRUSTED_PROXY_IPS in any environment.
        $address = bdf_request_client_ip(
            $_SERVER, (string)(getenv('BDF_REQUEST_TRUSTED_PROXY_IPS') ?: '')
        );
        // Secret comes from the admin switch (stored in the database) or the
        // BDF_REQUEST_RATE_SECRET environment variable, whichever is present.
        $fingerprint = bdf_rate_fingerprint($address, bdf_request_rate_secret());
        if (!bdf_consume_submission_budget($pdo, $fingerprint)) {
            http_response_code(429);
            header('Retry-After: 3600');
            $errors['general'] = 'Too many attempts. Please try again later.';
        } else {
            $validated = bdf_validate_request($values);
            $errors = $validated['errors'];
            if (!$errors) {
                $id = bdf_create_request($pdo, $validated['data'], $submitted);
                unset($_SESSION['bdf_request_token']);
                // No PII or request identifier in query string.
                $_SESSION['bdf_request_submitted'] = true;
                header('Location: request-blood.php?submitted=1', true, 303);
                exit;
            }
        }
    } catch (Throwable $e) {
        error_log('Public request submission failed: ' . $e->getMessage());
        http_response_code(503);
        $errors['general'] = 'Request could not be submitted. Please try again later.';
    }
}
if (($_GET['submitted'] ?? '') === '1' && !empty($_SESSION['bdf_request_submitted'])) {
    $success = true; unset($_SESSION['bdf_request_submitted']);
}
$token = $_SESSION['bdf_request_token'] ?? bin2hex(random_bytes(32));
$_SESSION['bdf_request_token'] = $token;
?>
<!doctype html><html lang="en"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Request Blood - Blood Donor Finder</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="style.css" rel="stylesheet"></head><body>
<nav class="navbar navbar-dark bg-danger"><div class="container"><a class="navbar-brand fw-bold" href="index.php">Blood Donor Finder</a><a class="btn btn-outline-light" href="requests.php">View Requests</a></div></nav>
<main class="container py-5">
<h1 class="text-danger text-center mb-3">Request Blood</h1>
<p class="text-center text-muted mx-auto" style="max-width:720px">Please contact a hospital or licensed blood bank for immediate medical assistance. Submitting here does not guarantee donor availability. Every request is reviewed before public listing.</p>
<?php if ($success): ?>
<div class="alert alert-success form-card" role="status">Your request has been received for admin review. It is not public yet. Please stay in contact with the hospital or blood bank.</div>
<?php else: ?>
<?php if ($errors): ?><div class="alert alert-danger form-card" role="alert"><strong>Please review your submission.</strong><ul class="mb-0">
<?php foreach ($errors as $field=>$message): ?><li><?= e($field === 'general' ? $message : str_replace('_', ' ', ucfirst($field)) . ': ' . $message) ?></li><?php endforeach; ?>
</ul></div><?php endif; ?>
<div class="card shadow-sm form-card"><div class="card-body p-4">
<form method="post" action="request-blood.php" accept-charset="utf-8">
<input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
<input type="hidden" name="request_token" value="<?= e($token) ?>">
<div class="visually-hidden" aria-hidden="true"><label>Website<input name="website" tabindex="-1" autocomplete="off"></label></div>
<div class="row g-3">
<?php foreach (['requester_name'=>'Your full name','contact_phone'=>'Your phone (private)','hospital_name'=>'Hospital name','city'=>'City'] as $field=>$label): ?>
<div class="col-md-6"><label class="form-label" for="<?= e($field) ?>"><?= e($label) ?> *</label>
<input class="form-control" type="<?= $field === 'contact_phone' ? 'tel' : 'text' ?>" id="<?= e($field) ?>" name="<?= e($field) ?>" value="<?= e($values[$field]) ?>" maxlength="<?= $field === 'contact_phone' ? '20' : ($field === 'hospital_name' ? '150' : ($field === 'city' ? '100' : '120')) ?>" required></div>
<?php endforeach; ?>
<div class="col-md-6"><label class="form-label" for="blood_group">Blood group needed *</label>
<select id="blood_group" name="blood_group" class="form-select" required><option value="">Choose a group</option>
<?php foreach (BDF_GROUPS as $group): ?><option value="<?= e($group) ?>" <?= $values['blood_group'] === $group ? 'selected' : '' ?>><?= e($group) ?></option><?php endforeach; ?></select></div>
<div class="col-md-6"><label class="form-label" for="units_required">Units requested (1–10) *</label>
<input type="number" min="1" max="10" id="units_required" name="units_required" class="form-control" value="<?= e($values['units_required']) ?>" required></div>
<div class="col-md-6"><label class="form-label" for="needed_by">Needed by (India time) *</label>
<input type="datetime-local" id="needed_by" name="needed_by" class="form-control" value="<?= e($values['needed_by']) ?>" required></div>
<div class="col-md-6"><label class="form-label" for="urgency">Reported urgency *</label>
<select id="urgency" name="urgency" class="form-select" required>
<?php foreach (BDF_URGENCIES as $level): ?><option value="<?= e($level) ?>" <?= $values['urgency'] === $level ? 'selected' : '' ?>><?= e(ucfirst($level)) ?></option><?php endforeach; ?></select>
<div class="form-text">This is requester-reported, not clinically verified.</div></div>
<div class="col-12"><label class="form-label" for="notes">Additional information (optional)</label>
<textarea id="notes" name="notes" class="form-control" rows="3" maxlength="1000"><?= e($values['notes']) ?></textarea>
<div class="form-text">Do not include patient names, diagnoses, addresses or other sensitive health information.</div></div>
<div class="col-12"><p class="small text-muted">Your name, phone and private notes are used by authorized administrators to review this request. They are not published. If approved, the hospital name, city, blood group, units needed and deadline may be displayed publicly. Closed-request identifying details are intended to be removed under an approved retention policy; they are not automatically erased until maintenance is running.</p>
<div class="form-check mb-3">
  <input class="form-check-input" type="checkbox" name="privacy_acknowledged" id="privacy_acknowledged" value="1" required>
  <label class="form-check-label" for="privacy_acknowledged">I understand what request information is private and what could be published if approved.</label>
</div>
<button type="submit" class="btn btn-danger w-100">Submit for review</button></div>
</div></form></div></div>
<?php endif; ?>
</main><footer class="bg-light py-4 text-center text-muted">Blood Donor Finder · Review required before publication</footer></body></html>
