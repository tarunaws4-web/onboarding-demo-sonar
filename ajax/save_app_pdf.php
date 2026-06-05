<?php
/**
 * ============================================================================
 *  Save application PDF on FINAL SUBMIT (merchant flow).
 *
 *  Same logic as ajax_admin/upload_kyc_pdf.php (pgonboard flow), but:
 *    - merchant session allowed (their own application only)
 *    - saves encrypted URL into business_applications.app_url (auto-add col)
 *    - also mirrors into business_documents.app_file (same as admin flow,
 *      so pgonboard "Agreement PDF" keeps working with the same file)
 *
 *  Called silently from a hidden iframe:
 *  merchants/merchant_application.php?auto_pdf_upload=2 → posts PDF blob here.
 * ============================================================================ */

session_start();
include '../db.php';
include '../auth/kms/kms_config.php';
include '../auth/kms/kms_helper.php';
include '../auth/aws_config.php';

use Aws\Exception\AwsException;

header('Content-Type: application/json');

/* 🐛 entry log — confirms the request reached this endpoint */
error_log('[save_app_pdf] hit. merchant=' . (isset($_SESSION['merchant_info']) ? 'yes' : 'no')
        . ' file=' . (isset($_FILES['pdf']) ? $_FILES['pdf']['error'] : 'none'));

/* 🔐 MERCHANT session (or admin/staff) */
$isMerchant = isset($_SESSION['merchant_info']) && !empty($_SESSION['merchant_info']['application_id']);
$isStaff    = isset($_SESSION['user']);
if (!$isMerchant && !$isStaff) {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit;
}

/* 📤 File check */
if (!isset($_FILES['pdf']) || $_FILES['pdf']['error'] !== UPLOAD_ERR_OK) {
    echo json_encode(['status' => 'error', 'message' => 'PDF upload failed']);
    exit;
}

/* application id — merchant is locked to their OWN application */
if ($isMerchant) {
    $application_id = (string) $_SESSION['merchant_info']['application_id'];
} else {
    $application_id = trim($_POST['application_id'] ?? '');
}
if (!$application_id || !preg_match('/^[A-Z0-9_]+$/i', $application_id)) {
    echo json_encode(['status' => 'error', 'message' => 'Invalid Application ID']);
    exit;
}

$tmp  = $_FILES['pdf']['tmp_name'];
$mime = mime_content_type($tmp);
if ($mime !== 'application/pdf') {
    echo json_encode(['status' => 'error', 'message' => 'Only PDF allowed']);
    exit;
}

/* 🔥 fixed name — same as admin flow, overwrite = always latest */
$fileName = $application_id . '_application.pdf';
$key      = $_ENV['AWS_BUCKET_FOLDER'] . $fileName;

try {
    $s3->putObject([
        'Bucket'               => $bucket,
        'Key'                  => $key,
        'SourceFile'           => $tmp,
        'ContentType'          => 'application/pdf',
        'ServerSideEncryption' => 'AES256',
    ]);

    $fileUrl = $_ENV['AWS_BASE_URL'] . $key;
    $encUrl  = encryptData($fileUrl);

    /* ── 1. business_applications.app_url (auto-add column) ── */
    $r = @mysqli_query($mysqli, "SHOW COLUMNS FROM business_applications LIKE 'app_url'");
    if ($r) {
        if (mysqli_num_rows($r) === 0) {
            @mysqli_query($mysqli, "ALTER TABLE business_applications ADD COLUMN app_url TEXT NULL");
        }
        mysqli_free_result($r);
    }
    $st = $mysqli->prepare("UPDATE business_applications SET app_url = ? WHERE id = ? LIMIT 1");
    if ($st) { $st->bind_param("ss", $encUrl, $application_id); $st->execute(); $st->close(); }

    /* ── 2. mirror into business_documents.app_file (same as admin flow) ── */
    $check = $mysqli->prepare("SELECT id FROM business_documents WHERE application_id = ? LIMIT 1");
    if ($check) {
        $check->bind_param("s", $application_id);
        $check->execute();
        $check->store_result();
        $exists = $check->num_rows > 0;
        $check->close();
        if ($exists) {
            $u = $mysqli->prepare("UPDATE business_documents SET app_file = ? WHERE application_id = ?");
            if ($u) { $u->bind_param("ss", $encUrl, $application_id); $u->execute(); $u->close(); }
        } else {
            $i = $mysqli->prepare("INSERT INTO business_documents (application_id, app_file) VALUES (?, ?)");
            if ($i) { $i->bind_param("ss", $application_id, $encUrl); $i->execute(); $i->close(); }
        }
    }

    echo json_encode([
        'status'  => 'success',
        'url'     => $fileUrl,
        'name'    => $fileName,
        'message' => 'Application PDF saved to S3 + app_url (encrypted)'
    ]);

} catch (AwsException $e) {
    echo json_encode(['status' => 'error', 'message' => 'S3 upload failed', 'error' => $e->getAwsErrorMessage()]);
} catch (\Throwable $e) {
    error_log('[save_app_pdf] ' . $e->getMessage());
    echo json_encode(['status' => 'error', 'message' => 'Server error']);
}
