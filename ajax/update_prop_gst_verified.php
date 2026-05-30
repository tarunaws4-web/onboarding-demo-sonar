<?php

include '../db.php';
include '../auth/kms/kms_config.php';
include '../auth/kms/kms_helper.php';

session_start();

header('Content-Type: application/json');

/* =========================================================
   GET DATA
========================================================= */

$application_id = $_POST['application_id'] ?? '';

$businessname = trim($_POST['businessname'] ?? '');
$gststatus    = trim($_POST['gststatus'] ?? '');
$doi          = trim($_POST['doi'] ?? '');

/* =========================================================
   VALIDATION
========================================================= */

if (empty($application_id)) {

    echo json_encode([
        "status"  => "error",
        "message" => "Application ID missing"
    ]);

    exit;
}

/* =========================================================
   ENCRYPT DATA
========================================================= */

$enc_businessname = encryptData($businessname);
$enc_gststatus    = encryptData($gststatus);
$enc_doi          = encryptData($doi);

$gst_verified     = encryptData("not verified");

/* =========================================================
   UPDATE QUERY
========================================================= */

$query = "UPDATE business_applications SET

    businessname = ?,
    gststatus    = ?,
    doi          = ?,
    gst_verified = ?

WHERE id = ?";

$stmt = $mysqli->prepare($query);

$stmt->bind_param(
    "sssss",
    $enc_businessname,
    $enc_gststatus,
    $enc_doi,
    $gst_verified,
    $application_id
);

/* =========================================================
   EXECUTE
========================================================= */

if ($stmt->execute()) {

    echo json_encode([
        "status"  => "success",
        "message" => "Business details updated successfully"
    ]);

} else {

    echo json_encode([
        "status"  => "error",
        "message" => $stmt->error
    ]);
}
?>