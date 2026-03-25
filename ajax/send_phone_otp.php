<?php
session_start();
header('Content-Type: application/json');

$phone = $_POST['phone'] ?? '';
if(!$phone){
    echo json_encode(["status"=>"error"]);
    exit;
}

$otp = rand(100000,999999);

$_SESSION['otp_data'] = [
    "type" => "phone",
    "value" => $phone,
    "otp" => $otp,
    "time" => time(),
    "attempts" => 0
];

// 🔥 FAST2SMS
$data = [
    "variables_values" => $otp,
    "route" => "dlt",
    "sender_id" => "iMONEY",
    "message" => 211464,
    "numbers" => $phone
];

include("../merchants/fast2sms.php");

echo json_encode(["status"=>"success"]);