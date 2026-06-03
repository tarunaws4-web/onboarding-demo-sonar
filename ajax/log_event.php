<?php
/**
 * ============================================================================
 *  Generic merchant-side event logger.
 *
 *  Called from script_single.js + script.js whenever:
 *    - client-side validation flags a missing field
 *    - an ajax/save_* endpoint returns error
 *    - the final-submit fetch resolves (success OR error)
 *
 *  Writes to audit_logs via createAuditLog() so the entry shows up in
 *  application logs (logs_detail.php / view_audit.php) automatically.
 *
 *  Body (POST):
 *      action   string  required — e.g. ONBOARDING_VALIDATION_ERROR, FINAL_SUBMIT_RESPONSE
 *      payload  string  optional — free-form JSON / text describing the event
 *      step     int     optional — onboarding step where it happened
 *      page     string  optional — current page URL (for context)
 *
 *  Fire-and-forget — never blocks the merchant flow.
 *
 *  Auth: merchant session OR staff session — both allowed; logs the actor.
 * ============================================================================ */

session_start();
header('Content-Type: application/json');
header('Cache-Control: no-store, no-cache, must-revalidate');

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../audit/audit_helper.php';

/* allow either merchant or staff context, otherwise no-op (don't break flow) */
$application_id = '';
$actor          = 'anonymous';

if (!empty($_SESSION['merchant_info']['application_id'])) {
    $application_id = (string) $_SESSION['merchant_info']['application_id'];
    $actor          = strtolower(trim((string)($_SESSION['merchant_info']['email'] ?? 'merchant')));
} elseif (!empty($_SESSION['user'])) {
    $application_id = preg_replace('/[^a-zA-Z0-9_\-]/', '', (string)($_POST['application_id'] ?? ''));
    $actor          = strtolower(trim((string)($_SESSION['user']['email'] ?? 'staff')));
}

if ($application_id === '') {
    /* nothing useful to attach the event to — silent OK */
    echo json_encode(['status' => 'ok', 'logged' => false]);
    exit;
}

$action  = trim((string)($_POST['action']  ?? ''));
if ($action === '') $action = 'ONBOARDING_EVENT';

/* clamp action to safe set */
$action = preg_replace('/[^A-Z0-9_]/i', '', $action);
$action = strtoupper(substr($action, 0, 80));

$payload = (string)($_POST['payload'] ?? '');
$step    = isset($_POST['step']) ? (int) $_POST['step'] : null;
$page    = (string)($_POST['page']    ?? '');

/* Build the structured "new_values" json so logs_detail can render it nicely. */
$body = [
    'actor'    => $actor,
    'step'     => $step,
    'page'     => $page,
    'when'     => date('Y-m-d H:i:s'),
    'payload'  => $payload,
    'ua'       => substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 220),
];

try {
    if (function_exists('createAuditLog')) {
        createAuditLog(
            $mysqli,
            $application_id,
            $actor,
            $action,
            'business_applications',
            $application_id,
            json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ''
        );
    }
    echo json_encode(['status' => 'ok', 'logged' => true]);
} catch (\Throwable $e) {
    error_log('[log_event] ' . $e->getMessage());
    echo json_encode(['status' => 'error', 'message' => 'log failed']);
}
