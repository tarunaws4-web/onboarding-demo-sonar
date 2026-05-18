<?php

include '../db.php';
session_start();

include '../auth/kms/kms_config.php';
include '../auth/kms/kms_helper.php';
include '../audit/audit_helper.php';

header('Content-Type: application/json');


if (!isset($_SESSION['admin_update_id'])) {
    echo json_encode(["status" => "error", "message" => "Missing ID"]);
    exit;
}

$id          = $_SESSION['admin_update_id'] ?? '';
$admin_email = $_SESSION['user']['email']   ?? 'unknown';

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

$fields = [];   /* "col=?"  */
$params = [];   /* values   */
$types  = "";
$newMap = [];   /* col => newEncrypted (for audit) */

foreach ($_POST as $key => $value) {

    if (!in_array($key, $allowed, true)) continue;

    /* 🔐 encrypt each */
    $encValue = encryptData($value);

    $fields[]      = "`$key`=?";
    $params[]      = $encValue;
    $types        .= "s";
    $newMap[$key]  = $encValue;
}

if (empty($fields)) {
    echo json_encode(["status" => "error", "message" => "No fields"]);
    exit;
}

/* 📌 AUDIT — fetch old values BEFORE update */
$oldValues = getOldRowValues($mysqli, 'business_applications', 'id', $id, array_keys($newMap));

$sql  = "UPDATE business_applications SET " . implode(",", $fields) . " WHERE id=?";
$stmt = $mysqli->prepare($sql);

if (!$stmt) {
    echo json_encode(["status" => "error", "message" => $mysqli->error]);
    exit;
}

$params[] = $id;
$types   .= "s";

$stmt->bind_param($types, ...$params);

if ($stmt->execute()) {

    /* 🔥 LOG changed fields */
    logRowChanges($mysqli, 'business_applications', $id, $oldValues, $newMap, $admin_email);

    echo json_encode(["status" => "success"]);

} else {

    echo json_encode([
        "status"  => "error",
        "message" => $stmt->error
    ]);
}
