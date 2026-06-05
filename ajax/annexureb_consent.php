<?php
/**
 * ============================================================================
 *  Annexure B terms acceptance.
 *
 *  Called when the merchant ticks "I accept the terms" on the Annexure B
 *  step and clicks Continue. No manual upload — the standard Annexure B
 *  PDF is auto-attached as their annexurebfile (same flow/naming as
 *  ajax/upload_document.php: alias 'annexureb').
 *
 *    1. business_applications.annexureb_consent = 'yes' (+ timestamp)
 *    2. assets/pdf/ANNEXUREB.pdf → uploads/{app}_annexureb.pdf → S3 (AES256)
 *       → KMS-encrypted URL → business_documents.annexurebfile
 * ============================================================================ */

session_start();
header('Content-Type: application/json');

include '../db.php';
include '../auth/kms/kms_config.php';
include '../auth/kms/kms_helper.php';
include '../auth/aws_config.php';

use Aws\Exception\AwsException;

/* ── auth ── */
if (!empty($_SESSION['merchant_info']['application_id'])) {
    $application_id = $_SESSION['merchant_info']['application_id'];
} elseif (!empty($_SESSION['user']) && !empty($_POST['application_id'])) {
    $application_id = preg_replace('/[^a-zA-Z0-9_\-]/', '', (string) $_POST['application_id']);
} else {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit;
}
if ($application_id === '') {
    echo json_encode(['status' => 'error', 'message' => 'Application ID missing']);
    exit;
}

/* ── source PDF ── */
$srcPdf = __DIR__ . '/../assets/pdf/ANNEXUREB.pdf';
if (!is_file($srcPdf)) {
    echo json_encode(['status' => 'error', 'message' => 'Annexure B PDF not found on server']);
    exit;
}

/* ── 1. consent flag (auto-add columns) ── */
foreach (['annexureb_consent' => "VARCHAR(5) NULL", 'annexureb_consent_at' => "DATETIME NULL"] as $col => $ddl) {
    $r = @mysqli_query($mysqli, "SHOW COLUMNS FROM business_applications LIKE '$col'");
    if ($r) {
        if (mysqli_num_rows($r) === 0) {
            @mysqli_query($mysqli, "ALTER TABLE business_applications ADD COLUMN `$col` $ddl");
        }
        mysqli_free_result($r);
    }
}
$st = $mysqli->prepare("UPDATE business_applications SET annexureb_consent = 'yes', annexureb_consent_at = NOW() WHERE id = ? LIMIT 1");
if ($st) { $st->bind_param("s", $application_id); $st->execute(); $st->close(); }

/* ── 2. attach PDF as annexurebfile ── */
$uploadDir = "../uploads/";
if (!is_dir($uploadDir)) { mkdir($uploadDir, 0777, true); }

$fileName   = $application_id . "_annexureb.pdf";   /* alias 'annexureb' — same as manual upload */
$targetPath = $uploadDir . $fileName;

if (!copy($srcPdf, $targetPath)) {
    echo json_encode(['status' => 'error', 'message' => 'Could not stage Annexure B file']);
    exit;
}

try {
    $s3->putObject([
        'Bucket'               => $bucket,
        'Key'                  => $_ENV['AWS_BUCKET_FOLDER'] . $fileName,
        'SourceFile'           => $targetPath,
        'ContentType'          => 'application/pdf',
        'ServerSideEncryption' => 'AES256',
    ]);

    $fileUrl = $_ENV['AWS_BASE_URL'] . $_ENV['AWS_BUCKET_FOLDER'] . $fileName;
    $encUrl  = encryptData($fileUrl);

    $st = $mysqli->prepare("UPDATE business_documents SET annexurebfile = ? WHERE application_id = ? LIMIT 1");
    if ($st) {
        $st->bind_param("ss", $encUrl, $application_id);
        $st->execute();
        $affected = $st->affected_rows;
        $st->close();
        if ($affected === 0) {
            $chk = $mysqli->prepare("SELECT application_id FROM business_documents WHERE application_id = ? LIMIT 1");
            if ($chk) {
                $chk->bind_param("s", $application_id);
                $chk->execute(); $chk->store_result();
                $exists = $chk->num_rows > 0;
                $chk->close();
                if (!$exists) {
                    $ins = $mysqli->prepare("INSERT INTO business_documents (application_id, annexurebfile) VALUES (?, ?)");
                    if ($ins) { $ins->bind_param("ss", $application_id, $encUrl); $ins->execute(); $ins->close(); }
                }
            }
        }
    }

    if (file_exists($targetPath)) { unlink($targetPath); }

    echo json_encode(['status' => 'success', 'message' => 'Terms accepted & Annexure B attached']);

} catch (AwsException $e) {
    if (file_exists($targetPath)) { unlink($targetPath); }
    echo json_encode(['status' => 'error', 'message' => 'S3 upload failed', 'error' => $e->getAwsErrorMessage()]);
} catch (\Throwable $e) {
    if (file_exists($targetPath)) { unlink($targetPath); }
    error_log('[annexureb_consent] ' . $e->getMessage());
    echo json_encode(['status' => 'error', 'message' => 'Server error — try again']);
}
