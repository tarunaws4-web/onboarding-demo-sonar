<?php
/**
 * ============================================================================
 *  STAFF session/blocking actions — ADMIN ONLY.
 *
 *  POST action=
 *    force_logout  user_id          → all active sessions of that user → forced_out
 *    logout_all                     → ALL active staff sessions (except self) → forced_out
 *    block         user_id reason   → users.user_blocked='yes' + force logout
 *    unblock       user_id          → clear block
 *
 *  Sab kuchh audit-logged.
 * ============================================================================ */

session_start();
header('Content-Type: application/json');

require_once '../db.php';
require_once '../auth/kms/kms_config.php';
require_once '../auth/kms/kms_helper.php';
require_once '../audit/audit_helper.php';
require_once '../lib/permissions_helper.php';
require_once '../lib/staff_sessions_helper.php';
perm_ensure_schema();
ss_ensure_schema($mysqli);

if (!isset($_SESSION['user']) || !is_admin_session()) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'message' => 'Admin only']);
    exit;
}

$actor   = strtolower(trim((string)($_SESSION['user']['email'] ?? 'admin')));
$selfId  = (int)($_SESSION['user']['id'] ?? 0);
$action  = strtolower(trim((string)($_POST['action'] ?? '')));
$userId  = (int)($_POST['user_id'] ?? 0);
$reason  = trim((string)($_POST['reason'] ?? ''));
if (strlen($reason) > 300) $reason = substr($reason, 0, 300);

function ssa_audit(mysqli $mysqli, string $actor, string $action, string $field, string $old, string $new): void
{
    try {
        if (function_exists('createAuditLog')) {
            createAuditLog($mysqli, 'STAFF', $actor, $action, 'users / staff_sessions', $field, $old, $new);
        }
    } catch (\Throwable $e) { error_log('[ssa_audit] ' . $e->getMessage()); }
}

/* ── force_logout (one user) ── */
if ($action === 'force_logout') {
    if ($userId <= 0) { echo json_encode(['ok' => false, 'message' => 'user_id required']); exit; }
    $st = $mysqli->prepare("UPDATE staff_sessions SET status = 'forced_out' WHERE user_id = ? AND status = 'active'");
    $st->bind_param("i", $userId);
    $st->execute();
    $n = $st->affected_rows;
    $st->close();
    ssa_audit($mysqli, $actor, 'STAFF_FORCE_LOGOUT', 'user_id=' . $userId, 'active', "forced_out ($n session(s))");
    echo json_encode(['ok' => true, 'message' => $n > 0 ? "Logged out $n active session(s)" : 'No active sessions found']);
    exit;
}

/* ── logout_all (everyone except self) ── */
if ($action === 'logout_all') {
    $st = $mysqli->prepare("UPDATE staff_sessions SET status = 'forced_out' WHERE status = 'active' AND user_id != ?");
    $st->bind_param("i", $selfId);
    $st->execute();
    $n = $st->affected_rows;
    $st->close();
    ssa_audit($mysqli, $actor, 'STAFF_FORCE_LOGOUT_ALL', 'all users (except self)', 'active', "forced_out ($n session(s))");
    echo json_encode(['ok' => true, 'message' => "Logged out $n active session(s) (everyone except you)"]);
    exit;
}

/* ── block ── */
if ($action === 'block') {
    if ($userId <= 0) { echo json_encode(['ok' => false, 'message' => 'user_id required']); exit; }
    if ($userId === $selfId) { echo json_encode(['ok' => false, 'message' => 'You cannot block your own account']); exit; }
    if (strlen($reason) < 5) { echo json_encode(['ok' => false, 'message' => 'Reason required (min 5 chars)']); exit; }

    $st = $mysqli->prepare("UPDATE users SET user_blocked = 'yes', blocked_at = NOW(), block_reason = ?, blocked_by = ? WHERE id = ? LIMIT 1");
    $st->bind_param("ssi", $reason, $actor, $userId);
    $ok = $st->execute();
    $st->close();
    if (!$ok) { echo json_encode(['ok' => false, 'message' => 'DB update failed']); exit; }

    /* kill all active sessions too */
    $st = $mysqli->prepare("UPDATE staff_sessions SET status = 'forced_out' WHERE user_id = ? AND status = 'active'");
    $st->bind_param("i", $userId);
    $st->execute();
    $st->close();

    ssa_audit($mysqli, $actor, 'STAFF_BLOCK', 'user_id=' . $userId, '', 'blocked · reason: ' . $reason);
    echo json_encode(['ok' => true, 'message' => 'User blocked & logged out']);
    exit;
}

/* ── unblock ── */
if ($action === 'unblock') {
    if ($userId <= 0) { echo json_encode(['ok' => false, 'message' => 'user_id required']); exit; }
    $st = $mysqli->prepare("UPDATE users SET user_blocked = NULL, blocked_at = NULL, block_reason = NULL, blocked_by = NULL WHERE id = ? LIMIT 1");
    $st->bind_param("i", $userId);
    $ok = $st->execute();
    $st->close();
    ssa_audit($mysqli, $actor, 'STAFF_UNBLOCK', 'user_id=' . $userId, 'blocked', 'unblocked');
    echo json_encode(['ok' => $ok ? true : false, 'message' => $ok ? 'User unblocked' : 'DB update failed']);
    exit;
}

echo json_encode(['ok' => false, 'message' => 'Unknown action']);
