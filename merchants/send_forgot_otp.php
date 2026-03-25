<?php

session_start();
require_once '../db.php';

header('Content-Type: application/json');

/* 🔥 ADD KMS */
include '../auth/kms/kms_config.php';

/* =========================
   🔐 DECRYPT FUNCTION (KMS ONLY)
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
   📨 INPUT
========================= */
$value = $_POST['value'] ?? '';
$type  = $_POST['type'] ?? '';

if ($value == '' || $type == '') {
    echo json_encode(["status"=>"error","message"=>"Invalid request"]);
    exit;
}

/* =========================
   🔥 FIND USER (DECRYPT MATCH)
========================= */
$stmt = $mysqli->prepare("SELECT merchant_id, email, phone FROM merchant_info");
$stmt->execute();
$result = $stmt->get_result();

$found = false;

while ($row = $result->fetch_assoc()) {

    $decEmail = decryptValue($row['email']);
    $decPhone = decryptValue($row['phone']);

    if (
        ($type == "email" && $value == $decEmail) ||
        ($type == "phone" && $value == $decPhone)
    ) {
        $found = true;
        break;
    }
}

if (!$found) {
    echo json_encode(["status"=>"error","message"=>"User not found"]);
    exit;
}

/* =========================
   🔢 GENERATE OTP
========================= */
$otp = rand(100000, 999999);

/* =========================
   💾 STORE SESSION
========================= */
$_SESSION['forgot_otp_data'] = [
    "type" => $type,
    "value" => $value,
    "otp" => $otp,
    "time" => time(),
    "attempts" => 0
];

/* =========================
   📧 SEND EMAIL OTP
========================= */
if ($type == "email") {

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
                    "address" => $value,
                    "name" => "User"
                ]
            ]
        ],
        "merge_info" => [
            "OTP" => $otp,
            "valid_time" => "10 minutes"
        ]
    ];

    include("curl_mail_zepto.php");

    curl_close($curl);

    $result = json_decode($response, true);

    if (isset($result['data'][0]['code']) && $result['data'][0]['code'] == "EM_104") {

        echo json_encode(["status"=>"success","message"=>"OTP sent to email"]);

    } else {

        echo json_encode(["status"=>"error","message"=>"Email failed"]);
    }

}

/* =========================
   📱 SEND SMS OTP
========================= */
else {

    $data = [
        "variables_values" => $otp,
        "route" => "dlt",
        "sender_id" => "iMONEY",
        "message" => 211467,
        "numbers" => $value
    ];

    $curl = curl_init();

    include("fast2sms.php");

    curl_close($curl);

    $result = json_decode($response, true);

    if (isset($result['return']) && $result['return'] === true) {

        echo json_encode(["status"=>"success","message"=>"OTP sent to phone"]);

    } else {

        echo json_encode(["status"=>"error","message"=>"SMS failed"]);
    }
}
?>
