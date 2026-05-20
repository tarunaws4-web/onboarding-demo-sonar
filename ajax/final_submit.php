<?php


// error_reporting(E_ALL);
// ini_set('display_errors', 1);
session_start();

include "../db.php";

/* 🔥 KMS */
include '../auth/kms/kms_config.php';
include '../auth/kms/kms_helper.php';

$FAST2SMS = $_ENV['FAST2SMS'];

// echo $FAST2SMS;

function decryptData($encrypted)
{
    if (!$encrypted) return '';

    $key = $_ENV['AWS_KMS_KEY'];   // same key jo encrypt me use hua
    $data = json_decode($encrypted, true);

    if (!$data || !isset($data['ciphertext'], $data['iv'])) {
        return '';
    }

    $ciphertext = base64_decode($data['ciphertext']);
    $iv = base64_decode($data['iv']);

    return openssl_decrypt(
        $ciphertext,
        'AES-256-GCM',
        $key,
        OPENSSL_RAW_DATA,
        $iv
    );
}

/* ============================================================
   🔐 ENCRYPT COMPLETE PAYLOAD — AWS KMS + AES-256-GCM
============================================================ */
function encryptFullPayload($payload)
{
    global $kmsClient, $KMS_KEY_ID;

    if (empty($payload) || !is_array($payload)) {
        return '';
    }

    /* payload -> json */
    $jsonPayload = json_encode(
        $payload,
        JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
    );

    if (!$jsonPayload) return '';

    /* generate AES key from AWS KMS */
    $result = $kmsClient->generateDataKey([
        'KeyId'   => $KMS_KEY_ID,
        'KeySpec' => 'AES_256'
    ]);

    $plainKey     = $result['Plaintext'];
    $encryptedKey = $result['CiphertextBlob'];

    /* AES GCM */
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

    if ($ciphertext === false) return '';

    /* final encrypted blob */
    return base64_encode(json_encode([
        'ciphertext' => base64_encode($ciphertext),
        'iv'         => base64_encode($iv),
        'tag'        => base64_encode($tag),
        'key'        => base64_encode($encryptedKey)
    ]));
}


header('Content-Type: application/json');

/* 🔐 VALIDATION */
if(!isset($_POST['application_id'])){
    echo json_encode([
        "status"=>"error",
        "message"=>"Application ID missing"
    ]);
    exit;
}



if(
    !isset($_SESSION['merchant_info']['application_id']) ||
    $_SESSION['merchant_info']['application_id'] !== $_POST['application_id']
){
    echo json_encode([
        "status"=>"error",
        "message"=>"Unauthorized request"
    ]);
    exit;
}


$id = $_SESSION['merchant_info']['application_id'];
$place = $_POST['place'] ?? '';

$getUser = mysqli_query($mysqli, "
    SELECT number, fullname 
    FROM business_applications 
    WHERE id = '$id'
");


$user = mysqli_fetch_assoc($getUser);

$phone = $user['number'] ?? '';
$name  = $user['fullname'] ?? '';

// echo $phone;
// echo $name;
// exit;

// check field email and phone is verified or not
/* 🔥 FETCH BOTH TABLE DATA */


$getCheck = mysqli_query($mysqli, "
    SELECT 
        ba.personalemail,
        ba.email_verified,
        ba.number,
        ba.phone_verified,
        mi.email AS merchant_email,
        mi.phone AS merchant_mobile
    FROM business_applications ba
    LEFT JOIN merchant_info mi 
        ON ba.id = mi.application_id
    WHERE ba.id = '$id'
");

$row = mysqli_fetch_assoc($getCheck);

/* 🔓 DECRYPT VALUES */
$personalEmail   = trim(decryptData($row['personalemail'] ?? ''));
$merchantEmail   = trim(decryptData($row['merchant_email'] ?? ''));

$personalPhone   = trim(decryptData($row['number'] ?? ''));
$merchantPhone   = trim(decryptData($row['merchant_mobile'] ?? ''));

$emailVerified   = $row['email_verified'] ?? 0;
$phoneVerified   = $row['phone_verified'] ?? 0;


/* =========================
   🔥 EMAIL CHECK
========================= */
if ($personalEmail !== '') {

    if ($personalEmail !== $merchantEmail) {

        if ($emailVerified != 1) {

            echo json_encode([
                "status" => "error",
                "message" => "Please verify your email first"
            ]);
            exit;

        }

    }

}


/* =========================
   🔥 PHONE CHECK
========================= */
if ($personalPhone !== '') {

    if ($personalPhone !== $merchantPhone) {

        if ($phoneVerified != 1) {

            echo json_encode([
                "status" => "error",
                "message" => "Please verify your mobile number first"
            ]);
            exit;

        }
    }
}

/* 🔐 ONLY THIS FIELD ENCRYPT */
$place = encryptData($place);

/* 🔥 UPDATE QUERY */
$q = mysqli_query($mysqli,"
UPDATE business_applications
SET 
    onboarding_step = '5',
    placevalue = '$place',
    submitted_at = NOW(),

    /* 🔥 NEW FIELDS (PLAIN TEXT) */
    documentsverification = 'In Review',
    bankverification = 'In Review',
    kycverification = 'In Review',
    status = 'In Review'
WHERE id = '$id'
");

if($q){

include "send_onboarding_sms.php";

 // 🔥 YE MISSING THA
    sendOnboardingSMS($phone, $name);

    /* ============================================================
       🔁 OPTIONAL — Push full application to PG (KMS encrypted)
       Uncomment to enable. Pre-validations included in function.
       File: ajax/push_application_to_pg.php
    ============================================================ */
    include __DIR__ . '/push_application_to_pg.php';
    $pgResult = pushApplicationToPG($mysqli, $id);
    error_log('[PG-PUSH-RESULT] id=' . $id . ' result=' . json_encode($pgResult));

    /* ============================================================
       🚀 SEND FULL APPLICATION TO AUTH SERVER (KMS encrypted)
    ============================================================ */
    try {

        /* fetch full application row */
        $fullRow = mysqli_fetch_assoc(mysqli_query(
            $mysqli,
            "SELECT * FROM business_applications WHERE id = '$id'"
        )) ?: [];

        /* build payload */
        $appPayload = [
            "application_id" => $id,
            "submitted_at"   => date('Y-m-d H:i:s'),
            "application"    => "merchant_onboarding",
            "data"           => $fullRow
        ];

        /* encrypt full payload via KMS */
        $encryptedPayload = encryptFullPayload($appPayload);

        if ($encryptedPayload) {

            $apiBody = [
                "data" => $encryptedPayload
            ];

            $authToken = $_ENV['PAYLOAD_TOKEN'] ?? '';

            $pushCh = curl_init();
            curl_setopt_array($pushCh, [
                CURLOPT_URL            => 'http://localhost/uat-onboarding/dec_to_pg.php',
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => json_encode($apiBody),
                CURLOPT_HTTPHEADER     => [
                    'Authorization: Bearer ' . $authToken,
                    'Content-Type: application/json',
                    'Accept: application/json'
                ],
                CURLOPT_TIMEOUT        => 20
            ]);

            $pushResp = curl_exec($pushCh);
            $pushCode = curl_getinfo($pushCh, CURLINFO_HTTP_CODE);
            $pushErr  = curl_error($pushCh);
            curl_close($pushCh);

            /* log only — fail ho to bhi user ka submit success hi rahe */
            error_log("[APP-PUSH] id=$id code=$pushCode err=$pushErr resp=" . substr($pushResp, 0, 500));
        }

    } catch (\Throwable $e) {
        error_log("[APP-PUSH] exception: " . $e->getMessage());
    }

    echo json_encode([
        "status"=>"success",
        "application_id"=>$id
    ]);

}else{

    echo json_encode([
        "status"=>"error",
        "message"=>mysqli_error($mysqli)
    ]);

}

?>

