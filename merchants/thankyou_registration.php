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

// if (!isset($_SESSION['username']) || empty($_SESSION['username'])) {

//     header("Location: merchant_login.php");
//     exit;

// }


/* CLEAN SESSION */
unset($_SESSION['email_verified']);
unset($_SESSION['phone_verified']);
unset($_SESSION['verified_email']);
unset($_SESSION['phone_for']);

unset($_SESSION['otp']);
unset($_SESSION['phone_otp']);
unset($_SESSION['otp_data']);

unset($_SESSION['forgot_otp_data']);
unset($_SESSION['forgot_verified']);


$name = $_SESSION['username'] ?? 'User';




// Generate 4-digit OTP
// $otp = rand(1000, 9999);

// // Store OTP in session
// $_SESSION['otp'] = $otp;

// echo $_SESSION['otp'];


?>


<link rel="icon" href="../assets/images/imoenypayfav.jpg" type="image/png" />


<style>
    .autth-img-cover-login {
        background-image: url('../assets/images/thankyou3.jpg');
        background-size: cover;
        background-position: center center;
        background-repeat: no-repeat;
        width: 100%;
        height: 100%;
        /* or set a fixed height like 400px if needed */
    }

    .blr {
        background-color: rgba(254, 254, 254, 0.94) !important;
        backdrop-filter: blur(20px) !important;

    }

    .blr1 {
        /* background-color: rgba(22, 22, 22, 0.5) !important; */
        /* backdrop-filter: blur(20px) !important; */
        color: white;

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
</style>

<link rel="stylesheet" href="../style1.css">
<link rel="stylesheet" href="style1.css?v=ddfegw">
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

                                    <div style="font-size:35px;font-weight:500; color:white">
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
                        <div class="success-full">

                            <div class="success-content">

                                <div class="check-circle">
                                    <div class="checkmark"></div>
                                </div>

                                <h1 class="success-title">
                                    You're all set, <span id="userName">User</span>
                                </h1>

                                <p class="success-sub">
                                    Your account has been successfully created.<br>
                                    Welcome to <strong>iMoneyPay</strong>
                                </p>

                                <button onclick="goToLogin()" class="btn-premium">
                                    Continue to login →
                                </button>

                            </div>

                        </div>
                    </div>
                </div>

            </div>
            <!--end row-->
        </div>
    </div>
</div>


<script src="script.js?v=3d334"></script>
<script src="https://cdn.jsdelivr.net/npm/canvas-confetti@1.6.0/dist/confetti.browser.min.js"></script>
<script>

    // cheer animation
function fireConfetti() {

    const duration = 2500;
    const end = Date.now() + duration;

    (function frame() {

        // left
        confetti({
            particleCount: 5,
            angle: 60,
            spread: 80,
            origin: { x: 0 }
        });

        // right
        confetti({
            particleCount: 5,
            angle: 120,
            spread: 80,
            origin: { x: 1 }
        });

        // center burst
        confetti({
            particleCount: 6,
            spread: 100,
            origin: { x: 0.5, y: 0.4 }
        });

        if (Date.now() < end) {
            requestAnimationFrame(frame);
        }

    })();
}



function showSuccessScreen() {

    document.querySelector(".step-container").style.display = "none"

    document.querySelector(".success-full").style.display = "flex"

    fireConfetti()
}
</script>

<script>
window.onload = function () {

    // name set
    document.getElementById("userName").innerText = "<?= $name ?>";

    // 🎉 animation
    fireConfetti();

};
</script>


<!-- //////// -->

