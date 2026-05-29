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


/* 🔥 application_id session se utha, agar empty/missing ho to POST se fallback */
$application_id = $_SESSION['admin_update_id'] ?? '';
if (empty($application_id) && !empty($_POST['application_id'])) {
    $application_id = $_POST['application_id'];
}

if (empty($application_id)) {
    echo json_encode(["status" => "error", "message" => "Application ID missing"]);
    exit;
}

$admin_email = $_SESSION['user']['email'] ?? 'unknown';

$uploadedFiles = [];

/* 🔥 allowed file column whitelist (only valid column names — protects against second-order SQLi) */
$allowedDocCols = [
    'aadhaarfile','personalpanfile','photograph','addressfile','signatorysignfile',
    'coifile','moafile','aoafile','brfile','udyamfile',
    'gstinfile','businesspanfile','bofile','rentfile','annexurebfile',
    'cancelledchequefile',
    'aadhaaradnfile','personalpanadnfile','signatoryphotoadnfile','addressadnfile','signatorysignadnfile'
];

foreach ($_FILES as $field => $file) {

    if ($file['error'] !== 0) continue;
    if (!in_array($field, $allowedDocCols, true)) continue;

    $originalName = basename($file['name']);
    $ext          = pathinfo($originalName, PATHINFO_EXTENSION);

    /* 🔥 admin re-upload tracking — date suffix taki audit me file change pata chale */
    $dateStamp    = date('d_m_Y');
    $fileName     = $application_id . "_" . $field . "_" . $dateStamp . "." . $ext;
    $tmpPath      = $file['tmp_name'];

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

        $uploadedFiles[$field] = $result['ObjectURL'];

    } catch (AwsException $e) {

        echo json_encode([
            "status"  => "error",
            "message" => $e->getMessage()
        ]);
        exit;
    }
}


if (!empty($uploadedFiles)) {

    /* 📌 AUDIT — fetch old doc URLs BEFORE update */
    $oldDocs = getOldRowValues($mysqli, 'business_documents', 'application_id', $application_id, array_keys($uploadedFiles));

    /* 🔥 use prepared statement to avoid SQL injection on URL values */
    $setParts = [];
    $params   = [];
    $types    = '';
    foreach ($uploadedFiles as $col => $url) {
        $setParts[] = "`$col`=?";
        $params[]   = $url;
        $types     .= 's';
    }
    $params[] = $application_id;
    $types   .= 's';

    $sql  = "UPDATE business_documents SET " . implode(",", $setParts) . " WHERE application_id=?";
    $stmt = $mysqli->prepare($sql);

    if ($stmt) {
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $stmt->close();

        /* 🔥 LOG doc changes */
        logRowChanges($mysqli, 'business_documents', $application_id, $oldDocs, $uploadedFiles, $admin_email);
    }
}


mysqli_query($mysqli, "
    UPDATE business_applications
    SET onboarding_step=4
    WHERE id='" . mysqli_real_escape_string($mysqli, $application_id) . "'
");


echo json_encode(["status" => "success"]);
