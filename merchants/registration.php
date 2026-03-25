<?php

ini_set('display_errors', 1);
error_reporting(E_ALL);

session_start();
require_once '../db.php';

header('Content-Type: application/json');

/* 🔥 ADD KMS (ONLY ADDITION) */
include '../auth/kms/kms_config.php';
include '../auth/kms/kms_helper.php';

$name = $_POST['name'] ?? '';
$email = $_POST['email'] ?? '';
$phone = $_POST['phone'] ?? '';
$password = $_POST['password'] ?? '';

if ($name == "" || $email == "" || $phone == "" || $password == "") {
    echo json_encode(["status" => "error", "message" => "Missing fields"]);
    exit;
}

/* 🔐 PASSWORD SAME */
$hashed = password_hash($password, PASSWORD_DEFAULT);

/* SAME CHECK (UNCHANGED) */
$stmt = $mysqli->prepare("SELECT merchant_id FROM merchant_info WHERE email=? OR phone=?");

if (!$stmt) {
    echo json_encode(["status" => "error", "message" => $mysqli->error]);
    exit;
}

$stmt->bind_param("ss", $email, $phone);
$stmt->execute();
$stmt->store_result();

if ($stmt->num_rows > 0) {
    echo json_encode(["status" => "error", "message" => "Already registered"]);
    exit;
}

$stmt->close();

/* 🔥 ONLY ADDITION (ENCRYPT) */
$encName  = encryptData($name);
$encEmail = encryptData($email);
$encPhone = encryptData($phone);

/* INSERT (ONLY VALUES CHANGED) */
$stmt = $mysqli->prepare("INSERT INTO merchant_info(username,email,phone,password) VALUES(?,?,?,?)");

if (!$stmt) {
    echo json_encode(["status" => "error", "message" => $mysqli->error]);
    exit;
}

$stmt->bind_param("ssss", $encName, $encEmail, $encPhone, $hashed);

if ($stmt->execute()) {

    unset($_SESSION['otp']);
    unset($_SESSION['otp_time']);
    unset($_SESSION['otp_attempts']);

    $_SESSION['just_registered'] = true;
    $_SESSION['email'] = $email;
    $_SESSION['username'] = $name;

    // ==========================
    // 🔥 SEND WELCOME EMAIL
    // ==========================

    $curl = curl_init();

    $data = [
        "template_key" => "2518b.488826b58f8c458a.k1.bb3aa990-2391-11f1-a248-525400c92439.19d06229aa9",
        "from" => [
            "address" => "no-reply@imoneypg.com",
            "name" => "iMoneyPG"
        ],
        "to" => [
            [
                "email_address" => [
                    "address" => $email,
                    "name" => $name
                ]
            ]
        ],
        "merge_info" => [
            "NAME" => $name,
            "PHONE" => $phone
        ]
    ];

    include("curl_mail_zepto.php");

    // ✅ SAME AS YOUR ORIGINAL (RESTORED)
    // include("send_welcome_sms.php");

    curl_close($curl);

    // ==========================

    echo json_encode(["status" => "success"]);

} else {

    echo json_encode(["status" => "error", "message" => $stmt->error]);

}