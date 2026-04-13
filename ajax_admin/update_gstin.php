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
    gst_verified=''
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
   RESPONSE
========================= */

echo json_encode([
    "status" => "success"
]);