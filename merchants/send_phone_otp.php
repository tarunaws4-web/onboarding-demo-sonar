<?php

ob_start();
// ini_set('display_errors', 1);
// error_reporting(E_ALL);

include '../auth/kms/kms_config.php';
include '../auth/kms/kms_helper.php';

session_start();
header('Content-Type: application/json');

include '../db.php';

$phone = trim($_POST['phone'] ?? '');


function decryptValue($data)
{
    if (empty($data)) {
        return '';
    }

    global $kmsClient;

    try {

        // Step 1: base64 decode
        $decoded = json_decode(base64_decode($data), true);

        if (!is_array($decoded) || !isset($decoded['key'])) {
            return $data; // fallback (already plain ya corrupted)
        }

        // Step 2: decrypt data key using KMS
        $result = $kmsClient->decrypt([
            'CiphertextBlob' => base64_decode($decoded['key'])
        ]);

        $plainKey = $result['Plaintext'];

        // Step 3: decrypt actual data
        $decrypted = openssl_decrypt(
            base64_decode($decoded['ciphertext']),
            'aes-256-gcm',
            $plainKey,
            OPENSSL_RAW_DATA,
            base64_decode($decoded['iv']),
            base64_decode($decoded['tag'])
        );

        return $decrypted !== false ? $decrypted : '';

    } catch (\Throwable $e) {
        // ⚠ silently fail (security reason)
        return '';
    }
}




if(!$phone){
    echo json_encode(["status"=>"error","message"=>"Phone required"]);
    exit;
}

$stmt = $mysqli->prepare("SELECT merchant_id, phone FROM merchant_info");
$stmt->execute();
$result = $stmt->get_result();

$exists = false;

while ($row = $result->fetch_assoc()) {
    
    $decryptedPhone = decryptValue($row['phone']);

    if ($decryptedPhone === $phone) {
        $exists = true;
        break;
    }
}

$stmt->close();

if ($exists) {
    echo json_encode([
        "status"=>"error",
        "message"=>"Phone already registered"
    ]);
    exit;
}


// $stmt->close();


/* =========================
   🔥 RESET SESSION (IMPORTANT)
========================= */
unset($_SESSION['phone_token']);
unset($_SESSION['phone_for']);
unset($_SESSION['phone_verified']);

/* =========================
   🔥 DELETE OLD OTP (ONLY PHONE)
   F-19: scope to this phone only — global wipe was a platform-wide DoS vector.
========================= */
$stmt = $mysqli->prepare("DELETE FROM otp_control WHERE type='phone' AND identifier=?");
$stmt->bind_param("s", $phone);
$stmt->execute();
$stmt->close();

/* =========================
   🔐 GENERATE OTP + TOKEN
========================= */
$otp    = (string)random_int(100000,999999);
$hash   = password_hash($otp, PASSWORD_BCRYPT);
require_once __DIR__ . '/../lib/settings_helper.php';
$__otpSec = max(60, (int) setting('otp_validity_seconds', '300'));
$expiry = date("Y-m-d H:i:s", time() + $__otpSec);

$token = bin2hex(random_bytes(32));

/* =========================
   📲 SEND SMS
========================= */
$data = [
    "variables_values" => $otp,
    "route" => "dlt",
    "sender_id" => "iMONEY",
    "message" => "211466",
    "numbers" => $phone
];

include("fast2sms.php");

/* =========================
   🔍 CHECK RESPONSE
========================= */
if(!isset($response) || empty($response)){
    echo json_encode(["status"=>"error","message"=>"SMS API error"]);
    exit;
}

$result = json_decode($response, true);

if(!$result || empty($result['return'])){
    echo json_encode([
        "status"=>"error",
        "message"=>$result['message'][0] ?? "SMS failed"
    ]);
    exit;
}

/* =========================
   💾 STORE OTP
========================= */
$stmt = $mysqli->prepare("
    INSERT INTO otp_control (identifier, type, otp_hash, token, attempts, expires_at)
    VALUES (?, 'phone', ?, ?, 0, ?)
");
$stmt->bind_param("ssss", $phone, $hash, $token, $expiry);
$stmt->execute();
$stmt->close();

/* =========================
   🔒 SESSION SET
========================= */
$_SESSION['phone_token'] = $token;
$_SESSION['phone_for']   = $phone;

ob_clean();
echo json_encode([
    "status"=>"success",
    "message"=>"OTP sent successfully"
]);
exit;
?>
