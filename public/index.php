<?php
require_once __DIR__ . '/../shared/Database.php';

$databaseConnected = false;

try {
    $pdo = Database::getConnection();
    $pdo->query('SELECT 1');
    $databaseConnected = true;
} catch (Throwable $e) {
    error_log('Database health check failed: ' . $e->getMessage());
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Smart Asset Management Platform</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>

<body>

<div class="auth-container">

    <div class="auth-card">

        <div class="auth-header">
            <h1>Smart Asset Management Platform</h1>

            <p class="auth-subtitle">
                One platform to upload, organize, analyze, and search your digital assets.
            </p>
        </div>

        <div class="card">

            <h2>Welcome</h2>

            <p>
                Manage your digital files with intelligent processing and
                AI-powered analysis. Upload your assets and let the platform
                help you discover useful information within them.
            </p>

            <h3>Platform Features</h3>

            <ul>
                <li>Secure asset uploads and storage</li>
                <li>AI-powered image and document analysis</li>
                <li>Automated background processing</li>
                <li>Semantic search across uploaded assets</li>
                <li>Processing status and asset management</li>
            </ul>

        </div>

        <div class="card">

            <h3>Get Started</h3>

            <p>
                Sign in to access your assets or create an account
                to start using the platform.
            </p>

            <a href="login.php" class="btn btn-primary btn-block">
                Log In
            </a>

            <br>

            <a href="register.php" class="btn btn-secondary btn-block">
                Create an Account
            </a>

        </div>

        <div class="auth-footer">

            <?php if ($databaseConnected): ?>

                <p class="text-success">
                    Database connection successful.
                </p>

            <?php else: ?>

                <p class="text-danger">
                    Database connection failed. Please check the application logs.
                </p>

            <?php endif; ?>

            <p>
                Smart Asset Management Platform
                &copy; <?= date('Y') ?>
            </p>

        </div>

    </div>

</div>

</body>
</html>