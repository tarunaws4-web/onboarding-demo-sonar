<?php

session_start();

$phone = $_POST['phone'];

$otp = rand(100000,999999);

$data = [
    "variables_values" => $otp,
    "route" => "dlt",
    "sender_id" => "iMONEY",
    "message" => 211466,
    "numbers" => $phone
];

include("fast2sms.php");

$result = json_decode($response,true);

/* FAST2SMS SUCCESS CHECK */

if(isset($result['return']) && $result['return'] === true){

    $_SESSION['otp_data'] = [
    "type" => "phone",
    "otp" => $otp,
    "value" => $phone,
    "time" => time(),
    "attempts" => 0
];

    
    echo json_encode([
        "status" => "success",
        "message" => "SMS sent successfully"
    ]);

}else{

    echo json_encode([
        
        "status" => "error",
        "message" => "OTP failed to send"
    ]);

}