<?php

session_start();
header('Content-Type: application/json');

$otp = $_POST['otp'] ?? '';

if (!isset($_SESSION['forgot_otp_data'])) {
    echo json_encode([
        "status"=>"error",
        "message"=>"Session expired"
    ]);
    exit;
}

$data = $_SESSION['forgot_otp_data'];

/* ⏱ EXPIRY */
if (time() - $data['time'] > 120) {
    unset($_SESSION['forgot_otp_data']);
    echo json_encode([
        "status"=>"error",
        "message"=>"OTP expired"
    ]);
    exit;
}

/* 🔥 ATTEMPTS */
$_SESSION['forgot_otp_data']['attempts']++;

if ($_SESSION['forgot_otp_data']['attempts'] > 5) {
    unset($_SESSION['forgot_otp_data']);
    echo json_encode([
        "status"=>"error",
        "message"=>"Too many attempts"
    ]);
    exit;
}

/* 🔥 MATCH */
if ($otp == $data['otp']) {

    echo json_encode([
        "status"=>"success"
    ]);

} else {

    echo json_encode([
        "status"=>"error",
        "message"=>"Invalid OTP"
    ]);
}