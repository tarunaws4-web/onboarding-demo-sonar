<?php
// echo "hello";
include 'db.php';
$kid = $_GET['kid'] ?? '';
$kyc = $_SESSION['kyc'][$kid] ?? [];


// error_reporting(E_ALL);
// ini_set('display_errors', 1);

include 'auth/kms/kms_config.php';
session_start();

// KMS AWS Dec
function decryptData($data)
{
    if (empty($data))
        return $data;

    global $kmsClient;

    $decoded = json_decode(base64_decode($data), true);

    /* 🔥 IF NOT KMS FORMAT → RETURN AS IT IS */
    if (!is_array($decoded) || !isset($decoded['key'])) {
        return $data;
    }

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

        return $decrypted !== false ? $decrypted : $data;

    } catch (Exception $e) {
        return $data; // 🔥 fail safe
    }
}

// descrypt array
function decryptArray($data)
{
    if (!is_array($data))
        return $data;

    foreach ($data as $key => $value) {

        if (is_null($value)) {
            $data[$key] = '';
            continue;
        }

        if (is_string($value) && $value !== '') {

            $first = decryptData($value);
            $second = decryptData($first);

            $final = $second ?: $first;

            $data[$key] = $final ?? '';

        } else {
            $data[$key] = $value;
        }
    }

    return $data;
}
/* 🔥 CLEAN OLD OTP SESSIONS */

// email OTP
unset($_SESSION['otp_data']);

// phone OTP
unset($_SESSION['phone_otp_data']);

// forgot flow
unset($_SESSION['forgot_otp_data']);
unset($_SESSION['forgot_verified']);

// legacy (agar use kiya ho)
unset($_SESSION['otp']);
unset($_SESSION['otp_time']);
unset($_SESSION['otp_attempts']);
unset($_SESSION['phone_otp']);


error_reporting(0);

// error_reporting(E_ALL);
// ini_set('display_errors', 1);

$adminname = '';
$rolevalue = '';
$username = '';

/* 🔥 DECRYPT SESSION EMAIL */
$merchantuseremail = $_SESSION['merchant_info']['email'] ?? '';
// echo $merchantemail;
$merchantuseremail = decryptData($merchantuseremail);
// echo "merchemail" . $merchantuseremail;

if (
        // ❌ merchant login nahi hai
    (!isset($_SESSION['merchant_info']) || empty($_SESSION['merchant_info']['username']))
    // ❌ aur admin bhi nahi hai
    && (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'admin')
) {
    header("Location: merchants/merchant_login.php");
    exit();
}
/* =========================
   ✅ ROLE HANDLING
========================= */

// Admin
if (isset($_SESSION['user']) && $_SESSION['user']['role'] === 'admin') {
    $adminname = $_SESSION['user']['username'];
}

// Merchant
if (isset($_SESSION['merchant_info']) && !empty($_SESSION['merchant_info']['username'])) {
    $merchantname = $_SESSION['merchant_info']['username'];
}
/* =========================
   🔍 FETCH MERCHANT
========================= */

$merData = [];

$merResult = mysqli_query($mysqli, "SELECT * FROM merchant_info");

while ($row = mysqli_fetch_assoc($merResult)) {

    $decEmail = decryptData($row['email']);

    if ($merchantuseremail === $decEmail) {
        $merData = $row;
        break;
    }
}


/* 🔥 USERNAME */
$username = decryptData($_SESSION['merchant_info']['username']);
// echo "user" . $username;

/* 🔥 APPLICATION ID */
$application_id = $merData['application_id'] ?? '';
$_SESSION['merchant_info']['application_id'] = $application_id;
// echo "applicationid" . $application_id;

/* =========================
   🚀 CREATE APPLICATION
========================= */
if (empty($application_id) && ($_SESSION['merchant_info'] || $_SESSION['user'])) {

    $prefix = "IMONEY";

    do {

        $randomNumber = str_pad(mt_rand(0, 99999), 5, '0', STR_PAD_LEFT);
        $uniqueID = $prefix . $randomNumber;

        $check = mysqli_query($mysqli, "SELECT id FROM business_applications WHERE id='$uniqueID'");

    } while (mysqli_num_rows($check) > 0);

    $application_id = $uniqueID;
    // echo $application_id;
    
    /* 1️⃣ create application first */
    $res1 = mysqli_query($mysqli, "
INSERT INTO business_applications (id,onboarding_step)
VALUES ('$application_id',0)
");

    if (!$res1) {

        die("APP INSERT ERROR: " . mysqli_error($mysqli));
    }

    /* 2️⃣ then create documents row */
    $res2 = mysqli_query($mysqli, "
INSERT INTO business_documents (application_id)
VALUES ('$application_id')
");

    if (!$res2) {
        die("DOC INSERT ERROR: " . mysqli_error($mysqli));
    }

    /* 3️⃣ update merchant */

    $sessionEncEmail = $_SESSION['merchant_info']['email'];

    /* 🔥 ONLY FIX APPLIED (EMAIL → MERCHANT_ID) */
    $res3 = mysqli_query($mysqli, "
UPDATE merchant_info
SET application_id='$application_id'
WHERE merchant_id='" . $merData['merchant_id'] . "'
");

    if (!$res3) {
        die("UPDATE ERROR: " . mysqli_error($mysqli));
    }

} else {
    header("merchants/merchant_logout.php");
}

// echo "applicationid" . $application_id;

/* 🔥 DECRYPT MERCHANT DATA */
$merData = decryptArray($merData);

$merchantusername = $merData['application_id'];
/* =========================
   📄 FETCH APPLICATION
========================= */

if ($application_id != '') {

    $appQuery = "SELECT * FROM business_applications WHERE id = '$application_id'";
    $appResult = mysqli_query($mysqli, $appQuery);

    $appData = $appResult ? mysqli_fetch_assoc($appResult) : [];

    $appData = decryptArray($appData);

    $id = $appData['id'] ?? null;
    $gstin = $appData['gstin'] ?? '';
    $pan = $appData['pan'] ?? '';
    $status = $appData['status'] ?? '';
    $coment = $appData['coment'] ?? '';
    $merchant_trash = $appData['merchant_trash'] ?? 0;
}

/* =========================
   📊 FLOW STEP
========================= */

if ($application_id) {

    $q = mysqli_query($mysqli, "
SELECT onboarding_step 
FROM business_applications 
WHERE id='$application_id'
");

    $row = mysqli_fetch_assoc($q);
}

$flowStep = $appData['flow_step'] ?? 1;

/* =========================
   📂 DOCUMENTS
========================= */

$docQuery = "SELECT * FROM business_documents WHERE application_id = '$application_id'";
$docResult = mysqli_query($mysqli, $docQuery);
$docData = $docResult ? mysqli_fetch_assoc($docResult) : [];

$docData = decryptArray($docData);

?>
<?php

$name = $appData['fullname'] ?? '';
$aadhaar = $appData['aadhaarnumber'] ?? '';
$pan = $appData['pannumber'] ?? '';


$dobRaw = $appData['dob_auth1'] ?? '';

$dob = '-';

if (!empty($dobRaw) && $dobRaw !== '0000-00-00') {

    // ✅ detect format
    if (strpos($dobRaw, '/') !== false) {
        $dateObj = DateTime::createFromFormat('d/m/Y', $dobRaw);
    } else {
        $dateObj = new DateTime($dobRaw);
    }

    if ($dateObj) {
        $dob = $dateObj->format('d M Y');
    }
}

$address = $appData['address_auth1'] ?? '';

$photo = $docData['photograph'] ?? '';

/* 🔥 MASK */
$aadhaarMasked = $aadhaar ? "XXXX XXXX " . substr($aadhaar, -4) : '';
$panMasked = $pan;
// $panMasked     = $pan ? substr($pan, 0, 5) . "*****" : '';


// ////////////////////////////////////

$name2 = $appData['fullnameadn'] ?? '';
$aadhaar2 = $appData['aadhaarnumberadn'] ?? '';
$pan2 = $appData['pannumberadn'] ?? '';


$dobRaw2 = $appData['dob_auth2'] ?? '';

$dob2 = '-';

if (!empty($dobRaw2) && $dobRaw2 !== '0000-00-00') {

    // ✅ detect format
    if (strpos($dobRaw2, '/') !== false) {
        $dateObj2 = DateTime::createFromFormat('d/m/Y', $dobRaw2);
    } else {
        $dateObj2 = new DateTime($dobRaw2);
    }

    if ($dateObj2) {
        $dob2 = $dateObj2->format('d M Y');
    }
}

$address2 = $appData['address_auth2'] ?? '';

$photo2 = $docData['signatoryphotoadnfile'] ?? '';

/* 🔥 MASK */
$aadhaarMasked2 = $aadhaar2 ? "XXXX XXXX " . substr($aadhaar2, -4) : '';
$panMasked2 = $pan2;


$email_verified = $appData['email_verified'] ?? 0;
$phone_verified = $appData['phone_verified'] ?? 0;

?>


<!DOCTYPE html>
<html>

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" href="assets/images/imoneypayfav.jpg" type="image/png" />
    <link href="assets/plugins/simplebar/css/simplebar.css" rel="stylesheet" />
    <link href="assets/plugins/perfect-scrollbar/css/perfect-scrollbar.css" rel="stylesheet" />
    <link href="assets/plugins/metismenu/css/metisMenu.min.css" rel="stylesheet" />
    <link href="assets/plugins/bs-stepper/css/bs-stepper.css" rel="stylesheet" />
    <!-- <link href="assets/css/pace.min.css" rel="stylesheet" />
    <script src="assets/js/pace.min.js"></script> -->
    <link href="assets/css/bootstrap.min.css" rel="stylesheet">
    <link href="assets/css/bootstrap-extended.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Roboto:wght@400;500&display=swap" rel="stylesheet">
    <link href="assets/css/app.css" rel="stylesheet">
    <link href="assets/css/icons.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/dark-theme.css" />
    <link rel="stylesheet" href="assets/css/semi-dark.css" />
    <link rel="stylesheet" href="assets/css/header-colors.css" />
    <link href="https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

    <!-- date ui library -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
    <!-- <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"> -->
    <title>iMoneyPG - Merchant Onboarding Form</title>
    <link rel="stylesheet" href="style.css?v=<?php echo time(); ?>">
    <link rel="stylesheet" href="style1.css?v=<?php echo time(); ?>">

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
                height: 100vh;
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
                height: 100vh;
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
                height: 100vh;
                /* background: linear-gradient(to bottom, #00c6ff, #0072ff); */
                opacity: 0.6;
            }

            .rz-title {
                font-size: 35px;
            }

            .topbaar {
                position: sticky;
                top: 0;
                z-index: 1000;
                background: rgba(255, 255, 255, 0.9) !important;
                backdrop-filter: blur(20px) saturate(180%) !important;
                -webkit-backdrop-filter: blur(20px) saturate(180%) !important;
                box-shadow: 0 8px 30px rgba(0, 0, 0, 0.04);


            }

            #logoimage {
                margin: 0px !important;
            }

            .businesssdetailstitle {
                margin-top: 5px !important;
            }

            .profile-dropdown {
                z-index: 999999999 !important;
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

        .profile-menu {
            z-index: 999999999 !important;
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

    <!-- status bar -->
    <div id="netStatusBar" class="net-bar hidden">
        <span id="netText">Checking internet...</span>
    </div>

    <!-- kyc toast -->
    <div id="kycToast" class="kyc-toast d-none">
        <div class="toast-content">
            <div class="spinner"></div>
            <span id="toastText">Generating preview...</span>
        </div>
    </div>

    <div id="overlay"></div>

    <!-- save dialogue -->
    <div id="saveDialog" class="save-dialog">
        <div class="save-box">
            <h4>Save your progress?</h4>
            <p>Your business details will be saved securely.</p>

            <div class="dialog-buttons">
                <button class="btn-cancel" onclick="closeSaveDialog()">Cancel</button>
                <button class="btn-save" onclick="saveBusiness()">Save & Continue</button>
            </div>
        </div>
    </div>
    <!-- save authorized signatory -->
    <div id="saveDialogSignatory" class="save-dialog">
        <div class="save-box">
            <h4>Save your progress?</h4>
            <p>Your business details will be saved securely.</p>

            <div class="dialog-buttons">
                <button class="btn-cancel" onclick="closeSaveDialog()">Cancel</button>
                <button class="btn-save" onclick="saveSignatory()">Save & Continue</button>
            </div>
        </div>
    </div>
    <!-- save  bank details -->
    <div id="saveDialogBank" class="save-dialog">
        <div class="save-box">
            <h4>Save your progress?</h4>
            <p>Your business details will be saved securely.</p>

            <div class="dialog-buttons">
                <button class="btn-cancel" onclick="closeSaveDialog()">Cancel</button>
                <button class="btn-save" onclick="saveBankDetails()">Save & Continue</button>
            </div>
        </div>
    </div>
    <!-- save  documents details -->
    <div id="saveDialogDocuments" class="save-dialog">
        <div class="save-box">
            <h4>Save your progress?</h4>
            <p>Your business details will be saved securely.</p>

            <div class="dialog-buttons">
                <button class="btn-cancel" onclick="closeSaveDialog()">Cancel</button>
                <button class="btn-save" onclick="saveDocuments()">Save & Continue</button>
            </div>
        </div>
    </div>

    <!-- topbar -->

    <div class="topbaar">

        <div class="logo d-flex " style="justify-content: center; align-items:center;">
            <i class="fa fa-bars hamburger" id="hamburger" style="color:black"></i>
            <a><img src="assets/images/imoneypaylogo.jpg" alt="Logo" id="itlg"
                    style="max-height: 25px; margin-left:15px; margin-top:5px !important;"></a>

        </div>
        <!-- <div class="top-right">Audit Dashboard</div> -->

        <div class="profile-dropdown d-flex align-items-center gap-2">
            <div class="nav-item dark-mode d-none d-sm-flex">
                <!-- <a class="nav-link dark-mode-icon" href="javascript:;"><i class='bx bx-moon'></i>
                </a> -->
            </div>
            <?php include 'user_profile.php' ?>
        </div>
    </div>
    <!-- /////// -->

    <form action="" method="POST" enctype="multipart/form-data" id="myForm">
        <div>
            <input type="hidden" name="merchantemail" value="<?= $_SESSION['merchant_info']['email'] ?>">
            <input type="hidden" name="merchantname" value="<?= $_SESSION['merchant_info']['username'] ?>">
            <input type="hidden" id="application_id" value="<?= $application_id ?>">
            <input type="hidden" id="saved_step" value="<?= $flowStep ?>">
            <input type="hidden" id="fullname" value="<?= $appData['fullname'] ?>">
            <input type="hidden" id="savedCategory" value="<?= $appData['businesscategory'] ?>">
            <input type="hidden" id="savedSubCategory" value="<?= $appData['businesssubcategory'] ?>">
            <input type="hidden" id="email_verified" value="<?= $email_verified ?>">
            <input type="hidden" id="phone_verified" value="<?= $phone_verified ?>">
        </div>
        <div class="container-box">
            <div class="bs-stepper gap-0 vertical" style="height: 100%; " id="stepper3">

                <!-- SIDEBAR -->
                <div class="sidebar" id="sidebar">
                    <div>
                        <div class="sidebar-title">
                            <span class="title-dot"></span>
                            <span id="sidebarApplicantName">Onboarding</span>
                        </div>

                        <!-- <div class="search-box">
                    <form method="GET" id="searchForm">
                    <input type="text" id="searchInput" placeholder="Search by Name, GST or PAN..." autocomplete="off">
                </form>
                </div> -->
                        <div>
                            <?php include 'onbording_steps.php' ?>
                        </div>
                    </div>


                    <!-- animation -->
                    <div class="sidebar-globe">
                        <div id="globeContainer"></div>
                    </div>


                </div>

                <!-- CONTENT -->
                <div class=" contennt">

                    <div class="content-card  blr glass-card">
                        <div class="step-progress">
                            <div class="step-progress-bar" id="stepProgressBar"></div>
                        </div>
                        <div class="position-relative  " style="width: 800px; height:100%;" id="main-box">

                            <div class="bs-stepper-content position-relative " id="scrollBox"
                                style="height:600px; overflow-y:auto;">
                                <!-- business details -->

                                <?php include 'onboarding_form_test.php' ?>
                            </div>
                        </div>
                    </div>

                </div>

            </div>
        </div>


    </form>



    <!-- declaration validation -->

    <script>
        function validateAmount(input) {
            // allow only numbers + comma
            input.value = input.value.replace(/[^0-9,]/g, '');

            // limit length
            if (input.value.length > 15) {
                input.value = input.value.slice(0, 15);
            }
        }
    </script>

    <script>document.body.classList.toggle("dark-theme")</script>
    <script>$(".dark-mode").on("click", function () {

            if ($(".dark-mode-icon i").attr("class") == 'bx bx-sun') {
                $(".dark-mode-icon i").attr("class", "bx bx-moon");
                $("html").attr("class", "light-theme")
            } else {
                $(".dark-mode-icon i").attr("class", "bx bx-sun");
                $("html").attr("class", "dark-theme")
            }

        })</script>



    <script src="https://unpkg.com/three@0.154.0/build/three.min.js"></script>
    <script src="https://unpkg.com/globe.gl"></script>

    <script>
        document.addEventListener("DOMContentLoaded", function () {

            const container = document.getElementById("globeContainer")

            const world = Globe()(container)

                .globeImageUrl('https://unpkg.com/three-globe/example/img/earth-blue-marble.jpg')

                .bumpImageUrl('https://unpkg.com/three-globe/example/img/earth-topology.png')

                .backgroundColor('rgba(0,0,0,0)')

                .width(380)
                .height(380)


            /* auto rotate */

            world.controls().autoRotate = true
            world.controls().autoRotateSpeed = 1.2

            /* camera zoom fix */

            world.pointOfView({ altitude: 2.2 })



            // 🔥 ===============================
            // ADD WHITE PARTICLES (MAIN MAGIC)
            // 🔥 ===============================

            const scene = world.scene()

            const particleCount = 1800
            const geometry = new THREE.BufferGeometry()
            const positions = []

            for (let i = 0; i < particleCount; i++) {

                const radius = 130 + Math.random() * 10   // globe size ke hisab se

                const theta = Math.random() * Math.PI * 2
                const phi = Math.acos((Math.random() * 2) - 1)

                const x = radius * Math.sin(phi) * Math.cos(theta)
                const y = radius * Math.sin(phi) * Math.sin(theta)
                const z = radius * Math.cos(phi)

                positions.push(x, y, z)
            }

            geometry.setAttribute('position', new THREE.Float32BufferAttribute(positions, 3))

            const material = new THREE.PointsMaterial({
                color: 0xffffff,
                size: 1.2,
                transparent: true,
                opacity: 0.8
            })

            const particles = new THREE.Points(geometry, material)

            scene.add(particles)


            // 🔥 ROTATION (smooth orbit feel)
            function animate() {
                particles.rotation.y += 0.0007
                requestAnimationFrame(animate)
            }

            animate()

        })
    </script>


    <!-- stepper -->
    <script src="ajax/script_single.js?v=<?php echo time(); ?>"></script>

    <!-- //////// -->

    <script>
        const searchInput = document.getElementById("searchInput");
        const merchants = document.querySelectorAll(".merchant-item");

        searchInput.addEventListener("input", function () {

            const value = this.value.toLowerCase().trim();

            merchants.forEach(item => {
                const data = item.getAttribute("data-search");

                if (data.includes(value)) {
                    item.style.display = "block";
                } else {
                    item.style.display = "none";
                }
            });

        });

    </script>

    <!-- ///////////////// -->

    <script>
        document.querySelectorAll(".merchant-item").forEach(item => {

            item.addEventListener("click", function () {

                /* sabka active remove */
                document.querySelectorAll(".merchant-item").forEach(i => {
                    i.classList.remove("active");
                });

                /* current ko active */
                this.classList.add("active");

                let id = this.getAttribute("data-id");

                /* URL update */
                history.pushState(null, null, "?id=" + id);

                /* AJAX */
                fetch("get_audit_logs.php?id=" + id)
                    .then(res => res.text())
                    .then(data => {

                        document.querySelector(".content-card").innerHTML = data;

                    });

            });

        });
    </script>

    <script src="assets/js/bootstrap.bundle.min.js"></script>
    <script src="assets/js/jquery.min.js"></script>
    <script src="assets/plugins/simplebar/js/simplebar.min.js"></script>
    <script src="assets/plugins/metismenu/js/metisMenu.min.js"></script>
    <script src="assets/plugins/perfect-scrollbar/js/perfect-scrollbar.js"></script>
    <script src="assets/plugins/bs-stepper/js/bs-stepper.min.js"></script>
    <!-- <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script> -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.4.120/pdf.min.js"></script>

    <!-- html2pdf for converting HTML to PDF -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>

    <!-- pdf-lib for merging PDFs/images -->
    <script src="https://unpkg.com/pdf-lib/dist/pdf-lib.min.js"></script>

    <script src="assets/js/bootstrap.bundle.min.js"></script>
    <!--plugins-->
    <script src="assets/js/jquery.min.js"></script>
    <script src="assets/plugins/simplebar/js/simplebar.min.js"></script>
    <script src="assets/plugins/metismenu/js/metisMenu.min.js"></script>
    <script src="assets/plugins/perfect-scrollbar/js/perfect-scrollbar.js"></script>
    <script src="assets/plugins/vectormap/jquery-jvectormap-2.0.2.min.js"></script>
    <script src="assets/plugins/vectormap/jquery-jvectormap-world-mill-en.js"></script>
    <script src="assets/plugins/chartjs/js/chart.js"></script>
    <script src="assets/js/index.js"></script>

    <!--app JS-->

    <!-- date ui library -->
    <script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>

    <script>
        /* =============================
SIDEBAR
============================= */

        const sidebar = document.getElementById("sidebar");
        const hamburger = document.getElementById("hamburger");
        const overlay = document.getElementById("overlay");

        hamburger.addEventListener("click", function () {
            sidebar.classList.toggle("sidebar-open");
            overlay.classList.toggle("active");
        });

        overlay.addEventListener("click", function () {
            sidebar.classList.remove("sidebar-open");
            overlay.classList.remove("active");
        });
    </script>



    <script src="assets/js/app.js?kk=sdfefdd"></script>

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


    <!-- <script>
        const uploadedFiles = {}; // Globally track files by 'name'
        const signphoto1 = document.getElementById('signphoto1'),
            signphoto2 = document.getElementById('signphoto2'),
            sign1 = document.getElementById('sign1'),
            sign2 = document.getElementById('sign2');

        function validateFile(input, msgId, previewId) {
            const file = input.files[0];
            const msg = document.getElementById(msgId);
            const preview = document.getElementById(previewId);
            const previewclass = document.getElementsByClassName(previewId);

            const inputKey = input.name;

            console.log(inputKey);

            msg.innerText = '';
            preview.innerHTML = '';

            const allowedTypes = ["application/pdf", "image/jpeg", "image/jpg", "image/png", "image/webp"];
            const maxSize = 5 * 1024 * 1024;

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
            previewclass.innerHTML = `<strong>${sanitizedFileName}</strong><br>`;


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

                if (inputKey == "photograph") {
                    console.log("dunction")
                    const reader = new FileReader();
                    reader.onload = function (e) {
                        const img1 = document.createElement("img");
                        img1.src = e.target.result;
                        img1.style.maxWidth = "200px";
                        img1.style.border = "1px solid #ccc";
                        img1.style.marginTop = "10px";
                        signphoto1.appendChild(img1);
                    };
                    reader.readAsDataURL(file);
                }
                if (inputKey == "signatoryphotoadnfile") {
                    console.log("dunction")
                    const reader = new FileReader();
                    reader.onload = function (e) {
                        const img2 = document.createElement("img");
                        img2.src = e.target.result;
                        img2.style.maxWidth = "200px";
                        img2.style.border = "1px solid #ccc";
                        img2.style.marginTop = "10px";
                        signphoto2.appendChild(img2);
                    };
                    reader.readAsDataURL(file);
                }
            }
            if (inputKey == "signatorysignfile") {
                console.log("dunction")
                const reader = new FileReader();
                reader.onload = function (e) {
                    const img3 = document.createElement("img");
                    img3.src = e.target.result;
                    img3.style.maxWidth = "150px";
                    img3.style.border = "1px solid #ccc";
                    img3.style.marginTop = "10px";
                    sign1.appendChild(img3);
                };
                reader.readAsDataURL(file);
            }
            if (inputKey == "signatorysignadnfile") {
                console.log("dunction")
                const reader = new FileReader();
                reader.onload = function (e) {
                    const img4 = document.createElement("img");
                    img4.src = e.target.result;
                    img4.style.maxWidth = "150px";
                    img4.style.border = "1px solid #ccc";
                    img4.style.marginTop = "10px";
                    sign2.appendChild(img4);
                };
                reader.readAsDataURL(file);
            }


        }

        async function downloadKYC() {
            const element = document.getElementById('kycPreview');
            const businessName = document.getElementById('nob')?.value.trim() || 'KYC';
            const cleanName = businessName.replace(/[^a-zA-Z0-9]/g, '_');

            const previewIds = [
                'aadhaarpreview', 'panpreview', 'photographpreview',
                'addressfilepreview', 'coifilepreview', 'moafilepreview',
                'aoafilepreview', 'brfilepreview', 'udyamfilepreview',
                'gstinfilepreview', 'bofilepreview', 'rentfilepreview',
                'annexurebfilepreview', 'cancelledchequefile', 'aadhaaradnfilepreview', 'personalpanadnfilepreview', 'signatoryphotoadnfilepreview', 'addressadnfilepreview', 'signatorysignfilepreview', 'signatorysignadnfilepreview'
            ];

            // 🧼 Step 1: Remove preview images/iframes (but keep names/links)
            previewIds.forEach(id => {
                const el = document.getElementById(id);
                if (el) {
                    [...el.children].forEach(child => {
                        if (child.tagName === "IFRAME" || child.tagName === "IMG") {
                            el.removeChild(child);
                        }
                    });
                }
            });

            // 📄 Step 2: Generate PDF from HTML
            const htmlBlob = await html2pdf()
                .set({
                    margin: 0.8,
                    image: {
                        type: 'jpeg',
                        quality: 0.98
                    },
                    html2canvas: {
                        scale: 2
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

            // ➕ Step 3: Add uploaded files
            for (const key in uploadedFiles) {
                const file = uploadedFiles[key];
                const bytes = await file.arrayBuffer();

                if (file.type === 'application/pdf') {
                    const extDoc = await PDFLib.PDFDocument.load(bytes);
                    const extPages = await finalPdf.copyPages(extDoc, extDoc.getPageIndices());
                    extPages.forEach(p => finalPdf.addPage(p));
                } else if (file.type.startsWith('image/')) {
                    const imgBytes = new Uint8Array(bytes);
                    const embedded = file.type.includes('png') ?
                        await finalPdf.embedPng(imgBytes) :
                        await finalPdf.embedJpg(imgBytes);

                    const page = finalPdf.addPage();
                    const pageWidth = page.getWidth();
                    const pageHeight = page.getHeight();

                    const margin = 100; // 100px margin on both left and right
                    const availableWidth = pageWidth - 2 * margin;

                    const originalWidth = embedded.width;
                    const originalHeight = embedded.height;
                    const aspectRatio = originalHeight / originalWidth;

                    const targetWidth = availableWidth;
                    const targetHeight = targetWidth * aspectRatio;

                    page.drawImage(embedded, {
                        x: margin,
                        y: pageHeight - targetHeight - margin, // top margin
                        width: targetWidth,
                        height: targetHeight
                    });
                }

            }

            // 🔽 Step 4: Download
            const finalBytes = await finalPdf.save();
            const blob = new Blob([finalBytes], {
                type: 'application/pdf'
            });
            const url = URL.createObjectURL(blob);
            const link = document.createElement('a');
            link.href = url;
            link.download = `${cleanName}-KYC-Onboarding.pdf`;
            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);
        }
    </script> -->



    <!-- timestamp for pdf -->
    <script>
        window.onload = function () {
            const now = new Date();
            const formatted = now.toLocaleString('en-IN', {
                dateStyle: 'medium',
                timeStyle: 'short'
            });

            document.getElementById('currentDateTime').textContent = formatted;
        };
    </script>

    <!--  -->

    <!-- //////////// -->

    <!-- value transfer to pdf elements -->
    <script>
        function setPreviewValue(el, targetId) {
            const target = document.getElementById(targetId);
            let value = el.value?.trim(); // remove extra spaces
            // console.log(target);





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
            // if (!form.checkValidity()) {
            //     pos3_warning_noti();
            //     return;
            // }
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


    <!-- pan validation  -->

    <script>
        const panRegex = /^[A-Z]{5}[0-9]{4}[A-Z]$/;

        function validatePAN(input, errorId, targetId) {
            const value = input.value.trim().toUpperCase();
            input.value = value;

            const errorEl = document.getElementById(errorId);
            const targetEl = document.getElementById(targetId);

            // Preview always shows the entered value
            if (targetEl) {
                targetEl.textContent = value || '—';
            }

            // Validation
            if (!value || !panRegex.test(value)) {
                input.classList.add('is-invalid');
                input.classList.remove('is-valid');
                if (errorEl) errorEl.classList.remove('d-none');
            } else {
                input.classList.remove('is-invalid');
                input.classList.add('is-valid');
                if (errorEl) errorEl.classList.add('d-none');
            }
        }
    </script>




    <!-- ///////////////// -->

    <!-- phone validation -->

    <script>
        function validatePhone(input, errorId, targetId) {
            const value = input.value.trim();
            const errorEl = document.getElementById(errorId);
            const targetEl = document.getElementById(targetId);

            // Always update preview
            if (targetEl) {
                targetEl.textContent = value || '—';
            }

            // Indian mobile validation: starts with 6-9 and 10 digits
            const phoneRegex = /^[6-9]\d{9}$/;

            if (!value || !phoneRegex.test(value)) {
                input.classList.add('is-invalid');
                input.classList.remove('is-valid');
                if (errorEl) errorEl.classList.remove('d-none');
            } else {
                input.classList.remove('is-invalid');
                input.classList.add('is-valid');
                if (errorEl) errorEl.classList.add('d-none');
            }
        }
    </script>



    <!-- //////// -->

    <!-- aadhaar number validation -->
    <script>
        function validateAadhaar(input, errorId, targetId) {
            const value = input.value.trim();
            const errorEl = document.getElementById(errorId);
            const targetEl = document.getElementById(targetId);

            // ✅ Always update preview span — even if invalid
            if (targetEl) {
                targetEl.textContent = value || '—';
            }

            // ✅ Aadhaar validation: 12 digits, starts with 2-9
            const aadhaarRegex = /^[2-9][0-9]{11}$/;

            if (!aadhaarRegex.test(value)) {
                input.classList.add('is-invalid');
                input.classList.remove('is-valid');
                if (errorEl) errorEl.classList.remove('d-none');
            } else {
                input.classList.remove('is-invalid');
                input.classList.add('is-valid');
                if (errorEl) errorEl.classList.add('d-none');
            }
        }
    </script>

    <!-- //////////////////// -->

    <!-- validate email -->

    <script>
        function validateEmail(input, errorId, targetId) {
            const value = input.value.trim();
            const errorEl = document.getElementById(errorId);
            const targetEl = document.getElementById(targetId);

            // ✅ Always update preview
            if (targetEl) {
                targetEl.textContent = value || '—';
            }

            // ✅ Basic email regex
            const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

            if (!emailRegex.test(value)) {
                input.classList.add('is-invalid');
                input.classList.remove('is-valid');
                if (errorEl) errorEl.classList.remove('d-none');
            } else {
                input.classList.remove('is-invalid');
                input.classList.add('is-valid');
                if (errorEl) errorEl.classList.add('d-none');
            }
        }
    </script>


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


    <script>
        document.addEventListener("DOMContentLoaded", function () {
            const toggleBtn = document.getElementById("customToggleBtn");
            const menu = document.getElementById("customNavbar");

            if (!toggleBtn || !menu) return;

            // Hide initially
            menu.style.display = "none";

            toggleBtn.addEventListener("click", () => {
                if (menu.style.display === "none") {
                    menu.style.display = "block";
                } else {
                    menu.style.display = "none";
                }
            });
        });
    </script>

    <script>
        document.getElementById('myForm').addEventListener('submit', function (e) {
            e.preventDefault();
        });
    </script>

    <!-- preventing form before submission -->
    <!-- <script>
        document.getElementById('myForm').addEventListener('submit', function (e) {
            e.preventDefault(); // Stop form from submitting

            const requiredFields = {
                "Business Details": {
                    businessname: "Business Name",
                    entity: "Type of Entity",
                    doi: "Date of Incorporation",
                    nob: "Nature of Business",
                    businesscategory: "Business Category",
                    gstin: "GSTIN",
                    pan: "Business PAN Number",
                    registeredbsuiness: "Registered Business Address",
                    operatingaddress: "Operating Address",
                    url: "Website URL",
                    businessnumber: "Business Contact Number",
                    supportemail: "Support Email ID"

                },
                "Authorized Director 1": {
                    fullname: "Full Name",
                    designation: "Designation",
                    number: "Mobile Number",
                    personalemail: "Email ID",
                    aadhaarnumber: "Aadhaar Number",
                    pannumber: "PAN Number"

                },
                "Documents": {
                    aadhaarfile: "Aadhaar Card",
                    personalpanfile: "Pan Card",
                    photograph: "Address",
                    addressfile: "Upload Your Photo",
                    signatorysignfile: "Upload Your Signature",
                    coifile: "Certificate of Incorporation (COI) / Business Registration Certificate",
                    moafile: "Memorandum of Association (MOA)",
                    aoafile: "Articles of Association (AOA)",
                    brfile: "Board Resolution (BR) / Letter of Authorization for Signatory",
                    gstinfile: "GSTIN Certificate",
                    bofile: "List of Directors/Partners/Beneficial Ownership (BO)",
                    rentfile: "Rent Agreement / Lease Agreement / Property Tax Receipt"
                },
                "Annexure A": {
                    totalvolume: "Volumes in amount",
                    numberofusers: "Number of users",
                    sixmonthprojectionamount: "Amount",
                    sixmonthprojectionuser: "Projections for the next six months (Number of Users)",
                    numoftransactions: "Number of transactions /frequencies in a day",
                    disbursedamount: "Volume of total amount disbursed /distributed in a day",
                    mintransaction: "Minimum Amount",
                    maxtransaction: "Maximum Amount",
                    thresholdlimit: "Threshold limit and/or daily payout that can be fixed",
                    annexurebfile: "Sign and Stamp on Annexure B file"
                }
            };

            let missing = {};
            for (let section in requiredFields) {
                let fields = requiredFields[section];
                for (let fieldName in fields) {
                    let input = document.querySelector(`[name="${fieldName}"]`);
                    if (!input || !input.value.trim()) {
                        if (!missing[section]) missing[section] = [];
                        missing[section].push(fields[fieldName]);
                    }
                }
            }

            const errorBox = document.getElementById('errorBox');

            if (Object.keys(missing).length > 0) {
                let html = `<h3>Please fill the following fields:</h3>`;
                for (let section in missing) {
                    html += `<div class="error-section"><h4>${section}</h4><table><tr>`;
                    const fields = missing[section];
                    for (let i = 0; i < fields.length; i++) {
                        html += `<td>${fields[i]}</td>`;
                        if (i % 2 === 1 && i !== fields.length - 1) html += `</tr><tr>`;
                    }
                    html += `</tr></table></div>`;
                }
                errorBox.innerHTML = html;
                errorBox.classList.add('active');
            } else {
                errorBox.innerHTML = '';
                errorBox.classList.remove('active');
                this.submit(); // ✅ All fields filled — submit form
            }
        });
    </script> -->


    <!-- hide download kyc button -->
    <!-- <script>
    function checkDeclarationComplete() {
        const terms = document.getElementById('termsCheckbox').checked;
        const privacy = document.getElementById('privacyCheckbox').checked;
        const marketing = document.getElementById('marketingCheckbox').checked;
        const place = document.querySelector('[name="placevalue"]').value.trim();

        const downloadSection = document.getElementById('downloadSection');

        if (terms && privacy && marketing && place !== "") {
            downloadSection.hidden = false;
        } else {
            downloadSection.hidden = true;
        }
    }

    // Attach events
    document.getElementById('termsCheckbox').addEventListener('change', checkDeclarationComplete);
    document.getElementById('privacyCheckbox').addEventListener('change', checkDeclarationComplete);
    document.getElementById('marketingCheckbox').addEventListener('change', checkDeclarationComplete);
    document.querySelector('[name="placevalue"]').addEventListener('input', checkDeclarationComplete);
</script> -->


    <script src="./ajax/script.js"></script>

    <!-- confetti animation js -->
    <script src="https://cdn.jsdelivr.net/npm/canvas-confetti@1.6.0/dist/confetti.browser.min.js"></script>

    <script>
        function celebrateSuccess() {

            var duration = 2 * 1000;
            var end = Date.now() + duration;

            (function frame() {
                confetti({
                    particleCount: 5,
                    angle: 60,
                    spread: 55,
                    origin: { x: 0 }
                });

                confetti({
                    particleCount: 5,
                    angle: 120,
                    spread: 55,
                    origin: { x: 1 }
                });

                if (Date.now() < end) {
                    requestAnimationFrame(frame);
                }

            }());

        }

        /* run animation */
        // window.addEventListener("load", function(){
        //     celebrateSuccess(); })

        //     </script>


</body>

</html>