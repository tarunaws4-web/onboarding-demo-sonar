-- ============================================================================
--  Channel Partner / Sub-merchant feature — schema migration
--
--  lib/channel_helper.php's chc_ensure_schema() auto-applies these on first
--  load (per session). This file is the manual DDL for DBAs who prefer to
--  run migrations explicitly.
-- ============================================================================

-- ── 1. business_applications: channel-side columns ────────────────────────
ALTER TABLE business_applications
    ADD COLUMN is_channel            TINYINT(1)   NOT NULL DEFAULT 0,
    ADD COLUMN channel_code          VARCHAR(20)  NULL,
    ADD COLUMN channel_display_name  VARCHAR(255) NULL,
    ADD COLUMN channel_enabled_at    DATETIME     NULL,
    ADD COLUMN channel_enabled_by    VARCHAR(160) NULL,
    ADD COLUMN channel_status        VARCHAR(20)  NOT NULL DEFAULT 'active';   -- 'active' | 'suspended'

ALTER TABLE business_applications
    ADD UNIQUE INDEX uniq_channel_code (channel_code);

-- ── 2. merchant_info: sub-merchant parent linkage + lock ──────────────────
ALTER TABLE merchant_info
    ADD COLUMN parent_channel_id   INT          NULL,
    ADD COLUMN parent_channel_code VARCHAR(20)  NULL,
    ADD COLUMN channel_locked      TINYINT(1)   NOT NULL DEFAULT 0,
    ADD COLUMN channel_locked_at   DATETIME     NULL,
    ADD COLUMN channel_locked_by   VARCHAR(160) NULL;

ALTER TABLE merchant_info
    ADD INDEX idx_parent_channel (parent_channel_id);

-- ── 3. Sanity check ──────────────────────────────────────────────────────
-- After running, verify with:
-- SELECT COUNT(*) AS channels FROM business_applications WHERE is_channel = 1;
-- SELECT COUNT(*) AS submerchants FROM merchant_info WHERE channel_locked = 1;
