<?php

include '../db.php';
include '../auth/kms/kms_config.php';
include '../audit/audit_helper.php';

session_start();
header('Content-Type:application/json');


$step        = $_POST['step'] ?? '';
$app_id      = $_SESSION['admin_update_id'] ?? '';
$admin_email = $_SESSION['user']['email'] ?? 'unknown';


if ($step == 1) {

    $fullname = $_POST['fullname'] ?? '';

    /* 📌 AUDIT */
    $oldValues = getOldRowValues($mysqli, 'business_applications', 'id', $app_id, ['fullname']);

    $stmt = $mysqli->prepare("UPDATE business_applications SET fullname=?, onboarding_step=1 WHERE id=?");
    $stmt->bind_param("ss", $fullname, $app_id);
    $stmt->execute();

    /* 🔥 LOG */
    logRowChanges($mysqli, 'business_applications', $app_id, $oldValues, ['fullname' => $fullname], $admin_email);

    echo json_encode(["status" => "success"]);
    exit;
}


if ($step == 2) {

    $payment_on = $_POST['payment_on'] ?? '';

    /* 📌 AUDIT */
    $oldValues = getOldRowValues($mysqli, 'business_applications', 'id', $app_id, ['nob']);

    $stmt = $mysqli->prepare("UPDATE business_applications SET nob=?, onboarding_step=2 WHERE id=?");
    $stmt->bind_param("ss", $payment_on, $app_id);
    $stmt->execute();

    /* 🔥 LOG */
    logRowChanges($mysqli, 'business_applications', $app_id, $oldValues, ['nob' => $payment_on], $admin_email);

    echo json_encode(["status" => "success"]);
    exit;
}


if ($step == 3) {

    $entity = $_POST['entity'] ?? '';

    /* 📌 AUDIT */
    $oldValues = getOldRowValues($mysqli, 'business_applications', 'id', $app_id, ['entity']);

    $stmt = $mysqli->prepare("UPDATE business_applications SET entity=?, onboarding_step=3 WHERE id=?");
    $stmt->bind_param("ss", $entity, $app_id);
    $stmt->execute();

    /* 🔥 LOG */
    logRowChanges($mysqli, 'business_applications', $app_id, $oldValues, ['entity' => $entity], $admin_email);

    echo json_encode(["status" => "success"]);
    exit;
}
