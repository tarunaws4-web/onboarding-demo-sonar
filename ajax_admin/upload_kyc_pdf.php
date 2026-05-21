<?php
session_start();
include '../db.php';

include '../auth/kms/kms_config.php';
include '../auth/kms/kms_helper.php';

// require __DIR__ . '/../aws/aws-autoloader.php';
include '../auth/aws_config.php';

use Aws\S3\S3Client;
use Aws\Exception\AwsException;

header('Content-Type: application/json');

/* 🔐 ADMIN or MERCHANT session check */
if (
    (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'admin') &&
    !isset($_SESSION['merchant_info'])
) {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit;
}

/* 📤 File check */
if (!isset($_FILES['pdf']) || $_FILES['pdf']['error'] !== UPLOAD_ERR_OK) {
    echo json_encode(['status' => 'error', 'message' => 'PDF upload failed']);
    exit;
}

$application_id = trim($_POST['application_id'] ?? '');

if (!$application_id) {
    echo json_encode(['status' => 'error', 'message' => 'Application ID required']);
    exit;
}

/* 🔒 sanitize — only letters/digits/underscore allowed */
if (!preg_match('/^[A-Z0-9_]+$/i', $application_id)) {
    echo json_encode(['status' => 'error', 'message' => 'Invalid Application ID']);
    exit;
}

$tmp  = $_FILES['pdf']['tmp_name'];
$mime = mime_content_type($tmp);

if ($mime !== 'application/pdf') {
    echo json_encode(['status' => 'error', 'message' => 'Only PDF allowed']);
    exit;
}

/* 🔥 FIXED NAME for tracking — same merchant ka push hoga to overwrite ho jayega (good) */
$fileName = $application_id . '_application.pdf';
$key      = $_ENV['AWS_BUCKET_FOLDER'] . $fileName;

try {
    $s3->putObject([
        'Bucket'               => $bucket,
        'Key'                  => $key,
        'SourceFile'           => $tmp,
        'ContentType'          => 'application/pdf',
        'ServerSideEncryption' => 'AES256'
    ]);

    $fileUrl = "https://uat-static.imoneypg.com/" . $key;

    /* 🔐 ENCRYPT URL via KMS */
    $encUrl = encryptData($fileUrl);

    /* 💾 SAVE in business_documents.app_file (INSERT or UPDATE) */
    $check = $mysqli->prepare("SELECT id FROM business_documents WHERE application_id = ? LIMIT 1");
    $check->bind_param("s", $application_id);
    $check->execute();
    $check->store_result();

    if ($check->num_rows > 0) {

        /* row already exists → UPDATE */
        $upd = $mysqli->prepare("UPDATE business_documents SET app_file = ? WHERE application_id = ?");
        $upd->bind_param("ss", $encUrl, $application_id);
        $upd->execute();
        $upd->close();

    } else {

        /* new row → INSERT */
        $ins = $mysqli->prepare("INSERT INTO business_documents (application_id, app_file) VALUES (?, ?)");
        $ins->bind_param("ss", $application_id, $encUrl);
        $ins->execute();
        $ins->close();
    }
    $check->close();

    echo json_encode([
        'status'  => 'success',
        'url'     => $fileUrl,
        'name'    => $fileName,
        'message' => 'PDF uploaded to S3 + saved in DB (encrypted)'
    ]);

} catch (AwsException $e) {
    echo json_encode([
        'status'  => 'error',
        'message' => 'S3 upload failed: ' . $e->getAwsErrorMessage()
    ]);
} catch (\Throwable $e) {
    echo json_encode([
        'status'  => 'error',
        'message' => 'DB save failed: ' . $e->getMessage()
    ]);
}