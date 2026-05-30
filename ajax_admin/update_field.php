<?php

include '../db.php';
include '../auth/kms/kms_config.php';
include '../auth/kms/kms_helper.php';
include '../audit/audit_helper.php';
session_start();

header('Content-Type: application/json');

/* 🔐 INPUT VALIDATION */
if (!isset($_POST['application_id'])) {
    echo json_encode(["status" => "error", "message" => "Missing ID"]);
    exit;
}

$id    = $_SESSION['admin_update_id'] ?? '';
$field = $_POST['field']  ?? '';
$value = $_POST['value']  ?? '';

/* 🔐 ALLOWED FIELDS */
$allowed = [
    "businessname","entity","doi","nob","businesscategory","businesssubcategory",
    "gstin","pan","registeredbsuiness","operatingaddress","url","applicantname",
    "businessnumber","alternnumber","supportemail",
    "fullname","designation","number","personalemail","aadhaarnumber","pannumber",
    "fullnameadn","designationadn","numberadn","personalemailadn","aadhaarnumberadn","pannumberadn",
    "accountname","bankname","branchname","accountnumber","ifsccode","accounttype","status",
    "totalvolume","numberofusers","sixmonthprojectionamount","sixmonthprojectionuser",
    "numoftransactions","disbursedamount","mintransaction","maxtransaction","thresholdlimit"
];

/* ❌ INVALID FIELD */
if (!in_array($field, $allowed, true)) {
    echo json_encode(["status" => "error", "message" => "Invalid field"]);
    exit;
}

/* 🔤 FORCE UPPERCASE — bank-related text fields (server-side safety net so
   DB always stores capital case even if frontend is bypassed). */
if (in_array($field, ['accountname','bankname','branchname','ifsccode'], true)) {
    $value = strtoupper((string) $value);
}

/* 🔥 ENCRYPT */
$encValue = encryptData($value);

/* 📌 AUDIT — fetch old value BEFORE update */
$oldValues   = getOldRowValues($mysqli, 'business_applications', 'id', $id, [$field]);
$admin_email = $_SESSION['user']['email'] ?? 'unknown';

/* 💾 UPDATE */
$sql  = "UPDATE business_applications SET `$field`=? WHERE id=?";
$stmt = $mysqli->prepare($sql);
$stmt->bind_param("ss", $encValue, $id);

if ($stmt->execute()) {

    /* 🔥 LOG only changed field */
    logRowChanges(
        $mysqli,
        'business_applications',
        $id,
        $oldValues,
        [$field => $encValue],
        $admin_email
    );

    echo json_encode([
        "status"  => "success",
        "message" => "All data encrypted 🔐"
    ]);

} else {

    echo json_encode([
        "status"  => "error",
        "message" => $stmt->error
    ]);
}

$stmt->close();
$mysqli->close();
