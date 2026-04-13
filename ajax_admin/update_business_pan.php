<?php

header('Content-Type: application/json');
session_start();

include "../db.php";
include '../auth/kms/kms_config.php';
include '../auth/kms/kms_helper.php';


$application_id = $_SESSION['admin_update_id'] ?? '';

/* =========================
   DB UPDATE
========================= */

$update = mysqli_query($mysqli, "
UPDATE business_applications 
SET 
    pan_confirmation=''
WHERE id='$application_id'
");

if(!$update){
    echo json_encode([
        "status"=>"error",
        "message"=>"Database error"
    ]);
    exit;
}

/* =========================
   LOGGING (AUDIT READY 🔥)
========================= */

file_put_contents(
    "../logs/pan_confirm.log",
    date("Y-m-d H:i:s") . " | APP_ID: $application_id | PAN VERIFIED\n",
    FILE_APPEND
);

/* =========================
   RESPONSE
========================= */

echo json_encode([
    "status" => "success"
]);