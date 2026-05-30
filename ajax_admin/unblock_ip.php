<?php
/**
 * ============================================================================
 *  Unblock an IP from the blocked_ips table — admin only.
 *  Accepts merchant_id (we'll resolve their last_failed_login_ip),
 *  OR an explicit ip / ip_hash.
 * ============================================================================ */

session_start();
header('Content-Type: application/json');
header('Cache-Control: no-store, no-cache, must-revalidate');

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../auth/kms/kms_config.php';
require_once __DIR__ . '/../auth/kms/kms_helper.php';
require_once __DIR__ . '/../audit/audit_helper.php';
require_once __DIR__ . '/../lib/security_helper.php';

if (!isset($_SESSION['user'])) {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit;
}
require_once __DIR__ . '/../lib/permissions_helper.php';
perm_ensure_schema();
if (!has_perm('act_unblock_ip')) {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => "You don't have permission to unblock IPs."]);
    exit;
}

$adminEmail  = $_SESSION['user']['email'] ?? 'unknown';
$merchant_id = trim($_POST['merchant_id'] ?? '');
$ip          = trim($_POST['ip'] ?? '');

/* Resolve IP from merchant_id if needed */
if ($ip === '' && $merchant_id !== '') {
    if ($s = $mysqli->prepare("SELECT last_failed_login_ip FROM merchant_info WHERE merchant_id = ? LIMIT 1")) {
        $s->bind_param("s", $merchant_id);
        $s->execute();
        $r = $s->get_result()->fetch_assoc();
        $s->close();
        if ($r && !empty($r['last_failed_login_ip'])) {
            $ip = (string) decryptData($r['last_failed_login_ip']);
        }
    }
}

if ($ip === '') {
    echo json_encode(['status' => 'error', 'message' => 'IP not found for this merchant']);
    exit;
}

try {
    $h = sec_ip_hash($ip);
    $s = $mysqli->prepare("DELETE FROM blocked_ips WHERE ip_hash = ?");
    $s->bind_param("s", $h);
    $s->execute();
    $aff = $s->affected_rows;
    $s->close();

    try {
        createAuditLog(
            $mysqli,
            $merchant_id ? ('MERCHANT_' . $merchant_id) : 'IP_UNBLOCK',
            $adminEmail,
            'IP_UNBLOCK',
            'blocked_ips',
            'ip',
            $ip,
            'unblocked'
        );
    } catch (\Throwable $e) {}

    echo json_encode([
        'status'   => 'success',
        'message'  => $aff > 0 ? 'IP unblocked.' : 'IP was not currently blocked.',
        'affected' => $aff
    ]);
} catch (\Throwable $e) {
    echo json_encode(['status' => 'error', 'message' => 'Failed: ' . $e->getMessage()]);
}
