<?php

ob_start();
ini_set('display_errors', 1);
error_reporting(E_ALL);

session_start();
header('Content-Type: application/json');

include '../db.php';

$phone = trim($_POST['phone'] ?? '');

if(!$phone){
    echo json_encode(["status"=>"error","message"=>"Phone required"]);
    exit;
}

/* =========================
   🔥 RESET SESSION (IMPORTANT)
========================= */
unset($_SESSION['phone_token']);
unset($_SESSION['phone_for']);
unset($_SESSION['phone_verified']);

/* =========================
   🔥 DELETE OLD OTP (ONLY PHONE)
========================= */
$stmt = $mysqli->prepare("DELETE FROM otp_control WHERE type='phone'");
$stmt->execute();
$stmt->close();

/* =========================
   🔐 GENERATE OTP + TOKEN
========================= */
$otp    = (string)random_int(100000,999999);
$hash   = password_hash($otp, PASSWORD_BCRYPT);
$expiry = date("Y-m-d H:i:s", time() + 600);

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
