<?php

include '../db.php';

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

$id = $_SESSION['merchant_info']['application_id'];

$businessnumber = $_POST['businessnumber'] ?? null;
$alternnumber   = $_POST['alternnumber'] ?? null;
$supportemail   = strtolower(trim((string) ($_POST['supportemail'] ?? '')));

if (!filter_var($supportemail, FILTER_VALIDATE_EMAIL) || strpos($supportemail, '+') !== false) {
    echo json_encode([
        "status" => "error",
        "message" => strpos($supportemail, '+') !== false
            ? "Email address cannot contain +"
            : "Invalid support email"
    ]);
    exit;
}

/* 🔐 ENCRYPT (KMS) */
$businessnumber = encryptData($businessnumber);
$alternnumber   = encryptData($alternnumber);
$supportemail   = encryptData($supportemail);

$stmt = $mysqli->prepare("

UPDATE business_applications

SET
businessnumber=?,
alternnumber=?,
supportemail=?

WHERE id=?

");

$stmt->bind_param(
    "ssss",
    $businessnumber,
    $alternnumber,
    $supportemail,
    $id
);

if ($stmt->execute()) {

    echo json_encode([
        "status" => "success"
    ]);

} else {

    echo json_encode([
        "status" => "error",
        "message" => $stmt->error
    ]);

}
