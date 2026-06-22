<?php
/**
 * ============================================================================
 *  Quick-status update — called from the "Quick Status" modal on
 *  merchants-list.php.
 *
 *  Sets these PLAIN-TEXT columns on business_applications:
 *      status, kycverification, documentsverification, bankverification
 *      coment, kyccomment, documentscomment, bankcomment
 *
 *  Plain text matches existing flow (ajax_admin/final_submit.php +
 *  admin_update_steps/onboarding_form_test.php). Badge logic in
 *  merchants-list.php compares against literal strings, so values
 *  MUST be stored plain.
 *
 *  Audit-logged. Permission-gated (act_edit_merchant).
 * ============================================================================ */

session_start();
date_default_timezone_set('Asia/Kolkata');   /* IST — so approved_at matches real local time */
header('Content-Type: application/json');
register_shutdown_function(function () {
    $e = error_get_last();
    if ($e && in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        @file_put_contents(__DIR__ . '/qs_err.log', date('c') . ' ' . $e['message'] . ' @ ' . $e['file'] . ':' . $e['line'] . "\n", FILE_APPEND);
        if (!headers_sent()) { http_response_code(500); header('Content-Type: application/json'); }
        echo json_encode(['status' => 'error', 'message' => 'FATAL: ' . $e['message']]);
    }
});
header('Cache-Control: no-store, no-cache, must-revalidate');

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../audit/audit_helper.php';
require_once __DIR__ . '/../lib/permissions_helper.php';
require_once __DIR__ . '/../auth/kms/kms_config.php';
if (!function_exists('encryptData')) { require_once __DIR__ . '/../auth/kms/kms_helper.php'; }
perm_ensure_schema();

/* 🔐 logged-in staff with edit perm */
if (!isset($_SESSION['user']) || !is_array($_SESSION['user'])) {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit;
}
if (!has_perm('act_edit_merchant') && !has_perm('act_update_status')) {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => "You don't have permission to update merchant status."]);
    exit;
}

$adminEmail     = $_SESSION['user']['email'] ?? 'unknown';
$application_id = trim($_POST['application_id'] ?? $_POST['id'] ?? '');

if ($application_id === '') {
    echo json_encode(['status' => 'error', 'message' => 'application_id required']);
    exit;
}

/* ══════════════════════════════════════════════════════════════════════════
   🔁 RE-KYC — reset a signatory's KYC so the merchant can redo it.
   POST: rekyc = 1 | 2  → kyc_status_authN='pending', kyc_locked_authN='no'.
   ════════════════════════════════════════════════════════════════════════ */
$rekyc = trim((string)($_POST['rekyc'] ?? ''));
if ($rekyc === '1' || $rekyc === '2') {
    if (!has_perm('act_edit_merchant') && !is_admin_session()) {
        http_response_code(403);
        echo json_encode(['status' => 'error', 'message' => "You don't have permission to re-KYC."]);
        exit;
    }
    $colS = 'kyc_status_auth' . $rekyc;   /* $rekyc is strictly 1|2 → safe */
    $colL = 'kyc_locked_auth' . $rekyc;
    $rk = $mysqli->prepare("UPDATE business_applications SET `$colS` = 'pending', `$colL` = 'no' WHERE id = ? LIMIT 1");
    if (!$rk) {
        echo json_encode(['status' => 'error', 'message' => 'DB prepare failed.']);
        exit;
    }
    $rk->bind_param("s", $application_id);
    $ok = $rk->execute();
    $aff = $rk->affected_rows;
    $rk->close();

    try {
        createAuditLog(
            $mysqli, $application_id, $adminEmail, 'REKYC_RESET',
            'business_applications', $application_id,
            json_encode(['signatory' => (int)$rekyc, 'reset_to' => 'pending/unlocked'], JSON_UNESCAPED_UNICODE),
            ''
        );
    } catch (\Throwable $e) { error_log('[quick_status rekyc audit] ' . $e->getMessage()); }

    echo json_encode([
        'status'    => $ok ? 'success' : 'error',
        'message'   => $ok ? ('Signatory ' . $rekyc . ' KYC reset to not-verified.') : 'Re-KYC reset failed.',
        'signatory' => (int)$rekyc,
        'affected'  => $aff,
    ]);
    exit;
}

/* 🔒 LOCK — once an application status is Verified, only ADMIN can change it. */
if (!is_admin_session()) {
    $__lk = $mysqli->prepare("SELECT status FROM business_applications WHERE id = ? LIMIT 1");
    if ($__lk) {
        $__lk->bind_param("s", $application_id);
        $__lk->execute();
        $__lk->bind_result($__curStatus);
        $__lk->fetch();
        $__lk->close();
        if (strtolower(trim((string)$__curStatus)) === 'verified') {
            http_response_code(403);
            echo json_encode(['status' => 'error', 'message' => 'This application is Verified — only an admin can change it now.']);
            exit;
        }
    }
}

/* 🔒 SCOPE GUARD — act_update_status (without act_edit_merchant) sirf
   checker-passed applications par hi status badal sakta hai (maker ka
   scope verification view tak limited hai). */
if (!has_perm('act_edit_merchant')) {
    $__ok = false;
    $__r = @mysqli_query($mysqli, "SHOW COLUMNS FROM business_applications LIKE 'checker_status'");
    if ($__r) {
        if (mysqli_num_rows($__r) > 0) {
            mysqli_free_result($__r);
            $__st = $mysqli->prepare("SELECT checker_status FROM business_applications WHERE id = ? LIMIT 1");
            if ($__st) {
                $__st->bind_param("s", $application_id);
                $__st->execute();
                $__st->bind_result($__cs);
                $__st->fetch();
                $__st->close();
                $__ok = (strtolower((string)$__cs) === 'passed');
            }
        } else { mysqli_free_result($__r); }
    }
    if (!$__ok) {
        http_response_code(403);
        echo json_encode(['status' => 'error', 'message' => 'You can update status only for checker-passed applications (Verification list).']);
        exit;
    }
}

/* Allowed dropdown values — matches onboarding_form_test.php. */
$ALLOWED = [
    'Not Completed', 'In Review', 'Verified', 'Cancelled',
    'Pending', 'Documents not completed', 'Approved', 'Rejected'
];

$selectFields = ['status', 'kycverification', 'documentsverification', 'bankverification'];
$commentFields = ['coment', 'kyccomment', 'documentscomment', 'bankcomment'];

$payload = [];
foreach ($selectFields as $f) {
    if (!isset($_POST[$f])) continue;
    $v = trim((string) $_POST[$f]);
    if ($v !== '' && !in_array($v, $ALLOWED, true)) {
        echo json_encode(['status' => 'error', 'message' => "Invalid value for {$f}."]);
        exit;
    }
    $payload[$f] = $v;
}
foreach ($commentFields as $f) {
    if (!isset($_POST[$f])) continue;
    $payload[$f] = trim((string) $_POST[$f]);
}

/* 🔁 Re-onboard checkbox — when admin wants the merchant to redo the whole
   onboarding flow, we reset onboarding_step to 0 (and optionally reset the
   four verification flags to 'Not Completed' so the funnel reflects reality). */
$reonboard = isset($_POST['reonboard']) && in_array((string)$_POST['reonboard'], ['1','on','true','yes'], true);
if ($reonboard) {
    $payload['onboarding_step']       = '0';   /* will be bound as int below */
    /* If admin didn't explicitly set these statuses, blank them so the
       merchant re-runs each step from scratch. Comments are left alone. */
    foreach (['status','kycverification','documentsverification','bankverification'] as $f) {
        if (!isset($payload[$f]) || $payload[$f] === '') {
            $payload[$f] = 'Not Completed';
        }
    }
}

/* 📝 Record WHO approved/verified — store staff email in approved_by so the
   merchants list can show it (joined to users for the name). */
if (isset($payload['status']) && in_array(strtolower($payload['status']), ['approved','verified'], true)) {
    $__abr = @mysqli_query($mysqli, "SHOW COLUMNS FROM business_applications LIKE 'approved_by'");
    if ($__abr) {
        if (mysqli_num_rows($__abr) === 0) {
            @mysqli_query($mysqli, "ALTER TABLE business_applications ADD COLUMN `approved_by` TEXT NULL");
        }
        mysqli_free_result($__abr);
    }
    $__atr = @mysqli_query($mysqli, "SHOW COLUMNS FROM business_applications LIKE 'approved_at'");
    if ($__atr) {
        if (mysqli_num_rows($__atr) === 0) {
            @mysqli_query($mysqli, "ALTER TABLE business_applications ADD COLUMN `approved_at` DATETIME NULL");
        }
        mysqli_free_result($__atr);
    }
    /* store ENCRYPTED email, like other PII + the approval timestamp */
    $payload['approved_by'] = function_exists('encryptData') ? encryptData($adminEmail) : $adminEmail;
    $payload['approved_at'] = date('Y-m-d H:i:s');
}

/* 💳 Prepaid / Postpaid (required from the Quick Status modal) → is_prepaid.
   1 = prepaid (is_prepaid:true), 0 = postpaid (is_prepaid:false). Picked up by
   ajax_admin/push_merchant_tech.php and ajax/final_submit.php tech payloads. */
if (isset($_POST['billing_type'])) {
    $bt = strtolower(trim((string) $_POST['billing_type']));
    if (!in_array($bt, ['prepaid', 'postpaid'], true)) {
        echo json_encode(['status' => 'error', 'message' => 'Select Prepaid or Postpaid.']);
        exit;
    }
    try { @mysqli_query($mysqli, "ALTER TABLE business_applications ADD COLUMN is_prepaid TINYINT(1) NOT NULL DEFAULT 0"); }
    catch (\Throwable $e) { /* column already exists — ignore */ }
    $payload['is_prepaid'] = ($bt === 'prepaid') ? 1 : 0;
}

/* ⏱ Delayed-decision reason — REQUIRED when deciding an application that is
   more than 3 days old (approve / verify / reject / cancel). Stored on the
   application + captured in the audit log (who + time + reason). */
$__decStatuses = ['verified', 'approved', 'rejected', 'cancelled'];
if (isset($payload['status']) && in_array(strtolower($payload['status']), $__decStatuses, true)) {
    $__ageDays = 0;
    if ($__cst = $mysqli->prepare("SELECT created_at FROM business_applications WHERE id = ? LIMIT 1")) {
        $__cst->bind_param('s', $application_id); $__cst->execute();
        $__cr = $__cst->get_result()->fetch_assoc(); $__cst->close();
        if ($__cr && !empty($__cr['created_at'])) {
            $__ageDays = (int) floor((time() - strtotime((string)$__cr['created_at'])) / 86400);
        }
    }
    if ($__ageDays > 3) {
        $__delay = trim((string)($_POST['delay_reason'] ?? ''));
        if ($__delay === '') {
            echo json_encode(['status' => 'error', 'message' => 'This application is ' . $__ageDays . ' days old — please add a reason for the delayed decision.']);
            exit;
        }
        $__drc = @mysqli_query($mysqli, "SHOW COLUMNS FROM business_applications LIKE 'delay_reason'");
        if ($__drc) {
            if (mysqli_num_rows($__drc) === 0) @mysqli_query($mysqli, "ALTER TABLE business_applications ADD COLUMN `delay_reason` TEXT NULL");
            mysqli_free_result($__drc);
        }
        $payload['delay_reason'] = mb_substr($__delay, 0, 1000);
    }
}

if (empty($payload)) {
    echo json_encode(['status' => 'error', 'message' => 'Nothing to update.']);
    exit;
}

/* ─── fetch current row for audit "before" + existence check ─── */
$cur = null;
$selectAllowed = array_merge($selectFields, $commentFields, ['onboarding_step']);
$colsSql = implode(',', array_map(function ($c) { return "`$c`"; }, $selectAllowed));
$st = $mysqli->prepare("SELECT id, $colsSql FROM business_applications WHERE id = ? LIMIT 1");
if ($st) {
    $st->bind_param("s", $application_id);
    $st->execute();
    $cur = $st->get_result()->fetch_assoc();
    $st->close();
}
if (!$cur) {
    echo json_encode(['status' => 'error', 'message' => 'Application not found.']);
    exit;
}

/* ─── build dynamic UPDATE ─── */
$sets   = [];
$types  = '';
$params = [];
foreach ($payload as $col => $val) {
    $sets[]   = "`$col` = ?";
    if ($col === 'onboarding_step' || $col === 'is_prepaid') {
        $types   .= 'i';
        $params[] = (int) $val;
    } else {
        $types   .= 's';
        $params[] = $val;
    }
}
$types   .= 's';
$params[] = $application_id;

$sql = "UPDATE business_applications SET " . implode(', ', $sets) . " WHERE id = ? LIMIT 1";

try {
    $u = $mysqli->prepare($sql);
    if (!$u) {
        echo json_encode(['status' => 'error', 'message' => 'DB prepare failed.']);
        exit;
    }
    $u->bind_param($types, ...$params);
    $u->execute();
    $affected = $u->affected_rows;
    $u->close();

    /* Audit log — before + after diff for the touched columns. */
    try {
        $before = [];
        $after  = [];
        foreach ($payload as $col => $val) {
            /* approved_by is stored ENCRYPTED in the DB, but the audit log must
               stay human-readable — log the plaintext email, not the envelope. */
            if ($col === 'approved_by') {
                $after[$col]  = $adminEmail;
                $before[$col] = '';
                continue;
            }
            $before[$col] = (string)($cur[$col] ?? '');
            $after[$col]  = (string) $val;
        }
        createAuditLog(
            $mysqli,
            $application_id,
            $adminEmail,
            $reonboard ? 'REONBOARD_RESET' : 'QUICK_STATUS_UPDATE',
            'business_applications',
            $application_id,
            json_encode([
                'reonboard' => $reonboard,
                'before'    => $before,
                'after'     => $after,
            ], JSON_UNESCAPED_UNICODE),
            ''
        );
    } catch (\Throwable $e) {
        error_log('[quick_status audit] ' . $e->getMessage());
    }

    /* 📩 Onboarding SMS — fire the SAME onboarding SMS as ajax/final_submit.php,
       at the moment the status flips to "Verified" (transition only).
       Logs the attempt to audit_logs so we can see WHY it did/didn't send.
       Never breaks the status response. */
    try {
        $newStatus = strtolower((string)($payload['status'] ?? ''));
        $oldStatus = strtolower((string)($cur['status'] ?? ''));
        if ($newStatus === 'verified' && $oldStatus !== 'verified') {
            $GLOBALS['FAST2SMS'] = $_ENV['FAST2SMS'] ?? ($GLOBALS['FAST2SMS'] ?? '');
            require_once __DIR__ . '/../ajax/send_onboarding_sms.php';

            /* phone: prefer business_applications.number, fall back to merchant_info.phone */
            $sg = $mysqli->prepare("
                SELECT ba.number AS bnum, ba.fullname AS bname, mi.phone AS mphone
                  FROM business_applications ba
                  LEFT JOIN merchant_info mi ON mi.application_id = ba.id
                 WHERE ba.id = ? LIMIT 1");
            $smsNote = 'not attempted';
            if ($sg) {
                $sg->bind_param("s", $application_id);
                $sg->execute();
                $smsRow = $sg->get_result()->fetch_assoc();
                $sg->close();

                $dec = function ($v) {
                    if (function_exists('decryptValue')) return trim((string) decryptValue($v));
                    if (function_exists('decryptData'))  return trim((string) decryptData($v));
                    return trim((string) $v);
                };
                $phone = $dec($smsRow['bnum'] ?? '');
                if ($phone === '') $phone = $dec($smsRow['mphone'] ?? '');
                $phone = preg_replace('/\D+/', '', $phone);
                $name  = $dec($smsRow['bname'] ?? '');
                if ($name === '') $name = 'Merchant';

                if ($phone === '') {
                    $smsNote = 'skipped — no phone on application/merchant';
                } elseif (($_ENV['FAST2SMS'] ?? '') === '' || ($_ENV['FAST_SMS_URL'] ?? '') === '') {
                    $smsNote = 'skipped — FAST2SMS env missing';
                } elseif (function_exists('sendOnboardingSMS')) {
                    $resp = sendOnboardingSMS($phone, $name);
                    $smsNote = 'sent to ' . $phone . ' · gateway: ' . (is_string($resp) ? mb_strimwidth($resp, 0, 300, '…') : json_encode($resp));
                } else {
                    $smsNote = 'skipped — sendOnboardingSMS() missing';
                }
            }
            try {
                createAuditLog($mysqli, $application_id, $adminEmail, 'VERIFY_SMS',
                    'business_applications', $application_id, '', $smsNote);
            } catch (\Throwable $e2) { error_log('[verify-sms audit] ' . $e2->getMessage()); }
        }
    } catch (\Throwable $e) {
        error_log('[quick_status verify-sms] ' . $e->getMessage());
    }

    echo json_encode([
        'status'         => 'success',
        'message'        => 'Status updated.',
        'application_id' => $application_id,
        'affected'       => $affected,
        'updated_fields' => array_keys($payload),
        'updated_values' => $payload,
    ], JSON_UNESCAPED_UNICODE);

} catch (\Throwable $e) {
    error_log('[quick_status] ' . $e->getMessage());
    echo json_encode(['status' => 'error', 'message' => 'Update failed.']);
}
