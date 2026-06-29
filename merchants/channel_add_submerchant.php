<?php
/**
 * Channel partner → add a sub-merchant (no-OTP), from their dashboard.
 * Auth: channel merchant session (is_channel=1) + admin-allowed (cp_submerchant_allowed=1)
 *       + global setting cp_allow_add_submerchant ON. New merchant linked as sub-merchant.
 */
session_start();
header('Content-Type: application/json');
header('Cache-Control: no-store');

function cam_out($arr) { echo json_encode($arr); exit; }

try {
    require_once __DIR__ . '/../db.php';
    if (function_exists('mysqli_report')) { @mysqli_report(MYSQLI_REPORT_OFF); }
    require_once __DIR__ . '/../auth/kms/kms_config.php';
    require_once __DIR__ . '/../auth/kms/kms_helper.php';
    require_once __DIR__ . '/../lib/channel_helper.php';
    require_once __DIR__ . '/../lib/settings_helper.php';
    @require_once __DIR__ . '/../audit/audit_helper.php';

    if (!function_exists('decryptData')) {
        function decryptData($data)
        {
            if (empty($data) || !is_string($data)) return is_string($data) ? $data : '';
            global $kmsClient;
            $decoded = json_decode(base64_decode($data), true);
            if (!is_array($decoded) || !isset($decoded['key'])) return $data;
            try {
                $r = $kmsClient->decrypt(['CiphertextBlob' => base64_decode($decoded['key'])]);
                return openssl_decrypt(base64_decode($decoded['ciphertext']), 'aes-256-gcm', $r['Plaintext'], OPENSSL_RAW_DATA, base64_decode($decoded['iv']), base64_decode($decoded['tag'])) ?: '';
            } catch (\Throwable $e) { return ''; }
        }
    }

    chc_ensure_schema($mysqli);

    /* auth */
    if (empty($_SESSION['merchant_info']) || empty($_SESSION['merchant_info']['merchant_id'])) cam_out(['status' => 'error', 'message' => 'Unauthorized']);
    if (!function_exists('setting_is_on') || !setting_is_on('cp_allow_add_submerchant')) cam_out(['status' => 'error', 'message' => 'Adding sub-merchants is currently disabled.']);

    $callerMid = (int) $_SESSION['merchant_info']['merchant_id'];
    $me = chc_fetch_merchant_row($mysqli, $callerMid);
    if (!$me || (int) ($me['is_channel'] ?? 0) !== 1) cam_out(['status' => 'error', 'message' => 'Only channel partners can add sub-merchants.']);

    @mysqli_query($mysqli, "ALTER TABLE merchant_info ADD COLUMN cp_submerchant_allowed TINYINT(1) NOT NULL DEFAULT 0");
    @mysqli_query($mysqli, "ALTER TABLE merchant_info ADD COLUMN created_by_name TEXT NULL");
    @mysqli_query($mysqli, "ALTER TABLE merchant_info ADD COLUMN created_by_email TEXT NULL");
    @mysqli_query($mysqli, "ALTER TABLE merchant_info ADD COLUMN onboard_reason TEXT NULL");

    if ((int) ($me['cp_submerchant_allowed'] ?? 0) !== 1) cam_out(['status' => 'error', 'message' => 'Sub-merchant creation is not enabled for your account. Contact the admin.']);

    $channelCode = trim((string) ($me['channel_code'] ?? ''));
    if ($channelCode === '') cam_out(['status' => 'error', 'message' => 'Your channel code is missing.']);

    /* input + validation */
    $name     = trim((string) ($_POST['name'] ?? ''));
    $email    = strtolower(trim((string) ($_POST['email'] ?? '')));
    $phone    = trim((string) ($_POST['phone'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $reason   = trim((string) ($_POST['reason'] ?? ''));

    if ($name === '' || $email === '' || $phone === '' || $password === '') cam_out(['status' => 'error', 'message' => 'All fields are required.']);
    if (strlen($name) < 3 || !preg_match('/[a-zA-Z]/', $name) || preg_match('/[^a-zA-Z ]/', $name)) cam_out(['status' => 'error', 'message' => 'Name must be 3+ characters, alphabets & spaces only.']);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) cam_out(['status' => 'error', 'message' => 'Please enter a valid email address.']);
    if (!preg_match('/^[6-9]\d{9}$/', $phone)) cam_out(['status' => 'error', 'message' => 'Enter a valid 10-digit mobile number (starts 6-9).']);
    if (strlen($password) < 12 || !preg_match('/[A-Z]/', $password) || !preg_match('/[0-9]/', $password) || !preg_match('/[!@#$%^&*(),.?":{}|<>]/', $password)) cam_out(['status' => 'error', 'message' => 'Password needs 12+ chars incl. an uppercase letter, a number and a special character.']);
    if (mb_strlen($reason) < 3) cam_out(['status' => 'error', 'message' => 'Please add a reason to onboard.']);
    if (mb_strlen($reason) > 1000) $reason = mb_substr($reason, 0, 1000);

    $kmsId     = $_ENV['AWS_KMS_KEY_ID'] ?? '';
    $emailHash = hash_hmac('sha256', $email, $kmsId);
    $phoneHash = hash_hmac('sha256', $phone, $kmsId);

    /* dup #1: merchant_info */
    if ($st = $mysqli->prepare("SELECT merchant_id FROM merchant_info WHERE email_hash = ? OR phone_hash = ? LIMIT 1")) {
        $st->bind_param('ss', $emailHash, $phoneHash);
        $st->execute();
        $st->store_result();
        $dup = $st->num_rows > 0;
        $st->close();
        if ($dup) cam_out(['status' => 'error', 'message' => 'This email or phone already exists (merchant account).']);
    }
    /* dup #2: business_applications — bounded scan (recent rows only) so we never
       hammer KMS / hit max_execution_time. merchant_info above is the primary check. */
    $phoneDigits = preg_replace('/\D/', '', $phone);
    if ($res = @mysqli_query($mysqli, "SELECT personalemail, number FROM business_applications ORDER BY id DESC LIMIT 150")) {
        while ($r = mysqli_fetch_assoc($res)) {
            if (!empty($r['personalemail']) && strtolower(trim((string) decryptData($r['personalemail']))) === $email) { mysqli_free_result($res); cam_out(['status' => 'error', 'message' => 'This email already exists in an application.']); }
            if (!empty($r['number']) && preg_replace('/\D/', '', (string) decryptData($r['number'])) === $phoneDigits) { mysqli_free_result($res); cam_out(['status' => 'error', 'message' => 'This phone number already exists in an application.']); }
        }
        mysqli_free_result($res);
    }

    /* created-by = the channel partner */
    $cpName  = trim((string) decryptData((string) ($me['username'] ?? '')));
    if ($cpName === '') $cpName = (string) ($me['channel_display_name'] ?? 'Channel Partner');
    $cpEmail = strtolower(trim((string) decryptData((string) ($me['email'] ?? ''))));

    /* encrypt + insert */
    $encName  = encryptData($name);
    $encEmail = encryptData($email);
    $encPhone = encryptData($phone);
    $encPass  = encryptData($password);
    $encByNm  = encryptData($cpName !== '' ? $cpName : 'Channel Partner');
    $encByEm  = encryptData($cpEmail !== '' ? $cpEmail : 'channel');
    $encReason = encryptData($reason);

    $ins = $mysqli->prepare("INSERT INTO merchant_info(username,email,phone,password,email_hash,phone_hash,created_by_name,created_by_email,onboard_reason) VALUES(?,?,?,?,?,?,?,?,?)");
    if (!$ins) cam_out(['status' => 'error', 'message' => 'DB error: ' . $mysqli->error]);
    $ins->bind_param('sssssssss', $encName, $encEmail, $encPhone, $encPass, $emailHash, $phoneHash, $encByNm, $encByEm, $encReason);
    if (!$ins->execute()) { $e = $ins->error; $ins->close(); cam_out(['status' => 'error', 'message' => 'Could not create merchant: ' . $e]); }
    $newMid = (int) $mysqli->insert_id;
    $ins->close();

    /* link as sub-merchant of this channel */
    $linkMsg = '';
    $lookup = chc_lookup($mysqli, $channelCode);
    if (!empty($lookup['ok'])) {
        $lr = chc_link_at_register($mysqli, $newMid, (int) $lookup['channel_id'], $channelCode, ($cpEmail ?: ('mid:' . $callerMid)));
        $linkMsg = $lr['message'] ?? '';
    }

    if (function_exists('createAuditLog')) {
        try { createAuditLog($mysqli, 'MID_' . $newMid, ($cpEmail ?: ('channel:' . $callerMid)), 'SUBMERCHANT_ADDED_BY_CHANNEL', 'merchant_info', 'merchant_id', '', $name . ' (' . $email . ') under ' . $channelCode); } catch (\Throwable $e) {}
    }

    cam_out(['status' => 'success', 'message' => 'Sub-merchant added successfully.', 'merchant_id' => $newMid, 'channel_code' => $channelCode, 'link' => $linkMsg]);

} catch (\Throwable $e) {
    if (!headers_sent()) { http_response_code(200); header('Content-Type: application/json'); }
    echo json_encode(['status' => 'error', 'message' => 'Server: ' . $e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine()]);
    exit;
}
