<?php

include '../db.php';
session_start();

include '../auth/kms/kms_config.php';
include '../auth/kms/kms_helper.php';
include '../audit/audit_helper.php';

header('Content-Type: application/json');


$application_id = $_SESSION['admin_update_id'] ?? '';
$admin_email    = $_SESSION['user']['email']   ?? 'unknown';

$businesscategory    = $_POST['businesscategory']    ?? '';
$businesssubcategory = $_POST['businesssubcategory'] ?? '';
$url                 = $_POST['url']                 ?? '';
$appurl1             = $_POST['appurl1']             ?? '';
$appurl2             = $_POST['appurl2']             ?? '';
$otherurl            = $_POST['otherurl']            ?? '';

/* 🔐 encrypt */
$encBC  = encryptData($businesscategory);
$encBSC = encryptData($businesssubcategory);
$encUrl = encryptData($url);
$encA1  = encryptData($appurl1);
$encA2  = encryptData($appurl2);
$encOU  = encryptData($otherurl);

$newFields = [
    'businesscategory'    => $encBC,
    'businesssubcategory' => $encBSC,
    'url'                 => $encUrl,
    'appurl1'             => $encA1,
    'appurl2'             => $encA2,
    'otherurl'            => $encOU,
];

/* 📌 AUDIT — fetch old values */
$oldValues = getOldRowValues($mysqli, 'business_applications', 'id', $application_id, array_keys($newFields));

$query = "UPDATE business_applications
    SET businesscategory=?,
        businesssubcategory=?,
        url=?,
        appurl1=?,
        appurl2=?,
        otherurl=?
    WHERE id=?";

$stmt = $mysqli->prepare($query);

$stmt->bind_param(
    "sssssss",
    $encBC,
    $encBSC,
    $encUrl,
    $encA1,
    $encA2,
    $encOU,
    $application_id
);

if ($stmt->execute()) {

    /* 🔥 LOG */
    logRowChanges($mysqli, 'business_applications', $application_id, $oldValues, $newFields, $admin_email);

    echo json_encode(["status" => "success"]);

} else {
    echo json_encode(["status" => "error", "message" => $stmt->error]);
}
