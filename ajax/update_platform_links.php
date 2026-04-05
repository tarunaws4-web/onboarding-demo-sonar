<?php

include '../db.php';
include '../auth/kms/kms_config.php';
include '../auth/kms/kms_helper.php';

session_start();

header('Content-Type: application/json');

/* 🔍 CHECK INPUT */
if (!isset($_POST['application_id'])) {
    echo json_encode([
        "status" => "error",
        "message" => "Application ID missing"
    ]);
    exit;
}

$id = $_SESSION['merchant_info']['application_id'];

$url      = $_POST['url'] ?? null;
$appurl1  = $_POST['appurl1'] ?? null;
$appurl2  = $_POST['appurl2'] ?? null;
$otherurl = $_POST['otherurl'] ?? null;

/* 🔐 ENCRYPT ALL FIELDS (KMS) */
$url      = encryptData($url);
$appurl1  = encryptData($appurl1);
$appurl2  = encryptData($appurl2);
$otherurl = encryptData($otherurl);

/* 💾 UPDATE */
$stmt = $mysqli->prepare("
    UPDATE business_applications
    SET
        url=?,
        appurl1=?,
        appurl2=?,
        otherurl=?
    WHERE id=?
");

$stmt->bind_param(
    "sssss",
    $url,
    $appurl1,
    $appurl2,
    $otherurl,
    $id
);

if ($stmt->execute()) {
    echo json_encode([
        "status" => "success"
    ]);
} else {
    echo json_encode([
        "status" => "error",
        "message" => $stmt->error
    ]);
}