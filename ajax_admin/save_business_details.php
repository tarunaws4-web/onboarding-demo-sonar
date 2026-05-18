<?php

session_start();

include '../db.php';
include '../auth/kms/kms_config.php';
include '../auth/kms/kms_helper.php';
include '../audit/audit_helper.php';

header('Content-Type: application/json');


$application_id = $_SESSION['admin_update_id'] ?? '';
$admin_email    = $_SESSION['user']['email']   ?? 'unknown';

$businessname = $_POST['businessname'] ?? '';
$gststatus    = $_POST['gststatus']    ?? '';
$doi          = $_POST['doi']          ?? '';

/* 🔐 encrypt */
$encBN = encryptData($businessname);
$encGS = encryptData($gststatus);
$encDI = encryptData($doi);

$newFields = [
    'businessname' => $encBN,
    'gststatus'    => $encGS,
    'doi'          => $encDI,
];

/* 📌 AUDIT — fetch old values */
$oldValues = getOldRowValues($mysqli, 'business_applications', 'id', $application_id, array_keys($newFields));

$query = "UPDATE business_applications SET businessname=?, gststatus=?, doi=? WHERE id=?";
$stmt  = $mysqli->prepare($query);
$stmt->bind_param("ssss", $encBN, $encGS, $encDI, $application_id);

if ($stmt->execute()) {

    /* 🔥 LOG */
    logRowChanges($mysqli, 'business_applications', $application_id, $oldValues, $newFields, $admin_email);

    echo json_encode(["status" => "success"]);

} else {
    echo json_encode(["status" => "error", "message" => $stmt->error]);
}
