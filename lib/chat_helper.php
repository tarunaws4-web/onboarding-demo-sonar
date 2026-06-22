<?php
/**
 * ============================================================================
 *  Merchant ⇄ Staff Chat
 *
 *  One thread per application. Every message body + attachment URL is stored
 *  KMS-encrypted at rest. Threads keep denormalised counters so the admin
 *  inbox stays fast even with thousands of merchants.
 *
 *  Tables:
 *    chat_threads   id, application_id(uniq), merchant_id, business_name(enc),
 *                   last_message_at, last_sender, staff_unread, merchant_unread,
 *                   created_at
 *    chat_messages  id, application_id, sender_type(merchant|staff),
 *                   sender_label(enc), body(enc), attach_url(enc), attach_type,
 *                   attach_name(enc), created_at
 * ============================================================================ */

if (!function_exists('chat_ensure_schema')) {


    function chat_ensure_schema(mysqli $mysqli): void
    {
        if (!empty($_SESSION['__chat_schema_ok5'])) return;
        @mysqli_query($mysqli, "
            CREATE TABLE IF NOT EXISTS chat_threads (
                id              INT AUTO_INCREMENT PRIMARY KEY,
                application_id  VARCHAR(64) NOT NULL,
                merchant_id     VARCHAR(64) NULL,
                business_name   TEXT NULL,
                last_message_at DATETIME NULL,
                last_sender     VARCHAR(20) NULL,
                staff_unread    INT NOT NULL DEFAULT 0,
                merchant_unread INT NOT NULL DEFAULT 0,
                merchant_last_seen DATETIME NULL,
                merchant_seen_msg_id INT NOT NULL DEFAULT 0,
                staff_seen_msg_id    INT NOT NULL DEFAULT 0,
                status          VARCHAR(20) NOT NULL DEFAULT 'open',
                closed_at       DATETIME NULL,
                closed_by       TEXT NULL,
                merchant_clear_after_id INT NOT NULL DEFAULT 0,
                created_at      DATETIME NOT NULL,
                UNIQUE KEY uniq_chat_app (application_id),
                INDEX idx_chat_last (last_message_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        @mysqli_query($mysqli, "
            CREATE TABLE IF NOT EXISTS chat_messages (
                id             INT AUTO_INCREMENT PRIMARY KEY,
                application_id VARCHAR(64) NOT NULL,
                sender_type    VARCHAR(20) NOT NULL,
                sender_label   TEXT NULL,
                body           TEXT NULL,
                attach_url     TEXT NULL,
                attach_type    VARCHAR(20) NULL,
                attach_name    TEXT NULL,
                created_at     DATETIME NOT NULL,
                INDEX idx_msg_app (application_id, id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        /* additive columns for existing installs (silently ignored if present).
           CORE columns first — older production tables were missing these, which
           made chat_touch_thread's INSERT fail (so no thread row → empty inbox). */
        foreach ([
            "ADD COLUMN merchant_id VARCHAR(64) NULL",
            "ADD COLUMN business_name TEXT NULL",
            "ADD COLUMN last_message_at DATETIME NULL",
            "ADD COLUMN last_sender VARCHAR(20) NULL",
            "ADD COLUMN staff_unread INT NOT NULL DEFAULT 0",
            "ADD COLUMN merchant_unread INT NOT NULL DEFAULT 0",
            "ADD UNIQUE KEY uniq_chat_app (application_id)",
            "ADD INDEX idx_chat_last (last_message_at)",
            "ADD COLUMN merchant_last_seen DATETIME NULL",
            "ADD COLUMN merchant_seen_msg_id INT NOT NULL DEFAULT 0",
            "ADD COLUMN staff_seen_msg_id INT NOT NULL DEFAULT 0",
            "ADD COLUMN status VARCHAR(20) NOT NULL DEFAULT 'open'",
            "ADD COLUMN closed_at DATETIME NULL",
            "ADD COLUMN closed_by VARCHAR(190) NULL",
            "ADD COLUMN merchant_clear_after_id INT NOT NULL DEFAULT 0",
            "MODIFY COLUMN closed_by TEXT NULL",
            "ADD COLUMN staff_typing_at DATETIME NULL",
            "ADD COLUMN merchant_typing_at DATETIME NULL",
        ] as $alt) {
            try { @mysqli_query($mysqli, "ALTER TABLE chat_threads $alt"); }
            catch (\Throwable $e) { /* column already exists / already correct — ignore */ }
        }
        /* Normalise collation so chat_threads ↔ chat_messages JOINs never throw
           "Illegal mix of collations" (older installs created these with a
           different collation than the rest of the schema). */
        try { @mysqli_query($mysqli, "ALTER TABLE chat_threads CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci"); } catch (\Throwable $e) {}
        try { @mysqli_query($mysqli, "ALTER TABLE chat_messages CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci"); } catch (\Throwable $e) {}
        /* BACKFILL — create a thread row for any conversation that has messages but
           no thread (older installs where chat_touch_thread's INSERT used to fail).
           Makes existing conversations appear in the inbox without sending again. */
        try {
            @mysqli_query($mysqli, "
                INSERT INTO chat_threads (application_id, last_message_at, last_sender, staff_unread, merchant_unread, status, created_at)
                SELECT m.application_id, MAX(m.created_at), 'staff', 0, 0, 'open', MIN(m.created_at)
                  FROM chat_messages m
                  LEFT JOIN chat_threads t ON t.application_id = m.application_id
                 WHERE t.id IS NULL
                 GROUP BY m.application_id
            ");
        } catch (\Throwable $e) { /* ignore */ }
        $_SESSION['__chat_schema_ok5'] = 1;
    }

    /* latest message id in a thread (for seen markers / clearing) */
    function chat_latest_id(mysqli $mysqli, string $appId): int
    {
        $n = 0;
        $st = $mysqli->prepare("SELECT COALESCE(MAX(id),0) FROM chat_messages WHERE application_id = ?");
        if ($st) { $st->bind_param('s', $appId); $st->execute(); $st->bind_result($n); $st->fetch(); $st->close(); }
        return (int)$n;
    }

    /* merchant presence ping + how recently they were seen */
    function chat_mark_presence(mysqli $mysqli, string $appId): void
    {
        $now = date('Y-m-d H:i:s');
        @mysqli_query($mysqli, "UPDATE chat_threads SET merchant_last_seen='" . $mysqli->real_escape_string($now) . "'
            WHERE application_id='" . $mysqli->real_escape_string($appId) . "'");
    }
    function chat_merchant_online(?string $lastSeen): bool
    {
        if (!$lastSeen) return false;
        $t = strtotime($lastSeen);
        return $t && (time() - $t) <= 90;   /* online if pinged within 90s */
    }

    /* record how far each side has seen (for read-receipt ticks) */
    function chat_set_seen_ptr(mysqli $mysqli, string $appId, string $by): void
    {
        $col = ($by === 'staff') ? 'staff_seen_msg_id' : 'merchant_seen_msg_id';
        $max = chat_latest_id($mysqli, $appId);
        @mysqli_query($mysqli, "UPDATE chat_threads SET `$col`=$max WHERE application_id='" . $mysqli->real_escape_string($appId) . "'");
    }

    /* close a chat session — archives for the merchant (fresh box next time), keeps full history for staff/audit */
    function chat_close(mysqli $mysqli, string $appId, string $byLabel): bool
    {
        chat_ensure_schema($mysqli);
        $now   = date('Y-m-d H:i:s');

        /* insert a permanent system message marking the close, so it stays inline in history */
        $sysId = 0;
        $sysBody = chat_encrypt('Chat closed — marked resolved');
        $sysLbl  = chat_encrypt('System');
        if ($ins = $mysqli->prepare("INSERT INTO chat_messages
                (application_id, sender_type, sender_label, body, attach_url, attach_type, attach_name, created_at)
                VALUES (?, 'system', ?, ?, '', '', '', ?)")) {
            $ins->bind_param('ssss', $appId, $sysLbl, $sysBody, $now);
            if ($ins->execute()) $sysId = (int)$ins->insert_id;
            $ins->close();
        }
        /* clear pointer = the system message id, so the merchant starts fresh (won't see this marker) */
        $clearId = $sysId > 0 ? $sysId : chat_latest_id($mysqli, $appId);

        $st = $mysqli->prepare("UPDATE chat_threads SET status='closed', closed_at=?, closed_by=?,
                merchant_clear_after_id=?, merchant_unread=0, last_sender='system'
                WHERE application_id=?");
        if (!$st) return false;
        $encBy = chat_encrypt($byLabel);
        $st->bind_param('ssis', $now, $encBy, $clearId, $appId);
        $ok = $st->execute(); $st->close();
        return (bool)$ok;
    }

    /* thread meta (status, seen pointers, presence, clear marker) */
    function chat_thread_meta(mysqli $mysqli, string $appId): array
    {
        chat_ensure_schema($mysqli);
        $out = ['status' => 'open', 'merchant_seen_msg_id' => 0, 'staff_seen_msg_id' => 0,
                'merchant_last_seen' => null, 'merchant_clear_after_id' => 0,
                'staff_typing_at' => null, 'merchant_typing_at' => null];
        $st = $mysqli->prepare("SELECT status, merchant_seen_msg_id, staff_seen_msg_id, merchant_last_seen, merchant_clear_after_id, staff_typing_at, merchant_typing_at
                                FROM chat_threads WHERE application_id = ? LIMIT 1");
        if ($st) {
            $st->bind_param('s', $appId); $st->execute();
            $r = $st->get_result()->fetch_assoc(); $st->close();
            if ($r) $out = $r;
        }
        return $out;
    }

    /* fetch up to $limit messages OLDER than $beforeId (for lazy "load earlier") */
    function chat_fetch_before(mysqli $mysqli, string $appId, int $beforeId, int $limit = 30): array
    {
        chat_ensure_schema($mysqli);
        $out = [];
        if ($beforeId <= 0) return $out;
        $st = $mysqli->prepare("SELECT * FROM (
                                    SELECT id, sender_type, sender_label, body, attach_url, attach_type, attach_name, created_at
                                    FROM chat_messages WHERE application_id = ? AND id < ? ORDER BY id DESC LIMIT ?
                                ) t ORDER BY id ASC");
        if (!$st) return $out;
        $st->bind_param('sii', $appId, $beforeId, $limit);
        $st->execute();
        $res = $st->get_result();
        while ($r = $res->fetch_assoc()) {
            $out[] = [
                'id'          => (int)$r['id'],
                'sender'      => $r['sender_type'],
                'label'       => chat_decrypt($r['sender_label'] ?? ''),
                'body'        => chat_decrypt($r['body'] ?? ''),
                'attach_url'  => $r['attach_url'] ? chat_decrypt($r['attach_url']) : '',
                'attach_type' => $r['attach_type'] ?? '',
                'attach_name' => $r['attach_name'] ? chat_decrypt($r['attach_name']) : '',
                'at'          => $r['created_at'],
            ];
        }
        $st->close();
        return $out;
    }

    /* mark a side as currently typing (NOW). $who = 'staff' | 'merchant' */
    function chat_set_typing(mysqli $mysqli, string $appId, string $who): void
    {
        chat_ensure_schema($mysqli);
        $col = $who === 'staff' ? 'staff_typing_at' : 'merchant_typing_at';
        if ($st = $mysqli->prepare("UPDATE chat_threads SET $col = NOW() WHERE application_id = ?")) {
            $st->bind_param('s', $appId); $st->execute(); $st->close();
        }
    }

    /* is the given timestamp within the last $secs seconds? (peer-typing check) */
    function chat_is_typing(?string $ts, int $secs = 6): bool
    {
        if (!$ts) return false;
        $t = strtotime($ts); if (!$t) return false;
        return (time() - $t) <= $secs;
    }

    /* ---- KMS-aware decrypt (returns input as-is if not an envelope) ---- */
    function chat_decrypt($val): string
    {
        if ($val === null || $val === '' || !is_string($val)) return (string)$val;
        $kms = $GLOBALS['kmsClient'] ?? null;
        $raw = base64_decode($val, true);
        if ($raw === false || $raw === '' || ($raw[0] ?? '') !== '{') return $val;
        $d = json_decode($raw, true);
        if (!is_array($d) || !isset($d['key'], $d['ciphertext'], $d['iv'], $d['tag'])) return $val;
        if (!$kms) return '';
        try {
            $r = $kms->decrypt(['CiphertextBlob' => base64_decode($d['key'])]);
            $out = openssl_decrypt(base64_decode($d['ciphertext']), 'aes-256-gcm',
                $r['Plaintext'], OPENSSL_RAW_DATA, base64_decode($d['iv']), base64_decode($d['tag']));
            return $out !== false ? $out : '';
        } catch (\Throwable $e) { return ''; }
    }

    function chat_encrypt(string $plain): string
    {
        if ($plain === '') return '';
        if (function_exists('encryptData')) return (string) encryptData($plain);
        return $plain; // fallback (should not happen — kms_helper always loaded)
    }

    /* ---- settings gates ---- */
    function chat_enabled(): bool
    {
        return !function_exists('setting_is_on') || setting_is_on('chat_enabled', true);
    }
    function chat_allow_image(): bool
    {
        return !function_exists('setting_is_on') || setting_is_on('chat_allow_image', true);
    }
    function chat_allow_document(): bool
    {
        return !function_exists('setting_is_on') || setting_is_on('chat_allow_document', true);
    }
    /** allowed file extensions for chat attachments (images always jpg/png/webp if allowed) */
    function chat_allowed_exts(): array
    {
        $out = [];
        if (chat_allow_image())    $out = array_merge($out, ['jpg','jpeg','png','webp','gif']);
        if (chat_allow_document()) {
            $docs = function_exists('setting') ? (string) setting('chat_allowed_doc_types', 'pdf') : 'pdf';
            foreach (explode(',', strtolower($docs)) as $e) { $e = trim($e); if ($e !== '') $out[] = $e; }
        }
        return array_values(array_unique($out));
    }
    function chat_max_bytes(): int
    {
        $mb = function_exists('setting') ? (int) setting('chat_max_size_mb', '5') : 5;
        if ($mb < 1) $mb = 5;
        return $mb * 1024 * 1024;
    }

    /* ---- ensure a thread row exists, return its id ---- */
    function chat_touch_thread(mysqli $mysqli, string $appId, ?string $merchantId = null, ?string $businessNamePlain = null): void
    {
        chat_ensure_schema($mysqli);
        $now = date('Y-m-d H:i:s');
        $bn  = ($businessNamePlain !== null && $businessNamePlain !== '') ? chat_encrypt($businessNamePlain) : null;
        $st = $mysqli->prepare("INSERT INTO chat_threads (application_id, merchant_id, business_name, created_at)
                                VALUES (?,?,?,?)
                                ON DUPLICATE KEY UPDATE
                                  merchant_id  = COALESCE(VALUES(merchant_id), merchant_id),
                                  business_name = COALESCE(VALUES(business_name), business_name)");
        if ($st) { $st->bind_param('ssss', $appId, $merchantId, $bn, $now); $st->execute(); $st->close(); }
    }

    /* ---- post a message; $sender = 'merchant'|'staff' ---- */
    function chat_send(mysqli $mysqli, string $appId, string $sender, string $label, string $bodyPlain,
                       string $attachUrlPlain = '', string $attachType = '', string $attachNamePlain = ''): array
    {
        chat_ensure_schema($mysqli);
        $appId  = trim($appId);
        $sender = ($sender === 'staff') ? 'staff' : 'merchant';
        if ($appId === '') return ['ok' => false, 'message' => 'No application'];
        if ($bodyPlain === '' && $attachUrlPlain === '') return ['ok' => false, 'message' => 'Empty message'];

        $now      = date('Y-m-d H:i:s');
        $encBody  = chat_encrypt($bodyPlain);
        $encUrl   = $attachUrlPlain !== '' ? chat_encrypt($attachUrlPlain) : null;
        $encName  = $attachNamePlain !== '' ? chat_encrypt($attachNamePlain) : null;
        $encLabel = chat_encrypt($label);
        $atype    = $attachType !== '' ? $attachType : null;

        $st = $mysqli->prepare("INSERT INTO chat_messages
            (application_id, sender_type, sender_label, body, attach_url, attach_type, attach_name, created_at)
            VALUES (?,?,?,?,?,?,?,?)");
        if (!$st) return ['ok' => false, 'message' => 'DB error'];
        $st->bind_param('ssssssss', $appId, $sender, $encLabel, $encBody, $encUrl, $atype, $encName, $now);
        $ok = $st->execute(); $msgId = $st->insert_id; $st->close();
        if (!$ok) return ['ok' => false, 'message' => 'Send failed'];

        /* bump the other side's unread + last message */
        if ($sender === 'staff') {
            @mysqli_query($mysqli, "UPDATE chat_threads SET last_message_at='" . $mysqli->real_escape_string($now) . "',
                last_sender='staff', merchant_unread = merchant_unread + 1 WHERE application_id='" . $mysqli->real_escape_string($appId) . "'");
        } else {
            /* a merchant message re-opens a previously closed session */
            @mysqli_query($mysqli, "UPDATE chat_threads SET last_message_at='" . $mysqli->real_escape_string($now) . "',
                last_sender='merchant', staff_unread = staff_unread + 1, status='open'
                WHERE application_id='" . $mysqli->real_escape_string($appId) . "'");
        }
        return ['ok' => true, 'id' => $msgId, 'at' => $now];
    }

    /* ---- fetch messages for a thread (decrypted), optionally after a given id ---- */
    function chat_fetch(mysqli $mysqli, string $appId, int $afterId = 0): array
    {
        chat_ensure_schema($mysqli);
        $out = [];
        if ($afterId > 0) {
            /* incremental poll — only new messages */
            $st = $mysqli->prepare("SELECT id, sender_type, sender_label, body, attach_url, attach_type, attach_name, created_at
                                    FROM chat_messages WHERE application_id = ? AND id > ? ORDER BY id ASC LIMIT 500");
            $st && $st->bind_param('si', $appId, $afterId);
        } else {
            /* first open — only the most recent 30 (fast initial load, fewer KMS decrypts) */
            $st = $mysqli->prepare("SELECT * FROM (
                                        SELECT id, sender_type, sender_label, body, attach_url, attach_type, attach_name, created_at
                                        FROM chat_messages WHERE application_id = ? ORDER BY id DESC LIMIT 30
                                    ) t ORDER BY id ASC");
            $st && $st->bind_param('s', $appId);
        }
        if (!$st) return $out;
        $st->execute();
        $res = $st->get_result();
        while ($r = $res->fetch_assoc()) {
            $out[] = [
                'id'          => (int)$r['id'],
                'sender'      => $r['sender_type'],
                'label'       => chat_decrypt($r['sender_label'] ?? ''),
                'body'        => chat_decrypt($r['body'] ?? ''),
                'attach_url'  => $r['attach_url'] ? chat_decrypt($r['attach_url']) : '',
                'attach_type' => $r['attach_type'] ?? '',
                'attach_name' => $r['attach_name'] ? chat_decrypt($r['attach_name']) : '',
                'at'          => $r['created_at'],
            ];
        }
        $st->close();
        return $out;
    }

    /* ---- mark a thread seen by one side (clears that side's unread) ---- */
    function chat_mark_seen(mysqli $mysqli, string $appId, string $by): void
    {
        chat_ensure_schema($mysqli);
        $col = ($by === 'staff') ? 'staff_unread' : 'merchant_unread';
        $st = $mysqli->prepare("UPDATE chat_threads SET `$col` = 0 WHERE application_id = ?");
        if ($st) { $st->bind_param('s', $appId); $st->execute(); $st->close(); }
    }

    /* ---- total unread for the staff side (for the sidebar red dot) ---- */
    function chat_staff_unread_total(mysqli $mysqli): int
    {
        chat_ensure_schema($mysqli);
        $n = 0;
        if ($res = @mysqli_query($mysqli, "SELECT COALESCE(SUM(staff_unread),0) c FROM chat_threads")) {
            $row = mysqli_fetch_assoc($res); $n = (int)($row['c'] ?? 0);
        }
        return $n;
    }

    /* ---- unread for one merchant (for the merchant widget badge) ---- */
    function chat_merchant_unread(mysqli $mysqli, string $appId): int
    {
        chat_ensure_schema($mysqli);
        $n = 0;
        $st = $mysqli->prepare("SELECT merchant_unread FROM chat_threads WHERE application_id = ? LIMIT 1");
        if ($st) { $st->bind_param('s', $appId); $st->execute(); $st->bind_result($n); $st->fetch(); $st->close(); }
        return (int)$n;
    }
}
