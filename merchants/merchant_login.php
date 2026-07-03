<?php include 'header.php'; ?>

<?php
session_start();

if (isset($_SESSION['user']) && !empty($_SESSION['user']['email'])) {
    header("Location: ../merchants-list.php");
    exit;
} elseif (isset($_SESSION['merchant_info']) || isset($_SESSION['merchant_info']['username'])) {
    header("Location: dashboard.php");
    exit();
}

/* CLEAN SESSION */
unset($_SESSION['otp']);
unset($_SESSION['phone_otp']);
unset($_SESSION['otp_data']);
unset($_SESSION['forgot_otp_data']);
unset($_SESSION['forgot_verified']);
?>

<link rel="icon" href="../assets/images/imoneypayfav.jpg" type="image/png" />
<!-- PWA (installable app) -->
<link rel="manifest" href="../manifest.json">
<meta name="theme-color" content="#1d4ed8">
<link rel="apple-touch-icon" href="../assets/images/imoneypaylogosquare.png">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="iMoney Pay">
<script>
	if ('serviceWorker' in navigator) {
		window.addEventListener('load', function () {
			navigator.serviceWorker.register('../service-worker.js').catch(function () {});
		});
	}
</script>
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
    height: 100vh;
    margin: 0;
    padding: 0;
    overflow: hidden;
    font-family: 'Inter', -apple-system, sans-serif;
    color: #0e1726;
}

/* ============ SHELL ============ */
.login-shell {
    height: 100vh;
    display: grid;
    grid-template-columns: 1fr 0.85fr;
    background: #f5f7fa;
}

/* ============ LEFT (BRAND PANEL) — gradient mesh, no image ============ */
.login-left {
    position: relative;
    overflow: hidden;
    color: #fff;
    padding: 50px 60px;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    background:
        radial-gradient(circle at 18% 22%, rgba(59,130,246,0.35) 0%, transparent 45%),
        radial-gradient(circle at 82% 78%, rgba(168,85,247,0.30) 0%, transparent 50%),
        radial-gradient(circle at 60% 15%, rgba(34,211,238,0.18) 0%, transparent 40%),
        linear-gradient(135deg, #0a1929 0%, #1e1b4b 60%, #0f172a 100%);
}
/* subtle grain / noise overlay for texture */
.login-left::before {
    content: '';
    position: absolute; inset: 0;
    background-image:
        radial-gradient(circle at 70% 40%, rgba(255,255,255,0.04), transparent 30%);
    z-index: 0;
}
/* decorative glow blobs */
.login-left::after {
    content: '';
    position: absolute;
    bottom: -120px; left: -120px;
    width: 360px; height: 360px;
    background: radial-gradient(circle, rgba(59,130,246,0.18) 0%, transparent 70%);
    border-radius: 50%;
    z-index: 0;
    pointer-events: none;
}
.login-left > * { position: relative; z-index: 2; }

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
    font-size: 18px; font-weight: 700; letter-spacing: -0.3px;
}

.left-content {
    animation: fadeUp 0.7s ease 0.1s both;
}
.left-tagline {
    font-size: 42px;
    font-weight: 800;
    line-height: 1.1;
    margin-bottom: 16px;
    letter-spacing: -1px;
    color: #ffffff !important;   /* 🔥 force white — override external h2 styles */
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
.login-left,
.login-left h1,
.login-left h2,
.login-left h3,
.login-left p,
.login-left span,
.login-left div {
    color: #fff;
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
    color: #fff;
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
    -webkit-backdrop-filter: blur(20px);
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
    color: transparent;
}
.stat-label {
    font-size: 11px;
    color: #94a3b8;
    text-transform: uppercase;
    letter-spacing: 0.8px;
    margin-top: 2px;
}

.left-footer {
    font-size: 12px;
    color: #94a3b8;
    animation: fadeUp 0.7s ease 0.5s both;
}

/* ============ RIGHT (FORM PANEL) ============ */
.login-right {
    background: #fff;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 40px;
    position: relative;
    overflow-y: auto;
}
.login-right::before {
    content: '';
    position: absolute;
    top: -100px; right: -100px;
    width: 300px; height: 300px;
    background: radial-gradient(circle, rgba(59,130,246,.15) 0%, transparent 70%);
    border-radius: 50%;
}

.form-container {
    width: 100%;
    max-width: 420px;
    animation: fadeUp 0.5s ease 0.2s both;
    position: relative;
    z-index: 1;
}

.mobile-brand {
    display: none;
    margin-bottom: 24px;
}
.mobile-brand img { height: 38px; }

.form-logo { margin-bottom: 16px; }
.form-logo img { height: 34px; }

.form-header { margin-bottom: 32px; }
.form-header .tag {
    display: inline-block;
    font-size: 12px;
    color: #94a3b8;
    font-weight: 500;
    margin-bottom: 8px;
}
.form-header h1 {
    font-size: 30px;
    font-weight: 800;
    color: #0e1726;
    line-height: 1.2;
    letter-spacing: -0.5px;
    margin: 0 0 6px;
}
.form-header p {
    font-size: 14px;
    color: #64748b;
    margin: 0;
}

.field {
    margin-bottom: 18px;
}
.field label {
    display: block;
    font-size: 12px;
    font-weight: 600;
    color: #334155;
    margin-bottom: 8px;
    letter-spacing: 0.2px;
}
.input-wrap {
    position: relative;
}
.input-wrap i.left-icon {
    position: absolute;
    top: 50%;
    left: 14px;
    transform: translateY(-50%);
    color: #94a3b8;
    font-size: 18px;
    transition: 0.2s;
}
.input-wrap input {
    width: 100%;
    padding: 13px 14px 13px 44px;
    border: 1.5px solid #e2e8f0;
    border-radius: 12px;
    font-size: 14px;
    font-family: inherit;
    background: #f8fafc;
    color: #0e1726;
    transition: 0.2s;
}
.input-wrap input::placeholder { color: #94a3b8; }
.input-wrap input:focus {
    outline: none;
    border-color: #3b82f6;
    background: #fff;
    box-shadow: 0 0 0 4px rgba(59,130,246,.10);
}
.input-wrap input:focus + .clear-icon,
.input-wrap input:focus ~ .left-icon { color: #3b82f6; }

.toggle-pass {
    position: absolute;
    top: 50%; right: 14px;
    transform: translateY(-50%);
    background: none; border: none;
    cursor: pointer;
    color: #94a3b8;
    font-size: 18px;
    padding: 4px;
}
.toggle-pass:hover { color: #3b82f6; }

.field-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 8px;
}
.forgot-link {
    font-size: 12px;
    color: #2563eb;
    text-decoration: none;
    font-weight: 600;
}
.forgot-link:hover { text-decoration: underline; }

.error-box {
    background: #fef2f2;
    color: #b91c1c;
    border-left: 3px solid #ef4444;
    padding: 10px 12px;
    border-radius: 8px;
    font-size: 13px;
    margin-bottom: 14px;
    display: none;
    animation: shake 0.35s ease;
}
.error-box.show { display: block; }
@keyframes shake {
    0%,100% { transform: translateX(0); }
    20%     { transform: translateX(-5px); }
    40%     { transform: translateX(5px); }
    60%     { transform: translateX(-3px); }
    80%     { transform: translateX(3px); }
}

.btn-signin {
    width: 100%;
    padding: 14px;
    border: none;
    border-radius: 12px;
    background: linear-gradient(135deg, #3b82f6, #1d4ed8);
    color: #fff;
    font-size: 15px;
    font-weight: 600;
    cursor: pointer;
    transition: 0.25s cubic-bezier(.4,0,.2,1);
    box-shadow: 0 10px 24px rgba(59,130,246,.32);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    margin-top: 6px;
}
.btn-signin:hover:not(:disabled) {
    transform: translateY(-2px);
    box-shadow: 0 14px 32px rgba(59,130,246,.45);
}
.btn-signin:active { transform: translateY(0); }
.btn-signin:disabled {
    background: #cbd5e1;
    box-shadow: none;
    cursor: not-allowed;
}
.btn-signin i {
    transition: transform 0.25s;
    font-size: 18px;
}
.btn-signin:hover:not(:disabled) i { transform: translateX(4px); }

.spinner-inline {
    width: 14px; height: 14px;
    border: 2px solid rgba(255,255,255,.3);
    border-top-color: #fff;
    border-radius: 50%;
    animation: spin 0.7s linear infinite;
}
@keyframes spin { to { transform: rotate(360deg); } }

.policy {
    font-size: 12px;
    color: #94a3b8;
    text-align: center;
    margin-top: 14px;
    line-height: 1.5;
}
.policy a {
    color: #2563eb;
    text-decoration: none;
    font-weight: 500;
}
.policy a:hover { text-decoration: underline; }

.divider {
    margin: 22px 0 16px;
    text-align: center;
    position: relative;
    color: #94a3b8;
    font-size: 12px;
}
.divider::before {
    content: '';
    position: absolute;
    top: 50%; left: 0; right: 0;
    height: 1px;
    background: #e2e8f0;
}
.divider span {
    background: #fff;
    padding: 0 14px;
    position: relative;
}

.signup-line {
    text-align: center;
    font-size: 14px;
    color: #64748b;
}
.signup-line a {
    color: #2563eb;
    font-weight: 600;
    text-decoration: none;
}
.signup-line a:hover { text-decoration: underline; }

/* ============ ANIMATIONS ============ */
@keyframes fadeDown {
    from { opacity: 0; transform: translateY(-10px); }
    to   { opacity: 1; transform: translateY(0); }
}
@keyframes fadeUp {
    from { opacity: 0; transform: translateY(20px); }
    to   { opacity: 1; transform: translateY(0); }
}

/* ============ MOBILE ============ */
@media (max-width: 900px) {
    /* phone pe page-level scroll bilkul band; form chhota hai to fit ho jaata hai,
       agar kabhi lamba ho to sirf login-right apne andar scroll karega */
    html, body { overflow: hidden; height: 100dvh; }
    .login-shell { grid-template-columns: 1fr; height: 100dvh; }
    .login-left { display: none; }
    .login-right { padding: 30px 20px; height: 100%; overflow-y: auto; }
    .mobile-brand { display: flex; align-items: center; gap: 10px; }
    .mobile-brand img { height: 30px; }
    .mobile-brand .brand-text { font-weight: 700; color: #0e1726; }
}
</style>

<div class="login-shell">

    <!-- ============ LEFT (BRAND) ============ -->
    <div class="login-left">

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
                Accept payments seamlessly, manage compliance, and onboard merchants — all from one secure platform built for scale.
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
                    <div class="stat-num">24/7</div>
                    <div class="stat-label">Support</div>
                </div>
            </div>
        </div>

        <div class="left-footer">
            © <?= date('Y') ?> iMoneyPG · All rights reserved
        </div>

    </div>

    <!-- ============ RIGHT (FORM) ============ -->
    <div class="login-right">

        <div class="form-container">

            <div class="mobile-brand">
                <img src="../assets/images/imoneypayfav.jpg" alt="iMoneyPG">
                <span class="brand-text">iMoneyPG</span>
            </div>

            <div class="form-logo">
                <img src="../assets/images/imoneypaylogo.png" alt="iMoneyPG">
            </div>

            <div class="form-header">
                <span class="tag">Welcome back</span>
                <h1>Sign in to your account</h1>
                <p>Get started with your email or phone number</p>
            </div>

            <div id="loginError" class="error-box"></div>

            <form id="loginForm" autocomplete="off">

                <div class="field">
                    <label for="inputEmailAddress">Email or Phone Number</label>
                    <div class="input-wrap">
                        <i class='bx bx-user left-icon'></i>
                        <input type="text" id="inputEmailAddress" name="emailorphone"
                               placeholder="you@example.com or 9876543210" required>
                    </div>
                </div>

                <div class="field">
                    <div class="field-row">
                        <label for="inputChoosePassword">Password</label>
                        <a href="forgot_password.php" class="forgot-link">Forgot password?</a>
                    </div>
                    <div class="input-wrap" id="show_hide_password">
                        <i class='bx bx-lock-alt left-icon'></i>
                        <input type="password" id="inputChoosePassword" name="password"
                               placeholder="Enter your password" required>
                        <button type="button" class="toggle-pass" aria-label="Show password">
                            <i class='bx bx-hide'></i>
                        </button>
                    </div>
                </div>

                <button type="submit" id="loginBtn" class="btn-signin">
                    Sign in <i class='bx bx-right-arrow-alt'></i>
                </button>

                <div class="policy">
                    By continuing, you agree to our
                    <a href="https://www.imoneypay.in/privacy-policy" target="_blank">Privacy Policy</a> and
                    <a href="https://www.imoneypay.in/terms-conditions" target="_blank">Terms of Use</a>.
                </div>

                <div class="divider"><span>OR</span></div>

                <div class="signup-line">
                    Don't have an account? <a href="merchant_register.php">Create one</a>
                </div>

            </form>

        </div>

    </div>
</div>


<script>
/* ============ LOGIN AJAX (same backend, same IDs) ============ */
document.addEventListener("DOMContentLoaded", function () {

    const form     = document.getElementById("loginForm");
    const btn      = document.getElementById("loginBtn");
    const errorDiv = document.getElementById("loginError");
    const originalText = btn.innerHTML;

    function showError(msg) {
        errorDiv.innerText = msg;
        errorDiv.classList.remove('show');
        void errorDiv.offsetWidth;  /* reflow → restart shake */
        errorDiv.classList.add('show');
    }

    form.addEventListener("submit", function (e) {
        e.preventDefault();
        if (btn.disabled) return;

        const email    = document.getElementById("inputEmailAddress").value.trim();
        const password = document.getElementById("inputChoosePassword").value;

        errorDiv.classList.remove('show');

        if (!email || !password) {
            showError("Please enter email/phone and password");
            return;
        }

        btn.innerHTML = `<span class="spinner-inline"></span> Signing in...`;
        btn.disabled = true;

        if (navigator.geolocation) {
            navigator.geolocation.getCurrentPosition(
                pos => sendLogin(email, password, pos.coords.latitude, pos.coords.longitude),
                ()  => sendLogin(email, password, '', '')
            );
        } else {
            sendLogin(email, password, '', '');
        }
    });

    function sendLogin(email, password, lat, lng) {

        fetch("loginprocess.php", {
            method: "POST",
            headers: { "Content-Type": "application/x-www-form-urlencoded" },
            body:
                "emailorphone=" + encodeURIComponent(email) +
                "&password="    + encodeURIComponent(password) +
                "&lat=" + lat +
                "&lng=" + lng
        })
        .then(res => res.json())
        .then(res => {

            if (res.status === "success") {
                btn.innerHTML = `<i class='bx bx-check'></i> Success! Redirecting...`;
                setTimeout(() => { window.location.href = res.redirect; }, 400);
            } else {
                btn.innerHTML = originalText;
                btn.disabled = false;

                /* 🔒 If locked → disable button + show countdown info */
                if (res.locked) {
                    showError(res.message || "Account locked. Try again later.");
                    btn.disabled = true;
                    btn.innerHTML = `<i class='bx bx-lock'></i> Locked — retry in ${res.mins_left || '?' } min`;
                    return;
                }

                /* ⚠️ If we have attempts_left info, surface it prominently */
                if (typeof res.attempts_left !== 'undefined') {
                    showError(res.message);
                    return;
                }

                showError(res.message || "Login failed");
            }
        })
        .catch(() => {
            btn.innerHTML = originalText;
            btn.disabled = false;
            showError("Server error. Please try again.");
        });
    }

    /* ============ SHOW/HIDE PASSWORD ============ */
    const toggleBtn   = document.querySelector("#show_hide_password .toggle-pass");
    const passInput   = document.querySelector("#show_hide_password input");
    const toggleIcon  = toggleBtn.querySelector("i");

    toggleBtn.addEventListener("click", function () {
        if (passInput.type === "password") {
            passInput.type = "text";
            toggleIcon.classList.remove("bx-hide");
            toggleIcon.classList.add("bx-show");
        } else {
            passInput.type = "password";
            toggleIcon.classList.remove("bx-show");
            toggleIcon.classList.add("bx-hide");
        }
    });

    /* ============ DEVTOOLS BLOCK (existing behaviour) ============ */
    document.addEventListener("contextmenu", e => e.preventDefault());
    document.addEventListener("keydown", e => {
        if (e.key === "F12") e.preventDefault();
        if (e.ctrlKey && e.shiftKey && (e.key === "I" || e.key === "C" || e.key === "J")) e.preventDefault();
        if (e.ctrlKey && (e.key === "u" || e.key === "U")) e.preventDefault();
    });
});
</script>
