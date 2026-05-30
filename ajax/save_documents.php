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
    echo json_encode(["status" => "error", "message" => "Application ID missing"]);
    exit;
}

$application_id = $_SESSION['merchant_info']['application_id'];

/* ⚙️ Settings — upload limits */
require_once __DIR__ . '/../lib/settings_helper.php';
$__uplMaxMb  = max(1, (int) setting('upload_max_size_mb', '5'));
$__uplMaxB   = $__uplMaxMb * 1024 * 1024;
$__uplAllow  = array_filter(array_map('trim', array_map('strtolower',
                  explode(',', setting('upload_allowed_types', 'pdf,jpg,jpeg,png')))));

$uploadedFiles = [];


foreach ($_FILES as $field => $file) {

    if ($file['error'] == 0) {

        $originalName = basename($file['name']);
        $ext = pathinfo($originalName, PATHINFO_EXTENSION);

        /* 🚫 Enforce admin-set max size + allowed types */
        if ($file['size'] > $__uplMaxB) {
            echo json_encode([
                "status"  => "error",
                "message" => "File '$originalName' is larger than the {$__uplMaxMb} MB limit."
            ]);
            exit;
        }
        if (!empty($__uplAllow) && !in_array(strtolower($ext), $__uplAllow, true)) {
            echo json_encode([
                "status"  => "error",
                "message" => "File type .$ext is not allowed. Allowed: " . implode(', ', $__uplAllow) . "."
            ]);
            exit;
        }

        $fileName = $application_id . "_" . $field . "." . $ext;

        $tmpPath = $file['tmp_name'];

        try {

            /* F-46: remove ACL=public-read; switch SSE to aws:kms.
               Public-read on KYC documents (Aadhaar, PAN, cheque, etc.)
               is a DPDP + RBI breach — they must be private and served
               via short-lived presigned URLs. */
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

            $uploadedFiles[$field] = $result['ObjectURL'];

        } catch (AwsException $e) {

            /* F-14: don't leak AWS error to the client */
            error_log('[save_documents AWS] ' . $e->getMessage());
            echo json_encode([
                "status"  => "error",
                "message" => "File upload failed. Please try again."
            ]);
            exit;

        }

    }

}


/* F-34: whitelist allowed document columns + prepared UPDATE.
   Previously, both column name AND value were interpolated into raw SQL —
   anyone who could control a $_FILES field name owned an SQL identifier
   slot. */
$ALLOWED_DOC_COLUMNS = [
    'aadhaarfile','personalpanfile','photograph','addressfile',
    'coifile','moafile','aoafile','brfile','udyamfile','gstinfile','businesspanfile',
    'bofile','rentfile','annexurebfile','cancelledchequefile',
    'aadhaaradnfile','personalpanadnfile','signatoryphotoadnfile','addressadnfile',
    'signatorysignfile','signatorysignadnfile','app_file'
];

if (!empty($uploadedFiles)) {

    $setParts = [];
    $bindVals = [];
    $bindTypes = '';

    foreach ($uploadedFiles as $column => $url) {
        if (!in_array($column, $ALLOWED_DOC_COLUMNS, true)) {
            error_log('[save_documents] unknown column skipped: ' . $column);
            continue;
        }
        $setParts[]  = "`$column` = ?";
        $bindVals[]  = $url;
        $bindTypes  .= 's';
    }

    if (!empty($setParts)) {
        $bindTypes .= 's';
        $bindVals[] = $application_id;

        $sql  = "UPDATE business_documents SET " . implode(',', $setParts) . " WHERE application_id = ?";
        $stmt = $mysqli->prepare($sql);
        if ($stmt) {
            $stmt->bind_param($bindTypes, ...$bindVals);
            $stmt->execute();
            $stmt->close();
        } else {
            error_log('[save_documents] prepare failed: ' . $mysqli->error);
        }
    }
}

/* prepared update for onboarding_step */
$stepStmt = $mysqli->prepare("UPDATE business_applications SET onboarding_step = 4 WHERE id = ?");
if ($stepStmt) {
    $stepStmt->bind_param("s", $application_id);
    $stepStmt->execute();
    $stepStmt->close();
}

echo json_encode(["status" => "success"]);