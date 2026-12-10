<?php

require_once __DIR__ . '/../shared/Database.php';
require_once __DIR__ . '/../shared/AWSService.php';
require_once __DIR__ . '/../shared/AssetProcessor.php';
require_once __DIR__ . '/../shared/AssetFileHandler.php';
require_once __DIR__ . '/../shared/AssetAnalyzer.php';
require_once __DIR__ . '/../shared/AssetEmbeddingService.php';
require_once __DIR__ . '/../shared/AudioTranscriptionService.php';

$aws = new AWSService();
$sqs = $aws->getSqsClient();
$queueUrl = $aws->getQueueUrl();

$processor = new AssetProcessor(Database::getConnection());
$fileHandler = new AssetFileHandler();
$analyzer = new AssetAnalyzer();
$embeddingService = new AssetEmbeddingService();
$transcriptionService = new AudioTranscriptionService();

echo "Smart Asset Processing Worker started.\n";

/**
 * Analyze a completed audio transcript and save its embedding.
 */
function processPendingAudioAnalysis(
    AssetProcessor $processor,
    AssetAnalyzer $analyzer,
    AssetEmbeddingService $embeddingService
): void {

    $assets = $processor->getPendingAudioAnalysis(10);

    foreach ($assets as $asset) {
        $assetId = $asset['id'];

        try {
            echo "Analyzing completed audio transcript: {$assetId}\n";

            $transcript = $asset['transcript_text'] ?? '';

            if (trim($transcript) === '') {
                throw new RuntimeException(
                    'Audio transcript is empty.'
                );
            }

            $analysis = $analyzer->analyzeText(
                $transcript,
                'audio transcript'
            );

            $embeddingText = $analysis['summary'] . ' '
                . json_encode(
                    $analysis['metadata'],
                    JSON_THROW_ON_ERROR
                );

            $embedding = $embeddingService->generateEmbedding(
                $embeddingText
            );

            $saved = $processor->markCompleted(
                $assetId,
                $analysis['summary'],
                $analysis['metadata'],
                $embedding
            );

            if (!$saved) {
                throw new RuntimeException(
                    'Could not save audio analysis results.'
                );
            }

            echo "Audio asset completed successfully: {$assetId}\n";

        } catch (Throwable $e) {
            echo "Audio analysis error for {$assetId}: "
                . $e->getMessage() . "\n";

            // Keep the transcript and PROCESSING status.
            // The next polling cycle can retry the AI analysis.
        }
    }
}

/**
 * Check existing Amazon Transcribe jobs.
 */
function processPendingTranscriptions(
    AssetProcessor $processor,
    AudioTranscriptionService $transcriptionService
): void {

    $assets = $processor->getPendingTranscriptions(10);

    foreach ($assets as $asset) {
        $assetId = $asset['id'];
        $jobName = $asset['transcription_job_name'];

        try {
            $result = $transcriptionService->getTranscriptionStatus(
                $jobName
            );

            $status = strtoupper($result['status']);

            if ($status === 'IN_PROGRESS') {
                echo "Transcription still running: {$assetId}\n";
                continue;
            }

            if ($status === 'FAILED') {
                $reason = $result['failure_reason']
                    ?? 'Amazon Transcribe job failed.';

                $processor->markTranscriptionFailed(
                    $assetId,
                    $reason
                );

                $processor->markFailed(
                    $assetId,
                    $reason
                );

                echo "Transcription failed: {$assetId}\n";
                continue;
            }

            if ($status === 'COMPLETED') {
                $transcriptUri = $result['transcript_uri'] ?? '';

                if ($transcriptUri === '') {
                    throw new RuntimeException(
                        'Transcription completed without a transcript URL.'
                    );
                }

                $transcript = $transcriptionService->getTranscript(
                    $transcriptUri
                );

                $saved = $processor->saveTranscript(
                    $assetId,
                    $transcript
                );

                if (!$saved) {
                    throw new RuntimeException(
                        'Could not save completed transcript.'
                    );
                }

                echo "Transcript saved: {$assetId}\n";
            }

        } catch (Throwable $e) {
            echo "Transcription polling error for {$assetId}: "
                . $e->getMessage() . "\n";

            // Leave the job in progress so it can be checked again.
        }
    }
}

while (true) {
    try {
        // Receive new asset-upload messages.
        $result = $sqs->receiveMessage([
            'QueueUrl' => $queueUrl,
            'MaxNumberOfMessages' => 5,
            'WaitTimeSeconds' => 20,
            'VisibilityTimeout' => 180,
            'AttributeNames' => ['ApproximateReceiveCount']
        ]);

        $messages = $result->get('Messages') ?? [];

        foreach ($messages as $message) {
            $receiptHandle = $message['ReceiptHandle'];

            $assetFile = null;
            $assetClaimed = false;
            $transcriptionStarted = false;
            $assetId = null;

            try {
                $payload = json_decode(
                    $message['Body'] ?? '',
                    true
                );

                $assetId = $payload['asset_id'] ?? null;
                $userId = $payload['user_id'] ?? null;

                if (!$assetId || !$userId) {
                    throw new RuntimeException(
                        'Queue message is missing asset_id or user_id.'
                    );
                }

                echo "Processing asset: {$assetId}\n";

                $asset = $processor->claimAssetById(
                    $assetId,
                    $userId
                );

                if (!$asset) {
                    echo "Asset is no longer pending. Skipping.\n";

                    $sqs->deleteMessage([
                        'QueueUrl' => $queueUrl,
                        'ReceiptHandle' => $receiptHandle
                    ]);

                    continue;
                }

                $assetClaimed = true;

                $mimeType = $asset['mime_type'] ?? '';

                // AUDIO: Start an asynchronous transcription job.
                if (str_starts_with($mimeType, 'audio/')) {
                    echo "Starting Amazon Transcribe job...\n";

                    $jobName = $transcriptionService->startTranscription(
                        $asset
                    );

                    $saved = $processor->saveTranscriptionJob(
                        $assetId,
                        $jobName
                    );

                    if (!$saved) {
                        throw new RuntimeException(
                            'Could not save Amazon Transcribe job information.'
                        );
                    }

                    $transcriptionStarted = true;

                    echo "Transcription job started: {$jobName}\n";

                    // The job will be checked in later polling cycles.
                    $sqs->deleteMessage([
                        'QueueUrl' => $queueUrl,
                        'ReceiptHandle' => $receiptHandle
                    ]);

                    continue;
                }

                // IMAGE AND PDF: Download the asset from S3.
                $assetFile = $fileHandler->getAssetFile($asset);

                if (str_starts_with($mimeType, 'image/')) {
                    echo "Running image analysis...\n";

                    $analysis = $analyzer->analyzeImage($assetFile);

                } elseif ($mimeType === 'application/pdf') {
                    echo "Extracting and analyzing PDF text...\n";

                    $analysis = $analyzer->analyzePdf($assetFile);

                } else {
                    throw new RuntimeException(
                        'Unsupported asset type for processing: '
                        . $mimeType
                    );
                }

                // Generate a semantic embedding.
                $embeddingText = $analysis['summary'] . ' '
                    . json_encode(
                        $analysis['metadata'],
                        JSON_THROW_ON_ERROR
                    );

                $embedding = $embeddingService->generateEmbedding(
                    $embeddingText
                );

                // Save the analysis and embedding.
                $saved = $processor->markCompleted(
                    $assetId,
                    $analysis['summary'],
                    $analysis['metadata'],
                    $embedding
                );

                if (!$saved) {
                    throw new RuntimeException(
                        'Could not save asset analysis results.'
                    );
                }

                echo "Asset completed successfully: {$assetId}\n";

                $sqs->deleteMessage([
                    'QueueUrl' => $queueUrl,
                    'ReceiptHandle' => $receiptHandle
                ]);

            } catch (Throwable $e) {
                echo "Asset processing failed: "
                    . $e->getMessage() . "\n";

                $attempt = (int) (
                    $message['Attributes']['ApproximateReceiveCount'] ?? 1
                );

                if ($assetClaimed && $assetId !== null) {
                    try {
                        // A saved transcription job must remain PROCESSING.
                        if ($transcriptionStarted) {
                            echo "Transcription job is saved; "
                                . "leaving asset for background polling.\n";

                            $sqs->deleteMessage([
                                'QueueUrl' => $queueUrl,
                                'ReceiptHandle' => $receiptHandle
                            ]);

                        } elseif ($attempt >= 3) {
                            $processor->markFailed(
                                $assetId,
                                'Processing failed after 3 attempts: '
                                . $e->getMessage()
                            );

                            echo "Asset marked FAILED after 3 attempts.\n";

                            $sqs->deleteMessage([
                                'QueueUrl' => $queueUrl,
                                'ReceiptHandle' => $receiptHandle
                            ]);

                        } else {
                            $pdo = Database::getConnection();

                            $stmt = $pdo->prepare(
                                "UPDATE assets
                                 SET status = 'PENDING',
                                     error_message = :error
                                 WHERE id = :id
                                   AND status = 'PROCESSING'"
                            );

                            $stmt->execute([
                                ':error' => $e->getMessage(),
                                ':id' => $assetId
                            ]);

                            echo "Message will be retried. Attempt "
                                . $attempt . " of 3.\n";

                            // Leave the message in SQS for retry.
                        }

                    } catch (Throwable $dbError) {
                        echo "Could not update asset status: "
                            . $dbError->getMessage() . "\n";
                    }

                } else {
                    // Invalid or unclaimable message.
                    $sqs->deleteMessage([
                        'QueueUrl' => $queueUrl,
                        'ReceiptHandle' => $receiptHandle
                    ]);
                }

            } finally {
                // Remove temporary S3 downloads.
                if (
                    is_array($assetFile) &&
                    ($assetFile['storage_type'] ?? '') === 's3' &&
                    !empty($assetFile['path']) &&
                    is_file($assetFile['path'])
                ) {
                    unlink($assetFile['path']);
                }
            }
        }

        // Check existing transcription jobs after handling new messages.
        processPendingTranscriptions(
            $processor,
            $transcriptionService
        );

        // Analyze transcripts that have already been saved.
        processPendingAudioAnalysis(
            $processor,
            $analyzer,
            $embeddingService
        );

    } catch (Throwable $e) {
        echo "Worker error: " . $e->getMessage() . "\n";
        sleep(5);
    }
}