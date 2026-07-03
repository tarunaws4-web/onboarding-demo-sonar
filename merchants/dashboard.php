<?php

session_start();

error_reporting(0);
include '../db.php';

include '../auth/kms/kms_config.php';

/* Channel partner — lookup parent channel info for the welcome banner */
require_once __DIR__ . '/../lib/channel_helper.php';
chc_ensure_schema($mysqli);

/* Settings — channel-partner view controls */
require_once __DIR__ . '/../lib/settings_helper.php';
$cpViewOn = setting_is_on('cp_view_submerchants');

/* =========================
   🔐 DECRYPT FUNCTION
========================= */
function decryptValue($data)
{
    if (empty($data))
        return '';

    global $kmsClient;

    $decoded = json_decode(base64_decode($data), true);

    if (is_array($decoded) && isset($decoded['key'])) {
        try {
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

            if ($decrypted !== false && !empty($decrypted)) {
                return $decrypted;
            }

        } catch (\Throwable $e) {
        }
    }

    return $data;
}

/* =========================
   🔥 SMART DECRYPT ARRAY
========================= */
function decryptArray($data)
{
    if (!is_array($data))
        return $data;

    foreach ($data as $key => $value) {
        if (!empty($value) && is_string($value)) {

            // 🔥 only decrypt if looks encrypted
            if (strlen($value) > 50) {
                $data[$key] = decryptValue($value);
            } else {
                $data[$key] = $value;
            }
        }
    }

    return $data;
}

/* =========================
   🔗 S3 SIGNED URL
========================= */
function getSignedUrl($fileKey)
{
    if (empty($fileKey))
        return null;

    include '../auth/aws_config.php';

    try {
        $fileKey = decryptValue($fileKey);

        if (strpos($fileKey, 'https://') === 0) {
            $parsedUrl = parse_url($fileKey);
            $fileKey = ltrim($parsedUrl['path'], '/');
        }

        $cmd = $s3->getCommand('GetObject', [
            'Bucket' => $bucket,
            'Key' => $fileKey
        ]);

        $request = $s3->createPresignedRequest($cmd, '+15 minutes');
        return (string) $request->getUri();

    } catch (Exception $e) {
        return null;
    }
}

/* =========================
   🖼 FILE PREVIEW
========================= */
function renderFilePreview($fileUrl)
{
    if (!$fileUrl)
        return '';

    $fileUrl = decryptValue($fileUrl);

    $ext = strtolower(pathinfo(parse_url($fileUrl, PHP_URL_PATH), PATHINFO_EXTENSION));

    if (in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'])) {
        return '<img src="' . htmlspecialchars($fileUrl) . '" style="max-width:100%;border:1px solid #ccc;border-radius:8px;">';
    } elseif ($ext === 'pdf') {
        return '<iframe src="' . htmlspecialchars($fileUrl) . '" style="width:100%;height:400px;border:1px solid #ccc;"></iframe>';
    } else {
        return '<a href="' . htmlspecialchars($fileUrl) . '" target="_blank">Download File</a>';
    }
}

/* =========================
   🔐 SESSION CHECK
========================= */


if (!isset($_SESSION['merchant_info']) || !isset($_SESSION['merchant_info']['username'])) {
    header("Location: merchant_login.php");
    exit();
}

/* 🔐 Block + session-validity guard (handles force-logout + block) */
require_once __DIR__ . '/_block_session_guard.php';
$IS_BLOCKED = $GLOBALS['MERCHANT_BLOCKED'] ?? false;

/* =========================
   🔥 SESSION DATA
========================= */
$sessionEncEmail = $_SESSION['merchant_info']['email'] ?? '';
// echo $sessionEncEmail;
$merchantuseremail = decryptValue($sessionEncEmail);
// echo $merchantuseremail;

// echo $username;
$username = decryptValue($_SESSION['merchant_info']['username']);
// echo $username;
$merchantphone = decryptValue($_SESSION['merchant_info']['phone']);
$sessionMerchantId = $_SESSION['merchant_info']['merchant_id'];

/* =========================
   🔍 FETCH MERCHANT (FIXED)
========================= */
$stmt = $mysqli->prepare("SELECT * FROM merchant_info WHERE merchant_id = ?");
$stmt->bind_param("s", $sessionMerchantId);
$stmt->execute();
$merData = $stmt->get_result()->fetch_assoc();

/* 🔥 SAFE DECRYPT */
$merData = decryptArray($merData);
// echo $merData;
// echo "<pre>";
// print_r($merData);
// echo "</pre>";
// exit;

/* =========================
   📦 BASIC DATA
========================= */
$address = $merData['address'] ?? "";
$merchant_id = $merData['merchant_id'] ?? "";
$application_id = $merData['application_id'] ?? "";

/* Parent channel info (null if this merchant is NOT a sub-merchant) */
$parentChannel = chc_get_parent_info($mysqli, (int)$merchant_id);

/* 📁 Additional documents requested by staff (pending/uploaded/etc.) */
require_once __DIR__ . '/../lib/extra_docs_helper.php';
$extraDocs = ($application_id !== '') ? xd_list($mysqli, (string)$application_id) : [];


/* =========================
   📄 APPLICATION DATA
========================= */
if ($application_id != '') {


    $appQuery = "SELECT * FROM business_applications WHERE id = '$application_id'";

    $appResult = mysqli_query($mysqli, $appQuery);


    if (!$appResult || mysqli_num_rows($appResult) === 0) {

        die("No record found with ID: $application_id");
    }

    $appData = mysqli_fetch_assoc($appResult);


    /* 🔥 SAFE DECRYPT */
    $appData = decryptArray($appData);

    $id = $appData['id'];
    $accountnumber = $appData['accountnumber'];
    $accountnumberadn = $appData['accountnumberadn'];
    $gstin = $appData['gstin'];
    $pan = $appData['pan'];
    $status = $appData['status'];
    $coment = $appData['coment'];
    $merchant_trash = $appData['merchant_trash'];


    /* =========================
       📄 DOCUMENT DATA
    ========================= */
    $docQuery = "SELECT * FROM business_documents WHERE application_id = '$application_id'";
    $docResult = mysqli_query($mysqli, $docQuery);
    $docData = $docResult ? mysqli_fetch_assoc($docResult) : [];


    // $docData = decryptArray($docData);

    /* 🔥 FILE URL */
    // $pan_file = getSignedUrl($docData['pan_file'] ?? '');
    // $aadhaar_file = getSignedUrl($docData['aadhaar_file'] ?? '');
}



?>
<?php
// Example dynamic progress (aap apne logic se calculate karo)
// $progress = 70; // %

// $steps = [
//     "Business Details" => true,
//     "Bank Details" => false,
//     "Documents" => false,
//     "Declarations" => true,
//     "Submit" => false,
// ];
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>iMoneyPG - Merchant onboarding Dashboard</title>
    <link rel="icon" href="../assets/images/imoneypayfav.jpg" type="image/png" />
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">

    <!-- Bootstrap CSS -->
    <link href="../assets/css/bootstrap.min.css" rel="stylesheet">
    <link href="../assets/css/bootstrap-extended.css" rel="stylesheet">
    <link href="../assets/css/app.css" rel="stylesheet">
    <link href="../assets/css/icons.css" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/dark-theme.css" />
    <link rel="stylesheet" href="../assets/css/semi-dark.css" />
    <link rel="stylesheet" href="../assets/css/header-colors.css" />
    <link rel="stylesheet" href="style.css?v=<?php echo time(); ?>">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">

    <style>
        :root {
            --bg: #f4f6fb;
            --ink: #0b1220;
            --ink-soft: #475569;
            --muted: #64748b;
            --line: #e6eaf2;
            --brand: #3b82f6;
            --brand-dark: #1d4ed8;
            --dark-bg: #0b1220;
            --dark-bg-2: #111a2e;
            --dark-card: rgba(255, 255, 255, 0.06);
            --dark-border: rgba(255, 255, 255, 0.10);
        }

        * { box-sizing: border-box; }

        body {
            background-color: var(--bg);
            font-family: 'Inter', 'Segoe UI', sans-serif;
            color: var(--ink);
            min-height: 100vh;
            margin: 0;
            padding: 0;
            -webkit-font-smoothing: antialiased;
        }

        /* ===============================
           🌑 DARK HEADER (navbar + welcome + stats)
        =============================== */
        .dark-header {
            background: linear-gradient(135deg, #0b1220 0%, #15203a 60%, #1e2a4a 100%);
            color: #fff;
            position: relative;
            overflow: hidden;
            border-radius: 0 0 22px 22px;
            margin: 12px 12px 0;
        }
        .dark-header::before {
            content: '';
            position: absolute;
            inset: 0;
            background-image: url('https://i.pinimg.com/736x/77/10/7a/77107a432e56921cbf5ae4192edc52dd.jpg');
            background-size: cover;
            background-position: center;
            opacity: 0.12;
        }
        .dark-header::after {
            content: '';
            position: absolute;
            inset: 0;
            background: linear-gradient(135deg, rgba(11,18,32,0.85), rgba(30,42,74,0.7));
        }
        .dh-inner {
            position: relative;
            z-index: 2;
            max-width: 1300px;
            margin: 0 auto;
            padding: 12px 22px 14px;
        }

        /* TOP ROW (logo + nav + profile) */
        .topbar-inner {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            padding-bottom: 14px;
            border-bottom: 1px solid rgba(255,255,255,0.08);
        }
        .brand img {
            height: 22px;
            filter: brightness(0) invert(1);
        }
        .topnav { display: flex; gap: 2px; }
        .topnav a {
            color: #cbd5e1;
            font-size: 12.5px;
            font-weight: 500;
            text-decoration: none;
            padding: 6px 12px;
            border-radius: 7px;
            transition: .2s;
        }
        .topnav a:hover { color: #fff; background: rgba(255,255,255,0.06); }
        .topnav a.active { color: #fff; background: rgba(255,255,255,0.10); }

        /* WELCOME STRIP */
        .welcome-strip {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            padding: 10px 0 6px;
        }
        .welcome-left { min-width: 0; }
        .welcome-eyebrow {
            font-size: 10.5px;
            font-weight: 600;
            letter-spacing: 1.5px;
            text-transform: uppercase;
            color: #f6d3a9;
            margin: 0 0 4px;
        }
        .welcome-title {
            font-size: 19px;
            font-weight: 700;
            line-height: 1.2;
            margin: 0;
            letter-spacing: -0.3px;
        }
        .welcome-title .accent { color: #f6d3a9; }
        .welcome-meta {
            display: inline-flex;
            align-items: center;
            gap: 12px;
            background: rgba(255,255,255,0.07);
            backdrop-filter: blur(20px);
            padding: 8px 14px;
            border-radius: 10px;
            border: 1px solid rgba(255,255,255,0.10);
            flex-shrink: 0;
        }
        .welcome-meta .lbl {
            font-size: 9.5px;
            letter-spacing: 1px;
            text-transform: uppercase;
            color: #94a3b8;
        }
        .welcome-meta .val {
            font-size: 13px;
            font-weight: 700;
            color: #fff;
        }
        .welcome-meta .divider {
            width: 1px;
            height: 24px;
            background: rgba(255,255,255,0.15);
        }

        /* STAT ROW (inside dark area) */
        .stat-row {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 9px;
            margin-top: 4px;
        }
        .stat-card {
            background: rgba(255,255,255,0.96);
            border-radius: 11px;
            padding: 8px 11px;
            display: flex;
            align-items: center;
            gap: 9px;
            transition: .2s ease;
            border: 1px solid rgba(255,255,255,0.4);
        }
        .stat-card:hover {
            transform: translateY(-2px);
            background: #fff;
        }
        .stat-card .ic {
            width: 30px;
            height: 30px;
            border-radius: 8px;
            display: grid;
            place-items: center;
            font-size: 15px;
            flex-shrink: 0;
        }
        .stat-card.blue   .ic { background: #eff6ff; color: #2563eb; }
        .stat-card.green  .ic { background: #f0fdf4; color: #16a34a; }
        .stat-card.amber  .ic { background: #fffbeb; color: #d97706; }
        .stat-card.purple .ic { background: #f5f3ff; color: #7c3aed; }
        .stat-card .lbl {
            font-size: 9.5px;
            text-transform: uppercase;
            letter-spacing: 0.6px;
            color: var(--muted);
            font-weight: 600;
        }
        .stat-card .val {
            font-size: 13px;
            font-weight: 700;
            color: var(--ink);
            margin-top: 1px;
            line-height: 1.2;
        }

        /* ===============================
           💎 MAIN WRAP (light section)
        =============================== */
        .main-wrap {
            /* max-width: 1300px; */
            margin: 14px auto 0;
            padding: 0 22px 16px;
        }

        /* PANELS */
        .panel {
            background: #fff;
            border-radius: 14px;
            border: 1px solid var(--line);
            padding: 14px;
            box-shadow: 0 2px 12px rgba(11,18,32,0.04);
            display: flex;
            flex-direction: column;
        }
        .panel-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 12px;
        }
        .panel-head h3 {
            font-size: 13.5px;
            font-weight: 700;
            color: var(--ink);
            margin: 0;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .panel-head h3 .pin {
            width: 3px;
            height: 14px;
            border-radius: 4px;
            background: linear-gradient(180deg, #3b82f6, #1d4ed8);
        }
        .panel-head .sub-link {
            font-size: 11.5px;
            color: var(--muted);
            text-decoration: none;
            font-weight: 500;
        }

        /* 3-column grid */
        .grid-3 {
            display: grid;
            grid-template-columns: 1.3fr 1fr 1fr;
            gap: 14px;
            align-items: stretch;
        }
        .grid-3 .panel { margin-bottom: 0; }

        /* compact tweaks for include children */
        .panel .onboard-card { padding: 14px; border-radius: 14px; gap: 10px; align-items: flex-start; }
        .panel .onboard-card .business-name { font-size: 16px; margin: 2px 0; }
        .panel .onboard-card .photo-wrapper { width: 56px; height: 56px; border-radius: 12px; }
        .panel .onboard-card .applicant-name { font-size: 11px; margin-top: 4px; }
        .panel .btn-primary-modern { padding: 9px 18px; font-size: 13px; border-radius: 10px; margin-top: 10px; }
        .panel .app-status-container { padding: 0; border: 0; box-shadow: none; border-radius: 0; }
        .panel .app-status-container:hover { margin-top: 0; }
        .panel .app-card { padding: 9px 12px; border-radius: 12px; }
        .panel .app-icon { width: 30px; height: 30px; border-radius: 8px; }
        .panel .app-icon i { font-size: 18px; }
        .panel .app-title { font-size: 12.5px; }
        .panel .app-status { font-size: 11.5px; }
        .panel .notification-card { padding: 0; }
        .panel .notification-card .card-title { font-size: 13px; margin-bottom: 8px; }
        .panel .notification-item { font-size: 12.5px; padding: 8px 10px; }
        .panel .notification-empty { padding: 20px 8px; }

        /* ===============================
           📋 Info grid (inside Active Application card)
        =============================== */
        .info-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 6px;
            margin: 10px 0 12px;
        }
        .info-item {
            display: flex;
            gap: 8px;
            align-items: center;
            padding: 7px 9px;
            background: #f8fafc;
            border-radius: 9px;
            border: 1px solid #eef2f7;
            transition: .2s ease;
        }
        .info-item:hover {
            background: #fff;
            border-color: #dbeafe;
            transform: translateY(-1px);
        }
        .info-item .ic-mini {
            font-size: 14px;
            color: #2563eb;
            flex-shrink: 0;
            width: 24px;
            height: 24px;
            background: #eff6ff;
            border-radius: 6px;
            display: grid;
            place-items: center;
        }
        .info-item .info-text { min-width: 0; flex: 1; }
        .info-item .info-text small {
            font-size: 9px;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            color: var(--muted);
            font-weight: 700;
            display: block;
            line-height: 1.1;
        }
        .info-item .info-text b {
            font-size: 11.5px;
            font-weight: 600;
            color: var(--ink);
            display: block;
            line-height: 1.3;
            margin-top: 1px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .info-item.green .ic-mini { color: #16a34a; background: #f0fdf4; }
        .info-item.amber .ic-mini { color: #d97706; background: #fffbeb; }
        .info-item.purple .ic-mini { color: #7c3aed; background: #f5f3ff; }

        /* ===============================
           ✨ Welcome subtitle + mini progress (dark)
        =============================== */
        .welcome-sub {
            color: #94a3b8;
            font-size: 11.5px;
            margin: 4px 0 0;
            max-width: 480px;
            line-height: 1.4;
        }
        .progress-mini { margin-top: 9px; max-width: 520px; }
        .progress-mini-bar {
            height: 5px;
            background: rgba(255,255,255,0.08);
            border-radius: 4px;
            overflow: hidden;
        }
        .progress-mini-fill {
            height: 100%;
            background: linear-gradient(90deg, #f6d3a9, #fbbf24);
            border-radius: 4px;
            transition: width .6s ease;
        }
        .progress-mini-text {
            display: flex;
            justify-content: space-between;
            margin-top: 6px;
            font-size: 10.5px;
            color: #94a3b8;
            letter-spacing: 0.4px;
        }
        .progress-mini-text b { color: #f6d3a9; font-weight: 700; }

        /* ===============================
           📊 Onboarding Timeline
        =============================== */
        .timeline { display: flex; flex-direction: column; }
        .timeline-item {
            display: flex;
            gap: 12px;
            padding: 8px 0;
            position: relative;
        }
        .timeline-item::before {
            content: '';
            position: absolute;
            left: 14px;
            top: 36px;
            bottom: -4px;
            width: 2px;
            background: #e6eaf2;
            z-index: 0;
        }
        .timeline-item:last-child::before { display: none; }
        .timeline-item.done::before { background: linear-gradient(180deg, #86efac, #d1d5db); }
        .timeline-dot {
            width: 30px;
            height: 30px;
            border-radius: 50%;
            display: grid;
            place-items: center;
            flex-shrink: 0;
            position: relative;
            z-index: 1;
            font-size: 15px;
            background: #f1f5f9;
            color: #94a3b8;
            border: 2px solid #fff;
            box-shadow: 0 0 0 1px #e6eaf2;
            transition: .25s;
        }
        .timeline-item.done .timeline-dot {
            background: #dcfce7;
            color: #16a34a;
            box-shadow: 0 0 0 1px #86efac;
        }
        .timeline-item.active .timeline-dot {
            background: #dbeafe;
            color: #2563eb;
            box-shadow: 0 0 0 4px rgba(59,130,246,0.15);
            animation: pulse 2s ease-in-out infinite;
        }
        @keyframes pulse {
            0%, 100% { box-shadow: 0 0 0 4px rgba(59,130,246,0.15); }
            50%      { box-shadow: 0 0 0 7px rgba(59,130,246,0.10); }
        }
        .timeline-body { flex: 1; min-width: 0; padding-top: 3px; }
        .timeline-title {
            font-size: 12.5px;
            font-weight: 600;
            color: var(--ink);
            margin: 0;
            line-height: 1.2;
        }
        .timeline-meta {
            font-size: 10.5px;
            color: var(--muted);
            margin: 2px 0 0;
            font-weight: 500;
        }
        .timeline-item.done .timeline-meta { color: #16a34a; }
        .timeline-item.active .timeline-meta { color: #2563eb; }
        .timeline-item.pending .timeline-title { color: #94a3b8; }
        .timeline-item.pending .timeline-meta { color: #cbd5e1; }

        /* ===============================
           ✨ MICRO-ANIMATIONS
        =============================== */
        .dark-header, .stat-card, .grid-3 .panel {
            opacity: 0;
            transform: translateY(14px);
            animation: rise .5s ease forwards;
        }
        .dark-header { animation-delay: 0.05s; }
        .stat-row .stat-card:nth-child(1) { animation-delay: 0.18s; }
        .stat-row .stat-card:nth-child(2) { animation-delay: 0.24s; }
        .stat-row .stat-card:nth-child(3) { animation-delay: 0.30s; }
        .stat-row .stat-card:nth-child(4) { animation-delay: 0.36s; }
        .grid-3 .panel:nth-child(1) { animation-delay: 0.42s; }
        .grid-3 .panel:nth-child(2) { animation-delay: 0.48s; }
        .grid-3 .panel:nth-child(3) { animation-delay: 0.54s; }
        @keyframes rise { to { opacity:1; transform:translateY(0); } }

        /* ===============================
           📱 RESPONSIVE — full mobile layout
        =============================== */

        /* Tablet — 2-col content, hero meta wraps */
        @media (max-width: 1100px) {
            .grid-3 { grid-template-columns: 1fr 1fr; gap: 12px; }
            .grid-3 .panel:nth-child(1) { grid-column: 1 / -1; }
        }

        /* Tablet portrait + small laptops */
        @media (max-width: 900px) {
            .dh-inner    { padding: 12px 18px 16px; }
            .main-wrap   { padding: 0 16px 14px; margin-top: 12px; }
            .stat-row    { grid-template-columns: repeat(2, 1fr); gap: 10px; }
            .topnav      { gap: 0; }
            .topnav a    { padding: 6px 10px; font-size: 12px; }
            .welcome-title { font-size: 20px; }
        }

        /* Phone — single column, hero compacts, profile right-aligns */
        @media (max-width: 768px) {
            html, body { overflow-x: hidden; }
            * { -webkit-tap-highlight-color: transparent; }

            /* Hero block */
            .dark-header { margin: 0; border-radius: 0 0 18px 18px; box-shadow: 0 14px 32px rgba(11,18,32,0.20); }
            .dh-inner    { padding: 12px 14px 14px; }

            /* Top bar */
            .topbar-inner {
                gap: 10px;
                padding-bottom: 10px;
                flex-wrap: wrap;
            }
            .brand img { height: 20px; }
            .topnav { display: none !important; }

            /* Welcome strip stacks */
            .welcome-strip {
                flex-direction: column;
                align-items: stretch;
                gap: 12px;
                padding: 10px 0 4px;
            }
            .welcome-eyebrow { font-size: 9.5px; letter-spacing: 1.2px; }
            .welcome-title   { font-size: 19px; line-height: 1.25; }
            .welcome-sub     { font-size: 11.5px; max-width: 100%; }
            .progress-mini   { margin-top: 8px; max-width: 100%; }
            .progress-mini-text { font-size: 10px; }

            /* Welcome meta: row of 2 mini cards full-width */
            .welcome-meta {
                width: 100%;
                justify-content: space-between;
                gap: 8px;
                padding: 8px 12px;
            }
            .welcome-meta .divider { display: none; }
            .welcome-meta > div   { flex: 1; }
            .welcome-meta .lbl    { font-size: 9px; }
            .welcome-meta .val    { font-size: 12px; }

            /* Stat row: 2x2 grid */
            .stat-row {
                grid-template-columns: repeat(2, 1fr);
                gap: 8px;
            }
            .stat-card { padding: 9px 10px; gap: 8px; }
            .stat-card .ic { width: 30px; height: 30px; font-size: 15px; border-radius: 8px; }
            .stat-card .lbl { font-size: 9px; }
            .stat-card .val { font-size: 12px; }

            /* Main wrap */
            .main-wrap { padding: 0 10px 14px; margin-top: 10px; }

            /* All panels stack */
            .grid-3 { grid-template-columns: 1fr !important; gap: 10px; }
            .grid-3 .panel:nth-child(1) { grid-column: auto !important; }
            .panel { padding: 12px; border-radius: 12px; }
            .panel-head h3 { font-size: 12.5px; }
            .panel-head .sub-link { font-size: 11px; }

            /* Onboard card on mobile */
            .panel .onboard-card {
                flex-direction: column;
                align-items: flex-start !important;
                gap: 12px !important;
                padding: 12px !important;
            }
            .panel .onboard-card .photo-wrapper { width: 50px !important; height: 50px !important; }
            .panel .onboard-card .business-name { font-size: 15px !important; }
            .panel .btn-primary-modern { width: 100%; justify-content: center; }

            /* Info grid: keep 2-col but tighter */
            .info-grid { grid-template-columns: 1fr 1fr; gap: 5px; }
            .info-item { padding: 6px 8px; gap: 6px; }
            .info-item .ic-mini { width: 22px; height: 22px; font-size: 13px; }
            .info-item .info-text small { font-size: 8.5px; }
            .info-item .info-text b { font-size: 11px; }

            /* Timeline */
            .timeline-item { padding: 7px 0; gap: 10px; }
            .timeline-dot { width: 28px; height: 28px; font-size: 14px; }
            .timeline-item::before { left: 13px; top: 34px; }
            .timeline-title { font-size: 12px; }
            .timeline-meta { font-size: 10px; }

            /* Footer stack */
            footer { padding: 10px 16px !important; font-size: 10.5px !important; }
            footer .d-flex { flex-direction: column !important; gap: 6px !important; text-align: center; }
        }

        /* Small phones (≤ 380px) — tighter */
        @media (max-width: 480px) {
            .welcome-title { font-size: 17.5px; }
            .stat-row { grid-template-columns: repeat(2, 1fr); }
            .stat-card { padding: 8px 9px; }
            .stat-card .val { font-size: 11.5px; }
            .info-grid { grid-template-columns: 1fr; }   /* single col labels too tight at <380px */
        }

        /* Ultra-small (≤ 360px) */
        @media (max-width: 360px) {
            .welcome-title { font-size: 16px; }
            .welcome-meta { padding: 7px 10px; }
            .stat-row { grid-template-columns: 1fr; }
            .panel { padding: 10px; }
        }

        /* keep profile dropdown above */
        .topbar-right { position: relative; z-index: 200; }
        .topbar-right .dropdown-menu,
        .topbar-right .profile-menu { z-index: 9999 !important; }

        .small-title {
            font-size: 14px;
            color: #ffffff;
            margin-bottom: 10px;
        }

        .main-title {
            font-size: 40px;
            font-weight: 600;
            color: #ffffff;
            line-height: 1;
            margin-bottom: 10px;
        }

        .desc {
            color: #a4a4a4;
            max-width: 500px;
        }

        .service-card {
            padding: 30px;
            height: 100%;
        }

        .icon-box {
            width: 45px;
            height: 45px;
            background: #efe8e2;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 15px;
            font-size: 18px;
        }

        .service-title {
            font-weight: 600;
            margin-bottom: 10px;
        }

        .service-desc {
            color: #7a6f66;
            font-size: 14px;
        }

        .more-link {
            font-size: 14px;
            margin-top: 15px;
            display: inline-block;
            color: #2b1d14;
            text-decoration: underline;
        }

        .border-right {
            border-right: 1px solid #e5ded8;
        }

        .border-bottom {
            border-bottom: 1px solid #e5ded8;
        }

        .img-box img {
            width: 100%;
            border-radius: 20px;
        }

        .section3 {
            padding: 30px 50px 0px 50px;
        }

        .section3 {
            position: sticky;
            top: 0;

            max-height: 100vh;
            /* full viewport height */
            overflow-y: auto;
            /* inner scroll */
            overflow-x: hidden;

            /* padding-right: 10px; */
            /* scrollbar space */
        }

        /* optional smooth scroll feel */
        .section3::-webkit-scrollbar {
            width: 6px;
        }

        .section3::-webkit-scrollbar-thumb {
            background: #ccc;
            border-radius: 10px;
        }


        /* RESPONSIVE */
        @media(max-width: 991px) {
            .main-title {
                font-size: 40px;
            }

            .border-right {
                border-right: none;
            }
        }

        @media(max-width: 767px) {
            .main-title {
                font-size: 32px;
            }

            .section {
                padding: 50px 0;
            }

            .app-status {
                margin-bottom: 10px;
            }
        }

        .application {
            background: none ! IMPORTANT;
            border: none !important;
            box-shadow: none !important;
        }

        /* ===== VERIFICATION CARDS ===== */
        .section4 {
            display: flex;
            flex-direction: row !important;
        }

        .verification-card {
            margin-top: 20px;
            background: #ffffff;
            border-radius: 20px;
            padding: 18px;
            display: flex;
            flex-direction: row;
            align-items: center;
            gap: 15px;
            border: 1px solid #ececec;
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.04);
            transition: 0.25s ease;
        }

        .verification-card:hover {
            margin-top: 10px;
            transform: translateY(-4px);
            box-shadow: 0 15px 35px rgba(0, 0, 0, 0.08);
        }

        /* ICON */
        .verification-icon {
            width: 45px;
            height: 45px;
            border-radius: 14px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 22px;
            background: #f3f4f6;
        }

        /* TEXT */
        .verification-title {
            font-weight: 600;
            font-size: 10px;
            color: #111827;
        }


        .verification-status {
            font-size: 13px;
            margin-top: 4px;
            font-weight: 500;
        }

        /* STATUS COLORS */
        .verification-card.success .verification-icon {
            background: rgba(34, 197, 94, 0.1);
            color: #16a34a;
        }

        .verification-card.info .verification-icon {
            background: rgba(59, 130, 246, 0.1);
            color: #2563eb;
        }

        .verification-card.warning .verification-icon {
            background: rgba(245, 158, 11, 0.1);
            color: #d97706;
        }

        /*  */



        .notification-card {
            background: #ffffff;
            border-radius: 28px;
            padding: 30px;
        }

        /* EMPTY STATE */
        .notification-empty {
            text-align: center;
            padding: 40px 10px;
        }

        .notification-empty i {
            font-size: 40px;
            color: #22c55e;
            margin-bottom: 10px;
        }

        .notification-empty p {
            font-size: 18px;
            color: #6b7280;
        }

        /* ITEM */
        .notification-item {
            display: flex;
            gap: 10px;
            margin-bottom: 12px;
            font-size: 14px;
            color: #374151;
        }

        .profile-info {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: -10px;
        }

        .welcome-text {
            font-size: 16px;
            color: #f4f4f4;
            letter-spacing: 0.5px;
        }

        .user-name {
            display: block;
            font-size: 25px !important;
            font-weight: 600 !important;
            color: #f6d3a9;

            /* soft premium glow */
            text-shadow: 0 2px 12px rgba(255, 255, 255, 0.08) !important;

            margin-top: 0px !important;
        }

        .user-name2 {
            /* display: block; */
            font-size: 25px !important;
            font-weight: 600 !important;
            color: #007bff;

            /* soft premium glow */
            text-shadow: 0 2px 12px rgba(255, 255, 255, 0.08) !important;

            margin-top: 0px !important;
        }

        .bg-video {
            position: absolute;
            top: 50%;
            left: 50%;
            width: 100%;
            height: 100%;
            object-fit: cover;
            transform: translate(-50%, -50%);
            z-index: 0;
            display:none;
        }

        .overlay {
            position: absolute;
            /* inset: 0; */
            top: 0px;
            left: 0px;
            width: 100%;
            height: 100%;
            background: linear-gradient(180deg, rgba(255, 255, 255, 0), rgba(255, 255, 255, 0), rgba(0, 0, 0, 0.9));
            z-index: 3;
            display: block;
        }

        .glass-card {
            backdrop-filter: blur(20px);
            background: rgba(255, 255, 255, 0.07);
            border-radius: 20px;
            padding: 15px 25px;
            border: 1px solid rgba(255, 255, 255, 0.15);
        }

        .progress-card {
            background: #fff;
            border-radius: 18px;
            padding: 18px 20px;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.06);
            margin-bottom: 10px;
            width: 100%;
        }

        /* TOP */
        .progress-top {
            display: flex;
            justify-content: space-between;
            font-size: 13px;
            margin-bottom: 8px;
            color: #555;
        }

        .progress-percent {
            font-weight: 600;
            color: #2563eb;
        }

        /* BAR */
        .progress-bar {
            height: 8px;
            background: #edf2f7;
            border-radius: 10px;
            overflow: hidden;
        }

        .progress-fill {
            height: 100%;
            background: linear-gradient(90deg, #2563eb, #3b82f6);
            border-radius: 10px;
            transition: width 0.4s ease;
        }

        /* STEPS */
        .progress-steps {
            display: flex;
            justify-content: space-between;
            margin-top: 12px;
        }

        .step {
            text-align: center;
            font-size: 11px;
            color: #999;
        }

        .step .dot {
            width: 10px;
            height: 10px;
            background: #d1d5db;
            border-radius: 50%;
            display: block;
            margin: 0 auto 4px;
        }

        .step.done {
            color: #111;
        }

        .step.done .dot {
            background: #22c55e;
        }
    </style>

    <style>
        /* ===============================
📱 MOBILE RESPONSIVE (<= 991px)
=============================== */
        @media (max-width: 991px) {

            body {
                overflow: scroll;
            }

            /* LEFT SECTION HIDE / STACK */
            .section2 {
                min-height: 500px;
                height: auto;
                padding: 20px;
                /* justify-content: flex-end; */
            }

            .bg-video {
                display: none;
                /* 🔥 mobile pe video hata do (performance) */
            }

            .overlay {
                background: linear-gradient(180deg, rgba(0, 0, 0, 0.22), rgba(0, 0, 0, 0.43));
            }

            .glass-card {
                padding: 15px;
            }

            .main-title {
                font-size: 26px;
            }

            .user-name {
                font-size: 18px !important;
            }

            /* RIGHT SECTION FULL WIDTH */
            .section3 {
                padding: 20px 15px;
            }

            .profile-info {
                flex-direction: column;
                align-items: flex-start;
                gap: 10px;
            }

            .profile-info h4 {
                font-size: 16px;
            }

            .user-name2 {
                font-size: 16px !important;
            }

            /* APPLICATION CARD */
            .application {
                padding: 10px !important;
            }

            /* BUTTON */
            .btn {
                width: 100%;
            }

            /* VERIFICATION CARDS */
            .verification-card {
                flex-direction: row;
                padding: 12px;
            }

            .verification-title {
                font-size: 13px;
            }

            .verification-status {
                font-size: 12px;
            }

            /* NOTIFICATION */
            .notification-card {
                padding: 20px;
            }

        }

        /* ===============================
📱 SMALL MOBILE (<= 576px)
=============================== */
        @media (max-width: 576px) {

            .section2 {
                min-height: 500px;
                padding: 15px;
            }

            .glass-card {
                padding: 12px;
            }

            .main-title {
                font-size: 22px;
            }

            .desc {
                font-size: 13px;
            }

            .section3 {
                padding: 15px 10px;
            }

            .profile-info {
                gap: 6px;
            }

            .profile-info h4 {
                font-size: 14px;
                margin-top: 30px;
            }

            .user-name2 {
                font-size: 14px !important;
            }

            /* CARD STACK FIX */
            .row>.col-md-6 {
                width: 100%;
                margin-bottom: 10px;
            }

            /* VERIFICATION CARDS STACK */
            .verification-card {
                gap: 10px;
            }

            .verification-icon {
                width: 38px;
                height: 38px;
                font-size: 18px;
            }

            /* TEXT WRAP FIX */
            h2,
            h4,
            p {
                word-break: break-word;
            }

        }

        /* ===============================
💻 TABLET (992 - 1200)
=============================== */
        @media (min-width: 992px) and (max-width: 1200px) {

            .section2 {
                padding: 25px;
            }

            .main-title {
                font-size: 32px;
            }

            .section3 {
                padding: 25px;
            }

        }

        /* ===============================
🔥 EXTRA FIXES
=============================== */

        /* prevent overflow */
        body {
            overflow-x: hidden;
        }

        /* images responsive */
        img {
            max-width: 100%;
            height: auto;
        }

        /* video safe */
        video {
            max-width: 100%;
            
        }

        /* cards smooth */
        .card {
            border-radius: 16px !important;
        }

        /* buttons touch friendly */
        button,
        .btn {
            min-height: 44px;
        }


        /* ====================================================
           🔥 UI POLISH — ANIMATIONS + SMOOTH FEEL
        ==================================================== */

        /* Page fade in on load */
        body {
            opacity: 0;
            animation: pageIn 0.5s ease forwards;
        }
        @keyframes pageIn {
            to { opacity: 1; }
        }

        /* Stagger fade-up for main sections */
        .section2,
        .section3 .profile-info,
        .section3 .application,
        .section3 .row .app-status,
        .section3 .row .col-md-6:last-child {
            opacity: 0;
            transform: translateY(20px);
            animation: fadeUp 0.7s ease forwards;
        }
        .section2                            { animation-delay: 0.1s; }
        .section3 .profile-info              { animation-delay: 0.2s; }
        .section3 .application               { animation-delay: 0.3s; }
        .section3 .row .app-status           { animation-delay: 0.4s; }
        .section3 .row .col-md-6:last-child  { animation-delay: 0.5s; }

        @keyframes fadeUp {
            to { opacity: 1; transform: translateY(0); }
        }

        /* Glass card breathing on hover */
        .glass-card {
            transition: 0.4s ease;
        }
        .glass-card:hover {
            background: rgba(255, 255, 255, 0.1);
            transform: translateY(-2px);
            border-color: rgba(255, 255, 255, 0.25);
        }

        /* App status cards — better color coding + hover */
        .app-card {
            cursor: default;
            transition: 0.3s cubic-bezier(.4,0,.2,1);
            position: relative;
            overflow: hidden;
        }
        .app-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 30px rgba(0,0,0,0.08);
        }

        /* Status color polish */
        .app-card.success {
            background: linear-gradient(135deg, #f0fdf4, #ffffff);
            border-color: #bbf7d0;
        }
        .app-card.success .app-icon {
            background: rgba(34, 197, 94, 0.12);
        }

        .app-card.warning {
            background: linear-gradient(135deg, #fffbeb, #ffffff);
            border-color: #fde68a;
        }
        .app-card.warning .app-icon {
            background: rgba(245, 158, 11, 0.12);
        }

        .app-card.info {
            background: linear-gradient(135deg, #eff6ff, #ffffff);
            border-color: #bfdbfe;
        }
        .app-card.info .app-icon {
            background: rgba(59, 130, 246, 0.12);
        }

        /* Pulsing dot for "Under Review" — visual cue */
        .app-card.warning .app-icon i::after {
            content: '';
            position: absolute;
            width: 8px;
            height: 8px;
            background: #f59e0b;
            border-radius: 50%;
            top: 8px;
            right: 8px;
            animation: pulseDot 1.8s ease-in-out infinite;
            box-shadow: 0 0 0 0 rgba(245, 158, 11, 0.7);
        }
        @keyframes pulseDot {
            0%   { box-shadow: 0 0 0 0 rgba(245, 158, 11, 0.5); }
            70%  { box-shadow: 0 0 0 8px rgba(245, 158, 11, 0); }
            100% { box-shadow: 0 0 0 0 rgba(245, 158, 11, 0); }
        }

        /* Verification card spin icon for under review */
        .verification-card.warning .verification-icon i {
            animation: gentleSpin 4s linear infinite;
        }
        @keyframes gentleSpin {
            from { transform: rotate(0deg); }
            to   { transform: rotate(360deg); }
        }

        /* Notification items — slide in stagger */
        .notification-item {
            opacity: 0;
            transform: translateX(-15px);
            animation: slideRight 0.5s ease forwards;
            padding: 10px 12px;
            background: #f8fafc;
            border-radius: 12px;
            border-left: 3px solid #cbd5e1;
            transition: 0.2s;
        }
        .notification-item:hover {
            background: #f1f5f9;
            transform: translateX(2px);
        }
        .notification-item:nth-child(1) { animation-delay: 0.55s; border-left-color: #2563eb; }
        .notification-item:nth-child(2) { animation-delay: 0.65s; border-left-color: #f59e0b; }
        .notification-item:nth-child(3) { animation-delay: 0.75s; border-left-color: #10b981; }
        .notification-item:nth-child(4) { animation-delay: 0.85s; border-left-color: #8b5cf6; }
        @keyframes slideRight {
            to { opacity: 1; transform: translateX(0); }
        }

        /* Notification icons colored */
        .notification-item i {
            font-size: 18px;
            margin-right: 4px;
        }
        .notification-item:nth-child(1) i { color: #2563eb; }
        .notification-item:nth-child(2) i { color: #f59e0b; }
        .notification-item:nth-child(3) i { color: #10b981; }
        .notification-item:nth-child(4) i { color: #8b5cf6; }

        /* Notification empty — softer */
        .notification-empty {
            background: linear-gradient(135deg, #f0fdf4, #ffffff);
            border-radius: 16px;
            border: 1px dashed #bbf7d0;
        }
        .notification-empty i {
            animation: bounceIn 0.7s ease;
        }
        @keyframes bounceIn {
            0%   { transform: scale(0); opacity: 0; }
            60%  { transform: scale(1.2); opacity: 1; }
            100% { transform: scale(1); }
        }

        /* Onboarding card (Application card) */
        .onboard-card {
            background: #fff;
            border-radius: 22px;
            padding: 22px 24px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            border: 1px solid #eef2f7;
            box-shadow: 0 4px 20px rgba(15,23,42,.04);
            transition: 0.3s;
        }
        .onboard-card:hover {
            box-shadow: 0 12px 30px rgba(15,23,42,.06);
            transform: translateY(-2px);
        }

        .onboard-left { flex: 1; }
        .onboard-right .photo-wrapper {
            width: 84px;
            height: 84px;
            border-radius: 18px;
            overflow: hidden;
            border: 3px solid #fff;
            box-shadow: 0 6px 18px rgba(0,0,0,.08);
        }
        .onboard-right .photo-wrapper img,
        .onboard-right .photo-wrapper video {
            width: 100%; height: 100%; object-fit: cover;
        }
        .onboard-right .applicant-name {
            text-align: center;
            font-size: 13px;
            font-weight: 600;
            color: #0e1726;
            margin-top: 8px;
        }

        .business-name {
            font-size: 22px;
            font-weight: 800;
            color: #0e1726;
            margin: 6px 0;
            line-height: 1.2;
        }
        .app-id, .gstin {
            font-size: 12px;
            color: #64748b;
            display: block;
        }
        .gstin { margin-bottom: 10px; }

        .status-badge {
            display: inline-block;
            padding: 6px 14px;
            border-radius: 100px;
            font-size: 12px;
            font-weight: 600;
        }
        .status-badge.warning { background: #fef3c7; color: #92400e; }
        .status-badge.success { background: #dcfce7; color: #15803d; }
        .status-badge.info    { background: #dbeafe; color: #1d4ed8; }
        .status-badge.danger  { background: #fee2e2; color: #b91c1c; }

        /* Primary button modern */
        .btn-primary-modern {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 12px 26px;
            background: linear-gradient(135deg, #3b82f6, #1d4ed8);
            color: #fff;
            border-radius: 14px;
            text-decoration: none;
            font-weight: 600;
            font-size: 14px;
            transition: 0.25s;
            box-shadow: 0 8px 20px rgba(59,130,246,.30);
        }
        .btn-primary-modern:hover {
            transform: translateY(-2px);
            box-shadow: 0 12px 28px rgba(59,130,246,.45);
            color: #fff;
        }
        .btn-primary-modern i {
            transition: transform 0.25s;
        }
        .btn-primary-modern:hover i {
            transform: translateX(4px);
        }

        /* Onboard empty state */
        .onboard-empty {
            text-align: center;
            padding: 40px 24px;
            background: linear-gradient(135deg, #f8fafc, #ffffff);
            border-radius: 22px;
            border: 1px dashed #cbd5e1;
        }
        .onboard-empty i {
            font-size: 48px;
            color: #94a3b8;
            margin-bottom: 12px;
            display: block;
        }
        .onboard-empty.danger i { color: #ef4444; }
        .onboard-empty h5 {
            font-size: 18px;
            font-weight: 700;
            color: #0e1726;
            margin-bottom: 6px;
        }
        .onboard-empty p {
            color: #64748b;
            font-size: 14px;
            margin-bottom: 18px;
        }

        /* Card title icon */
        .card-title {
            font-size: 16px;
            font-weight: 700;
            color: #0e1726;
            margin-bottom: 16px;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .card-title i {
            color: #3b82f6;
            font-size: 20px;
        }

        /* Smooth scrollbar */
        * { scrollbar-width: thin; scrollbar-color: #cbd5e1 transparent; }


        /* ====================================================
           🔥 Z-INDEX FIX — profile dropdown over application
        ==================================================== */
        .section3 .profile-info {
            position: relative;
            z-index: 9999;
        }
        .section3 .profile-info .header-profile,
        .section3 .profile-info .dropdown {
            position: relative;
            z-index: 9999;
        }
        .profile-menu,
        .dropdown-menu.profile-menu {
            z-index: 99999 !important;
            position: absolute !important;
        }

        /* application card ko peeche rakho */
        .section3 .application,
        .section3 .row .col-12,
        .onboard-card {
            position: relative;
            z-index: 1;
        }
    </style>

</head>

<body>

    <?php
        /* ── compute quick stats for hero/stat-row ── */
        $kycStatus      = $appData['kycverification']       ?? '';
        $docStatus      = $appData['documentsverification'] ?? '';
        $bankStatus     = $appData['bankverification']      ?? '';
        $appStepRaw     = (int)($appData['onboarding_step'] ?? 0);
        $appStepLabel   = ($application_id == '')
                            ? 'Not Started'
                            : ($appStepRaw >= 5 ? 'Submitted' : 'Step ' . $appStepRaw . ' / 5');

        function _statShort($v){
            if ($v == 'success' || $v == 'Verified') return 'Verified';
            if ($v == 'Pending')                     return 'Pending';
            if ($v == 'Not Completed')               return 'Incomplete';
            if ($v == '')                            return 'Pending';
            return 'Under Review';
        }
    ?>

    <!-- ====================== DARK HEADER ====================== -->
    <header class="dark-header">
        <div class="dh-inner">

            <!-- TOP ROW: logo + nav + profile -->
            <div class="topbar-inner">
                <div class="brand">
                    <img src="../assets/images/imoneypaylogo.png" alt="iMoneyPG">
                </div>
                <nav class="topnav d-none d-md-flex">
                    <a href="#" class="active"><i class="bx bx-grid-alt"></i> Dashboard</a>
                    <a href="#"><i class="bx bx-file"></i> Application</a>
                    <a href="https://www.imoneypay.in/contact-us" target="_blank"><i class="bx bx-help-circle"></i> Support</a>
                </nav>
                <div class="topbar-right">
                    <?php include 'user_profile.php'; ?>
                </div>
            </div>

            <!-- WELCOME STRIP -->
            <?php $progressPct = $appStepRaw >= 5 ? 100 : round(($appStepRaw / 5) * 100); ?>
            <div class="welcome-strip">
                <div class="welcome-left">
                    <p class="welcome-eyebrow">Welcome back</p>
                    <h1 class="welcome-title">
                        Hi, <span class="accent"><?php echo htmlspecialchars($username); ?></span> 👋
                    </h1>

                    <?php if ($parentChannel):
                        $__pcSuspended = (strtolower((string)$parentChannel['channel_status']) === 'suspended');
                        $__lockedAt    = !empty($parentChannel['locked_at']) ? date('d M Y, h:i A', strtotime($parentChannel['locked_at'])) : null;
                    ?>
                        <!-- ─── Sub-merchant: parent channel info card (prominent) ─── -->
                        <div style="
                            margin-top: 16px;
                            padding: 18px 20px;
                            background:
                                radial-gradient(circle at 0% 0%, rgba(251,191,36,0.18) 0%, transparent 55%),
                                radial-gradient(circle at 100% 100%, rgba(168,85,247,0.18) 0%, transparent 55%),
                                rgba(255, 255, 255, 0.06);
                            border: 1px solid rgba(252, 211, 77, 0.40);
                            border-radius: 16px;
                            backdrop-filter: blur(14px);
                            -webkit-backdrop-filter: blur(14px);
                            box-shadow: 0 8px 32px -10px rgba(0,0,0,0.35);
                            color: #fff;
                            display: flex;
                            align-items: center;
                            gap: 16px;
                            position: relative;
                            overflow: hidden;
                        ">
                            <!-- icon tile -->
                            <div style="
                                width: 54px; height: 54px;
                                border-radius: 13px;
                                background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
                                color: #fff;
                                display: grid; place-items: center;
                                font-size: 28px;
                                flex-shrink: 0;
                                box-shadow: 0 6px 18px -4px rgba(245, 158, 11, 0.55);
                            ">
                                <i class='bx bx-broadcast'></i>
                            </div>

                            <!-- text content -->
                            <div style="flex: 1; min-width: 0;">
                                <div style="
                                    display: inline-block;
                                    font-size: 10.5px;
                                    font-weight: 800;
                                    letter-spacing: 1px;
                                    text-transform: uppercase;
                                    color: #fde68a;
                                    padding: 2px 9px;
                                    border-radius: 99px;
                                    background: rgba(245, 158, 11, 0.22);
                                    border: 1px solid rgba(252, 211, 77, 0.35);
                                    margin-bottom: 6px;
                                ">
                                    <i class='bx bx-link' style="font-size:11px;vertical-align:middle"></i>
                                    Sub-merchant
                                </div>
                                <div style="
                                    font-size: 16px;
                                    font-weight: 700;
                                    color: #fff !important;
                                    line-height: 1.3;
                                    margin-bottom: 4px;
                                    letter-spacing: -0.2px;
                                ">
                                    Onboarding under <span style="background:linear-gradient(135deg,#fef3c7,#fed7aa);-webkit-background-clip:text;background-clip:text;color:transparent !important;"><?= htmlspecialchars($parentChannel['business_name']) ?></span>
                                </div>
                                <div style="
                                    display: flex; flex-wrap: wrap; align-items: center; gap: 8px;
                                    font-size: 12px; color: #e2e8f0;
                                ">
                                    <code style="
                                        background: rgba(0,0,0,0.28);
                                        color: #fde68a;
                                        padding: 3px 10px;
                                        border-radius: 6px;
                                        font-size: 11.5px;
                                        font-family: 'JetBrains Mono', ui-monospace, monospace;
                                        font-weight: 700;
                                        letter-spacing: 0.5px;
                                    "><?= htmlspecialchars($parentChannel['channel_code']) ?></code>

                                    <?php if ($parentChannel['locked']): ?>
                                        <span style="
                                            display:inline-flex; align-items:center; gap:4px;
                                            background: rgba(34, 197, 94, 0.20);
                                            color: #bbf7d0;
                                            padding: 2px 9px;
                                            border-radius: 99px;
                                            font-size: 10px;
                                            font-weight: 800;
                                            letter-spacing: .5px;
                                            border: 1px solid rgba(134, 239, 172, 0.30);
                                        ">
                                            <i class='bx bx-lock-alt' style="font-size:11px"></i> LOCKED
                                        </span>
                                    <?php endif; ?>

                                    <?php if ($__pcSuspended): ?>
                                        <span style="
                                            display:inline-flex; align-items:center; gap:4px;
                                            background: rgba(239, 68, 68, 0.22);
                                            color: #fecaca;
                                            padding: 2px 9px;
                                            border-radius: 99px;
                                            font-size: 10px;
                                            font-weight: 800;
                                            letter-spacing: .5px;
                                            border: 1px solid rgba(252, 165, 165, 0.35);
                                        " title="Your channel is currently suspended by admin. Existing applications are unaffected.">
                                            ⚠ CHANNEL SUSPENDED
                                        </span>
                                    <?php endif; ?>

                                    <?php if ($__lockedAt): ?>
                                        <span style="font-size: 11px; color: #94a3b8;">
                                            &middot; Linked <?= htmlspecialchars($__lockedAt) ?>
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>

                    <?php
                        /* ─── Channel owner: invite link card (only if THIS merchant is a channel) ─── */
                        $__ownCh     = (int)($merData['is_channel'] ?? 0) === 1;
                        $__ownChCode = trim((string)($merData['channel_code'] ?? ''));
                        $__ownChSusp = strtolower((string)($merData['channel_status'] ?? 'active')) === 'suspended';
                        $__inviteUrl = 'https://onboarding.imoneypg.com/merchants/merchant_register.php?channel_partner=' . rawurlencode($__ownChCode);
                    ?>
                    <?php if ($__ownCh && $__ownChCode !== ''): ?>
                        <div style="margin-top:12px;padding:11px 14px;background:linear-gradient(135deg,rgba(245,158,11,.13),rgba(217,119,6,.06));border:1px solid rgba(252,211,77,.38);border-radius:12px;">
                            <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
                                <i class='bx bx-broadcast' style="color:#fbbf24;font-size:16px"></i>
                                <span style="font-size:11px;font-weight:800;letter-spacing:.6px;text-transform:uppercase;color:#fcd34d">Channel Partner</span>
                                <code style="font-family:ui-monospace,monospace;font-size:10.5px;background:rgba(245,158,11,.22);color:#fde68a;padding:2px 8px;border-radius:6px"><?= htmlspecialchars($__ownChCode) ?></code>
                                <?php if ($__ownChSusp): ?>
                                    <span style="font-size:10px;font-weight:800;background:rgba(239,68,68,.25);color:#fca5a5;padding:2px 8px;border-radius:99px">SUSPENDED</span>
                                <?php endif; ?>
                                <span style="font-size:11px;color:#94a3b8;margin-left:auto;">Share your invite link to onboard sub-merchants</span>
                            </div>
                            <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin-top:9px;">
                                <input type="text" readonly id="chInviteUrl" value="<?= htmlspecialchars($__inviteUrl, ENT_QUOTES) ?>"
                                       onclick="this.select()"
                                       style="flex:1;min-width:220px;background:rgba(15,23,42,.45);border:1px solid rgba(148,163,184,.28);color:#e2e8f0;font-size:11px;font-family:ui-monospace,monospace;padding:8px 11px;border-radius:8px;outline:none">
                                <button type="button" id="chInviteCopy" onclick="copyChannelInvite()"
                                        style="display:inline-flex;align-items:center;gap:6px;background:linear-gradient(135deg,#f59e0b,#d97706);color:#fff;border:none;padding:8px 14px;border-radius:8px;font-size:11.5px;font-weight:800;cursor:pointer;transition:transform .15s ease">
                                    <i class='bx bx-link'></i> Copy link
                                </button>
                                <?php if ($cpViewOn && (int)($merData['cp_submerchant_allowed'] ?? 0) === 1): ?>
                                <button type="button" onclick="openSubMerchants()"
                                        style="display:inline-flex;align-items:center;gap:6px;background:rgba(15,23,42,.5);color:#fde68a;border:1px solid rgba(252,211,77,.4);padding:8px 14px;border-radius:8px;font-size:11.5px;font-weight:800;cursor:pointer;transition:transform .15s ease">
                                    <i class='bx bx-group'></i> Sub-merchants
                                </button>
                                <?php endif; ?>
                            </div>
                        </div>
                        <script>
                        function copyChannelInvite() {
                            var inp = document.getElementById('chInviteUrl');
                            var btn = document.getElementById('chInviteCopy');
                            var url = inp ? inp.value : '';
                            var done = function () {
                                if (!btn) return;
                                var old = btn.innerHTML;
                                btn.innerHTML = "<i class='bx bx-check' style='font-size:15px'></i> Copied!";
                                btn.style.background = 'linear-gradient(135deg,#22c55e,#16a34a)';
                                btn.style.transform = 'scale(1.06)';
                                setTimeout(function () { btn.style.transform = 'scale(1)'; }, 180);
                                setTimeout(function () {
                                    btn.innerHTML = old;
                                    btn.style.background = 'linear-gradient(135deg,#f59e0b,#d97706)';
                                }, 1600);
                            };
                            if (navigator.clipboard && navigator.clipboard.writeText) {
                                navigator.clipboard.writeText(url).then(done).catch(function () {
                                    inp.select(); document.execCommand('copy'); done();
                                });
                            } else {
                                inp.select(); document.execCommand('copy'); done();
                            }
                        }
                        </script>
                    <?php endif; ?>

                    <?php if ($__ownCh): ?>
                    <!-- ============ CHANNEL SUB-MERCHANTS — full-page workspace ============ -->
                    <style>
                      .cw-ov{position:fixed;inset:0;background:rgba(11,18,32,.42);backdrop-filter:blur(2px);z-index:2147483590;opacity:0;visibility:hidden;transition:.25s}
                      .cw-ov.open{opacity:1;visibility:visible}
                      .cw-ws{position:fixed;top:0;right:0;height:100vh;width:600px;min-width:0;max-width:94vw;background:#fbfbfd;z-index:2147483600;display:flex;flex-direction:column;font-family:'Inter',system-ui,sans-serif;color:#0f172a;transform:translateX(100%);transition:transform .3s cubic-bezier(.4,0,.2,1);box-shadow:-24px 0 70px rgba(0,0,0,.22)}
                      .cw-ws.open{transform:translateX(0)}
                      @media(max-width:640px){.cw-ws{width:100vw;max-width:100vw}}
                      .cw-top{display:flex;align-items:center;gap:12px;padding:14px 22px;border-bottom:1px solid #ececf1;background:#fff;flex:0 0 auto}
                      .cw-back,.cw-x{width:36px;height:36px;flex:0 0 auto;border-radius:10px;border:1px solid #ececf1;background:#fff;color:#475569;cursor:pointer;display:grid;place-items:center;font-size:18px;transition:.12s}
                      .cw-back:hover,.cw-x:hover{background:#f4f4f7;color:#0f172a}
                      .cw-ttl{font-size:15.5px;font-weight:800;line-height:1.2;flex:0 0 auto;white-space:nowrap}
                      .cw-ttl small{display:block;font-size:11.5px;color:#94a3b8;font-weight:500;margin-top:2px;white-space:nowrap}
                      .cw-search{flex:1 1 auto;min-width:0;position:relative}
                      .cw-search input{width:100%;max-width:none;padding:9px 14px 9px 36px;border:1px solid #ececf1;border-radius:10px;font-size:13px;background:#f7f7f9;outline:none;color:#0f172a}
                      .cw-search input:focus{background:#fff;border-color:#c7d2fe;box-shadow:0 0 0 3px rgba(99,102,241,.12)}
                      .cw-search i{position:absolute;left:12px;top:50%;transform:translateY(-50%);color:#94a3b8;font-size:16px}
                      .cw-body{flex:1;overflow-y:auto;padding:20px 26px}
                      .cw-inner{max-width:1060px;margin:0 auto}
                      .cw-stats{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:10px;margin-bottom:18px}
                      @media(max-width:760px){.cw-stats{grid-template-columns:repeat(2,1fr)}}
                      .cw-kpi{position:relative;background:#fff;border:1px solid #ececf1;border-radius:12px;padding:11px 13px;overflow:hidden}
                      .cw-kpi::before{content:'';position:absolute;left:0;top:0;bottom:0;width:3px}
                      .cw-kpi.k1::before{background:#4f46e5}.cw-kpi.k2::before{background:#16a34a}.cw-kpi.k3::before{background:#d97706}.cw-kpi.k4::before{background:#0ea5e9}.cw-kpi.k5::before{background:#94a3b8}
                      .cw-kpi .ic{width:30px;height:30px;border-radius:9px;display:grid;place-items:center;font-size:15px;margin-bottom:8px}
                      .cw-kpi.k1 .ic{background:#eef2ff;color:#4f46e5}.cw-kpi.k2 .ic{background:#e7f8ee;color:#16a34a}.cw-kpi.k3 .ic{background:#fff6e6;color:#d97706}.cw-kpi.k4 .ic{background:#e0f2fe;color:#0284c7}.cw-kpi.k5 .ic{background:#f1f5f9;color:#64748b}
                      .cw-kpi .l{font-size:9px;font-weight:800;letter-spacing:.4px;text-transform:uppercase;color:#94a3b8;white-space:nowrap}
                      .cw-kpi .n{font-size:21px;font-weight:800;line-height:1.05;margin-top:3px;color:#0f172a}
                      .cw-kpi .s{font-size:10px;color:#94a3b8;margin-top:2px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}

                      /* SS2-style full table */
                      .cw-tblwrap{background:#fff;border:1px solid #ececf1;border-radius:14px;overflow-x:auto}
                      .cw-tbl{width:100%;border-collapse:collapse;min-width:840px}
                      .cw-tbl th{text-align:left;font-size:10px;font-weight:800;letter-spacing:.4px;text-transform:uppercase;color:#94a3b8;padding:11px 14px;background:#fafafc;border-bottom:1px solid #eef0f4;white-space:nowrap}
                      .cw-tbl td{padding:10px 14px;border-bottom:1px solid #f4f4f7;vertical-align:middle;font-size:12.5px;color:#0f172a;white-space:nowrap}
                      .cw-tbl tbody tr{cursor:pointer;transition:.1s}
                      .cw-tbl tbody tr:last-child td{border-bottom:none}
                      .cw-tbl tbody tr:hover td{background:#fafaff}
                      .cw-mc{display:flex;align-items:center;gap:10px}
                      .cw-mc .nm{font-weight:700;font-size:13px;color:#0f172a;display:flex;align-items:center;gap:6px}
                      .cw-mc .id{font-size:11px;color:#94a3b8;margin-top:1px;font-family:'JetBrains Mono',ui-monospace,monospace}
                      .cw-c2{color:#475569} .cw-c2 .mut{color:#94a3b8;font-size:11px}
                      .cw-idchip{font-family:'JetBrains Mono',ui-monospace,monospace;font-size:11px;font-weight:700;background:#f1f2f5;color:#475569;padding:3px 9px;border-radius:7px}
                      .cw-st{display:inline-flex;align-items:center;gap:5px;font-size:11px;font-weight:800;padding:3px 10px;border-radius:99px}
                      .cw-st.ok{background:#e7f8ee;color:#15803d}.cw-st.rd{background:#fdecec;color:#b91c1c}.cw-st.gr{background:#f1f2f5;color:#64748b}
                      .cw-dev{display:flex;align-items:center;gap:8px;color:#475569}
                      .cw-dev i{font-size:18px;color:#94a3b8}
                      .cw-dev .br{font-size:11px;color:#94a3b8}
                      .cw-list{background:#fff;border:1px solid #ececf1;border-radius:14px;overflow:hidden}
                      .cw-item{display:flex;align-items:center;gap:11px;padding:9px 14px;border-bottom:1px solid #f4f4f7;cursor:pointer;transition:.1s}
                      .cw-item:last-child{border-bottom:none}
                      .cw-item:hover{background:#fafaff}
                      .cw-av{width:30px;height:30px;border-radius:9px;background:linear-gradient(135deg,#eef2ff,#e0e7ff);color:#4f46e5;display:grid;place-items:center;font-weight:800;font-size:12.5px;flex:0 0 auto}
                      .cw-nm{font-weight:700;font-size:13px;display:flex;align-items:center;gap:7px;line-height:1.2}
                      .cw-em{font-size:11px;color:#94a3b8;margin-top:1px}
                      .cw-pill{font-size:10px;font-weight:800;padding:3px 9px;border-radius:99px;text-transform:uppercase;letter-spacing:.3px}
                      .cw-pill.ok{background:#e7f8ee;color:#15803d}.cw-pill.no{background:#fff6e6;color:#b45309}.cw-pill.na{background:#f1f2f5;color:#94a3b8}.cw-pill.ch{background:#fdf0d5;color:#92600a}
                      .cw-right{margin-left:auto;display:flex;align-items:center;gap:18px}
                      .cw-meta{text-align:right;font-size:11.5px;color:#94a3b8;line-height:1.5}
                      .cw-dot{width:7px;height:7px;border-radius:50%;display:inline-block;margin-right:5px;vertical-align:middle}
                      .cw-dot.g{background:#22c55e}.cw-dot.a{background:#f59e0b}.cw-dot.r{background:#ef4444}.cw-dot.s{background:#cbd5e1}
                      .cw-chev{color:#cbd5e1;font-size:24px;display:flex}
                      .cw-d-head{display:flex;align-items:center;gap:12px;margin-bottom:4px}
                      .cw-d-head .cw-av{width:44px;height:44px;border-radius:12px;font-size:17px}
                      .cw-d-head h2{margin:0;font-size:18px;font-weight:800}
                      .cw-d-head p{margin:1px 0 0;font-size:12.5px;color:#94a3b8}
                      .cw-sec{margin:16px 0 6px;font-size:11px;font-weight:800;letter-spacing:.5px;text-transform:uppercase;color:#94a3b8;display:flex;align-items:center;gap:7px}
                      .cw-sec i{color:#6366f1;font-size:14px}
                      .cw-rows{background:#fff;border:1px solid #ececf1;border-radius:13px;padding:0 16px}
                      .cw-grid{display:grid;grid-template-columns:1fr 1fr;gap:0 40px}
                      @media(max-width:680px){.cw-grid{grid-template-columns:1fr}.cw-stats{grid-template-columns:repeat(2,1fr)}}
                      .cw-row{display:flex;justify-content:space-between;gap:14px;padding:8px 0;border-bottom:1px solid #f4f4f7;min-height:32px;align-items:center}
                      .cw-row.full{grid-column:1/-1}
                      .cw-row .k{font-size:12px;color:#94a3b8;font-weight:500;flex:0 0 auto}
                      .cw-row .v{font-size:12.5px;font-weight:600;text-align:right;word-break:break-word}
                      .cw-row .v.mono{font-family:'JetBrains Mono',ui-monospace,monospace;color:#4f46e5}
                      .cw-badge{display:inline-flex;align-items:center;gap:6px;font-size:12px;font-weight:700;padding:4px 11px;border-radius:99px}
                      .cw-badge::before{content:'';width:6px;height:6px;border-radius:50%;background:currentColor}
                      .cw-badge.ok{background:#e7f8ee;color:#15803d}.cw-badge.no{background:#fff6e6;color:#b45309}.cw-badge.rd{background:#fdecec;color:#b91c1c}.cw-badge.gr{background:#f1f2f5;color:#94a3b8}
                      .cw-vwrap{display:flex;flex-wrap:wrap;gap:8px}
                      .cw-slots{display:grid;grid-template-columns:repeat(auto-fill,minmax(160px,1fr));gap:0 22px;background:#fff;border:1px solid #ececf1;border-radius:13px;padding:8px 16px}
                      .cw-slot{display:flex;align-items:center;gap:7px;font-size:11.5px;padding:4px 0;color:#94a3b8}
                      .cw-slot.y{color:#15803d;font-weight:600}
                      .cw-slot i{font-size:14px}
                      .cw-pdf{display:inline-flex;align-items:center;gap:9px;margin-top:14px;background:linear-gradient(135deg,#6366f1,#4f46e5 55%,#7c3aed);color:#fff;border:none;border-radius:12px;padding:11px 20px;font-size:13px;font-weight:700;text-decoration:none;cursor:pointer;transition:.18s;box-shadow:0 10px 24px -10px rgba(79,70,229,.7)}
                      .cw-pdf i{font-size:17px}
                      .cw-pdf:hover{transform:translateY(-2px);box-shadow:0 16px 30px -10px rgba(79,70,229,.85)}
                      .cw-pdf:active{transform:translateY(0)}
                      .cw-empty{text-align:center;color:#94a3b8;padding:64px 10px;font-size:13.5px}
                      .cw-empty i{font-size:50px;display:block;margin-bottom:10px;color:#d8dbe2}
                    </style>

                    <div class="cw-ov" id="cwOv"></div>
                    <div class="cw-ws" id="cwWs">
                      <div class="cw-top">
                        <button class="cw-back" id="cwBack" style="display:none"><i class="bx bx-left-arrow-alt"></i></button>
                        <div class="cw-ttl" id="cwTitle">My Sub-merchants<small id="cwSub">Loading…</small></div>
                        <div class="cw-search" id="cwSearchWrap"><i class="bx bx-search"></i><input id="cwSearch" placeholder="Search merchants…" autocomplete="off"></div>
<?php if (setting_is_on('cp_allow_add_submerchant') && (int)($merData['cp_submerchant_allowed'] ?? 0) === 1): ?>
                        <button type="button" id="cwAddMerchant" title="Add a sub-merchant under your channel" style="display:inline-flex;align-items:center;justify-content:center;gap:7px;height:36px;border:none;background:linear-gradient(135deg,#4f46e5,#4338ca);color:#fff;font-size:13px;font-weight:700;padding:0 16px;border-radius:10px;cursor:pointer;white-space:nowrap;flex:0 0 auto;box-shadow:0 4px 12px -4px rgba(79,70,229,.45);"><i class="bx bx-user-plus" style="font-size:17px"></i> Add</button>
                        <?php endif; ?>
                        <button class="cw-x" id="cwClose"><i class="bx bx-x"></i></button>
                      </div>
                      <div class="cw-body"><div class="cw-inner" id="cwBody"></div></div>
                    </div>

                    <?php
                      $__cwChName = function_exists('chc_clean_name') ? chc_clean_name(chc_safe_decrypt((string)($merData['channel_display_name'] ?? ''))) : '';
                    ?>
                    <!-- Channel partner → Add Sub-merchant side panel -->
                    <div id="cwAmOv" style="display:none;position:fixed;inset:0;z-index:2147483645;background:rgba(15,23,42,.55);-webkit-backdrop-filter:blur(4px);backdrop-filter:blur(4px);opacity:0;transition:opacity .25s ease;"></div>
                    <aside id="cwAmPanel" style="position:fixed;top:0;right:0;height:100vh;width:min(440px,100%);z-index:2147483646;background:#fff;box-shadow:-18px 0 50px -12px rgba(15,23,42,.3);transform:translateX(100%);transition:transform .3s cubic-bezier(.2,.9,.3,1);display:flex;flex-direction:column;font-family:inherit;color:#0f172a;">
                      <div style="display:flex;align-items:center;gap:12px;padding:18px 20px;border-bottom:1px solid #eef2f7;">
                        <span style="width:36px;height:36px;border-radius:10px;background:#eef2ff;color:#4f46e5;display:grid;place-items:center;font-size:19px;"><i class='bx bx-user-plus'></i></span>
                        <div style="flex:1;min-width:0;"><div style="font-size:16px;font-weight:800;">Add Sub-merchant</div><div style="font-size:11.5px;color:#94a3b8;">No-OTP · under your channel</div></div>
                        <button type="button" id="cwAmClose" style="border:none;background:#f1f5f9;color:#64748b;width:32px;height:32px;border-radius:9px;font-size:21px;line-height:1;cursor:pointer;">&times;</button>
                      </div>
                      <div style="flex:1;overflow-y:auto;padding:18px 20px;">
                        <div style="display:flex;align-items:center;gap:8px;background:#fffbeb;border:1px solid #fde68a;border-radius:10px;padding:10px 12px;margin-bottom:16px;font-size:11.5px;color:#92400e;">
                          <i class='bx bx-link' style="font-size:15px;"></i><span>Will be linked under <b><?= htmlspecialchars($__cwChName ?: 'your channel') ?></b> · <code style="font-family:ui-monospace,monospace;background:rgba(245,158,11,.18);padding:1px 6px;border-radius:5px;"><?= htmlspecialchars($__ownChCode ?? '') ?></code> <span style="opacity:.7">(can't be changed)</span></span>
                        </div>
                        <div class="cwam-f"><label>Full Name</label><input id="cwAmName" type="text" maxlength="40" placeholder="John Smith" autocomplete="off"><div class="cwam-e" id="cwAmNameErr"></div></div>
                        <div class="cwam-f"><label>Email Address</label><input id="cwAmEmail" type="email" placeholder="name@example.com" autocomplete="off"><div class="cwam-e" id="cwAmEmailErr"></div></div>
                        <div class="cwam-f"><label>Phone Number</label><input id="cwAmPhone" type="text" inputmode="numeric" maxlength="10" placeholder="9876543210" autocomplete="off"><div class="cwam-e" id="cwAmPhoneErr"></div></div>
                        <div class="cwam-f"><label>Reason to Onboard</label><textarea id="cwAmReason" rows="2" maxlength="1000" placeholder="Why are you onboarding this merchant?"></textarea><div class="cwam-e" id="cwAmReasonErr"></div></div>
                        <div class="cwam-f"><label>Password</label><input id="cwAmPass" type="text" placeholder="Create a strong password" autocomplete="new-password" style="font-family:ui-monospace,monospace;"><div style="font-size:10.5px;color:#94a3b8;margin-top:4px;">12+ chars · 1 uppercase · 1 number · 1 special character</div><div class="cwam-e" id="cwAmPassErr"></div></div>
                        <div id="cwAmMsg" style="display:none;font-size:12.5px;font-weight:600;padding:9px 11px;border-radius:9px;"></div>
                      </div>
                      <div style="padding:14px 20px;border-top:1px solid #eef2f7;"><button type="button" id="cwAmSubmit" disabled style="width:100%;padding:12px;border:none;border-radius:11px;background:linear-gradient(135deg,#4f46e5,#4338ca);color:#fff;font-size:14px;font-weight:700;cursor:pointer;">Create Sub-merchant</button></div>
                    </aside>
                    <style>
                      .cwam-f{margin-bottom:15px}.cwam-f>label{display:block;font-size:11.5px;font-weight:700;color:#475569;margin-bottom:6px}
                      .cwam-f input,.cwam-f textarea{width:100%;padding:11px 13px;border:1.5px solid #e2e8f0;border-radius:11px;font-size:13.5px;outline:none;font-family:inherit;resize:vertical}
                      .cwam-f input:focus,.cwam-f textarea:focus{border-color:#4f46e5;box-shadow:0 0 0 4px rgba(79,70,229,.1)}
                      .cwam-f input.ok,.cwam-f textarea.ok{border-color:#86efac}.cwam-f input.bad,.cwam-f textarea.bad{border-color:#fca5a5}
                      .cwam-e{font-size:11.5px;color:#dc2626;margin-top:5px;display:none}.cwam-e.show{display:block}
                      #cwAmSubmit:disabled{opacity:.5;cursor:not-allowed}
                    </style>
                    <script>
                    (function(){
                      var ov=document.getElementById('cwAmOv'),p=document.getElementById('cwAmPanel'),openB=document.getElementById('cwAddMerchant'),closeB=document.getElementById('cwAmClose'),sub=document.getElementById('cwAmSubmit'),msg=document.getElementById('cwAmMsg');
                      var eName=document.getElementById('cwAmName'),eEmail=document.getElementById('cwAmEmail'),ePhone=document.getElementById('cwAmPhone'),eReason=document.getElementById('cwAmReason'),ePass=document.getElementById('cwAmPass');
                      if(p&&p.parentNode!==document.body)document.body.appendChild(p);
                      if(ov&&ov.parentNode!==document.body)document.body.appendChild(ov);
                      function setMsg(t,ok){msg.style.display='block';msg.textContent=t;msg.style.cssText='display:block;font-size:12.5px;font-weight:600;padding:9px 11px;border-radius:9px;'+(ok?'background:#dcfce7;color:#166534':'background:#fee2e2;color:#991b1b');}
                      function fe(el,id,m){var e=document.getElementById(id);if(m){el.classList.add('bad');el.classList.remove('ok');e.textContent=m;e.classList.add('show');}else{el.classList.remove('bad');if((el.value||'').trim()!=='')el.classList.add('ok');e.classList.remove('show');}return !m;}
                      var COMMON=['password','passw0rd','pass1234','qwerty','qwerty123','12345678','123456789','admin123','welcome123','merchant','imoneypg','imoneypay','test1234','changeme','secret123'];
                      function isCommon(x){x=(x||'').toLowerCase();for(var i=0;i<COMMON.length;i++){if(x===COMMON[i]||(COMMON[i].length>=6&&x.indexOf(COMMON[i])!==-1))return true;}return false;}
                      function open(){ov.style.display='block';p.style.display='flex';requestAnimationFrame(function(){ov.style.opacity='1';p.style.transform='translateX(0)';});setTimeout(function(){eName.focus();},200);}
                      function reset(){[eName,eEmail,ePhone,eReason,ePass].forEach(function(i){i.value='';i.classList.remove('ok','bad');});['cwAmNameErr','cwAmEmailErr','cwAmPhoneErr','cwAmReasonErr','cwAmPassErr'].forEach(function(id){var e=document.getElementById(id);if(e)e.classList.remove('show');});msg.style.display='none';sub.disabled=true;}
                      function close(){ov.style.opacity='0';p.style.transform='translateX(100%)';setTimeout(function(){ov.style.display='none';},300);reset();}
                      if(openB)openB.addEventListener('click',open);
                      if(closeB)closeB.addEventListener('click',close);
                      ov.addEventListener('click',close);
                      function vName(){eName.value=eName.value.replace(/[^a-zA-Z ]/g,'').replace(/\s{2,}/g,' ');var v=eName.value.trim();if(v==='')return fe(eName,'cwAmNameErr','Name is required.');if(v.length<3)return fe(eName,'cwAmNameErr','At least 3 characters.');return fe(eName,'cwAmNameErr','');}
                      function vEmail(){var v=eEmail.value.trim();if(!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v))return fe(eEmail,'cwAmEmailErr','Enter a valid email.');return fe(eEmail,'cwAmEmailErr','');}
                      function vPhone(){ePhone.value=ePhone.value.replace(/\D/g,'').substring(0,10);if(!/^[6-9]\d{9}$/.test(ePhone.value))return fe(ePhone,'cwAmPhoneErr','Valid 10-digit mobile (6-9).');return fe(ePhone,'cwAmPhoneErr','');}
                      function vReason(){if((eReason.value||'').trim().length<3)return fe(eReason,'cwAmReasonErr','Add a reason.');return fe(eReason,'cwAmReasonErr','');}
                      function vPass(){var x=ePass.value,nm=eName.value.trim().toLowerCase(),em=eEmail.value.split('@')[0].toLowerCase();var ok=x.length>=12&&/[A-Z]/.test(x)&&/[0-9]/.test(x)&&/[!@#$%^&*(),.?":{}|<>]/.test(x)&&!isCommon(x)&&(!nm||x.toLowerCase().indexOf(nm)===-1)&&(!em||x.toLowerCase().indexOf(em)===-1);if(x==='')return fe(ePass,'cwAmPassErr','Password is required.');if(!ok)return fe(ePass,'cwAmPassErr','12+ chars, 1 uppercase, 1 number, 1 symbol; not common / not name-email.');return fe(ePass,'cwAmPassErr','');}
                      function refresh(){var ok=vName()&vEmail()&vPhone()&vReason()&vPass();sub.disabled=!ok;return !!ok;}
                      [eName,eEmail,ePhone,eReason,ePass].forEach(function(i){i.addEventListener('input',refresh);});
                      function toast(t,ok){var el=document.createElement('div');el.style.cssText='position:fixed;top:18px;left:50%;transform:translateX(-50%) translateY(-20px);z-index:2147483647;background:#fff;color:#0f172a;padding:13px 18px;border-radius:13px;font-size:13px;font-weight:700;display:flex;align-items:center;gap:9px;box-shadow:0 16px 40px -12px rgba(15,23,42,.35);border:1px solid #e2e8f0;border-left:4px solid '+(ok===false?'#ef4444':'#16a34a')+';opacity:0;transition:all .3s ease;';el.innerHTML='<i class="bx '+(ok===false?'bx-error-circle':'bx-check-shield')+'" style="font-size:19px;color:'+(ok===false?'#ef4444':'#16a34a')+'"></i><span>'+t+'</span>';document.body.appendChild(el);requestAnimationFrame(function(){el.style.opacity='1';el.style.transform='translateX(-50%) translateY(0)';});setTimeout(function(){el.style.opacity='0';el.style.transform='translateX(-50%) translateY(-20px)';setTimeout(function(){el.remove();},320);},3600);}
                      sub.addEventListener('click',function(){
                        if(!refresh()){setMsg('Please fix the highlighted fields.',false);return;}
                        sub.disabled=true;sub.textContent='Creating…';
                        var fd=new FormData();fd.append('action','add');fd.append('name',eName.value.trim());fd.append('email',eEmail.value.trim());fd.append('phone',ePhone.value.trim());fd.append('reason',eReason.value.trim());fd.append('password',ePass.value);
                        fetch('channel_panel.php',{method:'POST',body:fd,credentials:'same-origin'}).then(function(r){return r.json();}).then(function(d){
                          sub.textContent='Create Sub-merchant';
                          if(d.status==='success'){toast('Sub-merchant added ✓',true);close();if(window.cwRefreshSubList)try{window.cwRefreshSubList();}catch(e){}}
                          else{sub.disabled=false;setMsg(d.message||'Failed.',false);var lm=(d.message||'').toLowerCase();if(lm.indexOf('email')!==-1){eEmail.classList.add('bad');}if(lm.indexOf('phone')!==-1){ePhone.classList.add('bad');}}
                        }).catch(function(){sub.disabled=false;sub.textContent='Create Sub-merchant';setMsg('Network error.',false);});
                      });
                    })();
                    </script>

                    <script>
                    (function(){
                      const ENDP='channel_panel.php';
                      const ws=document.getElementById('cwWs');
                      const ov=document.getElementById('cwOv');
                      if(ws && ws.parentNode!==document.body) document.body.appendChild(ws);
                      if(ov && ov.parentNode!==document.body) document.body.appendChild(ov);
                      const body=document.getElementById('cwBody');
                      const sub=document.getElementById('cwSub');
                      const titleSmall=sub;
                      const ttl=document.getElementById('cwTitle');
                      const backBtn=document.getElementById('cwBack');
                      const searchWrap=document.getElementById('cwSearchWrap');
                      const searchInp=document.getElementById('cwSearch');
                      let ROWS=[];
                      let FIELDS={application_id:true,pg:true,device:true,location:true,ip:true};

                      function esc(s){return (s==null?'':String(s)).replace(/[&<>"]/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]));}
                      function vCls(v){v=(v||'').toLowerCase();if(v==='verified'||v==='success'||v==='active'||v==='approved')return 'ok';if(v===''||v==='—'||v==='not started'||v==='never')return 'na';if(v==='blocked'||v==='failed'||v==='error'||v==='forced out')return 'rd';return 'no';}
                      function badge(v){return '<span class="cw-badge '+vCls(v)+'">'+esc(v||'—')+'</span>';}
                      function open(){ov.classList.add('open');ws.classList.add('open');document.body.style.overflow='hidden';}
                      function close(){ov.classList.remove('open');ws.classList.remove('open');document.body.style.overflow='';}
                      document.getElementById('cwClose').addEventListener('click',close);
                      ov.addEventListener('click',close);
                      backBtn.addEventListener('click',showList);
                      document.addEventListener('keydown',e=>{if(e.key==='Escape'&&ws.classList.contains('open')){ if(backBtn.style.display!=='none') showList(); else close(); }});

                      function smFetch(u){return fetch(u,{credentials:'same-origin'}).then(r=>r.text().then(t=>{try{return JSON.parse(t)}catch(e){throw new Error('HTTP '+r.status+' · '+t.replace(/<[^>]*>/g,'').trim().slice(0,160))}}));}

                      window.openSubMerchants=function(){
                        open(); showList();
                      };
                      window.cwRefreshSubList=function(){ showList(); };

                      function showList(){
                        backBtn.style.display='none'; searchWrap.style.display='';
                        ttl.childNodes[0].nodeValue='My Sub-merchants';
                        body.innerHTML='<div class="cw-empty"><i class="bx bx-loader-alt bx-spin"></i>Loading sub-merchants…</div>';
                        smFetch(ENDP+'?action=list').then(d=>{
                          if(d.status!=='success'){body.innerHTML='<div class="cw-empty"><i class="bx bx-error-circle"></i>'+esc(d.message||'Failed')+'</div>';return;}
                          ROWS=d.rows||[];
                          if(d.fields) FIELDS=d.fields;
                          sub.textContent=d.count+' merchant'+(d.count===1?'':'s')+' under your channel';
                          renderList(ROWS);
                          searchInp.oninput=function(){const q=this.value.trim().toLowerCase();renderList(ROWS.filter(r=>((r.business||'')+' '+(r.name||'')+' '+(r.email||'')+' '+(r.application_id||'')).toLowerCase().indexOf(q)>=0));};
                        }).catch(err=>{body.innerHTML='<div class="cw-empty"><i class="bx bx-error-circle"></i>'+esc(err&&err.message?err.message:'Network error')+'</div>';});
                      }

                      function renderList(rows){
                        /* breakdown across ALL rows (not filtered) */
                        let nVer=0,nRev=0,nPend=0,nNot=0;
                        ROWS.forEach(r=>{const s=(r.app_status||'').toLowerCase().trim();
                          if(s==='verified'||s==='approved')nVer++;
                          else if(s==='in review')nRev++;
                          else if(s===''||s==='not completed'||s==='not started')nNot++;
                          else nPend++;});
                        const sMap={active:['g','Active'],idle:['a','Idle'],logged_out:['s','Logged out'],forced_out:['r','Forced out'],never:['s','Never']};
                        function kpi(c,ic,n,l,s){return '<div class="cw-kpi '+c+'"><div class="ic"><i class="bx '+ic+'"></i></div><div class="l">'+l+'</div><div class="n">'+n+'</div><div class="s">'+s+'</div></div>';}
                        let h='<div class="cw-stats">'
                          +kpi('k1','bx-group',ROWS.length,'Sub-merchants','Total under you')
                          +kpi('k2','bx-check-double',nVer,'Verified','Live merchants')
                          +kpi('k3','bx-time-five',nRev,'In Review','Needs attention')
                          +kpi('k4','bx-loader-circle',nPend,'Pending','In progress')
                          +kpi('k5','bx-user-x',nNot,'Not Onboarded','No application')
                          +'</div>';
                        if(!rows.length){ h+='<div class="cw-empty"><i class="bx bx-user-x"></i>No matching sub-merchants.</div>'; body.innerHTML=h; return; }
                        const tr=rows.map(function(r){
                          const ini=(r.business||r.name||'?').trim().charAt(0).toUpperCase()||'?';
                          const s=(r.app_status||'').toLowerCase();
                          let sc='gr',stx='Not Started',si='bx-minus-circle';
                          if(s==='verified'||s==='approved'){sc='ok';stx=r.app_status;si='bx-check-circle';}
                          else if(s!==''){sc='rd';stx=r.app_status;si='bx-time-five';}
                          let pg='<span class="cw-st gr"><i class="bx bx-minus-circle"></i>Not pushed</span>';
                          if(r.pg_status==='success') pg='<span class="cw-st ok"><i class="bx bx-check-circle"></i>Created</span>';
                          else if(r.pg_status==='error'||r.pg_status==='failed') pg='<span class="cw-st rd"><i class="bx bx-x-circle"></i>Failed</span>';
                          const dev=(r.device||'').toLowerCase();
                          let di='bx-desktop';
                          if(dev.indexOf('mobile')>=0||dev.indexOf('android')>=0||dev.indexOf('iphone')>=0) di='bx-mobile-alt';
                          else if(dev.indexOf('tablet')>=0||dev.indexOf('ipad')>=0) di='bx-tab';
                          const onclk=' onclick="cwOpenDetail('+r.merchant_id+",'"+esc(r.application_id||'')+"','"+esc((r.business||r.name||'').replace(/'/g,''))+"')\"";
                          let cells = '<td><div class="cw-mc"><div class="cw-av">'+esc(ini)+'</div><div style="min-width:0">'
                            +  '<div class="nm">'+esc(r.business||r.name||'—')+(r.is_channel?' <span class="cw-pill ch">Channel</span>':'')+'</div>'
                            +  '<div class="id">ID: '+esc(r.merchant_id)+(r.channel_code?' · '+esc(r.channel_code):'')+'</div>'
                            +  (r.reason?'<div class="id" style="color:#7c3aed;margin-top:2px"><i class="bx bx-message-rounded-detail" style="font-size:12px"></i> '+esc(r.reason)+'</div>':'')
                            +'</div></div></td>';
                          if(FIELDS.application_id!==false) cells+='<td>'+(r.application_id?'<span class="cw-idchip">'+esc(r.application_id)+'</span>':'<span class="cw-c2"><span class="mut">—</span></span>')+'</td>';
                          cells+='<td class="cw-c2">'+esc(r.email||'—')+(r.phone?'<div class="mut">'+esc(r.phone)+'</div>':'')+'</td>';
                          cells+='<td><span class="cw-pill '+(sc==='ok'?'ok':(sc==='rd'?'no':'na'))+'">'+esc(stx)+'</span></td>';
                          if(FIELDS.pg!==false)       cells+='<td>'+pg+(r.last_active?'<div class="cw-c2 mut" style="font-size:11px;margin-top:3px">'+esc(r.last_active)+'</div>':'')+'</td>';
                          if(FIELDS.device!==false)   cells+='<td>'+(r.device?'<div class="cw-dev"><i class="bx '+di+'"></i><span>'+esc(r.device)+'</span></div>':'<span class="cw-c2 mut">—</span>')+'</td>';
                          if(FIELDS.location!==false) cells+='<td class="cw-c2">'+(r.location?esc(r.location):'<span class="mut">—</span>')+'</td>';
                          if(FIELDS.ip!==false)       cells+='<td class="cw-c2" style="font-family:ui-monospace,monospace">'+(r.ip?esc(r.ip):'<span class="mut">—</span>')+'</td>';
                          return '<tr'+onclk+'>'+cells+'</tr>';
                        }).join('');
                        let thead='<th>Merchant</th>'
                          +(FIELDS.application_id!==false?'<th>Application</th>':'')
                          +'<th>Contact</th><th>Status</th>'
                          +(FIELDS.pg!==false?'<th>PG Create</th>':'')
                          +(FIELDS.device!==false?'<th>Device</th>':'')
                          +(FIELDS.location!==false?'<th>Location</th>':'')
                          +(FIELDS.ip!==false?'<th>IP Address</th>':'');
                        h+='<div class="cw-tblwrap"><table class="cw-tbl"><thead><tr>'+thead+'</tr></thead><tbody>'+tr+'</tbody></table></div>';
                        body.innerHTML=h;
                      }

                      window.cwOpenDetail=function(mid,appId,biz){
                        backBtn.style.display=''; searchWrap.style.display='none';
                        ttl.childNodes[0].nodeValue='Merchant Detail';
                        sub.textContent=biz||'';
                        body.innerHTML='<div class="cw-empty"><i class="bx bx-loader-alt bx-spin"></i>Loading…</div>';
                        const jobs=[smFetch(ENDP+'?action=info&mid='+mid)];
                        if(appId) jobs.push(smFetch(ENDP+'?action=app&app_id='+encodeURIComponent(appId)));
                        Promise.all(jobs).then(res=>{
                          const info=res[0], appR=res[1];
                          if(info.status!=='success'){body.innerHTML='<div class="cw-empty"><i class="bx bx-error-circle"></i>'+esc(info.message||'Failed')+'</div>';return;}
                          renderDetail(info, (appR&&appR.status==='success')?appR.app:null, appId);
                        }).catch(err=>{body.innerHTML='<div class="cw-empty"><i class="bx bx-error-circle"></i>'+esc(err&&err.message?err.message:'Network error')+'</div>';});
                      };

                      function row(k,v,mono,full){return '<div class="cw-row'+(full?' full':'')+'"><span class="k">'+esc(k)+'</span><span class="v'+(mono?' mono':'')+'">'+(v||'—')+'</span></div>';}
                      function listOf(obj,mono){mono=mono||[];return '<div class="cw-rows"><div class="cw-grid">'+Object.keys(obj).map(k=>row(k,esc(obj[k]||'—'),mono.indexOf(k)>=0)).join('')+'</div></div>';}

                      const DOCMAP={aadhaarfile:'Aadhaar (S1)',personalpanfile:'Personal PAN (S1)',photographfile:'Photo (S1)',addressfile:'Address (S1)',aadhaaradnfile:'Aadhaar (S2)',personalpanadnfile:'Personal PAN (S2)',signatoryphotoadnfile:'Photo (S2)',addressadnfile:'Address (S2)',coifile:'COI',moafile:'MOA',aoafile:'AOA',brfile:'Board Resolution',udyamfile:'Udyam',gstinfile:'GST Certificate',businesspanfile:'Business PAN',bofile:'Business Ownership',rentfile:'Rent Agreement',annexurebfile:'Annexure B',cancelledchequefile:'Cancelled Cheque',signatorysignfile:'Signature (S1)',signatorysignadnfile:'Signature (S2)',appfile:'Application PDF'};

                      function renderDetail(d, a, appId){
                        const ini=(d.name||'M').trim().charAt(0).toUpperCase()||'M';
                        let h='<div class="cw-d-head"><div class="cw-av">'+esc(ini)+'</div><div><h2>'+esc(d.name||'Merchant')+'</h2><p>'+esc(d.email||'')+'</p></div></div>';
                        h+='<div class="cw-sec"><i class="bx bx-user"></i> Merchant Account</div>'+listOf(d.account,['Merchant ID','Application ID']);
                        h+='<div class="cw-sec"><i class="bx bx-shield-quarter"></i> Access & Security</div>'
                          +'<div class="cw-rows"><div class="cw-grid">'
                          +row('Account Status',badge(d.acct_status))
                          +row('Session',badge(d.sess))
                          +Object.keys(d.security).map(k=>row(k,esc(d.security[k]||'—'),k==='IP Address')).join('')
                          +'</div></div>';
                        if(d.pg){
                          h+='<div class="cw-sec"><i class="bx bx-cloud-upload"></i> PG Auth — Merchant Create</div>'
                            +'<div class="cw-rows"><div class="cw-grid">'
                            +row('PG Create',badge(d.pg['PG Create']))
                            +row('Pushed At',esc(d.pg['Pushed At']||'—'))
                            +row('Response',esc(d.pg['Response']||'—'),false,true)
                            +'</div></div>';
                        }
                        if(a){
                          if(a.identity && Object.keys(a.identity).length)
                            h+='<div class="cw-sec"><i class="bx bx-buildings"></i> Identity</div>'+listOf(a.identity,['PAN','GSTIN']);
                          if(a.bank)
                            h+='<div class="cw-sec"><i class="bx bx-credit-card"></i> Bank Details</div>'+listOf(a.bank,['Account Number','IFSC']);
                          if(a.verify)
                            h+='<div class="cw-sec"><i class="bx bx-check-shield"></i> Verification</div><div class="cw-vwrap">'
                              +Object.keys(a.verify).map(k=>'<span class="cw-badge '+vCls(a.verify[k])+'">'+esc(k)+': '+esc(a.verify[k]||'—')+'</span>').join('')+'</div>';
                          const dks=Object.keys(a.docs||{});
                          if(dks.length){
                            const present=dks.filter(k=>a.docs[k]).length;
                            h+='<div class="cw-sec"><i class="bx bx-folder"></i> Documents <span style="color:#94a3b8;margin-left:6px;text-transform:none;letter-spacing:0;font-weight:600">'+present+' / '+dks.length+' present</span></div>'
                              +'<div class="cw-slots">'+dks.map(k=>'<div class="cw-slot '+(a.docs[k]?'y':'')+'"><i class="bx '+(a.docs[k]?'bx-check-circle':'bx-x-circle')+'"></i>'+esc(DOCMAP[k]||k.replace(/file$/,''))+'</div>').join('')+'</div>';
                          }
                          if(a.allow_pdf)
                            h+='<div><a class="cw-pdf" href="merchant_application.php?id='+encodeURIComponent(appId)+'" target="_blank"><i class="bx bx-file-blank"></i> See PDF / Full Application</a></div>';
                        } else {
                          h+='<div class="cw-sec"><i class="bx bx-file"></i> Application</div><div class="cw-rows"><div class="cw-row full"><span class="k">No application started yet</span><span class="v">—</span></div></div>';
                        }
                        body.innerHTML=h;
                        body.parentNode.scrollTop=0;
                      }
                    })();
                    </script>
                    <?php endif; ?>

                    <?php if (!empty($IS_BLOCKED)): ?>
                        <!-- 🚫 BLOCKED BANNER -->
                        <div style="
                            margin-top: 14px;
                            padding: 14px 18px;
                            background: linear-gradient(135deg, rgba(239,68,68,0.18), rgba(220,38,38,0.10));
                            border: 1px solid rgba(252,165,165,0.55);
                            border-radius: 14px;
                            color: #fff;
                            display: flex;
                            align-items: center;
                            gap: 14px;
                        ">
                            <div style="
                                width: 44px; height: 44px;
                                border-radius: 50%;
                                background: rgba(239,68,68,0.25);
                                display: grid; place-items: center;
                                font-size: 24px;
                                color: #fee2e2;
                                flex-shrink: 0;
                            "><i class='bx bx-block'></i></div>
                            <div>
                                <div style="font-weight: 800; font-size: 16px; letter-spacing: -0.2px;">
                                    You're Blocked
                                </div>
                                <div style="font-size: 12.5px; opacity: 0.88; margin-top: 2px;">
                                    Your account has been blocked by the administrator. Onboarding cannot continue.
                                    Please contact support if you believe this is a mistake.
                                </div>
                            </div>
                        </div>
                    <?php else: ?>
                        <p class="welcome-sub">
                            Complete your onboarding to start accepting secure payments with iMoneyPG.
                        </p>

                        <div class="progress-mini">
                            <div class="progress-mini-bar">
                                <div class="progress-mini-fill" style="width: <?php echo $progressPct; ?>%"></div>
                            </div>
                            <div class="progress-mini-text">
                                <span>Onboarding Progress</span>
                                <span><b><?php echo $progressPct; ?>%</b> &nbsp;·&nbsp; <?php echo $appStepLabel; ?></span>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="welcome-meta">
                    <div>
                        <div class="lbl">Application</div>
                        <div class="val"><?php echo $application_id ? '#'.htmlspecialchars($application_id) : 'Not Started'; ?></div>
                    </div>
                    <div class="divider"></div>
                    <div>
                        <div class="lbl">Today</div>
                        <div class="val"><?php echo date('d M, Y'); ?></div>
                    </div>
                </div>
            </div>

            <!-- STAT ROW (inside dark) -->
            <div class="stat-row">
                <div class="stat-card blue">
                    <div class="ic"><i class="bx bx-file"></i></div>
                    <div>
                        <div class="lbl">Application</div>
                        <div class="val"><?php echo $appStepLabel; ?></div>
                    </div>
                </div>
                <div class="stat-card green">
                    <div class="ic"><i class="bx bx-user-check"></i></div>
                    <div>
                        <div class="lbl">KYC</div>
                        <div class="val"><?php echo _statShort($kycStatus); ?></div>
                    </div>
                </div>
                <div class="stat-card amber">
                    <div class="ic"><i class="bx bx-folder"></i></div>
                    <div>
                        <div class="lbl">Documents</div>
                        <div class="val"><?php echo _statShort($docStatus); ?></div>
                    </div>
                </div>
                <div class="stat-card purple">
                    <div class="ic"><i class="bx bx-credit-card"></i></div>
                    <div>
                        <div class="lbl">Bank Account</div>
                        <div class="val"><?php echo _statShort($bankStatus); ?></div>
                    </div>
                </div>
            </div>

        </div>
    </header>

    <!-- ====================== MAIN (3 cols) ====================== -->
    <main class="main-wrap">
        <div class="grid-3">

            <section class="panel">
                <div class="panel-head">
                    <h3><span class="pin"></span> Active Application</h3>
                    <a href="#" class="sub-link">Manage →</a>
                </div>
                <?php include 'previous_application_status.php'; ?>
            </section>

            <section class="panel">
                <div class="panel-head">
                    <h3><span class="pin"></span> Onboarding Progress</h3>
                    <span class="sub-link"><?php echo $progressPct; ?>% Complete</span>
                </div>
                <?php
                    $onboardingSteps = [
                        ['name' => 'Business Information',  'icon' => 'bx-building',     'min' => 1],
                        ['name' => 'Address & GST Details', 'icon' => 'bx-map-pin',      'min' => 2],
                        ['name' => 'Bank Account Setup',    'icon' => 'bx-credit-card',  'min' => 3],
                        ['name' => 'Documents Upload',      'icon' => 'bx-cloud-upload', 'min' => 4],
                        ['name' => 'Submit for Review',     'icon' => 'bx-check-shield', 'min' => 5],
                    ];
                ?>
                <div class="timeline">
                    <?php foreach ($onboardingSteps as $step):
                        $cls  = 'pending';
                        $note = 'Pending';
                        $icon = $step['icon'];
                        if ($appStepRaw >= $step['min']) {
                            $cls  = 'done';
                            $note = 'Completed';
                            $icon = 'bx-check';
                        } elseif (($appStepRaw + 1) == $step['min']) {
                            $cls  = 'active';
                            $note = 'In Progress';
                        }
                    ?>
                    <div class="timeline-item <?php echo $cls; ?>">
                        <div class="timeline-dot"><i class="bx <?php echo $icon; ?>"></i></div>
                        <div class="timeline-body">
                            <p class="timeline-title"><?php echo $step['name']; ?></p>
                            <p class="timeline-meta"><?php echo $note; ?></p>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </section>

            <section class="panel">
                <div class="panel-head">
                    <h3><span class="pin"></span> Notifications</h3>
                </div>
                <?php include 'notifications.php'; ?>
            </section>

        </div>
    </main>

    <!-- ====================== FOOTER ====================== -->
    <footer style="padding:10px 22px; font-size:11.5px; color:var(--muted);">
        <div style="max-width:1300px; margin:0 auto;" class="d-flex flex-column flex-md-row justify-content-between align-items-center">
            <div>© 2026 <span class="fw-semibold" style="color:var(--ink)">iMoneyPG</span>. All rights reserved.</div>
            <div class="mt-1 mt-md-0">
                <a href="https://www.imoneypay.in/privacy-policy" class="text-decoration-none text-muted me-3">Privacy</a>
                <a href="https://www.imoneypay.in/terms-conditions" class="text-decoration-none text-muted me-3">Terms</a>
                <a href="https://www.imoneypay.in/contact-us" class="text-decoration-none text-muted">Support</a>
            </div>
        </div>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

    <script>
        const APP_DATA = <?= json_encode($appData); ?>;
    </script>

    <?php if (!empty($extraDocs)):
        $__xdNeedUpload = count(array_filter($extraDocs, fn($d) => in_array(strtolower((string)$d['status']), ['pending','rejected'], true)));
        $__xdUploaded   = count(array_filter($extraDocs, fn($d) => strtolower((string)$d['status']) === 'uploaded'));
        $__xdAttention  = $__xdNeedUpload + $__xdUploaded;            /* needs merchant action */
        $__xdCanSubmit  = ($__xdNeedUpload === 0 && $__xdUploaded > 0);
        $__xdAllLocked  = ($__xdAttention === 0);                      /* everything submitted/accepted */
        /* hide the whole doc widget once every requested doc is ACCEPTED by admin */
        $__xdNotAccepted = count(array_filter($extraDocs, fn($d) => strtolower((string)$d['status']) !== 'accepted'));
    ?>
    <!-- 📁 Additional documents — floating pill + premium popup -->
    <style>
    .xdf-fab { position:fixed; right:28px; bottom:28px; z-index:1400; display:inline-flex; align-items:center; gap:11px;
               background:#4338ca; color:#fff; border:none; cursor:pointer; padding:14px 22px; border-radius:50px;
               font-size:14px; font-weight:700; box-shadow:0 16px 38px -10px rgba(67,56,202,.7); transition:transform .15s; }
    .xdf-fab:hover { transform:translateY(-2px); }
    .xdf-fab.done { background:#16a34a; box-shadow:0 16px 38px -10px rgba(22,163,74,.6); }
    .xdf-fab .ic { font-size:18px; }
    .xdf-fab .badge { background:#fff; color:#4338ca; font-size:11px; font-weight:900; border-radius:99px;
                      min-width:20px; height:20px; display:grid; place-items:center; padding:0 6px; }
    .xdf-ring { position:fixed; right:44px; bottom:44px; z-index:1399; width:18px; height:18px; border-radius:50%;
                pointer-events:none; }
    .xdf-ring::before, .xdf-ring::after { content:''; position:absolute; inset:0; border-radius:50%;
                background:rgba(79,70,229,.4); animation:xdfPulse 2.4s ease-out infinite; }
    .xdf-ring::after { animation-delay:1.2s; }
    @keyframes xdfPulse { 0% { transform:scale(1); opacity:.6; } 100% { transform:scale(7); opacity:0; } }

    .xdf-overlay { position:fixed; inset:0; background:rgba(15,23,42,.5); backdrop-filter:blur(6px);
                   -webkit-backdrop-filter:blur(6px); z-index:1500; display:none; align-items:center; justify-content:center; padding:18px; }
    .xdf-overlay.open { display:flex; }
    .xdf-modal { width:500px; max-width:96vw; max-height:90vh; display:flex; flex-direction:column;
                 background:#fff; border-radius:18px; overflow:hidden; box-shadow:0 24px 70px rgba(2,6,23,.34);
                 animation:xdfRise .35s cubic-bezier(.2,.9,.3,1.25) both; }
    @keyframes xdfRise { from { opacity:0; transform:translateY(20px) scale(.97);} to { opacity:1; transform:none;} }
    /* dark premium header */
    .xdf-head { flex:0 0 auto; padding:20px 22px 18px; position:relative; background:linear-gradient(135deg,#0b1220 0%,#1e2a4a 100%); color:#fff; }
    .xdf-head h3 { margin:0 0 3px; font-size:17px; font-weight:800; color:#fff; letter-spacing:-.3px; }
    .xdf-head p { margin:0; font-size:12px; color:#a9b6cf; }
    .xdf-x { position:absolute; top:16px; right:16px; width:32px; height:32px; border:none; border-radius:9px;
             background:rgba(255,255,255,.14); color:#fff; font-size:16px; cursor:pointer; }
    .xdf-x:hover { background:rgba(255,255,255,.26); }
    .xdf-prgwrap { margin-top:14px; }
    .xdf-prgwrap .lbl { display:flex; justify-content:space-between; font-size:11px; color:#cbd5e1; margin-bottom:6px; font-weight:600; }
    .xdf-prgwrap .track { height:6px; border-radius:99px; background:rgba(255,255,255,.16); overflow:hidden; }
    .xdf-prgwrap .track > i { display:block; height:100%; border-radius:99px; background:linear-gradient(90deg,#34d399,#22c55e); transition:width .4s; }
    .xdf-body { flex:1 1 auto; overflow-y:auto; padding:14px 16px; background:#f6f8fc; }
    /* compact checklist card per doc */
    .xdf-item { display:flex; gap:11px; background:#fff; border:1px solid #eef0f5; border-radius:13px; padding:12px 13px; margin-bottom:10px; position:relative; overflow:hidden; }
    .xdf-item:last-child { margin-bottom:0; }
    .xdf-item::before { content:''; position:absolute; left:0; top:0; bottom:0; width:4px; background:#cbd5e1; }
    .xdf-item.is-pending::before, .xdf-item.is-rejected::before { background:#f59e0b; }
    .xdf-item.is-rejected::before { background:#ef4444; }
    .xdf-item.is-uploaded::before, .xdf-item.is-accepted::before { background:#22c55e; }
    .xdf-item.is-submitted::before { background:#3b82f6; }
    .xdf-step { width:26px; height:26px; border-radius:50%; flex:0 0 auto; display:grid; place-items:center; font-size:12px; font-weight:800; background:#eef2f7; color:#64748b; margin-top:1px; }
    .xdf-step.done { background:#dcfce7; color:#16a34a; }
    .xdf-main { flex:1; min-width:0; }
    .xdf-irow { display:flex; justify-content:space-between; align-items:flex-start; gap:10px; }
    .xdf-t { font-size:13.5px; font-weight:700; color:#0f172a; }
    .xdf-n { font-size:11.5px; color:#94a3b8; margin-top:2px; line-height:1.5; }
    .xdf-pill { font-size:9px; font-weight:800; padding:3px 9px; border-radius:99px; white-space:nowrap; letter-spacing:.4px; }
    /* compact inline dropzone */
    .xdf-drop { margin-top:10px; border:1.4px dashed #d7e0ec; border-radius:10px; padding:10px 12px; display:flex; align-items:center; gap:9px;
                font-size:12px; color:#64748b; cursor:pointer; background:#fcfdff; transition:.15s; }
    .xdf-drop:hover, .xdf-drop.dragover { border-color:#a5b4fc; background:#f6f7ff; }
    .xdf-drop .di { font-size:18px; color:#6366f1; flex:0 0 auto; }
    .xdf-drop .dt { font-weight:600; color:#475569; } .xdf-drop .dt b { color:#4f46e5; }
    .xdf-drop .sm { margin-left:auto; font-size:10px; color:#aab4c4; white-space:nowrap; }
    /* uploaded / uploading file row */
    .xdf-file { margin-top:10px; display:flex; align-items:center; gap:11px; border:1px solid #eceff5; border-radius:10px; padding:9px 11px; background:#fff; }
    .xdf-file .fico { width:38px; height:38px; border-radius:9px; display:grid; place-items:center; font-size:18px; flex:0 0 auto; color:#fff; }
    .xdf-file .fico.pdf{background:#ef4444;} .xdf-file .fico.img{background:#7c3aed;} .xdf-file .fico.doc{background:#2563eb;} .xdf-file .fico.gen{background:#64748b;}
    .xdf-file .fmid { flex:1; min-width:0; }
    .xdf-file .fname { font-size:12.5px; font-weight:600; color:#0f172a; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
    .xdf-file .fsub { font-size:11px; color:#94a3b8; margin-top:2px; }
    .xdf-file .fsub.err { color:#dc2626; } .xdf-file .fsub.ok { color:#16a34a; }
    .xdf-prog { height:6px; border-radius:99px; background:#eef2f7; margin-top:7px; overflow:hidden; display:none; }
    .xdf-prog > i { display:block; height:100%; width:0; border-radius:99px; background:linear-gradient(90deg,#6366f1,#4338ca); transition:width .2s; }
    .xdf-facts { display:flex; align-items:center; gap:8px; flex:0 0 auto; }
    .xdf-iconbtn { width:30px; height:30px; border:none; border-radius:8px; background:#f1f5f9; color:#64748b; cursor:pointer; display:grid; place-items:center; font-size:16px; text-decoration:none; }
    .xdf-iconbtn:hover { background:#e2e8f0; color:#0f172a; }
    .xdf-iconbtn.del:hover { background:#fee2e2; color:#dc2626; }
    .xdf-foot { flex:0 0 auto; padding:16px 24px; border-top:1px solid #eef2f7; background:#fff; }
    .xdf-submit { width:100%; border:none; outline:none; border-radius:11px; padding:13px; font-size:14px; font-weight:800;
                  background:#4f46e5; color:#fff; cursor:pointer; transition:transform .15s, box-shadow .15s; }
    .xdf-submit:hover:not(:disabled) { transform:translateY(-1px); box-shadow:0 12px 26px -8px rgba(79,70,229,.55); }
    .xdf-submit:disabled { background:#cbd5e1; color:#fff; cursor:not-allowed; }
    .xdf-hint { font-size:11.5px; color:#94a3b8; text-align:center; margin-top:8px; }
    .xdf-done-banner { background:#dcfce7; border:1px solid #86efac; color:#166534; border-radius:12px;
                       padding:12px 14px; font-size:13px; font-weight:600; text-align:center; margin-top:8px; }
    /* success popup */
    .xdf-success { position:fixed; inset:0; z-index:1600; display:none; align-items:center; justify-content:center; background:rgba(15,23,42,.45); backdrop-filter:blur(3px); padding:18px; }
    .xdf-success.open { display:flex; }
    .xdf-success .card { background:#fff; border-radius:18px; padding:30px 34px; text-align:center; box-shadow:0 24px 60px rgba(2,6,23,.3); animation:xdfRise .3s cubic-bezier(.2,.9,.3,1.25) both; max-width:300px; }
    .xdf-check { width:74px; height:74px; margin:0 auto 16px; border-radius:50%; background:#eef2ff; display:grid; place-items:center; position:relative; }
    .xdf-check::before { content:''; position:absolute; inset:-8px; border-radius:50%; border:2px solid #c7d2fe; opacity:.6; animation:xdfPing 1.6s ease-out infinite; }
    @keyframes xdfPing { 0%{transform:scale(.85);opacity:.6;} 100%{transform:scale(1.25);opacity:0;} }
    .xdf-check i { font-size:38px; color:#16a34a; }
    .xdf-success h4 { margin:0 0 18px; font-size:15.5px; font-weight:700; color:#0f172a; }
    .xdf-success .done { border:none; border-radius:10px; background:#4f46e5; color:#fff; font-size:13.5px; font-weight:800; padding:10px 30px; cursor:pointer; }
    .xdf-success .done:hover { background:#4338ca; }
    </style>

    <?php if ($__xdNotAccepted > 0): ?>
    <!-- compact doc-request icon — sits in the bottom-right cluster, above the chat bubble -->
    <style>
    .xdf-fab { position:fixed; right:24px; bottom:84px; z-index:1400; width:44px; height:44px; padding:0;
               border-radius:50%; gap:0; justify-content:center; background:#fff; color:#4338ca;
               border:1px solid #e6eaf2; box-shadow:0 8px 22px -8px rgba(67,56,202,.4); }
    .xdf-fab:hover { transform:translateY(-2px); background:#f6f7ff; }
    .xdf-fab > span:not(.ic):not(.badge) { display:none; }   /* hide the text label, keep it an icon */
    .xdf-fab .ic { font-size:19px; }
    .xdf-fab .badge { position:absolute; top:-4px; right:-4px; background:#ef4444; color:#fff; }
    .xdf-ring { display:none; }   /* keep the cluster clean — badge alone signals attention */
    </style>
    <button class="xdf-fab" id="xdfFab" title="<?= $__xdNeedUpload > 0 ? 'Documents requested' : 'Documents under review' ?>">
        <span class="ic"><i class='bx bx-folder'></i></span>
        <span>Documents</span>
        <?php if ($__xdNeedUpload > 0): ?><span class="badge"><?= $__xdNeedUpload ?></span><?php endif; ?>
    </button>
    <?php if ($__xdNeedUpload > 0): ?><span class="xdf-ring"></span><?php endif; ?>
    <?php endif; ?>

    <div class="xdf-overlay" id="xdfOverlay">
        <div class="xdf-modal">
            <?php
                $__xdTotal = count($extraDocs);
                $__xdDone  = count(array_filter($extraDocs, fn($x) => !empty($x['file_url'])));
                $__xdPct   = $__xdTotal ? round($__xdDone / $__xdTotal * 100) : 0;
                $__xdIdx   = 0;
            ?>
            <div class="xdf-head">
                <button class="xdf-x" id="xdfClose">✕</button>
                <h3>Additional documents</h3>
                <p>Requested by our verification team. Upload each, then submit.</p>
                <div class="xdf-prgwrap">
                    <div class="lbl"><span><?= $__xdDone ?> of <?= $__xdTotal ?> uploaded</span><span><?= $__xdPct ?>%</span></div>
                    <div class="track"><i style="width:<?= $__xdPct ?>%"></i></div>
                </div>
            </div>
            <div class="xdf-body">
                <?php if ($__xdAllLocked): ?>
                    <div class="xdf-done-banner">All documents submitted. Our team is reviewing them — no further action needed.</div>
                <?php endif; ?>
                <?php foreach ($extraDocs as $d):
                    $__xdIdx++;
                    $st = strtolower((string)$d['status']);
                    $pc = [
                        'pending'  => ['#fef9c3','#854d0e','PENDING'],
                        'uploaded' => ['#e0e7ff','#4338ca','READY'],
                        'submitted'=> ['#dbeafe','#1d4ed8','SUBMITTED'],
                        'accepted' => ['#dcfce7','#166534','ACCEPTED'],
                        'rejected' => ['#fee2e2','#b91c1c','RE-UPLOAD'],
                    ][$st] ?? ['#f1f5f9','#64748b',strtoupper($st)];
                    $canUp   = in_array($st, ['pending','rejected','uploaded'], true);
                    $hasFile = !empty($d['file_url']);
                ?>
                <?php
                    $fext = $hasFile ? strtolower((string)pathinfo((string)parse_url((string)$d['file_url'], PHP_URL_PATH), PATHINFO_EXTENSION)) : '';
                    $ficoCls = in_array($fext,['jpg','jpeg','png','webp','gif'],true) ? 'img' : ($fext==='pdf' ? 'pdf' : (in_array($fext,['doc','docx'],true) ? 'doc' : 'gen'));
                    $ficoGlyph = $ficoCls==='img' ? 'bx-image' : ($ficoCls==='pdf' ? 'bxs-file-pdf' : 'bxs-file-blank');
                ?>
                <?php $stepDone = ($hasFile || in_array($st,['uploaded','submitted','accepted'],true)); ?>
                <div class="xdf-item is-<?= $st ?>" data-docid="<?= (int)$d['id'] ?>">
                    <div class="xdf-step <?= $stepDone ? 'done' : '' ?>"><?php if ($stepDone): ?><i class='bx bx-check'></i><?php else: ?><?= $__xdIdx ?><?php endif; ?></div>
                    <div class="xdf-main">
                    <div class="xdf-irow">
                        <div>
                            <div class="xdf-t"><?= htmlspecialchars($d['title']) ?></div>
                            <?php if (!empty($d['instructions'])): ?><div class="xdf-n"><?= htmlspecialchars($d['instructions']) ?></div><?php endif; ?>
                            <?php if ($st==='rejected' && !empty($d['review_note'])): ?><div class="xdf-n" style="color:#b91c1c">↳ <?= htmlspecialchars($d['review_note']) ?></div><?php endif; ?>
                        </div>
                        <span class="xdf-pill" style="background:<?= $pc[0] ?>;color:<?= $pc[1] ?>"><?= $pc[2] ?></span>
                    </div>

                    <?php if ($canUp): ?>
                    <div class="xdf-drop js-xd-drop" data-docid="<?= (int)$d['id'] ?>" style="<?= $hasFile ? 'display:none' : '' ?>">
                        <i class='bx bx-cloud-upload di'></i>
                        <span class="dt"><b>Browse</b> or drag &amp; drop</span>
                        <span class="sm">PDF/JPG/PNG · 5 MB</span>
                    </div>
                    <div class="xdf-file js-xd-row" data-docid="<?= (int)$d['id'] ?>" style="<?= $hasFile ? '' : 'display:none' ?>">
                        <div class="fico <?= $ficoCls ?> js-xd-fico"><i class='bx <?= $ficoGlyph ?>'></i></div>
                        <div class="fmid">
                            <div class="fname js-xd-fname"><?= $hasFile ? 'Uploaded document' : '' ?></div>
                            <div class="fsub js-xd-fsub<?= $hasFile ? ' ok' : '' ?>"><?= $hasFile ? 'Uploaded' : '' ?></div>
                            <div class="xdf-prog js-xd-prog"><i></i></div>
                        </div>
                        <div class="xdf-facts">
                            <?php if ($hasFile): ?><a class="xdf-iconbtn js-xd-view" href="<?= htmlspecialchars($d['file_url']) ?>" target="_blank" title="View"><i class='bx bx-show'></i></a><?php endif; ?>
                            <button type="button" class="xdf-iconbtn del js-xd-replace" data-docid="<?= (int)$d['id'] ?>" title="Replace file"><i class='bx bx-revision'></i></button>
                        </div>
                    </div>
                    <input type="file" accept=".pdf,.jpg,.jpeg,.png,.webp" data-docid="<?= (int)$d['id'] ?>" class="js-xd-file" hidden>
                    <?php elseif ($st === 'accepted'): ?>
                        <div class="xdf-file">
                            <div class="fico <?= $ficoCls ?>"><i class='bx <?= $ficoGlyph ?>'></i></div>
                            <div class="fmid"><div class="fname">Accepted by our team</div><div class="fsub ok">Verified</div></div>
                            <?php if ($hasFile): ?><div class="xdf-facts"><a class="xdf-iconbtn" href="<?= htmlspecialchars($d['file_url']) ?>" target="_blank" title="View"><i class='bx bx-show'></i></a></div><?php endif; ?>
                        </div>
                    <?php elseif ($st === 'submitted'): ?>
                        <div class="xdf-file">
                            <div class="fico <?= $ficoCls ?>"><i class='bx <?= $ficoGlyph ?>'></i></div>
                            <div class="fmid"><div class="fname">Submitted — locked for review</div><div class="fsub">Under review</div></div>
                            <?php if ($hasFile): ?><div class="xdf-facts"><a class="xdf-iconbtn" href="<?= htmlspecialchars($d['file_url']) ?>" target="_blank" title="View"><i class='bx bx-show'></i></a></div><?php endif; ?>
                        </div>
                    <?php endif; ?>
                    </div><!-- /.xdf-main -->
                </div>
                <?php endforeach; ?>
            </div>
            <?php if (!$__xdAllLocked): ?>
            <div class="xdf-foot">
                <button class="xdf-submit" id="xdfSubmit" <?= $__xdCanSubmit ? '' : 'disabled' ?>>
                    Submit documents for review
                </button>
                <div class="xdf-hint" id="xdfHint">
                    <?= $__xdCanSubmit
                        ? 'Once submitted you cannot re-edit these documents.'
                        : 'Upload every requested document to enable submit.' ?>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- success popup -->
    <div class="xdf-success" id="xdfSuccess">
        <div class="card">
            <div class="xdf-check"><i class='bx bx-check'></i></div>
            <h4 id="xdfSuccessText">Document uploaded successfully</h4>
            <button class="done" id="xdfSuccessDone">Done</button>
        </div>
    </div>

    <script>
    (function () {
        const ov = document.getElementById('xdfOverlay');
        const open = () => ov.classList.add('open');
        const close = () => ov.classList.remove('open');
        document.getElementById('xdfFab').addEventListener('click', open);
        document.getElementById('xdfClose').addEventListener('click', close);
        ov.addEventListener('click', e => { if (e.target === ov) close(); });
        document.addEventListener('keydown', e => { if (e.key === 'Escape') close(); });
        <?php if ($__xdAttention > 0): ?>setTimeout(open, 600);<?php endif; ?>

        /* success popup */
        const succ = document.getElementById('xdfSuccess');
        const succTxt = document.getElementById('xdfSuccessText');
        var reloadAfter = false;
        function showSuccess(txt){ succTxt.textContent = txt || 'Document uploaded successfully'; succ.classList.add('open'); }
        document.getElementById('xdfSuccessDone').addEventListener('click', () => { succ.classList.remove('open'); if (reloadAfter) location.reload(); });

        function fmtSize(b){ if(b<1024) return b+' B'; if(b<1048576) return (b/1024).toFixed(1)+' KB'; return (b/1048576).toFixed(2)+' MB'; }
        function icoFor(name){ var e=(name.split('.').pop()||'').toLowerCase();
            if(['jpg','jpeg','png','webp','gif'].includes(e)) return ['img','bx-image'];
            if(e==='pdf') return ['pdf','bxs-file-pdf'];
            if(['doc','docx'].includes(e)) return ['doc','bxs-file-blank'];
            return ['gen','bxs-file-blank']; }

        function bindItem(item){
            const id   = item.dataset.docid;
            const drop = item.querySelector('.js-xd-drop');
            const row  = item.querySelector('.js-xd-row');
            const inp  = item.querySelector('.js-xd-file');
            if (!inp) return;
            const replaceBtn = item.querySelector('.js-xd-replace');

            function pick(){ inp.click(); }
            if (drop){
                drop.addEventListener('click', pick);
                ['dragover','dragenter'].forEach(ev => drop.addEventListener(ev, e => { e.preventDefault(); drop.classList.add('dragover'); }));
                ['dragleave','dragend','drop'].forEach(ev => drop.addEventListener(ev, e => { e.preventDefault(); drop.classList.remove('dragover'); }));
                drop.addEventListener('drop', e => { if (e.dataTransfer.files.length) uploadDoc(id, e.dataTransfer.files[0], item); });
            }
            if (replaceBtn) replaceBtn.addEventListener('click', pick);
            inp.addEventListener('change', () => { if (inp.files.length) uploadDoc(id, inp.files[0], item); });
        }
        document.querySelectorAll('.xdf-item[data-docid]').forEach(bindItem);

        function uploadDoc(id, file, item){
            const drop = item.querySelector('.js-xd-drop');
            const row  = item.querySelector('.js-xd-row');
            const fico = item.querySelector('.js-xd-fico');
            const fname= item.querySelector('.js-xd-fname');
            const fsub = item.querySelector('.js-xd-fsub');
            const prog = item.querySelector('.js-xd-prog');
            const bar  = prog ? prog.querySelector('i') : null;

            if (file.size > 5 * 1024 * 1024){
                if (drop) drop.style.display='none'; if (row) row.style.display='flex';
                if (fname) fname.textContent = file.name;
                if (fsub){ fsub.className='fsub err'; fsub.textContent='File too large — max 5 MB'; }
                return;
            }
            /* swap to file row, show progress */
            if (drop) drop.style.display='none';
            if (row)  row.style.display='flex';
            if (fico){ const ic=icoFor(file.name); fico.className='fico '+ic[0]+' js-xd-fico'; fico.innerHTML='<i class="bx '+ic[1]+'"></i>'; }
            if (fname) fname.textContent = file.name;
            if (fsub){ fsub.className='fsub'; fsub.textContent = 'Uploading… 0% · ' + fmtSize(file.size); }
            if (prog){ prog.style.display='block'; if(bar) bar.style.width='0%'; }

            const fd = new FormData(); fd.append('doc_id', id); fd.append('file', file);
            const xhr = new XMLHttpRequest();
            xhr.open('POST', '../ajax/extra_doc_upload.php', true);
            xhr.withCredentials = true;
            if (xhr.upload){
                xhr.upload.onprogress = e => { if(e.lengthComputable){ const p=Math.round(e.loaded/e.total*100);
                    if(bar) bar.style.width=p+'%'; if(fsub) fsub.textContent='Uploading… '+p+'% · '+fmtSize(file.size); } };
            }
            xhr.onload = () => {
                let d={}; try{ d=JSON.parse(xhr.responseText); }catch(e){}
                if (xhr.status===200 && d.status==='success'){
                    if(bar) bar.style.width='100%';
                    if(prog) setTimeout(()=>{prog.style.display='none';},400);
                    if(fsub){ fsub.className='fsub ok'; fsub.textContent='Uploaded · '+fmtSize(file.size); }
                    reloadAfter = true; showSuccess('Document uploaded successfully');
                } else {
                    if(prog) prog.style.display='none';
                    if(fsub){ fsub.className='fsub err'; fsub.textContent = (d && d.message) || 'Upload failed'; }
                }
            };
            xhr.onerror = () => { if(prog) prog.style.display='none'; if(fsub){ fsub.className='fsub err'; fsub.textContent='Network error'; } };
            xhr.send(fd);
        }

        const sub = document.getElementById('xdfSubmit');
        if (sub) sub.addEventListener('click', () => {
            if (!confirm('Submit these documents? You will NOT be able to re-edit them after this.')) return;
            sub.disabled = true; sub.textContent = 'Submitting…';
            fetch('../ajax/extra_doc_submit.php', { method:'POST', credentials:'same-origin' })
                .then(r => r.json()).then(d => {
                    if (d.status === 'success') { reloadAfter = true; showSuccess('Documents submitted for review'); }
                    else { sub.disabled = false; sub.textContent = 'Submit documents for review';
                           document.getElementById('xdfHint').textContent = d.message || 'Failed'; }
                })
                .catch(() => { sub.disabled = false; sub.textContent = 'Submit documents for review'; });
        });
    })();
    </script>
    <?php endif; ?>

    <script src="progress.js"></script>

    <?php
        /* ── 📄 SILENT APPLICATION-PDF GENERATION ──
           Runs only when application is SUBMITTED (step >= 5) and
           business_applications.app_url is still empty. Hidden iframe →
           merchant_application.php?auto_pdf_upload=2 → PDF → S3 →
           app_url (via ajax/save_app_pdf.php). User dekh hi nahi sakta. */
        $__appUrlVal   = trim((string)($appData['app_url'] ?? ''));
        $__isSubmitted = ((int)($appData['onboarding_step'] ?? 0)) >= 5;
    ?>
    <?php if ($__isSubmitted && $__appUrlVal === ''): ?>
    <script>
    (function () {
        console.log('[app-pdf] app_url empty — starting silent generation…');
        var ifr = document.createElement('iframe');
        ifr.style.cssText = 'position:absolute;width:1200px;height:1px;left:-9999px;opacity:0';
        ifr.src = 'merchant_application.php?id=<?= rawurlencode((string)$application_id) ?>&auto_pdf_upload=2';

        function cleanup() { try { ifr.remove(); } catch (e) {} }

        window.addEventListener('message', function h(ev) {
            var m = ev.data || {};
            if (m.type !== 'kyc_pdf_uploaded') return;
            window.removeEventListener('message', h);
            cleanup();
            if (m.status === 'success') {
                console.log('[app-pdf] ✅ saved to app_url:', m.url || '');
            } else {
                console.warn('[app-pdf] ❌ failed:', m.message || '(no message)');
            }
        });
        ifr.addEventListener('load', function(){ console.log('[app-pdf] iframe loaded, generating…'); });

        setTimeout(cleanup, 120000);   /* hard cleanup after 2 min */
        document.body.appendChild(ifr);
    })();
    </script>
    <?php endif; ?>

    <?php
    /* ===================== 💬 SUPPORT CHAT WIDGET ===================== */
    require_once __DIR__ . '/../lib/settings_helper.php';
    require_once __DIR__ . '/../lib/chat_helper.php';
    if (chat_enabled() && $application_id !== ''):
        $__chatUnread = chat_merchant_unread($mysqli, (string)$application_id);
        $__chatAccept = [];
        if (chat_allow_image())    $__chatAccept[] = 'image/*';
        if (chat_allow_document()) foreach (chat_allowed_exts() as $e) { if (!in_array($e,['jpg','jpeg','png','webp','gif'],true)) $__chatAccept[] = '.' . $e; }
        $__chatAcceptStr = implode(',', $__chatAccept);
        $__chatCanAttach = chat_allow_image() || chat_allow_document();
    ?>
    <style>
    .ch-bubble{position:fixed;right:24px;bottom:24px;z-index:1450;width:50px;height:50px;border-radius:50%;border:none;cursor:pointer;
        background:linear-gradient(135deg,#1d4ed8,#3b82f6);color:#fff;display:grid;place-items:center;
        box-shadow:0 10px 26px -8px rgba(29,78,216,.65);transition:transform .15s,box-shadow .15s;}
    .ch-bubble:hover{transform:translateY(-2px);box-shadow:0 14px 32px -8px rgba(29,78,216,.75);}
    .ch-bubble i{font-size:23px;}
    .ch-bubble .ch-badge{position:absolute;top:-2px;right:-2px;min-width:18px;height:18px;border-radius:99px;background:#ef4444;color:#fff;
        font-size:10px;font-weight:900;display:grid;place-items:center;padding:0 5px;border:2px solid #fff;}
    .ch-panel{position:fixed;right:24px;bottom:82px;z-index:1450;width:338px;max-width:92vw;height:460px;max-height:72vh;
        background:#fff;border:1px solid #eaedf3;border-radius:16px;box-shadow:0 18px 48px rgba(2,6,23,.18);
        display:none;flex-direction:column;overflow:hidden;}
    .ch-panel.open{display:flex;animation:chRise .26s cubic-bezier(.2,.9,.3,1.2) both;}
    @keyframes chRise{from{opacity:0;transform:translateY(14px) scale(.98)}to{opacity:1;transform:none}}
    .ch-head{flex:0 0 auto;padding:12px 14px;background:linear-gradient(135deg,#2563eb,#3b82f6);color:#fff;display:flex;align-items:center;gap:10px;}
    .ch-head .av{width:31px;height:31px;border-radius:50%;background:rgba(255,255,255,.18);display:grid;place-items:center;font-size:16px;}
    .ch-head .t{font-weight:700;font-size:13px;line-height:1.2;}
    .ch-head .s{font-size:10px;opacity:.82;margin-top:1px;}
    .ch-head .x{margin-left:auto;background:rgba(255,255,255,.16);border:none;color:#fff;width:26px;height:26px;border-radius:7px;cursor:pointer;font-size:15px;line-height:1;}
    .ch-body{flex:1 1 auto;overflow-y:auto;padding:13px;background:#f7f9fc;display:flex;flex-direction:column;gap:7px;}
    .ch-empty{margin:auto;text-align:center;color:#9aa6b8;font-size:12px;padding:18px;line-height:1.5;}
    .ch-msg{max-width:82%;padding:7px 11px;border-radius:13px;font-size:12.5px;line-height:1.4;word-wrap:break-word;}
    .ch-msg.me{align-self:flex-end;background:linear-gradient(135deg,#1d4ed8,#3b82f6);color:#fff;border-bottom-right-radius:5px;}
    .ch-msg.them{align-self:flex-start;background:#fff;color:#0f172a;border:1px solid #e6eaf2;border-bottom-left-radius:5px;}
    .ch-msg .mt{display:block;font-size:9.5px;opacity:.7;margin-top:4px;text-align:right;}
    .ch-msg .who{display:block;font-size:9.5px;font-weight:800;opacity:.8;margin-bottom:2px;}
    .ch-msg img{max-width:100%;border-radius:9px;margin-top:5px;display:block;}
    .ch-msg a.doc{display:inline-flex;align-items:center;gap:6px;margin-top:5px;font-size:12px;font-weight:700;color:inherit;text-decoration:underline;}
    .ch-foot{flex:0 0 auto;border-top:1px solid #eef2f7;padding:9px;background:#fff;}
    .ch-file-chip{display:none;align-items:center;gap:8px;background:#eff4ff;border:1px solid #dbe7ff;border-radius:9px;padding:6px 10px;margin-bottom:8px;font-size:12px;color:#1d4ed8;font-weight:600;}
    .ch-file-chip .rm{margin-left:auto;cursor:pointer;color:#94a3b8;}
    .ch-inrow{display:flex;align-items:flex-end;gap:8px;}
    .ch-inrow textarea{flex:1;border:1px solid #e4e8ef;border-radius:10px;padding:8px 11px;font-size:12.5px;resize:none;max-height:84px;outline:none;font-family:inherit;}
    .ch-inrow textarea:focus{border-color:#3b82f6;box-shadow:0 0 0 3px rgba(59,130,246,.1);}
    .ch-attach,.ch-send{flex:0 0 auto;width:37px;height:37px;border-radius:10px;border:none;cursor:pointer;display:grid;place-items:center;font-size:18px;}
    .ch-attach{background:#f1f5f9;color:#475569;} .ch-attach:hover{background:#e2e8f0;}
    .ch-send{background:linear-gradient(135deg,#1d4ed8,#3b82f6);color:#fff;}
    .ch-send:disabled{opacity:.5;cursor:not-allowed;}
    .ch-msg .ck{font-size:12px;margin-left:4px;vertical-align:middle;letter-spacing:-4px;padding-right:3px;}
    .ch-msg .ck.sent{color:rgba(255,255,255,.6);} .ch-msg .ck.seen{color:#7dd3fc;}
    .ch-loading{margin:auto;display:inline-flex;align-items:center;gap:6px;}
    .ch-loading span{width:9px;height:9px;border-radius:50%;background:#bcd0ff;display:inline-block;animation:chBlink 1.2s infinite ease-in-out both;}
    .ch-loading span:nth-child(2){animation-delay:.18s;background:#7ea6ff;} .ch-loading span:nth-child(3){animation-delay:.36s;background:#3b82f6;}
    .ch-typing{align-self:flex-end;display:inline-flex;align-items:center;gap:5px;background:linear-gradient(135deg,#1d4ed8,#3b82f6);padding:10px 13px;border-radius:14px;border-bottom-right-radius:5px;}
    .ch-typing span{width:7px;height:7px;border-radius:50%;background:rgba(255,255,255,.9);display:inline-block;animation:chBlink 1.2s infinite ease-in-out both;}
    .ch-typing span:nth-child(2){animation-delay:.18s;} .ch-typing span:nth-child(3){animation-delay:.36s;}
    @keyframes chBlink{0%,80%,100%{transform:scale(.5);opacity:.4;}40%{transform:scale(1);opacity:1;}}
    .ch-typing.peer{align-self:flex-start;background:#fff;border:1px solid #e6eaf2;}
    .ch-typing.peer span{background:#94a3b8;}
    .ch-msg img{cursor:zoom-in;}
    #chMerchLb{position:fixed;inset:0;background:rgba(2,6,23,.85);z-index:14000;display:none;align-items:center;justify-content:center;padding:24px;cursor:zoom-out;}
    #chMerchLb.open{display:flex;} #chMerchLb img{max-width:92vw;max-height:92vh;border-radius:10px;}
    </style>
    <div id="chMerchLb"><img id="chMerchLbImg" src="" alt=""></div>

    <button class="ch-bubble" id="chBubble" title="Chat with support">
        <i class='bx bx-message-rounded-dots'></i>
        <span class="ch-badge" id="chBadge" style="<?= $__chatUnread>0?'':'display:none' ?>"><?= $__chatUnread ?: '' ?></span>
    </button>

    <div class="ch-panel" id="chPanel">
        <div class="ch-head">
            <div class="av"><i class='bx bx-headphone'></i></div>
            <div><div class="t">Support</div><div class="s">We typically reply within a few hours</div></div>
            <button class="x" id="chClose">&times;</button>
        </div>
        <div class="ch-body" id="chBody"><div class="ch-empty" id="chEmpty">Send us your query — our team will get back to you here.</div></div>
        <div class="ch-foot">
            <div class="ch-file-chip" id="chFileChip"><i class='bx bx-paperclip'></i><span id="chFileName"></span><span class="rm" id="chFileRm">&times;</span></div>
            <div class="ch-inrow">
                <?php if ($__chatCanAttach): ?>
                <button class="ch-attach" id="chAttach" title="Attach"><i class='bx bx-paperclip'></i></button>
                <input type="file" id="chFile" accept="<?= htmlspecialchars($__chatAcceptStr) ?>" style="display:none">
                <?php endif; ?>
                <textarea id="chText" rows="1" placeholder="Type a message…"></textarea>
                <button class="ch-send" id="chSend"><i class='bx bx-send'></i></button>
            </div>
        </div>
    </div>

    <script>
    (function(){
        var ENDPOINT='../ajax/chat_merchant.php';
        var bubble=document.getElementById('chBubble'), panel=document.getElementById('chPanel'),
            body=document.getElementById('chBody'), empty=document.getElementById('chEmpty'),
            txt=document.getElementById('chText'), send=document.getElementById('chSend'),
            badge=document.getElementById('chBadge'), closeB=document.getElementById('chClose'),
            fileInp=document.getElementById('chFile'), attach=document.getElementById('chAttach'),
            chip=document.getElementById('chFileChip'), chipName=document.getElementById('chFileName'), chipRm=document.getElementById('chFileRm');
        var lastId=0, open=false, pollT=null, pendingFile=null, seenUpto=0;
        var lb=document.getElementById('chMerchLb'), lbImg=document.getElementById('chMerchLbImg');
        function esc(s){var d=document.createElement('div');d.textContent=s==null?'':String(s);return d.innerHTML;}
        function fmt(t){try{var d=new Date(String(t).replace(' ','T'));return isNaN(d)?'':d.toLocaleString('en-IN',{day:'2-digit',month:'short',hour:'2-digit',minute:'2-digit'});}catch(e){return''}}
        function applyTicks(){
            body.querySelectorAll('.ch-msg.me[data-id]').forEach(function(el){
                var id=parseInt(el.getAttribute('data-id'),10), tk=el.querySelector('.ck'); if(!tk)return;
                if(id<=seenUpto){ tk.className='ck seen'; tk.innerHTML='&#10003;&#10003;'; }
                else { tk.className='ck sent'; tk.innerHTML='&#10003;'; }
            });
        }
        function render(list){
            if(!list||!list.length){ applyTicks(); return; }
            if(empty) empty.style.display='none';
            list.forEach(function(m){
                if(m.id<=lastId) return; lastId=m.id;
                var mine=(m.sender==='merchant');
                var div=document.createElement('div'); div.className='ch-msg '+(mine?'me':'them'); div.setAttribute('data-id',m.id);
                var html='';
                if(!mine && m.label) html+='<span class="who">'+esc(m.label)+'</span>';
                if(m.body) html+=esc(m.body).replace(/\n/g,'<br>');
                if(m.attach_url){
                    if(m.attach_type==='image'){ html+='<img class="ch-img" src="'+esc(m.attach_url)+'" alt="">'; }
                    else { html+='<a class="doc" href="'+esc(m.attach_url)+'" target="_blank" rel="noopener"><i class="bx bxs-file"></i> '+esc(m.attach_name||'Document')+'</a>'; }
                }
                html+='<span class="mt">'+fmt(m.at)+(mine?'<span class="ck sent">&#10003;</span>':'')+'</span>';
                div.innerHTML=html; body.appendChild(div);
            });
            applyTicks();
            body.scrollTop=body.scrollHeight;
        }
        var chState='open';
        function setClosedNote(){
            body.querySelectorAll('.ch-msg').forEach(function(e){e.remove();});
            if(empty) empty.style.display='none';
            var n=document.getElementById('chClosedNote');
            if(!n){
                n=document.createElement('div'); n.id='chClosedNote';
                n.style.cssText='text-align:center;margin:12px 8px;';
                n.innerHTML='<span style="display:inline-block;background:#eef2f7;color:#64748b;font-size:12px;line-height:1.5;padding:7px 13px;border-radius:12px;">This chat was closed by Support. Send a message to start a new conversation.</span>';
                body.appendChild(n);
            }
            body.scrollTop=body.scrollHeight;
        }
        function clearClosedNote(){ var n=document.getElementById('chClosedNote'); if(n) n.remove(); }
        function load(){
            fetch(ENDPOINT+'?action=fetch&after='+lastId,{credentials:'same-origin'})
                .then(r=>r.json()).then(d=>{ if(d&&d.ok){
                    var l=document.getElementById('chLoading'); if(l) l.remove();
                    if(typeof d.seen_upto!=='undefined') seenUpto=d.seen_upto;
                    if(d.status==='closed' && chState!=='closed'){ chState='closed'; lastId=0; setClosedNote(); }
                    else if(d.status && d.status!=='closed' && chState==='closed'){ chState='open'; clearClosedNote(); }
                    render(d.messages);
                    setPeerTyping(!!d.peer_typing);
                } }).catch(()=>{});
        }
        body.addEventListener('click',function(e){ var im=e.target.closest('img.ch-img'); if(im&&lb){ lbImg.src=im.src; lb.classList.add('open'); } });
        if(lb) lb.addEventListener('click',function(){ lb.classList.remove('open'); lbImg.src=''; });
        function startPoll(){ stopPoll(); pollT=setInterval(load,4000); }
        function stopPoll(){ if(pollT){clearInterval(pollT);pollT=null;} }
        /* 🔴 LIVE (SSE) — always-on socket. Panel khula → load(); band → sirf badge.
           Koi interval polling nahi (fallback tabhi jab EventSource support na ho). */
        var es=null;
        function refreshBadge(){
            fetch(ENDPOINT+'?action=unread',{credentials:'same-origin'}).then(r=>r.json()).then(d=>{
                if(d&&d.ok&&d.unread>0){ badge.textContent=d.unread; badge.style.display='grid'; }
            }).catch(()=>{});
        }
        function startStream(){
            if(!window.EventSource) return;                 // purane browser → poll fallback (openPanel)
            stopStream();
            try{
                es=new EventSource('../ajax/chat_stream.php?after='+lastId);
                es.onopen=function(){ stopPoll(); };                            // SSE up → poll band
                es.addEventListener('message',function(){ if(open) load(); else refreshBadge(); });
                /* onerror pe poll NAHI karenge — EventSource khud reconnect karta hai (churn avoid) */
            }catch(e){ if(open) startPoll(); }
        }
        function stopStream(){ if(es){ try{es.close();}catch(e){} es=null; } }
        function openPanel(){ open=true; panel.classList.add('open'); badge.style.display='none';
            if(empty) empty.style.display='none';
            if(!document.getElementById('chLoading')){ var l=document.createElement('div'); l.id='chLoading'; l.className='ch-loading'; l.innerHTML='<span></span><span></span><span></span>'; body.appendChild(l); }
            load(); startStream(); if(!window.EventSource) startPoll(); setTimeout(()=>txt.focus(),200); }
        function closePanel(){ open=false; panel.classList.remove('open'); stopPoll(); stopStream(); }  /* panel band → SSE bhi band */
        bubble.addEventListener('click',()=> open?closePanel():openPanel());
        closeB.addEventListener('click',closePanel);
        refreshBadge();  /* sirf ek baar badge check (load pe). SSE tabhi jab panel khule. */

        if(attach){ attach.addEventListener('click',()=>fileInp.click());
            fileInp.addEventListener('change',function(){ pendingFile=fileInp.files[0]||null;
                if(pendingFile){ chipName.textContent=pendingFile.name; chip.style.display='flex'; } });
            chipRm.addEventListener('click',function(){ pendingFile=null; fileInp.value=''; chip.style.display='none'; });
        }
        function showTyping(){ var t=document.getElementById('chTyping'); if(!t){ t=document.createElement('div'); t.id='chTyping'; t.className='ch-typing'; t.innerHTML='<span></span><span></span><span></span>'; body.appendChild(t); body.scrollTop=body.scrollHeight; } }
        function hideTyping(){ var t=document.getElementById('chTyping'); if(t) t.remove(); }
        function setPeerTyping(on){ var t=document.getElementById('chPeerTyping');
            if(on){ if(!t){ t=document.createElement('div'); t.id='chPeerTyping'; t.className='ch-typing peer'; t.innerHTML='<span></span><span></span><span></span>'; } body.appendChild(t); body.scrollTop=body.scrollHeight; }
            else if(t){ t.remove(); } }
        var typingPingAt=0;
        function pingTyping(){ var now=Date.now(); if(now-typingPingAt<2500)return; typingPingAt=now;
            var fd=new FormData(); fd.append('action','typing'); fetch(ENDPOINT,{method:'POST',body:fd,credentials:'same-origin'}).catch(()=>{}); }
        function doSend(){
            var b=txt.value.trim();
            if(!b && !pendingFile) return;
            send.disabled=true; showTyping();
            var fd=new FormData(); fd.append('action','send'); fd.append('body',b);
            if(pendingFile) fd.append('file',pendingFile);
            fetch(ENDPOINT,{method:'POST',body:fd,credentials:'same-origin'})
                .then(r=>r.json()).then(d=>{ send.disabled=false; hideTyping();
                    if(d&&d.ok){ txt.value=''; pendingFile=null; if(fileInp)fileInp.value=''; chip.style.display='none'; load(); }
                    else { alert((d&&d.message)||'Could not send'); } })
                .catch(()=>{ send.disabled=false; hideTyping(); alert('Network error'); });
        }
        send.addEventListener('click',doSend);
        txt.addEventListener('keydown',function(e){ if(e.key==='Enter'&&!e.shiftKey){ e.preventDefault(); doSend(); } });
        txt.addEventListener('input',function(){ this.style.height='auto'; this.style.height=Math.min(this.scrollHeight,90)+'px'; pingTyping(); });

        /* badge ab socket (SSE) se update hota hai — interval sirf no-SSE fallback */
        if(!window.EventSource){ setInterval(function(){ if(!open) refreshBadge(); }, 25000); }
    })();
    </script>
    <?php endif; ?>

    <!-- ===== Incoming Video-KYC call ===== -->
    <?php if (!empty($application_id)): ?>
    <style>
      #vkOverlay{position:fixed;inset:0;z-index:20000;display:none;align-items:center;justify-content:center;background:rgba(6,10,20,.5);backdrop-filter:blur(12px) saturate(120%);-webkit-backdrop-filter:blur(12px) saturate(120%);font-family:-apple-system,BlinkMacSystemFont,'Inter','Segoe UI',sans-serif;}
      #vkOverlay.show{display:flex;}
      .vk-card{position:relative;width:90%;max-width:308px;padding:30px 26px 24px;text-align:center;border-radius:26px;
        background:linear-gradient(170deg,rgba(255,255,255,.95),rgba(244,247,252,.9));backdrop-filter:blur(40px) saturate(180%);-webkit-backdrop-filter:blur(40px) saturate(180%);
        border:1px solid rgba(255,255,255,.9);box-shadow:0 40px 90px -20px rgba(15,23,42,.5),inset 0 1px 0 rgba(255,255,255,.95);animation:vkPop .36s cubic-bezier(.2,.9,.3,1.3);}
      @keyframes vkPop{from{opacity:0;transform:scale(.9) translateY(14px)}to{opacity:1;transform:none}}
      .vk-ring{width:84px;height:84px;border-radius:50%;margin:4px auto 18px;display:grid;place-items:center;position:relative;
        background:linear-gradient(135deg,#3b82f6,#2563eb);box-shadow:0 14px 30px -8px rgba(37,99,235,.6);}
      .vk-ring i{font-size:38px;color:#fff;position:relative;z-index:2;}
      .vk-ring::before,.vk-ring::after{content:'';position:absolute;inset:0;border-radius:50%;border:2px solid rgba(59,130,246,.45);animation:vkp 1.8s ease-out infinite;}
      .vk-ring::after{animation-delay:.9s;}
      @keyframes vkp{0%{transform:scale(1);opacity:.7}100%{transform:scale(1.9);opacity:0}}
      .vk-card h3{margin:0 0 5px;font-size:19px;font-weight:800;letter-spacing:-.3px;color:#0f172a;}
      .vk-card p{margin:0 0 22px;font-size:13px;color:#64748b;line-height:1.5;}
      .vk-acts{display:flex;gap:11px;}
      .vk-btn{flex:1;border:none;border-radius:14px;padding:13px;font-weight:800;font-size:14px;cursor:pointer;display:inline-flex;align-items:center;justify-content:center;gap:7px;transition:.15s;}
      .vk-accept{background:linear-gradient(135deg,#22c55e,#16a34a);color:#fff;box-shadow:0 10px 24px -8px rgba(34,197,94,.65);} .vk-accept:hover{transform:translateY(-1px);filter:brightness(1.05);}
      .vk-decline{background:#eef1f6;color:#475569;} .vk-decline:hover{background:#e2e8f0;}
    </style>
    <div id="vkOverlay">
      <div class="vk-card">
        <div class="vk-ring"><i class='bx bx-video'></i></div>
        <h3>Incoming Video KYC</h3>
        <p>Our verification team would like to start a live video KYC call.</p>
        <div class="vk-acts">
          <button class="vk-btn vk-decline" id="vkDecline">Decline</button>
          <button class="vk-btn vk-accept" id="vkAccept"><i class='bx bx-video'></i> Accept</button>
        </div>
      </div>
    </div>
    <script>
    (function(){
      var ov=document.getElementById('vkOverlay'), room=null;
      function showCall(r){ if(!r) return; room=r; if(!ov.classList.contains('show')){ ov.classList.add('show'); beep(); } }
      function hideCall(){ ov.classList.remove('show'); room=null; }
      function beep(){ try{ var c=new (window.AudioContext||window.webkitAudioContext)(); var o=c.createOscillator(),g=c.createGain(); o.connect(g);g.connect(c.destination);o.frequency.value=620;g.gain.value=0.05;o.start();setTimeout(()=>{o.stop();c.close();},400);}catch(e){} }
      document.getElementById('vkAccept').onclick=function(){ if(room) window.location.href='../vkyc/merchant.php?room='+encodeURIComponent(room); };
      document.getElementById('vkDecline').onclick=function(){ if(!room)return; var fd=new FormData(); fd.append('room',room); fd.append('action','decline');
        fetch('../vkyc/status.php',{method:'POST',body:fd,credentials:'same-origin'}).finally(()=>{ hideCall(); }); };

      /* 🔴 SSE (socket) — admin VKYC trigger pe hi ring; koi constant polling nahi.
         Connection khuli rehti hai, call aate hi turant ring (seamless). */
      if(window.EventSource){
        var ves=new EventSource('../vkyc/stream_merchant.php');
        ves.addEventListener('ring',  function(e){ try{ showCall(JSON.parse(e.data).room); }catch(x){} });
        ves.addEventListener('clear', function(){ hideCall(); });
        /* onerror pe kuch nahi — EventSource khud reconnect karta hai */
      } else {
        /* fallback (bahut purane browser): light poll */
        function poll(){ if(document.hidden) return;
          fetch('../vkyc/poll_merchant.php',{credentials:'same-origin'}).then(r=>r.json()).then(function(d){
            if(d&&d.ok&&d.ringing){ showCall(d.room); } else { hideCall(); }
          }).catch(()=>{}); }
        poll(); setInterval(poll, 12000);
        document.addEventListener('visibilitychange', function(){ if(!document.hidden) poll(); });
      }
    })();
    </script>
    <?php endif; ?>

</body>

</html>