<?php
declare(strict_types=1);

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../lib/db_bootstrap.php';

// Redirect authenticated admins.
if (isset($_SESSION['admin_id'])) {
    header('Location: dashboard.php');
    exit;
}

// A fresh database has no administrator yet: offer first-time setup instead.
if (!bdf_has_admin($pdo)) {
    header('Location: setup.php', true, 302);
    exit;
}

$error = '';
$username = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $username = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    if ($username === '' || $password === '') {
        $error = 'Please enter username and password.';
    } else {
        try {
            $stmt = $pdo->prepare(
                'SELECT id, username, password
                 FROM admins
                 WHERE username = :username
                 LIMIT 1'
            );

            $stmt->execute(['username' => $username]);
            $admin = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($admin && password_verify($password, $admin['password'])) {
                session_regenerate_id(true);

                $_SESSION['admin_id'] = $admin['id'];
                $_SESSION['admin_username'] = $admin['username'];

                header('Location: dashboard.php');
                exit;
            }

            $error = 'Invalid username or password.';
        } catch (PDOException $e) {
            error_log('Admin login database error: ' . $e->getMessage());
            http_response_code(500);
            $error = 'Unable to log in right now. Please try again later.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Admin Login - Blood Donor Finder</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../style.css">
</head>
<body>

<nav class="navbar navbar-dark bg-danger shadow-sm">
    <div class="container">
        <a class="navbar-brand fw-bold" href="../index.php">
            Blood Donor Finder
        </a>
        <a href="../index.php" class="btn btn-outline-light btn-sm rounded-pill">
            Back to Site
        </a>
    </div>
</nav>

<main class="container my-5">
    <div class="card shadow-sm border-0 rounded-4 mx-auto" style="max-width:460px;">
        <div class="card-body p-4">

            <h3 class="text-center fw-bold text-danger mb-1">Admin Panel</h3>
            <p class="text-center text-muted mb-4">Login to manage donors</p>

            <?php if ($error !== ''): ?>
                <div class="alert alert-danger" role="alert">
                    <?= e($error) ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="login.php">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <div class="mb-3">
                    <label for="username" class="form-label">Username</label>
                    <input
                        id="username"
                        type="text"
                        name="username"
                        class="form-control"
                        value="<?= e($username) ?>"
                        autocomplete="username"
                        required
                    >
                </div>

                <div class="mb-3">
                    <label for="password" class="form-label">Password</label>
                    <input
                        id="password"
                        type="password"
                        name="password"
                        class="form-control"
                        autocomplete="current-password"
                        required
                    >
                </div>

                <button type="submit"
                        class="btn btn-danger w-100 rounded-pill py-2">
                    Login
                </button>
            </form>

        </div>
    </div>
</main>

<footer class="bg-light py-4 text-center text-muted">
    <div class="container">
        <p class="mb-0">
            &copy; <?= date('Y') ?> Blood Donor Finder - Admin
        </p>
    </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>