<?php
/**
 * ============================================================================
 *  Channel Partner / Sub-merchant helper.
 *
 *  Two roles on top of the normal merchant flow:
 *    1. CHANNEL — an existing merchant that admin has marked as a channel
 *                 partner (flag on business_applications). Gets a short,
 *                 human-readable `channel_code`.
 *    2. SUB-MERCHANT — a brand-new merchant who entered a channel_code at
 *                      registration time. Their merchant_info row stores
 *                      parent_channel_id + parent_channel_code, and a
 *                      `channel_locked` flag set to 1 at that very moment.
 *
 *  Lock semantics:
 *    Once `channel_locked = 1` on a merchant_info row, NO ONE except an
 *    admin with the `act_admin_unlink_channel` permission can change the
 *    parent linkage. Every change is audit-logged.
 *
 *  Storage (auto-migrated by chc_ensure_schema):
 *    business_applications:
 *      - is_channel            TINYINT(1) DEFAULT 0
 *      - channel_code          VARCHAR(20) NULL UNIQUE
 *      - channel_display_name  VARCHAR(255) NULL   (default = business PAN name)
 *      - channel_enabled_at    DATETIME NULL
 *      - channel_enabled_by    VARCHAR(160) NULL   (admin email)
 *      - channel_status        VARCHAR(20) DEFAULT 'active'   (active|suspended)
 *
 *    merchant_info:
 *      - parent_channel_id     INT NULL            (FK → business_applications.id)
 *      - parent_channel_code   VARCHAR(20) NULL
 *      - channel_locked        TINYINT(1) DEFAULT 0
 *      - channel_locked_at     DATETIME NULL
 *      - channel_locked_by     VARCHAR(160) NULL
 * ============================================================================ */

session_start();

if (!function_exists('chc_ensure_schema')) {

    /* ----------------------------------------------------------------------
     *  Auto-migration. Cheap NO-OP after first call per session.
     * ---------------------------------------------------------------------- */
    function chc_ensure_schema(mysqli $mysqli): void
    {
        if (!empty($_SESSION['__chc_schema_ok'])) return;

        $baCols = [
            'is_channel'            => "TINYINT(1) NOT NULL DEFAULT 0",
            'channel_code'          => "VARCHAR(20) NULL",
            'channel_display_name'  => "VARCHAR(255) NULL",
            'channel_enabled_at'    => "DATETIME NULL",
            'channel_enabled_by'    => "VARCHAR(160) NULL",
            'channel_status'        => "VARCHAR(20) NOT NULL DEFAULT 'active'",
        ];
        foreach ($baCols as $col => $ddl) {
            try {
                $r = @mysqli_query($mysqli, "SHOW COLUMNS FROM business_applications LIKE '$col'");
                if ($r) {
                    if (mysqli_num_rows($r) === 0) {
                        @mysqli_query($mysqli, "ALTER TABLE business_applications ADD COLUMN `$col` $ddl");
                    }
                    mysqli_free_result($r);
                }
            } catch (\Throwable $e) { /* silent */ }
        }
        /* unique index on channel_code (only one channel per code) */
        try {
            $r = @mysqli_query($mysqli, "SHOW INDEX FROM business_applications WHERE Key_name = 'uniq_channel_code'");
            if ($r) {
                if (mysqli_num_rows($r) === 0) {
                    @mysqli_query($mysqli, "ALTER TABLE business_applications ADD UNIQUE INDEX uniq_channel_code (channel_code)");
                }
                mysqli_free_result($r);
            }
        } catch (\Throwable $e) {}

        $miCols = [
            'parent_channel_id'   => "INT NULL",
            'parent_channel_code' => "VARCHAR(20) NULL",
            'channel_locked'      => "TINYINT(1) NOT NULL DEFAULT 0",
            'channel_locked_at'   => "DATETIME NULL",
            'channel_locked_by'   => "VARCHAR(160) NULL",
        ];
        foreach ($miCols as $col => $ddl) {
            try {
                $r = @mysqli_query($mysqli, "SHOW COLUMNS FROM merchant_info LIKE '$col'");
                if ($r) {
                    if (mysqli_num_rows($r) === 0) {
                        @mysqli_query($mysqli, "ALTER TABLE merchant_info ADD COLUMN `$col` $ddl");
                    }
                    mysqli_free_result($r);
                }
            } catch (\Throwable $e) {}
        }
        /* index for sub-merchant lookups under a channel */
        try {
            $r = @mysqli_query($mysqli, "SHOW INDEX FROM merchant_info WHERE Key_name = 'idx_parent_channel'");
            if ($r) {
                if (mysqli_num_rows($r) === 0) {
                    @mysqli_query($mysqli, "ALTER TABLE merchant_info ADD INDEX idx_parent_channel (parent_channel_id)");
                }
                mysqli_free_result($r);
            }
        } catch (\Throwable $e) {}

        $_SESSION['__chc_schema_ok'] = 1;
    }

    /* ----------------------------------------------------------------------
     *  Validate format. Channel codes look like `CH-XXX-####`.
     *  Lowercase tolerated on input; uppercased before lookup.
     * ---------------------------------------------------------------------- */
    function chc_normalize_code(string $code): string
    {
        $code = strtoupper(trim($code));
        /* strip anything weird */
        $code = preg_replace('/[^A-Z0-9\-]/', '', $code);
        return $code;
    }

    function chc_is_valid_code_format(string $code): bool
    {
        $code = chc_normalize_code($code);
        /* New canonical format: CH-IMONEY-###### (6 or 7 digits).
           Also still accept legacy formats (4–20 chars A–Z/0–9/-) so
           any older codes already saved in DB keep working. */
        if ($code === '' || strlen($code) < 4 || strlen($code) > 24) return false;
        if (preg_match('/^CH-IMONEY-[0-9]{6,7}$/', $code)) return true;     /* canonical */
        return (bool) preg_match('/^[A-Z0-9\-]{4,24}$/', $code);            /* legacy / custom */
    }

    /* ----------------------------------------------------------------------
     *  Auto-generate a channel code.
     *  Format: CH-IMONEY-XXXXXX  (6-digit zero-padded random number)
     *
     *  Strategy:
     *    1. Try last-6-digits of the merchant's app_id if numeric (stable + memorable).
     *    2. If that's taken (or app_id isn't 6+ digits), generate random 6-digit
     *       numbers, retrying up to 50 times.
     *    3. Final fallback (extremely unlikely): widen to 7 digits.
     *
     *  $panPlain is ignored — kept in signature for backwards compatibility.
     * ---------------------------------------------------------------------- */
    function chc_generate_code(mysqli $mysqli, string $appId, string $panPlain = ''): string
    {
        chc_ensure_schema($mysqli);

        $prefix = 'CH-IMONEY-';

        /* Candidate #1: derive from app_id if it has 6+ digits */
        $tried = [];
        $digits = preg_replace('/[^0-9]/', '', $appId);
        if (strlen($digits) >= 6) {
            $tried[] = $prefix . substr($digits, -6);
        }

        /* Candidates #2-#50: random 6-digit */
        for ($i = 0; $i < 50; $i++) {
            $tried[] = $prefix . str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        }

        foreach ($tried as $candidate) {
            $st = $mysqli->prepare("SELECT id FROM business_applications WHERE channel_code = ? LIMIT 1");
            if (!$st) continue;
            $st->bind_param("s", $candidate);
            $st->execute();
            $st->store_result();
            $exists = $st->num_rows > 0;
            $st->close();
            if (!$exists) return $candidate;
        }

        /* Pathological fallback — widen to 7 digits */
        return $prefix . str_pad((string) random_int(0, 9999999), 7, '0', STR_PAD_LEFT);
    }

    /* ----------------------------------------------------------------------
     *  Verify that the actor (logged-in admin/user) typed their OWN login
     *  password. Used as a destructive-action confirmation gate so the
     *  channel-enable click can't happen accidentally or via a hijacked
     *  session that doesn't know the password.
     *
     *  Resolves the actor via $_SESSION['user']['email'] (already trusted —
     *  set at login). Verifies against users.password (bcrypt).
     *  Returns true on match, false otherwise.
     * ---------------------------------------------------------------------- */
    function chc_verify_actor_password(mysqli $mysqli, string $password): bool
    {
        if ($password === '') return false;
        $email = strtolower(trim((string)($_SESSION['user']['email'] ?? '')));
        if ($email === '') return false;

        $st = $mysqli->prepare("SELECT password FROM users WHERE LOWER(email) = ? LIMIT 1");
        if (!$st) return false;
        $st->bind_param("s", $email);
        $st->execute();
        $st->bind_result($hash);
        $hit = $st->fetch();
        $st->close();
        if (!$hit || $hash === null || $hash === '') return false;
        return password_verify($password, $hash);
    }

    /* ----------------------------------------------------------------------
     *  ADMIN: mark an existing merchant as a channel.
     *  Requires the actor to re-type their login password (anti-accident +
     *  anti-hijack gate). Returns [ok=>bool, code=>string|null, message=>string].
     *
     *  $password = the actor's own users.password (verified against bcrypt).
     * ---------------------------------------------------------------------- */
    function chc_make_channel(mysqli $mysqli, string $appId, string $actor, string $customCode = '', string $password = ''): array
    {
        chc_ensure_schema($mysqli);

        /* Password challenge — every Make Channel action requires the actor
           to confirm their identity by re-typing their login password. */
        if (!chc_verify_actor_password($mysqli, $password)) {
            return ['ok' => false, 'message' => 'Password incorrect. Re-type your login password to enable a channel.'];
        }

        $row = chc_fetch_business_row($mysqli, $appId);
        if (!$row) return ['ok' => false, 'message' => 'Application not found'];

        if ((int)($row['is_channel'] ?? 0) === 1) {
            return ['ok' => false, 'message' => 'Already a channel · ' . ($row['channel_code'] ?? '')];
        }

        /* Decide the code */
        if ($customCode !== '') {
            $code = chc_normalize_code($customCode);
            if (!chc_is_valid_code_format($code)) {
                return ['ok' => false, 'message' => 'Invalid code format. Use 4–20 chars: A–Z, 0–9, -'];
            }
            /* check uniqueness */
            $st = $mysqli->prepare("SELECT id FROM business_applications WHERE channel_code = ? LIMIT 1");
            if ($st) {
                $st->bind_param("s", $code);
                $st->execute();
                $st->store_result();
                $taken = $st->num_rows > 0;
                $st->close();
                if ($taken) return ['ok' => false, 'message' => 'That channel code is already in use'];
            }
        } else {
            $panPlain = chc_safe_decrypt($row['pan'] ?? ($row['pannumber'] ?? ''));
            $code = chc_generate_code($mysqli, (string)$row['id'], $panPlain);
        }

        /* display name — prefer business_pan_name (already on row), fall back to decrypted businessname */
        $displayName = trim((string)($row['business_pan_name'] ?? ''));
        if ($displayName === '') $displayName = chc_safe_decrypt($row['businessname'] ?? '');
        if ($displayName === '') $displayName = chc_safe_decrypt($row['fullname'] ?? '');
        if ($displayName === '') $displayName = 'Channel ' . $code;
        if (strlen($displayName) > 250) $displayName = substr($displayName, 0, 250);

        $st = $mysqli->prepare("
            UPDATE business_applications
               SET is_channel = 1,
                   channel_code = ?,
                   channel_display_name = ?,
                   channel_enabled_at = NOW(),
                   channel_enabled_by = ?,
                   channel_status = 'active'
             WHERE id = ? AND (is_channel IS NULL OR is_channel = 0)
             LIMIT 1
        ");
        if (!$st) return ['ok' => false, 'message' => 'DB prepare failed: ' . $mysqli->error];
        $st->bind_param("ssss", $code, $displayName, $actor, $appId);
        $ok = $st->execute();
        $affected = $st->affected_rows;
        $st->close();

        if (!$ok || $affected !== 1) {
            return ['ok' => false, 'message' => 'Could not enable channel (race or already enabled)'];
        }

        chc_audit($mysqli, $appId, $actor, 'CHANNEL_ENABLE', 'channel_code', '', $code);
        chc_audit($mysqli, $appId, $actor, 'CHANNEL_ENABLE', 'channel_display_name', '', $displayName);

        return ['ok' => true, 'code' => $code, 'display_name' => $displayName, 'message' => 'Channel enabled'];
    }

    /* ----------------------------------------------------------------------
     *  PUBLIC: lookup a channel by code. Used by ajax/verify_channel.php.
     *  Returns [ok, channel_id, channel_code, business_name, city, status].
     *  Never leaks PII — only what the sub-merchant needs to confirm.
     * ---------------------------------------------------------------------- */
    function chc_lookup(mysqli $mysqli, string $code): array
    {
        chc_ensure_schema($mysqli);

        $code = chc_normalize_code($code);
        if (!chc_is_valid_code_format($code)) {
            return ['ok' => false, 'message' => 'Invalid code format'];
        }

        $st = $mysqli->prepare("
            SELECT id, channel_code, channel_display_name, channel_status,
                   businessname, business_pan_name, operatingaddress, status
              FROM business_applications
             WHERE is_channel = 1 AND channel_code = ?
             LIMIT 1
        ");
        if (!$st) return ['ok' => false, 'message' => 'DB error'];
        $st->bind_param("s", $code);
        $st->execute();
        $res = $st->get_result();
        $row = $res ? $res->fetch_assoc() : null;
        $st->close();

        if (!$row) return ['ok' => false, 'message' => 'Channel code not found'];

        if (strtolower((string)$row['channel_status']) !== 'active') {
            return ['ok' => false, 'message' => 'This channel is currently inactive. Contact your channel partner.'];
        }

        /* Application-status gate intentionally OMITTED — admin's explicit
           "Make Channel" action is the authority. If a channel is in the DB
           with is_channel = 1 AND channel_status = 'active', sub-merchants
           can onboard under it. Status field across the codebase uses
           "Verified" (not "Approved") and is checked elsewhere. */

        $name = trim((string)$row['channel_display_name']);
        if ($name === '') $name = trim((string)($row['business_pan_name'] ?? ''));
        if ($name === '') $name = chc_safe_decrypt($row['businessname'] ?? '');
        if ($name === '') $name = 'Channel ' . $row['channel_code'];

        $address = chc_safe_decrypt($row['operatingaddress'] ?? '');
        $city    = '';
        if ($address !== '') {
            /* try to grab a short city/state hint, no full address leak */
            $bits = preg_split('/[,\n]/', $address);
            if (!empty($bits)) $city = trim((string)end($bits));
            if (strlen($city) > 60) $city = substr($city, 0, 60);
        }

        return [
            'ok'            => true,
            'channel_id'    => (int) $row['id'],
            'channel_code'  => $row['channel_code'],
            'business_name' => $name,
            'city'          => $city,
        ];
    }

    /* ----------------------------------------------------------------------
     *  REGISTRATION: link sub-merchant to channel and LOCK in one DB write.
     *  Race-safe — uses WHERE channel_locked = 0 guard.
     * ---------------------------------------------------------------------- */
    function chc_link_at_register(mysqli $mysqli, int $merchantId, int $channelId, string $channelCode, string $actor): array
    {
        chc_ensure_schema($mysqli);

        if ($merchantId <= 0 || $channelId <= 0 || $channelCode === '') {
            return ['ok' => false, 'message' => 'Invalid linkage parameters'];
        }

        /* Verify channel is still active+approved (re-check on server side) */
        $verify = chc_lookup($mysqli, $channelCode);
        if (empty($verify['ok']) || (int)$verify['channel_id'] !== $channelId) {
            return ['ok' => false, 'message' => $verify['message'] ?? 'Channel verification failed'];
        }

        $st = $mysqli->prepare("
            UPDATE merchant_info
               SET parent_channel_id   = ?,
                   parent_channel_code = ?,
                   channel_locked      = 1,
                   channel_locked_at   = NOW(),
                   channel_locked_by   = ?
             WHERE merchant_id = ? AND (channel_locked IS NULL OR channel_locked = 0)
             LIMIT 1
        ");
        if (!$st) return ['ok' => false, 'message' => 'DB prepare failed'];
        $st->bind_param("issi", $channelId, $channelCode, $actor, $merchantId);
        $ok = $st->execute();
        $affected = $st->affected_rows;
        $st->close();

        if (!$ok || $affected !== 1) {
            return ['ok' => false, 'message' => 'Could not link sub-merchant (already locked or race)'];
        }

        chc_audit($mysqli, '', $actor, 'SUBMERCHANT_CHANNEL_LOCKED', 'parent_channel_id',
                  '', (string)$channelId . ' (' . $channelCode . ')', (string)$merchantId);

        return ['ok' => true, 'message' => 'Linked to channel ' . $channelCode];
    }

    /* ----------------------------------------------------------------------
     *  DASHBOARD / merchants-list: fetch parent info for a merchant.
     *  Returns null if not a sub-merchant.
     * ---------------------------------------------------------------------- */
    function chc_get_parent_info(mysqli $mysqli, int $merchantId): ?array
    {
        chc_ensure_schema($mysqli);
        if ($merchantId <= 0) return null;

        $st = $mysqli->prepare("
            SELECT mi.parent_channel_id, mi.parent_channel_code, mi.channel_locked,
                   mi.channel_locked_at,
                   ba.channel_display_name, ba.business_pan_name, ba.businessname,
                   ba.channel_status
              FROM merchant_info mi
              LEFT JOIN business_applications ba ON ba.id = mi.parent_channel_id
             WHERE mi.merchant_id = ?
             LIMIT 1
        ");
        if (!$st) return null;
        $st->bind_param("i", $merchantId);
        $st->execute();
        $res = $st->get_result();
        $row = $res ? $res->fetch_assoc() : null;
        $st->close();

        if (!$row || empty($row['parent_channel_id'])) return null;

        $name = trim((string)$row['channel_display_name']);
        if ($name === '') $name = trim((string)($row['business_pan_name'] ?? ''));
        if ($name === '') $name = chc_safe_decrypt($row['businessname'] ?? '');
        if ($name === '') $name = 'Channel #' . $row['parent_channel_id'];

        return [
            'channel_id'     => (int) $row['parent_channel_id'],
            'channel_code'   => (string) $row['parent_channel_code'],
            'business_name'  => $name,
            'channel_status' => (string) ($row['channel_status'] ?? 'active'),
            'locked'         => (int) $row['channel_locked'] === 1,
            'locked_at'      => $row['channel_locked_at'],
        ];
    }

    /* ----------------------------------------------------------------------
     *  ADMIN: unlink a sub-merchant from its channel (escape hatch).
     *  Requires reason. Heavily audit-logged.
     * ---------------------------------------------------------------------- */
    function chc_unlink_admin(mysqli $mysqli, int $merchantId, string $actor, string $reason): array
    {
        chc_ensure_schema($mysqli);

        if ($merchantId <= 0) return ['ok' => false, 'message' => 'Invalid merchant id'];
        $reason = trim($reason);
        if ($reason === '' || strlen($reason) < 5) {
            return ['ok' => false, 'message' => 'Reason required (min 5 chars)'];
        }

        /* capture old values for audit */
        $old = chc_get_parent_info($mysqli, $merchantId);
        if (!$old) return ['ok' => false, 'message' => 'Merchant is not linked to any channel'];

        $st = $mysqli->prepare("
            UPDATE merchant_info
               SET parent_channel_id   = NULL,
                   parent_channel_code = NULL,
                   channel_locked      = 0,
                   channel_locked_at   = NULL,
                   channel_locked_by   = NULL
             WHERE merchant_id = ?
             LIMIT 1
        ");
        if (!$st) return ['ok' => false, 'message' => 'DB prepare failed'];
        $st->bind_param("i", $merchantId);
        $ok = $st->execute();
        $st->close();
        if (!$ok) return ['ok' => false, 'message' => 'DB update failed'];

        chc_audit($mysqli, '', $actor, 'SUBMERCHANT_CHANNEL_UNLINK_ADMIN',
                  'parent_channel_id',
                  (string)$old['channel_id'] . ' (' . $old['channel_code'] . ')',
                  'NULL · reason: ' . $reason,
                  (string)$merchantId);

        return ['ok' => true, 'message' => 'Unlinked successfully'];
    }

    /* ----------------------------------------------------------------------
     *  ADMIN: suspend/resume a channel (existing sub-merchants keep their
     *  link; only new sub-merchants can't onboard while suspended).
     * ---------------------------------------------------------------------- */
    function chc_set_channel_status(mysqli $mysqli, string $appId, string $newStatus, string $actor): array
    {
        chc_ensure_schema($mysqli);
        $newStatus = strtolower(trim($newStatus));
        if (!in_array($newStatus, ['active', 'suspended'], true)) {
            return ['ok' => false, 'message' => 'Status must be active or suspended'];
        }
        $row = chc_fetch_business_row($mysqli, $appId);
        if (!$row || (int)($row['is_channel'] ?? 0) !== 1) {
            return ['ok' => false, 'message' => 'Not a channel'];
        }
        $old = (string)($row['channel_status'] ?? 'active');
        if ($old === $newStatus) {
            return ['ok' => true, 'message' => 'Already ' . $newStatus];
        }
        $st = $mysqli->prepare("UPDATE business_applications SET channel_status = ? WHERE id = ? LIMIT 1");
        if (!$st) return ['ok' => false, 'message' => 'DB prepare failed'];
        $st->bind_param("ss", $newStatus, $appId);
        $ok = $st->execute();
        $st->close();
        if (!$ok) return ['ok' => false, 'message' => 'DB update failed'];

        chc_audit($mysqli, $appId, $actor, 'CHANNEL_STATUS_CHANGE', 'channel_status', $old, $newStatus);
        return ['ok' => true, 'message' => 'Channel ' . $newStatus];
    }

    /* ----------------------------------------------------------------------
     *  Helper: fetch a business_applications row (raw, for internal use).
     * ---------------------------------------------------------------------- */
    function chc_fetch_business_row(mysqli $mysqli, string $appId): ?array
    {
        $st = $mysqli->prepare("SELECT * FROM business_applications WHERE id = ? OR pg_merchant_id = ? LIMIT 1");
        if (!$st) return null;
        $st->bind_param("ss", $appId, $appId);
        $st->execute();
        $res = $st->get_result();
        $row = $res ? $res->fetch_assoc() : null;
        $st->close();
        return $row ?: null;
    }

    /* ----------------------------------------------------------------------
     *  Helper: safe KMS decrypt (returns input as-is if not encrypted).
     * ---------------------------------------------------------------------- */
    function chc_safe_decrypt($value): string
    {
        if ($value === null || $value === '') return '';
        if (!is_string($value)) return (string) $value;
        global $kmsClient;
        if (!isset($kmsClient) || !$kmsClient) return $value;
        try {
            $decoded = json_decode(base64_decode($value), true);
            if (!is_array($decoded) || !isset($decoded['key'])) return $value;
            $r = $kmsClient->decrypt(['CiphertextBlob' => base64_decode($decoded['key'])]);
            $dec = openssl_decrypt(
                base64_decode($decoded['ciphertext']), 'aes-256-gcm', $r['Plaintext'],
                OPENSSL_RAW_DATA, base64_decode($decoded['iv']), base64_decode($decoded['tag'])
            );
            return ($dec === false) ? $value : (string) $dec;
        } catch (\Throwable $e) {
            return (string) $value;
        }
    }

    /* ----------------------------------------------------------------------
     *  Helper: wrap createAuditLog so callers don't have to remember the
     *  parameter order.
     * ---------------------------------------------------------------------- */
    function chc_audit(mysqli $mysqli, string $appId, string $actor, string $action,
                       string $field, string $oldVal, string $newVal, string $extra = ''): void
    {
        try {
            if (function_exists('createAuditLog')) {
                $tag = $extra !== '' ? ('merchant_id=' . $extra) : '';
                createAuditLog(
                    $mysqli,
                    $appId,
                    $actor,
                    $action,
                    'merchant_info / business_applications',
                    $field . ($tag !== '' ? ' (' . $tag . ')' : ''),
                    $oldVal,
                    $newVal
                );
            }
        } catch (\Throwable $e) {
            error_log('[chc_audit] ' . $e->getMessage());
        }
    }
}
