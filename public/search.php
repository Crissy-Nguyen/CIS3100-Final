<?php
session_start();

require_once __DIR__ . '/../shared/Database.php';
require_once __DIR__ . '/../shared/AssetEmbeddingService.php';

// Only authenticated users can search assets.
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$userId = $_SESSION['user_id'];

$searchTerm = trim($_GET['search'] ?? '');
$semanticTerm = trim($_GET['semantic'] ?? '');
$typeFilter = $_GET['type'] ?? '';
$statusFilter = $_GET['status'] ?? '';

$assets = [];
$error = '';
$isSemanticSearch = ($semanticTerm !== '');

$allowedTypes = ['image', 'audio', 'pdf'];
$allowedStatuses = ['PENDING', 'PROCESSING', 'COMPLETED', 'FAILED'];

if (!in_array($typeFilter, $allowedTypes, true)) {
    $typeFilter = '';
}

if (!in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = '';
}

try {
    $pdo = Database::getConnection();

    $params = [
        ':user_id' => $userId
    ];

    if ($isSemanticSearch) {
        // Convert the user's natural-language query into a Titan embedding.
        $embeddingService = new AssetEmbeddingService();
        $embedding = $embeddingService->generateEmbedding($semanticTerm);

        $embeddingVector = '[' . implode(',', $embedding) . ']';

        // Search only completed assets belonging to the current user.
        $sql = "
            WITH query_embedding AS (
                SELECT CAST(:embedding AS vector(1024)) AS embedding
            )
            SELECT
                a.id,
                a.filename,
                a.mime_type,
                a.status,
                a.summary,
                a.created_at,
                1 - (a.text_embedding <=> query_embedding.embedding)
                    AS similarity
            FROM assets AS a
            CROSS JOIN query_embedding
            WHERE a.user_id = :user_id
              AND a.status = 'COMPLETED'
              AND a.text_embedding IS NOT NULL
              AND 1 - (a.text_embedding <=> query_embedding.embedding) >= 0.30
        ";

        $params[':embedding'] = $embeddingVector;

    } else {
        // Regular filename search.
        $sql = "
            SELECT
                id,
                filename,
                mime_type,
                status,
                summary,
                created_at,
                NULL AS similarity
            FROM assets
            WHERE user_id = :user_id
        ";
    }

    // Optional filename filter.
    if ($searchTerm !== '') {
        $sql .= " AND filename ILIKE :search";
        $params[':search'] = '%' . $searchTerm . '%';
    }

    // Optional file type filter.
    if ($typeFilter === 'image') {
        $sql .= " AND mime_type LIKE :mime_type";
        $params[':mime_type'] = 'image/%';

    } elseif ($typeFilter === 'audio') {
        $sql .= " AND mime_type LIKE :mime_type";
        $params[':mime_type'] = 'audio/%';

    } elseif ($typeFilter === 'pdf') {
        $sql .= " AND mime_type = :mime_type";
        $params[':mime_type'] = 'application/pdf';
    }

    // Optional processing status filter.
    if ($statusFilter !== '') {
        $sql .= " AND status = :status";
        $params[':status'] = $statusFilter;
    }

    if ($isSemanticSearch) {
        // Closest vector matches first; limit semantic results to 20.
        $sql .= "
            ORDER BY a.text_embedding <=> query_embedding.embedding ASC
            LIMIT 20
        ";
    } else {
        $sql .= " ORDER BY created_at DESC";
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    $assets = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (Throwable $e) {
    error_log('Asset search error: ' . $e->getMessage());
    $error = 'Unable to search your assets right now. Please try again later.';
}

// Shared layout settings.
$pageTitle = 'Search Assets - Smart Asset Management';
$activePage = 'search';

require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';
?>

<main class="main-content">

    <header class="topbar">
        <h1>Search Assets</h1>
        <span>Asset Discovery</span>
    </header>

    <div class="page-content">

        <div class="mb-20">
            <h2>Find Your Assets</h2>
            <p class="text-muted">
                Search by filename or describe the content you're looking
                for using AI-powered semantic search.
            </p>
        </div>

        <!-- Search form -->
        <section class="card">

            <form method="GET" action="search.php">

                <div class="form-group">
                    <label for="search">Filename Search</label>

                    <input
                        type="search"
                        id="search"
                        name="search"
                        maxlength="255"
                        value="<?= htmlspecialchars(
                            $searchTerm,
                            ENT_QUOTES,
                            'UTF-8'
                        ) ?>"
                        placeholder="Enter a filename..."
                    >
                </div>

                <div class="form-group">
                    <label for="semantic">AI Semantic Search</label>

                    <input
                        type="search"
                        id="semantic"
                        name="semantic"
                        maxlength="1000"
                        value="<?= htmlspecialchars(
                            $semanticTerm,
                            ENT_QUOTES,
                            'UTF-8'
                        ) ?>"
                        placeholder="Example: a document about geology"
                    >

                    <small class="text-muted">
                        AI search finds completed assets based on their
                        analyzed content, not just their filenames.
                    </small>
                </div>

                <h3>Search Filters</h3>

                <div class="card-grid">

                    <div class="form-group">
                        <label for="type">File Type</label>

                        <select id="type" name="type">
                            <option value="">All file types</option>
                            <option value="image" <?= $typeFilter === 'image' ? 'selected' : '' ?>>
                                Images
                            </option>
                            <option value="pdf" <?= $typeFilter === 'pdf' ? 'selected' : '' ?>>
                                PDF documents
                            </option>
                            <option value="audio" <?= $typeFilter === 'audio' ? 'selected' : '' ?>>
                                Audio files
                            </option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="status">Processing Status</label>

                        <select id="status" name="status">
                            <option value="">All statuses</option>
                            <option value="PENDING" <?= $statusFilter === 'PENDING' ? 'selected' : '' ?>>
                                Pending
                            </option>
                            <option value="PROCESSING" <?= $statusFilter === 'PROCESSING' ? 'selected' : '' ?>>
                                Processing
                            </option>
                            <option value="COMPLETED" <?= $statusFilter === 'COMPLETED' ? 'selected' : '' ?>>
                                Completed
                            </option>
                            <option value="FAILED" <?= $statusFilter === 'FAILED' ? 'selected' : '' ?>>
                                Failed
                            </option>
                        </select>
                    </div>

                </div>

                <button type="submit" class="btn btn-primary">
                    Search Assets
                </button>

                <a href="search.php" class="btn btn-secondary">
                    Clear Filters
                </a>

            </form>

        </section>

        <!-- Search results -->
        <section class="card">

            <div class="flex-between">
                <h2>
                    <?= $isSemanticSearch
                        ? 'AI Semantic Search Results'
                        : 'Search Results' ?>
                </h2>

                <span class="text-muted">
                    <?= count($assets) ?> result(s)
                </span>
            </div>

            <?php if ($error !== ''): ?>

                <div class="alert alert-error">
                    <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
                </div>

            <?php else: ?>

                <?php if ($isSemanticSearch): ?>

                    <div class="alert alert-info">
                        <strong>Search description:</strong>
                        <?= htmlspecialchars(
                            $semanticTerm,
                            ENT_QUOTES,
                            'UTF-8'
                        ) ?>

                        <br>
                        Showing up to 20 closest matches.
                    </div>

                <?php endif; ?>

                <?php if (empty($assets)): ?>

                    <p class="text-muted">
                        No matching assets were found. Try changing your
                        search terms or filters.
                    </p>

                <?php else: ?>

                    <div class="table-container">

                        <table>
                            <thead>
                                <tr>
                                    <th>Filename</th>
                                    <th>File Type</th>
                                    <th>Status</th>

                                    <?php if ($isSemanticSearch): ?>
                                        <th>Similarity</th>
                                    <?php endif; ?>

                                    <th>Uploaded</th>
                                </tr>
                            </thead>

                            <tbody>

                                <?php foreach ($assets as $asset): ?>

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

                                        <?php if ($isSemanticSearch): ?>
                                            <td>
                                                <?= $asset['similarity'] !== null
                                                    ? number_format(
                                                        (float) $asset['similarity'],
                                                        3
                                                    )
                                                    : 'N/A' ?>
                                            </td>
                                        <?php endif; ?>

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
                                            <td colspan="<?= $isSemanticSearch ? '5' : '4' ?>">
                                                <strong>AI Summary:</strong>
                                                <p>
                                                    <?= nl2br(htmlspecialchars(
                                                        $asset['summary'],
                                                        ENT_QUOTES,
                                                        'UTF-8'
                                                    )) ?>
                                                </p>
                                            </td>
                                        </tr>
                                    <?php endif; ?>

                                <?php endforeach; ?>

                            </tbody>
                        </table>

                    </div>

                <?php endif; ?>

            <?php endif; ?>

        </section>

    </div>

<?php
require_once __DIR__ . '/includes/footer.php';
?>