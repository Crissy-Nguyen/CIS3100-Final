
<?php

require_once __DIR__ . '/AWSService.php';

class AssetEmbeddingService
{
    private AWSService $aws;

    private const MODEL_ID = 'amazon.titan-embed-text-v2:0';
    private const DIMENSIONS = 1024;

    public function __construct()
    {
        $this->aws = new AWSService();
    }

    /**
     * Generate a 1024-dimensional semantic embedding.
     */
    public function generateEmbedding(string $text): array
    {
        $text = trim($text);

        if ($text === '') {
            throw new InvalidArgumentException(
                'Text cannot be empty when generating an embedding.'
            );
        }

        // Titan Text Embeddings V2 supports a maximum input
        // length of 8,192 tokens. Keep the input manageable.
        $text = mb_substr($text, 0, 20000);

        $result = $this->aws->getBedrockClient()->invokeModel([
            'modelId' => self::MODEL_ID,
            'contentType' => 'application/json',
            'accept' => 'application/json',
            'body' => json_encode([
                'inputText' => $text,
                'dimensions' => self::DIMENSIONS,
                'normalize' => true
            ], JSON_THROW_ON_ERROR)
        ]);

        $responseBody = $result['body']->getContents();
        $response = json_decode(
            $responseBody,
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        $embedding = $response['embedding'] ?? null;

        if (
            !is_array($embedding) ||
            count($embedding) !== self::DIMENSIONS
        ) {
            throw new RuntimeException(
                'Titan returned an invalid embedding dimension.'
            );
        }

        return $embedding;
    }
}