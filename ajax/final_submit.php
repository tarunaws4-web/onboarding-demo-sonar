<?php

include "../db.php";

/* 🔥 KMS */
include '../auth/kms/kms_config.php';
include '../auth/kms/kms_helper.php';

session_start();

header('Content-Type: application/json');

/* 🔐 VALIDATION */
if(!isset($_POST['application_id'])){
    echo json_encode([
        "status"=>"error",
        "message"=>"Application ID missing"
    ]);
    exit;
}

$id = $_POST['application_id'];
$place = $_POST['place'] ?? '';

/* 🔐 ONLY THIS FIELD ENCRYPT */
$place = encryptData($place);

/* 🔥 UPDATE QUERY */
$q = mysqli_query($mysqli,"
UPDATE business_applications
SET 
    onboarding_step = '5',
    placevalue = '$place',
    submitted_at = NOW(),

    /* 🔥 NEW FIELDS (PLAIN TEXT) */
    documentsverification = 'In Review',
    bankverification = 'In Review',
    kycverification = 'In Review',
    status = 'In Review'

WHERE id = '$id'
");

if($q){

    echo json_encode([
        "status"=>"success",
        "application_id"=>$id
    ]);

}else{

    echo json_encode([
        "status"=>"error",
        "message"=>mysqli_error($mysqli)
    ]);

}