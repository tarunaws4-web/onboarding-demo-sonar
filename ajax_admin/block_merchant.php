<?php
/**
 * ============================================================================
 *  Block / Unblock a merchant.  Admin-only, password-protected.
 *
 *  On BLOCK   → merchant_info.merchant_blocked='yes', records admin + time,
 *               also force-logs out all their active sessions so they can't
 *               continue using a stale tab.
 *  On UNBLOCK → merchant_info.merchant_blocked='no'.
 * ============================================================================
 */

session_start();
header('Content-Type: application/json');
header('Cache-Control: no-store, no-cache, must-revalidate');

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../auth/kms/kms_config.php';
require_once __DIR__ . '/../auth/kms/kms_helper.php';
require_once __DIR__ . '/../audit/audit_helper.php';

/* 🔐 must be logged-in staff with block-merchant permission */
if (!isset($_SESSION['user'])) {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit;
}
require_once __DIR__ . '/../lib/permissions_helper.php';
perm_ensure_schema();
if (!has_perm('act_block_merchant')) {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => "You don't have permission to block / unblock merchants."]);
    exit;
}

$merchant_id = trim($_POST['merchant_id'] ?? '');
$password    = trim($_POST['password']    ?? '');
$action      = strtolower(trim($_POST['action']  ?? ''));   // 'block' | 'unblock'
$reason      = trim($_POST['reason']      ?? '');

$adminId     = (int)($_SESSION['user']['id']    ?? 0);
$adminEmail  = $_SESSION['user']['email']       ?? 'unknown';

if ($merchant_id === '' || $password === '' || !in_array($action, ['block', 'unblock'], true)) {
    echo json_encode(['status' => 'error', 'message' => 'merchant_id, password and action required']);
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

/* fetch merchant */
$stmt = $mysqli->prepare("SELECT merchant_id, application_id, merchant_blocked FROM merchant_info WHERE merchant_id = ? LIMIT 1");
$stmt->bind_param("s", $merchant_id);
$stmt->execute();
$mer = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$mer) {
    echo json_encode(['status' => 'error', 'message' => 'Merchant not found']);
    exit;
}

$application_id = $mer['application_id'] ?? '';
$currentlyBlocked = strtolower(trim((string)($mer['merchant_blocked'] ?? 'no'))) === 'yes';

$encAdminEmail = encryptData($adminEmail);

$mysqli->begin_transaction();
try {

    if ($action === 'block') {

        if ($currentlyBlocked) {
            $mysqli->rollback();
            echo json_encode(['status' => 'error', 'message' => 'Merchant is already blocked']);
            exit;
        }

        /* mark blocked */
        $u1 = $mysqli->prepare("
            UPDATE merchant_info
               SET merchant_blocked = 'yes',
                   blocked_by_admin = ?,
                   blocked_at       = NOW(),
                   block_reason     = ?,
                   unblocked_at     = NULL
             WHERE merchant_id = ?
             LIMIT 1
        ");
        $u1->bind_param("sss", $encAdminEmail, $reason, $merchant_id);
        $u1->execute();
        $u1->close();

        /* force-logout all their active sessions */
        $u2 = $mysqli->prepare("UPDATE user_sessions SET status='logged_out' WHERE merchant_id = ? AND status = 'active'");
        $u2->bind_param("s", $merchant_id);
        $u2->execute();
        $u2->close();

        try {
            createAuditLog(
                $mysqli,
                $application_id ?: ('MERCHANT_' . $merchant_id),
                $adminEmail,
                'MERCHANT_BLOCK',
                'merchant_info',
                'merchant_blocked',
                'no',
                json_encode(['blocked' => 'yes', 'reason' => $reason], JSON_UNESCAPED_UNICODE)
            );
        } catch (\Throwable $e) {
            error_log('[MERCHANT-BLOCK audit] ' . $e->getMessage());
        }

        $mysqli->commit();
        echo json_encode([
            'status'  => 'success',
            'message' => 'Merchant blocked and all sessions terminated.',
            'blocked' => 'yes'
        ]);

    } else { /* unblock */

        if (!$currentlyBlocked) {
            $mysqli->rollback();
            echo json_encode(['status' => 'error', 'message' => 'Merchant is not blocked']);
            exit;
        }

        $u1 = $mysqli->prepare("
            UPDATE merchant_info
               SET merchant_blocked       = 'no',
                   unblocked_at           = NOW(),
                   failed_login_attempts  = 0,
                   login_lockout_until    = NULL
             WHERE merchant_id = ?
             LIMIT 1
        ");
        $u1->bind_param("s", $merchant_id);
        $u1->execute();
        $u1->close();

        try {
            createAuditLog(
                $mysqli,
                $application_id ?: ('MERCHANT_' . $merchant_id),
                $adminEmail,
                'MERCHANT_UNBLOCK',
                'merchant_info',
                'merchant_blocked',
                'yes',
                'no'
            );
        } catch (\Throwable $e) {
            error_log('[MERCHANT-UNBLOCK audit] ' . $e->getMessage());
        }

        $mysqli->commit();
        echo json_encode([
            'status'  => 'success',
            'message' => 'Merchant unblocked.',
            'blocked' => 'no'
        ]);
    }

} catch (\Throwable $e) {
    $mysqli->rollback();
    /* F-14: no raw exception to client */
    error_log('[block_merchant] ' . $e->getMessage());
    echo json_encode(['status' => 'error', 'message' => 'Action failed. Please try again.']);
}
