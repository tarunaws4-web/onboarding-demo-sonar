<?php

session_start();

include '../db.php';
include '../auth/kms/kms_config.php';
include '../auth/kms/kms_helper.php';
include '../audit/audit_helper.php';


$gstin          = $_POST['gstin']            ?? '';
$application_id = $_SESSION['admin_update_id'] ?? '';
$merchant_id    = $_POST['merchant_id']      ?? null;
$admin_email    = $_SESSION['user']['email'] ?? 'unknown';

if (empty($gstin) || empty($application_id)) {
    exit;
}

/* DIGIO ADVANCED */
$payload = json_encode([
    "id_no"             => $gstin,
    "unique_request_id" => "gst-adv-" . time(),
    "is_advanced"       => true
]);

$curl = curl_init();
curl_setopt_array($curl, [
    CURLOPT_URL            => 'https://ext.digio.in:444/v3/client/kyc/fetch_id_data/GST_ADVANCED',
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CUSTOMREQUEST  => 'POST',
    CURLOPT_POSTFIELDS     => $payload,
    CURLOPT_HTTPHEADER     => [
        'accept: application/json',
        'content-type: application/json',
        'Authorization: Basic ' . $_ENV['DIGIO_AUTH']
    ],
]);

$response = curl_exec($curl);
if (curl_errno($curl)) { curl_close($curl); exit; }
curl_close($curl);

$result = json_decode($response, true);
if (empty($result)) exit;

/* 🔐 encrypt full JSON */
$plain_json = json_encode($result);
$gst_json   = encryptData($plain_json);

/* 📌 AUDIT — fetch old gst_json */
$oldStmt = $mysqli->prepare("SELECT gst_json FROM gst_return_json WHERE application_id=? LIMIT 1");
$oldStmt->bind_param("s", $application_id);
$oldStmt->execute();
$oldRow = $oldStmt->get_result()->fetch_assoc();
$oldStmt->close();

$oldJson = $oldRow['gst_json'] ?? null;

/* INSERT / UPDATE */
$stmt = $mysqli->prepare("
    INSERT INTO gst_return_json (merchant_id, application_id, gst_json)
    VALUES (?, ?, ?)
    ON DUPLICATE KEY UPDATE
        merchant_id = VALUES(merchant_id),
        gst_json    = VALUES(gst_json),
        updated_at  = CURRENT_TIMESTAMP
");

$stmt->bind_param("sss", $merchant_id, $application_id, $gst_json);
$stmt->execute();
$stmt->close();

/* 🔥 LOG (just record the action — payload too big to log values) */
$action = $oldJson === null ? 'INSERT' : 'UPDATE';
createAuditLog(
    $mysqli,
    $application_id,
    $admin_email,
    $action,
    'gst_return_json',
    'gst_json',
    $oldJson === null ? '' : '[previous GST returns]',
    '[updated GST returns from Digio]'
);
