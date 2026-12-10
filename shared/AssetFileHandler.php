<?php

require_once __DIR__ . '/AWSService.php';

class AssetFileHandler
{
    private string $uploadDirectory;

    public function __construct()
    {
        $this->uploadDirectory = __DIR__ . '/../storage/uploads';
    }

    /**
     * Retrieve and validate an uploaded asset.
     * Supports both private Amazon S3 storage and legacy local storage.
     */
    public function getAssetFile(array $asset): array
    {
        if (
            empty($asset['id']) ||
            empty($asset['storage_uri'])
        ) {
            throw new InvalidArgumentException(
                'Asset record is missing required information.'
            );
        }

        $storageUri = $asset['storage_uri'];

        // Retrieve the asset from Amazon S3.
        if (str_starts_with($storageUri, 's3://')) {
            return $this->getS3AssetFile($asset);
        }

        // Otherwise, retrieve the legacy local asset.
        return $this->getLocalAssetFile($asset);
    }

    /**
     * Download an asset from private Amazon S3 storage.
     */
    private function getS3AssetFile(array $asset): array
    {
        $storageUri = $asset['storage_uri'];

        $parsedUri = parse_url($storageUri);

        if (
            $parsedUri === false ||
            ($parsedUri['scheme'] ?? '') !== 's3' ||
            empty($parsedUri['host']) ||
            empty($parsedUri['path'])
        ) {
            throw new RuntimeException(
                'Invalid S3 storage URI.'
            );
        }

        $bucket = $parsedUri['host'];
        $objectKey = ltrim($parsedUri['path'], '/');

        $aws = new AWSService();

        // Only allow assets from the application's configured bucket.
        if ($bucket !== $aws->getBucketName()) {
            throw new RuntimeException(
                'Asset references an unauthorized S3 bucket.'
            );
        }

        // Create a temporary file for the downloaded asset.
        $tempPath = tempnam(sys_get_temp_dir(), 'asset_');

        if ($tempPath === false) {
            throw new RuntimeException(
                'Unable to create a temporary asset file.'
            );
        }

        try {
            $s3 = $aws->getS3Client();

            $result = $s3->getObject([
                'Bucket' => $bucket,
                'Key' => $objectKey,
                'SaveAs' => $tempPath
            ]);

            $mimeType = $result['ContentType'] ?? null;

            // Detect the actual file type.
            $fileInfo = new finfo(FILEINFO_MIME_TYPE);
            $detectedMimeType = $fileInfo->file($tempPath);

            if ($detectedMimeType === false) {
                throw new RuntimeException(
                    'Unable to determine the downloaded asset type.'
                );
            }

            return [
                'id' => $asset['id'],
                'filename' => $asset['filename'],
                'path' => $tempPath,
                'mime_type' => $detectedMimeType,
                'size' => filesize($tempPath),
                'storage_type' => 's3'
            ];

        } catch (Throwable $e) {

            // Remove incomplete downloads.
            if (is_file($tempPath)) {
                unlink($tempPath);
            }

            throw $e;
        }
    }

    /**
     * Retrieve and validate an older locally stored asset.
     */
    private function getLocalAssetFile(array $asset): array
    {
        $filePath = $asset['storage_uri'];

        $realUploadDirectory = realpath($this->uploadDirectory);
        $realFilePath = realpath($filePath);

        if (
            $realUploadDirectory === false ||
            $realFilePath === false
        ) {
            throw new RuntimeException(
                'Uploaded file or storage directory could not be found.'
            );
        }

        $expectedPrefix = $realUploadDirectory . DIRECTORY_SEPARATOR;

        if (!str_starts_with($realFilePath, $expectedPrefix)) {
            throw new RuntimeException(
                'Invalid asset storage location.'
            );
        }

        if (!is_file($realFilePath) || !is_readable($realFilePath)) {
            throw new RuntimeException(
                'Uploaded asset is not a readable file.'
            );
        }

        $fileInfo = new finfo(FILEINFO_MIME_TYPE);
        $mimeType = $fileInfo->file($realFilePath);

        if ($mimeType === false) {
            throw new RuntimeException(
                'Unable to determine the uploaded file type.'
            );
        }

        return [
            'id' => $asset['id'],
            'filename' => $asset['filename'],
            'path' => $realFilePath,
            'mime_type' => $mimeType,
            'size' => filesize($realFilePath),
            'storage_type' => 'local'
        ];
    }
}