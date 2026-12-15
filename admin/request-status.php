<?php
declare(strict_types=1);
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../lib/admin_requests.php';
header('Cache-Control: no-store, max-age=0');
header('Referrer-Policy: no-referrer');
if (!bdf_admin_requests_enabled()) {
    http_response_code(503); exit('Request management is not enabled yet.');
}
$adminId = bdf_admin_authenticate($pdo, $_SESSION['admin_id'] ?? null);
if ($adminId === null) { header('Location: login.php', true, 302); exit; }
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST'); http_response_code(405); exit('Method not allowed.');
}
csrf_require();
$id = bdf_admin_session_id($_POST['id'] ?? null);
$expected = $_POST['expected_status'] ?? null;
if ($id === null || !is_string($expected) || !array_key_exists($expected, BDF_TRANSITIONS)) {
    http_response_code(400); exit('Invalid moderation request.');
}
try {
    [$action,$reason] = bdf_moderation_input($_POST['action'] ?? null, $_POST['reason'] ?? null);
    if ($action === 'approved'
        && ($_POST['hospital_verified'] ?? null) !== '1') {
        throw new DomainException('Approval requires confirmation of hospital verification.');
    }
    if ($action === 'approved' && ($reason === null || strlen($reason) < 12)) {
        throw new DomainException('Record a brief verification method before approval (12+ characters).');
    }
    // The service compares expected status under SELECT ... FOR UPDATE,
    // atomically updating status and appending its audit event.
    if (!bdf_change_request_status($pdo, $id, $adminId, $action, $reason, $expected)) {
        http_response_code(404); exit('Request not found.');
    }
    $_SESSION['bdf_admin_request_notice'] = 'Request status updated successfully; audit event recorded.';
    header('Location: request-review.php?id='.$id, true, 303); exit;
} catch (InvalidArgumentException | DomainException $e) {
    $_SESSION['bdf_admin_request_notice'] = $e->getMessage();
    header('Location: request-review.php?id='.$id, true, 303); exit;
} catch (Throwable $e) {
    error_log('Moderation error: '.$e->getMessage());
    if ($pdo->inTransaction()) $pdo->rollBack();
    http_response_code(503); exit('Unable to update request. Please retry later.');
}
