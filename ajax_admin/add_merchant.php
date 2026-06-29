<?php
/**
 * ============================================================================
 *  Admin "Add Merchant" — create a merchant account manually, WITHOUT the
 *  email/phone OTP flow. Same encryption as the public registration
 *  (merchants/registration.php): username/email/phone/password are KMS-encrypted,
 *  with email_hash/phone_hash for lookup.
 *
 *  - Gated: admin role OR the grantable `act_add_merchant` permission.
 *  - NO OTP verification.
 *  - NO auto push-to-PG (that stays a separate manual action).
 *  - Audit-logged (who created which merchant).
 * ============================================================================ */

session_start();
header('Content-Type: application/json');
header('Cache-Control: no-store');

require_once __DIR__ . '/../db.php';
if (function_exists('mysqli_report')) @mysqli_report(MYSQLI_REPORT_OFF);
include __DIR__ . '/../auth/kms/kms_config.php';
include __DIR__ . '/../auth/kms/kms_helper.php';

/* kms_helper only defines encryptData(); add a guarded decryptData() for the
   business_applications duplicate scan (decrypt-and-compare). */
if (!function_exists('decryptData')) {
    function decryptData($data)
    {
        if (empty($data)) return '';
        if (!is_string($data)) return $data;
        global $kmsClient;
        $decoded = json_decode(base64_decode($data), true);
        if (!is_array($decoded) || !isset($decoded['key'])) return $data;
        try {
            $r = $kmsClient->decrypt(['CiphertextBlob' => base64_decode($decoded['key'])]);
            return openssl_decrypt(
                base64_decode($decoded['ciphertext']), 'aes-256-gcm', $r['Plaintext'],
                OPENSSL_RAW_DATA, base64_decode($decoded['iv']), base64_decode($decoded['tag'])
            ) ?: '';
        } catch (\Throwable $e) { return ''; }
    }
}
require_once __DIR__ . '/../lib/permissions_helper.php';
perm_ensure_schema();
require_once __DIR__ . '/../lib/settings_helper.php';
@require_once __DIR__ . '/../audit/audit_helper.php';

/* ── auth: staff session + (admin OR act_add_merchant) ── */
if (!isset($_SESSION['user']) || !is_array($_SESSION['user'])) {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']); exit;
}
/* master switch — admin can disable the whole tool from Settings */
if (!setting_is_on('enable_add_merchant')) {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => 'The Add Merchant tool is disabled in Settings.']); exit;
}
if (!is_admin_session() && !has_perm('act_add_merchant')) {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => "You don't have permission to add merchants."]); exit;
}

/* ── input ── */
$name     = trim((string)($_POST['name'] ?? ''));
$email    = strtolower(trim((string)($_POST['email'] ?? '')));
$phone    = trim((string)($_POST['phone'] ?? ''));
$password = (string)($_POST['password'] ?? '');
$reason   = trim((string)($_POST['reason'] ?? ''));

if ($name === '' || $email === '' || $phone === '' || $password === '') {
    echo json_encode(['status' => 'error', 'message' => 'All fields (name, email, phone, password) are required.']); exit;
}
/* REASON to onboard — required, stored encrypted */
if (mb_strlen($reason) < 3) {
    echo json_encode(['status' => 'error', 'message' => 'Please add a reason to onboard (min 3 characters).']); exit;
}
if (mb_strlen($reason) > 1000) $reason = mb_substr($reason, 0, 1000);
/* NAME — alphabets + spaces only, min 3 */
if (strlen($name) < 3 || !preg_match('/[a-zA-Z]/', $name) || preg_match('/[^a-zA-Z ]/', $name)) {
    echo json_encode(['status' => 'error', 'message' => 'Name must be 3+ characters, alphabets & spaces only.']); exit;
}
/* EMAIL */
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    echo json_encode(['status' => 'error', 'message' => 'Please enter a valid email address.']); exit;
}
/* PHONE — 10-digit Indian mobile (6–9 start) */
if (!preg_match('/^[6-9]\d{9}$/', $phone)) {
    echo json_encode(['status' => 'error', 'message' => 'Enter a valid 10-digit mobile number (starts 6–9).']); exit;
}
/* PASSWORD — 12+ with uppercase, number, special char; not common; not identity */
if (strlen($password) < 12
    || !preg_match('/[A-Z]/', $password)
    || !preg_match('/[0-9]/', $password)
    || !preg_match('/[!@#$%^&*(),.?":{}|<>]/', $password)) {
    echo json_encode(['status' => 'error', 'message' => 'Password needs 12+ chars incl. an uppercase letter, a number and a special character.']); exit;
}
$__common = ['password','passw0rd','pass1234','p@ssword','p@ssw0rd','qwerty','qwerty123','12345678','123456789','1234567890','admin123','welcome123','merchant','imoneypg','imoneypay','test1234','changeme','secret123'];
$__pl = strtolower($password);
foreach ($__common as $__c) { if ($__pl === $__c || (strlen($__c) >= 6 && strpos($__pl, $__c) !== false)) {
    echo json_encode(['status' => 'error', 'message' => 'Password is too common — choose a stronger one.']); exit;
} }
if (strpos($__pl, strtolower($name)) !== false || strpos($__pl, strtolower(explode('@', $email)[0])) !== false) {
    echo json_encode(['status' => 'error', 'message' => 'Password must not contain your name or email.']); exit;
}

/* ── hashes (same scheme as registration.php) ── */
$kmsId     = $_ENV['AWS_KMS_KEY_ID'] ?? '';
$emailHash = hash_hmac('sha256', $email, $kmsId);
$phoneHash = hash_hmac('sha256', $phone, $kmsId);

/* ── duplicate check #1: merchant_info (fast — via hashes) ── */
if ($st = $mysqli->prepare("SELECT merchant_id FROM merchant_info WHERE email_hash = ? OR phone_hash = ? LIMIT 1")) {
    $st->bind_param('ss', $emailHash, $phoneHash);
    $st->execute(); $st->store_result();
    if ($st->num_rows > 0) {
        $st->close();
        echo json_encode(['status' => 'error', 'message' => 'This email or phone is already registered.']); exit;
    }
    $st->close();
}

/* ── duplicate check #2: business_applications (onboarding form data).
   These columns are KMS-encrypted with no hash, so we decrypt-and-compare.
   Covers signatory-1, signatory-2 and business number. ── */
$phoneDigits = preg_replace('/\D/', '', $phone);
/* bounded scan (recent rows) — avoids hammering KMS / max_execution_time.
   merchant_info hash check above is the primary, reliable duplicate guard. */
if ($res = @mysqli_query($mysqli, "SELECT personalemail, number FROM business_applications ORDER BY id DESC LIMIT 150")) {
    while ($r = mysqli_fetch_assoc($res)) {
        if (!empty($r['personalemail']) && strtolower(trim((string)decryptData($r['personalemail']))) === $email) {
            mysqli_free_result($res);
            echo json_encode(['status' => 'error', 'message' => 'This email or phone is already registered.']); exit;
        }
        if (!empty($r['number']) && preg_replace('/\D/', '', (string)decryptData($r['number'])) === $phoneDigits) {
            mysqli_free_result($res);
            echo json_encode(['status' => 'error', 'message' => 'This email or phone is already registered.']); exit;
        }
    }
    mysqli_free_result($res);
}
/* dup #3: users (staff/admin) — small table, decrypt-scan by email */
if ($res = @mysqli_query($mysqli, "SELECT email FROM users")) {
    while ($r = mysqli_fetch_assoc($res)) {
        if (!empty($r['email']) && strtolower(trim((string)decryptData($r['email']))) === $email) {
            mysqli_free_result($res);
            echo json_encode(['status' => 'error', 'message' => 'This email or phone is already registered.']); exit;
        }
    }
    mysqli_free_result($res);
}

/* ── encrypt (KMS) ── */
$encName  = encryptData($name);
$encEmail = encryptData($email);
$encPhone = encryptData($phone);
$encPass  = encryptData($password);   /* reversible — same as public registration */

/* ── who is creating this merchant (shown in the "Created By" column) ── */
@mysqli_query($mysqli, "ALTER TABLE merchant_info ADD COLUMN created_by_name TEXT NULL");
@mysqli_query($mysqli, "ALTER TABLE merchant_info ADD COLUMN created_by_email TEXT NULL");
@mysqli_query($mysqli, "ALTER TABLE merchant_info ADD COLUMN onboard_reason TEXT NULL");
$staffName  = trim((string)($_SESSION['user']['username'] ?? ''));
$staffEmail = strtolower(trim((string)($_SESSION['user']['email'] ?? '')));
$encByName  = encryptData($staffName !== '' ? $staffName : 'Staff');
$encByEmail = encryptData($staffEmail !== '' ? $staffEmail : 'staff');
$encReason  = encryptData($reason);

/* ── insert ── */
$ins = $mysqli->prepare("INSERT INTO merchant_info(username,email,phone,password,email_hash,phone_hash,created_by_name,created_by_email,onboard_reason) VALUES(?,?,?,?,?,?,?,?,?)");
if (!$ins) { echo json_encode(['status' => 'error', 'message' => 'DB error: ' . $mysqli->error]); exit; }
$ins->bind_param('sssssssss', $encName, $encEmail, $encPhone, $encPass, $emailHash, $phoneHash, $encByName, $encByEmail, $encReason);
if (!$ins->execute()) {
    $err = $ins->error; $ins->close();
    echo json_encode(['status' => 'error', 'message' => 'Could not create merchant: ' . $err]); exit;
}
$newMerchantId = (int)$mysqli->insert_id;
$ins->close();

/* ── audit ── */
$by = strtolower((string)($_SESSION['user']['email'] ?? 'admin'));
if (function_exists('createAuditLog')) {
    try {
        createAuditLog($mysqli, 'MID_' . $newMerchantId, $by, 'MERCHANT_ADDED_MANUAL', 'merchant_info', 'merchant_id', '', $name . ' (' . $email . ')');
    } catch (\Throwable $e) { error_log('[add_merchant audit] ' . $e->getMessage()); }
}

echo json_encode(['status' => 'success', 'message' => 'Merchant added successfully.', 'merchant_id' => $newMerchantId]);
