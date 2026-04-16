<?php
session_start();
include '../../db.php';

header('Content-Type: application/json');

$appId = $_SESSION['merchant_info']['application_id'] ?? '';

if (!$appId) {
    echo json_encode([
        "status" => "error",
        "message" => "Application ID missing"
    ]);
    exit;
}

$query = "UPDATE business_applications 
          SET 
            kyc_status_auth1 = 'pending',
            kyc_locked_auth1 = 'no'
          WHERE id = '$appId'";

if (mysqli_query($mysqli, $query)) {

    echo json_encode([
        "status" => "success"
    ]);

} else {

    echo json_encode([
        "status" => "error",
        "message" => mysqli_error($mysqli)
    ]);
}