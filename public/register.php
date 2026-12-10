<?php
session_start();

require_once __DIR__ . '/../shared/Database.php';

$error = '';
$success = false;

// Generate a CSRF token to protect the registration form.
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fullName = trim($_POST['full_name'] ?? '');
    $email = strtolower(trim($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';
    $csrfToken = $_POST['csrf_token'] ?? '';

    // Verify the form submission.
    if (!is_string($csrfToken) ||
        !hash_equals($_SESSION['csrf_token'], $csrfToken)) {
        $error = 'Invalid form submission. Please refresh the page.';
    } elseif ($fullName === '' || strlen($fullName) > 120) {
        $error = 'Please enter a name of 1 to 120 characters.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) ||
        strlen($email) > 255) {
        $error = 'Please enter a valid email address.';
    } elseif (strlen($password) < 12) {
        $error = 'Your password must be at least 12 characters long.';
    } elseif (strlen($password) > 72) {
        $error = 'Your password must not exceed 72 bytes.';
    } elseif ($password !== $confirmPassword) {
        $error = 'Your passwords do not match.';
    } else {
        try {
            $pdo = Database::getConnection();

            $passwordHash = password_hash($password, PASSWORD_DEFAULT);

            // Always assign the user role on the server.
            $sql = "
                INSERT INTO users (full_name, email, password_hash, role)
                VALUES (:full_name, :email, :password_hash, 'user')
            ";

            $stmt = $pdo->prepare($sql);

            $stmt->execute([
                ':full_name' => $fullName,
                ':email' => $email,
                ':password_hash' => $passwordHash
            ]);

            $success = true;

            // Rotate the CSRF token after successful registration.
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

        } catch (PDOException $e) {
            if ($e->getCode() === '23505') {
                $error = 'An account with that email address already exists.';
            } else {
                error_log('Registration database error: ' . $e->getMessage());
                $error = 'Registration failed. Please try again later.';
            }
        } catch (Throwable $e) {
            error_log('Registration error: ' . $e->getMessage());
            $error = 'Something went wrong. Please try again later.';
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create Account - Smart Asset Management</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>

<body>

<div class="auth-container">

    <div class="auth-card">

        <div class="auth-header">
            <h1>Smart Asset Management</h1>
            <p class="auth-subtitle">
                Create your account to start managing your digital assets.
            </p>
        </div>

        <?php if ($success): ?>

            <div class="alert alert-success">
                Registration successful!
            </div>

            <h2>Account Created</h2>

            <p>Your account has been created with the regular user role.</p>

            <p>You can now sign in using your new credentials.</p>

            <a href="login.php" class="btn btn-primary btn-block">
                Go to Login
            </a>

        <?php else: ?>

            <h2>Create an Account</h2>

            <p class="text-muted">
                Complete the form below to get started.
            </p>

            <?php if ($error !== ''): ?>

                <div class="alert alert-error">
                    <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
                </div>

            <?php endif; ?>

            <form method="POST" action="register.php">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>"
                >

                <div class="form-group">
                    <label for="full_name">Full Name</label>

                    <input
                        type="text"
                        id="full_name"
                        name="full_name"
                        maxlength="120"
                        placeholder="Enter your full name"
                        autocomplete="name"
                        required
                    >
                </div>

                <div class="form-group">
                    <label for="email">Email Address</label>

                    <input
                        type="email"
                        id="email"
                        name="email"
                        maxlength="255"
                        placeholder="you@example.com"
                        autocomplete="email"
                        required
                    >
                </div>

                <div class="form-group">
                    <label for="password">Password</label>

                    <input
                        type="password"
                        id="password"
                        name="password"
                        minlength="12"
                        maxlength="72"
                        placeholder="At least 12 characters"
                        autocomplete="new-password"
                        required
                    >

                    <small class="text-muted">
                        Your password must contain at least 12 characters.
                    </small>
                </div>

                <div class="form-group">
                    <label for="confirm_password">Confirm Password</label>

                    <input
                        type="password"
                        id="confirm_password"
                        name="confirm_password"
                        minlength="12"
                        maxlength="72"
                        placeholder="Re-enter your password"
                        autocomplete="new-password"
                        required
                    >
                </div>

                <button type="submit" class="btn btn-primary btn-block">
                    Create Account
                </button>

            </form>

            <div class="auth-footer">
                <p>
                    Already have an account?
                    <a href="login.php">Sign in</a>
                </p>
            </div>

        <?php endif; ?>

    </div>

</div>

</body>
</html>