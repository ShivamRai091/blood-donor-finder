<?php
/* =============================================================
   dashboard.php - Donor dashboard (PostgreSQL / PDO)
   ============================================================= */

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/lib/donor_profile.php';
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');

if (!isset($_SESSION['donor_id']) || !filter_var($_SESSION['donor_id'], FILTER_VALIDATE_INT)) {
    header('Location: login.php', true, 302);
    exit;
}
$donor_id = (int)$_SESSION['donor_id'];
$message = isset($_SESSION['profile_saved']) ? 'Profile updated successfully.' : '';
unset($_SESSION['profile_saved']);
$error = '';
$blood_groups = BDF_PROFILE_GROUPS;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    csrf_require();
    $validation = bdf_validate_donor_profile($_POST);
    if ($validation['errors']) {
        $error = implode(' ', $validation['errors']);
    } else {
        try {
            if (bdf_update_donor_profile($pdo, $donor_id, $validation['data'])) {
                // Post-redirect-get prevents duplicate submissions on refresh.
                $_SESSION['profile_saved'] = true;
                header('Location: dashboard.php', true, 303);
                exit;
            }
            $error = 'Account not found. Please sign in again.';
        } catch (PDOException $e) {
            error_log('Donor profile update failed.');
            $error = 'Update failed. Please try again.';
        }
    }
} elseif (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    header('Allow: GET, POST');
    http_response_code(405);
    exit('Method not allowed.');
}

// Load latest donor details
try {
    $stmt = $pdo->prepare("SELECT * FROM donors WHERE id = :id");
    $stmt->execute([':id' => $donor_id]);
    $donor = $stmt->fetch();
} catch (PDOException $e) {
    error_log("Donor dashboard error: " . $e->getMessage());
    http_response_code(500);
    die("Unable to load your profile. Please try again later.");
}

// If account was deleted by admin, log donor out
if (!$donor) {
    $_SESSION = [];
    session_destroy();
    header("Location: login.php");
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>My Dashboard - Blood Donor Finder</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
</head>
<body>

<!-- NAVBAR -->
<nav class="navbar navbar-expand-lg navbar-dark bg-danger shadow-sm">
    <div class="container">
        <a class="navbar-brand fw-bold" href="index.php">🩸 Blood Donor Finder</a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="mainNav">
            <ul class="navbar-nav ms-auto">
                <li class="nav-item"><a class="nav-link" href="index.php">Home</a></li>
                <li class="nav-item"><a class="nav-link" href="search.php">Search Donors</a></li>
                <li class="nav-item"><a class="nav-link active" href="dashboard.php">Dashboard</a></li>
                <li class="nav-item"><form method="post" action="logout.php" class="m-0"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><button type="submit" class="nav-link border-0 bg-transparent">Logout</button></form></li>
            </ul>
        </div>
    </div>
</nav>

<div class="container my-5">

    <!-- Welcome message -->
    <div class="mb-4">
        <h2 class="fw-bold text-danger">
            Welcome, <?php echo e($donor['full_name']); ?> 👋
        </h2>
        <p class="text-muted mb-0">Manage your donor profile below.</p>
    </div>

    <?php if ($message): ?>
        <div class="alert alert-success"><?php echo e($message); ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert alert-danger"><?php echo e($error); ?></div>
    <?php endif; ?>

    <div class="row g-4">

        <!-- Left: profile information -->
        <div class="col-lg-7">
            <div class="card shadow-sm border-0 rounded-4">
                <div class="card-body p-4">
                    <h5 class="fw-bold mb-3">My Details</h5>

                    <div class="row g-3">
                        <div class="col-sm-6">
                            <div class="p-3 bg-light rounded-3">
                                <small class="text-muted d-block">Blood Group</small>
                                <span class="blood-badge mt-1">
                                    <?php echo e($donor['blood_group']); ?>
                                </span>
                            </div>
                        </div>

                        <div class="col-sm-6">
                            <div class="p-3 bg-light rounded-3">
                                <small class="text-muted d-block">City</small>
                                <strong><?php echo e($donor['city']); ?></strong>
                            </div>
                        </div>

                        <div class="col-sm-6">
                            <div class="p-3 bg-light rounded-3">
                                <small class="text-muted d-block">Availability</small>
                                <?php if ($donor['availability'] === 'Available'): ?>
                                    <span class="badge bg-success mt-1">Available</span>
                                <?php else: ?>
                                    <span class="badge bg-secondary mt-1">Not Available</span>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="col-sm-6">
                            <div class="p-3 bg-light rounded-3">
                                <small class="text-muted d-block">Last Donation</small>
                                <strong>
                                    <?php echo $donor['last_donation']
                                        ? e($donor['last_donation'])
                                        : "Never donated"; ?>
                                </strong>
                            </div>
                        </div>

                        <div class="col-sm-6">
                            <div class="p-3 bg-light rounded-3">
                                <small class="text-muted d-block">Email</small>
                                <strong><?php echo e($donor['email']); ?></strong>
                            </div>
                        </div>

                        <div class="col-sm-6">
                            <div class="p-3 bg-light rounded-3">
                                <small class="text-muted d-block">Phone</small>
                                <strong><?php echo e($donor['phone']); ?></strong>
                            </div>
                        </div>

                        <div class="col-sm-6">
                            <div class="p-3 bg-light rounded-3">
                                <small class="text-muted d-block">Age / Gender</small>
                                <strong>
                                    <?php echo e($donor['age']); ?> /
                                    <?php echo e($donor['gender']); ?>
                                </strong>
                            </div>
                        </div>

                        <div class="col-sm-6">
                            <div class="p-3 bg-light rounded-3">
                                <small class="text-muted d-block">Address</small>
                                <strong><?php echo e($donor['address']); ?></strong>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Right: update form -->
        <div class="col-lg-5">
            <div class="card shadow-sm border-0 rounded-4">
                <div class="card-body p-4">
                    <h5 class="fw-bold mb-3">Update Profile</h5>

                    <form method="POST" action="dashboard.php">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

                        <div class="mb-3">
                            <label for="profile_city" class="form-label">City</label>
                            <input
                                type="text"
                                name="city"
                                id="profile_city"
                                maxlength="100"
                                class="form-control"
                                value="<?php echo e($donor['city']); ?>"
                                required
                            >
                        </div>

                        <div class="mb-3">
                            <label for="profile_blood_group" class="form-label">Blood Group</label>
                            <select id="profile_blood_group" name="blood_group" class="form-select" required>
                                <?php foreach ($blood_groups as $bg): ?>
                                    <option
                                        value="<?php echo e($bg); ?>"
                                        <?php echo ($donor['blood_group'] === $bg) ? 'selected' : ''; ?>
                                    >
                                        <?php echo e($bg); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="mb-3">
                            <label for="profile_availability" class="form-label">Availability</label>
                            <select id="profile_availability" name="availability" class="form-select" required>
                                <option value="Available"
                                    <?php echo ($donor['availability'] === 'Available') ? 'selected' : ''; ?>>
                                    Available
                                </option>
                                <option value="Not Available"
                                    <?php echo ($donor['availability'] === 'Not Available') ? 'selected' : ''; ?>>
                                    Not Available
                                </option>
                            </select>
                        </div>

                        <div class="mb-3">
                            <label for="profile_last_donation" class="form-label">Last donation date</label>
                            <input type="date" id="profile_last_donation" name="last_donation" class="form-control"
                                   max="<?= e(date('Y-m-d')) ?>"
                                   value="<?= e($donor['last_donation'] ?? '') ?>">
                            <div class="form-text">Optional. Update when you donate; a date does not confirm medical eligibility.</div>
                        </div>

                        <div class="alert alert-light border small" role="note">
                            <strong>Public directory status:</strong>
                            <?= $donor['availability'] === 'Available' ? 'Your profile is listed as available.' : 'Your profile is not listed while unavailable.' ?>
                            Only your name, blood group and city appear publicly unless you opt in to phone sharing.
                        </div>

                        <div class="mb-3 form-check">
                            <input type="checkbox" class="form-check-input" id="share_phone_publicly"
                                   name="share_phone_publicly" value="1"
                                   <?= in_array($donor['share_phone_publicly'], [true, 't', '1', 1], true) ? 'checked' : '' ?>>
                            <label for="share_phone_publicly" class="form-check-label">
                                Show my phone number in public donor search results
                            </label>
                            <div class="form-text">Optional. Anyone can view your number when enabled.
                            Uncheck to revoke consent. Changing availability to Not Available also hides your listing.</div>
                        </div>

                        <button type="submit" class="btn btn-danger w-100 rounded-pill py-2">
                            Save Changes
                        </button>
                    </form>

                    <form method="post" action="logout.php" class="mt-3"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><button type="submit" class="btn btn-outline-danger w-100 rounded-pill py-2">Logout</button></form>
                </div>
            </div>
        </div>

    </div>
</div>

<footer class="bg-light py-4 text-center text-muted">
    <div class="container">
        <p class="mb-0">© <?php echo date("Y"); ?> Blood Donor Finder</p>
    </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
