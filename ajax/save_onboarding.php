<?php

include '../db.php';
session_start();
header('Content-Type:application/json');

$step=$_POST['step'];
$app_id=$_SESSION['merchant_info']['application_id'];

if($step==1){

$fullname=$_POST['fullname'];

$stmt=$mysqli->prepare("
UPDATE business_applications
SET fullname=?,onboarding_step=1
WHERE id=?
");

$stmt->bind_param("ss",$fullname,$app_id);

$stmt->execute();

echo json_encode(["status"=>"success"]);
exit;

}



if($step==2){

$payment_on=$_POST['payment_on'];

$stmt=$mysqli->prepare("
UPDATE business_applications
SET nob=?,onboarding_step=2
WHERE id=?
");

$stmt->bind_param("ss",$payment_on,$app_id);

$stmt->execute();

echo json_encode(["status"=>"success"]);
exit;

}



if($step==3){

$entity=$_POST['entity'];

$stmt=$mysqli->prepare("
UPDATE business_applications
SET entity=?,onboarding_step=3
WHERE id=?
");

$stmt->bind_param("ss",$entity,$app_id);

$stmt->execute();

echo json_encode(["status"=>"success"]);
exit;

}

