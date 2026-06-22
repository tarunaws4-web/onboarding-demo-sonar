<?php
/**
 * Admin grants/revokes permission for a normal user to perform Video KYC on an
 * application that is already Verified (otherwise VKYC is locked for non-admins).
 * The grant is one-shot: it is consumed (cleared) when a VKYC decision is recorded
 * (see status.php → decide). Admin-only.
 */
define('VKYC_JSON', 1);
require_once __DIR__ . '/_guard.php';
header('Content-Type: application/json');

if (!isset($_SESSION['user']) || !is_admin_session()) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'message' => 'Only an admin can allow Video KYC.']);
    exit;
}

$appId  = trim((string)($_POST['application_id'] ?? $_GET['application_id'] ?? ''));
$action = strtolower(trim((string)($_POST['action'] ?? 'grant')));
if ($appId === '') { echo json_encode(['ok' => false, 'message' => 'application_id required']); exit; }

@mysqli_query($mysqli, "CREATE TABLE IF NOT EXISTS vkyc_allow (application_id VARCHAR(64) NOT NULL PRIMARY KEY, allowed_by VARCHAR(190) NULL, allowed_at DATETIME NULL)");

$by  = strtolower((string)($_SESSION['user']['email'] ?? 'admin'));
$now = date('Y-m-d H:i:s');

if ($action === 'revoke') {
    if ($st = $mysqli->prepare("DELETE FROM vkyc_allow WHERE application_id=?")) { $st->bind_param('s', $appId); $st->execute(); $st->close(); }
    if (function_exists('createAuditLog')) createAuditLog($mysqli, $appId, $by, 'VKYC_ALLOW_REVOKED', 'vkyc_allow', 'application_id', '', $appId);
    echo json_encode(['ok' => true, 'allowed' => false]);
    exit;
}

/* grant */
if ($st = $mysqli->prepare("INSERT INTO vkyc_allow (application_id, allowed_by, allowed_at) VALUES (?,?,?) ON DUPLICATE KEY UPDATE allowed_by=VALUES(allowed_by), allowed_at=VALUES(allowed_at)")) {
    $st->bind_param('sss', $appId, $by, $now); $st->execute(); $st->close();
}
if (function_exists('createAuditLog')) createAuditLog($mysqli, $appId, $by, 'VKYC_ALLOW_GRANTED', 'vkyc_allow', 'application_id', '', $appId);
echo json_encode(['ok' => true, 'allowed' => true]);
