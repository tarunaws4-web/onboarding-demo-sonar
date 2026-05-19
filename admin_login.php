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

</body>
