<?php

include '../db.php';
include '../auth/kms/kms_config.php';
include '../auth/kms/kms_helper.php';
session_start();

header('Content-Type: application/json');

/* 🔐 ENCRYPT FUNCTION */
// function encryptData($data) {
//     if ($data === null || $data === '') return $data;

//     $key = hash('sha256', SECRET_KEY);
//     $iv = substr(hash('sha256', SECRET_IV), 0, 16);

//     return base64_encode(openssl_encrypt($data, "AES-256-CBC", $key, 0, $iv));
// }

/* 🔐 SESSION CHECK */
if (!isset($_SESSION['merchant_info']) || empty($_SESSION['merchant_info']['application_id'])) {
    echo json_encode(["status" => "error", "message" => "Unauthorized"]);
    exit;
}

/* 🔐 INPUT VALIDATION */
if (!isset($_POST['application_id'])) {
    echo json_encode(["status" => "error", "message" => "Missing ID"]);
    exit;
}

$id    = $_SESSION['merchant_info']['application_id'];   /* trusted from session */
$field = $_POST['field'] ?? '';
$value = $_POST['value'] ?? '';

/* 🔐 ALLOWED FIELDS */
$allowed = [

    "businessname","entity","doi","nob","businesscategory","businesssubcategory",
    "gstin","pan","registeredbsuiness","operatingaddress","url","applicantname",

    "businessnumber","alternnumber","supportemail",

    "fullname","designation","number","personalemail","aadhaarnumber","pannumber",

    "fullnameadn","designationadn","numberadn","personalemailadn","aadhaarnumberadn","pannumberadn",

    "accountname","bankname","branchname","accountnumber","ifsccode","accounttype",

    "totalvolume","numberofusers","sixmonthprojectionamount","sixmonthprojectionuser",
    "numoftransactions","disbursedamount","mintransaction","maxtransaction","thresholdlimit"
];

/* ❌ INVALID FIELD */
if (!in_array($field, $allowed)) {
    echo json_encode(["status" => "error", "message" => "Invalid field"]);
    exit;
}

/* 🔤 FORCE UPPERCASE — bank-related text fields (server-side safety net so
   DB always stores capital case even if frontend is bypassed). IFSC was
   already enforced. */
if (in_array($field, ['accountname','bankname','branchname','ifsccode'], true)) {
    $value = strtoupper((string) $value);
}

/* 🔥 ALL FIELDS ENCRYPT */
$value = encryptData($value);

/* 💾 UPDATE — $field already whitelisted above */
$sql  = "UPDATE business_applications SET `$field`=? WHERE id=?";
$stmt = $mysqli->prepare($sql);
$stmt->bind_param("ss", $value, $id);

if ($stmt->execute()) {
    echo json_encode([
        "status" => "success",
        "message" => "All data encrypted 🔐"
    ]);
} else {
    echo json_encode([
        "status" => "error",
        "message" => $stmt->error
    ]);
}

$stmt->close();
$mysqli->close(); 