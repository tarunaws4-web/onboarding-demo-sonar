<?php

// error_reporting(E_ALL);
// ini_set('display_errors', 1);

session_start();

header('Content-Type: application/json');

include '../db.php';

require __DIR__ . '/../aws/aws-autoloader.php';
include '../auth/aws_config.php';

use Aws\S3\S3Client;
use Aws\Exception\AwsException;


if (!isset($_POST['application_id'])) {
    echo json_encode([
        "status" => "error",
        "message" => "Application ID missing"
    ]);
    exit;
}

$application_id = $_SESSION['merchant_info']['application_id'];;

$accountname = $_POST['accountname'] ?? "";
$ifsccode = $_POST['ifsccode'] ?? "";
$bankname = $_POST['bankname'] ?? "";
$branchname = $_POST['branchname'] ?? "";
$accountnumber = $_POST['accountnumber'] ?? "";
$accounttype = $_POST['accounttype'] ?? "";

$cancelledcheque = "";



/* ================= FILE UPLOAD ================= */

if (!empty($_FILES['cancelledchequefile']['name'])) {

    $originalName = basename($_FILES['cancelledchequefile']['name']);
    $ext = pathinfo($originalName, PATHINFO_EXTENSION);

    $fileName = $application_id . "_cancelledcheque." . $ext;

    $tmpPath = $_FILES['cancelledchequefile']['tmp_name'];

    try {

        /* F-46: private + KMS-encrypted */
        $putParams = [
            'Bucket'      => $bucket,
            'Key'         => $_ENV['AWS_BUCKET_FOLDER'] . $fileName,
            'SourceFile'  => $tmpPath,
            'ContentType' => mime_content_type($tmpPath),
            'ServerSideEncryption' => 'aws:kms',
        ];
        if (!empty($_ENV['AWS_KMS_KEY_ID'])) {
            $putParams['SSEKMSKeyId'] = $_ENV['AWS_KMS_KEY_ID'];
        }
        $result = $s3->putObject($putParams);

        $cancelledcheque = $result['ObjectURL'];

    } catch (AwsException $e) {

        echo json_encode([
            "status" => "error",
            "message" => $e->getMessage()
        ]);
        exit;
    }
}



/* ================= BANK DETAILS UPDATE ================= */

$stmt = $mysqli->prepare("
UPDATE business_applications SET

accountname=?,
bankname=?,
branchname=?,
accountnumber=?,
ifsccode=?,
accounttype=?,
onboarding_step=GREATEST(COALESCE(onboarding_step,0), 3)

WHERE id=?
");

$stmt->bind_param(
    "sssssss",
    $accountname,
    $bankname,
    $branchname,
    $accountnumber,
    $ifsccode,
    $accounttype,
    $application_id
);

$stmt->execute();



/* ================= CHEQUE SAVE ================= */

if ($cancelledcheque != "") {

    $stmt2 = $mysqli->prepare("
UPDATE business_documents
SET cancelledchequefile=?
WHERE application_id=?
");

    $stmt2->bind_param(
        "ss",
        $cancelledcheque,
        $application_id
    );

    $stmt2->execute();

}



echo json_encode([
    "status" => "success"
]);