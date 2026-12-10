<?php
session_start();

require_once __DIR__ . '/../shared/Database.php';
require_once __DIR__ . '/../shared/AWSService.php';

// Only authenticated users can upload assets.
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$userId = $_SESSION['user_id'];

$error = '';
$success = '';
$uploadedFilename = '';

$maxFileSize = 20 * 1024 * 1024;

// Generate a CSRF token.
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$allowedTypes = [
    'image/jpeg' => 'jpg',
    'image/png' => 'png',
    'image/gif' => 'gif',
    'image/webp' => 'webp',
    'application/pdf' => 'pdf',
    'audio/mpeg' => 'mp3',
    'audio/wav' => 'wav',
    'audio/x-wav' => 'wav',
    'audio/ogg' => 'ogg',
    'application/ogg' => 'ogg',
    'audio/mp4' => 'm4a',
    'audio/flac' => 'flac',
    'audio/webm' => 'webm'
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $csrfToken = $_POST['csrf_token'] ?? '';

    if (
        !is_string($csrfToken) ||
        !hash_equals($_SESSION['csrf_token'], $csrfToken)
    ) {

        $error = 'Invalid form submission. Please refresh the page.';

    } elseif (!isset($_FILES['asset'])) {

        $error = 'Please select a file to upload.';

    } else {

        $file = $_FILES['asset'];

        if ($file['error'] !== UPLOAD_ERR_OK) {

            $error = 'The upload failed. Please try again.';

        } elseif ($file['size'] <= 0 || $file['size'] > $maxFileSize) {

            $error = 'Your file must be larger than 0 bytes and no larger than 20 MB.';

        } elseif (!is_uploaded_file($file['tmp_name'])) {

            $error = 'Invalid uploaded file.';

        } else {

            // Detect actual MIME type.
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mimeType = $finfo->file($file['tmp_name']);

            if (!isset($allowedTypes[$mimeType])) {

                $error = 'Unsupported file type. Please upload an image, PDF, or audio file.';

            } else {

                $originalFilename = basename(
                    str_replace('\\', '/', $file['name'])
                );

                if ($originalFilename === '' || strlen($originalFilename) > 255) {

                    $error = 'The filename is invalid or too long.';

                } else {

                    // Generate a unique S3 object key.
                    $storedFilename = bin2hex(random_bytes(16))
                        . '.'
                        . $allowedTypes[$mimeType];

                    $objectKey = 'assets/'
                        . $userId
                        . '/'
                        . $storedFilename;

                    $s3ObjectCreated = false;
                    $assetId = null;

                    try {

                        $aws = new AWSService();
                        $s3 = $aws->getS3Client();
                        $bucket = $aws->getBucketName();

                        // Upload the file to private S3 storage.
                        $s3->putObject([
                            'Bucket' => $bucket,
                            'Key' => $objectKey,
                            'SourceFile' => $file['tmp_name'],
                            'ContentType' => $mimeType
                        ]);

                        $s3ObjectCreated = true;

                        // Record the S3 object location in PostgreSQL.
                        $pdo = Database::getConnection();

                        $stmt = $pdo->prepare("
                            INSERT INTO assets (
                                user_id,
                                filename,
                                storage_uri,
                                mime_type
                            )
                            VALUES (
                                :user_id,
                                :filename,
                                :storage_uri,
                                :mime_type
                            )
                            RETURNING id
                        ");

                        $stmt->execute([
                            ':user_id' => $userId,
                            ':filename' => $originalFilename,
                            ':storage_uri' => 's3://' . $bucket . '/' . $objectKey,
                            ':mime_type' => $mimeType
                        ]);

                        // Retrieve the PostgreSQL-generated UUID.
                        $assetId = $stmt->fetchColumn();

                        // Send the asset ID to the SQS processing queue.
                        $sqs = $aws->getSqsClient();

                        $sqs->sendMessage([
                            'QueueUrl' => $aws->getQueueUrl(),
                            'MessageBody' => json_encode([
                                'asset_id' => $assetId,
                                'user_id' => $userId,
                                'event' => 'asset.uploaded'
                            ], JSON_THROW_ON_ERROR)
                        ]);

                        $success = 'Your file was uploaded successfully to Amazon S3 and queued for processing!';
                        $uploadedFilename = $originalFilename;

                        // Rotate CSRF token after successful upload.
                        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                    } catch (Throwable $e) {

                        if ($assetId !== null) {

                            // Preserve the S3 object and mark the database record failed.
                            try {
                                $stmt = $pdo->prepare("
                                    UPDATE assets
                                    SET status = 'FAILED',
                                        error_message = :error_message
                                    WHERE id = :asset_id
                                ");

                                $stmt->execute([
                                    ':error_message' => 'Queue submission or upload workflow failed.',
                                    ':asset_id' => $assetId
                                ]);

                            } catch (Throwable $dbError) {
                                error_log(
                                    'Asset failure update error: ' .
                                    $dbError->getMessage()
                                );
                            }

                        } elseif ($s3ObjectCreated) {

                            // No database record was created, so clean up the S3 object.
                            try {
                                $s3->deleteObject([
                                    'Bucket' => $bucket,
                                    'Key' => $objectKey
                                ]);
                            } catch (Throwable $cleanupError) {
                                error_log(
                                    'S3 cleanup error: ' .
                                    $cleanupError->getMessage()
                                );
                            }
                        }

                        error_log(
                            'Asset upload workflow error: ' .
                            $e->getMessage()
                        );

                        $error = 'The file could not be fully processed. Please try again.';
                    }
                }
            }
        }
    }
}

// Shared layout settings.
$pageTitle = 'Upload Asset - Smart Asset Management';
$activePage = 'upload';

require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';
?>

<main class="main-content">

    <header class="topbar">
        <h1>Upload Assets</h1>
        <span>Asset Management</span>
    </header>

    <div class="page-content">

        <div class="mb-20">
            <h2>Upload a New Asset</h2>
            <p class="text-muted">
                Add images, PDF documents, or audio files to your personal asset library.
                Our AI processing system will analyze supported uploads.
            </p>
        </div>

        <?php if ($success !== ''): ?>

            <div class="alert alert-success">
                <?= htmlspecialchars($success, ENT_QUOTES, 'UTF-8') ?>

                <p>
                    <strong>Uploaded file:</strong>
                    <?= htmlspecialchars($uploadedFilename, ENT_QUOTES, 'UTF-8') ?>
                </p>
            </div>

        <?php endif; ?>

        <?php if ($error !== ''): ?>

            <div class="alert alert-error">
                <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
            </div>

        <?php endif; ?>

        <section class="card">

            <h2>Select Your File</h2>

            <form
                method="POST"
                action="upload.php"
                enctype="multipart/form-data"
            >

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= htmlspecialchars(
                        $_SESSION['csrf_token'],
                        ENT_QUOTES,
                        'UTF-8'
                    ) ?>"
                >

                <div class="form-group">
                    <label for="asset">Choose a file to upload</label>

                    <input
                        type="file"
                        id="asset"
                        name="asset"
                        accept="image/jpeg,image/png,image/gif,image/webp,application/pdf,audio/*"
                        required
                    >
                </div>

                <div class="alert alert-info">
                    <strong>Supported files:</strong>
                    JPEG, PNG, GIF, WebP, PDF, and supported audio formats.
                    <br>
                    <strong>Maximum file size:</strong> 20 MB.
                </div>

                <button type="submit" class="btn btn-primary">
                    Upload File
                </button>

                <a href="dashboard.php" class="btn btn-secondary">
                    Cancel
                </a>

            </form>

        </section>

        <section class="card">
            <h2>What Happens After Upload?</h2>

            <ol>
                <li>Your file is securely stored in Amazon S3.</li>
                <li>Its information is recorded in PostgreSQL.</li>
                <li>A processing message is sent to Amazon SQS.</li>
                <li>The background worker processes the asset using AI services.</li>
                <li>You can monitor its status and search your asset library.</li>
            </ol>
        </section>

    </div>

<?php
require_once __DIR__ . '/includes/footer.php';
?>