<?php
/**
 * ============================================================================
 *  API fetch log — records every hit to /api/v1/application (the endpoint the
 *  payment gateway calls to pull a merchant's application data).
 *
 *  Stores: when, from where (IP / UA), what was requested (X-Application-ID),
 *  the HTTP result, and the FULL response payload (KMS-encrypted, since it
 *  contains PII). Viewable only by staff (merchants-list eye panel + KYC PDF).
 * ============================================================================ */

if (!function_exists('api_fetch_log_ensure_schema')) {

    function api_fetch_log_ensure_schema(mysqli $mysqli): void
    {
        static $done = false;
        if ($done) return; $done = true;
        try {
            @mysqli_query($mysqli, "CREATE TABLE IF NOT EXISTS api_fetch_log (
                id BIGINT AUTO_INCREMENT PRIMARY KEY,
                application_id VARCHAR(64) NULL,
                pg_merchant_id VARCHAR(64) NULL,
                ip VARCHAR(64) NULL,
                user_agent VARCHAR(255) NULL,
                status_code INT NULL,
                result VARCHAR(20) NULL,
                message VARCHAR(255) NULL,
                req_app_id VARCHAR(128) NULL,
                response_enc LONGTEXT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_afl_app (application_id),
                INDEX idx_afl_pg (pg_merchant_id),
                INDEX idx_afl_when (created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
        } catch (\Throwable $e) { /* exists */ }
    }

    /**
     * Record one API hit. $opts keys:
     *   application_id, pg_merchant_id, status_code, result, message,
     *   req_app_id, response (array|string)
     */
    function api_fetch_log_record(mysqli $mysqli, array $opts): void
    {
        try {
            api_fetch_log_ensure_schema($mysqli);

            $resp = $opts['response'] ?? '';
            if (is_array($resp)) $resp = json_encode($resp, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            $resp = (string)$resp;
            /* cap stored response so a huge payload can't blow up the row */
            if (strlen($resp) > 200000) $resp = substr($resp, 0, 200000) . '…[truncated]';
            $respEnc = ($resp !== '' && function_exists('encryptData')) ? encryptData($resp) : $resp;

            $ip  = (string)($_SERVER['REMOTE_ADDR'] ?? '');
            if ($ip === '::1' || $ip === '0:0:0:0:0:0:0:1') $ip = '127.0.0.1 (localhost)';
            $ua  = substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);

            $appId = (string)($opts['application_id'] ?? '');
            $pgId  = (string)($opts['pg_merchant_id'] ?? '');
            $code  = (int)($opts['status_code'] ?? 0);
            $res   = (string)($opts['result'] ?? '');
            $msg   = substr((string)($opts['message'] ?? ''), 0, 255);
            $reqId = substr((string)($opts['req_app_id'] ?? ''), 0, 128);

            /* store created_at in IST (column default is CURRENT_TIMESTAMP = server UTC) */
            try { $nowIst = (new DateTime('now', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d H:i:s'); }
            catch (\Throwable $e) { $nowIst = gmdate('Y-m-d H:i:s', time() + 19800); }

            $st = $mysqli->prepare("INSERT INTO api_fetch_log
                (application_id, pg_merchant_id, ip, user_agent, status_code, result, message, req_app_id, response_enc, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            if ($st) {
                $st->bind_param('ssssisssss', $appId, $pgId, $ip, $ua, $code, $res, $msg, $reqId, $respEnc, $nowIst);
                $st->execute();
                $st->close();
            }
        } catch (\Throwable $e) {
            error_log('[api_fetch_log] ' . $e->getMessage());
        }
    }
}
