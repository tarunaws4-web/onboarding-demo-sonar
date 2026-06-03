<?php

ob_start();

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

session_start();

require_once 'db.php';

include 'auth/kms/kms_config.php';
include 'auth/kms/kms_helper.php';

/* =========================================
   🔥 HARD CODED VALUES
========================================= */

echo $_ENV['AWS_KMS_KEY_ID'];
echo "<br>";
$aa =  encryptData($_ENV['AWS_KMS_KEY_ID']);
echo $aa;

$application_id = "IMONEY86184";
$name     = "Vishnu Datta";
$email    = "onboard@yopmail.com";
$phone    = "9810891020";
$password = "MandeepSingh@123";
$tech_business = "Mahindra Pvt pay Ltd";
$tech_gst = "07ABPCS1535F1Z9";

/* =========================================
   🔥 SPLIT NAME
========================================= */

$parts      = preg_split('/\s+/', trim($name), 2);

$first_name = $parts[0] ?? '';
$last_name  = $parts[1] ?? '';

if ($last_name === '') {
    $last_name = $first_name;
}

/* =========================================
   🔐 ENCRYPT FULL PAYLOAD
========================================= */

if (!function_exists('encryptFullPayload')) {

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
}

/* =========================================
   🔥 ORIGINAL PAYLOAD
========================================= */

$authPayload = [

            "emp_id"        => $application_id,
            "email"         => $email,
            "first_name"    => $first_name,
            "last_name"     => $last_name,
            "contact_no"    => $phone,
            "password"      => $password,                 /* auth server already has it */
            "user_type"     => "merchant",
            "business_name" => $tech_business,
            "mpin"          => "1234",                 /* placeholder */
            "gst_no"        => $tech_gst,
            "is_prepaid"    => false,
            "service_slugs" => [9819, 7314]  
];

/* =========================================
   🔐 ENCRYPT PAYLOAD
========================================= */

$encryptedPayload = encryptFullPayload($authPayload);

$apiBody = [
    "encrypted_data" => $encryptedPayload
];

/* =========================================
   🚀 CURL REQUEST
========================================= */

$curl = curl_init();

curl_setopt_array($curl, [

    CURLOPT_URL => $_ENV['IMONEYPG_MERCHANT_CREATE'],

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

$error     = curl_error($curl);

$errno     = curl_errno($curl);

$info      = curl_getinfo($curl);

$headerSize = $info['header_size'];

$headers = substr($response, 0, $headerSize);

$body = substr($response, $headerSize);

curl_close($curl);

/* =========================================
   🔥 FINAL DEBUG OUTPUT
========================================= */

echo "<pre>";

print_r([

    'curl_command' => "
curl --location --request POST '{$_ENV['IMONEYPG_MERCHANT_CREATE']}' \\
--header 'Content-Type: application/json' \\
--header 'Accept: application/json' \\
--data '" . json_encode($apiBody) . "'
",

    'url' => $_ENV['IMONEYPG_MERCHANT_CREATE'],

    'payload' => $authPayload,

    'http_code' => $info['http_code'],

    'curl_error' => $error,

    'curl_errno' => $errno,

    'response_headers' => $headers,

    'response_body' => $body,

    'curl_info' => $info
]);