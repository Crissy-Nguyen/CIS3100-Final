<?php
session_start();

require_once __DIR__ . '/../shared/Database.php';

// Redirect visitors who are not logged in.
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

// Authenticated user information.
$userId = $_SESSION['user_id'];
$userName = $_SESSION['user_name'] ?? 'User';
$userEmail = $_SESSION['user_email'] ?? '';
$userRole = $_SESSION['user_role'] ?? 'user';

// Dashboard statistics.
$assetStats = [
    'total' => 0,
    'pending' => 0,
    'processing' => 0,
    'completed' => 0,
    'failed' => 0
];

$recentAssets = [];
$error = '';

try {
    $pdo = Database::getConnection();

    // Count assets by processing status for this user.
    $stmt = $pdo->prepare("
        SELECT
            COUNT(*) AS total,
            COUNT(*) FILTER (WHERE status = 'PENDING') AS pending,
            COUNT(*) FILTER (WHERE status = 'PROCESSING') AS processing,
            COUNT(*) FILTER (WHERE status = 'COMPLETED') AS completed,
            COUNT(*) FILTER (WHERE status = 'FAILED') AS failed
        FROM assets
        WHERE user_id = :user_id
    ");

    $stmt->execute([':user_id' => $userId]);
    $assetStats = $stmt->fetch(PDO::FETCH_ASSOC);

    // Retrieve the five most recently uploaded assets.
    $stmt = $pdo->prepare("
        SELECT id, filename, mime_type, status, summary, created_at
        FROM assets
        WHERE user_id = :user_id
        ORDER BY created_at DESC
        LIMIT 5
    ");

    $stmt->execute([':user_id' => $userId]);
    $recentAssets = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (Throwable $e) {
    error_log('Dashboard error: ' . $e->getMessage());
    $error = 'Unable to load dashboard information right now.';
}

// Shared layout settings.
$pageTitle = 'Dashboard - Smart Asset Management';
$activePage = 'dashboard';

require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';
?>

<main class="main-content">

    <header class="topbar">
        <h1>Dashboard</h1>

        <span>
            Welcome,
            <?= htmlspecialchars($userName, ENT_QUOTES, 'UTF-8') ?>
        </span>
    </header>

    <div class="page-content">

        <div class="flex-between mb-20">
            <div>
                <h2>Overview</h2>
                <p class="text-muted">
                    Manage your assets and monitor AI processing activity.
                </p>
            </div>

            <a href="upload.php" class="btn btn-primary">
                Upload New Asset
            </a>
        </div>

        <?php if ($error !== ''): ?>

            <div class="alert alert-error">
                <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
            </div>

        <?php else: ?>

            <!-- Asset statistics -->
            <div class="card-grid mb-20">

                <div class="stat-card">
                    <div class="stat-label">Total Assets</div>
                    <div class="stat-value">
                        <?= (int) $assetStats['total'] ?>
                    </div>
                </div>

                <div class="stat-card">
                    <div class="stat-label">Pending</div>
                    <div class="stat-value">
                        <?= (int) $assetStats['pending'] ?>
                    </div>
                </div>

                <div class="stat-card">
                    <div class="stat-label">Processing</div>
                    <div class="stat-value">
                        <?= (int) $assetStats['processing'] ?>
                    </div>
                </div>

                <div class="stat-card">
                    <div class="stat-label">Completed</div>
                    <div class="stat-value">
                        <?= (int) $assetStats['completed'] ?>
                    </div>
                </div>

                <div class="stat-card">
                    <div class="stat-label">Failed</div>
                    <div class="stat-value">
                        <?= (int) $assetStats['failed'] ?>
                    </div>
                </div>

            </div>

            <!-- Recent uploads -->
            <section class="card">

                <div class="flex-between">
                    <h2>Recent Uploads</h2>
                    <a href="status.php">View Processing Status</a>
                </div>

                <?php if (empty($recentAssets)): ?>

                    <p class="text-muted">
                        You haven't uploaded any assets yet.
                    </p>

                    <a href="upload.php" class="btn btn-primary">
                        Upload Your First Asset
                    </a>

                <?php else: ?>

                    <div class="table-container">
                        <table>
                            <thead>
                                <tr>
                                    <th>Filename</th>
                                    <th>File Type</th>
                                    <th>Status</th>
                                    <th>Uploaded</th>
                                </tr>
                            </thead>

                            <tbody>
                                <?php foreach ($recentAssets as $asset): ?>

                                    <?php
                                    $status = strtoupper($asset['status']);
                                    $statusClass = match ($status) {
                                        'PENDING' => 'status-pending',
                                        'PROCESSING' => 'status-processing',
                                        'COMPLETED' => 'status-completed',
                                        'FAILED' => 'status-failed',
                                        default => ''
                                    };
                                    ?>

                                    <tr>
                                        <td>
                                            <?= htmlspecialchars(
                                                $asset['filename'],
                                                ENT_QUOTES,
                                                'UTF-8'
                                            ) ?>
                                        </td>

                                        <td>
                                            <?= htmlspecialchars(
                                                $asset['mime_type'],
                                                ENT_QUOTES,
                                                'UTF-8'
                                            ) ?>
                                        </td>

                                        <td>
                                            <span class="status-badge <?= $statusClass ?>">
                                                <?= htmlspecialchars(
                                                    $status,
                                                    ENT_QUOTES,
                                                    'UTF-8'
                                                ) ?>
                                            </span>
                                        </td>

                                        <td>
                                            <?= htmlspecialchars(
                                                date(
                                                    'F j, Y g:i A',
                                                    strtotime($asset['created_at'])
                                                ),
                                                ENT_QUOTES,
                                                'UTF-8'
                                            ) ?>
                                        </td>
                                    </tr>

                                    <?php if (!empty($asset['summary'])): ?>
                                        <tr>
                                            <td colspan="4">
                                                <strong>AI Summary:</strong>
                                                <?= nl2br(htmlspecialchars(
                                                    $asset['summary'],
                                                    ENT_QUOTES,
                                                    'UTF-8'
                                                )) ?>
                                            </td>
                                        </tr>
                                    <?php endif; ?>

                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                <?php endif; ?>

            </section>

        <?php endif; ?>

        <!-- Account information -->
        <section class="card">

            <h2>Account Information</h2>

            <p>
                <strong>Name:</strong>
                <?= htmlspecialchars($userName, ENT_QUOTES, 'UTF-8') ?>
            </p>

            <p>
                <strong>Email:</strong>
                <?= htmlspecialchars($userEmail, ENT_QUOTES, 'UTF-8') ?>
            </p>

            <p>
                <strong>Role:</strong>
                <?= htmlspecialchars($userRole, ENT_QUOTES, 'UTF-8') ?>
            </p>

            <?php if ($userRole === 'admin'): ?>
                <div class="alert alert-info">
                    You have administrator privileges.
                </div>
            <?php endif; ?>

        </section>

    </div>

<?php
require_once __DIR__ . '/includes/footer.php';
?>