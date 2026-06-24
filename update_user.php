<?php
session_start();

require_once './db.php';
include 'middleware.php';

if (!isset($_SESSION['user']) || !is_array($_SESSION['user'])) {
    header("Location: admin_login.php");
    exit();
}

require_once __DIR__ . '/lib/permissions_helper.php';
perm_ensure_schema();
require_perm('act_manage_users', 'user.php');

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$currentAdminId = (int)($_SESSION['user']['id'] ?? 0);
$isSelfEdit = ($id > 0 && $id === $currentAdminId);

$username = $email = $password = $role = "";
$permsJsonExisting = null;
$userDesc = '';
try { @mysqli_query($mysqli, "ALTER TABLE users ADD COLUMN user_desc TEXT NULL"); } catch (\Throwable $e) {}
if ($id > 0) {
    $stmt = $mysqli->prepare("SELECT username, email, password, role, permissions, user_desc FROM users WHERE id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $stmt->bind_result($username, $email, $password, $role, $permsJsonExisting, $userDescRaw);
    $stmt->fetch();
    $stmt->close();
    $userDesc = (string) $userDescRaw;
}

/* 🔥 KMS auto-decrypt */
$username = safe($username);
$email    = safe($email);

/* permissions for the target user → array for the picker. Admin role = no toggles
   needed (admin bypasses), but we still default the picker to all-views-on so
   if you flip role → user, sane defaults show up. */
$existingPerms = perm_decode($permsJsonExisting ?? '');
?>

<?php include 'template/header.php'; ?>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">

<style>
    :root {
        --uu-ink: #0e1726;
        --uu-muted: #64748b;
        --uu-line: #e6eaf2;
        --uu-brand: #3b82f6;
    }
    body { font-family: 'Inter', -apple-system, sans-serif; background: #f4f6fb; margin: 0; }
    .uu-shell { height: 100vh; display: grid; grid-template-columns: 1.05fr 1fr; background: #fff; overflow: hidden; }

    /* RIGHT — gradient-mesh brand panel (violet / fuchsia / cyan) */
    .uu-brand-side {
        order: 1;
        position: relative; overflow: hidden;
        color: #fff;
        display: flex; flex-direction: column; justify-content: space-between;
        padding: 50px 60px;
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
    .uu-brand-side::before {
        content: ''; position: absolute; inset: 0;
        background:
            linear-gradient(140deg, rgba(8,20,30,0.46) 0%, rgba(13,59,74,0.28) 45%, rgba(30,27,75,0.42) 100%),
            url('assets/images/peacock4.png') center / cover no-repeat;
        z-index: 0; pointer-events: none;
    }
    .uu-brand-side::after {
        content: ''; position: absolute;
        bottom: -130px; left: -130px; width: 400px; height: 400px;
        background: radial-gradient(circle, rgba(139,92,246,0.30) 0%, transparent 70%);
        border-radius: 50%; z-index: 0; pointer-events: none;
    }
    .uu-brand-side > * { position: relative; z-index: 2; }
    .uu-logo img { height: 30px; filter: brightness(0) invert(1); }

    .uu-hero { margin-top: auto; }
    .uu-eyebrow { font-size: 12px; letter-spacing: 1.5px; text-transform: uppercase; color: #5eead4; font-weight: 700; margin-bottom: 12px; }
    .uu-title { font-size: 38px; font-weight: 800; line-height: 1.1; margin: 0 0 14px; letter-spacing: -0.5px; color: #fff; }
    .uu-title .accent { background: linear-gradient(135deg,#2dd4bf 0%,#22d3ee 45%,#a78bfa 100%); -webkit-background-clip: text; background-clip: text; color: transparent; }
    .uu-sub { font-size: 14.5px; color: #cbd5e1; line-height: 1.6; max-width: 460px; margin: 0 0 26px; }
    .uu-feat-list { display: grid; gap: 10px; max-width: 440px; margin-bottom: 30px; }
    .uu-feat { display: flex; align-items: center; gap: 12px; padding: 11px 16px; background: rgba(255,255,255,0.07); backdrop-filter: blur(20px); border: 1px solid rgba(255,255,255,0.14); border-radius: 12px; font-size: 13px; }
    .uu-feat-ic { width: 32px; height: 32px; border-radius: 9px; background: rgba(45,212,191,0.20); color: #99f6e4; display: grid; place-items: center; font-size: 17px; flex-shrink: 0; }
    .uu-feat-text b { display: block; font-weight: 700; color: #fff; font-size: 13px; }
    .uu-feat-text span { font-size: 11.5px; color: #99e6dd; }
    .uu-bottom { font-size: 11.5px; color: #7dd3c8; }

    /* LEFT — form panel (scrollable) */
    .uu-form-side { order: 2; display: flex; align-items: flex-start; justify-content: center; padding: 40px 50px; height: 100vh; overflow-y: auto; }
    .uu-form-wrap { width: 100%; max-width: 540px; margin: auto 0; }
    .uu-form-head { text-align: center; margin-bottom: 24px; }
    .uu-form-head .badge-edit {
        display: inline-flex; align-items: center; gap: 6px;
        font-size: 10.5px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.8px;
        color: #1d4ed8; background: #dbeafe; padding: 4px 12px; border-radius: 100px; margin-bottom: 12px;
    }
    .uu-form-head h2 { font-size: 26px; font-weight: 800; color: var(--uu-ink); margin: 0 0 6px; letter-spacing: -0.5px; }
    .uu-form-head p { color: var(--uu-muted); font-size: 13.5px; margin: 0; }

    .uu-field { margin-bottom: 16px; }
    .uu-field label { display: block; font-size: 12px; font-weight: 600; color: var(--uu-ink); margin-bottom: 6px; }
    .uu-input-wrap { position: relative; }
    .uu-input-wrap .ic-prefix { position: absolute; left: 14px; top: 50%; transform: translateY(-50%); color: #94a3b8; font-size: 18px; pointer-events: none; }
    .uu-input, .uu-select {
        width: 100%; height: 46px; padding: 0 14px 0 42px;
        border: 1px solid var(--uu-line); border-radius: 10px;
        font-size: 14px; background: #f8fafc; color: var(--uu-ink);
        font-family: inherit; transition: 0.2s;
    }
    .uu-input:focus, .uu-select:focus {
        outline: none; background: #fff; border-color: var(--uu-brand);
        box-shadow: 0 0 0 4px rgba(59,130,246,0.10);
    }
    .uu-select {
        appearance: none;
        background-image: url("data:image/svg+xml;utf8,<svg xmlns=\'http://www.w3.org/2000/svg\' fill=\'%2364748b\' width=\'16\' height=\'16\' viewBox=\'0 0 24 24\'><path d=\'M7 10l5 5 5-5z\'/></svg>");
        background-repeat: no-repeat;
        background-position: right 14px center;
        padding-right: 36px;
    }
    .uu-pwd-toggle {
        position: absolute; right: 14px; top: 50%; transform: translateY(-50%);
        color: #94a3b8; font-size: 18px; cursor: pointer;
        background: none; border: none; padding: 4px;
    }
    .uu-pwd-toggle:hover { color: var(--uu-brand); }

    /* PASSWORD strength meter */
    .uu-strength { margin-top: 8px; display: flex; gap: 4px; }
    .uu-strength-bar { flex: 1; height: 4px; border-radius: 4px; background: #e6eaf2; transition: 0.3s ease; }
    .uu-strength.s1 .uu-strength-bar:nth-child(-n+1) { background: #ef4444; }
    .uu-strength.s2 .uu-strength-bar:nth-child(-n+2) { background: #f59e0b; }
    .uu-strength.s3 .uu-strength-bar:nth-child(-n+3) { background: #3b82f6; }
    .uu-strength.s4 .uu-strength-bar:nth-child(-n+4) { background: #16a34a; }
    .uu-strength-label { font-size: 11px; color: var(--uu-muted); margin-top: 4px; text-align: right; font-weight: 600; }
    .uu-pwd-hint { font-size: 11px; color: #94a3b8; margin-top: 6px; }

    .uu-id-pill {
        display: inline-flex; align-items: center; gap: 6px;
        background: #f1f5f9; color: #475569;
        padding: 5px 12px; border-radius: 100px;
        font-size: 11.5px; font-weight: 600; margin-bottom: 14px;
        font-family: 'JetBrains Mono', monospace;
    }
    .uu-self-tag {
        display: inline-block; margin-left: 6px;
        padding: 2px 8px; background: #dcfce7; color: #15803d;
        font-size: 9.5px; font-weight: 800; letter-spacing: 0.6px;
        border-radius: 100px; text-transform: uppercase;
    }

    .uu-btn {
        width: 100%; height: 48px; border-radius: 10px;
        background: linear-gradient(135deg, #3b82f6, #1d4ed8);
        color: #fff; font-weight: 600; font-size: 14.5px;
        border: none; cursor: pointer; transition: 0.2s;
        display: inline-flex; align-items: center; justify-content: center; gap: 8px;
        box-shadow: 0 6px 18px rgba(59,130,246,0.30);
        margin-top: 6px;
    }
    .uu-btn:hover { transform: translateY(-1px); box-shadow: 0 10px 24px rgba(59,130,246,0.40); }

    .uu-divider {
        display: flex; align-items: center; gap: 10px;
        margin: 22px 0 18px;
        color: #94a3b8; font-size: 11px; font-weight: 700;
        text-transform: uppercase; letter-spacing: 1px;
    }
    .uu-divider::before, .uu-divider::after {
        content: ""; flex: 1; height: 1px; background: var(--uu-line);
    }

    .uu-danger-zone {
        border: 1px dashed #fecaca;
        background: #fffafa;
        border-radius: 12px;
        padding: 16px 18px;
    }
    .uu-danger-zone .dz-title {
        font-size: 11.5px; font-weight: 800; color: #b91c1c;
        text-transform: uppercase; letter-spacing: 0.6px;
        margin-bottom: 6px;
        display: flex; align-items: center; gap: 6px;
    }
    .uu-danger-zone .dz-desc {
        font-size: 12.5px; color: #64748b; margin-bottom: 12px; line-height: 1.5;
    }
    .uu-delete-btn {
        display: inline-flex; align-items: center; gap: 6px;
        padding: 9px 18px; border-radius: 10px;
        background: #fee2e2; color: #b91c1c;
        font-weight: 700; font-size: 13px;
        border: 1px solid #fca5a5; cursor: pointer;
        transition: 0.2s;
    }
    .uu-delete-btn:hover {
        background: #b91c1c; color: #fff; border-color: #b91c1c;
    }
    .uu-delete-btn[disabled] {
        background: #f1f5f9 !important; color: #94a3b8 !important;
        border-color: #e2e8f0 !important; cursor: not-allowed;
    }

    .uu-cancel { display: block; text-align: center; margin-top: 14px; font-size: 13px; color: var(--uu-muted); text-decoration: none; }
    .uu-cancel:hover { color: var(--uu-brand); }

    /* DELETE MODAL */
    .uu-modal {
        position: fixed; inset: 0;
        background: rgba(11, 18, 32, 0.6);
        backdrop-filter: blur(8px);
        z-index: 9999; display: none;
        align-items: center; justify-content: center;
    }
    .uu-modal.show { display: flex; }
    .uu-modal-card {
        background: #fff; border-radius: 18px; padding: 30px;
        width: 95%; max-width: 420px;
        box-shadow: 0 30px 80px rgba(0,0,0,0.25);
        animation: uuPop 0.3s ease;
    }
    @keyframes uuPop {
        from { transform: scale(0.85); opacity: 0; }
        to { transform: scale(1); opacity: 1; }
    }
    .uu-modal-ic {
        width: 64px; height: 64px; border-radius: 50%;
        background: linear-gradient(135deg, #fee2e2, #fecaca);
        color: #dc2626; display: grid; place-items: center;
        font-size: 32px; margin: 0 auto 18px;
    }
    .uu-modal-card h3 {
        font-size: 20px; font-weight: 800; color: var(--uu-ink);
        margin: 0 0 6px; text-align: center;
    }
    .uu-modal-card .modal-sub {
        color: var(--uu-muted); font-size: 13.5px; text-align: center;
        margin: 0 0 20px; line-height: 1.5;
    }
    .uu-modal-card .modal-target {
        background: #fef2f2; border: 1px solid #fecaca;
        color: #b91c1c; padding: 8px 14px;
        border-radius: 10px; text-align: center;
        font-size: 12.5px; font-weight: 600; margin-bottom: 18px;
    }
    .modal-error {
        background: #fef2f2; border-left: 3px solid #ef4444;
        color: #b91c1c; padding: 9px 12px; border-radius: 8px;
        font-size: 12.5px; margin-bottom: 14px; display: none;
    }
    .modal-error.show { display: block; }
    .modal-actions { display: flex; gap: 10px; }
    .modal-btn {
        flex: 1; padding: 12px; border-radius: 10px;
        font-weight: 600; font-size: 14px; border: 1px solid transparent;
        cursor: pointer; transition: 0.2s;
        display: inline-flex; align-items: center; justify-content: center; gap: 6px;
    }
    .modal-btn-cancel { background: #f1f5f9; color: #475569; border-color: #e2e8f0; }
    .modal-btn-cancel:hover { background: #e2e8f0; }
    .modal-btn-delete {
        background: linear-gradient(135deg, #ef4444, #dc2626); color: #fff;
        box-shadow: 0 6px 18px rgba(239,68,68,0.30);
    }
    .modal-btn-delete:hover { transform: translateY(-1px); box-shadow: 0 10px 24px rgba(239,68,68,0.40); }
    .modal-btn-delete:disabled { opacity: 0.7; cursor: not-allowed; transform: none; }
    .modal-spinner {
        width: 14px; height: 14px;
        border: 2px solid rgba(255,255,255,0.4); border-top-color: #fff;
        border-radius: 50%; animation: uuSpin 0.7s linear infinite;
    }
    @keyframes uuSpin { to { transform: rotate(360deg); } }

    @media (max-width: 991px) {
        .uu-shell { grid-template-columns: 1fr; }
        .uu-brand-side { display: none; }
        .uu-form-side { padding: 30px 20px; min-height: 100vh; }
    }
</style>

<div class="uu-shell">

    <!-- LEFT — Brand -->
    <div class="uu-brand-side">
        <div class="uu-logo"><img src="assets/images/imoneypaylogo.png" alt="iMoneyPG"></div>

        <div class="uu-hero">
            <p class="uu-eyebrow">User Management</p>
            <h1 class="uu-title">Update access &amp; <span class="accent">control</span></h1>
            <p class="uu-sub">Manage user roles and update access rights. Every change is audit-logged for compliance.</p>

            <div class="uu-feat-list">
                <div class="uu-feat">
                    <div class="uu-feat-ic"><i class="bx bx-user-pin"></i></div>
                    <div class="uu-feat-text">
                        <b>Role-based access</b>
                        <span>Admin or User — granular control</span>
                    </div>
                </div>
                <div class="uu-feat">
                    <div class="uu-feat-ic"><i class="bx bx-history"></i></div>
                    <div class="uu-feat-text">
                        <b>Audit trail</b>
                        <span>Every edit tracked with admin + timestamp</span>
                    </div>
                </div>
                <div class="uu-feat">
                    <div class="uu-feat-ic"><i class="bx bx-lock-alt"></i></div>
                    <div class="uu-feat-text">
                        <b>KMS-encrypted</b>
                        <span>All user data encrypted at rest</span>
                    </div>
                </div>
            </div>
        </div>

        <div class="uu-bottom">© <?= date('Y') ?> iMoneyPG · Admin Console</div>
    </div>

    <!-- RIGHT — Form -->
    <div class="uu-form-side">
        <div class="uu-form-wrap">

            <div class="uu-form-head">
                <span class="badge-edit"><i class="bx bxs-edit"></i> Update User</span>
                <h2>Edit User Details</h2>
                <p>Modify access &amp; role for the selected user</p>
            </div>

            <?php if ($id > 0): ?>
                <div class="uu-id-pill">
                    <i class="bx bx-id-card"></i> User ID: #<?= htmlspecialchars($id) ?>
                    <?php if ($isSelfEdit): ?><span class="uu-self-tag">You</span><?php endif; ?>
                </div>
            <?php endif; ?>

            <form action="update_user_confirm.php" method="POST" autocomplete="off" id="uuForm">

                <input type="hidden" name="id" value="<?= htmlspecialchars($id) ?>">

                <div class="uu-field">
                    <label for="inputUsername">Username</label>
                    <div class="uu-input-wrap">
                        <i class="bx bx-user ic-prefix"></i>
                        <input type="text" class="uu-input" name="username" id="inputUsername"
                               placeholder="John Doe"
                               value="<?= htmlspecialchars($username) ?>"
                               autocomplete="off" autocorrect="off" autocapitalize="words" spellcheck="false">
                    </div>
                </div>

                <div class="uu-field">
                    <label for="inputEmailAddress">Email Address</label>
                    <div class="uu-input-wrap">
                        <i class="bx bx-envelope ic-prefix"></i>
                        <input type="email" class="uu-input" name="email" id="inputEmailAddress"
                               placeholder="example@user.com"
                               value="<?= htmlspecialchars($email) ?>"
                               autocomplete="off" autocorrect="off" autocapitalize="off" spellcheck="false">
                    </div>
                </div>

                <div class="uu-field">
                    <label for="inputRole">Select Role</label>
                    <div class="uu-input-wrap">
                        <i class="bx bx-user-pin ic-prefix"></i>
                        <select class="uu-input uu-select" name="role" id="inputRole" required>
                            <option value="user"  <?= ($role === 'user')  ? 'selected' : '' ?>>User</option>
                            <option value="admin" <?= ($role === 'admin') ? 'selected' : '' ?>>Admin</option>
                        </select>
                    </div>
                </div>

                <div class="uu-field">
                    <label for="inputUserDesc">Note / Description <span style="color:#94a3b8;font-weight:400;">(optional)</span></label>
                    <div class="uu-input-wrap" style="align-items:flex-start;">
                        <i class="bx bx-note ic-prefix" style="margin-top:12px;"></i>
                        <textarea class="uu-input" name="user_desc" id="inputUserDesc" rows="2" maxlength="1000"
                                  placeholder="What does this user do?" style="resize:vertical;padding-top:11px;"><?= htmlspecialchars($userDesc) ?></textarea>
                    </div>
                </div>

                <?php
                    /* Permission picker — same partial as admin_register.php.
                       Hidden automatically when role=admin. */
                    $pp_selected_role    = $role ?: 'user';
                    $pp_selected_perms   = $existingPerms;
                    $pp_role_select_id   = 'inputRole';
                    $pp_field_name       = 'permissions[]';
                    $pp_default_views_on = empty($existingPerms);  // only seed defaults if blank
                    include __DIR__ . '/template/permission_picker.php';
                ?>

                <!-- 🔑 OPTIONAL PASSWORD CHANGE -->
                <div class="uu-divider">Change Password (optional)</div>

                <div class="uu-field">
                    <label for="inputPassword">New Password</label>
                    <div class="uu-input-wrap" id="show_hide_password">
                        <i class="bx bx-lock-alt ic-prefix"></i>
                        <input type="password" class="uu-input" name="password" id="inputPassword"
                               placeholder="Leave blank to keep current password"
                               autocomplete="new-password" autocorrect="off" autocapitalize="off" spellcheck="false">
                        <button type="button" class="uu-pwd-toggle"><i class="bx bx-hide"></i></button>
                    </div>
                    <div class="uu-strength" id="strengthMeter">
                        <div class="uu-strength-bar"></div>
                        <div class="uu-strength-bar"></div>
                        <div class="uu-strength-bar"></div>
                        <div class="uu-strength-bar"></div>
                    </div>
                    <div class="uu-strength-label" id="strengthLabel">Leave blank to keep current password</div>
                </div>

                <button type="submit" class="uu-btn">
                    <i class="bx bx-save"></i> Save Changes
                </button>

                <a href="user.php" class="uu-cancel">← Cancel and back to user list</a>

            </form>

            <!-- 🚨 DANGER ZONE -->
            <div class="uu-divider">Danger Zone</div>

            <div class="uu-danger-zone">
                <div class="dz-title"><i class="bx bxs-error"></i> Delete this user</div>
                <div class="dz-desc">
                    Permanently delete this user account. This action cannot be undone.
                    <?php if ($isSelfEdit): ?>
                        <br><b style="color:#b91c1c">⚠ You cannot delete your own account.</b>
                    <?php endif; ?>
                </div>
                <button type="button" class="uu-delete-btn"
                        onclick="openDeleteModal()"
                        <?= $isSelfEdit ? 'disabled' : '' ?>>
                    <i class="bx bxs-trash"></i> Delete User
                </button>
            </div>

        </div>
    </div>
</div>

<!-- ============ DELETE MODAL ============ -->
<div class="uu-modal" id="deleteModal">
    <div class="uu-modal-card">
        <div class="uu-modal-ic"><i class="bx bxs-error"></i></div>
        <h3>Permanently Delete User?</h3>
        <p class="modal-sub">
            This action is <b>irreversible</b>. Confirm by entering <b>your admin password</b>.
        </p>
        <div class="modal-target">
            <?= htmlspecialchars($username ?: 'User') ?> · <?= htmlspecialchars($email) ?> (ID #<?= htmlspecialchars($id) ?>)
        </div>
        <div class="modal-error" id="modalError"></div>
        <div class="uu-input-wrap" style="margin-bottom:14px">
            <i class="bx bx-lock-alt ic-prefix"></i>
            <input type="password" class="uu-input" id="adminPassword"
                   placeholder="Enter your admin password" autocomplete="new-password">
        </div>
        <div class="modal-actions">
            <button type="button" class="modal-btn modal-btn-cancel" onclick="closeDeleteModal()">Cancel</button>
            <button type="button" class="modal-btn modal-btn-delete" id="confirmDeleteBtn" onclick="confirmDelete()">
                <i class="bx bxs-trash"></i> Delete Forever
            </button>
        </div>
    </div>
</div>

<script>
    /* PASSWORD strength + toggle */
    document.addEventListener("DOMContentLoaded", function () {
        const wrap = document.getElementById("show_hide_password");
        if (wrap) {
            const toggle = wrap.querySelector(".uu-pwd-toggle");
            const input  = wrap.querySelector("input");
            const icon   = toggle.querySelector("i");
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
        }

        const pwd   = document.getElementById("inputPassword");
        const meter = document.getElementById("strengthMeter");
        const label = document.getElementById("strengthLabel");
        if (pwd && meter && label) {
            pwd.addEventListener("input", function () {
                const v = this.value;
                if (v === '') {
                    meter.className = "uu-strength";
                    label.innerText = "Leave blank to keep current password";
                    label.style.color = '#94a3b8';
                    return;
                }
                let score = 0;
                if (v.length >= 8)   score++;
                if (/[A-Z]/.test(v)) score++;
                if (/[0-9]/.test(v)) score++;
                if (/[^A-Za-z0-9]/.test(v)) score++;

                meter.className = "uu-strength s" + score;
                const labels = ["Weak", "Weak", "Fair", "Good", "Strong"];
                const colors = ["#ef4444", "#ef4444", "#f59e0b", "#3b82f6", "#16a34a"];
                label.innerText = labels[score];
                label.style.color = colors[score];
            });
        }
    });

    /* DELETE modal */
    function openDeleteModal() {
        document.getElementById("adminPassword").value = "";
        document.getElementById("modalError").classList.remove("show");
        document.getElementById("modalError").innerText = "";
        document.getElementById("deleteModal").classList.add("show");
        setTimeout(() => document.getElementById("adminPassword").focus(), 200);
    }
    function closeDeleteModal() {
        document.getElementById("deleteModal").classList.remove("show");
    }
    function showModalError(msg) {
        const e = document.getElementById("modalError");
        e.innerText = msg;
        e.classList.add("show");
    }
    function confirmDelete() {
        const pwd = document.getElementById("adminPassword").value.trim();
        if (!pwd) { showModalError("Please enter your admin password"); return; }

        const btn = document.getElementById("confirmDeleteBtn");
        const orig = btn.innerHTML;
        btn.innerHTML = '<span class="modal-spinner"></span> Deleting…';
        btn.disabled = true;

        const fd = new FormData();
        fd.append("id", <?= (int)$id ?>);
        fd.append("password", pwd);

        fetch("delete_user.php", { method: "POST", body: fd })
            .then(r => r.json())
            .then(d => {
                if (d.status === "success") {
                    btn.innerHTML = '<i class="bx bx-check"></i> Deleted';
                    setTimeout(() => { window.location.href = "user.php?deleted=1"; }, 500);
                } else {
                    showModalError(d.message || "Delete failed");
                    btn.innerHTML = orig;
                    btn.disabled = false;
                }
            })
            .catch(() => {
                showModalError("Server error");
                btn.innerHTML = orig;
                btn.disabled = false;
            });
    }

    document.getElementById("adminPassword").addEventListener("keyup", function (e) {
        if (e.key === "Enter") confirmDelete();
    });
    document.addEventListener("keyup", function (e) {
        if (e.key === "Escape" && document.getElementById("deleteModal").classList.contains("show")) {
            closeDeleteModal();
        }
    });
</script>
