<?php
session_start();
header('Content-Type: application/json');

$aadhaar = $_POST['aadhaar'] ?? '';

if (!$aadhaar) {
    echo json_encode(["status" => "error", "message" => "Aadhaar required"]);
    exit;
}

/* DEMO OTP */
$otp = random_int(100000, 999999);

/* STORE SESSION */
$_SESSION['aadhaar_otp'] = [
    "aadhaar" => $aadhaar,
    "otp" => $otp,
    "time" => time(),
    "attempts" => 0
];

/* ⚠️ REAL API NAHI → demo */
echo json_encode([
    "status" => "success",
    "otp" => $otp // ❌ remove in production
]);