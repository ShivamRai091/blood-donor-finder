<?php
/* =============================================================
   index.php - Home page
   ============================================================= */
require 'db.php';   // Database connection + session
require_once __DIR__ . '/lib/public_requests.php';

// Check whether a donor is already logged in
$is_logged_in = isset($_SESSION['donor_id']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Blood Donor Finder</title>

    <!-- Bootstrap 5 CSS -->
    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >

    <!-- Custom CSS -->
    <link rel="stylesheet" href="style.css">
</head>

<body>

<!-- ===================== NAVBAR ===================== -->
<nav class="navbar navbar-expand-lg navbar-dark bg-danger shadow-sm">
    <div class="container">

        <a class="navbar-brand fw-bold" href="index.php">
            🩸 Blood Donor Finder
        </a>

        <!-- Mobile navigation button -->
        <button
            class="navbar-toggler"
            type="button"
            data-bs-toggle="collapse"
            data-bs-target="#mainNav"
            aria-controls="mainNav"
            aria-expanded="false"
            aria-label="Toggle navigation"
        >
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="mainNav">
            <ul class="navbar-nav ms-auto">

                <li class="nav-item">
                    <a class="nav-link active" href="index.php">
                        Home
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link" href="search.php">
                        Search Donors
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link" href="blood-banks.php">
                        Blood Banks
                    </a>
                </li>

                <?php if (bdf_public_feature_enabled()): ?>
                <li class="nav-item"><a class="nav-link" href="requests.php">Blood Requests</a></li>
                <?php endif; ?>
                <?php if (bdf_submission_enabled()): ?>
                <li class="nav-item"><a class="nav-link" href="request-blood.php">Request Blood</a></li>
                <?php endif; ?>

            <?php if ($is_logged_in): ?>

                    <li class="nav-item">
                        <a class="nav-link" href="dashboard.php">
                            Dashboard
                        </a>
                    </li>

                    <li class="nav-item">
                        <form method="post" action="logout.php" class="m-0"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><button type="submit" class="nav-link border-0 bg-transparent">Logout</button></form>
                    </li>

                <?php else: ?>

                    <li class="nav-item">
                        <a class="nav-link" href="register.php">
                            Register
                        </a>
                    </li>

                    <li class="nav-item">
                        <a class="nav-link" href="login.php">
                            Login
                        </a>
                    </li>

                <?php endif; ?>

                <li class="nav-item">
                    <a class="nav-link" href="admin/login.php">
                        Admin
                    </a>
                </li>

            </ul>
        </div>
    </div>
</nav>

<!-- ===================== HERO SECTION ===================== -->
<section class="hero text-center text-white d-flex align-items-center">
    <div class="container py-5">

        <h1 class="display-4 fw-bold">
            Donate Blood, Save a Life
        </h1>

        <p class="lead mx-auto hero-text">
            Blood Donor Finder connects patients with willing blood donors
            in their city. Register as a donor or search for a matching
            blood group near you in seconds.
        </p>

        <div class="d-flex flex-wrap justify-content-center gap-3 mt-4">

            <a
                href="search.php"
                class="btn btn-light btn-lg rounded-pill px-4 fw-semibold text-danger"
            >
                🔍 Search Donor
            </a>

            <?php if ($is_logged_in): ?>

                <a
                    href="dashboard.php"
                    class="btn btn-outline-light btn-lg rounded-pill px-4"
                >
                    My Dashboard
                </a>

            <?php else: ?>

                <a
                    href="register.php"
                    class="btn btn-light btn-lg rounded-pill px-4 fw-semibold text-danger"
                >
                    📝 Register
                </a>

                <a
                    href="login.php"
                    class="btn btn-outline-light btn-lg rounded-pill px-4"
                >
                    🔑 Login
                </a>

            <?php endif; ?>

        </div>

        <!-- Feature-gated emergency actions: visible, but never link to disabled routes. -->
        <div class="d-flex flex-wrap justify-content-center gap-3 mt-3" aria-label="Emergency blood request actions">
            <?php if (bdf_submission_enabled()): ?>
                <a href="request-blood.php" class="btn btn-warning btn-lg rounded-pill px-4 fw-semibold">
                    🚨 Emergency Blood Request
                </a>
            <?php else: ?>
                <button type="button" class="btn btn-light btn-lg rounded-pill px-4 fw-semibold" disabled aria-disabled="true" title="Emergency blood request submissions are not available yet">
                    🚨 Emergency Blood Request <span class="badge text-bg-secondary ms-1">Coming Soon</span>
                </button>
            <?php endif; ?>

            <?php if (bdf_public_feature_enabled()): ?>
                <a href="requests.php" class="btn btn-outline-light btn-lg rounded-pill px-4 fw-semibold">
                    📋 View Blood Requests
                </a>
            <?php else: ?>
                <button type="button" class="btn btn-outline-light btn-lg rounded-pill px-4 fw-semibold" disabled aria-disabled="true" title="Public blood request listings are not available yet">
                    📋 View Blood Requests <span class="badge text-bg-light ms-1">Coming Soon</span>
                </button>
            <?php endif; ?>
        </div>
        <?php if (!bdf_submission_enabled()): ?>
        <p class="small mt-3 mb-0 mx-auto hero-text">
            Emergency blood requests are not available yet. For urgent medical needs,
            contact a hospital or licensed blood bank directly.
        </p>
        <?php endif; ?>
    </div>
</section>

<!-- ===================== FEATURES ===================== -->
<section class="container my-5">
    <div class="row g-4 text-center">

        <!-- Feature 1: Donor Registration -->
        <div class="col-md-4">
            <div class="card h-100 shadow-sm border-0 rounded-4 p-3">
                <div class="card-body">

                    <div class="fs-1">🩸</div>

                    <h5 class="card-title fw-bold text-danger">
                        Register as Donor
                    </h5>

                    <p class="card-text text-muted">
                        Add your blood group, city and availability
                        to help people in need.
                    </p>

                </div>
            </div>
        </div>

        <!-- Feature 2: Search Donors -->
        <div class="col-md-4">
            <div class="card h-100 shadow-sm border-0 rounded-4 p-3">
                <div class="card-body">

                    <div class="fs-1">🔍</div>

                    <h5 class="card-title fw-bold text-danger">
                        Search Easily
                    </h5>

                    <p class="card-text text-muted">
                        Filter donors by blood group and city
                        and call them directly when they have
                        agreed to share their contact information.
                    </p>

                </div>
            </div>
        </div>

        <!-- Feature 3: Privacy -->
        <div class="col-md-4">
            <div class="card h-100 shadow-sm border-0 rounded-4 p-3">
                <div class="card-body">

                    <div class="fs-1">🔒</div>

                    <h5 class="card-title fw-bold text-danger">
                        Safe &amp; Simple
                    </h5>

                    <p class="card-text text-muted">
                        Passwords are securely hashed. Donors choose
                        whether to share their phone number publicly.
                    </p>

                </div>
            </div>
        </div>

    </div>
</section>

<!-- ===================== BLOOD BANKS (eRaktKosh) ===================== -->
<section class="container mb-5">
    <div class="card border-0 shadow-sm rounded-4">
        <div class="card-body p-4 d-flex flex-column flex-md-row align-items-md-center gap-3">

            <div class="fs-1">🏥</div>

            <div class="flex-grow-1">
                <h5 class="fw-bold text-danger mb-1">
                    Need a blood bank, not a donor?
                </h5>
                <p class="text-muted mb-0">
                    Check live blood stock and find licensed blood centres across India
                    on the Government's eRaktKosh portal.
                </p>
            </div>

            <a href="blood-banks.php" class="btn btn-danger rounded-pill px-4 fw-semibold">
                Open Blood Banks
            </a>

        </div>
    </div>
</section>

<!-- ===================== FOOTER ===================== -->
<footer class="bg-light py-4 text-center text-muted">
    <div class="container">

        <p class="mb-0">
            &copy; <?php echo date("Y"); ?> Blood Donor Finder —
            Developed by <strong>Shivam Rai</strong>
        </p>

    </div>
</footer>

<!-- Bootstrap 5 JavaScript -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>
