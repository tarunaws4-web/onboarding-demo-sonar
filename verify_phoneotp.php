<?php

ob_start();

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

session_start();

if (!isset($_SESSION['user']) || !is_array($_SESSION['user'])) {
	header("Location: admin_login.php");
	exit;
}





require_once 'db.php';

include 'auth/kms/kms_config.php';
include 'auth/kms/kms_helper.php';

/* =====================================================
   TEST DATA
===================================================== */

$application_id = "IMONEY86184";

$name     = "RAMU";
$email    = "whitestone721240@gmail.com";
$phone    = "9899743624";
$password = "MandeepSingh@1234"; 

$tech_business = "APPAREWL FASHION HOUSE PRIVATE LIMITED";
$tech_gst      = "07AAWCA9853C2Z6";

/* =====================================================
   COMMON HELPERS
===================================================== */

function encryptFullPayload($payload)
{
    global $kmsClient, $KMS_KEY_ID;

    $jsonPayload = json_encode(
        $payload,
        JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
    );

    $result = $kmsClient->generateDataKey([
        'KeyId'   => $KMS_KEY_ID,
        'KeySpec' => 'AES_256'
    ]);

    $plainKey     = $result['Plaintext'];
    $encryptedKey = $result['CiphertextBlob'];

    $iv  = random_bytes(12);
    $tag = '';

    $ciphertext = openssl_encrypt(
        $jsonPayload,
        'aes-256-gcm',
        $plainKey,
        OPENSSL_RAW_DATA,
        $iv,
        $tag
    );

    return base64_encode(json_encode([
        'ciphertext' => base64_encode($ciphertext),
        'iv'         => base64_encode($iv),
        'tag'        => base64_encode($tag),
        'key'        => base64_encode($encryptedKey)
    ]));
}

function callApi($url, $payload)
{
    $encryptedPayload = encryptFullPayload($payload);

    $apiBody = [
        "encrypted_data" => $encryptedPayload
    ];

    $curl = curl_init();

    curl_setopt_array($curl, [

        CURLOPT_URL => $url,

        CURLOPT_RETURNTRANSFER => true,

        CURLOPT_POST => true,

        CURLOPT_POSTFIELDS => json_encode($apiBody),

        CURLOPT_HTTPHEADER => [

            'Content-Type: application/json',
            'Accept: application/json'

        ],

        CURLOPT_HEADER => true,
        CURLOPT_VERBOSE => true,
        CURLOPT_TIMEOUT => 30
    ]);

    $response = curl_exec($curl);

    $error = curl_error($curl);
    $errno = curl_errno($curl);
    $info  = curl_getinfo($curl);

    $headerSize = $info['header_size'];

    $headers = substr($response, 0, $headerSize);
    $body    = substr($response, $headerSize);

    curl_close($curl);

    return [
        'payload' => $payload,
        'api_body' => $apiBody,
        'url' => $url,
        'http_code' => $info['http_code'],
        'curl_error' => $error,
        'curl_errno' => $errno,
        'response_headers' => $headers,
        'response_body' => $body,
        'curl_info' => $info,
        'decoded' => json_decode($body, true)
    ];
}

/* =====================================================
   NAME SPLIT
===================================================== */

$parts = preg_split('/\s+/', trim($name), 2);

$first_name = $parts[0] ?? '';
$last_name  = $parts[1] ?? '';

if ($last_name === '') {
    $last_name = $first_name;
}

/* =====================================================
   STEP 1 - AUTH USER CREATE
===================================================== */

$userPayload = [

    "email"       => $email,
    "first_name"  => $first_name,
    "last_name"   => $last_name,
    "contact_no"  => $phone,
    "password"    => $password,
    "user_type"   => "merchant"
];

$userResult = callApi(
    $_ENV['IMONEYPG_CALLBACK_URL'],
    $userPayload
);

/* =====================================================
   SHOW USER RESPONSE
===================================================== */

echo "<h1>STEP 1 - USER CREATE</h1>";
echo "<pre>";
print_r($userResult);
echo "</pre>";

/* =====================================================
   STEP 2 - MERCHANT CREATE
===================================================== */

$merchantPayload = [

    "emp_id"        => $application_id,
    "email"         => $email,
    "first_name"    => $first_name,
    "last_name"     => $last_name,
    "contact_no"    => $phone,
    "password"      => $password,
    "user_type"     => "merchant",

    "business_name" => $tech_business,
    "mpin"          => "1234",
    "gst_no"        => $tech_gst,

    "is_prepaid"    => false,

    "service_slugs" => [
        9819,
        7314
    ]
];

$merchantResult = callApi(
    $_ENV['IMONEYPG_MERCHANT_CREATE'],
    $merchantPayload
);

/* =====================================================
   SHOW MERCHANT RESPONSE
===================================================== */

echo "<hr>";
echo "<h1>STEP 2 - MERCHANT CREATE</h1>";
echo "<pre>";
print_r($merchantResult);
echo "</pre>";

/* =====================================================
   FINAL SUMMARY
===================================================== */

echo "<hr>";
echo "<h1>FINAL SUMMARY</h1>";

echo "<pre>";

print_r([

    'user_create_http_code' =>
        $userResult['http_code'],

    'merchant_create_http_code' =>
        $merchantResult['http_code'],

    'user_response' =>
        $userResult['decoded'],

    'merchant_response' =>
        $merchantResult['decoded']

]);

echo "</pre>";