<?php
/**
 * ============================================================================
 *  Merchant-side block + session guard.
 *
 *  Include this file at the very top of any merchant page that requires the
 *  merchant to be logged-in AND not blocked AND with a still-active session.
 *
 *  Behaviour:
 *   - If no merchant_info session → redirect to merchant_login.php
 *   - If merchant_info.merchant_blocked = 'yes':
 *        * On dashboard.php → allow render (page itself shows the "blocked" banner)
 *        * On every other onboarding page → redirect to dashboard.php
 *   - If their user_sessions row's session_token doesn't match OR status='logged_out'
 *        → kill session, redirect to merchant_login.php
 *
 *  Requires: session_start() already called, ../db.php already included
 *            (so $mysqli is available).
 * ============================================================================ */

/* Must have a merchant session */
if (!isset($_SESSION['merchant_info']) || empty($_SESSION['merchant_info']['merchant_id'])) {
    header("Location: merchant_login.php");
    exit;
}

$_blkMerchantId   = $_SESSION['merchant_info']['merchant_id'];
$_blkSessionToken = $_SESSION['session_token'] ?? '';

/* ---- 1. Session-token validity check (catches force-logout) ---- */
if ($_blkSessionToken !== '') {
    if ($_stmt = $mysqli->prepare("SELECT status FROM user_sessions WHERE merchant_id = ? AND session_token = ? ORDER BY id DESC LIMIT 1")) {
        $_stmt->bind_param("ss", $_blkMerchantId, $_blkSessionToken);
        $_stmt->execute();
        $_sess = $_stmt->get_result()->fetch_assoc();
        $_stmt->close();

        $_sessStatus = $_sess ? strtolower(trim((string)($_sess['status'] ?? ''))) : 'logged_out';
        if (!$_sess || $_sessStatus !== 'active') {
            session_unset();
            session_destroy();
            header("Location: merchant_login.php?reason=logged_out");
            exit;
        }
    }
}

/* ---- 2. Block check ---- */
$_blkIsBlocked = false;
if ($_stmt = $mysqli->prepare("SELECT merchant_blocked FROM merchant_info WHERE merchant_id = ? LIMIT 1")) {
    $_stmt->bind_param("s", $_blkMerchantId);
    $_stmt->execute();
    $_row = $_stmt->get_result()->fetch_assoc();
    $_stmt->close();

    if ($_row && strtolower(trim((string)($_row['merchant_blocked'] ?? 'no'))) === 'yes') {
        $_blkIsBlocked = true;
    }
}

/* Expose flag so dashboard.php can render its banner */
$GLOBALS['MERCHANT_BLOCKED'] = $_blkIsBlocked;
$_SESSION['merchant_blocked'] = $_blkIsBlocked ? 'yes' : 'no';

/* If blocked AND on an onboarding/application page (not dashboard) → bounce */
$_blkCurrentPage = strtolower(basename($_SERVER['PHP_SELF'] ?? ''));
$_blkAllowOnBlocked = ['dashboard.php', 'user_profile.php', 'merchant_logout.php'];
if ($_blkIsBlocked && !in_array($_blkCurrentPage, $_blkAllowOnBlocked, true)) {
    header("Location: dashboard.php?blocked=1");
    exit;
}
