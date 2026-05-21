<?php
/* ============================================================
   📌 save_business_gst_details.php

   Step 22 → "Verify Business Details" form Continue button
   Fields saved (all KMS encrypted) + audit logged:
     - businessname
     - gststatus
     - nob (Nature of Business)
     - doi (Date of Incorporation, Y-m-d)
     - gst_verified = 'verified'   (also set as part of this step)
============================================================ */

include '../db.php';
include '../auth/kms/kms_config.php';
include '../auth/kms/kms_helper.php';
include '../audit/audit_helper.php';

session_start();
header('Content-Type: application/json');


/* ── application_id ── session se utha, fallback POST ── */
$application_id = $_SESSION['admin_update_id'] ?? '';
if (empty($application_id) && !empty($_POST['application_id'])) {
    $application_id = $_POST['application_id'];
}

if (empty($application_id)) {
    echo json_encode(["status" => "error", "message" => "Application ID missing"]);
    exit;
}

$admin_email = $_SESSION['user']['email'] ?? 'unknown';


/* ── input fields ── */
$businessname = trim($_POST['businessname'] ?? '');
$gststatus    = trim($_POST['gststatus']    ?? '');
$nob          = trim($_POST['nob']          ?? '');
$doi          = trim($_POST['doi']          ?? '');

/* DOI optional sanity — input type=date returns YYYY-MM-DD */
if ($doi !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $doi)) {
    echo json_encode(["status" => "error", "message" => "Invalid DOI format"]);
    exit;
}


/* ── KMS encrypt each ── */
$enc_businessname = encryptData($businessname);
$enc_gststatus    = encryptData($gststatus);
$enc_nob          = encryptData($nob);
$enc_doi          = encryptData($doi);
$enc_gst_verified = encryptData('verified');


/* ── new values map for audit ── */
$newFields = [
    'businessname'  => $enc_businessname,
    'gststatus'     => $enc_gststatus,
    'nob'           => $enc_nob,
    'doi'           => $enc_doi,
    'gst_verified'  => $enc_gst_verified,
];


/* ── 📌 AUDIT — fetch old values ── */
$oldValues = getOldRowValues(
    $mysqli,
    'business_applications',
    'id',
    $application_id,
    array_keys($newFields)
);


/* ── UPDATE (prepared) ── */
$query = "UPDATE business_applications
          SET businessname=?, gststatus=?, nob=?, doi=?, gst_verified=?
          WHERE id=?";

$stmt = $mysqli->prepare($query);

if (!$stmt) {
    echo json_encode(["status" => "error", "message" => $mysqli->error]);
    exit;
}

$stmt->bind_param(
    "ssssss",
    $enc_businessname,
    $enc_gststatus,
    $enc_nob,
    $enc_doi,
    $enc_gst_verified,
    $application_id
);

if ($stmt->execute()) {

    /* 📌 AUDIT — log changed fields */
    logRowChanges(
        $mysqli,
        'business_applications',
        $application_id,
        $oldValues,
        $newFields,
        $admin_email
    );

    echo json_encode([
        "status"        => "success",
        "message"       => "Business details saved",
        "businessname"  => $businessname,
        "gststatus"     => $gststatus,
        "nob"           => $nob,
        "doi"           => $doi
    ]);

} else {

    echo json_encode([
        "status"  => "error",
        "message" => $stmt->error
    ]);
}

$stmt->close();
