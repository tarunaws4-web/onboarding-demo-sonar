<?php
/**
 * ============================================================================
 *  Health Check helper — observability for the onboarding stack.
 *
 *  Components checked (V1):
 *    aws_kms                — encrypt/decrypt roundtrip on KMS
 *    aws_s3                 — upload a fixed test image to S3, verify URL
 *    db_ping                — DB connection + simple SELECT 1
 *    digio                  — stub (user will provide fixed test request)
 *    business_pan           — stub (fixed PAN, e.g. AAAAA0000A)
 *    gst                    — stub (fixed GSTIN)
 *    kyc                    — stub
 *    pep                    — stub
 *    pennydrop              — stub (fixed bank account + IFSC)
 *    push_merchant_tech     — stub (fixed payload)
 *
 *  Storage:
 *    health_check_log table — full details_encrypted blob (KMS) so
 *    request/response transcripts stay protected at rest.
 *
 *  Public API:
 *    hc_ensure_schema($mysqli)
 *    hc_components()             → ordered list of [key, label, icon, kind]
 *    hc_run_all($mysqli, $actor) → array of per-component results
 *    hc_run_one($mysqli, $key, $actor) → single result
 *    hc_save_result($mysqli, $run_id, $component, $status, $msg, $details, $dur_ms, $actor, $kind)
 *    hc_recent_summary($mysqli)  → latest status per component
 *    hc_get_details($mysqli, $id) → decrypted row
 *
 *  Requires: $mysqli + auth/kms helpers + AWS S3 helpers in scope.
 * ============================================================================ */

if (!function_exists('hc_ensure_schema')) {

    function hc_ensure_schema(mysqli $mysqli) {
        if (!empty($_SESSION['__hc_schema_ok'])) return;
        try {
            @mysqli_query($mysqli, "
                CREATE TABLE IF NOT EXISTS health_check_log (
                    id              INT AUTO_INCREMENT PRIMARY KEY,
                    run_id          VARCHAR(40) NULL,
                    run_kind        VARCHAR(20) NULL,
                    component       VARCHAR(60) NOT NULL,
                    status          VARCHAR(20) NOT NULL,
                    message         TEXT NULL,
                    duration_ms     INT NULL,
                    started_at      DATETIME NULL,
                    finished_at     DATETIME NULL,
                    actor           VARCHAR(160) NULL,
                    details_encrypted LONGTEXT NULL,
                    INDEX idx_hc_component (component),
                    INDEX idx_hc_run_id (run_id),
                    INDEX idx_hc_finished (finished_at)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");
            @mysqli_query($mysqli, "
                CREATE TABLE IF NOT EXISTS health_check_config (
                    config_key    VARCHAR(120) NOT NULL PRIMARY KEY,
                    config_value  LONGTEXT NULL,
                    is_secret     TINYINT(1) DEFAULT 1,
                    updated_at    DATETIME NULL,
                    updated_by    VARCHAR(160) NULL
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");
            $_SESSION['__hc_schema_ok'] = 1;
        } catch (\Throwable $e) { /* silent */ }
    }

    /* ----- KMS-encrypted config read/write -----
       Values written via hc_cfg_save are KMS-encrypted at rest.
       hc_cfg_get returns the decrypted plaintext, or $default if missing. */
    function hc_cfg_save(mysqli $mysqli, string $key, string $plaintext, string $actor = 'system'): bool {
        try {
            $enc = function_exists('encryptData') ? encryptData($plaintext) : $plaintext;
            /* DELETE-then-INSERT — bulletproof against missing PK */
            $del = $mysqli->prepare("DELETE FROM health_check_config WHERE config_key = ?");
            if ($del) { $del->bind_param("s", $key); $del->execute(); $del->close(); }
            $secret = 1;
            $st = $mysqli->prepare("
                INSERT INTO health_check_config (config_key, config_value, is_secret, updated_at, updated_by)
                VALUES (?, ?, ?, NOW(), ?)
            ");
            if (!$st) return false;
            $st->bind_param("ssis", $key, $enc, $secret, $actor);
            $ok = $st->execute();
            $st->close();
            return (bool) $ok;
        } catch (\Throwable $e) { error_log('[hc_cfg_save] ' . $e->getMessage()); return false; }
    }

    function hc_cfg_get(mysqli $mysqli, string $key, string $default = ''): string {
        try {
            $st = $mysqli->prepare("SELECT config_value FROM health_check_config WHERE config_key = ? LIMIT 1");
            if (!$st) return $default;
            $st->bind_param("s", $key);
            $st->execute();
            $st->bind_result($v);
            $hit = $st->fetch();
            $st->close();
            if (!$hit || $v === null || $v === '') return $default;

            /* KMS decrypt — same envelope as encryptData/safe pattern */
            global $kmsClient;
            $decoded = json_decode(base64_decode($v), true);
            if (!is_array($decoded) || !isset($decoded['key'])) return $v; /* plain (legacy / fallback) */
            $r   = $kmsClient->decrypt(['CiphertextBlob' => base64_decode($decoded['key'])]);
            $dec = openssl_decrypt(
                base64_decode($decoded['ciphertext']), 'aes-256-gcm', $r['Plaintext'],
                OPENSSL_RAW_DATA, base64_decode($decoded['iv']), base64_decode($decoded['tag'])
            );
            return ($dec === false) ? $default : $dec;
        } catch (\Throwable $e) { error_log('[hc_cfg_get] ' . $e->getMessage()); return $default; }
    }

    /* ---------- configurable test inputs (set from Config modal) ----------
       URLs + auth come from $_ENV (DIGIO_BASE_URL / DIGIO_AUTH / PEP_KEY).
       User only enters the *test data* (PAN / GSTIN / name / etc). */
    function hc_config_keys() {
        return [
            /* api/v1/application self-check */
            'hc_api_v1_url'           => ['label' => 'api/v1/application URL',          'type' => 'text', 'placeholder' => 'https://uatonboarding.imoneypg.com/api/v1/application/', 'kind' => 'integration'],
            'hc_api_v1_app_id'        => ['label' => 'api/v1/application — Test app id','type' => 'text', 'placeholder' => 'a known pg_merchant_id or business_applications.id from your DB', 'kind' => 'integration'],

            /* Business PAN — same flow as ajax/fetch_business_pan.php (DigiO PAN endpoint) */
            'hc_pan_test'             => ['label' => 'Business PAN — fixed test value', 'type' => 'text', 'placeholder' => 'AAFCA9368M (business PAN, 4th char != P)', 'kind' => 'kyc'],

            /* GST — same flow as ajax/fetch_gst_details.php (DigiO GST endpoint) */
            'hc_gst_test'             => ['label' => 'GST — fixed test GSTIN',          'type' => 'text', 'placeholder' => '07AAFCA9368M2Z0', 'kind' => 'kyc'],

            /* KYC — DigiO with_template flow (ajax/kyc/kyc_auth1.php) */
            'hc_kyc_customer_identifier' => ['label' => 'KYC — customer identifier (phone)', 'type' => 'text', 'placeholder' => '9999999999',          'kind' => 'kyc'],
            'hc_kyc_customer_name'       => ['label' => 'KYC — customer name',               'type' => 'text', 'placeholder' => 'HC Test',             'kind' => 'kyc'],
            'hc_kyc_template_name'       => ['label' => 'KYC — DigiO template name',         'type' => 'text', 'placeholder' => 'DIGILOCKER_AADHAAR_PAN_Clone', 'kind' => 'kyc'],

            /* S3 — optional override; relative path from app root (e.g. assets/images/imoneypayfav.jpg) */
            'hc_s3_test_file'            => ['label' => 'S3 — test file (relative path, optional)', 'type' => 'text', 'placeholder' => 'assets/images/imoneypayfav.jpg', 'kind' => 'storage'],

            /* PEP — same flow as ajax/kyc/fetch_kyc.php (DigiO AML screen endpoint) */
            'hc_pep_name'             => ['label' => 'PEP — test name (UPPERCASE)',     'type' => 'text', 'placeholder' => 'YOUR NAME', 'kind' => 'compliance'],
            'hc_pep_pan'              => ['label' => 'PEP — test PAN',                  'type' => 'text', 'placeholder' => 'FJNPP11111E',   'kind' => 'compliance'],
            'hc_pep_dob'              => ['label' => 'PEP — test DOB (optional)',       'type' => 'text', 'placeholder' => '1990-01-15',   'kind' => 'compliance'],

            /* Penny-drop — placeholder for now (no internal file yet to mirror) */
            'hc_pennydrop_url'        => ['label' => 'Penny-drop API URL',              'type' => 'text', 'placeholder' => 'https://…', 'kind' => 'banking'],
            'hc_pennydrop_account'    => ['label' => 'Penny-drop — test account #',     'type' => 'text', 'placeholder' => '50828328299', 'kind' => 'banking'],
            'hc_pennydrop_ifsc'       => ['label' => 'Penny-drop — test IFSC',          'type' => 'text', 'placeholder' => 'SBIN0001234', 'kind' => 'banking'],
            'hc_pennydrop_name'       => ['label' => 'Penny-drop — test holder name',   'type' => 'text', 'placeholder' => 'MAHARANA PRATAP', 'kind' => 'banking'],

            /* Merchant register (PG) */
            'hc_mreg_url'             => ['label' => 'Merchant Register — URL override','type' => 'text',    'placeholder' => 'leave blank to use IMONEYPG_CALLBACK_URL env', 'kind' => 'integration'],
            'hc_mreg_payload'         => ['label' => 'Merchant Register — test payload (JSON, will be KMS-encrypted before send)', 'type' => 'textarea', 'placeholder' => '{"email":"healthcheck@imoneypg.com","first_name":"HC","last_name":"Test","contact_no":"9999999999","password":"Hc@123","user_type":"merchant"}', 'kind' => 'integration'],

            /* Push merchant tech */
            'hc_pmt_url'              => ['label' => 'Push Merchant Tech — URL override','type' => 'text',   'placeholder' => 'leave blank to use IMONEYPG_MERCHANT_CREATE env', 'kind' => 'integration'],
            'hc_pmt_payload'          => ['label' => 'Push Merchant Tech — test payload (JSON, will be KMS-encrypted before send)', 'type' => 'textarea', 'placeholder' => '{"emp_id":"HC1","email":"healthcheck@imoneypg.com","first_name":"HC","last_name":"Test","contact_no":"9999999999","password":"Hc@123","user_type":"merchant","business_name":"HC Test","mpin":"1234","gst_no":"07AAFCA9368M2Z0","is_prepaid":false,"service_slugs":[9819,7314]}', 'kind' => 'integration'],

            /* Onboarding SMS (FAST2SMS) — sends a REAL test SMS to this number */
            'hc_sms_number'           => ['label' => 'Onboarding SMS — test number',   'type' => 'text', 'placeholder' => '9999999999 (a real number — a test SMS is sent)', 'kind' => 'integration'],
            'hc_sms_name'             => ['label' => 'Onboarding SMS — name variable', 'type' => 'text', 'placeholder' => 'HC Test', 'kind' => 'integration'],
        ];
    }

    /* ---------- catalog of components ---------- */
    function hc_components() {
        return [
            ['key' => 'aws_kms',            'label' => 'AWS KMS Encrypt/Decrypt', 'icon' => 'bx-key',           'kind' => 'security'],
            ['key' => 'aws_s3',             'label' => 'AWS S3 File Upload',      'icon' => 'bx-cloud-upload',  'kind' => 'storage'],
            ['key' => 'db_ping',            'label' => 'Database Ping',           'icon' => 'bx-data',          'kind' => 'storage'],
            ['key' => 'business_pan',       'label' => 'Business PAN API',        'icon' => 'bx-id-card',       'kind' => 'kyc'],
            ['key' => 'gst',                'label' => 'GST API',                 'icon' => 'bx-receipt',       'kind' => 'kyc'],
            ['key' => 'digio',              'label' => 'DigiO API',               'icon' => 'bx-fingerprint',   'kind' => 'kyc'],
            ['key' => 'kyc',                'label' => 'KYC API',                 'icon' => 'bx-user-check',    'kind' => 'kyc'],
            ['key' => 'pep',                'label' => 'PEP Screening API',      'icon' => 'bx-shield-quarter','kind' => 'compliance'],
            ['key' => 'pennydrop',          'label' => 'Bank Penny-drop API',    'icon' => 'bx-credit-card',   'kind' => 'banking'],
            ['key' => 'merchant_register',  'label' => 'Merchant Register (PG)',  'icon' => 'bx-user-plus',     'kind' => 'integration'],
            ['key' => 'push_merchant_tech', 'label' => 'Push Merchant (Tech)',    'icon' => 'bx-upload',        'kind' => 'integration'],
            ['key' => 'api_v1_application', 'label' => 'api/v1/application (self)','icon' => 'bx-network-chart', 'kind' => 'integration'],
            ['key' => 'sms',                'label' => 'Onboarding SMS (FAST2SMS)','icon' => 'bx-message-dots',  'kind' => 'integration'],
        ];
    }

    /* ---------- core runner ---------- */
    function hc_run_one(mysqli $mysqli, string $key, string $actor = 'system', string $runId = '', string $runKind = 'manual'): array {
        hc_ensure_schema($mysqli);

        $started = microtime(true);
        $startedAt = date('Y-m-d H:i:s');

        $fn = '_hc_check_' . $key;
        if (!function_exists($fn)) {
            $result = ['status' => 'skipped', 'message' => 'Unknown component', 'details' => []];
        } else {
            try {
                $result = $fn($mysqli);
                if (!is_array($result))            $result = ['status' => 'fail', 'message' => 'Bad result', 'details' => []];
                if (!isset($result['status']))     $result['status']  = 'fail';
                if (!isset($result['message']))    $result['message'] = '';
                if (!isset($result['details']))    $result['details'] = [];
            } catch (\Throwable $e) {
                $result = ['status' => 'fail', 'message' => $e->getMessage(),
                           'details' => ['file' => basename($e->getFile()), 'line' => $e->getLine()]];
            }
        }

        $durMs = (int) round((microtime(true) - $started) * 1000);
        $finishedAt = date('Y-m-d H:i:s');
        if ($runId === '') $runId = bin2hex(random_bytes(8));

        $savedId = hc_save_result($mysqli, $runId, $key, $result['status'], $result['message'],
                       $result['details'], $durMs, $actor, $runKind, $startedAt, $finishedAt);

        return [
            'component'   => $key,
            'status'      => $result['status'],
            'message'     => $result['message'],
            'duration_ms' => $durMs,
            'details'     => $result['details'],
            'finished_at' => $finishedAt,
            'run_id'      => $runId,
            'row_id'      => $savedId,   /* new health_check_log.id — for Details lookup */
            'id'          => $savedId,
        ];
    }

    function hc_run_all(mysqli $mysqli, string $actor = 'system', string $runKind = 'manual'): array {
        $runId = bin2hex(random_bytes(8));
        $out = [];
        foreach (hc_components() as $c) {
            $out[] = hc_run_one($mysqli, $c['key'], $actor, $runId, $runKind);
        }
        return ['run_id' => $runId, 'results' => $out];
    }

    /* ---------- persist (details KMS-encrypted)
       One row per component — DELETE existing row(s) for this component,
       then INSERT the latest. No history table sprawl. */
    function hc_save_result(mysqli $mysqli, string $runId, string $component, string $status,
                            string $message, $details, int $durMs, string $actor, string $kind,
                            string $startedAt, string $finishedAt): int {
        try {
            $detailsJson = is_string($details) ? $details : json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $encDetails  = function_exists('encryptData') ? encryptData($detailsJson) : $detailsJson;

            /* purge any prior row(s) for this component — keeps the table
               at exactly one row per component (12 rows total max). */
            $del = $mysqli->prepare("DELETE FROM health_check_log WHERE component = ?");
            if ($del) { $del->bind_param("s", $component); $del->execute(); $del->close(); }

            $st = $mysqli->prepare("
                INSERT INTO health_check_log
                    (run_id, run_kind, component, status, message, duration_ms,
                     started_at, finished_at, actor, details_encrypted)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            if (!$st) return 0;
            /* 10 params: 5 strings, 1 int, 4 strings → "sssssissss" (no spaces) */
            $st->bind_param("sssssissss",
                $runId, $kind, $component, $status, $message,
                $durMs, $startedAt, $finishedAt, $actor, $encDetails);
            $st->execute();
            $newId = (int) $st->insert_id;
            $st->close();
            return $newId;
        } catch (\Throwable $e) { error_log('[hc_save_result] ' . $e->getMessage()); return 0; }
    }

    /* ---------- recent summary (latest row per component) ---------- */
    function hc_recent_summary(mysqli $mysqli): array {
        hc_ensure_schema($mysqli);
        $rows = [];
        $sql  = "
            SELECT t1.*
            FROM health_check_log t1
            JOIN (
                SELECT component, MAX(id) AS max_id
                FROM health_check_log GROUP BY component
            ) t2 ON t1.id = t2.max_id
        ";
        $r = @mysqli_query($mysqli, $sql);
        if ($r) {
            while ($row = mysqli_fetch_assoc($r)) {
                $rows[$row['component']] = [
                    'id'          => (int) $row['id'],
                    'status'      => $row['status'],
                    'message'     => $row['message'],
                    'duration_ms' => (int) $row['duration_ms'],
                    'finished_at' => $row['finished_at'],
                    'actor'       => $row['actor'],
                    'run_kind'    => $row['run_kind'],
                    'run_id'      => $row['run_id'],
                ];
            }
            mysqli_free_result($r);
        }
        return $rows;
    }

    /* ---------- get details (decrypted) ---------- */
    function hc_get_details(mysqli $mysqli, int $id) {
        $st = $mysqli->prepare("SELECT * FROM health_check_log WHERE id = ? LIMIT 1");
        if (!$st) return null;
        $st->bind_param("i", $id);
        $st->execute();
        $row = $st->get_result()->fetch_assoc();
        $st->close();
        if (!$row) return null;

        $det = '';
        if (!empty($row['details_encrypted'])) {
            try {
                $blob = $row['details_encrypted'];
                $decoded = json_decode(base64_decode($blob), true);
                if (is_array($decoded) && isset($decoded['key'])) {
                    global $kmsClient;
                    $r = $kmsClient->decrypt(['CiphertextBlob' => base64_decode($decoded['key'])]);
                    $det = openssl_decrypt(
                        base64_decode($decoded['ciphertext']), 'aes-256-gcm', $r['Plaintext'],
                        OPENSSL_RAW_DATA, base64_decode($decoded['iv']), base64_decode($decoded['tag'])
                    );
                    if ($det === false) $det = '';
                } else {
                    $det = $blob;
                }
            } catch (\Throwable $e) { $det = '(decrypt failed)'; }
        }
        $row['details_decoded'] = $det;
        return $row;
    }

    /* =====================================================================
       Component implementations — each returns
         ['status'=>'pass'|'fail'|'warn'|'skipped',
          'message'=> short summary,
          'details'=> array (will be JSON+KMS-encrypted on save)]
    ===================================================================== */

    function _hc_check_db_ping(mysqli $mysqli): array {
        $r = @mysqli_query($mysqli, "SELECT 1 AS ok");
        if (!$r) return ['status' => 'fail', 'message' => 'mysqli_query failed: ' . $mysqli->error, 'details' => []];
        $row = mysqli_fetch_assoc($r);
        mysqli_free_result($r);
        if (!$row || (int)$row['ok'] !== 1) {
            return ['status' => 'fail', 'message' => 'Unexpected response', 'details' => ['row' => $row]];
        }
        return ['status' => 'pass', 'message' => 'DB reachable', 'details' => ['host' => $_ENV['DB_HOST'] ?? 'localhost', 'db' => $_ENV['DB_BASE'] ?? '']];
    }

    function _hc_check_aws_kms(mysqli $mysqli): array {
        if (!function_exists('encryptData')) {
            return ['status' => 'fail', 'message' => 'KMS helpers not loaded', 'details' => []];
        }
        $marker = 'HC-' . bin2hex(random_bytes(6)) . '-' . date('YmdHis');
        $enc = encryptData($marker);
        if ($enc === '' || $enc === null) {
            return ['status' => 'fail', 'message' => 'encryptData returned empty', 'details' => ['marker_len' => strlen($marker)]];
        }
        /* roundtrip — decrypt the blob */
        global $kmsClient;
        $decoded = json_decode(base64_decode($enc), true);
        if (!is_array($decoded) || !isset($decoded['key'], $decoded['ciphertext'], $decoded['iv'], $decoded['tag'])) {
            return ['status' => 'fail', 'message' => 'Encrypted blob shape invalid', 'details' => ['blob_len' => strlen($enc)]];
        }
        try {
            $r = $kmsClient->decrypt(['CiphertextBlob' => base64_decode($decoded['key'])]);
            $dec = openssl_decrypt(
                base64_decode($decoded['ciphertext']), 'aes-256-gcm', $r['Plaintext'],
                OPENSSL_RAW_DATA, base64_decode($decoded['iv']), base64_decode($decoded['tag'])
            );
        } catch (\Throwable $e) {
            return ['status' => 'fail', 'message' => 'KMS decrypt threw: ' . $e->getMessage(), 'details' => []];
        }
        if ($dec === false || $dec !== $marker) {
            return ['status' => 'fail', 'message' => 'Decrypted text does not match', 'details' => ['expected' => $marker, 'got' => $dec]];
        }
        return ['status' => 'pass', 'message' => 'KMS encrypt → decrypt roundtrip ok',
                'details' => [
                    /* key_id is intentionally NOT included — it's a secret */
                    'marker'           => $marker,
                    'marker_byte_len'  => strlen($marker),
                    'ciphertext_b64_len' => strlen($enc),
                ]];
    }

    function _hc_check_aws_s3(mysqli $mysqli): array {
        if (!class_exists('\\Aws\\S3\\S3Client')) {
            return ['status' => 'fail', 'message' => 'AWS SDK not loaded', 'details' => []];
        }
        /* Reuse the $s3 client already configured in auth/aws_config.php
           (region/bucket/credentials all come from .env there — no hardcoded
           fallbacks here). */
        if (!isset($GLOBALS['s3']) || !($GLOBALS['s3'] instanceof \Aws\S3\S3Client)) {
            @require_once __DIR__ . '/../auth/aws_config.php';
        }
        $s3     = $GLOBALS['s3']     ?? null;
        $bucket = $GLOBALS['bucket'] ?? ($_ENV['AWS_BUCKET'] ?? '');
        if (!$s3 || $bucket === '') {
            return ['status' => 'fail', 'message' => 'S3 client / bucket not configured (.env: AWS_BUCKET / AWS_REGION)', 'details' => []];
        }

        /* Optional override — admin can point hc_s3_test_file to a different
           local file via Configure modal. Falls back to bundled favicon. */
        $relPath   = trim(hc_cfg_get($mysqli, 'hc_s3_test_file', ''));
        $localFile = $relPath !== '' ? __DIR__ . '/../' . ltrim($relPath, '/') : '';
        if ($localFile === '' || !is_file($localFile)) {
            $localFile = __DIR__ . '/../assets/images/imoneypayfav.jpg';
        }
        if (!is_file($localFile)) {
            return ['status' => 'warn', 'message' => 'Test file not found — set hc_s3_test_file in Configure modal',
                    'details' => ['expected_path' => $localFile]];
        }

        try {
            $folder = $_ENV['AWS_BUCKET_FOLDER'] ?? '';
            $base   = $_ENV['AWS_BASE_URL']      ?? '';
            $key    = $folder . 'health-checks/hc_' . date('YmdHis') . '_' . bin2hex(random_bytes(3)) . '.jpg';

            $res = $s3->putObject([
                'Bucket'               => $bucket,
                'Key'                  => $key,
                'SourceFile'           => $localFile,
                'ContentType'          => mime_content_type($localFile) ?: 'application/octet-stream',
                'ServerSideEncryption' => 'AES256',
            ]);
            return ['status' => 'pass', 'message' => 'Uploaded · ' . round(filesize($localFile) / 1024, 1) . ' KB',
                    'details' => [
                        'bucket' => $bucket,
                        'key'    => $key,
                        'url'    => $base . $key,
                        'etag'   => $res['ETag'] ?? '',
                        'region' => $_ENV['AWS_REGION'] ?? '',
                    ]];
        } catch (\Throwable $e) {
            return ['status' => 'fail', 'message' => 'S3 putObject threw: ' . $e->getMessage(), 'details' => []];
        }
    }

    /* === Config-driven probes: set inputs via Health Status → Configure modal ===
       Each probe pulls its URL + test data from app_settings (see hc_config_keys()).
       If URL is missing → returns "skipped" with a clear hint pointing at the
       config field that needs to be filled. */

    /* DigiO — generic reachability ping of DIGIO_BASE_URL.
       No user input needed; uses env var. */
    function _hc_check_digio(mysqli $mysqli): array {
        $base = (string)($_ENV['DIGIO_BASE_URL'] ?? '');
        if ($base === '') {
            return ['status' => 'fail', 'message' => 'DIGIO_BASE_URL env missing', 'details' => []];
        }
        /* Cheap HEAD-ish ping — POST to PAN endpoint with empty payload.
           Expecting a 4xx "Invalid request" which proves the service is alive. */
        return _hc_digio_call(
            $base . '/v3/client/kyc/fetch_id_data/PAN',
            (string)($_ENV['DIGIO_AUTH'] ?? ''),
            json_encode([
                'id_no'             => 'AAAAA0000A',
                'name'              => '',
                'dob'               => '',
                'unique_request_id' => 'hc-digio-' . time(),
                'is_advanced'       => false,
                'listing_type'      => 'LIST_ONLY',
            ]),
            'DigiO'
        );
    }

    /* Business PAN — mirrors ajax/fetch_business_pan.php exactly. */
    function _hc_check_business_pan(mysqli $mysqli): array {
        $pan = strtoupper(trim(hc_cfg_get($mysqli, 'hc_pan_test')));
        if ($pan === '') {
            return ['status' => 'skipped', 'message' => 'Not configured — enter a fixed test PAN in Configure modal',
                    'details' => ['hint' => 'health_status.php → Configure → Business PAN']];
        }
        if (!preg_match('/^[A-Z]{5}[0-9]{4}[A-Z]{1}$/', $pan)) {
            return ['status' => 'warn', 'message' => 'PAN format invalid — using anyway (probe will likely 4xx)',
                    'details' => ['supplied_pan' => $pan]];
        }
        $base = (string)($_ENV['DIGIO_BASE_URL'] ?? '');
        if ($base === '') return ['status' => 'fail', 'message' => 'DIGIO_BASE_URL env missing', 'details' => []];

        $payload = json_encode([
            'id_no'             => $pan,
            'name'              => '',
            'dob'               => '',
            'unique_request_id' => 'hc-pan-' . time(),
            'is_advanced'       => false,
            'listing_type'      => 'LIST_ONLY',
        ]);
        $r = _hc_digio_call(
            $base . '/v3/client/kyc/fetch_id_data/PAN',
            (string)($_ENV['DIGIO_AUTH'] ?? ''),
            $payload,
            'Business PAN'
        );
        /* Strict success rule: status=VALID + full_name present. */
        $p = $r['details']['response_parsed'] ?? null;
        if (is_array($p) && (($p['status'] ?? '') === 'VALID') && !empty($p['full_name'])) {
            $r['status']  = 'pass';
            $r['message'] = 'Business PAN · VALID · ' . $p['full_name'];
        }
        return $r;
    }

    /* GST — mirrors ajax/fetch_gst_details.php exactly. */
    function _hc_check_gst(mysqli $mysqli): array {
        $gstin = strtoupper(trim(hc_cfg_get($mysqli, 'hc_gst_test')));
        if ($gstin === '') {
            return ['status' => 'skipped', 'message' => 'Not configured — enter a fixed test GSTIN in Configure modal',
                    'details' => ['hint' => 'health_status.php → Configure → GST']];
        }
        $base = (string)($_ENV['DIGIO_BASE_URL'] ?? '');
        if ($base === '') return ['status' => 'fail', 'message' => 'DIGIO_BASE_URL env missing', 'details' => []];

        $payload = json_encode([
            'id_no'             => $gstin,
            'unique_request_id' => 'hc-gst-' . time(),
            'is_advanced'       => false,
        ]);
        $r = _hc_digio_call(
            $base . '/v3/client/kyc/fetch_id_data/GST',
            (string)($_ENV['DIGIO_AUTH'] ?? ''),
            $payload,
            'GST'
        );
        $p = $r['details']['response_parsed'] ?? null;
        if (is_array($p) && isset($p['details'])) {
            $name = $p['details']['trade_nam'] ?? '';
            $r['status']  = 'pass';
            $r['message'] = 'GST · ' . ($name ?: 'details returned');
        }
        return $r;
    }

    /* KYC — mirrors ajax/kyc/kyc_auth1.php (DigiO with_template).
       Reads test customer identifier / name from encrypted health_check_config. */
    function _hc_check_kyc(mysqli $mysqli): array {
        $base = (string)($_ENV['DIGIO_BASE_URL'] ?? '');
        if ($base === '') return ['status' => 'fail', 'message' => 'DIGIO_BASE_URL env missing', 'details' => []];

        $custId  = trim(hc_cfg_get($mysqli, 'hc_kyc_customer_identifier'));
        $custNm  = trim(hc_cfg_get($mysqli, 'hc_kyc_customer_name'));
        $tplName = trim(hc_cfg_get($mysqli, 'hc_kyc_template_name'));
        if ($custId === '' || $custNm === '' || $tplName === '') {
            return ['status' => 'skipped',
                    'message' => 'Not configured — set hc_kyc_customer_identifier / hc_kyc_customer_name / hc_kyc_template_name in Configure modal',
                    'details' => []];
        }

        $payload = json_encode([
            'customer_identifier'    => $custId,
            'customer_name'          => $custNm,
            'template_name'          => $tplName,
            'notify_customer'        => false,
            'reference_id'           => 'hc-kyc-' . time(),
            'transaction_id'         => 'hc-txn-' . time(),
            'expire_in_days'         => 1,
            'generate_access_token'  => true,
            'generate_deeplink_info' => true,
        ]);
        $r = _hc_digio_call(
            $base . '/client/kyc/v2/request/with_template',
            (string)($_ENV['DIGIO_AUTH'] ?? ''),
            $payload,
            'KYC (with_template)'
        );
        $p = $r['details']['response_parsed'] ?? null;
        if (is_array($p) && !empty($p['id']) && !empty($p['access_token']['id'])) {
            $r['status']  = 'pass';
            $r['message'] = 'KYC request created · id=' . $p['id'];
        }
        return $r;
    }

    /* Normalise a DOB to DD-MM-YYYY (DigiO-accepted); '' if blank/unparseable. */
    function _hc_norm_dob(string $dob): string {
        $dob = trim($dob);
        if ($dob === '') return '';
        $ts = strtotime($dob);
        if ($ts === false) return '';
        return date('d-m-Y', $ts);
    }

    /* PEP — mirrors the PEP screening block in ajax/kyc/fetch_kyc.php. */
    function _hc_check_pep(mysqli $mysqli): array {
        $name = strtoupper(trim(hc_cfg_get($mysqli, 'hc_pep_name')));
        $pan  = strtoupper(trim(hc_cfg_get($mysqli, 'hc_pep_pan')));
        $dob  = trim(hc_cfg_get($mysqli, 'hc_pep_dob'));

        if ($name === '' || $pan === '') {
            return ['status' => 'skipped',
                    'message' => 'Not configured — enter test name + PAN in Configure modal',
                    'details' => ['hint' => 'health_status.php → Configure → PEP (name + PAN)']];
        }
        $base = (string)($_ENV['DIGIO_BASE_URL'] ?? '');
        if ($base === '') return ['status' => 'fail', 'message' => 'DIGIO_BASE_URL env missing', 'details' => []];

        /* DigiO validates date format strictly — only send dob if it looks
           like a real date; an empty / malformed dob → 400. So omit unless valid. */
        $userDetails = [
            'client_id'   => 'hc-' . time() . random_int(100, 999),
            'name'        => $name,
            'pan'         => $pan,
            'nationality' => 'INDIA',
        ];
        $dobNorm = _hc_norm_dob($dob);
        if ($dobNorm !== '') $userDetails['dob'] = $dobNorm;

        $payload = json_encode([
            'screening_mode'     => 'SCREENING',
            'screening_settings' => [
                'lists'             => ['PEP'],
                'risk_thresholds'   => 'LOW',
                'enable_monitoring' => false,
                'screening_type'    => 'SCREEN_AND_RAISE_ALERT',
                'response_mode'     => 'DETAILED',
                'cut_off_threshold' => 20,
            ],
            'user_details'  => $userDetails,
            'rules'         => [],
            'screeningtype' => 'SCREEN_AND_RAISE_ALERT',
        ]);
        $r = _hc_digio_call(
            $base . '/digio-aml/case-manager/client/v1/user/screen',
            (string)($_ENV['PEP_KEY'] ?? ''),    /* PEP uses a different basic-auth key */
            $payload,
            'PEP Screening'
        );
        /* Any 2xx + parseable JSON is good; we don't care about found/not-found
           — just that the screening service responded. */
        $p = $r['details']['response_parsed'] ?? null;
        $code = $r['details']['http_code'] ?? 0;
        if (is_array($p) && $code >= 200 && $code < 300) {
            $found = !empty($p['found']);
            $r['status']  = 'pass';
            $r['message'] = 'PEP screening · ' . ($found ? 'MATCH' : 'clean') . ' · risk=' . strtoupper((string)($p['risk_level'] ?? '?'));
        }
        return $r;
    }

    /* Shared DigiO call: POST + Basic Auth + full transcript capture. */
    function _hc_digio_call(string $url, string $basicAuth, string $jsonBody, string $label): array {
        if ($basicAuth === '') {
            return ['status' => 'fail', 'message' => $label . ' — auth key env missing (DIGIO_AUTH / PEP_KEY)', 'details' => []];
        }
        $started = microtime(true);
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL            => $url,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $jsonBody,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => [
                'accept: application/json',
                'content-type: application/json',
                'Authorization: Basic ' . $basicAuth,
            ],
            CURLOPT_TIMEOUT        => 25,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
        ]);
        $resp = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        $ctype= (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        $dur  = round(microtime(true) - $started, 3);
        curl_close($ch);
        if ($resp === false) $resp = '';

        $parsed = json_decode((string)$resp, true);
        $det = [
            'url'             => $url,
            'http_code'       => $code,
            'duration_s'      => $dur,
            'content_type'    => $ctype,
            'request_body'    => $jsonBody,
            'response_body'   => mb_strimwidth((string)$resp, 0, 12000, '… [truncated]'),
            'response_parsed' => is_array($parsed) ? $parsed : null,
        ];
        if ($err !== '' && $code === 0) return ['status' => 'fail', 'message' => "Network error: $err", 'details' => $det];
        if ($code >= 200 && $code < 300) return ['status' => 'pass', 'message' => "$label · HTTP $code in {$dur}s", 'details' => $det];
        if ($code >= 400 && $code < 500) return ['status' => 'warn', 'message' => "$label reachable · HTTP $code (probe rejected)", 'details' => $det];
        return ['status' => 'fail', 'message' => "$label · bad response HTTP $code", 'details' => $det];
    }

    function _hc_check_pennydrop(mysqli $mysqli): array {
        $url     = hc_cfg_get($mysqli, 'hc_pennydrop_url');
        $account = hc_cfg_get($mysqli, 'hc_pennydrop_account');
        $ifsc    = hc_cfg_get($mysqli, 'hc_pennydrop_ifsc');
        $name    = hc_cfg_get($mysqli, 'hc_pennydrop_name');
        if ($url === '' || $account === '' || $ifsc === '') {
            return ['status' => 'skipped', 'message' => 'Not configured — set Penny-drop URL + test account + IFSC',
                    'details' => ['hint' => 'health_status.php → Configure → Penny-drop']];
        }
        $body = ['account_number' => $account, 'ifsc' => $ifsc];
        if ($name !== '') $body['name'] = $name;
        return _hc_post_json($url, json_encode($body), 'Penny-drop');
    }

    /* Onboarding SMS — sends a REAL test SMS via FAST2SMS (same payload as
       ajax/send_onboarding_sms.php). Needs FAST_SMS_URL + FAST2SMS env and a
       configured test number. */
    function _hc_check_sms(mysqli $mysqli): array {
        $url   = $_ENV['FAST_SMS_URL'] ?? '';
        $token = $_ENV['FAST2SMS']     ?? '';
        $num   = preg_replace('/\D+/', '', (string) hc_cfg_get($mysqli, 'hc_sms_number'));
        $name  = (string) hc_cfg_get($mysqli, 'hc_sms_name');
        if ($name === '') $name = 'HC Test';

        if ($url === '' || $token === '') {
            return ['status' => 'fail', 'message' => 'FAST2SMS env missing (FAST_SMS_URL / FAST2SMS)',
                    'details' => ['FAST_SMS_URL' => $url !== '' ? 'set' : 'MISSING', 'FAST2SMS' => $token !== '' ? 'set' : 'MISSING']];
        }
        if ($num === '') {
            return ['status' => 'skipped', 'message' => 'Not configured — set a test number',
                    'details' => ['hint' => 'system_status.php → Configure → Onboarding SMS test number']];
        }

        $payload = json_encode([
            'variables_values' => $name,
            'route'            => 'dlt',
            'sender_id'        => 'iMONEY',
            'message'          => '211459',
            'numbers'          => $num,
        ]);

        $started = microtime(true);
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL            => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST  => 'POST',
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_HTTPHEADER     => ['authorization: ' . $token, 'content-type: application/json'],
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_CONNECTTIMEOUT => 7,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
        ]);
        $resp  = curl_exec($ch);
        $code  = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err   = curl_error($ch);
        $ctype = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        $dur   = round(microtime(true) - $started, 3);
        curl_close($ch);
        if ($resp === false) $resp = '';

        $parsed = json_decode((string)$resp, true);
        $det = [
            'url'             => $url,
            'http_code'       => $code,
            'duration_s'      => $dur,
            'content_type'    => $ctype,
            'sent_to'         => $num,
            'request_body'    => $payload,
            'response_body'   => mb_strimwidth((string)$resp, 0, 12000, '… [truncated]'),
            'response_parsed' => is_array($parsed) ? $parsed : null,
        ];

        if ($err !== '' && $code === 0) {
            return ['status' => 'fail', 'message' => "Network error: $err", 'details' => $det];
        }
        /* FAST2SMS returns {"return":true,...} on success */
        $apiOk = is_array($parsed) && (($parsed['return'] ?? null) === true);
        if ($code >= 200 && $code < 300 && $apiOk) {
            return ['status' => 'pass', 'message' => "SMS sent to {$num} · HTTP $code in {$dur}s", 'details' => $det];
        }
        if ($code >= 200 && $code < 300) {
            return ['status' => 'warn', 'message' => "Gateway reachable but not accepted · HTTP $code", 'details' => $det];
        }
        if ($code >= 400 && $code < 500) {
            return ['status' => 'warn', 'message' => "FAST2SMS rejected request · HTTP $code (check token/number)", 'details' => $det];
        }
        return ['status' => 'fail', 'message' => "FAST2SMS bad response · HTTP $code", 'details' => $det];
    }

    /* Shared POST-JSON probe: posts the given JSON body to URL, captures
       full transcript. status: pass (2xx), warn (4xx), fail (5xx / curl err). */
    function _hc_post_json(string $url, string $jsonBody, string $label): array {
        $started = microtime(true);
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL            => $url,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $jsonBody,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json', 'Accept: application/json', 'X-Health-Check: 1'],
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_CONNECTTIMEOUT => 7,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
        ]);
        $resp = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        $ctype= (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        $dur  = round(microtime(true) - $started, 3);
        curl_close($ch);
        if ($resp === false) $resp = '';

        $parsed = json_decode((string)$resp, true);
        $det = [
            'url'             => $url,
            'http_code'       => $code,
            'duration_s'      => $dur,
            'content_type'    => $ctype,
            'request_body'    => $jsonBody,
            'response_body'   => mb_strimwidth((string)$resp, 0, 12000, '… [truncated]'),
            'response_parsed' => is_array($parsed) ? $parsed : null,
        ];
        if ($err !== '' && $code === 0) return ['status' => 'fail', 'message' => "Network error: $err", 'details' => $det];
        if ($code >= 200 && $code < 300) return ['status' => 'pass', 'message' => "$label · HTTP $code in {$dur}s", 'details' => $det];
        if ($code >= 400 && $code < 500) return ['status' => 'warn', 'message' => "$label reachable · HTTP $code (4xx from probe payload)", 'details' => $det];
        return ['status' => 'fail', 'message' => "$label bad response · HTTP $code", 'details' => $det];
    }
    /* -------------------------------------------------------------------------
       Shared helper — reachability ping for an external API URL.
       POSTs a minimal JSON body, reports the actual HTTP code + body snapshot.
       "pass" = HTTP 2xx
       "warn" = HTTP 4xx (endpoint reachable but rejected our payload — fine
                          for a stub-style probe; means infra is up)
       "fail" = curl error / 5xx / timeout
    ------------------------------------------------------------------------- */
    function _hc_ping_external(string $url, string $label = 'API'): array {
        if ($url === '') {
            return ['status' => 'fail', 'message' => $label . ' URL env missing', 'details' => []];
        }
        $startedAt = microtime(true);

        /* Build a benign payload — the real endpoints expect "encrypted_data"
           but we want them to reject (so we don't actually create anything).
           A short obviously-bad blob earns us a fast 400/422 — perfect probe. */
        $body = json_encode(['encrypted_data' => '__healthcheck__']);

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL            => $url,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $body,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'Accept: application/json',
                'X-Health-Check: 1',
            ],
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_CONNECTTIMEOUT => 7,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
        ]);
        $resp  = curl_exec($ch);
        $code  = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err   = curl_error($ch);
        $ctype = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        $dur   = round(microtime(true) - $startedAt, 3);
        curl_close($ch);

        if ($resp === false) $resp = '';

        if ($err !== '' && $code === 0) {
            return ['status' => 'fail', 'message' => 'Network error: ' . $err,
                    'details' => ['url' => $url, 'duration_s' => $dur]];
        }
        $shortBody = mb_strimwidth((string)$resp, 0, 12000, '… [truncated]');
        $parsed    = json_decode((string)$resp, true);

        $payload = [
            'url'          => $url,
            'http_code'    => $code,
            'duration_s'   => $dur,
            'content_type' => $ctype,
            'response_body'=> $shortBody,
            'response_parsed' => is_array($parsed) ? $parsed : null,
        ];

        if ($code >= 200 && $code < 300) {
            return ['status' => 'pass', 'message' => $label . ' reachable · HTTP ' . $code . ' in ' . $dur . 's', 'details' => $payload];
        }
        if ($code >= 400 && $code < 500) {
            return ['status' => 'warn', 'message' => $label . ' reachable but rejected probe · HTTP ' . $code . ' (this is expected for a stub payload)', 'details' => $payload];
        }
        return ['status' => 'fail', 'message' => $label . ' bad response · HTTP ' . $code, 'details' => $payload];
    }

    /* --- Component: merchant_register (calls IMONEYPG_CALLBACK_URL) --- */
    function _hc_check_merchant_register(mysqli $mysqli): array {
        $url     = hc_cfg_get($mysqli, 'hc_mreg_url');
        $payload = hc_cfg_get($mysqli, 'hc_mreg_payload');
        if ($url === '') $url = (string)($_ENV['IMONEYPG_CALLBACK_URL'] ?? '');
        if ($url === '') {
            return ['status' => 'skipped', 'message' => 'Not configured — set Merchant Register URL or IMONEYPG_CALLBACK_URL env',
                    'details' => ['hint' => 'health_status.php → Configure → Merchant Register']];
        }
        return _hc_kms_post($url, $payload, 'Merchant Register');
    }

    /* --- Component: push_merchant_tech (calls IMONEYPG_MERCHANT_CREATE) --- */
    function _hc_check_push_merchant_tech(mysqli $mysqli): array {
        $url     = hc_cfg_get($mysqli, 'hc_pmt_url');
        $payload = hc_cfg_get($mysqli, 'hc_pmt_payload');
        if ($url === '') $url = (string)($_ENV['IMONEYPG_MERCHANT_CREATE'] ?? '');
        if ($url === '') {
            return ['status' => 'skipped', 'message' => 'Not configured — set Push Merchant Tech URL or IMONEYPG_MERCHANT_CREATE env',
                    'details' => ['hint' => 'health_status.php → Configure → Push Merchant Tech']];
        }
        return _hc_kms_post($url, $payload, 'Push Merchant Tech');
    }

    /* Helper: KMS-envelope-encrypt the JSON payload (matches push_merchant_*.php),
       then POST { encrypted_data: <blob> } to the URL. Captures full transcript. */
    function _hc_kms_post(string $url, string $jsonPayload, string $label): array {
        global $kmsClient, $KMS_KEY_ID;

        /* If payload missing → do a benign reachability probe instead */
        if (trim($jsonPayload) === '') {
            return _hc_ping_external($url, $label);
        }
        $arr = json_decode($jsonPayload, true);
        if (!is_array($arr)) {
            return ['status' => 'warn', 'message' => "$label payload is not valid JSON; doing reachability probe.",
                    'details' => ['payload_raw' => mb_strimwidth($jsonPayload, 0, 300, '…')]];
        }

        /* ── type-normalise known PG fields so a hand-typed test JSON
              doesn't fail on type validation (is_prepaid boolean,
              service_slugs int[]) ── */
        if (array_key_exists('is_prepaid', $arr)) {
            $v = $arr['is_prepaid'];
            $arr['is_prepaid'] = ($v === true || $v === 1 || $v === '1'
                || (is_string($v) && strtolower(trim($v)) === 'true'));
        }
        if (isset($arr['service_slugs']) && is_array($arr['service_slugs'])) {
            $arr['service_slugs'] = array_values(array_map('intval', $arr['service_slugs']));
        }

        try {
            $result = $kmsClient->generateDataKey(['KeyId' => $KMS_KEY_ID, 'KeySpec' => 'AES_256']);
            $plainKey     = $result['Plaintext'];
            $encryptedKey = $result['CiphertextBlob'];
            $iv  = random_bytes(12);
            $tag = '';
            $ct  = openssl_encrypt(json_encode($arr, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                                   'aes-256-gcm', $plainKey, OPENSSL_RAW_DATA, $iv, $tag);
            if ($ct === false) throw new \RuntimeException('openssl_encrypt failed');
            $blob = base64_encode(json_encode([
                'ciphertext' => base64_encode($ct),
                'iv'         => base64_encode($iv),
                'tag'        => base64_encode($tag),
                'key'        => base64_encode($encryptedKey),
            ]));
        } catch (\Throwable $e) {
            return ['status' => 'fail', 'message' => "KMS encrypt failed: " . $e->getMessage(), 'details' => []];
        }

        $body = json_encode(['encrypted_data' => $blob]);

        $started = microtime(true);
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL            => $url,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $body,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json', 'Accept: application/json', 'X-Health-Check: 1'],
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
        ]);
        $resp = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        $ctype= (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        $dur  = round(microtime(true) - $started, 3);
        curl_close($ch);
        if ($resp === false) $resp = '';

        $parsed = json_decode((string)$resp, true);
        /* mask anything that looks like a password before saving the transcript */
        $maskedReq = $arr;
        foreach (['password','passwd'] as $k) if (isset($maskedReq[$k])) $maskedReq[$k] = '••••';
        $det = [
            'url'             => $url,
            'http_code'       => $code,
            'duration_s'      => $dur,
            'content_type'    => $ctype,
            'request_payload' => $maskedReq,
            'response_body'   => mb_strimwidth((string)$resp, 0, 12000, '… [truncated]'),
            'response_parsed' => is_array($parsed) ? $parsed : null,
        ];
        if ($err !== '' && $code === 0) return ['status' => 'fail', 'message' => "Network error: $err", 'details' => $det];
        if ($code >= 200 && $code < 300) {
            $ok = is_array($parsed) && (strtolower((string)($parsed['status'] ?? '')) === 'success');
            return ['status' => $ok ? 'pass' : 'warn',
                    'message' => $ok ? "$label · HTTP $code · success" : "$label · HTTP $code · 2xx but body shape unexpected",
                    'details' => $det];
        }
        if ($code >= 400 && $code < 500) return ['status' => 'warn', 'message' => "$label · HTTP $code (4xx — payload may be a dupe / known constraint)", 'details' => $det];
        return ['status' => 'fail', 'message' => "$label · bad response HTTP $code", 'details' => $det];
    }

    /* --- Component: api/v1/application — our own GET endpoint
           that PG calls back into. Replicates the exact curl from the
           PG team's documentation:

               curl --location 'https://uatonboarding.imoneypg.com/api/v1/application'
                  -H "X-DATA-RETRIVE: <encrypt(AWS_KMS_KEY_ID)>"
                  -H "X-Application-ID: <id>"
                  -H "Accept: application/json"
       --- */
    function _hc_check_api_v1_application(mysqli $mysqli): array {
        if (!function_exists('encryptData')) {
            return ['status' => 'fail', 'message' => 'KMS helpers not loaded', 'details' => []];
        }
        $kmsKeyId = $_ENV['AWS_KMS_KEY_ID'] ?? '';
        if ($kmsKeyId === '') {
            return ['status' => 'fail', 'message' => 'AWS_KMS_KEY_ID env missing', 'details' => []];
        }
        $encToken = encryptData($kmsKeyId);
        if (!$encToken) {
            return ['status' => 'fail', 'message' => 'Failed to KMS-encrypt the auth token', 'details' => []];
        }

        /* Test app id — Configure modal (encrypted) only.
           No hardcoded fallback — operator must set a real test app id. */
        $appId = trim(hc_cfg_get($mysqli, 'hc_api_v1_app_id'));
        if ($appId === '') $appId = trim((string)($_ENV['HC_API_V1_APP_ID'] ?? ''));   /* env-level override allowed; NEVER falls back to KMS key id */
        if ($appId === '') {
            return ['status' => 'skipped',
                    'message' => 'Not configured — set hc_api_v1_app_id in Configure modal',
                    'details' => []];
        }

        /* Endpoint URL — preference order:
             1. App-settings hc_api_v1_url     (set from Config modal)
             2. $_ENV['API_V1_APPLICATION_URL']
             3. Auto-derive: scheme + host + <app root> + /api/v1/application
                where <app root> is the parent of /lib (this file lives in lib/). */
        $url = '';
        $url = trim(hc_cfg_get($mysqli, 'hc_api_v1_url'));
        if ($url === '') $url = (string)($_ENV['API_V1_APPLICATION_URL'] ?? '');
        if ($url === '') {
            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';

            /* Compute the URL path of the app root.
               This file:  <docroot>/uat-onboarding/lib/health_check_helper.php
               App root :  <docroot>/uat-onboarding
               URL path :  /uat-onboarding */
            $appAbs  = realpath(__DIR__ . '/..');
            $docRoot = realpath((string)($_SERVER['DOCUMENT_ROOT'] ?? ''));
            $appPath = '';
            if ($appAbs && $docRoot && strpos($appAbs, $docRoot) === 0) {
                $appPath = str_replace(DIRECTORY_SEPARATOR, '/', substr($appAbs, strlen($docRoot)));
            }
            if ($appPath === '') {
                /* Last-ditch: strip the trailing two path segments (ajax_admin/<file>.php). */
                $script  = (string)($_SERVER['SCRIPT_NAME'] ?? '');
                $appPath = preg_replace('#/[^/]+/[^/]+$#', '', $script);
            }
            /* trailing slash matters — without it Apache returns 301 to add one */
            $url = $scheme . '://' . $host . rtrim($appPath, '/') . '/api/v1/application/';
        }
        /* If user provided URL without trailing slash, normalize it */
        if (!preg_match('#/$#', $url)) $url .= '/';

        $startedAt = microtime(true);
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL            => $url,
            CURLOPT_HTTPGET        => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,     /* Apache trailing-slash 301 = follow */
            CURLOPT_MAXREDIRS      => 3,
            CURLOPT_HTTPHEADER     => [
                'X-DATA-RETRIVE: ' . $encToken,
                'X-Application-ID: ' . $appId,
                'Accept: application/json',
                'X-Health-Check: 1',
            ],
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_CONNECTTIMEOUT => 7,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
        ]);
        $resp  = curl_exec($ch);
        $code  = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err   = curl_error($ch);
        $ctype = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        $dur   = round(microtime(true) - $startedAt, 3);
        curl_close($ch);
        if ($resp === false) $resp = '';

        $parsed = json_decode((string)$resp, true);
        $details = [
            'url'             => $url,
            'app_id_probed'   => $appId,
            'http_code'       => $code,
            'duration_s'      => $dur,
            'content_type'    => $ctype,
            'response_body'   => mb_strimwidth((string)$resp, 0, 12000, '… [truncated]'),
            'response_parsed' => is_array($parsed) ? $parsed : null,
        ];

        if ($err !== '' && $code === 0) {
            return ['status' => 'fail', 'message' => 'Network error: ' . $err, 'details' => $details];
        }
        if ($code === 401) {
            return ['status' => 'fail', 'message' => '401 Unauthorized — X-DATA-RETRIVE token did not decrypt to the expected key (KMS misconfig on server)', 'details' => $details];
        }
        if ($code === 404) {
            return ['status' => 'warn', 'message' => '404 Not Found — endpoint healthy but no application with id "' . $appId . '" in DB. Set a real app id in Configure → api/v1/application Test app id.', 'details' => $details];
        }
        if ($code >= 200 && $code < 300) {
            $ok = is_array($parsed) && (($parsed['status'] ?? '') === 'success') && isset($parsed['payload']);
            return [
                'status'  => $ok ? 'pass' : 'warn',
                'message' => $ok
                    ? 'API healthy · payload returned ' . count($parsed['payload']) . ' fields'
                    : '2xx but response shape unexpected',
                'details' => $details,
            ];
        }
        return ['status' => 'fail', 'message' => 'Bad response · HTTP ' . $code, 'details' => $details];
    }
}
