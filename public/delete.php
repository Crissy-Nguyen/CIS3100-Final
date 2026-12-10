<?php
session_start();

require_once __DIR__ . '/../shared/Database.php';
require_once __DIR__ . '/../shared/AWSService.php';

// Only authenticated users can delete assets.
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

// Only accept POST requests.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed.');
}

// Validate CSRF token.
$submittedToken = $_POST['csrf_token'] ?? '';
$sessionToken = $_SESSION['csrf_token'] ?? '';

if (
    $sessionToken === '' ||
    !is_string($submittedToken) ||
    !hash_equals($sessionToken, $submittedToken)
) {
    http_response_code(403);
    exit('Invalid security token. Please return to your assets page and try again.');
}

$userId = $_SESSION['user_id'];
$assetId = $_POST['asset_id'] ?? '';

if (!is_string($assetId) || $assetId === '') {
    http_response_code(400);
    exit('Invalid asset request.');
}

try {
    $pdo = Database::getConnection();
    $pdo->beginTransaction();

    // Lock the user's asset during deletion.
    $stmt = $pdo->prepare("
        SELECT id, storage_uri, status
        FROM assets
        WHERE id = :id
          AND user_id = :user_id
        FOR UPDATE
    ");

    $stmt->execute([
        ':id' => $assetId,
        ':user_id' => $userId
    ]);

    $asset = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$asset) {
        throw new RuntimeException('Asset not found.');
    }

    // Do not delete an asset while the worker is processing it.
    if ($asset['status'] === 'PROCESSING') {
        throw new RuntimeException(
            'This asset is currently processing. Please try again later.'
        );
    }

    $storageUri = $asset['storage_uri'];

    // Handle newer assets stored in Amazon S3.
    if (str_starts_with($storageUri, 's3://')) {

        $parsedUri = parse_url($storageUri);

        if (
            !is_array($parsedUri) ||
            empty($parsedUri['host']) ||
            empty($parsedUri['path'])
        ) {
            throw new RuntimeException('Invalid S3 storage location.');
        }

        $aws = new AWSService();

        $bucket = $aws->getBucketName();
        $storedBucket = $parsedUri['host'];
        $key = ltrim($parsedUri['path'], '/');

        if ($storedBucket !== $bucket || $key === '') {
            throw new RuntimeException('Invalid S3 bucket or object key.');
        }

        // Delete the original file from private S3 storage.
        $aws->getS3Client()->deleteObject([
            'Bucket' => $bucket,
            'Key' => $key
        ]);

    } else {

        // Handle older assets stored in Docker's local upload directory.
        $uploadDirectory = realpath(__DIR__ . '/../storage/uploads');
        $localFile = realpath($storageUri);

        if (
            $uploadDirectory === false ||
            $localFile === false ||
            !str_starts_with(
                $localFile,
                $uploadDirectory . DIRECTORY_SEPARATOR
            )
        ) {
            throw new RuntimeException('Invalid local storage location.');
        }

        // Delete the local file if it still exists.
        if (is_file($localFile) && !unlink($localFile)) {
            throw new RuntimeException('Unable to remove local asset file.');
        }
    }

    // Delete the corresponding database record.
    $stmt = $pdo->prepare("
        DELETE FROM assets
        WHERE id = :id
          AND user_id = :user_id
    ");

    $stmt->execute([
        ':id' => $assetId,
        ':user_id' => $userId
    ]);

    if ($stmt->rowCount() !== 1) {
        throw new RuntimeException('Unable to delete asset record.');
    }

    $pdo->commit();

    header('Location: status.php?deleted=1');
    exit;

} catch (Throwable $e) {

    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('Asset deletion error: ' . $e->getMessage());

    // Give the user a safe, understandable message.
    if (
        $e instanceof RuntimeException &&
        $e->getMessage() === 'This asset is currently processing. Please try again later.'
    ) {
        $_SESSION['delete_error'] = $e->getMessage();
    } else {
        $_SESSION['delete_error'] =
            'Unable to delete this asset. Please try again.';
    }

    header('Location: status.php');
    exit;
}