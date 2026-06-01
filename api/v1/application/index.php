<?php

require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../../../auth/kms/kms_config.php';
require_once __DIR__ . '/../../../auth/kms/kms_helper.php';

session_start();





function sendJson(int $code, array $body): void
{
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function kmsDecrypt(string $data): string
{
    global $kmsClient;

    if (empty($data)) return '';

    $decoded = json_decode(base64_decode($data), true);

    if (!is_array($decoded) || !isset($decoded['key'], $decoded['ciphertext'], $decoded['iv'], $decoded['tag'])) {
        throw new \InvalidArgumentException('Invalid encrypted format');
    }

    $r = $kmsClient->decrypt([
        'CiphertextBlob' => base64_decode($decoded['key'])
    ]);

    $dec = openssl_decrypt(
        base64_decode($decoded['ciphertext']),
        'aes-256-gcm',
        $r['Plaintext'],
        OPENSSL_RAW_DATA,
        base64_decode($decoded['iv']),
        base64_decode($decoded['tag'])
    );

    if ($dec === false) throw new \RuntimeException('openssl_decrypt failed');

    return $dec;
}

/* ── only GET ── */
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendJson(405, ['status' => 'error', 'message' => 'Method Not Allowed']);
}

/* ============================================================
   1️⃣  AUTH — X-DATA-RETRIVE header → decrypt → AWS_KMS_ID match
============================================================ */
$encryptedToken = trim($_SERVER['HTTP_X_DATA_RETRIVE'] ?? '');

if (empty($encryptedToken)) {
    sendJson(401, ['status' => 'error', 'message' => 'X-DATA-RETRIVE header missing']);
}

try {
    $decryptedToken = kmsDecrypt($encryptedToken);
} catch (\Throwable $e) {
    error_log('[DEC-TO-PG] Token decrypt failed: ' . $e->getMessage());
    sendJson(401, ['status' => 'error', 'message' => 'failed to decrypt']);
}

$awsKmsId = $_ENV['AWS_KMS_KEY_ID'] ?? '';

if (empty($awsKmsId) || !hash_equals($awsKmsId, $decryptedToken)) {
    error_log('[DEC-TO-PG] Token mismatch');
    sendJson(401, ['status' => 'error', 'message' => 'Unauthorized']);
}

/* ============================================================
   2️⃣  APPLICATION ID
============================================================ */
$application_id = trim($_SERVER['HTTP_X_APPLICATION_ID'] ?? '');

if (empty($application_id) || !preg_match('/^[a-zA-Z0-9_\-]+$/', $application_id)) {
    sendJson(400, ['status' => 'error', 'message' => 'X-Application-ID missing or invalid']);
}

// first decrypt pg_merchant_id
$decapplication_id = kmsDecrypt($application_id);

/* ============================================================
   3️⃣  DB SE FETCH + DECRYPT + BHEJO
============================================================ */
$stmt = $mysqli->prepare("SELECT * FROM business_applications WHERE pg_merchant_id = ? OR id = ? LIMIT 1");
if (!$stmt) {
    sendJson(500, ['status' => 'error', 'message' => 'DB error']);
}
$stmt->bind_param("s", $decapplication_id);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$row) {
    sendJson(404, ['status' => 'error', 'message' => 'Application not found']);
}

$fieldsToSave = [
    'businessname', 'fullname', 'applicantname', 'entity',
    'gstin', 'pan', 'pannumber', 'aadhaarnumber',
    'personalemail', 'number', 'businessnumber', 'supportemail',
    'registeredbsuiness', 'operatingaddress',
    'accountname', 'accountnumber', 'ifsccode',
    'bankname', 'branchname', 'accounttype', 'url',
];

$data = ['application_id' => $application_id];

foreach ($fieldsToSave as $field) {
    $data[$field] = isset($row[$field]) ? kmsDecrypt($row[$field]) : '';
}

// ── PDF URL fetch from business_documents ──
$pdfStmt = $mysqli->prepare("SELECT app_file FROM business_documents WHERE application_id = ? LIMIT 1");
if ($pdfStmt) {
    $pdfStmt->bind_param("s", $application_id);
    $pdfStmt->execute();
    $pdfRow = $pdfStmt->get_result()->fetch_assoc();
    $pdfStmt->close();

    $pdfUrl = '';
    if ($pdfRow && !empty($pdfRow['app_file'])) {
        $pdfUrl = kmsDecrypt($pdfRow['app_file']);
    }

    $data['app_file'] = (stripos($pdfUrl, 'http') === 0) ? $pdfUrl : '';
}


sendJson(200, [
    'status'  => 'success',
    'payload' => $data
]);