<?php
/**
 * ============================================================================
 *  PG-push helper — shared utilities for the 4 push paths:
 *
 *    1. merchants/registration.php           → merchant_create_pg_*
 *    2. ajax/final_submit.php (app push)     → application_create_pg_*
 *    3. ajax/final_submit.php (tech push)    → merchant_on_pg_*
 *    4. ajax_admin/push_application_payload  → application_create_pg_*
 *    5. ajax_admin/push_merchant_tech        → merchant_on_pg_*
 *    6. ajax_admin/push_merchant_to_pg       → merchant_create_pg_*  (already wired)
 *
 *  Provides:
 *    pg_ensure_response_columns($mysqli)   – idempotent ALTER TABLE migration
 *    pg_curl_setup_no_header_bug($ch)      – the curl options that PREVENT
 *                                            the "headers prepended to body"
 *                                            bug and capture headers separately
 *    pg_build_full_blob(...)               – build the pretty-printed JSON
 *                                            string that goes into *_response
 *
 *  Requires: $mysqli already in scope when first called.
 * ============================================================================ */

if (!function_exists('pg_ensure_response_columns')) {

    /**
     * One-shot per session — adds:
     *   merchant_info.merchant_create_pg_response             LONGTEXT NULL
     *   business_applications.application_create_pg_response  LONGTEXT NULL
     *   business_applications.merchant_on_pg_response         LONGTEXT NULL
     *
     * Silent on failure — page can still render with the older schema.
     */
    function pg_ensure_response_columns(mysqli $mysqli) {
        if (!empty($_SESSION['__pg_resp_cols_ok'])) return;

        $todo = [
            ['table' => 'merchant_info',         'column' => 'merchant_create_pg_response', 'type' => 'LONGTEXT NULL'],
            ['table' => 'business_applications', 'column' => 'application_create_pg_response', 'type' => 'LONGTEXT NULL'],
            ['table' => 'business_applications', 'column' => 'merchant_on_pg_response',    'type' => 'LONGTEXT NULL'],
            /* tech-push merchant_id mapping + dedicated response capture */
            ['table' => 'business_applications', 'column' => 'pg_merchant_id',             'type' => 'VARCHAR(80) NULL'],
            ['table' => 'business_applications', 'column' => 'pg_merchant_response',       'type' => 'LONGTEXT NULL'],
            ['table' => 'business_applications', 'column' => 'pg_merchant_response_time',  'type' => 'DATETIME NULL'],
        ];

        try {
            foreach ($todo as $row) {
                $t = $row['table']; $c = $row['column']; $ty = $row['type'] ?? 'LONGTEXT NULL';
                $r = @mysqli_query($mysqli, "SHOW COLUMNS FROM `$t` LIKE '$c'");
                $has = ($r && mysqli_num_rows($r) > 0);
                if ($r) mysqli_free_result($r);
                if (!$has) {
                    @mysqli_query($mysqli, "ALTER TABLE `$t` ADD COLUMN `$c` $ty");
                }
            }
            $_SESSION['__pg_resp_cols_ok'] = 1;
        } catch (\Throwable $e) {
            /* silent — column may already exist, or DB user lacks ALTER */
        }
    }

    /**
     * Build a single pretty-printed JSON blob from a curl invocation.
     * The same blob is saved to *_response columns AND returned to the
     * frontend so the popup can render the full request/response trail.
     *
     * @param int        $code          HTTP status code
     * @param string     $err           curl_error() output
     * @param float      $durationSec   total request time (microtime diff)
     * @param string     $url           full request URL
     * @param string     $ctype         response Content-Type header
     * @param string[]   $respHeaders   captured response headers (one per line)
     * @param string     $respBody      raw response body — full, no truncation
     * @param array|null $rawJson       parsed JSON (or null if body wasn't JSON)
     * @return string                   pretty-printed JSON
     */
    function pg_build_full_blob(
        int $code, string $err, float $durationSec, string $url,
        string $ctype, array $respHeaders, string $respBody, $rawJson
    ): string {
        return (string) json_encode([
            'http_code'        => $code,
            'curl_error'       => $err,
            'duration_s'       => $durationSec,
            'pushed_at'        => date('Y-m-d H:i:s'),
            'request_url'      => $url,
            'response_headers' => $respHeaders,
            'content_type'     => $ctype,
            'response_body'    => $respBody,
            'response_parsed'  => $rawJson,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    }
}
