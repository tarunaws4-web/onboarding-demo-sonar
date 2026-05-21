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

$uploadedFiles = [];


foreach ($_FILES as $field => $file) {

    if ($file['error'] == 0) {

        $originalName = basename($file['name']);
        $ext = pathinfo($originalName, PATHINFO_EXTENSION);

        $fileName = $application_id . "_" . $field . "." . $ext;

        $tmpPath = $file['tmp_name'];

        try {

            $result = $s3->putObject([
                'Bucket' => $bucket,
                'Key' => $_ENV['AWS_BUCKET_FOLDER'] . $fileName,
                'SourceFile' => $tmpPath,
                'ACL' => 'public-read',
                'ContentType' => mime_content_type($tmpPath),
                'ServerSideEncryption' => 'AES256'
            ]);

            $uploadedFiles[$field] = $result['ObjectURL'];

        } catch (AwsException $e) {

            echo json_encode([
                "status" => "error",
                "message" => $e->getMessage()
            ]);
            exit;

        }

    }

}


if (!empty($uploadedFiles)) {

    $set = [];

    foreach ($uploadedFiles as $column => $url) {

        $set[] = "$column='" . $url . "'";

    }

    $sql = "UPDATE business_documents SET " . implode(",", $set) . " WHERE application_id='$application_id'";

    mysqli_query($mysqli, $sql);

}


mysqli_query($mysqli, "
UPDATE business_applications
SET onboarding_step=4
WHERE id='$application_id'
");


echo json_encode(["status" => "success"]);