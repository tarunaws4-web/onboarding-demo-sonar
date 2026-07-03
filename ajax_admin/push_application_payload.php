<?php
/**
 * ============================================================================
 *  Push (or re-push) a full application payload to the PG auth server.
 *
 *  Mirrors the $appPayload block in ajax/final_submit.php:
 *      $appPayload = [
 *          "application_id" => $id,
 *          "submitted_at"   => date('Y-m-d H:i:s'),
 *          "application"    => "merchant_onboarding",
 *          "data"           => $fullRow
 *      ];
 *
 *  - Admin only
 *  - KMS envelope-encrypts the payload
 *  - POSTs to IMONEYPG_CALLBACK_URL
 *  - Saves status into business_applications.application_create_pg / _msg / _at
 *  - Returns response JSON for popup display
 *  - Audit logs the action
 * ============================================================================
 */

session_start();
header('Content-Type: application/json');
header('Cache-Control: no-store, no-cache, must-revalidate');

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../auth/kms/kms_config.php';
require_once __DIR__ . '/../auth/kms/kms_helper.php';
require_once __DIR__ . '/../audit/audit_helper.php';
require_once __DIR__ . '/../lib/pg_push_helper.php';
pg_ensure_response_columns($mysqli);

/* 🔐 must be logged-in staff with push permission */
if (!isset($_SESSION['user'])) {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit;
}
require_once __DIR__ . '/../lib/permissions_helper.php';
perm_ensure_schema();
if (!has_perm('act_push_merchant')) {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => "You don't have permission to push applications."]);
    exit;
}

$adminEmail    = $_SESSION['user']['email'] ?? 'unknown';
$application_id = trim($_POST['application_id'] ?? $_POST['id'] ?? '');

if ($application_id === '') {
    echo json_encode(['status' => 'error', 'message' => 'application_id required']);
    exit;
}

/* ============ KMS envelope encryption (matches final_submit.php) ============ */
function encryptFullPayloadAppPush($payload)
{
    global $kmsClient, $KMS_KEY_ID;
    if (empty($payload) || !is_array($payload)) return '';

    $jsonPayload = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    $result = $kmsClient->generateDataKey([
        'KeyId'   => $KMS_KEY_ID,
        'KeySpec' => 'AES_256'
    ]);
    $plainKey     = $result['Plaintext'];
    $encryptedKey = $result['CiphertextBlob'];

    $iv  = random_bytes(12);
    $tag = '';
    $ciphertext = openssl_encrypt(
        $jsonPayload, 'aes-256-gcm', $plainKey,
        OPENSSL_RAW_DATA, $iv, $tag
    );
    if ($ciphertext === false) return '';

    return base64_encode(json_encode([
        'ciphertext' => base64_encode($ciphertext),
        'iv'         => base64_encode($iv),
        'tag'        => base64_encode($tag),
        'key'        => base64_encode($encryptedKey)
    ]));
}

/* ============ Fetch full application row ============ */
$stmt = $mysqli->prepare("SELECT * FROM business_applications WHERE id = ? LIMIT 1");
$stmt->bind_param("s", $application_id);
$stmt->execute();
$fullRow = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$fullRow) {
    echo json_encode(['status' => 'error', 'message' => 'Application not found']);
    exit;
}

/* ============ Build same payload structure as final_submit.php ============ */
$appPayload = [
    "application_id" => $application_id,
    "submitted_at"   => date('Y-m-d H:i:s'),
    "application"    => "merchant_onboarding",
    "data"           => $fullRow
];

$encryptedPayload = encryptFullPayloadAppPush($appPayload);
if ($encryptedPayload === '') {
    echo json_encode(['status' => 'error', 'message' => 'Failed to encrypt payload (KMS)']);
    exit;
}

$apiBody = ['encrypted_data' => $encryptedPayload];

$pgUrl     = $_ENV['IMONEYPG_CALLBACK_URL'] ?? '';
$authToken = $_ENV['PAYLOAD_TOKEN']         ?? '';

if ($pgUrl === '') {
    echo json_encode(['status' => 'error', 'message' => 'PG URL is not configured']);
    exit;
}

/* ============ Fire ============ */
$startedAt = microtime(true);
$ch = curl_init();
curl_setopt_array($ch, [
    CURLOPT_URL            => $pgUrl,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST           => true,
    CURLOPT_POSTFIELDS     => json_encode($apiBody),
    CURLOPT_HTTPHEADER     => [
        'Content-Type: application/json',
        'Accept: application/json'
    ],
    /* IMPORTANT: do NOT set CURLOPT_HEADER true — it prepends raw HTTP
       headers to the body and breaks json_decode. Headers are captured
       separately below via CURLOPT_HEADERFUNCTION. */
    CURLOPT_TIMEOUT        => 30,
    CURLOPT_CONNECTTIMEOUT => 10,
    CURLOPT_FOLLOWLOCATION => false,
]);

$respHeaders = [];
curl_setopt($ch, CURLOPT_HEADERFUNCTION, function ($curl, $headerLine) use (&$respHeaders) {
    $t = trim($headerLine);
    if ($t !== '') $respHeaders[] = $t;
    return strlen($headerLine);
});

$respBody = curl_exec($ch);
$code     = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
$err      = curl_error($ch);
$ctype    = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
$totalSec = round(microtime(true) - $startedAt, 3);
curl_close($ch);

if ($respBody === false) $respBody = '';

error_log("[PUSH-APP-PAYLOAD] id=$application_id code=$code err=$err took={$totalSec}s body_len=" . strlen($respBody));

/* ============ Decode + map to status ============ */
$pgStatus = 'error';
$pgMsg    = $err ?: 'Unknown error';
$rawJson  = null;

$decoded = json_decode($respBody, true);
if (is_array($decoded)) {
    $rawJson = $decoded;
    $rawStatus = strtolower(trim((string)($decoded['status'] ?? '')));
    if ($rawStatus === 'success') {
        $pgStatus = 'success';
        $pgMsg    = (string)($decoded['message'] ?? 'Application created successfully.');
    } else {
        $pgStatus = 'error';
        $pgMsg    = (string)($decoded['message'] ?? ('HTTP ' . $code));
    }
} elseif ($code >= 200 && $code < 300) {
    $pgStatus = 'success';
    $pgMsg    = $respBody !== '' ? substr($respBody, 0, 240) : ('OK (HTTP ' . $code . ')');
} else {
    $pgStatus = 'error';
    $pgMsg    = $err ?: ($respBody !== '' ? substr($respBody, 0, 240) : ('HTTP ' . $code));
}

/* Build the full pretty-printed blob — saved to DB and returned to frontend. */
$fullSavedBlob = pg_build_full_blob(
    $code, $err, $totalSec, $pgUrl, $ctype, $respHeaders, $respBody, $rawJson
);

/* ============ Update business_applications ============ */
try {
    $u = $mysqli->prepare("
        UPDATE business_applications
           SET application_create_pg          = ?,
               application_create_pg_msg      = ?,
               application_create_pg_response = ?,
               application_create_pg_at       = NOW()
         WHERE id = ?
         LIMIT 1
    ");
    $u->bind_param("ssss", $pgStatus, $pgMsg, $fullSavedBlob, $application_id);
    $u->execute();
    $u->close();
} catch (\Throwable $e) {
    error_log('[PUSH-APP-PAYLOAD db update] ' . $e->getMessage());
}

/* ============ Audit ============ */
try {
    createAuditLog(
        $mysqli,
        $application_id,
        $adminEmail,
        'PUSH_APPLICATION_TO_PG',
        'business_applications',
        $application_id,
        json_encode([
            'pg_status' => $pgStatus,
            'pg_msg'    => $pgMsg,
            'http_code' => $code
        ], JSON_UNESCAPED_UNICODE),
        ''
    );
} catch (\Throwable $e) {
    error_log('[PUSH-APP-PAYLOAD audit] ' . $e->getMessage());
}

/* ============ Verified → SMS + Email (only on successful push AND status=Verified) ============ */
$notify = null;
try {
    $appStatus = strtolower(trim((string)($fullRow['status'] ?? '')));
    if ($pgStatus === 'success' && $appStatus === 'verified') {
        require_once __DIR__ . '/../lib/verify_notify.php';
        $notify = notify_merchant_verified($mysqli, $application_id, $adminEmail);
    }
} catch (\Throwable $e) {
    error_log('[PUSH-APP-PAYLOAD verify-notify] ' . $e->getMessage());
}

/* ============ Reply ============ */
echo json_encode([
    'status'           => $pgStatus,
    'message'          => $pgMsg,
    'http_code'        => $code,
    'curl_error'       => $err,
    'duration_s'       => $totalSec,
    'pushed_at'        => date('Y-m-d H:i:s'),
    'content_type'     => $ctype,
    'response_body'    => $respBody,
    'response_headers' => $respHeaders,
    'response_parsed'  => $rawJson,
    'saved_response'   => $fullSavedBlob,
    'notify'           => $notify,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
