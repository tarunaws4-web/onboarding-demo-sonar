<?php

include '../db.php';
include '../auth/kms/kms_config.php';
include '../auth/kms/kms_helper.php';

session_start();

header('Content-Type: application/json');

$application_id = $_SESSION['merchant_info']['application_id'] ?? '';

// 🔐 only one value
$gst_verified = encryptData("verified");

// update only this column
$query = "UPDATE business_applications 
SET gst_verified=? 
WHERE id=?";

$stmt = $mysqli->prepare($query);

$stmt->bind_param("ss", $gst_verified, $application_id);

if ($stmt->execute()) {
    echo json_encode(["status" => "success"]);
} else {
    echo json_encode(["status" => "error", "message" => $stmt->error]);
}