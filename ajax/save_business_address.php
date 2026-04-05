<?php

include "../db.php";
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

if (!isset($_POST['application_id'])) {
    echo json_encode(["status" => "error"]);
    exit;
}

$id = $_SESSION['merchant_info']['application_id'];

$reg = $_POST['registeredbsuiness'] ?? "";
$op = $_POST['operatingaddress'] ?? "";

/* 🔐 ENCRYPT (KMS) */
$reg = encryptData($reg);
$op = encryptData($op);

/* 🔥 PREPARED STATEMENT (SAFE) */
$stmt = $mysqli->prepare("
UPDATE business_applications
SET registeredbsuiness=?, operatingaddress=?
WHERE id=?
");

$stmt->bind_param("sss", $reg, $op, $id);

if ($stmt->execute()) {

    echo json_encode([
        "status" => "success"
    ]);

} else {

    echo json_encode([
        "status" => "error"
    ]);

}