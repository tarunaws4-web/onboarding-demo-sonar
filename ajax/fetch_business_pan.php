<?php

// header('Content-Type: application/json');
ob_start(); // 🔥 start output buffer
session_start();
ini_set('display_errors', 0);
error_reporting(0);

include('../db.php');
include '../auth/kms/kms_config.php';
include '../auth/kms/kms_helper.php';

// ini_set('display_errors', 1);
// error_reporting(0);

$application_id = $_SESSION['merchant_info']['application_id'];
$pan = strtoupper(trim($_POST['pan'] ?? ''));

/* ⚡ release the session lock immediately — other parallel ajax calls from
   the same browser otherwise queue behind this request. */
session_write_close();

if(empty($application_id)){
    echo json_encode(["status"=>"error","message"=>"Application ID missing"]);
    exit;
}

if(empty($pan)){
    echo json_encode(["status"=>"error","message"=>"PAN missing"]);
    exit;
}



/* =========================
   FORMAT VALIDATION
========================= */
if(!preg_match('/^[A-Z]{5}[0-9]{4}[A-Z]{1}$/', $pan)){
    echo json_encode(["status"=>"error","message"=>"Invalid PAN format"]);
    exit;
}

if($pan[3] === 'P'){
    echo json_encode(["status"=>"error","message"=>"Personal PAN not allowed"]);
    exit;
}

$pan_hash = hash_hmac('sha256', $pan, $_ENV['AWS_KMS_KEY_ID']);
/* =========================
   🚫 CHECK DUPLICATE PAN
========================= */

$checkQuery = "
SELECT id FROM business_applications 
WHERE 
(
    id = ? 
    AND (
        pannumber_hash = ? 
        OR pannumberadn_hash = ?
    )
)
OR
(
    id != ?
    AND (
        pan_hash = ? 
        OR pannumber_hash = ? 
        OR pannumberadn_hash = ?
    )
)
";

$checkStmt = $mysqli->prepare($checkQuery);

$checkStmt->bind_param(
    "sssssss",
    $application_id,
    $pan_hash,
    $pan_hash,
    $application_id,
    $pan_hash,
    $pan_hash,
    $pan_hash
);


$checkStmt->execute();
$checkStmt->store_result();

if ($checkStmt->num_rows > 0) {
    echo json_encode([
        "status" => "error",
        "message" => "Suspicious activity detected. Please contact support."
    ]);
    exit;
}

/* =========================
   DIGIO API CALL
========================= */

$payload = json_encode([
    "id_no" => $pan,
    "name" => "",
    "dob" => "",
    "unique_request_id" => "app_".$application_id."_".time(),
    "is_advanced" => false,
    "listing_type" => "LIST_ONLY"
]);

$curl = curl_init();

curl_setopt_array($curl, [
    CURLOPT_URL => $_ENV['DIGIO_BASE_URL']. '/v3/client/kyc/fetch_id_data/PAN',
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CUSTOMREQUEST => 'POST',
    CURLOPT_POSTFIELDS => $payload,
    CURLOPT_TIMEOUT => 20,
    CURLOPT_CONNECTTIMEOUT => 5,
    CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,   /* ⚡ skip IPv6 resolve delay on XAMPP */
    CURLOPT_HTTPHEADER => [
        'accept: application/json',
        'content-type: application/json',
        'Authorization: Basic ' . $_ENV['DIGIO_AUTH']
    ],
]);

$response = curl_exec($curl);

if(curl_errno($curl)){
    echo json_encode([
        "status"=>"error",
        "message"=>"something went wrong"
    ]);
    exit;
}

curl_close($curl);

$result = json_decode($response, true);

/* =========================
   RESPONSE VALIDATION
========================= */

if(empty($result)){
    error_log('[fetch_business_pan] empty/non-JSON response: ' . substr((string)$response, 0, 500));
    echo json_encode(["status"=>"error","message"=>"Empty API response"]);
    exit;
}

/* ── ROBUST STATUS PARSE ──
   Digio/NSDL responses vary:
     - status at top level OR inside response_data / data / result
     - value may be "VALID", "EXISTING AND VALID", "E" etc.
     - some versions return verified: true instead              */
$rd = $result['response_data'] ?? $result['data'] ?? $result['result'] ?? $result;
if (!is_array($rd)) $rd = $result;

$statusRaw = strtoupper(trim((string)(
    $rd['status'] ?? $result['status'] ?? $rd['pan_status'] ?? $result['pan_status'] ?? ''
)));
$verifiedFlag = ($rd['verified'] ?? $result['verified'] ?? null);

$isValid =
    ($statusRaw !== '' && strpos($statusRaw, 'VALID') !== false && strpos($statusRaw, 'INVALID') === false)
    || $verifiedFlag === true || $verifiedFlag === 'true' || $verifiedFlag === 1;

if(!$isValid){
    error_log('[fetch_business_pan] PAN not valid. status="' . $statusRaw . '" raw=' . substr((string)$response, 0, 500));
    echo json_encode([
        "status"=>"error",
        "message"=> $statusRaw !== ''
            ? "PAN not valid as per govt records (status: $statusRaw)"
            : "PAN verification failed — unexpected API response",
        "digio_response"=>$result
    ]);
    exit;
}

/* name — also varies by response shape */
$fullName = trim((string)(
    $rd['full_name'] ?? $result['full_name'] ?? $rd['name'] ?? $result['name'] ?? ''
));

if($fullName === ''){
    error_log('[fetch_business_pan] name missing. raw=' . substr((string)$response, 0, 500));
    echo json_encode([
        "status"=>"error",
        "message"=>"Name not found"
    ]);
    exit;
}

/* =========================
   ENCRYPT (KMS) — ⚡ BATCHED
   One GenerateDataKey call for all 3 fields (instead of 3 network
   round-trips). Envelope format identical to encryptData(), so
   decryptData() reads them exactly the same.
========================= */

if (!function_exists('kms_encrypt_batch')) {
    function kms_encrypt_batch(array $values): ?array
    {
        global $kmsClient, $KMS_KEY_ID;
        if (!$kmsClient || empty($KMS_KEY_ID)) return null;
        try {
            $r = $kmsClient->generateDataKey(['KeyId' => $KMS_KEY_ID, 'KeySpec' => 'AES_256']);
            $plainKey = $r['Plaintext'];
            $encKeyB64 = base64_encode($r['CiphertextBlob']);
            $out = [];
            foreach ($values as $k => $plain) {
                if ($plain === null || $plain === '') { $out[$k] = $plain; continue; }
                $iv = random_bytes(12); $tag = '';
                $ct = openssl_encrypt($plain, 'aes-256-gcm', $plainKey, OPENSSL_RAW_DATA, $iv, $tag);
                if ($ct === false) return null;
                $out[$k] = base64_encode(json_encode([
                    'ciphertext' => base64_encode($ct),
                    'iv'         => base64_encode($iv),
                    'tag'        => base64_encode($tag),
                    'key'        => $encKeyB64,
                ]));
            }
            return $out;
        } catch (\Throwable $e) {
            error_log('[kms_encrypt_batch] ' . $e->getMessage());
            return null;
        }
    }
}

$statusToStore = $statusRaw !== '' ? $statusRaw : 'VALID';
$batch = kms_encrypt_batch(['pan' => $pan, 'status' => $statusToStore, 'name' => $fullName]);
if ($batch !== null) {
    $encPan = $batch['pan']; $encStatus = $batch['status']; $encName = $batch['name'];
} else {
    /* fallback — original per-field path */
    $encPan = encryptData($pan);
    $encStatus = encryptData($statusToStore);
    $encName = encryptData($fullName);
}

/* =========================
   DB UPDATE
========================= */

$update = mysqli_query($mysqli, "
UPDATE business_applications 
SET 
    pan='$encPan',
    pan_hash='$pan_hash',
    pan_status='$encStatus',
    business_pan_name='$encName'
WHERE id='$application_id'
");

if(!$update){
    echo json_encode(["status"=>"error","message"=>"Database error"]);
    exit;
}

/* =========================
   RESPONSE
========================= */

echo json_encode([
    "status"=>"success",
    "name"=>$fullName,
    "panstatus"=>$statusToStore
]);