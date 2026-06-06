<?php
/**
 * ============================================================================
 *  FIRST-LOGIN FORCED PASSWORD CHANGE.
 *
 *  Reached only after login_process.php verified credentials of a user with
 *  must_change_password = 1 and set a limited reset token in session
 *  (force_pwd_uid / force_pwd_email / force_pwd_at — valid 10 min).
 *  NO user session exists at this point and none is created here either —
 *  after a successful reset the user must log in again with the new password.
 *
 *  POST: current_password, new_password, confirm_password
 * ============================================================================ */

error_reporting(0);
session_start();
header('Content-Type: application/json');
ini_set('display_errors', '0');
error_reporting(E_ALL);

/* fatal-capture — hamesha JSON, kabhi HTML error page nahi */
$__done = false;
register_shutdown_function(function () {
    global $__done;
    if ($__done) return;
    $e = error_get_last();
    if ($e && in_array($e['type'], [E_ERROR, E_CORE_ERROR, E_COMPILE_ERROR, E_PARSE, E_USER_ERROR], true)) {
        if (!headers_sent()) { http_response_code(500); header('Content-Type: application/json'); }
        echo json_encode(['status' => 'error', 'message' => 'Server fatal: ' . $e['message'] . ' @ ' . basename($e['file']) . ':' . $e['line']]);
    }
});

try {

require_once '../db.php';

$uid   = (int)($_SESSION['force_pwd_uid']   ?? 0);
$email = (string)($_SESSION['force_pwd_email'] ?? '');
$at    = (int)($_SESSION['force_pwd_at']    ?? 0);

if ($uid <= 0 || $email === '') {
    echo json_encode(['status' => 'error', 'message' => 'Session expired. Please login again.']);
    exit;
}
if (time() - $at > 600) {   /* 10-min window */
    unset($_SESSION['force_pwd_uid'], $_SESSION['force_pwd_email'], $_SESSION['force_pwd_at']);
    echo json_encode(['status' => 'error', 'message' => 'Reset window expired. Please login again.']);
    exit;
}

$current = (string)($_POST['current_password'] ?? '');
$new     = (string)($_POST['new_password']     ?? '');
$confirm = (string)($_POST['confirm_password'] ?? '');

if ($current === '' || $new === '' || $confirm === '') {
    echo json_encode(['status' => 'error', 'message' => 'All fields are required']);
    exit;
}
if ($new !== $confirm) {
    echo json_encode(['status' => 'error', 'message' => 'New passwords do not match']);
    exit;
}

/* ── verify current (temporary) password again ── */
$st = $mysqli->prepare("SELECT password FROM users WHERE id = ? LIMIT 1");
if (!$st) { echo json_encode(['status' => 'error', 'message' => 'DB error']); exit; }
$st->bind_param("i", $uid);
$st->execute();
$st->bind_result($hash);
$found = $st->fetch();
$st->close();

if (!$found || !password_verify($current, (string)$hash)) {
    echo json_encode(['status' => 'error', 'message' => 'Current password is incorrect']);
    exit;
}

/* ── policy: 12+ · upper · lower · number · special · ≠ email · not common · ≠ current ── */
function fpc_policy_error(string $pwd, string $email, string $current): string
{
    if (strlen($pwd) < 12)                   return 'Password must be at least 12 characters';
    if (!preg_match('/[A-Z]/', $pwd))        return 'Add at least one uppercase letter';
    if (!preg_match('/[a-z]/', $pwd))        return 'Add at least one lowercase letter';
    if (!preg_match('/[0-9]/', $pwd))        return 'Add at least one number';
    if (!preg_match('/[^A-Za-z0-9]/', $pwd)) return 'Add at least one special character';
    if (hash_equals($current, $pwd))         return 'New password must be different from the temporary password';
    $low = strtolower($pwd);
    $emailLocal = strtolower(explode('@', $email)[0] ?? '');
    if ($emailLocal !== '' && strpos($low, $emailLocal) !== false) return 'Password must not contain your email';
    $common = ['password','password123','admin','welcome','qwerty','123456','letmein','iloveyou','abc123','india123'];
    foreach ($common as $c) { if (strpos($low, $c) !== false) return 'Password is too common'; }
    return '';
}
$err = fpc_policy_error($new, $email, $current);
if ($err !== '') {
    echo json_encode(['status' => 'error', 'message' => $err]);
    exit;
}

/* ── update + clear flag ── */
$newHash = password_hash($new, PASSWORD_DEFAULT);
$up = $mysqli->prepare("UPDATE users SET password = ?, must_change_password = 0, failed_attempts = 0, lockout_until = NULL WHERE id = ? LIMIT 1");
if (!$up) { echo json_encode(['status' => 'error', 'message' => 'DB error']); exit; }
$up->bind_param("si", $newHash, $uid);
$ok = $up->execute();
$up->close();

if (!$ok) {
    echo json_encode(['status' => 'error', 'message' => 'Could not update password. Try again.']);
    exit;
}

/* audit (best-effort) */
try {
    require_once '../audit/audit_helper.php';
    if (function_exists('createAuditLog')) {
        createAuditLog($mysqli, 'USER_' . $uid, $email, 'FIRST_LOGIN_PASSWORD_RESET', 'users', 'password', '', 'changed');
    }
} catch (\Throwable $e) {}

/* consume the reset token — login again with the new password */
unset($_SESSION['force_pwd_uid'], $_SESSION['force_pwd_email'], $_SESSION['force_pwd_at']);
session_regenerate_id(true);

echo json_encode([
    'status'  => 'success',
    'message' => 'Password updated! Please sign in with your new password.'
]);
$__done = true;

} catch (\Throwable $e) {
    $__done = true;
    if (!headers_sent()) { http_response_code(500); header('Content-Type: application/json'); }
    echo json_encode(['status' => 'error', 'message' => 'Server error: ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine()]);
}
