<?php
/* =============================================================
   register.php - New donor registration
   PostgreSQL + PDO version
   ============================================================= */

require 'db.php';

$errors = [];
$success = false;

// Allowed values
$blood_groups = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'];
$genders = ['Male', 'Female', 'Other'];

// Form values
$full_name = $email = $phone = $age = "";
$gender = $blood_group = $city = $address = "";
$last_donation = "";
$availability = "Available";
$share_phone_publicly = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();

    // 1. Reject array-valued and oversized POST fields before using string functions.
    // Lengths are byte limits to match the database column sizes.
    $limits = [
        'full_name' => 100, 'email' => 100, 'password' => 1024,
        'phone' => 15, 'age' => 3, 'gender' => 10, 'blood_group' => 5,
        'city' => 100, 'address' => 255, 'last_donation' => 10,
        'availability' => 20, 'share_phone_publicly' => 1,
    ];
    $fields = [];
    foreach ($limits as $key => $limit) {
        $value = $_POST[$key] ?? '';
        if (!is_string($value) || strlen($value) > $limit) {
            $errors[] = 'Invalid or oversized form field: ' . $key . '.';
            $value = '';
        }
        $fields[$key] = $value;
    }

    $full_name = trim($fields['full_name']);
    $email = trim($fields['email']);
    $password = $fields['password'];
    $phone = trim($fields['phone']);
    $age = trim($fields['age']);
    $gender = $fields['gender'];
    $blood_group = $fields['blood_group'];
    $city = trim($fields['city']);
    $address = trim($fields['address']);
    $last_donation = trim($fields['last_donation']);
    $availability = $fields['availability'] ?: 'Available';
    $share_phone_publicly = $fields['share_phone_publicly'] === '1';
    if ($fields['share_phone_publicly'] !== '' && $fields['share_phone_publicly'] !== '1') {
        $errors[] = 'Invalid phone-sharing preference.';
    }

    // 2. Validation
    if ($full_name === "" || preg_match('/[\\x00-\\x1F\\x7F]/', $full_name)) {
        $errors[] = "Full name is required.";
    }

    if ($email === "") {
        $errors[] = "Email is required.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Please enter a valid email address.";
    }

    if (strlen($password) < 12) {
        $errors[] = "Password must be at least 12 characters long.";
    }

    if (!preg_match('/^[0-9]{10}$/', $phone)) {
        $errors[] = "Phone number must be exactly 10 digits.";
    }

    if (!preg_match('/^[0-9]{2}$/D', $age) || (int)$age < 18 || (int)$age > 65) {
        $errors[] = "Age must be a number between 18 and 65.";
    }

    if (!in_array($gender, $genders, true)) {
        $errors[] = "Please select a valid gender.";
    }

    if (!in_array($blood_group, $blood_groups, true)) {
        $errors[] = "Please select a valid blood group.";
    }

    if ($city === "" || preg_match('/[\\x00-\\x1F\\x7F]/', $city)) {
        $errors[] = "City is required.";
    }

    if ($address === "" || preg_match('/[\\x00-\\x1F\\x7F]/', $address)) {
        $errors[] = "Address is required.";
    }

    if (!in_array($availability, ['Available', 'Not Available'], true)) {
        $errors[] = 'Please select a valid availability status.';
    }

    // Validate optional donation date
    if ($last_donation !== "") {
        $date = DateTime::createFromFormat('!Y-m-d', $last_donation);

        if (!$date || $date->format('Y-m-d') !== $last_donation || $last_donation > date('Y-m-d')) {
            $errors[] = "Last donation date is not valid.";
        }
    }

    // 3. Check duplicate email
    if (!$errors) {
        try {
            $check = $pdo->prepare(
                "SELECT id FROM donors WHERE email = :email"
            );

            $check->execute([
                'email' => $email
            ]);

            if ($check->fetch()) {
                $errors[] = "This email is already registered. Please login instead.";
            }

        } catch (PDOException $e) {
            error_log($e->getMessage());
            $errors[] = "Database error. Please try again.";
        }
    }

    // 4. Insert donor
    if (!$errors) {
        try {
            $hashed_password = password_hash(
                $password,
                PASSWORD_DEFAULT
            );

            $donation_value = ($last_donation === "")
                ? null
                : $last_donation;

            $stmt = $pdo->prepare(
                "INSERT INTO donors
                (
                    full_name,
                    email,
                    password,
                    phone,
                    age,
                    gender,
                    blood_group,
                    city,
                    address,
                    last_donation,
                    availability,
                    share_phone_publicly
                )
                VALUES
                (
                    :full_name,
                    :email,
                    :password,
                    :phone,
                    :age,
                    :gender,
                    :blood_group,
                    :city,
                    :address,
                    :last_donation,
                    :availability,
                    :share_phone_publicly
                )"
            );

            $stmt->execute([
                'full_name' => $full_name,
                'email' => $email,
                'password' => $hashed_password,
                'phone' => $phone,
                'age' => (int)$age,
                'gender' => $gender,
                'blood_group' => $blood_group,
                'city' => $city,
                'address' => $address,
                'last_donation' => $donation_value,
                'availability' => $availability,
                'share_phone_publicly' => $share_phone_publicly ? 'true' : 'false'
            ]);

            $success = true;

            // Clear form after successful registration
            $full_name = $email = $phone = $age = "";
            $gender = $blood_group = $city = $address = "";
            $last_donation = "";
            $availability = "Available";
            $share_phone_publicly = false;

        } catch (PDOException $e) {
            error_log($e->getMessage());
            $errors[] = "Something went wrong. Please try again.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Register as Donor - Blood Donor Finder</title>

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
                    <a class="nav-link active" href="register.php">Register</a>
                </li>

                <li class="nav-item">
                    <a class="nav-link" href="login.php">Login</a>
                </li>

                <li class="nav-item">
                    <a class="nav-link" href="admin/login.php">Admin</a>
                </li>

            </ul>

        </div>

    </div>

</nav>


<!-- REGISTRATION FORM -->
<div class="container my-5">

    <h2 class="text-center fw-bold text-danger mb-4">
        Donor Registration
    </h2>

    <!-- Success message -->
    <?php if ($success): ?>

        <div class="alert alert-success text-center form-card">

            Registration successful! You can now

            <a href="login.php" class="alert-link">
                login here
            </a>.

        </div>

    <?php endif; ?>


    <!-- Error messages -->
    <?php if ($errors): ?>

        <div class="alert alert-danger form-card">

            <strong>Please fix the following:</strong>

            <ul class="mb-0 mt-2">

                <?php foreach ($errors as $error): ?>

                    <li><?php echo e($error); ?></li>

                <?php endforeach; ?>

            </ul>

        </div>

    <?php endif; ?>


    <div class="card shadow-sm form-card">

        <div class="card-body p-4">

            <form method="POST" action="register.php" novalidate>
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

                <div class="row g-3">

                    <div class="col-md-6">

                        <label class="form-label">
                            Full Name <span class="required-star">*</span>
                        </label>

                        <input type="text"
                               name="full_name"
                               class="form-control"
                               value="<?php echo e($full_name); ?>"
                               placeholder="e.g. Rohan Sharma"
                               required>

                    </div>


                    <div class="col-md-6">

                        <label class="form-label">
                            Email <span class="required-star">*</span>
                        </label>

                        <input type="email"
                               name="email"
                               class="form-control"
                               value="<?php echo e($email); ?>"
                               placeholder="e.g. rohan@example.com"
                               required>

                    </div>


                    <div class="col-md-6">

                        <label class="form-label">
                            Password <span class="required-star">*</span>
                        </label>

                        <input type="password"
                               name="password"
                               class="form-control"
                               placeholder="Minimum 12 characters"
                               required>

                    </div>


                    <div class="col-md-6">

                        <label class="form-label">
                            Phone (10 digits) <span class="required-star">*</span>
                        </label>

                        <input type="text"
                               name="phone"
                               class="form-control"
                               value="<?php echo e($phone); ?>"
                               placeholder="e.g. 9876543210"
                               required>

                    </div>


                    <div class="col-md-3">

                        <label class="form-label">
                            Age <span class="required-star">*</span>
                        </label>

                        <input type="number"
                               name="age"
                               class="form-control"
                               min="18"
                               max="65"
                               value="<?php echo e($age); ?>"
                               placeholder="18 - 65"
                               required>

                    </div>


                    <div class="col-md-3">

                        <label class="form-label">
                            Gender <span class="required-star">*</span>
                        </label>

                        <select name="gender" class="form-select" required>

                            <option value="">-- Select --</option>

                            <?php foreach ($genders as $g): ?>

                                <option value="<?php echo e($g); ?>"
                                    <?php echo ($gender === $g) ? 'selected' : ''; ?>>

                                    <?php echo e($g); ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>


                    <div class="col-md-3">

                        <label class="form-label">
                            Blood Group <span class="required-star">*</span>
                        </label>

                        <select name="blood_group" class="form-select" required>

                            <option value="">-- Select --</option>

                            <?php foreach ($blood_groups as $bg): ?>

                                <option value="<?php echo e($bg); ?>"
                                    <?php echo ($blood_group === $bg) ? 'selected' : ''; ?>>

                                    <?php echo e($bg); ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>


                    <div class="col-md-3">

                        <label class="form-label">
                            City <span class="required-star">*</span>
                        </label>

                        <input type="text"
                               name="city"
                               class="form-control"
                               value="<?php echo e($city); ?>"
                               placeholder="e.g. Delhi"
                               required>

                    </div>


                    <div class="col-md-8">

                        <label class="form-label">
                            Address <span class="required-star">*</span>
                        </label>

                        <input type="text"
                               name="address"
                               class="form-control"
                               value="<?php echo e($address); ?>"
                               placeholder="Street, area, city"
                               required>

                    </div>


                    <div class="col-md-4">

                        <label class="form-label">
                            Last Donation Date
                        </label>

                        <input type="date"
                               name="last_donation"
                               class="form-control"
                               value="<?php echo e($last_donation); ?>">

                        <small class="text-muted">
                            Leave empty if never donated.
                        </small>

                    </div>


                    <div class="col-md-4">

                        <label class="form-label">
                            Availability <span class="required-star">*</span>
                        </label>

                        <select name="availability"
                                class="form-select"
                                required>

                            <option value="Available"
                                <?php echo ($availability === 'Available') ? 'selected' : ''; ?>>

                                Available

                            </option>

                            <option value="Not Available"
                                <?php echo ($availability === 'Not Available') ? 'selected' : ''; ?>>

                                Not Available

                            </option>

                        </select>

                    </div>

                </div>


                <div class="mt-3">
                    <div class="form-check">
                        <input type="checkbox" class="form-check-input" id="share_phone_publicly"
                               name="share_phone_publicly" value="1"
                               <?= $share_phone_publicly ? 'checked' : '' ?>>
                        <label class="form-check-label" for="share_phone_publicly">
                            I consent to displaying my phone number in public donor search results.
                        </label>
                    </div>
                    <small class="text-muted">Optional, unchecked by default. Anyone can see your number if enabled.
                    You can turn it off from your dashboard at any time.</small>
                </div>

                <div class="text-center mt-4">

                    <button type="submit"
                            class="btn btn-danger btn-lg rounded-pill px-5">

                        Register

                    </button>

                </div>


                <p class="text-center text-muted mt-3 mb-0">

                    Already registered?

                    <a href="login.php" class="text-danger">
                        Login here
                    </a>

                </p>

            </form>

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
