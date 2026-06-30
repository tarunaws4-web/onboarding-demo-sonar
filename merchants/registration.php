<?php

ob_start();


session_start();
require_once '../db.php';
ini_set('display_errors', 1);
error_reporting(E_ALL);

header('Content-Type: application/json');

/* 🔥 KMS */
include '../auth/kms/kms_config.php';
include '../auth/kms/kms_helper.php';

/* full-response columns (auto-migrate once per session) */
require_once __DIR__ . '/../lib/pg_push_helper.php';
pg_ensure_response_columns($mysqli);

/* merchant snapshot columns (first_* + last_*) — auto-migrate */
require_once __DIR__ . '/../lib/merchant_session_helper.php';
msh_ensure_columns($mysqli);

/* channel partner / sub-merchant — auto-migrate parent linkage columns */
require_once __DIR__ . '/../lib/channel_helper.php';
chc_ensure_schema($mysqli);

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

/* Optional channel linkage — set when sub-merchant entered a verified
   channel code on the registration form. Re-verify server-side; never
   trust the channel_id POSTed alone. */
$channelCodeIn = chc_normalize_code((string)($_POST['channel_code'] ?? ''));
$channelLink   = null;       /* will hold ['channel_id', 'channel_code', 'business_name'] if valid */

/* Debug log — visible in PHP error log so we can confirm the JS sent the field */
error_log('[registration] received channel_code="' . $channelCodeIn . '" '
        . 'POST_keys=[' . implode(',', array_keys($_POST)) . '] '
        . 'email=' . ($_POST['email'] ?? ''));

if ($channelCodeIn !== '') {
    $vch = chc_lookup($mysqli, $channelCodeIn);
    if (!empty($vch['ok'])) {
        $channelLink = [
            'channel_id'    => (int) $vch['channel_id'],
            'channel_code'  => (string) $vch['channel_code'],
            'business_name' => (string) $vch['business_name'],
        ];
    } else {
        /* Sub-merchant typed a code that doesn't resolve. Block the signup
           so they can't slip through with a broken/invalid linkage. */
        echo json_encode([
            "status"  => "error",
            "message" => "Channel code couldn't be verified: " . ($vch['message'] ?? 'unknown') . ". Re-check or proceed without a channel."
        ]);
        exit;
    }
}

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

    /* 🔗 CHANNEL LINK — if sub-merchant signup, lock parent linkage atomically.
       chc_link_at_register re-verifies the channel server-side and uses a
       WHERE channel_locked = 0 guard so concurrent requests can't double-link. */
    $channelLinkResult = null;
    if ($channelLink !== null) {
        try {
            $r = chc_link_at_register(
                $mysqli,
                $newMerchantId,
                $channelLink['channel_id'],
                $channelLink['channel_code'],
                $email                       /* actor = the new merchant itself */
            );
            $channelLinkResult = [
                'ok'      => !empty($r['ok']),
                'code'    => $channelLink['channel_code'],
                'id'      => $channelLink['channel_id'],
                'message' => $r['message'] ?? '',
            ];
            if (empty($r['ok'])) {
                error_log('[registration channel link FAIL] mid=' . $newMerchantId
                          . ' code=' . $channelLink['channel_code']
                          . ' msg=' . ($r['message'] ?? 'unknown'));
            } else {
                error_log('[registration channel link OK] mid=' . $newMerchantId
                          . ' parent_id=' . $channelLink['channel_id']
                          . ' code=' . $channelLink['channel_code']);
            }
        } catch (\Throwable $e) {
            $channelLinkResult = ['ok' => false, 'message' => $e->getMessage()];
            error_log('[registration channel link exception] ' . $e->getMessage());
        }
    }

    /* 📊 record this successful signup for IP throttling */
    sec_log_registration_attempt('success', '', $emailHash, $phoneHash);

    /* 📍 SNAPSHOT — first registration context (immutable) + initial last (same). */
    try {
        $regLat = trim((string)($_POST['lat'] ?? ''));
        $regLng = trim((string)($_POST['lng'] ?? ''));
        $regCtx = msh_capture_context($regLat, $regLng);
        msh_save_first_snapshot($mysqli, $newMerchantId, $regCtx);
        msh_save_last_snapshot ($mysqli, $newMerchantId, $regCtx);
    } catch (\Throwable $e) {
        error_log('[registration snapshot] ' . $e->getMessage());
    }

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

    $authStartedAt = microtime(true);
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
        /* PHP libcurl sends NO User-Agent by default → AWS WAF blocks it (403). */
        CURLOPT_USERAGENT      => 'Mozilla/5.0 (compatible; iMoneyPay-Onboarding/1.0; +https://uatonboarding.imoneypg.com)',
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_FOLLOWLOCATION => false,
    ]);

    /* capture response headers separately */
    $authHeaders = [];
    curl_setopt($authCh, CURLOPT_HEADERFUNCTION, function ($c, $hl) use (&$authHeaders) {
        $t = trim($hl); if ($t !== '') $authHeaders[] = $t;
        return strlen($hl);
    });

    $authResponse = curl_exec($authCh);
    $authCode     = (int) curl_getinfo($authCh, CURLINFO_HTTP_CODE);
    $authErr      = curl_error($authCh);
    $authCtype    = (string) curl_getinfo($authCh, CURLINFO_CONTENT_TYPE);
    $authDur      = round(microtime(true) - $authStartedAt, 3);
    curl_close($authCh);

    if ($authResponse === false) $authResponse = '';

    /* 🔍 log only — agar fail ho to user registration to ho hi gayi hai */
    error_log("[AUTH-ADD] code=$authCode err=$authErr took={$authDur}s body_len=" . strlen($authResponse));

    /* =========================
       💾 SAVE PG-CREATE STATUS to merchant_info
       expected response shape:
       { "status": "success"|"error", "message": "...", "data": { ... } }
    ========================== */
    $pgStatus = 'error';
    $pgMsg    = $authErr ?: 'Unknown error';
    $authRawJson = null;

    $decodedResp = json_decode($authResponse, true);
    if (is_array($decodedResp)) {
        $authRawJson = $decodedResp;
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
        $pgMsg    = $authResponse !== '' ? substr($authResponse, 0, 240) : ('OK (HTTP ' . $authCode . ')');
    } else {
        $pgStatus = 'error';
        $pgMsg    = $authErr ?: ($authResponse !== '' ? substr($authResponse, 0, 240) : ('HTTP ' . $authCode));
    }

    /* full pretty-printed blob — saved alongside the short pgMsg */
    $authFullBlob = pg_build_full_blob(
        $authCode, $authErr, $authDur,
        (string)($_ENV['IMONEYPG_CALLBACK_URL'] ?? ''),
        $authCtype, $authHeaders, (string)$authResponse, $authRawJson
    );

    try {
        $upStmt = $mysqli->prepare("
            UPDATE merchant_info
               SET merchant_create_pg          = ?,
                   merchant_create_pg_msg      = ?,
                   merchant_create_pg_response = ?,
                   merchant_create_pg_at       = NOW()
             WHERE merchant_id = ?
             LIMIT 1
        ");
        if ($upStmt) {
            $upStmt->bind_param("sssi", $pgStatus, $pgMsg, $authFullBlob, $newMerchantId);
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
        "status"       => "success",
        "merchant_id"  => $newMerchantId,
        "channel_link" => $channelLinkResult,        /* null if no channel; {ok,code,id,message} if attempted */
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
