<?php
/* =============================================================
   search.php - Search donors by blood group and city
   PostgreSQL + PDO version
   ============================================================= */

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/lib/donor_search.php';
header('Cache-Control: no-store, max-age=0');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');

$blood_groups = BDF_DONOR_GROUPS;
$is_logged_in = isset($_SESSION['donor_id']);
$filters = bdf_donor_search_filters($_GET);
$blood_group = $filters['blood_group'];
$city = $filters['city'];
$page = $filters['page'];
$sort = $filters['sort'];
$searched = ($blood_group !== '' || $city !== '');
$donors = [];
$has_more = false;
$search_error = implode(' ', $filters['errors']);

if ($search_error === '') {
    try {
        $result = bdf_search_available_donors($pdo, $filters);
        $donors = $result['donors'];
        $has_more = $result['has_more'];
    } catch (PDOException $e) {
        error_log('Donor search failed.');
        $search_error = 'Unable to search donors right now. Please try again later.';
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Search Donors - Blood Donor Finder</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="donor-search.css">

</head>

<body class="donor-search-page">

<!-- NAVBAR -->
<nav class="navbar navbar-expand-lg navbar-dark bg-danger shadow-sm">

    <div class="container">

        <a class="navbar-brand fw-bold" href="index.php">
            🩸 Blood Donor Finder
        </a>

        <button class="navbar-toggler"
                type="button"
                data-bs-toggle="collapse"
                data-bs-target="#mainNav">

            <span class="navbar-toggler-icon"></span>

        </button>

        <div class="collapse navbar-collapse" id="mainNav">

            <ul class="navbar-nav ms-auto">

                <li class="nav-item">
                    <a class="nav-link" href="index.php">Home</a>
                </li>

                <li class="nav-item">
                    <a class="nav-link active" href="search.php">Search Donors</a>
                </li>

                <?php if ($is_logged_in): ?>

                    <li class="nav-item">
                        <a class="nav-link" href="dashboard.php">Dashboard</a>
                    </li>

                    <li class="nav-item">
                        <form method="post" action="logout.php" class="m-0"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><button type="submit" class="nav-link border-0 bg-transparent">Logout</button></form>
                    </li>

                <?php else: ?>

                    <li class="nav-item">
                        <a class="nav-link" href="register.php">Register</a>
                    </li>

                    <li class="nav-item">
                        <a class="nav-link" href="login.php">Login</a>
                    </li>

                <?php endif; ?>

                <li class="nav-item">
                    <a class="nav-link" href="admin/login.php">Admin</a>
                </li>

            </ul>

        </div>

    </div>

</nav>


<!-- MAIN CONTENT -->
<main class="container my-4 my-lg-5" id="search-main">

    <p class="text-center donor-search-kicker mb-2">DONOR DIRECTORY</p>
    <h1 class="text-center fw-bold mb-2">
        Find a Blood Donor
    </h1>
    <p class="text-center text-muted mb-4">Filter registered donors by blood group and city. Availability is self-reported and must be confirmed directly.</p>


    <!-- SEARCH FORM -->
    <div class="card shadow-sm border-0 rounded-4 mb-4 donor-search-filter-card">

        <div class="card-body p-4">

            <form method="GET"
                  action="search.php"
                  class="row g-3 align-items-end">

                <div class="col-md-3">

                    <label class="form-label" for="blood_group">
                        Blood Group
                    </label>

                    <select id="blood_group" name="blood_group" class="form-select">

                        <option value="">
                            Any blood group
                        </option>

                        <?php foreach ($blood_groups as $bg): ?>

                            <option value="<?php echo e($bg); ?>"
                                <?php echo ($blood_group === $bg) ? 'selected' : ''; ?>>

                                <?php echo e($bg); ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>


                <div class="col-md-4">

                    <label class="form-label" for="city">
                        City
                    </label>

                    <input
                        type="text"
                        name="city"
                        id="city"
                        maxlength="100"
                        class="form-control"
                        value="<?php echo e($city); ?>"
                        placeholder="e.g. Delhi"
                    >

                </div>


                <div class="col-md-3">
                    <label class="form-label" for="sort">Sort by</label>
                    <select class="form-select" name="sort" id="sort">
                        <option value="name" <?= $sort === 'name' ? 'selected' : '' ?>>Donor name</option>
                        <option value="city" <?= $sort === 'city' ? 'selected' : '' ?>>City</option>
                        <option value="recent" <?= $sort === 'recent' ? 'selected' : '' ?>>Recently joined</option>
                    </select>
                </div>

                <div class="col-md-2 d-grid">

                    <button type="submit"
                            class="btn btn-danger rounded-pill py-2">

                        🔍 Search

                    </button>

                </div>

            </form>
            <div class="d-flex flex-wrap gap-2 align-items-center mt-3" aria-label="Quick blood group filters">
                <span class="small text-muted fw-semibold me-1">Quick group:</span>
                <?php foreach ($blood_groups as $quickGroup): ?>
                    <a class="donor-search-chip <?= $blood_group === $quickGroup ? 'is-selected' : '' ?>" href="search.php?<?= e(bdf_donor_page_query(array_merge($filters, ['blood_group' => $quickGroup]), 1)) ?>" <?= $blood_group === $quickGroup ? 'aria-current="true"' : '' ?>><?= e($quickGroup) ?></a>
                <?php endforeach; ?>
                <a class="small ms-auto" href="search.php">Clear filters</a>
            </div>
        </div>

    </div>


    <!-- SEARCH ERROR -->
    <?php if ($search_error !== ""): ?>

        <div class="alert alert-danger" role="alert">
            <?php echo e($search_error); ?>
        </div>

    <?php else: ?>


        <!-- RESULTS HEADING -->
        <?php if ($searched): ?>

            <h5 class="mb-3">

                Showing <?php echo count($donors); ?> donor(s) on page <?php echo e($page); ?>

                <?php if ($blood_group !== ""): ?>

                    for blood group

                    <span class="text-danger">
                        <?php echo e($blood_group); ?>
                    </span>

                <?php endif; ?>

                <?php if ($city !== ""): ?>

                    in

                    <span class="text-danger">
                        <?php echo e($city); ?>
                    </span>

                <?php endif; ?>

            </h5>

        <?php else: ?>

            <h5 class="mb-3">
                Available registered donors
            </h5>

        <?php endif; ?>


        <!-- DONOR RESULTS -->
        <div class="row g-3 g-lg-4">

            <?php if (!$donors): ?>

                <div class="col-12">

                    <div class="alert alert-warning">

                        No available donors match these filters. Try a different blood group or city.

                    </div>

                </div>

            <?php endif; ?>


            <?php foreach ($donors as $donor): ?>

                <div class="col-md-6 col-lg-4">

                    <div class="card h-100 shadow-sm border-0 rounded-4 donor-result-card">

                        <div class="card-body p-4">

                            <div class="d-flex justify-content-between align-items-start mb-2">

                                <h5 class="card-title fw-bold mb-0">

                                    <?php echo e($donor['full_name']); ?>

                                </h5>

                                <span class="blood-badge">

                                    <?php echo e($donor['blood_group']); ?>

                                </span>

                            </div>


                            <p class="mb-1 text-muted">

                                📍 <?php echo e($donor['city']); ?>

                            </p>
                            <?php $publicPhone = bdf_donor_public_phone($donor); if ($publicPhone !== null): ?>
                                <p class="mb-2 text-muted">
                                    Phone (shared with consent):
                                    <a href="tel:<?= e($publicPhone) ?>"><?= e($publicPhone) ?></a>
                                </p>
                            <?php else: ?>
                                <p class="mb-2 text-muted">Contact number not shared publicly.</p>
                            <?php endif; ?>


                            <?php if ($donor['availability'] === 'Available'): ?>

                                <span class="badge bg-success">
                                    Available
                                </span>

                            <?php else: ?>

                                <span class="badge bg-secondary">
                                    Not Available
                                </span>

                            <?php endif; ?>

                        </div>

                    </div>

                </div>

            <?php endforeach; ?>

        </div>

    <?php endif; ?>


    <?php if ($search_error === '' && ($page > 1 || $has_more)): ?>
    <nav class="d-flex justify-content-center align-items-center gap-3 mt-4" aria-label="Donor search pages">
        <?php if ($page > 1): ?>
            <a class="btn btn-outline-danger rounded-pill" href="search.php?<?= e(bdf_donor_page_query($filters, $page - 1)) ?>">Previous</a>
        <?php endif; ?>
        <span class="text-muted">Page <?= e((string)$page) ?></span>
        <?php if ($has_more && $page < BDF_DONOR_MAX_PAGE): ?>
            <a class="btn btn-outline-danger rounded-pill" href="search.php?<?= e(bdf_donor_page_query($filters, $page + 1)) ?>">Next</a>
        <?php endif; ?>
    </nav>
    <?php endif; ?>

    <p class="text-center small text-muted mt-4 mb-0">A listing does not confirm donor suitability, clinical eligibility, or immediate availability. Contact a licensed blood bank for medical guidance.</p>

    <!-- REGISTER BUTTON -->
    <div class="text-center mt-5">

        <p class="text-muted">
            Are you a blood donor? Register and help save lives.
        </p>

        <a href="register.php"
           class="btn btn-danger rounded-pill px-4">

            Register as Donor

        </a>

    </div>

</main>


<!-- FOOTER -->
<footer class="bg-light py-4 text-center text-muted">

    <div class="container">

        <p class="mb-0">
            © <?php echo date("Y"); ?> Blood Donor Finder
        </p>

    </div>

</footer>


<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>
