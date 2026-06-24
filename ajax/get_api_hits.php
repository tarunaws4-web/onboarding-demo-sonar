<?php
/**
 * ============================================================================
 *  Return every /api/v1/application fetch-hit for a merchant (staff-only).
 *  Accepts pg_merchant_id and/or application_id. Decrypts the stored response
 *  so the side panel / PDF can show "what was requested → what was returned".
 * ============================================================================ */

session_start();
header('Content-Type: application/json');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

require_once __DIR__ . '/../db.php';
@include __DIR__ . '/../auth/kms/kms_config.php';
@include __DIR__ . '/../auth/kms/kms_helper.php';
require_once __DIR__ . '/../lib/api_fetch_log.php';
if (function_exists('mysqli_report')) { @mysqli_report(MYSQLI_REPORT_OFF); }

$role    = strtolower(trim((string)($_SESSION['user']['role'] ?? '')));
$isStaff = isset($_SESSION['user']) && in_array($role, ['admin', 'user'], true);
if (!$isStaff) { http_response_code(403); echo json_encode(['status' => 'error', 'message' => 'Staff only']); exit; }

if (!function_exists('decryptData')) {
    function decryptData($val)
    {
        if (empty($val)) return '';
        if (!is_string($val)) return $val;
        global $kmsClient;
        $decoded = json_decode(base64_decode($val), true);
        if (!is_array($decoded) || !isset($decoded['key'])) return $val;
        try {
            $r = $kmsClient->decrypt(['CiphertextBlob' => base64_decode($decoded['key'])]);
            return openssl_decrypt(
                base64_decode($decoded['ciphertext']), 'aes-256-gcm', $r['Plaintext'],
                OPENSSL_RAW_DATA, base64_decode($decoded['iv']), base64_decode($decoded['tag'])
            ) ?: '';
        } catch (\Throwable $e) { return ''; }
    }
}

$appId = trim((string)($_POST['application_id'] ?? $_GET['application_id'] ?? ''));
$pgId  = trim((string)($_POST['pg_merchant_id'] ?? $_GET['pg_merchant_id'] ?? ''));
if ($appId === '' && $pgId === '') { echo json_encode(['status' => 'error', 'message' => 'id required']); exit; }

api_fetch_log_ensure_schema($mysqli);

$hits = [];
try {
    $sql = "SELECT application_id, pg_merchant_id, ip, user_agent, status_code, result, message, req_app_id, response_enc, created_at
              FROM api_fetch_log
             WHERE application_id = ? OR pg_merchant_id = ? OR req_app_id = ?
             ORDER BY created_at DESC LIMIT 500";
    $st = $mysqli->prepare($sql);
    if ($st) {
        $a = $appId !== '' ? $appId : '~';
        $p = $pgId  !== '' ? $pgId  : '~';
        $st->bind_param('sss', $a, $p, $p);
        $st->execute();
        $rs = $st->get_result();
        while ($row = $rs->fetch_assoc()) {
            $resp = (string)($row['response_enc'] ?? '');
            if ($resp !== '') $resp = (string)decryptData($resp);
            /* pretty-print JSON if it parses */
            $pretty = $resp;
            $j = json_decode($resp, true);
            if (is_array($j)) $pretty = json_encode($j, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            $hits[] = [
                'when'        => !empty($row['created_at']) ? date('d M Y, h:i:s A', strtotime($row['created_at'])) : '',
                'ip'          => (string)$row['ip'],
                'ua'          => (string)$row['user_agent'],
                'status_code' => (int)$row['status_code'],
                'result'      => (string)$row['result'],
                'message'     => (string)$row['message'],
                'req_app_id'  => (string)$row['req_app_id'],
                'response'    => $pretty,
            ];
        }
        $st->close();
    }
} catch (\Throwable $e) {
    error_log('[get_api_hits] ' . $e->getMessage());
}

echo json_encode(['status' => 'success', 'count' => count($hits), 'hits' => $hits]);
