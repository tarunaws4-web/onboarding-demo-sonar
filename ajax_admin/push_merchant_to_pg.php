<?php
/**
 * ============================================================================
 *  Push (or re-push) a merchant to the PG auth server.
 *
 *  - Admin only
 *  - Loads merchant_info row, decrypts via safe()
 *  - Re-builds the same payload as merchants/registration.php
 *  - Encrypts with AWS KMS + AES-256-GCM (envelope)
 *  - POSTs to IMONEYPG_CALLBACK_URL
 *  - Saves status into merchant_info.merchant_create_pg / _msg / _at
 *  - Returns raw response JSON to the caller for popup display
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

/* 🔐 must be logged-in staff with push permission */
if (!isset($_SESSION['user'])) {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit;
}
require_once __DIR__ . '/../lib/permissions_helper.php';
perm_ensure_schema();
if (!has_perm('act_push_merchant')) {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => "You don't have permission to push merchants to PG."]);
    exit;
}

/* ============ Schema auto-migration — add response column once ============ */
(function() {
    global $mysqli;
    if (empty($_SESSION['__pg_resp_col_ok'])) {
        try {
            $r = @mysqli_query($mysqli, "SHOW COLUMNS FROM merchant_info LIKE 'merchant_create_pg_response'");
            if (!$r || mysqli_num_rows($r) === 0) {
                @mysqli_query($mysqli, "ALTER TABLE merchant_info ADD COLUMN merchant_create_pg_response LONGTEXT NULL");
            }
            if ($r) mysqli_free_result($r);
            $_SESSION['__pg_resp_col_ok'] = 1;
        } catch (\Throwable $e) { /* silent */ }
    }
})();

$adminEmail = $_SESSION['user']['email'] ?? 'unknown';

$merchant_id = trim($_POST['merchant_id'] ?? '');
if ($merchant_id === '') {
    echo json_encode(['status' => 'error', 'message' => 'merchant_id required']);
    exit;
}

/* ============ safe decrypt (mirrors merchants-list.php) ============ */
function safe_push($val) {
    static $kmsCache = [], $valueCache = [];
    if (is_null($val)) return '';
    if (!is_string($val)) return $val;
    if (isset($valueCache[$val])) return $valueCache[$val];

    global $kmsClient;
    $decoded = json_decode(base64_decode($val), true);
    if (!is_array($decoded) || !isset($decoded['key'])) {
        $valueCache[$val] = $val;
        return $val;
    }
    try {
        $keyHash = $decoded['key'];
        if (isset($kmsCache[$keyHash])) {
            $plainKey = $kmsCache[$keyHash];
        } else {
            $result = $kmsClient->decrypt([
                'CiphertextBlob' => base64_decode($decoded['key'])
            ]);
            $plainKey = $result['Plaintext'];
            $kmsCache[$keyHash] = $plainKey;
        }
        $decrypted = openssl_decrypt(
            base64_decode($decoded['ciphertext']),
            'aes-256-gcm',
            $plainKey,
            OPENSSL_RAW_DATA,
            base64_decode($decoded['iv']),
            base64_decode($decoded['tag'])
        );
        $final = $decrypted !== false ? $decrypted : '';
        $valueCache[$val] = $final;
        return $final;
    } catch (\Throwable $e) {
        return '';
    }
}

/* ============ KMS envelope encryption (same as registration.php) ============ */
function encryptFullPayloadPush($payload) {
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

/* ============ Fetch merchant row ============ */
$stmt = $mysqli->prepare("
    SELECT merchant_id, username, email, phone, password, application_id
      FROM merchant_info
     WHERE merchant_id = ?
     LIMIT 1
");
$stmt->bind_param("s", $merchant_id);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$row) {
    echo json_encode(['status' => 'error', 'message' => 'Merchant not found']);
    exit;
}

$name     = safe_push($row['username'] ?? '');
$email    = strtolower(safe_push($row['email'] ?? ''));
$phone    = safe_push($row['phone']    ?? '');
$password = safe_push($row['password'] ?? '');   // 🔐 password column now holds KMS-encrypted blob

if ($email === '' || $name === '' || $phone === '') {
    echo json_encode([
        'status'  => 'error',
        'message' => 'Decrypted merchant fields are empty (name/email/phone). Cannot push.'
    ]);
    exit;
}

if ($password === '') {
    echo json_encode([
        'status'  => 'error',
        'message' => 'Could not decrypt password for this merchant. Re-push requires a KMS-encrypted password — this row may be from before the KMS switch.'
    ]);
    exit;
}

/* ============ Build payload (mirrors registration.php — INCLUDING password) ============ */
$parts      = preg_split('/\s+/', trim($name), 2);
$first_name = $parts[0] ?? '';
$last_name  = $parts[1] ?? '';
if ($last_name === '') $last_name = $first_name;

$authPayload = [
    "email"       => $email,
    "first_name"  => $first_name,
    "last_name"   => $last_name,
    "contact_no"  => $phone,
    "password"    => $password,
    "user_type"   => "merchant"
];

$encryptedPayload = encryptFullPayloadPush($authPayload);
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
    /* IMPORTANT: do NOT set CURLOPT_HEADER true — that prepends raw HTTP
       headers to the body and breaks json_decode. We capture headers via
       the header function below if we need them. */
    CURLOPT_TIMEOUT        => 30,
    CURLOPT_CONNECTTIMEOUT => 10,
    CURLOPT_FOLLOWLOCATION => false,
]);

/* Capture response headers separately (in case we need to surface them). */
$respHeaders = [];
curl_setopt($ch, CURLOPT_HEADERFUNCTION, function ($curl, $headerLine) use (&$respHeaders) {
    $trim = trim($headerLine);
    if ($trim !== '') $respHeaders[] = $trim;
    return strlen($headerLine);
});

$respBody = curl_exec($ch);
$code     = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
$err      = curl_error($ch);
$ctype    = curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
$totalSec = round(microtime(true) - $startedAt, 3);
curl_close($ch);

/* Defensive: curl can return false on hard failure. */
if ($respBody === false) $respBody = '';

error_log("[PUSH-MERCHANT-PG] merchant_id=$merchant_id code=$code err=$err took={$totalSec}s body_len=" . strlen($respBody));

/* ============ Decode + map to status ============ */
$pgStatus = 'error';
$pgMsg    = $err ?: 'Unknown error';
$rawJson  = null;

$decoded = json_decode($respBody, true);
if (is_array($decoded)) {
    $rawJson   = $decoded;
    $rawStatus = strtolower(trim((string)($decoded['status'] ?? '')));
    if ($rawStatus === 'success') {
        $pgStatus = 'success';
        $pgMsg    = (string)($decoded['message'] ?? 'User created successfully.');
    } else {
        $pgStatus = 'error';
        $pgMsg    = (string)($decoded['message'] ?? ('HTTP ' . $code));
    }
} elseif ($code >= 200 && $code < 300) {
    /* 2xx but body wasn't JSON — still treat as success but expose raw body */
    $pgStatus = 'success';
    $pgMsg    = $respBody !== '' ? substr($respBody, 0, 240) : ('OK (HTTP ' . $code . ')');
} else {
    $pgStatus = 'error';
    $pgMsg    = $err ?: ($respBody !== '' ? substr($respBody, 0, 240) : ('HTTP ' . $code));
}

/* Build a rich blob that gets saved in DB AND returned to the frontend.
   Frontend popup uses this for the "view full response" block. */
$fullSavedBlob = json_encode([
    'http_code'   => $code,
    'curl_error'  => $err,
    'duration_s'  => $totalSec,
    'pushed_at'   => date('Y-m-d H:i:s'),
    'request_url' => $pgUrl,
    'response_headers' => $respHeaders,
    'content_type'     => $ctype,
    'response_body'    => $respBody,           // full body, no truncation
    'response_parsed'  => $rawJson,            // parsed JSON (or null)
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);

/* who pushed (name + email) — so the list can show "Pushed By".
   A push WITHOUT these recorded (e.g. an automatic/system push) shows
   "System Auto" in the UI. */
@mysqli_query($mysqli, "ALTER TABLE merchant_info ADD COLUMN merchant_create_pg_by TEXT NULL");
@mysqli_query($mysqli, "ALTER TABLE merchant_info ADD COLUMN merchant_create_pg_by_name TEXT NULL");
$__pgByName  = trim((string)($_SESSION['user']['username'] ?? ''));
$__pgByEnc   = function_exists('encryptData') ? encryptData((string)$adminEmail) : (string)$adminEmail;
$__pgByNmEnc = function_exists('encryptData') ? encryptData($__pgByName !== '' ? $__pgByName : 'Staff') : ($__pgByName ?: 'Staff');

/* ============ Update merchant_info (full response saved too) ============ */
try {
    $u = $mysqli->prepare("
        UPDATE merchant_info
           SET merchant_create_pg          = ?,
               merchant_create_pg_msg      = ?,
               merchant_create_pg_response = ?,
               merchant_create_pg_at       = NOW(),
               merchant_create_pg_by       = ?,
               merchant_create_pg_by_name  = ?
         WHERE merchant_id = ?
         LIMIT 1
    ");
    $u->bind_param("ssssss", $pgStatus, $pgMsg, $fullSavedBlob, $__pgByEnc, $__pgByNmEnc, $merchant_id);
    $u->execute();
    $u->close();
} catch (\Throwable $e) {
    error_log('[PUSH-MERCHANT-PG db update] ' . $e->getMessage());
}

/* ============ Audit ============ */
try {
    createAuditLog(
        $mysqli,
        $row['application_id'] ?: ('MERCHANT_' . $merchant_id),
        $adminEmail,
        'PUSH_MERCHANT_TO_PG',
        'merchant_info',
        $merchant_id,
        json_encode([
            'pg_status' => $pgStatus,
            'pg_msg'    => $pgMsg,
            'http_code' => $code
        ], JSON_UNESCAPED_UNICODE),
        ''
    );
} catch (\Throwable $e) {
    error_log('[PUSH-MERCHANT-PG audit] ' . $e->getMessage());
}

/* ============ Reply ============ */
echo json_encode([
    'status'         => $pgStatus,
    'message'        => $pgMsg,
    'http_code'      => $code,
    'curl_error'     => $err,
    'duration_s'     => $totalSec,
    'pushed_at'      => date('Y-m-d H:i:s'),
    'content_type'   => $ctype,
    'response_body'  => $respBody,        // full raw body string (un-parsed)
    'response_headers' => $respHeaders,
    'response_parsed' => $rawJson,        // parsed JSON if parseable, else null
    'saved_response' => $fullSavedBlob,   // pretty-printed blob (same one saved in DB)
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
