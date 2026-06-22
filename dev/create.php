<?php
/**
 * Developer: create a TEST merchant WITHOUT OTP.
 * POST: name, email, phone, password  → mirrors merchants/registration.php +
 *       index.php application creation, but no OTP and flagged is_test=1.
 */
define('DEV_JSON', 1);
require_once __DIR__ . '/_guard.php';
header('Content-Type: application/json');

$name     = trim((string)($_POST['name']     ?? ''));
$email    = strtolower(trim((string)($_POST['email'] ?? '')));
$phone    = trim((string)($_POST['phone']    ?? ''));
$password = (string)($_POST['password']      ?? '');

if ($name === '' || $email === '' || $phone === '' || $password === '') {
    echo json_encode(['status' => 'error', 'message' => 'name, email, phone and password are all required']); exit;
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    echo json_encode(['status' => 'error', 'message' => 'Invalid email']); exit;
}

$kmsKey    = $_ENV['AWS_KMS_KEY_ID'] ?? '';
$emailHash = hash_hmac('sha256', $email, $kmsKey);
$phoneHash = hash_hmac('sha256', $phone, $kmsKey);

/* duplicate check (same as registration) */
if ($dchk = $mysqli->prepare("SELECT merchant_id FROM merchant_info WHERE email_hash = ? OR phone_hash = ? LIMIT 1")) {
    $dchk->bind_param('ss', $emailHash, $phoneHash);
    $dchk->execute(); $dchk->store_result();
    if ($dchk->num_rows > 0) { $dchk->close(); echo json_encode(['status' => 'error', 'message' => 'A merchant with this email/phone already exists']); exit; }
    $dchk->close();
}

/* encrypt PII (KMS envelope) — same as registration */
$encName  = encryptData($name);
$encEmail = encryptData($email);
$encPhone = encryptData($phone);
$encPass  = encryptData($password);

/* 1) insert merchant_info */
$ins = $mysqli->prepare("INSERT INTO merchant_info(username,email,phone,password,email_hash,phone_hash) VALUES(?,?,?,?,?,?)");
if (!$ins) { echo json_encode(['status' => 'error', 'message' => 'DB prepare failed (merchant_info)']); exit; }
$ins->bind_param('ssssss', $encName, $encEmail, $encPhone, $encPass, $emailHash, $phoneHash);
if (!$ins->execute()) { echo json_encode(['status' => 'error', 'message' => 'merchant_info insert failed: ' . $ins->error]); exit; }
$merchantId = (int)$mysqli->insert_id;
$ins->close();

/* 2) generate unique application id */
$application_id = '';
do {
    $application_id = 'IMONEY' . str_pad((string)random_int(0, 99999), 5, '0', STR_PAD_LEFT);
    $c = $mysqli->prepare("SELECT id FROM business_applications WHERE id = ? LIMIT 1");
    $c->bind_param('s', $application_id); $c->execute();
    $exists = ($c->get_result()->num_rows > 0); $c->close();
} while ($exists);

/* 3) create application (flagged is_test). businessname/fullname encrypted from name so a PG push has data. */
$encBiz = encryptData($name);
$app = $mysqli->prepare("INSERT INTO business_applications (id, onboarding_step, status, businessname, fullname, is_test, created_at)
                         VALUES (?, 0, 'Not Completed', ?, ?, 1, NOW())");
if (!$app) { echo json_encode(['status' => 'error', 'message' => 'DB prepare failed (application)']); exit; }
$app->bind_param('sss', $application_id, $encBiz, $encBiz);
if (!$app->execute()) { echo json_encode(['status' => 'error', 'message' => 'application insert failed: ' . $app->error]); exit; }
$app->close();

/* 4) documents row */
@mysqli_query($mysqli, "INSERT INTO business_documents (application_id) VALUES ('" . $mysqli->real_escape_string($application_id) . "')");

/* 5) link merchant_info → application */
$lnk = $mysqli->prepare("UPDATE merchant_info SET application_id = ? WHERE merchant_id = ? LIMIT 1");
$lnk->bind_param('si', $application_id, $merchantId);
$lnk->execute(); $lnk->close();

/* audit */
if (function_exists('createAuditLog')) {
    createAuditLog($mysqli, $application_id, $DEV_ACTOR, 'DEV_TEST_MERCHANT_CREATED', 'business_applications', $application_id, '', json_encode(['merchant_id' => $merchantId, 'email' => $email]));
}

echo json_encode([
    'status'         => 'success',
    'message'        => 'Test merchant created (no OTP).',
    'application_id' => $application_id,
    'merchant_id'    => $merchantId,
    'inserted' => [
        'merchant_info' => [
            'merchant_id'    => $merchantId,
            'username'       => $name,        /* stored KMS-encrypted */
            'email'          => $email,       /* stored KMS-encrypted */
            'phone'          => $phone,       /* stored KMS-encrypted */
            'password'       => $password,    /* stored KMS-encrypted (reversible) */
            'email_hash'     => $emailHash,
            'phone_hash'     => $phoneHash,
            'application_id' => $application_id,
        ],
        'business_applications' => [
            'id'              => $application_id,
            'onboarding_step' => 0,
            'status'          => 'Not Completed',
            'businessname'    => $name,       /* stored KMS-encrypted */
            'fullname'        => $name,       /* stored KMS-encrypted */
            'is_test'         => 1,
        ],
        'business_documents' => ['application_id' => $application_id],
    ],
    'note' => 'All PII (username/email/phone/password/businessname) is stored AES-256-GCM KMS-encrypted in the DB; shown here in plain only for your verification.',
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
