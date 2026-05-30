<?php
/* F-16: merchant logout — no PII leakage, scope sessions to the current
   session_token only, properly clear PHPSESSID cookie. */
include '../db.php';
session_start();

if (isset($_SESSION['merchant_info']['merchant_id']) && !empty($_SESSION['session_token'])) {
    $mid   = $_SESSION['merchant_info']['merchant_id'];
    $token = $_SESSION['session_token'];

    /* mark only the current session row as logged_out — don't touch
       the merchant's other concurrent sessions */
    if ($stmt = $mysqli->prepare("UPDATE user_sessions SET status='logged_out' WHERE merchant_id=? AND session_token=? AND status='active'")) {
        $stmt->bind_param("ss", $mid, $token);
        $stmt->execute();
        $stmt->close();
    }
} elseif (isset($_SESSION['merchant_info']['merchant_id'])) {
    /* fallback: no token in session, log out everything for this merchant
       (legacy behaviour) — but never echo the merchant_id */
    $mid = $_SESSION['merchant_info']['merchant_id'];
    if ($stmt = $mysqli->prepare("UPDATE user_sessions SET status='logged_out' WHERE merchant_id=?")) {
        $stmt->bind_param("s", $mid);
        $stmt->execute();
        $stmt->close();
    }
}

/* clear session + cookie */
$_SESSION = [];
if (ini_get("session.use_cookies")) {
    $p = session_get_cookie_params();
    setcookie(
        session_name(), '', time() - 42000,
        $p["path"]   ?? '/',
        $p["domain"] ?? '',
        !empty($p["secure"]),
        !empty($p["httponly"])
    );
}
session_destroy();

header("Location: merchant_login.php");
exit;
