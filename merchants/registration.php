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
$name     = trim($_POST['name'] ?? '');
$email    = strtolower(trim($_POST['email'] ?? ''));
$phone    = trim($_POST['phone'] ?? '');
$password = $_POST['password'] ?? '';

$encPass  = encryptData($password);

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
    exit;   /* 🔥 SECURITY: do NOT allow registration without verified email + phone */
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
    VALUES(?,?,?,?,?,?)
");

if (!$stmt) {
    echo json_encode(["status" => "error", "message" => $mysqli->error]);
    exit;
}

$stmt->bind_param("ssssss", $encName, $encEmail, $encPhone, $hashed, $emailHash, $phoneHash);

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
       🚀 SEND USER TO AUTH SERVER
    ========================== */

    /* split fullname → first + last */
    $parts      = preg_split('/\s+/', trim($name), 2);
    $first_name = $parts[0] ?? '';
    $last_name  = $parts[1] ?? '';

    /* 🔥 agar last name blank ho to first name hi last name me bhej do */
    if ($last_name === '') {
        $last_name = $first_name;
    }

    /* ============================================================
       🔐 ENCRYPT FULL PAYLOAD — AWS KMS + AES-256-GCM
       (same method as push_to_pg2.php reference)
    ============================================================ */
    if (!function_exists('encryptFullPayload')) {
        function encryptFullPayload($payload)
        {
            global $kmsClient, $KMS_KEY_ID;

            if (empty($payload) || !is_array($payload)) {
                return '';
            }

            /* full payload -> json */
            $jsonPayload = json_encode(
                $payload,
                JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
            );

            /* generate AES key from AWS KMS */
            $result = $kmsClient->generateDataKey([
                'KeyId'   => $KMS_KEY_ID,
                'KeySpec' => 'AES_256'
            ]);

            $plainKey     = $result['Plaintext'];
            $encryptedKey = $result['CiphertextBlob'];

            /* AES GCM */
            $iv  = random_bytes(12);
            $tag = '';

            $ciphertext = openssl_encrypt(
                $jsonPayload,
                'aes-256-gcm',
                $plainKey,
                OPENSSL_RAW_DATA,
                $iv,
                $tag
            );

            if ($ciphertext === false) {
                return '';
            }

            /* final encrypted blob */
            return base64_encode(json_encode([
                'ciphertext' => base64_encode($ciphertext),
                'iv'         => base64_encode($iv),
                'tag'        => base64_encode($tag),
                'key'        => base64_encode($encryptedKey)
            ]));
        }
    }

    /* original (plain) payload */
    $authPayload = [
        "email"        => $email,
        "first_name"   => $first_name,
        "last_name"    => $last_name,
        "contact_no"   => $phone,
        "password"     => $password,
        "user_type"    => "merchant",

        /* extra */
        "created_at"   => date('Y-m-d H:i:s'),
        "application"  => "merchant_auth"
    ];

    /* encrypt with AWS KMS */
    $encryptedPayload = encryptFullPayload($authPayload);

    /* final API body */
    $apiBody = [
        "data" => $encryptedPayload
    ];

    /* 🔥 ⚠️ token .env se utha lo ideally */
    $authToken = $_ENV['PAYLOAD_TOKEN'];
    /* ↑ pura long token paste karo */

    $authCh = curl_init();
    curl_setopt_array($authCh, [
        CURLOPT_URL            => 'https://uatauth.imoneypg.com/perm/user/add/',
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($apiBody),
        CURLOPT_HTTPHEADER     => [
            'Authorization: Bearer ' . $authToken,
            'Content-Type: application/json',
            'Accept: application/json'
        ],
        CURLOPT_TIMEOUT => 15
    ]);

    $authResponse = curl_exec($authCh);
    $authCode     = curl_getinfo($authCh, CURLINFO_HTTP_CODE);
    $authErr      = curl_error($authCh);
    curl_close($authCh);

    /* 🔍 log only — agar fail ho to user registration to ho hi gayi hai */
    error_log("[AUTH-ADD] code=$authCode err=$authErr resp=" . substr($authResponse, 0, 500));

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
