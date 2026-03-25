<?php
session_start();
header('Content-Type: application/json');

$userOTP = $_POST['otp'] ?? '';

if(!isset($_SESSION['otp_data'])){
    echo json_encode([
        "status"=>"error",
        "message"=>"Session expired. Please request OTP again."
    ]);
    exit;
}

$session = $_SESSION['otp_data'];

/* 🔥 EXPIRE CHECK (5 min) */
if(time() - $session['time'] > 300){
    unset($_SESSION['otp_data']);
    echo json_encode([
        "status"=>"error",
        "message"=>"OTP expired"
    ]);
    exit;
}

/* 🔥 ATTEMPTS LIMIT */
if($session['attempts'] >= 3){
    unset($_SESSION['otp_data']);
    echo json_encode([
        "status"=>"error",
        "message"=>"Too many attempts"
    ]);
    exit;
}

/* 🔥 VERIFY */
if($userOTP == $session['otp']){

    unset($_SESSION['otp_data']); // clear after success

    echo json_encode([
        "status"=>"success"
    ]);

}else{

    $_SESSION['otp_data']['attempts']++;

    echo json_encode([
        "status"=>"error",
        "message"=>"Invalid OTP"
    ]);
}