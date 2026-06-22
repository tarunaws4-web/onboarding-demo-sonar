<?php
/**
 * Merchant-side chat endpoint.
 *  action = fetch | send | seen | unread
 *  - merchant session only, locked to its own application_id
 *  - text + (optional) image/document attachment → S3 (AES256) → KMS-encrypted URL
 */
session_start();
header('Content-Type: application/json');
date_default_timezone_set('Asia/Kolkata');   /* IST — chat timestamps match real local time */
ini_set('display_errors', '0');

include '../db.php';
include '../auth/kms/kms_config.php';
include '../auth/kms/kms_helper.php';
require_once '../lib/settings_helper.php';
require_once '../lib/chat_helper.php';

if (!isset($_SESSION['merchant_info']) || empty($_SESSION['merchant_info']['application_id'])) {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']); exit;
}
if (!chat_enabled()) { echo json_encode(['ok' => false, 'message' => 'Chat is currently disabled', 'disabled' => true]); exit; }

$appId      = (string) $_SESSION['merchant_info']['application_id'];
$merchantId = (string) ($_SESSION['merchant_info']['merchant_id'] ?? '');
$label      = (string) ($_SESSION['merchant_info']['username'] ?? 'Merchant');
$action     = strtolower(trim((string)($_POST['action'] ?? $_GET['action'] ?? 'fetch')));

chat_touch_thread($mysqli, $appId, $merchantId !== '' ? $merchantId : null);
chat_mark_presence($mysqli, $appId);                       // any call = merchant is online now

/* ---------- FETCH ---------- */
if ($action === 'fetch') {
    $after = (int)($_GET['after'] ?? $_POST['after'] ?? 0);
    $meta  = chat_thread_meta($mysqli, $appId);
    $clear = (int)($meta['merchant_clear_after_id'] ?? 0);  // after a close, merchant starts fresh
    $from  = max($after, $clear);
    chat_mark_seen($mysqli, $appId, 'merchant');            // clear unread counter
    chat_set_seen_ptr($mysqli, $appId, 'merchant');         // record read-receipt pointer
    echo json_encode([
        'ok'        => true,
        'messages'  => chat_fetch($mysqli, $appId, $from),
        'seen_upto' => (int)($meta['staff_seen_msg_id'] ?? 0),  // how far staff has read my msgs
        'status'    => $meta['status'] ?? 'open',
        'peer_typing' => chat_is_typing($meta['staff_typing_at'] ?? null),  // support currently typing?
    ]); exit;
}

/* ---------- TYPING ping (merchant is typing) ---------- */
if ($action === 'typing') {
    chat_set_typing($mysqli, $appId, 'merchant');
    echo json_encode(['ok' => true]); exit;
}

/* ---------- UNREAD (for the bubble badge) ---------- */
if ($action === 'unread') {
    echo json_encode(['ok' => true, 'unread' => chat_merchant_unread($mysqli, $appId)]); exit;
}

/* ---------- SEEN ---------- */
if ($action === 'seen') {
    chat_mark_seen($mysqli, $appId, 'merchant');
    echo json_encode(['ok' => true]); exit;
}

/* ---------- SEND (text and/or attachment) ---------- */
if ($action === 'send') {
    $body = trim((string)($_POST['body'] ?? ''));
    if (strlen($body) > 4000) $body = substr($body, 0, 4000);

    $attachUrl = ''; $attachType = ''; $attachName = '';

    if (isset($_FILES['file']) && $_FILES['file']['error'] === UPLOAD_ERR_OK) {
        $ext = strtolower(pathinfo((string)$_FILES['file']['name'], PATHINFO_EXTENSION));
        $allowed = chat_allowed_exts();
        if (!in_array($ext, $allowed, true)) {
            echo json_encode(['ok' => false, 'message' => 'File type not allowed (' . implode(', ', $allowed) . ')']); exit;
        }
        if ((int)($_FILES['file']['size'] ?? 0) > chat_max_bytes()) {
            echo json_encode(['ok' => false, 'message' => 'File too large']); exit;
        }
        $isImage    = in_array($ext, ['jpg','jpeg','png','webp','gif'], true);
        $attachType = $isImage ? 'image' : 'document';

        include '../auth/aws_config.php';
        $tmp      = $_FILES['file']['tmp_name'];
        $fileName = $appId . '_chat_' . time() . '_' . random_int(1000, 9999) . '.' . $ext;
        $uploadDir = __DIR__ . '/../uploads/';
        if (!is_dir($uploadDir)) @mkdir($uploadDir, 0775, true);
        $target = $uploadDir . $fileName;
        if (!@move_uploaded_file($tmp, $target) && !@copy($tmp, $target)) {
            echo json_encode(['ok' => false, 'message' => 'Could not save file']); exit;
        }
        try {
            $s3->putObject([
                'Bucket' => $bucket,
                'Key'    => $_ENV['AWS_BUCKET_FOLDER'] . $fileName,
                'SourceFile' => $target,
                'ContentType' => mime_content_type($target),
                'ServerSideEncryption' => 'AES256',
            ]);
            $attachUrl  = $_ENV['AWS_BASE_URL'] . $_ENV['AWS_BUCKET_FOLDER'] . $fileName;
            $attachName = (string) $_FILES['file']['name'];
        } catch (\Throwable $e) {
            if (file_exists($target)) @unlink($target);
            echo json_encode(['ok' => false, 'message' => 'Upload failed']); exit;
        }
        if (file_exists($target)) @unlink($target);
    }

    if ($body === '' && $attachUrl === '') { echo json_encode(['ok' => false, 'message' => 'Type a message']); exit; }

    $r = chat_send($mysqli, $appId, 'merchant', $label, $body, $attachUrl, $attachType, $attachName);
    echo json_encode($r); exit;
}

echo json_encode(['ok' => false, 'message' => 'Unknown action']);
