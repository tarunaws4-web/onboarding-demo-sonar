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
date_default_timezone_set('Asia/Kolkata');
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

/* ── checker checklist — quick OK/Issue/NA per parameter ──
   Keys are whitelisted; values normalised to ok|issue|na. Stored as
   plain JSON (not PII). Maker sees this in the verification view. */
$CHECK_KEYS = ['documents','email','phone','pan','gst','bank','kyc','name'];
$rawChk = $_POST['checklist'] ?? '';
$chkArr = [];
if (is_string($rawChk) && $rawChk !== '') {
    $tmp = json_decode($rawChk, true);
    if (is_array($tmp)) {
        foreach ($CHECK_KEYS as $k) {
            $v = strtolower(trim((string)($tmp[$k] ?? '')));
            if (in_array($v, ['ok','issue','na'], true)) $chkArr[$k] = $v;
        }
    }
}
$checklistJson = !empty($chkArr) ? json_encode($chkArr) : '';

/* ── FLAG decision — checker can set the merchant_flag (FLAG column):
      'pass'  → 'pass'    (green ✓ Pass)
      'flag'  → 'flagged' (red ⚠ Flagged)
   null → leave the existing flag unchanged. ── */
$flagIn  = strtolower(trim((string)($_POST['flag'] ?? '')));
$flagVal = null;
if ($flagIn === 'pass')                              $flagVal = 'pass';
elseif ($flagIn === 'flag' || $flagIn === 'flagged') $flagVal = 'flagged';

/* ── schema (auto-add) ── */
foreach ([
    'checker_status'    => "VARCHAR(20) NULL",      /* 'passed' */
    'checker_by'        => "TEXT NULL",             /* encrypted email */
    'checker_at'        => "DATETIME NULL",
    'checker_comment'   => "TEXT NULL",             /* encrypted */
    'checker_checklist' => "TEXT NULL",             /* plain JSON */
    'flag_by'           => "TEXT NULL",             /* encrypted email — who set the flag */
    'flag_at'           => "DATETIME NULL",         /* when the flag was set */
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
/* ADMIN can re-run the checker even after it's passed; others cannot repeat. */
$__isAdmin = function_exists('is_admin_session') ? is_admin_session() : false;
if (strtolower((string)($row['checker_status'] ?? '')) === 'passed' && !$__isAdmin) {
    echo json_encode(['ok' => false, 'message' => 'Already checker-passed — this action cannot be repeated.']);
    exit;
}

/* ── save (encrypted PII) — race-safe via status guard ── */
$encBy      = encryptData($actor);
$encComment = $comment !== '' ? encryptData($comment) : '';

/* admin may overwrite an existing pass; non-admin only sets a fresh one */
$whereGuard = $__isAdmin ? '' : " AND (checker_status IS NULL OR checker_status = '')";
$up = $mysqli->prepare("
    UPDATE business_applications
       SET checker_status    = 'passed',
           checker_by        = ?,
           checker_at        = NOW(),
           checker_comment   = ?,
           checker_checklist = ?,
           merchant_flag     = COALESCE(?, merchant_flag)
     WHERE id = ?" . $whereGuard . "
     LIMIT 1
");
$up->bind_param("sssss", $encBy, $encComment, $checklistJson, $flagVal, $appId);
$ok = $up->execute();
$affected = $up->affected_rows;
$up->close();

if (!$ok || ($affected !== 1 && !$__isAdmin)) {
    echo json_encode(['ok' => false, 'message' => 'Could not save (already passed by someone else?)']);
    exit;
}

/* ── record WHO set the flag + WHEN (for both Pass and Flag) ── */
if ($flagVal !== null) {
    $encFlagBy = encryptData($actor);
    $fu = $mysqli->prepare("UPDATE business_applications SET flag_by = ?, flag_at = NOW() WHERE id = ? LIMIT 1");
    if ($fu) { $fu->bind_param("ss", $encFlagBy, $appId); $fu->execute(); $fu->close(); }
}

/* ── audit ── */
try {
    if (function_exists('createAuditLog')) {
        createAuditLog(
            $mysqli, $appId, $actor,
            'CHECKER_PASS', 'business_applications', 'checker_status',
            '', 'passed' . ($flagVal ? (' · flag: ' . $flagVal) : '') . ($comment !== '' ? (' · comment: ' . $comment) : '')
        );
    }
} catch (\Throwable $e) {
    error_log('[checker_pass audit] ' . $e->getMessage());
}

echo json_encode(['ok' => true, 'message' => 'Application checker-passed', 'app_id' => $appId, 'flag' => $flagVal]);
