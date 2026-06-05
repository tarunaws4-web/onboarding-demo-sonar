<?php

header('Content-Type: application/json');
session_start();

include "../db.php";
include '../auth/kms/kms_config.php';
include '../auth/kms/kms_helper.php';
include '../audit/audit_helper.php';


$application_id = $_SESSION['admin_update_id'] ?? '';
$admin_email    = $_SESSION['user']['email']   ?? 'unknown';
$pan            = strtoupper(trim($_POST['pan'] ?? ''));

if (empty($application_id) || empty($pan)) {
    echo json_encode([
        "status"  => "error",
        "message" => "Missing parameters"
    ]);
    exit;
}

/* FORMAT VALIDATION */
if (!preg_match('/^[A-Z]{5}[0-9]{4}[A-Z]{1}$/', $pan)) {
    echo json_encode(["status" => "error", "message" => "Invalid PAN format"]);
    exit;
}

if ($pan[3] === 'P') {
    echo json_encode(["status" => "error", "message" => "Personal PAN not allowed"]);
    exit;
}

/* RE-FETCH SAFETY via Digio */
$payload = json_encode([
    "id_no"             => $pan,
    "name"              => "",
    "dob"               => "",
    "unique_request_id" => "confirm_" . $application_id . "_" . time(),
    "is_advanced"       => false,
    "listing_type"      => "LIST_ONLY"
]);

$curl = curl_init();
curl_setopt_array($curl, [
    CURLOPT_URL            => 'https://ext.digio.in:444/v3/client/kyc/fetch_id_data/PAN',
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CUSTOMREQUEST  => 'POST',
    CURLOPT_POSTFIELDS     => $payload,
    CURLOPT_TIMEOUT        => 20,
    CURLOPT_HTTPHEADER     => [
        'accept: application/json',
        'content-type: application/json',
        'Authorization: Basic ' . $_ENV['DIGIO_AUTH']
    ],
]);

$response = curl_exec($curl);

if (curl_errno($curl)) {
    echo json_encode(["status" => "error", "message" => "Verification failed. Try again."]);
    exit;
}
curl_close($curl);

$result = json_decode($response, true);

/* ── ROBUST STATUS PARSE — status may be nested and valued
   "VALID" / "EXISTING AND VALID" / verified:true (Digio variants). */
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

if (!$isValid) {
    error_log('[admin save_business_pan] confirmation failed. status="' . $statusRaw . '" raw=' . substr((string)$response, 0, 500));
    echo json_encode(["status" => "error", "message" => "PAN not valid at confirmation" . ($statusRaw !== '' ? " (status: $statusRaw)" : "")]);
    exit;
}

$fullName = trim((string)(
    $rd['full_name'] ?? $result['full_name'] ?? $rd['name'] ?? $result['name'] ?? ''
));
$statusToStore = $statusRaw !== '' ? $statusRaw : 'VALID';

/* ENCRYPT */
$encPan    = encryptData($pan);
$encStatus = encryptData($statusToStore);
$encName   = encryptData($fullName);

/* 📌 AUDIT — fetch old values BEFORE update */
$newFields = [
    'pan'               => $encPan,
    'pan_status'        => $encStatus,
    'business_pan_name' => $encName,
    'pan_confirmation'  => 'verified',
];
$oldValues = getOldRowValues($mysqli, 'business_applications', 'id', $application_id, array_keys($newFields));

/* DB UPDATE (prepared) */
$stmt = $mysqli->prepare("
    UPDATE business_applications
    SET pan=?, pan_status=?, business_pan_name=?, pan_confirmation=?, pan_verified_at=NOW()
    WHERE id=?
");
$confirmed = 'verified';
$stmt->bind_param("sssss", $encPan, $encStatus, $encName, $confirmed, $application_id);

if (!$stmt->execute()) {
    echo json_encode(["status" => "error", "message" => "Database error"]);
    exit;
}

/* 🔥 LOG changes */
logRowChanges($mysqli, 'business_applications', $application_id, $oldValues, $newFields, $admin_email);

/* LEGACY LOG file */
@file_put_contents(
    "../logs/pan_confirm.log",
    date("Y-m-d H:i:s") . " | APP_ID: $application_id | PAN VERIFIED\n",
    FILE_APPEND
);

echo json_encode(["status" => "success"]);
