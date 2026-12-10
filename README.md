# Smart Asset Management Platform

A Docker-based, AI-powered asset management application built with PHP, PostgreSQL, pgvector, and Amazon Web Services (AWS). The platform allows users to upload, manage, analyze, and search digital assets through a web interface.

## Features

- **User authentication:** Account registration, login, and logout.
- **Asset management:** Upload, view, download, and delete user-owned assets.
- **Cloud storage:** Store uploaded files in Amazon S3.
- **Asynchronous processing:** Use Amazon SQS to coordinate background asset-processing jobs.
- **AI-powered analysis:** Generate asset summaries using Amazon Bedrock.
- **Semantic search:** Generate text embeddings and use PostgreSQL with pgvector to search assets by meaning.
- **Audio transcription integration:** Includes Amazon Transcribe integration for audio-processing workflows. Account-level service activation is still pending verification.

## Technologies

| Category | Technology |
|---|---|
| Backend | PHP 8.3 |
| Web server | Apache |
| Database | PostgreSQL 16 |
| Vector search | pgvector |
| Containers | Docker and Docker Compose |
| Cloud storage | Amazon S3 |
| Message queue | Amazon SQS |
| AI analysis | Amazon Bedrock |
| Embeddings | Amazon Titan |
| Audio transcription | Amazon Transcribe |
| Dependency management | Composer |

## Project Structure

```text
CIS3100-Final/
├── public/             # Web pages and frontend assets
│   ├── assets/         # CSS and other frontend resources
│   └── includes/       # Shared page layout components
├── shared/             # Database, AWS, and asset-processing services
├── worker/             # Background processing workers
├── sql/                # Database initialization script
├── Dockerfile          # Multi-stage Docker image definition
├── docker-compose.yml  # Application service configuration
├── composer.json       # PHP dependencies
├── composer.lock       # Locked dependency versions
├── .env.example        # Environment variable template
├── .gitignore          # Files excluded from Git
└── .dockerignore       # Files excluded from Docker builds
```

## Requirements

Before running the application, make sure you have:

- Docker Desktop
- An AWS account
- AWS CLI configured with an appropriate local profile
- Access to the AWS resources used by the application
- A copy of this repository

## Configuration

1. Clone the repository:

   ```bash
   git clone https://github.com/YOUR-USERNAME/CIS3100-Final.git
   cd CIS3100-Final
   ```

2. Create a local `.env` file using `.env.example` as a template.

3. Configure the required database and AWS environment variables:

   - `DB_NAME`
   - `DB_USER`
   - `DB_PASSWORD`
   - `AWS_PROFILE`
   - `AWS_REGION`
   - `AWS_S3_BUCKET`
   - `AWS_SQS_QUEUE_URL`

4. Make sure the AWS profile and IAM permissions allow access to the required S3, SQS, and Bedrock resources.

**Important:** Never commit `.env` or AWS credentials to the public repository.

## Running the Application

Build the Docker image:

```bash
docker build -t smart-asset-platform:latest .
```

Start the application services:

```bash
docker compose up -d
```

Check the running containers:

```bash
docker compose ps
```

Open the application in your browser:

[http://localhost:8080](http://localhost:8080)

The application uses Docker Compose to run the PHP web application, background worker, and PostgreSQL database.

To stop the services without deleting persistent database or upload volumes:

```bash
docker compose down
```

## AWS Architecture

The application uses AWS services to support cloud storage, asynchronous processing, and AI-assisted asset analysis.

- **Amazon S3:** Stores uploaded assets.
- **Amazon SQS:** Supports asynchronous processing workflows.
- **Amazon Bedrock:** Provides AI-powered asset analysis and summarization.
- **Amazon Titan:** Generates embeddings used in semantic search.
- **Amazon Transcribe:** Integrated into the audio-processing workflow; successful account-level activation remains to be verified.

PostgreSQL and pgvector store application data and support vector-based semantic search.

## Security Considerations

- Environment-specific configuration is stored locally in `.env`.
- `.env` and AWS credentials are excluded from version control.
- Uploaded files and database data use Docker-managed persistent volumes.
- The application uses a non-root Linux user inside its runtime container.
- Database queries use parameterized statements.
- Asset operations are restricted to authenticated users and their own assets.

## Project Status

The core application has been implemented and tested, including registration, authentication, asset uploads, downloads, deletion, AI-generated summaries, and semantic search.

Amazon Transcribe integration is present in the project, but account-level activation has not yet been confirmed.
