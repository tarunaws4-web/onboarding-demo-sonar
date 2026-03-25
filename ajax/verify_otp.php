<?php
session_start();
header('Content-Type: application/json');

$otp = $_POST['otp'] ?? '';

if(!isset($_SESSION['otp_data'])){
    echo json_encode(["status"=>"error","message"=>"Session expired"]);
    exit;
}

$data = $_SESSION['otp_data'];

// ❌ type mismatch
if($data['type'] !== "email"){
    echo json_encode(["status"=>"error"]);
    exit;
}

// ⏱ expiry (5 min)
if(time() - $data['time'] > 300){
    unset($_SESSION['otp_data']);
    echo json_encode(["status"=>"error","message"=>"OTP expired"]);
    exit;
}

// 🔁 attempts
$_SESSION['otp_data']['attempts']++;

if($_SESSION['otp_data']['attempts'] > 5){
    unset($_SESSION['otp_data']);
    echo json_encode(["status"=>"error","message"=>"Too many attempts"]);
    exit;
}

// ✅ match
if($otp == $data['otp']){

    $_SESSION['email_verified'] = true;
    unset($_SESSION['otp_data']);

    echo json_encode(["status"=>"success"]);
}else{
    echo json_encode(["status"=>"error","message"=>"Invalid OTP"]);
}