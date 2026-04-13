<?php

include '../db.php';

/* 🔥 NEW ADD */
include '../auth/kms/kms_config.php';
include '../auth/kms/kms_helper.php';

session_start();

header('Content-Type: application/json');

/* ❌ OLD ENCRYPT FUNCTION REMOVED */
/*
function encryptData($data) {
    if ($data === null || $data === '') return $data;

    $key = hash('sha256', SECRET_KEY);
    $iv = substr(hash('sha256', SECRET_IV), 0, 16);

    return base64_encode(openssl_encrypt($data, "AES-256-CBC", $key, 0, $iv));
}
*/

$otp = $_POST['otp'] ?? '';
$mobile = $_POST['mobile'] ?? '';
$application_id = $_SESSION['admin_update_id'] ?? '';

/* static OTP for testing */
$correctOTP = "111111";

if ($otp === $correctOTP) {

    /* 🔐 ENCRYPT MOBILE (KMS) */
    $mobile = encryptData($mobile);

    // save mobile in DB
    $stmt = $mysqli->prepare("UPDATE business_applications SET numberadn=? WHERE id=?");

    if (!$stmt) {
        echo json_encode([
            "status" => "error",
            "message" => $mysqli->error
        ]);
        exit;
    }

    $stmt->bind_param("ss", $mobile, $application_id);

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

} else {

    echo json_encode([
        "status" => "error",
        "message" => "Invalid OTP"
    ]);

}