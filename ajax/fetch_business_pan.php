<?php

// header('Content-Type: application/json');
ob_start(); // 🔥 start output buffer
session_start();
ini_set('display_errors', 0);
error_reporting(0);

include('../db.php');
include '../auth/kms/kms_config.php';
include '../auth/kms/kms_helper.php';

// ini_set('display_errors', 1);
// error_reporting(0);

$application_id = $_SESSION['merchant_info']['application_id'];
$pan = strtoupper(trim($_POST['pan'] ?? ''));

if(empty($application_id)){
    echo json_encode(["status"=>"error","message"=>"Application ID missing"]);
    exit;
}

if(empty($pan)){
    echo json_encode(["status"=>"error","message"=>"PAN missing"]);
    exit;
}

/* =========================
   FORMAT VALIDATION
========================= */
if(!preg_match('/^[A-Z]{5}[0-9]{4}[A-Z]{1}$/', $pan)){
    echo json_encode(["status"=>"error","message"=>"Invalid PAN format"]);
    exit;
}

if($pan[3] === 'P'){
    echo json_encode(["status"=>"error","message"=>"Personal PAN not allowed"]);
    exit;
}

/* =========================
   DIGIO API CALL
========================= */

$payload = json_encode([
    "id_no" => $pan,
    "name" => "",
    "dob" => "",
    "unique_request_id" => "app_".$application_id."_".time(),
    "is_advanced" => false,
    "listing_type" => "LIST_ONLY"
]);

$curl = curl_init();

curl_setopt_array($curl, [
    CURLOPT_URL => 'https://ext.digio.in:444/v3/client/kyc/fetch_id_data/PAN',
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CUSTOMREQUEST => 'POST',
    CURLOPT_POSTFIELDS => $payload,
    CURLOPT_TIMEOUT => 20,
    CURLOPT_HTTPHEADER => [
        'accept: application/json',
        'content-type: application/json',
        'Authorization: Basic ' . $_ENV['DIGIO_AUTH']
    ],
]);

$response = curl_exec($curl);

if(curl_errno($curl)){
    echo json_encode([
        "status"=>"error",
        "message"=>"Digio API error"
    ]);
    exit;
}

curl_close($curl);

$result = json_decode($response, true);

/* =========================
   RESPONSE VALIDATION
========================= */

if(empty($result)){
    echo json_encode(["status"=>"error","message"=>"Empty API response"]);
    exit;
}

if(($result['status'] ?? '') !== "VALID"){
    echo json_encode([
        "status"=>"error",
        "message"=>"Invalid PAN as per govt records"
    ]);
    exit;
}

/* =========================
   EXTRA FRAUD CHECK 🔥
========================= */

// mismatch check (optional future)
if(empty($result['full_name'])){
    echo json_encode([
        "status"=>"error",
        "message"=>"Name not found"
    ]);
    exit;
}

/* =========================
   ENCRYPT (KMS)
========================= */

$encPan = encryptData($pan);
$encStatus = encryptData($result['status']);
$encName = encryptData($result['full_name']);

/* =========================
   DB UPDATE
========================= */

$update = mysqli_query($mysqli, "
UPDATE business_applications 
SET 
    pan='$encPan',
    pan_status='$encStatus',
    business_pan_name='$encName'
WHERE id='$application_id'
");

if(!$update){
    echo json_encode(["status"=>"error","message"=>"Database error"]);
    exit;
}

/* =========================
   RESPONSE
========================= */

echo json_encode([
    "status"=>"success",
    "name"=>$result['full_name'],
    "panstatus"=>$result['status']
]);