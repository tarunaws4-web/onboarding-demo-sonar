<?php include 'db.php';

// include("")


session_start();


error_reporting(0);
$adminname = '';
$rolevalue = '';
$username = '';
// $merchantapplication_id = '';
$merchantuseremail = $_SESSION['merchant_info']['email'];

if (!isset($_SESSION['merchant_info']) || !isset($_SESSION['merchant_info']['username']) || isset($_SESSION['user']['role'])) {
    // Redirect to registration page
    $rolevalue = $_SESSION['user']['role'];
    // $merchantapplication_id = $_SESSION['merchant_info']['application_id'];
    // echo $merchantapplication_id;
    if ($rolevalue == "admin") {
        $adminname = $_SESSION['user']['username'];
    } else {
        header("Location: merchants/merchant_login.php");
        exit();
    }
}


// $merchantapplication_id = $_SESSION['merchant_info']['application_id'];
// echo $merchantapplication_id;


$username = $_SESSION['merchant_info']['username'];

$merQuery = "SELECT application_id FROM merchant_info where email = '$merchantuseremail' LIMIT 1";
$merResult = mysqli_query($mysqli, $merQuery);
$merData = $merResult ? mysqli_fetch_assoc($merResult) : [];


$application_id = $merData['application_id'];


// agar application id empty hai tabhi create kare
if (empty($application_id)) {

    $prefix = "IMONEY";

    do {

        $randomNumber = str_pad(mt_rand(0, 99999), 5, '0', STR_PAD_LEFT);
        $uniqueID = $prefix . $randomNumber;

        $check = mysqli_query($mysqli, "SELECT id FROM business_applications WHERE id='$uniqueID'");

    } while (mysqli_num_rows($check) > 0);

    $application_id = $uniqueID;

    // 2️⃣ create documents row
    mysqli_query($mysqli, "
        INSERT INTO business_documents (application_id)
        VALUES ('$application_id')
    ");

    // create onboarding record
    mysqli_query($mysqli, "
    INSERT INTO business_applications (id,onboarding_step)
    VALUES ('$application_id',0)
    ");


    // update merchant table
    mysqli_query($mysqli, "
    UPDATE merchant_info
    SET application_id='$application_id'
    WHERE email='$merchantuseremail'
    ");

}



$application_id = $merData['application_id'];
$merchantusername = $merData['application_id'];
;
// echo $application_id;


// Fetch user name

// echo $username;

// Fetch business_application data

if ($application_id != '') {
    $appQuery = "SELECT * FROM business_applications WHERE id = '$application_id'";
    $appResult = mysqli_query($mysqli, $appQuery);

    // if (!$appResult || mysqli_num_rows($appResult) === 0) {
//     die("No record found with ID:  $merchantapplication_id");
// }


    // Fetch application data
    $appData = $appResult ? mysqli_fetch_assoc($appResult) : [];


    $id = $appData['id'] ?? null;
    // echo $id;
    $gstin = $appData['gstin'] ?? '';
    $pan = $appData['pan'] ?? '';
    $status = $appData['status'] ?? '';
    $coment = $appData['coment'] ?? '';
    $merchant_trash = $appData['merchant_trash'] ?? 0;

    // if ($status != "Cancelled" && $merchant_trash != "y") {
    //     echo "You've already submitted the application. Multiple submissions are not allowed.";
    //     header("Location: merchants/dashboard.php");
    //     exit();
    // }
}


if ($application_id) {

    $q = mysqli_query($mysqli, "
SELECT onboarding_step 
FROM business_applications 
WHERE id='$application_id'
");

    $row = mysqli_fetch_assoc($q);

    if (($row['onboarding_step'] ?? 0) == 5) {
        header("Location: /merchants/dashboard.php");
        exit;
    }

}



// Fetch business_documents data
$docQuery = "SELECT * FROM business_documents WHERE application_id = '$application_id'";
$docResult = mysqli_query($mysqli, $docQuery);
$docData = $docResult ? mysqli_fetch_assoc($docResult) : [];



?>



<!doctype html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" href="assets/images/imoneypayfav.jpg" type="image/png" />
    <link href="assets/plugins/simplebar/css/simplebar.css" rel="stylesheet" />
    <link href="assets/plugins/perfect-scrollbar/css/perfect-scrollbar.css" rel="stylesheet" />
    <link href="assets/plugins/metismenu/css/metisMenu.min.css" rel="stylesheet" />
    <link href="assets/plugins/bs-stepper/css/bs-stepper.css" rel="stylesheet" />
    <link href="assets/css/pace.min.css" rel="stylesheet" />
    <script src="assets/js/pace.min.js"></script>
    <link href="assets/css/bootstrap.min.css" rel="stylesheet">
    <link href="assets/css/bootstrap-extended.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Roboto:wght@400;500&display=swap" rel="stylesheet">
    <link href="assets/css/app.css" rel="stylesheet">
    <link href="assets/css/icons.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/dark-theme.css" />
    <link rel="stylesheet" href="assets/css/semi-dark.css" />
    <link rel="stylesheet" href="assets/css/header-colors.css" />
    <!-- <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"> -->
    <title>iMoneyPG - Merchant Onboarding Form</title>
    <link rel="stylesheet" href="style.css">
    <style>

    </style>

</head>

<body>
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



    <!-- //////////////// -->

    <div class="wrapper" style="display: flex; flex-direction:column; height:100vh; ">
        <header id="customHeader" class="login-header shadow">
            <nav class="navbar navbar-expand-lg navbar-light bg-white border-bottom shadow-none rounded-0">
                <div class="container-fluid px-4">
                    <a class="navbar-brand" href="#">
                        <img src="assets/images/imoneypaylogo.jpg" width="120" alt="" /> | <span
                            style="color:rgba(13,109,253,0.92); font-size:26px" class="text-4 fw-bold">PG</span>
                        </span>
                    </a>

                    <!-- Toggle Button -->
                    <button class="navbar-toggler" type="button" id="customToggleBtn" aria-label="Toggle navigation">
                        <span class="navbar-toggler-icon"></span>
                    </button>

                    <!-- Collapsible Menu -->
                    <div class="collapse navbar-collapse" id="customNavbar">
                        <ul class="navbar-nav ms-auto mb-2 mb-lg-0" style="font-size: 16px;">
                            <!-- <li class="nav-item">
                                <a class="nav-link active" aria-current="page" href="#"><i class='bx bx-home-at me-1'></i>Home</a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link" href="https://www.imoneypay.in/"><i class='bx bx-buildngs me-1'></i>About us</a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link" href="https://www.imoneypay.in/"><i class='bx bx-categry-alt me-1'></i>Our Offerings</a>
                            </li>
                            <li class="nav-item me-2">
                                <a class="nav-link" href="https://www.imoneypay.in/contact-us"><i class='bx bx-microhone me-1'></i>Contact us</a>
                            </li> -->
                            <li class="profile-dropdown">
                                <div class="dropdown">
                                    <button class="profile-btn dropdown-toggle" type="button" data-bs-toggle="dropdown"
                                        aria-expanded="false">

                                        <div class="avatar-circle">
                                            <?php echo strtoupper(substr($username, 0, 1)); ?>
                                            <?php echo strtoupper(substr($adminname, 0, 1)); ?>
                                        </div>

                                        <div class="profile-text">
                                            <span class="welcome-text">Welcome</span>
                                            <span class="username-text"><?php echo $username;
                                            echo $adminname; ?></span>
                                        </div>

                                        <i class="bx bx-chevron-down arrow-icon"></i>
                                    </button>

                                    <ul class="dropdown-menu dropdown-menu-end profile-menu">
                                        <li>
                                            <a class="dropdown-item" href="./merchants/dashboard.php">
                                                <i class='bx bx-user'></i> View Profile
                                            </a>
                                        </li>

                                        <li>
                                            <hr class="dropdown-divider">
                                        </li>

                                        <li>
                                            <a class="dropdown-item logout-item" href="./merchants/merchant_logout.php">
                                                <i class='bx bx-log-out'></i> Logout
                                            </a>
                                        </li>
                                    </ul>
                                </div>
                            </li>

                            <!-- welcome user -->

                            <!-- <li class="nav-item dropdown me-2 z-5">
                                <a class="btn btn-light border rounded-pill  nav-link dropdown-toggle d-flex align-items-center"
                                    href="#" id="navbarDropdown" role="button" data-bs-toggle="dropdown-menu"
                                    aria-expanded="false">
                                    Welcome, <?php echo $username;
                                    echo $adminname; ?>
                                </a>
                                <ul class="dropdown-menu" aria-labelledby="navbarDropdown">
                                    <li><a class="dropdown-item" href="./merchants/merchant_logout.php">Logout</a></li>
                                </ul>
                            </li> -->

                            <!-- //////////// -->

                            <!-- <li class="nav-item">
                                <a href="merchants-dashboard.php" class="btn me-3 d-flex justify-content-center align-items-center fs-6"
                                    href="merchants-dashboard.php" target="_blank"
                                    style="border-radius:30px; color: black; border: 1px solid #078cdeff; ">
                                    View Application
                                </a>
                            </li> -->
                            <!-- <li class="nav-item">
                                <a href="merchants-dashboard.php" class="btn btn-primary d-flex justify-content-center align-items-center fs-6"
                                    href="merchants-dashboard.php" target="_blank"
                                    style="box-shadow: 0 0.5rem 1rem rgba(13, 110, 253, 0.3); border-radius:30px; color: white;">
                                    <i class='bx bx-user me-1'></i>Admin Login
                                </a>
                            </li> -->
                        </ul>
                    </div>
                </div>
            </nav>
        </header>

        <form action="action.php" method="POST" enctype="multipart/form-data" id="myForm"
            data-step="<?= $appData['onboarding_step'] ?>">
            <!-- for passing the merchant email field -->
            <input type="hidden" name="merchantemail" value="<?= $_SESSION['merchant_info']['email'] ?>">
            <input type="hidden" name="merchantname" value="<?= $_SESSION['merchant_info']['username'] ?>">
            <input type="hidden" id="application_id" value="<?= $application_id ?>">
            <!-- ///////// -->
            <div style=" margin-bottom:0px !important; flex:1; height:100%;">
                <div class="card" style="height: 100%; box-shadow:none !important;">
                    <div class="card-body" style="padding: 0px;">
                        <div id="stepper3" class="bs-stepper gap-0 vertical" style="height: 100%; ">
                            <div style="height: 100%; display:flex; flex-direction:column; justify-content:space-between;"
                                class="sidebox">
                                <!-- route line -->
                                <div class="bs-stepper-header" role="tablist">
                                    <div class="step" data-target="#test-vl-1">
                                        <div class="step-trigger" role="tab" id="stepper3trigger1"
                                            aria-controls="test-vl-1">
                                            <div class="bs-stepper-circle"><i class='bx bx-briefcase fs-4'></i></div>
                                            <div>
                                                <h5 class="mb-0 steper-title">Business Details</h5>
                                                <p class="mb-0 steper-sub-title">Enter business info</p>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="step" data-target="#test-vl-2">
                                        <div class="step-trigger" role="tab" id="stepper3trigger2"
                                            aria-controls="test-vl-2">
                                            <div class="bs-stepper-circle"><i class='bx bx-user fs-4'></i></div>
                                            <div>
                                                <h5 class="mb-0 steper-title">Authorized Signatory</h5>
                                                <p class="mb-0 steper-sub-title">Add signatory details</p>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="step" data-target="#test-vl-3">
                                        <div class="step-trigger" role="tab" id="stepper3trigger3"
                                            aria-controls="test-vl-3">
                                            <div class="bs-stepper-circle"><i class='bx bxs-bank fs-4'></i></div>
                                            <div>
                                                <h5 class="mb-0 steper-title">Bank Account Details</h5>
                                                <p class="mb-0 steper-sub-title">Enter Account Info</p>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="step" data-target="#test-vl-4">
                                        <div class="step-trigger" role="tab" id="stepper3trigger4"
                                            aria-controls="test-vl-4">
                                            <div class="bs-stepper-circle"><i class='bx bx-file fs-4'></i></div>
                                            <div>
                                                <h5 class="mb-0 steper-title">Documents Upload</h5>
                                                <p class="mb-0 steper-sub-title">Upload required docs</p>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="step" data-target="#test-vl-5">
                                        <div class="step-trigger" role="tab" id="stepper3trigger5"
                                            aria-controls="test-vl-5">
                                            <div class="bs-stepper-circle"><i class='bx  bx-user-check fs-4'></i> </div>
                                            <div>
                                                <h5 class="mb-0 steper-title">Declarations</h5>
                                                <p class="mb-0 steper-sub-title">Confirm declarations</p>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="step" data-target="#test-vl-6">
                                        <div class="step-trigger" role="tab" id="stepper3trigger6"
                                            aria-controls="test-vl-6">
                                            <div class="bs-stepper-circle"><i class='bx  bx-badge-check fs-4'></i>
                                            </div>
                                            <div>
                                                <h5 class="mb-0 steper-title">Final Submission</h5>
                                                <p class="mb-0 steper-sub-title">Submit your application</p>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- help -->
                                <div class="bs-stepper-header">
                                    <div class="help " style="margin-top: 45px;">
                                        <div class="bs-stepper text-primary"><i class='bx  bx-info-circle fs-3 '></i>
                                        </div>
                                        <h5>Having Trouble?</h5>
                                        <p class="text-muted">We're here to help—feel free to reach out<br> to our
                                            support team for quick assistance anytime.</p>
                                        <button type="button"
                                            class="btn btn-primary  d-flex f-cloumn justify-content-center align-items-center fs-6 b"
                                            style="text-decoration:none; color:white; box-shadow: 0 0.5rem 1rem rgba(13, 110, 253, 0.3); border-radius:30px;"><a
                                                href="https://www.imoneypay.in/contact-us"
                                                style="text-decoration: none; color: white;" target="_blank"
                                                class="d-flex f-cloumn justify-content-center">Get in Touch </a>
                                            <i class='bx  bx-paper-plane fs-4 text-light ms-1'></i>
                                        </button>
                                    </div>
                                </div>
                            </div>
                            <div class="position-relative autth-img-cover-login main-box "
                                style="width: 100% ; height:100%;">

                                <!-- welcome -->
                                <!-- welcome screen page  -->
                                <?php include('./onborading_sections/welcome.php') ?>


                                <div class="bs-stepper-content px-5 py-5 main-box"
                                    style="height: 750px; overflow-y: scroll !important; ">
                                    <!-- business details -->
                                    <div id="test-vl-1" class="bs-stepper-pane fade blr p-5 boxinside"
                                        style="border-radius:6px" role="tabpanel" aria-labelledby="stepper3trigger1">
                                        <h2 class="fs-2 " style="color:rgb(7, 104, 231)">Set Up Your Business Profile
                                        </h2>
                                        <div class="secdesc" style="margin-right: 300px;">
                                            <p class="mb-4 text-muted ">Please fill in your business information to help
                                                us verify your identity and activate features like vendor payouts,
                                                salary disbursements, and invoice management & so more.</p>
                                        </div>
                                        <hr class="my-4">

                                        <div class="row g-3 ">

                                            <div class="col-md-6">
                                                <label class="form-label">Type of Entity</label>

                                                <select class="form-select" name="entity"
                                                    onblur="setPreviewValue(this, 'entityvalue')">

                                                    <option disabled <?= empty($appData['entity']) ? 'selected' : '' ?>>
                                                        --Select--</option>

                                                    <option value="Proprietorship"
                                                        <?= ($appData['entity'] == "Proprietorship") ? 'selected' : '' ?>>
                                                        Proprietorship
                                                    </option>

                                                    <option value="Partnership" <?= ($appData['entity'] == "Partnership") ? 'selected' : '' ?>>
                                                        Partnership
                                                    </option>

                                                    <option value="Pvt. Ltd." <?= ($appData['entity'] == "Pvt. Ltd.") ? 'selected' : '' ?>>
                                                        Pvt. Ltd.
                                                    </option>

                                                    <option value="LLP" <?= ($appData['entity'] == "LLP") ? 'selected' : '' ?>>
                                                        LLP
                                                    </option>

                                                    <option value="Public Ltd." <?= ($appData['entity'] == "Public Ltd.") ? 'selected' : '' ?>>
                                                        Public Ltd.
                                                    </option>

                                                </select>
                                            </div>
                                            <div class="col-md-6">
                                                <label for="gstin" class="form-label">GSTIN</label>
                                                <input type="text" class="form-control" id="gstin" name="gstin"
                                                    onblur="setPreviewValue(this, 'gstinvalue')"
                                                    value="<?= $appData['gstin'] ?>">
                                                <div id="gstin-error" class="text-danger mt-1 d-none">❌ Enter a valid
                                                    15-character GSTIN</div>
                                                <div class=" d-none" id="gstin-info">
                                                    <label class="form-label">Company Info</label>
                                                    <div class="p-2 border rounded bg-light">
                                                        <p class="mb-1"><strong>Company Name:</strong> <span
                                                                id="companyName">—</span></p>
                                                        <p class="mb-0"><strong>Status:</strong> <span
                                                                id="gstinStatus">—</span></p>
                                                    </div>
                                                </div>
                                            </div>

                                            <div class="col-md-6 d-none" id="gstin-info">
                                                <label class="form-label">Company Info</label>
                                                <div class="p-2 border rounded bg-light">
                                                    <p class="mb-1"><strong>Company Name:</strong> <span
                                                            id="companyName">—</span></p>
                                                    <p class="mb-0"><strong>Status:</strong> <span
                                                            id="gstinStatus">—</span></p>
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label">Date of Incorporation</label>
                                                <input type="date" class="form-control" name="doi"
                                                    placeholder="Enter Date in DD/MM/YYYY format"
                                                    onblur="setPreviewValue(this, 'doivalue')"
                                                    value="<?= $appData['doi'] ?>"><br>
                                                <small class="text-muted">Enter date in DD/MM/YYYY format</small>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label">Nature of Business</label>
                                                <input type="text" class="form-control" name="nob"
                                                    onblur="setPreviewValue(this, 'nobvalue')"
                                                    value="<?= $appData['nob'] ?>">
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label">Business Category</label>
                                                <input type="text" class="form-control" name="businesscategory"
                                                    onblur="setPreviewValue(this, 'businesscategoryvalue')"
                                                    value="<?= $appData['businesscategory'] ?>">
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label">Business Sub-Category</label>
                                                <input type="text" class="form-control" name="businesssubcategory"
                                                    onblur="setPreviewValue(this, 'businesssubcategoryvalue')"
                                                    value="<?= $appData['businesssubcategory'] ?>">
                                            </div>
                                            <!-- <div class="col-md-6">
                                            <label class="form-label">GSTIN</label>
                                            <input type="text" class="form-control" name="gstin">
                                        </div> -->
                                            <div class="col-md-6">
                                                <label class="form-label">Business Name</label>
                                                <input type="text" value="<?= $appData['businessname'] ?>"
                                                    class="form-control" name="businessname" id="nob"
                                                    onblur="setPreviewValue(this, 'businessnamevalue')"
                                                    value="<?= $appData['businessname'] ?>">
                                            </div>

                                            <div class="col-md-6">
                                                <label class="form-label">Business PAN Number</label>
                                                <input type="text" class="form-control " name="pan" id="businesspan"
                                                    onblur="validatePAN(this, 'error-businesspan','businesspanvalue')"
                                                    placeholder="ABCDE1234F" value="<?= $appData['pan'] ?>">
                                                <div class="text-danger mt-1 d-none" id="error-businesspan">Invalid PAN
                                                    format (e.g., AAAAA9999A)</div>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label">Registered Business Address</label>
                                                <input type="text" class="form-control" name="registeredbsuiness"
                                                    onblur="setPreviewValue(this, 'registeredbsuinessvalue')"
                                                    value="<?= $appData['registeredbsuiness'] ?>">
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label">Operating Address</label>
                                                <input type="text" class="form-control" name="operatingaddress"
                                                    onblur="setPreviewValue(this, 'operatingaddressvalue')"
                                                    value="<?= $appData['operatingaddress'] ?>">
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label">Website URL</label>
                                                <input type="text" class="form-control" name="url"
                                                    onblur="setPreviewValue(this, 'urlvalue')"
                                                    value="<?= $appData['url'] ?>">
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label">Application Name</label>
                                                <input type="text" class="form-control" name="applicantname"
                                                    onblur="setPreviewValue(this, 'applicantnamevalue')"
                                                    value="<?= $appData['applicantname'] ?>">
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label">Business Contact Number</label>
                                                <input type="text" class="form-control" name="businessnumber"
                                                    id="businessnumber"
                                                    onblur="validatePhone(this, 'businessnumber-error', 'businessnumbervalue')"
                                                    placeholder="9876543210" value="<?= $appData['businessnumber'] ?>">
                                                <div id="businessnumber-error" class="text-danger small d-none">❌ Enter
                                                    valid 10-digit mobile number</div>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label">Alternate Contact Number</label>
                                                <input type="text" class="form-control" name="alternnumber"
                                                    id="alternnumber"
                                                    onblur="validatePhone(this, 'alternnumber-error', 'alternnumbervalue')"
                                                    placeholder="9876543210" value="<?= $appData['alternnumber'] ?>">
                                                <div id="alternnumber-error" class="text-danger small d-none">❌ Enter
                                                    valid 10-digit mobile number</div>
                                            </div>

                                            <div class="col-md-6">
                                                <label for="supportemail" class="form-label">Support Email ID</label>
                                                <input type="email" class="form-control" id="supportemail"
                                                    name="supportemail"
                                                    onblur="validateEmail(this, 'supportemail-error', 'supportemailvalue')"
                                                    placeholder="name@example.com"
                                                    value="<?= $appData['supportemail'] ?>">
                                                <div id="supportemail-error" class="text-danger mt-1 d-none">
                                                    ❌ Please enter a valid email address
                                                </div>
                                            </div>



                                            <!-- error box -->
                                            <div id="formErrors" class="error-box"></div>

                                            <div class="col-12">
                                                <button type="button"
                                                    style="box-shadow: 0 0.5rem 1rem rgba(13, 110, 253, 0.3);"
                                                    class="btn btn-primary"
                                                    onclick="confirmSaveBusiness()">Next</button>
                                            </div>
                                        </div>



                                    </div>
                                    <!-- authorization details -->
                                    <div id="test-vl-2" class="bs-stepper-pane fade blr p-5 boxinside"
                                        style="border-radius:6px" role="tabpanel" aria-labelledby="stepper3trigger2">

                                        <h2 class=" fs-2 " style="color:rgb(7, 104, 231)">Authorized Signatory Details
                                        </h2>
                                        <div class="secdesc" style="margin-right: 300px;">
                                            <p class="mb-4 text-muted ">Please provide the details of the person
                                                authorized to sign documents and make decisions on behalf of the
                                                business. This is required for verification and legal compliance.</p>
                                        </div>
                                        <hr class="my-4">

                                        <h6 class="mt-2 text-primary">Authorized Director 1</h6><br>
                                        <div class="row g-3">
                                            <div class="col-md-6">
                                                <label class="form-label">Full Name</label>
                                                <input type="text" class="form-control" name="fullname"
                                                    onblur="setPreviewValue(this, 'fullnamevalue')"
                                                    value="<?= $appData['fullname'] ?>">
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label">Designation</label>
                                                <input type="text" class="form-control" name="designation"
                                                    onblur="setPreviewValue(this, 'designationvalue')"
                                                    value="<?= $appData['designation'] ?>">
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label">Mobile Number</label>
                                                <input type="text" class="form-control" name="number" id="number"
                                                    onblur="validatePhone(this, 'number-error', 'numbervalue')"
                                                    placeholder="9876543210" value="<?= $appData['number'] ?>">
                                                <div id="number-error" class="text-danger small d-none">❌ Enter valid
                                                    10-digit mobile number</div>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label">Email ID</label>
                                                <input type="email" class="form-control" id="personalemail"
                                                    name="personalemail"
                                                    onblur="validateEmail(this, 'personalemail-error', 'personalemailvalue')"
                                                    placeholder="name@example.com"
                                                    value="<?= $appData['personalemail'] ?>">
                                                <div id="personalemail-error" class="text-danger mt-1 d-none">
                                                    ❌ Please enter a valid email address
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label">Aadhaar Number</label>
                                                <input type="text" class="form-control" name="aadhaarnumber"
                                                    id="aadhaarnumber" placeholder="Enter 12-digit Aadhaar number"
                                                    maxlength="12"
                                                    onblur="validateAadhaar(this, 'aadhaarnumber-error', 'aadhaarnumbervalue')"
                                                    value="<?= $appData['aadhaarnumber'] ?>">
                                                <div id="aadhaarnumber-error" class="text-danger d-none">Please enter a
                                                    valid 12-digit Aadhaar number.</div>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label">PAN Number</label>
                                                <input type="text" class="form-control" name="pannumber" id="pannumber"
                                                    onblur="validatePAN(this, 'error-pannumber','pannumbervalue')"
                                                    placeholder="ABCDE1234F" value="<?= $appData['pannumber'] ?>">
                                                <div class="text-danger mt-1 d-none" id="error-pannumber">Invalid PAN
                                                    format (e.g., AAAAA9999A)</div>
                                            </div>


                                            <h6 class="mt-4 text-primary">Authorized Director 2 (If any)</h6><br>

                                            <div class="col-md-6">
                                                <label class="form-label">Full Name</label>
                                                <input type="text" class="form-control" name="fullnameadn"
                                                    onblur="setPreviewValue(this, 'fullnameadnvalue')"
                                                    value="<?= $appData['fullnameadn'] ?>">
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label">Designation</label>
                                                <input type="text" class="form-control" name="designationadn"
                                                    onblur="setPreviewValue(this, 'designationadnvalue')"
                                                    value="<?= $appData['designationadn'] ?>">
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label">Mobile Number</label>
                                                <input type="text" class="form-control" name="numberadn" id="numberadn"
                                                    onblur="validatePhone(this, 'numberadn-error', 'numberadnvalue')"
                                                    placeholder="9876543210" value="<?= $appData['numberadn'] ?>">
                                                <div id="numberadn-error" class="text-danger small d-none">❌ Enter valid
                                                    10-digit mobile number</div>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label">Email ID</label>
                                                <input type="email" class="form-control" id="personalemailadn"
                                                    name="personalemailadn"
                                                    onblur="validateEmail(this, 'personalemailadn-error', 'personalemailadnvalue')"
                                                    placeholder="name@example.com"
                                                    value="<?= $appData['personalemailadn'] ?>">
                                                <div id="personalemailadn-error" class="text-danger mt-1 d-none">
                                                    ❌ Please enter a valid email address
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label">Aadhaar Number</label>
                                                <input type="text" class="form-control" name="aadhaarnumberadn"
                                                    id="aadhaarnumberadn" placeholder="Enter 12-digit Aadhaar number"
                                                    maxlength="12"
                                                    onblur="validateAadhaar(this, 'aadhaarnumberadn-error', 'aadhaarnumberadnvalue')"
                                                    value="<?= $appData['aadhaarnumberadn'] ?>">
                                                <div id="aadhaarnumberadn-error" class="text-danger d-none">Please enter
                                                    a valid 12-digit Aadhaar number.</div>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label">PAN Number</label>
                                                <input type="text" class="form-control" name="pannumberadn"
                                                    id="pannumberadn"
                                                    onblur="validatePAN(this, 'error-pannumberadn','pannumberadnvalue')"
                                                    placeholder="ABCDE1234F" value="<?= $appData['pannumberadn'] ?>">
                                                <div class="text-danger mt-1 d-none" id="error-pannumberadn">Invalid PAN
                                                    format (e.g., AAAAA9999A)</div>
                                            </div>

                                            <!-- error box -->
                                            <div id="formErrors2" class="error-box"></div>


                                            <div class="d-flex gap-3">
                                                <button type="button" class="btn btn-outline-secondary px-4"
                                                    onclick="stepper3.previous()">Previous</button>
                                                <button type="button"
                                                    style="box-shadow: 0 0.5rem 1rem rgba(13, 110, 253, 0.3);"
                                                    class="btn btn-primary"
                                                    onclick="confirmSaveSignatory()">Next</button>
                                            </div>
                                        </div>




                                    </div>
                                    <!-- Bank Account details -->
                                    <div id="test-vl-3" class="bs-stepper-pane fade blr p-5 boxinside"
                                        style="border-radius:6px" role="tabpanel" aria-labelledby="stepper3trigger3">

                                        <h2 class=" fs-2 " style="color:rgb(7, 104, 231)">Bank Account Details</h2>
                                        <div class="secdesc" style="margin-right: 300px;">
                                            <p class="mb-4 text-muted ">Provide your complete bank details—including
                                                account number, IFSC, and branch info—to ensure smooth payouts, secure
                                                transactions, and successful verification.</p>
                                        </div>
                                        <hr class="my-4">

                                        <div class="row g-3">
                                            <div class="col-md-6">
                                                <label class="form-label">Account Holder Name</label>
                                                <input type="text" class="form-control" name="accountname"
                                                    onblur="setPreviewValue(this, 'accountnamevalue')"
                                                    placeholder="Amit John" value="<?= $appData['accountname'] ?>">
                                            </div>
                                            <!-- ifsc code -->
                                            <div class="col-md-6">
                                                <label class="form-label">IFSC Code</label>
                                                <input type="text" class="form-control" name="ifsccode" id="ifsccode"
                                                    placeholder="Enter IFSC Code"
                                                    onblur="setPreviewValue(this, 'ifsccodevalue')"
                                                    value="<?= $appData['ifsccode'] ?>">
                                                <p class="text-danger" id="ifscerror"></p>
                                                <p class="text-success" id="ifscsuccess"></p>

                                            </div>

                                            <div class="col-md-6">
                                                <label class="form-label">Bank Name</label>
                                                <input type="text" class="form-control" name="bankname" id="bankname"
                                                    onblur="setPreviewValue(this, 'banknamevalue')"
                                                    placeholder="ABC Bank" value="<?= $appData['bankname'] ?>">
                                                <p id="rzrbankname"></p>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label">Branch Name</label>
                                                <input type="text" class="form-control" name="branchname"
                                                    id="branchname" onblur="setPreviewValue(this, 'branchnamevalue')"
                                                    value="<?= $appData['branchname'] ?>">
                                                <p id="rzrbranchname"></p>

                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label">Account Number</label>
                                                <input type="text" class="form-control" id="accountnumber"
                                                    name="accountnumber"
                                                    onblur="setPreviewValue(this, 'accountnumbervalue')"
                                                    placeholder="2300 0000 0049" value="<?= $appData['accountname'] ?>">

                                            </div>

                                            <!-- saving account -->
                                            <div class="col-md-6">
                                                <label class="form-label">Account Type</label>

                                                <select class="form-select" name="accounttype"
                                                    onblur="setPreviewValue(this, 'accounttypevalue')">

                                                    <option disabled <?= empty($appData['accounttype']) ? 'selected' : '' ?>>
                                                        --Select--
                                                    </option>

                                                    <option value="Saving Account" <?= ($appData['accounttype'] ?? '') == 'Saving Account' ? 'selected' : '' ?>>
                                                        Saving Account
                                                    </option>

                                                    <option value="Current Account" <?= ($appData['accounttype'] ?? '') == 'Current Account' ? 'selected' : '' ?>>
                                                        Current Account
                                                    </option>

                                                </select>

                                            </div>
                                            <!-- //////////// -->

                                            <div class="col-md-6">
                                                <label class="form-label">Cancelled Cheque</label>
                                                <div class="input-group mb-3 mb-3">
                                                    <input type="file" class="form-control" id="inputGroupFile017"
                                                        onchange="validateFile(this, 'ChequeMsg','cancelledchequefile')"
                                                        accept=".pdf,.jpeg,.jpg,.png,.webp" name="cancelledchequefile"
                                                        value="<?= $docData['cancelledchequefile'] ?>">
                                                    <label class="input-group-text"
                                                        for="inputGroupFile017">Upload</label>
                                                </div>
                                                <span id="ChequeMsg"></span>
                                            </div>

                                            <div class="col-md-6"></div>

                                            <div class="col-md-6">
                                                <div class="cancelledchequefile"></div>
                                                <div class="col-md-6">

                                                    <div
                                                        style="width:120px;height:90px;border:1px solid #ddd;border-radius:8px;overflow:hidden;">

                                                        <img src="<?= !empty($docData['cancelledchequefile']) ? $docData['cancelledchequefile'] : '' ?>"
                                                            style="width:100%;height:100%;object-fit:cover;">

                                                    </div>

                                                </div>
                                            </div>

                                            <!-- error box -->
                                            <div id="formErrors3" class="error-box"></div>

                                            <div class="d-flex gap-3">
                                                <button type="button" class="btn btn-outline-secondary px-4"
                                                    onclick="stepper3.previous()">Previous</button>
                                                <button type="button"
                                                    style="box-shadow: 0 0.5rem 1rem rgba(13, 110, 253, 0.3);"
                                                    class="btn btn-primary" onclick="confirmSaveBank()">Next</button>
                                            </div>
                                        </div>

                                    </div>
                                    <!-- document submission -->
                                    <div id="test-vl-4" class="bs-stepper-pane fade blr p-5  boxinside" role="tabpanel"
                                        style="border-radius:6px" aria-labelledby="stepper3trigger4">

                                        <h2 class=" secdesc fs-2 " style="color:rgb(7, 104, 231)">Submit Required
                                            Documents</h2>
                                        <div class="secdesc" style="margin-right: 300px;">
                                            <p class="mb-4 text-muted ">Submit valid business and identity documents to
                                                proceed. We keep your data safe and use it only for verification
                                                purposes.</p>
                                        </div>
                                        <hr class="my-4">
                                        <h6 class="mt-4 text-primary">Personal identity (Authorized Director 1)</h6>
                                        <!-- Authorized Document 1 -->

                                        <div class="row g-3">
                                            <!-- 1 -->
                                            <div class="col-12 col-lg-6 mb-3">
                                                <label class="form-label fw-semibold">1. Aadhaar Card :</label>
                                                <div class="input-group mb-3">
                                                    <input type="file"
                                                        onchange="validateFile(this, 'AadhaarMsg','aadhaarpreview')"
                                                        class="form-control" id="inputGroupFile01"
                                                        accept=".pdf,.jpeg,.jpg,.png,.webp" name="aadhaarfile">
                                                    <label class="input-group-text"
                                                        for="inputGroupFile01">Upload</label>

                                                </div>
                                                <span id="AadhaarMsg"></span>

                                            </div>
                                            <!-- 2 -->
                                            <div class="col-12 col-lg-6 mb-3">
                                                <label class="form-label fw-semibold">2. Pan Card :</label>
                                                <div class="input-group mb-3">
                                                    <input type="file" class="form-control" id="inputGroupFile02"
                                                        onchange="validateFile(this, 'PanMsg','panpreview')"
                                                        accept=".pdf,.jpeg,.jpg,.png,.webp" name="personalpanfile">
                                                    <label class="input-group-text"
                                                        for="inputGroupFile02">Upload</label>
                                                </div>
                                                <span id="PanMsg"></span>
                                            </div>

                                            <!-- 3 -->
                                            <div class="col-12 col-lg-6 mb-3">

                                                <label class="form-label fw-semibold">3. Address :</label>
                                                <div class="input-group mb-3">
                                                    <input type="file" class="form-control" id="inputGroupFile04"
                                                        onchange="validateFile(this, 'AddressMsg','addressfilepreview')"
                                                        accept=".pdf,.jpeg,.jpg,.png,.webp" name="addressfile">
                                                    <label class="input-group-text"
                                                        for="inputGroupFile04">Upload</label>
                                                </div>
                                                <p class="" style="color:red">(Aadhaar Card/ Electricity Bill /
                                                    Telephonic Bill / Proof of gas connection / Water Bill/ Voter ID
                                                    Card) Not older than 3 months </p>
                                                <span id="AddressMsg"></span>
                                            </div>

                                            <div class="row g-3 " style="margin-top: -10px;">
                                                <!-- signatory 1 photo -->
                                                <!-- 4 -->
                                                <div class="col-12 col-lg-6 mb-3">
                                                    <label class="form-label fw-semibold">4. Upload Your Photo</label>

                                                    <div class="input-group mb-3">
                                                        <input type="file" class="form-control" id="inputGroupFile0111"
                                                            onchange="validateFile(this, 'PhotoMsg','photographpreview')"
                                                            accept=".jpeg,.jpg,.png,.webp" name="photograph">
                                                        <label class="input-group-text"
                                                            for="inputGroupFile0111">Upload</label>
                                                    </div>
                                                    <span id="PhotoMsg"></span>

                                                </div>
                                                <!-- signatory 1 sign -->
                                                <!-- 5 -->
                                                <div class="col-12 col-lg-6 mb-3">
                                                    <label class="form-label fw-semibold">5. Upload Your
                                                        Signature</label>

                                                    <div class="input-group mb-3">
                                                        <input type="file" class="form-control" id="inputGroupFile0112"
                                                            onchange="validateFile(this, 'signatorysignMsg','signatorysignfilepreview')"
                                                            accept=".jpeg,.jpg,.png,.webp" name="signatorysignfile">
                                                        <label class="input-group-text"
                                                            for="inputGroupFile0112">Upload</label>
                                                    </div>
                                                    <span id="signatorysignMsg"></span>

                                                </div>

                                            </div>

                                            <!-- Authorized Document 2 -->
                                            <h6 class="mt-4 mb-2 text-primary">Personal Identity (Authorized Director 2)
                                            </h6>

                                            <!-- 1 -->
                                            <div class="col-12 col-lg-6 mb-3">
                                                <label class="form-label fw-semibold">1. Aadhaar Card :</label>
                                                <div class="input-group mb-3">
                                                    <input type="file"
                                                        onchange="validateFile(this, 'AadhaaradnMsg','aadhaaradnfilepreview')"
                                                        class="form-control" id="inputGroupFile0113"
                                                        accept=".pdf,.jpeg,.jpg,.png,.webp" name="aadhaaradnfile">
                                                    <label class="input-group-text"
                                                        for="inputGroupFile0113">Upload</label>

                                                </div>
                                                <span id="AadhaaradnMsg"></span>

                                            </div>
                                            <!-- 2 -->
                                            <div class="col-12 col-lg-6 mb-3">
                                                <label class="form-label fw-semibold">2. Pan Card :</label>
                                                <div class="input-group mb-3">
                                                    <input type="file" class="form-control" id="inputGroupFile0114"
                                                        onchange="validateFile(this, 'PanadnMsg','personalpanadnfilepreview')"
                                                        accept=".pdf,.jpeg,.jpg,.png,.webp" name="personalpanadnfile">
                                                    <label class="input-group-text"
                                                        for="inputGroupFile0114">Upload</label>
                                                </div>
                                                <span id="PanadnMsg"></span>
                                            </div>

                                            <!-- 3 -->
                                            <div class="col-12 col-lg-6 mb-3">

                                                <label class="form-label fw-semibold">3. Address :</label>
                                                <div class="input-group mb-3">
                                                    <input type="file" class="form-control" id="inputGroupFile0115"
                                                        onchange="validateFile(this, 'AddressadnMsg','addressadnfilepreview')"
                                                        accept=".pdf,.jpeg,.jpg,.png,.webp" name="addressadnfile">
                                                    <label class="input-group-text"
                                                        for="inputGroupFile0115">Upload</label>
                                                </div>
                                                <p class="" style="color:red">(Aadhaar Card/ Electricity Bill /
                                                    Telephonic Bill / Proof of gas connection / Water Bill/ Voter ID
                                                    Card) Not older than 3 months </p>
                                                <span id="AddressadnMsg"></span>
                                            </div>

                                            <div class="row g-3 " style="margin-top: -10px;">
                                                <!-- signatory 2 photo -->
                                                <!-- 4 -->
                                                <div class="col-12 col-lg-6 mb-3">
                                                    <label class="form-label fw-semibold">4. Upload Your Photo</label>

                                                    <div class="input-group mb-3">
                                                        <input type="file" class="form-control" id="inputGroupFile0116"
                                                            onchange="validateFile(this, 'signatoryphotoadnMsg','signatoryphotoadnfilepreview')"
                                                            accept=".jpeg,.jpg,.png,.webp" name="signatoryphotoadnfile">
                                                        <label class="input-group-text"
                                                            for="inputGroupFile0116">Upload</label>
                                                    </div>
                                                    <span id="signatoryphotoadnMsg"></span>

                                                </div>
                                                <!-- signatory 2 sign -->
                                                <!-- 5 -->
                                                <div class="col-12 col-lg-6 mb-3">
                                                    <label class="form-label fw-semibold">5. Upload Your
                                                        Signature</label>

                                                    <div class="input-group mb-3">
                                                        <input type="file" class="form-control" id="inputGroupFile0117"
                                                            onchange="validateFile(this, 'signatorysignadnMsg','signatorysignadnfilepreview')"
                                                            accept=".jpeg,.jpg,.png,.webp" name="signatorysignadnfile">
                                                        <label class="input-group-text"
                                                            for="inputGroupFile0117">Upload</label>
                                                    </div>
                                                    <span id="signatorysignadnMsg"></span>

                                                </div>

                                            </div>

                                            <h6 class="mt-4 mb-2 text-primary">Business identity</h6>
                                            <!-- 1 -->


                                            <div class="col-12 col-lg-6 mb-3">
                                                <label class="form-label fw-semibold ">5. Certificate of Incorporation
                                                    (COI) / Business Registration Certificate :</label>
                                                <div class="input-group mb-3">
                                                    <input type="file" class="form-control" id="inputGroupFile05"
                                                        onchange="validateFile(this, 'CoiMsg','coifilepreview')"
                                                        accept=".pdf,.jpeg,.jpg,.png,.webp" name="coifile">
                                                    <label class="input-group-text"
                                                        for="inputGroupFile05">Upload</label>
                                                </div>
                                                <span id="CoiMsg"></span>

                                            </div>
                                            <!-- 2 -->
                                            <div class="col-12 col-lg-6 mb-3">
                                                <label class="form-label fw-semibold">6. Memorandum of Association (MOA)
                                                    :</label>
                                                <div class="input-group mb-3">
                                                    <input type="file" class="form-control" id="inputGroupFile06"
                                                        onchange="validateFile(this, 'MoaMsg','moafilepreview')"
                                                        accept=".pdf,.jpeg,.jpg,.png,.webp" name="moafile">
                                                    <label class="input-group-text"
                                                        for="inputGroupFile06">Upload</label>
                                                </div>
                                                <span id="MoaMsg"></span>

                                            </div>
                                            <!-- 3 -->
                                            <div class="col-12 col-lg-6 mb-3">
                                                <label class="form-label fw-semibold">7. Articles of Association (AOA)
                                                    :</label>
                                                <div class="input-group mb-3">
                                                    <input type="file" class="form-control" id="inputGroupFile07"
                                                        onchange="validateFile(this, 'AoaMsg','aoafilepreview')"
                                                        accept=".pdf,.jpeg,.jpg,.png,.webp" name="aoafile">
                                                    <label class="input-group-text"
                                                        for="inputGroupFile07">Upload</label>
                                                </div>
                                                <span id="AoaMsg"></span>

                                            </div>
                                            <!-- 4 -->
                                            <div class="col-12 col-lg-6 mb-3">
                                                <label class="form-label fw-semibold">8. Board Resolution (BR) / Letter
                                                    of Authorization for Signatory :</label>
                                                <div class="input-group mb-3">
                                                    <input type="file" class="form-control" id="inputGroupFile08"
                                                        onchange="validateFile(this, 'BrMsg','brfilepreview')"
                                                        accept=".pdf,.jpeg,.jpg,.png,.webp" name="brfile">
                                                    <label class="input-group-text"
                                                        for="inputGroupFile08">Upload</label>
                                                </div>
                                                <span id="BrMsg"></span>

                                            </div>
                                            <!-- 5 -->
                                            <div class="col-12 col-lg-6 mb-3">
                                                <label class="form-label fw-semibold">9. UDYAM Registration Certificate
                                                    (If Available) :</label>
                                                <div class="input-group mb-3">
                                                    <input type="file" class="form-control" id="inputGroupFile09"
                                                        onchange="validateFile(this, 'UdyamMsg','udyamfilepreview')"
                                                        accept=".pdf,.jpeg,.jpg,.png,.webp" name="udyamfile">
                                                    <label class="input-group-text"
                                                        for="inputGroupFile09">Upload</label>
                                                </div>
                                                <span id="UdyamMsg"></span>

                                            </div>
                                            <!-- 6 -->
                                            <div class="col-12 col-lg-6 mb-3">
                                                <label class="form-label fw-semibold">10. GSTIN Certificate :</label>
                                                <div class="input-group mb-3">
                                                    <input type="file" class="form-control" id="inputGroupFile010"
                                                        onchange="validateFile(this, 'GstinMsg','gstinfilepreview')"
                                                        accept=".pdf,.jpeg,.jpg,.png,.webp" name="gstinfile">
                                                    <label class="input-group-text"
                                                        for="inputGroupFile010">Upload</label>
                                                </div>
                                                <span id="GstinMsg"></span>

                                            </div>
                                            <!-- 7 -->
                                            <div class="col-12 col-lg-6 mb-3">
                                                <label class="form-label fw-semibold">11. List of
                                                    Directors/Partners/Beneficial Ownership (BO) :</label>
                                                <div class="input-group mb-3">
                                                    <input type="file" class="form-control" id="inputGroupFile011"
                                                        onchange="validateFile(this, 'BoMsg','bofilepreview')"
                                                        accept=".pdf,.jpeg,.jpg,.png,.webp" name="bofile">
                                                    <label class="input-group-text"
                                                        for="inputGroupFile011">Upload</label>
                                                </div>
                                                <span id="BoMsg"></span>

                                            </div>
                                            <!-- 8 -->
                                            <div class="col-12 col-lg-6 mb-3">
                                                <label class="form-label fw-semibold">12. Rent Agreement / Lease
                                                    Agreement / Property Tax Receipt :</label>

                                                <div class="input-group mb-3 mb-3">
                                                    <input type="file" class="form-control" id="inputGroupFile012"
                                                        onchange="validateFile(this, 'RentMsg','rentfilepreview')"
                                                        accept=".pdf,.jpeg,.jpg,.png,.webp" name="rentfile">
                                                    <label class="input-group-text"
                                                        for="inputGroupFile012">Upload</label>
                                                </div>
                                                <p class="" style="color:red">(Mandatory if there is a change in address
                                                    of Principal Place Of Business )</p>
                                                <span id="RentMsg"></span>

                                            </div>
                                            <!-- 9 -->

                                            <!-- error box -->
                                            <div id="formErrors4" class="error-box"></div>



                                            <div class="col-12">
                                                <div class="d-flex gap-3">
                                                    <button type="button" class="btn btn-outline-secondary px-4"
                                                        onclick="stepper3.previous()">Previous</button>
                                                    <button type="button"
                                                        style="box-shadow: 0 0.5rem 1rem rgba(13, 110, 253, 0.3);"
                                                        class="btn btn-primary px-4"
                                                        onclick="confirmSaveDocuments()">Next</button>
                                                </div>
                                            </div>
                                        </div>




                                    </div>
                                    <!-- declarations -->
                                    <div id="test-vl-5" role="tabpanel" style="border-radius:6px"
                                        class="bs-stepper-pane  blr p-5 fade boxinside"
                                        aria-labelledby="stepper3trigger5">
                                        <h2 class="fs-2 " style="color:rgb(7, 104, 231)">Authorized Declarations &
                                            Consent</h2>
                                        <div class="secdesc" style="margin-right: 300px;">
                                            <p class="mb-4 text-muted ">Read the following declarations carefully. These
                                                include your consent to data usage, identity verification, and
                                                acceptance of platform terms and conditions.</p>
                                        </div>
                                        <hr class="my-4">
                                        <h6 class="mt-4 text-primary mb-3">Annexure A</h6>
                                        <div class="row g-3">
                                            <!-- 1 -->

                                            <div class="col-12 col-lg-6">
                                                <label class="form-label fw-semibold ">1. Total Volumes in amount and
                                                    number of users</label>
                                                <div class="d-flex gap-2 mt-1">
                                                    <div>
                                                        <p>a. Volumes in amount</p>
                                                        <input type="text" class="form-control mt-1" name="totalvolume"
                                                            onblur="setPreviewValue(this, 'totalvolumevalue')">
                                                    </div>
                                                    <div>
                                                        <p>b. Number of users</p>
                                                        <input type="text" class="form-control mt-1"
                                                            name="numberofusers"
                                                            onblur="setPreviewValue(this, 'numberofusersvalue')">
                                                    </div>
                                                </div>
                                                <p class="" style="color:red">(rough/ballpark numbers for reference)</p>
                                            </div>
                                            <!-- 2 -->

                                            <div class="col-12 col-lg-6">
                                                <label class="form-label fw-semibold ">2. Projections for the next six
                                                    months</label>
                                                <div class="d-flex gap-2 mt-1">
                                                    <div>
                                                        <p>a. Amount</p>
                                                        <input type="text" class="form-control mt-1"
                                                            name="sixmonthprojectionamount"
                                                            onblur="setPreviewValue(this, 'sixmonthprojectionamountvalue')">
                                                    </div>
                                                    <div>
                                                        <p>b. Number of Users</p>
                                                        <input type="text" class="form-control mt-1"
                                                            name="sixmonthprojectionuser"
                                                            onblur="setPreviewValue(this, 'sixmonthprojectionuservalue')">
                                                    </div>
                                                </div>
                                                <p class="" style="color:red">(rough/ballpark numbers for reference)</p>
                                            </div>

                                            <!-- 3 -->

                                            <div class="col-12 col-lg-6 mb-3">
                                                <label class="form-label fw-semibold">3. Number of transactions
                                                    /frequencies in a day</label>
                                                <input type="text" class="form-control"
                                                    placeholder="No. of transactions" name="numoftransactions"
                                                    onblur="setPreviewValue(this, 'numoftransactionsvalue')">
                                            </div>

                                            <!-- 4 -->

                                            <div class="col-12 col-lg-6 mb-3">
                                                <label class="form-label fw-semibold">4. Volume of total amount
                                                    disbursed /distributed in a day</label>
                                                <input type="text" class="form-control" placeholder="Amount"
                                                    name="disbursedamount"
                                                    onblur="setPreviewValue(this, 'disbursedamountvalue')">
                                            </div>

                                            <!-- 5 -->

                                            <div class="col-12 col-lg-6 mb-3">
                                                <label class="form-label fw-semibold ">5. Minimum and Maximum
                                                    transaction amount</label>
                                                <div class="d-flex gap-2 mt-1">
                                                    <div>
                                                        <p>a. Minimum Amount</p>
                                                        <input type="text" class="form-control mt-1"
                                                            name="mintransaction"
                                                            onblur="setPreviewValue(this, 'mintransactionvalue')">
                                                    </div>
                                                    <div>
                                                        <p>b. Maximum Amount</p>
                                                        <input type="text" class="form-control mt-1"
                                                            name="maxtransaction"
                                                            onblur="setPreviewValue(this, 'maxtransactionvalue')">
                                                    </div>
                                                </div>
                                                <p class="" style="color:red">(rough/ballpark numbers for reference)</p>
                                            </div>

                                            <!-- 6 -->

                                            <div class="col-12 col-lg-6">
                                                <label class="form-label fw-semibold">6. Threshold limit and/or daily
                                                    payout that can be fixed</label>
                                                <input type="text" class="form-control" placeholder=""
                                                    name="thresholdlimit"
                                                    onblur="setPreviewValue(this, 'thresholdlimitvalue')">
                                            </div>


                                            <h6 class="mt-4 text-primary ">Annexure B</h6>
                                            <!-- /////////////////////////////////// -->
                                            <div class="col-12 col-lg-12 mb-3">
                                                <div class="card shadow-sm" style="max-width: 500px;">
                                                    <div class="card-body">
                                                        <h5 class="card-title fw-bold">Download Your File</h5>
                                                        <p class="card-text text-muted mb-3">Click the button below to
                                                            preview and download the file.</p>

                                                        <!-- File Preview (PDF in iframe) -->
                                                        <div class="mb-3">
                                                            <iframe src="assets/pdf/ANNEXUREB.pdf" width="100%"
                                                                height="400px" style="border: 1px solid #ccc;"
                                                                title="File Preview"></iframe>
                                                        </div>

                                                        <!-- Download Button -->
                                                        <a href="/Onbording-Dashboard/assets/pdf/ANNEXUREB.pdf" download
                                                            class="btn btn-primary "
                                                            style="box-shadow: 0 0.5rem 1rem rgba(13, 110, 253, 0.3); border-radius:30px; font-size:15px;">
                                                            <i class="bx bx-download me-2"></i>Download File
                                                        </a>
                                                    </div>
                                                </div>
                                            </div>

                                            <!-- //////////////////////////////////////// -->

                                            <div class="col-12 col-lg-6 mb-3">
                                                <label class="form-label fw-semibold">7. Download the form, add your
                                                    signature and stamp, and upload it back here</label>

                                                <div class="input-group mb-3 mb-3">
                                                    <input type="file" class="form-control" id="inputGroupFile012"
                                                        onchange="validateFile(this, 'UploadtMsg','annexurebfilepreview')"
                                                        accept=".pdf,.jpeg,.jpg,.png,.webp" name="annexurebfile">
                                                    <label class="input-group-text"
                                                        for="inputGroupFile012">Upload</label>
                                                </div>
                                                <p class="text-secondary">Download the form, add your signature and
                                                    stamp, and upload it back here.</p>
                                                <span id="UploadtMsg"></span>

                                            </div>


                                            <div class="col-12">
                                                <div class="d-flex gap-3">
                                                    <button type="button" class="btn btn-outline-secondary px-4"
                                                        onclick="stepper3.previous()">Previous</button>
                                                    <button type="button"
                                                        style="box-shadow: 0 0.5rem 1rem rgba(13, 110, 253, 0.3);"
                                                        class="btn btn-primary px-4"
                                                        onclick="stepper3.next()">Next</button>
                                                </div>
                                            </div>


                                        </div>
                                    </div>
                                    <!-- submission form -->
                                    <div id="test-vl-6" role="tabpanel" style="border-radius:6px"
                                        class="bs-stepper-pane  blr p-5 fade boxinside"
                                        aria-labelledby="stepper3trigger6">

                                        <h2 class=" fs-2 " style="color:rgb(7, 104, 231)">Submit Your Application</h2>
                                        <div class="secdesc" style="margin-right: 300px;">
                                            <p class="secdesc mb-4 text-muted ">This is the final step. Ensure all
                                                fields are correctly filled and documents uploaded. After submission,
                                                you’ll receive a confirmation shortly.</p>
                                        </div>
                                        <hr class="my-4">



                                        <!-- pdf html template -->
                                        <?php include('./onborading_sections/pdfpreview.php') ?>
                                        <!-- bownload kyc form button -->
                                        <!-- <div id="downloadSection" class="d-flex justify-content-center align-items-center" style="flex-direction: column;">
                                            <p class="mb-2 mt-3"> File will be downloaded with your attached Documents * </p>
                                            <button type="button" class="btn text-center btn-primary mb-4" style="box-shadow: 0 0.5rem 1rem rgba(13, 110, 253, 0.3); border-radius:30px;" onclick="downloadKYC()">Download KYC PDF</button>
                                        </div> -->
                                        <!-- //////////////// -->


                                        <!--  -->
                                        <!-- declaration points -->
                                        <div class="row g-3 mt-4" id="declaration-point">
                                            <p class=" text-muted">
                                                Kindly confirm your acceptance of the terms outlined below before
                                                continuing.
                                            </p>
                                            <div class="form-check ">
                                                <input class="form-check-input" type="checkbox" value=""
                                                    id="termsCheckbox" onchange="updateIcon(this, 'check1')" required>
                                                <label class="form-check-label" for="termsCheckbox">
                                                    I/We confirm that the information provided is true and accurate.
                                                </label>
                                            </div>

                                            <div class="form-check ">
                                                <input class="form-check-input" type="checkbox" value=""
                                                    id="privacyCheckbox" onchange="updateIcon(this, 'check2')" required>
                                                <label class="form-check-label" for="privacyCheckbox">
                                                    I/We authorize iMoney to verify the submitted information and
                                                    documents.
                                                </label>
                                            </div>

                                            <!-- ////// -->

                                            <div class="form-check mb-3">
                                                <input class="form-check-input" type="checkbox" value=""
                                                    id="marketingCheckbox" onchange="updateIcon(this, 'check3')"
                                                    required>
                                                <label class="form-check-label" for="marketingCheckbox">
                                                    I/We agree to comply with all applicable RBI, AML, and KYC
                                                    guidelines.
                                                </label>
                                            </div>

                                            <!-- 3 -->

                                            <div class="col-12 col-lg-4 mb-3">
                                                <label class="form-label fw-semibold">Place :</label>
                                                <input type="text" class="form-control" placeholder="Enter your Place"
                                                    name="placevalue" onblur="setPreviewValue(this, 'placevalue')"
                                                    required>
                                            </div>

                                            <!-- box for error -->
                                            <div class="row">
                                                <div class="col-12 col-lg-12 mb-3">
                                                    <div id="errorBox"></div>
                                                </div>
                                            </div>
                                            <!-- ////////// -->




                                            <div class="col-12">
                                                <div class="d-flex gap-3">

                                                    <button type="button" class="btn btn-outline-secondary px-4"
                                                        onclick="stepper3.previous()">Previous</button>
                                                    <button type="submit" class="btn btn-success px-4"
                                                        style="box-shadow: 0 0.5rem 1rem rgba(13, 253, 137, 0.62);">Submit</button>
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

        <?php include 'template/footer.php' ?>

    </div>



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




    <script src="assets/js/app.js"></script>
    <script>
        new PerfectScrollbar(".app-container")
    </script>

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


    <script>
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
    </script>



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


            if (el.name == "ifsccode") {
                const ifsc = document.getElementById("ifsccode").value.trim().toUpperCase();
                console.log("clicked")



                if (!ifsc || ifsc.length < 4) {
                    alert("Please enter a valid IFSC code.");
                    return;
                }

                fetch("https://ifsc.razorpay.com/" + ifsc)
                    .then((response) => {
                        if (!response.ok) throw new Error("Invalid IFSC Code");
                        return response.json();
                    })
                    .then((data) => {
                        document.getElementById("ifscsuccess").textContent = "IFSC code is valid";
                        const bankdata = document.getElementById("bankname").value = data.BANK || "N/A";
                        const bankspan = document.getElementById("banknamevalue");
                        bankspan.textContent = bankdata;

                        const branchdata = document.getElementById("branchname").value = data.BRANCH || "N/A";
                        const branchspan = document.getElementById("branchnamevalue");
                        branchspan.textContent = branchdata;
                    })
                    .catch((error) => {
                        document.getElementById("ifscerror").textContent = "Please Enter valid IFSC Code";
                        document.getElementById("bankname").textContent = "--";
                        document.getElementById("branchname").textContent = "--";
                        alert("❌ Error: " + error.message);
                    });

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

    <!-- preventing form before submission -->
    <script>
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
    </script>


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
</script>
 -->

    <script src="./ajax/script.js"></script>


</body>

</html>