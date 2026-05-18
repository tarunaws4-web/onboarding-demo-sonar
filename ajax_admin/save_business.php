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

/* 🔥 fields being updated (key = column, value = new value from POST) */
$fields = [
    'entity'              => $_POST['entity']              ?? null,
    'gstin'               => $_POST['gstin']               ?? null,
    'doi'                 => empty($_POST['doi']) ? null : $_POST['doi'],
    'nob'                 => $_POST['nob']                 ?? null,
    'businesscategory'    => $_POST['businesscategory']    ?? null,
    'businesssubcategory' => $_POST['businesssubcategory'] ?? null,
    'businessname'        => $_POST['businessname']        ?? null,
    'pan'                 => $_POST['pan']                 ?? null,
    'registeredbsuiness'  => $_POST['registeredbsuiness']  ?? null,
    'operatingaddress'    => $_POST['operatingaddress']    ?? null,
    'url'                 => $_POST['url']                 ?? null,
    'applicantname'       => $_POST['applicantname']       ?? null,
    'businessnumber'      => $_POST['businessnumber']      ?? null,
    'alternnumber'        => $_POST['alternnumber']        ?? null,
    'supportemail'        => $_POST['supportemail']        ?? null,
];

/* 📌 AUDIT — fetch old values BEFORE update */
$oldValues   = getOldRowValues($mysqli, 'business_applications', 'id', $application_id, array_keys($fields));
$admin_email = $_SESSION['user']['email'] ?? 'unknown';

$stmt = $mysqli->prepare("UPDATE business_applications SET
    entity=?,
    gstin=?,
    doi=?,
    nob=?,
    businesscategory=?,
    businesssubcategory=?,
    businessname=?,
    pan=?,
    registeredbsuiness=?,
    operatingaddress=?,
    url=?,
    applicantname=?,
    businessnumber=?,
    alternnumber=?,
    supportemail=?,
    onboarding_step=1
    WHERE id=?");

if (!$stmt) {
    echo json_encode([
        "status"  => "error",
        "message" => $mysqli->error
    ]);
    exit;
}

$stmt->bind_param(
    "ssssssssssssssss",
    $fields['entity'],
    $fields['gstin'],
    $fields['doi'],
    $fields['nob'],
    $fields['businesscategory'],
    $fields['businesssubcategory'],
    $fields['businessname'],
    $fields['pan'],
    $fields['registeredbsuiness'],
    $fields['operatingaddress'],
    $fields['url'],
    $fields['applicantname'],
    $fields['businessnumber'],
    $fields['alternnumber'],
    $fields['supportemail'],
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
