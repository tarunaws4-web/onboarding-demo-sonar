<?php
/**
 * Admin/staff-side chat endpoint.
 *  action = threads | fetch | send | seen | unread | merchant_info
 *  Gate: logged-in staff with view_messages (admin bypasses).
 */
session_start();
header('Content-Type: application/json');
date_default_timezone_set('Asia/Kolkata');   /* IST — chat timestamps match real local time */
ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('error_log', __DIR__ . '/chat_err.log');
register_shutdown_function(function () {
    $e = error_get_last();
    if ($e && in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        @file_put_contents(__DIR__ . '/chat_err.log', date('c') . ' ' . $e['message'] . ' @ ' . $e['file'] . ':' . $e['line'] . "\n", FILE_APPEND);
        if (!headers_sent()) { http_response_code(500); header('Content-Type: application/json'); }
        echo json_encode(['ok' => false, 'message' => 'FATAL: ' . $e['message']]);
    }
});

require_once '../db.php';
/* PHP 8.1+ mysqli throws by default; keep silent so a stray warning never turns
   a query into an exception (which would empty the inbox / drop a message). */
if (function_exists('mysqli_report')) { @mysqli_report(MYSQLI_REPORT_OFF); }
require_once '../auth/kms/kms_config.php';
require_once '../auth/kms/kms_helper.php';
require_once '../lib/settings_helper.php';
require_once '../lib/permissions_helper.php';
require_once '../audit/audit_helper.php';
require_once '../lib/chat_helper.php';
perm_ensure_schema();

if (!isset($_SESSION['user']) || !is_array($_SESSION['user'])) {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']); exit;
}
if (!is_admin_session() && !has_perm('view_messages')) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'message' => 'No access to Messages']); exit;
}

$staffLabel = (string) ($_SESSION['user']['username'] ?? $_SESSION['user']['email'] ?? 'Support');
$action     = strtolower(trim((string)($_POST['action'] ?? $_GET['action'] ?? 'threads')));

chat_ensure_schema($mysqli);

/* small KMS-aware field decrypt for joined business fields */
$dec = function ($v) { return chat_decrypt((string)$v); };

/* ---------- UNREAD total (sidebar red dot) ---------- */
if ($action === 'unread') {
    echo json_encode(['ok' => true, 'unread' => chat_staff_unread_total($mysqli), 'enabled' => chat_enabled()]); exit;
}

/* ---------- THREADS (inbox list) ---------- */
if ($action === 'threads') {
    $q = trim((string)($_GET['q'] ?? $_POST['q'] ?? ''));
    $rows = [];
    /* chat_threads ONLY — no cross-table JOIN. The new chat_threads table can be
       created with a different collation than business_applications/merchant_info,
       and a column-to-column JOIN then throws "Illegal mix of collations" (query
       fails → empty inbox). Name/status/avatar are fetched per-thread with a bound
       parameter (value comparison → collation-safe). */
    $sql = "SELECT application_id, last_message_at, last_sender, staff_unread,
                   merchant_last_seen, status AS chat_status, business_name AS tbn
              FROM chat_threads
             ORDER BY last_message_at DESC
             LIMIT 100";
    if ($res = @mysqli_query($mysqli, $sql)) {
        while ($r = mysqli_fetch_assoc($res)) {
            $appId = (string)$r['application_id'];
            $name  = trim((string)$dec($r['tbn'] ?? ''));   // name stored on the thread
            $st = ''; $avatar = '';
            if ($info = $mysqli->prepare("SELECT ba.businessname AS bn, ba.status AS st, mi.username AS un, bd.photograph AS s1, bd.signatoryphotoadnfile AS s2 FROM business_applications ba LEFT JOIN merchant_info mi ON mi.application_id = ba.id LEFT JOIN business_documents bd ON bd.application_id = ba.id WHERE ba.id = ? LIMIT 1")) {
                $info->bind_param('s', $appId); $info->execute();
                $ir = $info->get_result()->fetch_assoc(); $info->close();
                if ($ir) {
                    if ($name === '') $name = trim((string)$dec($ir['bn'] ?? '')) ?: trim((string)$dec($ir['un'] ?? ''));
                    $st     = (string)($ir['st'] ?? '');
                    $avatar = trim((string)$dec($ir['s1'] ?? '')) ?: trim((string)$dec($ir['s2'] ?? ''));
                }
            }
            if ($name === '') $name = $appId;
            /* last message preview (decrypt latest row) */
            $preview = '';
            if ($pst = $mysqli->prepare("SELECT body, attach_type FROM chat_messages WHERE application_id=? ORDER BY id DESC LIMIT 1")) {
                $pst->bind_param('s', $appId); $pst->execute();
                $pr = $pst->get_result()->fetch_assoc(); $pst->close();
                if ($pr) {
                    $b = chat_decrypt($pr['body'] ?? '');
                    $preview = $b !== '' ? $b : ('[' . ($pr['attach_type'] ?: 'attachment') . ']');
                }
            }
            $item = [
                'app_id'  => $appId,
                'name'    => $name,
                'avatar'  => $avatar,
                'status'  => $st,
                'unread'  => (int)$r['staff_unread'],
                'at'      => $r['last_message_at'],
                'preview' => mb_substr($preview, 0, 90),
                'online'  => chat_merchant_online($r['merchant_last_seen'] ?? null),
                'closed'  => (strtolower((string)($r['chat_status'] ?? 'open')) === 'closed'),
            ];
            if ($q === '' || stripos($name, $q) !== false || stripos($appId, $q) !== false) {
                $rows[] = $item;
            }
        }
    }
    $canDelete = function_exists('setting_is_on') ? setting_is_on('chat_allow_delete') : false;
    echo json_encode(['ok' => true, 'threads' => $rows, 'unread' => chat_staff_unread_total($mysqli), 'can_delete' => (bool)$canDelete]); exit;
}

/* ---------- DELETE thread (+ all messages) — gated by chat_allow_delete ---------- */
if ($action === 'delete_thread') {
    $appId = trim((string)($_POST['app_id'] ?? ''));
    if ($appId === '') { echo json_encode(['ok' => false, 'message' => 'app_id required']); exit; }
    if (!function_exists('setting_is_on') || !setting_is_on('chat_allow_delete')) {
        echo json_encode(['ok' => false, 'message' => 'Thread deletion is turned off in Settings']); exit;
    }
    $delM = $mysqli->prepare("DELETE FROM chat_messages WHERE application_id = ?");
    if ($delM) { $delM->bind_param('s', $appId); $delM->execute(); $delM->close(); }
    $delT = $mysqli->prepare("DELETE FROM chat_threads WHERE application_id = ?");
    $ok = false;
    if ($delT) { $delT->bind_param('s', $appId); $ok = $delT->execute(); $delT->close(); }
    if ($ok && function_exists('createAuditLog')) {
        $actor = strtolower(trim((string)($_SESSION['user']['email'] ?? $staffLabel)));
        createAuditLog($mysqli, $appId, $actor, 'CHAT_THREAD_DELETED', 'chat_threads', 'thread', $appId, 'deleted');
    }
    echo json_encode(['ok' => (bool)$ok, 'message' => $ok ? 'Thread deleted' : 'Failed']); exit;
}

/* ---------- FETCH one thread ---------- */
if ($action === 'fetch') {
    $appId = trim((string)($_GET['app_id'] ?? $_POST['app_id'] ?? ''));
    if ($appId === '') { echo json_encode(['ok' => false, 'message' => 'app_id required']); exit; }
    $after = (int)($_GET['after'] ?? $_POST['after'] ?? 0);
    $meta  = chat_thread_meta($mysqli, $appId);
    chat_mark_seen($mysqli, $appId, 'staff');               // admin opened → staff side read
    chat_set_seen_ptr($mysqli, $appId, 'staff');            // record staff read-receipt pointer
    echo json_encode([
        'ok'        => true,
        'messages'  => chat_fetch($mysqli, $appId, $after),
        'seen_upto' => (int)($meta['merchant_seen_msg_id'] ?? 0),   // how far merchant has read
        'online'    => chat_merchant_online($meta['merchant_last_seen'] ?? null),
        'status'    => $meta['status'] ?? 'open',
        'peer_typing' => chat_is_typing($meta['merchant_typing_at'] ?? null),  // merchant currently typing?
    ]); exit;
}

/* ---------- TYPING ping (staff is typing) ---------- */
if ($action === 'typing') {
    $appId = trim((string)($_POST['app_id'] ?? ''));
    if ($appId !== '') chat_set_typing($mysqli, $appId, 'staff');
    echo json_encode(['ok' => true]); exit;
}

/* ---------- OLDER messages (lazy load earlier) ---------- */
if ($action === 'older') {
    $appId  = trim((string)($_GET['app_id'] ?? $_POST['app_id'] ?? ''));
    $before = (int)($_GET['before'] ?? $_POST['before'] ?? 0);
    if ($appId === '' || $before <= 0) { echo json_encode(['ok' => false, 'message' => 'bad params']); exit; }
    $msgs = chat_fetch_before($mysqli, $appId, $before, 30);
    echo json_encode(['ok' => true, 'messages' => $msgs, 'has_more' => count($msgs) >= 30]); exit;
}

/* ---------- CLOSE session ---------- */
if ($action === 'close') {
    $appId = trim((string)($_POST['app_id'] ?? ''));
    if ($appId === '') { echo json_encode(['ok' => false, 'message' => 'app_id required']); exit; }
    $ok = chat_close($mysqli, $appId, $staffLabel);
    if ($ok && function_exists('createAuditLog')) {
        $actor = strtolower(trim((string)($_SESSION['user']['email'] ?? $staffLabel)));
        createAuditLog($mysqli, $appId, $actor, 'CHAT_SESSION_CLOSED', 'chat_threads', 'status', 'open', 'closed');
    }
    echo json_encode(['ok' => (bool)$ok, 'message' => $ok ? 'Chat closed' : 'Failed']); exit;
}

/* ---------- SEEN ---------- */
if ($action === 'seen') {
    $appId = trim((string)($_POST['app_id'] ?? ''));
    if ($appId !== '') chat_mark_seen($mysqli, $appId, 'staff');
    echo json_encode(['ok' => true]); exit;
}

/* ---------- SEND (text only from admin; attachments optional later) ---------- */
if ($action === 'send') {
    $appId = trim((string)($_POST['app_id'] ?? ''));
    $body  = trim((string)($_POST['body'] ?? ''));
    if ($appId === '') { echo json_encode(['ok' => false, 'message' => 'app_id required']); exit; }
    if (strlen($body) > 4000) $body = substr($body, 0, 4000);

    $attachUrl = ''; $attachType = ''; $attachName = '';
    if (isset($_FILES['file']) && $_FILES['file']['error'] === UPLOAD_ERR_OK) {
        $ext = strtolower(pathinfo((string)$_FILES['file']['name'], PATHINFO_EXTENSION));
        $allowed = ['jpg','jpeg','png','webp','gif','pdf','doc','docx','xls','xlsx','csv','txt'];
        if (!in_array($ext, $allowed, true)) { echo json_encode(['ok'=>false,'message'=>'File type not allowed']); exit; }
        if ((int)($_FILES['file']['size'] ?? 0) > chat_max_bytes()) { echo json_encode(['ok'=>false,'message'=>'File too large']); exit; }
        $attachType = in_array($ext, ['jpg','jpeg','png','webp','gif'], true) ? 'image' : 'document';

        include '../auth/aws_config.php';
        $tmp = $_FILES['file']['tmp_name'];
        $fileName = $appId . '_chatadmin_' . time() . '_' . random_int(1000,9999) . '.' . $ext;
        $uploadDir = __DIR__ . '/../uploads/';
        if (!is_dir($uploadDir)) @mkdir($uploadDir, 0775, true);
        $target = $uploadDir . $fileName;
        if (!@move_uploaded_file($tmp, $target) && !@copy($tmp, $target)) { echo json_encode(['ok'=>false,'message'=>'Could not save file']); exit; }
        try {
            $s3->putObject(['Bucket'=>$bucket,'Key'=>$_ENV['AWS_BUCKET_FOLDER'].$fileName,'SourceFile'=>$target,
                'ContentType'=>mime_content_type($target),'ServerSideEncryption'=>'AES256']);
            $attachUrl  = $_ENV['AWS_BASE_URL'] . $_ENV['AWS_BUCKET_FOLDER'] . $fileName;
            $attachName = (string) $_FILES['file']['name'];
        } catch (\Throwable $e) { if (file_exists($target)) @unlink($target); echo json_encode(['ok'=>false,'message'=>'Upload failed']); exit; }
        if (file_exists($target)) @unlink($target);
    }

    if ($body === '' && $attachUrl === '') { echo json_encode(['ok' => false, 'message' => 'Type a message']); exit; }
    chat_touch_thread($mysqli, $appId);
    echo json_encode(chat_send($mysqli, $appId, 'staff', $staffLabel, $body, $attachUrl, $attachType, $attachName)); exit;
}

/* ---------- MERCHANT short info (who am I chatting with) ---------- */
if ($action === 'merchant_info') {
    $appId = trim((string)($_POST['app_id'] ?? $_GET['app_id'] ?? ''));
    if ($appId === '') { echo json_encode(['ok' => false, 'message' => 'app_id required']); exit; }
    $info = ['app_id' => $appId];
    $sql = "SELECT ba.businessname, ba.entity, ba.status, ba.kycverification, ba.documentsverification,
                   ba.bankverification, ba.gstin, ba.pan, ba.submitted_at,
                   mi.username, mi.email, mi.phone, mi.merchant_id
              FROM business_applications ba
              LEFT JOIN merchant_info mi ON mi.application_id = ba.id
             WHERE ba.id = ? LIMIT 1";
    if ($st = $mysqli->prepare($sql)) {
        $st->bind_param('s', $appId); $st->execute();
        $r = $st->get_result()->fetch_assoc(); $st->close();
        if ($r) {
            $info += [
                'business' => $dec($r['businessname'] ?? ''),
                'entity'   => $dec($r['entity'] ?? ''),
                'status'   => $r['status'] ?? '',
                'kyc'      => $r['kycverification'] ?? '',
                'docs'     => $r['documentsverification'] ?? '',
                'bank'     => $r['bankverification'] ?? '',
                'gstin'    => $dec($r['gstin'] ?? ''),
                'pan'      => $dec($r['pan'] ?? ''),
                'username' => $dec($r['username'] ?? ''),
                'email'    => $dec($r['email'] ?? ''),
                'phone'    => $dec($r['phone'] ?? ''),
                'merchant_id' => $r['merchant_id'] ?? '',
                'submitted_at' => $r['submitted_at'] ?? '',
            ];
        }
    }
    echo json_encode(['ok' => true, 'info' => $info]); exit;
}

/* ---------- SEARCH merchants to START a new chat ---------- */
if ($action === 'search') {
    $q = trim((string)($_GET['q'] ?? $_POST['q'] ?? ''));
    $out = [];
    if ($q !== '') {
        $ql  = mb_strtolower($q);
        $sql = "SELECT ba.id, ba.businessname, ba.pan, ba.gstin, ba.status AS st,
                       mi.username, mi.phone, mi.email
                  FROM business_applications ba
                  LEFT JOIN merchant_info mi ON mi.application_id = ba.id
                 ORDER BY ba.id DESC
                 LIMIT 600";
        if ($res = @mysqli_query($mysqli, $sql)) {
            while ($r = mysqli_fetch_assoc($res)) {
                $id    = (string)$r['id'];
                $name  = trim((string)$dec($r['businessname'] ?? '')) ?: trim((string)$dec($r['username'] ?? '')) ?: $id;
                $pan   = trim((string)$dec($r['pan'] ?? ''));
                $gst   = trim((string)$dec($r['gstin'] ?? ''));
                $uname = trim((string)$dec($r['username'] ?? ''));
                $phone = trim((string)$dec($r['phone'] ?? ''));
                $email = trim((string)$dec($r['email'] ?? ''));
                $hay = mb_strtolower($id . ' ' . $name . ' ' . $pan . ' ' . $gst . ' ' . $uname . ' ' . $phone . ' ' . $email);
                if (mb_strpos($hay, $ql) === false) continue;
                $out[] = [
                    'app_id' => $id,
                    'name'   => $name,
                    'sub'    => trim($pan . ($gst ? '  ·  ' . $gst : '')) ?: ($uname ?: $email),
                    'status' => $r['st'] ?? '',
                ];
                if (count($out) >= 25) break;
            }
        }
    }
    echo json_encode(['ok' => true, 'results' => $out]); exit;
}

echo json_encode(['ok' => false, 'message' => 'Unknown action']);
