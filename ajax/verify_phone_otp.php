<?php
// error_reporting(E_ALL);
// ini_set('display_errors', 1);
 include '../db.php';
 
session_start();
header('Content-Type: application/json');

$userOTP = $_POST['otp'] ?? '';
$application_id = $_SESSION['merchant_info']['application_id'] ?? '';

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
    mysqli_query($mysqli, "
        UPDATE business_applications 
        SET phone_verified = 1 
        WHERE id = '$application_id'
    ");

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