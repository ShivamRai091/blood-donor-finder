<?php
/* =============================================================
   admin/dashboard.php - Admin dashboard (PostgreSQL / PDO)
   ============================================================= */

require_once __DIR__ . '/../db.php';
header_remove('X-Powered-By');
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
require_once __DIR__ . '/../lib/admin_requests.php';
require_once __DIR__ . '/../lib/admin_analytics.php';

// Only admins allowed
if (bdf_admin_authenticate($pdo, $_SESSION['admin_id'] ?? null) === null) {
    header("Location: login.php");
    exit;
}

try {
    // Total donors
    $stmt = $pdo->query("SELECT COUNT(*) AS c FROM donors");
    $total_donors = $stmt->fetch()['c'];

    // Available donors
    $stmt = $pdo->query(
        "SELECT COUNT(*) AS c FROM donors WHERE availability = 'Available'"
    );
    $available_donors = $stmt->fetch()['c'];

    // Not available donors
    $stmt = $pdo->query(
        "SELECT COUNT(*) AS c FROM donors WHERE availability = 'Not Available'"
    );
    $not_available_donors = $stmt->fetch()['c'];

    // Total cities
    $stmt = $pdo->query(
        "SELECT COUNT(DISTINCT city) AS c FROM donors"
    );
    $total_cities = $stmt->fetch()['c'];

    // Five newest donors
    $stmt = $pdo->query(
        "SELECT id, full_name, blood_group, city, phone, availability
         FROM donors
         ORDER BY id DESC
         LIMIT 5"
    );

    $recent = $stmt->fetchAll();

} catch (PDOException $e) {
    error_log("Admin dashboard error: " . $e->getMessage());
    http_response_code(500);
    die("Unable to load dashboard. Please try again later.");
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Admin Dashboard - Blood Donor Finder</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../style.css">
    <link rel="stylesheet" href="../analytics.css">
</head>
<body class="analytics-page admin-home-page">

<!-- ADMIN NAVBAR -->
<nav class="navbar navbar-expand-lg navbar-dark bg-danger shadow-sm" aria-label="Admin navigation">
    <div class="container">
        <a class="navbar-brand fw-bold" href="dashboard.php">🩸 Blood Donor Finder</a>

        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#adminNav" aria-controls="adminNav" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="adminNav">
            <ul class="navbar-nav ms-auto">
                <li class="nav-item">
                    <a class="nav-link active" href="dashboard.php">Dashboard</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="donors.php">Donor List</a>
                </li>
                <?php if (bdf_admin_requests_enabled()): ?>
                <li class="nav-item">
                    <a class="nav-link" href="requests.php">Blood Requests</a>
                </li>
                <?php endif; ?>
                <li class="nav-item">
                    <a class="nav-link" href="feature-settings.php">Request Settings</a>
                </li>
                <?php if (bdf_admin_analytics_ui_enabled()): ?>
                <li class="nav-item">
                    <a class="nav-link" href="analytics.php">Analytics</a>
                </li>
                <?php endif; ?>
                <li class="nav-item">
                    <a class="nav-link" href="../index.php" target="_blank">View Site</a>
                </li>
                <li class="nav-item">
                    <form method="post" action="../logout.php" class="m-0"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><button type="submit" class="nav-link border-0 bg-transparent">Logout</button></form>
                </li>
            </ul>
        </div>
    </div>
</nav>

<main id="main-content" class="container py-4 py-lg-5">

    <p class="analytics-eyebrow mb-2">ADMIN · DONOR OPERATIONS</p>
    <h1 class="fw-bold mb-2">Admin Dashboard</h1>

    <p class="text-muted mb-4">
        Welcome, <?php echo e($_SESSION['admin_username']); ?>. Here is your donor network at a glance.
    </p>

    <!-- STAT CARDS -->
    <div class="row g-3 mb-4" aria-label="Donor summary metrics">

        <div class="col-sm-6 col-xl-3">
            <section class="analytics-stat analytics-stat-total h-100" aria-label="Total Donors">
                <p class="analytics-stat-name mb-2">Total Donors</p>
                <p class="analytics-stat-number mb-0">
                        <?php echo e($total_donors); ?>
                    </p>
            </section>
        </div>

        <div class="col-sm-6 col-xl-3">
            <section class="analytics-stat analytics-stat-fulfilled h-100" aria-label="Available Donors">
                <p class="analytics-stat-name mb-2">Available Donors</p>
                <p class="analytics-stat-number mb-0">
                        <?php echo e($available_donors); ?>
                    </p>
            </section>
        </div>

        <div class="col-sm-6 col-xl-3">
            <section class="analytics-stat analytics-stat-pending h-100" aria-label="Not Available">
                <p class="analytics-stat-name mb-2">Not Available</p>
                <p class="analytics-stat-number mb-0">
                        <?php echo e($not_available_donors); ?>
                    </p>
            </section>
        </div>

        <div class="col-sm-6 col-xl-3">
            <section class="analytics-stat analytics-stat-units h-100" aria-label="Cities Covered">
                <p class="analytics-stat-name mb-2">Cities Covered</p>
                <p class="analytics-stat-number mb-0">
                        <?php echo e($total_cities); ?>
                    </p>
            </section>
        </div>

    </div>

    <?php if (bdf_admin_requests_enabled()): ?>
    <div class="alert alert-light border d-flex justify-content-between align-items-center mb-4">
        <span><strong>Emergency request moderation</strong> — review submitted requests before publication.</span>
        <a href="requests.php" class="btn btn-outline-danger">Manage Requests</a>
    </div>
    <?php endif; ?>

    <!-- RECENT DONORS -->
    <section class="analytics-panel admin-home-donors">
        <div>

            <div class="d-flex justify-content-between align-items-center mb-3">
                <h2 class="h5 fw-bold mb-0">Newest Donors</h2>

                <a href="donors.php" class="btn btn-outline-danger btn-sm rounded-pill px-3">
                    View Full List
                </a>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <caption class="visually-hidden">Five newest registered donors, including private contact details for administrators only</caption>

                    <thead class="table-light">
                        <tr>
                            <th>ID</th>
                            <th>Name</th>
                            <th>Blood Group</th>
                            <th>City</th>
                            <th>Phone</th>
                            <th>Status</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php if (empty($recent)): ?>

                            <tr>
                                <td colspan="6" class="text-center text-muted py-4">
                                    No donors registered yet.
                                </td>
                            </tr>

                        <?php else: ?>

                            <?php foreach ($recent as $row): ?>
                                <tr>
                                    <td><?php echo e($row['id']); ?></td>

                                    <td class="fw-semibold">
                                        <?php echo e($row['full_name']); ?>
                                    </td>

                                    <td>
                                        <span class="blood-badge">
                                            <?php echo e($row['blood_group']); ?>
                                        </span>
                                    </td>

                                    <td><?php echo e($row['city']); ?></td>

                                    <td><?php echo e($row['phone']); ?></td>

                                    <td>
                                        <?php if ($row['availability'] === 'Available'): ?>
                                            <span class="badge bg-success">Available</span>
                                        <?php else: ?>
                                            <span class="badge bg-secondary">Not Available</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>

                        <?php endif; ?>
                    </tbody>

                </table>
            </div>

        </div>
    </section>

</main>

<footer class="bg-light py-4 text-center text-muted">
    <div class="container">
        <p class="mb-0">
            © <?php echo date("Y"); ?> Blood Donor Finder — Admin
        </p>
    </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
