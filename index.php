<?php
// echo "hello";
include 'db.php';
$kid = $_GET['kid'] ?? '';
$kyc = $_SESSION['kyc'][$kid] ?? [];



include 'auth/kms/kms_config.php';
include_once 'auth/kms/kms_helper.php';
session_start();

/* ════════════════════════════════════════════════════════════════════
   🔐 ENCRYPTION HEALTH CHECK — runs before anything else renders.
   Encrypts a test word via KMS, verifies the result is a real envelope
   (non-empty, different from plaintext) AND decrypts back to the same
   word. If ANY step fails, the session is unsafe to continue (data
   would be saved unencrypted) → force logout immediately.
   ════════════════════════════════════════════════════════════════════ */
(function () {
    $ok = false;
    try {
        $probe = 'ENC_HEALTH_' . bin2hex(random_bytes(4));
        $enc   = function_exists('encryptData') ? encryptData($probe) : '';
        if (is_string($enc) && $enc !== '' && $enc !== $probe) {
            /* must look like a KMS envelope: base64 → JSON {ciphertext,iv,tag,key} */
            $raw = base64_decode($enc, true);
            if ($raw !== false && $raw !== '' && $raw[0] === '{') {
                $j = json_decode($raw, true);
                if (is_array($j) && isset($j['ciphertext'], $j['iv'], $j['tag'], $j['key'])) {
                    /* round-trip: decrypt must return the exact probe */
                    if (function_exists('decryptData') && decryptData($enc) === $probe) {
                        $ok = true;
                    }
                }
            }
        }
    } catch (\Throwable $e) {
        error_log('[ENC HEALTH] exception: ' . $e->getMessage());
        $ok = false;
    }
    if (!$ok) {
        error_log('[ENC HEALTH] FAILED — encryption not working, forcing logout. ip=' . ($_SERVER['REMOTE_ADDR'] ?? ''));
        header('Location: merchants/merchant_logout.php');
        exit;
    }
})();



// ini_set('display_errors', 0);
// error_reporting(E_ALL);

/* ⚙️ Settings — feature flags */
include 'lib/settings_helper.php';

/* 🔐 Security helpers (IP block) */
require_once __DIR__ . '/lib/security_helper.php';

/* 🚫 IP block — show suspicious-activity page (admins bypass) */
$__idxIp = sec_client_ip();
$__idxIpB = sec_is_ip_blocked($__idxIp);
if (
    !empty($__idxIpB['blocked']) &&
    (!isset($_SESSION['user']) || ($_SESSION['user']['role'] ?? '') !== 'admin')
) {
    $__susReason  = htmlspecialchars($__idxIpB['reason']);
    $__susAppName = htmlspecialchars(setting('app_name', 'iMoneyPG'));
    $__susSupport = htmlspecialchars(setting('support_email', 'support@imoneypg.com'));
    ?><!doctype html><html><head>
        <meta charset="utf-8">
        <title>Access Blocked — <?= $__susAppName ?></title>
        <link href="https://fonts.googleapis.com/css2?family=Inter:wght@500;700;800&display=swap" rel="stylesheet">
        <link href="https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css" rel="stylesheet">
        <style>
            body { margin:0;min-height:100vh;display:grid;place-items:center;
                background:linear-gradient(135deg,#0a1929,#3f0e0e);color:#fff;
                font-family:'Inter',sans-serif; }
            .sb { max-width:480px;width:92%;text-align:center;padding:40px 30px;
                background:rgba(255,255,255,0.06);border:1px solid rgba(255,255,255,0.10);
                border-radius:20px;backdrop-filter:blur(20px); }
            .sb i { font-size:54px;color:#fca5a5;margin-bottom:14px; }
            .sb h1 { font-size:24px;margin:0 0 8px;letter-spacing:-0.5px; }
            .sb p  { font-size:13px;color:#cbd5e1;line-height:1.55;margin:6px 0 0; }
            .sb a  { color:#60a5fa;text-decoration:none;font-weight:600; }
            .sb .reason {
                background: rgba(239,68,68,0.12);
                border: 1px solid rgba(252,165,165,0.30);
                border-radius: 10px;
                padding: 10px 12px;
                margin-top: 14px;
                font-size: 12.5px;
                color: #fecaca;
                text-align: left;
            }
        </style>
    </head><body>
        <div class="sb">
            <i class='bx bx-shield-x'></i>
            <h1>Suspicious Activity Detected</h1>
            <p>Multiple suspicious requests from your network have triggered an automatic block. Onboarding is paused for safety.</p>
            <?php if ($__susReason !== ''): ?>
                <div class="reason"><b style="color:#fca5a5;text-transform:uppercase;font-size:10.5px;letter-spacing:0.6px;">Reason</b><br><?= $__susReason ?></div>
            <?php endif; ?>
            <p style="margin-top:16px;font-size:12px;">Need help? <a href="mailto:<?= $__susSupport ?>"><?= $__susSupport ?></a></p>
        </div>
    </body></html><?php
    exit;
}

/* 🔒 Force HTTPS (skip for localhost / CLI) */
if (
    setting_is_on('force_https') &&
    php_sapi_name() !== 'cli' &&
    empty($_SERVER['HTTPS']) &&
    !in_array(($_SERVER['HTTP_HOST'] ?? ''), ['localhost','127.0.0.1'], true) &&
    strpos(($_SERVER['HTTP_HOST'] ?? ''), 'localhost') === false
) {
    $url = 'https://' . ($_SERVER['HTTP_HOST'] ?? '') . ($_SERVER['REQUEST_URI'] ?? '/');
    header("Location: $url", true, 301);
    exit;
}

/* 🚧 Maintenance mode — show full-page for non-admins */
if (
    setting_is_on('maintenance_mode') &&
    (!isset($_SESSION['user']) || ($_SESSION['user']['role'] ?? '') !== 'admin')
) {
    $__mAppName = htmlspecialchars(setting('app_name', 'iMoneyPG'));
    $__mSupport = htmlspecialchars(setting('support_email', 'support@imoneypg.com'));
    ?><!doctype html><html><head>
        <meta charset="utf-8">
        <title>Under Maintenance — <?= $__mAppName ?></title>
        <link href="https://fonts.googleapis.com/css2?family=Inter:wght@500;700;800&display=swap" rel="stylesheet">
        <link href="https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css" rel="stylesheet">
        <style>
            body { margin:0; min-height:100vh; display:grid; place-items:center;
                background: linear-gradient(135deg, #0a1929, #1e1b4b); color:#fff;
                font-family: 'Inter', sans-serif; }
            .mb { max-width: 460px; width: 92%; text-align:center; padding: 40px 30px;
                background: rgba(255,255,255,0.06); border:1px solid rgba(255,255,255,0.10);
                border-radius: 20px; backdrop-filter: blur(20px); }
            .mb i { font-size: 56px; color: #fbbf24; margin-bottom: 14px; }
            .mb h1 { font-size: 24px; margin: 0 0 8px; letter-spacing: -0.5px; }
            .mb p  { font-size: 13.5px; color: #cbd5e1; line-height: 1.6; }
            .mb a  { color: #60a5fa; text-decoration: none; font-weight: 600; }
        </style>
    </head><body>
        <div class="mb">
            <i class='bx bx-wrench'></i>
            <h1>We'll be right back</h1>
            <p><?= $__mAppName ?> is under planned maintenance.<br>Please check back in a little while.</p>
            <p style="margin-top:16px;font-size:12px;">Questions? <a href="mailto:<?= $__mSupport ?>"><?= $__mSupport ?></a></p>
        </div>
    </body></html><?php
    exit;
}

// KMS AWS Dec
function decryptData($data)
{
    if (empty($data))
        return $data;

    global $kmsClient;

    $decoded = json_decode(base64_decode($data), true);

    /* 🔥 IF NOT KMS FORMAT → RETURN AS IT IS */
    if (!is_array($decoded) || !isset($decoded['key'])) {
        return $data;
    }

    try {
        $result = $kmsClient->decrypt([
            'CiphertextBlob' => base64_decode($decoded['key'])
        ]);

        $plainKey = $result['Plaintext'];

        $decrypted = openssl_decrypt(
            base64_decode($decoded['ciphertext']),
            'aes-256-gcm',
            $plainKey,
            OPENSSL_RAW_DATA,
            base64_decode($decoded['iv']),
            base64_decode($decoded['tag'])
        );

        return $decrypted !== false ? $decrypted : $data;
    } catch (Exception $e) {
        return $data; // 🔥 fail safe
    }
}

// descrypt array
function decryptArray($data)
{
    if (!is_array($data))
        return $data;

    foreach ($data as $key => $value) {

        if (is_null($value)) {
            $data[$key] = '';
            continue;
        }

        if (is_string($value) && $value !== '') {

            $first = decryptData($value);
            $second = decryptData($first);

            $final = $second ?: $first;

            $data[$key] = $final ?? '';
        } else {
            $data[$key] = $value;
        }
    }

    return $data;
}
/* 🔥 CLEAN OLD OTP SESSIONS */

// email OTP
unset($_SESSION['otp_data']);

// phone OTP
unset($_SESSION['phone_otp_data']);

// forgot flow
unset($_SESSION['forgot_otp_data']);
unset($_SESSION['forgot_verified']);

// legacy (agar use kiya ho)
unset($_SESSION['otp']);
unset($_SESSION['otp_time']);
unset($_SESSION['otp_attempts']);
unset($_SESSION['phone_otp']);


error_reporting(0);

// error_reporting(E_ALL);
// ini_set('display_errors', 1);

$adminname = '';
$rolevalue = '';
$username = '';
$fieldhide = false;

/* 🔥 DECRYPT SESSION EMAIL */
$merchantuseremail = $_SESSION['merchant_info']['email'] ?? '';
// echo $merchantemail;
$merchantuseremail = decryptData($merchantuseremail);
// echo "merchemail" . $merchantuseremail;
if (isset($_SESSION['user'])) {
    header("Location: merchants-list.php");
    exit;
}


if (
    // ❌ merchant login nahi hai
    (!isset($_SESSION['merchant_info']) || empty($_SESSION['merchant_info']['username']))
    // ❌ aur admin bhi nahi hai
    && (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'admin')
) {
    header("Location: merchants/merchant_login.php");
    exit;
}

/* =========================
   🚫 BLOCK + SESSION GUARD (merchant side only)
   - If merchant is blocked → render full-page "You're Blocked" screen and exit
   - If their session is force-logged-out → kill session + redirect to login
   Admin role bypasses this entirely.
========================= */
if (
    isset($_SESSION['merchant_info']) &&
    !empty($_SESSION['merchant_info']['merchant_id']) &&
    (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'admin')
) {
    $__guard_mid = $_SESSION['merchant_info']['merchant_id'];
    $__guard_tok = $_SESSION['session_token'] ?? '';

    /* (a) session-token still active? */
    if ($__guard_tok !== '') {
        if ($__gs = $mysqli->prepare("SELECT status FROM user_sessions WHERE merchant_id = ? AND session_token = ? ORDER BY id DESC LIMIT 1")) {
            $__gs->bind_param("ss", $__guard_mid, $__guard_tok);
            $__gs->execute();
            $__gsr = $__gs->get_result()->fetch_assoc();
            $__gs->close();
            $__gss = $__gsr ? strtolower(trim((string)($__gsr['status'] ?? ''))) : 'logged_out';
            if (!$__gsr || $__gss !== 'active') {
                session_unset();
                session_destroy();
                header("Location: merchants/merchant_login.php?reason=logged_out");
                exit;
            }
        }
    }

    /* (b) merchant blocked? → render block screen */
    if ($__gb = $mysqli->prepare("SELECT merchant_blocked, block_reason FROM merchant_info WHERE merchant_id = ? LIMIT 1")) {
        $__gb->bind_param("s", $__guard_mid);
        $__gb->execute();
        $__gbr = $__gb->get_result()->fetch_assoc();
        $__gb->close();

        if ($__gbr && strtolower(trim((string)($__gbr['merchant_blocked'] ?? 'no'))) === 'yes') {
            $__blockReason = trim((string)($__gbr['block_reason'] ?? ''));
            ?>
            <!doctype html>
            <html lang="en">
            <head>
                <meta charset="utf-8">
                <meta name="viewport" content="width=device-width,initial-scale=1">
                <title>Account Blocked — iMoneyPG</title>
                <link rel="icon" href="assets/images/imoneypayfav.jpg" type="image/png" />
                <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
                <link href="https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css" rel="stylesheet">
                <style>
                    * { box-sizing: border-box; }
                    html, body {
                        margin: 0; padding: 0;
                        min-height: 100vh;
                        font-family: 'Inter', -apple-system, sans-serif;
                        background: linear-gradient(135deg, #0a1929 0%, #1e1b4b 60%, #0f172a 100%);
                        color: #fff;
                        display: grid; place-items: center;
                    }
                    .blk-card {
                        max-width: 480px;
                        width: 92%;
                        background: rgba(255,255,255,0.06);
                        backdrop-filter: blur(20px);
                        -webkit-backdrop-filter: blur(20px);
                        border: 1px solid rgba(255,255,255,0.12);
                        border-radius: 22px;
                        padding: 40px 36px 32px;
                        text-align: center;
                        box-shadow: 0 30px 80px rgba(0,0,0,0.40);
                        animation: blkIn 0.35s ease;
                    }
                    @keyframes blkIn {
                        from { opacity: 0; transform: translateY(20px); }
                        to   { opacity: 1; transform: translateY(0); }
                    }
                    .blk-icon {
                        width: 84px; height: 84px;
                        margin: 0 auto 18px;
                        border-radius: 50%;
                        background: linear-gradient(135deg, rgba(239,68,68,0.30), rgba(220,38,38,0.20));
                        color: #fee2e2;
                        display: grid; place-items: center;
                        font-size: 44px;
                        box-shadow: 0 10px 30px rgba(239,68,68,0.25);
                    }
                    .blk-title {
                        font-size: 26px;
                        font-weight: 800;
                        letter-spacing: -0.6px;
                        margin: 0 0 8px;
                    }
                    .blk-sub {
                        font-size: 14px;
                        color: #cbd5e1;
                        line-height: 1.55;
                        margin: 0 0 18px;
                    }
                    .blk-reason {
                        background: rgba(239,68,68,0.10);
                        border: 1px solid rgba(252,165,165,0.30);
                        border-radius: 12px;
                        padding: 12px 14px;
                        margin-bottom: 22px;
                        font-size: 13px;
                        color: #fecaca;
                        text-align: left;
                    }
                    .blk-reason b {
                        display: block;
                        font-size: 10.5px;
                        color: #fca5a5;
                        text-transform: uppercase;
                        letter-spacing: 0.6px;
                        margin-bottom: 4px;
                        font-weight: 700;
                    }
                    .blk-actions {
                        display: flex;
                        gap: 10px;
                        justify-content: center;
                        flex-wrap: wrap;
                    }
                    .blk-btn {
                        display: inline-flex;
                        align-items: center;
                        gap: 6px;
                        padding: 11px 22px;
                        border-radius: 100px;
                        font-size: 13px;
                        font-weight: 600;
                        text-decoration: none !important;
                        transition: 0.2s ease;
                        cursor: pointer;
                        border: none;
                    }
                    .blk-btn-primary {
                        background: linear-gradient(135deg, #3b82f6, #1d4ed8);
                        color: #fff !important;
                        box-shadow: 0 8px 22px rgba(59,130,246,0.40);
                    }
                    .blk-btn-primary:hover { transform: translateY(-2px); box-shadow: 0 12px 28px rgba(59,130,246,0.50); }
                    .blk-btn-ghost {
                        background: rgba(255,255,255,0.08);
                        color: #cbd5e1 !important;
                        border: 1px solid rgba(255,255,255,0.12);
                    }
                    .blk-btn-ghost:hover { background: rgba(255,255,255,0.14); color: #fff !important; }
                    .blk-foot {
                        margin-top: 18px;
                        font-size: 11.5px;
                        color: #64748b;
                    }
                </style>
            </head>
            <body>
                <div class="blk-card">
                    <div class="blk-icon"><i class='bx bx-block'></i></div>
                    <h1 class="blk-title">You're Blocked</h1>
                    <p class="blk-sub">
                        Your account has been blocked by the administrator.<br>
                        Onboarding cannot continue from this point.
                    </p>
                    <?php if ($__blockReason !== ''): ?>
                        <div class="blk-reason">
                            <b>Reason</b>
                            <?= htmlspecialchars($__blockReason) ?>
                        </div>
                    <?php endif; ?>
                    <div class="blk-actions">
                        <a class="blk-btn blk-btn-primary" href="https://www.imoneypay.in/contact-us" target="_blank">
                            <i class='bx bx-support'></i> Contact Support
                        </a>
                        <a class="blk-btn blk-btn-ghost" href="merchants/merchant_logout.php">
                            <i class='bx bx-log-out'></i> Logout
                        </a>
                    </div>
                    <p class="blk-foot">
                        If you believe this is a mistake, please reach out to support with your application ID.
                    </p>
                </div>
            </body>
            </html>
            <?php
            exit;
        }
    }
}
/* =========================
   ✅ ROLE HANDLING
========================= */

// Admin
if (isset($_SESSION['user']) && $_SESSION['user']['role'] === 'admin') {
    $adminname = $_SESSION['user']['username'];
}

// Merchant
if (isset($_SESSION['merchant_info']) && !empty($_SESSION['merchant_info']['username'])) {
    $merchantname = $_SESSION['merchant_info']['username'];
}
/* =========================
   🔍 FETCH MERCHANT
========================= */

$merData = [];

$merResult = mysqli_query($mysqli, "SELECT * FROM merchant_info");

while ($row = mysqli_fetch_assoc($merResult)) {

    $decEmail = decryptData($row['email']);

    if ($merchantuseremail === $decEmail) {
        $merData = $row;
        break;
    }
}


/* 🔥 USERNAME */
$username = decryptData($_SESSION['merchant_info']['username']);
// echo "user" . $username;

/* 🔥 APPLICATION ID */
$application_id = $merData['application_id'] ?? '';
$_SESSION['merchant_info']['application_id'] = $application_id;
// echo "applicationid" . $application_id;

/* =========================
   🚀 CREATE APPLICATION
========================= */
if (empty($application_id) && ($_SESSION['merchant_info'])) {

    $prefix = "IMONEY";

    /* F-29: prepared statement for the duplicate-id check */
    do {

        $randomNumber = str_pad((string) random_int(0, 99999), 5, '0', STR_PAD_LEFT);
        $uniqueID = $prefix . $randomNumber;

        $chkStmt = $mysqli->prepare("SELECT id FROM business_applications WHERE id = ? LIMIT 1");
        $chkStmt->bind_param("s", $uniqueID);
        $chkStmt->execute();
        $chkRes = $chkStmt->get_result();
        $exists = ($chkRes && $chkRes->num_rows > 0);
        $chkStmt->close();
    } while ($exists);

    $application_id = $uniqueID;
    // echo $application_id;

    /* 1️⃣ create application first */
    $res1 = mysqli_query($mysqli, "
INSERT INTO business_applications (id,onboarding_step,status)
VALUES ('$application_id',0,'Not Completed')
");

    if (!$res1) {

        die("APP INSERT ERROR: " . mysqli_error($mysqli));
    }

    /* 2️⃣ then create documents row */
    $res2 = mysqli_query($mysqli, "
INSERT INTO business_documents (application_id)
VALUES ('$application_id')
");

    if (!$res2) {
        die("DOC INSERT ERROR: " . mysqli_error($mysqli));
    }

    /* 3️⃣ update merchant */

    $sessionEncEmail = $_SESSION['merchant_info']['email'];

    /* 🔥 ONLY FIX APPLIED (EMAIL → MERCHANT_ID) */
    $res3 = mysqli_query($mysqli, "
UPDATE merchant_info
SET application_id='$application_id'
WHERE merchant_id='" . $merData['merchant_id'] . "'
");

    if (!$res3) {
        die("UPDATE ERROR: " . mysqli_error($mysqli));
    }
} else {
    header("merchants/merchant_logout.php");
}

// echo "applicationid" . $application_id;

/* 🔥 DECRYPT MERCHANT DATA */
$merData = decryptArray($merData);

$merchantusername = $merData['application_id'];
/* =========================
   📄 FETCH APPLICATION
========================= */

if ($application_id != '') {

    $appQuery = "SELECT * FROM business_applications WHERE id = '$application_id'";
    $appResult = mysqli_query($mysqli, $appQuery);

    $appData = $appResult ? mysqli_fetch_assoc($appResult) : [];

    $appData = decryptArray($appData);

    $id = $appData['id'] ?? null;
    $gstin = $appData['gstin'] ?? '';
    $pan = $appData['pan'] ?? '';
    $status = $appData['status'] ?? '';
    $coment = $appData['coment'] ?? '';
    $merchant_trash = $appData['merchant_trash'] ?? 0;
}

/* =========================
   📊 FLOW STEP
========================= */

if ($application_id) {

    $q = mysqli_query($mysqli, "
        SELECT onboarding_step, status
        FROM business_applications
        WHERE id='$application_id'
    ");

    $row = mysqli_fetch_assoc($q);

    /* 🔥 onboarding complete (step 5) OR application Verified → dashboard pe bhej do */
    $__obStep  = (int)($row['onboarding_step'] ?? 0);
    $__appStat = strtolower(trim((string)($row['status'] ?? '')));
    if ($__obStep === 5 || $__appStat === 'verified') {
        header("Location: merchants/dashboard.php");
        exit;
    }
}

$flowStep = $appData['flow_step'] ?? 1;

/* =========================
   📂 DOCUMENTS
========================= */

$docQuery = "SELECT * FROM business_documents WHERE application_id = '$application_id'";
$docResult = mysqli_query($mysqli, $docQuery);
$docData = $docResult ? mysqli_fetch_assoc($docResult) : [];

$docData = decryptArray($docData);

?>
<?php

$name = $appData['fullname'] ?? '';
$aadhaar = $appData['aadhaarnumber'] ?? '';
$pan = $appData['pannumber'] ?? '';


$dobRaw = $appData['dob_auth1'] ?? '';

$dob = '-';

if (!empty($dobRaw) && $dobRaw !== '0000-00-00') {

    // ✅ detect format
    if (strpos($dobRaw, '/') !== false) {
        $dateObj = DateTime::createFromFormat('d/m/Y', $dobRaw);
    } else {
        $dateObj = new DateTime($dobRaw);
    }

    if ($dateObj) {
        $dob = $dateObj->format('d M Y');
    }
}

$address = $appData['address_auth1'] ?? '';

$photo = $docData['photograph'] ?? '';

/* 🔥 MASK */
$aadhaarMasked = $aadhaar ? "XXXX XXXX " . substr($aadhaar, -4) : '';
$panMasked = $pan;
// $panMasked     = $pan ? substr($pan, 0, 5) . "*****" : '';


// ////////////////////////////////////

$name2 = $appData['fullnameadn'] ?? '';
$aadhaar2 = $appData['aadhaarnumberadn'] ?? '';
$pan2 = $appData['pannumberadn'] ?? '';


$dobRaw2 = $appData['dob_auth2'] ?? '';

$dob2 = '-';

if (!empty($dobRaw2) && $dobRaw2 !== '0000-00-00') {

    // ✅ detect format
    if (strpos($dobRaw2, '/') !== false) {
        $dateObj2 = DateTime::createFromFormat('d/m/Y', $dobRaw2);
    } else {
        $dateObj2 = new DateTime($dobRaw2);
    }

    if ($dateObj2) {
        $dob2 = $dateObj2->format('d M Y');
    }
}

$address2 = $appData['address_auth2'] ?? '';

$photo2 = $docData['signatoryphotoadnfile'] ?? '';

/* 🔥 MASK */
$aadhaarMasked2 = $aadhaar2 ? "XXXX XXXX " . substr($aadhaar2, -4) : '';
$panMasked2 = $pan2;


$email_verified = $appData['email_verified'] ?? 0;
$phone_verified = $appData['phone_verified'] ?? 0;

$isProprietorship = strtolower(trim($appData['entity'])) == "proprietorship";
$isTrust = strtolower(trim($appData['entity'])) == "trust";

?>


<!DOCTYPE html>
<html>

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" href="assets/images/imoneypayfav.jpg" type="image/png" />
    <link href="assets/plugins/simplebar/css/simplebar.css" rel="stylesheet" />
    <!-- <link href="assets/plugins/perfect-scrollbar/css/perfect-scrollbar.css" rel="stylesheet" /> -->
    <link href="assets/plugins/metismenu/css/metisMenu.min.css" rel="stylesheet" />
    <link href="assets/plugins/bs-stepper/css/bs-stepper.css" rel="stylesheet" />
    <!-- <link href="assets/css/pace.min.css" rel="stylesheet" />
    <script src="assets/js/pace.min.js"></script> -->
    <link href="assets/css/bootstrap.min.css" rel="stylesheet">
    <link href="assets/css/bootstrap-extended.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Roboto:wght@400;500&display=swap" rel="stylesheet">
    <link href="assets/css/app.css" rel="stylesheet">
    <link href="assets/css/icons.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/dark-theme.css" />
    <link rel="stylesheet" href="assets/css/semi-dark.css" />
    <link rel="stylesheet" href="assets/css/header-colors.css" />
    <link href="https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

    <!-- date ui library -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
    <!-- <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"> -->
    <title>iMoneyPG - Merchant Onboarding Form</title>
    <link rel="stylesheet" href="style.css?v=<?php echo time(); ?>">
    <link rel="stylesheet" href="style1.css?v=<?php echo time(); ?>">

    <style>
        #hamburger {
            cursor: pointer;
            display: none;
        }

        @media (max-width:1008px) {


            .phone-img {
                display: block;
            }

            .main-body {
                /* padding: 10px; */
            }

            .business-grid {
                gap: 10px;

                grid-template-columns: repeat(2, 1fr);
                max-width: 100%;
                margin: 10px auto;
            }

            #main-box {
                width: calc(100% - 10px) !important;
                padding: 1px !important;

            }

            .content-card {
                width: 100% !important;
            }

            .hamburger {
                display: block !important;
            }

            .user-profile-main {
                display: block;
            }

            .otp-input,
            .otp-inputaadhaar,
            .otp-phoneinput,
            .otp-resend,
            .otp-auth2,
            .otp-emailadn,
            .otp-aadhaaradn {
                width: 43px !important;
                height: 43px !important;
            }

            #myForm {
                height: 100vh !important;
                /* background-position: center right; */
                background-position: right -45px center;
            }

            .top-actions {
                display: none;
            }

            #bankcircle {
                /* width: 44px !important;
     height: 44px !important; */

            }

            .sidebar {
                position: fixed;
                top: 0;
                left: -280px;
                width: 265px;
                height: 100vh;
                /* background: rgba(255, 255, 255, 0.7); */
                /* backdrop-filter: blur(20px); */
                /* -webkit-backdrop-filter: blur(20px); */
                box-shadow: 0 20px 60px rgba(0, 0, 0, 0.15);
                transition: all 0.4s cubic-bezier(0.25, 1, 0.5, 1);
                z-index: 10000;
                border-right: 1px solid rgba(255, 255, 255, 0.2);
            }

            #sidebar.sidebar-open {
                left: 0;
            }

            .col-md-8 {
                flex: 0 0 auto;
                width: 100% !important;
            }

            .sidebar.sidebar-open~.contennt {
                transform: translateX(220px) scale(0.98);
                filter: blur(2px);
                opacity: 0.9;
                transition: all 0.4s cubic-bezier(0.25, 1, 0.5, 1);
            }

            #overlay {
                position: fixed;
                top: 0;
                left: 0;
                width: 100%;
                height: 100vh;
                background: rgba(0, 0, 0, 0.3);
                backdrop-filter: blur(3px);
                opacity: 0;
                visibility: hidden;
                transition: all 0.3s ease;
                z-index: 998;
            }

            #overlay.active {
                opacity: 1;
                visibility: visible;
            }

            .hamburger.active {
                transform: rotate(90deg) scale(1.1);
            }

            .content-card {
                padding: 20px 0px !important;
            }

            .sidebar::before {
                content: "";
                position: absolute;
                top: 0;
                right: -2px;
                width: 3px;
                height: 100vh;
                /* background: linear-gradient(to bottom, #00c6ff, #0072ff); */
                opacity: 0.6;
            }

            .rz-title {
                font-size: 35px;
            }

            .topbaar {
                position: sticky;
                top: 0;
                z-index: 1000;
                background: rgba(255, 255, 255, 0.9) !important;
                backdrop-filter: blur(20px) saturate(180%) !important;
                -webkit-backdrop-filter: blur(20px) saturate(180%) !important;
                box-shadow: 0 8px 30px rgba(0, 0, 0, 0.04);


            }

            #logoimage {
                margin: 0px !important;
            }

            .businesssdetailstitle {
                margin-top: 5px !important;
            }

            .profile-dropdown {
                z-index: 999999999 !important;
            }


            /* .overlay {
        display: none;
    }

    .overlay.active {
        display: block;
    }

    .main-content {
        margin-left: 0px !important;
        margin: 0px !important;
        width: 100% !important;
    } */

        }

        .profile-menu {
            z-index: 999999999 !important;
        }


        /* ====================================================
           🔥 ONBOARDING UI POLISH — animations + smooth feel
        ==================================================== */

        /* Smooth step transition when active */
        .step-section {
            display: none;
        }
        .step-section.active {
            display: block;
            animation: stepFadeIn 0.45s cubic-bezier(.4,0,.2,1);
        }
        @keyframes stepFadeIn {
            from { opacity: 0; transform: translateY(20px); }
            to   { opacity: 1; transform: translateY(0); }
        }

        /* Form input focus polish */
        .form-control:focus,
        .form-select:focus {
            border-color: #3b82f6 !important;
            box-shadow: 0 0 0 4px rgba(59,130,246,.10) !important;
            transition: 0.2s ease;
        }

        /* Button hover bounce */
        .im-button,
        .btn-primary {
            transition: 0.25s cubic-bezier(.4,0,.2,1) !important;
            position: relative;
            overflow: hidden;
        }
        .im-button:hover:not(:disabled),
        .btn-primary:hover:not(:disabled) {
            transform: translateY(-2px);
            box-shadow: 0 14px 30px rgba(13,110,253,.35) !important;
        }
        .im-button:active,
        .btn-primary:active {
            transform: translateY(0);
        }

        /* Inline error shake */
        .text-danger:not(.d-none) {
            animation: errorShake 0.35s ease;
        }
        @keyframes errorShake {
            0%, 100% { transform: translateX(0); }
            20%      { transform: translateX(-5px); }
            40%      { transform: translateX(5px); }
            60%      { transform: translateX(-3px); }
            80%      { transform: translateX(3px); }
        }

        /* Stepper sidebar — active step glow */
        .bs-stepper .step.active .bs-stepper-circle {
            background: linear-gradient(135deg, #3b82f6, #1d4ed8) !important;
            box-shadow: 0 0 0 4px rgba(59,130,246,.15);
            transform: scale(1.05);
            transition: 0.3s ease;
        }

        /* OTP input animation */
        .otp-input,
        .otp-phoneinput,
        .otp-inputaadhaar,
        .otp-emailadn,
        .otp-aadhaaradn,
        .otp-auth2 {
            transition: 0.2s ease !important;
        }
        .otp-input:focus,
        .otp-phoneinput:focus,
        .otp-inputaadhaar:focus,
        .otp-emailadn:focus,
        .otp-aadhaaradn:focus,
        .otp-auth2:focus {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(59,130,246,.20);
        }

        /* File upload zone hover */
        .upload-card,
        input[type="file"] + label {
            transition: 0.25s;
        }

        /* Progress bar smooth */
        #stepProgressBar {
            transition: width 0.5s cubic-bezier(.4,0,.2,1), background 0.3s;
        }

        /* Verified pill pulse */
        .text-success {
            animation: greenGlow 2s ease-in-out infinite;
        }
        @keyframes greenGlow {
            0%, 100% { text-shadow: 0 0 0 rgba(16,185,129,0); }
            50%      { text-shadow: 0 0 8px rgba(16,185,129,.4); }
        }

        /* Toast smooth */
        #kycToast {
            transition: 0.4s cubic-bezier(.4,0,.2,1);
        }

        /* Save/Continue button when disabled (during submit) */
        button:disabled {
            opacity: 0.65;
            cursor: not-allowed !important;
        }

        /* Card hover lift on biz-card */
        .biz-card {
            transition: 0.3s cubic-bezier(.4,0,.2,1) !important;
            cursor: pointer;
        }
        .biz-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 12px 28px rgba(59,130,246,.18) !important;
        }
        .biz-card.active {
            border-color: #3b82f6 !important;
            box-shadow: 0 0 0 3px rgba(59,130,246,.15), 0 10px 24px rgba(59,130,246,.20) !important;
        }

        /* Sidebar item hover */
        .step-trigger {
            transition: 0.25s ease;
        }
        .step-trigger:hover {
            background: rgba(59,130,246,.05);
        }

        /* Smooth scroll for scroll box */
        #scrollBox {
            scroll-behavior: smooth;
        }
    </style>

</head>

<body>
    <!-- splash screen -->
    <div id="splashScreen">

        <div class="splash-loader">

            <div class="loader-flower">
                <span></span>
                <span></span>
                <span></span>
                <span></span>
            </div>

            <p class="splash-text">Initializing your application…</p>

        </div>

    </div>

    <!-- status bar -->
    <div id="netStatusBar" class="net-bar hidden">
        <span id="netText">Checking internet...</span>
    </div>

    <!-- kyc toast -->
    <div id="kycToast" class="kyc-toast d-none">
        <div class="toast-content">
            <div class="spinner"></div>
            <span id="toastText">Generating preview...</span>
        </div>
    </div>

    <div id="overlay"></div>

    <!-- save dialogue -->
    <div id="saveDialog" class="save-dialog">
        <div class="save-box">
            <h4>Save your progress?</h4>
            <p>Your business details will be saved securely.</p>

            <div class="dialog-buttons">
                <button class="btn-cancel" onclick="closeSaveDialog()">Cancel</button>
                <button class="btn-save" onclick="saveBusiness()">Save & Continue</button>
            </div>
        </div>
    </div>
    <!-- save authorized signatory -->
    <div id="saveDialogSignatory" class="save-dialog">
        <div class="save-box">
            <h4>Save your progress?</h4>
            <p>Your business details will be saved securely.</p>

            <div class="dialog-buttons">
                <button class="btn-cancel" onclick="closeSaveDialog()">Cancel</button>
                <button class="btn-save" onclick="saveSignatory()">Save & Continue</button>
            </div>
        </div>
    </div>
    <!-- save  bank details -->
    <div id="saveDialogBank" class="save-dialog">
        <div class="save-box">
            <h4>Save your progress?</h4>
            <p>Your business details will be saved securely.</p>

            <div class="dialog-buttons">
                <button class="btn-cancel" onclick="closeSaveDialog()">Cancel</button>
                <button class="btn-save" onclick="saveBankDetails()">Save & Continue</button>
            </div>
        </div>
    </div>
    <!-- save  documents details -->
    <div id="saveDialogDocuments" class="save-dialog">
        <div class="save-box">
            <h4>Save your progress?</h4>
            <p>Your business details will be saved securely.</p>

            <div class="dialog-buttons">
                <button class="btn-cancel" onclick="closeSaveDialog()">Cancel</button>
                <button class="btn-save" onclick="saveDocuments()">Save & Continue</button>
            </div>
        </div>
    </div>

    <!-- topbar -->
    <style>
        .app-id-badge{
            display:inline-flex; align-items:center; gap:6px; margin-left:14px;
            padding:5px 12px; border-radius:999px; font-size:12.5px; font-weight:600;
            letter-spacing:.2px; color:#1d4ed8; white-space:nowrap; line-height:1;
            background:linear-gradient(135deg,#eff6ff,#e0e7ff);
            border:1px solid #c7d2fe; box-shadow:0 1px 4px rgba(37,99,235,.14);
        }
        .app-id-badge i{ font-size:15px; color:#3b82f6; }
        .app-id-badge .aid-label{ color:#64748b; font-weight:600; font-size:11px; text-transform:uppercase; letter-spacing:.5px; }
        .app-id-badge b{ color:#1d4ed8; font-weight:800; font-family:'JetBrains Mono',ui-monospace,monospace; }
        @media (max-width:640px){ .app-id-badge .aid-label{ display:none; } .app-id-badge{ margin-left:8px; padding:4px 9px; font-size:11.5px; } }
    </style>

    <div class="topbaar">

        <div class="logo d-flex " style="justify-content: center; align-items:center;">
            <i class="fa fa-bars hamburger" id="hamburger" style="color:black"></i>
            <a><img src="assets/images/imoneypaylogo.jpg" alt="Logo" id="itlg"
                    style="max-height: 25px; margin-left:15px; margin-top:5px !important;"></a>

            <?php if (!empty($application_id)): ?>
            <span class="app-id-badge" title="Application ID">
                <i class='bx bx-id-card'></i>
                <span class="aid-label">App&nbsp;ID</span>
                <b><?= htmlspecialchars($application_id, ENT_QUOTES) ?></b>
            </span>
            <?php endif; ?>

        </div>
        <!-- <div class="top-right">Audit Dashboard</div> -->

        <div class="profile-dropdown d-flex align-items-center gap-2">
            <div class="nav-item dark-mode d-none d-sm-flex">
                <!-- <a class="nav-link dark-mode-icon" href="javascript:;"><i class='bx bx-moon'></i>
                </a> -->
            </div>
            <?php include 'user_profile.php' ?>
        </div>
    </div>
    <!-- /////// -->

    <form action="" method="POST" enctype="multipart/form-data" id="myForm">
        <div>
            <input type="hidden" name="merchantemail" value="<?= $_SESSION['merchant_info']['email'] ?>">
            <input type="hidden" name="merchantname" value="<?= $_SESSION['merchant_info']['username'] ?>">
            <input type="hidden" id="application_id" value="<?= $application_id ?>">
            <input type="hidden" id="saved_step" value="<?= $flowStep ?>">
            <input type="hidden" id="fullname" value="<?= $appData['fullname'] ?>">
            <input type="hidden" id="savedCategory" value="<?= $appData['businesscategory'] ?>">
            <input type="hidden" id="savedSubCategory" value="<?= $appData['businesssubcategory'] ?>">
            <input type="hidden" id="email_verified" value="<?= $email_verified ?>">
            <input type="hidden" id="phone_verified" value="<?= $phone_verified ?>">
        </div>
        <div class="container-box">
            <div class="bs-stepper gap-0 vertical" style="height: 100%; " id="stepper3">

                <!-- SIDEBAR -->
                <div class="sidebar" id="sidebar">
                    <div>
                        <div class="sidebar-title">
                            <span class="title-dot"></span>
                            <span id="sidebarApplicantName">Onboarding</span>
                        </div>

                        <!-- <div class="search-box">
                    <form method="GET" id="searchForm">
                    <input type="text" id="searchInput" placeholder="Search by Name, GST or PAN..." autocomplete="off">
                </form>
                </div> -->
                        <div>
                            <?php include 'onbording_steps.php' ?>
                        </div>
                    </div>

                    <!-- animation -->
                    <div class="sidebar-globe">
                        <div id="globeContainer"></div>

                    </div>

                    <!--  -->



                </div>

                <!-- CONTENT -->
                <div class=" contennt">

                    <div class="content-card  blr glass-card">
                        <div class="step-progress">
                            <div class="step-progress-bar" id="stepProgressBar"></div>
                        </div>
                        <div class="position-relative  " style="width: 800px; height:100%;" id="main-box">

                            <div class="bs-stepper-content position-relative " id="scrollBox"
                                style="height:600px; overflow-y:auto;">
                                <!-- business details -->

                                <?php include 'onboarding_form_test.php' ?>
                            </div>
                        </div>
                    </div>

                </div>

            </div>
        </div>


    </form>


    <!-- sub category -->
     <script>
(function () {
    function restoreCategoryAndSub() {
        var catEl = document.getElementById("businesscategory");
        if (!catEl) return;
        var saved = catEl.getAttribute("data-saved") || "";
        if (saved && catEl.value !== saved) catEl.value = saved;
        if (catEl.value && typeof loadSubCategories === "function") {
            loadSubCategories();
        }
    }
    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", restoreCategoryAndSub);
    } else {
        restoreCategoryAndSub();
    }
    setTimeout(restoreCategoryAndSub, 500);
})();
</script>

    <!-- <script src="script.js"></script> -->
    <script>
        document.addEventListener("DOMContentLoaded", function() {

            // ❌ Right click block
            document.addEventListener("contextmenu", function(e) {
                e.preventDefault();
            });

            // ❌ F12 block
            document.addEventListener("keydown", function(e) {

                if (e.key === "F12") {
                    e.preventDefault();
                }

                // ❌ Ctrl+Shift+I
                if (e.ctrlKey && e.shiftKey && e.key === "I") {
                    e.preventDefault();
                }

                // ❌ Ctrl+U (view source)
                if (e.ctrlKey && e.key === "u") {
                    e.preventDefault();
                }

                // ❌ Ctrl+Shift+C (inspect element)
                if (e.ctrlKey && e.shiftKey && e.key === "C") {
                    e.preventDefault();
                }

            });

        });
    </script>

    <!-- declaration validation -->

    <script>
        function validateAmount(input) {
            // allow only numbers + comma
            input.value = input.value.replace(/[^0-9,]/g, '');

            // limit length
            if (input.value.length > 15) {
                input.value = input.value.slice(0, 15);
            }
        }
    </script>

    <script>
        document.body.classList.toggle("dark-theme")
    </script>
    <script>
        $(".dark-mode").on("click", function() {

            if ($(".dark-mode-icon i").attr("class") == 'bx bx-sun') {
                $(".dark-mode-icon i").attr("class", "bx bx-moon");
                $("html").attr("class", "light-theme")
            } else {
                $(".dark-mode-icon i").attr("class", "bx bx-sun");
                $("html").attr("class", "dark-theme")
            }

        })
    </script>



    <script src="https://unpkg.com/three@0.154.0/build/three.min.js"></script>
    <script src="https://unpkg.com/globe.gl@2.32.0/dist/globe.gl.min.js"></script>

    <script>
        document.addEventListener("DOMContentLoaded", function() {

            const container = document.getElementById("globeContainer")

            const world = Globe()(container)

                .globeImageUrl('https://unpkg.com/three-globe/example/img/earth-blue-marble.jpg')

                .bumpImageUrl('https://unpkg.com/three-globe/example/img/earth-topology.png')

                .backgroundColor('rgba(0,0,0,0)')

                .width(380)
                .height(380)


            /* auto rotate */

            world.controls().autoRotate = true
            world.controls().autoRotateSpeed = 1.2

            /* camera zoom fix */

            world.pointOfView({
                altitude: 2.2
            })



            // 🔥 ===============================
            // ADD WHITE PARTICLES (MAIN MAGIC)
            // 🔥 ===============================

            const scene = world.scene()

            const particleCount = 5800
            const geometry = new THREE.BufferGeometry()
            const positions = []

            for (let i = 0; i < particleCount; i++) {

                const radius = 130 + Math.random() * 10 // globe size ke hisab se

                const theta = Math.random() * Math.PI * 20
                const phi = Math.acos((Math.random() * 2) - 1)

                const x = radius * Math.sin(phi) * Math.cos(theta)
                const y = radius * Math.sin(phi) * Math.sin(theta)
                const z = radius * Math.cos(phi)

                positions.push(x, y, z)
            }

            geometry.setAttribute('position', new THREE.Float32BufferAttribute(positions, 3))

            const material = new THREE.PointsMaterial({
                color: 0xffffff,
                size: 1.2,
                transparent: true,
                opacity: 0.8
            })

            const particles = new THREE.Points(geometry, material)

            scene.add(particles)


            // 🔥 ROTATION (smooth orbit feel)
            function animate() {
                particles.rotation.y += 0.0010
                requestAnimationFrame(animate)
            }

            animate()

        })
    </script>

    <!-- confetti animation js -->
    <script src="https://cdn.jsdelivr.net/npm/canvas-confetti@1.6.0/dist/confetti.browser.min.js"></script>



    <script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
    <!-- stepper -->
    <script>
        let isKycVerified = <?= $isVerified ? 'true' : 'false' ?>;
        let isKycVerified2 = <?= $isVerified2 ? 'true' : 'false' ?>;
    </script>
    <script src="ajax/script_single.js?v=<?php echo time(); ?>"></script>


    <script>
        // console.log("KYC1:", isKycVerified);
        // console.log("KYC2:", isKycVerified2);


        // STEP 1
        // if (isKycVerified) {

        //     if (!localStorage.getItem("kyc_fire_done")) {

        //         setTimeout(() => {
        //             fireworksInBox();
        //         }, 300);

        //         localStorage.setItem("kyc_fire_done", "yes");
        //     }
        // }


        function fireworksInBox() {

            const container = document.getElementById("kyc-fireworks");

            if (!container) {
                console.error("kyc-fireworks not found ❌");
                return;
            }

            const rect = container.getBoundingClientRect();

            runConfetti(rect);
        }

        function fireworksInBox2() {
            console.log("go1");

            const container = document.getElementById("kyc-fireworks2");

            if (!container) {
                console.error("kyc-fireworks2 not found ❌");
                return;
            }

            const rect = container.getBoundingClientRect();

            runConfetti(rect);
        }


        // 🔥 common function (best practice)
        function runConfetti(rect) {

            // 🔥 fallback if hidden
            if (!rect || rect.width === 0 || rect.height === 0) {

                console.warn("⚠️ container hidden → using center");

                confetti({
                    particleCount: 120,
                    spread: 100,
                    origin: {
                        x: 0.5,
                        y: 0.6
                    }
                });

                return;
            }

            const duration = 2000;
            const end = Date.now() + duration;

            (function frame() {

                confetti({
                    particleCount: 30,
                    spread: 100,
                    startVelocity: 40,
                    origin: {
                        x: Math.random(), // 🔥 FIXED
                        y: Math.random() * 0.6
                    }
                });

                if (Date.now() < end) {
                    requestAnimationFrame(frame);
                }

            })();
        }
    </script>

    <!-- //////// -->

    <script>
        const searchInput = document.getElementById("searchInput");
        const merchants = document.querySelectorAll(".merchant-item");

        searchInput.addEventListener("input", function() {

            const value = this.value.toLowerCase().trim();

            merchants.forEach(item => {
                const data = item.getAttribute("data-search");

                if (data.includes(value)) {
                    item.style.display = "block";
                } else {
                    item.style.display = "none";
                }
            });

        });
    </script>

    <!-- ///////////////// -->

    <script>
        document.querySelectorAll(".merchant-item").forEach(item => {

            item.addEventListener("click", function() {

                /* sabka active remove */
                document.querySelectorAll(".merchant-item").forEach(i => {
                    i.classList.remove("active");
                });

                /* current ko active */
                this.classList.add("active");

                let id = this.getAttribute("data-id");

                /* URL update */
                history.pushState(null, null, "?id=" + id);

                /* AJAX */
                fetch("get_audit_logs.php?id=" + id)
                    .then(res => res.text())
                    .then(data => {

                        document.querySelector(".content-card").innerHTML = data;

                    });

            });

        });
    </script>

    <script src="assets/js/bootstrap.bundle.min.js"></script>
    <script src="assets/js/jquery.min.js"></script>
    <!-- <script src="assets/plugins/simplebar/js/simplebar.min.js"></script> -->
    <script src="assets/plugins/metismenu/js/metisMenu.min.js"></script>
    <!-- <script src="assets/plugins/perfect-scrollbar/js/perfect-scrollbar.js"></script> -->
    <script src="assets/plugins/bs-stepper/js/bs-stepper.min.js"></script>
    <!-- <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script> -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.4.120/pdf.min.js"></script>

    <!-- html2pdf for converting HTML to PDF -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>

    <!-- pdf-lib for merging PDFs/images -->
    <script src="https://unpkg.com/pdf-lib/dist/pdf-lib.min.js"></script>

    <script src="assets/js/bootstrap.bundle.min.js"></script>
    <!--plugins-->
    <!-- <script src="assets/js/jquery.min.js"></script> -->
    <script src="assets/plugins/simplebar/js/simplebar.min.js"></script>
    <script src="assets/plugins/metismenu/js/metisMenu.min.js"></script>
    <!-- <script src="assets/plugins/perfect-scrollbar/js/perfect-scrollbar.js"></script> -->
    <script src="assets/plugins/vectormap/jquery-jvectormap-2.0.2.min.js"></script>
    <script src="assets/plugins/vectormap/jquery-jvectormap-world-mill-en.js"></script>
    <script src="assets/plugins/chartjs/js/chart.js"></script>
    <script src="assets/js/index.js"></script>

    <!--app JS-->

    <!-- date ui library -->


    <script>
        /* =============================
SIDEBAR
============================= */

        const sidebar = document.getElementById("sidebar");
        const hamburger = document.getElementById("hamburger");
        const overlay = document.getElementById("overlay");

        hamburger.addEventListener("click", function() {
            sidebar.classList.toggle("sidebar-open");
            overlay.classList.toggle("active");
        });

        overlay.addEventListener("click", function() {
            sidebar.classList.remove("sidebar-open");
            overlay.classList.remove("active");
        });
    </script>



    <!-- <script src="assets/js/app.js?kk=sdfefdd"></script> -->

    <script>
        // $(function () {
        //     $(".dark-mode").on("click", function () {

        //         if ($(".dark-mode-icon i").attr("class") == 'bx bx-sun') {
        //             $(".dark-mode-icon i").attr("class", "bx bx-moon");
        //             $("html").attr("class", "light-theme")
        //         } else {
        //             $(".dark-mode-icon i").attr("class", "bx bx-sun");
        //             $("html").attr("class", "dark-theme")
        //         }

        //     })

        // });
    </script>


    <!-- image validation and pdf merger -->


    <!-- timestamp for pdf -->
    <script>
        window.onload = function() {
            const now = new Date();
            const formatted = now.toLocaleString('en-IN', {
                dateStyle: 'medium',
                timeStyle: 'short'
            });

            document.getElementById('currentDateTime').textContent = formatted;
        };
    </script>

    <!--  -->

    <!-- //////////// -->

    <!-- value transfer to pdf elements -->
    <script>
        function setPreviewValue(el, targetId) {
            const target = document.getElementById(targetId);
            let value = el.value?.trim(); // remove extra spaces
            // console.log(target);





            // Check if value exists
            if (!value) return;

            // Optional: Format date if type="date"
            if (el.type === "date" && value.includes("-")) {
                const parts = value.split("-");
                if (parts.length === 3) {
                    value = `${parts[2]}/${parts[1]}/${parts[0]}`; // DD/MM/YYYY
                }
            }

            if (target) {
                target.textContent = value;
            }
        }
    </script>

    <!-- check box code -->

    <script>
        function updateIcon(el, iconId) {
            const icon = document.getElementById(iconId);
            if (!icon) return;

            if (el.checked) {
                icon.classList.remove('bx-checkbox');
                icon.classList.add('bx-check-square');
            } else {
                icon.classList.remove('bx-check-square');
                icon.classList.add('bx-checkbox');
            }
        }
    </script>



    <script>
        form.addEventListener('submit', function(e) {
            e.preventDefault(); // ❌ This blocks it always!
            // if (!form.checkValidity()) {
            //     pos3_warning_noti();
            //     return;
            // }
            form.submit(); // ✅ Add this if using preventDefault
        });
    </script>

    <script>
        function startOnboardingProcess() {
            // Hide the target div

            document.getElementById('startonboardingpage').classList.add('d-none');

            // Trigger the click on startonboarding button
            document.getElementById('stepper3trigger1').click();
        }
    </script>

    <!-- gsti validation message -->

    <!-- pan validation  -->

    <script>
        const panRegex = /^[A-Z]{5}[0-9]{4}[A-Z]$/;

        function validatePAN(input, errorId, targetId) {
            const value = input.value.trim().toUpperCase();
            input.value = value;

            const errorEl = document.getElementById(errorId);
            const targetEl = document.getElementById(targetId);

            // Preview always shows the entered value
            if (targetEl) {
                targetEl.textContent = value || '—';
            }

            // Validation
            if (!value || !panRegex.test(value)) {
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




    <!-- ///////////////// -->

    <!-- phone validation -->

    <script>
        function validatePhone(input, errorId, targetId) {
            const value = input.value.trim();
            const errorEl = document.getElementById(errorId);
            const targetEl = document.getElementById(targetId);

            // Always update preview
            if (targetEl) {
                targetEl.textContent = value || '—';
            }

            // Indian mobile validation: starts with 6-9 and 10 digits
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
    </script>



    <!-- //////// -->

    <!-- aadhaar number validation -->
    <script>
        function validateAadhaar(input, errorId, targetId) {
            const value = input.value.trim();
            const errorEl = document.getElementById(errorId);
            const targetEl = document.getElementById(targetId);

            // ✅ Always update preview span — even if invalid
            if (targetEl) {
                targetEl.textContent = value || '—';
            }

            // ✅ Aadhaar validation: 12 digits, starts with 2-9
            const aadhaarRegex = /^[2-9][0-9]{11}$/;

            if (!aadhaarRegex.test(value)) {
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

    <!-- //////////////////// -->

    <!-- validate email -->

    <script>
        function validateEmail(input, errorId, targetId) {
            const value = input.value.trim();
            const errorEl = document.getElementById(errorId);
            const targetEl = document.getElementById(targetId);

            // ✅ Always update preview
            if (targetEl) {
                targetEl.textContent = value || '—';
            }

            // ✅ Strict email regex: plus addressing is not allowed
            const emailRegex = /^[^\s@+]+@[^\s@]+\.[^\s@]+$/;

            if (!emailRegex.test(value)) {
                input.classList.add('is-invalid');
                input.classList.remove('is-valid');
                if (errorEl) {
                    errorEl.innerText = value.includes('+')
                        ? 'Email address cannot contain +'
                        : 'Please enter a valid email address';
                    errorEl.classList.remove('d-none');
                }
            } else {
                input.classList.remove('is-invalid');
                input.classList.add('is-valid');
                if (errorEl) errorEl.classList.add('d-none');
            }
        }
    </script>


    <!-- //////////////  image validation-->

    <script>
        document.addEventListener("DOMContentLoaded", function() {
            window.stepper3 = new Stepper(document.querySelector("#stepper3"), {
                linear: false,
                animation: true
            });
        });
    </script>


    <script>
        document.addEventListener("DOMContentLoaded", function() {
            const toggleBtn = document.getElementById("customToggleBtn");
            const menu = document.getElementById("customNavbar");

            if (!toggleBtn || !menu) return;

            // Hide initially
            menu.style.display = "none";

            toggleBtn.addEventListener("click", () => {
                if (menu.style.display === "none") {
                    menu.style.display = "block";
                } else {
                    menu.style.display = "none";
                }
            });
        });
    </script>

    <script>
        document.getElementById('myForm').addEventListener('submit', function(e) {
            e.preventDefault();
        });
    </script>


    <script src="./ajax/script.js"></script>



    <!-- //////////// -->


    <!-- firework congratualtions -->


    <script>
        function celebrateSuccess() {

            var duration = 2 * 1000;
            var end = Date.now() + duration;

            (function frame() {
                confetti({
                    particleCount: 5,
                    angle: 60,
                    spread: 55,
                    origin: {
                        x: 0
                    }
                });

                confetti({
                    particleCount: 5,
                    angle: 120,
                    spread: 55,
                    origin: {
                        x: 1
                    }
                });

                if (Date.now() < end) {
                    requestAnimationFrame(frame);
                }

            }());

        }

        /* run animation */
        // window.addEventListener("load", function(){
        //     celebrateSuccess(); })

        //     
    </script>


</body>

</html>
