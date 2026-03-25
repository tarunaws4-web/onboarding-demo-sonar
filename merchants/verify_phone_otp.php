<?php

session_start();
header('Content-Type: application/json');

$otp = $_POST['otp'] ?? '';

if(!isset($_SESSION['otp_data'])){
    echo json_encode(["status"=>"error","message"=>"Session expired"]);
    exit;
}

$data = $_SESSION['otp_data'];

/* TYPE CHECK */
if($data['type'] !== "phone"){
    echo json_encode(["status"=>"error","message"=>"Invalid OTP type"]);
    exit;
}

/* EXPIRY */
if(time() - $data['time'] > 120){
    unset($_SESSION['otp_data']);
    echo json_encode(["status"=>"error","message"=>"OTP expired"]);
    exit;
}

/* ATTEMPTS */
$_SESSION['otp_data']['attempts']++;

if($_SESSION['otp_data']['attempts'] > 5){
    unset($_SESSION['otp_data']);
    echo json_encode(["status"=>"error","message"=>"Too many attempts"]);
    exit;
}

/* MATCH */
if($otp == $data['otp']){
    unset($_SESSION['otp_data']);
    echo json_encode(["status"=>"success"]);
}else{
    echo json_encode(["status"=>"error","message"=>"Invalid OTP"]);
}