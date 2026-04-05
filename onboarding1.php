<?php include 'db.php';

exit;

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
        #customHeader .navbar {
            /* background-color: rgba(254, 254, 254, 0.67) !important; */
            /* backdrop-filter: blur(20px) !important; */
            padding: 0px;
        }

        .blr1 {
            background-color: rgba(254, 254, 254, 0.25) !important;
            backdrop-filter: blur(20px) !important;
            padding: 2px;
        }

        .main-box {
            position: relative;
            /* padding: 10px 0px; */
        }

        .boxinside {
            padding: 40px !important;
        }

        /* top scroll offset */
        .main-box::before {
            content: "";
            display: block;
            height: 40px;
        }

        #scrollBox {
            /* padding: 50px; */
            z-index: 100;
        }

        .main-box {
            display: flex;
            justify-content: center;
            align-items: flex-start;
            /* padding-top: 20px; */
        }

        .bs-stepper-content {
            width: 100%;
            max-width: 600px;
            /* max-height: 600px; */
            margin: auto;
            margin-top: 40px;
            /* background: rgba(255, 255, 255, 0.92); */
            /* backdrop-filter: blur(10px); */
            /* border-radius: 10px; */
            /* padding: 40px; */
            /* box-shadow: 0 10px 30px rgba(0, 0, 0, 0.08); */
        }

        .rz-title {
            font-size: 34px;
            font-weight: 600;
            color: #1a73e8;
            margin-bottom: 10px;
        }

        .secdesc {
            max-width: 420px;
            color: #6b7280;
            font-size: 15px;
            line-height: 1.6;
        }

        .form-control,
        .form-select {
            height: 46px;
            border-radius: 8px;
            border: 1px solid #e5e7eb;
        }

        .form-control:focus {
            border-color: #1a73e8;
            box-shadow: 0 0 0 2px rgba(26, 115, 232, 0.1);
        }

        .autth-img-cover-login {
            background-image: url('./assets/images/parrot-back.jpg');
            /* background-size: cover; */
            background-position: center center;
            /* background-repeat: no-repeat;
      */
            /* background-image: none !important; */
            /* background-color: white !important; */
            width: 100%;
            height: 100%;
            /* or set a fixed height like 400px if needed */
            z-index: 100;

        }

        .blur-bg {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            /* background: rgba(255, 255, 255, 0.6); */
            /* backdrop-filter: blur(5px); */
            /* -webkit-backdrop-filter: blur(8px); */
            z-index: 0;
        }

        .blur-bg1 {
            width: 100%;
            height: 100%;
            background-color: red;
            position: absolute;
            top: 0px;
            left: 0px;
            z-index: 0;
        }

        .verify-container {
            /* max-width: 520px; */
            /* margin-top: 40px; */
        }

        .verify-title {
            font-size: 38px;
            font-weight: 400;
            color: #1f2937;
        }

        .verify-desc {
            color: #6b7280;
            font-size: 15px;
            margin-top: 10px;
            margin-bottom: 20px;
            max-width: 420px;
        }

        .verify-divider {
            height: 1px;
            background: #999898;
            margin-bottom: 25px;
        }

        .form-control {
            height: 48px;
            border-radius: 8px;
            background: #eef2f7;
            border: 1px solid #d1d5db;
        }

        .btn-continue {
            height: 48px;
            border-radius: 8px;
            background: linear-gradient(90deg, #4c6fff, #2e55ff);
            border: none;
            font-weight: 500;
            margin-top: 180px;
            margin-bottom: 40px;
        }
        #main-box{
            
        }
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
                                <?php include 'onbording_steps.php' ?>

                                <!-- user_profile -->

                                <div class="bs-stepper-header">
                                    <div class="help " style="margin-top: 45px;">
                                        <?php include 'user_profile.php' ?>
                                    </div>
                                </div>

                            </div>
                            <div class="position-relative  main-box"
                                style="width: 100%; height:100%;" id="main-box">
                                <!-- welcome -->
                                <!-- welcome screen page  -->



                                <div class="bs-stepper-content main-box position-relative" id="scrollBox"
                                    style="height:750px; overflow-y:auto;">
                                    <!-- business details -->


                                    <?php include 'onboarding_form.php' ?>
                                </div>

                                <div class="blur-bg"></div>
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