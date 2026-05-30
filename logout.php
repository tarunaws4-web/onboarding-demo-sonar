<?php
session_start();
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
