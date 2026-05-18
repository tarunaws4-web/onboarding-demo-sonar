<?php

include '../db.php';
include '../auth/kms/kms_config.php';
include '../auth/kms/kms_helper.php';
include '../audit/audit_helper.php';

session_start();

header('Content-Type: application/json');


$application_id = $_SESSION['admin_update_id'] ?? '';
$admin_email    = $_SESSION['user']['email']   ?? 'unknown';

if (empty($application_id)) {
    echo json_encode(["success" => false, "message" => "Unauthorized"]);
    exit;
}

$data = json_decode(file_get_contents("php://input"), true);

if (!$data) {
    echo json_encode(["success" => false, "message" => "Invalid data"]);
    exit;
}

/* helper */
function enc($val) {
    return !empty($val) ? encryptData(trim($val)) : null;
}

$rawMap = [
    'status'                => enc($data['status']                ?? ''),
    'coment'                => enc($data['coment']                ?? ''),
    'kycverification'       => enc($data['kycverification']       ?? ''),
    'kyccomment'            => enc($data['kyccomment']            ?? ''),
    'documentsverification' => enc($data['documentsverification'] ?? ''),
    'documentscomment'      => enc($data['documentscomment']      ?? ''),
    'bankverification'      => enc($data['bankverification']      ?? ''),
    'bankcomment'           => enc($data['bankcomment']           ?? ''),
];

/* keep only non-null fields */
$newFields = array_filter($rawMap, function ($v) { return !is_null($v); });

if (empty($newFields)) {
    echo json_encode(["success" => false, "message" => "No data to update"]);
    exit;
}

/* 📌 AUDIT — fetch old values */
$oldValues = getOldRowValues($mysqli, 'business_applications', 'id', $application_id, array_keys($newFields));

/* build query */
$setParts = [];
$params   = [];
$types    = "";
foreach ($newFields as $col => $val) {
    $setParts[] = "`$col`=?";
    $params[]   = $val;
    $types     .= "s";
}
$params[] = $application_id;
$types   .= "s";

$query = "UPDATE business_applications SET " . implode(", ", $setParts) . " WHERE id=?";
$stmt  = $mysqli->prepare($query);

if (!$stmt) {
    echo json_encode(["success" => false, "message" => $mysqli->error]);
    exit;
}

$stmt->bind_param($types, ...$params);

if ($stmt->execute()) {

    /* 🔥 LOG */
    logRowChanges($mysqli, 'business_applications', $application_id, $oldValues, $newFields, $admin_email);

    echo json_encode([
        "success" => true,
        "message" => "Application Updated Successfully"
    ]);

} else {
    echo json_encode([
        "success" => false,
        "message" => $stmt->error
    ]);
}

$stmt->close();
