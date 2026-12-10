<?php

require_once __DIR__ . '/AWSService.php';

class AudioTranscriptionService
{
    private AWSService $aws;

    public function __construct()
    {
        $this->aws = new AWSService();
    }

    /**
     * Start an asynchronous Amazon Transcribe job.
     */
    public function startTranscription(array $asset): string
    {
        $storageUri = $asset['storage_uri'] ?? '';
        $mimeType = $asset['mime_type'] ?? '';
        $assetId = $asset['id'] ?? '';

        if (!$storageUri || !$assetId) {
            throw new InvalidArgumentException(
                'Asset information is incomplete.'
            );
        }

        // Only accept supported audio formats.
        $formats = [
            'audio/mpeg' => 'mp3',
            'audio/wav' => 'wav',
            'audio/x-wav' => 'wav',
            'audio/ogg' => 'ogg',
            'application/ogg' => 'ogg',
            'audio/mp4' => 'm4a',
            'audio/flac' => 'flac',
            'audio/webm' => 'webm'
        ];

        if (!isset($formats[$mimeType])) {
            throw new RuntimeException(
                'Unsupported audio format: ' . $mimeType
            );
        }

        // Validate the S3 location.
        $bucket = $this->aws->getBucketName();

        $expectedPrefix = 's3://' . $bucket . '/';

        if (!str_starts_with($storageUri, $expectedPrefix)) {
            throw new RuntimeException(
                'Audio file must be stored in the configured S3 bucket.'
            );
        }

        // Generate a unique Transcribe job name.
        $safeAssetId = str_replace('-', '', $assetId);

        $jobName = 'asset-' . $safeAssetId
            . '-' . bin2hex(random_bytes(4));

        $result = $this->aws->getTranscribeClient()
            ->startTranscriptionJob([
                'TranscriptionJobName' => $jobName,

                'LanguageCode' => 'en-US',

                'Media' => [
                    'MediaFileUri' => $storageUri
                ],

                'MediaFormat' => $formats[$mimeType]
            ]);

        $returnedJobName =
            $result['TranscriptionJob']['TranscriptionJobName']
            ?? null;

        if (!$returnedJobName) {
            throw new RuntimeException(
                'Amazon Transcribe did not return a job name.'
            );
        }

        return $returnedJobName;
    }

    /**
     * Check the status of an existing transcription job.
     */
    public function getTranscriptionStatus(string $jobName): array
    {
        if ($jobName === '') {
            throw new InvalidArgumentException(
                'Transcription job name is required.'
            );
        }

        $result = $this->aws->getTranscribeClient()
            ->getTranscriptionJob([
                'TranscriptionJobName' => $jobName
            ]);

        $job = $result['TranscriptionJob'] ?? [];

        return [
            'status' => $job['TranscriptionJobStatus'] ?? 'UNKNOWN',

            'failure_reason' => $job['FailureReason'] ?? null,

            'transcript_uri' =>
                $job['Transcript']['TranscriptFileUri'] ?? null
        ];
    }

    /**
     * Retrieve the completed transcript.
     */
    public function getTranscript(string $transcriptUri): string
    {
        if (
            !filter_var($transcriptUri, FILTER_VALIDATE_URL) ||
            !str_starts_with($transcriptUri, 'https://')
        ) {
            throw new RuntimeException(
                'Invalid transcript download URL.'
            );
        }

        $context = stream_context_create([
            'http' => [
                'timeout' => 30,
                'follow_location' => 0
            ]
        ]);

        $response = @file_get_contents(
            $transcriptUri,
            false,
            $context
        );

        if ($response === false) {
            throw new RuntimeException(
                'Unable to retrieve the transcription result.'
            );
        }

        $data = json_decode($response, true);

        if (!is_array($data)) {
            throw new RuntimeException(
                'Amazon Transcribe returned invalid JSON.'
            );
        }

        $transcript = $data['results']['transcripts'][0]['transcript']
            ?? '';

        $transcript = trim($transcript);

        if ($transcript === '') {
            throw new RuntimeException(
                'The transcription did not contain readable speech.'
            );
        }

        return $transcript;
    }
}