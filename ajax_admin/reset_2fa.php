<?php
/** Admin: reset/disable a specific user's 2FA (clears secret + backup codes).
 *  After this the user has no 2FA; if org-wide 2FA is mandatory they will be
 *  forced to set it up again on next login. Admin-only. */
session_start();
header('Content-Type: application/json');
header('Cache-Control: no-store');
require_once __DIR__ . '/../db.php';
if (function_exists('mysqli_report')) @mysqli_report(MYSQLI_REPORT_OFF);
require_once __DIR__ . '/../lib/permissions_helper.php';
perm_ensure_schema();
require_once __DIR__ . '/../auth/totp_lib.php';
@require_once __DIR__ . '/../audit/audit_helper.php';

if (!isset($_SESSION['user'])) { echo json_encode(['status' => 'error', 'message' => 'Unauthorized']); exit; }
if (!is_admin_session() && !has_perm('act_manage_users')) {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => "You don't have permission to reset 2FA."]); exit;
}

totp_ensure_schema($mysqli);
$uid = (int)($_POST['uid'] ?? 0);
if ($uid <= 0) { echo json_encode(['status' => 'error', 'message' => 'uid required']); exit; }

$ok = false;
if ($u = $mysqli->prepare("UPDATE users SET totp_enabled = 0, totp_secret = NULL, totp_backup = NULL, totp_setup_at = NULL WHERE id = ? LIMIT 1")) {
    $u->bind_param('i', $uid); $ok = $u->execute(); $u->close();
}
if (!$ok) { echo json_encode(['status' => 'error', 'message' => 'Could not reset 2FA']); exit; }

$by = strtolower((string)($_SESSION['user']['email'] ?? 'admin'));
if (function_exists('createAuditLog')) {
    try { createAuditLog($mysqli, 'USER_' . $uid, $by, 'RESET_2FA', 'users', 'totp_enabled', '1', '0'); } catch (\Throwable $e) {}
}

echo json_encode(['status' => 'success', 'message' => '2FA has been reset for this user.']);
