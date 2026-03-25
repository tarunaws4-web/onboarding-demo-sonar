<?php

include '../db.php';
session_start();

header('Content-Type: application/json');

$mobile = $_POST['mobile'] ?? '';

if (empty($mobile)) {

    echo json_encode([
        "status" => "error",
        "message" => "Mobile number required"
    ]);

    exit;

}

/* Custom OTP for testing */

$otp = "111111";

/* store in session */

$_SESSION['auth2_otp'] = $otp;

/* response */

echo json_encode([
    "status" => "success",
    "otp" => $otp   // testing ke liye visible
]);