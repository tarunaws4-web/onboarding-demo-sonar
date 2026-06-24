<?php
session_start();

if (isset($_SESSION['merchant_info']) && !empty($_SESSION['merchant_info']['email'])) {
    header("Location: merchant/dashboard.php");
    exit;
}

/* F-26 / RBAC: only logged-in staff with view_merchants perm */
if (!isset($_SESSION['user']) || !is_array($_SESSION['user'])) {
	header("Location: admin_login.php");
	exit;
}


require_once './db.php';
require_once __DIR__ . '/lib/permissions_helper.php';
perm_ensure_schema();

/* If an admin is signed in, this page is the "Add User" form (gate it).
   If no one is signed in (first-time setup / public register), allow as-is. */
$ar_isAdminCreating = isset($_SESSION['user']) && (($_SESSION['user']['role'] ?? '') === 'admin');
if ($ar_isAdminCreating) {
    require_perm('act_manage_users', 'user.php');
}
?>

<?php include 'template/header.php'; ?>

<link rel="icon" href="assets/images/imoneypayfav.jpg" type="image/png" />
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">

<style>
    :root {
        --ar-ink: #0e1726;
        --ar-muted: #64748b;
        --ar-line: #e6eaf2;
        --ar-brand: #3b82f6;
        --ar-brand-dark: #1d4ed8;
    }

    html, body {
        font-family: 'Inter', -apple-system, sans-serif;
        height: 100vh;
        margin: 0;
        padding: 0;
        overflow: hidden;            /* page itself never scrolls */
        color: var(--ar-ink);
    }

    /* ============ SHELL ============ */
    .ar-shell {
        height: 100vh;
        display: grid;
        grid-template-columns: 1fr 0.85fr;
        background: #f5f7fa;
        overflow: hidden;
    }

    /* ============ LEFT (BRAND) — gradient mesh, no image ============ */
    .ar-brand-side {
        position: relative;
        overflow: hidden;
        color: #fff;
        padding: 50px 60px;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        background:
            radial-gradient(circle at 12% 16%, rgba(45,212,191,0.42) 0%, transparent 44%),
            radial-gradient(circle at 90% 26%, rgba(34,211,238,0.36) 0%, transparent 44%),
            radial-gradient(circle at 82% 90%, rgba(16,185,129,0.32) 0%, transparent 48%),
            radial-gradient(circle at 20% 88%, rgba(124,58,237,0.46) 0%, transparent 50%),
            radial-gradient(circle at 58% 44%, rgba(139,92,246,0.34) 0%, transparent 55%),
            linear-gradient(145deg, #0a1f2e 0%, #0d3b4a 38%, #1e1b4b 78%, #0b1020 100%);
    }
    /* peacock4.png on top of the mesh; dark overlay keeps text readable. If the
       image is missing, this layer is transparent and the mesh below shows. */
    .ar-brand-side::before {
        content: '';
        position: absolute; inset: 0;
        background:
            linear-gradient(140deg, rgba(8,20,30,0.46) 0%, rgba(13,59,74,0.28) 45%, rgba(30,27,75,0.42) 100%),
            url('assets/images/peacock4.png') center / cover no-repeat;
        z-index: 0; pointer-events: none;
    }
    .ar-brand-side::after {
        content: '';
        position: absolute;
        bottom: -120px; left: -120px;
        width: 380px; height: 380px;
        background: radial-gradient(circle, rgba(139,92,246,0.30) 0%, transparent 70%);
        border-radius: 50%;
        z-index: 0;
        pointer-events: none;
    }
    .ar-brand-side > * { position: relative; z-index: 2; }
    .ar-brand-side,
    .ar-brand-side h1, .ar-brand-side h2, .ar-brand-side p,
    .ar-brand-side span, .ar-brand-side div { color: #fff; }

    /* brand row */
    .ar-brand-row {
        display: flex; align-items: center; gap: 12px;
    }
    .ar-brand-row img {
        height: 38px;
        background: rgba(255,255,255,.08);
        padding: 6px 8px;
        border-radius: 10px;
        -webkit-backdrop-filter: blur(8px);
        backdrop-filter: blur(8px);
    }
    .ar-brand-row .ar-brand-text {
        font-size: 18px; font-weight: 700; letter-spacing: -0.3px;
    }

    /* hero (middle) */
    .ar-hero .ar-eyebrow {
        font-size: 12px;
        letter-spacing: 1.5px;
        text-transform: uppercase;
        color: #93c5fd;
        font-weight: 700;
        margin-bottom: 12px;
    }
    .ar-hero .ar-title {
        font-size: 42px;
        font-weight: 800;
        line-height: 1.1;
        margin: 0 0 16px;
        letter-spacing: -1px;
        color: #fff !important;
    }
    .ar-hero .ar-title .accent {
        background: linear-gradient(135deg, #60a5fa, #c084fc);
        -webkit-background-clip: text;
        background-clip: text;
        color: transparent !important;
    }
    .ar-hero .ar-sub {
        font-size: 15px;
        color: #cbd5e1 !important;
        line-height: 1.6;
        max-width: 460px;
        margin: 0 0 28px;
    }

    /* feature pills */
    .ar-feat-pills {
        display: flex; flex-wrap: wrap; gap: 10px;
    }
    .ar-feat-pill {
        display: inline-flex; align-items: center; gap: 6px;
        padding: 8px 14px;
        background: rgba(255,255,255,.08);
        -webkit-backdrop-filter: blur(12px);
        backdrop-filter: blur(12px);
        border: 1px solid rgba(255,255,255,.12);
        border-radius: 100px;
        font-size: 12px;
        font-weight: 500;
        color: #fff;
    }
    .ar-feat-pill i { color: #60a5fa; font-size: 14px; }

    /* stats */
    .ar-stats-row {
        display: grid;
        grid-template-columns: repeat(3, 1fr);
        gap: 16px;
        margin-top: 32px;
    }
    .ar-stat-card {
        background: rgba(255,255,255,.06);
        -webkit-backdrop-filter: blur(20px);
        backdrop-filter: blur(20px);
        border: 1px solid rgba(255,255,255,.10);
        border-radius: 16px;
        padding: 14px 16px;
    }
    .ar-stat-num {
        font-size: 22px;
        font-weight: 800;
        background: linear-gradient(135deg, #fff, #60a5fa);
        -webkit-background-clip: text;
        background-clip: text;
        color: transparent;
    }
    .ar-stat-label {
        font-size: 11px;
        color: #94a3b8;
        text-transform: uppercase;
        letter-spacing: 0.8px;
        margin-top: 2px;
    }

    .ar-bottom {
        font-size: 12px;
        color: #94a3b8;
        position: relative;
        z-index: 2;
    }

    /* ============ RIGHT (FORM) — only this side scrolls ============ */
    .ar-form-side {
        height: 100vh;
        overflow-y: auto;
        display: flex;
        padding: 40px 50px;
        background: #fff;
    }
    .ar-form-wrap {
        margin: auto;                /* centers, but stays scrollable when tall */
        width: 100%;
        max-width: 520px;
    }
    .ar-form-head {
        text-align: center;
        margin-bottom: 28px;
    }
    .ar-form-head h2 {
        font-size: 26px;
        font-weight: 800;
        color: var(--ar-ink);
        margin: 0 0 6px;
        letter-spacing: -0.5px;
    }
    .ar-form-head p {
        color: var(--ar-muted);
        font-size: 13.5px;
        margin: 0;
    }

    .ar-field { margin-bottom: 16px; }
    .ar-field label {
        display: block;
        font-size: 12px;
        font-weight: 600;
        color: var(--ar-ink);
        margin-bottom: 6px;
        letter-spacing: 0.2px;
    }
    .ar-input-wrap {
        position: relative;
    }
    .ar-input-wrap .ar-prefix-ic {
        position: absolute;
        left: 14px;
        top: 50%;
        transform: translateY(-50%);
        color: #94a3b8;
        font-size: 18px;
        pointer-events: none;
    }
    .ar-input, .ar-select {
        width: 100%;
        height: 46px;
        padding: 0 16px 0 42px;
        border: 1px solid var(--ar-line);
        border-radius: 10px;
        font-size: 14px;
        background: #f8fafc;
        color: var(--ar-ink);
        transition: 0.2s ease;
        font-family: inherit;
    }
    .ar-input:focus, .ar-select:focus {
        outline: none;
        border-color: var(--ar-brand);
        background: #fff;
        box-shadow: 0 0 0 4px rgba(59,130,246,0.10);
    }
    .ar-select {
        appearance: none;
        background-image: url("data:image/svg+xml;utf8,<svg xmlns='http://www.w3.org/2000/svg' fill='%2364748b' width='16' height='16' viewBox='0 0 24 24'><path d='M7 10l5 5 5-5z'/></svg>");
        background-repeat: no-repeat;
        background-position: right 14px center;
        padding-right: 36px;
    }
    .ar-password-toggle {
        position: absolute;
        right: 14px;
        top: 50%;
        transform: translateY(-50%);
        color: #94a3b8;
        font-size: 18px;
        cursor: pointer;
        background: none;
        border: none;
    }
    .ar-password-toggle:hover { color: var(--ar-brand); }

    /* PASSWORD STRENGTH */
    .ar-strength {
        margin-top: 8px;
        display: flex;
        gap: 4px;
    }
    .ar-strength-bar {
        flex: 1;
        height: 4px;
        border-radius: 4px;
        background: #e6eaf2;
        transition: 0.3s ease;
    }
    .ar-strength.s1 .ar-strength-bar:nth-child(-n+1) { background: #ef4444; }
    .ar-strength.s2 .ar-strength-bar:nth-child(-n+2) { background: #f59e0b; }
    .ar-strength.s3 .ar-strength-bar:nth-child(-n+3) { background: #3b82f6; }
    .ar-strength.s4 .ar-strength-bar:nth-child(-n+4) { background: #16a34a; }
    .ar-strength-label {
        font-size: 11px;
        color: var(--ar-muted);
        margin-top: 4px;
        text-align: right;
        font-weight: 600;
    }

    /* SIGN UP BUTTON */
    .ar-btn {
        width: 100%;
        height: 48px;
        border-radius: 10px;
        background: linear-gradient(135deg, #3b82f6, #1d4ed8);
        color: #fff;
        font-weight: 600;
        font-size: 14.5px;
        border: none;
        cursor: pointer;
        transition: 0.2s ease;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        box-shadow: 0 6px 18px rgba(59,130,246,0.30);
    }
    .ar-btn:hover {
        transform: translateY(-1px);
        box-shadow: 0 10px 24px rgba(59,130,246,0.40);
    }
    .ar-btn:disabled {
        opacity: 0.7;
        cursor: not-allowed;
    }
    .ar-btn .spinner {
        width: 14px; height: 14px;
        border: 2px solid rgba(255,255,255,0.4);
        border-top-color: #fff;
        border-radius: 50%;
        animation: spin 0.7s linear infinite;
    }
    @keyframes spin { to { transform: rotate(360deg); } }

    .ar-footer {
        text-align: center;
        margin-top: 22px;
        font-size: 13px;
        color: var(--ar-muted);
    }
    .ar-footer a {
        color: var(--ar-brand);
        font-weight: 600;
        text-decoration: none;
    }
    .ar-footer a:hover { text-decoration: underline; }

    .ar-divider {
        display: flex;
        align-items: center;
        gap: 12px;
        margin: 22px 0;
        font-size: 11px;
        color: #94a3b8;
        text-transform: uppercase;
        letter-spacing: 1px;
        font-weight: 700;
    }
    .ar-divider::before, .ar-divider::after {
        content: "";
        flex: 1;
        height: 1px;
        background: var(--ar-line);
    }

    /* SUCCESS OVERLAY */
    .ar-success-overlay {
        display: none;
        position: fixed;
        inset: 0;
        background: rgba(11, 18, 32, 0.6);
        backdrop-filter: blur(12px);
        z-index: 9999;
        justify-content: center;
        align-items: center;
    }
    .ar-success-card {
        background: #fff;
        padding: 40px 50px;
        border-radius: 22px;
        text-align: center;
        box-shadow: 0 30px 80px rgba(0,0,0,0.25);
        animation: pop 0.4s ease;
        max-width: 380px;
    }
    .ar-success-icon {
        width: 72px;
        height: 72px;
        border-radius: 50%;
        background: linear-gradient(135deg, #22c55e, #16a34a);
        color: #fff;
        display: grid; place-items: center;
        font-size: 36px;
        margin: 0 auto 18px;
        box-shadow: 0 14px 30px rgba(34,197,94,0.35);
    }
    .ar-success-card h3 {
        font-size: 22px;
        font-weight: 800;
        color: var(--ar-ink);
        margin: 0 0 6px;
    }
    .ar-success-card p {
        color: var(--ar-muted);
        font-size: 13.5px;
        margin: 0;
    }
    @keyframes pop {
        from { transform: scale(0.85); opacity: 0; }
        to   { transform: scale(1); opacity: 1; }
    }

    /* ============ RESPONSIVE ============ */
    @media (max-width: 991px) {
        html, body { overflow: auto; height: auto; }
        .ar-shell { grid-template-columns: 1fr; height: auto; min-height: 100vh; }
        .ar-brand-side { display: none; }
        .ar-form-side { padding: 30px 20px; height: auto; min-height: 100vh; overflow-y: visible; }
    }
</style>

<!-- ============ SHELL ============ -->
<div class="ar-shell">

    <!-- LEFT — BRAND (gradient mesh) -->
    <div class="ar-brand-side">

        <div class="ar-brand-row">
            <img src="assets/images/imoneypaylogosquare.png" alt="iMoneyPG">
            <span class="ar-brand-text">iMoneyPG</span>
        </div>

        <div class="ar-hero">
            <p class="ar-eyebrow">Admin Console</p>
            <h1 class="ar-title">
                Manage merchants<br>
                with <span class="accent">confidence.</span>
            </h1>
            <p class="ar-sub">
                Onboard merchants, track compliance, and run payouts — all from
                one secure admin console built for scale.
            </p>

            <div class="ar-feat-pills">
                <span class="ar-feat-pill"><i class='bx bxs-check-circle'></i> RBI-compliant KYC</span>
                <span class="ar-feat-pill"><i class='bx bxs-check-circle'></i> Role-based Access</span>
                <span class="ar-feat-pill"><i class='bx bxs-check-circle'></i> Full Audit Trail</span>
            </div>

            <div class="ar-stats-row">
                <div class="ar-stat-card">
                    <div class="ar-stat-num">8M+</div>
                    <div class="ar-stat-label">Merchants</div>
                </div>
                <div class="ar-stat-card">
                    <div class="ar-stat-num">99.9%</div>
                    <div class="ar-stat-label">Uptime</div>
                </div>
                <div class="ar-stat-card">
                    <div class="ar-stat-num">24/7</div>
                    <div class="ar-stat-label">Support</div>
                </div>
            </div>
        </div>

        <div class="ar-bottom">
            © <?= date('Y') ?> iMoneyPG · All rights reserved
        </div>

    </div>

    <!-- RIGHT — FORM -->
    <div class="ar-form-side">
        <div class="ar-form-wrap">

            <div class="ar-form-head">
                <h2>Create Admin Account</h2>
                <p>Fill the details below to get started</p>
            </div>

            <form id="registerForm" action="auth/register_process.php" method="POST" autocomplete="off">

                <div class="ar-field">
                    <label for="inputUsername">Full Name</label>
                    <div class="ar-input-wrap">
                        <i class="bx bx-user ar-prefix-ic"></i>
                        <input type="text" class="ar-input" name="username" id="inputUsername"
                               placeholder="John Doe" required
                               autocomplete="off" autocorrect="off" autocapitalize="words" spellcheck="false">
                    </div>
                </div>

                <div class="ar-field">
                    <label for="inputEmailAddress">Email Address</label>
                    <div class="ar-input-wrap">
                        <i class="bx bx-envelope ar-prefix-ic"></i>
                        <input type="email" class="ar-input" name="email" id="inputEmailAddress"
                               placeholder="admin@example.com" required
                               autocomplete="off" autocorrect="off" autocapitalize="off" spellcheck="false">
                    </div>
                </div>

                <div class="ar-field">
                    <label for="inputChoosePassword">Password</label>
                    <div class="ar-input-wrap" id="show_hide_password">
                        <i class="bx bx-lock-alt ar-prefix-ic"></i>
                        <input type="password" class="ar-input" name="password"
                               id="inputChoosePassword" placeholder="Enter a strong password" required
                               autocomplete="new-password" autocorrect="off" autocapitalize="off" spellcheck="false">
                        <button type="button" class="ar-password-toggle">
                            <i class="bx bx-hide"></i>
                        </button>
                    </div>
                    <div class="ar-strength" id="strengthMeter">
                        <div class="ar-strength-bar"></div>
                        <div class="ar-strength-bar"></div>
                        <div class="ar-strength-bar"></div>
                        <div class="ar-strength-bar"></div>
                    </div>
                    <div class="ar-strength-label" id="strengthLabel">Use 8+ chars with mix of letters, numbers, symbols</div>
                </div>

                <div class="ar-field">
                    <label for="inputRole">Select Role</label>
                    <div class="ar-input-wrap">
                        <i class="bx bx-user-pin ar-prefix-ic"></i>
                        <select class="ar-input ar-select" name="role" id="inputRole" required>
                            <option value="user" selected>User</option>
                            <option value="admin">Admin</option>
                        </select>
                    </div>
                </div>

                <div class="ar-field">
                    <label for="inputUserDesc">Note / Description <span style="color:#94a3b8;font-weight:400;">(optional)</span></label>
                    <div class="ar-input-wrap" style="align-items:flex-start;">
                        <i class="bx bx-note ar-prefix-ic" style="margin-top:12px;"></i>
                        <textarea class="ar-input" name="user_desc" id="inputUserDesc" rows="2" maxlength="1000"
                                  placeholder="What does this user do? e.g. Handles VKYC + verification" style="resize:vertical;padding-top:11px;"></textarea>
                    </div>
                </div>

                <?php
                    /* Permission picker — only meaningful when role=user.
                       The partial auto-hides when role=admin. */
                    $pp_selected_role    = 'user';
                    $pp_selected_perms   = [];                 // defaults: all views on
                    $pp_role_select_id   = 'inputRole';
                    $pp_field_name       = 'permissions[]';
                    $pp_default_views_on = true;
                    include __DIR__ . '/template/permission_picker.php';
                ?>

                <button type="submit" class="ar-btn" id="submitBtn">
                    <span>Create Account</span>
                    <i class="bx bx-right-arrow-alt"></i>
                </button>

                <div class="ar-footer">
                    Already have an account? <a href="admin_login.php">Sign in here</a>
                </div>

            </form>

        </div>
    </div>

</div>

<!-- SUCCESS OVERLAY -->
<div class="ar-success-overlay" id="successOverlay">
    <div class="ar-success-card">
        <div class="ar-success-icon"><i class="bx bx-check"></i></div>
        <h3>All set!</h3>
        <p id="successText">Registration successful. Redirecting…</p>
    </div>
</div>

<script>
/* form submit */
document.getElementById("registerForm").addEventListener("submit", function (e) {
    e.preventDefault();
    const btn = document.getElementById("submitBtn");
    const originalHtml = btn.innerHTML;
    btn.innerHTML = '<span class="spinner"></span><span>Creating account…</span>';
    btn.disabled = true;

    const formData = new FormData(this);

    fetch("auth/register_process.php", { method: "POST", body: formData })
        .then(res => res.json())
        .then(data => {
            if (data.status === "success") {
                document.getElementById("successText").innerText = data.message || "Registration successful. Redirecting…";
                document.getElementById("successOverlay").style.display = "flex";
                setTimeout(() => { window.location.href = data.redirect; }, 1800);
            } else {
                alert(data.message);
                btn.innerHTML = originalHtml;
                btn.disabled = false;
            }
        })
        .catch(() => {
            alert("Server error");
            btn.innerHTML = originalHtml;
            btn.disabled = false;
        });
});

/* password toggle */
document.addEventListener("DOMContentLoaded", function () {
    const wrap = document.getElementById("show_hide_password");
    const toggle = wrap.querySelector(".ar-password-toggle");
    const input = wrap.querySelector("input");
    const icon = toggle.querySelector("i");
    toggle.addEventListener("click", function (e) {
        e.preventDefault();
        if (input.type === "password") {
            input.type = "text";
            icon.classList.remove("bx-hide");
            icon.classList.add("bx-show");
        } else {
            input.type = "password";
            icon.classList.remove("bx-show");
            icon.classList.add("bx-hide");
        }
    });

    /* password strength */
    const pwd = document.getElementById("inputChoosePassword");
    const meter = document.getElementById("strengthMeter");
    const label = document.getElementById("strengthLabel");
    pwd.addEventListener("input", function () {
        const v = this.value;
        let score = 0;
        if (v.length >= 8)   score++;
        if (/[A-Z]/.test(v)) score++;
        if (/[0-9]/.test(v)) score++;
        if (/[^A-Za-z0-9]/.test(v)) score++;

        meter.className = "ar-strength s" + score;
        const labels = ["Use 8+ chars with mix of letters, numbers, symbols", "Weak", "Fair", "Good", "Strong"];
        const colors = ["#64748b", "#ef4444", "#f59e0b", "#3b82f6", "#16a34a"];
        label.innerText = labels[score];
        label.style.color = colors[score];
    });
});
</script>
