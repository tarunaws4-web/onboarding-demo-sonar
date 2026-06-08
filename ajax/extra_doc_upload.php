<?php
/**
 * ============================================================================
 *  Additional Documents — merchant uploads a requested document.
 *
 *  POST: doc_id + file (pdf/jpg/png/webp)
 *  - merchant session only, locked to their own application
 *  - file → S3 (AES256) → KMS-encrypted URL → merchant_extra_docs.file_url
 *  - row status → 'uploaded'
 * ============================================================================ */

session_start();
header('Content-Type: application/json');

include '../db.php';
include '../auth/kms/kms_config.php';
include '../auth/kms/kms_helper.php';
include '../auth/aws_config.php';
require_once '../lib/extra_docs_helper.php';

use Aws\Exception\AwsException;

xd_ensure_schema($mysqli);

/* merchant session required */
$appId = (string)($_SESSION['merchant_info']['application_id'] ?? '');
if ($appId === '') {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit;
}

$docId = (int)($_POST['doc_id'] ?? 0);
if ($docId <= 0 || !isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
    echo json_encode(['status' => 'error', 'message' => 'Document & file required']);
    exit;
}

/* the row must belong to THIS merchant's application and be open */
$st = $mysqli->prepare("SELECT id, status FROM merchant_extra_docs WHERE id = ? AND application_id = ? LIMIT 1");
$st->bind_param("is", $docId, $appId);
$st->execute();
$row = $st->get_result()->fetch_assoc();
$st->close();
if (!$row) {
    echo json_encode(['status' => 'error', 'message' => 'Request not found for your application']);
    exit;
}
if (in_array(strtolower((string)$row['status']), ['accepted','submitted'], true)) {
    echo json_encode(['status' => 'error', 'message' => 'This document is locked — already submitted']);
    exit;
}

$tmp = $_FILES['file']['tmp_name'];
$ext = strtolower(pathinfo((string)$_FILES['file']['name'], PATHINFO_EXTENSION));
if (!in_array($ext, ['pdf','jpg','jpeg','png','webp'], true)) {
    echo json_encode(['status' => 'error', 'message' => 'Only PDF / JPG / PNG / WEBP allowed']);
    exit;
}
/* max 5 MB */
if ((int)($_FILES['file']['size'] ?? 0) > 5 * 1024 * 1024) {
    echo json_encode(['status' => 'error', 'message' => 'File too large — max 5 MB']);
    exit;
}

$uploadDir = __DIR__ . "/../uploads/";
if (!is_dir($uploadDir)) { @mkdir($uploadDir, 0775, true); }

$fileName   = $appId . "_extradoc_" . $docId . "." . $ext;
$targetPath = $uploadDir . $fileName;

if (!is_writable($uploadDir)) {
    echo json_encode(['status' => 'error', 'message' => 'Server upload folder is not writable']);
    exit;
}
if (!move_uploaded_file($tmp, $targetPath)) {
    /* fallback for non-standard SAPI */
    if (!@copy($tmp, $targetPath)) {
        echo json_encode(['status' => 'error', 'message' => 'Could not save file on server (' . ($_FILES['file']['error'] ?? '?') . ')']);
        exit;
    }
}

try {
    $s3->putObject([
        'Bucket'               => $bucket,
        'Key'                  => $_ENV['AWS_BUCKET_FOLDER'] . $fileName,
        'SourceFile'           => $targetPath,
        'ContentType'          => mime_content_type($targetPath),
        'ServerSideEncryption' => 'AES256',
    ]);
    $fileUrl = $_ENV['AWS_BASE_URL'] . $_ENV['AWS_BUCKET_FOLDER'] . $fileName;
    $encUrl  = encryptData($fileUrl);

    $u = $mysqli->prepare("UPDATE merchant_extra_docs SET file_url = ?, status = 'uploaded', uploaded_at = NOW(), review_note = NULL WHERE id = ? LIMIT 1");
    $u->bind_param("si", $encUrl, $docId);
    $u->execute();
    $u->close();

    if (file_exists($targetPath)) unlink($targetPath);
    echo json_encode(['status' => 'success', 'message' => 'Document uploaded', 'url' => $fileUrl]);

} catch (AwsException $e) {
    if (file_exists($targetPath)) unlink($targetPath);
    error_log('[extra_doc_upload AWS] ' . $e->getAwsErrorMessage());
    echo json_encode(['status' => 'error', 'message' => 'S3 upload failed: ' . $e->getAwsErrorMessage()]);
} catch (\Throwable $e) {
    if (file_exists($targetPath)) unlink($targetPath);
    error_log('[extra_doc_upload] ' . $e->getMessage());
    echo json_encode(['status' => 'error', 'message' => 'Server error: ' . $e->getMessage()]);
}
