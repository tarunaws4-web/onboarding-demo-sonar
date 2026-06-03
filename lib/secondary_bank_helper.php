<?php
/**
 * ============================================================================
 *  Secondary-bank helper — schema migration + small utilities used by the
 *  "Add Secondary Bank" workflow on merchants-list.php.
 *
 *  Adds these columns to business_applications (idempotent — runs once per
 *  session and is silent on failure):
 *
 *    PRIMARY-BANK augmentation (parallel to existing bankverification etc.):
 *      bank_added_at         DATETIME   — when primary bank was first saved
 *      bank_added_by         VARCHAR    — actor email
 *      bank_verify_at        DATETIME   — last primary verify timestamp
 *      bank_verify_resp      LONGTEXT   — full primary verify response blob
 *      bankeject             VARCHAR(10) — 'yes' / 'no' eject flag
 *      bank_eject_r1         TEXT       — eject reason (KMS-encrypted in caller)
 *
 *    SECONDARY-BANK columns (new):
 *      banknameadn, branchnameadn, accountnumberadn, ifsccodeadn,
 *      accounttypeadn, accountnameadn   — all KMS-encrypted in caller
 *      bankverificationadn  VARCHAR(40) — Verified / Pending / Failed / In Review
 *      bank_reason_adn      TEXT        — MANDATORY: why was secondary added (KMS-encrypted)
 *      bank_added_at_adn    DATETIME    — when secondary added
 *      bank_added_by_adn    VARCHAR(80) — actor email
 *      bank_verify_at_adn   DATETIME    — last secondary verify timestamp
 *      bank_verify_resp_adn LONGTEXT    — full secondary verify response blob
 *      bank_locked_adn      VARCHAR(10) — 'yes' after final continue, 'no' to re-edit
 *      bankejectadn         VARCHAR(10) — 'yes' / 'no'
 *      bank_eject_r2        TEXT        — eject reason for secondary
 *
 *    On business_documents (so it sits next to the other *_file columns):
 *      chequefileadn        TEXT        — KMS-encrypted S3 URL of cancelled cheque #2
 *
 *    APPLICATION-LEVEL deletion tracking:
 *      deleted_by  VARCHAR(80)
 *      deleted_at  DATETIME
 *
 *  Public API:
 *    sb_ensure_columns($mysqli)
 *    sb_is_enabled()                — checks settings + perm
 *    sb_can_user_edit($mysqli, $id) — checks lock + perm for current actor
 *
 *  Requires: $mysqli + settings_helper + permissions_helper in scope.
 * ============================================================================ */

if (!function_exists('sb_ensure_columns')) {

    /** Idempotent migration. Runs once per session. */
    function sb_ensure_columns(mysqli $mysqli) {
        if (!empty($_SESSION['__sb_cols_ok'])) return;

        /* Final policy:
             - All bank-related text/blob fields  → TEXT NULL  (no length cap)
             - Yes/no flag fields                 → VARCHAR(10) NULL
             - Timestamp fields                   → DATETIME NULL (native sort)
           Mirrors columns 1:1 across primary (bank 1) and secondary (bank 2). */
        $cols = [
            /* ── Primary bank augmentation ── */
            ['bank_added_at',        'DATETIME NULL'],
            ['bank_added_by',        'TEXT NULL'],
            ['bank_verify_at',       'DATETIME NULL'],
            ['bank_verify_resp',     'TEXT NULL'],
            ['bankeject',            'VARCHAR(10) NULL'],
            ['bank_eject_r1',        'TEXT NULL'],

            /* ── Secondary bank ── */
            ['banknameadn',          'TEXT NULL'],
            ['branchnameadn',        'TEXT NULL'],
            ['accountnumberadn',     'TEXT NULL'],
            ['ifsccodeadn',          'TEXT NULL'],
            ['accounttypeadn',       'TEXT NULL'],
            ['accountnameadn',       'TEXT NULL'],
            ['bankverificationadn',  'TEXT NULL'],
            ['bank_reason_adn',      'TEXT NULL'],
            ['bank_added_at_adn',    'DATETIME NULL'],
            ['bank_added_by_adn',    'TEXT NULL'],
            ['bank_verify_at_adn',   'DATETIME NULL'],
            ['bank_verify_resp_adn', 'TEXT NULL'],
            ['bank_locked_adn',      'TEXT NULL'],
            ['bankejectadn',         'VARCHAR(10) NULL'],
            ['bank_eject_r2',        'TEXT NULL'],

            /* ── App-level deletion tracking ── */
            ['deleted_by',           'TEXT NULL'],
            ['deleted_at',           'DATETIME NULL'],

            /* ── Final-submit body capture (the JSON that went back to the merchant browser) ── */
            ['final_submit_response','LONGTEXT NULL'],
            ['final_submit_at',      'DATETIME NULL'],
        ];

        /* These belong on business_documents (where every other *_file column lives). */
        $docCols = [
            ['chequefileadn',        'TEXT NULL'],
        ];

        try {
            foreach ($cols as [$name, $type]) {
                $r = @mysqli_query($mysqli, "SHOW COLUMNS FROM business_applications LIKE '$name'");
                $has = ($r && mysqli_num_rows($r) > 0);
                if ($r) mysqli_free_result($r);
                if (!$has) {
                    @mysqli_query($mysqli, "ALTER TABLE business_applications ADD COLUMN `$name` $type");
                }
            }
            foreach ($docCols as [$name, $type]) {
                $r = @mysqli_query($mysqli, "SHOW COLUMNS FROM business_documents LIKE '$name'");
                $has = ($r && mysqli_num_rows($r) > 0);
                if ($r) mysqli_free_result($r);
                if (!$has) {
                    @mysqli_query($mysqli, "ALTER TABLE business_documents ADD COLUMN `$name` $type");
                }
            }
            $_SESSION['__sb_cols_ok'] = 1;
        } catch (\Throwable $e) {
            /* silent — page can still render */
        }
    }

    /** Feature on at settings level? (Admin's global kill-switch). */
    function sb_is_enabled() {
        if (function_exists('setting_is_on')) {
            return setting_is_on('secondary_bank_enabled');
        }
        return true;   /* default ON if settings helper not loaded */
    }

    /** Allowed status values for bankverificationadn. */
    function sb_allowed_statuses() {
        return ['Pending', 'In Review', 'Verified', 'Failed', 'Cancelled'];
    }

    /** Is the secondary bank currently locked? returns bool. */
    function sb_is_locked(mysqli $mysqli, $application_id) {
        $st = $mysqli->prepare("SELECT bank_locked_adn FROM business_applications WHERE id = ? LIMIT 1");
        if (!$st) return false;
        $st->bind_param("s", $application_id);
        $st->execute();
        $st->bind_result($v);
        $st->fetch();
        $st->close();
        return strtolower(trim((string) $v)) === 'yes';
    }
}
