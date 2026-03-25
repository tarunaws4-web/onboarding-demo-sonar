<?php

header('Content-Type: application/json');

include('../db.php');

/* 🔥 NEW ADD */
include '../auth/kms/kms_config.php';
include '../auth/kms/kms_helper.php';

/* ❌ OLD ENCRYPT FUNCTION REMOVE */
/*
function encryptData($data) {
    if ($data === null || $data === '') return $data;

    $key = hash('sha256', SECRET_KEY);
    $iv = substr(hash('sha256', SECRET_IV), 0, 16);

    return base64_encode(openssl_encrypt($data, "AES-256-CBC", $key, 0, $iv));
}
*/

$application_id = $_POST['application_id'];

$pan = strtoupper(trim($_POST['pan']));


if(empty($application_id)){
    echo json_encode([
        "status"=>"error",
        "message"=>"Application ID missing"
    ]);
    exit;
}


if(!isset($_POST['pan'])){
    echo json_encode([
        "status"=>"error",
        "message"=>"PAN missing"
    ]);
    exit;
}

// $application_id = $_POST['application_id'];
// $pan = strtoupper(trim($_POST['pan']));

/* FORMAT VALIDATION */

if(!preg_match('/^[A-Z]{5}[0-9]{4}[A-Z]{1}$/', $pan)){
    echo json_encode([
        "status"=>"error",
        "message"=>"Invalid PAN format"
    ]);
    exit;
}

/* BUSINESS PAN CHECK */

if($pan[3] === 'P'){
    echo json_encode([
        "status"=>"error",
        "message"=>"Personal PAN not allowed"
    ]);
    exit;
}

/* 🔐 ENCRYPT PAN (KMS) */
$encPan = encryptData($pan);

/* 🔥 IMPORTANT FIX — ID missing tha */
// $id = $_POST['application_id'] ?? '';


/* ============================================================
   🔥 CURRENT: DUMMY RESPONSE
============================================================ */

$name = "ABC PRIVATE LIMITED";

/* UPDATE */

$update = mysqli_query($mysqli,"
UPDATE business_applications 
SET pan='$encPan'
WHERE id='$application_id'
");

/* ============================================================
   FINAL RESPONSE
============================================================ */

echo json_encode([
    "status"=>"success",
    "name"=>$name
]);