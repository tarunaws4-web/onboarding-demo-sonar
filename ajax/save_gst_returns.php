<?php

// ini_set('display_errors', 1);
// error_reporting(E_ALL);

session_start();

include '../db.php';
include '../auth/kms/kms_config.php';
include '../auth/kms/kms_helper.php';

$gstin = $_POST['gstin'] ?? '';
$application_id = $_SESSION['merchant_info']['application_id'] ?? '';
$merchant_id = $_POST['merchant_id'] ?? null;

// ✅ VALIDATION
if (empty($gstin) || empty($application_id)) {
    exit;
}

/* =========================
   🔥 DIGIO ADVANCED API
========================= */

$payload = json_encode([
    "id_no" => $gstin,
    "unique_request_id" => "gst-adv-" . time(),
    "is_advanced" => true
]);

$curl = curl_init();

curl_setopt_array($curl, [
    CURLOPT_URL => $_ENV['DIGIO_BASE_URL'].'/v3/client/kyc/fetch_id_data/GST_ADVANCED',
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CUSTOMREQUEST => 'POST',
    CURLOPT_POSTFIELDS => $payload,
    CURLOPT_HTTPHEADER => [
        'accept: application/json',
        'content-type: application/json',
        'Authorization: Basic ' . $_ENV['DIGIO_AUTH']
    ],
]);

$response = curl_exec($curl);

if (curl_errno($curl)) {
    curl_close($curl);
    exit;
}

curl_close($curl);

$result = json_decode($response, true);

if (empty($result)) {
    exit;
}

/* =========================
   🔐 ENCRYPT FULL JSON
========================= */

$plain_json = json_encode($result);
$gst_json   = encryptData($plain_json); // 🔥 encrypted

/* =========================
   💾 INSERT / UPDATE
========================= */

$stmt = $mysqli->prepare("
    INSERT INTO gst_return_json (merchant_id, application_id, gst_json)
    VALUES (?, ?, ?)
    ON DUPLICATE KEY UPDATE
        merchant_id = VALUES(merchant_id),
        gst_json = VALUES(gst_json),
        updated_at = CURRENT_TIMESTAMP
");

$stmt->bind_param("sss", $merchant_id, $application_id, $gst_json);

$stmt->execute();
$stmt->close();

?>