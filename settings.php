<?php
/* ============================================================================
 *  Application Settings — admin-only control panel.
 *  Reads/writes to app_settings table. Provides toggles for maintenance mode,
 *  entity types, verification, PG push, security, notifications, uploads.
 * ============================================================================ */

include 'db.php';
session_start();

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

if (!isset($_SESSION['user'])) {
    header("Location: index.php");
    exit;
}

require_once __DIR__ . '/lib/permissions_helper.php';
perm_ensure_schema();
require_perm('view_settings', 'merchants-list.php');
$canModifySettings = has_perm('act_modify_settings');

require_once __DIR__ . '/lib/admin_session_guard.php';
include __DIR__ . '/audit/audit_helper.php';

$adminEmail = $_SESSION['user']['email'] ?? 'unknown';

/* ===== Defaults — used when no row exists yet ===== */
$DEFAULTS = [
    // General
    'maintenance_mode'          => 'off',
    'registration_open'         => 'on',
    'enable_add_merchant'       => 'off',   // master switch for the "Add Merchant" tool (no-OTP)
    'app_name'                  => 'iMoneyPG',
    'support_email'             => 'support@imoneypg.com',
    'support_phone'             => '',

    // Entity types (comma list of enabled values)
    'entity_enabled'            => 'Pvt Ltd,Public Ltd,LLP,Proprietorship,Partnership,Trust,Society',

    // Verification
    'pan_verification_required' => 'on',
    'gst_verification_required' => 'on',
    'pep_screening_enabled'     => 'on',
    'bank_verification_method'  => 'penny_drop', // penny_drop | manual | skip
    'pan_gstin_match_strict'    => 'strict',     // strict | loose | skip
    'auto_flag_pep_review'      => 'on',

    // PG Push
    'auto_push_application'     => 'on',
    'auto_push_merchant_tech'   => 'on',
    'auto_retry_failed_push'    => 'off',
    'auto_retry_max_attempts'   => '3',

    // Security
    'admin_session_timeout'     => '30',
    'merchant_session_timeout'  => '30',
    'failed_login_lockout'      => '5',
    'failed_login_lockout_mins' => '30',
    'admin_2fa_required'        => 'off',
    'force_https'               => 'on',
    'enable_delete_buttons'     => 'on',
    'secondary_bank_enabled'    => 'off',
    'export_show_users'         => 'on',   // non-admin users ko "Export XLS" button dikhe (admin ko hamesha)

    // Notifications
    'welcome_email_enabled'     => 'on',
    'successful_kyc_sms_enabled' => 'on',
    'verified_notify_enabled'   => 'on',   // Verified hone par SMS + Email dono
    'admin_daily_digest'        => 'off',
    'admin_alert_email'         => '',
    'otp_validity_seconds'      => '300',

    // File upload
    'upload_max_size_mb'        => '5',
    'upload_allowed_types'      => 'pdf,jpg,jpeg,png',

    // Chat / Messaging (merchant ⇄ support)
    'chat_enabled'              => 'on',   // master on/off for the whole chat system
    'chat_show_admin'           => 'on',   // admin/staff panel me chat icon (sidebar + header) dikhe ya nahi
    'chat_allow_image'          => 'on',   // merchant may attach images
    'chat_allow_document'       => 'on',   // merchant may attach documents
    'chat_allowed_doc_types'    => 'pdf,doc,docx', // allowed document extensions
    'chat_max_size_mb'          => '5',    // per-attachment size limit
    'chat_allow_delete'         => 'off',  // allow staff to permanently delete a chat thread + messages

    // Video KYC
    'vkyc_enabled'           => 'on',   // master on/off for the whole Video KYC feature
    'vkyc_recording_enabled' => 'on',   // allow recording the call
    'vkyc_capture_enabled'   => 'on',   // allow screenshot capture
    'vkyc_pdf_enabled'       => 'on',   // allow downloading the PDF report
    'vkyc_rec_limit_min'     => '10',   // auto-stop & save recording after N minutes
    'vkyc_connect_timeout_min' => '2',  // auto-end the call if it never connects within N minutes
    'vkyc_connect_timeout_min' => '2',  // auto-end the call if it never connects within N minutes

    // Channel partner — sub-merchant view controls (merchants/dashboard.php panel)
    'cp_view_submerchants' => 'on',   // master: show "View Sub-merchants" button
    'cp_allow_pdf'         => 'on',   // allow "See PDF / Full Application" + merchant_application access
    'cp_allow_add_submerchant' => 'off',  // master: let channel partners add sub-merchants from their dashboard
    // which MERCHANT fields a channel can see
    'cp_m_merchant_id' => 'on',
    'cp_m_email' => 'on',
    'cp_m_phone' => 'on',
    'cp_m_application_id' => 'on',
    'cp_m_registered' => 'on',
    'cp_m_channel_code' => 'on',
    'cp_m_ip' => 'on',
    'cp_m_location' => 'on',
    'cp_m_device' => 'on',
    'cp_m_last_active' => 'on',
    'cp_m_pg' => 'on',
    // which APPLICATION fields a channel can see
    'cp_a_business' => 'on',
    'cp_a_entity' => 'on',
    'cp_a_signatory' => 'on',
    'cp_a_pan' => 'on',
    'cp_a_business_pan' => 'on',
    'cp_a_gstin' => 'on',
    'cp_a_address' => 'on',
    'cp_a_bank' => 'on',
    'cp_a_verify' => 'on',
    'cp_a_documents' => 'on',
];

/* ===== Load existing values ===== */
$current = $DEFAULTS;
$rs = mysqli_query($mysqli, "SELECT setting_key, setting_value FROM app_settings");
if ($rs) {
    while ($row = mysqli_fetch_assoc($rs)) {
        $current[$row['setting_key']] = $row['setting_value'];
    }
}

/* ===== Handle POST save (with PRG redirect to avoid resubmit prompt) ===== */
$saveMessage = '';
$saveOk = false;

/* Pick up flash params from a prior POST→GET redirect */
if (isset($_GET['saved'])) {
    $n = (int) $_GET['saved'];
    $saveOk = true;
    $saveMessage = $n > 0
        ? ($n . ' setting' . ($n === 1 ? '' : 's') . ' updated.')
        : 'No changes.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    /* 🔐 only users with act_modify_settings can write */
    require_perm('act_modify_settings', 'settings.php');

    $changedKeys = [];

    foreach ($DEFAULTS as $k => $defVal) {
        $newVal = $_POST[$k] ?? null;

        // For toggles that aren't checked, POST will be missing — treat as 'off'
        if (in_array($k, [
            'maintenance_mode',
            'registration_open',
            'enable_add_merchant',
            'pan_verification_required',
            'gst_verification_required',
            'pep_screening_enabled',
            'auto_flag_pep_review',
            'auto_push_application',
            'auto_push_merchant_tech',
            'auto_retry_failed_push',
            'admin_2fa_required',
            'force_https',
            'enable_delete_buttons',
            'secondary_bank_enabled',
            'export_show_users',
            'welcome_email_enabled',
            'successful_kyc_sms_enabled',
            'verified_notify_enabled',
            'admin_daily_digest',
            'chat_enabled',
            'chat_show_admin',
            'chat_allow_image',
            'chat_allow_document',
            'chat_allow_delete',
            'vkyc_enabled',
            'vkyc_recording_enabled',
            'vkyc_capture_enabled',
            'vkyc_pdf_enabled'
        ], true) || strpos($k, 'cp_') === 0) {
            $newVal = isset($_POST[$k]) ? 'on' : 'off';
        }

        // entity_enabled comes as array of checked values
        if ($k === 'entity_enabled') {
            $arr = $_POST['entity_enabled'] ?? [];
            if (!is_array($arr)) $arr = [];
            $newVal = implode(',', array_map('trim', $arr));
        }

        if ($newVal === null) continue;
        $newVal = (string)$newVal;

        if (($current[$k] ?? '') !== $newVal) {
            $changedKeys[$k] = ['old' => $current[$k] ?? '', 'new' => $newVal];
            $current[$k] = $newVal;
        }
    }

    if (!empty($changedKeys)) {
        $upsert = $mysqli->prepare("
            INSERT INTO app_settings(setting_key, setting_value, category, updated_at, updated_by)
            VALUES (?, ?, ?, NOW(), ?)
            ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = NOW(), updated_by = VALUES(updated_by)
        ");
        foreach ($changedKeys as $k => $diff) {
            $cat = 'general';
            if (strpos($k, 'entity') === 0)            $cat = 'entities';
            elseif (in_array($k, ['pan_verification_required', 'gst_verification_required', 'pep_screening_enabled', 'bank_verification_method', 'pan_gstin_match_strict', 'auto_flag_pep_review'], true)) $cat = 'verification';
            elseif (strpos($k, 'auto_push') === 0 || strpos($k, 'auto_retry') === 0) $cat = 'pg';
            elseif (in_array($k, ['admin_session_timeout', 'failed_login_lockout', 'failed_login_lockout_mins', 'admin_2fa_required', 'force_https', 'enable_delete_buttons', 'secondary_bank_enabled', 'export_show_users'], true)) $cat = 'security';
            elseif (in_array($k, ['welcome_email_enabled', 'successful_kyc_sms_enabled', 'verified_notify_enabled', 'admin_daily_digest', 'admin_alert_email', 'otp_validity_seconds'], true)) $cat = 'notifications';
            elseif (strpos($k, 'upload') === 0)        $cat = 'uploads';
            elseif (strpos($k, 'chat_') === 0)         $cat = 'chat';
            elseif (strpos($k, 'vkyc_') === 0)         $cat = 'vkyc';
            elseif (strpos($k, 'cp_') === 0)           $cat = 'channel';

            $upsert->bind_param("ssss", $k, $diff['new'], $cat, $adminEmail);
            $upsert->execute();

            try {
                createAuditLog(
                    $mysqli,
                    'SETTINGS',
                    $adminEmail,
                    'SETTING_UPDATE',
                    'app_settings',
                    $k,
                    (string)$diff['old'],
                    (string)$diff['new']
                );
            } catch (\Throwable $e) {
                error_log('[SETTINGS audit] ' . $e->getMessage());
            }
        }
        $upsert->close();
        $__n = count($changedKeys);
    } else {
        $__n = 0;
    }

    /* 🔁 Post-Redirect-Get: avoid the browser's "resubmit" warning on refresh */
    $__back = $_POST['__return_to'] ?? 'settings.php';
    /* preserve anchor (#sec-…) so we land back on the right section */
    $hash = '';
    if (preg_match('/#.+$/', (string)$__back, $m)) {
        $hash = $m[0];
        $__back = preg_replace('/#.+$/', '', $__back);
    }
    header("Location: " . $__back . "?saved=" . $__n . $hash);
    exit;
}

/* Helper for entity checks */
$enabledEntities = array_filter(array_map('trim', explode(',', $current['entity_enabled'])));
function isEnt($name, $list)
{
    return in_array($name, $list, true);
}
function isOn($v)
{
    return strtolower(trim((string)$v)) === 'on';
}

$ALL_ENTITIES = [
    ['Pvt Ltd',        'bx-buildings',   'Private Limited Company'],
    ['Public Ltd',     'bx-buildings',   'Public Limited Company'],
    ['LLP',            'bx-store',       'Limited Liability Partnership'],
    ['Proprietorship', 'bx-user-circle', 'Sole Proprietorship'],
    ['Partnership',    'bx-group',       'Partnership Firm'],
    ['Trust',          'bx-shield',      'Trust (Public / Private)'],
    // ['Society',        'bx-group',       'Registered Society'],
];

$__currentPage = basename($_SERVER['PHP_SELF']);
?>
<?php include 'template/header.php'; ?>

<style>
    :root {
        --st-ink: #0e1726;
        --st-muted: #64748b;
        --st-line: #e6eaf2;
        --st-brand: #3b82f6;
    }

    /* HERO */
    .st-hero {
        background: linear-gradient(135deg, #0f172a 0%, #1e1b4b 100%);
        color: #fff;
        border-radius: 16px;
        padding: 22px 26px;
        margin-bottom: 18px;
        position: relative;
        overflow: hidden;
    }

    .st-hero::after {
        content: '';
        position: absolute;
        top: -80px;
        right: -80px;
        width: 300px;
        height: 300px;
        background: radial-gradient(circle, rgba(99, 102, 241, 0.20) 0%, transparent 70%);
        border-radius: 50%;
    }

    .st-hero>* {
        position: relative;
        z-index: 1;
    }

    .st-hero h1 {
        font-size: 22px;
        font-weight: 800;
        margin: 0;
        letter-spacing: -0.5px;
        color: #fff !important;
    }

    .st-hero p {
        font-size: 13px;
        color: #cbd5e1 !important;
        margin: 4px 0 0;
    }

    /* Settings layout: sidebar tabs + content */
    .st-shell {
        display: grid;
        grid-template-columns: 220px 1fr;
        gap: 16px;
        align-items: start;
    }

    @media (max-width: 900px) {
        .st-shell {
            grid-template-columns: 1fr;
        }
    }

    .st-side {
        background: #fff;
        border: 1px solid var(--st-line);
        border-radius: 14px;
        padding: 10px;
        position: sticky;
        top: 80px;
    }

    .st-side a {
        display: flex;
        align-items: center;
        gap: 10px;
        padding: 10px 12px;
        border-radius: 9px;
        font-size: 13px;
        font-weight: 600;
        color: #475569;
        text-decoration: none;
        transition: 0.18s ease;
    }

    .st-side a i {
        font-size: 17px;
        color: #94a3b8;
    }

    .st-side a:hover {
        background: #f8fafc;
        color: var(--st-ink);
    }

    .st-side a.is-active {
        background: linear-gradient(135deg, #3b82f6, #1d4ed8);
        color: #fff !important;
        box-shadow: 0 6px 16px rgba(59, 130, 246, 0.25);
    }

    .st-side a.is-active i {
        color: #fff;
    }

    .st-main {
        display: flex;
        flex-direction: column;
        gap: 14px;
    }

    /* Save bar (sticky top) */
    .st-savebar {
        position: sticky;
        top: 70px;
        background: rgba(255, 255, 255, 0.92);
        backdrop-filter: blur(14px);
        border: 1px solid var(--st-line);
        border-radius: 12px;
        padding: 10px 14px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        z-index: 100;
        margin-bottom: 14px;
        box-shadow: 0 4px 14px rgba(11, 18, 32, 0.05);
    }

    .st-savebar .info {
        font-size: 12px;
        color: var(--st-muted);
    }

    .st-savebar .info b {
        color: var(--st-ink);
    }

    .st-btn-save {
        padding: 9px 22px;
        border-radius: 10px;
        background: linear-gradient(135deg, #3b82f6, #1d4ed8);
        color: #fff;
        border: none;
        font-weight: 700;
        font-size: 13px;
        cursor: pointer;
        transition: 0.2s ease;
        box-shadow: 0 6px 16px rgba(59, 130, 246, 0.30);
        display: inline-flex;
        align-items: center;
        gap: 7px;
    }

    .st-btn-save:hover {
        transform: translateY(-1px);
        box-shadow: 0 9px 20px rgba(59, 130, 246, 0.40);
    }

    /* Toast */
    .st-toast {
        margin-bottom: 14px;
        padding: 10px 14px;
        border-radius: 10px;
        font-size: 13px;
        font-weight: 600;
        display: flex;
        align-items: center;
        gap: 8px;
        animation: stSlide 0.25s ease;
    }

    @keyframes stSlide {
        from {
            opacity: 0;
            transform: translateY(-6px);
        }

        to {
            opacity: 1;
            transform: translateY(0);
        }
    }

    .st-toast.ok {
        background: #f0fdf4;
        color: #15803d;
        border: 1px solid #bbf7d0;
    }

    .st-toast.err {
        background: #fef2f2;
        color: #b91c1c;
        border: 1px solid #fca5a5;
    }

    /* Section card */
    .st-section {
        background: #fff;
        border: 1px solid var(--st-line);
        border-radius: 14px;
        padding: 18px 22px;
        scroll-margin-top: 130px;
    }

    .st-section-head {
        display: flex;
        align-items: center;
        gap: 12px;
        margin-bottom: 16px;
        padding-bottom: 12px;
        border-bottom: 1px dashed #e2e8f0;
    }

    .st-section-head .ic {
        width: 36px;
        height: 36px;
        border-radius: 10px;
        display: grid;
        place-items: center;
        font-size: 18px;
        background: linear-gradient(135deg, #eef2ff, #c7d2fe);
        color: #4338ca;
        box-shadow: 0 4px 12px rgba(99, 102, 241, 0.18);
    }

    .st-section-head h2 {
        font-size: 15px;
        font-weight: 800;
        color: var(--st-ink);
        margin: 0;
        letter-spacing: -0.3px;
    }

    .st-section-head p {
        font-size: 12px;
        color: var(--st-muted);
        margin: 2px 0 0;
    }

    /* Row */
    .st-row {
        display: grid;
        grid-template-columns: 1fr auto;
        gap: 16px;
        align-items: center;
        padding: 14px 0;
        border-bottom: 1px solid #f1f5f9;
    }

    .st-row:last-child {
        border-bottom: none;
    }

    .st-row .lbl {
        font-size: 13px;
        font-weight: 700;
        color: var(--st-ink);
    }

    .st-row .hint {
        font-size: 11.5px;
        color: var(--st-muted);
        margin-top: 2px;
        line-height: 1.5;
    }

    /* Toggle switch */
    .st-switch {
        position: relative;
        width: 46px;
        height: 26px;
        flex-shrink: 0;
    }

    .st-switch input {
        opacity: 0;
        width: 0;
        height: 0;
    }

    .st-switch .slider {
        position: absolute;
        cursor: pointer;
        inset: 0;
        background: #cbd5e1;
        border-radius: 100px;
        transition: 0.25s cubic-bezier(.4, 0, .2, 1);
    }

    .st-switch .slider::before {
        content: '';
        position: absolute;
        height: 20px;
        width: 20px;
        left: 3px;
        top: 3px;
        background: #fff;
        border-radius: 50%;
        transition: 0.25s cubic-bezier(.4, 0, .2, 1);
        box-shadow: 0 2px 4px rgba(0, 0, 0, 0.20);
    }

    .st-switch input:checked+.slider {
        background: linear-gradient(135deg, #22c55e, #15803d);
        box-shadow: 0 0 0 1px rgba(34, 197, 94, 0.40);
    }

    .st-switch input:checked+.slider::before {
        transform: translateX(20px);
    }

    .st-switch.warn input:checked+.slider {
        background: linear-gradient(135deg, #f59e0b, #d97706);
        box-shadow: 0 0 0 1px rgba(245, 158, 11, 0.40);
    }

    .st-switch.danger input:checked+.slider {
        background: linear-gradient(135deg, #ef4444, #dc2626);
        box-shadow: 0 0 0 1px rgba(239, 68, 68, 0.40);
    }

    /* Inputs */
    .st-input,
    .st-select {
        padding: 9px 12px;
        border: 1px solid var(--st-line);
        border-radius: 9px;
        background: #f8fafc;
        font-size: 13px;
        color: var(--st-ink);
        transition: 0.2s ease;
        font-family: inherit;
        min-width: 200px;
    }

    .st-input:focus,
    .st-select:focus {
        outline: none;
        background: #fff;
        border-color: var(--st-brand);
        box-shadow: 0 0 0 4px rgba(59, 130, 246, 0.10);
    }

    .st-input.small {
        min-width: 100px;
    }

    /* Radio group */
    .st-radio-group {
        display: inline-flex;
        background: #f1f5f9;
        padding: 3px;
        border-radius: 10px;
        gap: 2px;
    }

    .st-radio-group label {
        padding: 6px 14px;
        border-radius: 7px;
        font-size: 12px;
        font-weight: 600;
        color: #475569;
        cursor: pointer;
        transition: 0.18s;
    }

    .st-radio-group label input {
        display: none;
    }

    .st-radio-group label:has(input:checked) {
        background: #fff;
        color: var(--st-ink);
        box-shadow: 0 2px 8px rgba(11, 18, 32, 0.08);
    }

    /* Entity grid */
    .st-entity-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
        gap: 10px;
    }

    .st-entity-card {
        position: relative;
        background: #fff;
        border: 1.5px solid var(--st-line);
        border-radius: 12px;
        padding: 12px 14px;
        cursor: pointer;
        transition: 0.2s ease;
        display: flex;
        align-items: center;
        gap: 10px;
    }

    .st-entity-card:hover {
        border-color: #cbd5e1;
        background: #fafbfc;
    }

    .st-entity-card input {
        display: none;
    }

    .st-entity-card .e-ic {
        width: 32px;
        height: 32px;
        border-radius: 8px;
        background: #f1f5f9;
        color: #64748b;
        display: grid;
        place-items: center;
        font-size: 17px;
        flex-shrink: 0;
        transition: 0.2s;
    }

    .st-entity-card .e-name {
        font-size: 12.5px;
        font-weight: 700;
        color: var(--st-ink);
        line-height: 1.2;
    }

    .st-entity-card .e-desc {
        font-size: 10.5px;
        color: var(--st-muted);
        margin-top: 1px;
    }

    .st-entity-card .e-check {
        width: 18px;
        height: 18px;
        border-radius: 50%;
        border: 1.5px solid #cbd5e1;
        margin-left: auto;
        flex-shrink: 0;
        display: grid;
        place-items: center;
        color: transparent;
        font-size: 12px;
        transition: 0.18s;
    }

    .st-entity-card:has(input:checked) {
        border-color: #16a34a;
        background: linear-gradient(135deg, #f0fdf4, #dcfce7);
        box-shadow: 0 6px 14px rgba(34, 197, 94, 0.12);
    }

    .st-entity-card:has(input:checked) .e-ic {
        background: linear-gradient(135deg, #dcfce7, #bbf7d0);
        color: #15803d;
    }

    .st-entity-card:has(input:checked) .e-check {
        background: #16a34a;
        border-color: #16a34a;
        color: #fff;
    }

    /* Maintenance banner preview */
    .st-maint-banner {
        background: linear-gradient(135deg, #fef3c7, #fde68a);
        border: 1px solid #fcd34d;
        border-radius: 10px;
        padding: 10px 14px;
        font-size: 12px;
        color: #92400e;
        display: flex;
        align-items: center;
        gap: 8px;
        margin-top: 10px;
    }

    .st-maint-banner i {
        font-size: 16px;
        color: #d97706;
    }
</style>

<div class="wrapper">
    <?php include 'template/sidebar-header.php'; ?>

    <div class="page-wrapper">
        <div class="page-content">

            <!-- HERO -->
            <div class="st-hero">
                <h1>Application Settings</h1>
                <p>Control onboarding behaviour, security, and operational flags from one place.</p>
            </div>

            <?php if ($saveMessage): ?>
                <div class="st-toast <?= $saveOk ? 'ok' : 'err' ?>">
                    <i class='bx <?= $saveOk ? 'bx-check-circle' : 'bx-error' ?>'></i>
                    <?= htmlspecialchars($saveMessage) ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="settings.php" id="settingsForm">
                <input type="hidden" name="__return_to" id="__return_to" value="settings.php">
                <div class="st-shell">

                    <!-- Side tabs -->
                    <aside class="st-side">
                        <a href="#sec-general" class="is-active"><i class='bx bx-cog'></i> General</a>
                        <a href="#sec-entities"><i class='bx bx-buildings'></i> Entity Types</a>
                        <a href="#sec-verification"><i class='bx bx-check-shield'></i> Verification</a>
                        <a href="#sec-pg"><i class='bx bx-cloud-upload'></i> PG Push</a>
                        <a href="#sec-security"><i class='bx bx-shield-quarter'></i> Security</a>
                        <a href="#sec-notifications"><i class='bx bx-bell'></i> Notifications</a>
                        <a href="#sec-uploads"><i class='bx bx-cloud'></i> Uploads</a>
                        <a href="#sec-chat"><i class='bx bx-message-rounded-dots'></i> Chat</a>
                        <a href="#sec-vkyc"><i class='bx bx-video'></i> Video KYC</a>
                        <a href="#sec-channel"><i class='bx bx-broadcast'></i> Sub-merchants</a>
                    </aside>

                    <!-- Main -->
                    <div class="st-main">

                        <!-- Sticky save bar -->
                        <div class="st-savebar">
                            <div class="info">
                                Logged in as <b><?= htmlspecialchars($adminEmail) ?></b>
                                <?php if ($canModifySettings): ?>· changes are audited.<?php else: ?>· <span style="color:#b91c1c;font-weight:600">read-only access</span><?php endif; ?>
                            </div>
                            <?php if ($canModifySettings): ?>
                                <button type="submit" class="st-btn-save">
                                    <i class='bx bx-save'></i> Save Changes
                                </button>
                            <?php endif; ?>
                        </div>

                        <!-- GENERAL -->
                        <section class="st-section" id="sec-general">
                            <div class="st-section-head">
                                <div class="ic"><i class='bx bx-cog'></i></div>
                                <div>
                                    <h2>General</h2>
                                    <p>Brand info and global app behaviour.</p>
                                </div>
                            </div>

                            <div class="st-row">
                                <div>
                                    <div class="lbl">Maintenance Mode</div>
                                    <div class="hint">When ON, merchant pages show a banner and onboarding is paused. Admin access continues.</div>
                                </div>
                                <label class="st-switch warn">
                                    <input type="checkbox" name="maintenance_mode" <?= isOn($current['maintenance_mode']) ? 'checked' : '' ?>>
                                    <span class="slider"></span>
                                </label>
                            </div>

                            <?php if (isOn($current['maintenance_mode'])): ?>
                                <div class="st-maint-banner">
                                    <i class='bx bx-info-circle'></i>
                                    Maintenance mode is currently <b>active</b>. Merchants will see a maintenance banner.
                                </div>
                            <?php endif; ?>

                            <div class="st-row">
                                <div>
                                    <div class="lbl">Merchant Registration Open</div>
                                    <div class="hint">When OFF, new signups are blocked. Existing merchants can still log in.</div>
                                </div>
                                <label class="st-switch">
                                    <input type="checkbox" name="registration_open" <?= isOn($current['registration_open']) ? 'checked' : '' ?>>
                                    <span class="slider"></span>
                                </label>
                            </div>

                            <div class="st-row">
                                <div>
                                    <div class="lbl">Allow “Add Merchant” (no-OTP)</div>
                                    <div class="hint">When ON, staff with the “Add a merchant manually” permission see the Add Merchant button on Merchant Sessions. When OFF, it's hidden for everyone.</div>
                                </div>
                                <label class="st-switch">
                                    <input type="checkbox" name="enable_add_merchant" <?= isOn($current['enable_add_merchant']) ? 'checked' : '' ?>>
                                    <span class="slider"></span>
                                </label>
                            </div>

                            <div class="st-row">
                                <div>
                                    <div class="lbl">Application Name</div>
                                    <div class="hint">Shown in emails, page titles, branding text.</div>
                                </div>
                                <input type="text" class="st-input" name="app_name" value="<?= htmlspecialchars($current['app_name']) ?>">
                            </div>

                            <div class="st-row">
                                <div>
                                    <div class="lbl">Support Email</div>
                                    <div class="hint">Used in welcome emails and "Contact Support" links.</div>
                                </div>
                                <input type="email" class="st-input" name="support_email" value="<?= htmlspecialchars($current['support_email']) ?>">
                            </div>

                            <div class="st-row">
                                <div>
                                    <div class="lbl">Support Phone</div>
                                    <div class="hint">Optional. Shown on contact pages.</div>
                                </div>
                                <input type="text" class="st-input" name="support_phone" value="<?= htmlspecialchars($current['support_phone']) ?>">
                            </div>
                        </section>

                        <!-- ENTITY TYPES -->
                        <section class="st-section" id="sec-entities">
                            <div class="st-section-head">
                                <div class="ic" style="background:linear-gradient(135deg,#dbeafe,#93c5fd);color:#1d4ed8;"><i class='bx bx-buildings'></i></div>
                                <div>
                                    <h2>Entity Types</h2>
                                    <p>Toggle which business entities merchants can choose during onboarding.</p>
                                </div>
                            </div>

                            <div class="st-entity-grid">
                                <?php foreach ($ALL_ENTITIES as $ent):
                                    $checked = isEnt($ent[0], $enabledEntities);
                                ?>
                                    <label class="st-entity-card">
                                        <input type="checkbox" name="entity_enabled[]" value="<?= htmlspecialchars($ent[0]) ?>" <?= $checked ? 'checked' : '' ?>>
                                        <div class="e-ic"><i class="bx <?= $ent[1] ?>"></i></div>
                                        <div>
                                            <div class="e-name"><?= htmlspecialchars($ent[0]) ?></div>
                                            <div class="e-desc"><?= htmlspecialchars($ent[2]) ?></div>
                                        </div>
                                        <div class="e-check"><i class='bx bx-check'></i></div>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </section>

                        <!-- VERIFICATION -->
                        <section class="st-section" id="sec-verification">
                            <div class="st-section-head">
                                <div class="ic" style="background:linear-gradient(135deg,#dcfce7,#86efac);color:#15803d;"><i class='bx bx-check-shield'></i></div>
                                <div>
                                    <h2>Verification</h2>
                                    <p>Control which verification steps are mandatory and how strict.</p>
                                </div>
                            </div>

                            <div class="st-row">
                                <div>
                                    <div class="lbl">PAN Verification Mandatory</div>
                                    <div class="hint">When OFF, merchants can submit without PAN-name match.</div>
                                </div>
                                <label class="st-switch">
                                    <input type="checkbox" name="pan_verification_required" <?= isOn($current['pan_verification_required']) ? 'checked' : '' ?>>
                                    <span class="slider"></span>
                                </label>
                            </div>

                            <div class="st-row">
                                <div>
                                    <div class="lbl">GST Verification Mandatory</div>
                                    <div class="hint">When OFF, GST step can be skipped.</div>
                                </div>
                                <label class="st-switch">
                                    <input type="checkbox" name="gst_verification_required" <?= isOn($current['gst_verification_required']) ? 'checked' : '' ?>>
                                    <span class="slider"></span>
                                </label>
                            </div>

                            <div class="st-row">
                                <div>
                                    <div class="lbl">PEP Screening Enabled</div>
                                    <div class="hint">When OFF, Digio PEP API is not called (saves cost during testing).</div>
                                </div>
                                <label class="st-switch">
                                    <input type="checkbox" name="pep_screening_enabled" <?= isOn($current['pep_screening_enabled']) ? 'checked' : '' ?>>
                                    <span class="slider"></span>
                                </label>
                            </div>

                            <div class="st-row">
                                <div>
                                    <div class="lbl">Auto-flag PEP for Review</div>
                                    <div class="hint">When ON, if PEP returns "under_review", status changes to "In Review" automatically.</div>
                                </div>
                                <label class="st-switch">
                                    <input type="checkbox" name="auto_flag_pep_review" <?= isOn($current['auto_flag_pep_review']) ? 'checked' : '' ?>>
                                    <span class="slider"></span>
                                </label>
                            </div>

                            <div class="st-row">
                                <div>
                                    <div class="lbl">Bank Verification Method</div>
                                    <div class="hint">How the cancelled cheque / bank account is verified.</div>
                                </div>
                                <div class="st-radio-group">
                                    <label><input type="radio" name="bank_verification_method" value="penny_drop" <?= $current['bank_verification_method'] === 'penny_drop' ? 'checked' : '' ?>>Penny Drop</label>
                                    <label><input type="radio" name="bank_verification_method" value="manual" <?= $current['bank_verification_method'] === 'manual' ? 'checked' : '' ?>>Manual</label>
                                    <label><input type="radio" name="bank_verification_method" value="skip" <?= $current['bank_verification_method'] === 'skip' ? 'checked' : '' ?>>Skip</label>
                                </div>
                            </div>

                            <div class="st-row">
                                <div>
                                    <div class="lbl">PAN-GSTIN Name Match Strictness</div>
                                    <div class="hint">How strictly business name should match between PAN and GSTIN.</div>
                                </div>
                                <div class="st-radio-group">
                                    <label><input type="radio" name="pan_gstin_match_strict" value="strict" <?= $current['pan_gstin_match_strict'] === 'strict' ? 'checked' : '' ?>>Strict</label>
                                    <label><input type="radio" name="pan_gstin_match_strict" value="loose" <?= $current['pan_gstin_match_strict'] === 'loose' ? 'checked' : '' ?>>Loose</label>
                                    <label><input type="radio" name="pan_gstin_match_strict" value="skip" <?= $current['pan_gstin_match_strict'] === 'skip' ? 'checked' : '' ?>>Skip</label>
                                </div>
                            </div>
                        </section>

                        <!-- PG PUSH -->
                        <section class="st-section" id="sec-pg">
                            <div class="st-section-head">
                                <div class="ic" style="background:linear-gradient(135deg,#cffafe,#a5f3fc);color:#0e7490;"><i class='bx bx-cloud-upload'></i></div>
                                <div>
                                    <h2>PG Push</h2>
                                    <p>Control automatic pushes to the PG auth server.</p>
                                </div>
                            </div>

                            <div class="st-row">
                                <div>
                                    <div class="lbl">Auto-push Application on Submit</div>
                                    <div class="hint">When ON, the application payload pushes to PG automatically after final submit.</div>
                                </div>
                                <label class="st-switch">
                                    <input type="checkbox" name="auto_push_application" <?= isOn($current['auto_push_application']) ? 'checked' : '' ?>>
                                    <span class="slider"></span>
                                </label>
                            </div>

                            <div class="st-row">
                                <div>
                                    <div class="lbl">Auto-push Merchant Tech Payload</div>
                                    <div class="hint">When ON, the merchant tech payload (with business details) auto-pushes to PG.</div>
                                </div>
                                <label class="st-switch">
                                    <input type="checkbox" name="auto_push_merchant_tech" <?= isOn($current['auto_push_merchant_tech']) ? 'checked' : '' ?>>
                                    <span class="slider"></span>
                                </label>
                            </div>

                            <div class="st-row">
                                <div>
                                    <div class="lbl">Auto-retry Failed Pushes</div>
                                    <div class="hint">When ON, a cron will retry failed pushes (max attempts configurable below).</div>
                                </div>
                                <label class="st-switch">
                                    <input type="checkbox" name="auto_retry_failed_push" <?= isOn($current['auto_retry_failed_push']) ? 'checked' : '' ?>>
                                    <span class="slider"></span>
                                </label>
                            </div>

                            <div class="st-row">
                                <div>
                                    <div class="lbl">Auto-retry Max Attempts</div>
                                    <div class="hint">How many times to retry before giving up.</div>
                                </div>
                                <input type="number" min="1" max="10" class="st-input small" name="auto_retry_max_attempts" value="<?= htmlspecialchars($current['auto_retry_max_attempts']) ?>">
                            </div>
                        </section>

                        <!-- SECURITY -->
                        <section class="st-section" id="sec-security">
                            <div class="st-section-head">
                                <div class="ic" style="background:linear-gradient(135deg,#fee2e2,#fecaca);color:#b91c1c;"><i class='bx bx-shield-quarter'></i></div>
                                <div>
                                    <h2>Security</h2>
                                    <p>Admin login policy and session controls.</p>
                                </div>
                            </div>

                            <div class="st-row">
                                <div>
                                    <div class="lbl">Admin Session Timeout</div>
                                    <div class="hint">Auto-logout admin after N minutes of inactivity.</div>
                                </div>
                                <input type="number" min="5" max="240" class="st-input small" name="admin_session_timeout" value="<?= htmlspecialchars($current['admin_session_timeout']) ?>"> <span style="font-size:11.5px;color:#64748b;margin-left:6px;">mins</span>
                            </div>

                            <div class="st-row">
                                <div>
                                    <div class="lbl">Merchant Session Timeout</div>
                                    <div class="hint">Auto-logout merchants after N minutes of inactivity. Used by the session guard <i>and</i> reflected in the Active/Logged-out badge on Merchant Sessions.</div>
                                </div>
                                <input type="number" min="5" max="1440" class="st-input small" name="merchant_session_timeout" value="<?= htmlspecialchars($current['merchant_session_timeout']) ?>"> <span style="font-size:11.5px;color:#64748b;margin-left:6px;">mins</span>
                            </div>

                            <div class="st-row">
                                <div>
                                    <div class="lbl">Failed Login Lockout (attempts)</div>
                                    <div class="hint">After how many failed logins an IP is locked.</div>
                                </div>
                                <input type="number" min="3" max="20" class="st-input small" name="failed_login_lockout" value="<?= htmlspecialchars($current['failed_login_lockout']) ?>">
                            </div>

                            <div class="st-row">
                                <div>
                                    <div class="lbl">Failed Login Lockout Duration</div>
                                    <div class="hint">How long the IP stays locked, in minutes.</div>
                                </div>
                                <input type="number" min="5" max="1440" class="st-input small" name="failed_login_lockout_mins" value="<?= htmlspecialchars($current['failed_login_lockout_mins']) ?>"> <span style="font-size:11.5px;color:#64748b;margin-left:6px;">mins</span>
                            </div>

                            <div class="st-row">
                                <div>
                                    <div class="lbl">2FA Required for Admins</div>
                                    <div class="hint">When ON, every admin must set up TOTP (Google Authenticator) on next login.</div>
                                </div>
                                <label class="st-switch danger">
                                    <input type="checkbox" name="admin_2fa_required" <?= isOn($current['admin_2fa_required']) ? 'checked' : '' ?>>
                                    <span class="slider"></span>
                                </label>
                            </div>

                            <div class="st-row">
                                <div>
                                    <div class="lbl">Force HTTPS</div>
                                    <div class="hint">Redirect all HTTP requests to HTTPS.</div>
                                </div>
                                <label class="st-switch">
                                    <input type="checkbox" name="force_https" <?= isOn($current['force_https']) ? 'checked' : '' ?>>
                                    <span class="slider"></span>
                                </label>
                            </div>

                            <div class="st-row">
                                <div>
                                    <div class="lbl">Enable Delete Buttons</div>
                                    <div class="hint">Master switch for the trash / delete icons on Merchants List and Merchant Sessions. When OFF the buttons are hidden everywhere (back-end delete endpoints remain permission-gated as a separate layer).</div>
                                </div>
                                <label class="st-switch danger">
                                    <input type="checkbox" name="enable_delete_buttons" <?= isOn($current['enable_delete_buttons']) ? 'checked' : '' ?>>
                                    <span class="slider"></span>
                                </label>
                            </div>

                            <div class="st-row">
                                <div>
                                    <div class="lbl">Show "Export XLS" for Users</div>
                                    <div class="hint">Show the Export-to-Excel button on Merchants List for non-admin staff. <b>Admins always see it</b> regardless of this setting. Default ON.</div>
                                </div>
                                <label class="st-switch">
                                    <input type="checkbox" name="export_show_users" <?= isOn($current['export_show_users']) ? 'checked' : '' ?>>
                                    <span class="slider"></span>
                                </label>
                            </div>

                            <div class="st-row">
                                <div>
                                    <div class="lbl">Enable Secondary Bank Account</div>
                                    <div class="hint">Allow staff (with <code>act_secondary_bank</code> perm) to add a second bank account against an approved merchant. Each addition needs a mandatory reason and is locked after final continue until an admin unlocks it. Verification + cancelled-cheque flow mirrors the primary bank step.</div>
                                </div>
                                <label class="st-switch">
                                    <input type="checkbox" name="secondary_bank_enabled" <?= isOn($current['secondary_bank_enabled']) ? 'checked' : '' ?>>
                                    <span class="slider"></span>
                                </label>
                            </div>
                        </section>

                        <!-- NOTIFICATIONS -->
                        <section class="st-section" id="sec-notifications">
                            <div class="st-section-head">
                                <div class="ic" style="background:linear-gradient(135deg,#fef3c7,#fde68a);color:#b45309;"><i class='bx bx-bell'></i></div>
                                <div>
                                    <h2>Notifications</h2>
                                    <p>Email and OTP behaviour.</p>
                                </div>
                            </div>

                            <div class="st-row">
                                <div>
                                    <div class="lbl">Welcome Email on Registration</div>
                                    <div class="hint">Send a welcome email automatically when a merchant signs up.</div>
                                </div>
                                <label class="st-switch">
                                    <input type="checkbox" name="welcome_email_enabled" <?= isOn($current['welcome_email_enabled']) ? 'checked' : '' ?>>
                                    <span class="slider"></span>
                                </label>
                            </div>

                            <div class="st-row">
                                <div>
                                    <div class="lbl">Successful Onboarding / KYC SMS</div>
                                    <div class="hint">When ON, an SMS is sent to the merchant after their application is submitted (fires from <code>ajax/final_submit.php</code>).</div>
                                </div>
                                <label class="st-switch">
                                    <input type="checkbox" name="successful_kyc_sms_enabled" <?= isOn($current['successful_kyc_sms_enabled']) ? 'checked' : '' ?>>
                                    <span class="slider"></span>
                                </label>
                            </div>

                            <div class="st-row">
                                <div>
                                    <div class="lbl">Verified Merchant SMS + Email</div>
                                    <div class="hint">When an application is marked <b>Verified</b> (admin status change or a successful manual PG push), send the merchant a congratulations SMS <b>and</b> email. Uses the <code>ZEPTO_VERIFIED_EMAIL</code> template.</div>
                                </div>
                                <label class="st-switch">
                                    <input type="checkbox" name="verified_notify_enabled" <?= isOn($current['verified_notify_enabled']) ? 'checked' : '' ?>>
                                    <span class="slider"></span>
                                </label>
                            </div>

                            <div class="st-row">
                                <div>
                                    <div class="lbl">Admin Daily Digest</div>
                                    <div class="hint">Email a daily summary (signups, submissions, PG failures) at 8 AM.</div>
                                </div>
                                <label class="st-switch">
                                    <input type="checkbox" name="admin_daily_digest" <?= isOn($current['admin_daily_digest']) ? 'checked' : '' ?>>
                                    <span class="slider"></span>
                                </label>
                            </div>

                            <div class="st-row">
                                <div>
                                    <div class="lbl">Admin Alert Email Recipients</div>
                                    <div class="hint">Comma-separated emails. Used for PEP-flag alerts, PG-push-failure alerts, new admin signups.</div>
                                </div>
                                <input type="text" class="st-input" name="admin_alert_email" value="<?= htmlspecialchars($current['admin_alert_email']) ?>" placeholder="ops@imoneypg.com, alerts@imoneypg.com">
                            </div>

                            <div class="st-row">
                                <div>
                                    <div class="lbl">OTP Validity (seconds)</div>
                                    <div class="hint">How long an email/SMS OTP stays valid.</div>
                                </div>
                                <input type="number" min="60" max="900" class="st-input small" name="otp_validity_seconds" value="<?= htmlspecialchars($current['otp_validity_seconds']) ?>">
                            </div>
                        </section>

                        <!-- UPLOADS -->
                        <section class="st-section" id="sec-uploads">
                            <div class="st-section-head">
                                <div class="ic" style="background:linear-gradient(135deg,#fce7f3,#fbcfe8);color:#be185d;"><i class='bx bx-cloud'></i></div>
                                <div>
                                    <h2>Uploads</h2>
                                    <p>File upload limits.</p>
                                </div>
                            </div>

                            <div class="st-row">
                                <div>
                                    <div class="lbl">Max File Size</div>
                                    <div class="hint">Per uploaded document. Applies to all merchant docs (Aadhaar, PAN, etc.).</div>
                                </div>
                                <input type="number" min="1" max="50" class="st-input small" name="upload_max_size_mb" value="<?= htmlspecialchars($current['upload_max_size_mb']) ?>"> <span style="font-size:11.5px;color:#64748b;margin-left:6px;">MB</span>
                            </div>

                            <div class="st-row">
                                <div>
                                    <div class="lbl">Allowed File Types</div>
                                    <div class="hint">Comma-separated extensions (lowercase, no dots).</div>
                                </div>
                                <input type="text" class="st-input" name="upload_allowed_types" value="<?= htmlspecialchars($current['upload_allowed_types']) ?>" placeholder="pdf,jpg,jpeg,png">
                            </div>
                        </section>

                        <!-- CHAT / MESSAGING -->
                        <section class="st-section" id="sec-chat">
                            <div class="st-section-head">
                                <div class="ic" style="background:linear-gradient(135deg,#dbeafe,#bfdbfe);color:#1d4ed8;"><i class='bx bx-message-rounded-dots'></i></div>
                                <div>
                                    <h2>Chat / Messaging</h2>
                                    <p>Live merchant ⇄ support chat. All messages &amp; attachments are stored encrypted.</p>
                                </div>
                            </div>

                            <div class="st-row">
                                <div>
                                    <div class="lbl">Enable Chat System</div>
                                    <div class="hint">Master switch. When OFF, the chat bubble disappears for merchants and the Messages inbox is hidden for staff.</div>
                                </div>
                                <label class="st-switch">
                                    <input type="checkbox" name="chat_enabled" <?= isOn($current['chat_enabled']) ? 'checked' : '' ?>>
                                    <span class="slider"></span>
                                </label>
                            </div>

                            <div class="st-row">
                                <div>
                                    <div class="lbl">Show Chat Icon for Admin / Staff</div>
                                    <div class="hint">When OFF, the chat icon hides from the sidebar and the header for admin/staff (merchant chat unaffected).</div>
                                </div>
                                <label class="st-switch">
                                    <input type="checkbox" name="chat_show_admin" <?= isOn($current['chat_show_admin']) ? 'checked' : '' ?>>
                                    <span class="slider"></span>
                                </label>
                            </div>

                            <div class="st-row">
                                <div>
                                    <div class="lbl">Allow Image Attachments</div>
                                    <div class="hint">Let merchants attach images (jpg, png, webp, gif) in chat.</div>
                                </div>
                                <label class="st-switch">
                                    <input type="checkbox" name="chat_allow_image" <?= isOn($current['chat_allow_image']) ? 'checked' : '' ?>>
                                    <span class="slider"></span>
                                </label>
                            </div>

                            <div class="st-row">
                                <div>
                                    <div class="lbl">Allow Document Attachments</div>
                                    <div class="hint">Let merchants attach documents in chat.</div>
                                </div>
                                <label class="st-switch">
                                    <input type="checkbox" name="chat_allow_document" <?= isOn($current['chat_allow_document']) ? 'checked' : '' ?>>
                                    <span class="slider"></span>
                                </label>
                            </div>

                            <div class="st-row">
                                <div>
                                    <div class="lbl">Allowed Document Types</div>
                                    <div class="hint">Comma-separated extensions for chat documents (lowercase, no dots).</div>
                                </div>
                                <input type="text" class="st-input" name="chat_allowed_doc_types" value="<?= htmlspecialchars($current['chat_allowed_doc_types']) ?>" placeholder="pdf,doc,docx">
                            </div>

                            <div class="st-row">
                                <div>
                                    <div class="lbl">Max Attachment Size</div>
                                    <div class="hint">Per chat attachment.</div>
                                </div>
                                <input type="number" min="1" max="25" class="st-input small" name="chat_max_size_mb" value="<?= htmlspecialchars($current['chat_max_size_mb']) ?>"> <span style="font-size:11.5px;color:#64748b;margin-left:6px;">MB</span>
                            </div>

                            <div class="st-row">
                                <div>
                                    <div class="lbl">Allow Deleting Chat Threads</div>
                                    <div class="hint">When ON, staff can permanently delete a chat thread from the inbox. This also wipes all of its messages from the database. Keep OFF to preserve every conversation.</div>
                                </div>
                                <label class="st-switch">
                                    <input type="checkbox" name="chat_allow_delete" <?= isOn($current['chat_allow_delete']) ? 'checked' : '' ?>>
                                    <span class="slider"></span>
                                </label>
                            </div>
                        </section>

                        <!-- VIDEO KYC -->
                        <section class="st-section" id="sec-vkyc">
                            <div class="st-section-head">
                        <div class="ic" style="background:linear-gradient(135deg,#dbeafe,#bfdbfe);color:#1d4ed8;"><i class='bx bx-video'></i></div>
                        <div>
                            <h2>Video KYC</h2>
                            <p>Live video verification calls with merchants — controls below are DB-driven and apply instantly.</p>
                        </div>
                    </div>

                            <div class="st-row">
                                <div>
                                    <div class="lbl">Enable Video KYC</div>
                                    <div class="hint">Master switch. When OFF, the "Video KYC" button is hidden, no calls can be started, and merchants won't receive call requests.</div>
                                </div>
                                <label class="st-switch"><input type="checkbox" name="vkyc_enabled" <?= isOn($current['vkyc_enabled']) ? 'checked' : '' ?>><span class="slider"></span></label>
                            </div>
                            <div class="st-row">
                                <div>
                                    <div class="lbl">Allow Call Recording</div>
                                    <div class="hint">When ON, the agent can record the call (video + audio) and it is uploaded to secure storage. OFF hides the Record button and blocks recording uploads.</div>
                                </div>
                                <label class="st-switch"><input type="checkbox" name="vkyc_recording_enabled" <?= isOn($current['vkyc_recording_enabled']) ? 'checked' : '' ?>><span class="slider"></span></label>
                            </div>
                            <div class="st-row">
                                <div>
                                    <div class="lbl">Recording Time Limit</div>
                                    <div class="hint">Recording auto-stops &amp; saves after this many minutes (keeps file size in check). Default 10.</div>
                                </div>
                                <input type="number" min="1" max="60" class="st-input small" name="vkyc_rec_limit_min" value="<?= htmlspecialchars($current['vkyc_rec_limit_min'] ?? '10') ?>"> <span style="font-size:11.5px;color:#64748b;margin-left:6px;">mins</span>
                            </div>
                            <div class="st-row">
                                <div>
                                    <div class="lbl">Connect Timeout</div>
                                    <div class="hint">If the merchant never joins / the call never connects within this many minutes, it auto-ends. Default 2.</div>
                                </div>
                                <input type="number" min="1" max="30" class="st-input small" name="vkyc_connect_timeout_min" value="<?= htmlspecialchars($current['vkyc_connect_timeout_min'] ?? '2') ?>"> <span style="font-size:11.5px;color:#64748b;margin-left:6px;">mins</span>
                            </div>
                            <div class="st-row">
                                <div>
                                    <div class="lbl">Allow Screenshot Capture</div>
                                    <div class="hint">When ON, the agent can capture screenshots of the merchant's documents during the call. OFF hides the Capture button.</div>
                                </div>
                                <label class="st-switch"><input type="checkbox" name="vkyc_capture_enabled" <?= isOn($current['vkyc_capture_enabled']) ? 'checked' : '' ?>><span class="slider"></span></label>
                            </div>
                            <div class="st-row">
                                <div>
                                    <div class="lbl">Allow Download PDF Report</div>
                                    <div class="hint">When ON, staff can download the Video KYC report as a PDF (with checklist + screenshots). OFF hides the PDF button.</div>
                                </div>
                                <label class="st-switch"><input type="checkbox" name="vkyc_pdf_enabled" <?= isOn($current['vkyc_pdf_enabled']) ? 'checked' : '' ?>><span class="slider"></span></label>
                            </div>
                        </section>

                        <!-- CHANNEL / SUB-MERCHANTS -->
                        <style>
                            .cp-grid {
                                display: grid;
                                grid-template-columns: repeat(auto-fill, minmax(210px, 1fr));
                                gap: 10px;
                                margin-top: 6px
                            }

                            .cp-card {
                                display: flex;
                                align-items: center;
                                gap: 11px;
                                border: 1px solid var(--st-line);
                                border-radius: 12px;
                                padding: 11px 13px;
                                cursor: pointer;
                                transition: .15s;
                                background: #fff;
                                position: relative
                            }

                            .cp-card:hover {
                                border-color: #c7d2fe;
                                background: #fafaff
                            }

                            .cp-card input {
                                position: absolute;
                                opacity: 0;
                                pointer-events: none
                            }

                            .cp-card .cp-ic {
                                width: 32px;
                                height: 32px;
                                border-radius: 9px;
                                background: #f1f5f9;
                                color: #64748b;
                                display: grid;
                                place-items: center;
                                font-size: 16px;
                                flex: 0 0 auto;
                                transition: .15s
                            }

                            .cp-card .cp-t {
                                font-size: 12.5px;
                                font-weight: 700;
                                color: #334155
                            }

                            .cp-card .cp-chk {
                                margin-left: auto;
                                width: 22px;
                                height: 22px;
                                border-radius: 6px;
                                border: 1.5px solid #e2e8f0;
                                display: grid;
                                place-items: center;
                                color: #fff;
                                font-size: 14px;
                                transition: .15s
                            }

                            .cp-card input:checked~.cp-chk {
                                background: #4f46e5;
                                border-color: #4f46e5
                            }

                            .cp-card input:checked+.cp-ic {
                                background: #eef2ff;
                                color: #4f46e5
                            }

                            .cp-card input:not(:checked)~.cp-chk i {
                                opacity: 0
                            }

                            .cp-sub {
                                font-size: 11.5px;
                                font-weight: 800;
                                letter-spacing: .5px;
                                text-transform: uppercase;
                                color: #94a3b8;
                                margin: 18px 0 4px
                            }
                        </style>
                        <section class="st-section" id="sec-channel">
                            <div class="st-section-head">
                                <div class="ic" style="background:linear-gradient(135deg,#ede9fe,#c4b5fd);color:#6d28d9;"><i class='bx bx-broadcast'></i></div>
                                <div>
                                    <h2>Sub-merchants (Channel Partner)</h2>
                                    <p>Control what a channel-partner merchant can see about their sub-merchants on their dashboard.</p>
                                </div>
                            </div>

                            <div class="st-row">
                                <div>
                                    <div class="lbl">Show “View Sub-merchants” button</div>
                                    <div class="hint">When OFF, channel partners cannot open the sub-merchants panel on their dashboard.</div>
                                </div>
                                <label class="st-switch">
                                    <input type="checkbox" name="cp_view_submerchants" <?= isOn($current['cp_view_submerchants']) ? 'checked' : '' ?>>
                                    <span class="slider"></span>
                                </label>
                            </div>

                            <div class="st-row">
                                <div>
                                    <div class="lbl">Allow channel partners to “Add Merchant”</div>
                                    <div class="hint">When OFF, the Add Merchant button is hidden on the channel partner dashboard. Even when ON, each channel partner must also be individually allowed (sub-merchant access) from Merchant Sessions.</div>
                                </div>
                                <label class="st-switch">
                                    <input type="checkbox" name="cp_allow_add_submerchant" <?= isOn($current['cp_allow_add_submerchant']) ? 'checked' : '' ?>>
                                    <span class="slider"></span>
                                </label>
                            </div>

                            <div class="st-row">
                                <div>
                                    <div class="lbl">Allow “See PDF / Full Application”</div>
                                    <div class="hint">When OFF, the See-PDF button is hidden and channel partners cannot open a sub-merchant’s full application page.</div>
                                </div>
                                <label class="st-switch">
                                    <input type="checkbox" name="cp_allow_pdf" <?= isOn($current['cp_allow_pdf']) ? 'checked' : '' ?>>
                                    <span class="slider"></span>
                                </label>
                            </div>

                            <?php
                            $CP_M = [
                                'cp_m_merchant_id' => ['Merchant ID', 'bx-hash'],
                                'cp_m_email' => ['Email', 'bx-envelope'],
                                'cp_m_phone' => ['Phone', 'bx-phone'],
                                'cp_m_application_id' => ['Application ID', 'bx-id-card'],
                                'cp_m_registered' => ['Registered On', 'bx-calendar'],
                                'cp_m_channel_code' => ['Channel Code', 'bx-broadcast'],
                                'cp_m_ip' => ['IP Address', 'bx-globe'],
                                'cp_m_location' => ['Location', 'bx-map'],
                                'cp_m_device' => ['Device', 'bx-devices'],
                                'cp_m_last_active' => ['Last Active', 'bx-time'],
                                'cp_m_pg' => ['PG Auth (Merchant Create)', 'bx-cloud-upload'],
                            ];
                            $CP_A = [
                                'cp_a_business' => ['Business Name', 'bx-buildings'],
                                'cp_a_entity' => ['Entity Type', 'bx-category'],
                                'cp_a_signatory' => ['Signatory', 'bx-user'],
                                'cp_a_pan' => ['PAN', 'bx-id-card'],
                                'cp_a_business_pan' => ['Business PAN', 'bx-id-card'],
                                'cp_a_gstin' => ['GSTIN', 'bx-receipt'],
                                'cp_a_address' => ['Operating Address', 'bx-map-pin'],
                                'cp_a_bank' => ['Bank Details', 'bx-credit-card'],
                                'cp_a_verify' => ['Verification badges', 'bx-check-shield'],
                                'cp_a_documents' => ['Documents', 'bx-folder'],
                            ];
                            function cp_card($k, $lbl, $ic, $current)
                            {
                                $on = strtolower(trim((string)($current[$k] ?? 'on'))) === 'on';
                                echo '<label class="cp-card"><input type="checkbox" name="' . $k . '" ' . ($on ? 'checked' : '') . '>'
                                    . '<span class="cp-ic"><i class="bx ' . $ic . '"></i></span>'
                                    . '<span class="cp-t">' . htmlspecialchars($lbl) . '</span>'
                                    . '<span class="cp-chk"><i class="bx bx-check"></i></span></label>';
                            }
                            ?>

                            <div class="cp-sub">Merchant fields (eye / detail)</div>
                            <div class="cp-grid">
                                <?php foreach ($CP_M as $k => $d) cp_card($k, $d[0], $d[1], $current); ?>
                            </div>

                            <div class="cp-sub">Application fields (detail)</div>
                            <div class="cp-grid">
                                <?php foreach ($CP_A as $k => $d) cp_card($k, $d[0], $d[1], $current); ?>
                            </div>
                        </section>

                    </div>
                </div>
            </form>

        </div>
    </div>

    <script>
        /* Sidebar active highlight on scroll + smooth anchor */
        (function() {
            const links = document.querySelectorAll('.st-side a');
            links.forEach(a => {
                a.addEventListener('click', function() {
                    links.forEach(x => x.classList.remove('is-active'));
                    this.classList.add('is-active');
                });
            });

            const sections = document.querySelectorAll('.st-section');

            function onScroll() {
                const y = window.scrollY + 140;
                let active = null;
                sections.forEach(s => {
                    if (s.offsetTop <= y) active = s.id;
                });
                if (active) {
                    links.forEach(a => a.classList.toggle('is-active', a.getAttribute('href') === '#' + active));
                }
            }
            window.addEventListener('scroll', onScroll, {
                passive: true
            });

            /* 🔁 On submit, remember the current hash so the PRG redirect lands us back here */
            const form = document.getElementById('settingsForm');
            if (form) {
                form.addEventListener('submit', function() {
                    const ret = document.getElementById('__return_to');
                    if (ret) ret.value = 'settings.php' + (window.location.hash || '');
                });
            }

            /* 🧹 Auto-clear the ?saved= URL param after a short delay so refresh doesn't keep showing the toast */
            if (window.location.search.indexOf('saved=') !== -1) {
                setTimeout(function() {
                    const cleanUrl = window.location.pathname + (window.location.hash || '');
                    history.replaceState(null, '', cleanUrl);
                }, 300);
            }
        })();
    </script>

    <?php include 'template/footer-copyright.php'; ?>
</div>