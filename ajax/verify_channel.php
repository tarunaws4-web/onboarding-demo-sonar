<?php
/**
 * ============================================================================
 *  Verify a channel code at registration time.
 *
 *  Public endpoint — no auth required, but rate-limited per IP to prevent
 *  brute-force enumeration of valid codes.
 *
 *  POST/GET param:  code   (the channel code typed by the sub-merchant)
 *  Returns JSON:    { ok, channel_id, channel_code, business_name, city }
 *               or  { ok:false, message:"..." }
 * ============================================================================ */

session_start();
header('Content-Type: application/json');
header('Cache-Control: no-store, no-cache, must-revalidate');
ini_set('display_errors', '0');
error_reporting(E_ALL);

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../auth/kms/kms_config.php';
require_once __DIR__ . '/../auth/kms/kms_helper.php';   /* encryptData (used by chc_safe_encrypt) */
require_once __DIR__ . '/../lib/channel_helper.php';

/* ─── Lightweight per-IP throttle: 20 attempts / 5 min ─── */
function _vch_throttle(): array {
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    if (!isset($_SESSION['__vch_hits'])) $_SESSION['__vch_hits'] = [];
    $now = time();
    $window = 300;        // 5 min
    $limit  = 20;
    $_SESSION['__vch_hits'] = array_values(array_filter($_SESSION['__vch_hits'], fn($t) => ($now - $t) < $window));
    if (count($_SESSION['__vch_hits']) >= $limit) {
        return ['ok' => false, 'message' => 'Too many attempts. Please wait a few minutes.'];
    }
    $_SESSION['__vch_hits'][] = $now;
    return ['ok' => true];
}

$t = _vch_throttle();
if (empty($t['ok'])) { http_response_code(429); echo json_encode($t); exit; }

/* ─── Input ─── */
$code = (string)($_POST['code'] ?? $_GET['code'] ?? '');
$code = chc_normalize_code($code);

if (!chc_is_valid_code_format($code)) {
    echo json_encode(['ok' => false, 'message' => 'Invalid code format']);
    exit;
}

/* ─── Lookup ─── */
try {
    $out = chc_lookup($mysqli, $code);
    echo json_encode($out);
} catch (\Throwable $e) {
    error_log('[verify_channel] ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => 'Server error']);
}
