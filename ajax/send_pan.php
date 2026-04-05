<?php

// error_reporting(E_ALL);
// ini_set('display_errors', 1);

include "../db.php";
include "../auth/kms/kms_config.php";
include "../auth/kms/kms_helper.php";

session_start();

header('Content-Type: application/json');

/* 🔐 CHECK INPUT */

if(!isset($_POST['application_id']) || !isset($_POST['pan'])){
    echo json_encode([
        "status"=>"error",
        "message"=>"Missing data"
    ]);
    exit;
}

$id  = mysqli_real_escape_string($mysqli, $_SESSION['merchant_info']['application_id']);
$pan = strtoupper(trim($_POST['pan']));
$name = "";

/* 🔍 PAN FORMAT VALIDATION */

if(!preg_match('/^[A-Z]{5}[0-9]{4}[A-Z]{1}$/', $pan)){
    echo json_encode([
        "status"=>"error",
        "message"=>"Invalid PAN format"
    ]);
    exit;
}

/* 👤 PERSONAL PAN CHECK */

if($pan[3] !== 'P'){
    echo json_encode([
        "status"=>"error",
        "message"=>"Only Personal PAN allowed"
    ]);
    exit;
}

/* 🔐 ENCRYPT PAN (KMS) */
$encPan = encryptData($pan);

/* 💾 UPDATE PAN */

$update = mysqli_query($mysqli,"
UPDATE business_applications 
SET pannumber='$encPan'
WHERE id='$id'
");

if(!$update){
    echo json_encode([
        "status"=>"error",
        "message"=>"DB Error: ".mysqli_error($mysqli)
    ]);
    exit;
}

/* 🔥 DIGIO API CALL (MOCK) */

function verifyPAN($pan){
    return [
        "status" => "success",
        "name" => "RAHUL SHARMA"
    ];
}

$digio = verifyPAN($pan);

if($digio['status'] !== "success"){
    echo json_encode([
        "status"=>"error",
        "message"=>"PAN verification failed"
    ]);
    exit;
}

$name = $digio['name'] ?? "";

/* 🔐 ENCRYPT NAME (KMS) */
$encName = encryptData($name);

/* 💾 SAVE NAME */

mysqli_query($mysqli,"
UPDATE business_applications 
SET fullname='$encName'
WHERE id='$id'
");

/* ✅ RESPONSE */

echo json_encode([
    "status"=>"success",
    "name"=>$name
]);