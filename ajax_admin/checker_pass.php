<?php
/**
 * ============================================================================
 *  MAKER-CHECKER: checker final-pass.
 *
 *  POST action=pass  app_id  [comment]
 *    - Gate: admin OR act_checker_pass perm
 *    - Marks business_applications.checker_status='passed' (+ by/at/comment,
 *      columns auto-added). IRREVERSIBLE from UI (no unpass action).
 *    - Audit-logged.
 *
 *  Passed applications appear in verification.php (maker view —
 *  view_verification perm).
 * ============================================================================ */

session_start();
header('Content-Type: application/json');

require_once '../db.php';
require_once '../auth/kms/kms_config.php';
require_once '../auth/kms/kms_helper.php';
require_once '../audit/audit_helper.php';
require_once '../lib/permissions_helper.php';
perm_ensure_schema();

if (!isset($_SESSION['user']) || !is_array($_SESSION['user'])) {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}
if (!is_admin_session() && !has_perm('act_checker_pass')) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'message' => 'Checker permission (act_checker_pass) required']);
    exit;
}

$actor  = strtolower(trim((string)($_SESSION['user']['email'] ?? 'staff')));
$action = strtolower(trim((string)($_POST['action'] ?? 'pass')));
$appId  = trim((string)($_POST['app_id'] ?? ''));
$comment= trim((string)($_POST['comment'] ?? ''));

if ($appId === '' || !preg_match('/^[a-zA-Z0-9_\-]+$/', $appId)) {
    echo json_encode(['ok' => false, 'message' => 'app_id required']);
    exit;
}
if (strlen($comment) > 500) $comment = substr($comment, 0, 500);

/* ── schema (auto-add) ── */
foreach ([
    'checker_status'  => "VARCHAR(20) NULL",      /* 'passed' */
    'checker_by'      => "TEXT NULL",             /* encrypted email */
    'checker_at'      => "DATETIME NULL",
    'checker_comment' => "TEXT NULL",             /* encrypted */
] as $col => $ddl) {
    $r = @mysqli_query($mysqli, "SHOW COLUMNS FROM business_applications LIKE '$col'");
    if ($r) {
        if (mysqli_num_rows($r) === 0) {
            @mysqli_query($mysqli, "ALTER TABLE business_applications ADD COLUMN `$col` $ddl");
        }
        mysqli_free_result($r);
    }
}

if ($action !== 'pass') {
    echo json_encode(['ok' => false, 'message' => 'Unknown action']);
    exit;
}

/* ── fetch + guards ── */
$st = $mysqli->prepare("SELECT id, checker_status FROM business_applications WHERE id = ? LIMIT 1");
$st->bind_param("s", $appId);
$st->execute();
$row = $st->get_result()->fetch_assoc();
$st->close();

if (!$row) {
    echo json_encode(['ok' => false, 'message' => 'Application not found']);
    exit;
}
if (strtolower((string)($row['checker_status'] ?? '')) === 'passed') {
    echo json_encode(['ok' => false, 'message' => 'Already checker-passed — this action cannot be repeated.']);
    exit;
}

/* ── save (encrypted PII) — race-safe via status guard ── */
$encBy      = encryptData($actor);
$encComment = $comment !== '' ? encryptData($comment) : '';

$up = $mysqli->prepare("
    UPDATE business_applications
       SET checker_status  = 'passed',
           checker_by      = ?,
           checker_at      = NOW(),
           checker_comment = ?
     WHERE id = ? AND (checker_status IS NULL OR checker_status = '')
     LIMIT 1
");
$up->bind_param("sss", $encBy, $encComment, $appId);
$ok = $up->execute();
$affected = $up->affected_rows;
$up->close();

if (!$ok || $affected !== 1) {
    echo json_encode(['ok' => false, 'message' => 'Could not save (already passed by someone else?)']);
    exit;
}

/* ── audit ── */
try {
    if (function_exists('createAuditLog')) {
        createAuditLog(
            $mysqli, $appId, $actor,
            'CHECKER_PASS', 'business_applications', 'checker_status',
            '', 'passed' . ($comment !== '' ? (' · comment: ' . $comment) : '')
        );
    }
} catch (\Throwable $e) {
    error_log('[checker_pass audit] ' . $e->getMessage());
}

echo json_encode(['ok' => true, 'message' => 'Application checker-passed', 'app_id' => $appId]);
