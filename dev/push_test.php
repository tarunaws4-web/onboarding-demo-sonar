<?php
/**
 * Developer: tech-payload PG push tester.
 *  POST: application_id, dry_run('1'|'0'), payload_json(optional custom)
 *   - builds the same techPayload as ajax_admin/push_merchant_tech.php
 *   - dry_run=1  → returns the payload only (does NOT hit the PG)
 *   - dry_run=0  → encrypts + curls to the real PG, returns raw response
 *  Returns the request payload + raw PG response so the developer can inspect.
 */
define('DEV_JSON', 1);
require_once __DIR__ . '/_guard.php';
header('Content-Type: application/json');

$application_id = trim((string)($_POST['application_id'] ?? ''));
$dryRun         = (string)($_POST['dry_run'] ?? '1') === '1';
$customJson     = trim((string)($_POST['payload_json'] ?? ''));
$kind           = (string)($_POST['kind'] ?? 'tech');   /* 'tech' = merchant-create | 'auth' = registration-time push */
if (!in_array($kind, ['tech', 'auth'], true)) $kind = 'tech';

if ($application_id === '') { echo json_encode(['status' => 'error', 'message' => 'application_id required']); exit; }

/* envelope encryption — identical to push_merchant_tech.php */
function dev_encrypt_payload($payload)
{
    global $kmsClient, $KMS_KEY_ID;
    if (empty($payload) || !is_array($payload)) return '';
    $json = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $res  = $kmsClient->generateDataKey(['KeyId' => $KMS_KEY_ID, 'KeySpec' => 'AES_256']);
    $plainKey = $res['Plaintext']; $encKey = $res['CiphertextBlob'];
    $iv = random_bytes(12); $tag = '';
    $ct = openssl_encrypt($json, 'aes-256-gcm', $plainKey, OPENSSL_RAW_DATA, $iv, $tag);
    if ($ct === false) return '';
    return base64_encode(json_encode([
        'ciphertext' => base64_encode($ct), 'iv' => base64_encode($iv),
        'tag' => base64_encode($tag), 'key' => base64_encode($encKey),
    ]));
}

/* build the default payload from DB (same fields as the real push) */
$row = null;
if ($st = $mysqli->prepare("SELECT ba.businessname, ba.gstin, ba.fullname, ba.is_prepaid, mi.email, mi.phone, mi.password
                              FROM business_applications ba LEFT JOIN merchant_info mi ON mi.application_id = ba.id
                             WHERE ba.id = ? LIMIT 1")) {
    $st->bind_param('s', $application_id); $st->execute();
    $row = $st->get_result()->fetch_assoc(); $st->close();
}
if (!$row) { echo json_encode(['status' => 'error', 'message' => 'Application not found']); exit; }

$fullname  = trim((string)dev_decrypt($row['fullname'] ?? ''));
$parts     = preg_split('/\s+/', $fullname, 2);
$firstName = $parts[0] ?? '';
$lastName  = ($parts[1] ?? '') !== '' ? $parts[1] : $firstName;
$emailVal  = strtolower(trim((string)dev_decrypt($row['email'] ?? '')));
$phoneVal  = trim((string)dev_decrypt($row['phone'] ?? ''));
$passVal   = (string)dev_decrypt($row['password'] ?? '');

if ($kind === 'auth') {
    /* FIRST push — same as merchants/registration.php (application: merchant_auth) → IMONEYPG_CALLBACK_URL */
    $defaultPayload = [
        'email'       => $emailVal,
        'first_name'  => $firstName,
        'last_name'   => $lastName,
        'contact_no'  => $phoneVal,
        'password'    => $passVal,
        'user_type'   => 'merchant',
        'created_at'  => date('Y-m-d H:i:s'),
        'application' => 'merchant_auth',
    ];
} else {
    /* SECOND push — tech merchant-create (same as ajax_admin/push_merchant_tech.php) → IMONEYPG_MERCHANT_CREATE */
    $defaultPayload = [
        'emp_id'        => $application_id,
        'email'         => $emailVal,
        'first_name'    => $firstName,
        'last_name'     => $lastName,
        'contact_no'    => $phoneVal,
        'password'      => $passVal,
        'user_type'     => 'merchant',
        'business_name' => trim((string)dev_decrypt($row['businessname'] ?? '')),
        'mpin'          => '1234',
        'gst_no'        => trim((string)dev_decrypt($row['gstin'] ?? '')),
        'is_prepaid'    => ((int)($row['is_prepaid'] ?? 0) === 1),
        'service_slugs' => [9819, 7314],
    ];
}

/* custom payload override (developer full control) */
$payload = $defaultPayload;
if ($customJson !== '') {
    $parsed = json_decode($customJson, true);
    if (!is_array($parsed)) { echo json_encode(['status' => 'error', 'message' => 'Custom payload is not valid JSON']); exit; }
    $payload = $parsed;
}

/* ---- build the encrypted envelope + exact request body (shown in BOTH modes) ---- */
$enc = dev_encrypt_payload($payload);
if ($enc === '') { echo json_encode(['status' => 'error', 'message' => 'KMS encryption failed']); exit; }
$requestBody = json_encode(['encrypted_data' => $enc]);
$url = $kind === 'auth' ? ($_ENV['IMONEYPG_CALLBACK_URL'] ?? '') : ($_ENV['IMONEYPG_MERCHANT_CREATE'] ?? '');

/* ---- DRY RUN: show what WOULD be sent, never touch the PG ---- */
if ($dryRun) {
    echo json_encode([
        'status'         => 'success',
        'dry_run'        => true,
        'push_kind'      => $kind,
        'message'        => 'Dry run — payload + encrypted envelope built, nothing sent to PG.',
        'target_url'     => $url,
        'payload_plain'  => $payload,
        'encrypted_data' => $enc,
        'request_body_sent' => $requestBody,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    exit;
}

/* ---- LIVE: send ---- */
if ($url === '') { echo json_encode(['status' => 'error', 'message' => ($kind === 'auth' ? 'IMONEYPG_CALLBACK_URL' : 'IMONEYPG_MERCHANT_CREATE') . ' not configured']); exit; }

$started = microtime(true);
$ch = curl_init();
curl_setopt_array($ch, [
    CURLOPT_URL => $url, CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => $requestBody,
    CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json'],
    CURLOPT_TIMEOUT => 30, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_FOLLOWLOCATION => false,
]);
$body = curl_exec($ch);
$code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
$err  = curl_error($ch);
$took = round(microtime(true) - $started, 3);
curl_close($ch);
if ($body === false) $body = '';

$decoded = json_decode($body, true);
$pgStatus = (is_array($decoded) && strtolower((string)($decoded['status'] ?? '')) === 'success') ? 'success'
          : (($code >= 200 && $code < 300 && !$err) ? 'success' : 'error');

/* reflect on the application row (best-effort, non-fatal) — only for the tech merchant-create push */
if ($kind === 'tech')
try {
    $u = $mysqli->prepare("UPDATE business_applications SET merchant_on_pg = ?, merchant_on_pg_msg = ?, merchant_on_pg_response = ?, merchant_on_pg_at = NOW(), merchant_on_pg_by = ? WHERE id = ? LIMIT 1");
    if ($u) { $msg = substr((string)($decoded['message'] ?? ('HTTP ' . $code)), 0, 240); $u->bind_param('sssss', $pgStatus, $msg, $body, $DEV_ACTOR, $application_id); $u->execute(); $u->close(); }
} catch (\Throwable $e) {}

if (function_exists('createAuditLog')) {
    createAuditLog($mysqli, $application_id, $DEV_ACTOR, 'DEV_TECH_PUSH_TEST', 'business_applications', $application_id, '', json_encode(['http' => $code, 'pg_status' => $pgStatus, 'custom' => ($customJson !== '')]));
}

echo json_encode([
    'status'            => 'success',
    'dry_run'           => false,
    'push_kind'         => $kind,
    'pg_status'         => $pgStatus,
    'target_url'        => $url,
    'http_code'         => $code,
    'curl_error'        => $err,
    'took_sec'          => $took,
    'payload_plain'     => $payload,
    'encrypted_data'    => $enc,
    'request_body_sent' => $requestBody,
    'response_raw'      => $body,
    'response_decoded'  => ($decoded !== null ? $decoded : null),
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
