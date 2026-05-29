<?php
/**
 * ============================================================================
 *  Security helper — login lockout + IP throttling + auto-block.
 *
 *  Public functions:
 *    sec_client_ip()              → string  client IP (honors X-Forwarded-For)
 *    sec_ip_hash($ip)             → string  HMAC-SHA256 hash of IP (for lookups)
 *    sec_is_ip_blocked($ip)       → array{blocked:bool, reason:string, until:?string}
 *    sec_block_ip($ip, $reason, $minutes = null, $by = 'SYSTEM_AUTO')
 *    sec_log_registration_attempt($status, $reason='', $emailHash='', $phoneHash='')
 *    sec_count_recent_registrations($ip, $minutes = 60) → int
 *
 *  Login lockout helpers (operate on merchant_info row):
 *    sec_record_failed_login($merchant_id, $ip)        → array{attempts:int, lockedUntil:?string}
 *    sec_clear_failed_login($merchant_id)
 *    sec_get_lockout_state($merchant_id)               → array
 * ============================================================================ */

if (!function_exists('sec_client_ip')) {

    function sec_client_ip(): string {
        if (!empty($_SERVER['HTTP_CLIENT_IP'])) {
            return $_SERVER['HTTP_CLIENT_IP'];
        }
        if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $list = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);
            return trim($list[0]);
        }
        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        return $ip === '::1' ? '127.0.0.1' : $ip;
    }

    function sec_ip_hash(string $ip): string {
        $secret = $_ENV['AWS_KMS_KEY_ID'] ?? 'imoney_default';
        return hash_hmac('sha256', $ip, (string)$secret);
    }

    /** Encrypts via KMS if available, falls back to plaintext on failure. */
    function sec_kms_encrypt(string $val): string {
        if (function_exists('encryptData')) {
            try { return (string) encryptData($val); } catch (\Throwable $e) {}
        }
        return $val;
    }

    function sec_kms_decrypt(string $val): string {
        if (function_exists('decryptData')) {
            try { return (string) decryptData($val); } catch (\Throwable $e) {}
        }
        return $val;
    }

    /** Pull settings via the existing helper if present. */
    function sec_setting(string $key, $default) {
        if (function_exists('setting')) return setting($key, (string)$default);
        return $default;
    }

    /** Settings-driven thresholds */
    function sec_merchant_max_attempts(): int {
        return max(3, (int) sec_setting('merchant_failed_login_lockout', '5'));
    }
    function sec_merchant_lockout_mins(): int {
        return max(5, (int) sec_setting('merchant_failed_login_lockout_mins', '60'));
    }
    function sec_max_registrations_per_ip_per_hour(): int {
        return max(1, (int) sec_setting('max_registrations_per_ip_per_hour', '3'));
    }
    function sec_ip_block_duration_hours(): int {
        return max(1, (int) sec_setting('ip_block_duration_hours', '24'));
    }

    /* ====================================================================
       IP block list
       ==================================================================== */

    function sec_is_ip_blocked(string $ip): array {
        global $mysqli;
        $out = ['blocked' => false, 'reason' => '', 'until' => null];
        if (!isset($mysqli) || !($mysqli instanceof mysqli)) return $out;

        $h = sec_ip_hash($ip);
        try {
            $s = $mysqli->prepare("SELECT reason, blocked_until FROM blocked_ips WHERE ip_hash = ? LIMIT 1");
            $s->bind_param("s", $h);
            $s->execute();
            $r = $s->get_result()->fetch_assoc();
            $s->close();
            if ($r) {
                $until = $r['blocked_until'] ?? null;
                /* If a block_until is set and already passed, treat as expired */
                if ($until && strtotime($until) < time()) {
                    /* auto-cleanup */
                    @$mysqli->query("DELETE FROM blocked_ips WHERE ip_hash = '" . $mysqli->real_escape_string($h) . "'");
                    return $out;
                }
                $out['blocked'] = true;
                $out['reason']  = sec_kms_decrypt((string)($r['reason'] ?? ''));
                $out['until']   = $until;
            }
        } catch (\Throwable $e) { /* table missing → no block */ }

        return $out;
    }

    function sec_block_ip(string $ip, string $reason, ?int $minutes = null, string $by = 'SYSTEM_AUTO'): bool {
        global $mysqli;
        if (!isset($mysqli) || !($mysqli instanceof mysqli)) return false;

        if ($minutes === null) $minutes = sec_ip_block_duration_hours() * 60;
        $h        = sec_ip_hash($ip);
        $ipEnc    = sec_kms_encrypt($ip);
        $reasonE  = sec_kms_encrypt($reason);
        $until    = $minutes > 0 ? date('Y-m-d H:i:s', time() + $minutes * 60) : null;

        try {
            $s = $mysqli->prepare("
                INSERT INTO blocked_ips (ip_hash, ip_enc, reason, blocked_at, blocked_until, blocked_by)
                VALUES (?, ?, ?, NOW(), ?, ?)
                ON DUPLICATE KEY UPDATE
                    reason = VALUES(reason),
                    blocked_until = VALUES(blocked_until),
                    blocked_by = VALUES(blocked_by),
                    blocked_at = NOW()
            ");
            $s->bind_param("sssss", $h, $ipEnc, $reasonE, $until, $by);
            $ok = $s->execute();
            $s->close();
            return (bool)$ok;
        } catch (\Throwable $e) {
            error_log('[sec_block_ip] ' . $e->getMessage());
            return false;
        }
    }

    /* ====================================================================
       Registration throttle
       ==================================================================== */

    function sec_log_registration_attempt(string $status, string $reason = '', string $emailHash = '', string $phoneHash = ''): void {
        global $mysqli;
        if (!isset($mysqli) || !($mysqli instanceof mysqli)) return;

        $ip       = sec_client_ip();
        $h        = sec_ip_hash($ip);
        $ipEnc    = sec_kms_encrypt($ip);
        $ua       = substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 500);

        try {
            $s = $mysqli->prepare("
                INSERT INTO registration_attempts (ip_hash, ip_enc, email_hash, phone_hash, status, reason, user_agent, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
            ");
            $s->bind_param("sssssss", $h, $ipEnc, $emailHash, $phoneHash, $status, $reason, $ua);
            $s->execute();
            $s->close();
        } catch (\Throwable $e) {
            error_log('[sec_log_registration_attempt] ' . $e->getMessage());
        }
    }

    function sec_count_recent_registrations(string $ip, int $minutes = 60): int {
        global $mysqli;
        if (!isset($mysqli) || !($mysqli instanceof mysqli)) return 0;

        $h = sec_ip_hash($ip);
        try {
            $s = $mysqli->prepare("
                SELECT COUNT(*) c FROM registration_attempts
                 WHERE ip_hash = ?
                   AND status IN ('success', 'attempt')
                   AND created_at >= DATE_SUB(NOW(), INTERVAL ? MINUTE)
            ");
            $s->bind_param("si", $h, $minutes);
            $s->execute();
            $r = $s->get_result()->fetch_assoc();
            $s->close();
            return (int)($r['c'] ?? 0);
        } catch (\Throwable $e) { return 0; }
    }

    /* ====================================================================
       Merchant login lockout
       ==================================================================== */

    function sec_get_lockout_state($merchant_id): array {
        global $mysqli;
        $out = ['attempts' => 0, 'locked_until' => null, 'locked' => false, 'mins_left' => 0];
        if (!isset($mysqli) || !($mysqli instanceof mysqli)) return $out;

        try {
            $s = $mysqli->prepare("SELECT failed_login_attempts, login_lockout_until FROM merchant_info WHERE merchant_id = ? LIMIT 1");
            $s->bind_param("s", $merchant_id);
            $s->execute();
            $r = $s->get_result()->fetch_assoc();
            $s->close();

            if ($r) {
                $out['attempts'] = (int)($r['failed_login_attempts'] ?? 0);
                $until = $r['login_lockout_until'] ?? null;
                if ($until && strtotime($until) > time()) {
                    $out['locked']       = true;
                    $out['locked_until'] = $until;
                    $out['mins_left']    = (int) ceil((strtotime($until) - time()) / 60);
                }
            }
        } catch (\Throwable $e) { /* columns missing → defaults */ }
        return $out;
    }

    function sec_record_failed_login($merchant_id, string $ip): array {
        global $mysqli;
        $out = ['attempts' => 0, 'locked_until' => null, 'locked' => false];
        if (!isset($mysqli) || !($mysqli instanceof mysqli)) return $out;

        $maxAttempts = sec_merchant_max_attempts();
        $lockMins    = sec_merchant_lockout_mins();
        $ipEnc       = sec_kms_encrypt($ip);

        try {
            /* increment counter */
            $u = $mysqli->prepare("
                UPDATE merchant_info
                   SET failed_login_attempts = COALESCE(failed_login_attempts, 0) + 1,
                       last_failed_login_at  = NOW(),
                       last_failed_login_ip  = ?
                 WHERE merchant_id = ?
                 LIMIT 1
            ");
            $u->bind_param("ss", $ipEnc, $merchant_id);
            $u->execute();
            $u->close();

            /* read back */
            $state = sec_get_lockout_state($merchant_id);
            $out['attempts'] = $state['attempts'];

            /* if we just hit/exceeded the threshold and we aren't already locked, lock now */
            if ($state['attempts'] >= $maxAttempts && empty($state['locked'])) {
                $until = date('Y-m-d H:i:s', time() + $lockMins * 60);
                $reason = "Auto-locked: $maxAttempts failed login attempts (last from IP recorded)";
                $reasonEnc = sec_kms_encrypt($reason);
                $byEnc = sec_kms_encrypt('SYSTEM_AUTO');

                /* also flip merchant_blocked = 'yes' so existing block UI surfaces it */
                $u2 = $mysqli->prepare("
                    UPDATE merchant_info
                       SET login_lockout_until = ?,
                           merchant_blocked    = 'yes',
                           blocked_by_admin    = ?,
                           blocked_at          = NOW(),
                           block_reason        = ?
                     WHERE merchant_id = ?
                     LIMIT 1
                ");
                $u2->bind_param("ssss", $until, $byEnc, $reasonEnc, $merchant_id);
                $u2->execute();
                $u2->close();

                /* kill all active sessions for this merchant */
                try {
                    $u3 = $mysqli->prepare("UPDATE user_sessions SET status='logged_out' WHERE merchant_id = ? AND status='active'");
                    $u3->bind_param("s", $merchant_id);
                    $u3->execute();
                    $u3->close();
                } catch (\Throwable $e) {}

                $out['locked']       = true;
                $out['locked_until'] = $until;
            }
        } catch (\Throwable $e) {
            error_log('[sec_record_failed_login] ' . $e->getMessage());
        }

        return $out;
    }

    function sec_clear_failed_login($merchant_id): void {
        global $mysqli;
        if (!isset($mysqli) || !($mysqli instanceof mysqli)) return;
        try {
            $u = $mysqli->prepare("
                UPDATE merchant_info
                   SET failed_login_attempts = 0,
                       login_lockout_until   = NULL
                 WHERE merchant_id = ?
                 LIMIT 1
            ");
            $u->bind_param("s", $merchant_id);
            $u->execute();
            $u->close();
        } catch (\Throwable $e) {}
    }
}
