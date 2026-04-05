<?php

// error_reporting(E_ALL);
// ini_set('display_errors',1);

header('Content-Type: application/json');

include '../db.php';
session_start();

if(!isset($_POST['application_id'])){
    echo json_encode([
        "status"=>"error",
        "message"=>"Application ID missing"
    ]);
    exit;
}

$application_id = $_SESSION['merchant_info']['application_id'];

$entity = $_POST['entity'] ?? null;
$gstin = $_POST['gstin'] ?? null;
$doi = $_POST['doi'] ?? null;
$nob = $_POST['nob'] ?? null;
$businesscategory = $_POST['businesscategory'] ?? null;
$businesssubcategory = $_POST['businesssubcategory'] ?? null;
$businessname = $_POST['businessname'] ?? null;
$pan = $_POST['pan'] ?? null;
$registeredbsuiness = $_POST['registeredbsuiness'] ?? null;
$operatingaddress = $_POST['operatingaddress'] ?? null;
$url = $_POST['url'] ?? null;
$applicantname = $_POST['applicantname'] ?? null;
$businessnumber = $_POST['businessnumber'] ?? null;
$alternnumber = $_POST['alternnumber'] ?? null;
$supportemail = $_POST['supportemail'] ?? null;


/* DATE FIX */
if(empty($doi)){
    $doi = NULL;
}


$stmt = $mysqli->prepare("UPDATE business_applications SET

entity=?,
gstin=?,
doi=?,
nob=?,
businesscategory=?,
businesssubcategory=?,
businessname=?,
pan=?,
registeredbsuiness=?,
operatingaddress=?,
url=?,
applicantname=?,
businessnumber=?,
alternnumber=?,
supportemail=?,
onboarding_step=1

WHERE id=?");

if(!$stmt){
    echo json_encode([
        "status"=>"error",
        "message"=>$mysqli->error
    ]);
    exit;
}


$stmt->bind_param(
"ssssssssssssssss",
$entity,
$gstin,
$doi,
$nob,
$businesscategory,
$businesssubcategory,
$businessname,
$pan,
$registeredbsuiness,
$operatingaddress,
$url,
$applicantname,
$businessnumber,
$alternnumber,
$supportemail,
$application_id
);

if($stmt->execute()){

    echo json_encode([
        "status"=>"success"
    ]);

}else{

    echo json_encode([
        "status"=>"error",
        "message"=>$stmt->error
    ]);

}