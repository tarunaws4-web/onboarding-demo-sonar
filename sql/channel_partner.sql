-- ============================================================================
--  Channel Partner / Sub-merchant feature — schema migration (v3)
--
--  lib/channel_helper.php's chc_ensure_schema() auto-applies these on first
--  load (per session, flag __chc_schema_v3). This file is the manual DDL
--  for DBAs who prefer to run migrations explicitly.
--
--  Per spec: all variable-width string columns are TEXT (no width limits).
--  Only TINYINT/DATETIME/INT use fixed types. Display-name / actor-email /
--  locker-email columns hold KMS-encrypted envelope JSON (so they need
--  TEXT for length). Plain columns (channel_code / channel_status /
--  parent_channel_code) are also TEXT for uniformity and to avoid
--  "Data too long" errors on future format changes.
-- ============================================================================

-- ── 1. business_applications: channel-side columns ────────────────────────
ALTER TABLE business_applications
    ADD COLUMN is_channel            TINYINT(1)   NOT NULL DEFAULT 0,
    ADD COLUMN channel_code          TEXT         NULL,           -- plain (CH-IMONEY-XXXXXX-YYYY)
    ADD COLUMN channel_display_name  TEXT         NULL,           -- KMS-encrypted envelope
    ADD COLUMN channel_enabled_at    DATETIME     NULL,
    ADD COLUMN channel_enabled_by    TEXT         NULL,           -- KMS-encrypted envelope (admin email)
    ADD COLUMN channel_status        TEXT         NULL;           -- plain ('active'|'suspended')

-- Lookup index on channel_code — TEXT requires a key length, 40 chars is plenty
-- for "CH-IMONEY-XXXXXXX-YYYY" (max 22 chars).
ALTER TABLE business_applications
    ADD INDEX idx_channel_code (channel_code(40));

-- NOTE: We intentionally do NOT add UNIQUE on channel_code because MySQL
-- requires a fixed key length for UNIQUE on TEXT. Uniqueness is enforced in
-- chc_make_channel() via a pre-write existence check.

-- ── 2. merchant_info: sub-merchant parent linkage + lock ──────────────────
ALTER TABLE merchant_info
    ADD COLUMN parent_channel_id   INT          NULL,
    ADD COLUMN parent_channel_code TEXT         NULL,             -- plain
    ADD COLUMN channel_locked      TINYINT(1)   NOT NULL DEFAULT 0,
    ADD COLUMN channel_locked_at   DATETIME     NULL,
    ADD COLUMN channel_locked_by   TEXT         NULL;             -- KMS-encrypted envelope

ALTER TABLE merchant_info
    ADD INDEX idx_parent_channel (parent_channel_id);

-- ── 3. (Optional) If you already deployed an older version with VARCHAR
--      columns, run these to force-convert to TEXT:
--
--   ALTER TABLE business_applications
--     MODIFY COLUMN channel_code         TEXT NULL,
--     MODIFY COLUMN channel_display_name TEXT NULL,
--     MODIFY COLUMN channel_enabled_by   TEXT NULL,
--     MODIFY COLUMN channel_status       TEXT NULL;
--
--   ALTER TABLE merchant_info
--     MODIFY COLUMN parent_channel_code  TEXT NULL,
--     MODIFY COLUMN channel_locked_by    TEXT NULL;
--
--   -- If the old UNIQUE index on channel_code is still there (it blocks the
--   -- TEXT MODIFY), drop it first:
--   ALTER TABLE business_applications DROP INDEX uniq_channel_code;
--   ALTER TABLE business_applications ADD  INDEX idx_channel_code (channel_code(40));

-- ── 4. Sanity check ──────────────────────────────────────────────────────
-- SHOW COLUMNS FROM business_applications LIKE 'channel%';
-- SHOW COLUMNS FROM merchant_info        LIKE 'parent_channel%';
-- SELECT COUNT(*) AS channels    FROM business_applications WHERE is_channel = 1;
-- SELECT COUNT(*) AS submerchants FROM merchant_info        WHERE channel_locked = 1;
