<?php

ob_start();
// ini_set('display_errors', 1);
// error_reporting(E_ALL);

session_start();
require_once '../db.php';

header('Content-Type: application/json');

/* 🔥 KMS */
include '../auth/kms/kms_config.php';
include '../auth/kms/kms_helper.php';

/* =========================
   🔐 INPUT
========================= */
$name     = $_POST['name'] ?? '';
$email    = strtolower(trim($_POST['email'] ?? ''));
$phone    = trim($_POST['phone'] ?? '');
$password = $_POST['password'] ?? '';

if ($name == "" || $email == "" || $phone == "" || $password == "") {
    echo json_encode([
        "status" => "error",
        "message" => "Missing fields"
    ]);
    exit;
}

/* =========================
   🔒 VERIFY FLOW CHECK (CRITICAL)
========================= */
if(
    empty($_SESSION['email_verified']) ||
    empty($_SESSION['phone_verified']) ||
    empty($_SESSION['verified_email']) ||
    empty($_SESSION['phone_for'])
){
    echo json_encode([
        "status"=>"error",
        "message"=>"Please complete verification first"
    ]);
    // exit;
}

/* 🔥 MATCH CHECK (ANTI TAMPERING) */
if(
    $_SESSION['verified_email'] !== $email ||
    $_SESSION['phone_for'] !== $phone
){
    echo json_encode([
        "status"=>"error",
        "message"=>"Verification mismatch"
    ]);
    exit;
}

/* =========================
   🔐 PASSWORD HASH
========================= */
$hashed = password_hash($password, PASSWORD_DEFAULT);

/* =========================
   🔐 EMAIL HASH
========================= */
$emailHash = hash_hmac('sha256', $email, $_ENV['AWS_KMS_KEY_ID']);
$phoneHash = hash_hmac('sha256', $phone, $_ENV['AWS_KMS_KEY_ID']);

/* =========================
   🔍 DUPLICATE CHECK
========================= */
$stmt = $mysqli->prepare("
    SELECT merchant_id 
    FROM merchant_info 
    WHERE email_hash=? OR phone=?
");

if (!$stmt) {
    echo json_encode(["status" => "error", "message" => $mysqli->error]);
    exit;
}

$stmt->bind_param("ss", $emailHash, $phoneHash);
$stmt->execute();
$stmt->store_result();

if ($stmt->num_rows > 0) {
    echo json_encode([
        "status" => "error",
        "message" => "Already registered"
    ]);
    exit;
}
$stmt->close();

/* =========================
   🔐 ENCRYPT DATA (KMS)
========================= */
$encName  = encryptData($name);
$encEmail = encryptData($email);
$encPhone = encryptData($phone);

/* =========================
   💾 INSERT USER
========================= */
$stmt = $mysqli->prepare("
    INSERT INTO merchant_info(username,email,phone,password,email_hash,phone_hash) 
    VALUES(?,?,?,?,?,?,?)
");

if (!$stmt) {
    echo json_encode(["status" => "error", "message" => $mysqli->error]);
    exit;
}

$stmt->bind_param("sssss", $encName, $encEmail, $encPhone, $hashed, $emailHash, $phoneHash);

if ($stmt->execute()) {

    /* =========================
       🔥 CLEAN SESSION (IMPORTANT)
    ========================== */
    unset($_SESSION['email_verified']);
    unset($_SESSION['phone_verified']);
    unset($_SESSION['verified_email']);
    unset($_SESSION['phone_for']);
    unset($_SESSION['email_token']);
    unset($_SESSION['phone_token']);

    /* OPTIONAL */
    session_regenerate_id(true);

    $_SESSION['just_registered'] = true;
    $_SESSION['email'] = $email;
    $_SESSION['username'] = $name;

    /* =========================
       📧 SEND WELCOME EMAIL
    ========================== */
    $curl = curl_init();

    $data = [
        "template_key" => "2518b.488826b58f8c458a.k1.bb3aa990-2391-11f1-a248-525400c92439.19d06229aa9",
        "from" => [
            "address" => "no-reply@imoneypg.com",
            "name" => "iMoneyPG"
        ],
        "to" => [[
            "email_address" => [
                "address" => $email,
                "name" => $name
            ]
        ]],
        "merge_info" => [
            "NAME" => $name,
            "PHONE" => $phone
        ]
    ];

    include("curl_mail_zepto.php");

    curl_close($curl);

    ob_clean();
    echo json_encode([
        "status" => "success"
    ]);
    exit;

} else {

    echo json_encode([
        "status" => "error",
        "message" => $stmt->error
    ]);
    exit;
}
?>
