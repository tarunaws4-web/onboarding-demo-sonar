<?php
/**
 * ============================================================================
 *  Self-contained TOTP (RFC 6238) 2FA helpers — no external library.
 *  Works with Google Authenticator / Authy / Microsoft Authenticator (free).
 *
 *  Secret is stored KMS-encrypted (totp_secret), with a totp_enabled flag and
 *  KMS-encrypted one-time backup codes (totp_backup, JSON of bcrypt hashes).
 *
 *  Requires: $mysqli in scope; encryptData()/decryptData() (KMS) loaded.
 * ============================================================================ */

/* decryptData() is defined inline in several legacy files but NOT in a shared
   helper, so the 2FA files (which only load kms_helper) wouldn't have it. Define
   a guarded copy here — the guard avoids any "cannot redeclare" clash. */
if (!function_exists('decryptData')) {
    function decryptData($data)
    {
        if (empty($data)) return '';
        global $kmsClient;
        $decoded = json_decode(base64_decode($data), true);
        if (!is_array($decoded) || !isset($decoded['key'])) return $data;   // not encrypted
        try {
            $result = $kmsClient->decrypt(['CiphertextBlob' => base64_decode($decoded['key'])]);
            $plainKey = $result['Plaintext'];
            $decrypted = openssl_decrypt(
                base64_decode($decoded['ciphertext']), 'aes-256-gcm', $plainKey,
                OPENSSL_RAW_DATA, base64_decode($decoded['iv']), base64_decode($decoded['tag'])
            );
            return $decrypted !== false ? $decrypted : '';
        } catch (\Throwable $e) { return ''; }
    }
}

if (!function_exists('totp_ensure_schema')) {

    /** Add the 2FA columns to `users` once (additive, safe to call repeatedly). */
    function totp_ensure_schema(mysqli $mysqli): void
    {
        static $done = false;
        if ($done) return; $done = true;
        foreach ([
            "ADD COLUMN totp_secret TEXT NULL",
            "ADD COLUMN totp_enabled TINYINT(1) NOT NULL DEFAULT 0",
            "ADD COLUMN totp_backup TEXT NULL",
            "ADD COLUMN totp_setup_at DATETIME NULL",
            "ADD COLUMN totp_required TINYINT(1) NOT NULL DEFAULT 1",   // per-user: is 2FA required for them (default yes)
        ] as $alt) {
            try { @mysqli_query($mysqli, "ALTER TABLE users $alt"); } catch (\Throwable $e) { /* exists */ }
        }
    }

    /* ---- base32 (RFC 4648, no padding) ---- */
    function totp_base32_encode(string $bin): string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $out = ''; $bits = 0; $val = 0;
        for ($i = 0, $n = strlen($bin); $i < $n; $i++) {
            $val = ($val << 8) | ord($bin[$i]); $bits += 8;
            while ($bits >= 5) { $out .= $alphabet[($val >> ($bits - 5)) & 31]; $bits -= 5; }
        }
        if ($bits > 0) $out .= $alphabet[($val << (5 - $bits)) & 31];
        return $out;
    }
    function totp_base32_decode(string $b32): string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $b32 = strtoupper(preg_replace('/[^A-Z2-7]/', '', $b32));
        $bits = 0; $val = 0; $out = '';
        for ($i = 0, $n = strlen($b32); $i < $n; $i++) {
            $val = ($val << 5) | strpos($alphabet, $b32[$i]); $bits += 5;
            if ($bits >= 8) { $out .= chr(($val >> ($bits - 8)) & 0xFF); $bits -= 8; }
        }
        return $out;
    }

    /** New random base32 secret (default 20 bytes → 32 chars). */
    function totp_new_secret(int $bytes = 20): string
    {
        return totp_base32_encode(random_bytes($bytes));
    }

    /** Generate the 6-digit TOTP for a given secret + time-step. */
    function totp_code(string $secretB32, ?int $timeStep = null, int $digits = 6, int $period = 30): string
    {
        if ($timeStep === null) $timeStep = (int) floor(time() / $period);
        $key = totp_base32_decode($secretB32);
        $bin = pack('N*', 0) . pack('N*', $timeStep);          // 8-byte big-endian counter
        $hash = hash_hmac('sha1', $bin, $key, true);
        $offset = ord($hash[strlen($hash) - 1]) & 0x0F;
        $part = (ord($hash[$offset]) & 0x7F) << 24
              | (ord($hash[$offset + 1]) & 0xFF) << 16
              | (ord($hash[$offset + 2]) & 0xFF) << 8
              | (ord($hash[$offset + 3]) & 0xFF);
        return str_pad((string)($part % (10 ** $digits)), $digits, '0', STR_PAD_LEFT);
    }

    /** Verify a user-entered code against the secret (±$window steps for clock drift). */
    function totp_verify(string $secretB32, string $code, int $window = 1, int $period = 30): bool
    {
        $code = preg_replace('/\D/', '', $code);
        if (strlen($code) < 6) return false;
        $now = (int) floor(time() / $period);
        for ($i = -$window; $i <= $window; $i++) {
            if (hash_equals(totp_code($secretB32, $now + $i, 6, $period), $code)) return true;
        }
        return false;
    }

    /** otpauth:// URI for the QR code. */
    function totp_uri(string $secretB32, string $accountEmail, string $issuer = 'iMoneyPG'): string
    {
        return 'otpauth://totp/' . rawurlencode($issuer . ':' . $accountEmail)
             . '?secret=' . $secretB32
             . '&issuer=' . rawurlencode($issuer)
             . '&algorithm=SHA1&digits=6&period=30';
    }

    /* ---- backup recovery codes ---- */
    /** Returns [plainCodes[], encryptedBlob] — show plain ONCE, store the blob. */
    function totp_make_backup_codes(int $count = 10): array
    {
        $plain = []; $hashes = [];
        for ($i = 0; $i < $count; $i++) {
            $c = '';
            for ($j = 0; $j < 10; $j++) $c .= '0123456789'[random_int(0, 9)];
            $c = substr($c, 0, 5) . '-' . substr($c, 5);          // e.g. 12345-67890
            $plain[] = $c;
            $hashes[] = password_hash(preg_replace('/\D/', '', $c), PASSWORD_BCRYPT);
        }
        $json = json_encode($hashes);
        $blob = function_exists('encryptData') ? encryptData($json) : $json;
        return [$plain, $blob];
    }

    /** Check a backup code; if valid, consume it (remove) and return the new blob. */
    function totp_consume_backup(string $storedBlob, string $code): array
    {
        $code = preg_replace('/\D/', '', $code);
        if ($code === '' || $storedBlob === '') return [false, $storedBlob];
        $json = function_exists('decryptData') ? (string) decryptData($storedBlob) : $storedBlob;
        $hashes = json_decode($json, true);
        if (!is_array($hashes)) return [false, $storedBlob];
        foreach ($hashes as $idx => $h) {
            if (is_string($h) && password_verify($code, $h)) {
                unset($hashes[$idx]);
                $newJson = json_encode(array_values($hashes));
                $newBlob = function_exists('encryptData') ? encryptData($newJson) : $newJson;
                return [true, $newBlob];
            }
        }
        return [false, $storedBlob];
    }
}
