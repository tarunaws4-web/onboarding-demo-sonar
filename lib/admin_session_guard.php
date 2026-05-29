<?php
/**
 * ============================================================================
 *  Admin session inactivity timeout guard.
 *
 *  Include from any admin-only page AFTER session_start() and AFTER db.php.
 *  Reads `admin_session_timeout` from app_settings (minutes).
 *  If $_SESSION['user']['last_at'] is older than the timeout, the session
 *  is killed and the user is bounced to merchant_login.php?reason=timeout.
 *  Otherwise it refreshes last_at on every page view.
 * ============================================================================ */

require_once __DIR__ . '/settings_helper.php';

if (isset($_SESSION['user']) && ($_SESSION['user']['role'] ?? '') === 'admin') {

    $timeoutMins = max(5, (int) setting('admin_session_timeout', '30'));
    $now         = time();
    $lastAt      = (int)($_SESSION['user']['last_at'] ?? 0);

    if ($lastAt > 0 && ($now - $lastAt) > ($timeoutMins * 60)) {
        /* expired */
        session_unset();
        session_destroy();
        header("Location: merchants/merchant_login.php?reason=timeout");
        exit;
    }

    /* refresh */
    $_SESSION['user']['last_at'] = $now;
}
