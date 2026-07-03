<?php

// ini_set('display_errors', 1);
// error_reporting(E_ALL);

session_start();

include '../db.php';
include '../auth/kms/kms_config.php';
include '../auth/kms/kms_helper.php';

header('Content-Type: application/json');

$gstin = $_POST['gstin'] ?? '';
$application_id = $_SESSION['merchant_info']['application_id'] ?? '';

if (empty($gstin)) {
    echo json_encode(["status" => "error", "message" => "GSTIN required"]);
    exit;
}

if(empty($application_id)){
    exit;
}

$gstin_hash = hash_hmac('sha256', $gstin ,$_ENV['AWS_KMS_KEY_ID']);

$checkQuery = "SELECT id FROM business_applications WHERE gstin_hash = ? AND id != ?";
$checkStmt = $mysqli->prepare($checkQuery);

$checkStmt->bind_param("ss", $gstin_hash, $application_id);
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
   🔥 DIGIO API CALL
========================= */

$payload = json_encode([
    "id_no" => $gstin,
    "unique_request_id" => "gst-" . time(),
    "is_advanced" => false
]);

$curl = curl_init();

curl_setopt_array($curl, [
    CURLOPT_URL => $_ENV['DIGIO_BASE_URL'].'/v3/client/kyc/fetch_id_data/GST',
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CUSTOMREQUEST => 'POST',
    CURLOPT_POSTFIELDS => $payload,
    CURLOPT_HTTPHEADER => [
        'accept: application/json',
        'content-type: application/json',
        'Authorization: Basic ' . $_ENV['DIGIO_AUTH'] // 🔐 move this to env
    ],
]);

$response = curl_exec($curl);

if (curl_errno($curl)) {
    echo json_encode(["status" => "error", "message" => curl_error($curl)]);
    exit;
}

curl_close($curl);

$result = json_decode($response, true);

if (!isset($result['details'])) {
    echo json_encode(["status" => "error", "message" => "Invalid GST response"]);
    exit;
}

/* =========================
   🔥 EXTRACT DATA
========================= */

$details = $result['details'];

/* Jo bhi non-empty naam mile utha lo — trade name, legal name, ya top-level name.
   Priority order me pehla valid (khaali/"NA" nahi) value use hota hai. */
$businessname = '';
foreach ([
    $details['trade_nam'] ?? '',
    $details['tradeNam']  ?? '',
    $details['lgnm']      ?? '',
    $result['name']       ?? '',
    $result['legal_name'] ?? '',
    $result['trade_name'] ?? '',
] as $cand) {
    $cand = trim((string)$cand);
    if ($cand !== '' && strtoupper($cand) !== 'NA') { $businessname = $cand; break; }
}
$gststatus = $details['sts'] ?? '';
$nba = $details['nba'] ?? [];

// array → string
$nob = implode(', ', $nba);

$addr = $details['pradr']['addr'] ?? [];

$address = implode(', ', array_filter([
    $addr['bno'] ?? '',
    $addr['bnm'] ?? '',
    $addr['st'] ?? '',
    $addr['loc'] ?? '',
    $addr['dst'] ?? '',
    $addr['stcd'] ?? '',
    $addr['pncd'] ?? ''
]));

/* =========================
   🔥 DOI FORMAT
========================= */

$raw_doi = $details['rgdt'] ?? ''; // 21/11/2019

$doi = '';

if (!empty($raw_doi)) {
    $dateObj = DateTime::createFromFormat('d/m/Y', $raw_doi);
    if ($dateObj) {
        $doi = $dateObj->format('Y-m-d'); // required for input type="date"
    }
}

/* =========================
   🔐 ENCRYPT (KMS)
========================= */

$enc_doi = encryptData($doi);

$enc_businessname = encryptData($businessname);
$enc_gststatus = encryptData($gststatus);
$enc_address = encryptData($address);
$enc_gstin = encryptData($gstin);
$enc_nob = encryptData($nob);

/* =========================
   💾 UPDATE DB
========================= */

$query = "UPDATE business_applications 
SET gstin=?,gstin_hash=?, businessname=?, gststatus=?, registeredbsuiness=?, doi=?, nob=? 
WHERE id=?";

$stmt = $mysqli->prepare($query);

$stmt->bind_param(
    "ssssssss",
    $enc_gstin,
    $gstin_hash,
    $enc_businessname,
    $enc_gststatus,
    $enc_address,
    $enc_doi,
$enc_nob,
    $application_id
);

if ($stmt->execute()) {

   echo json_encode([
    "status" => "success",
    "businessname" => $businessname,
    "gststatus" => $gststatus,
    "address" => $address,
    "doi" => $doi,
    "nob"=> $nob
]);

} else {

    echo json_encode([
        "status" => "error",
        "message" => $stmt->error
    ]);
}