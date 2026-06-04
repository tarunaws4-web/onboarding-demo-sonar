-- ============================================================================
--  health_check_log — one-shot dedupe
--  Going forward, hc_save_result() does DELETE-then-INSERT so this table
--  stays at exactly one row per component. Run this ONCE to clean up the
--  rows that accumulated under the older insert-every-time behavior.
-- ============================================================================

-- Keep only the latest row (MAX(id)) per component — delete the rest.
DELETE hcl
  FROM health_check_log hcl
  JOIN (
        SELECT component, MAX(id) AS keep_id
          FROM health_check_log
         GROUP BY component
       ) latest
    ON hcl.component = latest.component
   AND hcl.id        < latest.keep_id;

-- Optional: reclaim the auto-increment ids (cosmetic only).
-- OPTIMIZE TABLE health_check_log;
