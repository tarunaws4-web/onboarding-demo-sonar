<?php
/** Admin-only: allow/deny a specific channel partner to use the sub-merchant
 *  panel. Sets merchant_info.cp_submerchant_allowed (0/1) by merchant_id. */
session_start();
header('Content-Type: application/json');
header('Cache-Control: no-store');
require_once __DIR__ . '/../db.php';
if (function_exists('mysqli_report')) @mysqli_report(MYSQLI_REPORT_OFF);
require_once __DIR__ . '/../lib/permissions_helper.php';
perm_ensure_schema();
@require_once __DIR__ . '/../audit/audit_helper.php';

if (!isset($_SESSION['user'])) { echo json_encode(['status' => 'error', 'message' => 'Unauthorized']); exit; }
/* admin-only — this right belongs to admins alone */
if (!is_admin_session()) {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => 'Admin only']); exit;
}

@mysqli_query($mysqli, "ALTER TABLE merchant_info ADD COLUMN cp_submerchant_allowed TINYINT(1) NOT NULL DEFAULT 0");

$mid = trim((string)($_POST['merchant_id'] ?? ''));
$allow = (int)($_POST['allow'] ?? 0) === 1 ? 1 : 0;
if ($mid === '') { echo json_encode(['status' => 'error', 'message' => 'merchant_id required']); exit; }

$ok = false;
if ($u = $mysqli->prepare("UPDATE merchant_info SET cp_submerchant_allowed = ? WHERE merchant_id = ? LIMIT 1")) {
    $u->bind_param('is', $allow, $mid); $ok = $u->execute(); $u->close();
}
if (!$ok) { echo json_encode(['status' => 'error', 'message' => 'Update failed']); exit; }

$by = strtolower((string)($_SESSION['user']['email'] ?? 'admin'));
if (function_exists('createAuditLog')) {
    try { createAuditLog($mysqli, 'MID_' . $mid, $by, 'CP_SUBMERCHANT_ALLOW', 'merchant_info', 'cp_submerchant_allowed', '', (string)$allow); } catch (\Throwable $e) {}
}
echo json_encode(['status' => 'success', 'allow' => $allow]);
