<?php
/* =============================================================
   admin/donors.php - Full donor list (PostgreSQL / PDO)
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

// Message shown after delete
$message = $_SESSION['admin_message'] ?? "";
unset($_SESSION['admin_message']);

// Strict, bounded pagination. Never interpolate user-controlled input into SQL.
$perPage = 25;
$rawPage = $_GET['page'] ?? '1';
$page = is_string($rawPage) && preg_match('/^[1-9][0-9]{0,7}$/D', $rawPage)
    ? (int)$rawPage : 1;
try {
    $total_donors = (int)$pdo->query("SELECT COUNT(*) FROM donors")->fetchColumn();
    $totalPages = max(1, (int)ceil($total_donors / $perPage));
    $page = min($page, $totalPages);
    $offset = ($page - 1) * $perPage;
    $stmt = $pdo->prepare(
        "SELECT id, full_name, email, phone, age, gender, blood_group,
                city, address, last_donation, availability
         FROM donors
         ORDER BY id DESC LIMIT :limit OFFSET :offset"
    );
    $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $donors = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $firstItem = $total_donors === 0 ? 0 : $offset + 1;
    $lastItem = min($total_donors, $offset + count($donors));

} catch (PDOException $e) {
    error_log("Admin donor list error: " . $e->getMessage());
    http_response_code(500);
    die("Unable to load donor list. Please try again later.");
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Donor List - Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../style.css">
</head>
<body>

<!-- ADMIN NAVBAR -->
<nav class="navbar navbar-expand-lg navbar-dark bg-danger shadow-sm">
    <div class="container">
        <a class="navbar-brand fw-bold" href="dashboard.php">🩸 Admin Panel</a>

        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#adminNav">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="adminNav">
            <ul class="navbar-nav ms-auto">
                <li class="nav-item">
                    <a class="nav-link" href="dashboard.php">Dashboard</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link active" href="donors.php">Donor List</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="../index.php" target="_blank">View Site</a>
                </li>
                <li class="nav-item">
                    <form method="post" action="../logout.php" class="m-0">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <button type="submit" class="nav-link border-0 bg-transparent">Logout</button>
                    </form>
                </li>
            </ul>
        </div>
    </div>
</nav>

<div class="container my-5">

    <h2 class="fw-bold text-danger mb-4">
        Donors (<?php echo e($total_donors); ?> total)
    </h2>

    <?php if ($message): ?>
        <div class="alert alert-info">
            <?php echo e($message); ?>
        </div>
    <?php endif; ?>

    <p class="text-muted small" aria-live="polite">Showing <?= e($firstItem) ?>–<?= e($lastItem) ?> of <?= e($total_donors) ?> donors. Page <?= e($page) ?> of <?= e($totalPages) ?>.</p>

    <div class="card shadow-sm border-0 rounded-4">
        <div class="card-body p-4">

            <div class="table-responsive">
                <table class="table table-hover align-middle">

                    <thead class="table-light">
                        <tr>
                            <th>ID</th>
                            <th>Name</th>
                            <th>Email</th>
                            <th>Phone</th>
                            <th>Age</th>
                            <th>Gender</th>
                            <th>Blood</th>
                            <th>City</th>
                            <th>Last Donation</th>
                            <th>Status</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php if (empty($donors)): ?>

                            <tr>
                                <td colspan="11" class="text-center text-muted py-4">
                                    No donors found. Import the sample data or register a donor.
                                </td>
                            </tr>

                        <?php else: ?>

                            <?php foreach ($donors as $row): ?>
                                <tr>
                                    <td><?php echo e($row['id']); ?></td>

                                    <td class="fw-semibold">
                                        <?php echo e($row['full_name']); ?>
                                    </td>

                                    <td><?php echo e($row['email']); ?></td>
                                    <td><?php echo e($row['phone']); ?></td>
                                    <td><?php echo e($row['age']); ?></td>
                                    <td><?php echo e($row['gender']); ?></td>

                                    <td>
                                        <span class="blood-badge">
                                            <?php echo e($row['blood_group']); ?>
                                        </span>
                                    </td>

                                    <td><?php echo e($row['city']); ?></td>

                                    <td>
                                        <?php
                                        echo $row['last_donation']
                                            ? e($row['last_donation'])
                                            : "—";
                                        ?>
                                    </td>

                                    <td>
                                        <?php if ($row['availability'] === 'Available'): ?>
                                            <span class="badge bg-success">Available</span>
                                        <?php else: ?>
                                            <span class="badge bg-secondary">Not Available</span>
                                        <?php endif; ?>
                                    </td>

                                    <td class="text-end">
                                        <form
                                            method="POST"
                                            action="delete.php"
                                            class="d-inline"
                                            onsubmit="return confirm('Delete this donor permanently?');"
                                        >
                                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                            <input
                                                type="hidden"
                                                name="id"
                                                value="<?php echo e($row['id']); ?>"
                                            >

                                            <button
                                                type="submit"
                                                class="btn btn-sm btn-danger rounded-pill px-3"
                                            >
                                                Delete
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>

                        <?php endif; ?>
                    </tbody>

                </table>
            </div>

        </div>
    </div>

    <?php if ($totalPages > 1): ?>
    <nav aria-label="Donor list pages" class="mt-4">
        <ul class="pagination justify-content-center flex-wrap gap-1">
            <li class="page-item <?= $page === 1 ? 'disabled' : '' ?>">
                <a class="page-link" href="donors.php?page=<?= max(1, $page - 1) ?>" <?= $page === 1 ? 'aria-disabled="true" tabindex="-1"' : '' ?>>Previous</a>
            </li>
            <?php for ($number = max(1, $page - 2); $number <= min($totalPages, $page + 2); $number++): ?>
            <li class="page-item <?= $number === $page ? 'active' : '' ?>">
                <a class="page-link" href="donors.php?page=<?= $number ?>" <?= $number === $page ? 'aria-current="page"' : '' ?>><?= $number ?></a>
            </li>
            <?php endfor; ?>
            <li class="page-item <?= $page === $totalPages ? 'disabled' : '' ?>">
                <a class="page-link" href="donors.php?page=<?= min($totalPages, $page + 1) ?>" <?= $page === $totalPages ? 'aria-disabled="true" tabindex="-1"' : '' ?>>Next</a>
            </li>
        </ul>
    </nav>
    <?php endif; ?>
</div>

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
