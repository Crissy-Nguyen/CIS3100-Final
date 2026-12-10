<?php

class AssetProcessor
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Claim the next pending asset.
     */
    public function claimNextAsset(): ?array
    {
        $sql = "
            WITH next_asset AS (
                SELECT id
                FROM assets
                WHERE status = 'PENDING'
                ORDER BY created_at ASC
                FOR UPDATE SKIP LOCKED
                LIMIT 1
            )
            UPDATE assets AS a
            SET status = 'PROCESSING'
            FROM next_asset
            WHERE a.id = next_asset.id
            RETURNING a.*
        ";

        $this->pdo->beginTransaction();

        try {
            $stmt = $this->pdo->query($sql);
            $asset = $stmt->fetch(PDO::FETCH_ASSOC);

            $this->pdo->commit();

            return $asset ?: null;

        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $e;
        }
    }

    /**
     * Claim a specific asset received through SQS.
     */
    public function claimAssetById(
        string $assetId,
        string $userId
    ): ?array {

        $sql = "
            UPDATE assets
            SET status = 'PROCESSING'
            WHERE id = :id
              AND user_id = :user_id
              AND status = 'PENDING'
            RETURNING *
        ";

        $stmt = $this->pdo->prepare($sql);

        $stmt->execute([
            ':id' => $assetId,
            ':user_id' => $userId
        ]);

        $asset = $stmt->fetch(PDO::FETCH_ASSOC);

        return $asset ?: null;
    }

    /**
     * Save a newly started Amazon Transcribe job.
     */
    public function saveTranscriptionJob(
        string $assetId,
        string $jobName
    ): bool {

        $sql = "
            UPDATE assets
            SET
                transcription_job_name = :job_name,
                transcription_status = 'IN_PROGRESS',
                error_message = NULL
            WHERE id = :id
              AND status = 'PROCESSING'
        ";

        $stmt = $this->pdo->prepare($sql);

        $stmt->execute([
            ':job_name' => $jobName,
            ':id' => $assetId
        ]);

        return $stmt->rowCount() === 1;
    }

    /**
     * Retrieve assets with transcription jobs in progress.
     */
    public function getPendingTranscriptions(
        int $limit = 10
    ): array {

        $sql = "
            SELECT *
            FROM assets
            WHERE status = 'PROCESSING'
              AND transcription_status = 'IN_PROGRESS'
              AND transcription_job_name IS NOT NULL
            ORDER BY created_at ASC
            LIMIT :limit
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Retrieve completed transcripts that still need AI analysis.
     */
    public function getPendingAudioAnalysis(
        int $limit = 10
    ): array {

        $sql = "
            SELECT *
            FROM assets
            WHERE status = 'PROCESSING'
              AND transcription_status = 'COMPLETED'
              AND transcript_text IS NOT NULL
              AND text_embedding IS NULL
            ORDER BY created_at ASC
            LIMIT :limit
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Save a completed transcript.
     */
    public function saveTranscript(
        string $assetId,
        string $transcript
    ): bool {

        $sql = "
            UPDATE assets
            SET
                transcript_text = :transcript,
                transcription_status = 'COMPLETED',
                error_message = NULL
            WHERE id = :id
              AND status = 'PROCESSING'
              AND transcription_status = 'IN_PROGRESS'
        ";

        $stmt = $this->pdo->prepare($sql);

        $stmt->execute([
            ':transcript' => $transcript,
            ':id' => $assetId
        ]);

        return $stmt->rowCount() === 1;
    }

    /**
     * Mark a transcription job as failed.
     */
    public function markTranscriptionFailed(
        string $assetId,
        string $errorMessage
    ): bool {

        $sql = "
            UPDATE assets
            SET
                transcription_status = 'FAILED',
                error_message = :error_message
            WHERE id = :id
              AND status = 'PROCESSING'
        ";

        $stmt = $this->pdo->prepare($sql);

        $stmt->execute([
            ':error_message' => $errorMessage,
            ':id' => $assetId
        ]);

        return $stmt->rowCount() === 1;
    }

    /**
     * Save AI results and semantic embedding.
     */
    public function markCompleted(
        string $assetId,
        string $summary,
        array $metadata,
        array $embedding
    ): bool {

        if (count($embedding) !== 1024) {
            throw new InvalidArgumentException(
                'Embedding must contain exactly 1024 dimensions.'
            );
        }

        $sql = "
            UPDATE assets
            SET
                status = 'COMPLETED',
                summary = :summary,
                extracted_metadata = CAST(:metadata AS JSONB),
                text_embedding = CAST(:embedding AS vector(1024)),
                error_message = NULL
            WHERE id = :id
              AND status = 'PROCESSING'
        ";

        $stmt = $this->pdo->prepare($sql);

        $stmt->execute([
            ':summary' => $summary,
            ':metadata' => json_encode(
                $metadata,
                JSON_THROW_ON_ERROR
            ),
            ':embedding' => '[' . implode(',', $embedding) . ']',
            ':id' => $assetId
        ]);

        return $stmt->rowCount() === 1;
    }

    /**
     * Mark an asset as failed.
     */
    public function markFailed(
        string $assetId,
        string $errorMessage
    ): bool {

        $sql = "
            UPDATE assets
            SET
                status = 'FAILED',
                error_message = :error_message
            WHERE id = :id
              AND status = 'PROCESSING'
        ";

        $stmt = $this->pdo->prepare($sql);

        $stmt->execute([
            ':error_message' => $errorMessage,
            ':id' => $assetId
        ]);

        return $stmt->rowCount() === 1;
    }
}