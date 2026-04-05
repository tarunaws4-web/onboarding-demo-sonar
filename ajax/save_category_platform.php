<?php

include '../db.php';
session_start();
/* 🔥 ADD THIS */
include '../auth/kms/kms_config.php';
include '../auth/kms/kms_helper.php';

header('Content-Type: application/json');

/* ❌ REMOVE OLD FUNCTION */
/*
function encryptData($data) {
    if ($data === null || $data === '') return $data;

    $key = hash('sha256', SECRET_KEY);
    $iv = substr(hash('sha256', SECRET_IV), 0, 16);

    return base64_encode(openssl_encrypt($data, "AES-256-CBC", $key, 0, $iv));
}
*/

$application_id = $_SESSION['merchant_info']['application_id'] ?? '';

$businesscategory = $_POST['businesscategory'] ?? '';
$businesssubcategory = $_POST['businesssubcategory'] ?? '';

$url = $_POST['url'] ?? '';
$appurl1 = $_POST['appurl1'] ?? '';
$appurl2 = $_POST['appurl2'] ?? '';
$otherurl = $_POST['otherurl'] ?? '';

/* 🔐 ENCRYPT (KMS) */
$businesscategory = encryptData($businesscategory);
$businesssubcategory = encryptData($businesssubcategory);
$url = encryptData($url);
$appurl1 = encryptData($appurl1);
$appurl2 = encryptData($appurl2);
$otherurl = encryptData($otherurl);

$query = "UPDATE business_applications 
SET businesscategory=?,
businesssubcategory=?,
url=?,
appurl1=?,
appurl2=?,
otherurl=?
WHERE id=?";

$stmt = $mysqli->prepare($query);

$stmt->bind_param(
    "sssssss",
    $businesscategory,
    $businesssubcategory,
    $url,
    $appurl1,
    $appurl2,
    $otherurl,
    $application_id
);

if($stmt->execute()){
    echo json_encode(["status"=>"success"]);
}else{
    echo json_encode(["status"=>"error","message"=>$stmt->error]);
}