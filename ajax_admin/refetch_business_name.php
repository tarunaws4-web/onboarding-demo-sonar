<?php
/**
 * Refetch business name from the saved (encrypted) GST response.
 * merchants-list.php pe jahan businessname khaali hai wahan "refetch" button
 * isi ko hit karta hai. Koi naya API call nahi — gst_return_json me jo log
 * pehle save hua tha usi ko decrypt karke naam nikaalte hain.
 *
 * Har refetch audit_logs me record hota hai (kisne, kab, purana→naya).
 */

session_start();
header('Content-Type: application/json');

/* ── auth: logged-in staff only ── */
if (!isset($_SESSION['user']) || !is_array($_SESSION['user'])) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'message' => 'Not authorized']);
    exit;
}

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../auth/kms/kms_config.php';
require_once __DIR__ . '/../auth/kms/kms_helper.php';        // encryptData()
require_once __DIR__ . '/../audit/audit_helper.php';         // createAuditLog()

/* ── local KMS decrypt (same as view_gst_returns.php) ── */
if (!function_exists('gst_kms_decrypt')) {
    function gst_kms_decrypt($val) {
        if (empty($val) || !is_string($val)) return is_string($val) ? $val : '';
        global $kmsClient;
        $decoded = json_decode(base64_decode($val), true);
        if (!is_array($decoded) || !isset($decoded['key'], $decoded['ciphertext'], $decoded['iv'], $decoded['tag'])) return $val;
        try {
            $r = $kmsClient->decrypt(['CiphertextBlob' => base64_decode($decoded['key'])]);
            return openssl_decrypt(
                base64_decode($decoded['ciphertext']), 'aes-256-gcm', $r['Plaintext'],
                OPENSSL_RAW_DATA, base64_decode($decoded['iv']), base64_decode($decoded['tag'])
            ) ?: '';
        } catch (\Throwable $e) { return ''; }
    }
}

$application_id = trim((string)($_POST['application_id'] ?? ''));
$admin_email    = strtolower((string)($_SESSION['user']['email'] ?? 'unknown'));

if ($application_id === '') {
    echo json_encode(['ok' => false, 'message' => 'Application ID missing']);
    exit;
}

/* ── saved GST log fetch ── */
$stmt = $mysqli->prepare("SELECT gst_json FROM gst_return_json WHERE application_id = ? ORDER BY updated_at DESC LIMIT 1");
$stmt->bind_param('s', $application_id);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$row || empty($row['gst_json'])) {
    echo json_encode(['ok' => false, 'message' => 'No saved GST data found for this application']);
    exit;
}

$data = json_decode(gst_kms_decrypt($row['gst_json']), true);
if (!is_array($data)) {
    echo json_encode(['ok' => false, 'message' => 'Could not decode the saved GST data']);
    exit;
}

/* ── pick first non-empty name from every likely field ── */
$details = is_array($data['details'] ?? null) ? $data['details'] : [];
$candidates = [
    $details['trade_nam'] ?? '',
    $details['tradeNam']  ?? '',
    $details['lgnm']      ?? '',
    $data['name']         ?? '',
    $data['legal_name']   ?? '',
    $data['trade_name']   ?? '',
];
$businessname = '';
foreach ($candidates as $c) {
    $c = trim((string)$c);
    if ($c !== '' && strtoupper($c) !== 'NA') { $businessname = $c; break; }
}

if ($businessname === '') {
    echo json_encode(['ok' => false, 'message' => 'No usable name found in the GST data']);
    exit;
}

/* ── old value (for audit) ── */
$old_plain = '';
$s2 = $mysqli->prepare("SELECT businessname FROM business_applications WHERE id = ? LIMIT 1");
$s2->bind_param('s', $application_id);
$s2->execute();
if ($r2 = $s2->get_result()->fetch_assoc()) {
    $old_plain = gst_kms_decrypt((string)($r2['businessname'] ?? ''));
}
$s2->close();

/* ── save (encrypted) ── */
$enc = encryptData($businessname);
$up  = $mysqli->prepare("UPDATE business_applications SET businessname = ? WHERE id = ?");
$up->bind_param('ss', $enc, $application_id);
$ok = $up->execute();
$up->close();

if (!$ok) {
    echo json_encode(['ok' => false, 'message' => 'Database update failed']);
    exit;
}

/* ── audit log: who refetched, old → new ── */
@createAuditLog(
    $mysqli, $application_id, $admin_email,
    'BUSINESS_NAME_REFETCH', 'business_applications', 'businessname',
    $old_plain, $businessname
);

echo json_encode(['ok' => true, 'name' => $businessname, 'message' => 'Business name updated']);
