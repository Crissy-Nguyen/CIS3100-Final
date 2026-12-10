<?php
session_start();

require_once __DIR__ . '/../shared/Database.php';

// Only authenticated users can view their assets.
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$userId = $_SESSION['user_id'];

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_token'];

$deleteSuccess = isset($_GET['deleted']) && $_GET['deleted'] === '1';
$deleteError = $_SESSION['delete_error'] ?? '';
unset($_SESSION['delete_error']);

$assets = [];
$error = '';

try {
    $pdo = Database::getConnection();

    // Retrieve only assets belonging to the logged-in user.
    $stmt = $pdo->prepare("
        SELECT
            id,
            filename,
            mime_type,
            status,
            summary,
            created_at
        FROM assets
        WHERE user_id = :user_id
        ORDER BY created_at DESC
    ");

    $stmt->execute([':user_id' => $userId]);

    $assets = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (Throwable $e) {
    error_log('Asset status error: ' . $e->getMessage());
    $error = 'Unable to retrieve your assets right now. Please try again later.';
}

$pageTitle = 'My Assets - Smart Asset Management';
$activePage = 'status';

require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';
?>

<main class="main-content">

    <div class="topbar">
        <h2>Processing Status</h2>
        <span>View and manage your uploaded assets</span>
    </div>

    <div class="page-content">

        <div class="page-header">
            <div>
                <h1>My Assets</h1>
                <p>View your uploaded files and their processing status.</p>
            </div>

            <div>
                <a href="upload.php" class="btn btn-primary">
                    Upload Another Asset
                </a>

                <a href="status.php" class="btn btn-secondary">
                    Refresh Status
                </a>
            </div>
        </div>

        <?php if ($deleteSuccess): ?>
            <div class="alert alert-success">
                Asset deleted successfully.
            </div>
        <?php endif; ?>

        <?php if ($deleteError !== ''): ?>
            <div class="alert alert-error">
                <?= htmlspecialchars($deleteError, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <?php if ($error !== ''): ?>

            <div class="alert alert-error">
                <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
            </div>

        <?php elseif (count($assets) === 0): ?>

            <div class="card">
                <h3>No assets uploaded yet</h3>
                <p>Your uploaded files and their processing progress will appear here.</p>

                <a href="upload.php" class="btn btn-primary">
                    Upload Your First Asset
                </a>
            </div>

        <?php else: ?>

            <div class="card">
                <h3>Asset Overview</h3>
                <p>
                    Total assets:
                    <strong><?= count($assets) ?></strong>
                </p>
            </div>

            <div class="card-grid">

                <?php foreach ($assets as $asset): ?>

                    <div class="card">

                        <h3>
                            <?= htmlspecialchars($asset['filename'], ENT_QUOTES, 'UTF-8') ?>
                        </h3>

                        <p>
                            <strong>File Type:</strong>
                            <?= htmlspecialchars($asset['mime_type'], ENT_QUOTES, 'UTF-8') ?>
                        </p>

                        <p>
                            <strong>Processing Status:</strong>

                            <?php
                            $statusClass = match ($asset['status']) {
                                'PENDING' => 'status-pending',
                                'PROCESSING' => 'status-processing',
                                'COMPLETED' => 'status-completed',
                                'FAILED' => 'status-failed',
                                default => ''
                            };
                            ?>

                            <span class="status-badge <?= $statusClass ?>">
                                <?= htmlspecialchars($asset['status'], ENT_QUOTES, 'UTF-8') ?>
                            </span>
                        </p>

                        <p>
                            <strong>Uploaded:</strong>
                            <?= htmlspecialchars(
                                date('F j, Y g:i A', strtotime($asset['created_at'])),
                                ENT_QUOTES,
                                'UTF-8'
                            ) ?>
                        </p>

                        <?php if ($asset['status'] === 'COMPLETED'): ?>

                            <p>
                                <a
                                    href="download.php?id=<?= urlencode($asset['id']) ?>"
                                    class="btn btn-primary"
                                >
                                    Download Original File
                                </a>
                            </p>

                        <?php endif; ?>

                        <?php if ($asset['status'] !== 'PROCESSING'): ?>

                            <form
                                method="POST"
                                action="delete.php"
                                onsubmit="return confirm('Are you sure you want to permanently delete this asset?');"
                            >

                                <input
                                    type="hidden"
                                    name="csrf_token"
                                    value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>"
                                >

                                <input
                                    type="hidden"
                                    name="asset_id"
                                    value="<?= htmlspecialchars($asset['id'], ENT_QUOTES, 'UTF-8') ?>"
                                >

                                <button type="submit" class="btn btn-danger">
                                    Delete Asset
                                </button>

                            </form>

                        <?php else: ?>

                            <p class="text-muted">
                                This asset cannot be deleted while processing.
                            </p>

                        <?php endif; ?>

                        <?php if (!empty($asset['summary'])): ?>

                            <div class="divider"></div>

                            <h4>AI Summary</h4>

                            <p>
                                <?= nl2br(htmlspecialchars(
                                    $asset['summary'],
                                    ENT_QUOTES,
                                    'UTF-8'
                                )) ?>
                            </p>

                        <?php endif; ?>

                    </div>

                <?php endforeach; ?>

            </div>

        <?php endif; ?>

    </div>

</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>