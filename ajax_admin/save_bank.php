<?php

session_start();

header('Content-Type: application/json');

include '../db.php';
include '../auth/kms/kms_config.php';
include '../audit/audit_helper.php';

require __DIR__ . '/../aws/aws-autoloader.php';
include '../auth/aws_config.php';

use Aws\S3\S3Client;
use Aws\Exception\AwsException;


if (!isset($_POST['application_id'])) {
    echo json_encode([
        "status"  => "error",
        "message" => "Application ID missing"
    ]);
    exit;
}

$application_id = $_SESSION['admin_update_id'] ?? '';
$admin_email    = $_SESSION['user']['email'] ?? 'unknown';

/* 🔥 bank fields */
$bankFields = [
    'accountname'   => $_POST['accountname']   ?? "",
    'bankname'      => $_POST['bankname']      ?? "",
    'branchname'    => $_POST['branchname']    ?? "",
    'accountnumber' => $_POST['accountnumber'] ?? "",
    'ifsccode'      => $_POST['ifsccode']      ?? "",
    'accounttype'   => $_POST['accounttype']   ?? "",
];

$cancelledcheque = "";


/* ================= FILE UPLOAD ================= */
if (!empty($_FILES['cancelledchequefile']['name'])) {

    $originalName = basename($_FILES['cancelledchequefile']['name']);
    $ext          = pathinfo($originalName, PATHINFO_EXTENSION);
    $fileName     = $application_id . "_cancelledcheque." . $ext;
    $tmpPath      = $_FILES['cancelledchequefile']['tmp_name'];

    try {
        /* F-46: private + KMS encryption */
        $putParams = [
            'Bucket'               => $bucket,
            'Key'                  => $_ENV['AWS_BUCKET_FOLDER'] . $fileName,
            'SourceFile'           => $tmpPath,
            'ContentType'          => mime_content_type($tmpPath),
            'ServerSideEncryption' => 'aws:kms',
        ];
        if (!empty($_ENV['AWS_KMS_KEY_ID'])) {
            $putParams['SSEKMSKeyId'] = $_ENV['AWS_KMS_KEY_ID'];
        }
        $result = $s3->putObject($putParams);

        $cancelledcheque = $result['ObjectURL'];

    } catch (AwsException $e) {

        echo json_encode([
            "status"  => "error",
            "message" => $e->getMessage()
        ]);
        exit;
    }
}


/* 📌 AUDIT — fetch old bank values BEFORE update */
$oldBank = getOldRowValues($mysqli, 'business_applications', 'id', $application_id, array_keys($bankFields));

/* ================= BANK DETAILS UPDATE ================= */
$stmt = $mysqli->prepare("
    UPDATE business_applications SET
        accountname=?,
        bankname=?,
        branchname=?,
        accountnumber=?,
        ifsccode=?,
        accounttype=?,
        onboarding_step=3
    WHERE id=?
");

$stmt->bind_param(
    "sssssss",
    $bankFields['accountname'],
    $bankFields['bankname'],
    $bankFields['branchname'],
    $bankFields['accountnumber'],
    $bankFields['ifsccode'],
    $bankFields['accounttype'],
    $application_id
);

$stmt->execute();

/* 🔥 LOG bank changes */
logRowChanges($mysqli, 'business_applications', $application_id, $oldBank, $bankFields, $admin_email);


/* ================= CHEQUE SAVE ================= */
if ($cancelledcheque != "") {

    /* old cheque url */
    $oldCheque = getOldRowValues($mysqli, 'business_documents', 'application_id', $application_id, ['cancelledchequefile']);

    $stmt2 = $mysqli->prepare("
        UPDATE business_documents
        SET cancelledchequefile=?
        WHERE application_id=?
    ");

    $stmt2->bind_param("ss", $cancelledcheque, $application_id);
    $stmt2->execute();

    /* 🔥 LOG cheque change */
    logRowChanges(
        $mysqli,
        'business_documents',
        $application_id,
        $oldCheque,
        ['cancelledchequefile' => $cancelledcheque],
        $admin_email
    );
}


echo json_encode([
    "status" => "success"
]);
