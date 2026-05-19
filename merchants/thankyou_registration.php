<?php
session_start();

/* allow access if admin logged in OR merchant just registered */
if (
    (!isset($_SESSION['user']) || !is_array($_SESSION['user'])) &&
    empty($_SESSION['username'])
) {
    header("Location: merchant_login.php");
    exit();
}

require_once '../db.php';
?>
<?php include 'header.php'; ?>

<?php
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
?>


<link rel="icon" href="../assets/images/imoneypayfav.jpg" type="image/png" />
<link rel="stylesheet" href="../style1.css">
<link rel="stylesheet" href="style1.css?v=ddfegw">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
<link href="https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css" rel="stylesheet">

<style>
/* 🔥 FORCE BOXICONS FONT FROM CDN */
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
    overflow-x: hidden;
}

/* ============ SHELL ============ */
.ty-shell {
    min-height: 100vh;
    display: grid;
    grid-template-columns: 1fr 0.85fr;
    background: #f5f7fa;
}

/* ============ LEFT (BRAND PANEL) ============ */
.ty-left {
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
.ty-left::before {
    content: '';
    position: absolute; inset: 0;
    background-image:
        radial-gradient(circle at 70% 40%, rgba(255,255,255,0.04), transparent 30%);
    z-index: 0;
}
.ty-left::after {
    content: '';
    position: absolute;
    bottom: -120px; left: -120px;
    width: 360px; height: 360px;
    background: radial-gradient(circle, rgba(59,130,246,0.18) 0%, transparent 70%);
    border-radius: 50%;
    z-index: 0;
    pointer-events: none;
}
.ty-left > * { position: relative; z-index: 2; }

.ty-left,
.ty-left h1,
.ty-left h2,
.ty-left h3,
.ty-left p,
.ty-left span,
.ty-left div { color: #fff; }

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
    animation: fadeUp 0.7s ease 0.15s both;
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

/* ============ RIGHT (SUCCESS) ============ */
.ty-right {
    background: #fff;
    padding: 40px 40px;
    overflow-y: auto;
    position: relative;
    display: flex;
    align-items: center;
    justify-content: center;
    min-height: 100vh;
}
.ty-right::before {
    content: '';
    position: absolute;
    top: -100px; right: -100px;
    width: 320px; height: 320px;
    background: radial-gradient(circle, rgba(16,185,129,.12) 0%, transparent 70%);
    border-radius: 50%;
    pointer-events: none;
}
.ty-right::after {
    content: '';
    position: absolute;
    bottom: -100px; left: -100px;
    width: 280px; height: 280px;
    background: radial-gradient(circle, rgba(59,130,246,.10) 0%, transparent 70%);
    border-radius: 50%;
    pointer-events: none;
}

.success-container {
    width: 100%;
    max-width: 520px;
    margin: 0 auto;
    text-align: center;
    position: relative;
    z-index: 1;
    animation: fadeUp 0.6s ease 0.1s both;
}

/* ============ ANIMATED LEAF FLOWER + CHECKMARK ============ */
.success-check-wrap {
    margin: 0 auto 30px;
    width: 170px; height: 170px;
    position: relative;
}

/* soft outer glow */
.success-check-wrap::before {
    content: '';
    position: absolute;
    inset: -20px;
    border-radius: 50%;
    background: radial-gradient(circle, rgba(134,239,172,0.30), transparent 65%);
    animation: glowPulse 2.8s ease-in-out infinite;
    z-index: 0;
}
@keyframes glowPulse {
    0%, 100% { opacity: 0.6; transform: scale(1); }
    50%      { opacity: 1;   transform: scale(1.08); }
}

/* outer dashed orbit ring */
.success-check-wrap::after {
    content: '';
    position: absolute;
    inset: 5px;
    border: 1.5px dashed rgba(134,239,172,0.55);
    border-radius: 50%;
    animation: orbit 22s linear infinite;
    z-index: 0;
}
@keyframes orbit { to { transform: rotate(360deg); } }

/* LEAVES layer — slow rotation */
.success-petals {
    position: absolute;
    inset: 0;
    z-index: 1;
    animation: orbit 24s linear infinite reverse;
}
.success-petals span {
    position: absolute;
    bottom: 50%;
    left: 50%;
    width: 14px;
    height: 55px;
    margin-left: -7px;
    /* light green gradient — soft & airy */
    background: linear-gradient(180deg,
        transparent 0%,
        #bbf7d0 25%,
        #86efac 55%,
        #4ade80 90%);
    /* LEAF shape — pointed at outer tip, rounded at base */
    border-radius: 50% 50% 50% 50% / 0% 0% 100% 100%;
    transform-origin: 50% 100%;
    transform: rotate(calc(var(--i) * 45deg)) scaleY(0);
    filter: blur(0.3px);
    opacity: 0;
    animation: petalBloom 0.8s cubic-bezier(.34,1.56,.64,1) forwards,
               petalSway 4s ease-in-out infinite;
    animation-delay: calc(0.2s + var(--i) * 0.08s), calc(1s + var(--i) * 0.1s);
}
@keyframes petalBloom {
    0%   { transform: rotate(calc(var(--i) * 45deg)) scaleY(0);   opacity: 0; }
    60%  { transform: rotate(calc(var(--i) * 45deg)) scaleY(1.1); opacity: 0.95; }
    100% { transform: rotate(calc(var(--i) * 45deg)) scaleY(1);   opacity: 0.85; }
}
@keyframes petalSway {
    0%, 100% { transform: rotate(calc(var(--i) * 45deg)) scaleY(1); }
    50%      { transform: rotate(calc(var(--i) * 45deg + 3deg)) scaleY(1.04); }
}

/* small accent dots between leaves */
.success-petals i {
    position: absolute;
    top: 50%; left: 50%;
    width: 5px; height: 5px;
    margin: -2.5px 0 0 -2.5px;
    background: linear-gradient(135deg, #fff, #86efac);
    border-radius: 50%;
    box-shadow: 0 0 10px rgba(134,239,172,.9);
    transform: rotate(calc(var(--j) * 45deg + 22.5deg)) translateY(-72px);
    opacity: 0;
    animation: dotPop 0.6s ease forwards,
               dotTwinkle 2s ease-in-out infinite;
    animation-delay: calc(1.2s + var(--j) * 0.07s), calc(2s + var(--j) * 0.15s);
}
@keyframes dotPop {
    0%   { transform: rotate(calc(var(--j) * 45deg + 22.5deg)) translateY(-72px) scale(0); opacity: 0; }
    100% { transform: rotate(calc(var(--j) * 45deg + 22.5deg)) translateY(-72px) scale(1); opacity: 1; }
}
@keyframes dotTwinkle {
    0%, 100% { box-shadow: 0 0 8px rgba(134,239,172,.6); }
    50%      { box-shadow: 0 0 14px rgba(134,239,172,1), 0 0 24px rgba(134,239,172,.5); }
}

/* CENTER check circle — smaller + light green tint */
.success-check {
    position: absolute;
    top: 50%; left: 50%;
    width: 88px; height: 88px;
    margin: -44px 0 0 -44px;
    border-radius: 50%;
    background: linear-gradient(135deg, #34d399, #10b981);
    display: grid; place-items: center;
    box-shadow:
        0 12px 28px rgba(52,211,153,.40),
        inset 0 -4px 12px rgba(0,0,0,.08),
        inset 0 4px 12px rgba(255,255,255,.30);
    z-index: 2;
    animation: popIn 0.6s cubic-bezier(.34,1.56,.64,1) 0.2s both,
               coreBreathe 3s ease-in-out 1s infinite;
}
@keyframes coreBreathe {
    0%, 100% { box-shadow: 0 12px 28px rgba(52,211,153,.40), inset 0 -4px 12px rgba(0,0,0,.08), inset 0 4px 12px rgba(255,255,255,.30); }
    50%      { box-shadow: 0 16px 36px rgba(52,211,153,.55), 0 0 0 6px rgba(134,239,172,.18), inset 0 -4px 12px rgba(0,0,0,.08), inset 0 4px 12px rgba(255,255,255,.30); }
}
@keyframes popIn {
    0%   { transform: scale(0); opacity: 0; }
    60%  { transform: scale(1.1); }
    100% { transform: scale(1); opacity: 1; }
}

.success-check svg {
    width: 56px; height: 56px;
    color: #fff;
    position: relative;
    z-index: 1;
}
.success-check svg .checkmark-path {
    stroke-dasharray: 50;
    stroke-dashoffset: 50;
    animation: drawCheck 0.5s ease 0.6s forwards;
}
@keyframes drawCheck {
    to { stroke-dashoffset: 0; }
}

/* ============ TEXT CONTENT ============ */
.success-title {
    font-size: 36px !important;
    font-weight: 800 !important;
    color: #0e1726 !important;
    line-height: 1.15 !important;
    letter-spacing: -0.8px;
    margin: 0 0 12px;
    animation: fadeUp 0.5s ease 0.5s both;
}
.success-title .name {
    background: linear-gradient(135deg, #3b82f6, #1d4ed8);
    -webkit-background-clip: text;
    background-clip: text;
    color: transparent !important;
}

.success-sub {
    font-size: 15px;
    color: #64748b !important;
    line-height: 1.6;
    margin-bottom: 26px;
    animation: fadeUp 0.5s ease 0.6s both;
}
.success-sub strong {
    color: #2563eb !important;
    font-weight: 700;
}

/* ============ FEATURES ROW ============ */
.what-next {
    background: linear-gradient(135deg, #f8fafc, #eff6ff);
    border: 1px solid #e2e8f0;
    border-radius: 18px;
    padding: 20px;
    margin-bottom: 24px;
    text-align: left;
    animation: fadeUp 0.5s ease 0.7s both;
}
.what-next-head {
    font-size: 11px;
    font-weight: 700;
    color: #64748b !important;
    text-transform: uppercase;
    letter-spacing: 1px;
    margin-bottom: 12px;
    display: flex; align-items: center; gap: 6px;
}
.what-next-head i { color: #3b82f6; font-size: 14px; }

.next-step {
    display: flex; align-items: center; gap: 12px;
    padding: 10px 0;
    border-bottom: 1px dashed #e2e8f0;
}
.next-step:last-child { border-bottom: none; padding-bottom: 0; }
.next-step .step-icon {
    width: 32px; height: 32px;
    border-radius: 10px;
    background: rgba(59,130,246,.12);
    color: #3b82f6;
    display: grid; place-items: center;
    font-size: 16px;
    flex-shrink: 0;
}
.next-step .step-text {
    font-size: 13px;
    color: #334155;
    font-weight: 500;
}
.next-step .step-num {
    font-size: 12px;
    font-weight: 700;
    color: #94a3b8;
    margin-left: auto;
}

/* ============ CTA BUTTON ============ */
.btn-premium {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
    width: 100%;
    padding: 16px 24px;
    border: none;
    border-radius: 14px;
    background: linear-gradient(135deg, #3b82f6, #1d4ed8);
    color: #fff;
    font-size: 15px;
    font-weight: 600;
    cursor: pointer;
    transition: 0.25s cubic-bezier(.4,0,.2,1);
    box-shadow: 0 12px 28px rgba(59,130,246,.35);
    animation: fadeUp 0.5s ease 0.8s both;
}
.btn-premium:hover {
    transform: translateY(-2px);
    box-shadow: 0 18px 36px rgba(59,130,246,.50);
}
.btn-premium:active { transform: translateY(0); }
.btn-premium i {
    transition: transform 0.25s;
    font-size: 18px;
}
.btn-premium:hover i { transform: translateX(4px); }

/* ============ MOBILE BRAND ============ */
.mobile-brand { display: none; margin-bottom: 30px; }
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
    .ty-shell {
        grid-template-columns: 1fr;
        min-height: auto;
    }
    .ty-left { display: none; }
    .ty-right { padding: 30px 20px; min-height: 100vh; }
    .mobile-brand { display: flex; align-items: center; gap: 10px; justify-content: center; }
    .mobile-brand .brand-text { font-weight: 700; color: #0e1726; font-size: 16px; }
    .success-title { font-size: 28px !important; }
    .success-check-wrap { width: 100px; height: 100px; }
    .success-check svg { width: 48px; height: 48px; }
}
</style>


<div class="ty-shell">

    <!-- ============ LEFT (BRAND) ============ -->
    <div class="ty-left">

        <div class="brand-row">
            <img src="../assets/images/imoneypaylogosquare.png" alt="iMoneyPG">
            <span class="brand-text">iMoneyPG</span>
        </div>

        <div class="left-content">
            <h2 class="left-tagline">
                Welcome to the<br>
                <span class="accent">iMoneyPG Family.</span>
            </h2>
            <p class="left-sub">
                You're now part of a network powering modern businesses across India. Start accepting payments in minutes.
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

    <!-- ============ RIGHT (SUCCESS) ============ -->
    <div class="ty-right">
        <div class="success-container">

            <div class="mobile-brand">
                <img src="../assets/images/imoneypayfav.jpg" alt="iMoneyPG">
                <span class="brand-text">iMoneyPG</span>
            </div>

            <!-- animated flower + checkmark -->
            <div class="success-check-wrap">

                <!-- 8 petals -->
                <div class="success-petals">
                    <span style="--i:0"></span>
                    <span style="--i:1"></span>
                    <span style="--i:2"></span>
                    <span style="--i:3"></span>
                    <span style="--i:4"></span>
                    <span style="--i:5"></span>
                    <span style="--i:6"></span>
                    <span style="--i:7"></span>

                    <!-- 8 sparkle dots between petals -->
                    <i style="--j:0"></i>
                    <i style="--j:1"></i>
                    <i style="--j:2"></i>
                    <i style="--j:3"></i>
                    <i style="--j:4"></i>
                    <i style="--j:5"></i>
                    <i style="--j:6"></i>
                    <i style="--j:7"></i>
                </div>

                <div class="success-check">
                    <svg viewBox="0 0 24 24" fill="none">
                        <path class="checkmark-path"
                              d="M5 12.5l5 5L20 7"
                              stroke="currentColor"
                              stroke-width="3"
                              stroke-linecap="round"
                              stroke-linejoin="round"/>
                    </svg>
                </div>
            </div>

            <h1 class="success-title">
                You're all set,<br>
                <span class="name" id="userName"><?= htmlspecialchars($name) ?></span> 🎉
            </h1>

            <p class="success-sub">
                Your account has been successfully created.<br>
                Welcome to <strong>iMoneyPG</strong> — let's get you onboarded!
            </p>

            <!-- what next box -->
            <div class="what-next">
                <div class="what-next-head">
                    <i class='bx bx-rocket'></i> What's Next
                </div>

                <div class="next-step">
                    <div class="step-icon"><i class='bx bx-log-in-circle'></i></div>
                    <div class="step-text">Sign in to your dashboard</div>
                    <div class="step-num">01</div>
                </div>
                <div class="next-step">
                    <div class="step-icon"><i class='bx bx-buildings'></i></div>
                    <div class="step-text">Complete business KYC</div>
                    <div class="step-num">02</div>
                </div>
                <div class="next-step">
                    <div class="step-icon"><i class='bx bx-credit-card'></i></div>
                    <div class="step-text">Start accepting payments</div>
                    <div class="step-num">03</div>
                </div>
            </div>

            <button onclick="goToLogin()" class="btn-premium">
                Continue to login <i class='bx bx-right-arrow-alt'></i>
            </button>

        </div>
    </div>

</div>


<script src="script.js?v=3d334"></script>
<script src="https://cdn.jsdelivr.net/npm/canvas-confetti@1.6.0/dist/confetti.browser.min.js"></script>

<script>
/* fallback if script.js doesn't define goToLogin */
if (typeof goToLogin !== 'function') {
    function goToLogin() {
        window.location.href = 'merchant_login.php';
    }
}

/* confetti */
function fireConfetti() {
    const duration = 2800;
    const end = Date.now() + duration;

    (function frame() {
        confetti({
            particleCount: 5,
            angle: 60,
            spread: 80,
            origin: { x: 0 },
            colors: ['#3b82f6','#10b981','#c084fc','#fbbf24','#ef4444']
        });
        confetti({
            particleCount: 5,
            angle: 120,
            spread: 80,
            origin: { x: 1 },
            colors: ['#3b82f6','#10b981','#c084fc','#fbbf24','#ef4444']
        });
        confetti({
            particleCount: 4,
            spread: 100,
            origin: { x: 0.5, y: 0.3 },
            colors: ['#3b82f6','#10b981','#c084fc','#fbbf24']
        });

        if (Date.now() < end) requestAnimationFrame(frame);
    })();
}

window.addEventListener('load', function () {
    const userEl = document.getElementById('userName');
    if (userEl && !userEl.innerText.trim()) {
        userEl.innerText = "<?= htmlspecialchars($name) ?>";
    }

    /* fire confetti after checkmark animation */
    setTimeout(fireConfetti, 700);
});
</script>
