<?php
/**
 * ============================================================================
 *  GST Declaration consent (proprietorship, no GSTIN).
 *
 *  Called when the merchant ticks "I don't have a GSTIN — I agree to the
 *  GST Declaration" and clicks Skip on the GSTIN step.
 *
 *  Does, atomically from the merchant's POV:
 *    1. Marks business_applications.gst_declaration = 'yes' (+ timestamp)
 *    2. Auto-attaches assets/pdf/gstdeclaration.pdf as the merchant's GST
 *       certificate: copies → uploads/{app}_gst.pdf → S3 (AES256) →
 *       KMS-encrypted URL into business_documents.gstinfile
 *       (same naming + flow as ajax/upload_document.php)
 * ============================================================================ */

session_start();
header('Content-Type: application/json');

include '../db.php';
include '../auth/kms/kms_config.php';
include '../auth/kms/kms_helper.php';
include '../auth/aws_config.php';

use Aws\Exception\AwsException;

/* ── auth: merchant session (or staff with explicit app id) ── */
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
$srcPdf = __DIR__ . '/../assets/pdf/gstdeclaration.pdf';
if (!is_file($srcPdf)) {
    echo json_encode(['status' => 'error', 'message' => 'Declaration PDF not found on server']);
    exit;
}

/* ── 1. consent flag on business_applications (auto-add columns) ── */
foreach (['gst_declaration' => "VARCHAR(5) NULL", 'gst_declaration_at' => "DATETIME NULL"] as $col => $ddl) {
    $r = @mysqli_query($mysqli, "SHOW COLUMNS FROM business_applications LIKE '$col'");
    if ($r) {
        if (mysqli_num_rows($r) === 0) {
            @mysqli_query($mysqli, "ALTER TABLE business_applications ADD COLUMN `$col` $ddl");
        }
        mysqli_free_result($r);
    }
}
$st = $mysqli->prepare("UPDATE business_applications SET gst_declaration = 'yes', gst_declaration_at = NOW() WHERE id = ? LIMIT 1");
if ($st) { $st->bind_param("s", $application_id); $st->execute(); $st->close(); }

/* ── 2. attach the PDF as gstinfile (same flow as upload_document.php) ── */
$uploadDir = "../uploads/";
if (!is_dir($uploadDir)) { mkdir($uploadDir, 0777, true); }

$fileName   = $application_id . "_gst.pdf";       /* alias 'gst' — same as manual upload */
$targetPath = $uploadDir . $fileName;

if (!copy($srcPdf, $targetPath)) {
    echo json_encode(['status' => 'error', 'message' => 'Could not stage declaration file']);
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

    $st = $mysqli->prepare("UPDATE business_documents SET gstinfile = ? WHERE application_id = ? LIMIT 1");
    if ($st) {
        $st->bind_param("ss", $encUrl, $application_id);
        $st->execute();
        $affected = $st->affected_rows;
        $st->close();
        /* row may not exist yet on very early flows — create it */
        if ($affected === 0) {
            $chk = $mysqli->prepare("SELECT application_id FROM business_documents WHERE application_id = ? LIMIT 1");
            if ($chk) {
                $chk->bind_param("s", $application_id);
                $chk->execute(); $chk->store_result();
                $exists = $chk->num_rows > 0;
                $chk->close();
                if (!$exists) {
                    $ins = $mysqli->prepare("INSERT INTO business_documents (application_id, gstinfile) VALUES (?, ?)");
                    if ($ins) { $ins->bind_param("ss", $application_id, $encUrl); $ins->execute(); $ins->close(); }
                }
            }
        }
    }

    if (file_exists($targetPath)) { unlink($targetPath); }

    echo json_encode(['status' => 'success', 'message' => 'Declaration consent saved & document attached']);

} catch (AwsException $e) {
    if (file_exists($targetPath)) { unlink($targetPath); }
    echo json_encode(['status' => 'error', 'message' => 'S3 upload failed', 'error' => $e->getAwsErrorMessage()]);
} catch (\Throwable $e) {
    if (file_exists($targetPath)) { unlink($targetPath); }
    error_log('[gst_declaration_consent] ' . $e->getMessage());
    echo json_encode(['status' => 'error', 'message' => 'Server error — try again']);
}
