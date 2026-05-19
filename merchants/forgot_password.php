<?php
require_once '../db.php';
?>
<?php include 'header.php'; ?>

<?php
session_start();

unset($_SESSION['forgot_otp_data']);
unset($_SESSION['forgot_verified']);
unset($_SESSION['otp']);
unset($_SESSION['phone_otp']);
unset($_SESSION['otp_data']);
?>


<link rel="icon" href="../assets/images/imoneypayfav.jpg" type="image/png" />
<link rel="stylesheet" href="../style1.css">
<link rel="stylesheet" href="style1.css?v=r4dm5">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
<link href="https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css" rel="stylesheet">

<style>
/* 🔥 FORCE BOXICONS FONT FROM CDN (override local outdated font) */
@font-face {
    font-family: 'boxicons';
    src: url('https://unpkg.com/boxicons@2.1.4/fonts/boxicons.woff2') format('woff2'),
         url('https://unpkg.com/boxicons@2.1.4/fonts/boxicons.woff') format('woff'),
         url('https://unpkg.com/boxicons@2.1.4/fonts/boxicons.ttf') format('truetype');
    font-weight: 400;
    font-style: normal;
    font-display: swap;
}
.bx, [class^="bx-"], [class*=" bx-"] {
    font-family: 'boxicons' !important;
}

* { box-sizing: border-box; }
html, body {
    margin: 0; padding: 0;
    font-family: 'Inter', -apple-system, sans-serif;
    color: #0e1726;
    min-height: 100vh;
}

/* ============ SHELL ============ */
.fp-shell {
    min-height: 100vh;
    display: grid;
    grid-template-columns: 1fr 0.85fr;
    background: #f5f7fa;
}

/* ============ LEFT (BRAND PANEL) — gradient mesh ============ */
.fp-left {
    position: relative;
    overflow: hidden;
    color: #fff;
    padding: 50px 60px;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    min-height: 100vh;
    background:
        radial-gradient(circle at 18% 22%, rgba(59,130,246,0.35) 0%, transparent 45%),
        radial-gradient(circle at 82% 78%, rgba(168,85,247,0.30) 0%, transparent 50%),
        radial-gradient(circle at 60% 15%, rgba(34,211,238,0.18) 0%, transparent 40%),
        linear-gradient(135deg, #0a1929 0%, #1e1b4b 60%, #0f172a 100%);
}
.fp-left::before {
    content: '';
    position: absolute; inset: 0;
    background-image:
        radial-gradient(circle at 70% 40%, rgba(255,255,255,0.04), transparent 30%);
    z-index: 0;
}
.fp-left::after {
    content: '';
    position: absolute;
    bottom: -120px; left: -120px;
    width: 360px; height: 360px;
    background: radial-gradient(circle, rgba(59,130,246,0.18) 0%, transparent 70%);
    border-radius: 50%;
    z-index: 0;
    pointer-events: none;
}
.fp-left > * { position: relative; z-index: 2; }

.fp-left,
.fp-left h1,
.fp-left h2,
.fp-left h3,
.fp-left p,
.fp-left span,
.fp-left div { color: #fff; }

.brand-row {
    display: flex; align-items: center; gap: 12px;
    animation: fadeDown 0.6s ease;
}
.brand-row img {
    height: 38px;
    background: rgba(255,255,255,.08);
    padding: 6px 8px;
    border-radius: 10px;
    backdrop-filter: blur(8px);
}
.brand-row .brand-text {
    font-size: 18px; font-weight: 700; letter-spacing: -0.3px; color: #fff !important;
}

.left-content {
    animation: fadeUp 0.7s ease 0.1s both;
}
.left-tagline {
    font-size: 42px !important;
    font-weight: 800 !important;
    line-height: 1.1 !important;
    margin-bottom: 16px;
    letter-spacing: -1px;
    color: #fff !important;
}
.left-tagline .accent {
    background: linear-gradient(135deg, #60a5fa, #c084fc);
    -webkit-background-clip: text;
    background-clip: text;
    color: transparent !important;
}
.left-sub {
    font-size: 15px;
    color: #cbd5e1 !important;
    line-height: 1.6;
    max-width: 480px;
    margin-bottom: 28px;
}
.feat-pills {
    display: flex; flex-wrap: wrap; gap: 10px;
}
.feat-pill {
    display: inline-flex; align-items: center; gap: 6px;
    padding: 8px 14px;
    background: rgba(255,255,255,.08);
    backdrop-filter: blur(12px);
    border: 1px solid rgba(255,255,255,.12);
    border-radius: 100px;
    font-size: 12px;
    font-weight: 500;
    color: #fff !important;
}
.feat-pill i { color: #60a5fa; font-size: 14px; }

.stats-row {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 16px;
    margin-top: 32px;
    animation: fadeUp 0.7s ease 0.3s both;
}
.stat-card {
    background: rgba(255,255,255,.06);
    backdrop-filter: blur(20px);
    border: 1px solid rgba(255,255,255,.10);
    border-radius: 16px;
    padding: 14px 16px;
}
.stat-num {
    font-size: 22px;
    font-weight: 800;
    background: linear-gradient(135deg, #fff, #60a5fa);
    -webkit-background-clip: text;
    background-clip: text;
    color: transparent !important;
}
.stat-label {
    font-size: 11px;
    color: #94a3b8 !important;
    text-transform: uppercase;
    letter-spacing: 0.8px;
    margin-top: 2px;
}
.left-footer {
    font-size: 12px;
    color: #94a3b8 !important;
    animation: fadeUp 0.7s ease 0.5s both;
}

/* ============ RIGHT (FORM) ============ */
.fp-right {
    background: #fff;
    padding: 40px 40px !important;
    overflow-y: auto;
    position: relative;
    display: flex !important;
    align-items: center !important;
    justify-content: center !important;
    min-height: 100vh;
}
.fp-right::before {
    content: '';
    position: absolute;
    top: -100px; right: -100px;
    width: 300px; height: 300px;
    background: radial-gradient(circle, rgba(59,130,246,.12) 0%, transparent 70%);
    border-radius: 50%;
    pointer-events: none;
}

.step-container {
    width: 100%;
    max-width: 560px;
    margin: 0 auto;
    padding: 0;
    position: relative;
    z-index: 1;
    animation: fadeUp 0.5s ease 0.1s both;
}

.fp-logo { margin-bottom: 14px; }
.fp-logo img { height: 36px; }

.fp-icon-circle {
    width: 64px; height: 64px;
    border-radius: 18px;
    background: linear-gradient(135deg, #dbeafe, #eff6ff);
    border: 1px solid #bfdbfe;
    display: grid; place-items: center;
    margin: 8px 0 18px;
    font-size: 30px;
    color: #2563eb;
    box-shadow: 0 8px 20px rgba(59,130,246,.12);
}

.fp-header h5 {
    font-size: 11px;
    color: #94a3b8 !important;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 1.2px;
    margin: 0 0 14px;
}

/* Step transitions */
.step-section { display: none; }
.step-section.active {
    display: block;
    animation: stepIn 0.4s cubic-bezier(.4,0,.2,1);
}
@keyframes stepIn {
    from { opacity: 0; transform: translateY(15px); }
    to   { opacity: 1; transform: translateY(0); }
}

.back-btn {
    display: inline-flex; align-items: center; gap: 4px;
    font-size: 13px;
    color: #64748b;
    cursor: pointer;
    margin-bottom: 8px;
    transition: 0.2s;
}
.back-btn:hover { color: #2563eb; }

.rzm-title,
.rzz-title,
.rzs-title {
    font-size: 32px !important;
    font-weight: 800 !important;
    color: #0e1726 !important;
    line-height: 1.15 !important;
    letter-spacing: -0.7px;
    margin: 4px 0 8px !important;
    white-space: normal;
}

.fp-sub {
    font-size: 14px;
    color: #64748b;
    margin-bottom: 22px;
    line-height: 1.5;
}

.form-label {
    font-size: 12px !important;
    font-weight: 600 !important;
    color: #334155 !important;
    margin-bottom: 6px !important;
    margin-top: 12px !important;
    letter-spacing: 0.2px;
}

.form-control {
    width: 100%;
    height: 44px !important;
    padding: 10px 14px !important;
    border: 1.5px solid #e2e8f0 !important;
    border-radius: 12px !important;
    font-size: 14px;
    font-family: inherit;
    background: #f8fafc !important;
    color: #0e1726 !important;
    transition: 0.2s;
}
.form-control::placeholder { color: #94a3b8; }
.form-control:focus {
    outline: none;
    border-color: #3b82f6 !important;
    background: #fff !important;
    box-shadow: 0 0 0 4px rgba(59,130,246,.10) !important;
}
.form-control.is-invalid {
    border-color: #ef4444 !important;
    background: #fef2f2 !important;
}
.form-control.is-valid {
    border-color: #10b981 !important;
    background: #f0fdf4 !important;
}

.input-group {
    border: 1.5px solid #e2e8f0;
    border-radius: 12px;
    overflow: hidden;
    background: #f8fafc;
    transition: 0.2s;
    position: relative;
}
.input-group:focus-within {
    border-color: #3b82f6;
    background: #fff;
    box-shadow: 0 0 0 4px rgba(59,130,246,.10);
}
.input-group .form-control {
    border: none !important;
    background: transparent !important;
    box-shadow: none !important;
    padding-right: 44px !important;
}
.input-group .form-control:focus { box-shadow: none !important; }
.input-group a {
    position: absolute; top: 50%; right: 14px;
    transform: translateY(-50%);
    color: #94a3b8;
    z-index: 2;
}
.input-group a:hover { color: #3b82f6; }

.btn-primary,
.imz-button {
    width: 100%;
    height: 48px !important;
    border: none !important;
    border-radius: 12px !important;
    background: linear-gradient(135deg, #3b82f6, #1d4ed8) !important;
    color: #fff !important;
    font-size: 15px !important;
    font-weight: 600 !important;
    cursor: pointer;
    transition: 0.25s cubic-bezier(.4,0,.2,1) !important;
    box-shadow: 0 10px 24px rgba(59,130,246,.32);
    display: inline-flex !important;
    align-items: center;
    justify-content: center;
    gap: 8px;
    margin-top: 6px;
}
.btn-primary:hover:not(:disabled),
.imz-button:hover:not(:disabled) {
    transform: translateY(-2px);
    box-shadow: 0 14px 32px rgba(59,130,246,.45);
}
.btn-primary:disabled,
.imz-button:disabled {
    background: #cbd5e1 !important;
    box-shadow: none;
    cursor: not-allowed;
}

/* ============ OTP BOXES ============ */
.otp-wrapper {
    display: flex; gap: 10px; margin-top: 10px;
}
.otp-input {
    width: 48px; height: 56px;
    border: 1.5px solid #e2e8f0;
    border-radius: 12px;
    background: #f8fafc;
    text-align: center;
    font-size: 22px;
    font-weight: 700;
    color: #0e1726;
    transition: 0.2s;
}
.otp-input:focus {
    outline: none;
    border-color: #3b82f6;
    background: #fff;
    box-shadow: 0 0 0 4px rgba(59,130,246,.12);
    transform: translateY(-2px);
}

#resendBtn {
    color: #2563eb !important;
    font-size: 13px;
    text-decoration: none !important;
    font-weight: 600;
}
#resendBtn:hover { text-decoration: underline !important; }
#resendBtn.disabled { color: #94a3b8 !important; cursor: not-allowed; pointer-events: none; }

/* ============ ERRORS ============ */
.text-danger {
    font-size: 13px !important;
    color: #b91c1c !important;
}
.text-danger:not(.d-none) {
    animation: shake 0.35s ease;
}
@keyframes shake {
    0%,100% { transform: translateX(0); }
    20%     { transform: translateX(-5px); }
    40%     { transform: translateX(5px); }
    60%     { transform: translateX(-3px); }
    80%     { transform: translateX(3px); }
}

/* password strength */
.progress {
    height: 6px !important;
    background: #f1f5f9 !important;
    border-radius: 100px !important;
    overflow: hidden;
}
.progress-bar {
    border-radius: 100px;
    transition: width 0.4s, background 0.3s;
}
ul li {
    font-size: 12px;
    color: #94a3b8;
    margin-bottom: 4px;
    transition: color 0.2s;
}
ul li.text-success { color: #10b981 !important; }

.policy-text {
    font-size: 13px;
    color: #64748b !important;
    margin-top: 14px;
    text-align: center;
}
.policy-text a {
    color: #2563eb !important;
    text-decoration: none;
    font-weight: 600;
}
.policy-text a:hover { text-decoration: underline; }

hr.my-4 {
    border: none;
    border-top: 1px solid #e2e8f0;
    margin: 16px 0 12px !important;
}

.step-section .mb-3 { margin-bottom: 8px !important; }
.step-section .mt-3 { margin-top: 12px !important; }
.step-section .mt-5 { margin-top: 18px !important; }

.d-none { display: none !important; }

/* mobile brand */
.mobile-brand { display: none; margin-bottom: 24px; }
.mobile-brand img { height: 32px; }

/* animations */
@keyframes fadeDown {
    from { opacity: 0; transform: translateY(-10px); }
    to   { opacity: 1; transform: translateY(0); }
}
@keyframes fadeUp {
    from { opacity: 0; transform: translateY(20px); }
    to   { opacity: 1; transform: translateY(0); }
}

/* mobile */
@media (max-width: 900px) {
    .fp-shell {
        grid-template-columns: 1fr;
        min-height: auto;
    }
    .fp-left { display: none; }
    .fp-right { padding: 20px 16px !important; min-height: 100vh; }
    .mobile-brand { display: flex; align-items: center; gap: 10px; }
    .mobile-brand .brand-text { font-weight: 700; color: #0e1726; font-size: 16px; }
    .otp-input { width: 42px; height: 50px; font-size: 18px; }
    .rzm-title, .rzs-title, .rzz-title { font-size: 24px !important; }
}
</style>


<div class="fp-shell">

    <!-- ============ LEFT (BRAND) ============ -->
    <div class="fp-left">

        <div class="brand-row">
            <img src="../assets/images/imoneypaylogosquare.png" alt="iMoneyPG">
            <span class="brand-text">iMoneyPG</span>
        </div>

        <div class="left-content">
            <h2 class="left-tagline">
                Simplifying<br>
                Payments for<br>
                <span class="accent">Modern Businesses.</span>
            </h2>
            <p class="left-sub">
                Reset your password securely and get back to your account in seconds.
            </p>

            <div class="feat-pills">
                <span class="feat-pill"><i class='bx bxs-check-circle'></i> 100+ Payment Methods</span>
                <span class="feat-pill"><i class='bx bxs-check-circle'></i> Easy Integration</span>
                <span class="feat-pill"><i class='bx bxs-check-circle'></i> Powerful Dashboard</span>
            </div>

            <div class="stats-row">
                <div class="stat-card">
                    <div class="stat-num">8M+</div>
                    <div class="stat-label">Merchants</div>
                </div>
                <div class="stat-card">
                    <div class="stat-num">99.9%</div>
                    <div class="stat-label">Uptime</div>
                </div>
                <div class="stat-card">
                    <div class="stat-num">256-bit</div>
                    <div class="stat-label">Encryption</div>
                </div>
            </div>
        </div>

        <div class="left-footer">
            © <?= date('Y') ?> iMoneyPG · All rights reserved
        </div>

    </div>

    <!-- ============ RIGHT (FORM) ============ -->
    <div class="fp-right">
        <div class="step-container">

            <div class="mobile-brand">
                <img src="../assets/images/imoneypayfav.jpg" alt="iMoneyPG">
                <span class="brand-text">iMoneyPG</span>
            </div>

            <div class="fp-logo">
                <img src="../assets/images/imoneypaylogo.png" alt="iMoneyPG">
            </div>

            <div class="fp-header">
                <h5>Forgot Password</h5>
            </div>


            <!-- ============ STEP 1: EMAIL / PHONE ============ -->
            <div class="step-section active" id="step1">

                <div class="mb-3">
                    <span class="back-btn d-none" onclick="goPrev(1)">← Back</span>
                </div>

                <div class="fp-icon-circle">
                    <i class='bx bx-key'></i>
                </div>

                <h2 class="rzm-title">Reset your password</h2>
                <p class="fp-sub">
                    No worries! Enter your email or phone — we'll send a verification code to reset your password.
                </p>

                <div class="col-md-12 mb-3">
                    <label class="form-label">Email or Phone</label>
                    <input type="text" class="form-control" id="email"
                           placeholder="jhon@example.com or 9876543210"
                           autocomplete="off">
                    <div id="email-error" class="text-danger mt-2 small d-none">
                        Please enter a valid email or phone
                    </div>
                </div>

                <button type="button" id="sendEmailBtn" class="btn btn-primary imz-button"
                        onclick="forgotEmailOtp()">
                    Send verification code <i class='bx bx-right-arrow-alt'></i>
                </button>

                <hr class="my-4">

                <div class="policy-text">
                    Remember your password? <a href="merchant_login.php">Sign in here</a>
                </div>

            </div>


            <!-- ============ STEP 2: EMAIL OTP ============ -->
            <div class="step-section" id="step2">

                <div class="mb-3">
                    <span class="back-btn" onclick="goPrev(2)">← Back</span>
                </div>

                <div class="fp-icon-circle">
                    <i class='bx bx-envelope'></i>
                </div>

                <h2 class="rzs-title">Verify your email</h2>
                <p class="fp-sub">
                    We've sent a 6-digit code to your email. Enter it below to continue.
                </p>

                <label class="form-label">Enter OTP</label>
                <div class="otp-wrapper">
                    <input type="text" inputmode="numeric" pattern="[0-9]*" maxlength="1" class="otp-input">
                    <input type="text" inputmode="numeric" pattern="[0-9]*" maxlength="1" class="otp-input">
                    <input type="text" inputmode="numeric" pattern="[0-9]*" maxlength="1" class="otp-input">
                    <input type="text" inputmode="numeric" pattern="[0-9]*" maxlength="1" class="otp-input">
                    <input type="text" inputmode="numeric" pattern="[0-9]*" maxlength="1" class="otp-input">
                    <input type="text" inputmode="numeric" pattern="[0-9]*" maxlength="1" class="otp-input">
                </div>

                <div class="mt-3">
                    <a href="javascript:void(0)" id="resendBtn" onclick="resendForgotOtp()">
                        Resend OTP
                    </a>
                    <span id="otpTimer" class="text-muted small ms-2 d-none">Resend in 60s</span>
                </div>

                <div id="otp-error" class="text-danger small mt-2 d-none"></div>

                <hr class="my-4">

                <button type="button" class="btn btn-primary imz-button" onclick="verifyforgotEmailOtp()">
                    Verify OTP <i class='bx bx-right-arrow-alt'></i>
                </button>

            </div>


            <!-- ============ STEP 3: NEW PASSWORD ============ -->
            <div class="step-section" id="step3">

                <div class="mb-3">
                    <span class="back-btn" onclick="goPrev(2)">← Back</span>
                </div>

                <div class="fp-icon-circle">
                    <i class='bx bx-lock-alt'></i>
                </div>

                <h2 class="rzs-title">Create new password</h2>
                <p class="fp-sub">
                    Choose a strong password to keep your account secure.
                </p>

                <label for="password" class="form-label">Password</label>
                <div class="input-group" id="show_hide_password">
                    <input type="password" class="form-control" name="password" id="password"
                           placeholder="Enter password" required autocomplete="off">
                    <a href="javascript:;"><i class='bx bx-hide'></i></a>
                </div>

                <!-- Password Strength Meter -->
                <div class="mt-3">
                    <div class="progress">
                        <div id="strengthBar" class="progress-bar" role="progressbar" style="width: 0%;"></div>
                    </div>
                    <small id="passwordHelp" class="form-text mt-2 d-block" style="color:#94a3b8;">
                        Password must include:
                    </small>
                    <ul class="mb-2 mt-2" style="list-style: none; padding-left: 0;">
                        <li id="length"><i class='bx bx-check-circle'></i> 12 or more characters</li>
                        <li id="uppercase"><i class='bx bx-check-circle'></i> At least one uppercase letter</li>
                        <li id="numberRule"><i class='bx bx-check-circle'></i> At least one number</li>
                        <li id="symbol"><i class='bx bx-check-circle'></i> At least one special character</li>
                    </ul>
                </div>

                <label for="confirmPassword" class="form-label">Confirm Password</label>
                <div class="input-group" id="show_hide_password2">
                    <input type="password" class="form-control" name="password" id="confirmPassword"
                           placeholder="Re-enter password" required autocomplete="off">
                    <a href="javascript:;"><i class='bx bx-hide' id="confirmeye"></i></a>
                </div>

                <div id="confirm-error" class="text-danger small mt-2 d-none"></div>
                <div id="password-error" class="text-danger small mt-2 d-none"></div>
                <div id="signup-error" class="text-danger small mt-2 d-none"></div>

                <hr class="my-4">

                <button type="button" id="submitBtn" class="btn btn-primary imz-button"
                        onclick="updatepassword()">
                    Update Password <i class='bx bx-check'></i>
                </button>

            </div>

        </div>
    </div>

</div>


<script src="script.js?v=3d3ffmnmnbnf3d4"></script>


<!-- ============ INLINE SCRIPTS (preserved) ============ -->
<script>
function validatePhone(input, errorId, targetId) {
    const value = input.value.trim();
    const errorEl = document.getElementById(errorId);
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

function validateEmail(input, errorId, targetId) {
    const value = input.value.trim();
    const errorEl = document.getElementById(errorId);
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


<script>
document.addEventListener("DOMContentLoaded", function () {

    /* show/hide main password */
    const togglePassword = document.querySelector("#show_hide_password a");
    const passwordInput  = document.querySelector("#show_hide_password input");
    const icon           = document.querySelector("#show_hide_password i");

    if (togglePassword && passwordInput && icon) {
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
    }

    /* show/hide confirm password */
    const togglePassword2 = document.querySelector("#show_hide_password2 a");
    const passwordInput2  = document.querySelector("#show_hide_password2 input");
    const icon2           = document.querySelector("#show_hide_password2 i");

    if (togglePassword2 && passwordInput2 && icon2) {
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
    }

    /* devtools / right-click block */
    document.addEventListener("contextmenu", e => e.preventDefault());
    document.addEventListener("keydown", function (e) {
        if (e.key === "F12") e.preventDefault();
        if (e.ctrlKey && e.shiftKey && (e.key === "I" || e.key === "C" || e.key === "J")) e.preventDefault();
        if (e.ctrlKey && (e.key === "u" || e.key === "U")) e.preventDefault();
    });
});
</script>
