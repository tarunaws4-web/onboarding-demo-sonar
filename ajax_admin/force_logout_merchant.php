<?php
/**
 * ============================================================================
 *  Force-logout a single merchant.  Admin-only.
 *  - Marks ALL of that merchant_id's active user_sessions rows as 'logged_out'
 *  - Next time merchant's browser pings, the session-token check fails
 *    and they are bounced to merchant_login.php.
 * ============================================================================ */

session_start();
header('Content-Type: application/json');
header('Cache-Control: no-store, no-cache, must-revalidate');

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../audit/audit_helper.php';

if (!isset($_SESSION['user'])) {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit;
}
require_once __DIR__ . '/../lib/permissions_helper.php';
perm_ensure_schema();
if (!has_perm('act_force_logout')) {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => "You don't have permission to force-logout merchants."]);
    exit;
}

$merchant_id = trim($_POST['merchant_id'] ?? '');
$adminEmail  = $_SESSION['user']['email'] ?? 'unknown';

if ($merchant_id === '') {
    echo json_encode(['status' => 'error', 'message' => 'merchant_id required']);
    exit;
}

/* application_id for audit context */
$application_id = '';
if ($s = $mysqli->prepare("SELECT application_id FROM merchant_info WHERE merchant_id = ? LIMIT 1")) {
    $s->bind_param("s", $merchant_id);
    $s->execute();
    $r = $s->get_result()->fetch_assoc();
    if ($r) $application_id = $r['application_id'] ?? '';
    $s->close();
}

try {
    $u = $mysqli->prepare("UPDATE user_sessions SET status='logged_out' WHERE merchant_id = ? AND status = 'active'");
    $u->bind_param("s", $merchant_id);
    $u->execute();
    $affected = $u->affected_rows;
    $u->close();

    try {
        createAuditLog(
            $mysqli,
            $application_id ?: ('MERCHANT_' . $merchant_id),
            $adminEmail,
            'FORCE_LOGOUT_MERCHANT',
            'user_sessions',
            'status',
            'active',
            'logged_out (' . $affected . ' session' . ($affected === 1 ? '' : 's') . ')'
        );
    } catch (\Throwable $e) {
        error_log('[FORCE-LOGOUT audit] ' . $e->getMessage());
    }

    echo json_encode([
        'status'  => 'success',
        'message' => $affected > 0 ? ($affected . ' active session' . ($affected === 1 ? '' : 's') . ' logged out.') : 'No active sessions to log out.',
        'affected' => $affected
    ]);

} catch (\Throwable $e) {
    echo json_encode(['status' => 'error', 'message' => 'Failed: ' . $e->getMessage()]);
}
