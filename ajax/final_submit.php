<?php


error_reporting(E_ALL);
ini_set('display_errors', 1);

include "../db.php";

/* 🔥 KMS */
include '../auth/kms/kms_config.php';
include '../auth/kms/kms_helper.php';

$FAST2SMS = $_ENV['FAST2SMS'];

// echo $FAST2SMS;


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


$id = $_POST['application_id'];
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