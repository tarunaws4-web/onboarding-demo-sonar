<?php
/**
 * ============================================================================
 *  Developer tools — shared guard + includes.
 *
 *  Access: logged-in staff who are admin OR have the 'view_developer'
 *  permission (assignable from the Admin list). Everything here is for
 *  TESTING ONLY and touches a separate is_test flag so it can never
 *  delete real merchants.
 *
 *  For AJAX endpoints define DEV_JSON before including this file.
 * ============================================================================ */

if (session_status() === PHP_SESSION_NONE) session_start();
date_default_timezone_set('Asia/Kolkata');

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../auth/kms/kms_config.php';
if (!function_exists('encryptData')) { require_once __DIR__ . '/../auth/kms/kms_helper.php'; }
require_once __DIR__ . '/../lib/permissions_helper.php';
require_once __DIR__ . '/../audit/audit_helper.php';
perm_ensure_schema();

/* ---- gate ---- */
$__devOk = isset($_SESSION['user']) && is_array($_SESSION['user'])
    && (is_admin_session() || has_perm('view_developer'));

if (!$__devOk) {
    if (defined('DEV_JSON')) {
        header('Content-Type: application/json');
        http_response_code(403);
        echo json_encode(['status' => 'error', 'message' => 'No access to Developer tools.']);
    } else {
        /* not logged-in OR logged-in staff without the view_developer permission → send to merchants list */
        header('Location: ../merchants-list.php');
    }
    exit;
}

$DEV_ACTOR = strtolower(trim((string)($_SESSION['user']['email'] ?? 'unknown')));

/* ---- one-time: is_test flag on business_applications (marks dev-created rows) ---- */
if (empty($_SESSION['__dev_schema_ok'])) {
    try { @mysqli_query($mysqli, "ALTER TABLE business_applications ADD COLUMN is_test TINYINT(1) NOT NULL DEFAULT 0"); }
    catch (\Throwable $e) { /* already exists */ }
    $_SESSION['__dev_schema_ok'] = 1;
}

/* ---- KMS-aware decrypt (returns input as-is if not an envelope) ---- */
if (!function_exists('dev_decrypt')) {
    function dev_decrypt($val): string
    {
        if (!is_string($val) || $val === '') return (string)$val;
        global $kmsClient;
        $raw = base64_decode($val, true);
        if ($raw === false || ($raw[0] ?? '') !== '{') return $val;
        $d = json_decode($raw, true);
        if (!is_array($d) || !isset($d['key'], $d['ciphertext'], $d['iv'], $d['tag'])) return $val;
        if (!$kmsClient) return '';
        try {
            $r = $kmsClient->decrypt(['CiphertextBlob' => base64_decode($d['key'])]);
            $out = openssl_decrypt(base64_decode($d['ciphertext']), 'aes-256-gcm',
                $r['Plaintext'], OPENSSL_RAW_DATA, base64_decode($d['iv']), base64_decode($d['tag']));
            return $out === false ? '' : $out;
        } catch (\Throwable $e) { return ''; }
    }
}
