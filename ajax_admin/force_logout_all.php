<?php
/**
 * ============================================================================
 *  Force-logout ALL merchants. Admin-only, password-protected.
 *  Marks every user_sessions row currently 'active' to 'logged_out'.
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
    echo json_encode(['status' => 'error', 'message' => "You don't have permission to force-logout all merchants."]);
    exit;
}

$password   = trim($_POST['password'] ?? '');
$adminId    = (int)($_SESSION['user']['id']    ?? 0);
$adminEmail = $_SESSION['user']['email']       ?? 'unknown';

if ($password === '') {
    echo json_encode(['status' => 'error', 'message' => 'Password required']);
    exit;
}

/* verify admin password */
$stmt = $mysqli->prepare("SELECT password FROM users WHERE id = ? LIMIT 1");
$stmt->bind_param("i", $adminId);
$stmt->execute();
$u = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$u || !password_verify($password, $u['password'])) {
    echo json_encode(['status' => 'error', 'message' => 'Incorrect password']);
    exit;
}

try {
    $r = mysqli_query($mysqli, "UPDATE user_sessions SET status='logged_out' WHERE status='active'");
    $affected = $mysqli->affected_rows;

    try {
        createAuditLog(
            $mysqli,
            'GLOBAL',
            $adminEmail,
            'FORCE_LOGOUT_ALL',
            'user_sessions',
            'status',
            'active',
            'logged_out (' . $affected . ' session' . ($affected === 1 ? '' : 's') . ')'
        );
    } catch (\Throwable $e) {
        error_log('[FORCE-LOGOUT-ALL audit] ' . $e->getMessage());
    }

    echo json_encode([
        'status'   => 'success',
        'message'  => 'All merchants logged out. (' . $affected . ' session' . ($affected === 1 ? '' : 's') . ' affected)',
        'affected' => $affected
    ]);

} catch (\Throwable $e) {
    echo json_encode(['status' => 'error', 'message' => 'Failed: ' . $e->getMessage()]);
}
