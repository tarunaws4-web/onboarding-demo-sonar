<?php
session_start();
header('Content-Type: application/json');

require_once 'db.php';
include 'auth/kms/kms_config.php';
include 'auth/kms/kms_helper.php';
include 'audit/audit_helper.php';

if (!isset($_SESSION['user'])) {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit;
}
require_once __DIR__ . '/lib/permissions_helper.php';
perm_ensure_schema();
if (!has_perm('act_delete_rejected')) {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => "You don't have permission to delete rejected applications."]);
    exit;
}

$app_id   = trim($_POST['id']       ?? '');
$password = trim($_POST['password'] ?? '');

$adminId    = (int)($_SESSION['user']['id'] ?? 0);
$adminEmail = $_SESSION['user']['email']    ?? 'unknown';

if ($app_id === '' || $password === '') {
    echo json_encode(['status' => 'error', 'message' => 'Application ID and password required']);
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

/* fetch app row — must be rejected_application='yes' to be deletable here */
$rowStmt = $mysqli->prepare("SELECT id, businessname, gstin, pan, rejected_application FROM business_applications WHERE id = ? LIMIT 1");
$rowStmt->bind_param("s", $app_id);
$rowStmt->execute();
$row = $rowStmt->get_result()->fetch_assoc();
$rowStmt->close();

if (!$row) {
    echo json_encode(['status' => 'error', 'message' => 'Application not found']);
    exit;
}

if (strtolower(trim((string)($row['rejected_application'] ?? ''))) !== 'yes') {
    echo json_encode(['status' => 'error', 'message' => 'Only rejected applications can be deleted here']);
    exit;
}

$mysqli->begin_transaction();
try {

    /* delete business_documents */
    $d1 = $mysqli->prepare("DELETE FROM business_documents WHERE application_id = ?");
    $d1->bind_param("s", $app_id);
    $d1->execute();
    $d1->close();

    /* delete gst_return_json */
    $d2 = $mysqli->prepare("DELETE FROM gst_return_json WHERE application_id = ?");
    $d2->bind_param("s", $app_id);
    $d2->execute();
    $d2->close();

    /* delete business_applications */
    $d3 = $mysqli->prepare("DELETE FROM business_applications WHERE id = ?");
    $d3->bind_param("s", $app_id);
    $d3->execute();
    $d3->close();

    /* audit log */
    $snapshot = json_encode([
        'id'           => $row['id'],
        'businessname' => $row['businessname'],
        'gstin'        => $row['gstin'],
        'pan'          => $row['pan']
    ], JSON_UNESCAPED_UNICODE);

    try {
        createAuditLog(
            $mysqli,
            $app_id,
            $adminEmail,
            'REJECTED_APP_DELETE',
            'business_applications',
            '__row__',
            $snapshot,
            ''
        );
    } catch (\Throwable $e) {
        error_log('[REJECTED-DELETE audit] ' . $e->getMessage());
    }

    $mysqli->commit();
    echo json_encode(['status' => 'success', 'message' => 'Rejected application permanently deleted']);

} catch (\Throwable $e) {
    $mysqli->rollback();
    /* F-14: no raw exception to client */
    error_log('[delete_reject_application] ' . $e->getMessage());
    echo json_encode(['status' => 'error', 'message' => 'Delete failed. Please try again.']);
}
