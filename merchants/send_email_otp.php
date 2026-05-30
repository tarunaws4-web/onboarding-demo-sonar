<?php

ob_start();


session_start();
header('Content-Type: application/json');

include '../db.php';
include '../auth/kms/kms_config.php';
// ini_set('display_errors', 1);
// error_reporting(E_ALL);

$email = strtolower(trim($_POST['email'] ?? ''));
$name  = $_POST['name'] ?? '';


if(!$email){
    echo json_encode(["status"=>"error","message"=>"Email required"]);
    exit;
}


/* =========================
   🔥 RESET OLD SESSION (IMPORTANT)
========================= */
unset($_SESSION['email_verified']);
unset($_SESSION['verified_email']);
unset($_SESSION['email_token']);

/* =========================
   🔐 EMAIL HASH CHECK
   🔥 SECURITY FIX: $emailHash was undefined → duplicate check broken.
   Use HMAC with KMS Key ID (same as registration.php) for consistency.
========================= */
$emailHash = hash_hmac('sha256', $email, $_ENV['AWS_KMS_KEY_ID'] ?? 'fallback-secret');

$stmt = $mysqli->prepare("SELECT merchant_id FROM merchant_info WHERE email_hash=?");
$stmt->bind_param("s", $emailHash);
$stmt->execute();
$stmt->store_result();

if ($stmt->num_rows > 0) {
    echo json_encode(["status"=>"error","message"=>"Email already registered"]);
    exit;
}
$stmt->close();

/* =========================
   🔥 DELETE OLD OTP (KEY LOGIC)
   F-19: scope to this email only — earlier code wiped EVERY merchant's
   pending email OTP, which was a platform-wide DoS vector.
========================= */
$stmt = $mysqli->prepare("DELETE FROM otp_control WHERE type='email' AND identifier=?");
$stmt->bind_param("s", $email);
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

$token = bin2hex(random_bytes(32)); // 🔥 unique token

/* =========================
   📧 SEND EMAIL
========================= */
$curl = curl_init();

$data = [
    "template_key" => $_ENV['ZEPTO_REGISTER_EMAIL_OTP'],
    "from" => [
        "address" => "no-reply@imoneypg.com",
        "name" => "iMoneyPG"
    ],
    "to" => [[
        "email_address" => [
            "address" => $email,
            "name" => $name ?: "User"
        ]
    ]],
    "merge_info" => [
        "OTP" => $otp,
        "valid_time" => "10 minutes"
    ]
];

include("curl_mail_zepto.php");

if(curl_errno($curl)){
    curl_close($curl);
    echo json_encode(["status"=>"error","message"=>"Mail error"]);
    exit;
}

curl_close($curl);

$result = json_decode($response, true);

if(!isset($result['data'][0]['code']) || $result['data'][0]['code'] != "EM_104"){
    echo json_encode(["status"=>"error","message"=>"Failed to send OTP"]);
    exit;
}

/* =========================
   💾 STORE NEW OTP
========================= */
$stmt = $mysqli->prepare("
    INSERT INTO otp_control (identifier, type, otp_hash, token, attempts, expires_at)
    VALUES (?, 'email', ?, ?, 0, ?)
");
$stmt->bind_param("ssss", $email, $hash, $token, $expiry);
$stmt->execute();
$stmt->close();

/* =========================
   🔒 SESSION SET
========================= */
$_SESSION['email_token'] = $token;
$_SESSION['email_for']   = $email;

ob_clean();
echo json_encode([
    "status"=>"success"
]);
exit;
?>
