<?php
/**
 * Verified-notification status for the API-hits side panel.
 * Returns: application-verified flag, setting on/off, and the VERIFY_NOTIFY
 * history from audit_logs (count, who, when, parsed SMS/Email outcome).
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
require_once __DIR__ . '/../lib/settings_helper.php';
if (function_exists('mysqli_report')) { @mysqli_report(MYSQLI_REPORT_OFF); }

$isAdmin = strtolower((string)($_SESSION['user']['role'] ?? '')) === 'admin';
$application_id = trim((string)($_POST['application_id'] ?? $_GET['application_id'] ?? ''));
if ($application_id === '') {
    echo json_encode(['status' => 'error', 'message' => 'application_id required']);
    exit;
}

/* ── application status (plain text) → verified? ── */
$appStatus = '';
if ($st = $mysqli->prepare("SELECT status FROM business_applications WHERE id = ? LIMIT 1")) {
    $st->bind_param('s', $application_id);
    $st->execute();
    $st->bind_result($appStatus);
    $st->fetch();
    $st->close();
}
$isVerified = strtolower(trim((string)$appStatus)) === 'verified';

/* ── parse one audit note "SMS: <x> || EMAIL: <y>" ── */
function vns_parse(string $note): array {
    $sms = ''; $email = '';
    if (stripos($note, 'EMAIL:') !== false) {
        $parts = preg_split('/\s*\|\|\s*EMAIL:\s*/i', $note, 2);
        $sms   = preg_replace('/^\s*SMS:\s*/i', '', $parts[0] ?? '');
        $email = $parts[1] ?? '';
    } else {
        /* skipped-style single note applies to both */
        $sms = $email = $note;
    }
    return [
        'sms_note'   => trim($sms),
        'email_note' => trim($email),
        'sms_ok'     => (stripos($sms, 'sent to') !== false),
        'email_ok'   => (stripos($email, 'sent to') !== false),
    ];
}

/* ── history from audit_logs ── */
$history = [];
$count = 0;
if ($h = $mysqli->prepare("SELECT admin_email, new_value, created_at FROM audit_logs WHERE application_id = ? AND action_type = 'VERIFY_NOTIFY' ORDER BY created_at DESC, id DESC LIMIT 20")) {
    $h->bind_param('s', $application_id);
    $h->execute();
    $res = $h->get_result();
    while ($r = $res->fetch_assoc()) {
        $p = vns_parse((string)($r['new_value'] ?? ''));
        $history[] = [
            'when'       => $r['created_at'] ? date('d M Y, h:i A', strtotime((string)$r['created_at'])) : '',
            'by'         => (string)($r['admin_email'] ?? ''),
            'sms_ok'     => $p['sms_ok'],
            'email_ok'   => $p['email_ok'],
            'sms_note'   => $p['sms_note'],
            'email_note' => $p['email_note'],
        ];
        $count++;
    }
    $h->close();
}

echo json_encode([
    'status'       => 'success',
    'is_admin'     => $isAdmin,
    'app_verified' => $isVerified,
    'app_status'   => $appStatus,
    'setting_on'   => setting_is_on('verified_notify_enabled'),
    'count'        => $count,
    'last'         => $history[0] ?? null,
    'history'      => $history,
], JSON_UNESCAPED_UNICODE);
