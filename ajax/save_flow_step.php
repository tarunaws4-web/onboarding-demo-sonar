<?php

// error_reporting(E_ALL);
// ini_set('display_errors',1);
session_start();

header('Content-Type: application/json');

include '../db.php';
// session_start();

if(!isset($_POST['application_id']) || !isset($_POST['step'])){
echo json_encode(["status"=>"error","msg"=>"Missing data"]);
exit;
}

$appId = $_SESSION['merchant_info']['application_id'];
$step  = intval($_POST['step']);

$q = mysqli_query($mysqli,"
UPDATE business_applications
SET flow_step='$step'
WHERE id='$appId'
");

if($q){

echo json_encode([
"status"=>"success",
"step"=>$step
]);

}else{

echo json_encode([
"status"=>"error",
"mysql"=>mysqli_error($mysqli)
]);

}