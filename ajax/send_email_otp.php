<?php
// error_reporting(E_ALL);
// ini_set('display_errors', 1);

// function debug($msg){
//     echo json_encode([
//         "status" => "debug",
//         "message" => $msg
//     ]);
//     exit;
// }

include "../db.php";
include '../auth/kms/kms_config.php';

session_start();
header('Content-Type: application/json');

// $email = strtolower(trim($_POST['email'] ?? ''));
$email = $_POST['email'] ?? '';
// echo $email;
$application_id = $_SESSION['merchant_info']['application_id'] ?? '';

// if(empty($application_id)){
//     debug("Session missing or expired");
// }

// if(!$email){
//     echo json_encode([
//         "status"=>"error",
//         "message"=>"Email required"
//     ]);
//     exit;
// }

$email = strtolower(trim($email));

if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strpos($email, '+') !== false) {
    echo json_encode([
        "status" => "error",
        "message" => strpos($email, '+') !== false
            ? "Email address cannot contain +"
            : "Invalid email format"
    ]);
    exit;
}

$emailHash = hash_hmac('sha256', $email, $_ENV['AWS_KMS_KEY_ID']);
// echo "3";
// echo $_ENV['AWS_KMS_KEY_ID'];

$checkQuery1 = "
SELECT id FROM business_applications 
WHERE 
(
    id = ?
    AND personalemailadn_hash = ?
)
OR
(
    id != ?
    AND (
        personalemail_hash = ?
        OR personalemailadn_hash = ?
    )
)
";

$stmt1 = $mysqli->prepare($checkQuery1);
// echo "4";
if(!$stmt1){
    echo "❌ PREPARE ERROR: " . $mysqli->error;
    exit;
}

$stmt1->bind_param(
    "sssss",
    $application_id,
    $emailHash,
    $application_id,
    $emailHash,
    $emailHash
);

$stmt1->execute();

// if(!$stmt1->execute()){
//     debug("DB execute error: " . $stmt1->error);
// }

$stmt1->store_result();

if ($stmt1->num_rows > 0) {
    echo json_encode([
        "status"=>"error",
        "message"=>"Suspicious activity detected. Please contact support."
    ]);
    exit;
}

$stmt1->close();

// echo "1";

// duplication from mechant_info table

$checkQuery2 = "
SELECT merchant_id FROM merchant_info 
WHERE 
    application_id != ?
    AND email_hash = ?
";

$stmt2 = $mysqli->prepare($checkQuery2);

$stmt2->bind_param(
    "ss",
    $application_id,
    $emailHash
);

$stmt2->execute();
$stmt2->store_result();

if ($stmt2->num_rows > 0) {
    echo json_encode([
        "status"=>"error",
        "message"=>"Suspicious activity detected. Please contact support."
    ]);
    exit;
}

$stmt2->close();

// echo "2";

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

    /* 🔥 SECURITY: don't leak Zepto API response to client */
    error_log("Email OTP send failed: " . json_encode($result));

    echo json_encode([
        "status"=>"error",
        "message"=>"Failed to send OTP"
    ]);

}
?>
