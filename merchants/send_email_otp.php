<?php

session_start();
header('Content-Type: application/json');

/* 🔥 DB + KMS ADD */
include '../db.php';
include '../auth/kms/kms_config.php';

$email = $_POST['email'] ?? '';
$name  = $_POST['name'] ?? '';

if($email == ""){
    echo json_encode([
        "status"=>"error",
        "message"=>"Email required"
    ]);
    exit;
}

/* =========================
   🔐 DECRYPT FUNCTION (KMS)
========================= */
function decryptValue($data)
{
    if (empty($data)) return $data;

    global $kmsClient;

    $decoded = json_decode(base64_decode($data), true);

    if (is_array($decoded) && isset($decoded['key'])) {
        try {

            $result = $kmsClient->decrypt([
                'CiphertextBlob' => base64_decode($decoded['key'])
            ]);

            $plainKey = $result['Plaintext'];

            $decrypted = openssl_decrypt(
                base64_decode($decoded['ciphertext']),
                'aes-256-gcm',
                $plainKey,
                OPENSSL_RAW_DATA,
                base64_decode($decoded['iv']),
                base64_decode($decoded['tag'])
            );

            if ($decrypted !== false && !empty($decrypted)) {
                return $decrypted;
            }

        } catch (\Throwable $e) {
            return null;
        }
    }

    return $data;
}

/* =========================
   🔍 CHECK EMAIL EXISTS
========================= */
$stmt = $mysqli->prepare("SELECT email FROM merchant_info");
$stmt->execute();
$resultCheck = $stmt->get_result();

while ($row = $resultCheck->fetch_assoc()) {

    $decEmail = decryptValue($row['email']);

    if ($email === $decEmail) {

        echo json_encode([
            "status"=>"error",
            "message"=>"Email already registered"
        ]);
        exit;
    }
}

/* 🔥 GENERATE OTP */

$otp = rand(100000,999999);

$_SESSION['otp_data'] = [
    "type" => "email",
    "otp" => $otp,
    "value" => $email,
    "time" => time(),
    "attempts" => 0
];

/* 🔥 ZEPTOMAIL API */

$curl = curl_init();

$data = [
    "template_key" => "2518b.488826b58f8c458a.k1.aa0b2b51-229b-11f1-994f-8e9a6c33ddc2.19cffd5fa84",
    "from" => [
        "address" => "no-reply@imoneypg.com",
        "name" => "iMoneyPG"
    ],
    "to" => [
        [
            "email_address" => [
                "address" => $email,
                "name" => $name ?: "User"
            ]
        ]
    ],
    "merge_info" => [
        "OTP" => $otp,
        "valid_time" => "10 minutes"
    ]
];

include("curl_mail_zepto.php");

if(curl_errno($curl)){
    echo json_encode([
        "status"=>"error",
        "message"=>"Curl error"
    ]);
    exit;
}

curl_close($curl);

$result = json_decode($response, true);

/* 🔥 SUCCESS CHECK */

if(isset($result['data'][0]['code']) && $result['data'][0]['code'] == "EM_104"){

    echo json_encode([
        "status"=>"success",
        "message"=>"OTP sent successfully",
        // 'otp' => $otp
    ]);

}else{

    echo json_encode([
        "status"=>"error",
        "message"=>"Failed to send OTP",
        "debug"=>$result
    ]);
}
?>
