<?php
session_start();

/* 📡 mark staff session logged_out (monitoring on user.php) */
if (!empty($_SESSION['user']['ss_token'])) {
    try {
        require_once __DIR__ . '/db.php';
        require_once __DIR__ . '/lib/staff_sessions_helper.php';
        ss_mark_logout($mysqli);
    } catch (\Throwable $e) { error_log('[logout ss] ' . $e->getMessage()); }
}

/* F-15: clear PHP session + delete the PHPSESSID cookie explicitly */
$_SESSION = [];

if (ini_get("session.use_cookies")) {
    $p = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $p["path"]     ?? '/',
        $p["domain"]   ?? '',
        !empty($p["secure"]),
        !empty($p["httponly"])
    );
}

session_destroy();

header("Location: admin_login.php");
exit;
