<?php
declare(strict_types=1);
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../lib/db_bootstrap.php';

/**
 * First-run setup: create the first administrator account.
 *
 * Only reachable while the admins table is empty, so it disappears as soon as
 * the site has an administrator. This lets a fresh database (new host, new
 * Postgres) become usable without running SQL or setting up an account by hand.
 */

header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');

if (bdf_has_admin($pdo)) {
    header('Location: login.php', true, 302);
    exit;
}

$errors = [];
$username = '';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    csrf_require();
    $username = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $confirm = (string) ($_POST['confirm'] ?? '');

    if (!preg_match('/^[A-Za-z0-9_.-]{3,50}$/D', $username)) {
        $errors[] = 'Username must be 3–50 characters: letters, numbers, dot, dash or underscore.';
    }
    if (strlen($password) < 10) {
        $errors[] = 'Choose a password of at least 10 characters.';
    }
    if ($password !== $confirm) {
        $errors[] = 'The two passwords do not match.';
    }

    if (!$errors) {
        try {
            // Re-check inside the insert attempt: never allow a second account
            // through this page if one appeared while the form was open.
            if (bdf_has_admin($pdo)) {
                $errors[] = 'An administrator account already exists. Please log in.';
            } else {
                $stmt = $pdo->prepare('INSERT INTO public.admins (username, password) VALUES (:username, :password) RETURNING id');
                $stmt->execute([
                    'username' => $username,
                    'password' => password_hash($password, PASSWORD_DEFAULT),
                ]);
                $id = (int) $stmt->fetchColumn();
                session_regenerate_id(true);
                $_SESSION['admin_id'] = $id;
                $_SESSION['admin_username'] = $username;
                header('Location: dashboard.php', true, 303);
                exit;
            }
        } catch (Throwable $e) {
            error_log('Admin setup failed: ' . $e->getMessage());
            $errors[] = 'Could not create the account. Please try again.';
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>First-time admin setup - Blood Donor Finder</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="../style.css" rel="stylesheet">
</head>
<body>
<nav class="navbar navbar-dark bg-danger shadow-sm">
    <div class="container">
        <a class="navbar-brand fw-bold" href="../index.php">Blood Donor Finder</a>
        <a href="../index.php" class="btn btn-outline-light btn-sm rounded-pill">Back to site</a>
    </div>
</nav>
<main class="container my-5">
    <div class="card shadow-sm border-0 rounded-4 mx-auto" style="max-width:520px">
        <div class="card-body p-4">
            <h1 class="h4 fw-bold text-danger mb-1">Create the administrator account</h1>
            <p class="text-muted small mb-4">
                This page is shown because no administrator exists yet. You will use these
                details to review emergency blood requests. It disappears once the account
                is created.
            </p>
            <?php if ($errors): ?>
                <div class="alert alert-danger" role="alert">
                    <ul class="mb-0"><?php foreach ($errors as $message): ?><li><?= e($message) ?></li><?php endforeach; ?></ul>
                </div>
            <?php endif; ?>
            <form method="post" action="setup.php">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <div class="mb-3">
                    <label for="username" class="form-label">Username</label>
                    <input id="username" name="username" class="form-control" value="<?= e($username) ?>" autocomplete="username" required>
                </div>
                <div class="mb-3">
                    <label for="password" class="form-label">Password (at least 10 characters)</label>
                    <input id="password" type="password" name="password" class="form-control" autocomplete="new-password" required>
                </div>
                <div class="mb-3">
                    <label for="confirm" class="form-label">Repeat password</label>
                    <input id="confirm" type="password" name="confirm" class="form-control" autocomplete="new-password" required>
                </div>
                <button type="submit" class="btn btn-danger w-100 rounded-pill py-2">Create admin account</button>
            </form>
        </div>
    </div>
</main>
</body>
</html>
