<?php
/**
 * ============================================================================
 *  STAFF (admin/user) session tracking + enforcement.
 *  Mirror of the merchant user_sessions system, for users-table accounts.
 *
 *  Table: staff_sessions
 *    user_id, session_token, ip_address, device, browser,
 *    status ('active'|'logged_out'|'forced_out'), created_at, last_activity
 *
 *  users extra columns: user_blocked ('yes'/NULL), blocked_at, block_reason,
 *                       blocked_by
 *
 *  Flow:
 *    - login_process.php  → ss_record_login()  (after blocked-check)
 *    - perm_ensure_schema → ss_guard()         (every admin page/ajax:
 *         touch last_activity; if session row revoked or user blocked →
 *         destroy session → redirect to admin_login.php)
 *    - logout.php         → ss_mark_logout()
 * ============================================================================ */

/* Idle auto-logout window. No activity for longer than this → session is
   force-logged-out and its staff_sessions.status flips to 'forced_out' so the
   admin list (user.php) reflects it. 30 hours = 30*60*60 seconds.
   Change the number below if you want a shorter/longer window. */
if (!defined('SS_IDLE_LIMIT_SECONDS')) {
    define('SS_IDLE_LIMIT_SECONDS', 30 * 60 * 60);
}

if (!function_exists('ss_ensure_schema')) {

    function ss_ensure_schema(mysqli $mysqli): void
    {
        if (!empty($_SESSION['__ss_schema_ok'])) return;
        try {
            @mysqli_query($mysqli, "
                CREATE TABLE IF NOT EXISTS staff_sessions (
                    id            INT AUTO_INCREMENT PRIMARY KEY,
                    user_id       INT NOT NULL,
                    session_token VARCHAR(64) NOT NULL,
                    ip_address    VARCHAR(64) NULL,
                    device        VARCHAR(120) NULL,
                    browser       VARCHAR(120) NULL,
                    status        VARCHAR(20) NOT NULL DEFAULT 'active',
                    created_at    DATETIME NULL,
                    last_activity DATETIME NULL,
                    INDEX idx_ss_user (user_id),
                    INDEX idx_ss_token (session_token),
                    INDEX idx_ss_status (status)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");
            foreach ([
                'user_blocked' => "VARCHAR(5) NULL",
                'blocked_at'   => "DATETIME NULL",
                'block_reason' => "TEXT NULL",
                'blocked_by'   => "VARCHAR(190) NULL",
            ] as $col => $ddl) {
                $r = @mysqli_query($mysqli, "SHOW COLUMNS FROM users LIKE '$col'");
                if ($r) {
                    if (mysqli_num_rows($r) === 0) {
                        @mysqli_query($mysqli, "ALTER TABLE users ADD COLUMN `$col` $ddl");
                    }
                    mysqli_free_result($r);
                }
            }
            $_SESSION['__ss_schema_ok'] = 1;
        } catch (\Throwable $e) {
            error_log('[ss_ensure_schema] ' . $e->getMessage());
        }
    }

    /* ── client info helpers ── */
    function ss_client_ip(): string
    {
        foreach (['HTTP_CF_CONNECTING_IP','HTTP_X_FORWARDED_FOR','REMOTE_ADDR'] as $k) {
            if (!empty($_SERVER[$k])) {
                $ip = trim(explode(',', (string)$_SERVER[$k])[0]);
                if (filter_var($ip, FILTER_VALIDATE_IP)) return $ip;
            }
        }
        return (string)($_SERVER['REMOTE_ADDR'] ?? '');
    }

    function ss_parse_ua(): array
    {
        $ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
        $device = 'Desktop';
        if (preg_match('/mobile|android|iphone/i', $ua))      $device = 'Mobile';
        elseif (preg_match('/ipad|tablet/i', $ua))            $device = 'Tablet';
        if (preg_match('/Windows/i', $ua))        $device .= ' · Windows';
        elseif (preg_match('/Mac OS X/i', $ua))   $device .= ' · macOS';
        elseif (preg_match('/Android/i', $ua))    $device .= ' · Android';
        elseif (preg_match('/iPhone|iPad/i',$ua)) $device .= ' · iOS';
        elseif (preg_match('/Linux/i', $ua))      $device .= ' · Linux';
        $browser = 'Other';
        if (preg_match('/Edg\//i', $ua))          $browser = 'Edge';
        elseif (preg_match('/OPR\//i', $ua))      $browser = 'Opera';
        elseif (preg_match('/Chrome\//i', $ua))   $browser = 'Chrome';
        elseif (preg_match('/Safari\//i', $ua))   $browser = 'Safari';
        elseif (preg_match('/Firefox\//i', $ua))  $browser = 'Firefox';
        return [$device, $browser];
    }

    /* ── record a fresh login session ── */
    function ss_record_login(mysqli $mysqli, int $userId): string
    {
        ss_ensure_schema($mysqli);
        $token = bin2hex(random_bytes(24));
        [$device, $browser] = ss_parse_ua();
        $ip = ss_client_ip();
        $st = $mysqli->prepare("
            INSERT INTO staff_sessions (user_id, session_token, ip_address, device, browser, status, created_at, last_activity)
            VALUES (?, ?, ?, ?, ?, 'active', NOW(), NOW())
        ");
        if ($st) {
            $st->bind_param("issss", $userId, $token, $ip, $device, $browser);
            $st->execute();
            $st->close();
        }
        $_SESSION['user']['ss_token'] = $token;
        return $token;
    }

    /* ── per-request guard: touch + enforce force-logout / block ──
       Returns silently when all good. On violation: destroys session and
       redirects (HTML) / 401 JSON (ajax-ish), then exits. */
    function ss_guard(mysqli $mysqli): void
    {
        if (empty($_SESSION['user']['id'])) return;
        ss_ensure_schema($mysqli);

        $uid   = (int)$_SESSION['user']['id'];
        $token = (string)($_SESSION['user']['ss_token'] ?? '');

        /* 1. user blocked? */
        $blocked = false;
        $st = $mysqli->prepare("SELECT user_blocked FROM users WHERE id = ? LIMIT 1");
        if ($st) {
            $st->bind_param("i", $uid);
            $st->execute();
            $st->bind_result($ub);
            $st->fetch();
            $st->close();
            $blocked = (strtolower((string)$ub) === 'yes');
        }

        /* 2. session row revoked? (old logins without token are tolerated)
              + idle? (active but no activity for SS_IDLE_LIMIT_SECONDS) */
        $revoked = false;
        $idled   = false;
        if ($token !== '') {
            $st = $mysqli->prepare("SELECT status, UNIX_TIMESTAMP(last_activity) FROM staff_sessions WHERE session_token = ? LIMIT 1");
            if ($st) {
                $st->bind_param("s", $token);
                $st->execute();
                $st->bind_result($sstat, $slastTs);
                $hit = $st->fetch();
                $st->close();
                if ($hit) {
                    $isActive = (strtolower((string)$sstat) === 'active');
                    if (!$isActive) {
                        $revoked = true;
                    } elseif ($slastTs && (time() - (int)$slastTs) > SS_IDLE_LIMIT_SECONDS) {
                        /* idle past the limit → auto force-logout */
                        $idled = true;
                        $up = $mysqli->prepare("UPDATE staff_sessions SET status = 'forced_out' WHERE session_token = ? LIMIT 1");
                        if ($up) { $up->bind_param("s", $token); $up->execute(); $up->close(); }
                    }
                }
            }
        }

        if ($blocked || $revoked || $idled) {
            if ($token !== '' && !$revoked) {
                $up = $mysqli->prepare("UPDATE staff_sessions SET status = 'forced_out' WHERE session_token = ? LIMIT 1");
                if ($up) { $up->bind_param("s", $token); $up->execute(); $up->close(); }
            }
            $_SESSION = [];
            @session_destroy();
            $isAjax = (strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest')
                   || (strpos((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') !== false);
            $msg = $blocked ? 'Account blocked by admin'
                            : ($idled ? 'Signed out due to inactivity' : 'Session terminated by admin');
            $flag = $blocked ? 'kicked' : ($idled ? 'idle' : 'kicked');
            if ($isAjax) {
                http_response_code(401);
                header('Content-Type: application/json');
                echo json_encode(['status' => 'error', 'message' => $msg]);
            } else {
                header('Location: ' . (strpos((string)($_SERVER['SCRIPT_NAME'] ?? ''), '/ajax') !== false ? '../' : '') . 'admin_login.php?' . $flag . '=1');
            }
            exit;
        }

        /* 3. touch last_activity (cheap, once per 30s) */
        $now = time();
        if ($token !== '' && ($now - (int)($_SESSION['user']['ss_touch'] ?? 0)) > 30) {
            $_SESSION['user']['ss_touch'] = $now;
            $up = $mysqli->prepare("UPDATE staff_sessions SET last_activity = NOW() WHERE session_token = ? LIMIT 1");
            if ($up) { $up->bind_param("s", $token); $up->execute(); $up->close(); }
        }
    }

    /* ── sweep idle sessions ──
       Flip any 'active' session that has been inactive beyond the idle window
       to 'forced_out'. Called from the admin list (user.php) so stale sessions
       show the correct status even if that user never makes another request. */
    function ss_sweep_idle(mysqli $mysqli): void
    {
        ss_ensure_schema($mysqli);
        $secs = (int) SS_IDLE_LIMIT_SECONDS;
        $sql  = "UPDATE staff_sessions
                    SET status = 'forced_out'
                  WHERE status = 'active'
                    AND last_activity < (NOW() - INTERVAL ? SECOND)";
        $st = $mysqli->prepare($sql);
        if ($st) { $st->bind_param("i", $secs); $st->execute(); $st->close(); }
    }

    /* ── logout (self) ── */
    function ss_mark_logout(mysqli $mysqli): void
    {
        $token = (string)($_SESSION['user']['ss_token'] ?? '');
        if ($token === '') return;
        ss_ensure_schema($mysqli);
        $up = $mysqli->prepare("UPDATE staff_sessions SET status = 'logged_out', last_activity = NOW() WHERE session_token = ? LIMIT 1");
        if ($up) { $up->bind_param("s", $token); $up->execute(); $up->close(); }
    }
}
