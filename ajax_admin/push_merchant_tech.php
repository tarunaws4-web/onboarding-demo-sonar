<?php
/**
 * ============================================================================
 *  Push (or re-push) the "merchant tech" payload to IMONEYPG_MERCHANT_CREATE.
 *
 *  Mirrors the $techPayload block in ajax/final_submit.php:
 *      $techPayload = [
 *          "email"         => ...,
 *          "first_name"    => ...,
 *          "last_name"     => ...,
 *          "contact_no"    => ...,
 *          "password"      => "",
 *          "user_type"     => "merchant",
 *          "business_name" => ...,
 *          "mpin"          => "1234",
 *          "gst_no"        => ...,
 *          "is_prepaid"    => false,
 *          "service_slugs" => [9819, 7314]
 *      ];
 *
 *  - Admin only
 *  - Joins business_applications + merchant_info, decrypts via KMS
 *  - KMS envelope-encrypts payload
 *  - POSTs to IMONEYPG_MERCHANT_CREATE
 *  - Saves status to business_applications.merchant_on_pg / _msg / _at
 *  - Returns response JSON for popup
 *  - Audit logs the action
 * ============================================================================
 */

session_start();
header('Content-Type: application/json');
header('Cache-Control: no-store, no-cache, must-revalidate');

require_once __DIR__ . '/../db.php';
/* PHP 8.1+ mysqli throws by default; keep this endpoint in silent mode so a
   harmless duplicate-column ALTER never turns into a non-JSON 500 response. */
if (function_exists('mysqli_report')) { @mysqli_report(MYSQLI_REPORT_OFF); }
require_once __DIR__ . '/../auth/kms/kms_config.php';
require_once __DIR__ . '/../auth/kms/kms_helper.php';
require_once __DIR__ . '/../audit/audit_helper.php';
require_once __DIR__ . '/../lib/pg_push_helper.php';
pg_ensure_response_columns($mysqli);

/* prepaid/postpaid flag (1 = prepaid → is_prepaid:true, 0 = postpaid → false).
   PHP 8.1+ mysqli throws on duplicate-column (@ doesn't suppress exceptions) → guard it. */
try { @mysqli_query($mysqli, "ALTER TABLE business_applications ADD COLUMN is_prepaid TINYINT(1) NOT NULL DEFAULT 0"); } catch (\Throwable $e) { /* already exists */ }

/* 🔐 must be logged-in staff with push permission */
if (!isset($_SESSION['user'])) {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit;
}
require_once __DIR__ . '/../lib/permissions_helper.php';
perm_ensure_schema();
if (!has_perm('act_push_merchant')) {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => "You don't have permission to push merchant data."]);
    exit;
}

$adminEmail     = $_SESSION['user']['email'] ?? 'unknown';
$application_id = trim($_POST['application_id'] ?? $_POST['id'] ?? '');

// $application_id = "IMONEY56950";


if ($application_id === '') {
    echo json_encode(['status' => 'error', 'message' => 'application_id required']);
    exit;
}

/* ============ KMS-aware safe decrypt ============ */
function safe_techpush($val)
{
    static $kmsCache = [], $valueCache = [];

    if (is_null($val))    return '';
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

/* ============ KMS envelope encryption (same as final_submit.php) ============ */
function encryptFullPayloadTechPush($payload)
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

/* ============ Fetch + decrypt fields (same JOIN as final_submit.php)
   + channel partner linkage (so PG knows this merchant rolls up to a channel) ============ */
$stmt = $mysqli->prepare("
    SELECT
        ba.businessname, ba.gstin, ba.fullname, ba.fullnameadn, ba.is_prepaid,
        mi.email, mi.phone, mi.password, mi.username,
        mi.parent_channel_id, mi.parent_channel_code,
        p.channel_code AS parent_channel_code_authoritative,
        p.channel_display_name AS parent_channel_name,
        p.application_id AS parent_channel_app_id
      FROM business_applications ba
      LEFT JOIN merchant_info mi ON mi.application_id = ba.id
      LEFT JOIN merchant_info p  ON p.merchant_id = mi.parent_channel_id
     WHERE ba.id = ?
     LIMIT 1
");
$stmt->bind_param("s", $application_id);
$stmt->execute();
$rowMer = $stmt->get_result()->fetch_assoc() ?: [];
$stmt->close();

if (empty($rowMer)) {
    echo json_encode(['status' => 'error', 'message' => 'Application or merchant not found']);
    exit;
}

$tech_business = trim((string) safe_techpush($rowMer['businessname'] ?? ''));
$tech_gst      = trim((string) safe_techpush($rowMer['gstin']        ?? ''));
if ($tech_gst === '') $tech_gst = '07AAAAA0000A1Z5';   /* TEMP: dummy valid-format GSTIN when none on file (testing PG push) */
/* Signatory-1 name → if blank, Signatory-2 name → if blank, merchant_info username */
$tech_fullname = trim((string) safe_techpush($rowMer['fullname'] ?? ''));
if ($tech_fullname === '') $tech_fullname = trim((string) safe_techpush($rowMer['fullnameadn'] ?? ''));
if ($tech_fullname === '') $tech_fullname = trim((string) safe_techpush($rowMer['username'] ?? ''));
$tech_email    = strtolower(trim((string) safe_techpush($rowMer['email'] ?? '')));   /* 🔡 lowercase email */
$tech_phone    = trim((string) safe_techpush($rowMer['phone']        ?? ''));
$tech_password = (string) safe_techpush($rowMer['password']           ?? ''); 

// $tech_email = "raju4020@gmail.com";// 🔐 KMS-encrypted plaintext password
// $tech_password = "MandeepSingh@123";
// $tech_phone = "9899744554";
// $tech_fullname = "RAJU";
// $tech_gst = "06AAACM0829Q1Z8";
// $tech_business = "Maruti";

if ($tech_email === '' || $tech_business === '') {
    echo json_encode([
        'status'  => 'error',
        'message' => 'Required fields missing (email / business_name).'
    ]);
    exit;
}

if ($tech_password === '') {
    echo json_encode([
        'status'  => 'error',
        'message' => 'Could not decrypt password for this merchant. The row may be from before the KMS switch.'
    ]);
    exit;
}

/* split fullname → first + last (same as final_submit.php) */
$parts           = preg_split('/\s+/', $tech_fullname, 2);
$tech_first_name = $parts[0] ?? '';
$tech_last_name  = $parts[1] ?? '';
if ($tech_last_name === '') $tech_last_name = $tech_first_name;


/* ============ Build same payload as final_submit.php ============ */
$techPayload = [
    "emp_id"        => $application_id,
    "email"         => $tech_email,
    "first_name"    => $tech_first_name,
    "last_name"     => $tech_last_name,
    "contact_no"    => $tech_phone,
    "password"      => $tech_password,     /* 🔐 decrypted from merchant_info.password (KMS) */
    "user_type"     => "merchant",
    "business_name" => $tech_business,
    "mpin"          => "1234",             /* placeholder */
    "gst_no"        => $tech_gst,
    "is_prepaid"    => ((int)($rowMer['is_prepaid'] ?? 0) === 1),  /* prepaid→true, postpaid→false (set from Quick Status) */
    "service_slugs" => [9819, 7314]       /* placeholder array */
];

/* ── Optional: parent channel linkage. Only included when this merchant
   is a sub-merchant of a channel. PG side can use parent_channel_code
   to roll up reporting under the channel partner. ── */
$_parent_id   = (int)($rowMer['parent_channel_id'] ?? 0);
$_parent_code = trim((string)($rowMer['parent_channel_code_authoritative'] ?? $rowMer['parent_channel_code'] ?? ''));
if ($_parent_id > 0 && $_parent_code !== '') {
    $techPayload['parent_channel_id']   = $_parent_id;
    $techPayload['parent_channel_code'] = $_parent_code;
    $techPayload['parent_channel_name'] = trim((string) safe_techpush($rowMer['parent_channel_name'] ?? ''));
    $techPayload['user_type']           = 'sub_merchant';   /* override — PG can distinguish */
}

// echo $_ENV['IMONEYPG_MERCHANT_CREATE'];
// echo "<br>";

// echo "<pre>";

// print_r($techPayload);

// echo "</pre>";
// die;


$techEncrypted = encryptFullPayloadTechPush($techPayload);


// echo "<br>";
// echo $techEncrypted;
// echo "</br>";


if ($techEncrypted === '') {
    echo json_encode(['status' => 'error', 'message' => 'Failed to encrypt payload (KMS)']);
    exit;
}

$techBody = ['encrypted_data' => $techEncrypted];

$techUrl   = $_ENV['IMONEYPG_MERCHANT_CREATE'] ?? '';

if ($techUrl === '') {
    echo json_encode(['status' => 'error', 'message' => 'IMONEYPG_MERCHANT_CREATE is not configured']);
    exit;
}

/* ============ Fire ============ */
$startedAt = microtime(true);
$ch = curl_init();
curl_setopt_array($ch, [
    CURLOPT_URL            => $techUrl,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST           => true,
    CURLOPT_POSTFIELDS     => json_encode($techBody),
    CURLOPT_HTTPHEADER     => [
        'Content-Type: application/json',
        'Accept: application/json'
    ],
    /* PHP libcurl sends NO User-Agent by default → AWS WAF's "NoUserAgent_HEADER"
       rule blocks the request at CloudFront (403 "Request blocked"). Set a real UA. */
    CURLOPT_USERAGENT      => 'Mozilla/5.0 (compatible; iMoneyPay-Onboarding/1.0; +https://uatonboarding.imoneypg.com)',
    /* IMPORTANT: do NOT set CURLOPT_HEADER true. */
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

error_log("[PUSH-MERCHANT-TECH] id=$application_id code=$code err=$err took={$totalSec}s body_len=" . strlen($respBody));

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
        $pgMsg    = (string)($decoded['message'] ?? 'Merchant created successfully.');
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

/* =========================================================================
   🗂  Build a COMPLETE trail blob — request side + response side — so admins
   can audit exactly what went over the wire, including the masked plain
   payload and the encrypted envelope that was actually sent.
   Saved into merchant_on_pg_response (existing column).
========================================================================= */

/* Mask anything secret in the plain payload before persisting. */
$plainForLog = $techPayload;
foreach (['password','passwd','pwd','mpin'] as $sk) {
    if (isset($plainForLog[$sk]) && $plainForLog[$sk] !== '') {
        $plainForLog[$sk] = '••••••';
    }
}

/* Decoded view of the encrypted envelope (so admin can see structure
   without revealing the AES data-key payload). */
$encEnvelopeView = null;
if (is_string($techEncrypted) && $techEncrypted !== '') {
    $envDecoded = json_decode(base64_decode($techEncrypted), true);
    if (is_array($envDecoded)) {
        $encEnvelopeView = [
            'envelope_present' => true,
            'has_ciphertext'   => isset($envDecoded['ciphertext']),
            'has_iv'           => isset($envDecoded['iv']),
            'has_tag'          => isset($envDecoded['tag']),
            'has_key'          => isset($envDecoded['key']),
            'ciphertext_b64_len' => isset($envDecoded['ciphertext']) ? strlen((string)$envDecoded['ciphertext']) : 0,
        ];
    } else {
        $encEnvelopeView = ['envelope_present' => false, 'raw_b64_len' => strlen($techEncrypted)];
    }
}

$fullSavedBlob = json_encode([
    'pushed_at'  => date('Y-m-d H:i:s'),
    'duration_s' => $totalSec,
    'actor'      => $adminEmail,

    /* ─── REQUEST SIDE ─── */
    'request' => [
        'url'             => $techUrl,
        'method'          => 'POST',
        'headers_sent'    => ['Content-Type: application/json', 'Accept: application/json'],
        'plain_payload'   => $plainForLog,                      /* the source object (masked) */
        'encrypted_blob'  => (string) $techEncrypted,           /* exactly what wrapper went in body.encrypted_data */
        'encrypted_summary' => $encEnvelopeView,
        'wire_body'       => json_encode($techBody, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                                                                /* full body as sent: {"encrypted_data":"…"} */
    ],

    /* ─── RESPONSE SIDE ─── */
    'response' => [
        'http_code'        => $code,
        'curl_error'       => $err,
        'content_type'     => $ctype,
        'headers'          => $respHeaders,
        'body'             => $respBody,
        'parsed'           => $rawJson,
    ],

    /* derived */
    'derived' => [
        'pg_status'      => $pgStatus,
        'pg_msg'         => $pgMsg,
    ],
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);

/* 🔑 extract pg_merchant_id from response.data.merchant_id */
$pgMerchantId = null;
if (is_array($rawJson) && isset($rawJson['data']['merchant_id'])) {
    $pgMerchantId = (string) $rawJson['data']['merchant_id'];
    if ($pgMerchantId === '') $pgMerchantId = null;
}

/* who pushed — store encrypted, like other staff-email columns */
$__pbr = @mysqli_query($mysqli, "SHOW COLUMNS FROM business_applications LIKE 'merchant_on_pg_by'");
if ($__pbr) {
    if (mysqli_num_rows($__pbr) === 0) {
        @mysqli_query($mysqli, "ALTER TABLE business_applications ADD COLUMN `merchant_on_pg_by` TEXT NULL");
    }
    mysqli_free_result($__pbr);
}
$pushedByEnc = function_exists('encryptData') ? encryptData((string)$adminEmail) : (string)$adminEmail;

/* ============ Update business_applications ============ */
try {
    $u = $mysqli->prepare("
        UPDATE business_applications
           SET merchant_on_pg            = ?,
               merchant_on_pg_msg        = ?,
               merchant_on_pg_response   = ?,
               merchant_on_pg_at         = NOW(),
               merchant_on_pg_by         = ?,
               pg_merchant_id            = COALESCE(?, pg_merchant_id),
               pg_merchant_response      = ?,
               pg_merchant_response_time = NOW()
         WHERE id = ?
         LIMIT 1
    ");
    $u->bind_param("sssssss",
        $pgStatus, $pgMsg, $fullSavedBlob, $pushedByEnc,
        $pgMerchantId, $fullSavedBlob, $application_id);
    $u->execute();
    $u->close();
} catch (\Throwable $e) {
    error_log('[PUSH-MERCHANT-TECH db update] ' . $e->getMessage());
}

/* ============ Audit ============ */
try {
    createAuditLog(
        $mysqli,
        $application_id,
        $adminEmail,
        'PUSH_MERCHANT_TECH_TO_PG',
        'business_applications',
        $application_id,
        json_encode([
            'pg_status'      => $pgStatus,
            'pg_msg'         => $pgMsg,
            'http_code'      => $code,
            'pg_merchant_id' => $pgMerchantId,
        ], JSON_UNESCAPED_UNICODE),
        ''
    );
} catch (\Throwable $e) {
    error_log('[PUSH-MERCHANT-TECH audit] ' . $e->getMessage());
}

echo json_encode([
    'status'           => $pgStatus,
    'message'          => $pgMsg,
    'http_code'        => $code,
    'curl_error'       => $err,
    'duration_s'       => $totalSec,
    'pushed_at'        => date('Y-m-d H:i:s'),
    'pg_merchant_id'   => $pgMerchantId,
    'content_type'     => $ctype,
    'response_body'    => $respBody,
    'response_headers' => $respHeaders,
    'response_parsed'  => $rawJson,
    'saved_response'   => $fullSavedBlob,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
