-- ==========================================
-- SMART ASSET MANAGEMENT PLATFORM
-- Database Initialization
-- PostgreSQL 16 + pgvector
-- ==========================================

-- Enable pgvector for semantic similarity search
CREATE EXTENSION IF NOT EXISTS vector;


-- ==========================================
-- 1. USERS TABLE
-- Authentication, Roles, and Two-Factor Authentication
-- ==========================================

CREATE TABLE IF NOT EXISTS users (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),

    email VARCHAR(255) UNIQUE NOT NULL,

    password_hash VARCHAR(255) NOT NULL,

    full_name VARCHAR(120) NOT NULL,

    role VARCHAR(20) NOT NULL DEFAULT 'user'
        CHECK (role IN ('user', 'admin')),

    -- Two-Factor Authentication settings
    two_factor_method VARCHAR(20) NOT NULL DEFAULT 'none'
        CHECK (two_factor_method IN ('none', 'totp', 'email')),

    totp_secret VARCHAR(64),

    email_otp_hash VARCHAR(255),

    email_otp_expires_at TIMESTAMP WITH TIME ZONE,

    created_at TIMESTAMP WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP
);


-- ==========================================
-- 2. ASSETS TABLE
-- Uploaded Files, AI Metadata, and Embeddings
-- ==========================================

CREATE TABLE IF NOT EXISTS assets (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),

    user_id UUID NOT NULL
        REFERENCES users(id) ON DELETE CASCADE,

    filename VARCHAR(255) NOT NULL,

    storage_uri TEXT NOT NULL,

    mime_type VARCHAR(100) NOT NULL,

    status VARCHAR(20) NOT NULL DEFAULT 'PENDING'
        CHECK (status IN ('PENDING', 'PROCESSING', 'COMPLETED', 'FAILED')),

    summary TEXT,

    extracted_metadata JSONB,

    -- Text embeddings for semantic search
    text_embedding vector(1024),

    -- Multimodal embeddings for cross-modal search
    multimodal_embedding vector(1408),

    -- General processing error information
    error_message TEXT,

    -- Amazon Transcribe job tracking
    transcription_job_name VARCHAR(255) UNIQUE,

    transcription_status VARCHAR(20)
        CHECK (
            transcription_status IN (
                'IN_PROGRESS',
                'COMPLETED',
                'FAILED'
            )
        ),

    -- Extracted speech transcript
    transcript_text TEXT,

    created_at TIMESTAMP WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP
);


-- ==========================================
-- 3. PERFORMANCE INDEXES
-- ==========================================

-- Find assets belonging to a particular user
CREATE INDEX IF NOT EXISTS idx_assets_user_id
    ON assets(user_id);

-- Find assets by processing status
CREATE INDEX IF NOT EXISTS idx_assets_status
    ON assets(status);

-- Text embedding similarity search
CREATE INDEX IF NOT EXISTS idx_assets_text_embedding
    ON assets USING hnsw (text_embedding vector_cosine_ops);

-- Multimodal embedding similarity search
CREATE INDEX IF NOT EXISTS idx_assets_multimodal_embedding
    ON assets USING hnsw (multimodal_embedding vector_cosine_ops);

-- Find assets by transcription status
CREATE INDEX IF NOT EXISTS idx_assets_transcription_status
    ON assets(transcription_status);