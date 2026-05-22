<?php
session_start();
include "../db.php";
include '../auth/kms/kms_config.php';
include '../auth/kms/kms_helper.php';
/* 🐛 TEMP DEBUG — remove later */
/* 🐛 DEEP DEBUG */

if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'admin') {
    echo "<br>❌ ACCESS DENIED triggered here<br>";
    http_response_code(403);
    echo "Access Denied";
    header("location: ../logout.php");
    exit;
}
// exit; ← isse hata bhi sakte ho dekho kahan tak chalta hai

/* ============================================================
   🔐 ENCRYPT COMPLETE PAYLOAD — AWS KMS + AES-256-GCM
============================================================ */
function encryptFullPayload($payload)
{
    global $kmsClient, $KMS_KEY_ID;

    if (empty($payload) || !is_array($payload)) {
        return '';
    }

    $jsonPayload = json_encode(
        $payload,
        JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
    );
    if (!$jsonPayload) return '';

    $result = $kmsClient->generateDataKey([
        'KeyId'   => $KMS_KEY_ID,
        'KeySpec' => 'AES_256'
    ]);

    $plainKey     = $result['Plaintext'];
    $encryptedKey = $result['CiphertextBlob'];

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

    if ($ciphertext === false) return '';

    return base64_encode(json_encode([
        'ciphertext' => base64_encode($ciphertext),
        'iv'         => base64_encode($iv),
        'tag'        => base64_encode($tag),
        'key'        => base64_encode($encryptedKey)
    ]));
}

/* ============================================================
   🔓 KMS DECRYPT
============================================================ */
function decryptData($data)
{
    if (empty($data)) return $data;
    global $kmsClient;

    try {
        $decoded = json_decode(base64_decode($data), true);

        if (is_array($decoded) && isset($decoded['key'])) {

            $result = $kmsClient->decrypt([
                'CiphertextBlob' => base64_decode($decoded['key'])
            ]);

            $plainKey = $result['Plaintext'];

            $decrypted = openssl_decrypt(
                base64_decode($decoded['ciphertext']),
                'aes-256-gcm',
                $plainKey,
                OPENSSL_RAW_DATA,
                base64_decode($decoded['iv']),
                base64_decode($decoded['tag'])
            );

            if ($decrypted !== false) return $decrypted;
        }
    } catch (\Throwable $e) {
        error_log("DECRYPT ERROR: " . $e->getMessage());
    }

    return $data;
}

/* ============================================================
   📦 FETCH + DECRYPT (only required fields)
============================================================ */
function getMerchantData($mysqli, $id)
{

    $stmt = $mysqli->prepare("SELECT * FROM business_applications WHERE id = ? LIMIT 1");
    $stmt->bind_param("s", $id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();

    if (!$row) return null;

    /* 🔥 SIRF YE FIELDS DECRYPT HONGE — baki skip */
    $fieldsToDecrypt = [
        'businessname',
        'fullname',
        'applicantname',
        'entity',
        'gstin',
        'pan',
        'pannumber',
        'aadhaarnumber',
        'personalemail',
        'number',
        'businessnumber',
        'supportemail',
        'registeredbsuiness',
        'operatingaddress',
        'accountname',
        'accountnumber',
        'ifsccode',
        'bankname',
        'branchname',
        'accounttype',
        'url',
        'merchant_flag',  /* 🚩 flagged / pushed — visual only, not sent in payload */
        'flag_reason',    /* 🚩 reason for flag — visual only, not sent in payload */

        /* 🛡 PEP screening — Signatory 1 (visual only) */
        'merchant_pep_client_id',
        'merchant_pep_found',
        'merchant_pep_risk',
        'merchant_pep_alerts',
        'merchant_pep_score',
        'merchant_pep_response',
        'merchant_pep_flag',
        'merchant_pep_checked_at',

        /* 🛡 PEP screening — Signatory 2 (_adn) */
        'merchant_pep_client_id_adn',
        'merchant_pep_found_adn',
        'merchant_pep_risk_adn',
        'merchant_pep_alerts_adn',
        'merchant_pep_score_adn',
        'merchant_pep_response_adn',
        'merchant_pep_flag_adn',
        'merchant_pep_checked_at_adn'
    ];

    $data = ['application_id' => $row['id']];

    foreach ($fieldsToDecrypt as $f) {
        $data[$f] = isset($row[$f]) ? decryptData($row[$f]) : '';
    }


    return $data;
}

/* ============================================================
   📄 FETCH KYC PDF URL from business_documents
============================================================ */
function getAgreementPdfUrl($mysqli, $application_id)
{

    $stmt = $mysqli->prepare("SELECT app_file FROM business_documents WHERE application_id = ? LIMIT 1");
    $stmt->bind_param("s", $application_id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();

    if (!$row || empty($row['app_file'])) return '';

    /* 🔓 decrypt KMS */
    $url = decryptData($row['app_file']);

    /* agar decrypt fail ho ya empty ho → blank */
    if (!is_string($url) || stripos($url, 'http') !== 0) return '';

    return $url;
}

/* ============================================================
   🚀 PUSH HANDLER (AJAX POST)
============================================================ */
if (isset($_POST['action']) && $_POST['action'] === 'push') {

    header('Content-Type: application/json');

    $id = $_POST['id'] ?? '';
    if (!$id) {
        echo json_encode(['status' => 'error', 'message' => 'Missing ID']);
        exit;
    }

    $payload = getMerchantData($mysqli, $id);
    if (!$payload) {
        echo json_encode(['status' => 'error', 'message' => 'Merchant not found']);
        exit;
    }

    /* 🔥 KYC PDF URL (S3) — iframe se aata hai */
    $pdfUrl = trim($_POST['pdf_url'] ?? '');

    if (!$pdfUrl || !filter_var($pdfUrl, FILTER_VALIDATE_URL)) {
        echo json_encode(['status' => 'error', 'message' => 'KYC PDF URL missing']);
        exit;
    }

    $payload['app_file'] = $pdfUrl;

    /* 🚩 merchant_flag + flag_reason sirf UI show ke liye hai — payload me nahi bhejna */
    unset($payload['merchant_flag']);
    unset($payload['flag_reason']);

    /* 🛡 PEP fields sirf UI show ke liye — payload me nahi bhejna */
    foreach ([
        'merchant_pep_client_id','merchant_pep_found','merchant_pep_risk',
        'merchant_pep_alerts','merchant_pep_score','merchant_pep_response',
        'merchant_pep_flag','merchant_pep_checked_at',
        'merchant_pep_client_id_adn','merchant_pep_found_adn','merchant_pep_risk_adn',
        'merchant_pep_alerts_adn','merchant_pep_score_adn','merchant_pep_response_adn',
        'merchant_pep_flag_adn','merchant_pep_checked_at_adn'
    ] as $_pepKey) {
        unset($payload[$_pepKey]);
    }

    /* 🔥 ⚠️ YAHAN APNA PG URL DAAL DENA */
    $pgUrl = $_ENV['IMONEYPG_CALLBACK_URL'];

    /* 🔐 ENCRYPT FULL PAYLOAD VIA KMS */
    $encryptedPayload = encryptFullPayload($payload);

    if (!$encryptedPayload) {
        echo json_encode([
            'status'  => 'error',
            'message' => 'Payload encryption failed'
        ]);
        exit;
    }

    $apiBody = [
        "data" => $encryptedPayload
    ];

    $authToken = $_ENV['PAYLOAD_TOKEN'] ?? '';

    $curl = curl_init();
    curl_setopt_array($curl, [
        CURLOPT_URL            => $pgUrl,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($apiBody),
        CURLOPT_HTTPHEADER     => [
            'Authorization: Bearer ' . $authToken,
            'Content-Type: application/json',
            'Accept: application/json'
        ],
        CURLOPT_TIMEOUT => 30
    ]);

    $response = curl_exec($curl);
    $httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
    $curlErr  = curl_error($curl);
    curl_close($curl);

    /* 🚩 update merchant_flag + flag_reason based on push result */
    $pushedOk = (!$curlErr && $httpCode >= 200 && $httpCode < 300);

    try {

        if ($pushedOk) {
            $flagVal    = 'pushed';
            $reasonText = '';
        } else {
            $flagVal    = 'flagged';
            $reasonText = "Manual PG push failed · HTTP $httpCode"
                        . ($curlErr ? " · curl: $curlErr" : '')
                        . ($response ? " · resp: " . substr($response, 0, 200) : '');
        }

        $encFlag   = encryptData($flagVal);
        $encReason = !empty($reasonText) ? encryptData($reasonText) : '';

        $upd = $mysqli->prepare("UPDATE business_applications SET merchant_flag = ?, flag_reason = ? WHERE id = ?");
        if ($upd) {
            $upd->bind_param("sss", $encFlag, $encReason, $id);
            $upd->execute();
            $upd->close();
        }
    } catch (\Throwable $e) {
        error_log("[PG-FLAG-UPDATE] " . $e->getMessage());
    }

    if ($curlErr) {
        echo json_encode(['status' => 'error', 'message' => 'Connection failed: ' . $curlErr]);
        exit;
    }

    if ($httpCode >= 200 && $httpCode < 300) {
        echo json_encode([
            'status'  => 'success',
            'message' => 'Merchant + PDF pushed to PG successfully',
            'pg'      => json_decode($response, true)
        ]);
    } else {
        echo json_encode([
            'status'  => 'error',
            'message' => 'PG returned ' . $httpCode,
            'pg'      => $response
        ]);
    }
    exit;
}

/* ============================================================
   🌐 GET — render page
============================================================ */
$id = $_GET['id'] ?? '';
if (!$id) {
    echo "Invalid request — application ID missing";
    exit;
}

$data = getMerchantData($mysqli, $id);
if (!$data) {
    echo "Merchant not found";
    exit;
}

$data['app_file'] = getAgreementPdfUrl($mysqli, $data['application_id']);


?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <link rel="icon" href="../assets/images/imoneypayfav.jpg" type="image/png" />
    <!--plugins-->
    <title>PG Onboarding — <?= htmlspecialchars($data['businessname'] ?: $data['application_id']) ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
    <script src="https://unpkg.com/@lottiefiles/lottie-player@latest/dist/lottie-player.js"></script>
    <script
        src="https://unpkg.com/@lottiefiles/dotlottie-wc@0.9.14/dist/dotlottie-wc.js"
        type="module"></script>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Inter', sans-serif;
        }

        html,
        body {
            height: 100vh;
            overflow: hidden;
        }

        body {
            background: #f5f7fa;
            color: #0e1726;
        }

        /* ============ SHELL ============ */
        .shell {
            height: 100vh;
            display: grid;
            grid-template-columns: 0.78fr 1fr;
        }

        /* ============ LEFT (FIXED) ============ */
        .left {
            position: relative;
            overflow: hidden;
            color: #fff;
            padding: 40px 38px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            background: #0a1929;
        }

        .left::before {
            content: '';
            position: absolute;
            inset: 0;
            background-image: url('../assets/images/parrot.jpg');
            background-size: cover;
            background-position: center;
            /* opacity:.55; */
        }

        .left::after {
            content: '';
            position: absolute;
            inset: 0;
            background: linear-gradient(180deg, rgba(10, 25, 41, 0.12) 0%, rgba(0, 5, 10, 0.24) 50%);
        }

        .left>* {
            position: relative;
            z-index: 2;
        }

        .brand {
            font-size: 24px;
            font-weight: 800;
            letter-spacing: -.3px;
        }

        .brand .dot {
            color: #3b82f6;
        }

        /* Glass welcome card */
        .welcome-card {
            background: rgba(15, 23, 42, .45);
            backdrop-filter: blur(20px);
            -webkit-backdrop-filter: blur(20px);
            border: 1px solid rgba(255, 255, 255, .08);
            border-radius: 22px;
            padding: 24px 26px;
        }

        .w-tag {
            font-size: 13px;
            color: #cbd5e1;
            margin-bottom: 4px;
        }

        .w-name {
            font-size: 20px;
            font-weight: 700;
            color: #60a5fa;
            margin-bottom: 14px;
        }

        .w-title {
            font-size: 32px;
            font-weight: 800;
            line-height: 1.1;
            margin-bottom: 10px;
        }

        .w-sub {
            font-size: 13px;
            color: #cbd5e1;
            line-height: 1.6;
        }

        /* ============ RIGHT (SCROLL) ============ */
        .right {
            overflow-y: auto;
            background: #f8fafc;
            padding: 32px 40px;
        }

        .right::-webkit-scrollbar {
            width: 8px;
        }

        .right::-webkit-scrollbar-track {
            background: transparent;
        }

        .right::-webkit-scrollbar-thumb {
            background: #cbd5e1;
            border-radius: 10px;
        }

        .right::-webkit-scrollbar-thumb:hover {
            background: #94a3b8;
        }

        /* TOP ROW */
        .top-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 20px;
        }

        .top-row h1 {
            font-size: 20px;
            font-weight: 600;
            color: #0e1726;
        }

        .top-row .app-id {
            color: #2563eb;
            font-weight: 800;
        }

        .profile-chip {
            display: flex;
            align-items: center;
            gap: 10px;
            background: #fff;
            border: 1px solid #eef2f7;
            border-radius: 100px;
            padding: 5px 16px 5px 5px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, .04);
        }

        .profile-chip .avatar {
            width: 32px;
            height: 32px;
            border-radius: 50%;
            background: linear-gradient(135deg, #3b82f6, #1d4ed8);
            color: #fff;
            display: grid;
            place-items: center;
            font-weight: 700;
            font-size: 13px;
        }

        .profile-chip .meta {
            font-size: 11px;
            line-height: 1.3;
        }

        .profile-chip .meta div:first-child {
            color: #94a3b8;
        }

        .profile-chip .meta div:last-child {
            font-weight: 600;
            color: #0e1726;
            font-size: 12px;
        }

        /* APPLICATION CARD */
        .app-card {
            background: #fff;
            border: 1px solid #eef2f7;
            border-radius: 20px;
            padding: 24px 26px;
            box-shadow: 0 4px 20px rgba(15, 23, 42, .04);
            margin-bottom: 18px;
        }

        .app-card .small-label {
            font-size: 12px;
            color: #94a3b8;
            margin-bottom: 8px;
        }

        .app-card h2 {
            font-size: 26px;
            font-weight: 800;
            line-height: 1.2;
            margin-bottom: 6px;
        }

        .app-card .meta-line {
            font-size: 13px;
            color: #64748b;
            margin-bottom: 14px;
        }

        .status-pill {
            display: inline-block;
            background: #dbeafe;
            color: #1d4ed8;
            padding: 6px 14px;
            border-radius: 100px;
            font-size: 12px;
            font-weight: 600;
        }

        /* 🚩 merchant_flag badge — visual only */
        .flag-badge {
            display: inline-block;
            margin-left: 8px;
            padding: 6px 14px;
            border-radius: 100px;
            font-size: 12px;
            font-weight: 700;
            letter-spacing: .3px;
        }
        .flag-badge.pushed {
            background: #dcfce7;
            color: #15803d;
            box-shadow: 0 0 0 1px #86efac inset;
        }
        .flag-badge.flagged {
            background: #fee2e2;
            color: #b91c1c;
            box-shadow: 0 0 0 1px #fca5a5 inset;
        }
        .flag-badge.empty {
            background: #f1f5f9;
            color: #64748b;
            box-shadow: 0 0 0 1px #cbd5e1 inset;
        }

        /* 🚩 flag reason box */
        .flag-reason-box {
            margin-top: 12px;
            padding: 12px 14px;
            background: #fef2f2;
            border-left: 4px solid #ef4444;
            border-radius: 10px;
            font-size: 12.5px;
            color: #7f1d1d;
            line-height: 1.55;
        }
        .flag-reason-box .lbl {
            font-size: 10px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.8px;
            color: #b91c1c;
            display: block;
            margin-bottom: 4px;
        }
        .flag-reason-box ul {
            margin: 0;
            padding-left: 18px;
        }
        .flag-reason-box ul li {
            margin: 2px 0;
        }

        /* 📋 DB values dump (inside flag reason) */
        .db-values {
            margin-top: 12px;
            padding-top: 10px;
            border-top: 1px dashed #fca5a5;
        }
        .db-values .lbl-sub {
            font-size: 10px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.6px;
            color: #92400e;
            display: block;
            margin-bottom: 8px;
        }
        .db-values-table {
            width: 100%;
            border-collapse: collapse;
            background: #fff;
            border-radius: 8px;
            overflow: hidden;
            border: 1px solid #fecaca;
        }
        .db-values-table tr {
            border-bottom: 1px solid #fee2e2;
        }
        .db-values-table tr:last-child {
            border-bottom: none;
        }
        .db-values-table td {
            padding: 6px 10px;
            font-size: 11.5px;
            font-family: 'JetBrains Mono', 'Courier New', monospace;
        }
        .db-values-table td.k {
            color: #64748b;
            font-weight: 600;
            width: 35%;
            background: #fef9f9;
        }
        .db-values-table td.v {
            color: #0f172a;
            font-weight: 500;
            word-break: break-all;
        }

        /* PUSH BUTTON — blue glowing */
        .push-btn {
            width: 100%;
            padding: 15px 24px;
            border: none;
            border-radius: 14px;
            background: linear-gradient(135deg, #3b82f6 0%, #1d4ed8 100%);
            color: #fff;
            font-size: 15px;
            font-weight: 600;
            cursor: pointer;
            transition: .25s ease;
            margin-bottom: 22px;
            box-shadow:
                0 0 0 1px rgba(59, 130, 246, .30),
                0 12px 24px rgba(59, 130, 246, .40),
                0 24px 48px rgba(59, 130, 246, .22);
        }

        .push-btn:hover {
            transform: translateY(-2px);
            box-shadow:
                0 0 0 1px rgba(59, 130, 246, .45),
                0 18px 32px rgba(59, 130, 246, .50),
                0 30px 60px rgba(59, 130, 246, .32);
        }

        .push-btn:disabled {
            background: #cbd5e1;
            box-shadow: none;
            cursor: not-allowed;
        }

        /* SECTION HEAD */
        .section-head {
            display: flex;
            align-items: center;
            gap: 10px;
            margin: 18px 0 10px;
            font-size: 11px;
            font-weight: 700;
            color: #64748b;
            text-transform: uppercase;
            letter-spacing: 1px;
        }

        .section-head::after {
            content: '';
            flex: 1;
            height: 1px;
            background: linear-gradient(to right, #e2e8f0, transparent);
        }

        /* INFO GRID */
        .info-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
            margin-bottom: 12px;
        }

        .info-grid.full {
            grid-template-columns: 1fr;
        }

        .info-item {
            background: #fff;
            border: 1px solid #eef2f7;
            border-radius: 12px;
            padding: 12px 14px;
            transition: .2s ease;
        }

        .info-item:hover {
            border-color: #cbd5e1;
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(0, 0, 0, .03);
        }

        .info-label {
            font-size: 10px;
            font-weight: 700;
            color: #94a3b8;
            text-transform: uppercase;
            letter-spacing: 1px;
            margin-bottom: 4px;
        }

        .info-value {
            font-size: 13px;
            font-weight: 600;
            color: #0e1726;
            word-break: break-word;
        }

        .info-value.empty {
            color: #cbd5e1;
            font-style: italic;
            font-weight: 400;
        }

        /* OVERLAY */
        .overlay {
            position: fixed;
            inset: 0;
            background: rgba(15, 23, 42, .6);
            backdrop-filter: blur(8px);
            display: none;
            align-items: center;
            justify-content: center;
            z-index: 999;
        }

        .overlay.show {
            display: flex;
        }

        .overlay-card {
            background: #fff;
            padding: 32px 44px;
            border-radius: 22px;
            text-align: center;
            box-shadow: 0 30px 70px rgba(0, 0, 0, .25);
            /* min-width:280px; */
        }

        /* .overlay-card { width:140px; height:140px; margin:0 auto; } */
        .ovl-text {
            margin-top: 4px;
            font-size: 15px;
            font-weight: 600;
            color: #0e1726;
        }

        .ovl-sub {
            margin-top: 4px;
            font-size: 13px;
            color: #64748b;
        }

        /* TOAST */
        .toast {
            position: fixed;
            top: 30px;
            right: 30px;
            padding: 14px 20px;
            border-radius: 14px;
            background: #fff;
            box-shadow: 0 20px 50px rgba(0, 0, 0, .15);
            display: none;
            align-items: center;
            gap: 12px;
            min-width: 280px;
            z-index: 1000;
            animation: slideIn .3s ease;
        }

        .toast.show {
            display: flex;
        }

        .toast.success {
            border-left: 4px solid #10b981;
        }

        .toast.error {
            border-left: 4px solid #ef4444;
        }

        .toast-icon {
            font-size: 20px;
        }

        .toast-text {
            font-size: 13px;
            font-weight: 500;
            color: #0e1726;
        }

        @keyframes slideIn {
            from {
                transform: translateX(20px);
                opacity: 0;
            }

            to {
                transform: translateX(0);
                opacity: 1;
            }
        }

        @media (max-width: 900px) {
            .shell {
                grid-template-columns: 1fr;
            }

            .left {
                display: none;
            }
        }


        /* ============ TECH BLOOM ANIMATION ============ */
        .tech-bloom {
            --c1: #3b82f6;
            --c2: #60a5fa;
            --c3: #1d4ed8;
            position: relative;
            width: 160px;
            height: 160px;
            margin: 0 auto;
        }

        /* breathing aura background */
        .tech-bloom .aura {
            position: absolute;
            inset: -20px;
            border-radius: 50%;
            background: radial-gradient(circle, rgba(59, 130, 246, 0.25) 0%, transparent 60%);
            animation: tb-aura 2.5s ease-in-out infinite;
        }

        /* slow orbiting dashed ring */
        .tech-bloom .ring {
            position: absolute;
            inset: 22px;
            border: 1px dashed rgba(59, 130, 246, 0.35);
            border-radius: 50%;
            animation: tb-spin 14s linear infinite;
        }

        /* petals container — slowly rotates as a wheel */
        .tech-bloom .petals {
            position: absolute;
            inset: 0;
            animation: tb-spin 8s linear infinite;
        }

        /* each petal/leaf */
        .tech-bloom .petals span {
            position: absolute;
            bottom: 50%;
            left: 50%;
            width: 10px;
            height: 44px;
            margin-left: -5px;
            background: linear-gradient(180deg, transparent 0%, var(--c2) 40%, var(--c1) 100%);
            border-radius: 100% 100% 8% 8% / 90% 90% 30% 30%;
            transform-origin: 50% 100%;
            transform: rotate(calc(var(--i) * 45deg));
            filter: blur(0.4px);
            animation: tb-petal 2s ease-in-out infinite;
            animation-delay: calc(var(--i) * 0.1s);
        }

        /* glowing core */
        .tech-bloom .core {
            position: absolute;
            top: 50%;
            left: 50%;
            width: 22px;
            height: 22px;
            background: radial-gradient(circle, #fff 0%, var(--c2) 55%, var(--c3) 100%);
            border-radius: 50%;
            transform: translate(-50%, -50%);
            box-shadow:
                0 0 22px rgba(59, 130, 246, .85),
                0 0 50px rgba(59, 130, 246, .5),
                0 0 80px rgba(59, 130, 246, .25);
            animation: tb-core 1.5s ease-in-out infinite;
        }

        @keyframes tb-spin {
            to {
                transform: rotate(360deg);
            }
        }

        @keyframes tb-petal {

            0%,
            100% {
                opacity: 0.3;
                transform: rotate(calc(var(--i) * 45deg)) scaleY(0.85);
            }

            50% {
                opacity: 1;
                transform: rotate(calc(var(--i) * 45deg)) scaleY(1.1);
            }
        }

        @keyframes tb-aura {

            0%,
            100% {
                opacity: 0.6;
                transform: scale(1);
            }

            50% {
                opacity: 1;
                transform: scale(1.1);
            }
        }

        @keyframes tb-core {

            0%,
            100% {
                transform: translate(-50%, -50%) scale(1);
                box-shadow: 0 0 22px rgba(59, 130, 246, .75), 0 0 50px rgba(59, 130, 246, .4);
            }

            50% {
                transform: translate(-50%, -50%) scale(1.2);
                box-shadow: 0 0 35px rgba(59, 130, 246, 1), 0 0 70px rgba(59, 130, 246, .65), 0 0 100px rgba(59, 130, 246, .3);
            }
        }

        /* PROGRESS BAR */
        .progress-wrap {
            width: 100%;
            height: 6px;
            background: #eef2f7;
            border-radius: 100px;
            overflow: hidden;
            margin-top: 18px;
        }

        .progress-bar {
            height: 100%;
            width: 0%;
            background: linear-gradient(90deg, #3b82f6, #1d4ed8);
            transition: width 0.6s ease;
            border-radius: 100px;
            box-shadow: 0 0 12px rgba(59, 130, 246, .6);
        }

        .progress-percent {
            margin-top: 8px;
            font-size: 12px;
            font-weight: 700;
            color: #3b82f6;
        }
    
        /* ============================================================
           🛡 PEP SCREENING SECTION
        ============================================================ */
        .pep-section {
            background: #fff;
            border-radius: 18px;
            border: 1px solid #eef2f7;
            padding: 20px 22px;
            margin-bottom: 18px;
            box-shadow: 0 4px 20px rgba(11,18,32,0.04);
        }
        .pep-section-head {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 16px;
        }
        .pep-section-head h3 {
            font-size: 16px;
            font-weight: 800;
            color: #0e1726;
            margin: 0;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .pep-section-head .pep-pin {
            width: 4px; height: 18px;
            border-radius: 4px;
            background: linear-gradient(180deg, #f59e0b, #d97706);
        }
        .pep-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 14px;
        }
        @media (max-width: 900px) {
            .pep-grid { grid-template-columns: 1fr; }
        }
        .pep-card {
            background: #f8fafc;
            border: 1px solid #e6eaf2;
            border-radius: 14px;
            padding: 16px;
            position: relative;
            overflow: hidden;
        }
        .pep-card-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            margin-bottom: 12px;
        }
        .pep-card-title {
            font-size: 11px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 1px;
            color: #64748b;
        }
        .pep-flag-badge {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 4px 12px;
            border-radius: 100px;
            font-size: 10.5px;
            font-weight: 800;
            letter-spacing: 0.4px;
        }
        .pep-flag-badge.f-flagged {
            background: #fee2e2; color: #b91c1c;
            box-shadow: 0 0 0 1px #fca5a5 inset;
        }
        .pep-flag-badge.f-review {
            background: #fef3c7; color: #92400e;
            box-shadow: 0 0 0 1px #fde68a inset;
        }
        .pep-flag-badge.f-safe {
            background: #dcfce7; color: #15803d;
            box-shadow: 0 0 0 1px #86efac inset;
        }
        .pep-flag-badge.f-empty {
            background: #f1f5f9; color: #94a3b8;
        }
        .pep-meta-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 8px;
            margin-bottom: 12px;
        }
        .pep-meta {
            background: #fff;
            border: 1px solid #eef2f7;
            border-radius: 10px;
            padding: 8px 10px;
        }
        .pep-meta-label {
            font-size: 9.5px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: #94a3b8;
            font-weight: 700;
        }
        .pep-meta-value {
            font-size: 12.5px;
            font-weight: 700;
            color: #0e1726;
            margin-top: 2px;
            word-break: break-all;
        }
        .pep-meta-value.risk-LOW    { color: #15803d; }
        .pep-meta-value.risk-MEDIUM { color: #d97706; }
        .pep-meta-value.risk-HIGH   { color: #b91c1c; }
        .pep-resp-toggle {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 6px 12px;
            background: #fff;
            border: 1px solid #eef2f7;
            border-radius: 8px;
            font-size: 11px;
            font-weight: 700;
            color: #475569;
            cursor: pointer;
            transition: 0.2s;
        }
        .pep-resp-toggle:hover {
            background: #f1f5f9;
            border-color: #cbd5e1;
        }
        .pep-resp-toggle i { font-size: 14px; }
        .pep-resp-body {
            display: none;
            margin-top: 10px;
            background: #0f172a;
            color: #e2e8f0;
            padding: 12px 14px;
            border-radius: 10px;
            font-family: 'JetBrains Mono', monospace;
            font-size: 11px;
            line-height: 1.55;
            max-height: 260px;
            overflow: auto;
            white-space: pre-wrap;
            word-break: break-all;
        }
        .pep-resp-body.show { display: block; }
        .pep-resp-body::-webkit-scrollbar { width: 8px; }
        .pep-resp-body::-webkit-scrollbar-thumb {
            background: #475569; border-radius: 6px;
        }
        .pep-empty-state {
            text-align: center;
            padding: 30px 20px;
            color: #94a3b8;
        }
        .pep-empty-state i {
            font-size: 32px;
            color: #cbd5e1;
            display: block;
            margin-bottom: 8px;
        }

    </style>
</head>

<body>

    <div class="shell">

        <!-- ============ LEFT FIXED ============ -->
        <div class="left">

            <div class="brand">iMoney<span class="dot">PG</span></div>

            <div class="welcome-card">
                <div class="w-tag">Welcome,</div>
                <div class="w-name">PG Admin</div>
                <div class="w-title">Seamless<br>Onboarding</div>
                <div class="w-sub">
                    Encrypted merchant data, decrypted on-the-fly and pushed to the payment gateway —
                    fast, secure, traceable.
                </div>
            </div>

        </div>

        <!-- ============ RIGHT SCROLLABLE ============ -->
        <div class="right">

            <!-- top row -->
            <div class="top-row">
                <h1>Your Application: <span class="app-id">#<?= htmlspecialchars($data['application_id']) ?></span></h1>
                <div class="profile-chip">
                    <div class="avatar">A</div>
                    <div class="meta">
                        <div>Hello</div>
                        <div>Admin</div>
                    </div>
                </div>
            </div>

            <!-- application card -->
            <div class="app-card">
                <div class="small-label">Application ID · #<?= htmlspecialchars($data['application_id']) ?></div>
                <h2><?= htmlspecialchars($data['businessname'] ?: 'Unnamed Business') ?></h2>
                <div class="meta-line">
                    GSTIN: <?= htmlspecialchars($data['gstin'] ?: '—') ?>
                    &nbsp;·&nbsp;
                    Entity: <?= htmlspecialchars($data['entity'] ?: '—') ?>
                </div>
                <span class="status-pill">Ready to push to PG</span>

                <?php
                    /* 🚩 merchant_flag badge — visual only, NOT sent to PG */
                    $flagRaw   = strtolower(trim($data['merchant_flag'] ?? ''));
                    $flagClass = 'empty';
                    $flagLabel = 'NOT PROCESSED';

                    if ($flagRaw === 'pushed') {
                        $flagClass = 'pushed';
                        $flagLabel = '✓ PUSHED TO PG';
                    } elseif ($flagRaw === 'flagged') {
                        $flagClass = 'flagged';
                        $flagLabel = '⚠ FLAGGED';
                    }
                ?>
                <span class="flag-badge <?= $flagClass ?>"><?= $flagLabel ?></span>

                <?php
                    /* 🚩 flag reason — only show if flagged */
                    $flagReason = trim($data['flag_reason'] ?? '');
                    if ($flagClass === 'flagged' && $flagReason !== ''):

                        /* split reason into errors + DB values dump */
                        $dbValuesBlock = '';
                        $errorsBlock   = $flagReason;

                        if (preg_match('/\|\s*\[DB VALUES\]\s*(.+)$/', $flagReason, $m)) {
                            $dbValuesBlock = trim($m[1]);
                            $errorsBlock   = trim(substr($flagReason, 0, strpos($flagReason, '| [DB VALUES]')));
                        }

                        $reasonList = array_filter(array_map('trim', explode('|', $errorsBlock)));

                        /* parse db values into key=value pairs */
                        $valuePairs = [];
                        if ($dbValuesBlock !== '') {
                            foreach (explode(',', $dbValuesBlock) as $pair) {
                                $pair = trim($pair);
                                if (strpos($pair, '=') !== false) {
                                    [$k, $v] = array_map('trim', explode('=', $pair, 2));
                                    $valuePairs[$k] = $v;
                                }
                            }
                        }
                ?>
                <div class="flag-reason-box">

                    <span class="lbl">⚠ Flag Reason</span>

                    <?php if (count($reasonList) > 1): ?>
                        <ul>
                            <?php foreach ($reasonList as $r): ?>
                                <li><?= htmlspecialchars($r) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    <?php else: ?>
                        <?= htmlspecialchars($errorsBlock) ?>
                    <?php endif; ?>

                    <?php if (!empty($valuePairs)): ?>
                        <div class="db-values">
                            <span class="lbl-sub">📋 Actual DB Values (decrypted)</span>
                            <table class="db-values-table">
                                <?php foreach ($valuePairs as $k => $v): ?>
                                    <tr>
                                        <td class="k"><?= htmlspecialchars($k) ?></td>
                                        <td class="v"><?= htmlspecialchars($v) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </table>
                        </div>
                    <?php endif; ?>

                </div>
                <?php endif; ?>
            </div>

            <!-- 🛡 PEP SCREENING SECTION -->
            <?php
                /* renderer — pass suffix '' for Sig1 or '_adn' for Sig2 */
                $pepRender = function($suffix, $title) use ($data) {
                    $get = function($k) use ($data, $suffix) {
                        return trim($data['merchant_pep_' . $k . $suffix] ?? '');
                    };

                    $flag      = strtolower($get('flag'));
                    $found     = strtolower($get('found'));
                    $risk      = strtoupper($get('risk'));
                    $alerts    = $get('alerts');
                    $score     = $get('score');
                    $clientId  = $get('client_id');
                    $checkedAt = $get('checked_at');
                    $rawResp   = $get('response');

                    if ($flag === '' && $clientId === '') {
                        ?>
                        <div class="pep-card">
                            <div class="pep-card-head">
                                <div class="pep-card-title"><?= htmlspecialchars($title) ?></div>
                                <span class="pep-flag-badge f-empty">Not Set</span>
                            </div>
                            <div class="pep-empty-state">
                                <i class="bx bx-shield-x"></i>
                                PEP screening not performed yet
                            </div>
                        </div>
                        <?php
                        return;
                    }

                    $flagCls = 'f-empty';   $flagTxt = 'Not Set';
                    if      ($flag === 'flagged')      { $flagCls = 'f-flagged'; $flagTxt = '⚠ Flagged'; }
                    elseif  ($flag === 'under_review') { $flagCls = 'f-review';  $flagTxt = 'Under Review'; }
                    elseif  ($flag === 'safe')         { $flagCls = 'f-safe';    $flagTxt = '✓ Safe'; }

                    $checkedFmt = '';
                    if ($checkedAt && $checkedAt !== '0000-00-00 00:00:00') {
                        $t = strtotime($checkedAt);
                        $checkedFmt = $t ? date('d M Y · h:i A', $t) : $checkedAt;
                    }

                    $prettyJson = '';
                    if ($rawResp !== '') {
                        $decoded = json_decode($rawResp, true);
                        $prettyJson = is_array($decoded)
                            ? json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
                            : $rawResp;
                    }
                    $toggleId = 'pep_resp_' . ($suffix !== '' ? 'adn' : 'sig1');
                    ?>
                    <div class="pep-card">
                        <div class="pep-card-head">
                            <div class="pep-card-title"><?= htmlspecialchars($title) ?></div>
                            <span class="pep-flag-badge <?= $flagCls ?>"><?= $flagTxt ?></span>
                        </div>

                        <div class="pep-meta-grid">
                            <div class="pep-meta">
                                <div class="pep-meta-label">Found</div>
                                <div class="pep-meta-value"><?= $found !== '' ? strtoupper(htmlspecialchars($found)) : 'Not Set' ?></div>
                            </div>
                            <div class="pep-meta">
                                <div class="pep-meta-label">Risk Level</div>
                                <div class="pep-meta-value risk-<?= htmlspecialchars($risk) ?>"><?= $risk !== '' ? htmlspecialchars($risk) : 'Not Set' ?></div>
                            </div>
                            <div class="pep-meta">
                                <div class="pep-meta-label">Total Alerts</div>
                                <div class="pep-meta-value"><?= $alerts !== '' ? htmlspecialchars($alerts) : '0' ?></div>
                            </div>
                            <div class="pep-meta">
                                <div class="pep-meta-label">Top Match Score</div>
                                <div class="pep-meta-value"><?= $score !== '' ? htmlspecialchars($score) : '0' ?></div>
                            </div>
                            <div class="pep-meta" style="grid-column: span 2">
                                <div class="pep-meta-label">PEP Client ID</div>
                                <div class="pep-meta-value" style="font-family:'JetBrains Mono',monospace;font-size:11px"><?= $clientId !== '' ? htmlspecialchars($clientId) : 'Not Set' ?></div>
                            </div>
                            <div class="pep-meta" style="grid-column: span 2">
                                <div class="pep-meta-label">Last Checked</div>
                                <div class="pep-meta-value"><?= $checkedFmt !== '' ? htmlspecialchars($checkedFmt) : 'Not Set' ?></div>
                            </div>
                        </div>

                        <?php if ($prettyJson !== ''): ?>
                            <button type="button" class="pep-resp-toggle" onclick="document.getElementById('<?= $toggleId ?>').classList.toggle('show')">
                                <i class="bx bx-code-curly"></i> View Raw Response
                            </button>
                            <div class="pep-resp-body" id="<?= $toggleId ?>"><?= htmlspecialchars($prettyJson) ?></div>
                        <?php endif; ?>
                    </div>
                    <?php
                };
            ?>

            <div class="pep-section">
                <div class="pep-section-head">
                    <span class="pep-pin"></span>
                    <h3><i class="bx bx-shield-quarter" style="color:#d97706;font-size:22px"></i> PEP Screening · DigiShield</h3>
                </div>
                <div class="pep-grid">
                    <?php $pepRender('',     'Signatory 1'); ?>
                    <?php $pepRender('_adn', 'Signatory 2'); ?>
                </div>
            </div>

            <!-- push button -->
            <button id="pushBtn" class="push-btn" onclick="pushToPG()">
                Push to Payment Gateway →
            </button>

            <!-- ===== BUSINESS INFO ===== -->
            <div class="section-head">Business Info</div>

            <?php
            $rows = [
                ['Business Name',  $data['businessname']],
                ['Entity Type',    $data['entity']],
                ['Applicant',      $data['applicantname'] ?: $data['fullname']],
                ['Business PAN',   $data['pan']],
                ['GSTIN',          $data['gstin']],
                ['Personal PAN',   $data['pannumber']],
            ];
            ?>
            <div class="info-grid">
                <?php foreach ($rows as $r): ?>
                    <div class="info-item">
                        <div class="info-label"><?= htmlspecialchars($r[0]) ?></div>
                        <div class="info-value <?= $r[1] ? '' : 'empty' ?>">
                            <?= $r[1] ? htmlspecialchars($r[1]) : '— not provided —' ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <!-- ===== CONTACT ===== -->
            <div class="section-head">Contact</div>
            <div class="info-grid">
                <?php
                $contact = [
                    ['Email',           $data['personalemail']],
                    ['Mobile',          $data['number']],
                    ['Business Number', $data['businessnumber']],
                    ['Support Email',   $data['supportemail']],
                ];
                foreach ($contact as $r): ?>
                    <div class="info-item">
                        <div class="info-label"><?= htmlspecialchars($r[0]) ?></div>
                        <div class="info-value <?= $r[1] ? '' : 'empty' ?>">
                            <?= $r[1] ? htmlspecialchars($r[1]) : '— not provided —' ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <!-- ===== ADDRESS ===== -->
            <div class="section-head">Address</div>
            <div class="info-grid full">
                <div class="info-item">
                    <div class="info-label">Registered Address</div>
                    <div class="info-value <?= $data['registeredbsuiness'] ? '' : 'empty' ?>">
                        <?= $data['registeredbsuiness'] ? htmlspecialchars($data['registeredbsuiness']) : '— not provided —' ?>
                    </div>
                </div>
                <div class="info-item">
                    <div class="info-label">Operating Address</div>
                    <div class="info-value <?= $data['operatingaddress'] ? '' : 'empty' ?>">
                        <?= $data['operatingaddress'] ? htmlspecialchars($data['operatingaddress']) : '— not provided —' ?>
                    </div>
                </div>
            </div>

            <!-- ===== BANK ===== -->
            <div class="section-head">Bank Details</div>
            <div class="info-grid">
                <div class="info-item">
                    <div class="info-label">Account Holder</div>
                    <div class="info-value <?= $data['accountname'] ? '' : 'empty' ?>">
                        <?= $data['accountname'] ?: '— not provided —' ?>
                    </div>
                </div>
                <div class="info-item">
                    <div class="info-label">Account Number</div>
                    <div class="info-value <?= $data['accountnumber'] ? '' : 'empty' ?>">
                        <?= $data['accountnumber'] ?: '— not provided —' ?>
                    </div>
                </div>
                <div class="info-item">
                    <div class="info-label">IFSC</div>
                    <div class="info-value <?= $data['ifsccode'] ? '' : 'empty' ?>">
                        <?= $data['ifsccode'] ?: '— not provided —' ?>
                    </div>
                </div>
                <div class="info-item">
                    <div class="info-label">Bank · Branch</div>
                    <div class="info-value">
                        <?= htmlspecialchars(($data['bankname'] ?: '—') . ' · ' . ($data['branchname'] ?: '—')) ?>
                    </div>
                </div>
            </div>
            <div class="section-head">Agreement PDF</div>
            <div class="info-grid full">
                <div class="info-item">
                    <div class="info-label">KYC Agreement PDF (S3)</div>
                    <div class="info-value <?= $data['app_file'] ? '' : 'empty' ?>" id="agreementPdfRow">
                        <?php if ($data['app_file']): ?>
                            <a href="<?= htmlspecialchars($data['app_file']) ?>" target="_blank"
                                style="color:#2563eb;text-decoration:none;word-break:break-all;">
                                📄 <?= htmlspecialchars($data['app_file']) ?>
                            </a>
                        <?php else: ?>
                            — not generated yet —
                        <?php endif; ?>
                    </div>
                </div>
            </div>

        </div>
    </div>

    <!-- LOADING OVERLAY -->
    <div class="overlay" id="overlay">
        <div class="overlay-card">
            <dotlottie-wc
                src="https://lottie.host/56bf4654-8dde-45da-b66b-790bb8e024ec/2inlJWX8eV.lottie"
                style="width: 300px;height: 300px"
                autoplay
                loop></dotlottie-wc>

            <!-- <div class="tech-bloom">
    <div class="aura"></div>
    <div class="ring"></div>
    <div class="petals">
        <span style="--i:0"></span>
        <span style="--i:1"></span>
        <span style="--i:2"></span>
        <span style="--i:3"></span>
        <span style="--i:4"></span>
        <span style="--i:5"></span>
        <span style="--i:6"></span>
        <span style="--i:7"></span>
    </div>
    <div class="core"></div>
</div> -->
            <div class="ovl-text">Pushing merchant to PG...</div>
            <div class="ovl-sub">This usually takes a few seconds</div>

            <!-- ////// -->
            <!-- 🔥 PROGRESS BAR -->
            <div class="progress-wrap">
                <div class="progress-bar" id="progressBar"></div>
            </div>
            <div class="progress-percent" id="progressPercent">0%</div>
            <!-- //////// -->
        </div>
    </div>

    <!-- TOAST -->
    <div class="toast" id="toast">
        <div class="toast-icon" id="toastIcon">✅</div>
        <div class="toast-text" id="toastText"></div>
    </div>


    <script>
        /* 🔥 progress helper */
        function setProgress(pct, text, sub) {
            const bar = document.getElementById('progressBar');
            const pctEl = document.getElementById('progressPercent');
            if (bar) bar.style.width = pct + '%';
            if (pctEl) pctEl.innerText = pct + '%';
            if (text) document.querySelector('.ovl-text').innerText = text;
            if (sub) document.querySelector('.ovl-sub').innerText = sub;
        }

        let progressTimer = null;

        function autoTickProgress(from, to, durationMs) {
            clearInterval(progressTimer);
            let current = from;
            const step = (to - from) / (durationMs / 200);

            progressTimer = setInterval(() => {
                current += step;
                if (current >= to) {
                    current = to;
                    clearInterval(progressTimer);
                }
                document.getElementById('progressBar').style.width = Math.floor(current) + '%';
                document.getElementById('progressPercent').innerText = Math.floor(current) + '%';
            }, 200);
        }


        async function pushToPG() {

            const btn = document.getElementById('pushBtn');
            const overlay = document.getElementById('overlay');

            btn.disabled = true;
            btn.innerText = 'Generating PDF...';
            overlay.classList.add('show');

            /* 🔥 reset + start progress */
            setProgress(5, 'Generating KYC PDF...', 'Merging documents · saving to S3');
            autoTickProgress(5, 65, 25000); // slowly fill 5% → 65% over 25 sec (PDF gen phase)

            const appId = <?= json_encode($data['application_id']) ?>;

            try {
                const pdfUrl = await generateAndUploadPdf(appId);

                clearInterval(progressTimer);

                if (!pdfUrl) {
                    overlay.classList.remove('show');
                    showToast('error', '⚠️', 'PDF generation failed');
                    btn.disabled = false;
                    btn.innerText = 'Push to Payment Gateway →';
                    return;
                }

                /* 🔥 STEP 2 — push to PG */
                setProgress(75, 'Uploading complete', 'PDF saved on S3');
                autoTickProgress(75, 95, 8000); // 75% → 95% slowly

                btn.innerText = 'Pushing...';
                document.querySelector('.ovl-text').innerText = 'Pushing to PG...';
                document.querySelector('.ovl-sub').innerText = 'Sending merchant data + agreement PDF';

                const fd = new FormData();
                fd.append('action', 'push');
                fd.append('id', appId);
                fd.append('pdf_url', pdfUrl);

                const res = await fetch(location.pathname, {
                    method: 'POST',
                    body: fd
                });
                const json = await res.json();

                clearInterval(progressTimer);
                setProgress(100, 'Done!', 'Push completed');

                /* short delay so user sees 100% */
                await new Promise(r => setTimeout(r, 500));

                overlay.classList.remove('show');

                if (json.status === 'success') {

                    /* live update agreement PDF row */
                    const row = document.getElementById('agreementPdfRow');
                    if (row && pdfUrl) {
                        row.classList.remove('empty');
                        row.innerHTML = `<a href="${pdfUrl}" target="_blank"
                    style="color:#2563eb;text-decoration:none;word-break:break-all;">
                    📄 ${pdfUrl}
                </a>`;
                    }

                    showToast('success', '✅', json.message || 'Pushed successfully');
                } else {
                    showToast('error', '⚠️', json.message || 'Push failed');
                }

            } catch (err) {
                clearInterval(progressTimer);
                overlay.classList.remove('show');
                showToast('error', '⚠️', 'Something went wrong');
            } finally {
                btn.disabled = false;
                btn.innerText = 'Push to Payment Gateway →';
            }
        }

        /* 🔥 hidden iframe → merchant_application.php → S3 upload → postMessage */
        function generateAndUploadPdf(appId) {

            return new Promise((resolve) => {

                const iframe = document.createElement('iframe');
                iframe.style.position = 'absolute';
                iframe.style.width = '1200px';
                iframe.style.height = '1px';
                iframe.style.left = '-9999px';
                iframe.style.opacity = '0';
                iframe.src = '../merchants/merchant_application.php?id=' +
                    encodeURIComponent(appId) + '&auto_pdf_upload=1';

                /* 90s safety timeout */
                const timeout = setTimeout(() => {
                    window.removeEventListener('message', handler);
                    iframe.remove();
                    resolve(null);
                }, 90000);

                function handler(ev) {
                    const m = ev.data || {};
                    if (m.type !== 'kyc_pdf_uploaded') return;

                    clearTimeout(timeout);
                    window.removeEventListener('message', handler);
                    iframe.remove();

                    if (m.status === 'success' && m.url) {
                        resolve(m.url);
                    } else {
                        resolve(null);
                    }
                }

                window.addEventListener('message', handler);
                document.body.appendChild(iframe);
            });
        }

        function showToast(type, icon, text) {
            const toast = document.getElementById('toast');
            document.getElementById('toastIcon').innerText = icon;
            document.getElementById('toastText').innerText = text;
            toast.className = 'toast show ' + type;
            setTimeout(() => toast.classList.remove('show'), 4000);
        }
    </script>

</body>

</html>