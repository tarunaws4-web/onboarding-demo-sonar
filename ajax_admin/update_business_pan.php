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
$oldValues = getOldRowValues($mysqli, 'business_applications', 'id', $application_id, ['pan_confirmation']);

$newFields = ['pan_confirmation' => ''];

/* DB UPDATE (prepared) */
$stmt = $mysqli->prepare("UPDATE business_applications SET pan_confirmation=? WHERE id=?");
$empty = '';
$stmt->bind_param("ss", $empty, $application_id);

if (!$stmt->execute()) {
    echo json_encode(["status" => "error", "message" => "Database error"]);
    exit;
}

/* 🔥 LOG */
logRowChanges($mysqli, 'business_applications', $application_id, $oldValues, $newFields, $admin_email);

/* legacy log */
@file_put_contents(
    "../logs/pan_confirm.log",
    date("Y-m-d H:i:s") . " | APP_ID: $application_id | PAN RESET\n",
    FILE_APPEND
);

echo json_encode(["status" => "success"]);
