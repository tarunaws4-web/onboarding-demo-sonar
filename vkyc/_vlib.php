<?php
/**
 * ============================================================================
 *  VKYC shared library (_vlib) — added for the VKYC enhancement set.
 *
 *  Provides:
 *    • KMS envelope encryption/decryption for BINARY blobs (captures + recordings)
 *    • schema migrations (lock columns, encryption-meta columns, corrections table)
 *    • lock helpers (session lock to a single agent; admin-only force unlock)
 *    • correction helpers (agent-entered "correct" values, stored SEPARATELY —
 *      the real application fields are NEVER touched)
 *    • data fetchers for the report/agent screens (business, signatory 1/2,
 *      bank, provided documents, final-submit + location)
 *
 *  Included by _guard.php (after db.php + kms + audit). Idempotent.
 * ============================================================================ */

if (!defined('VKYC_VLIB')) {
    define('VKYC_VLIB', 1);

    /* ----------------------------------------------------------------------
     *  BINARY BLOB ENCRYPTION (KMS envelope, AES-256-GCM)
     *  Returns ['cipher'=>rawCiphertextBytes, 'meta'=>base64(json env)] or null.
     *  The ciphertext bytes are what we upload to S3; the meta (encrypted data
     *  key + iv + tag) is stored in the DB so we can decrypt later.
     * -------------------------------------------------------------------- */
    function vkyc_blob_encrypt(string $bin): ?array
    {
        global $kmsClient, $KMS_KEY_ID;
        if (!$kmsClient || empty($KMS_KEY_ID)) return null;
        try {
            $res      = $kmsClient->generateDataKey(['KeyId' => $KMS_KEY_ID, 'KeySpec' => 'AES_256']);
            $plainKey = $res['Plaintext'];
            $encKey   = $res['CiphertextBlob'];
            $iv       = random_bytes(12);
            $tag      = '';
            $cipher   = openssl_encrypt($bin, 'aes-256-gcm', $plainKey, OPENSSL_RAW_DATA, $iv, $tag);
            if ($cipher === false) return null;
            $meta = base64_encode(json_encode([
                'key' => base64_encode($encKey),
                'iv'  => base64_encode($iv),
                'tag' => base64_encode($tag),
            ]));
            return ['cipher' => $cipher, 'meta' => $meta];
        } catch (\Throwable $e) {
            error_log('[vkyc_blob_encrypt] ' . $e->getMessage());
            return null;
        }
    }

    /** Decrypt raw ciphertext bytes using the stored base64(json) meta envelope. */
    function vkyc_blob_decrypt(string $cipher, string $meta): ?string
    {
        global $kmsClient;
        if (!$kmsClient || $meta === '') return null;
        $d = json_decode(base64_decode($meta), true);
        if (!is_array($d) || !isset($d['key'], $d['iv'], $d['tag'])) return null;
        try {
            $r   = $kmsClient->decrypt(['CiphertextBlob' => base64_decode($d['key'])]);
            $out = openssl_decrypt(
                $cipher,
                'aes-256-gcm',
                $r['Plaintext'],
                OPENSSL_RAW_DATA,
                base64_decode($d['iv']),
                base64_decode($d['tag'])
            );
            return $out === false ? null : $out;
        } catch (\Throwable $e) {
            error_log('[vkyc_blob_decrypt] ' . $e->getMessage());
            return null;
        }
    }

    /* ----------------------------------------------------------------------
     *  STREAMING ENCRYPTION (AES-256-CTR, KMS envelope) — for LARGE media
     *  (recordings can be 100s of MB; loading + GCM-encrypting the whole file
     *  in memory blows memory_limit → 500). CTR is a stream cipher: we encrypt
     *  block-by-block from a source file straight to the destination file, so
     *  peak memory stays ~1 MiB. It also supports random-access decryption,
     *  which lets <video> seek via HTTP Range. Meta carries mode='ctr'.
     * -------------------------------------------------------------------- */

    /** Add an integer to a 16-byte big-endian counter (AES-CTR IV). */
    function vkyc_ctr_add(string $iv, int $add): string
    {
        $b = array_values(unpack('C16', substr($iv . str_repeat("\0", 16), 0, 16)));
        for ($i = 15; $i >= 0 && $add > 0; $i--) {
            $add += $b[$i];
            $b[$i] = $add & 0xff;
            $add >>= 8;
        }
        return pack('C16', ...$b);
    }

    /**
     * Encrypt a source file → destination file with AES-256-CTR, streaming.
     * Returns ['meta'=>base64(json)] (mode=ctr) or null. Ciphertext length == plaintext length.
     */
    function vkyc_blob_encrypt_file(string $srcPath, string $destPath): ?array
    {
        global $kmsClient, $KMS_KEY_ID;
        if (!$kmsClient || empty($KMS_KEY_ID)) return null;
        $in = @fopen($srcPath, 'rb'); if (!$in) return null;
        $out = @fopen($destPath, 'wb'); if (!$out) { fclose($in); return null; }
        try {
            $res      = $kmsClient->generateDataKey(['KeyId' => $KMS_KEY_ID, 'KeySpec' => 'AES_256']);
            $plainKey = $res['Plaintext'];
            $encKey   = $res['CiphertextBlob'];
            $iv       = random_bytes(16);
            $BLOCK    = 1048576;                 // 1 MiB (multiple of 16 → CTR alignment)
            $pos      = 0;                        // bytes processed (always 16-aligned until EOF)
            $wrote    = false;
            while (!feof($in)) {
                $buf = fread($in, $BLOCK);
                if ($buf === false) throw new \RuntimeException('read failed');
                if ($buf === '') break;
                $ctr = vkyc_ctr_add($iv, intdiv($pos, 16));
                $enc = openssl_encrypt($buf, 'aes-256-ctr', $plainKey, OPENSSL_RAW_DATA, $ctr);
                if ($enc === false) throw new \RuntimeException('encrypt failed');
                if (fwrite($out, $enc) === false) throw new \RuntimeException('write failed');
                $pos += strlen($buf);
                $wrote = true;
            }
            fclose($in); fclose($out);
            if (!$wrote) { @unlink($destPath); return null; }
            $meta = base64_encode(json_encode([
                'mode' => 'ctr',
                'key'  => base64_encode($encKey),
                'iv'   => base64_encode($iv),
            ]));
            return ['meta' => $meta];
        } catch (\Throwable $e) {
            @fclose($in); @fclose($out); @unlink($destPath);
            error_log('[vkyc_blob_encrypt_file] ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Open an envelope meta → KMS-decrypt the data key (once).
     * Returns ['mode','plainKey','iv','tag'] or null. Used by streaming decrypt.
     */
    function vkyc_meta_open(string $meta): ?array
    {
        global $kmsClient;
        if (!$kmsClient || $meta === '') return null;
        $d = json_decode(base64_decode($meta), true);
        if (!is_array($d) || !isset($d['key'])) return null;
        try {
            $r = $kmsClient->decrypt(['CiphertextBlob' => base64_decode($d['key'])]);
            return [
                'mode'     => $d['mode'] ?? 'gcm',
                'plainKey' => $r['Plaintext'],
                'iv'       => isset($d['iv'])  ? base64_decode($d['iv'])  : '',
                'tag'      => isset($d['tag']) ? base64_decode($d['tag']) : '',
            ];
        } catch (\Throwable $e) {
            error_log('[vkyc_meta_open] ' . $e->getMessage());
            return null;
        }
    }

    /* ----------------------------------------------------------------------
     *  SCHEMA — additive, runs once per session (guarded by a session flag in
     *  _guard.php). Safe to call multiple times.
     * -------------------------------------------------------------------- */
    function vkyc_ensure_schema(mysqli $mysqli): void
    {
        /* base tables — created here too (IF NOT EXISTS) so this migration is
           order-independent w.r.t. _guard's own schema block (fresh-DB safety). */
        @mysqli_query($mysqli, "
            CREATE TABLE IF NOT EXISTS vkyc_sessions (
                id INT AUTO_INCREMENT PRIMARY KEY,
                room_id VARCHAR(64) NOT NULL,
                application_id VARCHAR(64) NOT NULL,
                status VARCHAR(20) NOT NULL DEFAULT 'ringing',
                started_by VARCHAR(190) NULL,
                decision VARCHAR(20) NULL,
                decision_note TEXT NULL,
                decided_by VARCHAR(190) NULL,
                decided_at DATETIME NULL,
                recording_path TEXT NULL,
                checklist MEDIUMTEXT NULL,
                duration_sec INT NULL,
                created_at DATETIME NOT NULL,
                accepted_at DATETIME NULL,
                ended_at DATETIME NULL,
                UNIQUE KEY uniq_room (room_id), INDEX idx_app (application_id), INDEX idx_status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        @mysqli_query($mysqli, "
            CREATE TABLE IF NOT EXISTS vkyc_captures (
                id INT AUTO_INCREMENT PRIMARY KEY,
                room_id VARCHAR(64) NOT NULL,
                application_id VARCHAR(64) NOT NULL,
                path TEXT NULL,
                captured_by VARCHAR(190) NULL,
                created_at DATETIME NOT NULL,
                INDEX idx_room (room_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        /* lock columns on vkyc_sessions */
        foreach ([
            "ADD COLUMN locked_by   VARCHAR(190) NULL",
            "ADD COLUMN locked_email VARCHAR(190) NULL",
            "ADD COLUMN locked_at   DATETIME NULL",
            "ADD COLUMN seen_agent    DATETIME NULL",
            "ADD COLUMN seen_merchant DATETIME NULL",
            "ADD COLUMN share_token   VARCHAR(40) NULL",
            "ADD COLUMN merchant_lat  VARCHAR(32) NULL",
            "ADD COLUMN merchant_lng  VARCHAR(32) NULL",
            "ADD COLUMN merchant_addr TEXT NULL",
            "ADD COLUMN merchant_loc_at DATETIME NULL",
            "ADD COLUMN face_sig   VARCHAR(10) NULL",
            "ADD COLUMN face_score VARCHAR(10) NULL",
            "ADD COLUMN face_at    DATETIME NULL",
            "ADD COLUMN face_live_meta  TEXT NULL",
            "ADD COLUMN face_live_key   TEXT NULL",
            "ADD COLUMN face_live_local TEXT NULL",
            "ADD COLUMN ocr_data TEXT NULL",
            /* recording: encryption meta + S3 key + retained local path (for re-upload) */
            "ADD COLUMN rec_enc_meta TEXT NULL",
            "ADD COLUMN rec_s3_key   TEXT NULL",
            "ADD COLUMN rec_local    TEXT NULL",
            "ADD COLUMN rec_s3_err   VARCHAR(255) NULL",
        ] as $alt) {
            try { @mysqli_query($mysqli, "ALTER TABLE vkyc_sessions $alt"); } catch (\Throwable $e) {}
        }

        /* captures: encryption meta + S3 key + retained local path */
        foreach ([
            "ADD COLUMN enc_meta   TEXT NULL",
            "ADD COLUMN s3_key     TEXT NULL",
            "ADD COLUMN local_path TEXT NULL",
        ] as $alt) {
            try { @mysqli_query($mysqli, "ALTER TABLE vkyc_captures $alt"); } catch (\Throwable $e) {}
        }

        /* corrections — agent-entered correct values, stored SEPARATELY.
           NEVER written back to business_applications. db_value + corrected_value
           are KMS-encrypted (PII). */
        @mysqli_query($mysqli, "
            CREATE TABLE IF NOT EXISTS vkyc_corrections (
                id              INT AUTO_INCREMENT PRIMARY KEY,
                application_id  VARCHAR(64)  NOT NULL,
                room_id         VARCHAR(64)  NULL,
                section         VARCHAR(32)  NOT NULL,   /* business | sig1 | sig2 | location */
                field           VARCHAR(64)  NOT NULL,   /* name|dob|address|pan|aadhaar|gstin|place ... */
                db_value        TEXT NULL,
                corrected_value TEXT NULL,
                updated_by      VARCHAR(190) NULL,
                updated_at      DATETIME NOT NULL,
                UNIQUE KEY uniq_field (application_id, section, field),
                INDEX idx_app (application_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    }

    /* ----------------------------------------------------------------------
     *  LOCK helpers
     * -------------------------------------------------------------------- */
    /** Current lock info for a room: ['locked'=>bool,'by'=>label,'email'=>..,'at'=>..]. */
    function vkyc_lock_state(mysqli $mysqli, string $room): array
    {
        $out = ['locked' => false, 'by' => '', 'email' => '', 'at' => ''];
        if ($room === '') return $out;
        if ($st = $mysqli->prepare("SELECT locked_by, locked_email, locked_at FROM vkyc_sessions WHERE room_id=? LIMIT 1")) {
            $st->bind_param('s', $room);
            $st->execute();
            $r = $st->get_result()->fetch_assoc();
            $st->close();
            if ($r && !empty($r['locked_email'])) {
                $out = ['locked' => true, 'by' => (string)$r['locked_by'], 'email' => (string)$r['locked_email'], 'at' => (string)$r['locked_at']];
            }
        }
        return $out;
    }

    /** True if the given actor email currently holds the lock (or no lock yet). */
    function vkyc_actor_can_edit(array $lock, string $actorEmail): bool
    {
        if (!$lock['locked']) return true;
        return strtolower($lock['email']) === strtolower($actorEmail);
    }

    /* ----------------------------------------------------------------------
     *  CORRECTIONS helpers
     * -------------------------------------------------------------------- */
    /** Save/overwrite one correction field (values KMS-encrypted at rest). */
    function vkyc_save_correction(mysqli $mysqli, string $appId, string $room, string $section, string $field, string $dbValue, string $correctedValue, string $by): bool
    {
        $encDb  = function_exists('encryptData') && $dbValue !== ''        ? (string)encryptData($dbValue)        : $dbValue;
        $encNew = function_exists('encryptData') && $correctedValue !== '' ? (string)encryptData($correctedValue) : $correctedValue;
        $now    = date('Y-m-d H:i:s');
        $sql = "INSERT INTO vkyc_corrections (application_id, room_id, section, field, db_value, corrected_value, updated_by, updated_at)
                VALUES (?,?,?,?,?,?,?,?)
                ON DUPLICATE KEY UPDATE corrected_value=VALUES(corrected_value), db_value=VALUES(db_value), room_id=VALUES(room_id), updated_by=VALUES(updated_by), updated_at=VALUES(updated_at)";
        if ($st = $mysqli->prepare($sql)) {
            $st->bind_param('ssssssss', $appId, $room, $section, $field, $encDb, $encNew, $by, $now);
            $ok = $st->execute();
            $st->close();
            return (bool)$ok;
        }
        return false;
    }

    /** All corrections for an application, decrypted → [section][field] = ['db'=>..,'new'=>..]. */
    function vkyc_get_corrections(mysqli $mysqli, string $appId): array
    {
        $out = [];
        if ($st = $mysqli->prepare("SELECT section, field, db_value, corrected_value FROM vkyc_corrections WHERE application_id=? ORDER BY id ASC")) {
            $st->bind_param('s', $appId);
            $st->execute();
            $rs = $st->get_result();
            while ($r = $rs->fetch_assoc()) {
                $out[$r['section']][$r['field']] = [
                    'db'  => vkyc_decrypt((string)($r['db_value'] ?? '')),
                    'new' => vkyc_decrypt((string)($r['corrected_value'] ?? '')),
                ];
            }
            $st->close();
        }
        return $out;
    }

    /* ----------------------------------------------------------------------
     *  APPLICATION DATA fetchers (decrypted) — business, signatories, bank,
     *  documents, final-submit + location.
     * -------------------------------------------------------------------- */
    function vkyc_fetch_application(mysqli $mysqli, string $appId): array
    {
        $d = [
            'business'  => ['businessname' => '', 'pan' => '', 'gstin' => '', 'kyc' => ''],
            'sig1'      => ['name' => '', 'designation' => '', 'number' => '', 'email' => '', 'aadhaar' => '', 'pan' => '', 'dob' => '', 'address' => ''],
            'sig2'      => ['name' => '', 'designation' => '', 'number' => '', 'email' => '', 'aadhaar' => '', 'pan' => '', 'dob' => '', 'address' => ''],
            'bank'      => ['accountname' => '', 'bankname' => '', 'branchname' => '', 'accountnumber' => '', 'ifsccode' => '', 'accounttype' => '', 'status' => ''],
            'merchant'  => ['username' => '', 'email' => '', 'phone' => ''],
            'final'     => ['submitted' => false, 'submitted_at' => '', 'status' => '', 'docverify' => '', 'place' => ''],
        ];

        $cols = vkyc_table_columns($mysqli, 'business_applications');
        $has  = function ($c) use ($cols) { return in_array(strtolower($c), $cols, true); };

        /* whitelist of business_applications columns we read (only if present) */
        $wantBa = ['businessname','pan','business_pan_name','gstin','kycverification',
                   'fullname','designation','number','personalemail','aadhaarnumber','pannumber','dob_auth1','address_auth1','fathername_auth1',
                   'fullnameadn','designationadn','numberadn','personalemailadn','aadhaarnumberadn','pannumberadn','dob_auth2','address_auth2','fathername_auth2',
                   'accountname','bankname','branchname','accountnumber','ifsccode','accounttype','bankverification','bank_verified','bankstatus','operatingaddress',
                   'submitted_at','status','documentsverification','placevalue'];
        $sel = [];
        foreach ($wantBa as $c) { if ($has($c)) $sel[] = "`$c`"; }
        $row = [];
        if ($sel) {
            $sql = "SELECT " . implode(',', $sel) . " FROM business_applications WHERE id=? LIMIT 1";
            if ($st = $mysqli->prepare($sql)) {
                $st->bind_param('s', $appId);
                $st->execute();
                $row = $st->get_result()->fetch_assoc() ?: [];
                $st->close();
            }
        }
        $g = function ($k) use ($row) { return isset($row[$k]) ? vkyc_decrypt((string)$row[$k]) : ''; };

        $d['business']['businessname'] = $g('businessname');
        $d['business']['pan']          = $g('pan');
        $d['business']['gstin']        = $g('gstin');
        $d['business']['kyc']          = isset($row['kycverification']) ? (string)$row['kycverification'] : '';

        $d['sig1']['name']        = $g('fullname');
        $d['sig1']['designation'] = $g('designation');
        $d['sig1']['number']      = $g('number');
        $d['sig1']['email']       = $g('personalemail');
        $d['sig1']['aadhaar']     = $g('aadhaarnumber');
        $d['sig1']['pan']         = $g('pannumber');
        $d['sig1']['dob']         = $g('dob_auth1');
        $d['sig1']['address']     = $g('address_auth1') ?: $g('operatingaddress');

        $d['sig2']['name']        = $g('fullnameadn');
        $d['sig2']['designation'] = $g('designationadn');
        $d['sig2']['number']      = $g('numberadn');
        $d['sig2']['email']       = $g('personalemailadn');
        $d['sig2']['aadhaar']     = $g('aadhaarnumberadn');
        $d['sig2']['pan']         = $g('pannumberadn');
        $d['sig2']['dob']         = $g('dob_auth2');
        $d['sig2']['address']     = $g('address_auth2');

        $d['bank']['accountname']   = $g('accountname');
        $d['bank']['bankname']      = $g('bankname');
        $d['bank']['branchname']    = $g('branchname');
        $d['bank']['accountnumber'] = $g('accountnumber');
        $d['bank']['ifsccode']      = $g('ifsccode');
        $d['bank']['accounttype']   = $g('accounttype');
        /* bank verification status — first available of the candidate columns (plaintext flag) */
        foreach (['bankverification','bank_verified','bankstatus'] as $bc) {
            if (isset($row[$bc]) && (string)$row[$bc] !== '') { $d['bank']['status'] = (string)$row[$bc]; break; }
        }

        $d['final']['submitted']    = !empty($row['submitted_at']);
        $d['final']['submitted_at'] = (string)($row['submitted_at'] ?? '');
        $d['final']['status']       = (string)($row['status'] ?? '');
        $d['final']['docverify']    = (string)($row['documentsverification'] ?? '');
        $d['final']['place']        = $g('placevalue');

        /* merchant_info (username/email/phone) */
        if ($st = $mysqli->prepare("SELECT username, email, phone FROM merchant_info WHERE application_id=? LIMIT 1")) {
            $st->bind_param('s', $appId);
            $st->execute();
            $m = $st->get_result()->fetch_assoc();
            $st->close();
            if ($m) {
                $d['merchant']['username'] = vkyc_decrypt((string)($m['username'] ?? ''));
                $d['merchant']['email']    = vkyc_decrypt((string)($m['email'] ?? ''));
                $d['merchant']['phone']    = vkyc_decrypt((string)($m['phone'] ?? ''));
            }
        }
        if ($d['sig1']['name'] === '') $d['sig1']['name'] = $d['merchant']['username'];

        return $d;
    }

    /** Provided documents for an application from business_documents → label/url/type list. */
    function vkyc_fetch_documents(mysqli $mysqli, string $appId): array
    {
        $labels = [
            'aadhaarfile'           => 'Signatory 1 — Aadhaar',
            'aadhaaradnfile'        => 'Signatory 2 — Aadhaar',
            'personalpanfile'       => 'Signatory 1 — PAN',
            'personalpanadnfile'    => 'Signatory 2 — PAN',
            'photograph'            => 'Signatory 1 — Photo',
            'signatoryphotoadnfile' => 'Signatory 2 — Photo',
            'signatorysignfile'     => 'Signatory 1 — Signature',
            'signatorysignadnfile'  => 'Signatory 2 — Signature',
            'addressfile'           => 'Address proof',
            'addressadnfile'        => 'Address proof (2)',
            'businesspanfile'       => 'Business PAN',
            'gstinfile'             => 'GST certificate',
            'coifile'               => 'Certificate of Incorporation',
            'moafile'               => 'MOA',
            'aoafile'               => 'AOA',
            'brfile'                => 'Board Resolution',
            'udyamfile'             => 'Udyam / MSME',
            'bofile'                => 'Beneficial Owner doc',
            'rentfile'              => 'Rent agreement',
            'trustdeedfile'         => 'Trust deed',
            'annexurebfile'         => 'Annexure B',
            'cancelledchequefile'   => 'Cancelled cheque',
            'chequefileadn'         => 'Cancelled cheque (2)',
            'app_file'              => 'Application form',
        ];
        $cols = vkyc_table_columns($mysqli, 'business_documents');
        if (!$cols) return [];
        $present = array_values(array_filter(array_keys($labels), function ($c) use ($cols) { return in_array(strtolower($c), $cols, true); }));
        if (!$present) return [];
        $sel = array_map(function ($c) { return "`$c`"; }, $present);
        $out = [];
        if ($st = $mysqli->prepare("SELECT " . implode(',', $sel) . " FROM business_documents WHERE application_id=? LIMIT 1")) {
            $st->bind_param('s', $appId);
            $st->execute();
            $r = $st->get_result()->fetch_assoc();
            $st->close();
            if ($r) {
                foreach ($present as $col) {
                    $val = vkyc_decrypt((string)($r[$col] ?? ''));
                    if ($val === '' ) continue;
                    $ext = strtolower(pathinfo(parse_url($val, PHP_URL_PATH) ?: $val, PATHINFO_EXTENSION));
                    $type = in_array($ext, ['jpg','jpeg','png','gif','webp','bmp']) ? 'image' : ($ext === 'pdf' ? 'pdf' : 'file');
                    $out[] = ['key' => $col, 'label' => $labels[$col], 'url' => $val, 'ext' => $ext, 'type' => $type];
                }
            }
        }
        return $out;
    }

    /** Lowercased column-name list for a table (cached per request). */
    function vkyc_table_columns(mysqli $mysqli, string $table): array
    {
        static $cache = [];
        $key = strtolower($table);
        if (isset($cache[$key])) return $cache[$key];
        $cols = [];
        $safe = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
        if ($res = @mysqli_query($mysqli, "SHOW COLUMNS FROM `$safe`")) {
            while ($c = mysqli_fetch_assoc($res)) { $cols[] = strtolower((string)$c['Field']); }
            mysqli_free_result($res);
        }
        $cache[$key] = $cols;
        return $cols;
    }
}
