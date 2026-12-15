<?php
/* =============================================================
   blood-banks.php - Blood banks and live stock (eRaktKosh)
   -------------------------------------------------------------
   This page connects visitors to the official Government of India
   portal, eRaktKosh (MoHFW / C-DAC). It does not copy, scrape or
   store portal data: every number stays on the government site,
   which is the only authoritative source.
   ============================================================= */

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/lib/public_requests.php';

$is_logged_in = isset($_SESSION['donor_id']);

// Official eRaktKosh entry points (Government of India).
$eraktkosh_portal    = 'https://eraktkosh.mohfw.gov.in/eraktkoshPortal/#/';
$eraktkosh_stock     = 'https://eraktkosh.mohfw.gov.in/BLDAHIMS/bloodbank/stockAvailability.cnt';

header('Cache-Control: no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Blood Banks &amp; Live Stock (eRaktKosh) - Blood Donor Finder</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
</head>

<body>

<!-- ===================== NAVBAR ===================== -->
<nav class="navbar navbar-expand-lg navbar-dark bg-danger shadow-sm">
    <div class="container">

        <a class="navbar-brand fw-bold" href="index.php">
            🩸 Blood Donor Finder
        </a>

        <button class="navbar-toggler" type="button"
                data-bs-toggle="collapse" data-bs-target="#mainNav"
                aria-controls="mainNav" aria-expanded="false"
                aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="mainNav">
            <ul class="navbar-nav ms-auto">

                <li class="nav-item"><a class="nav-link" href="index.php">Home</a></li>
                <li class="nav-item"><a class="nav-link" href="search.php">Search Donors</a></li>

                <?php if (bdf_public_feature_enabled()): ?>
                <li class="nav-item"><a class="nav-link" href="requests.php">Blood Requests</a></li>
                <?php endif; ?>
                <?php if (bdf_submission_enabled()): ?>
                <li class="nav-item"><a class="nav-link" href="request-blood.php">Request Blood</a></li>
                <?php endif; ?>

                <li class="nav-item">
                    <a class="nav-link active" href="blood-banks.php">Blood Banks</a>
                </li>

                <?php if ($is_logged_in): ?>
                    <li class="nav-item"><a class="nav-link" href="dashboard.php">Dashboard</a></li>
                    <li class="nav-item">
                        <form method="post" action="logout.php" class="m-0">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <button type="submit" class="nav-link border-0 bg-transparent">Logout</button>
                        </form>
                    </li>
                <?php else: ?>
                    <li class="nav-item"><a class="nav-link" href="register.php">Register</a></li>
                    <li class="nav-item"><a class="nav-link" href="login.php">Login</a></li>
                <?php endif; ?>

                <li class="nav-item"><a class="nav-link" href="admin/login.php">Admin</a></li>

            </ul>
        </div>
    </div>
</nav>

<!-- ===================== HEADER ===================== -->
<section class="bg-white border-bottom">
    <div class="container py-5">
        <h1 class="h2 fw-bold text-danger mb-2">Blood banks &amp; live blood stock</h1>
        <p class="lead text-muted mb-0">
            Licensed blood centres across India update their stock on
            <strong>eRaktKosh</strong>, the Government of India portal run by the
            Ministry of Health and Family Welfare. The buttons below take you
            straight there.
        </p>
    </div>
</section>

<!-- ===================== LINKS ===================== -->
<section class="container my-5">

    <div class="alert alert-warning border-0 rounded-4">
        <strong>Please read:</strong> the stock figures are entered by each blood bank on the
        government portal and can change within minutes. Always call the blood bank before you
        travel, and confirm the group, the component and the price.
    </div>

    <div class="row g-4">

        <!-- 1: Live stock -->
        <div class="col-md-6">
            <div class="card h-100 shadow-sm border-0 rounded-4 p-3">
                <div class="card-body d-flex flex-column">
                    <div class="fs-1">🩸</div>
                    <h5 class="card-title fw-bold text-danger">Live blood stock availability</h5>
                    <p class="card-text text-muted flex-grow-1">
                        Choose your state, district, blood group and component to see which
                        blood banks have units available right now, with the time each
                        centre last updated its stock.
                    </p>
                    <a href="<?= e($eraktkosh_stock) ?>"
                       class="btn btn-danger rounded-pill fw-semibold"
                       target="_blank" rel="noopener noreferrer">
                        Check live stock &rarr;
                    </a>
                </div>
            </div>
        </div>

        <!-- 2: Directory -->
        <div class="col-md-6">
            <div class="card h-100 shadow-sm border-0 rounded-4 p-3">
                <div class="card-body d-flex flex-column">
                    <div class="fs-1">🏥</div>
                    <h5 class="card-title fw-bold text-danger">Blood centre directory</h5>
                    <p class="card-text text-muted flex-grow-1">
                        Find licensed blood banks and hospitals near you with their address
                        and contact number, using the
                        <em>Blood Center Directory</em> on the eRaktKosh portal.
                    </p>
                    <a href="<?= e($eraktkosh_portal) ?>"
                       class="btn btn-outline-danger rounded-pill fw-semibold"
                       target="_blank" rel="noopener noreferrer">
                        Open eRaktKosh portal &rarr;
                    </a>
                </div>
            </div>
        </div>

        <!-- 3: Camps -->
        <div class="col-md-6">
            <div class="card h-100 shadow-sm border-0 rounded-4 p-3">
                <div class="card-body d-flex flex-column">
                    <div class="fs-1">📅</div>
                    <h5 class="card-title fw-bold text-danger">Blood donation camps</h5>
                    <p class="card-text text-muted flex-grow-1">
                        See upcoming donation camps near you and register as a voluntary
                        donor, from the <em>Blood Donation Camps</em> section of the portal.
                    </p>
                    <a href="<?= e($eraktkosh_portal) ?>"
                       class="btn btn-outline-danger rounded-pill fw-semibold"
                       target="_blank" rel="noopener noreferrer">
                        See donation camps &rarr;
                    </a>
                </div>
            </div>
        </div>

        <!-- 4: Donor login / own records -->
        <div class="col-md-6">
            <div class="card h-100 shadow-sm border-0 rounded-4 p-3">
                <div class="card-body d-flex flex-column">
                    <div class="fs-1">🎫</div>
                    <h5 class="card-title fw-bold text-danger">Your donation record</h5>
                    <p class="card-text text-muted flex-grow-1">
                        Donated at a government blood bank? Use
                        <em>Donor Login</em> on the portal to see your donation history
                        and your next eligible date.
                    </p>
                    <a href="<?= e($eraktkosh_portal) ?>"
                       class="btn btn-outline-danger rounded-pill fw-semibold"
                       target="_blank" rel="noopener noreferrer">
                        Donor login &rarr;
                    </a>
                </div>
            </div>
        </div>

    </div>
</section>

<!-- ===================== URGENT NEED ===================== -->
<?php if (bdf_submission_enabled()): ?>
<section class="container mb-5">
    <div class="card border-0 shadow-sm rounded-4 bg-danger text-white">
        <div class="card-body p-4 d-flex flex-column flex-md-row align-items-md-center gap-3">
            <div class="fs-1">🚨</div>
            <div class="flex-grow-1">
                <h5 class="fw-bold mb-1">No stock nearby?</h5>
                <p class="mb-0">
                    Post an emergency request so registered donors in your city
                    can reach you.
                </p>
            </div>
            <a href="request-blood.php" class="btn btn-light text-danger rounded-pill px-4 fw-semibold">
                Request blood
            </a>
        </div>
    </div>
</section>
<?php endif; ?>

<!-- ===================== HOW THE LINK WORKS ===================== -->
<section class="container mb-5">
    <div class="card border-0 shadow-sm rounded-4">
        <div class="card-body p-4">
            <h5 class="fw-bold text-danger mb-3">Why isn't the stock shown on this page?</h5>
            <p class="text-muted mb-2">
                eRaktKosh does not publish a public feed of its data. Automated access to its
                database is issued only to licensed blood centres and to blood-bank software
                vendors approved by eRaktKosh, using credentials the portal itself generates.
                Copying the portal's pages instead would break the moment the portal changes
                and would show numbers without the portal's own timestamps.
            </p>
            <p class="text-muted mb-0">
                So this site links you to the official portal, which is always up to date and
                is the only source hospitals and blood banks rely on. If you run a blood
                centre and want its stock connected, write to
                <strong>eraktkosh@cdac.in</strong> for integration access.
            </p>
        </div>
    </div>
</section>

<!-- ===================== FOOTER ===================== -->
<footer class="bg-light py-4 text-center text-muted">
    <div class="container">
        <p class="mb-1">
            &copy; <?= date('Y') ?> Blood Donor Finder — Developed by <strong>Shivam Rai</strong>
        </p>
        <p class="small mb-0">
            Blood bank and stock information belongs to
            <a href="<?= e($eraktkosh_portal) ?>" target="_blank" rel="noopener noreferrer" class="link-secondary">
                eRaktKosh, Ministry of Health and Family Welfare, Government of India
            </a>.
        </p>
    </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>
