<?php
/**
 * ============================================================================
 *  Additional Documents — staff requests extra docs from a merchant.
 *
 *  Fully dynamic: 1 row per requested document (title + optional note).
 *  File itself lives on S3 (AES256); DB row stores only metadata + the
 *  KMS-encrypted S3 URL. Scales to lakhs of rows — rows exist only when
 *  a document is actually requested.
 *
 *  Table: merchant_extra_docs
 *    id, application_id, title, instructions, status, file_url(enc),
 *    requested_by, requested_at, uploaded_at, reviewed_by, reviewed_at,
 *    review_note
 *  status: pending | uploaded | accepted | rejected
 * ============================================================================ */

if (!function_exists('xd_ensure_schema')) {

    function xd_ensure_schema(mysqli $mysqli): void
    {
        if (!empty($_SESSION['__xd_schema_ok'])) return;
        @mysqli_query($mysqli, "
            CREATE TABLE IF NOT EXISTS merchant_extra_docs (
                id            INT AUTO_INCREMENT PRIMARY KEY,
                application_id VARCHAR(64) NOT NULL,
                title         VARCHAR(190) NOT NULL,
                instructions  TEXT NULL,
                status        VARCHAR(20) NOT NULL DEFAULT 'pending',
                file_url      TEXT NULL,
                requested_by  VARCHAR(190) NULL,
                requested_at  DATETIME NULL,
                uploaded_at   DATETIME NULL,
                reviewed_by   VARCHAR(190) NULL,
                reviewed_at   DATETIME NULL,
                review_note   TEXT NULL,
                INDEX idx_xd_app (application_id),
                INDEX idx_xd_status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        $_SESSION['__xd_schema_ok'] = 1;
    }

    /* KMS decrypt (envelope) — returns input as-is if not an envelope */
    function xd_decrypt($val): string
    {
        if ($val === null || $val === '' || !is_string($val)) return (string)$val;
        $kms = $GLOBALS['kmsClient'] ?? null;
        $raw = base64_decode($val, true);
        if ($raw === false || $raw === '' || $raw[0] !== '{') return $val;
        $d = json_decode($raw, true);
        if (!is_array($d) || !isset($d['key'], $d['ciphertext'], $d['iv'], $d['tag'])) return $val;
        if (!$kms) return '';
        try {
            $r = $kms->decrypt(['CiphertextBlob' => base64_decode($d['key'])]);
            $dec = openssl_decrypt(base64_decode($d['ciphertext']), 'aes-256-gcm',
                $r['Plaintext'], OPENSSL_RAW_DATA, base64_decode($d['iv']), base64_decode($d['tag']));
            return $dec !== false ? $dec : '';
        } catch (\Throwable $e) { return ''; }
    }

    /* list all extra-doc rows for an application (decrypted file_url) */
    function xd_list(mysqli $mysqli, string $appId): array
    {
        xd_ensure_schema($mysqli);
        $out = [];
        $st = $mysqli->prepare("SELECT * FROM merchant_extra_docs WHERE application_id = ? ORDER BY id DESC");
        if (!$st) return $out;
        $st->bind_param("s", $appId);
        $st->execute();
        $res = $st->get_result();
        while ($r = $res->fetch_assoc()) {
            $r['file_url'] = $r['file_url'] ? xd_decrypt($r['file_url']) : '';
            $out[] = $r;
        }
        $st->close();
        return $out;
    }

    /* count pending+uploaded (open) requests for a merchant banner */
    function xd_open_count(mysqli $mysqli, string $appId): int
    {
        xd_ensure_schema($mysqli);
        $n = 0;
        $st = $mysqli->prepare("SELECT COUNT(*) FROM merchant_extra_docs WHERE application_id = ? AND status IN ('pending','rejected')");
        if ($st) { $st->bind_param("s", $appId); $st->execute(); $st->bind_result($n); $st->fetch(); $st->close(); }
        return (int)$n;
    }
}
