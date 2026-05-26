<?php

include '../db.php';

/* 🔥 NEW ADD */
include '../auth/kms/kms_config.php';
include '../auth/kms/kms_helper.php';

session_start();

header('Content-Type: application/json');

$otp = $_POST['otp'] ?? '';
$email = strtolower(trim((string) ($_POST['email'] ?? '')));
$application_id = $_POST['application_id'] ?? '';

$correctOTP = "111111";

if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strpos($email, '+') !== false) {
    echo json_encode([
        "status" => "error",
        "message" => strpos($email, '+') !== false
            ? "Email address cannot contain +"
            : "Invalid email format"
    ]);
    exit;
}

if ($otp === $correctOTP) {

    /* 🔐 ENCRYPT EMAIL (KMS) */
    $email = encryptData($email);

    $stmt = $mysqli->prepare("UPDATE business_applications SET personalemailadn=? WHERE id=?");

    $stmt->bind_param("ss", $email, $application_id);

    $stmt->execute();

    echo json_encode([
        "status" => "success"
    ]);

} else {

    echo json_encode([
        "status" => "error",
        "message" => "Invalid OTP"
    ]);

}
