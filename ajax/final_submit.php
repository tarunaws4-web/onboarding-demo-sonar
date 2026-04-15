<?php


// error_reporting(E_ALL);
// ini_set('display_errors', 1);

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
        'AES-256-CBC',
        $key,
        OPENSSL_RAW_DATA,
        $iv
    );
}

session_start();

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