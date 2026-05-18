<?php

header('Content-Type: application/json');
session_start();

include "../db.php";
include '../auth/kms/kms_config.php';
include '../auth/kms/kms_helper.php';
include '../audit/audit_helper.php';


$application_id = $_SESSION['admin_update_id'] ?? '';
$admin_email    = $_SESSION['user']['email']   ?? 'unknown';

/* 📌 AUDIT — fetch old value */
$oldValues = getOldRowValues($mysqli, 'business_applications', 'id', $application_id, ['gst_verified']);

$newFields = ['gst_verified' => ''];

$stmt = $mysqli->prepare("UPDATE business_applications SET gst_verified=? WHERE id=?");
$empty = '';
$stmt->bind_param("ss", $empty, $application_id);

if (!$stmt->execute()) {
    echo json_encode(["status" => "error", "message" => "Database error"]);
    exit;
}

/* 🔥 LOG */
logRowChanges($mysqli, 'business_applications', $application_id, $oldValues, $newFields, $admin_email);

echo json_encode(["status" => "success"]);
