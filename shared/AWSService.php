<?php

require_once __DIR__ . '/../vendor/autoload.php';

use Aws\S3\S3Client;
use Aws\Sqs\SqsClient;
use Aws\BedrockRuntime\BedrockRuntimeClient;
use Aws\TranscribeService\TranscribeServiceClient;
use Aws\Credentials\CredentialProvider;

class AWSService
{
    private S3Client $s3Client;
    private SqsClient $sqsClient;
    private BedrockRuntimeClient $bedrockClient;
    private TranscribeServiceClient $transcribeClient;

    public function __construct()
    {
        $region = getenv('AWS_REGION') ?: 'us-east-2';
        $profile = getenv('AWS_PROFILE');

        $config = [
            'version' => 'latest',
            'region' => $region
        ];

        // Use local AWS credentials during development.
        // Production will use the ECS task role.
        if ($profile) {
            $credentials = CredentialProvider::ini(
                $profile,
                '/home/appuser/.aws/credentials'
            );

            $config['credentials'] =
                CredentialProvider::memoize($credentials);
        }

        $this->s3Client = new S3Client($config);
        $this->sqsClient = new SqsClient($config);
        $this->bedrockClient = new BedrockRuntimeClient($config);
        $this->transcribeClient = new TranscribeServiceClient($config);
    }

    public function getS3Client(): S3Client
    {
        return $this->s3Client;
    }

    public function getSqsClient(): SqsClient
    {
        return $this->sqsClient;
    }

    public function getBedrockClient(): BedrockRuntimeClient
    {
        return $this->bedrockClient;
    }

    public function getTranscribeClient(): TranscribeServiceClient
    {
        return $this->transcribeClient;
    }

    public function getVisionModelId(): string
    {
        return getenv('BEDROCK_VISION_MODEL_ID')
            ?: 'us.amazon.nova-lite-v1:0';
    }

    public function getBucketName(): string
    {
        $bucket = getenv('AWS_S3_BUCKET');

        if (!$bucket) {
            throw new RuntimeException(
                'AWS S3 bucket is not configured.'
            );
        }

        return $bucket;
    }

    public function getQueueUrl(): string
    {
        $queueUrl = getenv('AWS_SQS_QUEUE_URL');

        if (!$queueUrl) {
            throw new RuntimeException(
                'AWS SQS queue URL is not configured.'
            );
        }

        return $queueUrl;
    }
}