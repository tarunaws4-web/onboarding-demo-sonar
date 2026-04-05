<?php

// ini_set('display_errors', 1);
// error_reporting(E_ALL);
session_start();

include '../db.php';

/* 🔥 ADD THIS */
include '../auth/kms/kms_config.php';
include '../auth/kms/kms_helper.php';

header('Content-Type: application/json');

/* ❌ REMOVE OLD FUNCTION */
/*
function encryptData($data)
{
    if ($data === null || $data === '')
        return $data;

    $key = hash('sha256', SECRET_KEY);
    $iv = substr(hash('sha256', SECRET_IV), 0, 16);

    return base64_encode(openssl_encrypt($data, "AES-256-CBC", $key, 0, $iv));
}
*/

$application_id = $_SESSION['merchant_info']['application_id'] ?? '';
$businessname = $_POST['businessname'] ?? '';
$gststatus = $_POST['gststatus'] ?? '';
$doi = $_POST['doi'] ?? '';

/* 🔐 ENCRYPT (KMS) */
$businessname = encryptData($businessname);
$gststatus = encryptData($gststatus);
$doi = encryptData($doi);

$query = "UPDATE business_applications 
SET businessname=?, gststatus=?, doi=? 
WHERE id=?";

$stmt = $mysqli->prepare($query);

$stmt->bind_param("ssss", $businessname, $gststatus, $doi, $application_id);

if ($stmt->execute()) {
    echo json_encode(["status" => "success"]);
} else {
    echo json_encode(["status" => "error", "message" => $stmt->error]);
}