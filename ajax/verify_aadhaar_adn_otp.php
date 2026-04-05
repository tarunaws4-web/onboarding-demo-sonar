<?php

include '../db.php';

/* 🔥 NEW ADD */
include '../auth/kms/kms_config.php';
include '../auth/kms/kms_helper.php';

session_start();

ob_clean();
header('Content-Type: application/json');

/* ❌ OLD ENCRYPT FUNCTION REMOVED */
/*
function encryptData($data) {
    if ($data === null || $data === '') return $data;

    $key = hash('sha256', SECRET_KEY);
    $iv = substr(hash('sha256', SECRET_IV), 0, 16);

    $encrypted = openssl_encrypt($data, "AES-256-CBC", $key, 0, $iv);

    return base64_encode($encrypted);
}
*/

$response = ["status" => "error"];

try {

    $otp = $_POST['otp'] ?? '';
    $aadhaar = $_POST['aadhaar'] ?? '';
    $application_id = $_SESSION['merchant_info']['application_id'] ?? '';

    $correctOTP = "111111";

    if ($otp === $correctOTP) {

        // 🔥 OPTIONAL VALIDATION (12 digit aadhaar)
        if (!preg_match('/^[0-9]{12}$/', $aadhaar)) {
            echo json_encode([
                "status" => "error",
                "message" => "Invalid Aadhaar"
            ]);
            exit;
        }

        // 🔐 ENCRYPT (KMS)
        $aadhaarEncrypted = encryptData($aadhaar);

        $stmt = $mysqli->prepare("UPDATE business_applications SET aadhaarnumberadn=? WHERE id=?");
        $stmt->bind_param("ss", $aadhaarEncrypted, $application_id);

        if ($stmt->execute()) {
            $response = ["status" => "success"];
        } else {
            $response = ["status" => "error", "message" => $stmt->error];
        }

    } else {
        $response = ["status" => "error", "message" => "Invalid OTP"];
    }

} catch (Exception $e) {
    $response = ["status" => "error", "message" => $e->getMessage()];
}

echo json_encode($response);
exit;