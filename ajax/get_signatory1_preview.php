<?php

// error_reporting(E_ALL);
// ini_set('display_errors', 1);
session_start();

include '../db.php';
include '../auth/kms/kms_config.php';
include '../auth/kms/kms_helper.php';

header('Content-Type: application/json');

/* 🔐 CHECK */
if (!isset($_POST['application_id'])) {
    echo json_encode(["status" => "error"]);
    exit;
}

$appId = mysqli_real_escape_string($mysqli, $_SESSION['merchant_info']['application_id']);

/* 🔍 QUERY */
$sql = "
SELECT 
    pannumber,
    applicantname,
    aadhaarnumber,
    personalpanfile,
    aadhaarfile,
    addressfile,
    photograph,
    signatorysignfile
FROM business_applications ba
LEFT JOIN business_documents bd 
ON ba.id = bd.application_id
WHERE ba.id = '$appId'
";

$res = mysqli_query($mysqli, $sql);

if (!$row = mysqli_fetch_assoc($res)) {
    echo json_encode(["status" => "error"]);
    exit;
}

/* 🔓 SIMPLE DECRYPT */
function d($val){
    if(empty($val)) return "";
    return decryptData($val); // 🔥 SAME HELPER
}

/* 🔥 FINAL DATA */
$data = [
    "pannumber" => d($row['pannumber']),
    "applicantname" => d($row['applicantname']),
    "aadhaarnumber" => d($row['aadhaarnumber']),

    // FILES bhi decrypt hi hain (agar encrypted store kiya hai)
    "personalpanfile" => d($row['personalpanfile']),
    "aadhaarfile" => d($row['aadhaarfile']),
    "addressfile" => d($row['addressfile']),
    "photograph" => d($row['photograph']),
    "signatorysignfile" => d($row['signatorysignfile'])
];

echo json_encode([
    "status" => "success",
    "data" => $data
]);