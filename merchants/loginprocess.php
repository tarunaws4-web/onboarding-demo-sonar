<?php
session_start();
require_once '../db.php';

header('Content-Type: application/json');

// ini_set('display_errors', 1);
// error_reporting(E_ALL);

/* 🔥 KMS */
include '../auth/kms/kms_config.php';
require_once __DIR__ . '/../auth/kms/kms_helper.php';

/* 🔐 Security helpers (lockout + IP block) */
require_once __DIR__ . '/../lib/security_helper.php';

/* 📍 Merchant session snapshot helper (first_* + last_* + prune) */
require_once __DIR__ . '/../lib/merchant_session_helper.php';
msh_ensure_columns($mysqli);

$lat = $_POST['lat'] ?? '';
$lng = $_POST['lng'] ?? '';

/* 🔐 DECRYPT FUNCTION */
function decryptValue($data)
{
    if (empty($data))
        return $data;

    global $kmsClient;

    $decoded = json_decode(base64_decode($data), true);

    if (is_array($decoded) && isset($decoded['key'])) {
        try {
            $result = $kmsClient->decrypt([
                'CiphertextBlob' => base64_decode($decoded['key'])
            ]);

            $plainKey = $result['Plaintext'];

            return openssl_decrypt(
                base64_decode($decoded['ciphertext']),
                'aes-256-gcm',
                $plainKey,
                OPENSSL_RAW_DATA,
                base64_decode($decoded['iv']),
                base64_decode($decoded['tag'])
            );
        } catch (\Throwable $e) {
            return $data;
        }
    }

    return $data;
}

if ($_SERVER["REQUEST_METHOD"] == "POST") {

    $emailorphone = trim($_POST['emailorphone'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($emailorphone == "" || $password == "") {
        echo json_encode([
            "status" => "error",
            "message" => "All fields required"
        ]);
        exit;
    }

    /* 🔥 NORMALIZE EMAIL */
    $normalizedInput = strtolower($emailorphone);
    $emailHash = hash_hmac('sha256', $normalizedInput, $_ENV['AWS_KMS_KEY_ID']);

    /* 🔍 FAST MATCH */
    $stmt = $mysqli->prepare("
        SELECT merchant_id, application_id, username, email, phone, password 
        FROM merchant_info 
        WHERE email_hash = ?
    ");
    $stmt->bind_param("s", $emailHash);
    $stmt->execute();
    $result = $stmt->get_result();
    $foundUser = $result->fetch_assoc();

    /* 🔁 FALLBACK */
    if (!$foundUser) {

        $stmt = $mysqli->prepare("
            SELECT merchant_id, application_id, username, email, phone, password 
            FROM merchant_info
        ");
        $stmt->execute();
        $result = $stmt->get_result();

        while ($row = $result->fetch_assoc()) {

            $decEmail = decryptValue($row['email']);
            $decPhone = decryptValue($row['phone']);

            if ($emailorphone === $decEmail || $emailorphone === $decPhone) {
                $foundUser = $row;
                break;
            }
        }
    }

    if (!$foundUser) {
        echo json_encode([
            "status" => "error",
            "message" => "Email or phone not found"
        ]);
        exit;
    }

    /* 🔒 LOCKOUT CHECK — before we even attempt the password */
    $__merchantId = $foundUser['merchant_id'];
    $__lockState = sec_get_lockout_state($__merchantId);
    if (!empty($__lockState['locked'])) {
        $mins = $__lockState['mins_left'];
        echo json_encode([
            "status"   => "error",
            "locked"   => true,
            "mins_left"=> $mins,
            "message"  => "Account locked due to too many failed attempts. Try again in {$mins} min."
        ]);
        exit;
    }

    /* 🔐 PASSWORD CHECK
       Passwords are now stored as AWS-KMS envelope-encrypted blobs
       (not bcrypt). Decrypt the stored blob and timing-safe compare. */
    $storedPlain = decryptValue($foundUser['password'] ?? '');

    if ($storedPlain === false || $storedPlain === null || $storedPlain === '' ||
        !hash_equals((string)$storedPlain, (string)$password)) {

        /* Record the failed attempt; if threshold reached, auto-lock + auto-block */
        $__rec = sec_record_failed_login($__merchantId, sec_client_ip());
        $__maxAttempts = sec_merchant_max_attempts();
        $__attemptsLeft = max(0, $__maxAttempts - (int)$__rec['attempts']);

        if (!empty($__rec['locked'])) {
            $mins = sec_merchant_lockout_mins();
            echo json_encode([
                "status"   => "error",
                "locked"   => true,
                "mins_left"=> $mins,
                "message"  => "Account locked after $__maxAttempts failed attempts. Try again in {$mins} min."
            ]);
            exit;
        }

        echo json_encode([
            "status"        => "error",
            "attempts_left" => $__attemptsLeft,
            "message"       => "Incorrect password. You have $__attemptsLeft attempt" . ($__attemptsLeft === 1 ? '' : 's') . " left."
        ]);
        exit;
    }

    /* ✅ Login successful — clear lockout counters */
    sec_clear_failed_login($__merchantId);

    /* =========================
       🔥 SESSION TRACKING START
    ========================= */

    $merchant_id = $foundUser['merchant_id'];
    $application_id = $foundUser['application_id'];

    $sessionToken = bin2hex(random_bytes(32));

    /* 🌍 IP FIX */
    if (!empty($_SERVER['HTTP_CLIENT_IP'])) {
        $ip = $_SERVER['HTTP_CLIENT_IP'];
    } elseif (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $ip = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'])[0];
    } else {
        $ip = $_SERVER['REMOTE_ADDR'];
    }
    if ($ip === '::1')
        $ip = '127.0.0.1';

    $location = "Unknown";

    /* GPS PRIORITY */
    if (!empty($lat) && !empty($lng)) {

        $geoUrl = "https://nominatim.openstreetmap.org/reverse?format=json&lat=$lat&lon=$lng";

        $opts = [
            "http" => [
                "header" => "User-Agent: imoneypg/1.0\r\n"
            ]
        ];

        $context = stream_context_create($opts);
        $geoData = @file_get_contents($geoUrl, false, $context);

        if ($geoData) {
            $geo = json_decode($geoData, true);

            if (!empty($geo['display_name'])) {
                $location = $geo['display_name'];
            }
        }

    }
    /* FALLBACK TO IP */ else {

        if ($ip == '127.0.0.1' || strpos($ip, '10.') === 0) {
            $location = "Private Network";
        } else {

            $api = @file_get_contents("http://ip-api.com/json/" . $ip);

            if ($api !== false) {
                $data = json_decode($api, true);

                if ($data && $data['status'] === 'success') {
                    $location = $data['city'] . ", " . $data['country'];
                }
            }
        }
    }
    $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? '';

    /* 📱 DEVICE */
    $device = preg_match('/mobile/i', $userAgent) ? 'Mobile' : 'Desktop';

    /* 🌐 BROWSER DETECT (ADVANCED) */
    $browser = "Unknown";

    if (strpos($userAgent, 'Edg') !== false) {
        $browser = "Edge";
    } elseif (strpos($userAgent, 'OPR') !== false) {
        $browser = "Opera";
    } elseif (strpos($userAgent, 'Firefox') !== false) {
        $browser = "Firefox";
    } elseif (strpos($userAgent, 'Safari') !== false && strpos($userAgent, 'Chrome') === false) {
        $browser = "Safari";
    } elseif (strpos($userAgent, 'Chrome') !== false) {

        if (isset($_SERVER['HTTP_SEC_CH_UA']) && strpos($_SERVER['HTTP_SEC_CH_UA'], 'Brave') !== false) {
            $browser = "Brave";
        } else {
            $browser = "Chrome";
        }
    }

    /* 🔥 LIMIT MAX 3 SESSIONS */
    $stmtCheck = $mysqli->prepare("
        SELECT COUNT(*) as total FROM user_sessions 
        WHERE merchant_id=? AND status='active'
    ");
    $stmtCheck->bind_param("s", $merchant_id);
    $stmtCheck->execute();
    $countRow = $stmtCheck->get_result()->fetch_assoc();

    if ($countRow['total'] >= 3) {

        $stmtOld = $mysqli->prepare("
            UPDATE user_sessions 
            SET status='logged_out' 
            WHERE merchant_id=? 
            ORDER BY last_activity ASC 
            LIMIT 1
        ");
        $stmtOld->bind_param("s", $merchant_id);
        $stmtOld->execute();
    }

    /* 🔍 SAME DEVICE CHECK */
    $stmtFind = $mysqli->prepare("
        SELECT id FROM user_sessions 
        WHERE merchant_id=? AND ip_address=? AND user_agent=? AND status='active'
    ");
    $stmtFind->bind_param("sss", $merchant_id, $ip, $userAgent);
    $stmtFind->execute();
    $existing = $stmtFind->get_result()->fetch_assoc();

    if ($existing) {

        /* 🔄 UPDATE */
        $stmt2 = $mysqli->prepare("
            UPDATE user_sessions 
            SET session_token=?, last_activity=NOW() 
            WHERE id=?
        ");
        $stmt2->bind_param("ss", $sessionToken, $existing['id']);

    } else {



        /* ➕ INSERT */
        $stmt2 = $mysqli->prepare("
INSERT INTO user_sessions 
(merchant_id, session_token, ip_address, user_agent, device, browser, location, latitude, longitude, status, last_activity)
VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'active', NOW())
");

        $stmt2->bind_param(
            "sssssssss",
            $merchant_id,
            $sessionToken,
            $ip,
            $userAgent,
            $device,
            $browser,
            $location,
            $lat,
            $lng
        );
    }

    if (!$stmt2) {
    echo json_encode([
        "status" => "error",
        "message" => "Prepare failed: " . $mysqli->error
    ]);
    exit;
}

if (!$stmt2->execute()) {
    echo json_encode([
        "status" => "error",
        "message" => "Execute failed: " . $stmt2->error
    ]);
    exit;
}

$stmt2->close();

    /* 📍 SNAPSHOT — overwrite last_* columns on merchant_info with current
       login context, and prune old logged_out rows from user_sessions so
       the table doesn't bloat over time. */
    try {
        $loginCtx = msh_capture_context($lat, $lng);
        /* Backfill first_* in case the merchant was registered before this
           snapshot system existed — no-op if first_registered_at is already set. */
        msh_save_first_snapshot($mysqli, $merchant_id, $loginCtx);
        msh_save_last_snapshot ($mysqli, $merchant_id, $loginCtx);
        msh_prune_logged_out   ($mysqli, $merchant_id);   /* default: keep latest 5 */
    } catch (\Throwable $e) {
        error_log('[loginprocess snapshot] ' . $e->getMessage());
    }

    /* 🔥 SECURITY — prevent session fixation: rotate session ID after successful login */
    session_regenerate_id(true);

    /* 🔥 clean any residue from previous login (e.g. admin session in same browser) */
    unset($_SESSION['user']);
    unset($_SESSION['email_verified']);
    unset($_SESSION['phone_verified']);
    unset($_SESSION['verified_email']);
    unset($_SESSION['phone_for']);
    unset($_SESSION['otp_data']);
    unset($_SESSION['forgot_otp_data']);
    unset($_SESSION['forgot_verified']);

    /* 🔥 SAVE TOKEN */
    $_SESSION['session_token'] = $sessionToken;

    /* 🔐 DECRYPT USER DATA */
    $decUsername = decryptValue($foundUser['username']);
    $decEmail = decryptValue($foundUser['email']);
    $decPhone = decryptValue($foundUser['phone']);

    $_SESSION['merchant_info'] = [
        'username' => $decUsername,
        'email' => $decEmail,
        'phone' => $decPhone,
        'merchant_id' => $merchant_id,
        'application_id' => $application_id
    ];

    echo json_encode([
        "status" => "success",
        "message" => "Login successful",
        "redirect" => "dashboard.php"
    ]);

    exit;
}
?>