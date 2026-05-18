<?php

header('Content-Type: application/json');

include '../db.php';
include '../auth/kms/kms_config.php';
include '../audit/audit_helper.php';
session_start();

if (!isset($_POST['application_id'])) {
    echo json_encode([
        "status"  => "error",
        "message" => "Application ID missing"
    ]);
    exit;
}

$application_id = $_SESSION['admin_update_id'] ?? '';

/* 🔥 fields being updated */
$fields = [
    /* director 1 */
    'fullname'         => $_POST['fullname']         ?? null,
    'designation'      => $_POST['designation']      ?? null,
    'number'           => $_POST['number']           ?? null,
    'personalemail'    => $_POST['personalemail']    ?? null,
    'aadhaarnumber'    => $_POST['aadhaarnumber']    ?? null,
    'pannumber'        => $_POST['pannumber']        ?? null,

    /* director 2 */
    'fullnameadn'      => $_POST['fullnameadn']      ?? null,
    'designationadn'   => $_POST['designationadn']   ?? null,
    'numberadn'        => $_POST['numberadn']        ?? null,
    'personalemailadn' => $_POST['personalemailadn'] ?? null,
    'aadhaarnumberadn' => $_POST['aadhaarnumberadn'] ?? null,
    'pannumberadn'     => $_POST['pannumberadn']     ?? null,
];

/* 📌 AUDIT — fetch old values BEFORE update */
$oldValues   = getOldRowValues($mysqli, 'business_applications', 'id', $application_id, array_keys($fields));
$admin_email = $_SESSION['user']['email'] ?? 'unknown';

$stmt = $mysqli->prepare("UPDATE business_applications SET
    fullname=?,
    designation=?,
    number=?,
    personalemail=?,
    aadhaarnumber=?,
    pannumber=?,
    fullnameadn=?,
    designationadn=?,
    numberadn=?,
    personalemailadn=?,
    aadhaarnumberadn=?,
    pannumberadn=?,
    onboarding_step=2
    WHERE id=?");

$stmt->bind_param(
    "sssssssssssss",
    $fields['fullname'],
    $fields['designation'],
    $fields['number'],
    $fields['personalemail'],
    $fields['aadhaarnumber'],
    $fields['pannumber'],
    $fields['fullnameadn'],
    $fields['designationadn'],
    $fields['numberadn'],
    $fields['personalemailadn'],
    $fields['aadhaarnumberadn'],
    $fields['pannumberadn'],
    $application_id
);

if ($stmt->execute()) {

    /* 🔥 LOG changed fields */
    logRowChanges(
        $mysqli,
        'business_applications',
        $application_id,
        $oldValues,
        $fields,
        $admin_email
    );

    echo json_encode([
        "status" => "success"
    ]);

} else {

    echo json_encode([
        "status"  => "error",
        "message" => $stmt->error
    ]);
}
