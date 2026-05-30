<?php
session_start();
header('Content-Type: application/json');

require_once 'db.php';
include 'auth/kms/kms_config.php';
include 'auth/kms/kms_helper.php';
include 'audit/audit_helper.php';

/* ============================================================
   🔐 ADMIN AUTH
============================================================ */
if (!isset($_SESSION['user']) || !is_array($_SESSION['user'])) {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit;
}
require_once __DIR__ . '/lib/permissions_helper.php';
perm_ensure_schema();
if (!has_perm('act_manage_users')) {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => "You don't have permission to delete users."]);
    exit;
}

/* ============================================================
   📥 INPUT
============================================================ */
$targetId  = intval($_POST['id']       ?? 0);
$password  = trim($_POST['password']   ?? '');

$currentAdminId    = (int)($_SESSION['user']['id']    ?? 0);
$currentAdminEmail = $_SESSION['user']['email']       ?? 'unknown';

if (!$targetId || $password === '') {
    echo json_encode(['status' => 'error', 'message' => 'Target ID and password required']);
    exit;
}

/* ❌ self-delete blocked */
if ($targetId === $currentAdminId) {
    echo json_encode(['status' => 'error', 'message' => 'You cannot delete your own account']);
    exit;
}

/* ============================================================
   🔐 VERIFY ADMIN PASSWORD (using current admin's record)
============================================================ */
$stmt = $mysqli->prepare("SELECT password FROM users WHERE id = ? LIMIT 1");
$stmt->bind_param("i", $currentAdminId);
$stmt->execute();
$u = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$u || empty($u['password'])) {
    echo json_encode(['status' => 'error', 'message' => 'Admin record not found']);
    exit;
}

if (!password_verify($password, $u['password'])) {
    echo json_encode(['status' => 'error', 'message' => 'Incorrect password']);
    exit;
}

/* ============================================================
   📸 SNAPSHOT (for audit log)
============================================================ */
$snapStmt = $mysqli->prepare("SELECT id, username, email, role, created_at, created_by FROM users WHERE id = ? LIMIT 1");
$snapStmt->bind_param("i", $targetId);
$snapStmt->execute();
$snap = $snapStmt->get_result()->fetch_assoc();
$snapStmt->close();

if (!$snap) {
    echo json_encode(['status' => 'error', 'message' => 'User not found']);
    exit;
}

/* decrypt for audit readability */
$snapDecoded = [
    'id'         => $snap['id'],
    'username'   => safe($snap['username']),
    'email'      => safe($snap['email']),
    'role'       => $snap['role'],
    'created_at' => $snap['created_at'],
    'created_by' => safe($snap['created_by'])
];

/* ============================================================
   🗑 DELETE
============================================================ */
$delStmt = $mysqli->prepare("DELETE FROM users WHERE id = ?");
$delStmt->bind_param("i", $targetId);

if ($delStmt->execute()) {

    /* 📌 AUDIT log */
    try {
        createAuditLog(
            $mysqli,
            'USER_' . $targetId,
            $currentAdminEmail,
            'PERMANENT_DELETE',
            'users',
            '__row__',
            json_encode($snapDecoded, JSON_UNESCAPED_UNICODE),
            ''
        );
    } catch (\Throwable $e) {
        error_log("[USER-DELETE] audit fail: " . $e->getMessage());
    }

    $delStmt->close();

    echo json_encode([
        'status'  => 'success',
        'message' => 'User permanently deleted'
    ]);

} else {
    $err = $delStmt->error;
    $delStmt->close();
    echo json_encode([
        'status'  => 'error',
        'message' => 'Delete failed: ' . $err
    ]);
}
