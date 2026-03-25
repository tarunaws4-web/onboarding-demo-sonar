<?php

header('Content-Type: application/json');

include "../db.php";

/* 🔥 ADD THIS */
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

if (!isset($_POST['application_id']) || !isset($_POST['pan'])) {
    echo json_encode([
        "status" => "error",
        "message" => "Missing parameters"
    ]);
    exit;
}

$application_id = $_POST['application_id'];
$pan = strtoupper(trim($_POST['pan']));

/* 🔐 ENCRYPT PAN (KMS) */
$pan = encryptData($pan);

/* update pan */

$q = mysqli_query($mysqli, "
UPDATE business_applications
SET pan='$pan'
WHERE id='$application_id'
");

if ($q) {

    echo json_encode([
        "status" => "success"
    ]);

} else {

    echo json_encode([
        "status" => "error",
        "message" => "Database error"
    ]);

}