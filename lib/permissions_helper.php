<?php
/**
 * ============================================================================
 *  Permissions helper — granular access control for non-admin users.
 *
 *  Usage:
 *      require_once __DIR__ . '/lib/permissions_helper.php';   // (or correct relative path)
 *      if (has_perm('view_merchants')) { ... }
 *      require_perm('act_delete_merchant');                    // 403 + redirect on fail
 *
 *  Storage:
 *      users.permissions  TEXT NULL   (JSON encoded array of allowed keys)
 *      role='admin'       → permissions ignored (admin bypasses ALL gates)
 *      role='user'        → only keys present in JSON are allowed
 *
 *  Requires: $mysqli already in scope when called from a page that has db.php.
 *  Auto-migration runs once per session.
 * ============================================================================ */

if (!function_exists('perm_views_catalog')) {

    /**
     * VIEWS — page-level access. Map of perm_key => human label.
     */
    function perm_views_catalog() {
        return [
            'view_dashboard'         => 'Admin Dashboard',
            'view_merchants'         => 'Merchants list & application detail',
            'view_merchant_sessions' => 'Live merchant sessions',
            'view_rejected'          => 'Rejected applications',
            'view_logs'              => 'Application logs',
            'view_security'          => 'Security center',
            'view_audit'             => 'Audit logs',
            'view_admin_list'        => 'Admin & user list',
            'view_settings'          => 'Settings (read-only)',
            'view_trash'             => 'Trash',
            'view_health_status'     => 'Health Status page (run + view system checks)',
            'view_channels'          => 'Channel partners list & sub-merchant drill-down',
            'view_verification'      => 'Verification tab — checker-passed applications (MAKER)',
            'view_sla_aging'         => 'SLA / Aging — pending applications by age',
            'view_messages'          => 'Messages — merchant chat inbox & replies',
            'view_developer'         => 'Developer tools & testing (no-OTP create, PG push tester, delete)',
            'view_vkyc'              => 'Video KYC — start live video calls & verify merchants',
        ];
    }

    /**
     * ACTIONS — mutating operations. Map of perm_key => human label.
     */
    function perm_actions_catalog() {
        return [
            'act_edit_merchant'      => 'Edit merchant application',
            'act_push_merchant'      => 'Push merchant to PG / Tech',
            'act_delete_merchant'    => 'Move merchant to trash',
            'act_restore_trash'      => 'Restore from trash',
            'act_delete_rejected'    => 'Delete rejected application',
            'act_view_merchant_info' => 'View merchant info popup (eye icon)',
            'act_force_logout'       => 'Force-logout merchant(s)',
            'act_block_merchant'     => 'Block / Unblock merchant',
            'act_unblock_ip'         => 'Unblock IPs in Security center',
            'act_secondary_bank'     => 'Add / manage secondary bank account',
            'act_manage_users'       => 'Add / edit / delete admin & users',
            'act_modify_settings'    => 'Change application settings',
            'act_make_channel'       => 'Mark merchant as channel partner',
            'act_admin_unlink_channel' => 'Unlink sub-merchant from its channel (escape hatch)',
            'act_checker_pass'       => 'Checker — final-pass an application (maker-checker)',
            'act_update_status'      => 'Quick Status update button (merchants list)',
            'act_request_documents'  => 'Request additional documents from a merchant',
            'act_add_merchant'       => 'Add a merchant manually (no-OTP create)',
        ];
    }

    /** Combined catalog — every valid perm key in one array. */
    function perm_all_keys() {
        return array_merge(
            array_keys(perm_views_catalog()),
            array_keys(perm_actions_catalog())
        );
    }

    /** Friendly label for a key, fallback to the key itself. */
    function perm_label($key) {
        $views   = perm_views_catalog();
        $actions = perm_actions_catalog();
        if (isset($views[$key]))   return $views[$key];
        if (isset($actions[$key])) return $actions[$key];
        return $key;
    }

    /* ------------------------------------------------------------------
     *  Schema auto-migration. Runs once per session — cheap NO-OP after.
     *  Adds `permissions TEXT NULL` to users table if missing.
     * ------------------------------------------------------------------ */
    function perm_ensure_schema() {
        /* 🔄 LIVE PERM REFRESH — session perms har page-load par DB se
           reload (single PK lookup). Admin ne abhi perms badle ho to
           user ko logout/login nahi karna padta.
           static guard = no recursion (perm_load_for_user → ensure_schema). */
        global $mysqli;
        static $__permRefreshing = false;
        if (!$__permRefreshing
            && isset($mysqli) && ($mysqli instanceof mysqli)
            && !empty($_SESSION['user']['id'])
            && !is_admin_session()) {
            $__permRefreshing = true;
            perm_load_for_user((int)$_SESSION['user']['id']);
            $__permRefreshing = false;
        }

        /* 🛡 STAFF SESSION GUARD — force-logout / block enforcement +
           last_activity touch (single choke-point for all admin pages). */
        if (isset($mysqli) && ($mysqli instanceof mysqli) && !empty($_SESSION['user']['id'])) {
            require_once __DIR__ . '/staff_sessions_helper.php';
            ss_guard($mysqli);
        }

        if (!empty($_SESSION['__perm_schema_ok'])) return;

        if (!isset($mysqli) || !($mysqli instanceof mysqli)) return;

        try {
            $res = @mysqli_query($mysqli, "SHOW COLUMNS FROM users LIKE 'permissions'");
            $hasCol = ($res && mysqli_num_rows($res) > 0);
            if ($res) mysqli_free_result($res);

            if (!$hasCol) {
                @mysqli_query($mysqli, "ALTER TABLE users ADD COLUMN permissions TEXT NULL");
            }
            $_SESSION['__perm_schema_ok'] = 1;
        } catch (\Throwable $e) {
            /* silent — page can still render even if migration fails */
        }
    }

    /* ------------------------------------------------------------------
     *  Lookup helpers
     * ------------------------------------------------------------------ */

    /** Is the current session an admin? */
    function is_admin_session() {
        return isset($_SESSION['user']['role'])
            && strtolower(trim((string)$_SESSION['user']['role'])) === 'admin';
    }

    /**
     * Return the current user's permission array.
     * Admin → returns ['*'] sentinel (caller should treat as all-allowed).
     * Non-admin → permissions array loaded into session at login; if empty/missing
     *             returns []  (locked out of everything except home).
     */
    function current_permissions() {
        if (is_admin_session()) return ['*'];

        /* Re-read the user's permissions from the DB once per request so that
           changes an admin makes take effect on the user's NEXT page load —
           no logout/login needed. Cached for the request to avoid extra queries. */
        static $cache = null;
        if ($cache !== null) return $cache;

        global $mysqli;
        $uid = (int) ($_SESSION['user']['id'] ?? 0);
        if ($uid > 0 && isset($mysqli) && $mysqli instanceof mysqli) {
            if ($st = @$mysqli->prepare("SELECT permissions FROM users WHERE id = ? LIMIT 1")) {
                $st->bind_param('i', $uid);
                if ($st->execute()) {
                    $st->bind_result($json); $st->fetch(); $st->close();
                    $cache = perm_decode($json ?? '');
                    $_SESSION['user']['permissions'] = $cache;   // keep session in sync
                    return $cache;
                }
                $st->close();
            }
        }

        /* fallback: whatever was loaded into the session at login */
        $p = $_SESSION['user']['permissions'] ?? null;
        $cache = is_array($p) ? $p : [];
        return $cache;
    }

    /** Decode persisted JSON → clean array of allowed keys (whitelisted). */
    function perm_decode($json) {
        if ($json === null || $json === '') return [];
        $decoded = json_decode($json, true);
        if (!is_array($decoded)) return [];
        $valid = perm_all_keys();
        $out = [];
        foreach ($decoded as $k) {
            if (is_string($k) && in_array($k, $valid, true)) $out[] = $k;
        }
        return array_values(array_unique($out));
    }

    /** Encode an array of perm keys → DB-safe JSON (whitelisted, deduped). */
    function perm_encode(array $keys) {
        $valid = perm_all_keys();
        $clean = [];
        foreach ($keys as $k) {
            if (is_string($k) && in_array($k, $valid, true)) $clean[] = $k;
        }
        $clean = array_values(array_unique($clean));
        return json_encode($clean);
    }

    /**
     * Sanitize an incoming HTTP form input (expected: permissions[] array)
     * → returns a clean, whitelisted array. Use before saving to DB.
     */
    function perm_sanitize_input($input) {
        if (!is_array($input)) return [];
        return perm_decode(json_encode($input));
    }

    /**
     * Load permissions from DB for a given user id and stash into the session.
     * Call once after successful login (from auth/login_process.php).
     */
    function perm_load_for_user($userId) {
        global $mysqli;
        if (!isset($mysqli) || !($mysqli instanceof mysqli)) return;
        if (!$userId) return;

        perm_ensure_schema();

        $stmt = $mysqli->prepare("SELECT permissions FROM users WHERE id = ? LIMIT 1");
        if (!$stmt) return;
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $stmt->bind_result($json);
        $stmt->fetch();
        $stmt->close();

        $_SESSION['user']['permissions'] = perm_decode($json ?? '');
    }

    /* ------------------------------------------------------------------
     *  Gate helpers
     * ------------------------------------------------------------------ */

    /** Does the current session have the given permission key? */
    function has_perm($key) {
        if (is_admin_session()) return true;             // admin bypasses all gates
        $perms = current_permissions();
        return in_array($key, $perms, true);
    }

    /**
     * Hard gate — kicks the user out if they don't have $key.
     * Use at the top of restricted pages or POST endpoints.
     *
     *   require_perm('view_dashboard');
     *   require_perm('act_delete_merchant', '/uat-onboarding/merchants-list.php');
     *
     * @param string      $key       Permission key (must exist in perm_all_keys).
     * @param string|null $redirectTo Optional URL to redirect to on deny.
     *                                If null, sends a 403 + minimal HTML message.
     */
    function require_perm($key, $redirectTo = null) {
        if (has_perm($key)) return;

        if (!headers_sent() && $redirectTo) {
            header("Location: " . $redirectTo);
            exit;
        }

        http_response_code(403);
        $label = perm_label($key);
        // Minimal, dependency-free deny page (matches site palette).
        ?><!doctype html>
<html><head><meta charset="utf-8"><title>Access denied</title>
<style>
 body{font-family:'Inter',-apple-system,sans-serif;background:#f4f6fb;color:#0e1726;
      display:grid;place-items:center;min-height:100vh;margin:0}
 .box{background:#fff;border:1px solid #e6eaf2;border-radius:18px;padding:36px 40px;
      max-width:440px;text-align:center;box-shadow:0 12px 40px rgba(11,18,32,0.08)}
 .ic{width:64px;height:64px;border-radius:50%;background:#fef2f2;color:#b91c1c;
     display:grid;place-items:center;font-size:30px;margin:0 auto 14px}
 h3{margin:0 0 6px;font-weight:800;font-size:22px}
 p{margin:0 0 18px;color:#64748b;font-size:13.5px;line-height:1.5}
 code{background:#f1f5f9;padding:2px 8px;border-radius:6px;font-size:12.5px;color:#475569}
 a{display:inline-block;background:linear-gradient(135deg,#3b82f6,#1d4ed8);color:#fff;
   padding:10px 22px;border-radius:10px;text-decoration:none;font-weight:600;font-size:13.5px}
</style></head>
<body><div class="box">
 <div class="ic">&#x1F512;</div>
 <h3>Access denied</h3>
 <p>You don't have permission to perform this action.<br>
    Required: <code><?= htmlspecialchars($label) ?></code></p>
 <a href="javascript:history.back()">Go back</a>
</div></body></html><?php
        exit;
    }

    /**
     * Page-style gate — show a soft "no access" inline on a page you don't
     * want to fully redirect away from. Returns true if allowed; false (and
     * caller should `return` / `exit`) if denied.
     */
    function ensure_perm_or_inline_deny($key) {
        if (has_perm($key)) return true;
        echo '<div style="margin:30px;padding:24px;background:#fef2f2;border:1px solid #fecaca;'
           . 'border-radius:14px;color:#b91c1c;font-family:Inter,sans-serif">'
           . '<b>Access denied.</b> Required permission: <code>'
           . htmlspecialchars(perm_label($key)) . '</code>'
           . '</div>';
        return false;
    }
}
