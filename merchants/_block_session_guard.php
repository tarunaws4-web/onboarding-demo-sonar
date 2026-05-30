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

/* Pull settings (defaults if no DB row) */
require_once __DIR__ . '/../lib/settings_helper.php';

/* ---- 0. Maintenance mode — show a banner page, halt all onboarding ---- */
if (setting_is_on('maintenance_mode')) {
    $__maintAppName = htmlspecialchars(setting('app_name', 'iMoneyPG'));
    $__maintSupport = htmlspecialchars(setting('support_email', 'support@imoneypg.com'));
    ?>
    <!doctype html><html><head>
        <meta charset="utf-8">
        <title>Under Maintenance — <?= $__maintAppName ?></title>
        <link href="https://fonts.googleapis.com/css2?family=Inter:wght@500;700;800&display=swap" rel="stylesheet">
        <link href="https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css" rel="stylesheet">
        <style>
            body { margin:0; min-height:100vh; display:grid; place-items:center;
                background: linear-gradient(135deg, #0a1929, #1e1b4b); color:#fff;
                font-family: 'Inter', sans-serif; }
            .mb { max-width: 460px; width: 92%; text-align:center; padding: 40px 30px;
                background: rgba(255,255,255,0.06); border:1px solid rgba(255,255,255,0.10);
                border-radius: 20px; backdrop-filter: blur(20px); }
            .mb i { font-size: 56px; color: #fbbf24; margin-bottom: 14px; }
            .mb h1 { font-size: 24px; margin: 0 0 8px; letter-spacing: -0.5px; }
            .mb p  { font-size: 13.5px; color: #cbd5e1; line-height: 1.6; }
            .mb a  { color: #60a5fa; text-decoration: none; font-weight: 600; }
        </style>
    </head><body>
        <div class="mb">
            <i class='bx bx-wrench'></i>
            <h1>We'll be right back</h1>
            <p><?= $__maintAppName ?> is under planned maintenance.<br>
            Please check back in a little while.</p>
            <p style="margin-top:16px;font-size:12px;">Questions? <a href="mailto:<?= $__maintSupport ?>"><?= $__maintSupport ?></a></p>
        </div>
    </body></html>
    <?php
    exit;
}

/* Must have a merchant session */
if (!isset($_SESSION['merchant_info']) || empty($_SESSION['merchant_info']['merchant_id'])) {
    header("Location: merchant_login.php");
    exit;
}

$_blkMerchantId   = $_SESSION['merchant_info']['merchant_id'];
$_blkSessionToken = $_SESSION['session_token'] ?? '';

/* ---- 1. Session-token validity check (catches force-logout + idle timeout) ---- */
if ($_blkSessionToken !== '') {
    if ($_stmt = $mysqli->prepare("SELECT id, status, last_activity FROM user_sessions WHERE merchant_id = ? AND session_token = ? ORDER BY id DESC LIMIT 1")) {
        $_stmt->bind_param("ss", $_blkMerchantId, $_blkSessionToken);
        $_stmt->execute();
        $_sess = $_stmt->get_result()->fetch_assoc();
        $_stmt->close();

        $_sessStatus = $_sess ? strtolower(trim((string)($_sess['status'] ?? ''))) : 'logged_out';

        /* (a) DB already says logged_out OR row missing → bounce */
        if (!$_sess || $_sessStatus !== 'active') {
            session_unset();
            session_destroy();
            header("Location: merchant_login.php?reason=logged_out");
            exit;
        }

        /* (b) Idle timeout — if last_activity is older than threshold,
               flip status to 'logged_out' in DB (so merchants_info.php sees
               the truth) and bounce the merchant out. */
        $__idleMins = max(5, (int) setting('merchant_session_timeout', '30'));
        $__last     = $_sess['last_activity'] ?? null;
        if ($__last && strtotime($__last) < (time() - $__idleMins * 60)) {
            $__u = $mysqli->prepare("UPDATE user_sessions SET status='logged_out' WHERE id = ?");
            if ($__u) {
                $__u->bind_param("i", $_sess['id']);
                $__u->execute();
                $__u->close();
            }
            session_unset();
            session_destroy();
            header("Location: merchant_login.php?reason=timeout");
            exit;
        }

        /* (c) Session is genuinely active — touch last_activity so the
               DB reflects this fresh ping. Now merchants_info.php sees the
               real value, no derived display needed. */
        $__t = $mysqli->prepare("UPDATE user_sessions SET last_activity = NOW() WHERE id = ?");
        if ($__t) {
            $__t->bind_param("i", $_sess['id']);
            $__t->execute();
            $__t->close();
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
