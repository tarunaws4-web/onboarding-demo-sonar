-- ============================================================================
--  Health-check encrypted config storage
--  All `config_value` rows are KMS-envelope encrypted (AES-256-GCM under a
--  KMS-wrapped data key). lib/health_check_helper.php auto-creates this table
--  on first run via hc_ensure_schema(); this file is the manual DDL.
-- ============================================================================

CREATE TABLE IF NOT EXISTS health_check_config (
    config_key    VARCHAR(120) NOT NULL PRIMARY KEY,
    config_value  LONGTEXT     NULL,        -- KMS envelope JSON, base64-wrapped
    is_secret     TINYINT(1)   DEFAULT 1,
    updated_at    DATETIME     NULL,
    updated_by    VARCHAR(160) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Optional: migrate any legacy plain hc_* values that were previously written
-- to app_settings by the older config_save action. Run ONCE after deploying
-- the new code, then drop the rows from app_settings.
--
--   INSERT INTO health_check_config (config_key, config_value, is_secret, updated_at, updated_by)
--   SELECT setting_key, setting_value, 1, NOW(), 'migration'
--     FROM app_settings
--    WHERE setting_key LIKE 'hc\_%'
--      AND setting_key NOT IN (SELECT config_key FROM health_check_config);
--
--   -- ⚠️ These rows were PLAIN — re-save them through the Configure modal
--   --     so they get re-written through hc_cfg_save() (which KMS-encrypts).
--   --     Until you do that, hc_cfg_get() will return them as plaintext via the
--   --     legacy-fallback branch.
--
--   DELETE FROM app_settings WHERE setting_key LIKE 'hc\_%';
