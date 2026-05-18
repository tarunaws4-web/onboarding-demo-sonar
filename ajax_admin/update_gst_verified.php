<?php

include '../db.php';
include '../auth/kms/kms_config.php';
include '../auth/kms/kms_helper.php';
include '../audit/audit_helper.php';

session_start();

header('Content-Type: application/json');


$application_id = $_SESSION['admin_update_id'] ?? '';
$admin_email    = $_SESSION['user']['email']   ?? 'unknown';

$gst_verified = encryptData("verified");

/* 📌 AUDIT — fetch old value */
$oldValues = getOldRowValues($mysqli, 'business_applications', 'id', $application_id, ['gst_verified']);

$query = "UPDATE business_applications SET gst_verified=? WHERE id=?";
$stmt  = $mysqli->prepare($query);
$stmt->bind_param("ss", $gst_verified, $application_id);

if ($stmt->execute()) {

    /* 🔥 LOG */
    logRowChanges(
        $mysqli,
        'business_applications',
        $application_id,
        $oldValues,
        ['gst_verified' => $gst_verified],
        $admin_email
    );

    echo json_encode(["status" => "success"]);

} else {
    echo json_encode(["status" => "error", "message" => $stmt->error]);
}
