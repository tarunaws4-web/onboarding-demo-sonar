<?php
// session_start();

// Redirect if user is not logged in
// if (!isset($_SESSION['user']) || !is_array($_SESSION['user'])) {
//     header("Location: login.php");
//     exit();
// }

// Redirect if user is not admin

// Continue with registration logic below...
require_once '../db.php';
?>
<?php include 'header.php'; ?>

<?php

session_start();



// Generate 4-digit OTP
// $otp = rand(1000, 9999);

// // Store OTP in session
// $_SESSION['otp'] = $otp;

// echo $_SESSION['otp'];

// $_SESSION['username'] = $name;
unset($_SESSION['forgot_otp_data']);
unset($_SESSION['forgot_verified']);

unset($_SESSION['otp']);
unset($_SESSION['phone_otp']);
unset($_SESSION['otp_data']);

unset($_SESSION['forgot_otp_data']);
unset($_SESSION['forgot_verified']);

?>


<link rel="icon" href="../assets/images/imoenypayfav.jpg" type="image/png" />

<link rel="stylesheet" href="../style1.css">
<link rel="stylesheet" href="style1.css?v=r4dm5">


<style>
    .autth-img-cover-login {
        background-image: url('../assets/images/sales.jpg');
        background-size: cover;
        background-position: center center;
        background-repeat: no-repeat;
        width: 100%;
        height: 100%;
        /* or set a fixed height like 400px if needed */
    }

    .auth-cover-left::after {
    content: "";
    position: absolute;
    bottom: 0;
    left: 0;
    width: 100%;
    height: 60%; /* 🔥 adjust kar sakte ho */

    background: linear-gradient(
        to top,
        rgba(0, 0, 0, 0.85) 0%,
        rgba(0, 0, 0, 0.6) 40%,
        rgba(0, 0, 0, 0.2) 70%,
        rgba(0, 0, 0, 0) 100%
    );

    z-index: 1;
}

    .blr {
        background-color: rgba(254, 254, 254, 0.94) !important;
        backdrop-filter: blur(20px) !important;
        z-index: 2;

    }

    .blr1 {
        /* background-color: rgba(22, 22, 22, 0.5) !important; */
        /* backdrop-filter: blur(20px) !important; */
        color: white;
        z-index: 2;

    }



    @media screen and (max-width: 500px) {
        .login-title {
            font-size: 28px !important;
        }

        .blr {
            background-color: rgba(251, 251, 251, 0.98) !important;
            backdrop-filter: blur(0px) !important;

        }
    }

     @media screen and (max-width:700px) {
        .card-body {
            padding: 0px !important;
        }

        .p-sm-5{
            padding: 0px !important;
        }
        .step-container {
            padding: 30px !important;
        }
    }
    .rzz-title{
        font-size: 45px;
    }
</style>

<!--wrapper-->
<div class="wrapper autth-img-cover-login">
    <div class="section-authentication-cover">
        <div class="">
            <div class="row g-0">

                <div
                    class="col-12 col-xl-7 col-xxl-8 auth-cover-left align-items-center justify-content-center d-none d-xl-flex">

                    <div class="card shadow-none bg-transparent shadow-none rounded-0 mb-0 autth-img-cover-login ">

                        <div class="card-body d-flex p-3"
                            style="flex-direction:row;justify-content:between;align-items:end;">


                            <div class="blr1 p-4 rounded" style="width:560px;">

                                <br>
                                <img src="../assets/images/imoneypaylogo.png" style="height:28px;margin-right:10px;">

                                <div class="mt-3 d-flex align-items-center flex-cols">

                                    <div style="font-size:40px;font-weight:bold; color:white">
                                        <!-- Join <span style="color:green;font-weight:700;font-size:26px;">8
                                                Million+</span> -->
                                        Simplifying Payments for Modern Businesses
                                    </div>
                                </div>

                                <div class="mt-3 text-gray" style="font-size:14px;">
                                    <span>✔ 100+ Payment Methods</span>
                                    &nbsp;&nbsp;|&nbsp;&nbsp;
                                    <span>✔ Easy Integration</span>
                                    &nbsp;&nbsp;|&nbsp;&nbsp;
                                    <span>✔ Powerful Dashboard</span>
                                </div>

                            </div>

                        </div>
                    </div>
                </div>

                <div class="col-12 col-xl-5 col-xxl-4 auth-cover-right align-items-center justify-content-center blr">
                    <div class="step-container">



                        <div class="mb-3 text-left">
                            <img src="../assets/images/imoneypaylogo.png" width="110px" alt="" />
                        </div>
                        <div class="text-left mb-5">
                            <h5 class="">Forgot Password</h5>
                            <!-- <p class="mb-0">Please fill the below details to create your account</p> -->
                        </div>

                        <!-- STEP 1 EMAIL or Number -->
                        <div class="col-md-12 step-section active" id="step1">
                            <div class="mb-3">
                                <span class="back-btn d-none" onclick="goPrev(1)">
                                    ← Back
                                </span>
                            </div>
                            <h2 class="rzm-title mt-5">
                                Enter your email or number
                            </h2>

                            <div class="col-md-12 mb-3 ">

                                <label class="form-label mt-3">Email Address</label>
                                <input type="text" class="form-control" id="email"
                                    placeholder="jhon@example.com or 9876543210" autocomplete="off">
                                <div id="email-error" class="text-danger  mt-2 small d-none">
                                    Please enter a valid email address
                                </div>
                            </div>

                            <div class="">
                                <button type="button" class="btn btn-primary imz-button" id="sendEmailBtn"
                                    style="width:100%; box-shadow:0 0.5rem 1rem rgba(13,110,253,.25);"
                                    onclick="forgotEmailOtp()">
                                    Send code
                                </button>
                            </div>
                            <hr class="my-4">
                            <div class="col-12">
                                <div class="text-center">
                                    <p class="mb-0">Already have an account? <a href="merchant_login.php">Sign in
                                            here</a></p>
                                </div>
                            </div>
                        </div>

                        <!-- step 2 email otp -->
                        <div class="col-md-12 step-section " id="step2">
                            <div class="mb-3">
                                <span class="back-btn" onclick="goPrev(2)">← Back</span>
                            </div>

                            <h2 class="rzs-title">Verify Your Email Details</h2>
                            <label class="form-label mt-2">Enter OTP</label>
                            <div class="otp-wrapper">
                                <input type="text" inputmode="numeric"
    pattern="[0-9]*" maxlength="1" class="otp-input">
                                <input type="text" inputmode="numeric"
    pattern="[0-9]*" maxlength="1" class="otp-input">
                                <input type="text" inputmode="numeric"
    pattern="[0-9]*" maxlength="1" class="otp-input">
                                <input type="text" inputmode="numeric"
    pattern="[0-9]*" maxlength="1" class="otp-input">
                                <input type="text" inputmode="numeric"
    pattern="[0-9]*" maxlength="1" class="otp-input">
                                <input type="text" inputmode="numeric"
    pattern="[0-9]*" maxlength="1" class="otp-input">
                            </div>

                            <div class="mt-2">

                                <a href="javascript:void(0)" id="resendBtn" onclick="resendForgotOtp()">
                                    Resend OTP
                                </a>

                                <span id="otpTimer" class="text-muted small ms-2 d-none">
                                    Resend in 60s
                                </span>

                            </div>

                            <div id="otp-error" class="text-danger small mt-2 d-none"></div>

                            <hr class="my-4">
                            <button type="button" class="btn btn-primary imz-button mt-3" onclick="verifyforgotEmailOtp()">
                                Verify OTP
                            </button>
                        </div>


                        <!-- STEP 5 PASSWORD -->
                        <div class="col-md-12 step-section" id="step3">
                            <div class="mb-4">
                                <span class="back-btn" onclick="goPrev(2)">← Back</span>
                            </div>

                            <label for="inputChoosePassword" class="form-label">Password</label>
                            <div class="input-group" id="show_hide_password">
                                <input type="password" class="form-control border-end-0" name="password" id="password"
                                    placeholder="Enter Password" required autocomplete="off">
                                <a href="javascript:;" class="input-group-text bg-transparent"><i
                                        class='bx bx-hide'></i></a>
                            </div>
                            <!-- Password Strength Meter -->
                            <div class="mt-2">
                                <div class="progress" style="height:5px;">
                                    <div id="strengthBar" class="progress-bar" role="progressbar" style="width: 0%;">
                                    </div>
                                </div>
                                <small id="passwordHelp" class="form-text text-muted">Password must
                                    include:</small>
                                <ul class="mb-2" style="list-style: none; padding-left: 0;">
                                    <li id="length" class="text-muted"><i class="bx bx-arrow-in-up-right-circle"></i>✔️
                                        12 or more
                                        characters</li>
                                    <li id="uppercase" class="text-muted">✔️ At least one uppercase letter
                                    </li>
                                    <li id="numberRule" class="text-muted">✔️ At least one number</li>
                                    <li id="symbol" class="text-muted">✔️ At least one special character
                                    </li>
                                </ul>

                            </div>

                            <!-- confirm pass -->
                            <label for="inputChoosePassword" class="form-label">Confirm Password</label>
                            <div class="input-group" id="show_hide_password2">
                                <input type="password" class="form-control border-end-0" name="password"
                                    id="confirmPassword" placeholder="Enter Password" required autocomplete="off">
                                <a href="javascript:;" class="input-group-text bg-transparent"><i class='bx bx-hide'
                                        id="confirmeye"></i></a>
                            </div>

                            <!-- Password confirm -->
                            <div id="confirm-error" class="text-danger small mt-2 d-none"></div>

                            <hr class="my-4">

                            <!-- button -->
                            <div class="col-12 mt-3 mb-2">
                                <div class="d-grid ">
                                    <button type="button" id="submitBtn" class="btn btn-primary"
                                        onclick="updatepassword()">Create Account</button>
                                </div>
                            </div>

                            <!--  -->

                            <div id="password-error" class="text-danger small d-none"></div>
                            <div id="signup-error" class="text-danger small mt-2 d-none"></div>

                        </div>


                    </div>
                </div>

            </div>
            <!--end row-->
        </div>
    </div>
</div>




<script src="script.js?v=3d3ffmnmnbnf3d4"></script>

<!-- Search Filter Script -->
<script>
    document.getElementById('searchInput').addEventListener('keyup', function () {
        const filter = this.value.toUpperCase();
        const rows = document.querySelectorAll('tbody tr');

        rows.forEach(row => {
            const text = row.textContent || row.innerText;
            row.style.display = text.toUpperCase().includes(filter) ? '' : 'none';
        });
    });


	 document.addEventListener("DOMContentLoaded", function() {

            document.addEventListener("contextmenu", function(e) {
                e.preventDefault();
            });
            document.addEventListener("keydown", function(e) {

                if (e.key === "F12") {
                    e.preventDefault();
                }

                if (e.ctrlKey && e.shiftKey && e.key === "I") {
                    e.preventDefault();
                }

                if (e.ctrlKey && e.key === "u") {
                    e.preventDefault();
                }

                if (e.ctrlKey && e.shiftKey && e.key === "C") {
                    e.preventDefault();
                }

            });

        });
        
</script>


<script>
    document.addEventListener("DOMContentLoaded", function () {
        const togglePassword = document.querySelector("#show_hide_password a");
        const passwordInput = document.querySelector("#show_hide_password input");
        const icon = document.querySelector("#show_hide_password i");

        const togglePassword2 = document.querySelector("#show_hide_password2 a");
        const passwordInput2 = document.querySelector("#show_hide_password2 input");
        const icon2 = document.querySelector("#show_hide_password2 i");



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

        // for confirm eye

        togglePassword2.addEventListener("click", function (e) {
            e.preventDefault();
            if (passwordInput2.type === "password") {
                passwordInput2.type = "text";
                icon2.classList.remove("bx-hide");
                icon2.classList.add("bx-show");
            } else {
                passwordInput2.type = "password";
                icon2.classList.remove("bx-show");
                icon2.classList.add("bx-hide");
            }
        });


    });
</script>

<!-- phone validation -->

<script>
    function validatePhone(input, errorId, targetId) {
        const value = input.value.trim();
        const errorEl = document.getElementById(errorId);
        // const targetEl = document.getElementById(targetId);

        // Always update preview
        // if (targetEl) {
        //     targetEl.textContent = value || '—';
        // }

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

<!-- validate email -->

<script>
    function validateEmail(input, errorId, targetId) {
        const value = input.value.trim();
        const errorEl = document.getElementById(errorId);
        // const targetEl = document.getElementById(targetId);

        // ✅ Always update preview
        // if (targetEl) {
        //     targetEl.textContent = value || '—';
        // }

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



<!-- protect from submitting & password strength -->




<!-- //////// -->

