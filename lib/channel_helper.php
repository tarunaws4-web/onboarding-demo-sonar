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
     *  Auto-migration. Idempotent — runs once per session.
     *
     *  Per user request: ALL string columns are TEXT (variable length, no
     *  width limits). Only fixed numeric/datetime stay typed.
     *
     *  Storage policy:
     *    - channel_code        : PLAIN  (TEXT, queried via WHERE = ?)
     *    - channel_status      : PLAIN  (TEXT, controlled vocab)
     *    - parent_channel_code : PLAIN  (TEXT)
     *    - channel_display_name: ENCRYPTED → KMS envelope (TEXT)
     *    - channel_enabled_by  : ENCRYPTED → KMS envelope (TEXT)
     *    - channel_locked_by   : ENCRYPTED → KMS envelope (TEXT)
     *
     *  Session flag is __chc_schema_v4 — bumped from previous version so the
     *  forced re-migrate runs once on every existing session (in case the
     *  old VARCHAR(20) column survived from an earlier deploy).
     * ---------------------------------------------------------------------- */
    function chc_ensure_schema(mysqli $mysqli): void
    {
        if (!empty($_SESSION['__chc_schema_v5'])) return;

        /* ── merchant_info: ALL channel state lives here now ──────────────
           Per business rule: channel state must outlive a possible
           business_applications row deletion. So is_channel + every
           channel_* column belongs to the merchant_info row.

           parent_channel_id semantically points to the parent's
           merchant_info.merchant_id (NOT business_applications.id). */
        $miCols = [
            /* sub-merchant linkage */
            'parent_channel_id'         => "INT NULL",                       /* parent's merchant_info.merchant_id */
            'parent_channel_code'       => "TEXT NULL",                      /* plain code (denormalized) */
            'channel_locked'            => "TINYINT(1) NOT NULL DEFAULT 0",
            'channel_locked_at'         => "DATETIME NULL",
            'channel_locked_by'         => "TEXT NULL",                      /* encrypted */

            /* channel-owner state (this merchant IS a channel) */
            'is_channel'                => "TINYINT(1) NOT NULL DEFAULT 0",
            'channel_code'              => "TEXT NULL",                      /* plain (CH-IMONEY-XXXXXX-YYYY) */
            'channel_display_name'      => "TEXT NULL",                      /* encrypted */
            'channel_status'            => "TEXT NULL",                      /* plain ('active'/'suspended') */
            'channel_enabled_at'        => "DATETIME NULL",
            'channel_enabled_by'        => "TEXT NULL",                      /* encrypted */
            'channel_enable_reason'     => "TEXT NULL",                      /* encrypted */
            'channel_status_reason'     => "TEXT NULL",                      /* encrypted (latest) */
            'channel_status_changed_at' => "DATETIME NULL",
            'channel_status_changed_by' => "TEXT NULL",                      /* encrypted */
        ];
        $miTextCols = [
            'parent_channel_code','channel_locked_by',
            'channel_code','channel_display_name','channel_status',
            'channel_enabled_by','channel_enable_reason','channel_status_reason',
            'channel_status_changed_by',
        ];
        foreach ($miCols as $col => $ddl) {
            try {
                $r = @mysqli_query($mysqli, "SHOW COLUMNS FROM merchant_info LIKE '$col'");
                if (!$r) continue;
                $exists = (mysqli_num_rows($r) > 0);
                $rowDef = $exists ? mysqli_fetch_assoc($r) : null;
                mysqli_free_result($r);
                if (!$exists) {
                    @mysqli_query($mysqli, "ALTER TABLE merchant_info ADD COLUMN `$col` $ddl");
                } else if (in_array($col, $miTextCols, true)) {
                    $type = strtolower((string)($rowDef['Type'] ?? ''));
                    if (strpos($type, 'text') === false) {
                        @mysqli_query($mysqli, "ALTER TABLE merchant_info MODIFY COLUMN `$col` TEXT NULL");
                    }
                }
            } catch (\Throwable $e) {}
        }

        /* Lookup indexes */
        try {
            $r = @mysqli_query($mysqli, "SHOW INDEX FROM merchant_info WHERE Key_name = 'idx_parent_channel'");
            if ($r) {
                if (mysqli_num_rows($r) === 0) {
                    @mysqli_query($mysqli, "ALTER TABLE merchant_info ADD INDEX idx_parent_channel (parent_channel_id)");
                }
                mysqli_free_result($r);
            }
            $r = @mysqli_query($mysqli, "SHOW INDEX FROM merchant_info WHERE Key_name = 'idx_mi_channel_code'");
            if ($r) {
                if (mysqli_num_rows($r) === 0) {
                    @mysqli_query($mysqli, "ALTER TABLE merchant_info ADD INDEX idx_mi_channel_code (channel_code(40))");
                }
                mysqli_free_result($r);
            }
        } catch (\Throwable $e) {}

        /* ── ONE-TIME DATA MIGRATION ──
           Move existing channels from business_applications to their
           corresponding merchant_info row. Also remap sub-merchants'
           parent_channel_id from business_applications.id → parent's
           merchant_info.merchant_id. Safe to re-run (UPDATE-only). */
        try {
            /* Does business_applications still carry channel cols? */
            $hasOld = false;
            $rc = @mysqli_query($mysqli, "SHOW COLUMNS FROM business_applications LIKE 'is_channel'");
            if ($rc) { $hasOld = mysqli_num_rows($rc) > 0; mysqli_free_result($rc); }

            if ($hasOld) {
                /* 1. Copy channel-owner fields onto the parent merchant_info row,
                      but only for channels that haven't been migrated yet
                      (mi.is_channel still 0). */
                @mysqli_query($mysqli, "
                    UPDATE merchant_info mi
                    JOIN business_applications ba ON ba.id = mi.application_id
                       SET mi.is_channel                 = 1,
                           mi.channel_code               = ba.channel_code,
                           mi.channel_display_name       = ba.channel_display_name,
                           mi.channel_status             = ba.channel_status,
                           mi.channel_enabled_at         = ba.channel_enabled_at,
                           mi.channel_enabled_by         = ba.channel_enabled_by,
                           mi.channel_enable_reason      = ba.channel_enable_reason,
                           mi.channel_status_reason      = ba.channel_status_reason,
                           mi.channel_status_changed_at  = ba.channel_status_changed_at,
                           mi.channel_status_changed_by  = ba.channel_status_changed_by
                     WHERE ba.is_channel = 1
                       AND (mi.is_channel IS NULL OR mi.is_channel = 0)
                ");

                /* 2. Remap sub-merchants' parent_channel_id from
                      business_applications.id → parent merchant's merchant_id.
                      Only rows where parent_channel_id currently still
                      matches a business_applications.id (heuristic). */
                @mysqli_query($mysqli, "
                    UPDATE merchant_info child
                    JOIN business_applications pba ON pba.id = child.parent_channel_id
                    JOIN merchant_info parent ON parent.application_id = pba.id
                       SET child.parent_channel_id = parent.merchant_id
                     WHERE child.parent_channel_id IS NOT NULL
                       AND child.channel_locked = 1
                       AND child.parent_channel_id != parent.merchant_id
                ");
            }
        } catch (\Throwable $e) {
            error_log('[chc_ensure_schema migration] ' . $e->getMessage());
        }

        $_SESSION['__chc_schema_v5'] = 1;
    }

    /* Helper: sanitize a "name" value — strips whitespace AND rejects
       values that still look like base64-encoded KMS envelope JSON
       (which would otherwise leak ciphertext as the channel display
       name). Returns '' for any non-plaintext-looking input. */
    function chc_clean_name(string $value): string
    {
        $v = trim($value);
        if ($v === '') return '';
        /* If it looks like base64 of a JSON envelope, reject. */
        if (preg_match('/^[A-Za-z0-9+\/=]{60,}$/', $v)) {
            /* try a decode peek — if decoded starts with { it's an envelope */
            $peek = @base64_decode($v, true);
            if ($peek !== false && isset($peek[0]) && $peek[0] === '{' && strpos($peek, '"ciphertext"') !== false) {
                return '';
            }
        }
        if (strlen($v) > 250) $v = substr($v, 0, 250);
        return $v;
    }

    /* Helper: encrypt a plain string via KMS envelope.
       Tries encryptData() first (loaded by kms_helper.php), else inlines
       the same envelope flow using $GLOBALS['kmsClient']. Returns the
       plain value on any failure so we never lose data. */
    function chc_safe_encrypt(string $plain): string
    {
        if ($plain === '') return '';

        if (function_exists('encryptData')) {
            try {
                $enc = encryptData($plain);
                if (is_string($enc) && $enc !== '') return $enc;
            } catch (\Throwable $e) {
                error_log('[chc_safe_encrypt:encryptData] ' . $e->getMessage());
            }
        }

        $kmsClient = $GLOBALS['kmsClient'] ?? null;
        $kmsKeyId  = $GLOBALS['KMS_KEY_ID'] ?? ($_ENV['AWS_KMS_KEY_ID'] ?? '');
        if (!$kmsClient || $kmsKeyId === '') {
            error_log('[chc_safe_encrypt] KMS not loaded — storing PLAIN');
            return $plain;
        }
        try {
            $r        = $kmsClient->generateDataKey(['KeyId' => $kmsKeyId, 'KeySpec' => 'AES_256']);
            $plainKey = $r['Plaintext'];
            $encKey   = $r['CiphertextBlob'];
            $iv       = random_bytes(12);
            $tag      = '';
            $cipher   = openssl_encrypt($plain, 'aes-256-gcm', $plainKey, OPENSSL_RAW_DATA, $iv, $tag);
            if ($cipher === false) return $plain;
            return base64_encode(json_encode([
                'ciphertext' => base64_encode($cipher),
                'iv'         => base64_encode($iv),
                'tag'        => base64_encode($tag),
                'key'        => base64_encode($encKey),
            ]));
        } catch (\Throwable $e) {
            error_log('[chc_safe_encrypt] ' . $e->getMessage());
            return $plain;
        }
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
        /* Canonical format: CH-IMONEY-{6-7 digits}-{4 alphanumeric chars}
           e.g.  CH-IMONEY-123456-MYNT   or   CH-IMONEY-1234567-MYNT
           Also still accept the older 6-digit-only format and any
           legacy hand-crafted code (4–34 chars, A-Z/0-9/-) so older
           rows already in DB keep working. */
        if ($code === '' || strlen($code) < 4 || strlen($code) > 34) return false;
        if (preg_match('/^CH-IMONEY-[0-9]{6,7}-[A-Z0-9]{1,4}$/', $code)) return true;   /* canonical (with suffix) */
        if (preg_match('/^CH-IMONEY-[0-9]{6,7}$/', $code))              return true;   /* legacy no-suffix */
        return (bool) preg_match('/^[A-Z0-9\-]{4,34}$/', $code);                       /* legacy / custom */
    }

    /* ----------------------------------------------------------------------
     *  Auto-generate a channel code.
     *
     *  Format: CH-IMONEY-XXXXXX-YYYY
     *    XXXXXX = random 6-digit number (zero-padded)
     *    YYYY   = first 4 ALPHANUMERIC chars of the merchant's business
     *             name (UPPERCASED, after KMS decryption). If business
     *             name decrypt fails or yields fewer than 1 letter,
     *             we fall back to:
     *               - first 4 of fullname (signatory)
     *               - first 4 of PAN
     *               - literal "XXXX"
     *
     *  $bizNamePlain (optional) lets the caller pass the already-decrypted
     *  business name to avoid a second decrypt. If empty, this function
     *  decrypts business_applications.businessname itself.
     * ---------------------------------------------------------------------- */
    function chc_generate_code(mysqli $mysqli, string $appId, string $bizNamePlain = ''): string
    {
        chc_ensure_schema($mysqli);

        /* ── Resolve the business-name suffix (4 chars) ── */
        $suffix = chc_pick_biz_suffix($mysqli, $appId, $bizNamePlain);

        $prefix = 'CH-IMONEY-';

        /* Candidate set — first try a few then bail out */
        $tried = [];
        for ($i = 0; $i < 50; $i++) {
            $rand6 = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $tried[] = $prefix . $rand6 . '-' . $suffix;
        }

        foreach ($tried as $candidate) {
            /* uniqueness lives on merchant_info now */
            $st = $mysqli->prepare("SELECT merchant_id FROM merchant_info WHERE channel_code = ? LIMIT 1");
            if (!$st) continue;
            $st->bind_param("s", $candidate);
            $st->execute();
            $st->store_result();
            $exists = $st->num_rows > 0;
            $st->close();
            if (!$exists) return $candidate;
        }

        /* Pathological collision fallback — widen the random portion to 7 digits */
        $rand7 = str_pad((string) random_int(0, 9999999), 7, '0', STR_PAD_LEFT);
        return $prefix . $rand7 . '-' . $suffix;
    }

    /* ----------------------------------------------------------------------
     *  Pick a 4-char alphanumeric suffix from the merchant's business name
     *  (decrypted from KMS). Falls back to fullname → PAN → "XXXX".
     * ---------------------------------------------------------------------- */
    function chc_pick_biz_suffix(mysqli $mysqli, string $appId, string $bizNamePlain = ''): string
    {
        $candidates = [];

        if ($bizNamePlain === '') {
            /* Fetch + decrypt businessname / fullname / pan once */
            $st = $mysqli->prepare("SELECT businessname, fullname, pan FROM business_applications WHERE id = ? LIMIT 1");
            if ($st) {
                $st->bind_param("s", $appId);
                $st->execute();
                $res = $st->get_result();
                $r = $res ? $res->fetch_assoc() : null;
                $st->close();
                if ($r) {
                    $candidates[] = chc_safe_decrypt($r['businessname'] ?? '');
                    $candidates[] = chc_safe_decrypt($r['fullname']     ?? '');
                    $candidates[] = chc_safe_decrypt($r['pan']          ?? '');
                }
            }
        } else {
            $candidates[] = $bizNamePlain;
        }

        foreach ($candidates as $raw) {
            if (!is_string($raw) || $raw === '') continue;
            /* Strip everything except A-Z/0-9, uppercase */
            $clean = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $raw));
            if (strlen($clean) >= 1) {
                return substr(str_pad($clean, 4, 'X', STR_PAD_RIGHT), 0, 4);
            }
        }
        return 'XXXX';
    }

    /* ----------------------------------------------------------------------
     *  Verify that the actor (logged-in admin/user) typed their OWN login
     *  password. Used as a destructive-action confirmation gate.
     *
     *  IMPORTANT: users.email + users.username + users.role are KMS-
     *  encrypted in this database. Only users.id (plain int) and
     *  users.password (bcrypt) are queryable directly. So we look up
     *  the user by $_SESSION['user']['id'] (set by login_process.php)
     *  and verify the typed password against users.password via
     *  password_verify() (the same model login uses).
     *
     *  Fallback path: if for some reason the session has no id but does
     *  have an email, iterate users and decrypt each email to find a
     *  match (slow, but only runs once if id is missing).
     * ---------------------------------------------------------------------- */
    function chc_verify_actor_password(mysqli $mysqli, string $password): bool
    {
        if ($password === '') return false;

        /* ── Primary path: by session id (plain int) ── */
        $uid = (int)($_SESSION['user']['id'] ?? 0);
        if ($uid > 0) {
            $st = $mysqli->prepare("SELECT password FROM users WHERE id = ? LIMIT 1");
            if ($st) {
                $st->bind_param("i", $uid);
                $st->execute();
                $st->bind_result($hash);
                $hit = $st->fetch();
                $st->close();
                if ($hit && $hash !== null && $hash !== '') {
                    return password_verify($password, $hash);
                }
            }
        }

        /* ── Fallback: iterate + decrypt email (slow path) ── */
        $sessionEmail = strtolower(trim((string)($_SESSION['user']['email'] ?? '')));
        if ($sessionEmail === '') return false;
        $r = @mysqli_query($mysqli, "SELECT id, email, password FROM users");
        if (!$r) return false;
        while ($row = mysqli_fetch_assoc($r)) {
            $decEmail = strtolower((string) chc_safe_decrypt($row['email'] ?? ''));
            if ($decEmail === '') continue;
            if ($decEmail === $sessionEmail) {
                mysqli_free_result($r);
                $hash = (string)($row['password'] ?? '');
                return ($hash !== '') && password_verify($password, $hash);
            }
        }
        mysqli_free_result($r);
        return false;
    }

    /* ----------------------------------------------------------------------
     *  Helper: fetch a merchant_info row (+ business_applications fields
     *  aliased ba_*) by merchant_id. Channel state is read from merchant_info
     *  only; ba_* is used purely for display-name/suffix derivation.
     * ---------------------------------------------------------------------- */
    function chc_fetch_merchant_row(mysqli $mysqli, $merchantId): ?array
    {
        $merchantId = (int) $merchantId;
        if ($merchantId <= 0) return null;
        $st = $mysqli->prepare("
            SELECT mi.*,
                   ba.businessname      AS ba_businessname,
                   ba.business_pan_name AS ba_business_pan_name,
                   ba.fullname          AS ba_fullname
              FROM merchant_info mi
              LEFT JOIN business_applications ba ON ba.id = mi.application_id
             WHERE mi.merchant_id = ?
             LIMIT 1
        ");
        if (!$st) return null;
        $st->bind_param("i", $merchantId);
        $st->execute();
        $res = $st->get_result();
        $row = $res ? $res->fetch_assoc() : null;
        $st->close();
        return $row ?: null;
    }

    /* ----------------------------------------------------------------------
     *  ADMIN: mark an existing merchant as a channel.
     *  WRITES TO merchant_info — that's where the channel state lives now,
     *  so it survives even if business_applications.id row gets deleted.
     *
     *  Signature: now takes merchant_id (NOT application_id).
     *
     *  $password = the actor's own users.password (verified against bcrypt).
     * ---------------------------------------------------------------------- */
    function chc_make_channel(mysqli $mysqli, $merchantId, string $actor, string $customCode = '', string $password = '', string $reason = ''): array
    {
        chc_ensure_schema($mysqli);

        if ($merchantId <= 0) return ['ok' => false, 'message' => 'merchant_id required'];

        /* Password challenge */
        if (!chc_verify_actor_password($mysqli, $password)) {
            return ['ok' => false, 'message' => 'Password incorrect. Re-type your login password to enable a channel.'];
        }

        /* Reason — required */
        $reason = trim($reason);
        if (strlen($reason) < 5) {
            return ['ok' => false, 'message' => 'Reason is required (min 5 characters) — why is this merchant being made a channel?'];
        }
        if (strlen($reason) > 500) $reason = substr($reason, 0, 500);

        $row = chc_fetch_merchant_row($mysqli, $merchantId);
        if (!$row) return ['ok' => false, 'message' => 'Merchant not found'];

        if ((int)($row['is_channel'] ?? 0) === 1) {
            return ['ok' => false, 'message' => 'Already a channel · ' . ($row['channel_code'] ?? '')];
        }
        if ((int)($row['parent_channel_id'] ?? 0) > 0) {
            return ['ok' => false, 'message' => 'A sub-merchant cannot become a channel.'];
        }

        /* Decide the code */
        if ($customCode !== '') {
            $code = chc_normalize_code($customCode);
            if (!chc_is_valid_code_format($code)) {
                return ['ok' => false, 'message' => 'Invalid code format. Use 4–24 chars: A–Z, 0–9, -'];
            }
            /* check uniqueness on merchant_info now */
            $st = $mysqli->prepare("SELECT merchant_id FROM merchant_info WHERE channel_code = ? LIMIT 1");
            if ($st) {
                $st->bind_param("s", $code);
                $st->execute();
                $st->store_result();
                $taken = $st->num_rows > 0;
                $st->close();
                if ($taken) return ['ok' => false, 'message' => 'That channel code is already in use'];
            }
        } else {
            /* Pull businessname from the JOIN'd business_applications row so
               the YYYY suffix is real letters (not garbage). */
            $bizPlain = chc_safe_decrypt($row['ba_businessname'] ?? '');
            $code = chc_generate_code($mysqli, (string)($row['application_id'] ?? $merchantId), $bizPlain);
        }

        /* Display name — derive live from businessname */
        $displayPlain = chc_clean_name(chc_safe_decrypt($row['ba_businessname'] ?? ''));
        if ($displayPlain === '') $displayPlain = chc_clean_name(chc_safe_decrypt($row['ba_business_pan_name'] ?? ''));
        if ($displayPlain === '') $displayPlain = chc_clean_name(chc_safe_decrypt($row['ba_fullname'] ?? ''));
        if ($displayPlain === '') $displayPlain = 'Channel ' . $code;
        if (strlen($displayPlain) > 250) $displayPlain = substr($displayPlain, 0, 250);

        /* Encrypt PII before storing */
        $displayEnc = chc_safe_encrypt($displayPlain);
        $actorEnc   = chc_safe_encrypt($actor);
        $reasonEnc  = chc_safe_encrypt($reason);

        $st = $mysqli->prepare("
            UPDATE merchant_info
               SET is_channel            = 1,
                   channel_code          = ?,
                   channel_display_name  = ?,
                   channel_enabled_at    = NOW(),
                   channel_enabled_by    = ?,
                   channel_status        = 'active',
                   channel_enable_reason = ?
             WHERE merchant_id = ? AND (is_channel IS NULL OR is_channel = 0)
             LIMIT 1
        ");
        if (!$st) return ['ok' => false, 'message' => 'DB prepare failed: ' . $mysqli->error];
        $st->bind_param("ssssi", $code, $displayEnc, $actorEnc, $reasonEnc, $merchantId);
        $ok = $st->execute();
        $affected = $st->affected_rows;
        $st->close();

        if (!$ok || $affected !== 1) {
            return ['ok' => false, 'message' => 'Could not enable channel (race or already enabled)'];
        }

        $auditAppId = (string)($row['application_id'] ?? '');
        chc_audit($mysqli, $auditAppId, $actor, 'CHANNEL_ENABLE', 'channel_code',         '', $code,        (string)$merchantId);
        chc_audit($mysqli, $auditAppId, $actor, 'CHANNEL_ENABLE', 'channel_display_name', '', $displayPlain,(string)$merchantId);
        chc_audit($mysqli, $auditAppId, $actor, 'CHANNEL_ENABLE', 'reason',               '', $reason,     (string)$merchantId);

        return ['ok' => true, 'merchant_id' => $merchantId, 'code' => $code, 'display_name' => $displayPlain, 'message' => 'Channel enabled'];
    }

    /* ----------------------------------------------------------------------
     *  PUBLIC: lookup a channel by code. Used by ajax/verify_channel.php.
     *  Returns [ok, channel_id (= merchant_id), channel_code, business_name, city].
     *  Reads from merchant_info now (source of truth).
     * ---------------------------------------------------------------------- */
    function chc_lookup(mysqli $mysqli, string $code): array
    {
        chc_ensure_schema($mysqli);

        $code = chc_normalize_code($code);
        if (!chc_is_valid_code_format($code)) {
            return ['ok' => false, 'message' => 'Invalid code format'];
        }

        $st = $mysqli->prepare("
            SELECT mi.merchant_id, mi.application_id,
                   mi.channel_code, mi.channel_display_name, mi.channel_status,
                   ba.businessname, ba.business_pan_name, ba.fullname,
                   ba.operatingaddress
              FROM merchant_info mi
              LEFT JOIN business_applications ba ON ba.id = mi.application_id
             WHERE mi.is_channel = 1 AND mi.channel_code = ?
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

        /* Display name — LIVE-derive from businessname (single-decrypt). */
        $name = chc_clean_name(chc_safe_decrypt($row['businessname'] ?? ''));
        if ($name === '') $name = chc_clean_name(chc_safe_decrypt($row['fullname']     ?? ''));
        if ($name === '') $name = chc_clean_name(chc_safe_decrypt($row['business_pan_name'] ?? ''));
        if ($name === '') $name = chc_clean_name(chc_safe_decrypt($row['channel_display_name'] ?? ''));
        if ($name === '') $name = 'Channel ' . $row['channel_code'];

        $address = chc_safe_decrypt($row['operatingaddress'] ?? '');
        $city    = '';
        if ($address !== '') {
            $bits = preg_split('/[,\n]/', $address);
            if (!empty($bits)) $city = trim((string)end($bits));
            if (strlen($city) > 60) $city = substr($city, 0, 60);
        }

        return [
            'ok'             => true,
            /* channel_id is now the parent merchant's merchant_info.merchant_id */
            'channel_id'     => (int) $row['merchant_id'],
            'channel_code'   => $row['channel_code'],
            'business_name'  => $name,
            'city'           => $city,
            /* extras for callers that want it */
            'application_id' => (string) ($row['application_id'] ?? ''),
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
        /* channel_locked_by stores the actor (likely an email) — KMS-encrypt
           it before persisting since the column is TEXT and emails are PII. */
        $actorEnc = chc_safe_encrypt($actor);
        $st->bind_param("issi", $channelId, $channelCode, $actorEnc, $merchantId);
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

        /* parent_channel_id = parent's merchant_info.merchant_id; channel
           state (status/display_name) lives on the parent's merchant_info
           row, ba_* only for live name derivation. */
        $st = $mysqli->prepare("
            SELECT mi.parent_channel_id, mi.parent_channel_code, mi.channel_locked,
                   mi.channel_locked_at,
                   p.channel_display_name, p.channel_status,
                   pba.business_pan_name, pba.businessname
              FROM merchant_info mi
              LEFT JOIN merchant_info p          ON p.merchant_id = mi.parent_channel_id
              LEFT JOIN business_applications pba ON pba.id = p.application_id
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

        /* Display name — LIVE-derive from actual businessname (same logic
           as chc_lookup; never trust stored channel_display_name). */
        $name = chc_clean_name(chc_safe_decrypt($row['businessname'] ?? ''));
        if ($name === '') $name = chc_clean_name(chc_safe_decrypt($row['business_pan_name'] ?? ''));
        if ($name === '') $name = chc_clean_name(chc_safe_decrypt($row['channel_display_name'] ?? ''));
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
    function chc_set_channel_status(mysqli $mysqli, $merchantId, string $newStatus, string $actor, string $reason = ''): array
    {
        chc_ensure_schema($mysqli);
        $merchantId = (int) $merchantId;
        $newStatus  = strtolower(trim($newStatus));
        if (!in_array($newStatus, ['active', 'suspended'], true)) {
            return ['ok' => false, 'message' => 'Status must be active or suspended'];
        }
        $reason = trim($reason);
        if (strlen($reason) < 5) {
            return ['ok' => false, 'message' => 'Reason is required (min 5 characters) for any status change.'];
        }
        if (strlen($reason) > 500) $reason = substr($reason, 0, 500);

        $row = chc_fetch_merchant_row($mysqli, $merchantId);
        if (!$row || (int)($row['is_channel'] ?? 0) !== 1) {
            return ['ok' => false, 'message' => 'Not a channel'];
        }
        $old = (string)($row['channel_status'] ?? 'active');
        if ($old === $newStatus) {
            return ['ok' => true, 'message' => 'Already ' . $newStatus];
        }

        $reasonEnc = chc_safe_encrypt($reason);
        $actorEnc  = chc_safe_encrypt($actor);

        $st = $mysqli->prepare("
            UPDATE merchant_info
               SET channel_status            = ?,
                   channel_status_reason     = ?,
                   channel_status_changed_at = NOW(),
                   channel_status_changed_by = ?
             WHERE merchant_id = ? AND is_channel = 1
             LIMIT 1
        ");
        if (!$st) return ['ok' => false, 'message' => 'DB prepare failed'];
        $st->bind_param("sssi", $newStatus, $reasonEnc, $actorEnc, $merchantId);
        $ok = $st->execute();
        $st->close();
        if (!$ok) return ['ok' => false, 'message' => 'DB update failed'];

        chc_audit($mysqli, (string)($row['application_id'] ?? ''), $actor, 'CHANNEL_STATUS_CHANGE', 'channel_status', $old, $newStatus . ' · reason: ' . $reason, (string)$merchantId);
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
     *
     *  Auto-iterates up to 3 layers — so accidentally double-encrypted
     *  rows from earlier buggy saves (where the input was already
     *  encrypted before re-encryption) still display the plaintext
     *  without a DB migration.
     *
     *  Uses $GLOBALS['kmsClient']. Logs every failure path via error_log.
     * ---------------------------------------------------------------------- */
    function chc_safe_decrypt($value): string
    {
        $val = $value;
        if ($val === null || $val === '') return '';
        if (!is_string($val)) return (string) $val;

        for ($pass = 0; $pass < 3; $pass++) {
            $next = chc_decrypt_once($val);
            if ($next === $val) break;     /* fully peeled OR not an envelope */
            $val = $next;
        }
        return $val;
    }

    /* Inner: ONE layer of KMS-envelope decryption. Returns input unchanged
       if not an envelope, KMS fails, or openssl fails. */
    function chc_decrypt_once(string $value): string
    {
        if ($value === '') return '';

        /* Heuristic — must look like a base64-encoded JSON envelope. */
        $raw = base64_decode($value, true);
        if ($raw === false || $raw === '' || $raw[0] !== '{') return $value;

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)
            || !isset($decoded['key'], $decoded['ciphertext'], $decoded['iv'], $decoded['tag'])) {
            return $value;
        }

        $kmsClient = $GLOBALS['kmsClient'] ?? null;
        if (!$kmsClient) {
            error_log('[chc_decrypt_once] $GLOBALS[kmsClient] missing — KMS not loaded');
            return $value;
        }

        try {
            $r = $kmsClient->decrypt(['CiphertextBlob' => base64_decode($decoded['key'])]);
            $plainKey = $r['Plaintext'];
            $dec = openssl_decrypt(
                base64_decode($decoded['ciphertext']), 'aes-256-gcm', $plainKey,
                OPENSSL_RAW_DATA, base64_decode($decoded['iv']), base64_decode($decoded['tag'])
            );
            if ($dec === false) {
                error_log('[chc_decrypt_once] openssl_decrypt returned false');
                return $value;
            }
            return (string) $dec;
        } catch (\Throwable $e) {
            error_log('[chc_decrypt_once] KMS/openssl: ' . $e->getMessage());
            return $value;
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
