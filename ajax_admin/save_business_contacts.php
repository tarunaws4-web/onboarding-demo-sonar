<?php

include '../db.php';
include '../auth/kms/kms_config.php';
include '../auth/kms/kms_helper.php';
include '../audit/audit_helper.php';

session_start();

header('Content-Type: application/json');


$id          = $_SESSION['admin_update_id'] ?? '';
$admin_email = $_SESSION['user']['email']   ?? 'unknown';

$businessnumber = $_POST['businessnumber'] ?? null;
$alternnumber   = $_POST['alternnumber']   ?? null;
$supportemail   = $_POST['supportemail']   ?? null;

/* 🔐 encrypt */
$encBN = encryptData($businessnumber);
$encAN = encryptData($alternnumber);
$encSE = encryptData($supportemail);

$newFields = [
    'businessnumber' => $encBN,
    'alternnumber'   => $encAN,
    'supportemail'   => $encSE,
];

/* 📌 AUDIT — fetch old values */
$oldValues = getOldRowValues($mysqli, 'business_applications', 'id', $id, array_keys($newFields));

$stmt = $mysqli->prepare("
    UPDATE business_applications
    SET
        businessnumber=?,
        alternnumber=?,
        supportemail=?
    WHERE id=?
");

$stmt->bind_param("ssss", $encBN, $encAN, $encSE, $id);

if ($stmt->execute()) {

    /* 🔥 LOG */
    logRowChanges($mysqli, 'business_applications', $id, $oldValues, $newFields, $admin_email);

    echo json_encode(["status" => "success"]);

} else {

    echo json_encode([
        "status"  => "error",
        "message" => $stmt->error
    ]);
}
