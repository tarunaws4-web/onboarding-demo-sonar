<?php
/**
 * ============================================================================
 *  Merchant Password Tool — admin-only emergency utility.
 *
 *  Workflow:
 *    1. Enter merchant_id → fetch + KMS-decrypt the whole merchant_info row.
 *    2. View all fields (with reveal-toggle for the password).
 *    3. Enter a new password → KMS-encrypts and overwrites the password column.
 *    4. Every change is audit-logged.
 *
 *  Access: admins always; non-admin users only with act_manage_users perm.
 *  Access via URL:  /uat-onboarding/merchant_password_tool.php
 * ============================================================================ */

include 'middleware.php';     // auth check + safe() + autoDecryptRow()
include 'db.php';
include __DIR__ . '/auth/kms/kms_config.php';
include __DIR__ . '/auth/kms/kms_helper.php';
include __DIR__ . '/audit/audit_helper.php';
require_once __DIR__ . '/lib/permissions_helper.php';
perm_ensure_schema();

/* 🔐 Admin-or-manage-users perm. (Sensitive — would normally be admin-only.) */
require_perm('act_manage_users', 'merchants-list.php');

$adminEmail = $_SESSION['user']['email'] ?? 'unknown';
$message    = null;     // ['type' => 'success'|'error', 'text' => string]

/* =========================
   🔄 POST: change password
========================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'change_password') {
    $tgtId       = trim($_POST['merchant_id'] ?? '');
    $newPassword = (string)($_POST['new_password'] ?? '');

    if ($tgtId === '') {
        $message = ['type' => 'error', 'text' => 'Merchant ID is required.'];
    } elseif (strlen($newPassword) < 8) {
        $message = ['type' => 'error', 'text' => 'Password must be at least 8 characters.'];
    } else {
        try {
            $encNew = encryptData($newPassword);
            $up = $mysqli->prepare("UPDATE merchant_info SET password = ? WHERE merchant_id = ? LIMIT 1");
            $up->bind_param("ss", $encNew, $tgtId);
            $up->execute();
            $changed = $up->affected_rows;
            $up->close();

            if ($changed > 0) {
                /* Audit — note: do NOT log the new password itself. */
                try {
                    createAuditLog(
                        $mysqli,
                        'MERCHANT_' . $tgtId,
                        $adminEmail,
                        'RESET_MERCHANT_PASSWORD',
                        'merchant_info',
                        $tgtId,
                        json_encode([
                            'merchant_id' => $tgtId,
                            'changed_by'  => $adminEmail,
                            'changed_at'  => date('Y-m-d H:i:s'),
                            'note'        => 'Password reset via merchant_password_tool.php'
                        ], JSON_UNESCAPED_UNICODE),
                        ''
                    );
                } catch (\Throwable $e) {
                    error_log('[merchant_password_tool audit] ' . $e->getMessage());
                }
                $message = ['type' => 'success', 'text' => "Password updated for merchant #$tgtId."];
            } else {
                $message = ['type' => 'error', 'text' => "No merchant found with ID '$tgtId'."];
            }
        } catch (\Throwable $e) {
            error_log('[merchant_password_tool update] ' . $e->getMessage());
            $message = ['type' => 'error', 'text' => 'Update failed (DB error).'];
        }
    }

    /* Carry the merchant_id forward so the same row reloads after redirect. */
    $merchant_id = $tgtId;
} else {
    /* GET: read merchant_id from query string. */
    $merchant_id = trim($_GET['id'] ?? $_GET['merchant_id'] ?? '');
}

/* =========================
   🔍 Fetch + decrypt
========================= */
$merchant     = null;
$plainFields  = [];
$plainPwd     = '';
if ($merchant_id !== '') {
    $st = $mysqli->prepare("SELECT * FROM merchant_info WHERE merchant_id = ? LIMIT 1");
    $st->bind_param("s", $merchant_id);
    $st->execute();
    $merchant = $st->get_result()->fetch_assoc();
    $st->close();

    if ($merchant) {
        /* Decrypt every field that's a KMS envelope; non-encrypted values pass through. */
        foreach ($merchant as $k => $v) {
            $plainFields[$k] = safe($v);
        }
        $plainPwd = (string)($plainFields['password'] ?? '');
    }
}
?>
<?php include 'template/header.php'; ?>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">

<style>
:root {
    --mp-ink: #0e1726;
    --mp-muted: #64748b;
    --mp-line: #e6eaf2;
    --mp-brand: #3b82f6;
    --mp-brand-dark: #1d4ed8;
}
body { font-family: 'Inter', -apple-system, sans-serif; background: #f4f6fb; }

/* breadcrumb */
.mp-bc { display: flex; align-items: center; gap: 8px; margin-bottom: 18px; font-weight: 700; font-size: 17px; color: var(--mp-ink); }
.mp-bc i { color: var(--mp-brand); }

/* shell */
.mp-shell { max-width: 980px; margin: 0 auto; }

/* search bar */
.mp-search-card {
    background: #fff; border: 1px solid var(--mp-line);
    border-radius: 16px; padding: 22px; margin-bottom: 22px;
    box-shadow: 0 2px 10px rgba(11,18,32,0.03);
}
.mp-search-card h3 {
    margin: 0 0 14px; font-size: 14px; font-weight: 800;
    text-transform: uppercase; letter-spacing: 0.7px; color: var(--mp-ink);
    display: flex; align-items: center; gap: 8px;
}
.mp-search-card h3 i { color: var(--mp-brand); font-size: 20px; }
.mp-search-row { display: flex; gap: 10px; align-items: stretch; }
.mp-search-input {
    flex: 1; height: 46px; padding: 0 16px;
    border: 1px solid var(--mp-line); border-radius: 10px;
    font-size: 14px; background: #f8fafc; color: var(--mp-ink);
    font-family: 'JetBrains Mono', Menlo, monospace;
    transition: 0.2s;
}
.mp-search-input:focus {
    outline: none; background: #fff;
    border-color: var(--mp-brand);
    box-shadow: 0 0 0 4px rgba(59,130,246,0.10);
}
.mp-search-btn {
    height: 46px; padding: 0 22px; border-radius: 10px;
    background: linear-gradient(135deg, var(--mp-brand), var(--mp-brand-dark));
    color: #fff; font-weight: 600; font-size: 14px;
    border: none; cursor: pointer; transition: 0.2s;
    display: inline-flex; align-items: center; gap: 8px;
    box-shadow: 0 6px 18px rgba(59,130,246,0.30);
}
.mp-search-btn:hover { transform: translateY(-1px); box-shadow: 0 10px 24px rgba(59,130,246,0.40); }
.mp-hint {
    font-size: 12px; color: var(--mp-muted); margin-top: 8px;
}

/* alert */
.mp-alert {
    border-radius: 12px; padding: 12px 16px; margin-bottom: 18px;
    display: flex; align-items: center; gap: 10px; font-size: 13.5px;
    font-weight: 500;
}
.mp-alert.ok    { background: #f0fdf4; color: #15803d; border: 1px solid #bbf7d0; }
.mp-alert.err   { background: #fef2f2; color: #b91c1c; border: 1px solid #fecaca; }
.mp-alert i { font-size: 18px; }

/* info card */
.mp-card {
    background: #fff; border: 1px solid var(--mp-line);
    border-radius: 16px; padding: 22px; margin-bottom: 18px;
    box-shadow: 0 2px 10px rgba(11,18,32,0.03);
}
.mp-card-head {
    display: flex; align-items: center; justify-content: space-between;
    padding-bottom: 14px; margin-bottom: 14px;
    border-bottom: 1px solid var(--mp-line);
}
.mp-card-title {
    font-size: 14px; font-weight: 800;
    text-transform: uppercase; letter-spacing: 0.7px; color: var(--mp-ink);
    display: flex; align-items: center; gap: 8px;
}
.mp-card-title i { color: var(--mp-brand); font-size: 20px; }
.mp-mid-pill {
    background: #eff6ff; color: #1d4ed8;
    border: 1px solid #bfdbfe;
    padding: 4px 12px; border-radius: 100px;
    font-family: 'JetBrains Mono', monospace;
    font-size: 11.5px; font-weight: 700;
}

/* field grid */
.mp-field-grid {
    display: grid; grid-template-columns: repeat(2, 1fr); gap: 10px 24px;
}
@media (max-width: 768px) { .mp-field-grid { grid-template-columns: 1fr; } }
.mp-field {
    display: flex; flex-direction: column; gap: 4px;
    padding: 10px 0; border-bottom: 1px dashed #f1f5f9;
}
.mp-field .lbl {
    font-size: 10.5px; font-weight: 700; text-transform: uppercase;
    letter-spacing: 0.8px; color: var(--mp-muted);
}
.mp-field .val {
    font-size: 13.5px; color: var(--mp-ink); word-break: break-word;
}
.mp-field .val.mono {
    font-family: 'JetBrains Mono', monospace; font-size: 12px;
    color: #475569;
}
.mp-field .val.empty { color: #94a3b8; font-style: italic; }

/* password block */
.mp-pwd-block {
    background: #fff7ed; border: 1px solid #fed7aa;
    border-radius: 12px; padding: 16px;
    margin-top: 4px;
}
.mp-pwd-row {
    display: flex; gap: 10px; align-items: center;
}
.mp-pwd-input-wrap {
    position: relative; flex: 1;
}
.mp-pwd-input {
    width: 100%; height: 44px; padding: 0 46px 0 14px;
    border: 1px solid #fdba74; border-radius: 10px;
    font-family: 'JetBrains Mono', monospace; font-size: 13px;
    background: #fff; color: #9a3412;
}
.mp-pwd-eye {
    position: absolute; right: 10px; top: 50%; transform: translateY(-50%);
    background: none; border: none; cursor: pointer; padding: 4px;
    color: #c2410c; font-size: 19px;
}
.mp-pwd-eye:hover { color: #9a3412; }
.mp-pwd-copy {
    height: 44px; padding: 0 16px; border-radius: 10px;
    background: #fff; color: #c2410c; border: 1px solid #fdba74;
    font-weight: 600; font-size: 13px; cursor: pointer;
    display: inline-flex; align-items: center; gap: 6px;
    transition: 0.2s;
}
.mp-pwd-copy:hover { background: #fff7ed; }
.mp-pwd-copy.copied { background: #16a34a; color: #fff; border-color: #16a34a; }

/* change-password section */
.mp-change-card {
    background: #fff; border: 1px solid var(--mp-line);
    border-radius: 16px; padding: 22px;
    box-shadow: 0 2px 10px rgba(11,18,32,0.03);
}
.mp-change-head {
    display: flex; align-items: center; gap: 10px;
    margin-bottom: 14px;
}
.mp-change-head .ic {
    width: 36px; height: 36px; border-radius: 10px;
    background: #fef2f2; color: #b91c1c;
    display: grid; place-items: center; font-size: 20px;
}
.mp-change-head .ttl {
    font-size: 14px; font-weight: 800;
    color: var(--mp-ink);
}
.mp-change-head .sub {
    font-size: 12px; color: var(--mp-muted);
    margin-top: 2px;
}
.mp-change-field {
    position: relative; margin-bottom: 14px;
}
.mp-change-input {
    width: 100%; height: 46px;
    padding: 0 46px 0 14px;
    border: 1px solid var(--mp-line); border-radius: 10px;
    font-size: 14px; background: #f8fafc; color: var(--mp-ink);
    font-family: 'JetBrains Mono', monospace;
}
.mp-change-input:focus {
    outline: none; background: #fff;
    border-color: var(--mp-brand);
    box-shadow: 0 0 0 4px rgba(59,130,246,0.10);
}
.mp-change-eye {
    position: absolute; right: 10px; top: 50%; transform: translateY(-50%);
    background: none; border: none; cursor: pointer; padding: 4px;
    color: #64748b; font-size: 19px;
}
.mp-change-help {
    font-size: 11.5px; color: var(--mp-muted);
    margin-bottom: 14px;
}
.mp-change-actions {
    display: flex; gap: 10px; justify-content: flex-end;
}
.mp-btn-cancel {
    height: 44px; padding: 0 18px; border-radius: 10px;
    background: #f1f5f9; color: #475569; border: 1px solid var(--mp-line);
    font-weight: 600; font-size: 13.5px; cursor: pointer;
    text-decoration: none; display: inline-flex; align-items: center; gap: 6px;
}
.mp-btn-cancel:hover { background: #e2e8f0; }
.mp-btn-save {
    height: 44px; padding: 0 22px; border-radius: 10px;
    background: linear-gradient(135deg, #ef4444, #dc2626);
    color: #fff; font-weight: 600; font-size: 13.5px;
    border: none; cursor: pointer; box-shadow: 0 6px 18px rgba(239,68,68,0.30);
    display: inline-flex; align-items: center; gap: 8px;
    transition: 0.2s;
}
.mp-btn-save:hover { transform: translateY(-1px); box-shadow: 0 10px 24px rgba(239,68,68,0.40); }

/* empty state */
.mp-empty {
    background: #fff; border: 2px dashed var(--mp-line);
    border-radius: 16px; padding: 50px 20px;
    text-align: center; color: var(--mp-muted);
}
.mp-empty i { font-size: 48px; color: #cbd5e1; margin-bottom: 12px; display: block; }
.mp-empty .ttl { font-size: 15px; font-weight: 700; color: var(--mp-ink); margin-bottom: 4px; }
.mp-empty .sub { font-size: 12.5px; }
</style>

<div class="wrapper">
    <?php include 'template/sidebar-header.php'; ?>

    <div class="page-wrapper">
        <div class="page-content">

            <div class="mp-bc">
                <i class="bx bx-key"></i> Merchant Password Tool
            </div>

            <div class="mp-shell">

                <?php if ($message): ?>
                    <div class="mp-alert <?= $message['type'] === 'success' ? 'ok' : 'err' ?>">
                        <i class="bx <?= $message['type'] === 'success' ? 'bx-check-circle' : 'bx-error-circle' ?>"></i>
                        <?= htmlspecialchars($message['text']) ?>
                    </div>
                <?php endif; ?>

                <!-- Search -->
                <div class="mp-search-card">
                    <h3><i class="bx bx-search-alt"></i> Lookup Merchant</h3>
                    <form method="GET" action="merchant_password_tool.php">
                        <div class="mp-search-row">
                            <input type="text"
                                   class="mp-search-input"
                                   name="id"
                                   value="<?= htmlspecialchars($merchant_id) ?>"
                                   placeholder="Enter merchant_id (e.g. 42)"
                                   autocomplete="off" autofocus>
                            <button type="submit" class="mp-search-btn">
                                <i class="bx bx-search"></i> Fetch
                            </button>
                        </div>
                        <p class="mp-hint">Decrypts all KMS-encrypted fields and lets you reset the password.</p>
                    </form>
                </div>

                <?php if ($merchant_id !== '' && !$merchant): ?>
                    <div class="mp-empty">
                        <i class="bx bx-user-x"></i>
                        <div class="ttl">No merchant found with ID "<?= htmlspecialchars($merchant_id) ?>"</div>
                        <div class="sub">Double-check the ID and try again.</div>
                    </div>
                <?php elseif ($merchant): ?>

                    <!-- Info card -->
                    <div class="mp-card">
                        <div class="mp-card-head">
                            <div class="mp-card-title"><i class="bx bx-user-circle"></i> Merchant Information</div>
                            <span class="mp-mid-pill">ID #<?= htmlspecialchars($plainFields['merchant_id'] ?? '') ?></span>
                        </div>

                        <div class="mp-field-grid">
                            <?php
                                /* Order: friendly first, technical/audit at the end. Skip password — shown below. */
                                $preferredOrder = [
                                    'merchant_id', 'username', 'email', 'phone',
                                    'application_id', 'date',
                                    'email_hash', 'phone_hash',
                                    'merchant_blocked', 'blocked_at', 'block_reason', 'blocked_by_admin',
                                    'merchant_create_pg', 'merchant_create_pg_msg', 'merchant_create_pg_at',
                                ];
                                /* Build display list: preferred first, then any remaining columns (except password + full-response blob). */
                                $hidden = ['password', 'merchant_create_pg_response'];
                                $allKeys = array_keys($plainFields);
                                $remaining = array_diff($allKeys, $preferredOrder, $hidden);
                                $displayKeys = array_merge(
                                    array_intersect($preferredOrder, $allKeys),
                                    $remaining
                                );
                                foreach ($displayKeys as $k):
                                    if (in_array($k, $hidden, true)) continue;
                                    $v = $plainFields[$k] ?? '';
                                    $isEmpty = ($v === '' || $v === null);
                                    $isMono = in_array($k, ['merchant_id','application_id','email_hash','phone_hash','phone'], true);
                                    $label = ucwords(str_replace('_', ' ', $k));
                            ?>
                                <div class="mp-field">
                                    <span class="lbl"><?= htmlspecialchars($label) ?></span>
                                    <?php if ($isEmpty): ?>
                                        <span class="val empty">—</span>
                                    <?php else: ?>
                                        <span class="val <?= $isMono ? 'mono' : '' ?>"><?= htmlspecialchars((string)$v) ?></span>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <!-- Current password card -->
                    <div class="mp-card">
                        <div class="mp-card-head">
                            <div class="mp-card-title"><i class="bx bx-lock-alt"></i> Current Password (KMS-decrypted)</div>
                        </div>

                        <?php if ($plainPwd === ''): ?>
                            <div class="mp-alert err" style="margin: 0;">
                                <i class="bx bx-error-circle"></i>
                                Could not decrypt — password column is empty, or row is from before the KMS switch.
                            </div>
                        <?php else: ?>
                            <div class="mp-pwd-block">
                                <div class="mp-pwd-row">
                                    <div class="mp-pwd-input-wrap">
                                        <input type="password"
                                               class="mp-pwd-input"
                                               id="currentPwdField"
                                               value="<?= htmlspecialchars($plainPwd) ?>"
                                               readonly>
                                        <button type="button" class="mp-pwd-eye" id="togglePwdEye" title="Show / hide">
                                            <i class="bx bx-hide"></i>
                                        </button>
                                    </div>
                                    <button type="button" class="mp-pwd-copy" id="copyPwdBtn">
                                        <i class="bx bx-copy"></i> Copy
                                    </button>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- Change password card -->
                    <div class="mp-change-card">
                        <div class="mp-change-head">
                            <div class="ic"><i class="bx bx-refresh"></i></div>
                            <div>
                                <div class="ttl">Reset Password</div>
                                <div class="sub">Will be KMS-encrypted before saving. Action is audit-logged.</div>
                            </div>
                        </div>

                        <form method="POST" action="merchant_password_tool.php" onsubmit="return confirm('Reset password for merchant #<?= htmlspecialchars($plainFields['merchant_id'] ?? '', ENT_QUOTES) ?>?')">
                            <input type="hidden" name="action"      value="change_password">
                            <input type="hidden" name="merchant_id" value="<?= htmlspecialchars($plainFields['merchant_id'] ?? '', ENT_QUOTES) ?>">

                            <div class="mp-change-field">
                                <input type="password"
                                       name="new_password"
                                       id="newPwdInput"
                                       class="mp-change-input"
                                       placeholder="Enter new password (min 8 chars)"
                                       minlength="8"
                                       required
                                       autocomplete="new-password">
                                <button type="button" class="mp-change-eye" id="toggleNewPwdEye" title="Show / hide">
                                    <i class="bx bx-hide"></i>
                                </button>
                            </div>
                            <div class="mp-change-help">
                                Minimum 8 characters. The merchant will be able to log in with this password immediately.
                            </div>
                            <div class="mp-change-actions">
                                <a href="merchant_password_tool.php" class="mp-btn-cancel">
                                    <i class="bx bx-x"></i> Cancel
                                </a>
                                <button type="submit" class="mp-btn-save">
                                    <i class="bx bx-save"></i> Reset Password
                                </button>
                            </div>
                        </form>
                    </div>

                <?php else: ?>
                    <div class="mp-empty">
                        <i class="bx bx-search-alt-2"></i>
                        <div class="ttl">Enter a merchant ID above</div>
                        <div class="sub">All KMS-encrypted fields will be decrypted and shown here.</div>
                    </div>
                <?php endif; ?>

            </div>
        </div>
    </div>
</div>

<script>
/* Show/hide current password */
(function () {
    const fld = document.getElementById('currentPwdField');
    const btn = document.getElementById('togglePwdEye');
    if (!fld || !btn) return;
    btn.addEventListener('click', () => {
        const isHidden = fld.type === 'password';
        fld.type = isHidden ? 'text' : 'password';
        btn.querySelector('i').className = isHidden ? 'bx bx-show' : 'bx bx-hide';
    });
})();

/* Copy current password */
(function () {
    const btn = document.getElementById('copyPwdBtn');
    const fld = document.getElementById('currentPwdField');
    if (!btn || !fld) return;
    btn.addEventListener('click', async () => {
        const text = fld.value || '';
        try {
            await navigator.clipboard.writeText(text);
        } catch (e) {
            const ta = document.createElement('textarea');
            ta.value = text; ta.style.position = 'fixed'; ta.style.opacity = '0';
            document.body.appendChild(ta); ta.select();
            try { document.execCommand('copy'); } catch (e2) {}
            document.body.removeChild(ta);
        }
        btn.classList.add('copied');
        const orig = btn.innerHTML;
        btn.innerHTML = "<i class='bx bx-check'></i> Copied";
        setTimeout(() => { btn.classList.remove('copied'); btn.innerHTML = orig; }, 1500);
    });
})();

/* Show/hide new password input */
(function () {
    const inp = document.getElementById('newPwdInput');
    const btn = document.getElementById('toggleNewPwdEye');
    if (!inp || !btn) return;
    btn.addEventListener('click', () => {
        const isHidden = inp.type === 'password';
        inp.type = isHidden ? 'text' : 'password';
        btn.querySelector('i').className = isHidden ? 'bx bx-show' : 'bx bx-hide';
    });
})();
</script>
