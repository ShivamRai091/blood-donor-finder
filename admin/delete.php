<?php
/* =============================================================
   admin/delete.php - Delete donor (PostgreSQL / PDO)
   POST only, admin only
   ============================================================= */

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../lib/admin_requests.php';
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');

// Only admins allowed
if (bdf_admin_authenticate($pdo, $_SESSION['admin_id'] ?? null) === null) {
    header("Location: login.php");
    exit;
}

// Only accept POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit('Method not allowed.');
}

csrf_require();

// Strict integer ID parsing: never accept fractional/exponent forms or arrays.
$id = bdf_admin_session_id($_POST['id'] ?? null);
if ($id === null) {
    $_SESSION['admin_message'] = 'Invalid donor id.';
    header('Location: donors.php', true, 303);
    exit;
}

try {
    // Delete donor using prepared statement
    $stmt = $pdo->prepare("DELETE FROM donors WHERE id = :id");

    $stmt->execute([
        ':id' => $id
    ]);

    if ($stmt->rowCount() > 0) {
        $_SESSION['admin_message'] = "Donor #$id deleted successfully.";
    } else {
        $_SESSION['admin_message'] = "Donor not found or already deleted.";
    }

} catch (PDOException $e) {
    error_log("Donor delete error: " . $e->getMessage());
    $_SESSION['admin_message'] = "Unable to delete donor. Please try again.";
}

header("Location: donors.php", true, 303);
exit;
?>
