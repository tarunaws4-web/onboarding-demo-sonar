<?php
/**
 * ============================================================================
 *  STAFF activity viewer — ADMIN ONLY.
 *  POST user_id → JSON:
 *    sessions : last 20 staff_sessions rows (login history, ip, device …)
 *    audit    : last 50 audit_logs rows by that user's email
 * ============================================================================ */

session_start();
header('Content-Type: application/json');
ini_set('display_errors', '0');
error_reporting(E_ALL);

/* fatal-capture — kabhi HTML error page nahi, hamesha JSON */
$__done = false;
register_shutdown_function(function () {
    global $__done;
    if ($__done) return;
    $e = error_get_last();
    if ($e && in_array($e['type'], [E_ERROR, E_CORE_ERROR, E_COMPILE_ERROR, E_PARSE, E_USER_ERROR], true)) {
        if (!headers_sent()) { http_response_code(500); header('Content-Type: application/json'); }
        echo json_encode(['ok' => false, 'message' => 'Server fatal: ' . $e['message'] . ' @ ' . basename($e['file']) . ':' . $e['line']]);
    }
});

try {

require_once '../db.php';
require_once '../auth/kms/kms_config.php';
require_once '../auth/kms/kms_helper.php';
require_once '../lib/permissions_helper.php';
require_once '../lib/staff_sessions_helper.php';
perm_ensure_schema();
ss_ensure_schema($mysqli);

/* 🔓 KMS safe-decrypt — kms_helper sirf encryptData deta hai, decrypt
   yahan local (same envelope; non-envelope input as-is wapas). */
if (!function_exists('decryptData')) {
    function decryptData($data)
    {
        if (empty($data) || !is_string($data)) return (string)$data;
        global $kmsClient;
        $decoded = json_decode(base64_decode($data), true);
        if (!is_array($decoded) || !isset($decoded['key'], $decoded['ciphertext'], $decoded['iv'], $decoded['tag'])) {
            return $data;   /* not encrypted */
        }
        try {
            $r = $kmsClient->decrypt(['CiphertextBlob' => base64_decode($decoded['key'])]);
            $dec = openssl_decrypt(
                base64_decode($decoded['ciphertext']), 'aes-256-gcm', $r['Plaintext'],
                OPENSSL_RAW_DATA, base64_decode($decoded['iv']), base64_decode($decoded['tag'])
            );
            return $dec !== false ? $dec : '';
        } catch (\Throwable $e) {
            return '';
        }
    }
}

if (!isset($_SESSION['user']) || !is_admin_session()) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'message' => 'Admin only']);
    exit;
}

$userId = (int)($_POST['user_id'] ?? 0);
if ($userId <= 0) {
    echo json_encode(['ok' => false, 'message' => 'user_id required']);
    exit;
}

/* ── user email (decrypted) — audit_logs me actor isi se match hota hai ── */
$email = '';
$username = '';
$st = $mysqli->prepare("SELECT username, email FROM users WHERE id = ? LIMIT 1");
if ($st) {
    $st->bind_param("i", $userId);
    $st->execute();
    $res = $st->get_result()->fetch_assoc();
    $st->close();
    if ($res) {
        $email    = strtolower(trim((string)decryptData($res['email'] ?? '')));
        $username = (string)decryptData($res['username'] ?? '');
    }
}
if ($email === '') {
    echo json_encode(['ok' => false, 'message' => 'User not found']);
    exit;
}

/* ── sessions (last 20) ── */
$sessions = [];
$st = $mysqli->prepare("
    SELECT status, ip_address, device, browser, created_at, last_activity
      FROM staff_sessions
     WHERE user_id = ?
  ORDER BY id DESC
     LIMIT 20
");
if ($st) {
    $st->bind_param("i", $userId);
    $st->execute();
    $res = $st->get_result();
    while ($r = $res->fetch_assoc()) $sessions[] = $r;
    $st->close();
}

/* ── audit logs (last 50, by email) ── */
$audit = [];
$st = $mysqli->prepare("
    SELECT application_id, action_type, table_name, field_name,
           old_value, new_value, ip_address, created_at
      FROM audit_logs
     WHERE admin_email = ?
  ORDER BY created_at DESC
     LIMIT 50
");
if ($st) {
    $st->bind_param("s", $email);
    $st->execute();
    $res = $st->get_result();
    while ($r = $res->fetch_assoc()) {
        /* values may be KMS-encrypted — best-effort decrypt for display */
        $r['old_value'] = (string)decryptData($r['old_value'] ?? '');
        $r['new_value'] = (string)decryptData($r['new_value'] ?? '');
        /* truncate huge blobs */
        if (strlen($r['old_value']) > 220) $r['old_value'] = substr($r['old_value'], 0, 220) . '…';
        if (strlen($r['new_value']) > 220) $r['new_value'] = substr($r['new_value'], 0, 220) . '…';
        $audit[] = $r;
    }
    $st->close();
}

echo json_encode([
    'ok'       => true,
    'user'     => ['id' => $userId, 'name' => $username, 'email' => $email],
    'sessions' => $sessions,
    'audit'    => $audit,
]);
$__done = true;

} catch (\Throwable $e) {
    $__done = true;
    if (!headers_sent()) { http_response_code(500); header('Content-Type: application/json'); }
    echo json_encode(['ok' => false, 'message' => 'Server error: ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine()]);
}
