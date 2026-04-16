<?php

session_start();
// error_reporting(E_ALL);
// ini_set('display_errors', 1);

header("Content-Type: application/json");

include '../../auth/kms/kms_config.php';
include '../../auth/kms/kms_helper.php';

/* 🔥 TEMP DATA (NO DB) */
$name = "iMoneyPG";
$mobile = "9999999999";

/* 🔥 REQUEST */
$payload = json_encode([
    "customer_identifier" => $mobile,
    "customer_name" => $name,
    "template_name" => "DIGILOCKER_AADHAAR_PAN_Clone",
    "notify_customer" => false,
    "reference_id" => "ref-" . time(),
    "transaction_id" => "txn-" . time(),
    "expire_in_days" => 1,
    "generate_access_token" => true,
    "generate_deeplink_info" => true
]);

$curl = curl_init();

curl_setopt_array($curl, [
    CURLOPT_URL => 'https://ext.digio.in:444/client/kyc/v2/request/with_template',
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => $payload,
    CURLOPT_HTTPHEADER => [
        'accept: application/json',
        'content-type: application/json',
        'Authorization: Basic ' . $_ENV['DIGIO_AUTH']
    ]
]);

$response = curl_exec($curl);

if (curl_errno($curl)) {
    echo json_encode([
        "status" => "error",
        "message" => "Digio connection failed"
    ]);
    exit;
}

curl_close($curl);

$data = json_decode($response, true);

/* 🔥 VALIDATION */
if (!isset($data['id']) || !isset($data['access_token']['id'])) {

    echo json_encode([
        "status" => "error",
        "message" => "Invalid Digio response",
        "debug" => $data
    ]);
    exit;
}

$request_id = $data['id'];
$token_id   = $data['access_token']['id'];

/* 🔥 CALLBACK */
// $redirect_url = urlencode("http://localhost/uat-onboarding/ajax/kyc/callback2.php");
$redirect_url = urlencode("https://uatonboarding.imoneypg.com/ajax/kyc/callback2.php");

/* 🔥 FINAL URL */
$digioUrl = "https://ext.digio.in/#/gateway/login/$request_id/v1/$mobile?token_id=$token_id&redirect_url=$redirect_url";

echo json_encode([
    "status" => "success",
    "url" => $digioUrl
]);