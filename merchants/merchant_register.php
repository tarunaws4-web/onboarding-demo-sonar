<?php
require_once '../db.php';
?>
<?php include 'header.php'; ?>

<?php
session_start();

/* 🔥 CLEAN OTP / FLOW SESSIONS */
unset($_SESSION['email_verified']);
unset($_SESSION['verified_email']);
unset($_SESSION['email_token']);
unset($_SESSION['email_for']);
unset($_SESSION['phone_verified']);
unset($_SESSION['phone_token']);
unset($_SESSION['phone_for']);
unset($_SESSION['otp_data']);
unset($_SESSION['forgot_otp_data']);
unset($_SESSION['forgot_verified']);

if (isset($_SESSION['user']) && !empty($_SESSION['user']['email'])) {
    header("Location: ../merchants-list.php");
    exit;
} elseif (isset($_SESSION['merchant_info']) && !empty($_SESSION['merchant_info']['username'])) {
    header("Location: dashboard.php");
    exit();
}

unset($_SESSION['otp']);
unset($_SESSION['phone_otp']);

$appData = $appData ?? [];   /* safe fallback for the phone field below */
?>


<link rel="icon" href="../assets/images/imoenypayfav.jpg" type="image/png" />
<link rel="stylesheet" href="../style1.css">
<link rel="stylesheet" href="style1.css">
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
    height: 100vh;
    overflow: hidden;          /* login jaisa — page-level scroll band */
}

/* ============ SHELL ============ */
.reg-shell {
    height: 100vh;            /* exactly viewport — no page-level scroll */
    overflow: hidden;
    display: grid;
    grid-template-columns: 1fr 0.85fr;   /* same as merchant_login.php */
    background: #f5f7fa;
}

/* ============ LEFT (BRAND PANEL) — gradient mesh, no image (matches merchant_login.php) ============ */
.reg-left {
    position: relative;
    overflow: hidden;
    color: #fff;
    padding: 50px 60px;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    height: 100%;
    background:
        radial-gradient(circle at 18% 22%, rgba(59,130,246,0.35) 0%, transparent 45%),
        radial-gradient(circle at 82% 78%, rgba(168,85,247,0.30) 0%, transparent 50%),
        radial-gradient(circle at 60% 15%, rgba(34,211,238,0.18) 0%, transparent 40%),
        linear-gradient(135deg, #0a1929 0%, #1e1b4b 60%, #0f172a 100%);
}
/* subtle noise/grain layer */
.reg-left::before {
    content: '';
    position: absolute; inset: 0;
    background-image:
        radial-gradient(circle at 70% 40%, rgba(255,255,255,0.04), transparent 30%);
    z-index: 0;
    pointer-events: none;
}
/* decorative bottom-left glow blob */
.reg-left::after {
    content: '';
    position: absolute;
    bottom: -120px; left: -120px;
    width: 360px; height: 360px;
    background: radial-gradient(circle, rgba(59,130,246,0.18) 0%, transparent 70%);
    border-radius: 50%;
    z-index: 0;
    pointer-events: none;
}
.reg-left > * { position: relative; z-index: 2; }

.reg-left,
.reg-left h1,
.reg-left h2,
.reg-left h3,
.reg-left p,
.reg-left span,
.reg-left div { color: #fff; }

.brand-row {
    display: flex; align-items: center; gap: 12px;
    animation: fadeDown 0.6s ease;
}
.brand-row .brand-logo-img {
    height: 38px;
    background: rgba(255,255,255,.10);
    padding: 6px 8px;
    border-radius: 10px;
    backdrop-filter: blur(8px);
}
.brand-row .brand-text {
    font-size: 18px; font-weight: 700; letter-spacing: -0.3px; color: #fff !important;
}

.left-content {
    animation: fadeUp 0.7s ease 0.15s both;
}
.left-tagline {
    font-size: 46px !important;
    font-weight: 800 !important;
    line-height: 1.1 !important;
    margin-bottom: 18px;
    letter-spacing: -1.2px;
    color: #fff !important;
}
.left-tagline .accent {
    background: linear-gradient(135deg, #60a5fa, #c084fc);
    -webkit-background-clip: text;
    background-clip: text;
    color: transparent !important;
}
.left-sub {
    font-size: 14px;
    color: #e2e8f0 !important;
    line-height: 1.6;
    max-width: 480px;
    margin-bottom: 24px;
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
.reg-right {
    background: #fff;
    padding: 40px !important;
    overflow-y: auto;
    overflow-x: hidden;
    position: relative;
    display: flex !important;
    align-items: center !important;
    justify-content: center !important;
    height: 100%;
}
.reg-right::before {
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
    max-width: 460px;                 /* merchant_login.php jaisा clean width */
    margin: 0 auto;
    padding: 0 !important;             /* style1.css ke 60px inner padding ko override */
    position: relative;
    z-index: 1;
    animation: fadeUp 0.5s ease 0.1s both;
}

.reg-logo { margin-bottom: 12px; }
.reg-logo img { height: 34px; }

.reg-header h5 {
    font-size: 11px;
    color: #94a3b8 !important;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 1.2px;
    margin: 0 0 18px;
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
    margin-bottom: 12px;
    transition: 0.2s;
}
.back-btn:hover { color: #2563eb; }

.rzz-title,
.rzs-title {
    font-size: 30px !important;          /* merchant_login.php ke form-header h1 jaisा */
    font-weight: 800 !important;
    color: #0e1726 !important;
    line-height: 1.15 !important;
    letter-spacing: -0.5px;
    margin: 4px 0 8px !important;
    white-space: normal;
    word-wrap: normal;
    overflow-wrap: normal;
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
}
.input-group:focus-within {
    border-color: #3b82f6;
    background: #fff;
    box-shadow: 0 0 0 4px rgba(59,130,246,.10);
}
.input-group .input-group-text {
    background: transparent !important;
    border: none !important;
    color: #64748b !important;
    font-weight: 600 !important;
    padding: 0 14px !important;
}
.input-group .form-control {
    border: none !important;
    background: transparent !important;
    box-shadow: none !important;
}
.input-group .form-control:focus { box-shadow: none !important; }

#show_hide_password { position: relative; }
#show_hide_password a {
    position: absolute; top: 50%; right: 14px;
    transform: translateY(-50%);
    color: #94a3b8;
    z-index: 2;
}
#show_hide_password a:hover { color: #3b82f6; }
#show_hide_password .form-control {
    padding-right: 44px !important;
}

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
.otp-wrapper,
.otp-wrapper4 {
    display: flex; gap: 10px; margin-top: 10px;
}
.otp-input,
.otp-phoneinput {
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
.otp-input:focus,
.otp-phoneinput:focus {
    outline: none;
    border-color: #3b82f6;
    background: #fff;
    box-shadow: 0 0 0 4px rgba(59,130,246,.12);
    transform: translateY(-2px);
}

.otp-resend,
#resendBtn,
#resendPhoneOtp {
    color: #2563eb !important;
    font-size: 13px;
    text-decoration: none !important;
    font-weight: 600;
}
.otp-resend:hover { text-decoration: underline !important; }
.otp-resend.disabled { color: #94a3b8 !important; cursor: not-allowed; pointer-events: none; }

/* ============ ERROR BOXES ============ */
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

/* ============ PASSWORD STRENGTH ============ */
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

/* ============ SIGN-IN LINK ============ */
.policy-text {
    font-size: 12px;
    color: #94a3b8 !important;
    margin-top: 14px;
    text-align: center;
    line-height: 1.5;
}
.policy-text a {
    color: #2563eb !important;
    text-decoration: none;
    font-weight: 500;
}
.policy-text a:hover { text-decoration: underline; }

/* login jaisा "OR" divider */
.reg-divider {
    margin: 22px 0 16px;
    text-align: center;
    position: relative;
    color: #94a3b8;
    font-size: 12px;
}
.reg-divider::before {
    content: '';
    position: absolute;
    top: 50%; left: 0; right: 0;
    height: 1px;
    background: #e2e8f0;
}
.reg-divider span {
    background: #fff;
    padding: 0 14px;
    position: relative;
}

hr.my-4 {
    border: none;
    border-top: 1px solid #e2e8f0;
    margin: 16px 0 12px !important;
}

.btn-primary,
.imz-button {
    margin-top: 6px;
}

/* tighter step containers */
.step-section .mb-3 { margin-bottom: 8px !important; }
.step-section .mt-3 { margin-top: 12px !important; }
.step-section .mt-5 { margin-top: 18px !important; }

/* make sure d-none works (Bootstrap fallback) */
.d-none { display: none !important; }

/* mobile brand */
.mobile-brand {
    display: none;
    margin-bottom: 24px;
}
.mobile-brand img { height: 32px; }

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
    /* mobile pe natural page-scroll allow (login jaisा) + 100dvh = no addressbar scroll */
    html, body { overflow: auto; height: auto; }
    .reg-shell {
        grid-template-columns: 1fr;
        height: auto;
        min-height: 100dvh;
        overflow: visible;
    }
    .reg-left { display: none; }
    .reg-right { padding: 22px 20px !important; min-height: 100dvh; }
    /* side padding chhota rakho par 0 nahi — halka space dono taraf.
       (reg-right ka 20px + ye 0 => ~20px light gap; fields near-full width) */
    .step-container { padding: 4px 0 !important; max-width: 100% !important; width: 100% !important; }
    .mobile-brand { display: flex; align-items: center; gap: 10px; }
    .mobile-brand .brand-text { font-weight: 700; color: #0e1726; font-size: 16px; }
    .otp-input,
    .otp-phoneinput { width: 42px; height: 50px; font-size: 18px; }
    .rzz-title, .rzs-title { font-size: 24px !important; }
}
</style>


<div class="reg-shell">

    <!-- ============ LEFT (BRAND + IMAGE) ============ -->
    <div class="reg-left">

        <div class="brand-row">
            <img class="brand-logo-img" src="../assets/images/imoneypaylogosquare.png" alt="iMoneyPG">
            <span class="brand-text">iMoneyPG</span>
        </div>

        <div class="left-content">
            <h2 class="left-tagline">
                Simplifying<br>
                Payments for<br>
                <span class="accent">Modern Businesses.</span>
            </h2>
            <p class="left-sub">
                Create your account and start accepting payments seamlessly — fast, secure, reliable.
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
    <div class="reg-right">
        <div class="step-container">

            <div class="mobile-brand">
                <img src="../assets/images/imoneypayfav.jpg" alt="iMoneyPG">
                <span class="brand-text">iMoneyPG</span>
            </div>

            <div class="reg-logo">
                <img src="../assets/images/imoneypaylogo.png" alt="iMoneyPG">
            </div>

            <div class="reg-header">
                <h5>Merchant Registration</h5>
            </div>

            <!-- ─── Persistent locked-channel banner (visible across ALL steps once locked) ─── -->
            <div id="chPersistBanner" style="display:none;
                margin: 6px 0 6px;
                padding: 9px 12px;
                background: #ffffff;
                border: 1px solid #e2e8f0;
                border-radius: 12px;
                display: none;
                align-items: center;
                gap: 11px;
                box-shadow: 0 4px 14px -8px rgba(15, 23, 42, 0.12);
            ">
                <div style="width:30px;height:30px;border-radius:9px;background:#ecfdf5;border:1px solid #a7f3d0;color:#059669;display:grid;place-items:center;font-size:16px;flex-shrink:0">
                    <i class='bx bx-link'></i>
                </div>
                <div style="flex:1;min-width:0">
                    <div style="font-size:10px;font-weight:800;color:#94a3b8;letter-spacing:.6px;text-transform:uppercase;line-height:1.1;margin-bottom:2px">Channel Locked</div>
                    <div style="font-size:12.5px;color:#0f172a;font-weight:600;line-height:1.3" id="chPersistText">—</div>
                </div>
                <i class='bx bx-check-shield' style="font-size:19px;color:#059669"></i>
            </div>


            <!-- ============ STEP 1: EMAIL + (optional) CHANNEL PARTNER ============ -->
            <div class="step-section active" id="step1">

                <div class="mb-3">
                    <span class="back-btn d-none" onclick="goPrev(1)">← Back</span>
                </div>

                <h2 class="rzz-title">Get started with your email</h2>

                <!-- ─── Channel Partner / Sub-merchant section (optional, top of form) ─── -->
                <style>
                    /* compact "Channel partner" chip-button */
                    .ch-section { margin: 6px 0 16px; }
                    .ch-chip {
                        display: inline-flex; align-items: center; gap: 7px;
                        padding: 7px 14px; border-radius: 10px;
                        background: #f5f3ff; border: 1.5px solid #ddd6fe; color: #6d28d9;
                        font-size: 12.5px; font-weight: 700; cursor: pointer; user-select: none;
                        transition: all .15s ease; margin: 0;
                    }
                    .ch-chip:hover { background: #ede9fe; border-color: #c4b5fd; }
                    .ch-chip i { font-size: 15px; }
                    .ch-chip.is-on { background: #6d28d9; border-color: #6d28d9; color: #fff; }
                    /* header icon inside modal */
                    .ch-toggle-ic {
                        width: 26px; height: 26px;
                        display: grid; place-items: center;
                        border-radius: 9px;
                        background: #eef2ff;
                        color: #4f46e5;
                        font-size: 16px;
                        flex-shrink: 0;
                    }

                    .ch-body { margin-top: 10px; animation: chFadeIn .35s ease; }
                    .ch-modal-ov {
                        position: fixed; inset: 0; z-index: 99999;
                        background: rgba(15, 23, 42, .68); -webkit-backdrop-filter: blur(5px); backdrop-filter: blur(5px);
                        display: flex; align-items: center; justify-content: center; padding: 16px;
                        animation: chFadeIn .2s ease;
                    }
                    .ch-modal {
                        width: 100%; max-width: 440px;
                        background: #fff; border-radius: 20px; padding: 22px;
                        border: 1px solid rgba(226,232,240,.8);
                        box-shadow: 0 30px 80px -20px rgba(15,23,42,.45);
                        animation: chPop .28s cubic-bezier(.2,.9,.3,1);
                    }
                    @keyframes chPop { from { opacity:0; transform: translateY(10px) scale(.97); } to { opacity:1; transform:none; } }
                    .ch-modal-head {
                        display: flex; align-items: center; justify-content: space-between;
                        margin-bottom: 16px; font-size: 16px; font-weight: 800; color: #0f172a;
                        letter-spacing: -.2px;
                    }
                    .ch-modal-head > span { display: flex; align-items: center; gap: 10px; }
                    .ch-modal-head .ch-toggle-ic {
                        background: #eef2ff; color: #4f46e5;
                    }
                    .ch-modal-x {
                        border: none; background: #f1f5f9; color: #64748b;
                        width: 32px; height: 32px; border-radius: 9px; font-size: 21px; line-height: 1; cursor: pointer;
                        transition: all .15s ease;
                    }
                    .ch-modal-x:hover { background: #e2e8f0; color: #0f172a; }
                    @keyframes chFadeIn { from { opacity: 0; transform: translateY(-4px); } to { opacity: 1; transform: none; } }

                    .ch-label {
                        font-size: 11px;
                        color: #64748b;
                        font-weight: 600;
                        margin-bottom: 5px;
                        text-transform: uppercase;
                        letter-spacing: 0.7px;
                    }
                    .ch-input-row { display: flex; gap: 10px; align-items: stretch; }
                    .ch-input-row .form-control {
                        flex: 1;
                        text-transform: uppercase;
                        letter-spacing: 1.5px;
                        font-family: 'JetBrains Mono', ui-monospace, SFMono-Regular, monospace;
                        font-size: 13px;
                        font-weight: 600;
                        padding: 9px 12px;
                        background: #ffffff;
                        border: 1.5px solid #e2e8f0;
                        border-radius: 10px;
                        transition: all 0.2s ease;
                    }
                    .ch-input-row .form-control:focus {
                        border-color: #3b82f6;
                        box-shadow: 0 0 0 4px rgba(59, 130, 246, 0.10);
                        outline: none;
                    }
                    .ch-input-row .form-control[readonly] {
                        background: #f1f5f9; color: #475569; border-color: #cbd5e1;
                    }

                    .ch-verify-btn {
                        background: linear-gradient(135deg, #3b82f6 0%, #1d4ed8 100%);
                        color: #fff;
                        border: none;
                        padding: 0 22px;
                        border-radius: 10px;
                        font-weight: 700;
                        font-size: 13px;
                        cursor: pointer;
                        white-space: nowrap;
                        box-shadow: 0 4px 12px -2px rgba(59, 130, 246, 0.35);
                        transition: all 0.2s ease;
                    }
                    .ch-verify-btn:hover:not(:disabled) {
                        transform: translateY(-1px);
                        box-shadow: 0 6px 18px -2px rgba(59, 130, 246, 0.45);
                    }
                    .ch-verify-btn:disabled { opacity: .55; cursor: wait; transform: none; }

                    .ch-result {
                        margin-top: 9px;
                        padding: 9px 12px;
                        border-radius: 10px;
                        background: #fff;
                        border: 1.5px solid #e2e8f0;
                        animation: chFadeIn .35s ease;
                    }
                    .ch-result.ok {
                        border-color: #e2e8f0;
                        background: #fff;
                        box-shadow: 0 6px 20px -10px rgba(15, 23, 42, 0.15);
                    }
                    .ch-result.fail {
                        border-color: #fca5a5;
                        background: linear-gradient(180deg, #fef2f2 0%, #fee2e2 100%);
                        color: #b91c1c;
                    }
                    .ch-name {
                        font-weight: 800;
                        font-size: 13.5px;
                        color: #0e1726;
                        margin: 0 0 2px;
                        letter-spacing: -0.2px;
                    }
                    .ch-meta {
                        font-size: 12px;
                        color: #64748b;
                        line-height: 1.55;
                    }
                    .ch-meta b { color: #334155; font-weight: 700; }
                    .ch-confirm {
                        display: flex; align-items: flex-start; gap: 9px;
                        margin-top: 12px;
                        padding: 11px 12px;
                        background: #f8fafc;
                        border: 1px solid #eef2f7;
                        border-radius: 11px;
                        font-size: 12.5px;
                        color: #334155;
                        cursor: pointer;
                        line-height: 1.5;
                    }
                    .ch-confirm input { margin-top: 3px; accent-color: #4f46e5; flex-shrink: 0; width:16px; height:16px; }
                    .ch-locked-pill {
                        display: inline-flex; align-items: center; gap: 5px;
                        padding: 4px 11px;
                        border-radius: 99px;
                        background: #ecfdf5;
                        border: 1px solid #a7f3d0;
                        color: #047857;
                        font-size: 10.5px;
                        font-weight: 800;
                        letter-spacing: .4px;
                        text-transform: uppercase;
                    }
                </style>

                <div class="ch-section">
                    <input type="checkbox" id="isSubMerchant" onchange="toggleChannelBody()" style="display:none">
                    <button type="button" class="ch-chip" id="chChip" onclick="openChannelModal()">
                        <i class='bx bx-link-alt'></i> Channel partner
                    </button>
                </div>

                <!-- ─── Channel Partner POPUP (opens on checkbox) ─── -->
                <div id="chModal" class="ch-modal-ov" style="display:none" onclick="if(event.target===this)closeChannelModal()">
                    <div class="ch-modal">
                        <div class="ch-modal-head">
                            <span><span class="ch-toggle-ic"><i class='bx bx-link-alt'></i></span> Channel Partner</span>
                            <button type="button" class="ch-modal-x" onclick="closeChannelModal()" aria-label="Close">&times;</button>
                        </div>
                        <div class="ch-label">Channel Code (from your channel partner)</div>
                        <div class="ch-input-row">
                            <input type="text" class="form-control" id="channelCodeInput"
                                   placeholder="CH-IMONEY-123456-MYNT" maxlength="34"
                                   autocomplete="off" autocorrect="off" autocapitalize="characters" spellcheck="false"
                                   oninput="this.value=this.value.toUpperCase()">
                            <button type="button" class="ch-verify-btn" id="chVerifyBtn"
                                    onclick="verifyChannelCode()">Verify</button>
                        </div>
                        <div id="chResult"></div>
                    </div>
                </div>

                <!-- ─── Hidden state OUTSIDE the toggle body ───
                     Lives at form root so step navigation / un-toggling
                     never strips it. registerUser() (step 5) reads from here. -->
                <input type="hidden" id="confirmedChannelCode" value="">

                <div class="col-md-12 mt-3">
                    <label class="form-label">Full Name</label>
                    <input type="text" class="form-control" id="applicantname"
                           placeholder="John Smith" maxlength="20"
                           autocomplete="off" autocorrect="off" autocapitalize="off" spellcheck="false"
                           oninput="validateName(this)">
                    <div id="name-error" class="text-danger mt-2 small d-none"></div>
                </div>

                <div class="col-md-12 mt-3 mb-3">
                    <label class="form-label">Email Address</label>
                    <input type="email" class="form-control" id="email"
                           placeholder="name@example.com"
                           autocomplete="off" autocorrect="off" autocapitalize="off" spellcheck="false"
                           onblur="validateEmail(this,'email-error')">
                    <div id="email-error" class="text-danger mt-2 small d-none">
                        Please enter a valid email address
                    </div>
                </div>

                <button type="button" id="sendEmailBtn" class="btn btn-primary imz-button"
                        onclick="sendEmailOtp()">
                    Send email code <i class='bx bx-right-arrow-alt'></i>
                </button>

                <div class="reg-divider"><span>OR</span></div>

                <div class="text-center policy-text">
                    Already have an account? <a href="merchant_login.php">Sign in here</a>
                </div>

            </div>


            <!-- ============ STEP 2: EMAIL OTP ============ -->
            <div class="step-section" id="step2">

                <div class="mb-3">
                    <span class="back-btn" onclick="goPrev(2)">← Back</span>
                </div>

                <h2 class="rzs-title">Verify your Email</h2>

                <label class="form-label mt-2">Enter OTP</label>
                <div class="otp-wrapper">
                    <input type="text" inputmode="numeric" pattern="[0-9]*" maxlength="1" class="otp-input">
                    <input type="text" inputmode="numeric" pattern="[0-9]*" maxlength="1" class="otp-input">
                    <input type="text" inputmode="numeric" pattern="[0-9]*" maxlength="1" class="otp-input">
                    <input type="text" inputmode="numeric" pattern="[0-9]*" maxlength="1" class="otp-input">
                    <input type="text" inputmode="numeric" pattern="[0-9]*" maxlength="1" class="otp-input">
                    <input type="text" inputmode="numeric" pattern="[0-9]*" maxlength="1" class="otp-input">
                </div>

                <div class="mt-3">
                    <a href="javascript:void(0)" class="otp-resend" id="resendBtn" onclick="resendEmailOtp()">
                        Resend OTP
                    </a>
                    <span id="otpTimer" class="text-muted small ms-2 d-none">Resend in 60s</span>
                </div>

                <div id="otp-error" class="text-danger small mt-2 d-none"></div>

                <hr class="my-4">

                <button type="button" class="btn btn-primary imz-button" onclick="verifyEmailOtp()">
                    Continue <i class='bx bx-right-arrow-alt'></i>
                </button>

            </div>


            <!-- ============ STEP 3: PHONE ============ -->
            <div class="step-section" id="step3">

                <div class="mb-3">
                    <span class="back-btn" onclick="goPrev(2)">← Back</span>
                </div>

                <h2 class="rzs-title">Verify your Phone</h2>

                <label class="form-label mt-3">Mobile Number</label>
                <div class="input-group">
                    <span class="input-group-text">+91</span>
                    <input type="text" inputmode="numeric" pattern="[0-9]*" class="form-control"
                           name="number" id="number" placeholder="9876543210" maxlength="10"
                           autocomplete="off" autocorrect="off" autocapitalize="off" spellcheck="false"
                           onblur="validatePhone(this,'number-error','numbervalue')"
                           value="<?= htmlspecialchars($appData['number'] ?? '') ?>">
                </div>
                <div id="number-error" class="text-danger small mt-2 d-none"></div>

                <hr class="my-4">

                <button type="button" class="btn btn-primary imz-button" onclick="sendPhoneOtp()">
                    Send phone code <i class='bx bx-right-arrow-alt'></i>
                </button>

            </div>


            <!-- ============ STEP 4: PHONE OTP ============ -->
            <div class="step-section" id="step4">

                <div class="mb-3">
                    <span class="back-btn" onclick="goPrev(4)">← Back</span>
                </div>

                <h2 class="rzs-title">Verify your Phone Number</h2>

                <label class="form-label mt-2">Enter OTP</label>
                <div class="otp-wrapper4">
                    <input type="text" inputmode="numeric" pattern="[0-9]*" maxlength="1" class="otp-phoneinput">
                    <input type="text" inputmode="numeric" pattern="[0-9]*" maxlength="1" class="otp-phoneinput">
                    <input type="text" inputmode="numeric" pattern="[0-9]*" maxlength="1" class="otp-phoneinput">
                    <input type="text" inputmode="numeric" pattern="[0-9]*" maxlength="1" class="otp-phoneinput">
                    <input type="text" inputmode="numeric" pattern="[0-9]*" maxlength="1" class="otp-phoneinput">
                    <input type="text" inputmode="numeric" pattern="[0-9]*" maxlength="1" class="otp-phoneinput">
                </div>

                <div class="mt-3">
                    <a href="javascript:void(0)" id="resendPhoneOtp">Resend OTP</a>
                    <span id="phoneTimer" class="text-muted small ms-2"></span>
                </div>

                <hr class="my-4">

                <button type="button" class="btn btn-primary imz-button" onclick="verifyphoneOTP()">
                    Verify OTP <i class='bx bx-right-arrow-alt'></i>
                </button>

            </div>


            <!-- ============ STEP 5: PASSWORD ============ -->
            <div class="step-section" id="step5">

                <div class="mb-3">
                    <span class="back-btn" onclick="goPrev(4)">← Back</span>
                </div>

                <h2 class="rzs-title">Create your Password</h2>

                <label for="inputChoosePassword" class="form-label">Password</label>
                <div class="input-group" id="show_hide_password">
                    <input type="password" class="form-control" name="password"
                           id="inputChoosePassword" placeholder="Enter password"
                           autocomplete="new-password" autocorrect="off" autocapitalize="off" spellcheck="false" required>
                    <a href="javascript:;"><i class='bx bx-hide'></i></a>
                </div>

                <!-- Password Strength Meter -->
                <div class="mt-3">
                    <div class="progress">
                        <div id="strengthBar" class="progress-bar" role="progressbar" style="width: 0%;"></div>
                    </div>
                    <small id="passwordHelp" class="form-text text-muted mt-2 d-block" style="color:#94a3b8;">
                        Password must include:
                    </small>
                    <ul class="mb-2 mt-2" style="list-style: none; padding-left: 0;">
                        <li id="length"><i class='bx bx-check-circle'></i> 12 or more characters</li>
                        <li id="uppercase"><i class='bx bx-check-circle'></i> At least one uppercase letter</li>
                        <li id="numberRule"><i class='bx bx-check-circle'></i> At least one number</li>
                        <li id="symbol"><i class='bx bx-check-circle'></i> At least one special character</li>
                        <li id="notIdentity"><i class='bx bx-check-circle'></i> Not your name or email</li>
                        <li id="notCommon"><i class='bx bx-check-circle'></i> Not a common password</li>
                    </ul>
                </div>

                <div id="password-error" class="text-danger small d-none"></div>
                <div id="signup-error" class="text-danger small mt-2 d-none"></div>

                <hr class="my-4">

                <button type="button" id="submitBtn" class="btn btn-primary imz-button"
                        onclick="registerUser()">
                    Create Account <i class='bx bx-check'></i>
                </button>

                <div class="policy-text">
                    By continuing, you agree to our
                    <a href="https://www.imoneypay.in/privacy-policy" target="_blank">Privacy Policy</a> and
                    <a href="https://www.imoneypay.in/terms-conditions" target="_blank">Terms of Use</a>.
                </div>

                <hr class="my-4">

                <div class="text-center policy-text">
                    Already have an account? <a href="merchant_login.php">Sign in here</a>
                </div>

            </div>

        </div>
    </div>

</div>


<script src="script.js?v=ch01"></script>

<!-- ============ CHANNEL PARTNER VERIFY ============ -->
<script>
/* Toggle the channel input panel. If user un-toggles after locking,
   we explicitly UN-lock — they have to re-verify to lock again. */
function toggleChannelBody() {
    var on = document.getElementById('isSubMerchant').checked;
    if (on) {
        openChannelModal();
    } else {
        /* un-toggled → un-lock + clear */
        document.getElementById('confirmedChannelCode').value = '';
        document.getElementById('chResult').innerHTML = '';
        var ci = document.getElementById('channelCodeInput'); if (ci) ci.value = '';
        var bn = document.getElementById('chPersistBanner'); if (bn) bn.style.display = 'none';
        closeChannelModal(true);
    }
}

function openChannelModal() {
    var m = document.getElementById('chModal');
    /* move to <body> so position:fixed centers on the FULL viewport (a parent
       with transform/backdrop-filter would otherwise trap the overlay). */
    if (m && m.parentNode !== document.body) document.body.appendChild(m);
    if (m) m.style.display = 'flex';
    var ci = document.getElementById('channelCodeInput'); if (ci) setTimeout(function(){ ci.focus(); }, 50);
}

/* Close the popup. If the channel isn't confirmed/locked yet, also un-tick the
   checkbox so the form reflects "no channel". keepCheck=true skips that. */
function closeChannelModal(keepCheck) {
    var m = document.getElementById('chModal');
    if (m) m.style.display = 'none';
    var locked = (document.getElementById('confirmedChannelCode') || {}).value;
    if (!keepCheck && !locked) {
        var tg = document.getElementById('isSubMerchant'); if (tg) tg.checked = false;
    }
}

/* Verify the entered channel code against ajax/verify_channel.php. */
function verifyChannelCode() {
    var input = document.getElementById('channelCodeInput');
    var btn   = document.getElementById('chVerifyBtn');
    var box   = document.getElementById('chResult');
    var hidden = document.getElementById('confirmedChannelCode');

    var code = (input.value || '').trim().toUpperCase().replace(/[^A-Z0-9\-]/g, '');
    input.value = code;

    if (!code || code.length < 4) {
        box.innerHTML = '<div class="ch-result fail">Please enter a channel code.</div>';
        return;
    }
    if (hidden.value === code) {
        /* already locked on this exact code — no-op */
        return;
    }

    btn.disabled = true;
    btn.innerHTML = 'Verifying…';
    hidden.value = '';

    fetch('../ajax/verify_channel.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body:    'code=' + encodeURIComponent(code)
    })
    .then(function (r) { return r.json(); })
    .then(function (d) {
        btn.disabled = false;
        btn.innerHTML = 'Verify';
        if (!d || !d.ok) {
            box.innerHTML = '<div class="ch-result fail">' +
                            (d && d.message ? escapeHtml(d.message) : 'Channel not found') +
                            '</div>';
            /* deep-link code invalid/suspended — unfreeze so user can fix it */
            if (window.__autoChannel) { window.__autoChannel = false; input.readOnly = false; }
            return;
        }
        /* show confirmation card + checkbox */
        box.innerHTML =
            '<div class="ch-result ok" id="chOkCard">' +
                '<div style="display:flex;align-items:flex-start;gap:12px;margin-bottom:6px">' +
                    '<div style="width:36px;height:36px;border-radius:10px;background:#ecfdf5;border:1px solid #a7f3d0;color:#059669;display:grid;place-items:center;font-size:19px;flex-shrink:0">' +
                        '<i class="bx bx-check-shield"></i>' +
                    '</div>' +
                    '<div style="flex:1;min-width:0">' +
                        '<p class="ch-name">' + escapeHtml(d.business_name) + '</p>' +
                        '<div class="ch-meta">' +
                            'Code <b style="font-family:\'JetBrains Mono\',ui-monospace,monospace">' + escapeHtml(d.channel_code) + '</b>' +
                            (d.city ? ' &middot; ' + escapeHtml(d.city) : '') +
                        '</div>' +
                    '</div>' +
                '</div>' +
                '<label class="ch-confirm">' +
                    '<input type="checkbox" id="chConfirmBox" onchange="confirmChannelLock()">' +
                    '<span>I confirm <b>' + escapeHtml(d.business_name) + '</b> is my channel partner.' +
                    '<br><i style="color:#94a3b8;font-size:11.5px">Once you create your account, this link cannot be changed.</i></span>' +
                '</label>' +
                '<div id="chLockedBadge" class="mt-2 d-none" style="margin-top:10px">' +
                    '<span class="ch-locked-pill"><i class="bx bx-lock-alt" style="font-size:11px"></i> LOCKED · ' + escapeHtml(d.channel_code) + '</span>' +
                '</div>' +
            '</div>';

        chToast('Channel verified — <b>' + escapeHtml(d.business_name) + '</b>. Tick confirm to lock.');

        /* Stash provisional data on hidden input only after checkbox confirm */
        window.__pendingChannel = { code: d.channel_code, name: d.business_name };

        /* ── Deep-link mode (?channel_partner=CH-...) — auto-confirm + lock.
           The visitor came via a channel partner's invite link, so we tick
           the confirm box for them and freeze the whole channel section. */
        if (window.__autoChannel) {
            var acb = document.getElementById('chConfirmBox');
            if (acb) {
                acb.checked = true;
                confirmChannelLock();
                acb.disabled = true;
            }
            var tgl = document.getElementById('isSubMerchant');
            if (tgl) tgl.disabled = true;
        }
    })
    .catch(function (e) {
        btn.disabled = false;
        btn.innerHTML = 'Verify';
        box.innerHTML = '<div class="ch-result fail">Network error. Please try again.</div>';
        console.error(e);
    });
}

/* User ticked the "I confirm" checkbox — write the code into the hidden
   field so registerUser() will send it. Visually lock the row AND show
   the persistent top-of-form banner so the user can see the link is
   active through every step. */
function confirmChannelLock() {
    var cb = document.getElementById('chConfirmBox');
    var hidden = document.getElementById('confirmedChannelCode');
    var input = document.getElementById('channelCodeInput');
    var btn   = document.getElementById('chVerifyBtn');
    var badge = document.getElementById('chLockedBadge');
    var banner = document.getElementById('chPersistBanner');
    var bannerTxt = document.getElementById('chPersistText');
    var pend  = window.__pendingChannel;

    var section = (input && input.closest) ? input.closest('.ch-section') : document.querySelector('.ch-section');
    if (cb && cb.checked && pend && pend.code) {
        hidden.value = pend.code;
        if (banner) banner.style.display = 'flex';
        if (bannerTxt) {
            bannerTxt.innerHTML = 'Onboarding under <b>' + escapeHtml(pend.name || '—') +
                                  '</b> &middot; <code style="font-family:\'JetBrains Mono\',ui-monospace,monospace;font-size:11px;background:#10b981;color:#fff;padding:1px 7px;border-radius:5px">' +
                                  escapeHtml(pend.code) + '</code>' +
                                  (window.__autoChannel ? '' : ' &middot; <a href="javascript:void(0)" onclick="chReopenChannel()" style="color:#047857;font-weight:700;text-decoration:underline">Change</a>');
        }
        /* locked → close the popup; the top banner + toast now carry the info. */
        var tg = document.getElementById('isSubMerchant'); if (tg) tg.checked = true;
        var chip = document.getElementById('chChip');
        if (chip) { chip.classList.add('is-on'); chip.innerHTML = '<i class="bx bx-check"></i> Channel linked'; }
        closeChannelModal(true);
        chToast('Channel partner confirmed — <b>' + escapeHtml(pend.name || '') + '</b>');
        console.log('[CHANNEL CONFIRMED]', pend);
    } else {
        hidden.value = '';
        if (input)  input.readOnly = false;
        if (btn)    btn.disabled = false;
        if (badge)  badge.classList.add('d-none');
        if (banner) banner.style.display = 'none';
    }
}

/* re-open the channel box (user clicked "Change" in the locked banner) */
function chReopenChannel() {
    var hidden = document.getElementById('confirmedChannelCode');
    var input  = document.getElementById('channelCodeInput');
    var btn    = document.getElementById('chVerifyBtn');
    var banner = document.getElementById('chPersistBanner');
    var cb     = document.getElementById('chConfirmBox');
    if (hidden) hidden.value = '';
    if (input)  input.readOnly = false;
    if (btn)    btn.disabled = false;
    if (cb)     cb.checked = false;
    if (banner) banner.style.display = 'none';
    var tg = document.getElementById('isSubMerchant'); if (tg) tg.checked = true;
    var chip = document.getElementById('chChip');
    if (chip) { chip.classList.remove('is-on'); chip.innerHTML = '<i class="bx bx-link-alt"></i> Channel partner'; }
    openChannelModal();
}

/* lightweight slide-in toast (top-right) */
function chToast(msg, ok) {
    var t = document.createElement('div');
    t.style.cssText = 'position:fixed;top:18px;right:18px;z-index:999999;background:#fff;color:#0f172a;padding:13px 16px 13px 14px;border-radius:13px;font-size:12.5px;font-weight:600;display:flex;align-items:center;gap:11px;max-width:340px;line-height:1.4;transform:translateX(130%);transition:transform .35s cubic-bezier(.2,.9,.3,1);box-shadow:0 16px 40px -12px rgba(15,23,42,.3);border:1px solid #e2e8f0;border-left:4px solid '
        + (ok === false ? '#ef4444' : '#059669') + ';';
    t.innerHTML = '<i class="bx ' + (ok === false ? 'bx-error-circle' : 'bx-check-shield') + '" style="font-size:20px;flex-shrink:0;color:' + (ok === false ? '#ef4444' : '#059669') + '"></i><span>' + msg + '</span>';
    document.body.appendChild(t);
    requestAnimationFrame(function () { t.style.transform = 'translateX(0)'; });
    setTimeout(function () { t.style.transform = 'translateX(130%)'; setTimeout(function () { t.remove(); }, 420); }, 3400);
}

/* tiny HTML escaper — never trust API strings for innerHTML */
function escapeHtml(s) {
    return String(s || '').replace(/[&<>"']/g, function (c) {
        return { '&':'&amp;', '<':'&lt;', '>':'&gt;', '"':'&quot;', "'":'&#39;' }[c];
    });
}

/* ── CHANNEL DEEP-LINK ──
   merchant_register.php?channel_partner=CH-IMONEY-123456-MYNT
   (channel_code / ch bhi accepted). Opens the channel section, fills the
   code, verifies it server-side, auto-confirms and LOCKS — visitor sirf
   register karta hai, channel change nahi kar sakta. */
document.addEventListener('DOMContentLoaded', function () {
    try {
        var p    = new URLSearchParams(window.location.search);
        var code = (p.get('channel_partner') || p.get('channel_code') || p.get('ch') || '')
                       .toUpperCase().replace(/[^A-Z0-9\-]/g, '');
        if (!code || code.length < 4) return;

        window.__autoChannel = true;

        var tgl = document.getElementById('isSubMerchant');
        if (tgl) { tgl.checked = true; toggleChannelBody(); }

        var ci = document.getElementById('channelCodeInput');
        if (ci) { ci.value = code; ci.readOnly = true; }

        verifyChannelCode();   /* server verify → auto-confirm → LOCKED pill + banner */
    } catch (e) { console.error('[channel deep-link]', e); }
});
</script>


<!-- ============ INLINE SCRIPTS (preserved exactly) ============ -->
<script>
function validateName(input) {
    let value = input.value;
    value = value.replace(/[^a-zA-Z ]/g, '');
    if (value.length > 20) value = value.substring(0, 20);
    input.value = value;

    let error = document.getElementById("name-error");

    if (value.trim() === "") {
        error.innerText = "Name is required";
        error.classList.remove("d-none");
        return false;
    }
    if (value.trim().length < 3) {
        error.innerText = "Minimum 3 characters required";
        error.classList.remove("d-none");
        return false;
    }
    if (value.includes("  ")) {
        error.innerText = "Invalid spacing in name";
        error.classList.remove("d-none");
        return false;
    }
    if (!/[a-zA-Z]/.test(value)) {
        error.innerText = "Only alphabets allowed";
        error.classList.remove("d-none");
        return false;
    }
    error.classList.add("d-none");
    return true;
}

function validatePhone(input, errorId, targetId) {
    const value = input.value.trim();
    const errorEl = document.getElementById(errorId);
    const phoneRegex = /^[6-9]\d{9}$/;

    if (!value || !phoneRegex.test(value)) {
        input.classList.add('is-invalid');
        input.classList.remove('is-valid');
        if (errorEl) {
            errorEl.innerText = "Please enter a valid 10-digit mobile number";
            errorEl.classList.remove('d-none');
        }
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
    /* show/hide password */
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

    /* devtools / right-click block */
    document.addEventListener("contextmenu", e => e.preventDefault());
    document.addEventListener("keydown", function (e) {
        if (e.key === "F12") e.preventDefault();
        if (e.ctrlKey && e.shiftKey && (e.key === "I" || e.key === "C" || e.key === "J")) e.preventDefault();
        if (e.ctrlKey && (e.key === "u" || e.key === "U")) e.preventDefault();
    });
});
</script>
