<?php
include '../db.php';
session_start();


include '../auth/kms/kms_config.php';

use Aws\S3\S3Client;

$token = $_SESSION['session_token'];

if (
    (!isset($_SESSION['merchant_info']) || empty($_SESSION['merchant_info']['username']))
    && !isset($_SESSION['user'])
) {
    header("Location: merchant_login.php");
    exit();
}

// Merchant
if (isset($_SESSION['merchant_info']) && !empty($_SESSION['merchant_info']['username'])) {
    $stmt = $mysqli->prepare("SELECT last_activity FROM user_sessions WHERE session_token=? AND status='active'");
    $stmt->bind_param("s", $token);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$row) {
        session_destroy();
        header("Location: merchant_login.php");
        exit;
    }

    /* ⏱ 15 MIN TIMEOUT */
    if (strtotime($row['last_activity']) < time() - 900) {

        $stmt = $mysqli->prepare("UPDATE user_sessions SET status='logged_out' WHERE session_token=?");
        $stmt->bind_param("s", $token);
        $stmt->execute();
        $stmt->close();

        session_destroy();
        header("Location: merchant_login.php?timeout=1");
        exit;
    }

    /* 🔄 UPDATE ACTIVITY */
    $stmt = $mysqli->prepare("UPDATE user_sessions SET last_activity=NOW() WHERE session_token=?");
    $stmt->bind_param("s", $token);
    $stmt->execute();
    $stmt->close();

    /* =========================
       👤 USER NAME
    ========================= */

    if (isset($_SESSION['merchant_info'])) {
        $merchantname = $_SESSION['merchant_info']['username'];
    } else {
        $merchantname = $_SESSION['user']['username'] ?? 'Admin';
    }

}

/* =========================
   🔐 CONFIG CHECK
========================= */
// if (!defined('SECRET_KEY') || !defined('SECRET_IV')) {
//     digit e("❌ Encryption keys not defined");
// }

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
   🔥 AUTO DECRYPT ARRAY
========================= */
function decryptArray($data)
{
    if (!is_array($data))
        return $data;

    foreach ($data as $key => $value) {

        /* 🔥 NULL FIX (MAIN PROBLEM SOLVED) */
        if (is_null($value)) {
            $data[$key] = '';
            continue;
        }

        /* 🔐 DECRYPT ONLY STRINGS */
        if (is_string($value) && $value !== '') {

            $first = decryptValue($value);
            $second = decryptValue($first);

            $final = $second ?: $first;

            /* 🔥 SAFETY: agar decrypt fail ho jaye */
            $data[$key] = $final ?? '';

        } else {
            $data[$key] = $value;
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

        if (strpos($fileKey, 'http') === 0) {
            $parsedUrl = parse_url($fileKey);
            $fileKey = ltrim($parsedUrl['path'], '/');
        }

        if (!$fileKey)
            return null;

        $cmd = $s3->getCommand('GetObject', [
            'Bucket' => $bucket,
            'Key' => $fileKey
        ]);

        $request = $s3->createPresignedRequest($cmd, '+15 minutes');

        return (string) $request->getUri();

    } catch (\Throwable $e) {
        return null;
    }
}

/* =========================
   🖼 FILE PREVIEW
========================= */
function renderFilePreview($fileUrl)
{
    if (!$fileUrl)
        return '<p style="color:#888;">No file uploaded</p>';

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

/* 🔥 FIX: ALWAYS DECRYPT SESSION USERNAME */
$username = decryptValue($_SESSION['merchant_info']['username']);
if (isset($_SESSION['user']) && $_SESSION['user']['role'] === 'admin') {
    $username = $_SESSION['user']['username'];
}

/* =========================
   🛡️ GET PARAM
========================= */
$application_id = $_GET['id'] ?? '';

if (empty($application_id)) {
    die("❌ Invalid Application ID");
}

/* =========================
   🔒 FETCH MERCHANT
========================= */
$stmt = $mysqli->prepare("SELECT * FROM merchant_info WHERE application_id = ?");
$stmt->bind_param("s", $application_id);
$stmt->execute();
$merData = $stmt->get_result()->fetch_assoc();

if (!$merData) {
    die("❌ Application not found");
}

/* 🔥 FIX: DECRYPT BEFORE CHECK */
/* 🔥 DECRYPT */
$merDataDecrypted = decryptArray($merData);

/* 🔐 ROLE CHECK */
$isAdminUser = isset($_SESSION['user']); // admin ya user
$isMerchant = isset($_SESSION['merchant_info']);

/* 🔥 ACCESS CONTROL */
if (!$isAdminUser) {
    // sirf merchant ke case me check lagega
    $sessionUsername = decryptValue($_SESSION['merchant_info']['username'] ?? '');

    if ($merDataDecrypted['username'] !== $sessionUsername) {
        die("❌ Unauthorized Access");
    }
}

/* =========================
   📦 FETCH APPLICATION
========================= */
$stmt = $mysqli->prepare("SELECT * FROM business_applications WHERE id = ?");
$stmt->bind_param("s", $application_id);
$stmt->execute();
$appData = $stmt->get_result()->fetch_assoc();

if (!$appData) {
    die("❌ Application data not found");
}

/* =========================
   📄 FETCH DOCUMENTS
========================= */
$stmt = $mysqli->prepare("SELECT * FROM business_documents WHERE application_id = ?");
$stmt->bind_param("s", $application_id);
$stmt->execute();
$docData = $stmt->get_result()->fetch_assoc() ?? [];

/* =========================
   🔥 APPLY GLOBAL DECRYPT
========================= */
$merData = $merDataDecrypted;
$appData = decryptArray($appData);
$docData = decryptArray($docData);

/* =========================
   📂 FILE DATA
========================= */
$fileData = [];

foreach ($docData as $key => $value) {
    if (!empty($value)) {
        $fileData[$key] = getSignedUrl($value) ?: $value;
    }
}

/* =========================
   👤 MERCHANT INFO
========================= */
$merchantname = $merData['username'] ?? '';
$merchant_id = $merData['merchant_id'] ?? '';
$merchant_phone = $merData['phone'] ?? '';


function imageToBase64($url)
{
    if (!$url)
        return '';

    $data = @file_get_contents($url);
    if (!$data)
        return '';

    $ext = strtolower(pathinfo(parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION));

    // fallback
    if (!$ext)
        $ext = 'jpeg';

    return 'data:image/' . $ext . ';base64,' . base64_encode($data);
}

?>

<!doctype html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" href="../assets/images/imoneypayfav.jpg" type="image/png" />
    <link href="../assets/plugins/simplebar/css/simplebar.css" rel="stylesheet" />
    <link href="../assets/plugins/perfect-scrollbar/css/perfect-scrollbar.css" rel="stylesheet" />
    <link href="../assets/plugins/metismenu/css/metisMenu.min.css" rel="stylesheet" />
    <link href="../assets/plugins/bs-stepper/css/bs-stepper.css" rel="stylesheet" />
    <link href="../assets/css/pace.min.css" rel="stylesheet" />
    <script src="../assets/js/pace.min.js"></script>
    <link href="../assets/css/bootstrap.min.css" rel="stylesheet">
    <link href="../assets/css/bootstrap-extended.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Roboto:wght@400;500&display=swap" rel="stylesheet">
    <link href="../assets/css/app.css" rel="stylesheet">
    <link href="../assets/css/icons.css" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/dark-theme.css" />
    <link rel="stylesheet" href="../assets/css/semi-dark.css" />
    <link rel="stylesheet" href="../assets/css/header-colors.css" />
    <link rel="stylesheet" href="style.css">
    <title>iMoneyPG - Merchant Onborading</title>
    <script>
        window.addEventListener("load", function () {

            setTimeout(function () {

                document.getElementById("splashScreen").style.opacity = "0"

                setTimeout(() => {
                    document.getElementById("splashScreen").style.display = "none"
                }, 400)

            }, 2000)


        })
    </script>

    <style>
        .ios-card {
            background: #ffffff;
            border-radius: 16px;
            padding: 20px;
            border: 1px solid #e5e5ea;
            box-shadow: 0 10px 40px rgba(171, 171, 171, 0.3);
        }

        .ios-row {
            margin-bottom: 12px;
        }

        .ios-title {
            font-size: 20px;
            font-weight: 600;
            color: #111;
        }

        .ios-sub {
            font-size: 14px;
            color: #8e8e93;
            margin-top: 2px;
        }

        .ios-status {
            display: inline-block;
            margin-top: 8px;
            padding: 5px 12px;
            font-size: 13px;
            border-radius: 20px;
            background: #f2f2f7;
            color: #007aff;
        }

        .ios-divider {
            height: 1px;
            background: #e5e5ea;
            margin: 16px 0;
        }

        .ios-merchant-name {
            font-size: 16px;
            font-weight: 600;
            color: #111;
        }

        .ios-merchant-info {
            font-size: 14px;
            color: #8e8e93;
            margin-top: 4px;
        }




        table {
            width: 100%;
            table-layout: fixed;
            border-collapse: collapse;
            margin-bottom: 20px;


        }

        table,
        th,
        td {
            border: 1px solid rgb(90, 90, 90) !important;
            /* solid black border */
            border-collapse: collapse;
            page-break-inside: avoid !important;
        }

        tr,
        td {
            break-inside: avoid;
            padding: 6px 8px;
            vertical-align: top;
            border: 1px solid rgb(90, 90, 90) !important;
            font-size: 14px;
        }

        .declaration-section {
            page-break-inside: avoid;
            break-inside: avoid;
            padding-bottom: 10px;
        }

        .declaration-section ul li {
            padding: 6px 0;
            font-size: 13px;
            color: #333;
            line-height: 1.4;
        }

        .pdfdisplay canvas {
            display: block;
            margin: 20px auto;
            max-width: 100%;
            height: auto;
            page-break-after: always;
            border: 1px solid #ddd;
        }

        .autth-img-cover-login {
            background-image: url('../assets/images/beach.jpg');
            background-size: cover;
            background-position: right center;
            background-repeat: no-repeat;
            width: 100%;
            height: 100%;
            /* or set a fixed height like 400px if needed */

        }

        .blr {
            background-color: rgba(254, 254, 254, 0.8) !important;
            backdrop-filter: blur(20px) !important;

        }

        .previewstruct td {
            background-color: rgba(254, 254, 254, 0.8) !important;
            backdrop-filter: blur(20px) !important;
        }

        tr:hover td {
            background: rgba(59, 130, 246, 0.08);
        }

        .avatar-circle {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: #3b82f6;
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .ios-status {
            background: rgba(59, 130, 246, 0.15);
            color: #2563eb;
            padding: 4px 12px;
            border-radius: 999px;
            font-size: 12px;
        }

        .downloadBtn {
            border-radius: 12px;
            padding: 18px 20px !important;
            font-weight: 600;
            color: white;
            box-shadow: 0 10px 30px rgba(37, 99, 235, 0.4);
            transition: 0.3s;
        }

        .downloadBtn:hover {
            transform: translateY(-2px) !important;
        }

        /* loading screen */

        #splashScreen {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(255, 255, 255, 0.88);
            backdrop-filter: blur(15px);
            display: flex;
            align-items: center;
            justify-content: center;
            z-index: 99999;
        }

        .splash-loader {
            text-align: center;
        }

        .splash-text {
            margin-top: 15px;
            font-size: 14px;
            color: #666;
            font-weight: 500;
        }

        /* * flower loader */
        .loader-flower {
            position: relative;
            width: 40px;
            height: 40px;
            margin: auto;
        }

        .loader-flower span {
            position: absolute;
            width: 12px;
            height: 12px;
            background: #3b82f6;
            border-radius: 50%;
            animation: flower 1.4s infinite ease-in-out;
        }

        .loader-flower span:nth-child(1) {
            top: 0;
            left: 14px;
            animation-delay: 0s;
        }

        .loader-flower span:nth-child(2) {
            top: 14px;
            right: 0;
            animation-delay: 0.2s;
        }

        .loader-flower span:nth-child(3) {
            bottom: 0;
            left: 14px;
            animation-delay: 0.4s;
        }

        .loader-flower span:nth-child(4) {
            top: 14px;
            left: 0;
            animation-delay: 0.6s;
        }

        @keyframes flower {

            0%,
            100% {
                transform: scale(0.6);
                opacity: .6;
            }

            50% {
                transform: scale(1.2);
                opacity: 1;
            }
        }
    </style>

    <style>
        #hamburger {
            cursor: pointer;
            display: none;
        }

        @media (max-width:1008px) {

            .phone-img {
                display: block;
            }

            .main-body {
                /* padding: 10px; */
            }

            .business-grid {
                gap: 10px;

                grid-template-columns: repeat(2, 1fr);
                max-width: 100%;
                margin: 10px auto;
            }

            #main-box {
                width: calc(100% - 10px) !important;
                padding: 1px !important;

            }

            .content-card {
                width: 100% !important;
            }

            .hamburger {
                display: block !important;
            }

            .user-profile-main {
                display: block;
            }

            .otp-input,
            .otp-inputaadhaar,
            .otp-phoneinput,
            .otp-resend,
            .otp-auth2,
            .otp-emailadn,
            .otp-aadhaaradn {
                width: 43px !important;
                height: 43px !important;
            }

            #myForm {
                height: 100vh !important;
                /* background-position: center right; */
                background-position: right -45px center;
            }

            .top-actions {
                display: none;
            }

            #bankcircle {
                /* width: 44px !important;
     height: 44px !important; */

            }

            .sidebar {
                position: fixed;
                top: 0;
                left: -280px;
                width: 265px;
                height: 100%;
                /* background: rgba(255, 255, 255, 0.7); */
                /* backdrop-filter: blur(20px); */
                /* -webkit-backdrop-filter: blur(20px); */
                box-shadow: 0 20px 60px rgba(0, 0, 0, 0.15);
                transition: all 0.4s cubic-bezier(0.25, 1, 0.5, 1);
                z-index: 10000;
                border-right: 1px solid rgba(255, 255, 255, 0.2);
            }

            #sidebar.sidebar-open {
                left: 0;
            }

            .col-md-8 {
                flex: 0 0 auto;
                width: 100% !important;
            }

            .sidebar.sidebar-open~.contennt {
                transform: translateX(220px) scale(0.98);
                filter: blur(2px);
                opacity: 0.9;
                transition: all 0.4s cubic-bezier(0.25, 1, 0.5, 1);
            }

            #overlay {
                position: fixed;
                top: 0;
                left: 0;
                width: 100%;
                height: 100%;
                background: rgba(0, 0, 0, 0.3);
                backdrop-filter: blur(3px);
                opacity: 0;
                visibility: hidden;
                transition: all 0.3s ease;
                z-index: 998;
            }

            #overlay.active {
                opacity: 1;
                visibility: visible;
            }

            .hamburger.active {
                transform: rotate(90deg) scale(1.1);
            }

            .content-card {
                padding: 20px 0px !important;
            }

            .sidebar::before {
                content: "";
                position: absolute;
                top: 0;
                right: -2px;
                width: 3px;
                height: 100%;
                /* background: linear-gradient(to bottom, #00c6ff, #0072ff); */
                opacity: 0.6;
            }

            .rz-title {
                font-size: 45px;
            }

            .topbaar {
                position: sticky;
                top: 0;
                z-index: 1000;
                background: rgba(255, 255, 255, 0.9) !important;
                backdrop-filter: blur(20px) saturate(180%) !important;
                -webkit-backdrop-filter: blur(20px) saturate(180%) !important;
                box-shadow: 0 8px 30px rgba(0, 0, 0, 0.04);
                margin: 0px 0px !important;
                padding: 5px 5px !important;



            }

            #logoimage {
                margin: 0px !important;
            }

            .businesssdetailstitle {
                margin-top: 5px !important;
            }

            .ios-card {
                display: none;
            }

            .bs-stepper-header {
                display: none !important;
            }

            .blrr {
                display: none !important;
            }

            /* ===============================
GLOBAL FIX
=============================== */

            #kycPreview {
                max-width: 100%;
                width: 100%;
                margin: auto;
                overflow-x: hidden;
            }

            /* TABLE FIX */
            #kycPreview table {
                width: 100% !important;
                table-layout: fixed;
                word-wrap: break-word;
            }

            #kycPreview td,
            #kycPreview th {
                word-break: break-word;
                font-size: 13px;
            }

            /* IMAGE / PDF FIX */
            .file-finalpreview img,
            .file-finalpreview iframe {
                width: 100%;
                max-width: 100%;
                height: auto;
            }

            /* SIGNATURE BOX */
            .file-finalpreview_auth img {
                width: 100px;
                height: auto;
            }

            /* ===============================
MOBILE RESPONSIVE
=============================== */

            @media (max-width: 768px) {

                table,
                th,
                td {
                    border: none !important;
                    background-color: transparent !important;
                }

                #kycPreview {
                    padding: 12px !important;
                    /* border-radius: 12px; */
                }

                /* REMOVE PRINT WIDTH */
                #kycPreview {
                    width: 100% !important;
                    height: auto !important;
                }

                /* HEADER FIX */
                #kycPreview h4 {
                    font-size: 18px;
                }

                #kycPreview h5 {
                    font-size: 16px;
                }

                /* TABLE STACK (IMPORTANT 🔥) */
                #kycPreview table,
                #kycPreview tbody,
                #kycPreview tr,
                #kycPreview td,
                #kycPreview th {
                    display: block;
                    width: 100%;
                }

                #kycPreview tr {
                    margin-bottom: 10px;
                    /* border: 1px solid #eee; */
                    border-radius: 8px;
                    padding: 6px;
                }

                #kycPreview td {
                    border: none !important;
                    padding: 6px 8px;
                }

                /* LABEL STYLE */
                #kycPreview td:first-child {
                    font-weight: 600;
                    color: #555;
                    font-size: 12px;
                }

                /* VALUE STYLE */
                #kycPreview td:last-child {
                    font-size: 13px;
                }

                /* DOCUMENT SECTION */
                .file-finalpreview {
                    text-align: center;
                }

                /* SIGNATURE TABLE FIX */
                #kycPreview table[border] {
                    display: block;
                }

                #kycPreview table[border] td {
                    text-align: center;
                }

                /* DECLARATION FIX */
                .declaration-section {
                    font-size: 16px;
                }

                .logotitle {
                    margin: -10px !important;
                }

                .previewstruct {
                    width: 100% !important;
                }
            }


            /* ===============================
            SMALL PHONE (EXTRA FIX)
            =============================== */

            @media and screen (max-width: 480px) {

                #kycPreview {
                    padding: 8px !important;
                }

                #kycPreview h4 {
                    font-size: 16px;
                }

                #kycPreview h5 {
                    font-size: 14px;
                }

                #kycPreview td {
                    font-size: 12px;
                }

                .businesssdetailstitle {
                    margin-top: 5px !important;
                }

                .logotitle {
                    margin: 0px !important;
                }

            }



            /* .overlay {
        display: none;
    }

    .overlay.active {
        display: block;
    }

    .main-content {
        margin-left: 0px !important;
        margin: 0px !important;
        width: 100% !important;
    } */

        }

        .ios-title {
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        html.dark-theme #kycPreview {
            background-color: #000000d6 !important;
            backdrop-filter: blur(20px);
        }
    </style>
</head>

<body>

    <!-- splash screen -->
    <div id="splashScreen">

        <div class="splash-loader">

            <div class="loader-flower">
                <span></span>
                <span></span>
                <span></span>
                <span></span>
            </div>

            <p class="splash-text">Initializing your application…</p>

        </div>

    </div>

    <div id="overlay"></div>
    <div class="wrapper" style="display: flex; flex-direction:column; height:100vh; ">
        <!-- topbar -->

        <div class="topbaar d-flex mx-2 my-1" style="align-items:center; justify-content:space-between;">

            <div class="logo d-flex " style="justify-content: center; align-items:center;">
                <i class="fa fa-bars hamburger" id="hamburger" style="color:black"></i>
                <a><img src="../assets/images/imoneypaylogo.jpg" alt="Logo" id="itlg"
                        style="max-height: 25px; margin-left:15px; margin-top:5px !important;"></a>

            </div>
            <!-- <div class="top-right">Audit Dashboard</div> -->

            <div class="profile-dropdown d-flex align-items-center gap-2">
                <!-- <div class="nav-item dark-mode d-none d-sm-flex">
                    <a class="nav-link dark-mode-icon" href="javascript:;"><i class='bx bx-moon'></i>
                    </a>
                </div> -->
                <?php include 'user_profile.php' ?>
            </div>
        </div>
        <!-- /////// -->

        <form action="" method="POST" enctype="multipart/form-data">
            <!-- for passing the id field -->
            <input type="text" hidden name="businame" id="businame" value="<?= $appData['businessname'] ?>" >
            <input type="text" hidden name="applicationid" id="applicationid" value="<?= $appData['id'] ?>" >
            <!-- ///////// -->
            <div style=" margin-bottom:0px !important; flex:1; height:100%;">
                <div class="card" style="height: 100%; box-shadow:none !important;">
                    <div class="card-body blr" style="padding: 0px;">
                        <div id="stepper3" class="bs-stepper gap-0 vertical blr" style="height: 100%; ">
                            <div style="height: 100%; max-width:300px; display:flex; flex-direction:column;  justify-content:space-between;"
                                class="blr blrr">
                                <!-- route line -->
                                <div class="bs-stepper-header" role="tablist" style="background: transparent;">
                                    <div class="step w-100" data-target="#test-vl-1">
                                        <div class="step-trigger d-flex flex-column align-items-center" role="tab"
                                            id="stepper3trigger1" aria-controls="test-vl-1">

                                            <!-- Application Info -->
                                            <div class="ios-card mb-4" style="width: 100% !important;">

                                                <!-- Row 1 : Application Info -->
                                                <div class="ios-row">

                                                    <div class="ios-title">
                                                        <?= htmlspecialchars($appData['businessname']) ?>
                                                    </div>

                                                    <div class="ios-sub">
                                                        KYC Application Preview
                                                    </div>

                                                    <div class="ios-status">
                                                        <?= htmlspecialchars($appData['status']) ?>
                                                    </div>

                                                </div>

                                                <div class="ios-divider"></div>

                                                <!-- Row 2 : Merchant Info -->
                                                <div class="ios-row">

                                                    <div class="ios-merchant-name">
                                                        <?= htmlspecialchars($merchantname) ?>
                                                    </div>

                                                    <div class="ios-merchant-info">
                                                        <?= htmlspecialchars($merData['email']) ?>
                                                    </div>

                                                    <div class="ios-merchant-info">
                                                        <?= htmlspecialchars($merData['phone']) ?>
                                                    </div>

                                                </div>

                                            </div>

                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="position-relative autth-img-cover-login d-flex"
                                style="width: 100% ; height:100%;">
                                <!-- welcome -->
                                <!-- welcome screen page  -->


                                <div class="bs-stepper-content py-5 "
                                    style="height: 750px; overflow-y: scroll !important;">

                                    <!-- business details -->

                                    <!-- authorization details -->

                                    <!-- Bank Account details -->

                                    <!-- document submission -->

                                    <!-- declarations -->

                                    <!-- submission form -->
                                    <div id="test-vl-1" role="tabpanel" class="bs-stepper-pane content fade wrapper "
                                        aria-labelledby="stepper3trigger1">



                                        <!-- pdf html template -->
                                        <div class="container border p-4 bg-white blr" id="kycPreview" style="
                                            width: 210mm;
                                            height: auto;
                                            overflow-y: scroll;
                                            padding: 15mm 10mm;
                                            background: white;
                                            border-radius:10px;
                                              background: rgba(255, 255, 255, 0.08);
    backdrop-filter: blur(20px);
    -webkit-backdrop-filter: blur(20px);
    border-radius: 16px;
    border: 1px solid rgba(255,255,255,0.15);
    box-shadow: 0 10px 40px rgba(0,0,0,0.3);
                                            
                                            font-size: 12px; h4,
                                            h5 {
                                               page-break-after: avoid;
                                               margin-top: 24px;
                                               font-weight: bold;
                                               color:rgb(1, 60, 123);
                                            } ">

                                            <!-- timestamp -->
                                            <table class="table" id="" style="border: none !important;">
                                                <thead style="border: none !important;">
                                                    <tr style="border: none !important;">
                                                        <td colspan="2" class="text-end"
                                                            style="border: none !important; background:none">
                                                            <strong>Date & Time:</strong> <span id=""><input type="text"
                                                                    style="border: none;"
                                                                    value="<?= date('d M Y h:i A', strtotime(htmlspecialchars($appData['created_at']))) ?>"
                                                                    autocomplete="off" disabled></span>
                                                        </td>
                                                    </tr>
                                                </thead>
                                                <!-- rest of your table rows go here... -->
                                            </table>




                                            <!--  -->


                                            <div class="text-center mb-4 logotitle" style="margin-top:-75px">
                                                <img src="../assets/images/imoneypaylogo.png" alt="Logo"
                                                    style="max-height: 45px; margin-top: 5px;">
                                                <h4 class="text-medium">I Money Pay Private Limited</h4>
                                                <h5 class="mt-2 fw-bold "
                                                    style="color:rgb(3, 106, 216); margin-bottom:10px;">MERCHANT
                                                    ONBOARDING FORM</h5>
                                            </div>

                                            <!-- 1. Business Details -->
                                            <h5 class="fw-bold " style="color:rgb(3, 106, 216); margin-top:-15px;">1.
                                                Business Details</h5>
                                            <table class="table table-bordered align-middle">
                                                <tr>
                                                    <td style="width: 40%;">Business Name</td>
                                                    <td style="width: 60%;"><span id="businessname"></span></td>
                                                </tr>
                                                <tr>
                                                    <td>Type of Entity</td>
                                                    <td><span id="entity"></span></td>
                                                </tr>
                                                <tr>
                                                    <td>Date of Incorporation</td>
                                                    <td>
                                                        <span>
                                                            <?php
                                                            $doi = trim($appData['doi'] ?? '');

                                                            try {
                                                                if ($doi && $doi !== '0000-00-00') {
                                                                    if (strpos($doi, '/') !== false) {
                                                                        $d = DateTime::createFromFormat('d/m/Y', $doi);
                                                                    } else {
                                                                        $d = new DateTime($doi);
                                                                    }

                                                                    echo ($d && $d->format('Y') > 1970) ? $d->format('d M Y') : '-';
                                                                } else {
                                                                    echo '-';
                                                                }
                                                            } catch (Exception $e) {
                                                                echo '-';
                                                            }
                                                            ?>
                                                        </span>
                                                    </td>
                                                </tr>
                                                <tr>
                                                    <td>Nature of Business</td>
                                                    <td><span id="nob"></span></td>
                                                </tr>
                                                <tr>
                                                    <td>Business Category</td>
                                                    <td><span id="businesscategory"></span></td>
                                                </tr>
                                                <tr>
                                                    <td>Business Sub-Category</td>
                                                    <td><span id="businesssubcategory"></span></td>
                                                </tr>
                                                <tr>
                                                    <td>GSTIN</td>
                                                    <td><span id="gstin"></span></td>
                                                </tr>
                                                <tr>
                                                    <td>Business PAN Number</td>
                                                    <td><span id="pan"></span></td>
                                                </tr>
                                                <tr>
                                                    <td>Business PAN Name</td>
                                                    <td><span
                                                            id="pan"><?php echo $appData['business_pan_name'] ?></span>
                                                    </td>
                                                </tr>
                                                <tr>
                                                    <td>Registered Business Address</td>
                                                    <td><span id="registeredbsuiness"></span></td>
                                                </tr>
                                                <tr>
                                                    <td>Operating Address (if different)</td>
                                                    <td><span id="operatingaddress"></span></td>
                                                </tr>
                                                <tr>
                                                    <td>Website URL</td>
                                                    <td><span id="url"></span></td>
                                                </tr>
                                                <tr>
                                                    <td>App URL (android)</td>
                                                    <td><span id="appurl1value"><?php echo $appData['appurl1'] ?></span>
                                                    </td>
                                                </tr>
                                                <tr>
                                                    <td>App URL (ios)</td>
                                                    <td><span id="appurl2value"><?php echo $appData['appurl2'] ?></span>
                                                    </td>
                                                </tr>
                                                <tr>
                                                    <td>Other URL </td>
                                                    <td><span
                                                            id="otherurlvalue"><?php echo $appData['otherurl'] ?></span>
                                                    </td>
                                                </tr>
                                                <tr>
                                                    <td>Applicant Name</td>
                                                    <td><span id="applicantname"></span></td>
                                                </tr>
                                                <tr>
                                                    <td>Business Contact Number</td>
                                                    <td><span id="businessnumber"></span></td>
                                                </tr>
                                                <tr>
                                                    <td>Support Email ID</td>
                                                    <td><span id="supportemail"></span></td>
                                                </tr>
                                            </table>

                                            <!-- 2. Authorized Signatory -->
                                            <div>
                                                <h5 class="fw-bold  mt-1"
                                                    style="color:rgb(3, 106, 216); page-break-before: always;">2.
                                                    Authorized Signatory Details</h5>
                                                <table class="table table-bordered align-middle">
                                                    <tr>
                                                        <td>Full Name</td>
                                                        <td><span id="fullname">
                                                                <?php
                                                                $gender = strtolower($appData['gender_auth1'] ?? '');
                                                                $prefix = ($gender == 'm') ? 'Mr.' : (($gender == 'f') ? 'Ms.' : '');
                                                                echo $prefix . ' ' . ($appData['fullname'] ?? '');
                                                                ?>
                                                            </span>
                                                        </td>
                                                    </tr>
                                                    <tr>
                                                        <td>Designation</td>
                                                        <td><span id="designation"></span></td>
                                                    </tr>
                                                    <tr>
                                                        <td>Mobile Number</td>
                                                        <td><span id="number"></span></td>
                                                    </tr>
                                                    <tr>
                                                        <td>Email ID</td>
                                                        <td><span id="personalemail"></span></td>
                                                    </tr>
                                                    <tr>
                                                        <td>Aadhaar Number</td>
                                                        <td><span id="aadhaarnumber"></span></td>
                                                    </tr>
                                                    <tr>
                                                        <td>Date of Birth</td>
                                                        <td>
                                                            <span id="dob_auth1value">
                                                                <?php
                                                                $dob = trim($appData['dob_auth1'] ?? '');

                                                                try {
                                                                    if ($dob && $dob !== '0000-00-00') {
                                                                        if (strpos($dob, '/') !== false) {
                                                                            $d = DateTime::createFromFormat('d/m/Y', $dob);
                                                                        } else {
                                                                            $d = new DateTime($dob);
                                                                        }

                                                                        echo ($d && $d->format('Y') > 1970) ? $d->format('d M Y') : '-';
                                                                    } else {
                                                                        echo '-';
                                                                    }
                                                                } catch (Exception $e) {
                                                                    echo '-';
                                                                }
                                                                ?>
                                                            </span>
                                                        </td>
                                                    </tr>
                                                    <tr>
                                                        <td>PAN Number</td>
                                                        <td><span id="pannumber"></span></td>
                                                    </tr>
                                                    <tr>
                                                        <td>Address</td>
                                                        <td><span
                                                                id="address_auth1value"><?php echo $appData['address_auth1'] ?></span>
                                                        </td>
                                                    </tr>
                                                    <tr>
                                                        <td>Passport-size Photograph</td>
                                                        <td>
                                                            <?= !empty($docData['photograph']) ? 'Attached below' : 'Not added' ?>
                                                        </td>
                                                    </tr>
                                                </table>
                                            </div><br>

                                            <!-- 3. Authorized Signatory 2 -->
                                            <div>
                                                <h5 class="fw-bold mt-2" style="color:rgb(3, 106, 216);">3. Authorized
                                                    Signatory Details 2 (If any)</h5>
                                                <table class="table table-bordered align-middle">
                                                    <tr>
                                                        <td>Full Name</td>
                                                        <td><span id="fullnameadn">
                                                                <?php
                                                                $gender = strtolower($appData['gender_auth2'] ?? '');
                                                                $prefix = ($gender == 'm') ? 'Mr.' : (($gender == 'f') ? 'Ms.' : '');
                                                                echo $prefix . ' ' . ($appData['fullnameadn'] ?? '');
                                                                ?>
                                                            </span></td>
                                                    </tr>
                                                    <tr>
                                                        <td>Designation</td>
                                                        <td><span id="designationadn"></span></td>
                                                    </tr>
                                                    <tr>
                                                        <td>Mobile Number</td>
                                                        <td><span id="numberadn"></span></td>
                                                    </tr>
                                                    <tr>
                                                        <td>Email ID</td>
                                                        <td><span id="personalemailadn"></span></td>
                                                    </tr>
                                                    <tr>
                                                        <td>Aadhaar Number</td>
                                                        <td><span id="aadhaarnumberadn"></span></td>
                                                    </tr>
                                                    <tr>
                                                        <td>Date of Birth</td>
                                                        <td>
                                                            <span id="dob_auth2value">
                                                                <?php
                                                                $dob = trim($appData['dob_auth2'] ?? '');

                                                                try {
                                                                    if ($dob && $dob !== '0000-00-00') {
                                                                        if (strpos($dob, '/') !== false) {
                                                                            $d = DateTime::createFromFormat('d/m/Y', $dob);
                                                                        } else {
                                                                            $d = new DateTime($dob);
                                                                        }

                                                                        echo ($d && $d->format('Y') > 1970) ? $d->format('d M Y') : '-';
                                                                    } else {
                                                                        echo '-';
                                                                    }
                                                                } catch (Exception $e) {
                                                                    echo '-';
                                                                }
                                                                ?>
                                                            </span>
                                                        </td>
                                                    </tr>
                                                    <tr>
                                                        <td>PAN Number</td>
                                                        <td><span id="pannumberadn"></span></td>
                                                    </tr>
                                                    <tr>
                                                        <td>Address</td>
                                                        <td><span
                                                                id="address_auth2value"><?php echo $appData['address_auth2'] ?></span>
                                                        </td>
                                                    </tr>
                                                    <tr>
                                                        <td>Passport-size Photograph</td>
                                                        <td>
                                                            <?= !empty($docData['signatoryphotoadnfile']) ? 'Attached below' : 'Not added' ?>
                                                        </td>
                                                    </tr>
                                                </table>
                                            </div>

                                            <!-- 4. Bank Account Details -->
                                            <h5 class="fw-bold  mt-4" style="color:rgb(3, 106, 216);">4. Bank Account
                                                Details</h5>
                                            <table class="table table-bordered align-middle">
                                                <tr>
                                                    <td>Account Holder Name</td>
                                                    <td><span id="accountname"></span></td>
                                                </tr>
                                                <tr>
                                                    <td>Bank Name</td>
                                                    <td><span id="bankname"></span></td>
                                                </tr>
                                                <tr>
                                                    <td>Branch Name</td>
                                                    <td><span id="branchname"></span></td>
                                                </tr>
                                                <tr>
                                                    <td>Account Number</td>
                                                    <td><span id="accountnumber"></span></td>
                                                </tr>
                                                <tr>
                                                    <td>IFSC Code</td>
                                                    <td><span id="ifsccode"></span></td>
                                                </tr>
                                                <tr>
                                                    <td>Account Type</td>
                                                    <td><span id="accounttype"></span></td>
                                                </tr>
                                                <tr>
                                                    <td>Cancelled Cheque</td>
                                                    <td>
                                                        <?= !empty($docData['cancelledchequefile']) ? 'Attached below' : 'Not added' ?>
                                                    </td>
                                                </tr>
                                            </table>
                                            <h6 class="fw-bold  mt-4" style="color:rgb(3, 106, 216);"> Secondary Bank
                                                Account Details</h6>
                                            <table class="table table-bordered align-middle">
                                                <tr>
                                                    <td>Account Holder Name</td>
                                                    <td><span id="accountnameadn"></span></td>
                                                </tr>
                                                <tr>
                                                    <td>Bank Name</td>
                                                    <td><span id="banknameadn"></span></td>
                                                </tr>
                                                <tr>
                                                    <td>Branch Name</td>
                                                    <td><span id="branchnameadn"></span></td>
                                                </tr>
                                                <tr>
                                                    <td>Account Number</td>
                                                    <td><span id="accountnumberadn"></span></td>
                                                </tr>
                                                <tr>
                                                    <td>IFSC Code</td>
                                                    <td><span id="ifsccodeadn"></span></td>
                                                </tr>
                                                <tr>
                                                    <td>Account Type</td>
                                                    <td><span id="accounttypeadn"></span></td>
                                                </tr>
                                                <tr>
                                                    <td>Cancelled Cheque</td>
                                                    <td>TO BE ATTACHED SEPARATELY</td>
                                                </tr>
                                            </table>
                                            <!-- document -->

                                            <h5 class="fw-bold  "
                                                style="color:rgb(3, 106, 216); page-break-before: always; margin-top: 15px">
                                                5. Documents uploaded</h5>
                                            <table class="table table-bordered mt-4">
                                                <thead>
                                                    <tr>
                                                        <th>Document</th>
                                                        <th>Uploaded File</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <!-- //////////// -->
                                                    <tr>
                                                        <td colspan="2" class="text-primary"
                                                            style="margin-bottom: -10px;">Authorized Director 1</td>
                                                    <tr>
                                                        <td>Aadhaar Card</td>
                                                        <td>
                                                            <div id="aadhaarpreview">
                                                                <?php if (!empty($docData['aadhaarfile'])):
                                                                    $aadhaarfile = decryptValue($docData['aadhaarfile']); ?>
                                                                    <p>
                                                                        <a href="<?= $aadhaarfile ?>" target="_blank">
                                                                            View uploaded file
                                                                        </a>
                                                                    </p>
                                                                <?php else: ?>
                                                                    <p style="color: #888;">No file uploaded</p>
                                                                <?php endif; ?>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                    <tr>
                                                        <td>PAN Card</td>
                                                        <td>
                                                            <div id="personalpanpreview">
                                                                <?php if (!empty($docData['personalpanfile'])):
                                                                    $personalpanfile = decryptValue($docData['personalpanfile']); ?>
                                                                    <p>
                                                                        <a href="<?= $personalpanfile ?>" target="_blank">
                                                                            View uploaded file
                                                                        </a>
                                                                    </p>
                                                                <?php else: ?>
                                                                    <p style="color: #888;">No file uploaded</p>
                                                                <?php endif; ?>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                    <tr>
                                                        <td>Photograph</td>
                                                        <td>
                                                            <div id="photographpreview">
                                                                <?php if (!empty($docData['photograph'])):
                                                                    $photograph = decryptValue($docData['photograph']); ?>
                                                                    <p>
                                                                        <a href="<?= $photograph ?>" target="_blank">
                                                                            View uploaded file
                                                                        </a>
                                                                    </p>
                                                                <?php else: ?>
                                                                    <p style="color: #888;">No file uploaded</p>
                                                                <?php endif; ?>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                    <td>Signature</td>
                                                    <td>
                                                        <div id="signatorysignfilepreview">
                                                            <?php if (!empty($docData['signatorysignfile'])):
                                                                $signatorysignfile = decryptValue($docData['signatorysignfile']); ?>
                                                                <p>
                                                                    <a href="<?= $signatorysignfile ?>" target="_blank">
                                                                        View uploaded file
                                                                    </a>
                                                                </p>
                                                            <?php else: ?>
                                                                <p style="color: #888;">No file uploaded</p>
                                                            <?php endif; ?>
                                                        </div>
                                                    </td>
                                                    </tr>
                                                    <tr>
                                                        <td>Address (Aadhaar Card/ Electricity Bill / Telephonic Bill /
                                                            Proof of gas connection / Water Bi/ Voter ID Card)</td>
                                                        <td>
                                                            <div id="addressfilepreview">
                                                                <?php if (!empty($docData['addressfile'])):
                                                                    $addressfile = decryptValue($docData['addressfile']); ?>
                                                                    <p>
                                                                        <a href="<?= $addressfile ?>" target="_blank">
                                                                            View uploaded file
                                                                        </a>
                                                                    </p>
                                                                <?php else: ?>
                                                                    <p style="color: #888;">No file uploaded</p>
                                                                <?php endif; ?>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                    <tr>
                                                        <td>Cancelled Cheque</td>
                                                        <td>
                                                            <div id="cancelledchequefile">
                                                                <?php if (!empty($docData['cancelledchequefile'])):
                                                                    $cancelledchequefile = decryptValue($docData['cancelledchequefile']); ?>
                                                                    <p>
                                                                        <a href="<?= $cancelledchequefile ?>"
                                                                            target="_blank">
                                                                            View uploaded file
                                                                        </a>
                                                                    </p>
                                                                <?php else: ?>
                                                                    <p style="color: #888;">No file uploaded</p>
                                                                <?php endif; ?>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                    <!-- for signatory 2 -->
                                                    <tr>
                                                        <td colspan="2" class="text-primary"
                                                            style="margin-bottom: -10px;">Authorized Director 2</td>
                                                    </tr>
                                                    <tr>
                                                        <td>Aadhaar Card</td>
                                                        <td>
                                                            <div id="aadhaaradnfilepreview">
                                                                <?php if (!empty($docData['aadhaaradnfile'])):
                                                                    $aadhaaradnfile = decryptValue($docData['aadhaaradnfile']); ?>
                                                                    <p>
                                                                        <a href="<?= $aadhaaradnfile ?>" target="_blank">
                                                                            View uploaded file
                                                                        </a>
                                                                    </p>
                                                                <?php else: ?>
                                                                    <p style="color: #888;">No file uploaded</p>
                                                                <?php endif; ?>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                    <tr>
                                                        <td>PAN Card</td>
                                                        <td>
                                                            <div id="personalpanadnfilepreview">
                                                                <?php if (!empty($docData['personalpanadnfile'])):
                                                                    $personalpanadnfile = decryptValue($docData['personalpanadnfile']); ?>
                                                                    <p>
                                                                        <a href="<?= $personalpanadnfile ?>"
                                                                            target="_blank">
                                                                            View uploaded file
                                                                        </a>
                                                                    </p>
                                                                <?php else: ?>
                                                                    <p style="color: #888;">No file uploaded</p>
                                                                <?php endif; ?>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                    <tr>
                                                        <td>Photograph</td>
                                                        <td>
                                                            <div id="signatoryphotoadnfilepreview">
                                                                <?php if (!empty($docData['signatoryphotoadnfile'])):
                                                                    $signatoryphotoadnfile = decryptValue($docData['signatoryphotoadnfile']); ?>
                                                                    <p>
                                                                        <a href="<?= $signatoryphotoadnfile ?>"
                                                                            target="_blank">
                                                                            View uploaded file
                                                                        </a>
                                                                    </p>
                                                                <?php else: ?>
                                                                    <p style="color: #888;">No file uploaded</p>
                                                                <?php endif; ?>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                    <tr>
                                                        <td>Signature</td>
                                                        <td>
                                                            <div id="signatorysignadnfilepreview">
                                                                <?php if (!empty($docData['signatorysignadnfile'])):
                                                                    $signatorysignadnfile = decryptValue($docData['signatorysignadnfile']); ?>
                                                                    <p>
                                                                        <a href="<?= $signatorysignadnfile ?>"
                                                                            target="_blank">
                                                                            View uploaded file
                                                                        </a>
                                                                    </p>
                                                                <?php else: ?>
                                                                    <p style="color: #888;">No file uploaded</p>
                                                                <?php endif; ?>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                    <tr>
                                                        <td>Address (Aadhaar Card/ Electricity Bill / Telephonic Bill /
                                                            Proof of gas connection / Water Bi/ Voter ID Card)</td>
                                                        <td>
                                                            <div id="addressadnfilepreview">
                                                                <?php if (!empty($docData['addressadnfile'])):
                                                                    $addressadnfile = decryptValue($docData['addressadnfile']); ?>
                                                                    <p>
                                                                        <a href="<?= $addressadnfile ?>" target="_blank">
                                                                            View uploaded file
                                                                        </a>
                                                                    </p>
                                                                <?php else: ?>
                                                                    <p style="color: #888;">No file uploaded</p>
                                                                <?php endif; ?>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                    <tr>
                                                        <td>Cancelled Cheque</td>
                                                        <td>
                                                            <div id="cancelledchequefileadn">
                                                                <?php if (!empty($docData['cancelledchequefileadn'])):
                                                                    $cancelledchequefileadn = decryptValue($docData['cancelledchequefileadn']); ?>
                                                                    <p>
                                                                        <a href="<?= $cancelledchequefileadn ?>"
                                                                            target="_blank">
                                                                            View uploaded file
                                                                        </a>
                                                                    </p>
                                                                <?php else: ?>
                                                                    <p style="color: #888;">No file uploaded</p>
                                                                <?php endif; ?>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                    <!-- //////////// -->
                                                    <tr>
                                                        <td colspan="2" class="text-primary fw-bold"
                                                            style="color:rgb(3, 106, 216);">Business Documents</td>
                                                    </tr>
                                                    <tr>
                                                        <td>Certificate of Incorporation (COI) / Business Registration
                                                            Certificate</td>
                                                        <td>
                                                            <div id="coifilepreview">
                                                                <?php if (!empty($docData['coifile'])):
                                                                    $coifile = decryptValue($docData['coifile']); ?>
                                                                    <p>
                                                                        <a href="<?= $coifile ?>" target="_blank">
                                                                            View uploaded file
                                                                        </a>
                                                                    </p>
                                                                <?php else: ?>
                                                                    <p style="color: #888;">No file uploaded</p>
                                                                <?php endif; ?>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                    <tr>
                                                        <td>Memorandum of Association (MOA)</td>
                                                        <td>
                                                            <div id="moafilepreview">
                                                                <?php if (!empty($docData['moafile'])):
                                                                    $moafile = decryptValue($docData['moafile']); ?>
                                                                    <p>
                                                                        <a href="<?= $moafile ?>" target="_blank">
                                                                            View uploaded file
                                                                        </a>
                                                                    </p>
                                                                <?php else: ?>
                                                                    <p style="color: #888;">No file uploaded</p>
                                                                <?php endif; ?>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                    <tr>
                                                        <td>Articles of Association (AOA) </td>
                                                        <td>
                                                            <div id="aoafilepreview">
                                                                <?php if (!empty($docData['aoafile'])):
                                                                    $aoafile = decryptValue($docData['aoafile']); ?>
                                                                    <p>
                                                                        <a href="<?= $aoafile ?>" target="_blank">
                                                                            View uploaded file
                                                                        </a>
                                                                    </p>
                                                                <?php else: ?>
                                                                    <p style="color: #888;">No file uploaded</p>
                                                                <?php endif; ?>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                    <tr>
                                                        <td>Board Resolution (BR) / Letter of Authorization for
                                                            Signatory</td>
                                                        <td>
                                                            <div id="brfilepreview">
                                                                <?php if (!empty($docData['brfile'])):
                                                                    $brfile = decryptValue($docData['brfile']); ?>
                                                                    <p>
                                                                        <a href="<?= $brfile ?>" target="_blank">
                                                                            View uploaded file
                                                                        </a>
                                                                    </p>
                                                                <?php else: ?>
                                                                    <p style="color: #888;">No file uploaded</p>
                                                                <?php endif; ?>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                    <tr>
                                                        <td>UDYAM Registration Certificate (If Available)</td>
                                                        <td>
                                                            <div id="udyamfilepreview">
                                                                <?php if (!empty($docData['udyamfile'])):
                                                                    $udyamfile = decryptValue($docData['udyamfile']); ?>
                                                                    <p>
                                                                        <a href="<?= $udyamfile ?>" target="_blank">
                                                                            View uploaded file
                                                                        </a>
                                                                    </p>
                                                                <?php else: ?>
                                                                    <p style="color: #888;">No file uploaded</p>
                                                                <?php endif; ?>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                    <tr>
                                                        <td>GSTIN Certificate</td>
                                                        <td>
                                                            <div id="gstinfilepreview">
                                                                <?php if (!empty($docData['gstinfile'])):
                                                                    $gstinfile = decryptValue($docData['gstinfile']); ?>
                                                                    <p>
                                                                        <a href="<?= $gstinfile ?>" target="_blank">
                                                                            View uploaded file
                                                                        </a>
                                                                    </p>
                                                                <?php else: ?>
                                                                    <p style="color: #888;">No file uploaded</p>
                                                                <?php endif; ?>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                    <tr>
                                                        <td>List of Directors/Partners/Beneficial Ownership (BO)</td>
                                                        <td>
                                                            <div id="bofilepreview">
                                                                <?php if (!empty($docData['bofile'])):
                                                                    $bofile = decryptValue($docData['bofile']); ?>
                                                                    <p>
                                                                        <a href="<?= $bofile ?>" target="_blank">
                                                                            View uploaded file
                                                                        </a>
                                                                    </p>
                                                                <?php else: ?>
                                                                    <p style="color: #888;">No file uploaded</p>
                                                                <?php endif; ?>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                    </tr>

                                                    <tr>
                                                        <td>Rent Agreement / Lease Agreement / Property Tax Receipt
                                                            (Mandatory if there is a change in address of Principal
                                                            Place Of Business ) *</td>
                                                        <td>
                                                            <div id="rentfilepreview">
                                                                <?php if (!empty($docData['rentfile'])):
                                                                    $rentfile = decryptValue($docData['rentfile']); ?>
                                                                    <p>
                                                                        <a href="<?= $rentfile ?>" target="_blank">
                                                                            View uploaded file
                                                                        </a>
                                                                    </p>
                                                                <?php else: ?>
                                                                    <p style="color: #888;">No file uploaded</p>
                                                                <?php endif; ?>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                    <tr>
                                                        <td>ANNEXURE B Form with Signature and Stamp</td>
                                                        <td>
                                                            <div id="annexurebfilepreview">
                                                                <?php if (!empty($docData['annexurebfile'])):
                                                                    $annexurebfile = decryptValue($docData['annexurebfile']); ?>
                                                                    <p>
                                                                        <a href="<?= $annexurebfile ?>" target="_blank">
                                                                            View uploaded file
                                                                        </a>
                                                                    </p>
                                                                <?php else: ?>
                                                                    <p style="color: #888;">No file uploaded</p>
                                                                <?php endif; ?>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                </tbody>
                                            </table>

                                            <!-- aanexure a -->

                                            <div style="page-break-before: always;"></div>

                                            <h5 class="fw-bold text-primary mb-3">Annexure A</h5>
                                            <table class="table table-bordered">
                                                <tbody>
                                                    <tr>
                                                        <td class="fw-semibold">1. Total Volumes in amount and number of
                                                            users</td>
                                                        <td>
                                                            a. Volumes in amount: <span id="totalvolume"></span><br>
                                                            b. Number of users: <span id="numberofusers"></span>
                                                        </td>
                                                    </tr>
                                                    <tr>
                                                        <td class="fw-semibold">2. Projections for the next six months
                                                        </td>
                                                        <td>
                                                            a. Amount: <span id="sixmonthprojectionamount"></span><br>
                                                            b. Number of users: <span
                                                                id="sixmonthprojectionuser"></span>
                                                        </td>
                                                    </tr>
                                                    <tr>
                                                        <td class="fw-semibold">3. Number of transactions / frequencies
                                                            in a day</td>
                                                        <td><span id="numoftransactions"></span></td>
                                                    </tr>
                                                    <tr>
                                                        <td class="fw-semibold">4. Volume of total amount disbursed /
                                                            distributed in a day</td>
                                                        <td><span id="disbursedamount"></span></td>
                                                    </tr>
                                                    <tr>
                                                        <td class="fw-semibold">5. Minimum and Maximum transaction
                                                            amount</td>
                                                        <td>
                                                            a. Minimum Amount: <span id="mintransaction"></span><br>
                                                            b. Maximum Amount: <span id="maxtransaction"></span>
                                                        </td>
                                                    </tr>
                                                    <tr>
                                                        <td class="fw-semibold">6. Threshold limit and/or daily payout
                                                            that can be fixed</td>
                                                        <td><span id="thresholdlimit"></span></td>
                                                    </tr>
                                                </tbody>
                                            </table>


                                            <!-- documents preview -->

                                            <!-- <h5 class="mt-5 text-primary"> Attched Documents</h5>
                                            <div id="documentsPreviewSection" style="border:1px solid #ddd; padding:15px; margin-top:15px;">
                                                <div class="mb-3">
                                                    <strong>Aadhaar Card:</strong><br>
                                                    <div class="pdfpreview" id="aadhaardisplay" class="mt-2"></div>
                                                </div>

                                                <div class="mb-3">
                                                    <strong>PAN Card:</strong><br>
                                                    <div id="pandisplay" class="mt-2"></div>
                                                </div>

                                                <div class="mb-3">
                                                    <strong>Photograph:</strong><br>
                                                    <div id="photodisplay" class="mt-2"></div>
                                                </div>
                                            </div> -->

                                            <!-- 5. Declaration -->
                                            <div>
                                                <h5 class="fw-bold  mt-5 declaration-section"
                                                    style="color:rgb(3, 106, 216); list-style:none;      page-break-inside: avoid;">
                                                    5. Declarations</h5>
                                                <ul style="list-style: none;">
                                                    <li class="d-flex align-items-center" style="margin-top: -5px;"><i
                                                            id="check1" style="font-size:16px;"
                                                            class='bx bx-check-square'></i> I/We confirm that the
                                                        information provided is true and accurate.</li>
                                                    <li class="d-flex align-items-center" style="margin-top: 5px;"><i
                                                            id="check2" style="font-size:16px;"
                                                            class='bx bx-check-square'></i> I/We authorize iMoney to
                                                        verify the submitted information and documents.</li>
                                                    <li class="d-flex align-items-center" style="margin-top: 5px;"><i
                                                            id="check3" style="font-size:16px;"
                                                            class='bx bx-check-square'></i> I/We agree to comply with
                                                        all applicable RBI, AML, and KYC guidelines.</li>
                                                    <li class="d-flex align-items-center" style="margin-top: 5px;"></li>

                                                </ul>
                                                <div class="col-12 col-lg-6 mb-3">
                                                    <label class="form-label ">Place : <span
                                                            id="placevalue"></span></label>
                                                </div>
                                            </div>

                                            <!-- section for signatory photo and sign -->
                                            <table border="1" cellpadding="10"
                                                style="width: 100%; text-align: center; margin-bottom:190px;">
                                                <tr>
                                                    <th>Authorized Signatory 1</th>
                                                    <th>Authorized Signatory 2</th>
                                                </tr>
                                                <tr>
                                                    <?php
                                                    $photo1 = !empty($docData['photograph'])
                                                        ? imageToBase64(getSignedUrl($docData['photograph']))
                                                        : '';

                                                    $sign1 = !empty($docData['signatorysignfile'])
                                                        ? imageToBase64(getSignedUrl($docData['signatorysignfile']))
                                                        : '';
                                                    ?>

                                                    <td>

                                                        <!-- PHOTO -->
                                                        <?php if ($photo1): ?>
                                                            <img src="<?= $photo1 ?>"
                                                                style="max-width:150px;border:1px solid #ccc;">
                                                        <?php else: ?>
                                                            <p style="color:#888;">No photo</p>
                                                        <?php endif; ?>

                                                        <br><br>

                                                        <!-- SIGN -->
                                                        <?php if ($sign1): ?>
                                                            <img src="<?= $sign1 ?>"
                                                                style="max-width:150px;border:1px solid #ccc;">
                                                        <?php else: ?>
                                                            <p style="color:#888;">No sign</p>
                                                        <?php endif; ?>

                                                    </td>
                                                    <!-- signatory 2 -->
                                                    <?php
                                                    $photo2 = !empty($docData['signatoryphotoadnfile'])
                                                        ? imageToBase64(getSignedUrl($docData['signatoryphotoadnfile']))
                                                        : '';

                                                    $sign2 = !empty($docData['signatorysignadnfile'])
                                                        ? imageToBase64(getSignedUrl($docData['signatorysignadnfile']))
                                                        : '';
                                                    ?>

                                                    <td>

                                                        <!-- PHOTO -->
                                                        <?php if ($photo2): ?>
                                                            <img src="<?= $photo2 ?>"
                                                                style="max-width:150px;border:1px solid #ccc;">
                                                        <?php else: ?>
                                                            <p style="color:#888;">No photo</p>
                                                        <?php endif; ?>

                                                        <br><br>

                                                        <!-- SIGN -->
                                                        <?php if ($sign2): ?>
                                                            <img src="<?= $sign2 ?>"
                                                                style="max-width:150px;border:1px solid #ccc;">
                                                        <?php else: ?>
                                                            <p style="color:#888;">No sign</p>
                                                        <?php endif; ?>

                                                    </td>
                                                </tr>
                                            </table>
                                        </div>

                                        <!-- preview file -->


                                        <div style="width: 780px; margin:auto;" class="previewstruct">

                                            <table class="table table-bordered mt-4 text-center" class="blr">
                                                <!-- preview authorized 1 -->
                                                <tr>
                                                    <td class="text-primary" style="margin-bottom: -10px;">Authorized
                                                        Director 1</td>
                                                </tr>

                                                <tr class="">
                                                    <td class="blr">
                                                        <strong>Aadhaar Card</strong><br>

                                                        <?php if (!empty($docData['aadhaarfile'])):
                                                            $aadhaarfilepr = decryptValue($docData['aadhaarfile']); ?>
                                                            <a href="<?= $aadhaarfilepr ?>" target="_blank">
                                                                View uploaded file
                                                            </a>

                                                            <div id="aadhaarfilepreview" class="file-preview"
                                                                data-fileurl="<?= $aadhaarfilepr ?>">
                                                                <?= renderFilePreview($aadhaarfilepr) ?>
                                                            </div>


                                                        <?php else: ?>
                                                            <p style="color: #888;">No file uploaded</p>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>

                                                <tr>
                                                    <td>
                                                        <strong>PAN Card</strong><br>

                                                        <?php if (!empty($docData['personalpanfile'])):
                                                            $personalpanfileUrl = decryptValue($docData['personalpanfile']); ?>
                                                            <a href="<?= $personalpanfileUrl ?>" target="_blank">
                                                                View uploaded file
                                                            </a>
                                                            <div id="personalpanfilepreview"
                                                                data-fileurl="<?= $personalpanfileUrl ?>">
                                                                <?= renderFilePreview($personalpanfileUrl) ?>
                                                            </div>
                                                        <?php else: ?>
                                                            <p style="color: #888;">No file uploaded</p>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>

                                                <tr>
                                                    <td>
                                                        <strong>Photograph</strong><br>

                                                        <?php if (!empty($docData['photograph'])):
                                                            $photographpr1 = decryptValue($docData['photograph']); ?>
                                                            <a href="<?= $photographpr1 ?>" target="_blank">
                                                                View uploaded file
                                                            </a>
                                                            <div id="photographpreview"
                                                                data-fileurl="<?= $photographpr1 ?>">
                                                                <?= renderFilePreview($photographpr1) ?>
                                                            </div>
                                                        <?php else: ?>
                                                            <p style="color: #888;">No file uploaded</p>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>

                                                <tr>
                                                    <td>
                                                        <strong>Signature</strong><br>

                                                        <?php if (!empty($docData['signatorysignfile'])):
                                                            $signatorysignfile = decryptValue($docData['signatorysignfile']); ?>
                                                            <a href="<?= $signatorysignfile ?>" target="_blank">
                                                                View uploaded file
                                                            </a>
                                                            <div id="signatorysignfilepreview"
                                                                data-fileurl="<?= $signatorysignfile ?>">
                                                                <?= renderFilePreview($signatorysignfile) ?>
                                                            </div>
                                                        <?php else: ?>
                                                            <p style="color: #888;">No file uploaded</p>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>
                                                <tr>
                                                    <td>
                                                        <strong>Address (Aadhaar Card/ Electricity Bill / Telephonic
                                                            Bill / Proof of gas connection / Water Bi/ Voter ID
                                                            Card)</strong><br>

                                                        <?php if (!empty($docData['addressfile'])):
                                                            $addressfilepr = decryptValue($docData['addressfile']); ?>
                                                            <a href="<?= $addressfilepr ?>" target="_blank">
                                                                View uploaded file
                                                            </a>
                                                            <div id="addressfilepreview"
                                                                data-fileurl="<?= $addressfilepr ?>">
                                                                <?= renderFilePreview($addressfilepr) ?>
                                                            </div>
                                                        <?php else: ?>
                                                            <p style="color: #888;">No file uploaded</p>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>
                                                <tr>
                                                    <td>
                                                        <strong>Cancelled Cheque (Authorised Signatory 1)</strong><br>

                                                        <?php if (!empty($docData['cancelledchequefile'])):
                                                            $cancelledchequefilepr = decryptValue($docData['cancelledchequefile']); ?>
                                                            <a href="<?= $cancelledchequefilepr ?>" target="_blank">
                                                                View uploaded file
                                                            </a>
                                                            <div id="cancelledchequefilepreview"
                                                                data-fileurl="<?= $cancelledchequefilepr ?>">
                                                                <?= renderFilePreview($cancelledchequefilepr) ?>
                                                            </div>
                                                        <?php else: ?>
                                                            <p style="color: #888;">No file uploaded</p>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>
                                                <!-- preview authorized 2 -->
                                                <tr>
                                                    <td class="text-primary" style="margin-bottom: -10px;">Authorized
                                                        Director 2</td>
                                                </tr>

                                                <tr class="">
                                                    <td class="blr">
                                                        <strong>Aadhaar Card</strong><br>

                                                        <?php if (!empty($docData['aadhaaradnfile'])):
                                                            $aadhaaradnfilepr = decryptValue($docData['aadhaaradnfile']); ?>
                                                            <a href="<?= $aadhaaradnfilepr ?>" target="_blank">
                                                                View uploaded file
                                                            </a>
                                                            <div id="aadhaaradnfilepreview"
                                                                data-fileurl="<?= $aadhaaradnfilepr ?>">
                                                                <?= renderFilePreview($aadhaaradnfilepr) ?>
                                                            </div>
                                                        <?php else: ?>
                                                            <p style="color: #888;">No file uploaded</p>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>

                                                <tr>
                                                    <td>
                                                        <strong>PAN Card</strong><br>

                                                        <?php if (!empty($docData['personalpanadnfile'])):
                                                            $personalpanadnfilepr = decryptValue($docData['personalpanadnfile']); ?>
                                                            <a href="<?= $personalpanadnfilepr ?>" target="_blank">
                                                                View uploaded file
                                                            </a>
                                                            <div id="personalpanadnfilepreview"
                                                                data-fileurl="<?= $personalpanadnfilepr ?>">
                                                                <?= renderFilePreview($personalpanadnfilepr) ?>
                                                            </div>
                                                        <?php else: ?>
                                                            <p style="color: #888;">No file uploaded</p>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>

                                                <tr>
                                                    <td>
                                                        <strong>Photograph</strong><br>

                                                        <?php if (!empty($docData['signatoryphotoadnfile'])):
                                                            $signatoryphotoadnfilepr2 = decryptValue($docData['signatoryphotoadnfile']); ?>
                                                            <a href="<?= $signatoryphotoadnfilepr2 ?>" target="_blank">
                                                                View uploaded file
                                                            </a>
                                                            <div id="signatoryphotoadnfilepreview"
                                                                data-fileurl="<?= $signatoryphotoadnfilepr2 ?>">
                                                                <?= renderFilePreview($signatoryphotoadnfilepr2) ?>
                                                            </div>
                                                        <?php else: ?>
                                                            <p style="color: #888;">No file uploaded</p>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>

                                                <tr>
                                                    <td>
                                                        <strong>Signature</strong><br>

                                                        <?php if (!empty($docData['signatorysignadnfile'])):
                                                            $signatorysignadnfilepr2 = decryptValue($docData['signatorysignadnfile']); ?>
                                                            <a href="<?= $signatorysignadnfilepr2 ?>" target="_blank">
                                                                View uploaded file
                                                            </a>
                                                            <div id="signatorysignadnfilepreview"
                                                                data-fileurl="<?= $signatorysignadnfilepr2 ?>">
                                                                <?= renderFilePreview($signatorysignadnfilepr2) ?>
                                                            </div>
                                                        <?php else: ?>
                                                            <p style="color: #888;">No file uploaded</p>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>
                                                <tr>
                                                    <td>
                                                        <strong>Address (Aadhaar Card/ Electricity Bill / Telephonic
                                                            Bill / Proof of gas connection / Water Bi/ Voter ID
                                                            Card)</strong><br>

                                                        <?php if (!empty($docData['addressadnfile'])):
                                                            $addressadnfilepr = decryptValue($docData['addressadnfile']); ?>
                                                            <a href="../<?= $addressadnfilepr ?>" target="_blank">
                                                                View uploaded file
                                                            </a>
                                                            <div id="addressadnfilepreview"
                                                                data-fileurl="<?= $addressadnfilepr ?>">
                                                                <?= renderFilePreview($addressadnfilepr) ?>
                                                            </div>
                                                        <?php else: ?>
                                                            <p style="color: #888;">No file uploaded</p>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>
                                                <tr>
                                                    <td>
                                                        <strong>Cancelled Cheque (Authorised Signatory 2)</strong><br>

                                                        <?php if (!empty($docData['cancelledchequefileadn'])):
                                                            $cancelledchequefileadnpr = decryptValue($docData['cancelledchequefileadn']); ?>
                                                            <a href="<?= $cancelledchequefileadnpr ?>" target="_blank">
                                                                View uploaded file
                                                            </a>
                                                            <div id="cancelledchequefileadnpreview"
                                                                data-fileurl="<?= $cancelledchequefileadnpr ?>">
                                                                <?= renderFilePreview($cancelledchequefileadnpr) ?>
                                                            </div>
                                                        <?php else: ?>
                                                            <p style="color: #888;">No file uploaded</p>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>


                                                <tr>
                                                    <td>
                                                        <strong>Certificate of Incorporation (COI) / Business
                                                            Registration Certificate</strong><br>

                                                        <?php if (!empty($docData['coifile'])):
                                                            $coifilepr = decryptValue($docData['coifile']); ?>
                                                            <a href="<?= $coifilepr ?>" target="_blank">
                                                                View uploaded file
                                                            </a>
                                                            <div id="coifilepreview" data-fileurl="<?= $coifilepr ?>">
                                                                <?= renderFilePreview($coifilepr) ?>
                                                            </div>
                                                        <?php else: ?>
                                                            <p style="color: #888;">No file uploaded</p>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>

                                                <tr>
                                                    <td>
                                                        <strong>Memorandum of Association (MOA)</strong><br>

                                                        <?php if (!empty($docData['moafile'])):
                                                            $moafilepr = decryptValue($docData['moafile']); ?>
                                                            <a href="<?= $moafilepr ?>" target="_blank">
                                                                View uploaded file
                                                            </a>
                                                            <div id="moafilepreview" data-fileurl="<?= $moafilepr ?>">
                                                                <?= renderFilePreview($moafilepr) ?>
                                                            </div>
                                                        <?php else: ?>
                                                            <p style="color: #888;">No file uploaded</p>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>
                                                <tr>
                                                    <td>
                                                        <strong>Articles of Association (AOA)</strong><br>

                                                        <?php if (!empty($docData['aoafile'])):
                                                            $aoafilepr = decryptValue($docData['aoafile']); ?>
                                                            <a href="<?= $aoafilepr ?>" target="_blank">
                                                                View uploaded file
                                                            </a>
                                                            <div id="moafilepreview" data-fileurl="<?= $aoafilepr ?>">
                                                                <?= renderFilePreview($aoafilepr) ?>
                                                            </div>
                                                        <?php else: ?>
                                                            <p style="color: #888;">No file uploaded</p>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>

                                                <tr>
                                                    <td>
                                                        <strong>Board Resolution (BR) / Letter of Authorization for
                                                            Signatory</strong><br>

                                                        <?php if (!empty($docData['brfile'])):
                                                            $brfilepr = decryptValue($docData['brfile']); ?>
                                                            <a href="<?= $brfilepr ?>" target="_blank">
                                                                View uploaded file
                                                            </a>
                                                            <div id="brfilepreview" data-fileurl="<?= $brfilepr ?>">
                                                                <?= renderFilePreview($brfilepr) ?>
                                                            </div>
                                                        <?php else: ?>
                                                            <p style="color: #888;">No file uploaded</p>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>

                                                <tr>
                                                    <td>
                                                        <strong>UDYAM Registration Certificate (If
                                                            Available)</strong><br>

                                                        <?php if (!empty($docData['udyamfile'])):
                                                            $udyamfilepr = decryptValue($docData['udyamfile']); ?>
                                                            <a href="<?= $udyamfilepr ?>" target="_blank">
                                                                View uploaded file
                                                            </a>
                                                            <div id="udyamfilepreview" data-fileurl="<?= $udyamfilepr ?>">
                                                                <?= renderFilePreview($udyamfilepr) ?>
                                                            </div>
                                                        <?php else: ?>
                                                            <p style="color: #888;">No file uploaded</p>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>

                                                <tr>
                                                    <td>
                                                        <strong>GSTIN Certificate</strong><br>

                                                        <?php if (!empty($docData['gstinfile'])):
                                                            $gstinfilepr = decryptValue($docData['gstinfile']); ?>
                                                            <a href="<?= $gstinfilepr ?>" target="_blank">
                                                                View uploaded file
                                                            </a>
                                                            <div id="gstinfilepreview" data-fileurl="<?= $gstinfilepr ?>">
                                                                <?= renderFilePreview($gstinfilepr) ?>
                                                            </div>
                                                        <?php else: ?>
                                                            <p style="color: #888;">No file uploaded</p>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>

                                                <tr>
                                                    <td>
                                                        <strong>List of Directors/Partners/Beneficial Ownership
                                                            (BO)</strong><br>

                                                        <?php if (!empty($docData['bofile'])):
                                                            $bofilepr = decryptValue($docData['bofile']); ?>
                                                            <a href="<?= $bofilepr ?>" target="_blank">
                                                                View uploaded file
                                                            </a>
                                                            <div id="bofilepreview" data-fileurl="<?= $bofilepr ?>">
                                                                <?= renderFilePreview($bofilepr) ?>
                                                            </div>
                                                        <?php else: ?>
                                                            <p style="color: #888;">No file uploaded</p>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>

                                                <tr>
                                                    <td>
                                                        <strong>Cancelled Cheque</strong><br>

                                                        <?php if (!empty($docData['cancelledchequefile'])):
                                                            $cancelledchequefilepr = decryptValue($docData['cancelledchequefile']); ?>
                                                            <a href="../<?= $cancelledchequefilepr ?>" target="_blank">
                                                                View uploaded file
                                                            </a>
                                                            <div id="cancelledchequefilepreview" data-fileurl="<?= $cancelledchequefilepr ?>
                                                            ">
                                                                <?= renderFilePreview($cancelledchequefilepr) ?>
                                                            </div>
                                                        <?php else: ?>
                                                            <p style="color: #888;">No file uploaded</p>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>


                                                <tr>
                                                    <td>
                                                        <strong>Rent Agreement / Lease Agreement / Property Tax Receipt
                                                            (Mandatory if there is a change in address of Principal
                                                            Place Of Business ) *</strong><br>

                                                        <?php if (!empty($docData['rentfile'])):
                                                            $rentfilepr = decryptValue($docData['rentfile']); ?>
                                                            <a href="<?= $rentfilepr ?>" target="_blank">
                                                                View uploaded file
                                                            </a>
                                                            <div id="rentfilepreview" data-fileurl="<?= $rentfilepr ?>">
                                                                <?= renderFilePreview($rentfilepr) ?>
                                                            </div>
                                                        <?php else: ?>
                                                            <p style="color: #888;">No file uploaded</p>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>

                                                <tr>
                                                    <td>
                                                        <strong>ANNEXURE B Form with Signature and Stamp</strong><br>

                                                        <?php if (!empty($docData['annexurebfile'])):
                                                            $annexurebfilepr = decryptValue($docData['annexurebfile']); ?>
                                                            <a href="<?= $annexurebfilepr ?>" target="_blank">
                                                                View uploaded file
                                                            </a>
                                                            <div id="annexurebfilepreview"
                                                                data-fileurl="<?= $annexurebfilepr ?>">
                                                                <?= renderFilePreview($annexurebfilepr) ?>
                                                            </div>
                                                        <?php else: ?>
                                                            <p style="color: #888;">No file uploaded</p>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>

                                            </table>
                                        </div>

                                        <!-- /////////////// -->
                                        <div class="d-flex justify-content-center align-items-center"
                                            style="flex-direction: column; color:white;">
                                            <p class="mb-2 mt-3"> File will be downloaded with your attached Documents *
                                            </p>
                                            <button type="button" id="downloadBtn"
                                                class="btn text-center btn-success mb-4"
                                                style="box-shadow: 0 0.5rem 1rem rgba(13, 253, 137, 0.62); border-radius:30px;"
                                                onclick="downloadKYC()"> <span id="btnText">Download KYC PDF</span>
                                                <span id="btnLoader"
                                                    class="spinner-border spinner-border-sm ms-2 d-none"></span></button>
                                        </div>
                                        <div>

                                        </div>


                                        <!--  -->
                                        <!-- declaration points -->
                                        <div class="row g-3 mt-4 blr p-4 m-auto"
                                            style="max-width: 780px; border-radius:10px">
                                            <div
                                                class="nav-item me-2 d-flex f-column justify-content-between align-items-center">
                                                <p class=" text-muted">
                                                    Merchant's application status.*
                                                </p>


                                            </div>

                                            <div class="row g-3">
                                                <!-- application status -->
                                                <div class="col-md-6 ">
                                                    <?php $selectedEntity3 = $appData['status'] ?? ''; ?>
                                                    <label class="form-label">Appplication Status</label>
                                                    <select class="form-select" name="status"
                                                        onblur="setPreviewValue(this, 'statusvalue')" disabled>
                                                        <option value="" disabled>-- please select -- </option>
                                                        <option value="Not Completed" <?= $selectedEntity3 === 'Not Completed' ? 'selected' : '' ?>>Not Completed</option>
                                                        <option value="In Review" <?= $selectedEntity3 === 'In Review' ? 'selected' : '' ?>>In Review</option>
                                                        <option value="Verified" <?= $selectedEntity3 === 'Verified' ? 'selected' : '' ?>>Verified</option>
                                                        <option value="Cancelled" <?= $selectedEntity3 === 'Cancelled' ? 'selected' : '' ?>>Cancelled</option>
                                                        <option value="Pending" <?= $selectedEntity3 === 'Pending' ? 'selected' : '' ?>>Pending</option>
                                                        <option value="Documents not completed"
                                                            <?= $selectedEntity3 === 'Documents not completed' ? 'selected' : '' ?>>Documents not completed</option>
                                                    </select>
                                                </div>
                                                <div class="col-md-6 mb-4">
                                                    <label class="form-label">Comment</label>
                                                    <input type="text" class="form-control" name="coment" id="coment"
                                                        placeholder="Reason of Pending or Cancellation"
                                                        value="<?= htmlspecialchars($appData['coment']) ?>" autocomplete="off" disabled>
                                                </div>

                                                <!-- Kyc Status -->
                                                <div class="row g-3 mt-4">
                                                    <p class=" text-muted">
                                                        Kindly update merchant's KYC status.*
                                                    </p>
                                                    <div class="col-md-6 ">
                                                        <?php $selectedEntity3 = $appData['kycverification'] ?? ''; ?>
                                                        <label class="form-label">KYC Status</label>
                                                        <select class="form-select" name="kycverification"
                                                            onblur="setPreviewValue(this, 'statusvalue')" disabled>
                                                            <option value="" disabled>-- please select -- </option>
                                                            <option value="Not Completed" <?= $selectedEntity3 === 'Not Completed' ? 'selected' : '' ?>>Not Completed</option>
                                                            <option value="In Review" <?= $selectedEntity3 === 'In Review' ? 'selected' : '' ?>>In Review</option>
                                                            <option value="Verified" <?= $selectedEntity3 === 'Verified' ? 'selected' : '' ?>>Verified</option>
                                                            <option value="Cancelled" <?= $selectedEntity3 === 'Cancelled' ? 'selected' : '' ?>>Cancelled</option>
                                                            <option value="Pending" <?= $selectedEntity3 === 'Pending' ? 'selected' : '' ?>>Pending</option>
                                                            <option value="Documents not completed"
                                                                <?= $selectedEntity3 === 'Documents not completed' ? 'selected' : '' ?>>Documents not completed</option>
                                                        </select>
                                                    </div>
                                                    <div class="col-md-6 mb-4">
                                                        <label class="form-label">KYC Comment</label>
                                                        <input type="text" class="form-control" disabled
                                                            name="kyccomment" id="kyccomment"
                                                            placeholder="Reason of Pending or Cancellation"
                                                            value="<?= htmlspecialchars($appData['kyccomment']) ?>" autocomplete="off" >
                                                    </div>

                                                </div>

                                                <!-- Documents Status -->
                                                <div class="row g-3 mt-4">
                                                    <p class=" text-muted">
                                                        Kindly update merchant's Documents status.*
                                                    </p>
                                                    <div class="col-md-6 ">
                                                        <?php $selectedEntity3 = $appData['documentsverification'] ?? ''; ?>
                                                        <label class="form-label">Documents Status</label>
                                                        <select class="form-select" name="documentsverification"
                                                            onblur="setPreviewValue(this, 'statusvalue')" disabled>
                                                            <option value="" disabled>-- please select -- </option>
                                                            <option value="Not Completed" <?= $selectedEntity3 === 'Not Completed' ? 'selected' : '' ?>>Not Completed</option>
                                                            <option value="In Review" <?= $selectedEntity3 === 'In Review' ? 'selected' : '' ?>>In Review</option>
                                                            <option value="Verified" <?= $selectedEntity3 === 'Verified' ? 'selected' : '' ?>>Verified</option>
                                                            <option value="Cancelled" <?= $selectedEntity3 === 'Cancelled' ? 'selected' : '' ?>>Cancelled</option>
                                                            <option value="Pending" <?= $selectedEntity3 === 'Pending' ? 'selected' : '' ?>>Pending</option>
                                                            <option value="Documents not completed"
                                                                <?= $selectedEntity3 === 'Documents not completed' ? 'selected' : '' ?>>Documents not completed</option>
                                                        </select>
                                                    </div>
                                                    <div class="col-md-6 mb-4">
                                                        <label class="form-label">Comment</label>
                                                        <input type="text" class="form-control" disabled
                                                            name="documentscomment" id="documentscomment"
                                                            placeholder="Reason of Pending or Cancellation"
                                                            value="<?= htmlspecialchars($appData['documentscomment']) ?>" autocomplete="off" >
                                                    </div>

                                                </div>
                                                <!-- Bank Status -->
                                                <div class="row g-3 mt-4">
                                                    <p class=" text-muted">
                                                        Kindly update merchant's bank account Status.*
                                                    </p>
                                                    <div class="col-md-6 ">
                                                        <?php $selectedEntity3 = $appData['bankverification'] ?? ''; ?>
                                                        <label class="form-label">Bank Account Status</label>
                                                        <select class="form-select" name="bankverification"
                                                            onblur="setPreviewValue(this, 'statusvalue')" disabled>
                                                            <option value="" disabled>-- please select -- </option>
                                                            <option value="In Review" <?= $selectedEntity3 === 'In Review' ? 'selected' : '' ?>>In Review</option>
                                                            <option value="Not Completed" <?= $selectedEntity3 === 'Not Completed' ? 'selected' : '' ?>>Not Completed</option>
                                                            <option value="Verified" <?= $selectedEntity3 === 'Verified' ? 'selected' : '' ?>>Verified</option>
                                                            <option value="Cancelled" <?= $selectedEntity3 === 'Cancelled' ? 'selected' : '' ?>>Cancelled</option>
                                                            <option value="Pending" <?= $selectedEntity3 === 'Pending' ? 'selected' : '' ?>>Pending</option>
                                                            <option value="Documents not completed"
                                                                <?= $selectedEntity3 === 'Documents not completed' ? 'selected' : '' ?>>Documents not completed</option>
                                                        </select>
                                                    </div>
                                                    <div class="col-md-6 mb-4">
                                                        <label class="form-label">Comment</label>
                                                        <input type="text" class="form-control" disabled
                                                            name="bankcomment" id="bankcomment"
                                                            placeholder="Reason of Pending or Cancellation"
                                                            value="<?= htmlspecialchars($appData['bankcomment']) ?>" autocomplete="off" >
                                                    </div>

                                                </div>

                                            </div>

                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </form>

        <!-- footer -->

        <footer class="border-top" style="background:#fafafc; padding:18px 10px; font-size:14px;">

            <div class="container-fluid d-flex flex-column flex-md-row 
                justify-content-between align-items-center">

                <!-- Left -->
                <div class="text-muted">
                    © 2026 <span class="fw-semibold text-dark">iMoneyPG</span>.
                    All rights reserved.
                </div>

                <!-- Right -->
                <div class="mt-2 mt-md-0">
                    <a href="imoney.in/privacy-policy" class="text-decoration-none text-muted me-3">Privacy Policy</a>
                    <a href="imoney.in/terms-conditions" class="text-decoration-none text-muted me-3">Terms &
                        Conditions</a>
                    <a href="imoney.in/contact-us" class="text-decoration-none text-muted">Support</a>
                </div>

            </div>

        </footer>

    </div>


    <script>
        const response = await fetch("fetch_file.php?url=" + encodeURIComponent(url));
    </script>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="../assets/js/jquery.min.js"></script>

    <!-- app JS -->
    <script src="../assets/js/app.js"></script>


    <script src="../assets/js/bootstrap.bundle.min.js"></script>
    <script src="../assets/js/jquery.min.js"></script>
    <script src="../assets/plugins/simplebar/js/simplebar.min.js"></script>
    <script src="../assets/plugins/metismenu/js/metisMenu.min.js"></script>
    <script src="../assets/plugins/perfect-scrollbar/js/perfect-scrollbar.js"></script>
    <script src="../assets/plugins/bs-stepper/js/bs-stepper.min.js"></script>
    <!-- <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script> -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.4.120/pdf.min.js"></script>

    <!-- html2pdf for converting HTML to PDF -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>

    <!-- pdf-lib for merging PDFs/images -->
    <script src="https://unpkg.com/pdf-lib/dist/pdf-lib.min.js"></script>

    <script src="../assets/js/bootstrap.bundle.min.js"></script>
    <!--plugins-->
    <script src="../assets/js/jquery.min.js"></script>
    <script src="../assets/plugins/simplebar/js/simplebar.min.js"></script>
    <script src="../assets/plugins/metismenu/js/metisMenu.min.js"></script>
    <script src="../assets/plugins/perfect-scrollbar/js/perfect-scrollbar.js"></script>
    <script src="../assets/plugins/vectormap/jquery-jvectormap-2.0.2.min.js"></script>
    <script src="../assets/plugins/vectormap/jquery-jvectormap-world-mill-en.js"></script>
    <script src="../assets/plugins/chartjs/js/chart.js"></script>
    <script src="../assets/js/index.js"></script>
    <!--app JS-->
    <script src="../assets/js/app.js"></script>
    <script>
        new PerfectScrollbar(".app-container")
    </script>


    <!-- select dropdowndown script -->
    <script>
        window.addEventListener("DOMContentLoaded", () => {
            const entity = "<?= $appData['entity'] ?? '' ?>";
            const select = document.getElementById('entity');
            if (select && entity) {
                select.value = entity;
                setPreviewValue(select, 'entityvalue');
            }
        });
    </script>

    <script>
        window.addEventListener("DOMContentLoaded", () => {
            const entity = "<?= $appData['accounttype'] ?? '' ?>";
            const select = document.getElementById('accounttype');
            if (select && entity) {
                select.value = entity;
                setPreviewValue(select, 'accounttypevalue');
            }
        });
    </script>


    <!-- preview files -->


    <!-- ///////////////////// -->


    <!--  -->

    <script>
        $(function () {
            $(".dark-mode").on("click", function () {

                if ($(".dark-mode-icon i").attr("class") == 'bx bx-sun') {
                    $(".dark-mode-icon i").attr("class", "bx bx-moon");
                    $("html").attr("class", "light-theme")
                } else {
                    $(".dark-mode-icon i").attr("class", "bx bx-sun");
                    $("html").attr("class", "dark-theme")
                }

            })

        });
    </script>

    <!-- image validation and pdf merger -->


    <!-- image validation and pdf merger -->

    <script>
        const uploadedFiles = {}; // Globally track files by 'name'

        function validateFile(input, msgId, previewId) {
            const file = input.files[0];
            const msg = document.getElementById(msgId);
            const preview = document.getElementById(previewId);
            const inputKey = input.name;

            msg.innerText = '';
            preview.innerHTML = '';

            const allowedTypes = ["application/pdf", "image/jpeg", "image/jpg", "image/png", "image/webp"];
            const maxSize = 2 * 1024 * 1024;

            if (!file || !allowedTypes.includes(file.type) || file.size > maxSize) {
                msg.innerText = "❌ Invalid or too large file.";
                msg.style.color = "red";
                input.value = '';
                return;
            }

            // ✅ Sanitize file name
            const sanitizedFileName = file.name.replace(/[^a-zA-Z0-9.\-_]/g, '_');
            const sanitizedFile = new File([file], sanitizedFileName, {
                type: file.type
            });
            uploadedFiles[inputKey] = sanitizedFile;

            msg.innerText = "✅ File is valid.";
            msg.style.color = "green";
            preview.innerHTML = `<strong>${sanitizedFileName}</strong><br>`;

            if (file.type === "application/pdf") {
                const iframe = document.createElement("iframe");
                iframe.src = URL.createObjectURL(sanitizedFile);
                iframe.style.width = "100%";
                iframe.style.height = "400px";
                iframe.style.border = "1px solid #ccc";
                preview.appendChild(iframe);
            } else if (file.type.startsWith("image/")) {
                const reader = new FileReader();
                reader.onload = function (e) {
                    const img = document.createElement("img");
                    img.src = e.target.result;
                    img.style.maxWidth = "100%";
                    img.style.border = "1px solid #ccc";
                    img.style.marginTop = "10px";
                    preview.appendChild(img);
                };
                reader.readAsDataURL(file);
            }
        }

        // async function downloadKYC() {
        //     console.log("hellpo");
        //     const element = document.getElementById('kycPreview');
        //     const businessName = document.getElementById('businame')?.value.trim() || 'KYC';
        //     console.log(businessName);
        //     const cleanName = businessName.replace(/[^a-zA-Z0-9]/g, '_');

        //     const previewIds = [
        //         'aadhaarpreview', 'personalpanpreview', 'photographpreview',
        //         'addressfilepreview', 'coifilepreview', 'moafilepreview',
        //         'aoafilepreview', 'brfilepreview', 'udyamfilepreview',
        //         'gstinfilepreview', 'bofilepreview', 'rentfilepreview',
        //         'annexurebfilepreview', 'cancelledchequefile', 'cancelledchequefileadn',
        //         'aadhaaradnfilepreview', 'personalpanadnfilepreview',
        //         'signatoryphotoadnfilepreview', 'addressadnfilepreview',
        //         'signatorysignfilepreview', 'signatorysignadnfilepreview',
        //         'signphoto1', 'signphoto2', 'sign1', 'sign2'
        //     ];

        //     // 🧼 Step 1: Remove preview images/iframes (but keep names/links)
        //     previewIds.forEach(id => {
        //         const el = document.getElementById(id);
        //         if (el) {
        //             [...el.children].forEach(child => {
        //                 if (child.tagName === "IFRAME" || child.tagName === "IMG") {
        //                     el.removeChild(child);
        //                 }
        //             });
        //         }
        //     });

        //     // 📄 Step 2: Generate PDF from HTML
        //     const htmlBlob = await html2pdf()
        //         .set({
        //             margin: 0.8,
        //             image: {
        //                 type: 'jpeg',
        //                 quality: 0.98
        //             },
        //             html2canvas: {
        //                 scale: 2
        //             },
        //             jsPDF: {
        //                 unit: 'mm',
        //                 format: 'a4',
        //                 orientation: 'portrait'
        //             }
        //         })
        //         .from(element)
        //         .outputPdf('blob');

        //     const htmlBytes = await htmlBlob.arrayBuffer();
        //     const finalPdf = await PDFLib.PDFDocument.create();
        //     const htmlDoc = await PDFLib.PDFDocument.load(htmlBytes);
        //     const pages = await finalPdf.copyPages(htmlDoc, htmlDoc.getPageIndices());
        //     pages.forEach(p => finalPdf.addPage(p));

        //     // ➕ Step 3: Add uploaded files
        //     for (const key in uploadedFiles) {
        //         const file = uploadedFiles[key];
        //         const bytes = await file.arrayBuffer();

        //         if (file.type === 'application/pdf') {
        //             // ✅ Merge PDFs
        //             const extDoc = await PDFLib.PDFDocument.load(bytes);
        //             const extPages = await finalPdf.copyPages(extDoc, extDoc.getPageIndices());
        //             extPages.forEach(p => finalPdf.addPage(p));

        //         } else if (file.type.startsWith('image/')) {
        //             // ✅ Embed images
        //             const imgBytes = new Uint8Array(bytes);
        //             const embedded = file.type.includes('png') ?
        //                 await finalPdf.embedPng(imgBytes) :
        //                 await finalPdf.embedJpg(imgBytes);

        //             const page = finalPdf.addPage();
        //             const pageWidth = page.getWidth();
        //             const pageHeight = page.getHeight();

        //             const margin = 100; // margin on both sides
        //             const availableWidth = pageWidth - 2 * margin;

        //             const originalWidth = embedded.width;
        //             const originalHeight = embedded.height;
        //             const aspectRatio = originalHeight / originalWidth;

        //             const targetWidth = availableWidth;
        //             const targetHeight = targetWidth * aspectRatio;

        //             page.drawImage(embedded, {
        //                 x: margin,
        //                 y: pageHeight - targetHeight - margin, // top margin
        //                 width: targetWidth,
        //                 height: targetHeight
        //             });

        //         } else {
        //             // ❌ Unsupported file type → Add a text page
        //             const page = finalPdf.addPage();
        //             const font = await finalPdf.embedFont(PDFLib.StandardFonts.Helvetica);
        //             page.drawText(`File "${file.name}" (${file.type}) could not be embedded.`, {
        //                 x: 50,
        //                 y: page.getHeight() - 100,
        //                 size: 12,
        //                 font: font
        //             });
        //         }
        //     }

        //     // 🔽 Step 4: Download
        //     const finalBytes = await finalPdf.save();
        //     const blob = new Blob([finalBytes], {
        //         type: 'application/pdf'
        //     });
        //     const url = URL.createObjectURL(blob);
        //     const link = document.createElement('a');
        //     link.href = url;
        //     link.download = `${cleanName}-KYC-Onboarding.pdf`;
        //     document.body.appendChild(link);
        //     link.click();
        //     document.body.removeChild(link);
        // }

        async function downloadKYC() {
            console.log("🚀 Download started");

            function startDownloadLoading() {

                let btn = document.getElementById("downloadBtn")
                let text = document.getElementById("btnText")
                let loader = document.getElementById("btnLoader")

                btn.disabled = true
                text.innerText = "Generating PDF..."
                loader.classList.remove("d-none")

            }

            function stopDownloadLoading() {

                let btn = document.getElementById("downloadBtn")
                let text = document.getElementById("btnText")
                let loader = document.getElementById("btnLoader")

                btn.disabled = false
                text.innerText = "Download KYC PDF"
                loader.classList.add("d-none")

            }

            const element = document.getElementById('kycPreview');
            const applicationid = document.getElementById('applicationid')?.value.trim();
            const businessNameInput = document.getElementById('businame')?.value.trim();
            const fullNameInput = document.getElementById('fullname')?.textContent?.trim();

            // priority: business → fullname → default
            const businessName = businessNameInput || fullNameInput || 'KYC';

            const cleanName = businessName.replace(/[^a-zA-Z0-9]/g, '_');

            // 👇 PHP se aa raha
            const fileData = window.fileData || <?php echo json_encode($fileData); ?>;

            // ================================
            // 📄 STEP 1: HTML → PDF
            // ================================
            const htmlBlob = await html2pdf()
                .set({
                    margin: 0.8,
                    image: { type: 'jpeg', quality: 0.98 },
                    html2canvas: {
                        scale: 2,
                        useCORS: true,
                        allowTaint: true
                    },
                    jsPDF: {
                        unit: 'mm',
                        format: 'a4',
                        orientation: 'portrait'
                    }
                })
                .from(element)
                .outputPdf('blob');

            const htmlBytes = await htmlBlob.arrayBuffer();

            const finalPdf = await PDFLib.PDFDocument.create();
            const htmlDoc = await PDFLib.PDFDocument.load(htmlBytes);

            const pages = await finalPdf.copyPages(htmlDoc, htmlDoc.getPageIndices());
            pages.forEach(p => finalPdf.addPage(p));

            // ================================
            // 🔥 STEP 2: ATTACH FILES (FIXED)
            // ================================
            for (const key in fileData) {
                const url = fileData[key];
                if (!url) continue;

                try {
                    startDownloadLoading();
                    console.log("📥 Fetching:", key, url);

                    // ✅ PROXY USE (NO CORS ISSUE)
                    const proxyUrl = "fetch_file.php?url=" + encodeURIComponent(url);

                    const response = await fetch(proxyUrl);

                    if (!response.ok) {
                        console.error("❌ Fetch failed:", key);
                        continue;
                    }

                    const blob = await response.blob();
                    const bytes = await blob.arrayBuffer();

                    // ✅ MIME FIX
                    let mimeType = blob.type;

                    // 🔥 FORCE FIX
                    if (!mimeType || mimeType === "application/octet-stream") {

                        if (url.match(/\.pdf/i)) {
                            mimeType = "application/pdf";
                        }
                        else if (url.match(/\.png/i)) {
                            mimeType = "image/png";
                        }
                        else {
                            mimeType = "image/jpeg"; // default
                        }
                    }

                    // console.log("📄 TYPE:", key, mimeType);

                    // ====================
                    // 📄 PDF FILE
                    // ====================
                    if (mimeType.includes("pdf")) {

                        const extDoc = await PDFLib.PDFDocument.load(bytes);
                        const extPages = await finalPdf.copyPages(extDoc, extDoc.getPageIndices());
                        extPages.forEach(p => finalPdf.addPage(p));

                    }

                    // ====================
                    // 🖼 IMAGE FILE
                    // ====================
                    else if (mimeType.startsWith("image/")) {

                        const imgBytes = new Uint8Array(bytes);

                        let embedded;
                        if (mimeType.includes("png")) {
                            embedded = await finalPdf.embedPng(imgBytes);
                        } else {
                            embedded = await finalPdf.embedJpg(imgBytes);
                        }

                        const page = finalPdf.addPage();
                        const { width, height } = page.getSize();

                        const margin = 50;
                        const maxWidth = width - margin * 2;

                        const ratio = embedded.height / embedded.width;

                        const imgWidth = maxWidth;
                        const imgHeight = imgWidth * ratio;

                        page.drawImage(embedded, {
                            x: margin,
                            y: height - imgHeight - margin,
                            width: imgWidth,
                            height: imgHeight
                        });
                    }

                    // ====================
                    // ❌ UNKNOWN FILE
                    // ====================
                    else {
                        const page = finalPdf.addPage();
                        const font = await finalPdf.embedFont(PDFLib.StandardFonts.Helvetica);

                        page.drawText(`File "${key}" could not be embedded`, {
                            x: 50,
                            y: page.getHeight() - 100,
                            size: 12,
                            font
                        });
                    }

                } catch (err) {
                    console.error("❌ Error:", key, err);
                }


                stopDownloadLoading()
            }

            // ================================
            // ⬇️ DOWNLOAD FINAL PDF
            // ================================
            const finalBytes = await finalPdf.save();

            const blob = new Blob([finalBytes], { type: 'application/pdf' });
            const url = URL.createObjectURL(blob);

            const link = document.createElement('a');

            const now = new Date();
            const date = now.toISOString().slice(0, 10); // YYYY-MM-DD

            link.download = `PA-Merchant-Onboarding-${applicationid}-${date}.pdf`;
            link.href = url;
            link.download = `${cleanName}-KYC-Onboarding.pdf`;

            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);

            console.log("✅ DONE");
        }



        // ✅ Auto-trigger validateFile() on page load and bind blur
        window.addEventListener('DOMContentLoaded', () => {
            document.querySelectorAll('input[type="file"]').forEach(input => {
                const msgId = input.getAttribute('data-msg-id');
                const previewId = input.getAttribute('data-preview-id');

                // Run on page load if file is already selected (browser may retain)
                if (input.files.length > 0) {
                    validateFile(input, msgId, previewId);
                }

                // Also trigger on blur
                input.addEventListener('blur', function () {
                    validateFile(this, msgId, previewId);
                });
            });
        });
    </script>

    <!-- reflecting pdf on onload -->

    <script>
        window.addEventListener('DOMContentLoaded', () => {
            const fileDivIds = [
                'aadhaarpreview', 'personalpanpreview', 'photographpreview',
                'addressfilepreview', 'coifilepreview', 'moafilepreview',
                'aoafilepreview', 'brfilepreview', 'udyamfilepreview',
                'gstinfilepreview', 'bofilepreview', 'rentfilepreview',
                'annexurebfilepreview', 'cancelledchequefile', 'aadhaaradnfilepreview', 'personalpanadnfilepreview', 'signatoryphotoadnfilepreview', 'addressadnfilepreview', 'signatorysignfilepreview', 'signatorysignadnfilepreview', 'signphoto1', 'signphoto2', 'sign1', 'sign2'
            ];

            fileDivIds.forEach(id => {
                const container = document.getElementById(id);
                if (!container) return;

                const link = container.querySelector('a');
                if (!link) return;

                const fileUrl = link.href;
                const fileName = fileUrl.split('/').pop();
                const inputName = id.replace('preview', ''); // assume name is like 'aadhaarfile'

                fetch(fileUrl)
                    .then(response => response.blob())
                    .then(blob => {
                        const file = new File([blob], fileName, {
                            type: blob.type
                        });
                        uploadedFiles[inputName] = file;
                        console.log(`✅ File loaded: ${fileName} (${inputName})`);
                    })
                    .catch(err => {
                        console.warn(`❌ Could not fetch: ${fileUrl}`, err);
                    });
            });
        });
    </script>


    <!-- /////////////// -->

    <!-- reflecting value on onload function -->

    <script>
        window.addEventListener('DOMContentLoaded', () => {
            // 👉 1. For normal inputs (text/date/email etc.)
            document.querySelectorAll('input[name]:not([type="file"]), select[name], textarea[name]').forEach(el => {
                const name = el.name;
                const targetId = name + 'value';
                const target = document.getElementById(targetId);
                let value = el.value?.trim() || '—';

                // Format date as DD/MM/YYYY if applicable
                if (el.type === 'date' && value.includes('-')) {
                    const parts = value.split("-");
                    if (parts.length === 3) {
                        value = `${parts[2]}/${parts[1]}/${parts[0]}`;
                    }
                }

                if (target) target.textContent = value;
            });

            // 👉 2. For file inputs — we show just the filename in preview
            document.querySelectorAll('input[type="file"][name]').forEach(input => {
                const name = input.name; // e.g., 'aadhaarfile'
                const previewId = name + 'preview'; // e.g., 'aadhaarpreview'
                const preview = document.getElementById(previewId);

                consol.log("ds")

                // Extract filename if already filled (from server-rendered value)
                const fileName = input.defaultValue || input.getAttribute('value') || ''; // fallback
                if (preview && fileName) {
                    const base = fileName.split(/[\\/]/).pop(); // clean up path if present
                    preview.innerHTML = `<strong>${base}</strong>`;
                }
            });
        });
    </script>

    <script>
        window.addEventListener('DOMContentLoaded', () => {
            document.querySelectorAll('input[onblur]').forEach(el => {
                const attr = el.getAttribute('onblur');

                // Look for validatePAN(this, 'error-id', 'target-id')
                const match = attr.match(/validatePAN\(this,\s*'[^']+',\s*'([^']+)'\)/);
                if (match && match[1]) {
                    const targetId = match[1];
                    const target = document.getElementById(targetId);
                    const value = el.value?.trim() || '—';

                    if (target) target.textContent = value;
                }
            });
        });
    </script>

    <!-- Step 1: Pass PHP array to JavaScript -->
    <script>
        const uploadedFileData = <?= json_encode($appData ?? []); ?>; // From PHP e.g. ['aadhaarfile' => 'aadhaar.pdf']
    </script>

    <!-- Step 2: Show all uploaded files in their respective preview divs -->
    <script>
        window.addEventListener('DOMContentLoaded', () => {
            if (!uploadedFileData || typeof uploadedFileData !== 'object') return;

            Object.entries(uploadedFileData).forEach(([key, fileName]) => {
                if (!fileName || typeof fileName !== 'string') return;

                // Transform 'aadhaarfile' => 'aadhaarpreview', 'panfile' => 'panpreview'
                const previewId = key.replace('file', 'preview');
                const previewDiv = document.getElementById(previewId);
                const fileUrl = `uploads/${fileName}`; // Adjust if your upload path is different

                if (previewDiv) {
                    previewDiv.innerHTML = ''; // Clear any old content

                    const ext = fileName.split('.').pop().toLowerCase();

                    const isImage = ['jpg', 'jpeg', 'png', 'webp'].includes(ext);

                    if (ext === 'pdf') {
                        const link = document.createElement('a');
                        link.href = fileUrl;
                        link.textContent = `📄 ${fileName}`;
                        link.target = '_blank';
                        link.style.display = 'inline-block';
                        link.style.marginTop = '6px';
                        link.style.color = '#0d6efd';
                        previewDiv.appendChild(link);
                    } else if (isImage) {
                        const img = document.createElement('img');
                        img.src = fileUrl;
                        img.alt = fileName;
                        img.style.maxWidth = '150px';
                        img.style.border = '1px solid #ccc';
                        img.style.marginTop = '6px';
                        previewDiv.appendChild(img);
                    } else {
                        previewDiv.textContent = fileName; // fallback plain name
                    }
                }
            });
        });
    </script>

    <!-- 
    <script>
        window.addEventListener('DOMContentLoaded', () => {
            const fileFields = [
                'aadhaarpreview', 'personalpanpreview', 'photographpreview',
                'addressfilepreview', 'coifilepreview', 'moafilepreview',
                'aoafilepreview', 'brfilepreview', 'udyamfilepreview',
                'gstinfilepreview', 'bofilepreview', 'rentfilepreview',
                'annexurebfilepreview', 'cancelledchequefile', 'cancelledchequefileadn', 'aadhaaradnfilepreview', 'personalpanadnfilepreview', 'signatoryphotoadnfilepreview', 'addressadnfilepreview', 'signatorysignfilepreview', 'signatorysignadnfilepreview', 'signphoto1', 'signphoto2', 'sign1', 'sign2'
            ];

            fileFields.forEach(field => {
                const previewId = field + 'preview';
                const previewEl = document.getElementById(previewId);

                if (!previewEl) return;

                // Look for anchor tag (already added by PHP)
                const linkEl = document.querySelector(`a[href*="${field}"]`);
                if (!linkEl) return;

                const fileUrl = linkEl.getAttribute('href');
                const fileName = fileUrl.split('/').pop();

                // Show file name and working preview link
                previewEl.innerHTML = `
            <strong>${fileName}</strong><br>
            <a href="${fileUrl}" target="_blank">📄 View File</a>
        `;
            });
        });
    </script> -->




    <!-- //////////////// -->


    <!-- timestamp for pdf -->
    <!-- <script>
        window.onload = function() {
            const now = new Date();
            const formatted = now.toLocaleString('en-IN', {
                dateStyle: 'medium',
                timeStyle: 'short'
            });

            document.getElementById('currentDateTime').textContent = formatted;
        };
    </script> -->

    <!--  -->

    <!-- //////////// -->

    <!-- value transfer to pdf elements -->
    <script>
        function setPreviewValue(el, targetId) {
            const target = document.getElementById(targetId);
            let value = el.value?.trim(); // remove extra spaces



            // Check if value exists
            if (!value) return;

            // Optional: Format date if type="date"
            if (el.type === "date" && value.includes("-")) {
                const parts = value.split("-");
                if (parts.length === 3) {
                    value = `${parts[2]}/${parts[1]}/${parts[0]}`; // DD/MM/YYYY
                }
            }

            if (target) {
                target.textContent = value;
            }
        }
    </script>

    <!-- check box code -->

    <script>
        function updateIcon(el, iconId) {
            const icon = document.getElementById(iconId);
            if (!icon) return;

            if (el.checked) {
                icon.classList.remove('bx-checkbox');
                icon.classList.add('bx-check-square');
            } else {
                icon.classList.remove('bx-check-square');
                icon.classList.add('bx-checkbox');
            }
        }
    </script>



    <script>
        form.addEventListener('submit', function (e) {
            e.preventDefault(); // ❌ This blocks it always!
            if (!form.checkValidity()) {
                pos3_warning_noti();
                return;
            }
            form.submit(); // ✅ Add this if using preventDefault
        });
    </script>

    <script>
        function startOnboardingProcess() {
            // Hide the target div

            document.getElementById('startonboardingpage').classList.add('d-none');

            // Trigger the click on startonboarding button
            document.getElementById('stepper3trigger1').click();
        }
    </script>

    <!-- gsti validation message -->
    <!-- <script>
        async function validateGSTIN() {
            const gstinEl = document.getElementById('gstin');
            const errorEl = document.getElementById('gstin-error');
            const infoDiv = document.getElementById('gstin-info');
            const companyNameEl = document.getElementById('companyName');
            const gstinStatusEl = document.getElementById('gstinStatus');

            const gstin = gstinEl.value.trim().toUpperCase();
            if (gstin.length !== 15) {
                errorEl.textContent = '⚠️ GSTIN must be 15 characters';
                errorEl.classList.remove('d-none');
                infoDiv.classList.add('d-none');
                return;
            }
            errorEl.classList.add('d-none');

            try {
                const response = await fetch('https://api.cleartax.in/gst/api/v0.2/returns/gstin/gstin-verification', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-Cleartax-Auth-Token': 'YOUR_CLEARTAX_TOKEN'
                    },
                    body: JSON.stringify({
                        gstin
                    })
                });

                if (!response.ok) throw new Error('API error');

                const data = await response.json();

                companyNameEl.textContent = data.lgnm || data.legal_name || 'Not available';
                gstinStatusEl.textContent = data.sts || data.status || 'Unknown';
                infoDiv.classList.remove('d-none');
            } catch (err) {
                console.error('GST fetch error:', err);
                errorEl.textContent = '⚠️ Error verifying GST details';
                errorEl.classList.remove('d-none');
                infoDiv.classList.add('d-none');
            }
        }
    </script> -->

    <!-- ////////////////// -->



    <!-- //////////////  image validation-->

    <script>
        document.addEventListener("DOMContentLoaded", function () {
            window.stepper3 = new Stepper(document.querySelector("#stepper3"), {
                linear: false,
                animation: true
            });
        });


        // function validateFile(fileInput, spanId, previewId) {
        //     const messageSpan = document.getElementById(spanId);
        //     const previewDiv = document.getElementById(previewId);
        //     const file = fileInput.files[0];

        //     messageSpan.innerText = '';
        //     previewDiv.innerHTML = '';


        //     const allowedTypes = ["application/pdf", "image/jpeg", "image/jpg", "image/png", "image/webp"];
        //     const maxSize = 2 * 1024 * 1024; // 2 MB

        //     if (!file) {
        //         messageSpan.innerText = "❌ No file selected.";
        //         messageSpan.style.color = "red";
        //         return false;
        //     }

        //     if (!allowedTypes.includes(file.type)) {
        //         messageSpan.innerText = "❌ Invalid file type.";
        //         messageSpan.style.color = "red";
        //         fileInput.value = "";
        //         return false;
        //     }

        //     if (file.size > maxSize) {
        //         messageSpan.innerText = "❌ File size exceeds 2MB.";
        //         messageSpan.style.color = "red";
        //         fileInput.value = "";
        //         return false;
        //     }

        //     messageSpan.innerText = "✅ File is valid.";
        //     messageSpan.style.color = "green";



        //     const fileURL = URL.createObjectURL(file);

        //     // Show Preview
        //     if (file.type.startsWith("image/")) {
        //         const reader = new FileReader();
        //         reader.onload = function(e) {
        //             const img = document.createElement('img');
        //             img.src = e.target.result;
        //             img.style.maxWidth = '60%';
        //             img.style.border = '1px solid #ccc';
        //             img.style.marginTop = '8px';
        //             previewDiv.appendChild(img);
        //         };
        //         reader.readAsDataURL(file);
        //     } else if (file.type === "application/pdf") {
        //         const link = document.createElement('a');
        //         link.href = URL.createObjectURL(file);
        //         link.target = "_blank";
        //         link.innerHTML = `📄 ${file.name}`;
        //         link.style.display = "inline-block";
        //         link.style.marginTop = "8px";
        //         previewDiv.appendChild(link);

        //     }





        //     return true;




        // }
    </script>

    <!-- on file preview code -->

    <!-- <script>
        window.addEventListener('DOMContentLoaded', () => {
            document.querySelectorAll('div[id$="preview"]').forEach(container => {
                const link = container.querySelector('a');
                if (link) {
                    const url = link.href;

                    // Remove duplicate previews if already added
                    const existingIframe = container.querySelector('iframe');
                    const existingImg = container.querySelector('img');
                    if (existingIframe || existingImg) return;

                    if (url.match(/\.pdf$/i)) {
                        const iframe = document.createElement('iframe');
                        iframe.src = url;
                        iframe.style.width = '100%';
                        iframe.style.height = '800px';
                        iframe.style.border = '1px solid #ccc';
                        container.appendChild(iframe);
                    } else if (url.match(/\.(jpe?g|png|webp)$/i)) {
                        const img = document.createElement('img');
                        img.src = url;
                        img.style.maxWidth = '60%';
                        img.style.border = '1px solid #ccc';
                        img.style.marginTop = '10px';
                        container.appendChild(img);
                    }
                }
            });
        });
    </script> -->


    <!-- reflecting value on onload function -->

    <!-- <script>
        window.addEventListener('DOMContentLoaded', () => {
            // 👉 1. For normal inputs (text/date/email etc.)
            document.querySelectorAll('input[name]:not([type="file"]), select[name], textarea[name]').forEach(el => {
                const name = el.name;
                const targetId = name + 'value';
                const target = document.getElementById(targetId);
                let value = el.value?.trim() || '—';

                // Format date as DD/MM/YYYY if applicable
                if (el.type === 'date' && value.includes('-')) {
                    const parts = value.split("-");
                    if (parts.length === 3) {
                        value = `${parts[2]}/${parts[1]}/${parts[0]}`;
                    }
                }

                if (target) target.textContent = value;
            });

            // 👉 2. For file inputs — we show just the filename in preview
            document.querySelectorAll('input[type="file"][name]').forEach(input => {
                const name = input.name; // e.g., 'aadhaarfile'
                const previewId = name + 'preview'; // e.g., 'aadhaarpreview'
                const preview = document.getElementById(previewId);

                consol.log("ds")

                // Extract filename if already filled (from server-rendered value)
                const fileName = input.defaultValue || input.getAttribute('value') || ''; // fallback
                if (preview && fileName) {
                    const base = fileName.split(/[\\/]/).pop(); // clean up path if present
                    preview.innerHTML = `<strong>${base}</strong>`;
                }
            });
        });
    </script> -->

    <!-- Step 2: Show all uploaded files in their respective preview divs -->
    <!-- <script>
        window.addEventListener('DOMContentLoaded', () => {
            if (!uploadedFileData || typeof uploadedFileData !== 'object') return;

            Object.entries(uploadedFileData).forEach(([key, fileName]) => {
                if (!fileName || typeof fileName !== 'string') return;

                // Transform 'aadhaarfile' => 'aadhaarpreview', 'panfile' => 'panpreview'
                const previewId = key.replace('file', 'preview');
                const previewDiv = document.getElementById(previewId);
                const fileUrl = `uploads/${fileName}`; // Adjust if your upload path is different

                if (previewDiv) {
                    previewDiv.innerHTML = ''; // Clear any old content

                    const ext = fileName.split('.').pop().toLowerCase();
                    const isImage = ['jpg', 'jpeg', 'png', 'webp'].includes(ext);

                    if (ext === 'pdf') {
                        const link = document.createElement('a');
                        link.href = fileUrl;
                        link.textContent = `📄 ${fileName}`;
                        link.target = '_blank';
                        link.style.display = 'inline-block';
                        link.style.marginTop = '6px';
                        link.style.color = '#0d6efd';
                        previewDiv.appendChild(link);
                    } else if (isImage) {
                        const img = document.createElement('img');
                        img.src = fileUrl;
                        img.alt = fileName;
                        img.style.maxWidth = '150px';
                        img.style.border = '1px solid #ccc';
                        img.style.marginTop = '6px';
                        previewDiv.appendChild(img);
                    } else {
                        previewDiv.textContent = fileName; // fallback plain name
                    }
                }
            });
        });
    </script> -->

    <!-- main end preview code -->
    <!-- <script>
        window.addEventListener('DOMContentLoaded', () => {
            document.querySelectorAll('div[id$="preview"]').forEach(container => {
                const fileUrl = container.dataset.fileurl;

                if (!fileUrl) return;

                if (fileUrl.match(/\.pdf$/i)) {
                    const iframe = document.createElement('iframe');
                    iframe.src = fileUrl;
                    iframe.style.width = '100%';
                    iframe.style.height = '700px';
                    iframe.style.border = '1px solid #ccc';
                    iframe.style.marginTop = '10px';
                    container.appendChild(iframe);
                } else if (fileUrl.match(/\.(jpe?g|png|webp)$/i)) {
                    const img = document.createElement('img');
                    img.src = fileUrl;
                    img.style.maxWidth = '60%';
                    img.style.border = '1px solid #ccc';
                    img.style.marginTop = '10px';
                    container.appendChild(img);
                }
            });
        });
    </script> -->


    <!-- show media preview -->


    <!-- <script>
        document.querySelectorAll('.file-preview').forEach(div => {
            const fileUrl = div.dataset.fileurl;
            if (!fileUrl) return;

            let previewElement;

            if (/\.(jpg|jpeg|png|gif|webp)$/i.test(fileUrl)) {
                // If image
                previewElement = document.createElement('img');
                previewElement.src = fileUrl;
                previewElement.style.maxWidth = "200px";
                previewElement.style.display = "block";
            } else if (/\.pdf$/i.test(fileUrl)) {
                // If PDF
                previewElement = document.createElement('embed');
                previewElement.src = fileUrl;
                previewElement.type = "application/pdf";
                previewElement.width = "300";
                previewElement.height = "200";
            } else {
                // Other file types
                previewElement = document.createElement('a');
                previewElement.href = fileUrl;
                previewElement.textContent = "Download File";
                previewElement.target = "_blank";
            }

            div.appendChild(previewElement);
        });
    </script> -->


</body>

</html>