<?php

session_start();
// include 'session_check.php';

error_reporting(0);
include '../db.php';


include '../auth/kms/kms_config.php';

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
    <!-- <script src="https://cdn.jsdelivr.net/npm/chart.js"></script> -->

    <!-- loader-->
    <!-- <link href="../assets/css/pace.min.css" rel="stylesheet" />
    <script src="../assets/js/pace.min.js"></script> -->
    <!-- Bootstrap CSS -->
    <link href="../assets/css/bootstrap.min.css" rel="stylesheet">
    <link href="../assets/css/bootstrap-extended.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Roboto:wght@400;500&amp;display=swap" rel="stylesheet">
    <link href="../assets/css/app.css" rel="stylesheet">
    <link href="../assets/css/icons.css" rel="stylesheet">
    <!-- Theme Style CSS -->
    <link rel="stylesheet" href="../assets/css/dark-theme.css" />
    <link rel="stylesheet" href="../assets/css/semi-dark.css" />
    <link rel="stylesheet" href="../assets/css/header-colors.css" />

    <link rel="stylesheet" href="style.css?v=<?php echo time(); ?>">

    <!-- <link rel="stylesheet" href="style.css"> -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">

    <style>
        /* *{
            margin: 0px !important;
            padding: 0px !important;
        } */
        body {
            background-color: #fafafc;
            font-family: 'Segoe UI', sans-serif;
            color: #2b1d14;
            height: 100%;
            margin: 0px;
            padding: 0px;
        }

        .container-fluid.section1 {
            padding-bottom: 0 !important;
        }

        .section1 {
            /* padding: 80px 0; */
            min-height: 100vh !important;
            display: flex;

        }

        .section1 .row {
            height: 100%;
            align-items: stretch;
        }


        .section2 {
            background-image: url('../assets/images/eagle.png');
            background-size: cover;
            background-position: center center;
            background-repeat: no-repeat;
            /* width: 100%; */
            height: 100%;
            min-height: 100vh;
            padding: 20px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            padding: 40px;
            margin-bottom: -20px !important;
            position: relative;
        }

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
    </style>

</head>

<body>

    <div class="container-fluid section1">
        <div class="row align-items-start">

            <!-- LEFT SIDE -->

            <div class="col-lg-5 mb-4 section2 ">
                <div class="overlay"></div>

                <video autoplay muted loop playsinline class="bg-video">
                    <source
                        src="https://v1.pinimg.com/videos/iht/expMp4/49/88/ef/4988ef7fb29176627d6b9d69a0999169_720w.mp4"
                        type="video/mp4">
                </video>

                <div class="">
                    <img src="../assets/images/imoneypaylogo.png"
                        style="height:28px; margin-right:10px; ">
                </div>

                <div class="glass-card" style="z-index: 4;">

                    <div class="welcome-text">
                        <span style="color: white !important;">Welcome,</span>
                        <span class="user-name"><?php echo $username ?></span>
                    </div>

                    <div class="main-title">Seamless Payments</div>

                    <p class="desc">
                        Fast, secure transactions built for modern businesses.
                        Accept payments effortlessly with complete reliability.
                    </p>
                </div>

            </div>

            <!-- RIGHT SIDE -->
            <div class="col-lg-7 section3">

                <div class="row">
                    <div>
                        <div class="profile-info">
                            <h4 class="mb-4 text-bold">Your Applications: <span
                                    class="user-name2"><?php echo $application_id ?></span></h4>
                            <!-- user profile -->
                            <div class="mb-4">
                                <?php include 'user_profile.php' ?>
                            </div>
                        </div>


                        <!-- <div class="main-title">Your Path Balance</div>

                <p class="desc">
                    We combine expertise and empathy to help individuals, couples,
                    and families navigate mental health with confidence and hope.
                </p> -->
                    </div>
                    <div class="col-12">
                        <!-- progress bar -->

                        <!-- <div class="progress-card">

                        <div class="progress-top">
                            <span>Onboarding Progress</span>
                            <span class="progress-percent"><?= $progress ?>%</span>
                        </div>

                        <div class="progress-bar">
                            
                            <div class="progress-fill" style="width: <?= $progress ?>%"></div>
                        </div>

                        <div class="progress-steps">
                            <?php foreach ($steps as $name => $status): ?>
                                <div class="step <?= $status ? 'done' : '' ?>">
                                    <span class="dot"></span>
                                    <small><?= $name ?></small>
                                </div>
                            <?php endforeach; ?>
                        </div>

                    </div> -->

                        <div class="card application p-3">
                            <?php include 'previous_application_status.php' ?>
                        </div>
                    </div> 
                </div>

                <div class="row">
                    <div class="col-md-6 app-status">
                        <?php include 'application_status1.php'; ?>
                    </div>

                    <!-- RIGHT -->
                    <div class="col-md-6">
                        <?php include 'notifications.php'; ?>
                    </div>
                </div>

                <!-- <div class="row g-0"> -->

                <!-- 1 -->
                <!-- <div class="col-md-6 border-right border-bottom">
                    </div> -->

                <!-- 2 -->
                <!-- <div class="col-md-6 border-bottom">
                        <div class="service-card">
                            <div class="icon-box">👥</div>
                            <div class="service-title">Group Session</div>
                            <div class="service-desc">
                                Connect and heal with others in guided support groups.
                            </div>
                            <a href="#" class="more-link">More Details</a>
                        </div>
                    </div> -->

                <!-- 3 -->
                <!-- <div class="col-md-6 border-right">
                        <div class="service-card">
                            <div class="icon-box">❤️</div>
                            <div class="service-title">Crisis Support</div>
                            <div class="service-desc">
                                24/7 immediate help from trained crisis counselors.
                            </div>
                            <a href="#" class="more-link">More Details</a>
                        </div>
                    </div> -->

                <!-- 4 -->
                <!-- <div class="col-md-6">
                        <div class="service-card">
                            <div class="icon-box">⚙️</div>
                            <div class="service-title">Specialized Programs</div>
                            <div class="service-desc">
                                Focused treatment for anxiety, depression, trauma, and PTSD.
                            </div>
                            <a href="#" class="more-link">More Details</a>
                        </div>
                    </div> -->

                <!-- </div> -->
            </div>

        </div>
    </div>

    <!-- for footer -->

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
                <a href="https://www.imoneypay.in/privacy-policy" class="text-decoration-none text-muted me-3">Privacy
                    Policy</a>
                <a href="https://www.imoneypay.in/terms-conditions" class="text-decoration-none text-muted me-3">Terms &
                    Conditions</a>
                <a href="https://www.imoneypay.in/contact-us" class="text-decoration-none text-muted">Support</a>
            </div>

        </div>

    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

    <script>
        const APP_DATA = <?= json_encode($appData); ?>;
    </script>

    <script src="progress.js"></script>

</body>

</html>