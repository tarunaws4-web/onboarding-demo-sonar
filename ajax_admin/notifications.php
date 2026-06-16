<?php
/**
 * ============================================================================
 *  Top-bar notification feed (admin/staff).
 *  Returns the same "things needing attention" the dashboard Action Queue
 *  shows: PEP flagged, KYC pending, Bank pending, PG push failed, In Review,
 *  plus today's new signups. Used by the bell dropdown in sidebar-header.php.
 * ============================================================================ */

session_start();
header('Content-Type: application/json');
header('Cache-Control: no-store');
ini_set('display_errors', '0');

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../auth/kms/kms_config.php';

if (empty($_SESSION['user']) || !is_array($_SESSION['user'])) {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']); exit;
}

/* tolerant decrypt (handles plain OR KMS envelope) */
$dec = function ($v) {
    if ($v === null || $v === '') return '';
    if (!is_string($v)) return (string)$v;
    $d = json_decode(base64_decode($v), true);
    if (is_array($d) && isset($d['key'])) {
        global $kmsClient;
        try {
            $r = $kmsClient->decrypt(['CiphertextBlob' => base64_decode($d['key'])]);
            $out = openssl_decrypt(base64_decode($d['ciphertext']), 'aes-256-gcm', $r['Plaintext'],
                OPENSSL_RAW_DATA, base64_decode($d['iv']), base64_decode($d['tag']));
            return $out !== false ? $out : '';
        } catch (\Throwable $e) { return ''; }
    }
    return $v;
};

$pep = $kyc = $bank = 0;
$r = mysqli_query($mysqli, "SELECT kycverification, bankverification, merchant_pep_flag, merchant_pep_flag_adn
                            FROM business_applications WHERE merchant_trash='n'");
if ($r) while ($row = mysqli_fetch_assoc($r)) {
    $k = strtolower(trim($dec($row['kycverification'] ?? '')));
    $b = strtolower(trim($dec($row['bankverification'] ?? '')));
    $a = strtolower(trim($dec($row['merchant_pep_flag'] ?? '')));
    $c = strtolower(trim($dec($row['merchant_pep_flag_adn'] ?? '')));
    if ($k === 'in review' || $k === 'pending') $kyc++;
    if ($b === 'in review' || $b === 'pending') $bank++;
    if (in_array($a, ['flagged','under_review'], true) || in_array($c, ['flagged','under_review'], true)) $pep++;
}

/* plain-text status / PG columns — cheap COUNT queries */
$countOf = function ($where) use ($mysqli) {
    $r = mysqli_query($mysqli, "SELECT COUNT(*) c FROM business_applications WHERE merchant_trash='n' AND $where");
    return $r ? (int) mysqli_fetch_assoc($r)['c'] : 0;
};
$inReview = $countOf("LOWER(status) IN ('in review','pending')");
$newToday = $countOf("DATE(created_at) = CURDATE()");

/* PG push failed lives on merchant_info (same source as dashboard pg_failed KPI) */
$r = mysqli_query($mysqli, "SELECT COUNT(*) c FROM merchant_info WHERE LOWER(TRIM(merchant_create_pg))='error'");
$pgFailed = $r ? (int) mysqli_fetch_assoc($r)['c'] : 0;

$items = [];
$add = function ($cond, $icon, $tone, $label, $sub, $url, $count) use (&$items) {
    if ($cond) $items[] = compact('icon','tone','label','sub','url','count');
};
$add($pep > 0,      'bx-shield-quarter', 'rd', 'PEP flagged / under review', 'Compliance needs review', 'verification.php',  $pep);
$add($inReview > 0, 'bx-time-five',      'am', 'Applications in review',      'Awaiting your decision',  'merchants-list.php', $inReview);
$add($kyc > 0,      'bx-user-check',     'bl', 'KYC pending',                 'Signatory KYC not done',  'merchants-list.php', $kyc);
$add($bank > 0,     'bx-credit-card',    'bl', 'Bank verification pending',   'Penny-drop / cheque',     'merchants-list.php', $bank);
$add($pgFailed > 0, 'bx-cloud-upload',   'rd', 'PG push failed',              'Retry from merchant list','merchants-list.php', $pgFailed);
$add($newToday > 0, 'bx-user-plus',      'gr', 'New signups today',          'Fresh applications',      'merchants-list.php', $newToday);

$total = $pep + $inReview + $kyc + $bank + $pgFailed; /* "needs attention" total (excl. new signups) */

echo json_encode(['status' => 'success', 'total' => $total, 'items' => $items], JSON_UNESCAPED_UNICODE);
