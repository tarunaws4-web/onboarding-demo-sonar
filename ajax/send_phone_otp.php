<?php

include '../db.php';
include '../auth/kms/kms_config.php';
session_start();
header('Content-Type: application/json');

$phone = $_POST['phone'] ?? '';
$application_id = $_SESSION['merchant_info']['application_id'] ?? '';


if(!$phone){
    echo json_encode(["status"=>"error"]);
    exit;
}

$phoneHash = hash_hmac('sha256', $phone, $_ENV['AWS_KMS_KEY_ID']);

$checkQuery1 = "
SELECT id FROM business_applications 
WHERE 
(
    id = ?
    AND numberadn_hash = ?
)
OR
(
    id != ?
    AND (
        number_hash = ?
    OR  numberadn_hash = ?
    )
)
";

$stmt1 = $mysqli->prepare($checkQuery1);

$stmt1->bind_param(
    "sssss",
    $application_id,
    $phoneHash,
    $application_id,
    $phoneHash,
    $phoneHash
);

$stmt1->execute();
$stmt1->store_result();

if ($stmt1->num_rows > 0) {
    echo json_encode([
        "status"=>"error",
        "message"=>"Suspicious activity detected. Please contact support."
    ]);
    exit;
}

$stmt1->close();


// duplication from mechant_info table

$checkQuery2 = "
SELECT merchant_id FROM merchant_info 
WHERE 
    application_id != ?
    AND phone_hash = ?
";

$stmt2 = $mysqli->prepare($checkQuery2);

$stmt2->bind_param(
    "ss",
    $application_id,
    $phoneHash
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

$otp = random_int(100000, 999999);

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