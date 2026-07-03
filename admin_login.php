<?php include 'template/header.php';
session_start();

$isMerchant = isset($_SESSION['merchant_info']) && !empty($_SESSION['merchant_info']['username']);
$isAdmin    = isset($_SESSION['user']);

if ($isMerchant) {
    header("Location: merchants/dashboard.php");
    exit();
}
if ($isAdmin) {
    header("Location: merchants-list.php");
    exit();
}
?>

<link rel="icon" href="assets/images/imoneypayfav.jpg" type="image/png" />
<!-- PWA (installable app) -->
<link rel="manifest" href="manifest.json">
<meta name="theme-color" content="#1d4ed8">
<link rel="apple-touch-icon" href="assets/images/imoneypaylogosquare.png">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="iMoney Pay">
<script>
	if ('serviceWorker' in navigator) {
		window.addEventListener('load', function () {
			navigator.serviceWorker.register('service-worker.js').catch(function () {});
		});
	}
</script>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
<link href="https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css" rel="stylesheet">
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
.admin-shell {
    height: 100vh;
    display: grid;
    grid-template-columns: 0.85fr 1fr;
    background: #f5f7fa;
}

/* ============ LEFT (FORM PANEL) ============ */
.admin-left {
    background: #fff;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 40px;
    position: relative;
    overflow-y: auto;
}
.admin-left::before {
    content: '';
    position: absolute;
    top: -120px; left: -120px;
    width: 320px; height: 320px;
    background: radial-gradient(circle, rgba(59,130,246,.12) 0%, transparent 70%);
    border-radius: 50%;
}

.admin-form-container {
    width: 100%;
    max-width: 420px;
    animation: fadeUp 0.5s ease 0.15s both;
    position: relative;
    z-index: 1;
}

.admin-mobile-brand {
    display: none;
    margin-bottom: 24px;
}
.admin-mobile-brand img { height: 38px; }

.admin-form-header { margin-bottom: 32px; }
.admin-form-header .badge-tag {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    font-size: 11px;
    color: #1d4ed8;
    background: #dbeafe;
    padding: 4px 12px;
    border-radius: 100px;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.6px;
    margin-bottom: 12px;
}
.admin-form-header h1 {
    font-size: 30px;
    font-weight: 800;
    color: #0e1726;
    line-height: 1.2;
    letter-spacing: -0.5px;
    margin: 0 0 6px;
}
.admin-form-header p {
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
    background: linear-gradient(135deg, #0f172a, #1e293b);
    color: #fff;
    font-size: 15px;
    font-weight: 600;
    cursor: pointer;
    transition: 0.25s cubic-bezier(.4,0,.2,1);
    box-shadow: 0 10px 24px rgba(15,23,42,.32);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    margin-top: 6px;
}
.btn-signin:hover:not(:disabled) {
    transform: translateY(-2px);
    box-shadow: 0 14px 32px rgba(15,23,42,.45);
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

.signup-line {
    text-align: center;
    font-size: 14px;
    color: #64748b;
    margin-top: 22px;
    padding-top: 18px;
    border-top: 1px solid #f1f5f9;
}
.signup-line a {
    color: #2563eb;
    font-weight: 600;
    text-decoration: none;
}
.signup-line a:hover { text-decoration: underline; }

/* ============ RIGHT (BRAND PANEL) — gradient mesh, no image ============ */
.admin-right {
    position: relative;
    overflow: hidden;
    color: #fff;
    padding: 50px 60px;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    background:
        radial-gradient(circle at 82% 22%, rgba(59,130,246,0.35) 0%, transparent 45%),
        radial-gradient(circle at 18% 78%, rgba(168,85,247,0.28) 0%, transparent 50%),
        radial-gradient(circle at 40% 15%, rgba(34,211,238,0.18) 0%, transparent 40%),
        linear-gradient(135deg, #0f172a 0%, #1e1b4b 60%, #0a1929 100%);
}
/* subtle highlight */
.admin-right::before {
    content: '';
    position: absolute; inset: 0;
    background-image:
        radial-gradient(circle at 30% 60%, rgba(255,255,255,0.04), transparent 30%);
    z-index: 0;
}
/* decorative glow blob */
.admin-right::after {
    content: '';
    position: absolute;
    bottom: -120px; right: -120px;
    width: 360px; height: 360px;
    background: radial-gradient(circle, rgba(59,130,246,0.18) 0%, transparent 70%);
    border-radius: 50%;
    z-index: 0;
    pointer-events: none;
}
.admin-right > * { position: relative; z-index: 2; }

.brand-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    animation: fadeDown 0.6s ease;
}
.brand-top .brand-logo {
    display: flex; align-items: center; gap: 12px;
}
.brand-top img {
    height: 38px;
    background: rgba(255,255,255,.1);
    padding: 6px 8px;
    border-radius: 10px;
    backdrop-filter: blur(8px);
}
.brand-top .admin-pill {
    display: inline-flex; align-items: center; gap: 6px;
    background: rgba(255,255,255,.10);
    padding: 6px 14px;
    border-radius: 100px;
    font-size: 12px;
    font-weight: 600;
    backdrop-filter: blur(10px);
    border: 1px solid rgba(255,255,255,.15);
}
.brand-top .admin-pill i { color: #60a5fa; }

.admin-content {
    animation: fadeUp 0.7s ease 0.2s both;
}
.admin-content h2 {
    font-size: 40px;
    font-weight: 800;
    line-height: 1.15;
    margin: 0 0 16px;
    letter-spacing: -1px;
    color: #ffffff !important;   /* 🔥 force white — override external h2 styles */
}
.admin-content h2 .glow {
    background: linear-gradient(135deg, #60a5fa, #c084fc);
    -webkit-background-clip: text;
    background-clip: text;
    color: transparent !important;
}
.admin-content p {
    font-size: 15px;
    color: #cbd5e1 !important;
    line-height: 1.6;
    max-width: 480px;
    margin-bottom: 28px;
}
.admin-right,
.admin-right h1,
.admin-right h2,
.admin-right h3,
.admin-right p,
.admin-right span,
.admin-right div {
    color: #fff;
}

.feature-list {
    display: flex; flex-direction: column; gap: 12px;
}
.feat-row {
    display: flex; align-items: flex-start; gap: 12px;
    padding: 12px 16px;
    background: rgba(255,255,255,.06);
    backdrop-filter: blur(20px);
    border: 1px solid rgba(255,255,255,.10);
    border-radius: 14px;
    transition: 0.3s;
}
.feat-row:hover {
    background: rgba(255,255,255,.10);
    transform: translateX(4px);
}
.feat-row .feat-icon {
    width: 36px; height: 36px;
    border-radius: 10px;
    background: rgba(59,130,246,.20);
    display: grid; place-items: center;
    color: #60a5fa;
    font-size: 18px;
    flex-shrink: 0;
}
.feat-row .feat-text strong {
    display: block;
    font-size: 14px;
    font-weight: 600;
    color: #fff;
    margin-bottom: 2px;
}
.feat-row .feat-text span {
    font-size: 12px;
    color: #94a3b8;
}

.admin-footer {
    font-size: 12px;
    color: #94a3b8;
    animation: fadeUp 0.7s ease 0.5s both;
}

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
    html, body { overflow: auto; }
    .admin-shell { grid-template-columns: 1fr; height: auto; min-height: 100vh; }
    .admin-right { display: none; }
    .admin-left { padding: 30px 20px; min-height: 100vh; }
    .admin-mobile-brand { display: flex; align-items: center; gap: 10px; }
    .admin-mobile-brand img { height: 30px; }
    .admin-mobile-brand .brand-text { font-weight: 700; color: #0e1726; }
}
</style>

<div class="admin-shell">

    <!-- ============ LEFT (FORM) ============ -->
    <div class="admin-left">

        <div class="admin-form-container">

            <div class="admin-mobile-brand">
                <img src="./assets/images/imoneypayfav.jpg" alt="iMoneyPG">
                <span class="brand-text">iMoneyPG Admin</span>
            </div>

            <div class="admin-form-header">
                <span class="badge-tag">
                    <i class='bx bxs-shield-alt-2'></i> ADMIN PORTAL
                </span>
                <h1>Welcome back, Admin</h1>
                <p>Sign in to manage merchant onboarding & operations</p>
            </div>

            <div id="loginError" class="error-box"></div>

            <form id="loginForm" autocomplete="off">

                <div class="field">
                    <label for="inputEmailAddress">Email Address</label>
                    <div class="input-wrap">
                        <i class='bx bx-envelope left-icon'/></i>
                        <input type="email" id="inputEmailAddress" name="email"
                               placeholder="admin@imoneypg.com" required>
                    </div>
                </div>

                <div class="field">
                    <label for="inputChoosePassword">Password</label>
                    <div class="input-wrap" id="show_hide_password">
                        <i class='bx bx-lock left-icon'></i>
                        <input type="password" id="inputChoosePassword" name="password"
                               placeholder="Enter your password" required>
                        <button type="button" class="toggle-pass" aria-label="Show password">
                            <i class='bx bx-hide'></i>
                        </button>
                    </div>
                </div>

                <button type="submit" id="loginBtn" class="btn-signin">
                    Sign in <i class='bx bx-right-arrow'></i>
                </button>

                <div class="signup-line">
                    Don't have an admin account? <a href="admin_register.php">Sign up here</a>
                </div>

            </form>

        </div>

    </div>

    <!-- ============ RIGHT (BRAND) ============ -->
    <div class="admin-right">

        <div class="brand-top">
            <div class="brand-logo">
                <img src="./assets/images/imoneypaylogosquare.png" alt="iMoneyPG">
                <span style="font-size:18px; font-weight:700;">iMoneyPG</span>
            </div>
            <span class="admin-pill">
                <i class='bx bxs-lock'></i> Secured Console
            </span>
        </div>

        <div class="admin-content">
            <h2>Manage everything from <span class="glow">one place.</span></h2>
            <p>
                Approve KYC applications, monitor merchant activity, push to payment gateways,
                and stay on top of compliance — all in a unified admin console.
            </p>

            <div class="feature-list">
                <div class="feat-row">
                    <div class="feat-icon"><i class='bx bx-user-check'></i></div>
                    <div class="feat-text">
                        <strong>KYC & Approvals</strong>
                        <span>Review merchant onboarding & verify documents</span>
                    </div>
                </div>
                <div class="feat-row">
                    <div class="feat-icon"><i class='bx bx-line-chart'></i></div>
                    <div class="feat-text">
                        <strong>Real-time Insights</strong>
                        <span>Track applications, status changes & activity</span>
                    </div>
                </div>
                <div class="feat-row">
                    <div class="feat-icon"><i class='bx bx-history'></i></div>
                    <div class="feat-text">
                        <strong>Full Audit Trail</strong>
                        <span>Every change tracked with admin + timestamp</span>
                    </div>
                </div>
            </div>
        </div>

        <div class="admin-footer">
            © <?= date('Y') ?> iMoneyPG · Internal Admin Console
        </div>

    </div>
</div>


<script>
document.addEventListener("DOMContentLoaded", function () {

    const form     = document.getElementById("loginForm");
    const btn      = document.getElementById("loginBtn");
    const errorDiv = document.getElementById("loginError");
    const originalText = btn.innerHTML;

    function showError(msg) {
        errorDiv.innerText = msg;
        errorDiv.classList.remove('show');
        void errorDiv.offsetWidth;
        errorDiv.classList.add('show');
    }

    form.addEventListener("submit", function (e) {
        e.preventDefault();
        if (btn.disabled) return;

        errorDiv.classList.remove('show');

        const email    = document.getElementById("inputEmailAddress").value.trim();
        const password = document.getElementById("inputChoosePassword").value;

        if (!email || !password) {
            showError("Please enter email and password");
            return;
        }

        btn.innerHTML = `<span class="spinner-inline"></span> Signing in...`;
        btn.disabled = true;

        const formData = new FormData(form);

        fetch("auth/login_process.php", {
            method: "POST",
            body: formData
        })
        .then(res => res.json())
        .then(data => {
            if (data.status === "success") {
                btn.innerHTML = `<i class='bx bx-check'></i> Success! Redirecting...`;
                setTimeout(() => { window.location.href = data.redirect; }, 400);
            } else if (data.status === "password_change_required") {
                btn.innerHTML = originalText;
                btn.disabled = false;
                openForcePwdModal();
            } else if (data.status === "totp") {
                /* password OK → ask for the 2FA code */
                btn.innerHTML = originalText; btn.disabled = false;
                openTotpModal();
            } else if (data.status === "totp_setup") {
                /* 2FA mandatory but not yet set up → enrol */
                btn.innerHTML = `<i class='bx bx-shield'></i> Setting up 2FA...`;
                setTimeout(() => { window.location.href = data.redirect || "auth/totp_setup.php"; }, 300);
            } else {
                btn.innerHTML = originalText;
                btn.disabled = false;
                showError(data.message || "Login failed");
            }
        })
        .catch(err => {
            btn.innerHTML = originalText;
            btn.disabled = false;
            showError("Server error. Please try again.");
        });
    });

    /* ============ SHOW/HIDE PASSWORD ============ */
    const toggleBtn  = document.querySelector("#show_hide_password .toggle-pass");
    const passInput  = document.querySelector("#show_hide_password input");
    const toggleIcon = toggleBtn.querySelector("i");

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
});
</script>

<!-- ═══════════ 🔑 FIRST-LOGIN FORCED PASSWORD RESET MODAL ═══════════ -->
<style>
.fpc-overlay { position:fixed; inset:0; background:rgba(10,18,35,.62); backdrop-filter:blur(8px);
               -webkit-backdrop-filter:blur(8px); z-index:2000; display:none;
               align-items:center; justify-content:center; padding:18px; }
.fpc-overlay.open { display:flex; }
.fpc-modal { width:440px; max-width:96vw; background:#fff; border-radius:22px; overflow:hidden;
             box-shadow:0 30px 90px rgba(2,6,23,.45), 0 0 60px rgba(37,99,235,.15);
             animation:fpcRise .45s cubic-bezier(.2,.9,.3,1.25) both; }
@keyframes fpcRise { from { opacity:0; transform:translateY(26px) scale(.95);} to { opacity:1; transform:translateY(0) scale(1);} }
.fpc-head { background:linear-gradient(135deg,#1e293b,#0f172a); padding:26px 26px 22px; text-align:center; color:#fff; }
.fpc-key { width:64px; height:64px; margin:0 auto 12px; border-radius:20px; display:grid; place-items:center;
           background:linear-gradient(135deg,#3b82f6,#2563eb); font-size:28px;
           box-shadow:0 12px 30px -6px rgba(59,130,246,.65), inset 0 1px 0 rgba(255,255,255,.25);
           animation:fpcPulse 1.9s ease-in-out infinite; }
@keyframes fpcPulse { 0%,100% { box-shadow:0 12px 30px -6px rgba(59,130,246,.65), 0 0 0 0 rgba(59,130,246,.32);}
                      50%      { box-shadow:0 12px 30px -6px rgba(59,130,246,.65), 0 0 0 16px rgba(59,130,246,0);} }
.fpc-head h3 { margin:0 0 4px; font-size:18px; font-weight:800; letter-spacing:-.2px; }
.fpc-head p  { margin:0; font-size:12.5px; color:#94a3b8; line-height:1.5; }
.fpc-body { padding:22px 26px 26px; }
.fpc-body label { font-size:12px; font-weight:700; color:#334155; margin:10px 0 5px; display:block; }
.fpc-body input { width:100%; border:1.5px solid #e2e8f0; border-radius:10px; padding:10px 13px;
                  font-size:13.5px; outline:none; transition:border-color .15s, box-shadow .15s; }
.fpc-body input:focus { border-color:#3b82f6; box-shadow:0 0 0 4px rgba(59,130,246,.12); }
.fpc-rules { list-style:none; margin:12px 0 0; padding:12px 14px; background:#f8fafc;
             border:1px solid #eef2f7; border-radius:12px; }
.fpc-rules li { font-size:11.5px; color:#94a3b8; padding:2.5px 0; display:flex; align-items:center; gap:7px;
                transition:color .2s; }
.fpc-rules li i { font-size:14px; transition:transform .25s cubic-bezier(.3,1.6,.5,1); }
.fpc-rules li.ok { color:#16a34a; font-weight:600; }
.fpc-rules li.ok i { transform:scale(1.25); }
.fpc-bar-wrap { height:5px; border-radius:99px; background:#eef2f7; overflow:hidden; margin-top:10px; }
.fpc-bar { height:100%; width:0%; border-radius:99px; transition:width .3s ease, background .3s ease; }
.fpc-err { color:#dc2626; font-size:12px; margin-top:10px; min-height:16px; font-weight:600; }
.fpc-btn { width:100%; margin-top:14px; border:none; border-radius:12px; padding:12px;
           background:linear-gradient(135deg,#3b82f6,#2563eb); color:#fff; font-size:14px;
           font-weight:800; cursor:pointer; transition:transform .15s, box-shadow .15s, opacity .15s; }
.fpc-btn:hover:not(:disabled) { transform:translateY(-1px); box-shadow:0 10px 24px -6px rgba(37,99,235,.55); }
.fpc-btn:disabled { opacity:.55; cursor:not-allowed; }
/* success state */
.fpc-success { display:none; text-align:center; padding:40px 26px 44px; }
.fpc-success.show { display:block; animation:fpcRise .4s ease both; }
.fpc-check { width:78px; height:78px; margin:0 auto 16px; border-radius:50%; display:grid; place-items:center;
             background:linear-gradient(135deg,#22c55e,#16a34a); color:#fff; font-size:38px;
             box-shadow:0 16px 40px -8px rgba(34,197,94,.6);
             animation:fpcPop .5s cubic-bezier(.2,1.4,.4,1) both; }
@keyframes fpcPop { from { transform:scale(0) rotate(-20deg);} to { transform:scale(1) rotate(0);} }
.fpc-success h3 { font-size:18px; font-weight:800; color:#0f172a; margin:0 0 6px; }
.fpc-success p { font-size:13px; color:#64748b; margin:0; }
</style>

<div class="fpc-overlay" id="fpcOverlay">
    <div class="fpc-modal">
        <div id="fpcForm">
            <div class="fpc-head">
                <div class="fpc-key">🔑</div>
                <h3 style="color:white;">Set your new password</h3>
                <p>This is your first login. For security, please replace the<br>temporary password before continuing.</p>
            </div>
            <div class="fpc-body">
                <label>Temporary (current) password</label>
                <input type="password" id="fpcCurrent" autocomplete="current-password" placeholder="The password you just used">
                <label>New password</label>
                <input type="password" id="fpcNew" autocomplete="new-password" placeholder="Minimum 12 characters">
                <div class="fpc-bar-wrap"><div class="fpc-bar" id="fpcBar"></div></div>
                <ul class="fpc-rules">
                    <li id="fpcR1"><i class='bx bx-check-circle'></i> 12 or more characters</li>
                    <li id="fpcR2"><i class='bx bx-check-circle'></i> Uppercase &amp; lowercase letter</li>
                    <li id="fpcR3"><i class='bx bx-check-circle'></i> At least one number</li>
                    <li id="fpcR4"><i class='bx bx-check-circle'></i> At least one special character</li>
                    <li id="fpcR5"><i class='bx bx-check-circle'></i> Not your email / common password</li>
                </ul>
                <label>Confirm new password</label>
                <input type="password" id="fpcConfirm" autocomplete="new-password" placeholder="Re-type new password">
                <div class="fpc-err" id="fpcErr"></div>
                <button class="fpc-btn" id="fpcSubmit" disabled>Update password →</button>
            </div>
        </div>
        <div class="fpc-success" id="fpcSuccess">
            <div class="fpc-check">✓</div>
            <h3>Password updated!</h3>
            <p>Sign in again with your new password.</p>
        </div>
    </div>
</div>

<!-- ============ TWO-FACTOR (TOTP) CODE STEP ============ -->
<style>
  #totpOverlay{position:fixed;inset:0;z-index:99999;display:none;align-items:center;justify-content:center;padding:20px;
    background:rgba(15,23,42,.55);backdrop-filter:blur(6px);-webkit-backdrop-filter:blur(6px);}
  #totpOverlay.open{display:flex;animation:tfaFade .2s ease;}
  @keyframes tfaFade{from{opacity:0}to{opacity:1}}
  .tfa-card{width:100%;max-width:400px;background:#fff;border-radius:22px;padding:34px 30px 26px;text-align:center;
    box-shadow:0 30px 80px rgba(2,6,23,.45);animation:tfaPop .26s cubic-bezier(.34,1.56,.64,1);}
  @keyframes tfaPop{from{transform:translateY(14px) scale(.96);opacity:0}to{transform:none;opacity:1}}
  .tfa-ic{width:60px;height:60px;margin:0 auto 16px;border-radius:17px;display:grid;place-items:center;font-size:30px;color:#fff;
    background:linear-gradient(135deg,#4f46e5,#2563eb);box-shadow:0 12px 26px rgba(37,99,235,.4);}
  .tfa-title{margin:0;font-size:20px;font-weight:800;color:#0f172a;letter-spacing:-.3px;}
  .tfa-sub{margin:6px 0 22px;font-size:13.5px;color:#64748b;line-height:1.5;}
  .tfa-input{width:100%;text-align:center;font-size:30px;font-weight:700;letter-spacing:12px;font-family:'SFMono-Regular',ui-monospace,monospace;
    color:#0f172a;padding:15px 12px;border:2px solid #e2e8f0;border-radius:14px;outline:none;background:#f8fafc;transition:.15s;caret-color:#4f46e5;}
  .tfa-input::placeholder{color:#cbd5e1;letter-spacing:10px;font-weight:600;}
  .tfa-input:focus{border-color:#4f46e5;background:#fff;box-shadow:0 0 0 4px rgba(79,70,229,.13);}
  .tfa-err{color:#dc2626;font-size:12.5px;font-weight:600;min-height:17px;margin:9px 0 2px;}
  .tfa-btn{width:100%;border:none;cursor:pointer;font-size:15px;font-weight:700;color:#fff;padding:14px;border-radius:13px;
    background:linear-gradient(135deg,#4f46e5,#2563eb);box-shadow:0 10px 24px rgba(37,99,235,.32);transition:.15s;}
  .tfa-btn:hover{filter:brightness(1.05);} .tfa-btn:disabled{opacity:.6;cursor:not-allowed;}
  .tfa-link{display:block;margin:14px auto 0;background:none;border:none;color:#64748b;font-size:12.5px;cursor:pointer;text-decoration:underline;text-underline-offset:2px;}
  .tfa-link:hover{color:#4f46e5;}
</style>
<div id="totpOverlay">
    <div class="tfa-card">
        <div class="tfa-ic"><i class='bx bx-shield-quarter'></i></div>
        <h3 class="tfa-title">Two-factor verification</h3>
        <p class="tfa-sub" id="totpSub">Enter the 6-digit code from your authenticator app.</p>
        <input type="text" id="totpCode" inputmode="numeric" maxlength="13" autocomplete="one-time-code"
               class="tfa-input" placeholder="000000">
        <div class="tfa-err" id="totpErr"></div>
        <button class="tfa-btn" id="totpSubmit">Verify &amp; sign in</button>
        <button type="button" class="tfa-link" id="totpBackupToggle">Lost your phone? Use a backup code</button>
    </div>
</div>

<script>
function openForcePwdModal() {
    document.getElementById('fpcOverlay').classList.add('open');
    setTimeout(() => document.getElementById('fpcCurrent').focus(), 250);
}
function openTotpModal() {
    document.getElementById('totpOverlay').classList.add('open');
    setTimeout(() => document.getElementById('totpCode').focus(), 250);
}
(function () {
    var code = document.getElementById('totpCode'), err = document.getElementById('totpErr'), btn = document.getElementById('totpSubmit');
    if (!code) return;
    code.addEventListener('input', function () { this.value = this.value.replace(/[^0-9]/g, '').slice(0, 10); });
    /* backup-code mode: same box, just nicer guidance */
    var bkToggle = document.getElementById('totpBackupToggle'), sub = document.getElementById('totpSub'), bkMode = false;
    if (bkToggle) bkToggle.addEventListener('click', function () {
        bkMode = !bkMode;
        if (bkMode) { sub.textContent = 'Enter one of your 10-digit backup codes.'; code.placeholder = '0000000000'; code.style.letterSpacing = '6px'; code.style.fontSize = '24px'; bkToggle.textContent = '← Use authenticator code instead'; }
        else { sub.textContent = 'Enter the 6-digit code from your authenticator app.'; code.placeholder = '000000'; code.style.letterSpacing = '12px'; code.style.fontSize = '30px'; bkToggle.textContent = 'Lost your phone? Use a backup code'; }
        code.value = ''; code.focus();
    });
    function submit() {
        var c = code.value.trim();
        if (c.length < 6) { err.textContent = 'Enter the 6-digit code.'; return; }
        btn.disabled = true; btn.innerHTML = 'Verifying…'; err.textContent = '';
        var fd = new FormData(); fd.append('code', c);
        fetch('auth/totp_verify.php', { method: 'POST', body: fd, credentials: 'same-origin' })
            .then(r => r.json()).then(function (d) {
                if (d.status === 'success') { btn.innerHTML = '✓ Signing in…'; setTimeout(() => { window.location.href = d.redirect || 'admin_dashboard.php'; }, 400); return; }
                btn.disabled = false; btn.innerHTML = 'Verify &amp; sign in →'; err.textContent = (d && d.message) || 'Invalid code';
                if (d && d.relogin) { setTimeout(() => { document.getElementById('totpOverlay').classList.remove('open'); }, 1600); }
            }).catch(function () { btn.disabled = false; btn.innerHTML = 'Verify &amp; sign in →'; err.textContent = 'Network error'; });
    }
    btn.addEventListener('click', submit);
    code.addEventListener('keydown', function (e) { if (e.key === 'Enter') submit(); });
})();
(function () {
    const cur = document.getElementById('fpcCurrent');
    const nw  = document.getElementById('fpcNew');
    const cf  = document.getElementById('fpcConfirm');
    const bar = document.getElementById('fpcBar');
    const err = document.getElementById('fpcErr');
    const btn = document.getElementById('fpcSubmit');

    function rules(p) {
        const email = (document.querySelector('input[name=email]')?.value || '').split('@')[0].toLowerCase();
        const low = p.toLowerCase();
        const common = ['password','admin','welcome','qwerty','123456','letmein','iloveyou','abc123'];
        return [
            p.length >= 12,
            /[A-Z]/.test(p) && /[a-z]/.test(p),
            /[0-9]/.test(p),
            /[^A-Za-z0-9]/.test(p),
            p !== '' && (!email || !low.includes(email)) && !common.some(c => low.includes(c))
        ];
    }
    function refresh() {
        const r = rules(nw.value);
        r.forEach((ok, i) => document.getElementById('fpcR' + (i+1)).classList.toggle('ok', ok));
        const score = r.filter(Boolean).length;
        bar.style.width = (score * 20) + '%';
        bar.style.background = score <= 2 ? '#ef4444' : score <= 4 ? '#f59e0b' : '#22c55e';
        const ready = r.every(Boolean) && cf.value === nw.value && cur.value !== '';
        btn.disabled = !ready;
        if (cf.value && cf.value !== nw.value) { err.textContent = 'Passwords do not match'; }
        else err.textContent = '';
    }
    [cur, nw, cf].forEach(el => el && el.addEventListener('input', refresh));

    btn.addEventListener('click', function () {
        btn.disabled = true;
        btn.innerHTML = 'Updating…';
        const fd = new FormData();
        fd.append('current_password', cur.value);
        fd.append('new_password',     nw.value);
        fd.append('confirm_password', cf.value);
        fetch('auth/force_password_change.php', { method: 'POST', body: fd })
            .then(async r => {
                const txt = await r.text();
                try { return JSON.parse(txt); }
                catch (e) { throw new Error('HTTP ' + r.status + ' — ' + txt.replace(/<[^>]*>/g, ' ').trim().slice(0, 250)); }
            })
            .then(d => {
                if (d.status === 'success') {
                    document.getElementById('fpcForm').style.display = 'none';
                    document.getElementById('fpcSuccess').classList.add('show');
                    setTimeout(() => {
                        document.getElementById('fpcOverlay').classList.remove('open');
                        document.getElementById('fpcForm').style.display = '';
                        document.getElementById('fpcSuccess').classList.remove('show');
                        cur.value = nw.value = cf.value = '';
                        const pw = document.querySelector('#show_hide_password input');
                        if (pw) { pw.value = ''; pw.focus(); }
                    }, 2600);
                } else {
                    err.textContent = d.message || 'Could not update password';
                    btn.innerHTML = 'Update password →';
                    btn.disabled = false;   /* refresh() mat bulao — wo error mita deta hai */
                }
            })
            .catch(e => {
                err.textContent = e.message || 'Network error — try again';
                btn.innerHTML = 'Update password →';
                btn.disabled = false;
            });
    });
})();
</script>

</body>
