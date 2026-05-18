<?php

include "../db.php";
session_start();

include '../auth/kms/kms_config.php';
include '../auth/kms/kms_helper.php';
include '../audit/audit_helper.php';

header('Content-Type: application/json');


if (!isset($_SESSION['admin_update_id'])) {
    echo json_encode(["status" => "error"]);
    exit;
}

$id          = $_SESSION['admin_update_id'] ?? '';
$admin_email = $_SESSION['user']['email']   ?? 'unknown';

$reg = $_POST['registeredbsuiness'] ?? "";
$op  = $_POST['operatingaddress']   ?? "";

/* 🔐 encrypt */
$encReg = encryptData($reg);
$encOp  = encryptData($op);

$newFields = [
    'registeredbsuiness' => $encReg,
    'operatingaddress'   => $encOp,
];

/* 📌 AUDIT — fetch old values */
$oldValues = getOldRowValues($mysqli, 'business_applications', 'id', $id, array_keys($newFields));

$stmt = $mysqli->prepare("
    UPDATE business_applications
    SET registeredbsuiness=?, operatingaddress=?
    WHERE id=?
");

$stmt->bind_param("sss", $encReg, $encOp, $id);

if ($stmt->execute()) {

    /* 🔥 LOG */
    logRowChanges($mysqli, 'business_applications', $id, $oldValues, $newFields, $admin_email);

    echo json_encode(["status" => "success"]);

} else {
    echo json_encode(["status" => "error"]);
}
