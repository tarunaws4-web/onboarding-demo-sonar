<?php
/**
 * ============================================================================
 *  Channel partner → add a sub-merchant (no-OTP), from their own dashboard.
 *  Same flow as the admin "Add Merchant" but:
 *    - Auth: a MERCHANT session that is a channel (is_channel=1) AND has been
 *      allowed by admin (cp_submerchant_allowed=1).
 *    - The new merchant is auto-linked as a SUB-MERCHANT of this channel
 *      (parent_channel_id / parent_channel_code), exactly like sub-merchant
 *      onboarding via the invite link.
 *    - created_by = the channel partner; onboard_reason stored encrypted.
 *  NOT pushed to PG. Audit-logged.
 * ============================================================================ */

session_start();
header('Content-Type: application/json');
header('Cache-Control: no-store');

require_once __DIR__ . '/../db.php';
if (function_exists('mysqli_report')) @mysqli_report(MYSQLI_REPORT_OFF);
include __DIR__ . '/../auth/kms/kms_config.php';
include __DIR__ . '/../auth/kms/kms_helper.php';
require_once __DIR__ . '/../lib/channel_helper.php';
chc_ensure_schema($mysqli);
require_once __DIR__ . '/../lib/settings_helper.php';
@require_once __DIR__ . '/../audit/audit_helper.php';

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

/* ── auth: channel-partner merchant session, admin-allowed ── */
if (empty($_SESSION['merchant_info']) || empty($_SESSION['merchant_info']['merchant_id'])) {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']); exit;
}
/* master switch — admin can disable channel-partner add-merchant globally */
if (!function_exists('setting_is_on') || !setting_is_on('cp_allow_add_submerchant')) {
    echo json_encode(['status' => 'error', 'message' => 'Adding sub-merchants is currently disabled.']); exit;
}
$callerMid = (int) $_SESSION['merchant_info']['merchant_id'];
$me = chc_fetch_merchant_row($mysqli, $callerMid);
if (!$me || (int)($me['is_channel'] ?? 0) !== 1) {
    echo json_encode(['status' => 'error', 'message' => 'Only channel partners can add sub-merchants.']); exit;
}
@mysqli_query($mysqli, "ALTER TABLE merchant_info ADD COLUMN cp_submerchant_allowed TINYINT(1) NOT NULL DEFAULT 0");
if ((int)($me['cp_submerchant_allowed'] ?? 0) !== 1) {
    echo json_encode(['status' => 'error', 'message' => 'Sub-merchant creation is not enabled for your account. Contact the admin.']); exit;
}
$channelCode = trim((string)($me['channel_code'] ?? ''));
if ($channelCode === '') { echo json_encode(['status' => 'error', 'message' => 'Your channel code is missing.']); exit; }

/* ── input + validation (same rules as admin Add Merchant) ── */
$name     = trim((string)($_POST['name'] ?? ''));
$email    = strtolower(trim((string)($_POST['email'] ?? '')));
$phone    = trim((string)($_POST['phone'] ?? ''));
$password = (string)($_POST['password'] ?? '');
$reason   = trim((string)($_POST['reason'] ?? ''));

if ($name === '' || $email === '' || $phone === '' || $password === '') { echo json_encode(['status' => 'error', 'message' => 'All fields are required.']); exit; }
if (strlen($name) < 3 || !preg_match('/[a-zA-Z]/', $name) || preg_match('/[^a-zA-Z ]/', $name)) { echo json_encode(['status' => 'error', 'message' => 'Name must be 3+ characters, alphabets & spaces only.']); exit; }
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { echo json_encode(['status' => 'error', 'message' => 'Please enter a valid email address.']); exit; }
if (!preg_match('/^[6-9]\d{9}$/', $phone)) { echo json_encode(['status' => 'error', 'message' => 'Enter a valid 10-digit mobile number (starts 6–9).']); exit; }
if (strlen($password) < 12 || !preg_match('/[A-Z]/', $password) || !preg_match('/[0-9]/', $password) || !preg_match('/[!@#$%^&*(),.?":{}|<>]/', $password)) { echo json_encode(['status' => 'error', 'message' => 'Password needs 12+ chars incl. an uppercase letter, a number and a special character.']); exit; }
if (mb_strlen($reason) < 3) { echo json_encode(['status' => 'error', 'message' => 'Please add a reason to onboard.']); exit; }
if (mb_strlen($reason) > 1000) $reason = mb_substr($reason, 0, 1000);

$kmsId     = $_ENV['AWS_KMS_KEY_ID'] ?? '';
$emailHash = hash_hmac('sha256', $email, $kmsId);
$phoneHash = hash_hmac('sha256', $phone, $kmsId);

/* dup #1: merchant_info */
if ($st = $mysqli->prepare("SELECT merchant_id FROM merchant_info WHERE email_hash = ? OR phone_hash = ? LIMIT 1")) {
    $st->bind_param('ss', $emailHash, $phoneHash); $st->execute(); $st->store_result();
    if ($st->num_rows > 0) { $st->close(); echo json_encode(['status' => 'error', 'message' => 'This email or phone already exists (merchant account).']); exit; }
    $st->close();
}
/* dup #2: business_applications (decrypt-compare) */
$phoneDigits = preg_replace('/\D/', '', $phone);
if ($res = @mysqli_query($mysqli, "SELECT personalemail, personalemailadn, number, numberadn, businessnumber FROM business_applications")) {
    while ($r = mysqli_fetch_assoc($res)) {
        foreach (['personalemail', 'personalemailadn'] as $ec) { if (!empty($r[$ec]) && strtolower(trim((string)decryptData($r[$ec]))) === $email) { mysqli_free_result($res); echo json_encode(['status' => 'error', 'message' => 'This email already exists in an application.']); exit; } }
        foreach (['number', 'numberadn', 'businessnumber'] as $pc) { if (!empty($r[$pc]) && preg_replace('/\D/', '', (string)decryptData($r[$pc])) === $phoneDigits) { mysqli_free_result($res); echo json_encode(['status' => 'error', 'message' => 'This phone number already exists in an application.']); exit; } }
    }
    mysqli_free_result($res);
}

/* created-by = the channel partner */
$cpName  = trim((string)decryptData((string)($me['username'] ?? ''))) ?: ($me['channel_display_name'] ?? 'Channel Partner');
$cpEmail = strtolower(trim((string)decryptData((string)($me['email'] ?? ''))));

@mysqli_query($mysqli, "ALTER TABLE merchant_info ADD COLUMN created_by_name TEXT NULL");
@mysqli_query($mysqli, "ALTER TABLE merchant_info ADD COLUMN created_by_email TEXT NULL");
@mysqli_query($mysqli, "ALTER TABLE merchant_info ADD COLUMN onboard_reason TEXT NULL");

$encName  = encryptData($name);
$encEmail = encryptData($email);
$encPhone = encryptData($phone);
$encPass  = encryptData($password);
$encByNm  = encryptData($cpName !== '' ? $cpName : 'Channel Partner');
$encByEm  = encryptData($cpEmail !== '' ? $cpEmail : 'channel');
$encReason = encryptData($reason);

$ins = $mysqli->prepare("INSERT INTO merchant_info(username,email,phone,password,email_hash,phone_hash,created_by_name,created_by_email,onboard_reason) VALUES(?,?,?,?,?,?,?,?,?)");
if (!$ins) { echo json_encode(['status' => 'error', 'message' => 'DB error: ' . $mysqli->error]); exit; }
$ins->bind_param('sssssssss', $encName, $encEmail, $encPhone, $encPass, $emailHash, $phoneHash, $encByNm, $encByEm, $encReason);
if (!$ins->execute()) { $e = $ins->error; $ins->close(); echo json_encode(['status' => 'error', 'message' => 'Could not create merchant: ' . $e]); exit; }
$newMid = (int)$mysqli->insert_id;
$ins->close();

/* link as sub-merchant of THIS channel */
$lookup = chc_lookup($mysqli, $channelCode);
$linkMsg = '';
if (!empty($lookup['ok'])) {
    $lr = chc_link_at_register($mysqli, $newMid, (int)$lookup['channel_id'], $channelCode, ($cpEmail ?: ('mid:' . $callerMid)));
    $linkMsg = $lr['message'] ?? '';
}

if (function_exists('createAuditLog')) {
    try { createAuditLog($mysqli, 'MID_' . $newMid, ($cpEmail ?: ('channel:' . $callerMid)), 'SUBMERCHANT_ADDED_BY_CHANNEL', 'merchant_info', 'merchant_id', '', $name . ' (' . $email . ') under ' . $channelCode); } catch (\Throwable $e) {}
}

echo json_encode(['status' => 'success', 'message' => 'Sub-merchant added successfully.', 'merchant_id' => $newMid, 'channel_code' => $channelCode, 'link' => $linkMsg]);
