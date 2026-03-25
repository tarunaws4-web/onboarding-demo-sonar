<?php

include "../db.php";

/* 🔥 NEW ADD */
include '../auth/kms/kms_config.php';
include '../auth/kms/kms_helper.php';

session_start();

header('Content-Type: application/json');

/* ❌ OLD ENCRYPT FUNCTION REMOVED */
/*
function encryptData($data) {
    if ($data === null || $data === '') return $data;

    $key = hash('sha256', SECRET_KEY);
    $iv = substr(hash('sha256', SECRET_IV), 0, 16);

    return base64_encode(openssl_encrypt($data, "AES-256-CBC", $key, 0, $iv));
}
*/

if(!isset($_POST['application_id'])){
    echo json_encode(["status"=>"error","message"=>"Application ID missing"]);
    exit;
}

$id = $_POST['application_id'];
$place = $_POST['place'] ?? '';

/* 🔐 ENCRYPT PLACE (KMS) */
$place = encryptData($place);

/* update database */

$q = mysqli_query($mysqli,"
UPDATE business_applications
SET 
    onboarding_step='5',
    placevalue='$place',
    submitted_at = NOW()
WHERE id='$id'
");

if($q){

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