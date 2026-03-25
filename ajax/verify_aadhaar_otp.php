<?php

include '../db.php';
session_start();

header('Content-Type: application/json');

$otp = trim($_POST['otp'] ?? '');

$correctOTP = "111111";

if($otp === $correctOTP){

    echo json_encode([
        "status" => "success"
    ]);

} else {

    echo json_encode([
        "status" => "error",
        "message" => "Invalid OTP"
    ]);

}

exit;