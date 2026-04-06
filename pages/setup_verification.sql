-- ============================================================
-- EcoMart — Trust & Verification Tables
-- Run in phpMyAdmin → ecomart database → SQL tab
-- ============================================================

USE ecomart;

-- ─────────────────────────────────────────
-- TIER 1: Seller Verification Applications
-- ─────────────────────────────────────────
CREATE TABLE IF NOT EXISTS seller_verifications (
  id                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id             INT UNSIGNED NOT NULL UNIQUE,
  status              ENUM('pending','approved','rejected','suspended') DEFAULT 'pending',

  -- Seller-submitted info
  business_name       VARCHAR(255)  DEFAULT NULL,
  business_type       ENUM('individual','registered_business','manufacturer','brand') DEFAULT 'individual',
  national_id_number  VARCHAR(50)   DEFAULT NULL,
  mpesa_number        VARCHAR(20)   DEFAULT NULL COMMENT 'Verified M-Pesa business number',
  business_location   VARCHAR(255)  DEFAULT NULL,
  website_url         VARCHAR(500)  DEFAULT NULL,

  -- Uploaded documents (filenames stored)
  doc_national_id     VARCHAR(500)  DEFAULT NULL COMMENT 'National ID photo filename',
  doc_business_permit VARCHAR(500)  DEFAULT NULL COMMENT 'Business permit filename',
  doc_selfie          VARCHAR(500)  DEFAULT NULL COMMENT 'Selfie holding ID filename',

  -- Admin review
  reviewed_by         INT UNSIGNED  DEFAULT NULL COMMENT 'Admin user ID',
  reviewed_at         TIMESTAMP     DEFAULT NULL,
  rejection_reason    TEXT          DEFAULT NULL,
  admin_notes         TEXT          DEFAULT NULL,

  -- AI pre-screen result
  ai_prescreened      TINYINT(1)    DEFAULT 0,
  ai_prescreen_result JSON          DEFAULT NULL,

  submitted_at        TIMESTAMP     DEFAULT CURRENT_TIMESTAMP,
  updated_at          TIMESTAMP     DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

  FOREIGN KEY (user_id)      REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (reviewed_by)  REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ─────────────────────────────────────────
-- TIER 2: Per-Product Proof Documents
-- ─────────────────────────────────────────
CREATE TABLE IF NOT EXISTS product_proofs (
  id                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  product_id          INT UNSIGNED NOT NULL UNIQUE,
  seller_id           INT UNSIGNED NOT NULL,

  proof_type          ENUM('invoice','receipt','manufacturer_cert','brand_auth','import_doc','photo_proof','other') DEFAULT 'other',
  doc_filename        VARCHAR(500)  NOT NULL,
  doc_description     TEXT          DEFAULT NULL COMMENT 'Seller explains what the doc shows',

  -- AI verdict (from Claude vision API)
  ai_status           ENUM('pending','processing','verified','suspicious','unverifiable') DEFAULT 'pending',
  ai_confidence       TINYINT       DEFAULT 0  COMMENT '0-100 confidence score',
  ai_verdict_summary  TEXT          DEFAULT NULL COMMENT 'Human-readable AI explanation',
  ai_flags            JSON          DEFAULT NULL COMMENT 'Array of specific flags raised',
  ai_processed_at     TIMESTAMP     DEFAULT NULL,

  -- Admin can override AI
  admin_override      ENUM('none','approved','rejected') DEFAULT 'none',
  admin_notes         TEXT          DEFAULT NULL,
  admin_reviewed_by   INT UNSIGNED  DEFAULT NULL,

  submitted_at        TIMESTAMP     DEFAULT CURRENT_TIMESTAMP,
  updated_at          TIMESTAMP     DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

  FOREIGN KEY (product_id)         REFERENCES products(id) ON DELETE CASCADE,
  FOREIGN KEY (seller_id)          REFERENCES users(id)    ON DELETE CASCADE,
  FOREIGN KEY (admin_reviewed_by)  REFERENCES users(id)    ON DELETE SET NULL,
  INDEX idx_ai_status (ai_status),
  INDEX idx_seller    (seller_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ─────────────────────────────────────────
-- Add verified columns to users & products
-- (safe to run even if columns exist)
-- ─────────────────────────────────────────
ALTER TABLE users
  ADD COLUMN IF NOT EXISTS is_verified_seller  TINYINT(1) DEFAULT 0 COMMENT 'Tier 1 approved',
  ADD COLUMN IF NOT EXISTS verified_at         TIMESTAMP  DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS verification_badge  VARCHAR(50) DEFAULT NULL COMMENT 'e.g. verified_seller, top_seller';

ALTER TABLE products
  ADD COLUMN IF NOT EXISTS proof_status  ENUM('none','pending','verified','suspicious') DEFAULT 'none',
  ADD COLUMN IF NOT EXISTS proof_id      INT UNSIGNED DEFAULT NULL;

SELECT 'Trust tables created successfully! ✅' AS message;
