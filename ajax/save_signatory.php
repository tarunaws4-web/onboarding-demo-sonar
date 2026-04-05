<?php

// error_reporting(E_ALL);
// ini_set('display_errors', 1);

header('Content-Type: application/json');

include '../db.php';
session_start();

if (!isset($_POST['application_id'])) {
    echo json_encode([
        "status" => "error",
        "message" => "Application ID missing"
    ]);
    exit;
}

$application_id = $_SESSION['merchant_info']['application_id'];


// director 1
$fullname = $_POST['fullname'] ?? null;
$designation = $_POST['designation'] ?? null;
$number = $_POST['number'] ?? null;
$personalemail = $_POST['personalemail'] ?? null;
$aadhaarnumber = $_POST['aadhaarnumber'] ?? null;
$pannumber = $_POST['pannumber'] ?? null;


// director 2
$fullnameadn = $_POST['fullnameadn'] ?? null;
$designationadn = $_POST['designationadn'] ?? null;
$numberadn = $_POST['numberadn'] ?? null;
$personalemailadn = $_POST['personalemailadn'] ?? null;
$aadhaarnumberadn = $_POST['aadhaarnumberadn'] ?? null;
$pannumberadn = $_POST['pannumberadn'] ?? null;



$stmt = $mysqli->prepare("UPDATE business_applications SET

fullname=?,
designation=?,
number=?,
personalemail=?,
aadhaarnumber=?,
pannumber=?,

fullnameadn=?,
designationadn=?,
numberadn=?,
personalemailadn=?,
aadhaarnumberadn=?,
pannumberadn=?,

onboarding_step=2

WHERE id=?");


$stmt->bind_param(
    "sssssssssssss",

    $fullname,
    $designation,
    $number,
    $personalemail,
    $aadhaarnumber,
    $pannumber,

    $fullnameadn,
    $designationadn,
    $numberadn,
    $personalemailadn,
    $aadhaarnumberadn,
    $pannumberadn,

    $application_id

);


if ($stmt->execute()) {

    echo json_encode([
        "status" => "success"
    ]);

} else {

    echo json_encode([
        "status" => "error",
        "message" => $stmt->error
    ]);

}