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

/* ⚙️ SETTINGS — feature flags */
require_once __DIR__ . '/../lib/settings_helper.php';

/* 🔐 Security — IP block + registration throttle */
require_once __DIR__ . '/../lib/security_helper.php';

/* 🚫 If maintenance mode is on, refuse new signups */
if (setting_is_on('maintenance_mode')) {
    echo json_encode(["status" => "error", "message" => "We're under maintenance. Please try again shortly."]);
    exit;
}

/* 🚫 If registration is closed, refuse */
if (!setting_is_on('registration_open')) {
    echo json_encode(["status" => "error", "message" => "Merchant registration is currently closed. Please contact support."]);
    exit;
}

/* 🚫 IP-level block check (set when too many attempts from same IP) */
$__regIp = sec_client_ip();
$__ipB   = sec_is_ip_blocked($__regIp);
if (!empty($__ipB['blocked'])) {
    sec_log_registration_attempt('blocked', 'IP already blocked: ' . $__ipB['reason']);
    echo json_encode([
        "status"  => "error",
        "blocked" => true,
        "message" => "Suspicious activity detected from your network. Registration temporarily blocked. Please contact support."
    ]);
    exit;
}

/* 🚫 Throttle: more than N registrations from same IP within last hour → auto-block */
$__regMax   = sec_max_registrations_per_ip_per_hour();
$__regCount = sec_count_recent_registrations($__regIp, 60);
if ($__regCount >= $__regMax) {
    /* Auto-block this IP */
    sec_block_ip(
        $__regIp,
        "Suspicious activity: $__regCount registrations from this IP within the last hour (limit $__regMax).",
        sec_ip_block_duration_hours() * 60,
        'SYSTEM_AUTO'
    );
    sec_log_registration_attempt('blocked', 'IP throttle: exceeded ' . $__regMax . '/hr');
    echo json_encode([
        "status"  => "error",
        "blocked" => true,
        "message" => "Suspicious activity detected — multiple registrations from your network. You have been temporarily blocked. Please contact support."
    ]);
    exit;
}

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
   🔐 PASSWORD — KMS ENCRYPT (reversible)
   NOTE: bcrypt has been replaced with AWS-KMS envelope encryption
         so the password can be decrypted server-side (e.g. for
         pushing the merchant to the PG auth server). Verification
         happens via decrypt + hash_equals() in loginprocess.php.
========================= */
$hashed = encryptData($password);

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
    sec_log_registration_attempt('duplicate', 'Already registered', $emailHash, $phoneHash);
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
   - password → KMS-encrypted (envelope AES-256-GCM)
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

    /* 🔥 newly-created merchant_id (used to save PG-create status later) */
    $newMerchantId = (int) $mysqli->insert_id;

    /* 📊 record this successful signup for IP throttling */
    sec_log_registration_attempt('success', '', $emailHash, $phoneHash);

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
        "encrypted_data" => $encryptedPayload
    ];

    /* 🔥 ⚠️ token .env se utha lo ideally */
    $authToken = $_ENV['PAYLOAD_TOKEN'];
    /* ↑ pura long token paste karo */

    $authCh = curl_init();
    curl_setopt_array($authCh, [
        CURLOPT_URL            => $_ENV['IMONEYPG_CALLBACK_URL'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($apiBody),
        CURLOPT_HTTPHEADER     => [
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
       💾 SAVE PG-CREATE STATUS to merchant_info
       expected response shape:
       { "status": "success"|"error", "message": "...", "data": { ... } }
    ========================== */
    $pgStatus = 'error';
    $pgMsg    = $authErr ?: 'Unknown error';

    $decodedResp = json_decode($authResponse, true);
    if (is_array($decodedResp)) {
        $rawStatus = strtolower(trim((string)($decodedResp['status'] ?? '')));
        if ($rawStatus === 'success') {
            $pgStatus = 'success';
            $pgMsg    = (string)($decodedResp['message'] ?? 'User created successfully.');
        } else {
            $pgStatus = 'error';
            $pgMsg    = (string)($decodedResp['message'] ?? ('HTTP ' . $authCode));
        }
    } elseif ($authCode >= 200 && $authCode < 300) {
        // server returned non-JSON but 2xx — treat as success-ish
        $pgStatus = 'success';
        $pgMsg    = 'OK (HTTP ' . $authCode . ')';
    } else {
        $pgStatus = 'error';
        $pgMsg    = $authErr ?: ('HTTP ' . $authCode);
    }

    try {
        $upStmt = $mysqli->prepare("
            UPDATE merchant_info
               SET merchant_create_pg     = ?,
                   merchant_create_pg_msg = ?,
                   merchant_create_pg_at  = NOW()
             WHERE merchant_id = ?
             LIMIT 1
        ");
        if ($upStmt) {
            $upStmt->bind_param("ssi", $pgStatus, $pgMsg, $newMerchantId);
            $upStmt->execute();
            $upStmt->close();
        }
    } catch (\Throwable $e) {
        error_log('[AUTH-ADD save pg status] ' . $e->getMessage());
    }

    /* =========================
       📧 SEND WELCOME EMAIL  (gated by welcome_email_enabled setting)
    ========================== */
    if (setting_is_on('welcome_email_enabled')) {

        $curl = curl_init();

        $data = [
            "template_key" => $_ENV['ZEPTO_WELCOME_EMAIL_OTP'],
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
    }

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
