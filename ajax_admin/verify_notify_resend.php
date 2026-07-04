<?php
/**
 * Resend the "verified" merchant notification (SMS / Email / both) from the
 * API-hits side panel.
 *
 * Gated:
 *   • logged-in staff only
 *   • application status MUST be Verified
 *   • verified_notify_enabled setting MUST be ON (syncs with Settings)
 *
 * Every resend is audit-logged (VERIFY_NOTIFY) by the helper — who/when/result.
 */

session_start();
header('Content-Type: application/json');
header('Cache-Control: no-store, no-cache, must-revalidate');

if (!isset($_SESSION['user']) || !is_array($_SESSION['user'])) {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => 'Not authorized']);
    exit;
}

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../auth/kms/kms_config.php';
require_once __DIR__ . '/../auth/kms/kms_helper.php';
require_once __DIR__ . '/../audit/audit_helper.php';
require_once __DIR__ . '/../lib/settings_helper.php';
require_once __DIR__ . '/../lib/verify_notify.php';
if (function_exists('mysqli_report')) { @mysqli_report(MYSQLI_REPORT_OFF); }

$adminEmail     = strtolower((string)($_SESSION['user']['email'] ?? 'unknown'));
$isAdmin        = strtolower((string)($_SESSION['user']['role'] ?? '')) === 'admin';
$application_id  = trim((string)($_POST['application_id'] ?? ''));
$channel         = strtolower(trim((string)($_POST['channel'] ?? 'both')));   // sms | email | both

if ($application_id === '') {
    echo json_encode(['status' => 'error', 'message' => 'application_id required']);
    exit;
}

/* ── ADMIN can resend anytime; other staff need setting ON + Verified ── */
if (!$isAdmin) {
    if (!setting_is_on('verified_notify_enabled')) {
        echo json_encode(['status' => 'error', 'message' => 'Verified notifications are turned OFF in Settings.']);
        exit;
    }
    $appStatus = '';
    if ($st = $mysqli->prepare("SELECT status FROM business_applications WHERE id = ? LIMIT 1")) {
        $st->bind_param('s', $application_id);
        $st->execute();
        $st->bind_result($appStatus);
        $st->fetch();
        $st->close();
    }
    if (strtolower(trim((string)$appStatus)) !== 'verified') {
        echo json_encode(['status' => 'error', 'message' => 'Resend allowed only when the application is Verified.']);
        exit;
    }
}

/* ── channel(s) ── */
$channels = ($channel === 'sms') ? ['sms'] : (($channel === 'email') ? ['email'] : ['sms', 'email']);

$result = notify_merchant_verified($mysqli, $application_id, $adminEmail, $channels, $isAdmin);

echo json_encode([
    'status'  => 'success',
    'channel' => $channel,
    'notify'  => $result,
], JSON_UNESCAPED_UNICODE);
