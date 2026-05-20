<?php include '../db.php';

include '../auth/kms/kms_config.php';

/* =========================
   🔐 DECRYPT FUNCTION
========================= */
function decryptValue($data)
{
    if (empty($data)) return '';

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

        } catch (\Throwable $e) {}
    }

    return $data;
}

/* =========================
   🔥 SMART DECRYPT ARRAY
========================= */
function decryptArray($data)
{
    if (!is_array($data)) return $data;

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
    if (empty($fileKey)) return null;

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
    if (!$fileUrl) return '';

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
session_start();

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
echo $merchantuseremail;

$username = decryptValue($_SESSION['merchant_info']['username']);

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

    $docData = decryptArray($docData);

    /* 🔥 FILE URL */
    $pan_file = getSignedUrl($docData['pan_file'] ?? '');
    $aadhaar_file = getSignedUrl($docData['aadhaar_file'] ?? '');
}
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
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

    <!-- loader-->
    <link href="../assets/css/pace.min.css" rel="stylesheet" />
    <script src="../assets/js/pace.min.js"></script>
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

    <link rel="stylesheet" href="style.css">

    <!-- <link rel="stylesheet" href="style.css"> -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>

<body>
    <div class="overlay" id="overlay"></div>
    <div class="container-fluid">
        <div class="row">
            <nav class="col-md-2 sidebar d-flex flex-column justify-content-between " id="sidebar">
                <div>
                    <h4 class="mb-4 d-flex justify-content-between align-items-center">
                        <img src="../assets/images/imoneypaylogo.png" alt="Logo" class="img-fluid logo-img"
                            width="100px">

                    </h4>
                    <?php include 'pages_items.php' ?>
                </div>

                <!-- user profile -->
                <div class="mb-4">
                    <?php include 'user_profile.php' ?>
                </div>


                <!-- <div class="theme-switcher mt-auto">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" id="darkSwitch">
                        <label class="form-check-label" for="darkSwitch">Dark Mode</label>
                    </div>

                </div> -->
            </nav>

            <main class="col-md-10 offset-md-2 main-content">
                <div class="main-header d-flex justify-content-between align-items-center">
                    <!-- <h4 id="mainHeaderTitle">Welcome</h4> -->
                    <div class="d-flex align-items-center gap-3">
                        <i class="fa fa-bars hamburger" id="hamburger"></i>
                        <img src="../assets/images/imoneypaylogo.png" alt="Logo" class="img-fluid logo-img phone-img"
                            width="70px">

                    </div>

                    <div>
                        <div class="top-actions">
                            <div class="nav-item dark-mode d-none d-sm-flex">
                                <a class="nav-link dark-mode-icon" href="javascript:;"><i class='bx bx-moon'></i>
                                </a>
                            </div>

                            <button class="filter">Filter</button>

                            <div class="segmented">
                                <button class="active">Activities</button>
                                <button>Logs</button>

                            </div>
                            <input type="text" class="search" placeholder="Search Icons...">

                        </div>
                    </div>
                    <!-- user profile -->
                    <div class="user-profile-main ">
                        <div class="d-flex align-items-center">
                            <a class="nav-link dark-mode-icon me-3 dark_mobile" href="javascript:;"><i
                                    class='bx bx-moon'></i>
                            </a>
                            <?php include 'user_profile.php' ?>
                        </div>

                    </div>


                </div>
                <div class="main-body">
                    <div id="Dashboard" class="section active">
                        <?php include 'home_dashboard.php' ?>
                    </div>
                    <!-- ///////////////// Transactions -->
                    <div id="Transactions" class="section">
                        <?php include 'transactions.php' ?>
                    </div>
                    <!-- ///////////////////////////////////////////////// -->
                    <div id="Your Application" class="section">
                        <div class="col-md-8">
                            <div class="card p-3 bg-white ">
                                <?php include 'previous_application_status.php' ?>
                            </div>
                        </div>
                    </div>
                    <!-- ////////////////////////////////////////// -->
                    <div id="New Application" class="section">
                        <p>This is the WP Configuration section.</p>
                    </div>
                    <div id="Payout Link" class="section">
                        <p>This is the Backup section.</p>
                    </div>
                    <!-- ////////////////////////////////////////////////// -->
                    <div id="Bank Account" class="section">
                        <?php include 'bankaccount1.php' ?>

                        <div class="section-divider mb-3"></div>
                        <!-- Tab 4: Bank Account Verification 2 -->
                        <?php include 'bankaccount2.php' ?>

                        <!-- Notification -->
                        <div id="toast" class="position-fixed bottom-0 end-0 p-3" style="z-index: 9999; display: none;">
                            <div class="toast align-items-center text-white bg-success border-0 show">
                                <div class="d-flex">
                                    <div class="toast-body">
                                        Bank account added successfully!
                                    </div>
                                </div>
                            </div>
                        </div>
                        <!-- ///////////////////////////////////////////// -->
                        <!-- Tab 6: Adding secondary bank account  -->
                        <div id="addsecondarybankaccount" class="tab-section">
                            <?php include 'addbankaccount2.php' ?>
                        </div>
                        <!-- //////////////////////////////////////////// -->
                    </div>
                    <div id="Webhooks & API" class="section">
                        <?php include 'webhook_api.php' ?>
                    </div>
                    <div id="View Application" class="section">
                        <p>This is the Setting section.</p>
                    </div>
                    <!-- ////////////////////////////////////// -->

                    <!-- view profile -->
                    <div id="View Profile" class="section tab-section ">
                        <div class="">
                            <form id="profileForm">
                                <div class="bg-white p-2  rounded">
                                    <input type="hidden" value="<?php echo $merchant_id ?>" name="merchant_id">
                                    <!-- Main Title -->
                                    <h3 class="mb-1">Your Profile</h3>
                                    <p class="text-muted mb-4">Please provide details of the beneficiary you would like
                                        to add.</p>
                                    <div class="section-divider"></div>


                                    <!-- Section 1: Basic Info -->
                                    <div class="row align-items-start">
                                        <div class="col-md-4">
                                            <div class="form-label ">Basic info</div>
                                            <div class="form-subtext">Please provide details of the beneficiary you
                                                would like to add.</div>
                                        </div>
                                        <div class="col-md-8">
                                            <div class="row g-3">
                                                <div class="col-md-6">
                                                    <label class="form-label">Beneficiary name</label>
                                                    <input type="text" class="form-control" name="username"
                                                        placeholder="John Mesh" value="<?php echo $username ?>">
                                                </div>
                                                <div class="col-md-6">
                                                    <label class="form-label">Mobile number</label>
                                                    <input type="text" class="form-control" placeholder="9812 3412 34"
                                                        name="phone" value="<?php echo $merchantphone ?>">
                                                </div>

                                                <div class="col-md-6">
                                                    <label class="form-label">Email address</label>
                                                    <input type="email" class="form-control"
                                                        placeholder="sample@gmail.com" name="email"
                                                        value="<?php echo $merchantuseremail ?>">
                                                </div>
                                                <div class="col-12">
                                                    <label class="form-label">Address</label>
                                                    <input type="text" class="form-control" name="address"
                                                        placeholder="Permanent address of beneficiary"
                                                        value="<?php echo $address ?>">
                                                    <small class="form-text text-muted">A12, Gold globe, silicon valley,
                                                        mg road, kochi, 682030</small>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="section-divider"></div>

                                    <!-- Section 2: Beneficiary Settings -->
                                    <div class="row align-items-start">
                                        <div class="col-md-4">
                                            <div class="form-label">Change Password</div>
                                            <div class="form-subtext">Add a alias name and indicate the beneficiary’s
                                                relationship with you.</div>
                                        </div>
                                        <div class="col-md-8">
                                            <div class="row g-3">
                                                <div class="col-md-6">

                                                    <label class="form-label">New Password</label>
                                                    <div class="input-group" id="show_hide_password">
                                                        <input type="password" class="form-control border-end-0"
                                                            name="password" id="inputChoosePassword"
                                                            placeholder="Enter Password">
                                                        <a href="javascript:;"
                                                            class="input-group-text bg-transparent"><i
                                                                class='bx bx-hide'></i></a>
                                                    </div>
                                                    <div class="mt-2">
                                                        <div class="progress" style="height:5px;">
                                                            <div id="strengthBar" class="progress-bar"
                                                                role="progressbar" style="width: 0%;"></div>
                                                        </div>
                                                        <small id="passwordHelp" class="form-text text-muted">Password
                                                            must include:</small>
                                                        <ul class="mb-2" style="list-style: none; padding-left: 0;">
                                                            <li id="length" class="text-muted">✔️ 8 or more characters
                                                            </li>
                                                            <li id="uppercase" class="text-muted">✔️ At least one
                                                                uppercase letter</li>
                                                            <li id="number" class="text-muted">✔️ At least one number
                                                            </li>
                                                            <li id="symbol" class="text-muted">✔️ At least one special
                                                                character</li>
                                                        </ul>

                                                    </div>
                                                </div>
                                                <div class="col-md-6">
                                                    <label class="form-label">Confirm Password</label>
                                                    <div class="input-group" id="show_hide_password2">

                                                        <input type="password" onchange="checkPasswordMatch();"
                                                            class="form-control border-end-0" name="confirmpassword"
                                                            id="confirmpassword" placeholder="Enter Password">
                                                        <a href="javascript:;"
                                                            class="input-group-text bg-transparent"><i
                                                                class='bx bx-hide'></i></a>
                                                    </div>
                                                    <span id="matchError" class="text-danger small d-none">Passwords do
                                                        not match</span>
                                                    <span id="matchSuccess" class="text-success small d-none">Passwords
                                                        matched</span>
                                                </div>
                                                <!-- <div class="col-md-6">
                                            <label class="form-label">Beneficiary Type</label>
                                            <select class="form-select">
                                                <option selected>Placeholder</option>
                                                <option>Individual</option>
                                                <option>Business</option>
                                            </select>
                                        </div> -->
                                            </div>
                                        </div>
                                    </div>

                                    <div class="section-divider"></div>

                                    <!-- Section 3: Payout Purpose -->

                                    <!-- Buttons -->
                                    <div class="d-flex justify-content-end mt-4">
                                        <button class="btn btn-cancel me-2"
                                            onclick="showMainSection('Dashboard')">Cancel</button>
                                        <button class="btn btn-proceed btn-primary" type="submit">Update</button>
                                    </div>

                                </div>
                            </form>

                            <!-- notification -->
                            <div id="toast" class="position-fixed bottom-0 end-0 p-3"
                                style="z-index: 9999; display: none;">
                                <div class="toast align-items-center text-white bg-success border-0 show">
                                    <div class="d-flex">
                                        <div class="toast-body">
                                            Profile updated successfully!
                                        </div>
                                    </div>
                                </div>
                            </div>

                        </div>

                    </div>
                    <!-- /////////////////////////////////////// -->
                </div>
                <?php include('../template/footer.php') ?>
            </main>
            <div class="right-panel" id="rightPanel">
                <div class="right-panel-header d-flex justify-content-between align-items-center">
                    <h4 id="panelTitle">Panel</h4>
                    <button class="btn-close" onclick="closePanel()"></button>
                </div>
                <div id="panelContent" class="p-4">
                    <!-- Dynamic content gets loaded here -->
                </div>
            </div>
        </div>

    </div>



    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="../assets/js/jquery.min.js"></script>

    <!-- app JS -->
    <script src="../assets/js/app.js"></script>

    <script>
        document.getElementById('darkSwitch').addEventListener('change', function () {
            document.body.classList.toggle('dark-mode', this.checked);
        });

        function openPanel(section) {
            document.getElementById('rightPanel').classList.add('active');
            document.getElementById('panelTitle').textContent = section;
            toggleSidebar();
            document.getElementById('panelContent').innerHTML = `<p>Panel content for <strong>${section}</strong></p>`;

        }

        function closePanel() {
            document.getElementById('rightPanel').classList.remove('active');
        }

        function showMainSection(sectionId) {

            const sections = document.querySelectorAll('.section');

            sections.forEach(sec => sec.classList.remove('active'));

            document.getElementById(sectionId).classList.add('active');

            // if (window.innerWidth < 768) {
            //     document.getElementById('sidebar').classList.remove('show');
            // }

        }

        function toggleSidebar() {
            const sidebar = document.getElementById('sidebar');
            sidebar.classList.toggle('show');
        }

    </script>

    <script>
        const ctx = document.getElementById('weeklyChart').getContext('2d');
        const weeklyChart = new Chart(ctx, {
            type: 'line',
            data: {
                labels: ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'],
                datasets: [{
                    label: 'Sales',
                    data: [120, 190, 300, 250, 270, 380, 410],
                    borderColor: '#4e73df',
                    backgroundColor: 'rgba(78, 115, 223, 0.1)',
                    borderWidth: 2,
                    fill: true,
                    tension: 0.3
                }]
            },
            options: {
                scales: {
                    y: {
                        beginAtZero: true
                    }
                },
                plugins: {
                    legend: {
                        display: false
                    }
                }
            }
        });
    </script>

    <!-- password syrength -->
    <script>
        function togglePassword() {
            const passwordInput = document.getElementById("inputChoosePassword");
            const toggleIcon = document.getElementById("toggleIcon");
            if (passwordInput.type === "password") {
                passwordInput.type = "text";
                toggleIcon.classList.replace("bx-hide", "bx-show");
            } else {
                passwordInput.type = "password";
                toggleIcon.classList.replace("bx-show", "bx-hide");
            }
        }

        document.getElementById("inputChoosePassword").addEventListener("input", function () {
            const value = this.value;
            const lengthValid = value.length >= 8;
            const uppercaseValid = /[A-Z]/.test(value);
            const numberValid = /[0-9]/.test(value);
            const symbolValid = /[!@#$%^&*(),.?":{}|<>]/.test(value);

            // Update checklist colors
            document.getElementById("length").className = lengthValid ? "text-success" : "text-muted";
            document.getElementById("uppercase").className = uppercaseValid ? "text-success" : "text-muted";
            document.getElementById("number").className = numberValid ? "text-success" : "text-muted";
            document.getElementById("symbol").className = symbolValid ? "text-success" : "text-muted";

            // Calculate strength
            let strength = lengthValid + uppercaseValid + numberValid + symbolValid;
            const strengthBar = document.getElementById("strengthBar");

            strengthBar.style.width = (strength * 25) + "%";
            strengthBar.className = "progress-bar"; // reset classes

            if (strength === 0) {
                strengthBar.classList.add("bg-danger");
            } else if (strength <= 2) {
                strengthBar.classList.add("bg-warning");
            } else if (strength === 3) {
                strengthBar.classList.add("bg-info");
            } else {
                strengthBar.classList.add("bg-success");
            }
        });
    </script>

    <!-- password show hide -->

    <script>
        document.addEventListener("DOMContentLoaded", function () {
            const togglePassword = document.querySelector("#show_hide_password a");
            const passwordInput = document.querySelector("#show_hide_password input");
            const icon = document.querySelector("#show_hide_password i");

            togglePassword.addEventListener("click", function (e) {
                e.preventDefault();
                if (passwordInput.type === "password") {
                    passwordInput.type = "text";
                    icon.classList.remove("bx-hide");
                    icon.classList.add("bx-show");
                } else {
                    passwordInput.type = "password";
                    icon.classList.remove("bx-show");
                    icon.classList.add("bx-hide");
                }
            });
        });

    </script>



    <!-- password match -->

    <script>
        function checkPasswordMatch() {
            const password = document.getElementById("inputChoosePassword").value;
            const confirmPassword = document.getElementById("confirmpassword").value;
            const errorSpan = document.getElementById("matchError");

            const successMsg = document.getElementById("matchSuccess");

            if (confirmPassword === "") {
                errorSpan.classList.add("d-none");
                successMsg.classList.add("d-none");
                return;
            }

            if (password === confirmPassword) {
                errorSpan.classList.add("d-none");
                successMsg.classList.remove("d-none");
            } else {
                errorSpan.classList.remove("d-none");
                successMsg.classList.add("d-none");
            }
        }
    </script>


    <script>
        $('#profileForm').on('submit', function (e) {
            e.preventDefault(); // Prevent default form submit

            let newPass = $('#inputChoosePassword').val();
            let confirmPass = $('#confirmpassword').val();

            if (newPass !== confirmPass) {
                alert("Passwords do not match!");
                return;
            }


            let formData = $(this).serialize();

            $.ajax({
                url: 'update_merchant_profile.php', // Your PHP file
                type: 'POST',
                data: formData,
                dataType: 'json',
                success: function (response) {
                    console.log("Raw Text Response:", response.status);

                    // let json = JSON.parse(response);
                    // console.log("Parsed JSON:", json)
                    if (response.status === 'success') {
                        $('#toast').fadeIn().delay(3000).fadeOut(); // Show notification
                        $('#profileForm')[0].reset(); // Clear form
                        $('#inputChoosePassword').val('');
                        $('#confirmpassword').val('');
                    } else {
                        alert("Error: " + response.message); // 👈 show real err
                    }
                },
                error: function (xhr, status, error) {
                    console.log("XHR:", xhr);
                    console.log("Status:", status);
                    console.log("Error:", error);
                    alert("AJAX error: " + xhr.responseText);
                }
            });
        });
    </script>

    <!-- //////////////////// -->

    <!-- update secondary bank account info -->
    <script>
        $('#addbankAccountForm2').on('submit', function (e) {
            e.preventDefault();

            let formData = new FormData(this); // 🔥 Automatically handles file + text fields

            $.ajax({
                url: 'add_secondary_bank_account.php',
                type: 'POST',
                data: formData,
                dataType: 'json',
                contentType: false, // 🔥 Required for FormData to work
                processData: false, // 🔥 Don't convert to query string
                success: function (response) {
                    console.log("Response:", response);

                    if (response.status === 'success') {
                        $('#addbankAccountForm2')[0].reset();
                        $('#toast2').fadeIn().delay(3000).fadeOut();

                        // Refresh the page 3 seconds after toast appears
                        setTimeout(function () {
                            location.reload(); // This refreshes the page
                        }, 3000);


                    } else {
                        alert("Error: " + response.message);
                    }
                },
                error: function (xhr, status, error) {
                    console.log("XHR:", xhr);
                    console.log("Status:", status);
                    console.log("Error:", error);
                    alert("AJAX error: " + xhr.responseText);
                }
            });
        });
    </script>

    <script>
        /* =============================
SIDEBAR
============================= */

        const sidebar = document.getElementById("sidebar");
        const hamburger = document.getElementById("hamburger");
        const overlay = document.getElementById("overlay");
        hamburger.onclick = function () {
            sidebar.classList.toggle("active");
            overlay.classList.toggle("active");
        }
        overlay.onclick = function () {
            sidebar.classList.remove("active");
            overlay.classList.remove("active");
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


</body>

</html>