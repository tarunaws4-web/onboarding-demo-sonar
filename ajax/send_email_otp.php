<?php
include "../db.php";

session_start();
header('Content-Type: application/json');

$email = $_POST['email'] ?? '';

if(!$email){
    echo json_encode([
        "status"=>"error",
        "message"=>"Email required"
    ]);
    exit;
}

/* 🔥 GENERATE OTP */
$otp = rand(100000,999999);

/* 🔥 STORE SESSION */
$_SESSION['otp_data'] = [
    "type" => "email",
    "value" => $email,
    "otp" => $otp,
    "time" => time(),
    "attempts" => 0
];

/* 🔥 ZEPTOMAIL */
$curl = curl_init();

$data = [
    "template_key" => "2518b.488826b58f8c458a.k1.6350ab91-2390-11f1-98e2-ae9c7e0b6a9f.19d0619ccc9",
    "from" => [
        "address"=>"no-reply@imoneypg.com",
        "name"=>"iMoneyPG"
    ],
    "to" => [[
        "email_address" => [
            "address"=>$email
        ]
    ]],
    "merge_info" => [
        "OTP" => $otp
    ]
];

include("../merchants/curl_mail_zepto.php");

/* 🔥 CURL ERROR CHECK */
if(curl_errno($curl)){
    echo json_encode([
        "status"=>"error",
        "message"=>"Mail server error"
    ]);
    exit;
}

curl_close($curl);

/* 🔥 RESPONSE CHECK */
$result = json_decode($response, true);

/*
Zepto success code usually:
EM_104 (accepted)
*/

if(isset($result['data'][0]['code']) && $result['data'][0]['code'] == "EM_104"){

    echo json_encode([
        "status"=>"success",
        "message"=>"OTP sent successfully"
    ]);

}else{

    echo json_encode([
        "status"=>"error",
        "message"=>"Failed to send OTP",
        "debug"=>$result   // remove in production
    ]);

}
?>