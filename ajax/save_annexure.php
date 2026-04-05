<?php

include '../db.php';
session_start();

/* 🔥 NEW ADD */
include '../auth/kms/kms_config.php';
include '../auth/kms/kms_helper.php';

header('Content-Type: application/json');

// error_reporting(E_ALL);
// ini_set('display_errors', 1);

/* ❌ OLD ENCRYPT FUNCTION REMOVED */
/*
function encryptData($data) {
    if ($data === null || $data === '') return $data;

    $key = hash('sha256', SECRET_KEY);
    $iv = substr(hash('sha256', SECRET_IV), 0, 16);

    return base64_encode(openssl_encrypt($data, "AES-256-CBC", $key, 0, $iv));
}
*/

if (!isset($_POST['application_id'])) {
    echo json_encode(["status" => "error", "message" => "Missing ID"]);
    exit;
}

$id = $_SESSION['merchant_info']['application_id'];

$allowed = [
    "totalvolume",
    "numberofusers",
    "sixmonthprojectionamount",
    "sixmonthprojectionuser",
    "numoftransactions",
    "disbursedamount",
    "mintransaction",
    "maxtransaction",
    "thresholdlimit"
];

$fields = [];
$params = [];
$types = "";

foreach ($_POST as $key => $value) {

    if (in_array($key, $allowed)) {

        /* 🔐 ENCRYPT EACH FIELD (KMS) */
        $value = encryptData($value);

        $fields[] = "$key=?";
        $params[] = $value;
        $types .= "s";

    }

}

if (empty($fields)) {
    echo json_encode(["status" => "error", "message" => "No fields"]);
    exit;
}

$sql = "UPDATE business_applications SET " . implode(",", $fields) . " WHERE id=?";

$stmt = $mysqli->prepare($sql);

if (!$stmt) {
    echo json_encode(["status" => "error", "message" => $mysqli->error]);
    exit;
}

/* add id at end */
$params[] = $id;
$types .= "s";

$stmt->bind_param($types, ...$params);

if ($stmt->execute()) {

    echo json_encode(["status" => "success"]);

} else {

    echo json_encode([
        "status" => "error",
        "message" => $stmt->error
    ]);

}