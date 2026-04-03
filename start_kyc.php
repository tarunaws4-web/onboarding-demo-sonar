<?php
session_start();

/* TEST DATA (baad me session se le lena) */
$name = "Suraj Pandey";
$mobile = "9999999999";

/* 🔥 CREATE REQUEST */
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
        'Authorization: Basic QUNLMjYwMzIzMTgyNjA2NzYxS1FEQjdUWU9NVklLUUM6SjlOVkc4UUxBMU5CNEI1WlFQRDhPTk1PTVFJUktSOTY'
    ]
]);

$response = curl_exec($curl);
curl_close($curl);

$data = json_decode($response, true);

/* DEBUG */
echo "<pre>";
print_r($data);

/* IMPORTANT VALUES */
$request_id = $data['id'];
$token_id   = $data['access_token']['id'];

/* 🔁 REDIRECT */
$redirect_url = urlencode("http://localhost/uat-onboarding/callback.php");

$digioUrl = "https://ext.digio.in/#/gateway/login/$request_id/v1/$mobile?token_id=$token_id&redirect_url=$redirect_url";

/* AUTO REDIRECT */
header("Location: $digioUrl");
exit;