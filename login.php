<?php
/* =============================================================
   login.php - Donor login (PostgreSQL + PDO)
   ============================================================= */

require 'db.php';

// If donor is already logged in, go to dashboard
if (isset($_SESSION['donor_id'])) {
    header("Location: dashboard.php");
    exit;
}

$error = "";
$email = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();

    $email    = trim($_POST['email'] ?? "");
    $password = $_POST['password'] ?? "";

    // 1. Basic validation
    if ($email === "" || $password === "") {

        $error = "Please enter both email and password.";

    } else {

        try {

            // 2. Find donor by email
            $stmt = $pdo->prepare(
                "SELECT id, full_name, password
                 FROM donors
                 WHERE email = :email"
            );

            $stmt->execute([
                'email' => $email
            ]);

            $donor = $stmt->fetch();

            // 3. Verify password
            if ($donor && password_verify($password, $donor['password'])) {

                // Regenerate session ID after login
                session_regenerate_id(true);

                $_SESSION['donor_id'] = $donor['id'];
                $_SESSION['donor_name'] = $donor['full_name'];

                // Update password hash if required
                if (password_needs_rehash(
                    $donor['password'],
                    PASSWORD_DEFAULT
                )) {

                    $new_hash = password_hash(
                        $password,
                        PASSWORD_DEFAULT
                    );

                    $up = $pdo->prepare(
                        "UPDATE donors
                         SET password = :password
                         WHERE id = :id"
                    );

                    $up->execute([
                        'password' => $new_hash,
                        'id' => $donor['id']
                    ]);
                }

                header("Location: dashboard.php");
                exit;

            } else {

                $error = "Invalid email or password.";
            }

        } catch (PDOException $e) {

            error_log($e->getMessage());
            $error = "Login service temporarily unavailable.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Donor Login - Blood Donor Finder</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

    <link rel="stylesheet" href="style.css">
</head>

<body>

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
                    <a class="nav-link" href="search.php">Search Donors</a>
                </li>

                <li class="nav-item">
                    <a class="nav-link" href="register.php">Register</a>
                </li>

                <li class="nav-item">
                    <a class="nav-link active" href="login.php">Login</a>
                </li>

                <li class="nav-item">
                    <a class="nav-link" href="admin/login.php">Admin</a>
                </li>

            </ul>

        </div>

    </div>

</nav>


<!-- LOGIN FORM -->
<div class="container my-5">

    <div class="card shadow-sm form-card mx-auto"
         style="max-width: 460px;">

        <div class="card-body p-4">

            <h3 class="text-center fw-bold text-danger mb-4">
                Donor Login
            </h3>

            <!-- Error message -->
            <?php if ($error): ?>

                <div class="alert alert-danger">
                    <?php echo e($error); ?>
                </div>

            <?php endif; ?>


            <form method="POST" action="login.php">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

                <div class="mb-3">

                    <label class="form-label">
                        Email
                    </label>

                    <input
                        type="email"
                        name="email"
                        class="form-control"
                        value="<?php echo e($email); ?>"
                        placeholder="your@email.com"
                        required
                    >

                </div>


                <div class="mb-3">

                    <label class="form-label">
                        Password
                    </label>

                    <input
                        type="password"
                        name="password"
                        class="form-control"
                        placeholder="Your password"
                        required
                    >

                </div>


                <button type="submit"
                        class="btn btn-danger w-100 rounded-pill py-2">

                    Login

                </button>

            </form>


            <p class="text-center text-muted mt-3 mb-0">

                New donor?

                <a href="register.php" class="text-danger">
                    Register here
                </a>

            </p>

        </div>

    </div>

</div>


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
