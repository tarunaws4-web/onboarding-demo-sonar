<?php

header('Content-Type: application/json');
session_start();

include "../db.php";
include '../auth/kms/kms_config.php';
include '../auth/kms/kms_helper.php';

$application_id = $_SESSION['merchant_info']['application_id'] ?? '';
$pan = strtoupper(trim($_POST['pan'] ?? ''));

/* ⚡ release session lock so parallel ajax doesn't queue behind this */
session_write_close();

if(empty($application_id) || empty($pan)){
    echo json_encode([
        "status" => "error",
        "message" => "Missing parameters"
    ]);
    exit;
}

/* =========================
   FORMAT VALIDATION
========================= */

if(!preg_match('/^[A-Z]{5}[0-9]{4}[A-Z]{1}$/', $pan)){
    echo json_encode([
        "status"=>"error",
        "message"=>"Invalid PAN format"
    ]);
    exit;
}

if($pan[3] === 'P'){
    echo json_encode([
        "status"=>"error",
        "message"=>"Personal PAN not allowed"
    ]);
    exit;
}

/* =========================
   OPTIONAL: RE-FETCH SAFETY (RECOMMENDED 🔥)
========================= */

$payload = json_encode([
    "id_no" => $pan,
    "name" => "",
    "dob" => "",
    "unique_request_id" => "confirm_".$application_id."_".time(),
    "is_advanced" => false,
    "listing_type" => "LIST_ONLY"
]);

$curl = curl_init();

curl_setopt_array($curl, [
    CURLOPT_URL => $_ENV['DIGIO_BASE_URL'].'/v3/client/kyc/fetch_id_data/PAN',
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CUSTOMREQUEST => 'POST',
    CURLOPT_CONNECTTIMEOUT => 5,
    CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,   /* ⚡ skip IPv6 resolve delay on XAMPP */
    CURLOPT_POSTFIELDS => $payload,
    CURLOPT_TIMEOUT => 20,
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
        "message"=>"Verification failed. Try again."
    ]);
    exit;
}

curl_close($curl);

$result = json_decode($response, true);

/* ── ROBUST STATUS PARSE — same logic as fetch_business_pan.php.
   Status may be top-level or nested (response_data/data/result) and
   valued "VALID", "EXISTING AND VALID", or verified:true. */
$rd = is_array($result) ? ($result['response_data'] ?? $result['data'] ?? $result['result'] ?? $result) : [];
if (!is_array($rd)) $rd = (array)$result;

$statusRaw = strtoupper(trim((string)(
    $rd['status'] ?? $result['status'] ?? $rd['pan_status'] ?? $result['pan_status'] ?? ''
)));
$verifiedFlag = ($rd['verified'] ?? $result['verified'] ?? null);

$isValid = !empty($result) && (
    ($statusRaw !== '' && strpos($statusRaw, 'VALID') !== false && strpos($statusRaw, 'INVALID') === false)
    || $verifiedFlag === true || $verifiedFlag === 'true' || $verifiedFlag === 1
);

if(!$isValid){
    error_log('[save_business_pan] confirmation failed. status="' . $statusRaw . '" raw=' . substr((string)$response, 0, 500));
    echo json_encode([
        "status"=>"error",
        "message"=> $statusRaw !== ''
            ? "PAN not valid at confirmation (status: $statusRaw)"
            : "PAN not valid at confirmation"
    ]);
    exit;
}

$fullName = trim((string)(
    $rd['full_name'] ?? $result['full_name'] ?? $rd['name'] ?? $result['name'] ?? ''
));
$statusToStore = $statusRaw !== '' ? $statusRaw : 'VALID';

/* =========================
   ENCRYPT DATA (KMS) — ⚡ BATCHED
   One GenerateDataKey call for all 3 fields. Envelope format identical
   to encryptData(), so decryptData() reads them the same.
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

$batch = kms_encrypt_batch(['pan' => $pan, 'status' => $statusToStore, 'name' => $fullName]);
if ($batch !== null) {
    $encPan = $batch['pan']; $encStatus = $batch['status']; $encName = $batch['name'];
} else {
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
    pan_status='$encStatus',
    business_pan_name='$encName',
    pan_confirmation='verified',
    pan_verified_at=NOW()
WHERE id='$application_id'
");

if(!$update){
    echo json_encode([
        "status"=>"error",
        "message"=>"Database error"
    ]);
    exit;
}

/* =========================
   LOGGING (AUDIT READY 🔥)
========================= */

file_put_contents(
    "../logs/pan_confirm.log",
    date("Y-m-d H:i:s") . " | APP_ID: $application_id | PAN VERIFIED\n",
    FILE_APPEND
);

/* =========================
   RESPONSE
========================= */

echo json_encode([
    "status" => "success"
]);