<?php
/** Verify the TOTP (or a backup) code during login and finish the session. AJAX. */
session_start();
header('Content-Type: application/json');
header('Cache-Control: no-store');
require_once __DIR__ . '/../db.php';
if (function_exists('mysqli_report')) @mysqli_report(MYSQLI_REPORT_OFF);
require_once __DIR__ . '/kms/kms_config.php';
require_once __DIR__ . '/kms/kms_helper.php';
require_once __DIR__ . '/totp_lib.php';
require_once __DIR__ . '/staff_session_grant.php';

$pending = $_SESSION['totp_pending'] ?? null;
if (!is_array($pending) || empty($pending['id'])) {
    echo json_encode(['status' => 'error', 'message' => 'Session expired — please log in again.', 'relogin' => true]); exit;
}
if (time() - (int)($pending['at'] ?? 0) > 300) {                 // 5-minute window
    unset($_SESSION['totp_pending']);
    echo json_encode(['status' => 'error', 'message' => 'Verification timed out — log in again.', 'relogin' => true]); exit;
}

$uid  = (int) $pending['id'];
$code = trim((string)($_POST['code'] ?? ''));
if ($code === '') { echo json_encode(['status' => 'error', 'message' => 'Enter the 6-digit code.']); exit; }

$secret = ''; $backup = '';
if ($q = $mysqli->prepare("SELECT totp_secret, totp_backup FROM users WHERE id = ? LIMIT 1")) {
    $q->bind_param('i', $uid); $q->execute();
    $q->bind_result($s, $b); $q->fetch(); $q->close();
    $secret = function_exists('decryptData') ? (string) decryptData($s) : (string) $s;
    $backup = (string) $b;
}
if ($secret === '') { echo json_encode(['status' => 'error', 'message' => '2FA is not set up — log in again.', 'relogin' => true]); exit; }

$ok = totp_verify($secret, $code);
$usedBackup = false;
if (!$ok && $backup !== '') {
    list($bok, $newBlob) = totp_consume_backup($backup, $code);
    if ($bok) {
        $ok = true; $usedBackup = true;
        if ($u = $mysqli->prepare("UPDATE users SET totp_backup = ? WHERE id = ? LIMIT 1")) { $u->bind_param('si', $newBlob, $uid); $u->execute(); $u->close(); }
    }
}

if (!$ok) {
    $pending['tries'] = (int)($pending['tries'] ?? 0) + 1;
    $_SESSION['totp_pending'] = $pending;
    if ($pending['tries'] >= 6) {
        unset($_SESSION['totp_pending']);
        echo json_encode(['status' => 'error', 'message' => 'Too many wrong codes — log in again.', 'relogin' => true]); exit;
    }
    echo json_encode(['status' => 'error', 'message' => 'Invalid code. Try again.']); exit;
}

$email    = (string)($pending['email'] ?? '');
$redirect = staff_grant_session($mysqli, $uid, $email);
echo json_encode(['status' => 'success', 'redirect' => $redirect, 'backup_used' => $usedBackup]);
