<?php
/**
 * ============================================================================
 *  Log a KYC PDF download.
 *
 *  Called (fire-and-forget) from merchants/merchant_application.php when a
 *  user/admin clicks "Download KYC PDF". Writes an audit_logs row so the
 *  download is traceable (who, which application, when, from where).
 * ============================================================================ */

session_start();
header('Content-Type: application/json');
header('Cache-Control: no-store');

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../audit/audit_helper.php';

$application_id = trim((string)($_POST['application_id'] ?? ''));
$fileName       = trim((string)($_POST['file'] ?? ''));

if ($application_id === '') {
    /* fall back to the merchant session's application id if not posted */
    $application_id = (string)($_SESSION['merchant_info']['application_id'] ?? '');
}
if ($application_id === '') {
    echo json_encode(['status' => 'error', 'message' => 'application_id missing']);
    exit;
}

/* ── who is downloading? staff (users) takes priority, else merchant ── */
if (!empty($_SESSION['user']) && is_array($_SESSION['user'])) {
    $actor = (string)($_SESSION['user']['email'] ?? 'staff');
    $who   = 'staff';
} elseif (!empty($_SESSION['merchant_info']) && is_array($_SESSION['merchant_info'])) {
    $mi    = $_SESSION['merchant_info'];
    $actor = (string)($mi['email'] ?? $mi['username'] ?? $mi['application_id'] ?? 'merchant');
    $who   = 'merchant';
} else {
    $actor = 'guest';
    $who   = 'guest';
}

$note = 'KYC application PDF downloaded by ' . $who
      . ($fileName !== '' ? ' (' . $fileName . ')' : '');

try {
    createAuditLog(
        $mysqli,
        $application_id,
        $actor,
        'KYC_PDF_DOWNLOAD',
        'business_applications',
        $application_id,
        '',
        $note
    );
    echo json_encode(['status' => 'success']);
} catch (\Throwable $e) {
    error_log('[log_kyc_download] ' . $e->getMessage());
    echo json_encode(['status' => 'error', 'message' => 'log failed']);
}
