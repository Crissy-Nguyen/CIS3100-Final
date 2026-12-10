<?php

require_once __DIR__ . '/AWSService.php';

use Smalot\PdfParser\Parser;

class AssetAnalyzer
{
    private AWSService $aws;

    public function __construct()
    {
        $this->aws = new AWSService();
    }

    /**
     * Analyze an image using Amazon Nova Lite.
     *
     * @param array $asset File information from AssetFileHandler.
     * @return array Summary and extracted metadata.
     */
    public function analyzeImage(array $asset): array
    {
        $path = $asset['path'] ?? '';
        $mimeType = $asset['mime_type'] ?? '';

        if (!$path || !is_file($path) || !is_readable($path)) {
            throw new RuntimeException('The asset image cannot be accessed.');
        }

        $formats = [
            'image/jpeg' => 'jpeg',
            'image/png'  => 'png',
            'image/gif'  => 'gif',
            'image/webp' => 'webp'
        ];

        if (!isset($formats[$mimeType])) {
            throw new RuntimeException(
                'Unsupported image format: ' . $mimeType
            );
        }

        $imageBytes = file_get_contents($path);

        if ($imageBytes === false) {
            throw new RuntimeException('Unable to read the image.');
        }

        if (strlen($imageBytes) > 5 * 1024 * 1024) {
            throw new RuntimeException(
                'The image exceeds the 5 MB AI analysis limit.'
            );
        }

        $prompt = <<<'PROMPT'
Analyze this image for an asset management application.

Return only valid JSON with this exact structure:

{
  "summary": "A concise description of the image.",
  "metadata": {
    "objects": ["object 1", "object 2"],
    "scene": "Description of the setting or scene.",
    "colors": ["color 1", "color 2"],
    "text_visible": "Text visible in the image, or an empty string.",
    "tags": ["search tag 1", "search tag 2"]
  }
}

Be accurate. Do not guess details that cannot be determined from the image.
PROMPT;

        $result = $this->aws->getBedrockClient()->converse([
            'modelId' => $this->aws->getVisionModelId(),
            'messages' => [
                [
                    'role' => 'user',
                    'content' => [
                        ['text' => $prompt],
                        [
                            'image' => [
                                'format' => $formats[$mimeType],
                                'source' => [
                                    'bytes' => $imageBytes
                                ]
                            ]
                        ]
                    ]
                ]
            ],
            'inferenceConfig' => [
                'maxTokens' => 800,
                'temperature' => 0.2
            ]
        ]);

        $responseText =
            $result['output']['message']['content'][0]['text'] ?? '';

        return $this->parseAnalysisResponse($responseText);
    }

    /**
     * Extract readable text from a PDF document.
     *
     * @param array $asset File information from AssetFileHandler.
     * @return string Extracted document text.
     */
    public function extractPdfText(array $asset): string
    {
        $path = $asset['path'] ?? '';
        $mimeType = $asset['mime_type'] ?? '';

        if (!$path || !is_file($path) || !is_readable($path)) {
            throw new RuntimeException('The PDF file cannot be accessed.');
        }

        if ($mimeType !== 'application/pdf') {
            throw new RuntimeException('The uploaded file is not a PDF.');
        }

        try {
            $parser = new Parser();
            $pdf = $parser->parseFile($path);
            $text = trim($pdf->getText());

        } catch (Throwable $e) {
            throw new RuntimeException(
                'Unable to extract text from the PDF document.',
                0,
                $e
            );
        }

        if ($text === '') {
            throw new RuntimeException(
                'No readable text was found in this PDF. It may be a scanned document requiring OCR.'
            );
        }

        // Limit extracted text to control AI processing size.
        $maximumCharacters = 40000;

        if (function_exists('mb_substr')) {
            $text = mb_substr($text, 0, $maximumCharacters, 'UTF-8');
        } else {
            $text = substr($text, 0, $maximumCharacters);
        }

        return $text;
    }

    /**
     * Analyze an extracted PDF document.
     *
     * @param array $asset File information from AssetFileHandler.
     * @return array Summary and extracted metadata.
     */
    public function analyzePdf(array $asset): array
    {
        $documentText = $this->extractPdfText($asset);

        return $this->analyzeText(
            $documentText,
            'PDF document'
        );
    }

    /**
     * Analyze extracted text using Amazon Nova Lite.
     *
     * This method can also be reused for future audio transcripts.
     *
     * @param string $text Extracted text or transcript.
     * @param string $sourceType Description of the source.
     * @return array Summary and extracted metadata.
     */
    public function analyzeText(
        string $text,
        string $sourceType = 'document'
    ): array {
        $text = trim($text);

        if ($text === '') {
            throw new RuntimeException(
                'There is no text available for AI analysis.'
            );
        }

        $prompt = <<<PROMPT
Analyze the following {$sourceType} for a multimodal asset management application.

Return only valid JSON with this exact structure:

{
  "summary": "A concise summary of the content.",
  "metadata": {
    "document_type": "The type or subject of the content.",
    "key_topics": ["topic 1", "topic 2"],
    "entities": ["important names, organizations, or places"],
    "dates": ["important dates, if present"],
    "tags": ["search tag 1", "search tag 2"]
  }
}

Be accurate. Do not invent information.
Use empty arrays when information is unavailable.

CONTENT TO ANALYZE:

{$text}
PROMPT;

        $result = $this->aws->getBedrockClient()->converse([
            'modelId' => $this->aws->getVisionModelId(),
            'messages' => [
                [
                    'role' => 'user',
                    'content' => [
                        ['text' => $prompt]
                    ]
                ]
            ],
            'inferenceConfig' => [
                'maxTokens' => 1000,
                'temperature' => 0.2
            ]
        ]);

        $responseText =
            $result['output']['message']['content'][0]['text'] ?? '';

        return $this->parseAnalysisResponse($responseText);
    }

    /**
     * Validate and decode the AI model's JSON response.
     *
     * @param string $responseText Raw model response.
     * @return array Validated summary and metadata.
     */
    private function parseAnalysisResponse(string $responseText): array
    {
        if (!$responseText) {
            throw new RuntimeException(
                'The AI model returned an empty response.'
            );
        }

        // Remove optional Markdown code fences.
        $responseText = trim($responseText);

        $responseText = preg_replace(
            '/^```(?:json)?\s*|\s*```$/i',
            '',
            $responseText
        );

        $analysis = json_decode($responseText, true);

        if (
            !is_array($analysis) ||
            empty($analysis['summary']) ||
            !isset($analysis['metadata']) ||
            !is_array($analysis['metadata'])
        ) {
            throw new RuntimeException(
                'The AI model returned an invalid metadata response.'
            );
        }

        return [
            'summary' => $analysis['summary'],
            'metadata' => $analysis['metadata']
        ];
    }
}