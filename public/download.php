<?php
session_start();

require_once __DIR__ . '/../shared/Database.php';
require_once __DIR__ . '/../shared/AWSService.php';

// Only authenticated users can download assets.
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$userId = $_SESSION['user_id'];
$assetId = $_GET['id'] ?? '';

if ($assetId === '') {
    http_response_code(400);
    exit('Invalid asset request.');
}

try {
    $pdo = Database::getConnection();

    // Retrieve the asset only if it belongs to this user.
    $stmt = $pdo->prepare("
        SELECT id, filename, mime_type, storage_uri, status
        FROM assets
        WHERE id = :id
          AND user_id = :user_id
        LIMIT 1
    ");

    $stmt->execute([
        ':id' => $assetId,
        ':user_id' => $userId
    ]);

    $asset = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$asset) {
        http_response_code(404);
        exit('Asset not found.');
    }

    if ($asset['status'] !== 'COMPLETED') {
        http_response_code(403);
        exit('This asset is not ready for download.');
    }

    $storageUri = $asset['storage_uri'];

    // Validate the private S3 storage location.
    $parsedUri = parse_url($storageUri);

    if (
        !is_array($parsedUri) ||
        ($parsedUri['scheme'] ?? '') !== 's3' ||
        empty($parsedUri['host']) ||
        empty($parsedUri['path'])
    ) {
        throw new RuntimeException('Invalid S3 storage URI.');
    }

    $aws = new AWSService();

    $bucket = $aws->getBucketName();
    $storedBucket = $parsedUri['host'];
    $key = ltrim($parsedUri['path'], '/');

    // Never allow access to another bucket.
    if ($storedBucket !== $bucket || $key === '') {
        throw new RuntimeException('Invalid asset storage location.');
    }

    // Create a temporary download link.
    $command = $aws->getS3Client()->getCommand('GetObject', [
        'Bucket' => $bucket,
        'Key' => $key,
        'ResponseContentDisposition' =>
            'attachment; filename="' .
            addcslashes(basename($asset['filename']), '"\\') .
            '"'
    ]);

    $request = $aws->getS3Client()->createPresignedRequest(
        $command,
        '+5 minutes'
    );

    header('Cache-Control: no-store');
    header('Location: ' . (string) $request->getUri(), true, 302);
    exit;

} catch (Throwable $e) {
    error_log('Asset download error: ' . $e->getMessage());

    http_response_code(500);
    exit('Unable to download this asset right now.');
}