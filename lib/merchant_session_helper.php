<?php
/**
 * ============================================================================
 *  Merchant session snapshot helper.
 *
 *  Adds two sets of columns to `merchant_info`:
 *
 *    first_*   →  captured ONCE at registration. Immutable thereafter.
 *    last_*    →  overwritten on EVERY successful login.
 *
 *  Both sets are KMS-encrypted (except device/browser short strings + timestamps).
 *
 *  Also prunes `user_sessions` to stop the table from bloating:
 *    - active sessions are never touched (the existing 3-session cap handles
 *      multi-device login)
 *    - logged_out rows older than the latest 5 per merchant are deleted
 *
 *  Public API:
 *    msh_ensure_columns($mysqli)
 *    msh_capture_context($lat, $lng)        → array
 *    msh_save_first_snapshot($mysqli, $merchant_id, $ctx)
 *    msh_save_last_snapshot($mysqli, $merchant_id, $ctx)
 *    msh_prune_logged_out($mysqli, $merchant_id, $keep = 5)
 *
 *  Requires: $mysqli + auth/kms/kms_helper.php (for encryptData()) in scope.
 * ============================================================================ */

if (!function_exists('msh_ensure_columns')) {

    /** One-shot per session — auto-migrates first_* + last_* columns. */
    function msh_ensure_columns(mysqli $mysqli) {
        if (!empty($_SESSION['__msh_cols_ok'])) return;

        $cols = [
            // first_* — registration snapshot
            ['first_ip',             'TEXT NULL'],
            ['first_location',       'TEXT NULL'],
            ['first_lat',            'VARCHAR(255) NULL'],
            ['first_lng',            'VARCHAR(255) NULL'],
            ['first_device',         'VARCHAR(80) NULL'],
            ['first_browser',        'VARCHAR(80) NULL'],
            ['first_user_agent',     'TEXT NULL'],
            ['first_registered_at',  'DATETIME NULL'],
            // last_* — overwritten on every login
            ['last_ip',              'TEXT NULL'],
            ['last_location',        'TEXT NULL'],
            ['last_lat',             'VARCHAR(255) NULL'],
            ['last_lng',             'VARCHAR(255) NULL'],
            ['last_device',          'VARCHAR(80) NULL'],
            ['last_browser',         'VARCHAR(80) NULL'],
            ['last_user_agent',      'TEXT NULL'],
            ['last_login_at',        'DATETIME NULL'],
        ];

        try {
            foreach ($cols as [$name, $type]) {
                $r = @mysqli_query($mysqli, "SHOW COLUMNS FROM merchant_info LIKE '$name'");
                $has = ($r && mysqli_num_rows($r) > 0);
                if ($r) mysqli_free_result($r);
                if (!$has) {
                    @mysqli_query($mysqli, "ALTER TABLE merchant_info ADD COLUMN `$name` $type");
                }
            }
            $_SESSION['__msh_cols_ok'] = 1;
        } catch (\Throwable $e) {
            /* silent — page can still render */
        }
    }

    /* ----------------------------------------------------------------------
     *  Context capture — pulls IP, location (GPS → IP fallback), UA, device,
     *  browser from the current request. Returns an associative array.
     * ---------------------------------------------------------------------- */
    function msh_capture_context($lat = '', $lng = '') {

        /* IP */
        $ip = '';
        if (!empty($_SERVER['HTTP_CLIENT_IP'])) {
            $ip = $_SERVER['HTTP_CLIENT_IP'];
        } elseif (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $ip = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'])[0];
        } else {
            $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        }
        $ip = trim($ip);
        if ($ip === '::1') $ip = '127.0.0.1';

        /* User-agent */
        $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? '';

        /* Device */
        $device = preg_match('/mobile/i', $userAgent) ? 'Mobile' : 'Desktop';

        /* Browser */
        $browser = 'Unknown';
        if (strpos($userAgent, 'Edg') !== false) {
            $browser = 'Edge';
        } elseif (strpos($userAgent, 'OPR') !== false) {
            $browser = 'Opera';
        } elseif (strpos($userAgent, 'Firefox') !== false) {
            $browser = 'Firefox';
        } elseif (strpos($userAgent, 'Safari') !== false && strpos($userAgent, 'Chrome') === false) {
            $browser = 'Safari';
        } elseif (strpos($userAgent, 'Chrome') !== false) {
            if (isset($_SERVER['HTTP_SEC_CH_UA']) && strpos($_SERVER['HTTP_SEC_CH_UA'], 'Brave') !== false) {
                $browser = 'Brave';
            } else {
                $browser = 'Chrome';
            }
        }

        /* Location — GPS priority, IP fallback */
        $location = 'Unknown';
        $lat = (string) $lat;
        $lng = (string) $lng;

        if ($lat !== '' && $lng !== '') {
            $geoUrl = "https://nominatim.openstreetmap.org/reverse?format=json&lat="
                    . urlencode($lat) . "&lon=" . urlencode($lng);
            $opts = ['http' => ['header' => "User-Agent: imoneypg/1.0\r\n", 'timeout' => 4]];
            $ctx  = stream_context_create($opts);
            $geoData = @file_get_contents($geoUrl, false, $ctx);
            if ($geoData) {
                $geo = json_decode($geoData, true);
                if (!empty($geo['display_name'])) {
                    $location = $geo['display_name'];
                }
            }
        }
        if ($location === 'Unknown') {
            if ($ip === '127.0.0.1' || strpos($ip, '10.') === 0 || strpos($ip, '192.168.') === 0) {
                $location = 'Private Network';
            } elseif ($ip !== '') {
                $api = @file_get_contents("http://ip-api.com/json/" . urlencode($ip), false,
                    stream_context_create(['http' => ['timeout' => 4]]));
                if ($api !== false) {
                    $d = json_decode($api, true);
                    if ($d && ($d['status'] ?? '') === 'success') {
                        $city    = $d['city']    ?? '';
                        $country = $d['country'] ?? '';
                        $location = trim($city . ($city && $country ? ', ' : '') . $country);
                        if ($location === '') $location = 'Unknown';
                    }
                }
            }
        }

        return [
            'ip'         => $ip,
            'location'   => $location,
            'lat'        => $lat,
            'lng'        => $lng,
            'device'     => $device,
            'browser'    => $browser,
            'user_agent' => $userAgent,
        ];
    }

    /* ----------------------------------------------------------------------
     *  Save first snapshot — only writes if first_registered_at IS NULL.
     *  Safe to call multiple times; subsequent calls are no-ops.
     * ---------------------------------------------------------------------- */
    function msh_save_first_snapshot(mysqli $mysqli, $merchant_id, array $ctx) {
        if (!$merchant_id) return;
        msh_ensure_columns($mysqli);

        /* check existing */
        $st = $mysqli->prepare("SELECT first_registered_at FROM merchant_info WHERE merchant_id = ? LIMIT 1");
        if (!$st) return;
        $st->bind_param("s", $merchant_id);
        $st->execute();
        $st->bind_result($existing);
        $st->fetch();
        $st->close();
        if (!empty($existing)) return; /* already set — immutable */

        $encIp        = function_exists('encryptData') ? encryptData($ctx['ip']         ?? '') : ($ctx['ip']         ?? '');
        $encLoc       = function_exists('encryptData') ? encryptData($ctx['location']   ?? '') : ($ctx['location']   ?? '');
        $encLat       = function_exists('encryptData') ? encryptData($ctx['lat']        ?? '') : ($ctx['lat']        ?? '');
        $encLng       = function_exists('encryptData') ? encryptData($ctx['lng']        ?? '') : ($ctx['lng']        ?? '');
        $encUA        = function_exists('encryptData') ? encryptData($ctx['user_agent'] ?? '') : ($ctx['user_agent'] ?? '');
        $device       = (string)($ctx['device']  ?? '');
        $browser      = (string)($ctx['browser'] ?? '');

        try {
            $u = $mysqli->prepare("
                UPDATE merchant_info
                   SET first_ip            = ?,
                       first_location      = ?,
                       first_lat           = ?,
                       first_lng           = ?,
                       first_device        = ?,
                       first_browser       = ?,
                       first_user_agent    = ?,
                       first_registered_at = NOW()
                 WHERE merchant_id = ?
                 LIMIT 1
            ");
            if ($u) {
                $u->bind_param("ssssssss",
                    $encIp, $encLoc, $encLat, $encLng,
                    $device, $browser, $encUA, $merchant_id);
                $u->execute();
                $u->close();
            }
        } catch (\Throwable $e) {
            error_log('[msh_save_first_snapshot] ' . $e->getMessage());
        }
    }

    /* ----------------------------------------------------------------------
     *  Save last snapshot — always overwrites. Call on every successful login.
     * ---------------------------------------------------------------------- */
    function msh_save_last_snapshot(mysqli $mysqli, $merchant_id, array $ctx) {
        if (!$merchant_id) return;
        msh_ensure_columns($mysqli);

        $encIp   = function_exists('encryptData') ? encryptData($ctx['ip']         ?? '') : ($ctx['ip']         ?? '');
        $encLoc  = function_exists('encryptData') ? encryptData($ctx['location']   ?? '') : ($ctx['location']   ?? '');
        $encLat  = function_exists('encryptData') ? encryptData($ctx['lat']        ?? '') : ($ctx['lat']        ?? '');
        $encLng  = function_exists('encryptData') ? encryptData($ctx['lng']        ?? '') : ($ctx['lng']        ?? '');
        $encUA   = function_exists('encryptData') ? encryptData($ctx['user_agent'] ?? '') : ($ctx['user_agent'] ?? '');
        $device  = (string)($ctx['device']  ?? '');
        $browser = (string)($ctx['browser'] ?? '');

        try {
            $u = $mysqli->prepare("
                UPDATE merchant_info
                   SET last_ip         = ?,
                       last_location   = ?,
                       last_lat        = ?,
                       last_lng        = ?,
                       last_device     = ?,
                       last_browser    = ?,
                       last_user_agent = ?,
                       last_login_at   = NOW()
                 WHERE merchant_id = ?
                 LIMIT 1
            ");
            if ($u) {
                $u->bind_param("ssssssss",
                    $encIp, $encLoc, $encLat, $encLng,
                    $device, $browser, $encUA, $merchant_id);
                $u->execute();
                $u->close();
            }
        } catch (\Throwable $e) {
            error_log('[msh_save_last_snapshot] ' . $e->getMessage());
        }
    }

    /* ----------------------------------------------------------------------
     *  Prune user_sessions — deletes old logged_out rows for this merchant.
     *  Keeps the latest $keep logged_out rows (default 5) for audit context;
     *  active rows are NEVER touched (existing 3-session cap manages those).
     * ---------------------------------------------------------------------- */
    function msh_prune_logged_out(mysqli $mysqli, $merchant_id, $keep = 5) {
        if (!$merchant_id) return;
        $keep = max(0, (int) $keep);

        try {
            /* find the cutoff id — keep the $keep most-recent logged_out rows;
               anything older gets deleted */
            $offset = $keep;
            $st = $mysqli->prepare("
                SELECT id FROM user_sessions
                 WHERE merchant_id = ? AND status = 'logged_out'
              ORDER BY last_activity DESC, id DESC
                 LIMIT 1 OFFSET ?
            ");
            if (!$st) return;
            $st->bind_param("si", $merchant_id, $offset);
            $st->execute();
            $st->bind_result($cutoffId);
            $hasCutoff = $st->fetch();
            $st->close();

            if (!$hasCutoff || !$cutoffId) {
                /* fewer than $keep logged_out rows exist — nothing to prune */
                return;
            }

            /* delete rows older than (or equal to) the cutoff */
            $d = $mysqli->prepare("
                DELETE FROM user_sessions
                 WHERE merchant_id = ?
                   AND status = 'logged_out'
                   AND id <= ?
            ");
            if ($d) {
                $d->bind_param("si", $merchant_id, $cutoffId);
                $d->execute();
                $d->close();
            }
        } catch (\Throwable $e) {
            error_log('[msh_prune_logged_out] ' . $e->getMessage());
        }
    }
}
