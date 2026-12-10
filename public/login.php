<?php
session_start();

require_once __DIR__ . '/../shared/Database.php';

$error = '';
$success = false;
$welcomeName = '';

// Generate a CSRF token for the login form.
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Check whether someone is already logged in.
if (isset($_SESSION['user_id'])) {
    $success = true;
    $welcomeName = $_SESSION['user_name'] ?? 'User';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$success) {
    $email = strtolower(trim($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';
    $csrfToken = $_POST['csrf_token'] ?? '';

    if (!is_string($csrfToken) ||
        !hash_equals($_SESSION['csrf_token'], $csrfToken)) {
        $error = 'Invalid form submission. Please refresh the page.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Invalid email address or password.';
    } else {
        try {
            $pdo = Database::getConnection();

            $stmt = $pdo->prepare("
                SELECT id, email, password_hash, full_name, role,
                       two_factor_method
                FROM users
                WHERE email = :email
                LIMIT 1
            ");

            $stmt->execute([':email' => $email]);
            $user = $stmt->fetch();

            // Use a generic error so we don't reveal whether an
            // email address exists in the database.
            if (!$user || !password_verify($password, $user['password_hash'])) {
                $error = 'Invalid email address or password.';
            } elseif ($user['two_factor_method'] !== 'none') {
                // Never allow users with 2FA enabled to bypass it.
                $error = 'This account requires additional verification. Two-factor login will be implemented next.';
            } else {
                // Create a fresh session ID after authentication.
                session_regenerate_id(true);

                $_SESSION['user_id'] = (string) $user['id'];
                $_SESSION['user_email'] = $user['email'];
                $_SESSION['user_name'] = $user['full_name'];
                $_SESSION['user_role'] = $user['role'];

                // Rotate the CSRF token after successful login.
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                header('Location: dashboard.php');
                exit;
            }
        } catch (Throwable $e) {
            error_log('Login error: ' . $e->getMessage());
            $error = 'Login is temporarily unavailable. Please try again later.';
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Smart Asset Management</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>

<body>

<div class="auth-container">

    <div class="auth-card">

        <div class="auth-header">
            <h1>Smart Asset Management</h1>
            <p class="auth-subtitle">
                Securely manage and search your digital assets.
            </p>
        </div>

        <?php if ($success): ?>

            <div class="alert alert-success">
                Login successful!
            </div>

            <h2>Welcome, <?= htmlspecialchars($welcomeName, ENT_QUOTES, 'UTF-8') ?>!</h2>

            <p>You are successfully authenticated.</p>

            <a href="dashboard.php" class="btn btn-primary">
                Go to Dashboard
            </a>

        <?php else: ?>

            <h2>Sign In</h2>

            <p class="text-muted">
                Enter your account credentials to continue.
            </p>

            <?php if ($error !== ''): ?>

                <div class="alert alert-error">
                    <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
                </div>

            <?php endif; ?>

            <form method="POST" action="login.php">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>"
                >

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
                        placeholder="Enter your password"
                        autocomplete="current-password"
                        required
                    >
                </div>

                <button type="submit" class="btn btn-primary btn-block">
                    Log In
                </button>

            </form>

            <div class="auth-footer">
                <p>
                    Don't have an account?
                    <a href="register.php">Create an account</a>
                </p>
            </div>

        <?php endif; ?>

    </div>

</div>

</body>
</html>