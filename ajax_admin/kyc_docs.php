<?php
/**
 * ============================================================================
 *  KYC docs panel — merchants-list.php ke "Digio S1/S2" dots pe click.
 *
 *  POST: id = business_applications.id
 *
 *  Returns: har signatory ke Aadhaar / PAN / KYC-report files ke presigned
 *  preview URLs + KYC info, aur Digio-revalidate history (kisne, kab, kitni baar).
 *
 *  Auth: logged-in staff (admin ya act_push_merchant — jaise Digio button).
 * ============================================================================ */

session_start();
date_default_timezone_set('Asia/Kolkata');
header('Content-Type: application/json');
header('Cache-Control: no-store');

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../auth/kms/kms_config.php';
require_once __DIR__ . '/../auth/aws_config.php';
require_once __DIR__ . '/../lib/permissions_helper.php';
@perm_ensure_schema();

use Aws\S3\S3Client;

/* ── auth ── */
if (!isset($_SESSION['user']) || !is_array($_SESSION['user'])) {
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit;
}
$__isAdmin = function_exists('is_admin_session') ? is_admin_session() : false;
if (!$__isAdmin && !has_perm('act_push_merchant')) {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => 'Not allowed']);
    exit;
}

/* ── input ── */
$id = trim((string)($_POST['id'] ?? ''));
if ($id === '' || !preg_match('/^[A-Za-z0-9_\-]+$/', $id)) {
    echo json_encode(['status' => 'error', 'message' => 'Application id missing or invalid']);
    exit;
}

/* ── KMS decrypt ── */
function decryptData($data)
{
    if (empty($data)) return $data;
    global $kmsClient;
    try {
        $decoded = json_decode(base64_decode($data), true);
        if (is_array($decoded) && isset($decoded['key'])) {
            $r   = $kmsClient->decrypt(['CiphertextBlob' => base64_decode($decoded['key'])]);
            $out = openssl_decrypt(
                base64_decode($decoded['ciphertext']), 'aes-256-gcm', $r['Plaintext'],
                OPENSSL_RAW_DATA, base64_decode($decoded['iv']), base64_decode($decoded['tag'])
            );
            if ($out !== false) return $out;
        }
    } catch (\Throwable $e) { error_log('[kyc_docs decrypt] ' . $e->getMessage()); }
    return $data;
}

/* ── S3 key/url → presigned preview url (+ guessed type) ── */
function fileMeta($enc)
{
    if (!$enc) return null;
    $key = decryptData($enc);
    if (!$key) return null;

    $url = '';
    if (strpos($key, 'http') === 0) {
        $url = $key;                             /* legacy plain url */
        $path = parse_url($key, PHP_URL_PATH) ?: $key;
    } else {
        global $s3, $bucket;
        try {
            $cmd = $s3->getCommand('GetObject', ['Bucket' => $bucket, 'Key' => $key]);
            $url = (string) $s3->createPresignedRequest($cmd, '+15 minutes')->getUri();
        } catch (\Throwable $e) { return null; }
        $path = $key;
    }
    $ext  = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    $type = in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true) ? 'image'
          : ($ext === 'pdf' ? 'pdf' : 'other');
    return ['url' => $url, 'type' => $type, 'ext' => $ext];
}

/* ── load docs + app ── */
$app = null;
if ($q = $mysqli->prepare("SELECT * FROM business_applications WHERE id = ? LIMIT 1")) {
    $q->bind_param("s", $id); $q->execute();
    $app = $q->get_result()->fetch_assoc(); $q->close();
}
if (!$app) { echo json_encode(['status' => 'error', 'message' => 'Application not found']); exit; }

$doc = [];
if ($d = $mysqli->prepare("SELECT * FROM business_documents WHERE application_id = ? LIMIT 1")) {
    $d->bind_param("s", $id); $d->execute();
    $doc = $d->get_result()->fetch_assoc() ?: []; $d->close();
}

/* ── per-signatory blocks ── */
$signatories = [
    [
        'sig'        => 1,
        'name'       => decryptData($app['fullname'] ?? ''),
        'dob'        => decryptData($app['dob_auth1'] ?? ''),
        'kyc_status' => decryptData($app['kyc_status_auth1'] ?? ''),
        'files' => [
            'aadhaar'    => fileMeta($doc['aadhaarfile']     ?? ''),
            'pan'        => fileMeta($doc['personalpanfile'] ?? ''),
            'kyc_report' => fileMeta($doc['kyc_report_1']    ?? ''),
        ],
    ],
    [
        'sig'        => 2,
        'name'       => decryptData($app['fullnameadn'] ?? ''),
        'dob'        => decryptData($app['dob_auth2'] ?? ''),
        'kyc_status' => decryptData($app['kyc_status_auth2'] ?? ''),
        'files' => [
            'aadhaar'    => fileMeta($doc['aadhaaradnfile']     ?? ''),
            'pan'        => fileMeta($doc['personalpanadnfile'] ?? ''),
            'kyc_report' => fileMeta($doc['kyc_report_2']       ?? ''),
        ],
    ],
];

/* ── Digio revalidate history (audit_logs) ── */
$history = ['count' => 0, 'items' => []];
if ($cq = $mysqli->prepare("SELECT COUNT(*) FROM audit_logs WHERE application_id = ? AND action_type = 'DIGIO_REVALIDATE'")) {
    $cq->bind_param("s", $id); $cq->execute();
    $cq->bind_result($cnt); $cq->fetch(); $cq->close();
    $history['count'] = (int)$cnt;
}
if ($lq = $mysqli->prepare("SELECT admin_email, new_value, created_at FROM audit_logs
                            WHERE application_id = ? AND action_type = 'DIGIO_REVALIDATE'
                            ORDER BY created_at DESC, id DESC LIMIT 20")) {
    $lq->bind_param("s", $id); $lq->execute();
    $res = $lq->get_result();
    while ($r = $res->fetch_assoc()) {
        $history['items'][] = [
            'by'     => strtolower(trim((string)decryptData($r['admin_email'] ?? ''))),
            'at'     => (string)($r['created_at'] ?? ''),
            'detail' => (string)($r['new_value'] ?? ''),
        ];
    }
    $lq->close();
}

echo json_encode([
    'status'         => 'success',
    'application_id' => $id,
    'signatories'    => $signatories,
    'history'        => $history,
]);
