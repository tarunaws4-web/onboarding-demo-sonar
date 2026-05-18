<?php

include '../db.php';
include '../auth/kms/kms_config.php';
include '../auth/kms/kms_helper.php';
include '../audit/audit_helper.php';

session_start();

header('Content-Type: application/json');


if (!isset($_POST['application_id'])) {
    echo json_encode([
        "status"  => "error",
        "message" => "Application ID missing"
    ]);
    exit;
}

$id          = $_SESSION['admin_update_id'] ?? '';
$admin_email = $_SESSION['user']['email']   ?? 'unknown';

$url      = $_POST['url']      ?? null;
$appurl1  = $_POST['appurl1']  ?? null;
$appurl2  = $_POST['appurl2']  ?? null;
$otherurl = $_POST['otherurl'] ?? null;

/* 🔐 encrypt */
$encUrl = encryptData($url);
$encA1  = encryptData($appurl1);
$encA2  = encryptData($appurl2);
$encOU  = encryptData($otherurl);

$newFields = [
    'url'      => $encUrl,
    'appurl1'  => $encA1,
    'appurl2'  => $encA2,
    'otherurl' => $encOU,
];

/* 📌 AUDIT — fetch old values */
$oldValues = getOldRowValues($mysqli, 'business_applications', 'id', $id, array_keys($newFields));

$stmt = $mysqli->prepare("
    UPDATE business_applications
    SET url=?, appurl1=?, appurl2=?, otherurl=?
    WHERE id=?
");

$stmt->bind_param("sssss", $encUrl, $encA1, $encA2, $encOU, $id);

if ($stmt->execute()) {

    /* 🔥 LOG */
    logRowChanges($mysqli, 'business_applications', $id, $oldValues, $newFields, $admin_email);

    echo json_encode(["status" => "success"]);

} else {
    echo json_encode(["status" => "error", "message" => $stmt->error]);
}
