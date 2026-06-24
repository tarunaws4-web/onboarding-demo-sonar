<?php
/**
 * Grant the staff session AFTER 2FA passes (mirrors login_process.php's session
 * setup). Returns the landing redirect (root-relative). Used by totp_verify.php
 * and totp_setup.php so the login-completion logic lives in one place.
 *
 * Requires: $mysqli, decryptData() (KMS), permissions + staff-session helpers.
 */
if (!function_exists('staff_grant_session')) {
    function staff_grant_session(mysqli $mysqli, int $userId, string $email): string
    {
        require_once __DIR__ . '/../lib/permissions_helper.php';
        @require_once __DIR__ . '/../lib/staff_sessions_helper.php';

        $username = ''; $role = '';
        if ($q = $mysqli->prepare("SELECT username, role FROM users WHERE id = ? LIMIT 1")) {
            $q->bind_param('i', $userId); $q->execute();
            $q->bind_result($u, $r); $q->fetch(); $q->close();
            $username = function_exists('decryptData') ? (string) decryptData($u) : (string) $u;
            $role     = function_exists('decryptData') ? (string) decryptData($r) : (string) $r;
        }

        session_regenerate_id(true);
        unset($_SESSION['merchant_info'], $_SESSION['session_token'], $_SESSION['email_verified'],
              $_SESSION['phone_verified'], $_SESSION['otp_data'], $_SESSION['totp_pending']);

        $_SESSION['user'] = [
            'id'       => $userId,
            'username' => $username,
            'email'    => $email,
            'role'     => $role,
            'login_at' => time(),
            'last_at'  => time(),
        ];

        if (function_exists('perm_load_for_user')) perm_load_for_user($userId);
        try { if (function_exists('ss_record_login')) ss_record_login($mysqli, $userId); } catch (\Throwable $e) {}

        if ($role === 'admin') return 'admin_dashboard.php';
        if (function_exists('has_perm') && has_perm('view_dashboard')) return 'admin_dashboard.php';
        return 'merchants-list.php';
    }
}
