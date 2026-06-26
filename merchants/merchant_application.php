<?php
include '../db.php';
session_start();

include '../auth/kms/kms_config.php';

use Aws\S3\S3Client;

$token = $_SESSION['session_token'] ?? '';

if (
    (!isset($_SESSION['merchant_info']) || empty($_SESSION['merchant_info']['username']))
    && !isset($_SESSION['user'])
) {
    header("Location: merchant_login.php");
    exit();
}

/* 🔐 If this is a STAFF session (not a merchant session), require view_merchants. */
if (isset($_SESSION['user']) && !isset($_SESSION['merchant_info'])) {
    require_once __DIR__ . '/../lib/permissions_helper.php';
    perm_ensure_schema();
    require_perm('view_merchants', '../merchants-list.php');
}
/* Convenience flags for action-button visibility further down. */
$canEditMerchant   = function_exists('has_perm') ? has_perm('act_edit_merchant')   : true;
$canPushMerchant   = function_exists('has_perm') ? has_perm('act_push_merchant')   : true;
$canDeleteMerchant = function_exists('has_perm') ? has_perm('act_delete_merchant') : true;

/* TRUE only for an internal staff session (not a merchant). Used to gate the
   "View Full Info" compliance panel + the extra signatory fields. */
$isStaffView = isset($_SESSION['user']) && !isset($_SESSION['merchant_info']);

// Merchant
if (isset($_SESSION['merchant_info']) && !empty($_SESSION['merchant_info']['username'])) {

    /* 🔐 Block + session-validity guard (force-logout aware + block aware) */
    require_once __DIR__ . '/_block_session_guard.php';

    $stmt = $mysqli->prepare("SELECT last_activity FROM user_sessions WHERE session_token=? AND status='active'");
    $stmt->bind_param("s", $token);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$row) {
        session_destroy();
        header("Location: merchant_login.php");
        exit;
    }

    /* ⏱ 15 MIN TIMEOUT */
    if (strtotime($row['last_activity']) < time() - 900) {

        $stmt = $mysqli->prepare("UPDATE user_sessions SET status='logged_out' WHERE session_token=?");
        $stmt->bind_param("s", $token);
        $stmt->execute();
        $stmt->close();

        session_destroy();
        header("Location: merchant_login.php?timeout=1");
        exit;
    }

    /* 🔄 UPDATE ACTIVITY */
    $stmt = $mysqli->prepare("UPDATE user_sessions SET last_activity=NOW() WHERE session_token=?");
    $stmt->bind_param("s", $token);
    $stmt->execute();
    $stmt->close();

    /* =========================
       👤 USER NAME
    ========================= */

    if (isset($_SESSION['merchant_info'])) {
        $merchantname = $_SESSION['merchant_info']['username'];
    } else {
        $merchantname = $_SESSION['user']['username'] ?? 'Admin';
    }
}

/* =========================
   🔐 CONFIG CHECK
========================= */
// if (!defined('SECRET_KEY') || !defined('SECRET_IV')) {
//     digit e("❌ Encryption keys not defined");
// }

/* =========================
   🔐 DECRYPT FUNCTION
========================= */
function decryptValue($data)
{
    if (empty($data))
        return '';

    global $kmsClient;

    $decoded = json_decode(base64_decode($data), true);

    if (is_array($decoded) && isset($decoded['key'])) {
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

            if ($decrypted !== false && !empty($decrypted)) {
                return $decrypted;
            }
        } catch (\Throwable $e) {
        }
    }

    return $data;
}

/* =========================
   🔥 AUTO DECRYPT ARRAY
========================= */
function decryptArray($data)
{
    if (!is_array($data))
        return $data;

    foreach ($data as $key => $value) {

        /* 🔥 NULL FIX (MAIN PROBLEM SOLVED) */
        if (is_null($value)) {
            $data[$key] = '';
            continue;
        }

        /* 🔐 DECRYPT ONLY STRINGS */
        if (is_string($value) && $value !== '') {

            $first = decryptValue($value);
            $second = decryptValue($first);

            $final = $second ?: $first;

            /* 🔥 SAFETY: agar decrypt fail ho jaye */
            $data[$key] = $final ?? '';
        } else {
            $data[$key] = $value;
        }
    }

    return $data;
}

/* =========================
   🔗 S3 SIGNED URL
========================= */
function getSignedUrl($fileKey)
{
    if (empty($fileKey))
        return null;

    include '../auth/aws_config.php';

    try {

        if (strpos($fileKey, 'http') === 0) {
            $parsedUrl = parse_url($fileKey);
            $fileKey = ltrim($parsedUrl['path'], '/');
        }

        if (!$fileKey)
            return null;

        $cmd = $s3->getCommand('GetObject', [
            'Bucket' => $bucket,
            'Key' => $fileKey
        ]);

        $request = $s3->createPresignedRequest($cmd, '+15 minutes');

        return (string) $request->getUri();
    } catch (\Throwable $e) {
        return null;
    }
}

/* =========================
   🖼 FILE PREVIEW
========================= */
function renderFilePreview($fileUrl)
{
    if (!$fileUrl)
        return '<p style="color:#888;">No file uploaded</p>';

    $ext = strtolower(pathinfo(parse_url($fileUrl, PHP_URL_PATH), PATHINFO_EXTENSION));

    if (in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'])) {
        return '<img src="' . htmlspecialchars($fileUrl) . '" style="max-width:100%;border:1px solid #ccc;border-radius:8px;">';
    } elseif ($ext === 'pdf') {
        return '<iframe src="' . htmlspecialchars($fileUrl) . '" style="width:100%;height:400px;border:1px solid #ccc;"></iframe>';
    } else {
        return '<a href="' . htmlspecialchars($fileUrl) . '" target="_blank">Download File</a>';
    }
}

/* =========================
   🔐 SESSION CHECK
========================= */

/* 🔥 FIX: ALWAYS DECRYPT SESSION USERNAME */
$username = decryptValue($_SESSION['merchant_info']['username']);
if (isset($_SESSION['user']) && $_SESSION['user']['role'] === 'admin') {
    $username = $_SESSION['user']['username'];
}

/* =========================
   🛡️ GET PARAM
========================= */
$application_id = $_GET['id'] ?? '';

if (empty($application_id)) {
    die("❌ Invalid Application ID");
}

/* 🔐 MERCHANT-SCOPE GUARD
   Staff (user) sessions keep the existing admin/user access. For a MERCHANT
   session, this application may be viewed only if it is the merchant's OWN
   application OR the merchant is the PARENT CHANNEL of the application's owner
   (i.e. the parent channel's session is active). */
if (isset($_SESSION['merchant_info']) && !isset($_SESSION['user'])) {
    $__myMid   = (int)($_SESSION['merchant_info']['merchant_id'] ?? 0);
    $__isOwner = false; $__isParent = false;
    if ($__myMid > 0) {
        $__c = $mysqli->prepare("SELECT merchant_id, parent_channel_id FROM merchant_info WHERE application_id = ? LIMIT 1");
        if ($__c) {
            $__c->bind_param("s", $application_id);
            $__c->execute();
            $__r = $__c->get_result()->fetch_assoc();
            $__c->close();
            if ($__r) {
                $__isOwner  = ((int)$__r['merchant_id'] === $__myMid);
                $__isParent = ((int)($__r['parent_channel_id'] ?? 0) === $__myMid);
            }
        }
    }
    $__allowed = $__isOwner || $__isParent;
    /* a PARENT channel viewing a sub-merchant's application needs the admin setting ON */
    if (!$__isOwner && $__isParent) {
        require_once __DIR__ . '/../lib/settings_helper.php';
        if (!setting_is_on('cp_allow_pdf')) $__allowed = false;
    }
    if (!$__allowed) {
        header("Location: dashboard.php");
        exit;
    }
}

/* =========================
   🔐 IDOR GUARD — merchant can only ever view their OWN application.
   If the ?id= in the URL differs from the session's application_id,
   silently rewrite the URL to the merchant's own application_id.
   Admin role bypasses (admins legitimately view any application).
========================= */
$__isAdminRole = isset($_SESSION['user']) && (($_SESSION['user']['role'] ?? '') === 'admin');
if (!$__isAdminRole && isset($_SESSION['merchant_info'])) {
    $__ownAppId = (string)($_SESSION['merchant_info']['application_id'] ?? '');
    if ($__ownAppId !== '' && $__ownAppId !== $application_id) {
        /* preserve any other query params (eg cache-buster) the page expects */
        $qs = $_GET;
        $qs['id'] = $__ownAppId;
        $redirect = 'merchant_application.php?' . http_build_query($qs);
        header("Location: " . $redirect);
        exit;
    }
    /* if the merchant has no application_id in session yet, fall through —
       the page's own "fetch by application_id" will handle the empty case */
}

/* =========================
   🔒 FETCH MERCHANT
========================= */
$stmt = $mysqli->prepare("SELECT * FROM merchant_info WHERE application_id = ?");
$stmt->bind_param("s", $application_id);
$stmt->execute();
$merData = $stmt->get_result()->fetch_assoc();

if (!$merData && $_SESSION['user']['role'] !== 'admin') {
    die("❌ Application not found");
}

/* 🔥 FIX: DECRYPT BEFORE CHECK */
/* 🔥 DECRYPT */
$merDataDecrypted = decryptArray($merData);

/* 🔐 ROLE CHECK */
$isAdminUser = isset($_SESSION['user']); // admin ya user
$isMerchant = isset($_SESSION['merchant_info']);

/* 🔥 ACCESS CONTROL */
if (!$isAdminUser) {
    // sirf merchant ke case me check lagega
    $sessionUsername = decryptValue($_SESSION['merchant_info']['username'] ?? '');

    if ($merDataDecrypted['username'] !== $sessionUsername) {
        header("Location: ../logout.php");
        die("❌ Unauthorized Access");
    }
}

/* =========================
   📦 FETCH APPLICATION
========================= */
$stmt = $mysqli->prepare("SELECT * FROM business_applications WHERE id = ?");
$stmt->bind_param("s", $application_id);
$stmt->execute();
$appData = $stmt->get_result()->fetch_assoc();

if (!$appData) {
    die("❌ Application data not found");
}

/* =========================
   📄 FETCH DOCUMENTS
========================= */
$stmt = $mysqli->prepare("SELECT * FROM business_documents WHERE application_id = ?");
$stmt->bind_param("s", $application_id);
$stmt->execute();
$docData = $stmt->get_result()->fetch_assoc() ?? [];

/* =========================
   🔥 APPLY GLOBAL DECRYPT
========================= */
$merData = $merDataDecrypted;
$appData = decryptArray($appData);
$docData = decryptArray($docData);

/* KYC report PDFs (Digio) — attached into the merged PDF before the VKYC section */
$kycReports = [];
if (!empty($docData['kyc_report_1'])) $kycReports[] = ['title' => 'KYC Report — Signatory 1', 'url' => (string) $docData['kyc_report_1']];
if (!empty($docData['kyc_report_2'])) $kycReports[] = ['title' => 'KYC Report — Signatory 2', 'url' => (string) $docData['kyc_report_2']];

/* =========================
   📂 FILE DATA
========================= */
$fileData = [];

foreach ($docData as $key => $value) {

    /* skip non-string ya empty */
    if (!is_string($value) || empty($value)) continue;

    /* PG agreement PDF skip (KYC me merge nahi karna) */
    if ($key === 'app_file') continue;

    /* KYC report PDFs are attached separately (titled, before VKYC) — don't double-attach here */
    if ($key === 'kyc_report_1' || $key === 'kyc_report_2') continue;

    /* metadata / id / status fields jo URL nahi hote — skip */
    if (in_array($key, ['id', 'application_id', 'status', 'created_at', 'updated_at'], true)) continue;

    /* must look like URL OR S3 key (contain a file extension we care about) */
    $isUrl     = (stripos($value, 'http') === 0);
    $hasExt    = (bool) preg_match('/\.(pdf|jpg|jpeg|png|webp)(\?|$)/i', $value);
    $hasSlash  = (strpos($value, '/') !== false);

    if (!$isUrl && !($hasExt && $hasSlash)) continue;

    /* URL already usable via proxy; only raw S3 keys need signing */
    if ($isUrl) {
        $fileData[$key] = $value;
        continue;
    }

    $signed = getSignedUrl($value);
    $fileData[$key] = $signed ?: $value;
}

/* 🔍 DEBUG (uncomment if needed): */
// error_log('[FILE-DATA] ' . print_r($fileData, true));

/* =========================
   📎 ADDITIONAL (ON-REQUEST) DOCUMENTS
   Show a section + attach to the KYC download ONLY for docs the merchant
   has actually uploaded (status uploaded / submitted / accepted). If none,
   $__extraDocs stays empty and the section is not rendered at all.
========================= */
require_once __DIR__ . '/../lib/extra_docs_helper.php';
$__extraDocs = [];
foreach (xd_list($mysqli, $application_id) as $__xd) {
    $__url = is_string($__xd['file_url'] ?? '') ? trim($__xd['file_url']) : '';
    $__st  = strtolower((string)($__xd['status'] ?? ''));
    if ($__url === '' || !in_array($__st, ['uploaded', 'submitted', 'accepted'], true)) continue;

    $__extraDocs[] = $__xd;

    /* attach to the merged KYC PDF download */
    if (stripos($__url, 'http') === 0) {
        $fileData['extradoc_' . $__xd['id']] = $__url;
    } else {
        $__signed = getSignedUrl($__url);
        $fileData['extradoc_' . $__xd['id']] = $__signed ?: $__url;
    }
}

/* =========================
   👤 MERCHANT INFO
========================= */
$merchantname = $merData['username'] ?? '';
$merchant_id = $merData['merchant_id'] ?? '';
$merchant_phone = $merData['phone'] ?? '';


function imageToBase64($url)
{
    if (!$url)
        return '';

    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL            => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_USERAGENT      => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/125.0 Safari/537.36',
        CURLOPT_HTTPHEADER     => [
            'Accept: image/avif,image/webp,image/apng,image/svg+xml,image/*,*/*;q=0.8',
            'Accept-Language: en-US,en;q=0.9',
        ],
    ]);

    $data = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $ct   = curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
    curl_close($ch);

    if ($data === false || $code >= 400)
        return '';

    if (!$data)
        return '';

    $ext = strtolower(pathinfo(parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION));

    // fallback
    if (!$ext)
        $ext = 'jpeg';

    if ($ct && stripos($ct, 'image/') === 0) {
        $mime = explode(';', $ct)[0];
    } else {
        $mime = 'image/' . $ext;
    }

    return 'data:' . $mime . ';base64,' . base64_encode($data);
}

$isProprietorship = strtolower(trim($appData['entity'])) == "proprietorship";


?>

<!doctype html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" href="../assets/images/imoneypayfav.jpg" type="image/png" />
    <link href="../assets/plugins/simplebar/css/simplebar.css" rel="stylesheet" />
    <link href="../assets/plugins/perfect-scrollbar/css/perfect-scrollbar.css" rel="stylesheet" />
    <link href="../assets/plugins/metismenu/css/metisMenu.min.css" rel="stylesheet" />
    <link href="../assets/plugins/bs-stepper/css/bs-stepper.css" rel="stylesheet" />
    <link href="../assets/css/pace.min.css" rel="stylesheet" />
    <script src="../assets/js/pace.min.js"></script>
    <link href="../assets/css/bootstrap.min.css" rel="stylesheet">
    <link href="../assets/css/bootstrap-extended.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Roboto:wght@400;500&display=swap" rel="stylesheet">
    <link href="../assets/css/app.css" rel="stylesheet">
    <link href="../assets/css/icons.css" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/dark-theme.css" />
    <link rel="stylesheet" href="../assets/css/semi-dark.css" />
    <link rel="stylesheet" href="../assets/css/header-colors.css" />
    <link rel="stylesheet" href="style.css">

    <!-- ✨ Premium overlay v2 (safe additive CSS — no structure changes) -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&family=JetBrains+Mono:wght@500&display=swap" rel="stylesheet">
    <style>
        :root {
            --ma-ink: #0e1726;
            --ma-muted: #64748b;
            --ma-line: #e6eaf2;
            --ma-soft: #f4f6fb;
            --ma-brand: #3b82f6;
            --ma-brand-dark: #1d4ed8;
            --ma-success: #16a34a;
            --ma-warn: #f59e0b;
            --ma-danger: #dc2626;
            --ma-shadow-sm: 0 2px 10px rgba(11, 18, 32, .04);
            --ma-shadow-md: 0 8px 28px rgba(11, 18, 32, .06);
            --ma-shadow-lg: 0 20px 50px rgba(11, 18, 32, .10);
        }

        body {
            font-family: 'Inter', 'Roboto', sans-serif !important;
            background:
                radial-gradient(circle at 5% 0%, rgba(59, 130, 246, 0.04), transparent 50%),
                radial-gradient(circle at 95% 100%, rgba(34, 197, 94, 0.04), transparent 50%),
                var(--ma-soft) !important;
            color: var(--ma-ink) !important;
            -webkit-font-smoothing: antialiased;
            letter-spacing: -0.1px;
        }

        .card {
            border-radius: 16px !important;
            border: 1px solid #eef2f7 !important;
            box-shadow: 0 4px 18px rgba(11, 18, 32, 0.04) !important;
        }

        .card .card-header {
            background: #f8fafc !important;
            border-bottom: 1px solid #eef2f7 !important;
            font-weight: 700 !important;
            color: #0e1726 !important;
        }

        .form-control,
        .form-select {
            border-radius: 10px !important;
            border-color: #e2e8f0 !important;
            background: #f8fafc !important;
            transition: 0.18s ease !important;
        }

        .form-control:focus,
        .form-select:focus {
            background: #fff !important;
            border-color: #3b82f6 !important;
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.10) !important;
        }

        .form-label {
            font-weight: 600;
            font-size: 12.5px;
            color: #475569 !important;
        }

        .btn {
            border-radius: 10px !important;
            font-weight: 600 !important;
            padding: 9px 18px !important;
            letter-spacing: 0.2px;
            transition: 0.2s ease !important;
        }

        .btn-primary {
            background: linear-gradient(135deg, #3b82f6, #1d4ed8) !important;
            border: none !important;
            box-shadow: 0 6px 16px rgba(59, 130, 246, 0.25) !important;
        }

        .btn-primary:hover {
            transform: translateY(-1px);
            box-shadow: 0 10px 22px rgba(59, 130, 246, 0.35) !important;
        }

        .btn-success {
            background: linear-gradient(135deg, #22c55e, #16a34a) !important;
            border: none !important;
        }

        .btn-danger {
            background: linear-gradient(135deg, #ef4444, #dc2626) !important;
            border: none !important;
        }

        .badge {
            font-weight: 600;
            letter-spacing: 0.3px;
            padding: 5px 11px;
            border-radius: 100px;
        }

        .badge.bg-success {
            background: #16a34a !important;
        }

        .badge.bg-warning {
            background: #f59e0b !important;
            color: #fff !important;
        }

        .badge.bg-danger {
            background: #dc2626 !important;
        }

        .badge.bg-info {
            background: #0ea5e9 !important;
        }

        table th {
            font-weight: 700 !important;
            font-size: 12px !important;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            color: #64748b !important;
            background: #f8fafc !important;
        }

        table td {
            vertical-align: middle;
            font-size: 13.5px;
        }

        table tbody tr:hover td {
            background: #fafbfd !important;
        }

        h1,
        h2,
        h3,
        h4,
        h5 {
            color: #0e1726 !important;
            letter-spacing: -0.3px;
        }

        .page-breadcrumb {
            background: #fff;
            border: 1px solid #eef2f7;
            border-radius: 14px;
            padding: 12px 18px;
            box-shadow: 0 2px 12px rgba(11, 18, 32, 0.03);
        }

        .breadcrumb-title {
            font-weight: 700;
            color: #0e1726;
        }

        .nav-tabs .nav-link.active {
            background: linear-gradient(135deg, #eff6ff, #fff) !important;
            border-color: #3b82f6 #3b82f6 #fff !important;
            color: #1d4ed8 !important;
            font-weight: 600;
        }

        .alert {
            border-radius: 12px !important;
            border: none !important;
            font-weight: 500;
        }

        .alert-success {
            background: #f0fdf4 !important;
            color: #15803d !important;
            border-left: 4px solid #16a34a !important;
        }

        .alert-warning {
            background: #fffbeb !important;
            color: #92400e !important;
            border-left: 4px solid #f59e0b !important;
        }

        .alert-danger {
            background: #fef2f2 !important;
            color: #b91c1c !important;
            border-left: 4px solid #dc2626 !important;
        }

        .alert-info {
            background: #eff6ff !important;
            color: #1d4ed8 !important;
            border-left: 4px solid #3b82f6 !important;
        }

        * {
            scrollbar-width: thin;
            scrollbar-color: #cbd5e1 transparent;
        }

        ::-webkit-scrollbar {
            width: 8px;
            height: 8px;
        }

        ::-webkit-scrollbar-thumb {
            background: #cbd5e1;
            border-radius: 8px;
        }

        ::-webkit-scrollbar-thumb:hover {
            background: #94a3b8;
        }

        /* ============================================================
           🎨 PREMIUM POLISH — application page specific
        ============================================================ */

        /* main wrapper feels like a printed agreement on a desk */
        .wrapper {
            /* padding-top: 12px !important; */
        }

        /* common page card / container */
        .container,
        .container-fluid {
            padding-top: 8px !important;
            padding-bottom: 24px !important;
        }

        /* premium section card — auto-applies to any .card, .blr-card etc */
        .card {
            background: #fff !important;
            border-radius: 18px !important;
            border: 1px solid var(--ma-line) !important;
            box-shadow: var(--ma-shadow-md) !important;
            overflow: hidden;
            transition: 0.25s ease;
            margin-bottom: 18px !important;
        }

        .card:hover {
            box-shadow: var(--ma-shadow-lg) !important;
            transform: translateY(-1px);
        }

        .card .card-header {
            background: linear-gradient(135deg, #f8fafc, #ffffff) !important;
            border-bottom: 1px solid var(--ma-line) !important;
            font-size: 13.5px !important;
            font-weight: 700 !important;
            color: var(--ma-ink) !important;
            padding: 16px 22px !important;
            letter-spacing: -0.1px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .card .card-header::before {
            content: '';
            width: 4px;
            height: 18px;
            border-radius: 3px;
            background: linear-gradient(180deg, var(--ma-brand), var(--ma-brand-dark));
        }

        .card .card-body {
            padding: 20px 22px !important;
        }

        /* refined typography */
        h1,
        h2,
        h3,
        h4,
        h5,
        h6 {
            font-family: 'Inter', sans-serif !important;
            color: var(--ma-ink) !important;
            letter-spacing: -0.3px !important;
            font-weight: 700 !important;
        }

        h1 {
            font-size: 26px !important;
        }

        h2 {
            font-size: 22px !important;
        }

        h3 {
            font-size: 19px !important;
        }

        h4 {
            font-size: 16px !important;
        }

        h5 {
            font-size: 14.5px !important;
            font-weight: 600 !important;
        }

        /* premium tables — agreement style */
        table.table-bordered {
            border-radius: 12px;
            overflow: hidden;
            border-collapse: separate !important;
            border-spacing: 0 !important;
            border: 1px solid var(--ma-line) !important;
        }

        table.table-bordered td,
        table.table-bordered th {
            border: 1px solid #f1f5f9 !important;
            padding: 11px 14px !important;
            font-size: 13px !important;
        }

        table.table-bordered th {
            background: #f8fafc !important;
            font-weight: 700 !important;
            color: var(--ma-muted) !important;
            font-size: 11.5px !important;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        table.table-bordered td {
            color: var(--ma-ink);
            background: #fff;
        }

        table.table-bordered tr:nth-child(even) td {
            background: #fbfcfe;
        }

        table.table-bordered tr:hover td {
            background: #f0f6ff !important;
        }

        /* label/value cells — common pattern in this file */
        .label,
        td.label,
        .info-row .label {
            font-size: 11px !important;
            font-weight: 700 !important;
            text-transform: uppercase;
            letter-spacing: 0.6px;
            color: var(--ma-muted) !important;
            background: #f8fafc !important;
        }

        .value,
        td.value,
        .info-row .value {
            font-size: 13.5px !important;
            font-weight: 600 !important;
            color: var(--ma-ink) !important;
            word-break: break-word;
        }

        /* status blocks (4 of them in file) */
        .status-block {
            background: #fff;
            border: 1px solid var(--ma-line);
            border-radius: 14px;
            padding: 16px 18px;
            margin-bottom: 12px;
            box-shadow: var(--ma-shadow-sm);
            transition: 0.2s ease;
        }

        .status-block:hover {
            border-color: #cbd5e1;
            box-shadow: var(--ma-shadow-md);
        }

        .status-header {
            font-size: 12px !important;
            font-weight: 800 !important;
            text-transform: uppercase;
            letter-spacing: 0.6px;
            color: var(--ma-muted) !important;
            margin-bottom: 10px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .status-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 6px 0;
            font-size: 13px;
        }

        .status-row+.status-row {
            border-top: 1px dashed #eef2f7;
        }

        /* status colored variants */
        .status-pending {
            background: #fffbeb !important;
            color: #92400e !important;
            border-color: #fde68a !important;
        }

        .status-verified {
            background: #f0fdf4 !important;
            color: #15803d !important;
            border-color: #86efac !important;
        }

        .status-rejected {
            background: #fef2f2 !important;
            color: #b91c1c !important;
            border-color: #fca5a5 !important;
        }

        .status-in-review,
        .status-in_review {
            background: #eff6ff !important;
            color: #1d4ed8 !important;
            border-color: #bfdbfe !important;
        }

        /* iOS-style merchant info rows */
        .ios-merchant-info {
            background: #fff;
            border: 1px solid var(--ma-line);
            border-radius: 16px;
            padding: 16px 20px;
            margin-bottom: 12px;
            box-shadow: var(--ma-shadow-sm);
        }

        .ios-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 10px 0;
            font-size: 13.5px;
        }

        .ios-row+.ios-row {
            border-top: 1px solid #f1f5f9;
        }

        .ios-row .ios-label {
            color: var(--ma-muted);
            font-weight: 500;
        }

        .ios-row .ios-value {
            color: var(--ma-ink);
            font-weight: 600;
            text-align: right;
            max-width: 60%;
            word-break: break-word;
        }

        /* signature block — agreement page */
        .signature-block,
        .signature-area {
            border-top: 2px dashed var(--ma-line);
            padding-top: 30px;
            margin-top: 30px;
        }

        /* fw-bold + text-primary make-up */
        .fw-bold {
            font-weight: 700 !important;
        }

        .fw-semibold {
            font-weight: 600 !important;
        }

        .text-primary {
            color: var(--ma-brand) !important;
        }

        .text-muted {
            color: var(--ma-muted) !important;
        }

        .text-success {
            color: var(--ma-success) !important;
        }

        .text-danger {
            color: var(--ma-danger) !important;
        }

        .text-warning {
            color: var(--ma-warn) !important;
        }

        /* horizontal rules softer */
        hr {
            border: none !important;
            border-top: 1px solid var(--ma-line) !important;
            opacity: 1 !important;
            margin: 22px 0 !important;
        }

        /* spinner / loader polish (if any) */
        .splash-loader {
            background: linear-gradient(135deg, #f8fafc, #fff);
        }

        /* image / photo placeholders */
        img {
            max-width: 100%;
            height: auto;
            border-radius: 10px;
        }

        img.merchant-photo,
        img.signatory-photo,
        .photo-wrapper img {
            border-radius: 14px;
            box-shadow: 0 6px 18px rgba(11, 18, 32, 0.10);
            border: 3px solid #fff;
        }

        /* code / monospace numbers */
        code,
        .mono,
        .ref-code,
        .application-id {
            font-family: 'JetBrains Mono', 'Courier New', monospace !important;
            font-size: 12.5px !important;
            background: #f1f5f9 !important;
            color: #475569 !important;
            padding: 2px 8px !important;
            border-radius: 6px !important;
            font-weight: 500 !important;
        }

        /* nav / sidebar inside if present */
        .nav-item .nav-link {
            border-radius: 8px !important;
            padding: 8px 14px !important;
            font-size: 13.5px !important;
            transition: 0.2s ease;
        }

        .nav-item .nav-link.active {
            background: linear-gradient(135deg, #dbeafe, #eff6ff) !important;
            color: var(--ma-brand-dark) !important;
            font-weight: 600;
        }

        /* section heading premium */
        .section-title,
        .sec-title {
            font-size: 13px !important;
            font-weight: 800 !important;
            color: var(--ma-muted) !important;
            text-transform: uppercase;
            letter-spacing: 1.4px;
            display: flex;
            align-items: center;
            gap: 10px;
            margin: 22px 0 14px !important;
        }

        .section-title::after,
        .sec-title::after {
            content: '';
            flex: 1;
            height: 1px;
            background: linear-gradient(to right, var(--ma-line), transparent);
        }

        /* premium page header / top strip */
        .page-header,
        .app-header {
            background: linear-gradient(135deg, #0b1220 0%, #15203a 60%, #1e2a4a 100%);
            color: #fff !important;
            border-radius: 18px;
            padding: 26px 28px;
            margin-bottom: 22px;
            box-shadow: var(--ma-shadow-lg);
            position: relative;
            overflow: hidden;
        }

        .page-header::before,
        .app-header::before {
            content: '';
            position: absolute;
            top: -80px;
            right: -80px;
            width: 240px;
            height: 240px;
            background: radial-gradient(circle, rgba(59, 130, 246, 0.20) 0%, transparent 70%);
            border-radius: 50%;
            pointer-events: none;
        }

        .page-header h1,
        .page-header h2,
        .app-header h1,
        .app-header h2 {
            color: #fff !important;
        }

        /* fade-up entrance on load */
        body {
            animation: maFadeIn 0.5s ease;
        }

        @keyframes maFadeIn {
            from {
                opacity: 0;
                transform: translateY(4px);
            }

            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        /* PRINT mode — keep clean for PDF generation */
        @media print {
            body {
                background: #fff !important;
            }

            .card {
                box-shadow: none !important;
                border: 1px solid #e2e8f0 !important;
            }

            .no-print {
                display: none !important;
            }

            * {
                animation: none !important;
                transition: none !important;
            }
        }

        /* ============================================================
           🧹 CLEAN-UP OVERRIDES (kill beach bg, fix layout, soft glow)
        ============================================================ */

        /* KILL the beach/palm background image leaking from wrapper */
        .autth-img-cover-login {
            background-image: none !important;
            background: transparent !important;
            width: auto !important;
            height: auto !important;
            position: relative !important;
        }

        /* page body — clean canvas with soft radial glow */
        body {
            background:
                radial-gradient(circle at 10% 0%, rgba(59, 130, 246, 0.06) 0%, transparent 40%),
                radial-gradient(circle at 90% 100%, rgba(16, 185, 129, 0.05) 0%, transparent 40%),
                radial-gradient(circle at 50% 50%, rgba(168, 85, 247, 0.03) 0%, transparent 60%),
                #f8fafc !important;
            background-attachment: fixed !important;
            min-height: 100vh;
        }

        /* main outer wrapper — constrain width, center content */
        .wrapper {
            background: transparent !important;
            min-height: 100vh;
        }

        /* TOP HEADER STRIP — fix logo cut, premium glass bar */
        .topbaar,
        header.topbaar,
        .wrapper>.topbaar,
        body>.topbaar {
            background: rgba(255, 255, 255, 0.85) !important;
            backdrop-filter: blur(20px) !important;
            -webkit-backdrop-filter: blur(20px) !important;
            border-bottom: 1px solid var(--ma-line) !important;
            padding: 14px 28px !important;
            box-shadow: 0 4px 20px rgba(11, 18, 32, 0.04);
            display: flex !important;
            align-items: center !important;
            justify-content: space-between !important;
            position: sticky !important;
            top: 0;
            z-index: 100;
        }

        .topbaar .logo img,
        .topbaar img[src*="logo"],
        .logo img {
            max-height: 30px !important;
            width: auto !important;
            display: block;
        }

        .topbaar .profile-dropdown,
        .topbaar .profile-btn {
            display: inline-flex !important;
            align-items: center !important;
        }

        /* avatar circle (Hello admin chip) */
        .avatar-circle {
            width: 36px !important;
            height: 36px !important;
            font-weight: 700;
            background: linear-gradient(135deg, #3b82f6, #1d4ed8) !important;
        }

        /* main content container — center & constrain */
        .container,
        .container-fluid,
        .wrapper .container,
        .wrapper>div:not(.topbaar) {
            max-width: 1200px;
            margin: 0 auto;
            padding: 20px 24px 60px;
        }

        /* The KYC preview card — center & remove glass-on-image effect */
        .blr {
            background: #ffffff !important;
            backdrop-filter: none !important;
            -webkit-backdrop-filter: none !important;
            border: 1px solid var(--ma-line) !important;
            border-radius: 20px !important;
            box-shadow:
                0 1px 3px rgba(11, 18, 32, 0.04),
                0 12px 40px rgba(11, 18, 32, 0.06) !important;
        }

        .previewstruct td {
            background: #fff !important;
            backdrop-filter: none !important;
            -webkit-backdrop-filter: none !important;
        }

        /* KYC preview card — title + verified badge polish */
        #kycPreview {
            background: #fff;
            border-radius: 20px;
            padding: 36px 40px !important;
            border: 1px solid var(--ma-line);
            box-shadow:
                0 1px 3px rgba(11, 18, 32, 0.04),
                0 20px 60px rgba(11, 18, 32, 0.08);
            position: relative;
            overflow: hidden;
        }

        #kycPreview::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: linear-gradient(90deg, #3b82f6 0%, #8b5cf6 50%, #10b981 100%);
        }

        /* "KYC Application Preview" sidebar card was floating awkwardly — fix it */
        .kyc-preview-sidebar,
        .kyc-application-preview {
            background: #fff;
            border-radius: 18px;
            border: 1px solid var(--ma-line);
            box-shadow: var(--ma-shadow-md);
            padding: 20px;
            position: sticky;
            top: 90px;
        }

        /* logo inside the KYC preview area — keep proportional */
        #kycPreview img[src*="logo"],
        #kycPreview img[alt*="logo" i] {
            max-height: 48px !important;
            width: auto !important;
            border-radius: 0 !important;
            box-shadow: none !important;
            border: none !important;
        }

        /* section number heading polish (1. Business Details etc) */
        #kycPreview h3,
        #kycPreview h4,
        #kycPreview .sec-number {
            font-size: 16px !important;
            font-weight: 800 !important;
            color: var(--ma-ink) !important;
            margin: 24px 0 12px !important;
            padding-left: 12px;
            border-left: 4px solid var(--ma-brand);
        }

        /* download button polish */
        #downloadBtn {
            background: linear-gradient(135deg, #3b82f6, #1d4ed8) !important;
            border: none !important;
            box-shadow: 0 10px 28px rgba(59, 130, 246, 0.30) !important;
            padding: 12px 28px !important;
            border-radius: 12px !important;
            font-weight: 600 !important;
            font-size: 14px !important;
            transition: 0.25s ease !important;
        }

        #downloadBtn:hover {
            transform: translateY(-2px);
            box-shadow: 0 14px 32px rgba(59, 130, 246, 0.40) !important;
        }

        #downloadBtn:disabled {
            opacity: 0.7;
            cursor: not-allowed;
        }

        /* verified pill (top of sidebar card) */
        .verified-pill,
        .badge.verified,
        .badge.bg-success {
            background: #dcfce7 !important;
            color: #15803d !important;
            border-radius: 100px !important;
            padding: 4px 12px !important;
            font-weight: 700 !important;
            box-shadow: 0 0 0 1px #86efac inset;
        }

        /* responsive — mobile padding */
        @media (max-width: 768px) {

            .container,
            .container-fluid {
                padding: 14px 14px 40px !important;
            }

            #kycPreview {
                padding: 22px 18px !important;
            }

            .topbaar {
                padding: 10px 14px !important;
            }
        }

        /* ============================================================
           ✨ FINAL POLISH v3 — gradient, row layout, ellipsis, compact header
        ============================================================ */

        /* SOFT LINEAR GRADIENT (replaces noisy radial blobs) */
        body {
            background:
                linear-gradient(135deg, #f5f7ff 0%, #fafbff 30%, #ffffff 60%, #f4faff 100%) !important;
            background-attachment: fixed !important;
        }

        /* COMPACT HEADER — less padding */
        .topbaar,
        header.topbaar {
            padding: 8px 22px !important;
            min-height: 52px !important;
        }

        .topbaar .logo img,
        .logo img {
            max-height: 24px !important;
        }

        .topbaar .profile-dropdown {
            gap: 8px !important;
        }

        .avatar-circle {
            width: 32px !important;
            height: 32px !important;
            font-size: 13px !important;
        }

        /* LEFT iOS sidebar — flex ROW layout (was stacked) */
        .ios-card {
            background: #fff !important;
            border: 1px solid var(--ma-line) !important;
            border-radius: 16px !important;
            box-shadow: 0 4px 20px rgba(11, 18, 32, 0.05) !important;
            padding: 14px 16px !important;
            margin-bottom: 14px !important;
            width: 100% !important;
            max-width: 100% !important;
            overflow: hidden;
        }

        .ios-row {
            display: flex !important;
            flex-direction: row !important;
            align-items: center !important;
            justify-content: space-between !important;
            gap: 10px !important;
            padding: 6px 0 !important;
            flex-wrap: wrap;
        }

        .ios-row+.ios-divider+.ios-row {
            border-top: none;
        }

        .ios-divider {
            height: 1px;
            background: #f1f5f9;
            margin: 8px 0 !important;
        }

        /* ios elements — ellipsis trim + clean sizes */
        .ios-title {
            font-size: 14px !important;
            font-weight: 800 !important;
            color: var(--ma-ink) !important;
            max-width: 60%;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .ios-sub {
            font-size: 10.5px !important;
            font-weight: 600 !important;
            color: var(--ma-muted) !important;
            text-transform: uppercase;
            letter-spacing: 0.6px;
            background: #f1f5f9;
            padding: 3px 9px;
            border-radius: 100px;
            white-space: nowrap;
        }

        .ios-status {
            font-size: 10.5px !important;
            font-weight: 800 !important;
            background: #dcfce7 !important;
            color: #15803d !important;
            padding: 4px 12px !important;
            border-radius: 100px !important;
            box-shadow: 0 0 0 1px #86efac inset;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            white-space: nowrap;
        }

        .ios-merchant-name {
            font-size: 13px !important;
            font-weight: 700 !important;
            color: var(--ma-ink) !important;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            max-width: 35%;
        }

        .ios-merchant-info {
            font-size: 11.5px !important;
            color: var(--ma-muted) !important;
            font-weight: 500 !important;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            max-width: 30%;
            background: #f8fafc;
            padding: 4px 10px;
            border-radius: 8px;
            font-family: 'JetBrains Mono', monospace;
        }

        /* KYC Preview container — KILL inner glassy bg, control width */
        #kycPreview {
            background: #ffffff !important;
            backdrop-filter: none !important;
            -webkit-backdrop-filter: none !important;
            width: 100% !important;
            max-width: 210mm !important;
            margin: 0 auto !important;
        }

        /* TABLE — ellipsis on long cells, scroll-x on wrapper */
        .bs-stepper-content,
        .bs-stepper-pane {
            overflow-x: auto !important;
        }

        #kycPreview table {
            table-layout: fixed;
            width: 100% !important;
        }

        #kycPreview table td,
        #kycPreview table th {
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: normal;
            word-break: break-word;
            max-width: 0;
            /* required for table cell ellipsis */
        }

        #kycPreview table .value {
            font-size: 12.5px !important;
        }

        #kycPreview table .label {
            width: 35%;
        }

        /* compact horizontal scrolls */
        .table-responsive,
        .scroll-x {
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
        }

        /* 💎 DOWNLOAD KYC button — pyara version */
        #downloadBtn {
            background: linear-gradient(135deg, #6366f1 0%, #3b82f6 50%, #06b6d4 100%) !important;
            border: none !important;
            border-radius: 100px !important;
            padding: 11px 26px !important;
            font-weight: 700 !important;
            font-size: 13.5px !important;
            color: #fff !important;
            box-shadow:
                0 1px 0 rgba(255, 255, 255, 0.30) inset,
                0 8px 24px rgba(99, 102, 241, 0.40) !important;
            display: inline-flex !important;
            align-items: center !important;
            gap: 8px;
            transition: 0.25s cubic-bezier(.4, 0, .2, 1) !important;
            position: relative;
            overflow: hidden;
        }

        #downloadBtn::before {
            content: '⬇';
            font-size: 14px;
            margin-right: 2px;
        }

        #downloadBtn:hover {
            transform: translateY(-2px);
            box-shadow:
                0 1px 0 rgba(255, 255, 255, 0.30) inset,
                0 14px 32px rgba(99, 102, 241, 0.50) !important;
            filter: brightness(1.05);
        }

        #downloadBtn:active {
            transform: translateY(0);
        }

        #downloadBtn:disabled {
            background: #cbd5e1 !important;
            box-shadow: none !important;
            cursor: not-allowed;
        }

        #downloadBtn:disabled::before {
            content: '';
        }

        /* mobile fixes for ios-card row layout */
        @media (max-width: 640px) {
            .ios-row {
                flex-direction: column !important;
                align-items: flex-start !important;
                gap: 6px !important;
            }

            .ios-title,
            .ios-merchant-name,
            .ios-merchant-info {
                max-width: 100%;
            }

            .card .card-body {
                    padding: 0px 0px !important;
                }
        }

        /* ============================================================
           ✨ POLISH v4 — sidebar full text, premium body gradient, status boxes
        ============================================================ */

        /* SIDEBAR — email/phone pills more spacious + readable */
        .ios-merchant-info {
            max-width: 100% !important;
            font-size: 12px !important;
            padding: 6px 11px !important;
            background: #f1f5f9 !important;
            color: #475569 !important;
            font-family: 'JetBrains Mono', 'Courier New', monospace !important;
            font-weight: 600 !important;
            letter-spacing: -0.2px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            min-width: 0;
        }

        /* Each ios-row item gets equal flex */
        .ios-row>.ios-merchant-info {
            flex: 1 1 auto;
        }

        /* Allow row to wrap properly + show tooltips on hover for trimmed text */
        .ios-row {
            gap: 8px !important;
            flex-wrap: wrap !important;
        }

        .ios-merchant-name {
            max-width: 100% !important;
            font-size: 13.5px !important;
            font-weight: 800 !important;
            display: block;
            width: 100%;
        }

        /* Better stack — Name on top, contact pills below in a row */
        .ios-card .ios-row:nth-child(3),
        .ios-card .ios-row.merchant-contact-row {
            flex-direction: column !important;
            align-items: stretch !important;
        }

        .ios-card .ios-row:nth-child(3) .ios-merchant-name {
            margin-bottom: 6px;
        }

        .ios-card .ios-row:nth-child(3)::after {
            content: '';
            display: flex;
            gap: 6px;
        }

        /* Better — group contact pills in their own row */
        .ios-row .ios-merchant-info {
            flex: 1 1 calc(50% - 4px);
            min-width: 0;
        }

        /* ios title row — name + status pill side by side, on top */
        .ios-card>.ios-row:first-child {
            flex-direction: row !important;
            align-items: center !important;
            justify-content: space-between !important;
        }

        .ios-card>.ios-row:first-child .ios-title {
            max-width: 65% !important;
        }

        /* TOP HEADER STRIP — premium glass with soft glow under */
        .topbaar,
        header.topbaar {
            background: rgba(255, 255, 255, 0.92) !important;
            box-shadow:
                0 4px 20px rgba(11, 18, 32, 0.04),
                0 1px 0 rgba(255, 255, 255, 0.5) inset !important;
        }

        /* MAIN BODY — clean light canvas (gradient lives only behind KYC card) */
        html,
        body {
            background: #f8fafc !important;
            background-color: #f8fafc !important;
            background-attachment: fixed !important;
        }

        /* Force major containers transparent so gradient (on right side) shows */
        .wrapper,
        .wrapper>*,
        .container,
        .container-fluid,
        .page-wrapper,
        .page-content,
        .bs-stepper,
        .bs-stepper-pane,
        .row,
        [class*="col-"],
        section,
        article,
        main {
            background: transparent !important;
        }

        /* Solid white cards stay solid */
        .card,
        .ios-card,
        .status-block,
        .topbaar,
        header.topbaar,
        .modal-content,
        .dropdown-menu {
            background: #ffffff !important;
        }

        #kycPreview {
            background: #ffffff !important;
        }

        .topbaar,
        header.topbaar {
            background: rgba(255, 255, 255, 0.92) !important;
            backdrop-filter: blur(20px) !important;
            -webkit-backdrop-filter: blur(20px) !important;
        }

        /* ⭐ BRAND GRADIENT — diagonal red → blue (iMoneyPay logo colors)
           Top-left: red 100% → fades to transparent
           Bottom-right: blue 100% → fades to transparent
           Together they form premium diagonal brand backdrop */
        .autth-img-cover-login {
            background: linear-gradient(135deg, rgb(6 52 227 / 90%) 0%, rgba(220, 38, 38, 0.0) 55%), linear-gradient(135deg, rgba(29, 78, 216, 0.0) 45%, rgb(155 250 248 / 65%) 100%), radial-gradient(circle 700px at 5% 5%, rgba(68, 239, 228, 0.34) 0%, transparent 50%), radial-gradient(circle 700px at 95% 95%, rgb(170 37 235 / 0%) 0%, transparent 50%), linear-gradient(135deg, #fff5f5 0%, #fef3f2 30%, #f5f3ff 60%, #eff6ff 100%) !important;
            background-image: none, none, none, none, none !important;
            background-attachment: local !important;
            background-size: cover !important;
            border-radius: 20px !important;
            padding: 0 !important;
            margin: 0 !important;
            width: 100% !important;
            height: 100% !important;
            min-height: 100vh;
        }

        /* re-apply after !important override */
        .autth-img-cover-login {
            background: linear-gradient(135deg, rgb(6 52 227 / 90%) 0%, rgba(220, 38, 38, 0.0) 55%), linear-gradient(135deg, rgba(29, 78, 216, 0.0) 45%, rgb(155 250 248 / 65%) 100%), radial-gradient(circle 700px at 5% 5%, rgba(68, 239, 228, 0.34) 0%, transparent 50%), radial-gradient(circle 700px at 95% 95%, rgb(170 37 235 / 0%) 0%, transparent 50%), linear-gradient(135deg, #fff5f5 0%, #fef3f2 30%, #f5f3ff 60%, #eff6ff 100%) !important;

            /* bs-stepper-content — transparent (let the parent gradient show) */
            .bs-stepper-content {
                background: transparent !important;
                padding: 32px !important;
            }

            .bs-stepper-pane {
                background: transparent !important;
            }

            /* KYC preview wrapper area — give it floating card effect */
            #kycPreview {
                background: #ffffff !important;
                box-shadow:
                    0 1px 0 rgba(255, 255, 255, 0.5) inset,
                    0 4px 12px rgba(11, 18, 32, 0.03),
                    0 24px 60px rgba(11, 18, 32, 0.06) !important;
                border: 1px solid rgba(226, 232, 240, 0.6) !important;
            }

            /* MERCHANT APPLICATION STATUS section — proper padding inside boxes */
            .status-block {
                padding: 20px 22px !important;
                margin-bottom: 14px !important;
                background: #fff !important;
                border-radius: 14px !important;
                box-shadow: 0 2px 8px rgba(11, 18, 32, 0.04) !important;
                border: 1px solid var(--ma-line) !important;
            }

            .status-header {
                font-size: 12px !important;
                font-weight: 800 !important;
                letter-spacing: 1.2px !important;
                text-transform: uppercase;
                color: #475569 !important;
                margin-bottom: 14px !important;
                padding-bottom: 10px;
                border-bottom: 1px solid #f1f5f9;
            }

            .status-row {
                display: flex !important;
                justify-content: space-between !important;
                align-items: flex-start !important;
                padding: 10px 0 !important;
                gap: 16px;
            }

            .status-row>div,
            .status-row>span,
            .status-row>.label {
                display: flex;
                flex-direction: column;
                gap: 6px;
            }

            .status-row .label {
                font-size: 10.5px !important;
                font-weight: 700 !important;
                text-transform: uppercase;
                letter-spacing: 0.6px;
                color: #94a3b8 !important;
                background: transparent !important;
            }

            .status-row .value {
                font-size: 14px !important;
                font-weight: 600 !important;
                color: var(--ma-ink) !important;
            }

            /* Status pill colors inside status-row */
            .status-row .badge,
            .status-row .status-pill {
                display: inline-block;
                padding: 5px 14px;
                border-radius: 100px;
                font-size: 11.5px;
                font-weight: 700;
                letter-spacing: 0.3px;
            }

            /* ============================================================
           📱 MOBILE FIX — kill letter-by-letter wrap in tables
        ============================================================ */
            @media (max-width: 900px) {

                /* KYC preview — fluid width, no A4 lock on mobile */
                #kycPreview {
                    width: 100% !important;
                    max-width: 100% !important;
                    padding: 18px 14px !important;
                    margin: 0 !important;
                }

                .container,
                .container-fluid,
                .wrapper .container,
                .wrapper>div:not(.topbaar) {
                    max-width: 1200px;
                    margin: 0 auto;
                    padding: 0px 0px 0px;
                }

                .card .card-body {
                    padding: 0px 0px !important;
                }

                /* TABLES — drop fixed layout + max-width:0 trick on mobile */
                #kycPreview table {
                    table-layout: auto !important;
                    width: 100% !important;
                    display: table;
                }

                #kycPreview table td,
                #kycPreview table th {
                    max-width: none !important;
                    overflow: visible !important;
                    white-space: normal !important;
                    word-break: break-word !important;
                    padding: 8px 10px !important;
                    font-size: 11.5px !important;
                    line-height: 1.45;
                    min-width: 90px;
                }

                #kycPreview table .label {
                    width: 38% !important;
                    font-size: 10px !important;
                }

                #kycPreview table .value {
                    font-size: 11.5px !important;
                }

                /* sidebar (ios-card) — compact mobile */
                .ios-card {
                    padding: 12px 14px !important;
                }

                .ios-title {
                    font-size: 13px !important;
                    max-width: 100% !important;
                }

                .ios-sub,
                .ios-status {
                    font-size: 10px !important;
                }

                .card .card-body {
                    padding: 0px 0px !important;
                }

                .ios-merchant-name {
                    font-size: 12.5px !important;
                }

                .ios-merchant-info {
                    font-size: 11px !important;
                    padding: 4px 9px !important;
                }

                /* status blocks on mobile */
                .status-block {
                    padding: 14px 14px !important;
                    border-radius: 12px !important;
                }

                .status-header {
                    font-size: 11px !important;
                    margin-bottom: 10px !important;
                    padding-bottom: 8px;
                }

                .status-row {
                    flex-direction: column !important;
                    gap: 8px !important;
                    align-items: flex-start !important;
                }

                .status-row>div,
                .status-row .value {
                    width: 100%;
                    font-size: 13px !important;
                }

                /* main wrapper */
                .container,
                .container-fluid {
                    padding: 12px 12px 30px !important;
                }

                /* topbar — even more compact */
                .topbaar,
                header.topbaar {
                    padding: 8px 14px !important;
                    min-height: 48px !important;
                }

                .topbaar .logo img,
                .logo img {
                    max-height: 22px !important;
                }

                /* horizontal scroll fallback for any wide content */
                .bs-stepper-content,
                .bs-stepper-pane,
                .table-responsive {
                    overflow-x: auto !important;
                    -webkit-overflow-scrolling: touch;
                }

                .bs-stepper-content {
                    background: transparent !important;
                    padding: 0px !important;
                }
            }

            @media (max-width: 480px) {
                #kycPreview {
                    padding: 14px 10px !important;
                }

                #kycPreview h1,
                #kycPreview h2 {
                    font-size: 16px !important;
                }

                #kycPreview h3,
                #kycPreview h4 {
                    font-size: 14px !important;
                }

                #kycPreview table td,
                #kycPreview table th {
                    font-size: 10.5px !important;
                    padding: 7px 8px !important;
                }
            }
    </style>

    <title>iMoneyPG - Merchant Onborading</title>
    <script>
        window.addEventListener("load", function() {

            setTimeout(function() {

                document.getElementById("splashScreen").style.opacity = "0"

                setTimeout(() => {
                    document.getElementById("splashScreen").style.display = "none"
                }, 400)

            }, 2000)


        })
    </script>

    <style>
        .ios-card {
            background: #ffffff;
            border-radius: 16px;
            padding: 20px;
            border: 1px solid #e5e5ea;
            box-shadow: 0 10px 40px rgba(171, 171, 171, 0.3);
        }

        .ios-row {
            margin-bottom: 12px;
        }

        .ios-title {
            font-size: 20px;
            font-weight: 600;
            color: #111;
        }

        .ios-sub {
            font-size: 14px;
            color: #8e8e93;
            margin-top: 2px;
        }

        .ios-status {
            display: inline-block;
            margin-top: 8px;
            padding: 5px 12px;
            font-size: 13px;
            border-radius: 20px;
            background: #f2f2f7;
            color: #007aff;
        }

        .ios-divider {
            height: 1px;
            background: #e5e5ea;
            margin: 16px 0;
        }

        .ios-merchant-name {
            font-size: 16px;
            font-weight: 600;
            color: #111;
        }

        .ios-merchant-info {
            font-size: 14px;
            color: #8e8e93;
            margin-top: 4px;
        }




        table {
            width: 100%;
            table-layout: fixed;
            border-collapse: collapse;
            margin-bottom: 20px;


        }

        table,
        th,
        td {
            border: 1px solid rgb(90, 90, 90) !important;
            /* solid black border */
            border-collapse: collapse;
            page-break-inside: avoid !important;
        }

        tr,
        td {
            break-inside: avoid;
            padding: 6px 8px;
            vertical-align: top;
            border: 1px solid rgb(90, 90, 90) !important;
            font-size: 14px;
        }

        .declaration-section {
            page-break-inside: avoid;
            break-inside: avoid;
            padding-bottom: 10px;
        }

        .declaration-section ul li {
            padding: 6px 0;
            font-size: 13px;
            color: #333;
            line-height: 1.4;
        }

        .pdfdisplay canvas {
            display: block;
            margin: 20px auto;
            max-width: 100%;
            height: auto;
            page-break-after: always;
            border: 1px solid #ddd;
        }

        .autth-img-cover-login {
            background-image: url('../assets/images/beach.jpg');
            background-size: cover;
            background-position: right center;
            background-repeat: no-repeat;
            width: 100%;
            height: 100%;
            /* or set a fixed height like 400px if needed */

        }

        .blr {
            background-color: #ffffff !important;
            backdrop-filter: none !important;
            -webkit-backdrop-filter: none !important;
        }

        .previewstruct td {
            background-color: #ffffff !important;
            backdrop-filter: none !important;
            -webkit-backdrop-filter: none !important;
        }

        tr:hover td {
            background: rgba(59, 130, 246, 0.08);
        }

        /* ===== Clean KYC sheet =====
           Only kill the glassy inline background (rgba .08 + blur) so the sheet
           reads as solid white. DO NOT touch the width — the original 210mm cap
           (set above) must stay so every section lines up at the same width. */
        #kycPreview {
            background: #ffffff !important;
            -webkit-backdrop-filter: none !important;
            backdrop-filter: none !important;
            border: 1px solid #e6eaf2 !important;
            box-shadow: 0 10px 40px rgba(11, 18, 32, 0.08) !important;
        }

        .avatar-circle {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: #3b82f6;
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .ios-status {
            background: rgba(59, 130, 246, 0.15);
            color: #2563eb;
            padding: 4px 12px;
            border-radius: 999px;
            font-size: 12px;
        }

        .downloadBtn {
            border-radius: 12px;
            padding: 18px 20px !important;
            font-weight: 600;
            color: white;
            box-shadow: 0 10px 30px rgba(37, 99, 235, 0.4);
            transition: 0.3s;
        }

        .downloadBtn:hover {
            transform: translateY(-2px) !important;
        }

        /* loading screen */

        #splashScreen {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(255, 255, 255, 0.88);
            backdrop-filter: blur(15px);
            display: flex;
            align-items: center;
            justify-content: center;
            z-index: 99999;
        }

        .splash-loader {
            text-align: center;
        }

        .splash-text {
            margin-top: 15px;
            font-size: 14px;
            color: #666;
            font-weight: 500;
        }

        /* * flower loader */
        .loader-flower {
            position: relative;
            width: 40px;
            height: 40px;
            margin: auto;
        }

        .loader-flower span {
            position: absolute;
            width: 12px;
            height: 12px;
            background: #3b82f6;
            border-radius: 50%;
            animation: flower 1.4s infinite ease-in-out;
        }

        .loader-flower span:nth-child(1) {
            top: 0;
            left: 14px;
            animation-delay: 0s;
        }

        .loader-flower span:nth-child(2) {
            top: 14px;
            right: 0;
            animation-delay: 0.2s;
        }

        .loader-flower span:nth-child(3) {
            bottom: 0;
            left: 14px;
            animation-delay: 0.4s;
        }

        .loader-flower span:nth-child(4) {
            top: 14px;
            left: 0;
            animation-delay: 0.6s;
        }

        @keyframes flower {

            0%,
            100% {
                transform: scale(0.6);
                opacity: .6;
            }

            50% {
                transform: scale(1.2);
                opacity: 1;
            }
        }
    </style>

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
                height: 100%;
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
                height: 100%;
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
                height: 100%;
                /* background: linear-gradient(to bottom, #00c6ff, #0072ff); */
                opacity: 0.6;
            }

            .rz-title {
                font-size: 45px;
            }

            .topbaar {
                position: sticky;
                top: 0;
                z-index: 1000;
                background: rgba(255, 255, 255, 0.9) !important;
                backdrop-filter: blur(20px) saturate(180%) !important;
                -webkit-backdrop-filter: blur(20px) saturate(180%) !important;
                box-shadow: 0 8px 30px rgba(0, 0, 0, 0.04);
                margin: 0px 0px !important;
                padding: 5px 5px !important;



            }

            #logoimage {
                margin: 0px !important;
            }

            .businesssdetailstitle {
                margin-top: 5px !important;
            }

            .ios-card {
                display: none;
            }

            .bs-stepper-header {
                display: none !important;
            }

            .blrr {
                display: none !important;
            }

            /* ===============================
GLOBAL FIX
=============================== */

            #kycPreview {
                max-width: 100%;
                width: 100%;
                margin: auto;
                overflow-x: hidden;
            }

            /* TABLE FIX */
            #kycPreview table {
                width: 100% !important;
                table-layout: fixed;
                word-wrap: break-word;
            }

            #kycPreview td,
            #kycPreview th {
                word-break: break-word;
                font-size: 13px;
            }

            /* IMAGE / PDF FIX */
            .file-finalpreview img,
            .file-finalpreview iframe {
                width: 100%;
                max-width: 100%;
                height: auto;
            }

            /* SIGNATURE BOX */
            .file-finalpreview_auth img {
                width: 100px;
                height: auto;
            }

            /* ===============================
MOBILE RESPONSIVE
=============================== */

            @media (max-width: 768px) {

                table,
                th,
                td {
                    border: none !important;
                    background-color: transparent !important;
                }

                #kycPreview {
                    padding: 12px !important;
                    /* border-radius: 12px; */
                }

                /* REMOVE PRINT WIDTH */
                #kycPreview {
                    width: 100% !important;
                    height: auto !important;
                }

                /* HEADER FIX */
                #kycPreview h4 {
                    font-size: 18px;
                }

                #kycPreview h5 {
                    font-size: 16px;
                }

                /* TABLE STACK (IMPORTANT 🔥) */
                #kycPreview table,
                #kycPreview tbody,
                #kycPreview tr,
                #kycPreview td,
                #kycPreview th {
                    display: block;
                    width: 100%;
                }

                #kycPreview tr {
                    margin-bottom: 10px;
                    /* border: 1px solid #eee; */
                    border-radius: 8px;
                    padding: 6px;
                }

                #kycPreview td {
                    border: none !important;
                    padding: 6px 8px;
                }

                /* LABEL STYLE */
                #kycPreview td:first-child {
                    font-weight: 600;
                    color: #555;
                    font-size: 12px;
                }

                /* VALUE STYLE */
                #kycPreview td:last-child {
                    font-size: 13px;
                }

                /* DOCUMENT SECTION */
                .file-finalpreview {
                    text-align: center;
                }

                /* SIGNATURE TABLE FIX */
                #kycPreview table[border] {
                    display: block;
                }

                #kycPreview table[border] td {
                    text-align: center;
                }

                /* DECLARATION FIX */
                .declaration-section {
                    font-size: 16px;
                }

                .logotitle {
                    margin: -10px !important;
                }

                .previewstruct {
                    width: 100% !important;
                }
            }


            /* ===============================
            SMALL PHONE (EXTRA FIX)
            =============================== */

            @media and screen (max-width: 480px) {

                #kycPreview {
                    padding: 8px !important;
                }

                #kycPreview h4 {
                    font-size: 16px;
                }

                #kycPreview h5 {
                    font-size: 14px;
                }

                #kycPreview td {
                    font-size: 12px;
                }

                .businesssdetailstitle {
                    margin-top: 5px !important;
                }

                .logotitle {
                    margin: 0px !important;
                }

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

        .ios-title {
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        html.dark-theme #kycPreview {
            background-color: #000000d6 !important;
            backdrop-filter: blur(20px);
        }

        .status-card {
            background: rgba(255, 255, 255, 0.6);
            backdrop-filter: blur(10px);
            border-radius: 14px;
            padding: 20px;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.08);
        }

        /* block */
        .status-block {
            padding: 16px 0;
            border-bottom: 1px solid #eee;
        }

        .status-block:last-child {
            border-bottom: none;
        }

        /* header */
        .status-header {
            font-size: 14px;
            font-weight: 600;
            color: #666;
            margin-bottom: 10px;
        }

        /* row */
        .status-row {
            display: flex;
            justify-content: space-between;
            gap: 20px;
        }

        /* label */
        .label {
            font-size: 12px;
            color: #999;
            display: block;
            margin-bottom: 4px;
        }

        /* value */
        .value {
            font-size: 14px;
            font-weight: 500;
            color: #222;
            word-break: break-word;
        }

        /* badge */
        .badge {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }

        /* STATUS COLORS */
        .status-verified {
            background: #e6f9f0;
            color: #00a86b;
        }

        .status-in-review {
            background: #fff4e5;
            color: #ff9800;
        }

        .status-pending {
            background: #eef2ff;
            color: #6366f1;
        }

        .status-cancelled {
            background: #ffeaea;
            color: #e53935;
        }

        .status-not-completed,
        .status-documents-not-completed {
            background: #f5f5f5;
            color: #777;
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

    <div id="overlay"></div>
    <div class="wrapper" style="display: flex; flex-direction:column; height:100vh; ">
        <!-- topbar -->

        <div class="topbaar d-flex mx-2 my-1" style="align-items:center; justify-content:space-between;">

            <div class="logo d-flex " style="justify-content: center; align-items:center;">
                <i class="fa fa-bars hamburger" id="hamburger" style="color:black"></i>
                <a><img src="../assets/images/imoneypaylogo.jpg" alt="Logo" id="itlg"
                        style="max-height: 25px; margin-left:15px; margin-top:5px !important;"></a>

            </div>
            <!-- <div class="top-right">Audit Dashboard</div> -->

            <div class="profile-dropdown d-flex align-items-center gap-2">
                <!-- <div class="nav-item dark-mode d-none d-sm-flex">
                    <a class="nav-link dark-mode-icon" href="javascript:;"><i class='bx bx-moon'></i>
                    </a>
                </div> -->
                <?php include 'user_profile.php' ?>
            </div>
        </div>
        <!-- /////// -->

        <form action="" method="POST" enctype="multipart/form-data">
            <!-- for passing the id field -->
            <input type="text" hidden name="businame" id="businame" value="<?= $appData['businessname'] ?>">
            <input type="text" hidden name="applicationid" id="applicationid" value="<?= $appData['id'] ?>">
            <!-- ///////// -->
            <div style=" margin-bottom:0px !important; flex:1; height:100%;">
                <div class="card" style="height: 100%; box-shadow:none !important;">
                    <div class="card-body blr" style="padding: 0px;">
                        <div id="stepper3" class="bs-stepper gap-0 vertical blr" style="height: 100%; ">
                            <div style="height: 100%; max-width:300px; display:flex; flex-direction:column;  justify-content:space-between;"
                                class="blr blrr">
                                <!-- route line -->
                                <div class="bs-stepper-header" role="tablist" style="background: transparent;">
                                    <div class="step w-100" data-target="#test-vl-1">
                                        <div class="step-trigger d-flex flex-column align-items-center" role="tab"
                                            id="stepper3trigger1" aria-controls="test-vl-1">

                                            <!-- Application Info -->
                                            <div class="ios-card mb-4" style="width: 100% !important;">

                                                <!-- Row 1 : Application Info -->
                                                <div class="ios-row">

                                                    <div class="ios-title">
                                                        <?= htmlspecialchars($appData['businessname']) ?>
                                                    </div>

                                                    <div class="ios-sub">
                                                        KYC Application Preview
                                                    </div>

                                                    <div class="ios-status">
                                                        <?= htmlspecialchars($appData['status']) ?>
                                                    </div>

                                                </div>

                                                <div class="ios-divider"></div>

                                                <!-- Row 2 : Merchant Info -->
                                                <div class="ios-row">

                                                    <div class="ios-merchant-name">
                                                        <?= htmlspecialchars($merchantname) ?>
                                                    </div>

                                                    <div class="ios-merchant-info">
                                                        <?= htmlspecialchars($merData['email']) ?>
                                                    </div>

                                                    <div class="ios-merchant-info">
                                                        <?= htmlspecialchars($merData['phone']) ?>
                                                    </div>

                                                </div>

                                            </div>

                                            <!-- 📄 Download KYC — desktop-only premium gradient button -->
                                            <style>
                                                .dl-kyc-wrap {
                                                    margin: 4px 0 16px;
                                                    width: 100%;
                                                }

                                                .btn-dl-kyc {
                                                    width: 100%;
                                                    display: inline-flex;
                                                    align-items: center;
                                                    justify-content: center;
                                                    gap: 9px;
                                                    padding: 12px 16px;
                                                    border: none;
                                                    border-radius: 14px;
                                                    color: #fff;
                                                    font-size: 13.5px;
                                                    font-weight: 700;
                                                    letter-spacing: 0.2px;
                                                    cursor: pointer;
                                                    background: linear-gradient(135deg, #6366f1 0%, #3b82f6 45%, #14b8a6 100%);
                                                    background-size: 200% 200%;
                                                    box-shadow:
                                                        0 10px 24px rgba(99, 102, 241, 0.32),
                                                        0 4px 10px rgba(20, 184, 166, 0.18),
                                                        inset 0 1px 0 rgba(255, 255, 255, 0.18);
                                                    transition: 0.3s cubic-bezier(.4, 0, .2, 1);
                                                    position: relative;
                                                    overflow: hidden;
                                                }

                                                .btn-dl-kyc::before {
                                                    content: '';
                                                    position: absolute;
                                                    inset: 0;
                                                    background: linear-gradient(120deg, transparent 0%, rgba(255, 255, 255, 0.18) 45%, transparent 70%);
                                                    transform: translateX(-100%);
                                                    transition: 0.6s ease;
                                                }

                                                .btn-dl-kyc:hover {
                                                    transform: translateY(-2px);
                                                    background-position: 100% 100%;
                                                    box-shadow:
                                                        0 14px 32px rgba(99, 102, 241, 0.45),
                                                        0 6px 14px rgba(20, 184, 166, 0.25);
                                                }

                                                .btn-dl-kyc:hover::before {
                                                    transform: translateX(100%);
                                                }

                                                .btn-dl-kyc:active {
                                                    transform: translateY(0);
                                                }

                                                .btn-dl-kyc i {
                                                    font-size: 17px;
                                                }

                                                .btn-dl-kyc .dl-spin {
                                                    width: 14px;
                                                    height: 14px;
                                                    border: 2px solid rgba(255, 255, 255, 0.35);
                                                    border-top-color: #fff;
                                                    border-radius: 50%;
                                                    animation: dlSpin 0.7s linear infinite;
                                                    display: none;
                                                }

                                                .btn-dl-kyc.is-loading .dl-spin {
                                                    display: inline-block;
                                                }

                                                .btn-dl-kyc.is-loading i.bx-download {
                                                    display: none;
                                                }

                                                @keyframes dlSpin {
                                                    to {
                                                        transform: rotate(360deg);
                                                    }
                                                }

                                                /* Mobile hint card — replaces button below 768px */
                                                .dl-kyc-mobile-hint {
                                                    display: none;
                                                    padding: 12px 14px;
                                                    border-radius: 14px;
                                                    background: linear-gradient(135deg, #eef2ff, #ecfdf5);
                                                    border: 1px dashed #c7d2fe;
                                                    color: #4338ca;
                                                    font-size: 12px;
                                                    font-weight: 600;
                                                    line-height: 1.5;
                                                    display: flex;
                                                    align-items: flex-start;
                                                    gap: 9px;
                                                }

                                                .dl-kyc-mobile-hint i {
                                                    font-size: 18px;
                                                    color: #6366f1;
                                                    flex-shrink: 0;
                                                    margin-top: 1px;
                                                }

                                                .dl-kyc-mobile-hint b {
                                                    display: block;
                                                    font-size: 11.5px;
                                                    text-transform: uppercase;
                                                    letter-spacing: 0.5px;
                                                    margin-bottom: 2px;
                                                    color: #312e81;
                                                }

                                                /* Hide button on mobile, show hint */
                                                @media (max-width: 900px) {
                                                    .btn-dl-kyc {
                                                        display: none !important;
                                                    }

                                                    .dl-kyc-mobile-hint {
                                                        display: flex !important;
                                                    }

                                                    /* Also hide the in-preview "Download KYC PDF" button */
                                                    #downloadBtn {
                                                        display: none !important;
                                                    }
                                                }

                                                /* Hide hint on desktop */
                                                @media (min-width: 901px) {
                                                    .dl-kyc-mobile-hint {
                                                        display: none !important;
                                                    }
                                                }

                                                /* =========================================================
                                                   📱 GLOBAL MOBILE RESPONSIVE — form sections + page padding
                                                   ========================================================= */
                                                @media (max-width: 900px) {

                                                    html,
                                                    body {
                                                        overflow-x: hidden !important;
                                                    }

                                                    /* main page wrappers */
                                                    .wrapper,
                                                    .container,
                                                    .container-fluid,
                                                    .page-wrapper,
                                                    .page-content,
                                                    .autth-img-cover-login {
                                                        max-width: 100% !important;
                                                        padding-left: 12px !important;
                                                        padding-right: 12px !important;
                                                        margin-left: 0 !important;
                                                        margin-right: 0 !important;
                                                    }

                                                    /* stepper content + scrollers — let height grow naturally */
                                                    .bs-stepper-content,
                                                    .bs-stepper-pane,
                                                    .bs-stepper-pane.wrapper {
                                                        height: auto !important;
                                                        max-height: none !important;
                                                        overflow-y: visible !important;
                                                        padding: 12px 0 !important;
                                                    }

                                                    /* form rows: stack tightly */
                                                    .row,
                                                    .row.g-3,
                                                    .row.g-2,
                                                    .row.gx-3,
                                                    .row.gy-3 {
                                                        margin-left: 0 !important;
                                                        margin-right: 0 !important;
                                                    }

                                                    .col,
                                                    [class*='col-md-'],
                                                    [class*='col-lg-'],
                                                    [class*='col-xl-'] {
                                                        padding-left: 4px !important;
                                                        padding-right: 4px !important;
                                                        flex: 0 0 100% !important;
                                                        max-width: 100% !important;
                                                    }

                                                    /* form-control sizes */
                                                    .form-control,
                                                    .form-select {
                                                        font-size: 13.5px !important;
                                                        padding: 11px 12px !important;
                                                    }

                                                    /* prevent left/right gutter overflow */
                                                    .step-section,
                                                    .review-card,
                                                    .ios-card {
                                                        max-width: 100% !important;
                                                        margin-left: 0 !important;
                                                        margin-right: 0 !important;
                                                        padding-left: 12px !important;
                                                        padding-right: 12px !important;
                                                    }

                                                    /* avoid double-scroll inside sidebar columns */
                                                    .col-md-4>.card,
                                                    .col-md-4>.card>.card-body {
                                                        height: auto !important;
                                                        overflow: visible !important;
                                                    }

                                                    /* footer compact */
                                                    footer {
                                                        padding: 10px 12px !important;
                                                    }
                                                }

                                                /* Tighter still on small phones */
                                                @media (max-width: 480px) {

                                                    .form-control,
                                                    .form-select {
                                                        font-size: 13px !important;
                                                        padding: 10px 10px !important;
                                                    }

                                                    .step-section,
                                                    .review-card,
                                                    .ios-card {
                                                        padding-left: 10px !important;
                                                        padding-right: 10px !important;
                                                    }
                                                }
                                            </style>

                                            <div class="dl-kyc-wrap">
                                                <button type="button" class="btn-dl-kyc" id="sidebarDownloadKycBtn"
                                                    onclick="(function(b){
                                                            if (typeof downloadKYC !== 'function') return;
                                                            b.classList.add('is-loading');
                                                            b.disabled = true;
                                                            try {
                                                                const p = downloadKYC();
                                                                if (p && typeof p.then === 'function') {
                                                                    p.finally(()=>{ b.classList.remove('is-loading'); b.disabled=false; });
                                                                } else {
                                                                    setTimeout(()=>{ b.classList.remove('is-loading'); b.disabled=false; }, 3500);
                                                                }
                                                            } catch(e) { b.classList.remove('is-loading'); b.disabled=false; }
                                                        })(this)">
                                                    <i class='bx bx-download'></i>
                                                    <span>Download KYC PDF</span>
                                                    <span class="dl-spin"></span>
                                                </button>

                                                <?php if ($isStaffView): ?>
                                                <div style="display:flex;justify-content:center;margin-top:10px;">
                                                    <button type="button" id="viewFullInfoBtn"
                                                        style="display:inline-flex;align-items:center;gap:7px;padding:8px 16px;border:1px solid #dbe7ff;border-radius:999px;background:#fff;color:#1d4ed8;font-size:12.5px;font-weight:700;cursor:pointer;letter-spacing:.2px;box-shadow:0 2px 8px rgba(29,78,216,.08);transition:.18s;"
                                                        onmouseover="this.style.background='#eff4ff';this.style.boxShadow='0 4px 14px rgba(29,78,216,.16)'"
                                                        onmouseout="this.style.background='#fff';this.style.boxShadow='0 2px 8px rgba(29,78,216,.08)'">
                                                        <i class='bx bx-detail' style="font-size:16px;"></i>
                                                        <span>View Full Info</span>
                                                    </button>
                                                </div>
                                                <?php endif; ?>

                                                <div class="dl-kyc-mobile-hint">
                                                    <i class='bx bx-laptop'></i>
                                                    <div>
                                                        <b>Download on Desktop</b>
                                                        KYC PDF download works best on a laptop / desktop. Please open this page on a larger screen to download your KYC documents.
                                                    </div>
                                                </div>
                                            </div>

                                        </div>

                                        <?php if ($isStaffView):
                                            $fmtDT = function ($v) {
                                                $v = trim((string)$v);
                                                if ($v === '' || strpos($v, '0000-00-00') === 0) return '';
                                                $t = strtotime($v);
                                                return $t ? date('d M Y, h:i A', $t) : $v;
                                            };
                                            $g = function ($k) use ($appData) { return trim((string)($appData[$k] ?? '')); };
                                            $prefixOf = function ($gender) {
                                                $gender = strtolower(trim($gender));
                                                return ($gender === 'm' || $gender === 'male') ? 'Mr. '
                                                     : (($gender === 'f' || $gender === 'female') ? 'Ms. ' : '');
                                            };
                                            $row = function ($label, $val) {
                                                $val  = trim((string)$val);
                                                $disp = $val !== '' ? htmlspecialchars($val) : '—';
                                                echo '<div class="vi-row"><span class="vi-k">' . htmlspecialchars($label) . '</span><span class="vi-v">' . $disp . '</span></div>';
                                            };
                                            $badge = function ($label, $val) {
                                                $v = strtolower(trim((string)$val));
                                                if ($v === '') { echo '<div class="vi-row"><span class="vi-k">' . htmlspecialchars($label) . '</span><span class="vi-v">—</span></div>'; return; }
                                                $tone = '#64748b'; $bg = '#f1f5f9';
                                                if (in_array($v, ['verified','success','done','approved','accepted','pass','completed','active','clear'], true)) { $tone = '#16a34a'; $bg = '#dcfce7'; }
                                                elseif (in_array($v, ['flagged','failed','error','rejected','fail'], true)) { $tone = '#dc2626'; $bg = '#fee2e2'; }
                                                elseif (in_array($v, ['pending','in review','under_review','in progress','initiated'], true)) { $tone = '#d97706'; $bg = '#fef3c7'; }
                                                echo '<div class="vi-row"><span class="vi-k">' . htmlspecialchars($label) . '</span><span class="vi-badge" style="color:' . $tone . ';background:' . $bg . '">' . htmlspecialchars((string)$val) . '</span></div>';
                                            };
                                            /* show Signatory 2 for any non-proprietorship entity (so its designation
                                               can be set even before the merchant fills sig-2 details), or whenever
                                               sig-2 data already exists. */
                                            $hasSig2 = !$isProprietorship
                                                || ($g('fullnameadn') !== '' || $g('aadhaarnumberadn') !== '' || $g('pannumberadn') !== '');

                                            $isAdminStaff = function_exists('is_admin_session') && is_admin_session();
                                            $DESIGNATIONS = ['Proprietor','Partner','Designated Partner','Director','Managing Director','Authorized Signatory','Trustee','Managing Trustee','Karta','Secretary','President','Chairman','CEO','CFO','Treasurer','Member'];
                                            /* email → username for the "updated by" stamp */
                                            $__uMap = [];
                                            if ($ures = @mysqli_query($mysqli, "SELECT username, email FROM users")) {
                                                while ($urow = mysqli_fetch_assoc($ures)) {
                                                    $em = strtolower(trim((string) decryptValue($urow['email'] ?? '')));
                                                    if ($em !== '') $__uMap[$em] = trim((string) decryptValue($urow['username'] ?? ''));
                                                }
                                            }
                                            $desigRow = function ($which, $curVal, $byEmail, $atRaw) use ($DESIGNATIONS, $isAdminStaff, $fmtDT, $__uMap) {
                                                $byEmail = strtolower(trim((string)$byEmail));
                                                $locked  = $byEmail !== '';
                                                $canEdit = !$locked || $isAdminStaff;
                                                $curVal  = trim((string)$curVal);
                                                $opts = '<option value="">— select —</option>';
                                                foreach ($DESIGNATIONS as $d) {
                                                    $sel = (strcasecmp($d, $curVal) === 0) ? ' selected' : '';
                                                    $opts .= '<option value="' . htmlspecialchars($d) . '"' . $sel . '>' . htmlspecialchars($d) . '</option>';
                                                }
                                                echo '<div class="vi-row" style="flex-direction:column;align-items:stretch;gap:8px;">';
                                                echo '<div style="display:flex;justify-content:space-between;align-items:center;gap:10px;"><span class="vi-k">Designation</span>'
                                                   . '<span class="vi-v vi-desig-cur-' . $which . '" style="text-align:right;">' . ($curVal !== '' ? htmlspecialchars($curVal) : '—') . '</span></div>';
                                                if ($canEdit) {
                                                    echo '<div style="display:flex;gap:6px;">'
                                                       . '<select class="vi-desig-sel" data-which="' . $which . '" style="flex:1;min-width:0;padding:7px 9px;border:1px solid #dbe7ff;border-radius:8px;font-size:12.5px;color:#0f172a;background:#fff;">' . $opts . '</select>'
                                                       . '<button type="button" class="vi-desig-btn" data-which="' . $which . '" style="flex:0 0 auto;padding:7px 14px;border:none;border-radius:8px;background:#1d4ed8;color:#fff;font-size:12px;font-weight:700;cursor:pointer;">Update</button>'
                                                       . '</div>';
                                                }
                                                echo '<div class="vi-desig-stamp-' . $which . '" style="font-size:10.5px;color:#94a3b8;line-height:1.45;">';
                                                if ($locked) {
                                                    $nm = $__uMap[$byEmail] ?? $byEmail;
                                                    echo '<i class="bx bx-lock-alt" style="font-size:11px;"></i> Updated by <b style="color:#475569;">' . htmlspecialchars($nm) . '</b><br>'
                                                       . htmlspecialchars($byEmail) . ($atRaw ? ' &middot; ' . htmlspecialchars($fmtDT($atRaw)) : '')
                                                       . ($isAdminStaff ? '' : ' &middot; locked');
                                                }
                                                echo '</div>';
                                                echo '</div>';
                                            };
                                        ?>
                                        <style>
                                            #viOverlay { position:fixed; inset:0; background:rgba(10,18,35,.55); -webkit-backdrop-filter:blur(4px); backdrop-filter:blur(4px); opacity:0; visibility:hidden; transition:.25s; z-index:13000; }
                                            #viOverlay.open { opacity:1; visibility:visible; }
                                            #viPanel { position:fixed; top:0; right:0; height:100vh; width:460px; max-width:94vw; background:#f8fafc; box-shadow:-22px 0 60px rgba(11,18,32,.25); transform:translateX(100%); transition:transform .32s cubic-bezier(.4,0,.2,1); z-index:13001; display:flex; flex-direction:column; font-family:'Inter',sans-serif; }
                                            #viOverlay.open #viPanel { transform:translateX(0); }
                                            .vi-head { padding:18px 20px; background:linear-gradient(135deg,#1d4ed8,#3b82f6); color:#fff; display:flex; align-items:flex-start; justify-content:space-between; gap:12px; }
                                            .vi-head h3 { margin:0; font-size:16px; font-weight:800; line-height:1.25; }
                                            .vi-head p { margin:3px 0 0; font-size:11.5px; opacity:.85; }
                                            .vi-x { background:rgba(255,255,255,.18); border:none; color:#fff; width:30px; height:30px; border-radius:8px; cursor:pointer; font-size:18px; flex:0 0 auto; display:grid; place-items:center; }
                                            .vi-body { flex:1; overflow-y:auto; padding:16px; }
                                            .vi-sec { background:#fff; border:1px solid #e6eaf2; border-radius:14px; padding:6px 14px 10px; margin-bottom:14px; }
                                            .vi-sec-h { font-size:11px; font-weight:800; letter-spacing:.5px; text-transform:uppercase; color:#3b82f6; padding:11px 0 8px; border-bottom:1px solid #eef2f7; margin-bottom:4px; display:flex; align-items:center; gap:7px; }
                                            .vi-row { display:flex; gap:14px; align-items:flex-start; padding:7px 0; border-bottom:1px dashed #f1f5f9; font-size:12.5px; }
                                            .vi-row:last-child { border-bottom:none; }
                                            .vi-k { flex:0 0 42%; color:#64748b; font-weight:600; }
                                            .vi-v { flex:1; color:#0f172a; font-weight:600; word-break:break-word; }
                                            .vi-badge { font-size:11px; font-weight:800; padding:2px 10px; border-radius:999px; text-transform:capitalize; }
                                        </style>
                                        <div id="viOverlay">
                                            <div id="viPanel">
                                                <div class="vi-head">
                                                    <div>
                                                        <h3 style="color:white !important;"><?= htmlspecialchars($appData['businessname'] ?? 'Application') ?></h3>
                                                        <p>Full compliance &amp; verification details · staff view</p>
                                                    </div>
                                                    <button type="button" class="vi-x" id="viClose">&times;</button>
                                                </div>
                                                <div class="vi-body">

                                                    <div class="vi-sec">
                                                        <div class="vi-sec-h"><i class='bx bx-buildings'></i> Business Verification</div>
                                                        <?php $row('Entity Type', $g('entity')); ?>
                                                        <?php $badge('GST Status', $g('gststatus') ?: $g('gst_verified')); ?>
                                                        <?php $row('GSTIN', $g('gstin')); ?>
                                                        <?php $badge('PAN Status', $g('pan_status')); ?>
                                                        <?php $row('PAN (Business)', $g('pan')); ?>
                                                        <?php $row('PAN Name (as per dept.)', $g('business_pan_name')); ?>
                                                        <?php $row('PAN Verified At', $fmtDT($g('pan_verified_at'))); ?>
                                                        <?php $badge('Phone Verified', $g('phone_verified')); ?>
                                                        <?php $badge('Email Verified', $g('email_verified')); ?>
                                                    </div>

                                                    <div class="vi-sec">
                                                        <div class="vi-sec-h"><i class='bx bx-user'></i> Signatory 1</div>
                                                        <?php $row('Name', trim($prefixOf($g('gender_auth1')) . ($g('fullname') ?: $g('applicantname')))); ?>
                                                        <?php $desigRow('1', $g('designation'), $g('designation_by'), $g('designation_at')); ?>
                                                        <?php $row('Father / Guardian', $g('fathername_auth1')); ?>
                                                        <?php $row('Gender', $g('gender_auth1')); ?>
                                                        <?php $row('Date of Birth', $g('dob_auth1')); ?>
                                                        <?php $row('Mobile', $g('number')); ?>
                                                        <?php $row('Personal Email', $g('personalemail')); ?>
                                                        <?php $row('Address', $g('address_auth1')); ?>
                                                        <?php $badge('KYC Status', $g('kyc_status_auth1')); ?>
                                                        <?php $row('KYC Type', $g('kyc_type')); ?>
                                                        <?php $row('KYC Done At', $fmtDT($g('kyc_fetched_at1') ?: $g('kyc_updated_at'))); ?>
                                                        <?php $badge('Digio Status', $g('digio_status1')); ?>
                                                        <?php $badge('PEP Flag', $g('merchant_pep_flag')); ?>
                                                        <?php $row('PEP Risk', $g('merchant_pep_risk')); ?>
                                                        <?php $row('PEP Score', $g('merchant_pep_score')); ?>
                                                        <?php $row('PEP Checked At', $fmtDT($g('merchant_pep_checked_at'))); ?>
                                                    </div>

                                                    <?php if ($hasSig2): ?>
                                                    <div class="vi-sec">
                                                        <div class="vi-sec-h"><i class='bx bx-user'></i> Signatory 2</div>
                                                        <?php $row('Name', trim($prefixOf($g('gender_auth2')) . $g('fullnameadn'))); ?>
                                                        <?php $desigRow('2', $g('designationadn'), $g('designationadn_by'), $g('designationadn_at')); ?>
                                                        <?php $row('Father / Guardian', $g('fathername_auth2')); ?>
                                                        <?php $row('Gender', $g('gender_auth2')); ?>
                                                        <?php $row('Date of Birth', $g('dob_auth2')); ?>
                                                        <?php $row('Mobile', $g('numberadn')); ?>
                                                        <?php $row('Personal Email', $g('personalemailadn')); ?>
                                                        <?php $row('Address', $g('address_auth2')); ?>
                                                        <?php $badge('KYC Status', $g('kyc_status_auth2')); ?>
                                                        <?php $row('KYC Type', $g('kyc_type2')); ?>
                                                        <?php $row('KYC Done At', $fmtDT($g('kyc_fetched_at2') ?: $g('kyc_update_at2'))); ?>
                                                        <?php $badge('Digio Status', $g('digio_status2')); ?>
                                                        <?php $badge('PEP Flag', $g('merchant_pep_flag_adn')); ?>
                                                        <?php $row('PEP Risk', $g('merchant_pep_risk_adn')); ?>
                                                        <?php $row('PEP Score', $g('merchant_pep_score_adn')); ?>
                                                    </div>
                                                    <?php endif; ?>

                                                    <div class="vi-sec">
                                                        <div class="vi-sec-h"><i class='bx bx-credit-card'></i> Bank Verification</div>
                                                        <?php $badge('Bank Verification', $g('bankverification')); ?>
                                                        <?php $row('Reviewer Comment', $g('bankcomment')); ?>
                                                        <?php $row('Bank Added At', $fmtDT($g('bank_added_at'))); ?>
                                                        <?php $row('Bank Added By', $g('bank_added_by')); ?>
                                                    </div>

                                                </div>
                                            </div>
                                        </div>
                                        <script>
                                            (function () {
                                                var ov = document.getElementById('viOverlay');
                                                var btn = document.getElementById('viewFullInfoBtn');
                                                var cl = document.getElementById('viClose');
                                                if (!ov || !btn) return;
                                                btn.addEventListener('click', function () { ov.classList.add('open'); document.body.style.overflow = 'hidden'; });
                                                function close() { ov.classList.remove('open'); document.body.style.overflow = ''; }
                                                if (cl) cl.addEventListener('click', close);
                                                ov.addEventListener('click', function (e) { if (e.target === ov) close(); });
                                                document.addEventListener('keydown', function (e) { if (e.key === 'Escape') close(); });

                                                /* ---- Update Designation (Signatory 1 / 2) ---- */
                                                var APP_ID = <?= json_encode($application_id) ?>;
                                                var IS_ADMIN = <?= $isAdminStaff ? 'true' : 'false' ?>;
                                                ov.querySelectorAll('.vi-desig-btn').forEach(function (btn) {
                                                    btn.addEventListener('click', function () {
                                                        var which = btn.dataset.which;
                                                        var sel = ov.querySelector('.vi-desig-sel[data-which="' + which + '"]');
                                                        var val = sel ? sel.value : '';
                                                        if (!val) { alert('Please select a designation'); return; }
                                                        btn.disabled = true; var old = btn.textContent; btn.textContent = '…';
                                                        var fd = new FormData();
                                                        fd.append('app_id', APP_ID); fd.append('which', which); fd.append('value', val);
                                                        fetch('../ajax_admin/update_designation.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                                                            .then(function (r) { return r.json(); })
                                                            .then(function (d) {
                                                                btn.disabled = false; btn.textContent = old;
                                                                if (!d.ok) { alert(d.message || 'Failed'); return; }
                                                                var cur = ov.querySelector('.vi-desig-cur-' + which);
                                                                if (cur) cur.textContent = d.value;
                                                                /* live-reflect into the application FORM designation cell */
                                                                var formId = (which === '2') ? 'designationadn' : 'designation';
                                                                var formCell = document.getElementById(formId);
                                                                if (formCell) formCell.textContent = d.value;
                                                                var stamp = ov.querySelector('.vi-desig-stamp-' + which);
                                                                if (stamp) stamp.innerHTML = '<i class="bx bx-lock-alt" style="font-size:11px;"></i> Updated by <b style="color:#475569;">' +
                                                                    (d.by_name || '') + '</b><br>' + (d.by_email || '') + ' &middot; ' + (d.at || '') + (IS_ADMIN ? '' : ' &middot; locked');
                                                                /* non-admins lose the editor after their one update */
                                                                if (!IS_ADMIN) {
                                                                    var box = btn.closest('div'); if (box) box.style.display = 'none';
                                                                }
                                                            })
                                                            .catch(function () { btn.disabled = false; btn.textContent = old; alert('Network error'); });
                                                    });
                                                });
                                            })();
                                        </script>
                                        <?php endif; ?>

                                    </div>
                                </div>
                            </div>
                            <div class="position-relative autth-img-cover-login d-flex"
                                style="width: 100% ; height:100%;">
                                <!-- welcome -->
                                <!-- welcome screen page  -->


                                <div class="bs-stepper-content py-5 "
                                    style="height: 750px; overflow-y: scroll !important;">

                                    <!-- business details -->

                                    <!-- authorization details -->

                                    <!-- Bank Account details -->

                                    <!-- document submission -->

                                    <!-- declarations -->

                                    <!-- submission form -->
                                    <div id="test-vl-1" role="tabpanel" class="bs-stepper-pane content fade wrapper "
                                        aria-labelledby="stepper3trigger1">



                                        <!-- pdf html template -->
                                        <div class="container border p-4 bg-white blr" id="kycPreview" style="
                                            width: 210mm;
                                            height: auto;
                                            overflow-y: scroll;
                                            padding: 7mm 8mm;
                                            background: white;
                                            border-radius:10px;
                                              background: rgba(255, 255, 255, 0.08);
    backdrop-filter: blur(20px);
    -webkit-backdrop-filter: blur(20px);
    border-radius: 16px;
    border: 1px solid rgba(255,255,255,0.15);
    box-shadow: 0 10px 40px rgba(0,0,0,0.3);
                                            
                                            font-size: 12px; h4,
                                            h5 {
                                               page-break-after: avoid;
                                               margin-top: 24px;
                                               font-weight: bold;
                                               color:rgb(1, 60, 123);
                                            } ">

                                            <!-- timestamp -->
                                            <table class="table" id="" style="border: none !important;">
                                                <thead style="border: none !important;">
                                                    <tr style="border: none !important;">
                                                        <td colspan="2" class="text-end"
                                                            style="border: none !important; background:none">
                                                            <strong>Date & Time:</strong> <span id=""><input type="text"
                                                                    style="border: none;"
                                                                    value="<?= date('d M Y h:i A', strtotime(htmlspecialchars($appData['created_at']))) ?>"
                                                                    autocomplete="off" disabled></span>
                                                        </td>
                                                    </tr>
                                                </thead>
                                                <!-- rest of your table rows go here... -->
                                            </table>




                                            <!--  -->


                                            <div class="text-center mb-3 logotitle" style="margin-top:-35px">
                                                <img src="../assets/images/imoneypaylogo.png" alt="Logo"
                                                    style="max-height: 45px; margin-top: 5px;">
                                                <h4 class="text-medium">I Money Pay Private Limited</h4>
                                                <h5 class="mt-2 fw-bold "
                                                    style="color:rgb(3, 106, 216); margin-bottom:10px;">MERCHANT
                                                    ONBOARDING FORM</h5>
                                            </div>

                                            <!-- 1. Business Details -->
                                            <h5 class="fw-bold " style="color:rgb(3, 106, 216); margin-top:-15px;">1.
                                                Business Details</h5>
                                            <table class="table table-bordered align-middle">
                                                <tr>
                                                    <td style="width: 40%;">Business Name</td>
                                                    <td style="width: 60%;"><span id="businessname"></span></td>
                                                </tr>
                                                <tr>
                                                    <td>Type of Entity</td>
                                                    <td><span id="entity"></span></td>
                                                </tr>
                                                <tr>
                                                    <td>Date of Incorporation</td>
                                                    <td>
                                                        <span>
                                                            <?php
                                                            $doi = trim($appData['doi'] ?? '');

                                                            try {
                                                                if ($doi && $doi !== '0000-00-00') {
                                                                    if (strpos($doi, '/') !== false) {
                                                                        $d = DateTime::createFromFormat('d/m/Y', $doi);
                                                                    } else {
                                                                        $d = new DateTime($doi);
                                                                    }

                                                                    echo ($d && $d->format('Y') > 1970) ? $d->format('d M Y') : '-';
                                                                } else {
                                                                    echo '-';
                                                                }
                                                            } catch (Exception $e) {
                                                                echo '-';
                                                            }
                                                            ?>
                                                        </span>
                                                    </td>
                                                </tr>
                                                <tr>
                                                    <td>Nature of Business</td>
                                                    <td><span id="nob"></span></td>
                                                </tr>
                                                <tr>
                                                    <td>Business Category</td>
                                                    <td><span id="businesscategory"></span></td>
                                                </tr>
                                                <tr>
                                                    <td>Business Sub-Category</td>
                                                    <td><span id="businesssubcategory"></span></td>
                                                </tr>
                                                <tr>
                                                    <td>GSTIN</td>
                                                    <td><span id="gstin"></span></td>
                                                </tr>
                                                <tr style="<?= $isProprietorship ? 'display:none;' : '' ?>">
                                                    <td>Business PAN Number</td>
                                                    <td><span id="pan"></span></td>
                                                </tr>
                                                <tr style="<?= $isProprietorship ? 'display:none;' : '' ?>">
                                                    <td>Business PAN Name</td>
                                                    <td><span
                                                            id="pan"><?php echo $appData['business_pan_name'] ?></span>
                                                    </td>
                                                </tr>
                                                <tr>
                                                    <td>Registered Business Address</td>
                                                    <td><span id="registeredbsuiness"></span></td>
                                                </tr>
                                                <tr>
                                                    <td>Operating Address (if different)</td>
                                                    <td><span id="operatingaddress"></span></td>
                                                </tr>
                                                <tr>
                                                    <td>Website URL</td>
                                                    <td><span id="url"></span></td>
                                                </tr>
                                                <tr>
                                                    <td>App URL (android)</td>
                                                    <td><span id="appurl1value"><?php echo $appData['appurl1'] ?></span>
                                                    </td>
                                                </tr>
                                                <tr>
                                                    <td>App URL (ios)</td>
                                                    <td><span id="appurl2value"><?php echo $appData['appurl2'] ?></span>
                                                    </td>
                                                </tr>
                                                <tr>
                                                    <td>Other URL </td>
                                                    <td><span
                                                            id="otherurlvalue"><?php echo $appData['otherurl'] ?></span>
                                                    </td>
                                                </tr>
                                                <tr>
                                                    <td>Applicant Name</td>
                                                    <td><span id="applicantname"></span></td>
                                                </tr>
                                                <tr>
                                                    <td>Business Contact Number</td>
                                                    <td><span id="businessnumber"></span></td>
                                                </tr>
                                                <tr>
                                                    <td>Support Email ID</td>
                                                    <td><span id="supportemail"></span></td>
                                                </tr>
                                            </table>

                                            <!-- 2. Authorized Signatory -->
                                            <div>
                                                <h5 class="fw-bold  mt-1"
                                                    style="color:rgb(3, 106, 216); page-break-before: always;">2.
                                                    Authorized Signatory Details</h5>
                                                <table class="table table-bordered align-middle">
                                                    <tr>
                                                        <td>Full Name</td>
                                                        <td><?php
                                                                $gender = strtolower($appData['gender_auth1'] ?? '');
                                                                $prefix = ($gender == 'm') ? 'Mr.' : (($gender == 'f') ? 'Ms.' : '');
                                                            ?><span class="sig-prefix"><?= $prefix ? $prefix . ' ' : '' ?></span><span id="fullname"><?= htmlspecialchars($appData['fullname'] ?? '') ?></span>
                                                        </td>
                                                    </tr>
                                                    <?php if ($isStaffView): ?>
                                                    <tr>
                                                        <td>Father / Guardian Name</td>
                                                        <td><span><?= htmlspecialchars(trim($appData['fathername_auth1'] ?? '')) ?: '-' ?></span></td>
                                                    </tr>
                                                    <?php endif; ?>
                                                    <tr>
                                                        <td>Designation</td>
                                                        <td><span id="designation"><?= strtolower(trim($appData['entity'])) == 'proprietorship'
                                                                                        ? 'Proprietor'
                                                                                        : (!empty($app['designation']) ? decryptData($app['designation']) : 'Not added')
                                                                                    ?></span></td>
                                                    </tr>
                                                    <tr>
                                                        <td>Mobile Number</td>
                                                        <td><span id="number"></span></td>
                                                    </tr>
                                                    <tr>
                                                        <td>Email ID</td>
                                                        <td><span id="personalemail"></span></td>
                                                    </tr>
                                                    <tr>
                                                        <td>Aadhaar Number</td>
                                                        <td><span id="aadhaarnumber"></span></td>
                                                    </tr>
                                                    <tr>
                                                        <td>Date of Birth</td>
                                                        <td>
                                                            <span id="dob_auth1value">
                                                                <?php
                                                                $dob = trim($appData['dob_auth1'] ?? '');

                                                                try {
                                                                    if ($dob && $dob !== '0000-00-00') {
                                                                        if (strpos($dob, '/') !== false) {
                                                                            $d = DateTime::createFromFormat('d/m/Y', $dob);
                                                                        } else {
                                                                            $d = new DateTime($dob);
                                                                        }

                                                                        echo ($d && $d->format('Y') > 1970) ? $d->format('d M Y') : '-';
                                                                    } else {
                                                                        echo '-';
                                                                    }
                                                                } catch (Exception $e) {
                                                                    echo '-';
                                                                }
                                                                ?>
                                                            </span>
                                                        </td>
                                                    </tr>
                                                    <tr>
                                                        <td>PAN Number</td>
                                                        <td><span id="pannumber"></span></td>
                                                    </tr>
                                                    <tr>
                                                        <td>Address</td>
                                                        <td><span
                                                                id="address_auth1value"><?php echo $appData['address_auth1'] ?></span>
                                                        </td>
                                                    </tr>
                                                    <tr>
                                                        <td>Passport-size Photograph</td>
                                                        <td>
                                                            <?= !empty($docData['photograph']) ? 'Attached below' : 'Not added' ?>
                                                        </td>
                                                    </tr>
                                                </table>
                                            </div><br>

                                            <!-- 3. Authorized Signatory 2 -->
                                            <div style="<?= $isProprietorship ? 'display:none;' : '' ?>">
                                                <h5 class="fw-bold mt-2" style="color:rgb(3, 106, 216);">3. Authorized
                                                    Signatory Details 2 (If any)</h5>
                                                <table class="table table-bordered align-middle">
                                                    <tr>
                                                        <td>Full Name</td>
                                                        <td><?php
                                                                $gender = strtolower($appData['gender_auth2'] ?? '');
                                                                $prefix = ($gender == 'm') ? 'Mr.' : (($gender == 'f') ? 'Ms.' : '');
                                                            ?><span class="sig-prefix"><?= $prefix ? $prefix . ' ' : '' ?></span><span id="fullnameadn"><?= htmlspecialchars($appData['fullnameadn'] ?? '') ?></span></td>
                                                    </tr>
                                                    <?php if ($isStaffView): ?>
                                                    <tr>
                                                        <td>Father / Guardian Name</td>
                                                        <td><span><?= htmlspecialchars(trim($appData['fathername_auth2'] ?? '')) ?: '-' ?></span></td>
                                                    </tr>
                                                    <?php endif; ?>
                                                    <tr>
                                                        <td>Designation</td>
                                                        <td><span id="designationadn"></span></td>
                                                    </tr>
                                                    <tr>
                                                        <td>Mobile Number</td>
                                                        <td><span id="numberadn"></span></td>
                                                    </tr>
                                                    <tr>
                                                        <td>Email ID</td>
                                                        <td><span id="personalemailadn"></span></td>
                                                    </tr>
                                                    <tr>
                                                        <td>Aadhaar Number</td>
                                                        <td><span id="aadhaarnumberadn"></span></td>
                                                    </tr>
                                                    <tr>
                                                        <td>Date of Birth</td>
                                                        <td>
                                                            <span id="dob_auth2value">
                                                                <?php
                                                                $dob = trim($appData['dob_auth2'] ?? '');

                                                                try {
                                                                    if ($dob && $dob !== '0000-00-00') {
                                                                        if (strpos($dob, '/') !== false) {
                                                                            $d = DateTime::createFromFormat('d/m/Y', $dob);
                                                                        } else {
                                                                            $d = new DateTime($dob);
                                                                        }

                                                                        echo ($d && $d->format('Y') > 1970) ? $d->format('d M Y') : '-';
                                                                    } else {
                                                                        echo '-';
                                                                    }
                                                                } catch (Exception $e) {
                                                                    echo '-';
                                                                }
                                                                ?>
                                                            </span>
                                                        </td>
                                                    </tr>
                                                    <tr>
                                                        <td>PAN Number</td>
                                                        <td><span id="pannumberadn"></span></td>
                                                    </tr>
                                                    <tr>
                                                        <td>Address</td>
                                                        <td><span
                                                                id="address_auth2value"><?php echo $appData['address_auth2'] ?></span>
                                                        </td>
                                                    </tr>
                                                    <tr>
                                                        <td>Passport-size Photograph</td>
                                                        <td>
                                                            <?= !empty($docData['signatoryphotoadnfile']) ? 'Attached below' : 'Not added' ?>
                                                        </td>
                                                    </tr>
                                                </table>
                                            </div>

                                            <!-- 4. Bank Account Details -->
                                            <h5 class="fw-bold  mt-4" style="color:rgb(3, 106, 216);">4. Bank Account
                                                Details</h5>
                                            <table class="table table-bordered align-middle">
                                                <tr>
                                                    <td>Account Holder Name</td>
                                                    <td><span id="accountname"></span></td>
                                                </tr>
                                                <tr>
                                                    <td>Bank Name</td>
                                                    <td><span id="bankname"></span></td>
                                                </tr>
                                                <tr>
                                                    <td>Branch Name</td>
                                                    <td><span id="branchname"></span></td>
                                                </tr>
                                                <tr>
                                                    <td>Account Number</td>
                                                    <td><span id="accountnumber"></span></td>
                                                </tr>
                                                <tr>
                                                    <td>IFSC Code</td>
                                                    <td><span id="ifsccode"></span></td>
                                                </tr>
                                                <tr>
                                                    <td>Account Type</td>
                                                    <td><span id="accounttype"></span></td>
                                                </tr>
                                                <tr>
                                                    <td>Cancelled Cheque</td>
                                                    <td>
                                                        <?= !empty($docData['cancelledchequefile']) ? 'Attached below' : 'Not added' ?>
                                                    </td>
                                                </tr>
                                            </table>
                                            <h6 class="fw-bold  mt-4" style="color:rgb(3, 106, 216);"> Secondary Bank
                                                Account Details</h6>
                                            <table class="table table-bordered align-middle">
                                                <tr>
                                                    <td>Account Holder Name</td>
                                                    <td><span id="accountnameadn"></span></td>
                                                </tr>
                                                <tr>
                                                    <td>Bank Name</td>
                                                    <td><span id="banknameadn"></span></td>
                                                </tr>
                                                <tr>
                                                    <td>Branch Name</td>
                                                    <td><span id="branchnameadn"></span></td>
                                                </tr>
                                                <tr>
                                                    <td>Account Number</td>
                                                    <td><span id="accountnumberadn"></span></td>
                                                </tr>
                                                <tr>
                                                    <td>IFSC Code</td>
                                                    <td><span id="ifsccodeadn"></span></td>
                                                </tr>
                                                <tr>
                                                    <td>Account Type</td>
                                                    <td><span id="accounttypeadn"></span></td>
                                                </tr>
                                                <tr>
                                                    <td>Cancelled Cheque</td>
                                                     <td>
                                                        <?= !empty($docData['chequefileadn']) ? 'Attached below' : 'Not added' ?>
                                                    </td>
                                                </tr>
                                            </table>
                                            <!-- document -->

                                            <h5 class="fw-bold  "
                                                style="color:rgb(3, 106, 216); page-break-before: always; margin-top: 15px">
                                                5. Documents uploaded</h5>
                                            <table class="table table-bordered mt-4">
                                                <thead>
                                                    <tr>
                                                        <th>Document</th>
                                                        <th>Uploaded File</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <!-- //////////// -->
                                                    <tr>
                                                        <td colspan="2" class="text-primary"
                                                            style="margin-bottom: -10px;">Authorized Director 1</td>
                                                    <tr>
                                                        <td>Aadhaar Card</td>
                                                        <td>
                                                            <div id="aadhaarpreview">
                                                                <?php if (!empty($docData['aadhaarfile'])):
                                                                    $aadhaarfile = decryptValue($docData['aadhaarfile']); ?>
                                                                    <p>
                                                                        <a href="<?= $aadhaarfile ?>" target="_blank">
                                                                            View uploaded file
                                                                        </a>
                                                                    </p>
                                                                <?php else: ?>
                                                                    <p style="color: #888;">No file uploaded</p>
                                                                <?php endif; ?>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                    <tr>
                                                        <td>PAN Card</td>
                                                        <td>
                                                            <div id="personalpanpreview">
                                                                <?php if (!empty($docData['personalpanfile'])):
                                                                    $personalpanfile = decryptValue($docData['personalpanfile']); ?>
                                                                    <p>
                                                                        <a href="<?= $personalpanfile ?>" target="_blank">
                                                                            View uploaded file
                                                                        </a>
                                                                    </p>
                                                                <?php else: ?>
                                                                    <p style="color: #888;">No file uploaded</p>
                                                                <?php endif; ?>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                    <tr>
                                                        <td>Photograph</td>
                                                        <td>
                                                            <div id="photographpreview">
                                                                <?php if (!empty($docData['photograph'])):
                                                                    $photograph = decryptValue($docData['photograph']); ?>
                                                                    <p>
                                                                        <a href="<?= $photograph ?>" target="_blank">
                                                                            View uploaded file
                                                                        </a>
                                                                    </p>
                                                                <?php else: ?>
                                                                    <p style="color: #888;">No file uploaded</p>
                                                                <?php endif; ?>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                    <td>Signature</td>
                                                    <td>
                                                        <div id="signatorysignfilepreview">
                                                            <?php if (!empty($docData['signatorysignfile'])):
                                                                $signatorysignfile = decryptValue($docData['signatorysignfile']); ?>
                                                                <p>
                                                                    <a href="<?= $signatorysignfile ?>" target="_blank">
                                                                        View uploaded file
                                                                    </a>
                                                                </p>
                                                            <?php else: ?>
                                                                <p style="color: #888;">No file uploaded</p>
                                                            <?php endif; ?>
                                                        </div>
                                                    </td>
                                                    </tr>
                                                    <tr>
                                                        <td>Address (Aadhaar Card/ Electricity Bill / Telephonic Bill /
                                                            Proof of gas connection / Water Bi/ Voter ID Card)</td>
                                                        <td>
                                                            <div id="addressfilepreview">
                                                                <?php if (!empty($docData['addressfile'])):
                                                                    $addressfile = decryptValue($docData['addressfile']); ?>
                                                                    <p>
                                                                        <a href="<?= $addressfile ?>" target="_blank">
                                                                            View uploaded file
                                                                        </a>
                                                                    </p>
                                                                <?php else: ?>
                                                                    <p style="color: #888;">No file uploaded</p>
                                                                <?php endif; ?>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                    <tr>
                                                        <td>Cancelled Cheque</td>
                                                        <td>
                                                            <div id="cancelledchequefile">
                                                                <?php if (!empty($docData['cancelledchequefile'])):
                                                                    $cancelledchequefile = decryptValue($docData['cancelledchequefile']); ?>
                                                                    <p>
                                                                        <a href="<?= $cancelledchequefile ?>"
                                                                            target="_blank">
                                                                            View uploaded file
                                                                        </a>
                                                                    </p>
                                                                <?php else: ?>
                                                                    <p style="color: #888;">No file uploaded</p>
                                                                <?php endif; ?>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                    <!-- for signatory 2 -->
                                                    <tr style="<?= $isProprietorship ? 'display:none;' : '' ?>">
                                                        <td colspan="2" class="text-primary"
                                                            style="margin-bottom: -10px;">Authorized Director 2</td>
                                                    </tr>
                                                    <tr style="<?= $isProprietorship ? 'display:none;' : '' ?>">
                                                        <td>Aadhaar Card</td>
                                                        <td>
                                                            <div id="aadhaaradnfilepreview">
                                                                <?php if (!empty($docData['aadhaaradnfile'])):
                                                                    $aadhaaradnfile = decryptValue($docData['aadhaaradnfile']); ?>
                                                                    <p>
                                                                        <a href="<?= $aadhaaradnfile ?>" target="_blank">
                                                                            View uploaded file
                                                                        </a>
                                                                    </p>
                                                                <?php else: ?>
                                                                    <p style="color: #888;">No file uploaded</p>
                                                                <?php endif; ?>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                    <tr style="<?= $isProprietorship ? 'display:none;' : '' ?>">
                                                        <td>PAN Card</td>
                                                        <td>
                                                            <div id="personalpanadnfilepreview">
                                                                <?php if (!empty($docData['personalpanadnfile'])):
                                                                    $personalpanadnfile = decryptValue($docData['personalpanadnfile']); ?>
                                                                    <p>
                                                                        <a href="<?= $personalpanadnfile ?>"
                                                                            target="_blank">
                                                                            View uploaded file
                                                                        </a>
                                                                    </p>
                                                                <?php else: ?>
                                                                    <p style="color: #888;">No file uploaded</p>
                                                                <?php endif; ?>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                    <tr style="<?= $isProprietorship ? 'display:none;' : '' ?>">
                                                        <td>Photograph</td>
                                                        <td>
                                                            <div id="signatoryphotoadnfilepreview">
                                                                <?php if (!empty($docData['signatoryphotoadnfile'])):
                                                                    $signatoryphotoadnfile = decryptValue($docData['signatoryphotoadnfile']); ?>
                                                                    <p>
                                                                        <a href="<?= $signatoryphotoadnfile ?>"
                                                                            target="_blank">
                                                                            View uploaded file
                                                                        </a>
                                                                    </p>
                                                                <?php else: ?>
                                                                    <p style="color: #888;">No file uploaded</p>
                                                                <?php endif; ?>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                    <tr style="<?= $isProprietorship ? 'display:none;' : '' ?>">
                                                        <td>Signature</td>
                                                        <td>
                                                            <div id="signatorysignadnfilepreview">
                                                                <?php if (!empty($docData['signatorysignadnfile'])):
                                                                    $signatorysignadnfile = decryptValue($docData['signatorysignadnfile']); ?>
                                                                    <p>
                                                                        <a href="<?= $signatorysignadnfile ?>"
                                                                            target="_blank">
                                                                            View uploaded file
                                                                        </a>
                                                                    </p>
                                                                <?php else: ?>
                                                                    <p style="color: #888;">No file uploaded</p>
                                                                <?php endif; ?>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                    <tr style="<?= $isProprietorship ? 'display:none;' : '' ?>">
                                                        <td>Address (Aadhaar Card/ Electricity Bill / Telephonic Bill /
                                                            Proof of gas connection / Water Bi/ Voter ID Card)</td>
                                                        <td>
                                                            <div id="addressadnfilepreview">
                                                                <?php if (!empty($docData['addressadnfile'])):
                                                                    $addressadnfile = decryptValue($docData['addressadnfile']); ?>
                                                                    <p>
                                                                        <a href="<?= $addressadnfile ?>" target="_blank">
                                                                            View uploaded file
                                                                        </a>
                                                                    </p>
                                                                <?php else: ?>
                                                                    <p style="color: #888;">No file uploaded</p>
                                                                <?php endif; ?>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                    <tr style="<?= $isProprietorship ? 'display:none;' : '' ?>">
                                                        <td>Cancelled Cheque</td>
                                                        <td>
                                                            <div id="cancelledchequefileadn">
                                                                <?php if (!empty($docData['chequefileadn'])):
                                                                    $cancelledchequefileadn = decryptValue($docData['chequefileadn']); ?>
                                                                    <p>
                                                                        <a href="<?= $cancelledchequefileadn ?>"
                                                                            target="_blank">
                                                                            View uploaded file
                                                                        </a>
                                                                    </p>
                                                                <?php else: ?>
                                                                    <p style="color: #888;">No file uploaded</p>
                                                                <?php endif; ?>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                    <!-- //////////// -->
                                                    <tr>
                                                        <td colspan="2" class="text-primary fw-bold"
                                                            style="color:rgb(3, 106, 216);">Business Documents</td>
                                                    </tr>
                                                    <tr style="<?= $isProprietorship ? 'display:none;' : '' ?>">
                                                        <td>Certificate of Incorporation (COI) / Business Registration
                                                            Certificate</td>
                                                        <td>
                                                            <div id="coifilepreview">
                                                                <?php if (!empty($docData['coifile'])):
                                                                    $coifile = decryptValue($docData['coifile']); ?>
                                                                    <p>
                                                                        <a href="<?= $coifile ?>" target="_blank">
                                                                            View uploaded file
                                                                        </a>
                                                                    </p>
                                                                <?php else: ?>
                                                                    <p style="color: #888;">No file uploaded</p>
                                                                <?php endif; ?>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                    <tr style="<?= $isProprietorship ? 'display:none;' : '' ?>">
                                                        <td>Memorandum of Association (MOA)</td>
                                                        <td>
                                                            <div id="moafilepreview">
                                                                <?php if (!empty($docData['moafile'])):
                                                                    $moafile = decryptValue($docData['moafile']); ?>
                                                                    <p>
                                                                        <a href="<?= $moafile ?>" target="_blank">
                                                                            View uploaded file
                                                                        </a>
                                                                    </p>
                                                                <?php else: ?>
                                                                    <p style="color: #888;">No file uploaded</p>
                                                                <?php endif; ?>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                    <tr style="<?= $isProprietorship ? 'display:none;' : '' ?>">
                                                        <td>Articles of Association (AOA) </td>
                                                        <td>
                                                            <div id="aoafilepreview">
                                                                <?php if (!empty($docData['aoafile'])):
                                                                    $aoafile = decryptValue($docData['aoafile']); ?>
                                                                    <p>
                                                                        <a href="<?= $aoafile ?>" target="_blank">
                                                                            View uploaded file
                                                                        </a>
                                                                    </p>
                                                                <?php else: ?>
                                                                    <p style="color: #888;">No file uploaded</p>
                                                                <?php endif; ?>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                    <tr style="<?= $isProprietorship ? 'display:none;' : '' ?>">
                                                        <td>Board Resolution (BR) / Letter of Authorization for
                                                            Signatory</td>
                                                        <td>
                                                            <div id="brfilepreview">
                                                                <?php if (!empty($docData['brfile'])):
                                                                    $brfile = decryptValue($docData['brfile']); ?>
                                                                    <p>
                                                                        <a href="<?= $brfile ?>" target="_blank">
                                                                            View uploaded file
                                                                        </a>
                                                                    </p>
                                                                <?php else: ?>
                                                                    <p style="color: #888;">No file uploaded</p>
                                                                <?php endif; ?>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                    <tr>
                                                        <td><span class="bold" style="font-weight: bold;">For Proprietorship</span><br>
                                                            GST Certificate / UDYAM Certificate / Shop & Establishment Certificate / Trade License / FSSAI License (if applicable)
                                                        </td>
                                                        <td>
                                                            <div id="udyamfilepreview">
                                                                <?php if (!empty($docData['udyamfile'])):
                                                                    $udyamfile = decryptValue($docData['udyamfile']); ?>
                                                                    <p>
                                                                        <a href="<?= $udyamfile ?>" target="_blank">
                                                                            View uploaded file
                                                                        </a>
                                                                    </p>
                                                                <?php else: ?>
                                                                    <p style="color: #888;">No file uploaded</p>
                                                                <?php endif; ?>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                    <tr>
                                                        <td>GSTIN Certificate</td>
                                                        <td>
                                                            <div id="gstinfilepreview">
                                                                <?php if (!empty($docData['gstinfile'])):
                                                                    $gstinfile = decryptValue($docData['gstinfile']); ?>
                                                                    <p>
                                                                        <a href="<?= $gstinfile ?>" target="_blank">
                                                                            View uploaded file
                                                                        </a>
                                                                    </p>
                                                                <?php else: ?>
                                                                    <p style="color: #888;">No file uploaded</p>
                                                                <?php endif; ?>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                    <tr style="<?= $isProprietorship ? 'display:none;' : '' ?>">
                                                        <td>List of Directors/Partners/Beneficial Ownership (BO)</td>
                                                        <td>
                                                            <div id="bofilepreview">
                                                                <?php if (!empty($docData['bofile'])):
                                                                    $bofile = decryptValue($docData['bofile']); ?>
                                                                    <p>
                                                                        <a href="<?= $bofile ?>" target="_blank">
                                                                            View uploaded file
                                                                        </a>
                                                                    </p>
                                                                <?php else: ?>
                                                                    <p style="color: #888;">No file uploaded</p>
                                                                <?php endif; ?>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                    </tr>

                                                    <tr>
                                                        <td>Rent Agreement / Lease Agreement / Property Tax Receipt
                                                            (Mandatory if there is a change in address of Principal
                                                            Place Of Business ) *</td>
                                                        <td>
                                                            <div id="rentfilepreview">
                                                                <?php if (!empty($docData['rentfile'])):
                                                                    $rentfile = decryptValue($docData['rentfile']); ?>
                                                                    <p>
                                                                        <a href="<?= $rentfile ?>" target="_blank">
                                                                            View uploaded file
                                                                        </a>
                                                                    </p>
                                                                <?php else: ?>
                                                                    <p style="color: #888;">No file uploaded</p>
                                                                <?php endif; ?>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                    <tr style="<?= $isProprietorship ? 'display:none;' : '' ?>">
                                                        <td>Registered Trust Deed Document</td>
                                                        <td>
                                                            <div id="trustdeedfilepreview">
                                                                <?php if (!empty($docData['trustdeedfile'])):
                                                                    $trustdeedfile = decryptValue($docData['trustdeedfile']); ?>
                                                                    <p>
                                                                        <a href="<?= $trustdeedfile ?>" target="_blank">
                                                                            View uploaded file
                                                                        </a>
                                                                    </p>
                                                                <?php else: ?>
                                                                    <p style="color: #888;">No file uploaded</p>
                                                                <?php endif; ?>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                    <tr>
                                                        <td>ANNEXURE B Form with Signature and Stamp</td>
                                                        <td>
                                                            <div id="annexurebfilepreview">
                                                                <?php if (!empty($docData['annexurebfile'])):
                                                                    $annexurebfile = decryptValue($docData['annexurebfile']); ?>
                                                                    <p>
                                                                        <a href="<?= $annexurebfile ?>" target="_blank">
                                                                            View uploaded file
                                                                        </a>
                                                                    </p>
                                                                <?php else: ?>
                                                                    <p style="color: #888;">No file uploaded</p>
                                                                <?php endif; ?>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                </tbody>
                                            </table>

                                            <!-- aanexure a -->

                                            <div style="page-break-before: always;"></div>

                                            <h5 class="fw-bold text-primary mb-3">Annexure A</h5>
                                            <table class="table table-bordered">
                                                <tbody>
                                                    <tr>
                                                        <td class="fw-semibold">1. Previous 12 Months Transaction Volumes</td>
                                                        <td>
                                                            a. Transaction Value (Amount): <span id="totalvolume"></span><br>
                                                            b. Number of Users / Customers: <span id="numberofusers"></span>
                                                        </td>
                                                    </tr>
                                                    <tr>
                                                        <td class="fw-semibold">2. Next 12 Months Business Projections
                                                        </td>
                                                        <td>
                                                            a. Transaction Value (Amount): <span id="sixmonthprojectionamount"></span><br>
                                                            b. Number of Users / Customers: <span
                                                                id="sixmonthprojectionuser"></span>
                                                        </td>
                                                    </tr>
                                                    <tr>
                                                        <td class="fw-semibold">3. Number of transactions / frequencies
                                                            in a day</td>
                                                        <td><span id="numoftransactions"></span></td>
                                                    </tr>
                                                    <tr>
                                                        <td class="fw-semibold">4. Average Ticket Size of Amount Processed Daily</td>
                                                        <td><span id="disbursedamount"></span></td>
                                                    </tr>
                                                    <tr>
                                                        <td class="fw-semibold">5. Minimum and Maximum transaction
                                                            amount</td>
                                                        <td>
                                                            a. Minimum Amount: <span id="mintransaction"></span><br>
                                                            b. Maximum Amount: <span id="maxtransaction"></span>
                                                        </td>
                                                    </tr>
                                                    <tr>
                                                        <td class="fw-semibold">6. Settlement Frequency</td>
                                                        <td><span id="thresholdlimit"></span></td>
                                                    </tr>
                                                </tbody>
                                            </table>


                                            <!-- documents preview -->

                                            <!-- <h5 class="mt-5 text-primary"> Attched Documents</h5>
                                            <div id="documentsPreviewSection" style="border:1px solid #ddd; padding:15px; margin-top:15px;">
                                                <div class="mb-3">
                                                    <strong>Aadhaar Card:</strong><br>
                                                    <div class="pdfpreview" id="aadhaardisplay" class="mt-2"></div>
                                                </div>

                                                <div class="mb-3">
                                                    <strong>PAN Card:</strong><br>
                                                    <div id="pandisplay" class="mt-2"></div>
                                                </div>

                                                <div class="mb-3">
                                                    <strong>Photograph:</strong><br>
                                                    <div id="photodisplay" class="mt-2"></div>
                                                </div>
                                            </div> -->

                                            <!-- 5. Declaration -->
                                            <div>
                                                <h5 class="fw-bold  mt-5 declaration-section"
                                                    style="color:rgb(3, 106, 216); list-style:none;      page-break-inside: avoid;">
                                                    5. Declarations</h5>
                                                <ul style="list-style: none;">
                                                    <li class="d-flex align-items-start" style="margin-top: -5px;"><i
                                                            id="check1" style="font-size:16px;"
                                                            class='bx bx-check-square'></i> I/We confirm that the information provided is true and accurate.</li>
                                                    <li class="d-flex align-items-start" style="margin-top: 5px;"><i
                                                            id="check2" style="font-size:16px;"
                                                            class='bx bx-check-square'></i> I/We authorize iMoney to verify the submitted information and
                    documents, and agree to comply with all applicable RBI, AML, and
                    KYC guidelines.</li>
                                                    <li class="d-flex align-items-start" style="margin-top: 5px;"><i
                                                            id="check3" style="font-size:16px;"
                                                            class='bx bx-check-square'></i> <div><b>Data Protection Declaration:</b> I hereby give my consent to
                    I Money Pay Private Limited to collect, store, use, process, share
                    and retain my personal data for the purpose of onboarding,
                    duediligence, KYC verification, payment processing, fraud
                    prevention, risk management, regulatory compliance in accordance
                    with the DPDP Act, RBI Master Directions and other applicable laws.</div></li>
                                                    <li class="d-flex align-items-center" style="margin-top: 5px;"></li>

                                                </ul>
                                                <div class="col-12 col-lg-6 mb-3">
                                                    <label class="form-label ">Place : <span
                                                            id="placevalue"></span></label>
                                                </div>
                                            </div>

                                            <!-- section for signatory photo and sign -->
                                            <table border="1" cellpadding="10"
                                                style="width: 100%; text-align: center; margin-bottom:190px;">
                                                <tr>
                                                    <th>Authorized Signatory 1</th>
                                                    <th>Authorized Signatory 2</th>
                                                </tr>
                                                <tr>
                                                    <?php
                                                    $photo1 = !empty($docData['photograph'])
                                                        ? imageToBase64($docData['photograph'])
                                                        : '';

                                                    $sign1 = !empty($docData['signatorysignfile'])
                                                        ? imageToBase64($docData['signatorysignfile'])
                                                        : '';
                                                    ?>

                                                    <td>

                                                        <!-- PHOTO -->
                                                        <?php if ($photo1): ?>
                                                            <img src="<?= $photo1 ?>"
                                                                style="max-width:150px;border:1px solid #ccc;">
                                                        <?php else: ?>
                                                            <p style="color:#888;">No photo</p>
                                                        <?php endif; ?>

                                                        <br><br>

                                                        <!-- SIGN -->
                                                        <?php if ($sign1): ?>
                                                            <img src="<?= $sign1 ?>"
                                                                style="max-width:150px;border:1px solid #ccc;">
                                                        <?php else: ?>
                                                            <p style="color:#888;">No sign</p>
                                                        <?php endif; ?>

                                                    </td>
                                                    <!-- signatory 2 -->
                                                    <?php
                                                    $photo2 = !empty($docData['signatoryphotoadnfile'])
                                                        ? imageToBase64($docData['signatoryphotoadnfile'])
                                                        : '';

                                                    $sign2 = !empty($docData['signatorysignadnfile'])
                                                        ? imageToBase64($docData['signatorysignadnfile'])
                                                        : '';
                                                    ?>

                                                    <td>

                                                        <!-- PHOTO -->
                                                        <?php if ($photo2): ?>
                                                            <img src="<?= $photo2 ?>"
                                                                style="max-width:150px;border:1px solid #ccc;">
                                                        <?php else: ?>
                                                            <p style="color:#888;">No photo</p>
                                                        <?php endif; ?>

                                                        <br><br>

                                                        <!-- SIGN -->
                                                        <?php if ($sign2): ?>
                                                            <img src="<?= $sign2 ?>"
                                                                style="max-width:150px;border:1px solid #ccc;">
                                                        <?php else: ?>
                                                            <p style="color:#888;">No sign</p>
                                                        <?php endif; ?>

                                                    </td>
                                                </tr>
                                            </table>
                                        </div>

                                        <!-- preview file -->


                                        <div style="width: 780px; margin:auto;" class="previewstruct">

                                            <table class="table table-bordered mt-4 text-center" class="blr">
                                                <!-- preview authorized 1 -->
                                                <tr>
                                                    <td class="text-primary" style="margin-bottom: -10px; width: 100%;">Authorized
                                                        Director 1</td>
                                                </tr>

                                                <tr class="">
                                                    <td class="">
                                                        <strong>Aadhaar Card</strong><br>

                                                        <?php if (!empty($docData['aadhaarfile'])):
                                                            $aadhaarfilepr = decryptValue($docData['aadhaarfile']); ?>
                                                            <a href="<?= $aadhaarfilepr ?>" target="_blank">
                                                                View uploaded file
                                                            </a>

                                                            <div id="aadhaarfilepreview" class="file-preview"
                                                                data-fileurl="<?= $aadhaarfilepr ?>">
                                                                <?= renderFilePreview($aadhaarfilepr) ?>
                                                            </div>


                                                        <?php else: ?>
                                                            <p style="color: #888;">No file uploaded</p>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>

                                                <tr>
                                                    <td>
                                                        <strong>PAN Card</strong><br>

                                                        <?php if (!empty($docData['personalpanfile'])):
                                                            $personalpanfileUrl = decryptValue($docData['personalpanfile']); ?>
                                                            <a href="<?= $personalpanfileUrl ?>" target="_blank">
                                                                View uploaded file
                                                            </a>
                                                            <div id="personalpanfilepreview"
                                                                data-fileurl="<?= $personalpanfileUrl ?>">
                                                                <?= renderFilePreview($personalpanfileUrl) ?>
                                                            </div>
                                                        <?php else: ?>
                                                            <p style="color: #888;">No file uploaded</p>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>

                                                <tr>
                                                    <td>
                                                        <strong>Photograph</strong><br>

                                                        <?php if (!empty($docData['photograph'])):
                                                            $photographpr1 = decryptValue($docData['photograph']); ?>
                                                            <a href="<?= $photographpr1 ?>" target="_blank">
                                                                View uploaded file
                                                            </a>
                                                            <div id="photographpreview"
                                                                data-fileurl="<?= $photographpr1 ?>">
                                                                <?= renderFilePreview($photographpr1) ?>
                                                            </div>
                                                        <?php else: ?>
                                                            <p style="color: #888;">No file uploaded</p>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>

                                                <tr>
                                                    <td>
                                                        <strong>Signature</strong><br>

                                                        <?php if (!empty($docData['signatorysignfile'])):
                                                            $signatorysignfile = decryptValue($docData['signatorysignfile']); ?>
                                                            <a href="<?= $signatorysignfile ?>" target="_blank">
                                                                View uploaded file
                                                            </a>
                                                            <div id="signatorysignfilepreview"
                                                                data-fileurl="<?= $signatorysignfile ?>">
                                                                <?= renderFilePreview($signatorysignfile) ?>
                                                            </div>
                                                        <?php else: ?>
                                                            <p style="color: #888;">No file uploaded</p>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>
                                                <tr>
                                                    <td>
                                                        <strong>Address (Aadhaar Card/ Electricity Bill / Telephonic
                                                            Bill / Proof of gas connection / Water Bi/ Voter ID
                                                            Card)</strong><br>

                                                        <?php if (!empty($docData['addressfile'])):
                                                            $addressfilepr = decryptValue($docData['addressfile']); ?>
                                                            <a href="<?= $addressfilepr ?>" target="_blank">
                                                                View uploaded file
                                                            </a>
                                                            <div id="addressfilepreview"
                                                                data-fileurl="<?= $addressfilepr ?>">
                                                                <?= renderFilePreview($addressfilepr) ?>
                                                            </div>
                                                        <?php else: ?>
                                                            <p style="color: #888;">No file uploaded</p>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>
                                                <tr>
                                                    <td>
                                                        <strong>Cancelled Cheque (Authorised Signatory 1)</strong><br>

                                                        <?php if (!empty($docData['cancelledchequefile'])):
                                                            $cancelledchequefilepr = decryptValue($docData['cancelledchequefile']); ?>
                                                            <a href="<?= $cancelledchequefilepr ?>" target="_blank">
                                                                View uploaded file
                                                            </a>
                                                            <div id="cancelledchequefilepreview"
                                                                data-fileurl="<?= $cancelledchequefilepr ?>">
                                                                <?= renderFilePreview($cancelledchequefilepr) ?>
                                                            </div>
                                                        <?php else: ?>
                                                            <p style="color: #888;">No file uploaded</p>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>
                                                <!-- preview authorized 2 -->
                                                <tr style="<?= $isProprietorship ? 'display:none;' : '' ?>">
                                                    <td class="text-primary" style="margin-bottom: -10px;">Authorized
                                                        Director 2</td>
                                                </tr>

                                                <tr class="" style="<?= $isProprietorship ? 'display:none;' : '' ?>">
                                                    <td class="">
                                                        <strong>Aadhaar Card</strong><br>

                                                        <?php if (!empty($docData['aadhaaradnfile'])):
                                                            $aadhaaradnfilepr = decryptValue($docData['aadhaaradnfile']); ?>
                                                            <a href="<?= $aadhaaradnfilepr ?>" target="_blank">
                                                                View uploaded file
                                                            </a>
                                                            <div id="aadhaaradnfilepreview"
                                                                data-fileurl="<?= $aadhaaradnfilepr ?>">
                                                                <?= renderFilePreview($aadhaaradnfilepr) ?>
                                                            </div>
                                                        <?php else: ?>
                                                            <p style="color: #888;">No file uploaded</p>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>

                                                <tr style="<?= $isProprietorship ? 'display:none;' : '' ?>">
                                                    <td>
                                                        <strong>PAN Card</strong><br>

                                                        <?php if (!empty($docData['personalpanadnfile'])):
                                                            $personalpanadnfilepr = decryptValue($docData['personalpanadnfile']); ?>
                                                            <a href="<?= $personalpanadnfilepr ?>" target="_blank">
                                                                View uploaded file
                                                            </a>
                                                            <div id="personalpanadnfilepreview"
                                                                data-fileurl="<?= $personalpanadnfilepr ?>">
                                                                <?= renderFilePreview($personalpanadnfilepr) ?>
                                                            </div>
                                                        <?php else: ?>
                                                            <p style="color: #888;">No file uploaded</p>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>

                                                <tr style="<?= $isProprietorship ? 'display:none;' : '' ?>">
                                                    <td>
                                                        <strong>Photograph</strong><br>

                                                        <?php if (!empty($docData['signatoryphotoadnfile'])):
                                                            $signatoryphotoadnfilepr2 = decryptValue($docData['signatoryphotoadnfile']); ?>
                                                            <a href="<?= $signatoryphotoadnfilepr2 ?>" target="_blank">
                                                                View uploaded file
                                                            </a>
                                                            <div id="signatoryphotoadnfilepreview"
                                                                data-fileurl="<?= $signatoryphotoadnfilepr2 ?>">
                                                                <?= renderFilePreview($signatoryphotoadnfilepr2) ?>
                                                            </div>
                                                        <?php else: ?>
                                                            <p style="color: #888;">No file uploaded</p>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>

                                                <tr style="<?= $isProprietorship ? 'display:none;' : '' ?>">
                                                    <td>
                                                        <strong>Signature</strong><br>

                                                        <?php if (!empty($docData['signatorysignadnfile'])):
                                                            $signatorysignadnfilepr2 = decryptValue($docData['signatorysignadnfile']); ?>
                                                            <a href="<?= $signatorysignadnfilepr2 ?>" target="_blank">
                                                                View uploaded file
                                                            </a>
                                                            <div id="signatorysignadnfilepreview"
                                                                data-fileurl="<?= $signatorysignadnfilepr2 ?>">
                                                                <?= renderFilePreview($signatorysignadnfilepr2) ?>
                                                            </div>
                                                        <?php else: ?>
                                                            <p style="color: #888;">No file uploaded</p>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>
                                                <tr style="<?= $isProprietorship ? 'display:none;' : '' ?>">
                                                    <td>
                                                        <strong>Address (Aadhaar Card/ Electricity Bill / Telephonic
                                                            Bill / Proof of gas connection / Water Bi/ Voter ID
                                                            Card)</strong><br>

                                                        <?php if (!empty($docData['addressadnfile'])):
                                                            $addressadnfilepr = decryptValue($docData['addressadnfile']); ?>
                                                            <a href="../<?= $addressadnfilepr ?>" target="_blank">
                                                                View uploaded file
                                                            </a>
                                                            <div id="addressadnfilepreview"
                                                                data-fileurl="<?= $addressadnfilepr ?>">
                                                                <?= renderFilePreview($addressadnfilepr) ?>
                                                            </div>
                                                        <?php else: ?>
                                                            <p style="color: #888;">No file uploaded</p>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>
                                                <tr style="<?= $isProprietorship ? 'display:none;' : '' ?>">
                                                    <td>
                                                        <strong>Cancelled Cheque (Authorised Signatory 2)</strong><br>

                                                        <?php if (!empty($docData['chequefileadn'])):
                                                            $cancelledchequefileadnpr = decryptValue($docData['chequefileadn']); ?>
                                                            <a href="<?= $cancelledchequefileadnpr ?>" target="_blank">
                                                                View uploaded file
                                                            </a>
                                                            <div id="cancelledchequefileadnpreview"
                                                                data-fileurl="<?= $cancelledchequefileadnpr ?>">
                                                                <?= renderFilePreview($cancelledchequefileadnpr) ?>
                                                            </div>
                                                        <?php else: ?>
                                                            <p style="color: #888;">No file uploaded</p>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>


                                                <tr style="<?= $isProprietorship ? 'display:none;' : '' ?>">
                                                    <td>
                                                        <strong>Certificate of Incorporation (COI) / Business
                                                            Registration Certificate</strong><br>

                                                        <?php if (!empty($docData['coifile'])):
                                                            $coifilepr = decryptValue($docData['coifile']); ?>
                                                            <a href="<?= $coifilepr ?>" target="_blank">
                                                                View uploaded file
                                                            </a>
                                                            <div id="coifilepreview" data-fileurl="<?= $coifilepr ?>">
                                                                <?= renderFilePreview($coifilepr) ?>
                                                            </div>
                                                        <?php else: ?>
                                                            <p style="color: #888;">No file uploaded</p>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>

                                                <tr style="<?= $isProprietorship ? 'display:none;' : '' ?>">
                                                    <td>
                                                        <strong>Memorandum of Association (MOA)</strong><br>

                                                        <?php if (!empty($docData['moafile'])):
                                                            $moafilepr = decryptValue($docData['moafile']); ?>
                                                            <a href="<?= $moafilepr ?>" target="_blank">
                                                                View uploaded file
                                                            </a>
                                                            <div id="moafilepreview" data-fileurl="<?= $moafilepr ?>">
                                                                <?= renderFilePreview($moafilepr) ?>
                                                            </div>
                                                        <?php else: ?>
                                                            <p style="color: #888;">No file uploaded</p>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>
                                                <tr style="<?= $isProprietorship ? 'display:none;' : '' ?>">
                                                    <td>
                                                        <strong>Articles of Association (AOA)</strong><br>

                                                        <?php if (!empty($docData['aoafile'])):
                                                            $aoafilepr = decryptValue($docData['aoafile']); ?>
                                                            <a href="<?= $aoafilepr ?>" target="_blank">
                                                                View uploaded file
                                                            </a>
                                                            <div id="moafilepreview" data-fileurl="<?= $aoafilepr ?>">
                                                                <?= renderFilePreview($aoafilepr) ?>
                                                            </div>
                                                        <?php else: ?>
                                                            <p style="color: #888;">No file uploaded</p>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>

                                                <tr style="<?= $isProprietorship ? 'display:none;' : '' ?>">
                                                    <td>
                                                        <strong>Board Resolution (BR) / Letter of Authorization for
                                                            Signatory</strong><br>

                                                        <?php if (!empty($docData['brfile'])):
                                                            $brfilepr = decryptValue($docData['brfile']); ?>
                                                            <a href="<?= $brfilepr ?>" target="_blank">
                                                                View uploaded file
                                                            </a>
                                                            <div id="brfilepreview" data-fileurl="<?= $brfilepr ?>">
                                                                <?= renderFilePreview($brfilepr) ?>
                                                            </div>
                                                        <?php else: ?>
                                                            <p style="color: #888;">No file uploaded</p>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>

                                                <tr>
                                                    <td>
                                                        <strong>UDYAM Registration Certificate (If
                                                            Available)</strong><br>

                                                        <?php if (!empty($docData['udyamfile'])):
                                                            $udyamfilepr = decryptValue($docData['udyamfile']); ?>
                                                            <a href="<?= $udyamfilepr ?>" target="_blank">
                                                                View uploaded file
                                                            </a>
                                                            <div id="udyamfilepreview" data-fileurl="<?= $udyamfilepr ?>">
                                                                <?= renderFilePreview($udyamfilepr) ?>
                                                            </div>
                                                        <?php else: ?>
                                                            <p style="color: #888;">No file uploaded</p>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>

                                                <tr>
                                                    <td>
                                                        <strong>GSTIN Certificate</strong><br>

                                                        <?php if (!empty($docData['gstinfile'])):
                                                            $gstinfilepr = decryptValue($docData['gstinfile']); ?>
                                                            <a href="<?= $gstinfilepr ?>" target="_blank">
                                                                View uploaded file
                                                            </a>
                                                            <div id="gstinfilepreview" data-fileurl="<?= $gstinfilepr ?>">
                                                                <?= renderFilePreview($gstinfilepr) ?>
                                                            </div>
                                                        <?php else: ?>
                                                            <p style="color: #888;">No file uploaded</p>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>

                                                <tr style="<?= $isProprietorship ? 'display:none;' : '' ?>">
                                                    <td>
                                                        <strong >List of Directors/Partners/Beneficial Ownership
                                                            (BO)</strong><br>

                                                        <?php if (!empty($docData['bofile'])):
                                                            $bofilepr = decryptValue($docData['bofile']); ?>
                                                            <a href="<?= $bofilepr ?>" target="_blank">
                                                                View uploaded file
                                                            </a>
                                                            <div id="bofilepreview" data-fileurl="<?= $bofilepr ?>">
                                                                <?= renderFilePreview($bofilepr) ?>
                                                            </div>
                                                        <?php else: ?>
                                                            <p style="color: #888;">No file uploaded</p>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>

                                                <tr>
                                                    <td>
                                                        <strong>Cancelled Cheque</strong><br>

                                                        <?php if (!empty($docData['cancelledchequefile'])):
                                                            $cancelledchequefilepr = decryptValue($docData['cancelledchequefile']); ?>
                                                            <a href="../<?= $cancelledchequefilepr ?>" target="_blank">
                                                                View uploaded file
                                                            </a>
                                                            <div id="cancelledchequefilepreview" data-fileurl="<?= $cancelledchequefilepr ?>
                                                            ">
                                                                <?= renderFilePreview($cancelledchequefilepr) ?>
                                                            </div>
                                                        <?php else: ?>
                                                            <p style="color: #888;">No file uploaded</p>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>


                                                <tr>
                                                    <td>
                                                        <strong>Rent Agreement / Lease Agreement / Property Tax Receipt
                                                            (Mandatory if there is a change in address of Principal
                                                            Place Of Business ) *</strong><br>

                                                        <?php if (!empty($docData['rentfile'])):
                                                            $rentfilepr = decryptValue($docData['rentfile']); ?>
                                                            <a href="<?= $rentfilepr ?>" target="_blank">
                                                                View uploaded file
                                                            </a>
                                                            <div id="rentfilepreview" data-fileurl="<?= $rentfilepr ?>">
                                                                <?= renderFilePreview($rentfilepr) ?>
                                                            </div>
                                                        <?php else: ?>
                                                            <p style="color: #888;">No file uploaded</p>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>

                                                <tr style="<?= $isProprietorship ? 'display:none;' : '' ?>">
                                                    <td>
                                                        <strong>Registered Trust Deed Document</strong><br>

                                                        <?php if (!empty($docData['trustdeedfile'])):
                                                            $trustdeedfilepr = decryptValue($docData['trustdeedfile']); ?>
                                                            <a href="<?= $trustdeedfilepr ?>" target="_blank">
                                                                View uploaded file
                                                            </a>
                                                            <div id="trustdeedfilepreview"
                                                                data-fileurl="<?= $trustdeedfilepr ?>">
                                                                <?= renderFilePreview($trustdeedfilepr) ?>
                                                            </div>
                                                        <?php else: ?>
                                                            <p style="color: #888;">No file uploaded</p>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>

                                                <tr>
                                                    <td>
                                                        <strong>ANNEXURE B Form with Signature and Stamp</strong><br>

                                                        <?php if (!empty($docData['annexurebfile'])):
                                                            $annexurebfilepr = decryptValue($docData['annexurebfile']); ?>
                                                            <a href="<?= $annexurebfilepr ?>" target="_blank">
                                                                View uploaded file
                                                            </a>
                                                            <div id="annexurebfilepreview"
                                                                data-fileurl="<?= $annexurebfilepr ?>">
                                                                <?= renderFilePreview($annexurebfilepr) ?>
                                                            </div>
                                                        <?php else: ?>
                                                            <p style="color: #888;">No file uploaded</p>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>

                                                <!-- ADDITIONAL (ON-REQUEST) DOCUMENTS — rendered like every other doc
                                                     so they appear in the page preview AND the downloaded KYC PDF.
                                                     Shown only when the merchant has actually uploaded them. -->
                                                <?php if (!empty($__extraDocs)): ?>
                                                <tr>
                                                    <td colspan="2" style="color:rgb(3, 106, 216);">Additional Documents (on request)</td>
                                                </tr>
                                                <?php foreach ($__extraDocs as $__d):
                                                    $__u = (string)$__d['file_url']; ?>
                                                <tr>
                                                    <td>
                                                        <strong><?= htmlspecialchars($__d['title']) ?></strong><br>
                                                        <?php if (!empty($__d['instructions'])): ?>
                                                        <span style="color:#888;font-size:13px;"><?= htmlspecialchars($__d['instructions']) ?></span><br>
                                                        <?php endif; ?>
                                                        <a href="<?= htmlspecialchars($__u) ?>" target="_blank">
                                                            View uploaded file
                                                        </a>
                                                        <div id="extradocpreview_<?= (int)$__d['id'] ?>" data-fileurl="<?= htmlspecialchars($__u) ?>">
                                                            <?= renderFilePreview($__u) ?>
                                                        </div>
                                                    </td>
                                                </tr>
                                                <?php endforeach; ?>
                                                <?php endif; ?>

                                            </table>
                                        </div>

                                        <!-- /////////////// -->
                                        <div class="d-flex justify-content-center align-items-center"
                                            style="flex-direction: column; color:white;">
                                            <p class="mb-2 mt-3"> File will be downloaded with your attached Documents *
                                            </p>
                                            <button type="button" id="downloadBtn"
                                                class="btn text-center btn-success mb-4"
                                                style="box-shadow: 0 0.5rem 1rem rgba(13, 253, 137, 0.62); border-radius:30px;"
                                                onclick="downloadKYC()"> <span id="btnText">Download KYC PDF</span>
                                                <span id="btnLoader"
                                                    class="spinner-border spinner-border-sm ms-2 d-none"></span></button>
                                        </div>
                                        <div>

                                        </div>


                                        <!--  -->
                                        <!-- declaration points -->
                                        <div class="row g-3 mt-4 blr p-4 m-auto"
                                            style="max-width: 780px; border-radius:10px">
                                            <div
                                                class="nav-item me-2 d-flex f-column justify-content-between align-items-center">
                                                <p class=" text-muted">
                                                    Merchant's application status.*
                                                </p>


                                            </div>

                                            <div class="status-card">

                                                <!-- APPLICATION -->
                                                <div class="status-block">
                                                    <div class="status-header">Application Status</div>

                                                    <div class="status-row">
                                                        <div>
                                                            <span class="label">Status</span>
                                                            <div
                                                                class="value badge status-<?= strtolower(str_replace(' ', '-', $appData['status'] ?? 'pending')) ?>">
                                                                <?= $appData['status'] ?? '—' ?>
                                                            </div>
                                                        </div>

                                                        <div>
                                                            <span class="label">Comment</span>
                                                            <div class="value">
                                                                <?= !empty($appData['coment']) ? htmlspecialchars($appData['coment']) : '—' ?>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>

                                                <!-- KYC -->
                                                <div class="status-block">
                                                    <div class="status-header">KYC Status</div>

                                                    <div class="status-row">
                                                        <div>
                                                            <span class="label">Status</span>
                                                            <div
                                                                class="value badge status-<?= strtolower(str_replace(' ', '-', $appData['kycverification'] ?? 'pending')) ?>">
                                                                <?= $appData['kycverification'] ?? '—' ?>
                                                            </div>
                                                        </div>

                                                        <div>
                                                            <span class="label">Comment</span>
                                                            <div class="value">
                                                                <?= !empty($appData['kyccomment']) ? htmlspecialchars($appData['kyccomment']) : '—' ?>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>

                                                <!-- DOCUMENT -->
                                                <div class="status-block">
                                                    <div class="status-header">Documents Status</div>

                                                    <div class="status-row">
                                                        <div>
                                                            <span class="label">Status</span>
                                                            <div
                                                                class="value badge status-<?= strtolower(str_replace(' ', '-', $appData['documentsverification'] ?? 'pending')) ?>">
                                                                <?= $appData['documentsverification'] ?? '—' ?>
                                                            </div>
                                                        </div>

                                                        <div>
                                                            <span class="label">Comment</span>
                                                            <div class="value">
                                                                <?= !empty($appData['documentscomment']) ? htmlspecialchars($appData['documentscomment']) : '—' ?>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>

                                                <!-- BANK -->
                                                <div class="status-block">
                                                    <div class="status-header">Bank Account Status</div>

                                                    <div class="status-row">
                                                        <div>
                                                            <span class="label">Status</span>
                                                            <div
                                                                class="value badge status-<?= strtolower(str_replace(' ', '-', $appData['bankverification'] ?? 'pending')) ?>">
                                                                <?= $appData['bankverification'] ?? '—' ?>
                                                            </div>
                                                        </div>

                                                        <div>
                                                            <span class="label">Comment</span>
                                                            <div class="value">
                                                                <?= !empty($appData['bankcomment']) ? htmlspecialchars($appData['bankcomment']) : '—' ?>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>

                                            </div>

                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </form>

        <!-- footer -->

        <footer class="border-top" style="background:#fafafc; padding:18px 10px; font-size:14px;">

            <div class="container-fluid d-flex flex-column flex-md-row 
                justify-content-between align-items-center">

                <!-- Left -->
                <div class="text-muted">
                    © 2026 <span class="fw-semibold text-dark">iMoneyPG</span>.
                    All rights reserved.
                </div>

                <!-- Right -->
                <div class="mt-2 mt-md-0">
                    <a href="imoney.in/privacy-policy" class="text-decoration-none text-muted me-3">Privacy Policy</a>
                    <a href="imoney.in/terms-conditions" class="text-decoration-none text-muted me-3">Terms &
                        Conditions</a>
                    <a href="imoney.in/contact-us" class="text-decoration-none text-muted">Support</a>
                </div>

            </div>

        </footer>

    </div>


    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="../assets/js/jquery.min.js"></script>

    <!-- app JS -->
    <script src="../assets/js/app.js"></script>


    <script src="../assets/js/bootstrap.bundle.min.js"></script>
    <script src="../assets/js/jquery.min.js"></script>
    <script src="../assets/plugins/simplebar/js/simplebar.min.js"></script>
    <script src="../assets/plugins/metismenu/js/metisMenu.min.js"></script>
    <script src="../assets/plugins/perfect-scrollbar/js/perfect-scrollbar.js"></script>
    <script src="../assets/plugins/bs-stepper/js/bs-stepper.min.js"></script>
    <!-- <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script> -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.4.120/pdf.min.js"></script>

    <!-- html2pdf for converting HTML to PDF -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>

    <!-- pdf-lib for merging PDFs/images -->
    <script src="https://unpkg.com/pdf-lib/dist/pdf-lib.min.js"></script>

    <script>
        function getFilePathOnly(fileUrl) {
            try {
                return new URL(fileUrl, window.location.href).pathname.toLowerCase();
            } catch (e) {
                return String(fileUrl || '').split('?')[0].toLowerCase();
            }
        }

        function toFileProxyUrl(fileUrl) {
            if (!fileUrl) return fileUrl;

            try {
                const parsed = new URL(fileUrl, window.location.href);

                if (parsed.origin === window.location.origin) {
                    return parsed.href;
                }

                if (parsed.protocol === 'https:') {
                    return "fetch_file.php?url=" + encodeURIComponent(parsed.href);
                }
            } catch (e) {}

            return fileUrl;
        }
    </script>

    <script src="../assets/js/bootstrap.bundle.min.js"></script>
    <!--plugins-->
    <script src="../assets/js/jquery.min.js"></script>
    <script src="../assets/plugins/simplebar/js/simplebar.min.js"></script>
    <script src="../assets/plugins/metismenu/js/metisMenu.min.js"></script>
    <script src="../assets/plugins/perfect-scrollbar/js/perfect-scrollbar.js"></script>
    <script src="../assets/plugins/vectormap/jquery-jvectormap-2.0.2.min.js"></script>
    <script src="../assets/plugins/vectormap/jquery-jvectormap-world-mill-en.js"></script>
    <script src="../assets/plugins/chartjs/js/chart.js"></script>
    <script src="../assets/js/index.js"></script>
    <!--app JS-->
    <script src="../assets/js/app.js"></script>
    <script>
        new PerfectScrollbar(".app-container")
    </script>


    <!-- select dropdowndown script -->
    <script>
        window.addEventListener("DOMContentLoaded", () => {
            const entity = "<?= $appData['entity'] ?? '' ?>";
            const select = document.getElementById('entity');
            if (select && entity) {
                select.value = entity;
                setPreviewValue(select, 'entityvalue');
            }
        });
    </script>

    <script>
        window.addEventListener("DOMContentLoaded", () => {
            const entity = "<?= $appData['accounttype'] ?? '' ?>";
            const select = document.getElementById('accounttype');
            if (select && entity) {
                select.value = entity;
                setPreviewValue(select, 'accounttypevalue');
            }
        });
    </script>


    <!-- preview files -->


    <!-- ///////////////////// -->


    <!--  -->

    <script>
        $(function() {
            $(".dark-mode").on("click", function() {

                if ($(".dark-mode-icon i").attr("class") == 'bx bx-sun') {
                    $(".dark-mode-icon i").attr("class", "bx bx-moon");
                    $("html").attr("class", "light-theme")
                } else {
                    $(".dark-mode-icon i").attr("class", "bx bx-sun");
                    $("html").attr("class", "dark-theme")
                }

            })

        });
    </script>

    <!-- image validation and pdf merger -->


    <!-- image validation and pdf merger -->

    <script>
        const uploadedFiles = {}; // Globally track files by 'name'

        function validateFile(input, msgId, previewId) {
            const file = input.files[0];
            const msg = document.getElementById(msgId);
            const preview = document.getElementById(previewId);
            const inputKey = input.name;

            msg.innerText = '';
            preview.innerHTML = '';

            const allowedTypes = ["application/pdf", "image/jpeg", "image/jpg", "image/png", "image/webp"];
            const maxSize = 2 * 1024 * 1024;

            if (!file || !allowedTypes.includes(file.type) || file.size > maxSize) {
                msg.innerText = "❌ Invalid or too large file.";
                msg.style.color = "red";
                input.value = '';
                return;
            }

            // ✅ Sanitize file name
            const sanitizedFileName = file.name.replace(/[^a-zA-Z0-9.\-_]/g, '_');
            const sanitizedFile = new File([file], sanitizedFileName, {
                type: file.type
            });
            uploadedFiles[inputKey] = sanitizedFile;

            msg.innerText = "✅ File is valid.";
            msg.style.color = "green";
            preview.innerHTML = `<strong>${sanitizedFileName}</strong><br>`;

            if (file.type === "application/pdf") {
                const iframe = document.createElement("iframe");
                iframe.src = URL.createObjectURL(sanitizedFile);
                iframe.style.width = "100%";
                iframe.style.height = "400px";
                iframe.style.border = "1px solid #ccc";
                preview.appendChild(iframe);
            } else if (file.type.startsWith("image/")) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    const img = document.createElement("img");
                    img.src = e.target.result;
                    img.style.maxWidth = "100%";
                    img.style.border = "1px solid #ccc";
                    img.style.marginTop = "10px";
                    preview.appendChild(img);
                };
                reader.readAsDataURL(file);
            }
        }

        // async function downloadKYC() {
        //     console.log("hellpo");
        //     const element = document.getElementById('kycPreview');
        //     const businessName = document.getElementById('businame')?.value.trim() || 'KYC';
        //     console.log(businessName);
        //     const cleanName = businessName.replace(/[^a-zA-Z0-9]/g, '_');

        //     const previewIds = [
        //         'aadhaarpreview', 'personalpanpreview', 'photographpreview',
        //         'addressfilepreview', 'coifilepreview', 'moafilepreview',
        //         'aoafilepreview', 'brfilepreview', 'udyamfilepreview',
        //         'gstinfilepreview', 'bofilepreview', 'rentfilepreview',
        //         'annexurebfilepreview', 'cancelledchequefile', 'cancelledchequefileadn',
        //         'aadhaaradnfilepreview', 'personalpanadnfilepreview',
        //         'signatoryphotoadnfilepreview', 'addressadnfilepreview',
        //         'signatorysignfilepreview', 'signatorysignadnfilepreview',
        //         'signphoto1', 'signphoto2', 'sign1', 'sign2'
        //     ];

        //     // 🧼 Step 1: Remove preview images/iframes (but keep names/links)
        //     previewIds.forEach(id => {
        //         const el = document.getElementById(id);
        //         if (el) {
        //             [...el.children].forEach(child => {
        //                 if (child.tagName === "IFRAME" || child.tagName === "IMG") {
        //                     el.removeChild(child);
        //                 }
        //             });
        //         }
        //     });

        //     // 📄 Step 2: Generate PDF from HTML
        //     const htmlBlob = await html2pdf()
        //         .set({
        //             margin: 0.8,
        //             image: {
        //                 type: 'jpeg',
        //                 quality: 0.98
        //             },
        //             html2canvas: {
        //                 scale: 2
        //             },
        //             jsPDF: {
        //                 unit: 'mm',
        //                 format: 'a4',
        //                 orientation: 'portrait'
        //             }
        //         })
        //         .from(element)
        //         .outputPdf('blob');

        //     const htmlBytes = await htmlBlob.arrayBuffer();
        //     const finalPdf = await PDFLib.PDFDocument.create();
        //     const htmlDoc = await PDFLib.PDFDocument.load(htmlBytes);
        //     const pages = await finalPdf.copyPages(htmlDoc, htmlDoc.getPageIndices());
        //     pages.forEach(p => finalPdf.addPage(p));

        //     // ➕ Step 3: Add uploaded files
        //     for (const key in uploadedFiles) {
        //         const file = uploadedFiles[key];
        //         const bytes = await file.arrayBuffer();

        //         if (file.type === 'application/pdf') {
        //             // ✅ Merge PDFs
        //             const extDoc = await PDFLib.PDFDocument.load(bytes);
        //             const extPages = await finalPdf.copyPages(extDoc, extDoc.getPageIndices());
        //             extPages.forEach(p => finalPdf.addPage(p));

        //         } else if (file.type.startsWith('image/')) {
        //             // ✅ Embed images
        //             const imgBytes = new Uint8Array(bytes);
        //             const embedded = file.type.includes('png') ?
        //                 await finalPdf.embedPng(imgBytes) :
        //                 await finalPdf.embedJpg(imgBytes);

        //             const page = finalPdf.addPage();
        //             const pageWidth = page.getWidth();
        //             const pageHeight = page.getHeight();

        //             const margin = 100; // margin on both sides
        //             const availableWidth = pageWidth - 2 * margin;

        //             const originalWidth = embedded.width;
        //             const originalHeight = embedded.height;
        //             const aspectRatio = originalHeight / originalWidth;

        //             const targetWidth = availableWidth;
        //             const targetHeight = targetWidth * aspectRatio;

        //             page.drawImage(embedded, {
        //                 x: margin,
        //                 y: pageHeight - targetHeight - margin, // top margin
        //                 width: targetWidth,
        //                 height: targetHeight
        //             });

        //         } else {
        //             // ❌ Unsupported file type → Add a text page
        //             const page = finalPdf.addPage();
        //             const font = await finalPdf.embedFont(PDFLib.StandardFonts.Helvetica);
        //             page.drawText(`File "${file.name}" (${file.type}) could not be embedded.`, {
        //                 x: 50,
        //                 y: page.getHeight() - 100,
        //                 size: 12,
        //                 font: font
        //             });
        //         }
        //     }

        //     // 🔽 Step 4: Download
        //     const finalBytes = await finalPdf.save();
        //     const blob = new Blob([finalBytes], {
        //         type: 'application/pdf'
        //     });
        //     const url = URL.createObjectURL(blob);
        //     const link = document.createElement('a');
        //     link.href = url;
        //     link.download = `${cleanName}-KYC-Onboarding.pdf`;
        //     document.body.appendChild(link);
        //     link.click();
        //     document.body.removeChild(link);
        // }

        /* staff (admin-panel user) vs merchant — only staff get the audit page */
        window.IS_STAFF = <?php echo (!empty($_SESSION['user']) && is_array($_SESSION['user'])) ? 'true' : 'false'; ?>;

        /* Build the "Activity & Audit Log" section that gets stamped into the PDF
           (who downloaded / when / how many times + the full edit-audit trail). */
        function buildAuditSection(d) {
            const esc = s => String(s == null ? '' : s)
                .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
            const sec = document.createElement('div');
            sec.setAttribute('data-audit-section', '1');
            sec.style.cssText = 'page-break-before:always;margin-top:18px;font-family:Arial,Helvetica,sans-serif;color:#1f2937;';

            const dls = (d.download_history && d.download_history.length)
                ? d.download_history.map((r, i) =>
                    `<tr>
                       <td style="border:1px solid #e5e7eb;padding:6px 8px;">${i + 1}</td>
                       <td style="border:1px solid #e5e7eb;padding:6px 8px;">${esc(r.by)}</td>
                       <td style="border:1px solid #e5e7eb;padding:6px 8px;">${esc(r.when)}</td>
                       <td style="border:1px solid #e5e7eb;padding:6px 8px;">${esc(r.ip)}</td>
                     </tr>`).join('')
                : `<tr><td colspan="4" style="border:1px solid #e5e7eb;padding:8px;text-align:center;color:#6b7280;">No previous downloads recorded.</td></tr>`;

            const aus = (d.audit && d.audit.length)
                ? d.audit.map((r, i) =>
                    `<tr>
                       <td style="border:1px solid #e5e7eb;padding:6px 8px;">${i + 1}</td>
                       <td style="border:1px solid #e5e7eb;padding:6px 8px;white-space:nowrap;">${esc(r.when)}</td>
                       <td style="border:1px solid #e5e7eb;padding:6px 8px;">${esc(r.by)}</td>
                       <td style="border:1px solid #e5e7eb;padding:6px 8px;">${esc(r.action)}</td>
                       <td style="border:1px solid #e5e7eb;padding:6px 8px;word-break:break-word;">${esc(r.change)}</td>
                     </tr>`).join('')
                : `<tr><td colspan="5" style="border:1px solid #e5e7eb;padding:8px;text-align:center;color:#6b7280;">No activity recorded.</td></tr>`;

            /* ── Verification & status summary (live current values) ── */
            const ss = d.status_summary || {};
            let statusHtml = '';
            if (ss.has) {
                const badge = (val) => {
                    const v = String(val == null ? '' : val).trim();
                    if (v === '') return '<span style="color:#94a3b8;">—</span>';
                    const low = v.toLowerCase();
                    let bg = '#fef3c7', fg = '#92400e';
                    if (/verified|approved|passed|completed|^ok$|filed|^yes$/.test(low)) { bg = '#dcfce7'; fg = '#166534'; }
                    else if (/reject|cancel|issue|fail|^no$/.test(low)) { bg = '#fee2e2'; fg = '#991b1b'; }
                    return `<span style="display:inline-block;padding:2px 10px;border-radius:999px;font-size:11px;font-weight:700;background:${bg};color:${fg};">${esc(v)}</span>`;
                };
                const lockBadge = (val) => {
                    const low = String(val == null ? '' : val).toLowerCase();
                    if (low === 'yes') return `<span style="display:inline-block;padding:2px 9px;border-radius:999px;font-size:10.5px;font-weight:700;background:#e0e7ff;color:#3730a3;">Locked</span>`;
                    if (low === 'no')  return `<span style="display:inline-block;padding:2px 9px;border-radius:999px;font-size:10.5px;font-weight:700;background:#f1f5f9;color:#475569;">Unlocked</span>`;
                    return '<span style="color:#94a3b8;">—</span>';
                };
                const cell = (label, val, comment) =>
                    `<td style="width:25%;padding:6px 8px;vertical-align:top;border:1px solid #f1f5f9;">
                       <div style="font-size:9.5px;text-transform:uppercase;letter-spacing:.4px;color:#94a3b8;font-weight:700;margin-bottom:3px;">${esc(label)}</div>
                       <div>${badge(val)}</div>
                       ${comment && String(comment).trim() !== '' ? `<div style="font-size:10.5px;color:#64748b;margin-top:4px;">${esc(comment)}</div>` : ''}
                     </td>`;

                statusHtml +=
                    `<h4 style="font-size:13px;margin:10px 0 6px;color:#374151;">Verification &amp; Status Summary</h4>
                     <table style="width:100%;border-collapse:collapse;table-layout:fixed;margin-bottom:8px;"><tr>
                       ${cell('Application Status', ss.app_status, ss.app_comment)}
                       ${cell('KYC Verification', ss.kyc_status, ss.kyc_comment)}
                       ${cell('Documents Verification', ss.doc_status, ss.doc_comment)}
                       ${cell('Bank Verification', ss.bank_status, ss.bank_comment)}
                     </tr></table>
                     <table style="width:100%;border-collapse:collapse;table-layout:fixed;margin-bottom:10px;"><tr>
                       <td style="width:25%;padding:6px 8px;border:1px solid #f1f5f9;vertical-align:top;">
                         <div style="font-size:9.5px;text-transform:uppercase;color:#94a3b8;font-weight:700;margin-bottom:3px;">Signatory 1 KYC</div>
                         <div>${badge(ss.kyc1_status)} &nbsp; ${lockBadge(ss.kyc1_locked)}</div></td>
                       <td style="width:25%;padding:6px 8px;border:1px solid #f1f5f9;vertical-align:top;">
                         <div style="font-size:9.5px;text-transform:uppercase;color:#94a3b8;font-weight:700;margin-bottom:3px;">Signatory 2 KYC</div>
                         <div>${badge(ss.kyc2_status)} &nbsp; ${lockBadge(ss.kyc2_locked)}</div></td>
                       <td style="width:25%;padding:6px 8px;border:1px solid #f1f5f9;vertical-align:top;">
                         <div style="font-size:9.5px;text-transform:uppercase;color:#94a3b8;font-weight:700;margin-bottom:3px;">Merchant Flag</div>
                         <div>${ss.flag && String(ss.flag).trim() !== '' ? badge(ss.flag) : '<span style="color:#94a3b8;">—</span>'}</div></td>
                       <td style="width:25%;padding:6px 8px;border:1px solid #f1f5f9;vertical-align:top;">
                         <div style="font-size:9.5px;text-transform:uppercase;color:#94a3b8;font-weight:700;margin-bottom:3px;">Checker Status</div>
                         <div>${ss.checker_status && String(ss.checker_status).trim() !== '' ? badge(ss.checker_status) : '<span style="color:#94a3b8;">Not checked</span>'}</div></td>
                     </tr></table>`;

                /* maker decision — who verified/rejected + when, the decision comment, delay reason */
                const has = v => v && String(v).trim() !== '';
                if (has(ss.approved_by) || has(ss.approved_at) || has(ss.app_comment) || has(ss.delay_reason)) {
                    statusHtml +=
                        `<div style="border:1px solid #e5e7eb;border-radius:8px;padding:10px 12px;background:#f8fafc;margin-bottom:10px;">
                           <div style="font-size:11px;color:#475569;font-weight:700;text-transform:uppercase;letter-spacing:.4px;margin-bottom:5px;">Maker Decision</div>
                           ${(has(ss.approved_by) || has(ss.approved_at)) ? `<div style="font-size:11px;color:#475569;">${has(ss.approved_by) ? `<b>Decided by:</b> ${esc(ss.approved_by)}` : ''}${has(ss.approved_at) ? ` &nbsp; <b>On:</b> ${esc(ss.approved_at)}` : ''}</div>` : ''}
                           ${has(ss.app_comment) ? `<div style="font-size:12px;color:#0f172a;margin-top:5px;"><b>Decision comment:</b> ${esc(ss.app_comment)}</div>` : ''}
                           ${has(ss.delay_reason) ? `<div style="font-size:12px;color:#0f172a;margin-top:5px;"><b>Delay reason:</b> ${esc(ss.delay_reason)}</div>` : ''}
                         </div>`;
                }

                /* PG Push — who pushed the merchant to the payment gateway + result */
                if (has(ss.pushed_by) || has(ss.pushed_at) || has(ss.pg_status) || has(ss.pg_merchant_id) || has(ss.pg_on)) {
                    statusHtml +=
                        `<div style="border:1px solid #e5e7eb;border-radius:8px;padding:10px 12px;background:#f8fafc;margin-bottom:10px;">
                           <div style="font-size:11px;color:#475569;font-weight:700;text-transform:uppercase;letter-spacing:.4px;margin-bottom:5px;">Push to Payment Gateway</div>
                           <div style="font-size:11.5px;color:#334155;line-height:1.7;">
                             ${has(ss.pushed_by) ? `<b>Pushed by:</b> ${esc(ss.pushed_by)}` : ''}
                             ${has(ss.pushed_at) ? ` &nbsp; <b>On:</b> ${esc(ss.pushed_at)}` : ''}
                             ${has(ss.pg_status) ? `<br><b>PG status:</b> ${esc(ss.pg_status)}` : (has(ss.pg_on) ? `<br><b>On PG:</b> ${esc(ss.pg_on)}` : '')}
                             ${has(ss.pg_merchant_id) ? ` &nbsp; <b>PG merchant ID:</b> ${esc(ss.pg_merchant_id)}` : ''}
                           </div>
                         </div>`;
                }

                /* PEP screening — politically-exposed-person check for both signatories */
                const pepBlock = (p, title) => {
                    if (!p || !(has(p.flag) || has(p.risk) || has(p.alerts) || has(p.score) || has(p.at))) return '';
                    const fl = String(p.flag || '').toLowerCase();
                    const fb = fl === 'flagged'
                        ? `<span style="display:inline-block;padding:2px 10px;border-radius:999px;font-size:10.5px;font-weight:800;background:#fee2e2;color:#991b1b;">Flagged</span>`
                        : (has(p.flag) ? `<span style="display:inline-block;padding:2px 10px;border-radius:999px;font-size:10.5px;font-weight:800;background:#dcfce7;color:#166534;">${esc(p.flag)}</span>` : '<span style="color:#94a3b8;">—</span>');
                    return `<tr>
                       <td style="padding:7px 8px;border:1px solid #f1f5f9;font-size:11.5px;font-weight:600;color:#0f172a;">${title}</td>
                       <td style="padding:7px 8px;border:1px solid #f1f5f9;">${fb}</td>
                       <td style="padding:7px 8px;border:1px solid #f1f5f9;font-size:11.5px;">${has(p.risk) ? esc(p.risk) : '—'}</td>
                       <td style="padding:7px 8px;border:1px solid #f1f5f9;font-size:11.5px;">${has(p.alerts) ? esc(p.alerts) : '—'}</td>
                       <td style="padding:7px 8px;border:1px solid #f1f5f9;font-size:11.5px;">${has(p.score) ? esc(p.score) : '—'}</td>
                       <td style="padding:7px 8px;border:1px solid #f1f5f9;font-size:11px;color:#64748b;">${has(p.at) ? esc(p.at) : '—'}</td>
                     </tr>`;
                };
                const pepRows = pepBlock(ss.pep1, 'Signatory 1') + pepBlock(ss.pep2, 'Signatory 2');
                if (pepRows) {
                    statusHtml +=
                        `<h4 style="font-size:13px;margin:14px 0 6px;color:#374151;">PEP Screening (Politically Exposed Person)</h4>
                         <table style="width:100%;border-collapse:collapse;font-size:11px;table-layout:fixed;"><thead><tr style="background:#eef2ff;">
                           <th style="border:1px solid #e5e7eb;padding:6px 8px;text-align:left;width:18%;">Signatory</th>
                           <th style="border:1px solid #e5e7eb;padding:6px 8px;text-align:left;width:16%;">Flag</th>
                           <th style="border:1px solid #e5e7eb;padding:6px 8px;text-align:left;width:14%;">Risk</th>
                           <th style="border:1px solid #e5e7eb;padding:6px 8px;text-align:left;width:14%;">Alerts</th>
                           <th style="border:1px solid #e5e7eb;padding:6px 8px;text-align:left;width:12%;">Score</th>
                           <th style="border:1px solid #e5e7eb;padding:6px 8px;text-align:left;width:26%;">Checked at</th>
                         </tr></thead><tbody>${pepRows}</tbody></table>`;
                }

                /* Checker Review — same checklist the checker sees in the modal,
                   plus the flag decision, the checker comment, and who/when. */
                const ck = ss.checklist || {};
                const ckKeys = Object.keys(ck);
                const showChecker = ckKeys.length || has(ss.checker_status) || has(ss.checker_comment) || has(ss.checker_by);
                if (showChecker) {
                    const CK_ROWS = [
                        ['documents', 'Documents complete &amp; valid'],
                        ['email', 'Email verified'],
                        ['phone', 'Phone verified'],
                        ['pan', 'PAN / Business PAN'],
                        ['gst', 'GSTIN / GST status'],
                        ['bank', 'Bank account details'],
                        ['kyc', 'KYC (signatory)'],
                        ['name', 'Name match (PAN ↔ business)'],
                    ];
                    const ckBadge = (v) => {
                        v = String(v || '').toLowerCase();
                        if (v === 'ok')    return `<span style="display:inline-block;padding:3px 12px;border-radius:999px;font-size:11px;font-weight:800;background:#dcfce7;color:#166534;">OK</span>`;
                        if (v === 'issue') return `<span style="display:inline-block;padding:3px 12px;border-radius:999px;font-size:11px;font-weight:800;background:#fee2e2;color:#991b1b;">Issue</span>`;
                        if (v === 'na')    return `<span style="display:inline-block;padding:3px 12px;border-radius:999px;font-size:11px;font-weight:800;background:#eef2f7;color:#64748b;">N/A</span>`;
                        return `<span style="display:inline-block;padding:3px 12px;border-radius:999px;font-size:11px;font-weight:800;background:#eef2f7;color:#94a3b8;">—</span>`;
                    };
                    let ckRows = '';
                    if (ckKeys.length) {
                        ckRows = CK_ROWS.map(([k, label]) =>
                            `<tr>
                               <td style="padding:8px 4px;border-bottom:1px solid #f1f5f9;font-size:12.5px;font-weight:600;color:#0f172a;">${label}</td>
                               <td style="padding:8px 4px;border-bottom:1px solid #f1f5f9;text-align:right;">${ckBadge(ck[k])}</td>
                             </tr>`).join('');
                    }
                    /* flag decision row */
                    const fl = String(ss.flag || '').toLowerCase();
                    let flagRow = '';
                    if (fl === 'pass')         flagRow = `<span style="display:inline-block;padding:3px 12px;border-radius:999px;font-size:11px;font-weight:800;background:#dcfce7;color:#166534;">✓ PASS</span>`;
                    else if (fl === 'flagged') flagRow = `<span style="display:inline-block;padding:3px 12px;border-radius:999px;font-size:11px;font-weight:800;background:#fee2e2;color:#991b1b;">⚠ Flagged</span>`;

                    statusHtml +=
                        `<h4 style="font-size:13px;margin:14px 0 6px;color:#374151;">Checker Review</h4>
                         <div style="border:1px solid #e5e7eb;border-radius:10px;padding:6px 14px 12px;background:#fff;margin-bottom:10px;">
                           <table style="width:100%;border-collapse:collapse;">${ckRows}
                             ${flagRow ? `<tr><td style="padding:8px 4px;font-size:12.5px;font-weight:600;color:#0f172a;">Flag decision</td><td style="padding:8px 4px;text-align:right;">${flagRow}</td></tr>` : ''}
                           </table>
                           ${has(ss.checker_comment) ? `<div style="margin-top:10px;"><div style="font-size:11px;font-weight:800;color:#374151;margin-bottom:4px;">Checker comment</div><div style="border:1px solid #e5e7eb;border-radius:8px;background:#f8fafc;padding:9px 11px;font-size:12px;color:#0f172a;line-height:1.5;white-space:pre-wrap;">${esc(ss.checker_comment)}</div></div>` : ''}
                           ${(has(ss.checker_by) || has(ss.checker_at)) ? `<div style="font-size:11px;color:#64748b;margin-top:8px;">${has(ss.checker_by) ? `<b>Checked by:</b> ${esc(ss.checker_by)}` : ''}${has(ss.checker_at) ? ` &nbsp; <b>On:</b> ${esc(ss.checker_at)}` : ''}</div>` : ''}
                         </div>`;
                }
            }

            /* ── API fetch log — every /api/v1/application hit (request → response) ── */
            let apiHtml = '';
            if (d.api_hits && d.api_hits.length) {
                const rows = d.api_hits.map((h, i) => {
                    const ok = h.status_code && h.status_code < 400;
                    const sb = ok ? 'background:#dcfce7;color:#166534;' : 'background:#fee2e2;color:#991b1b;';
                    return `<tr>
                       <td style="border:1px solid #e5e7eb;padding:6px 8px;vertical-align:top;">${i + 1}</td>
                       <td style="border:1px solid #e5e7eb;padding:6px 8px;vertical-align:top;white-space:nowrap;">${esc(h.when)}</td>
                       <td style="border:1px solid #e5e7eb;padding:6px 8px;vertical-align:top;">${esc(h.ip)}</td>
                       <td style="border:1px solid #e5e7eb;padding:6px 8px;vertical-align:top;">${esc(h.req_app_id)}</td>
                       <td style="border:1px solid #e5e7eb;padding:6px 8px;vertical-align:top;"><span style="padding:2px 8px;border-radius:999px;font-size:10px;font-weight:700;${sb}">${esc(h.status_code)} ${esc(h.result)}</span>${h.message ? `<div style="font-size:10px;color:#64748b;margin-top:3px;">${esc(h.message)}</div>` : ''}</td>
                     </tr>
                     <tr><td colspan="5" style="border:1px solid #e5e7eb;padding:0;">
                       <div style="font-size:9.5px;color:#64748b;font-weight:700;text-transform:uppercase;letter-spacing:.4px;padding:5px 8px 2px;">Response returned</div>
                       <pre style="margin:0;padding:6px 10px 10px;font-family:'Courier New',monospace;font-size:9px;line-height:1.4;color:#0f172a;white-space:pre-wrap;word-break:break-word;max-height:none;">${esc(h.response)}</pre>
                     </td></tr>`;
                }).join('');
                apiHtml =
                    `<h4 style="font-size:13px;margin:18px 0 6px;color:#374151;">API Fetch Log &mdash; PG pulled this application ${d.api_hits.length} time(s)</h4>
                     <table style="width:100%;border-collapse:collapse;font-size:11px;table-layout:fixed;"><thead><tr style="background:#eef2ff;">
                       <th style="border:1px solid #e5e7eb;padding:6px 8px;text-align:left;width:5%;">#</th>
                       <th style="border:1px solid #e5e7eb;padding:6px 8px;text-align:left;width:22%;">When</th>
                       <th style="border:1px solid #e5e7eb;padding:6px 8px;text-align:left;width:22%;">From (IP)</th>
                       <th style="border:1px solid #e5e7eb;padding:6px 8px;text-align:left;width:25%;">Requested ID</th>
                       <th style="border:1px solid #e5e7eb;padding:6px 8px;text-align:left;width:26%;">Result</th>
                     </tr></thead><tbody>${rows}</tbody></table>`;
            }

            const auCount = (d.audit && d.audit.length) || 0;
            sec.innerHTML =
                `<h3 style="font-size:16px;margin:0 0 4px;color:#111827;border-bottom:2px solid #4f46e5;padding-bottom:6px;">Verification &amp; Activity Log</h3>
                 <p style="font-size:11px;color:#6b7280;margin:4px 0 14px;">Application <b>${esc(d.application_id)}</b> &nbsp;&middot;&nbsp; Generated by <b>${esc(d.generated_by)}</b> on ${esc(d.generated_at)}</p>
                 ${statusHtml}
                 <h4 style="font-size:13px;margin:10px 0 6px;color:#374151;">Download history &mdash; downloaded ${Number(d.download_count) || 0} time(s)</h4>
                 <table style="width:100%;border-collapse:collapse;font-size:11px;">
                   <thead><tr style="background:#eef2ff;">
                     <th style="border:1px solid #e5e7eb;padding:6px 8px;text-align:left;">#</th>
                     <th style="border:1px solid #e5e7eb;padding:6px 8px;text-align:left;">Downloaded by</th>
                     <th style="border:1px solid #e5e7eb;padding:6px 8px;text-align:left;">When</th>
                     <th style="border:1px solid #e5e7eb;padding:6px 8px;text-align:left;">IP address</th>
                   </tr></thead><tbody>${dls}</tbody>
                 </table>
                 <h4 style="font-size:13px;margin:18px 0 6px;color:#374151;">Activity trail (${auCount} ${auCount === 1 ? 'entry' : 'entries'})</h4>
                 <table style="width:100%;border-collapse:collapse;font-size:11px;table-layout:fixed;">
                   <thead><tr style="background:#eef2ff;">
                     <th style="border:1px solid #e5e7eb;padding:6px 8px;text-align:left;width:5%;">#</th>
                     <th style="border:1px solid #e5e7eb;padding:6px 8px;text-align:left;width:20%;">When</th>
                     <th style="border:1px solid #e5e7eb;padding:6px 8px;text-align:left;width:24%;">By</th>
                     <th style="border:1px solid #e5e7eb;padding:6px 8px;text-align:left;width:21%;">Action</th>
                     <th style="border:1px solid #e5e7eb;padding:6px 8px;text-align:left;width:30%;">Change</th>
                   </tr></thead><tbody>${aus}</tbody>
                 </table>
                 ${apiHtml}`;
            return sec;
        }

        /* Build a clean, print-friendly "GST Information" section for the PDF. */
        function buildGstSection(d) {
            const esc = s => String(s == null ? '' : s)
                .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
            const sec = document.createElement('div');
            sec.setAttribute('data-gst-section', '1');
            sec.style.cssText = 'page-break-before:always;margin-top:18px;font-family:Arial,Helvetica,sans-serif;color:#1f2937;';
            const st = d.stats || {};

            const pillBg = d.status_active ? 'background:#dcfce7;color:#166534;' : 'background:#fee2e2;color:#991b1b;';
            let html =
                `<h3 style="font-size:16px;margin:0 0 4px;color:#111827;border-bottom:2px solid #1d4ed8;padding-bottom:6px;">GST Information</h3>
                 <div style="background:#1d4ed8;color:#fff;border-radius:10px;padding:14px 16px;margin:10px 0 14px;">
                   <div style="font-size:18px;font-weight:800;">${esc(d.company)}</div>
                   ${d.gstin ? `<div style="font-size:12px;font-weight:600;letter-spacing:.5px;margin-top:3px;">${esc(d.gstin)}</div>` : ''}
                   <div style="margin-top:8px;font-size:11.5px;">
                     <span style="display:inline-block;padding:3px 12px;border-radius:999px;font-size:11px;font-weight:700;${pillBg}">${esc(d.gst_status)}</span>
                     ${d.category ? ` &nbsp; <b>Nature:</b> ${esc(d.category)}` : ''}
                     ${d.reg_date ? ` &nbsp; <b>Registered:</b> ${esc(d.reg_date)}` : ''}
                     ${d.latest_filed ? ` &nbsp; <b>Last filed:</b> ${esc(d.latest_filed)}` : ''}
                     ${d.cancel_date ? ` &nbsp; <b>Cancelled:</b> ${esc(d.cancel_date)}` : ''}
                   </div>
                 </div>`;

            const card = (n, l, bg, fg) =>
                `<td style="width:25%;padding:4px;"><div style="border:1px solid #e5e7eb;border-radius:10px;padding:10px 12px;background:${bg};">
                   <div style="font-size:20px;font-weight:800;color:${fg};line-height:1;">${esc(n)}</div>
                   <div style="font-size:10px;color:#64748b;font-weight:700;text-transform:uppercase;letter-spacing:.4px;margin-top:4px;">${esc(l)}</div></div></td>`;
            html +=
                `<table style="width:100%;border-collapse:collapse;margin-bottom:14px;"><tr>
                   ${card(st.total || 0, 'Total Returns', '#eff4ff', '#1d4ed8')}
                   ${card(st.filed || 0, 'Filed', '#dcfce7', '#16a34a')}
                   ${card(st.not_filed || 0, 'Not Filed', '#fee2e2', '#dc2626')}
                   ${card((st.compliance || 0) + '%', 'Compliance · 3B ' + (st.g3b_compliance || 0) + '%', '#fef3c7', '#d97706')}
                 </tr></table>`;

            if (d.profile && d.profile.length) {
                const cells = d.profile.map(p => {
                    const v = (p[1] == null || String(p[1]).trim() === '') ? '—' : p[1];
                    return `<td style="width:33%;padding:6px 8px;vertical-align:top;border:1px solid #f1f5f9;">
                              <div style="font-size:9.5px;text-transform:uppercase;letter-spacing:.4px;color:#94a3b8;font-weight:700;">${esc(p[0])}</div>
                              <div style="font-size:12px;font-weight:600;color:#0f172a;word-break:break-word;">${esc(v)}</div></td>`;
                });
                let rows = '';
                for (let i = 0; i < cells.length; i += 3) rows += '<tr>' + cells.slice(i, i + 3).join('') + '</tr>';
                html += `<h4 style="font-size:13px;margin:6px 0;color:#374151;">GST Profile</h4>
                         <table style="width:100%;border-collapse:collapse;table-layout:fixed;">${rows}</table>`;
            }

            if (d.principal_addr) {
                html += `<div style="margin:12px 0;"><div style="font-size:9.5px;text-transform:uppercase;letter-spacing:.4px;color:#94a3b8;font-weight:700;">Principal Place of Business</div>
                         <div style="font-size:12px;color:#334155;">${esc(d.principal_addr)}</div></div>`;
            }

            if (d.filing_freq && d.filing_freq.length) {
                const chips = d.filing_freq.map(f =>
                    `<span style="display:inline-block;padding:4px 11px;border-radius:999px;font-size:11px;font-weight:700;background:#eff4ff;color:#1d4ed8;margin:2px 4px 2px 0;">${esc(f.quarter)} · ${esc(f.label)}</span>`).join('');
                html += `<div style="margin:12px 0;"><div style="font-size:9.5px;text-transform:uppercase;letter-spacing:.4px;color:#94a3b8;font-weight:700;margin-bottom:5px;">GSTR-1 / 3B Filing Frequency</div>${chips}</div>`;
            }

            if ((d.ctj && d.ctj !== '') || (d.stj && d.stj !== '')) {
                html += `<table style="width:100%;border-collapse:collapse;margin:8px 0;"><tr>
                    <td style="width:50%;padding:4px 8px;vertical-align:top;"><div style="font-size:9.5px;text-transform:uppercase;color:#94a3b8;font-weight:700;">Centre Jurisdiction</div><div style="font-size:11.5px;color:#334155;">${esc(d.ctj || '—')}</div></td>
                    <td style="width:50%;padding:4px 8px;vertical-align:top;"><div style="font-size:9.5px;text-transform:uppercase;color:#94a3b8;font-weight:700;">State Jurisdiction</div><div style="font-size:11.5px;color:#334155;">${esc(d.stj || '—')}</div></td>
                  </tr></table>`;
            }

            if (d.additional && d.additional.length) {
                const ar = d.additional.map((a, i) =>
                    `<tr><td style="border:1px solid #e5e7eb;padding:5px 8px;">${i + 1}</td>
                         <td style="border:1px solid #e5e7eb;padding:5px 8px;">${esc(a.loc)}</td>
                         <td style="border:1px solid #e5e7eb;padding:5px 8px;">${esc(a.dst)}</td>
                         <td style="border:1px solid #e5e7eb;padding:5px 8px;">${esc(a.pncd)}</td></tr>`).join('');
                const addTot = Number(d.additional_total) || d.additional.length;
                html += `<h4 style="font-size:13px;margin:14px 0 6px;color:#374151;">Additional Places of Business (${addTot}${addTot > d.additional.length ? ' — showing first ' + d.additional.length : ''})</h4>
                         <table style="width:100%;border-collapse:collapse;font-size:11px;"><thead><tr style="background:#eef2ff;">
                           <th style="border:1px solid #e5e7eb;padding:5px 8px;text-align:left;">#</th>
                           <th style="border:1px solid #e5e7eb;padding:5px 8px;text-align:left;">Location</th>
                           <th style="border:1px solid #e5e7eb;padding:5px 8px;text-align:left;">District</th>
                           <th style="border:1px solid #e5e7eb;padding:5px 8px;text-align:left;">Pincode</th>
                         </tr></thead><tbody>${ar}</tbody></table>`;
            }

            const years = d.filings ? Object.keys(d.filings) : [];
            if (years.length) {
                let body = '';
                years.forEach(y => {
                    body += `<tr><td colspan="5" style="background:#eef4ff;color:#1d4ed8;font-weight:800;border:1px solid #e5e7eb;padding:5px 8px;">${esc(y)}</td></tr>`;
                    d.filings[y].forEach(r => {
                        const sc = r.is_filed ? 'background:#dcfce7;color:#166534;' : 'background:#fee2e2;color:#991b1b;';
                        body += `<tr>
                           <td style="border:1px solid #e5e7eb;padding:5px 8px;">${esc(r.period)}</td>
                           <td style="border:1px solid #e5e7eb;padding:5px 8px;">${esc(r.type)}</td>
                           <td style="border:1px solid #e5e7eb;padding:5px 8px;">${esc(r.filed)}</td>
                           <td style="border:1px solid #e5e7eb;padding:5px 8px;word-break:break-word;">${esc(r.arn)}</td>
                           <td style="border:1px solid #e5e7eb;padding:5px 8px;"><span style="padding:2px 8px;border-radius:999px;font-size:10px;font-weight:700;${sc}">${esc(r.status)}</span></td>
                         </tr>`;
                    });
                });
                html += `<h4 style="font-size:13px;margin:14px 0 6px;color:#374151;">GST Return Filings</h4>
                         <table style="width:100%;border-collapse:collapse;font-size:11px;table-layout:fixed;"><thead><tr style="background:#eef2ff;">
                           <th style="border:1px solid #e5e7eb;padding:5px 8px;text-align:left;width:16%;">Period</th>
                           <th style="border:1px solid #e5e7eb;padding:5px 8px;text-align:left;width:14%;">Type</th>
                           <th style="border:1px solid #e5e7eb;padding:5px 8px;text-align:left;width:18%;">Filed Date</th>
                           <th style="border:1px solid #e5e7eb;padding:5px 8px;text-align:left;width:34%;">ARN</th>
                           <th style="border:1px solid #e5e7eb;padding:5px 8px;text-align:left;width:18%;">Status</th>
                         </tr></thead><tbody>${body}</tbody></table>`;
            }

            sec.innerHTML = html;
            return sec;
        }

        /* Build the full "Video KYC Report" section (only when a VKYC session
           exists) — mirrors what the side panel shows: outcome, who/when,
           duration, face match, location, OCR, checklist and attempt history. */
        function buildVkycSection(vk) {
            const esc = s => String(s == null ? '' : s)
                .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
            const has = v => v != null && String(v).trim() !== '';
            const sec = document.createElement('div');
            sec.setAttribute('data-vkyc-section', '1');
            sec.style.cssText = 'page-break-before:always;margin-top:18px;font-family:Arial,Helvetica,sans-serif;color:#1f2937;';

            const fmtDt = (s) => { if (!has(s)) return ''; const d = new Date(String(s).replace(' ', 'T')); return isNaN(d) ? String(s) : d.toLocaleString('en-GB', { day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' }); };
            const dur = (sec2) => { sec2 = parseInt(sec2 || 0, 10); if (!sec2) return ''; const m = Math.floor(sec2 / 60), s = sec2 % 60; return (m ? m + 'm ' : '') + s + 's'; };
            const dec = String(vk.decision || '').toLowerCase();
            const outcome = dec === 'approve' ? 'Verified' : (dec === 'reject' ? 'Rejected' : (vk.status || '—'));
            const oBg = dec === 'approve' ? 'background:#dcfce7;color:#166534;' : (dec === 'reject' ? 'background:#fee2e2;color:#991b1b;' : 'background:#fef3c7;color:#92400e;');

            const cell = (label, val) =>
                `<td style="width:33%;padding:6px 8px;vertical-align:top;border:1px solid #f1f5f9;">
                   <div style="font-size:9.5px;text-transform:uppercase;letter-spacing:.4px;color:#94a3b8;font-weight:700;margin-bottom:2px;">${esc(label)}</div>
                   <div style="font-size:12px;font-weight:600;color:#0f172a;word-break:break-word;">${has(val) ? esc(val) : '—'}</div>
                 </td>`;

            let html =
                `<h3 style="font-size:16px;margin:0 0 4px;color:#111827;border-bottom:2px solid #7c3aed;padding-bottom:6px;">Video KYC Report</h3>
                 <div style="margin:8px 0 12px;"><span style="display:inline-block;padding:4px 14px;border-radius:999px;font-size:12px;font-weight:800;${oBg}">${esc(outcome)}</span></div>
                 <table style="width:100%;border-collapse:collapse;table-layout:fixed;margin-bottom:8px;"><tr>
                   ${cell('Call Status', vk.status)}
                   ${cell('Decided By', vk.decided_by)}
                   ${cell('Started By', vk.started_by)}
                 </tr><tr>
                   ${cell('Started At', fmtDt(vk.created_at))}
                   ${cell('Accepted At', fmtDt(vk.accepted_at))}
                   ${cell('Ended At', fmtDt(vk.ended_at))}
                 </tr><tr>
                   ${cell('Duration', dur(vk.duration_sec))}
                   ${cell('Attempts', vk.history_count)}
                   ${cell('Chat Messages', vk.chat_count)}
                 </tr></table>`;

            if (has(vk.note)) {
                html += `<div style="border:1px solid #e5e7eb;border-radius:8px;background:#f8fafc;padding:9px 12px;margin-bottom:10px;font-size:12px;color:#0f172a;"><b>Agent note:</b> ${esc(vk.note)}</div>`;
            }

            /* face match + location */
            const f = vk.face || {};
            const m = vk.mloc || {};
            if (has(f.score) || has(f.sig) || has(m.addr) || has(m.lat)) {
                html += `<table style="width:100%;border-collapse:collapse;table-layout:fixed;margin-bottom:8px;"><tr>
                   ${cell('Face Match Signatory', f.sig)}
                   ${cell('Face Match Score', has(f.score) ? (f.score + '%') : '')}
                   ${cell('Face Checked At', fmtDt(f.at))}
                 </tr><tr>
                   ${cell('Merchant Location', m.addr)}
                   ${cell('Coordinates', (has(m.lat) ? (m.lat + ', ' + m.lng) : ''))}
                   ${cell('Location Captured', fmtDt(m.at))}
                 </tr></table>`;
            }

            /* VKYC checklist */
            const cl = vk.checklist;
            if (cl && typeof cl === 'object' && Object.keys(cl).length) {
                const rows = Object.keys(cl).map(k => {
                    const v = cl[k];
                    const txt = (v && typeof v === 'object') ? JSON.stringify(v) : String(v);
                    return `<tr><td style="border:1px solid #f1f5f9;padding:6px 8px;font-size:11.5px;color:#374151;">${esc(k)}</td><td style="border:1px solid #f1f5f9;padding:6px 8px;font-size:11.5px;color:#0f172a;">${esc(txt)}</td></tr>`;
                }).join('');
                html += `<h4 style="font-size:13px;margin:10px 0 6px;color:#374151;">VKYC Checklist</h4>
                         <table style="width:100%;border-collapse:collapse;">${rows}</table>`;
            }

            /* OCR data */
            const ocr = vk.ocr;
            if (ocr && typeof ocr === 'object' && Object.keys(ocr).length) {
                const rows = Object.keys(ocr).map(k => `<tr><td style="border:1px solid #f1f5f9;padding:6px 8px;font-size:11.5px;color:#374151;">${esc(k)}</td><td style="border:1px solid #f1f5f9;padding:6px 8px;font-size:11.5px;color:#0f172a;word-break:break-word;">${esc((ocr[k] && typeof ocr[k] === 'object') ? JSON.stringify(ocr[k]) : ocr[k])}</td></tr>`).join('');
                html += `<h4 style="font-size:13px;margin:10px 0 6px;color:#374151;">Document OCR</h4>
                         <table style="width:100%;border-collapse:collapse;table-layout:fixed;">${rows}</table>`;
            }

            /* attempt history */
            if (Array.isArray(vk.history) && vk.history.length) {
                const rows = vk.history.map((h, i) => {
                    const k = String(h.kyc || '').toLowerCase();
                    const kb = k === 'verified' ? 'background:#dcfce7;color:#166534;' : (k === 'rejected' ? 'background:#fee2e2;color:#991b1b;' : 'background:#eef2f7;color:#64748b;');
                    return `<tr>
                       <td style="border:1px solid #e5e7eb;padding:5px 8px;">${i + 1}</td>
                       <td style="border:1px solid #e5e7eb;padding:5px 8px;">${esc(h.status)}</td>
                       <td style="border:1px solid #e5e7eb;padding:5px 8px;"><span style="padding:2px 8px;border-radius:999px;font-size:10px;font-weight:700;${kb}">${esc(h.kyc || '—')}</span></td>
                       <td style="border:1px solid #e5e7eb;padding:5px 8px;">${esc(h.by)}</td>
                       <td style="border:1px solid #e5e7eb;padding:5px 8px;">${esc(fmtDt(h.started_at))}</td>
                       <td style="border:1px solid #e5e7eb;padding:5px 8px;">${esc(fmtDt(h.decided_at))}</td>
                     </tr>`;
                }).join('');
                html += `<h4 style="font-size:13px;margin:12px 0 6px;color:#374151;">VKYC Attempts (${vk.history.length})</h4>
                         <table style="width:100%;border-collapse:collapse;font-size:11px;table-layout:fixed;"><thead><tr style="background:#f3e8ff;">
                           <th style="border:1px solid #e5e7eb;padding:5px 8px;text-align:left;width:5%;">#</th>
                           <th style="border:1px solid #e5e7eb;padding:5px 8px;text-align:left;width:17%;">Call status</th>
                           <th style="border:1px solid #e5e7eb;padding:5px 8px;text-align:left;width:16%;">Outcome</th>
                           <th style="border:1px solid #e5e7eb;padding:5px 8px;text-align:left;width:24%;">By</th>
                           <th style="border:1px solid #e5e7eb;padding:5px 8px;text-align:left;width:19%;">Started</th>
                           <th style="border:1px solid #e5e7eb;padding:5px 8px;text-align:left;width:19%;">Decided</th>
                         </tr></thead><tbody>${rows}</tbody></table>`;
            }

            html += `<p style="font-size:10.5px;color:#94a3b8;margin-top:10px;">VKYC capture images follow on the next page(s).</p>`;
            sec.innerHTML = html;
            return sec;
        }

        async function downloadKYC(mode = 'download') {
            console.log("🚀 Download started");

            function startDownloadLoading() {

                let btn = document.getElementById("downloadBtn")
                let text = document.getElementById("btnText")
                let loader = document.getElementById("btnLoader")

                btn.disabled = true
                text.innerText = "Generating PDF..."
                loader.classList.remove("d-none")

            }

            function stopDownloadLoading() {

                let btn = document.getElementById("downloadBtn")
                let text = document.getElementById("btnText")
                let loader = document.getElementById("btnLoader")

                btn.disabled = false
                text.innerText = "Download KYC PDF"
                loader.classList.add("d-none")

            }

            startDownloadLoading();

            try {
                if (typeof html2pdf !== 'function') {
                    throw new Error('html2pdf library not loaded');
                }
                if (!window.PDFLib?.PDFDocument) {
                    throw new Error('pdf-lib library not loaded');
                }

                const element = document.getElementById('kycPreview');
                if (!element) {
                    throw new Error('KYC preview element not found');
                }

                const applicationid = document.getElementById('applicationid')?.value.trim();
                const businessNameInput = document.getElementById('businame')?.value.trim();
                const fullNameInput = document.getElementById('fullname')?.textContent?.trim();

                // priority: business → fullname → default
                const businessName = businessNameInput || fullNameInput || 'KYC';

                const cleanName = businessName.replace(/[^a-zA-Z0-9]/g, '_');

                // 👇 PHP se aa raha
                const fileData = window.fileData || <?php echo json_encode($fileData); ?>;

                // ================================
                // 📝 STEP 0: gather the EXTRA report pages (staff manual download only).
                //   These (GST details, verification/activity log, VKYC captures) are
                //   NOT injected into the main form — they are appended at the VERY END,
                //   after all the attached documents (cheque, COI, …).
                // ================================
                let auditNode = null, gstNode = null, vkycCaps = [], vkycNode = null;
                window.__kycDownloadLogged = false;
                if (mode === 'download' && window.IS_STAFF === true && applicationid) {
                    try {
                        await fetch('../ajax/log_kyc_download.php', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                            body: 'application_id=' + encodeURIComponent(applicationid) +
                                  '&file=' + encodeURIComponent(cleanName + '-KYC-Onboarding.pdf')
                        });
                        window.__kycDownloadLogged = true;

                        const body = 'application_id=' + encodeURIComponent(applicationid);
                        const post = { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body };
                        const [gstRes, auditRes, vkRes] = await Promise.allSettled([
                            fetch('../ajax/get_gst_for_pdf.php', post),
                            fetch('../ajax/get_application_audit.php', post),
                            fetch('../vkyc/report.php?application_id=' + encodeURIComponent(applicationid), { credentials: 'same-origin' })
                        ]);

                        if (gstRes.status === 'fulfilled') {
                            const gdata = await gstRes.value.json();
                            if (gdata && gdata.status === 'success' && gdata.has_data) gstNode = buildGstSection(gdata);
                        }
                        if (auditRes.status === 'fulfilled') {
                            const adata = await auditRes.value.json();
                            if (adata && adata.status === 'success') auditNode = buildAuditSection(adata);
                        }
                        if (vkRes.status === 'fulfilled') {
                            try {
                                const vk = await vkRes.value.json();
                                /* only when a VKYC session actually exists for this merchant */
                                if (vk && vk.ok && vk.has) {
                                    vkycNode = buildVkycSection(vk);
                                    if (Array.isArray(vk.captures)) vkycCaps = vk.captures
                                        .map(c => c.url ? ('../vkyc/' + c.url + (c.url.indexOf('?') >= 0 ? '&' : '?') + 'dl=1') : '')
                                        .filter(Boolean);
                                }
                            } catch (_) {}
                        }
                    } catch (e) {
                        console.warn('⚠️ extra report pages skipped:', e);
                    }
                }

                // ================================
                // 📄 STEP 1: HTML → PDF
                // ================================
                const htmlBlob = await html2pdf()
                    .set({
                        margin: [3, 4, 4, 4],
                        image: {
                            type: 'jpeg',
                            quality: 0.98
                        },
                        html2canvas: {
                            scale: 2,
                            useCORS: true,
                            allowTaint: true
                        },
                        jsPDF: {
                            unit: 'mm',
                            format: 'a4',
                            orientation: 'portrait'
                        }
                    })
                    .from(element)
                    .outputPdf('blob');

                const htmlBytes = await htmlBlob.arrayBuffer();

                /* extra pages already rendered into the PDF bytes — drop them from the DOM */
                if (gstNode && gstNode.parentNode) gstNode.parentNode.removeChild(gstNode);
                if (auditNode && auditNode.parentNode) auditNode.parentNode.removeChild(auditNode);

                const finalPdf = await PDFLib.PDFDocument.create();
                const htmlDoc = await PDFLib.PDFDocument.load(htmlBytes);

                const pages = await finalPdf.copyPages(htmlDoc, htmlDoc.getPageIndices());
                pages.forEach(p => finalPdf.addPage(p));

                // ================================
                // 🔥 STEP 2: ATTACH FILES (FIXED)
                // ================================
                for (const key in fileData) {
                    const fileUrl = fileData[key];
                    if (!fileUrl) continue;

                    try {
                        console.log("📥 Fetching:", key, fileUrl);

                        // ✅ PROXY USE (NO CORS ISSUE)
                        const proxyUrl = toFileProxyUrl(fileUrl);

                        const response = await fetch(proxyUrl, {
                            cache: 'no-store'
                        });

                        if (!response.ok) {
                            console.error("❌ Fetch failed:", key, response.status);
                            continue;
                        }

                        const fetchedBlob = await response.blob();
                        const bytes = await fetchedBlob.arrayBuffer();

                        // ✅ MIME FIX
                        let mimeType = fetchedBlob.type;
                        const pathOnly = getFilePathOnly(fileUrl);

                        // 🔥 FORCE FIX
                        if (!mimeType || mimeType === "application/octet-stream") {

                            if (pathOnly.endsWith('.pdf')) {
                                mimeType = "application/pdf";
                            } else if (pathOnly.endsWith('.png')) {
                                mimeType = "image/png";
                            } else {
                                mimeType = "image/jpeg"; // default
                            }
                        }

                        // console.log("📄 TYPE:", key, mimeType);

                        // ====================
                        // 📄 PDF FILE
                        // ====================
                        if (mimeType.includes("pdf")) {

                            const extDoc = await PDFLib.PDFDocument.load(bytes, {
                                ignoreEncryption: true
                            });
                            const extPages = await finalPdf.copyPages(extDoc, extDoc.getPageIndices());
                            extPages.forEach(p => finalPdf.addPage(p));

                        }

                        // ====================
                        // 🖼 IMAGE FILE
                        // ====================
                        else if (mimeType.startsWith("image/")) {

                            const imgBytes = new Uint8Array(bytes);

                            let embedded;
                            if (mimeType.includes("png")) {
                                embedded = await finalPdf.embedPng(imgBytes);
                            } else {
                                embedded = await finalPdf.embedJpg(imgBytes);
                            }

                            const page = finalPdf.addPage();
                            const {
                                width,
                                height
                            } = page.getSize();

                            const margin = 50;
                            const maxWidth = width - margin * 2;

                            const ratio = embedded.height / embedded.width;

                            const imgWidth = maxWidth;
                            const imgHeight = imgWidth * ratio;

                            page.drawImage(embedded, {
                                x: margin,
                                y: height - imgHeight - margin,
                                width: imgWidth,
                                height: imgHeight
                            });
                        }

                        // ====================
                        // ❌ UNKNOWN FILE
                        // ====================
                        else {
                            const page = finalPdf.addPage();
                            const font = await finalPdf.embedFont(PDFLib.StandardFonts.Helvetica);

                            page.drawText(`File "${key}" could not be embedded`, {
                                x: 50,
                                y: page.getHeight() - 100,
                                size: 12,
                                font
                            });
                        }

                    } catch (err) {
                        console.error("❌ Error:", key, err);
                    }
                }

                // ================================
                // 📑 helper — render ONE html node into its own page(s) and append
                // to finalPdf (used for the VKYC report, GST, and activity log).
                // ================================
                async function appendNodeAsPages(node, label) {
                    if (!node) return;
                    /* render reliably by appending INTO the visible #kycPreview (same
                       context the main form renders in) and converting just this node.
                       The main form pages are already captured, so this is harmless. */
                    node.style.pageBreakBefore = 'auto';
                    node.style.width = '100%';
                    node.style.background = '#ffffff';
                    element.appendChild(node);
                    try {
                        const blob = await html2pdf()
                            .set({ margin: [6, 6, 8, 6], image: { type: 'jpeg', quality: 0.96 }, html2canvas: { scale: 2, useCORS: true, allowTaint: true, backgroundColor: '#ffffff' }, jsPDF: { unit: 'mm', format: 'a4', orientation: 'portrait' } })
                            .from(node).outputPdf('blob');
                        const bytes = await blob.arrayBuffer();
                        const doc = await PDFLib.PDFDocument.load(bytes);
                        const pages = await finalPdf.copyPages(doc, doc.getPageIndices());
                        pages.forEach(p => finalPdf.addPage(p));
                    } catch (e) {
                        console.warn('⚠️ ' + (label || 'report') + ' page skipped:', e);
                    } finally {
                        if (node.parentNode) node.parentNode.removeChild(node);
                    }
                }

                // ================================
                // 📄 STEP 2.4: KYC REPORT PDFs (Digio, signatory 1 & 2) — before VKYC
                // ================================
                const kycReports = <?php echo json_encode($kycReports); ?> || [];
                for (let kr = 0; kr < kycReports.length; kr++) {
                    const rep = kycReports[kr];
                    if (!rep || !rep.url) continue;
                    try {
                        const rResp = await fetch(toFileProxyUrl(rep.url), { cache: 'no-store' });
                        if (!rResp.ok) continue;
                        const rBytes = await rResp.arrayBuffer();
                        /* title page */
                        const tp = finalPdf.addPage();
                        const tf = await finalPdf.embedFont(PDFLib.StandardFonts.HelveticaBold);
                        tp.drawText(rep.title, { x: 48, y: tp.getHeight() - 80, size: 16, font: tf });
                        tp.drawText('Digio KYC verification report', { x: 48, y: tp.getHeight() - 104, size: 11, font: await finalPdf.embedFont(PDFLib.StandardFonts.Helvetica) });
                        const rDoc = await PDFLib.PDFDocument.load(rBytes, { ignoreEncryption: true });
                        const rPgs = await finalPdf.copyPages(rDoc, rDoc.getPageIndices());
                        rPgs.forEach(p => finalPdf.addPage(p));
                    } catch (e) { console.warn('⚠️ KYC report attach skipped:', e); }
                }

                // 🎥 STEP 2.45: VKYC REPORT INFO (only if VKYC happened) — before captures
                await appendNodeAsPages(vkycNode, 'VKYC report');

                // ================================
                // 📸 STEP 2.5: VKYC CAPTURES — 6 images per page (2 cols × 3 rows)
                // ================================
                if (vkycCaps && vkycCaps.length) {
                    /* fetch + embed every capture first */
                    const embedded = [];
                    for (let ci = 0; ci < vkycCaps.length; ci++) {
                        try {
                            const cr = await fetch(vkycCaps[ci], { cache: 'no-store', credentials: 'same-origin' });
                            if (!cr.ok) continue;
                            const cb = await cr.blob();
                            const u8 = new Uint8Array(await cb.arrayBuffer());
                            const cmime = cb.type || 'image/jpeg';
                            let emb;
                            try { emb = cmime.includes('png') ? await finalPdf.embedPng(u8) : await finalPdf.embedJpg(u8); }
                            catch (_) { try { emb = await finalPdf.embedJpg(u8); } catch (__) { try { emb = await finalPdf.embedPng(u8); } catch (e3) { continue; } } }
                            embedded.push(emb);
                        } catch (e) { console.warn('capture embed skipped', e); }
                    }
                    if (embedded.length) {
                        const font = await finalPdf.embedFont(PDFLib.StandardFonts.HelveticaBold);
                        const COLS = 2, ROWS = 3, PER = COLS * ROWS;
                        for (let i = 0; i < embedded.length; i += PER) {
                            const page = finalPdf.addPage();
                            const { width, height } = page.getSize();
                            const mX = 36, mTop = 54, mBot = 30, gap = 14;
                            page.drawText('VKYC Captures', { x: mX, y: height - 34, size: 13, font });
                            const cellW = (width - mX * 2 - gap * (COLS - 1)) / COLS;
                            const cellH = (height - mTop - mBot - gap * (ROWS - 1)) / ROWS;
                            for (let j = 0; j < PER && (i + j) < embedded.length; j++) {
                                const emb = embedded[i + j];
                                const col = j % COLS, rowi = Math.floor(j / COLS);
                                const cx = mX + col * (cellW + gap);
                                const cyTop = height - mTop - rowi * (cellH + gap);
                                const ratio = emb.height / emb.width;
                                let iw = cellW, ih = iw * ratio;
                                if (ih > cellH) { ih = cellH; iw = ih / ratio; }
                                const ox = cx + (cellW - iw) / 2;
                                const oy = cyTop - ih - (cellH - ih) / 2;
                                page.drawImage(emb, { x: ox, y: oy, width: iw, height: ih });
                                page.drawText('#' + (i + j + 1), { x: cx, y: cyTop + 2, size: 8, font });
                            }
                        }
                    }
                }

                // ================================
                // 📊 STEP 2.6: GST + verification/activity log — at the very end
                //   (rendered separately so each canvas stays small & reliable)
                // ================================
                await appendNodeAsPages(gstNode, 'GST info');
                await appendNodeAsPages(auditNode, 'Activity log');

                // ================================
                // ⬇️ DOWNLOAD FINAL PDF
                // ================================
                const finalBytes = await finalPdf.save();
                const blob = new Blob([finalBytes], {
                    type: 'application/pdf'
                });
                const pdfName = `${cleanName}-KYC-Onboarding.pdf`;

                /* 🔥 UPLOAD MODE
                   'upload'     → admin pgonboard flow  → ajax_admin/upload_kyc_pdf.php
                   'upload_app' → merchant final-submit → ajax/save_app_pdf.php (app_url) */
                if (mode === 'upload' || mode === 'upload_app') {
                    try {
                        const fd = new FormData();
                        fd.append('pdf', blob, applicationid + '_application.pdf');
                        fd.append('application_id', applicationid);

                        const endpoint = (mode === 'upload_app')
                            ? '../ajax/save_app_pdf.php'
                            : '../ajax_admin/upload_kyc_pdf.php';

                        const res = await fetch(endpoint, {
                            method: 'POST',
                            body: fd
                        });
                        const data = await res.json();

                        if (window.parent && window.parent !== window) {
                            window.parent.postMessage({
                                type: 'kyc_pdf_uploaded',
                                status: data.status,
                                url: data.url || '',
                                message: data.message || ''
                            }, '*');
                        }

                        console.log("✅ UPLOADED:", data);
                        return data;

                    } catch (e) {
                        if (window.parent && window.parent !== window) {
                            window.parent.postMessage({
                                type: 'kyc_pdf_uploaded',
                                status: 'error',
                                message: 'Upload failed'
                            }, '*');
                        }
                        return;
                    }
                }

                /* 🔥 DOWNLOAD MODE (default — original behaviour) */
                const url = URL.createObjectURL(blob);
                const link = document.createElement('a');
                link.href = url;
                link.download = pdfName;

                document.body.appendChild(link);
                link.click();
                document.body.removeChild(link);
                URL.revokeObjectURL(url);

                /* 📝 log this manual KYC download (fire-and-forget).
                   Staff downloads were already logged in STEP 0 (to include the
                   current download in the embedded audit page) — skip the dupe. */
                try {
                    if (!window.__kycDownloadLogged) fetch('../ajax/log_kyc_download.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                        body: 'application_id=' + encodeURIComponent(applicationid || '') +
                              '&file=' + encodeURIComponent(pdfName)
                    });
                } catch (e) { /* ignore logging errors */ }

                console.log("✅ DONE");
            } catch (err) {
                console.error("❌ PDF generation failed:", err);
                alert("PDF generate nahi ho pa rahi hai. Console me error details check karein.");
            } finally {
                /* make sure the temporary GST / audit sections never linger in the DOM */
                document.querySelectorAll('[data-audit-section="1"],[data-gst-section="1"],[data-vkyc-section="1"]').forEach(n => n.remove());
                stopDownloadLoading();
            }
        }

        /* 🔥 AUTO-TRIGGER when loaded with ?auto_pdf_upload=1 (from pgonboard iframe) */
        window.addEventListener('load', () => {
            const p = new URLSearchParams(window.location.search);
            if (p.get('auto_pdf_upload') === '1') {
                setTimeout(() => downloadKYC('upload'), 1800);
            } else if (p.get('auto_pdf_upload') === '2') {
                /* merchant final-submit flow → save to app_url */
                setTimeout(() => downloadKYC('upload_app'), 1800);
            }
        });



        // ✅ Auto-trigger validateFile() on page load and bind blur
        window.addEventListener('DOMContentLoaded', () => {
            document.querySelectorAll('input[type="file"]').forEach(input => {
                const msgId = input.getAttribute('data-msg-id');
                const previewId = input.getAttribute('data-preview-id');

                // Run on page load if file is already selected (browser may retain)
                if (input.files.length > 0) {
                    validateFile(input, msgId, previewId);
                }

                // Also trigger on blur
                input.addEventListener('blur', function() {
                    validateFile(this, msgId, previewId);
                });
            });
        });
    </script>

    <!-- reflecting pdf on onload --> 

    <script>
        window.addEventListener('DOMContentLoaded', () => {
            const fileDivIds = [
                'aadhaarpreview', 'personalpanpreview', 'photographpreview',
                'addressfilepreview', 'coifilepreview', 'moafilepreview',
                'aoafilepreview', 'brfilepreview', 'udyamfilepreview',
                'gstinfilepreview', 'bofilepreview', 'rentfilepreview','trustdeedfile',
                'annexurebfilepreview', 'cancelledchequefile', 'chequefileadn', 'aadhaaradnfilepreview', 'personalpanadnfilepreview', 'signatoryphotoadnfilepreview', 'addressadnfilepreview', 'signatorysignfilepreview', 'signatorysignadnfilepreview', 'signphoto1', 'signphoto2', 'sign1', 'sign2'
            ];

            fileDivIds.forEach(id => {
                const container = document.getElementById(id);
                if (!container) return;

                const link = container.querySelector('a');
                if (!link) return;

                const fileUrl = link.href;
                const fileName = fileUrl.split('/').pop();
                const inputName = id.replace('preview', ''); // assume name is like 'aadhaarfile'

                fetch(fileUrl)
                    .then(response => response.blob())
                    .then(blob => {
                        const file = new File([blob], fileName, {
                            type: blob.type
                        });
                        uploadedFiles[inputName] = file;
                        console.log(`✅ File loaded: ${fileName} (${inputName})`);
                    })
                    .catch(err => {
                        console.warn(`❌ Could not fetch: ${fileUrl}`, err);
                    });
            });
        });
    </script>


    <!-- /////////////// -->

    <!-- reflecting value on onload function -->

    <script>
        window.addEventListener('DOMContentLoaded', () => {
            // 👉 1. For normal inputs (text/date/email etc.)
            document.querySelectorAll('input[name]:not([type="file"]), select[name], textarea[name]').forEach(el => {
                const name = el.name;
                const targetId = name + 'value';
                const target = document.getElementById(targetId);
                let value = el.value?.trim() || '—';

                // Format date as DD/MM/YYYY if applicable
                if (el.type === 'date' && value.includes('-')) {
                    const parts = value.split("-");
                    if (parts.length === 3) {
                        value = `${parts[2]}/${parts[1]}/${parts[0]}`;
                    }
                }

                if (target) target.textContent = value;
            });

            // 👉 2. For file inputs — we show just the filename in preview
            document.querySelectorAll('input[type="file"][name]').forEach(input => {
                const name = input.name; // e.g., 'aadhaarfile'
                const previewId = name + 'preview'; // e.g., 'aadhaarpreview'
                const preview = document.getElementById(previewId);

                consol.log("ds")

                // Extract filename if already filled (from server-rendered value)
                const fileName = input.defaultValue || input.getAttribute('value') || ''; // fallback
                if (preview && fileName) {
                    const base = fileName.split(/[\\/]/).pop(); // clean up path if present
                    preview.innerHTML = `<strong>${base}</strong>`;
                }
            });
        });
    </script>

    <script>
        window.addEventListener('DOMContentLoaded', () => {
            document.querySelectorAll('input[onblur]').forEach(el => {
                const attr = el.getAttribute('onblur');

                // Look for validatePAN(this, 'error-id', 'target-id')
                const match = attr.match(/validatePAN\(this,\s*'[^']+',\s*'([^']+)'\)/);
                if (match && match[1]) {
                    const targetId = match[1];
                    const target = document.getElementById(targetId);
                    const value = el.value?.trim() || '—';

                    if (target) target.textContent = value;
                }
            });
        });
    </script>

    <!-- Step 1: Pass PHP array to JavaScript -->
    <script>
        const uploadedFileData = <?= json_encode($appData ?? []); ?>; // From PHP e.g. ['aadhaarfile' => 'aadhaar.pdf']
    </script>

    <!-- Step 2: Show all uploaded files in their respective preview divs -->
    <script>
        window.addEventListener('DOMContentLoaded', () => {
            if (!uploadedFileData || typeof uploadedFileData !== 'object') return;

            Object.entries(uploadedFileData).forEach(([key, fileName]) => {
                if (!fileName || typeof fileName !== 'string') return;

                // Transform 'aadhaarfile' => 'aadhaarpreview', 'panfile' => 'panpreview'
                const previewId = key.replace('file', 'preview');
                const previewDiv = document.getElementById(previewId);
                const fileUrl = `uploads/${fileName}`; // Adjust if your upload path is different

                if (previewDiv) {
                    previewDiv.innerHTML = ''; // Clear any old content

                    const ext = fileName.split('.').pop().toLowerCase();

                    const isImage = ['jpg', 'jpeg', 'png', 'webp'].includes(ext);

                    if (ext === 'pdf') {
                        const link = document.createElement('a');
                        link.href = fileUrl;
                        link.textContent = `📄 ${fileName}`;
                        link.target = '_blank';
                        link.style.display = 'inline-block';
                        link.style.marginTop = '6px';
                        link.style.color = '#0d6efd';
                        previewDiv.appendChild(link);
                    } else if (isImage) {
                        const img = document.createElement('img');
                        img.src = fileUrl;
                        img.alt = fileName;
                        img.style.maxWidth = '150px';
                        img.style.border = '1px solid #ccc';
                        img.style.marginTop = '6px';
                        previewDiv.appendChild(img);
                    } else {
                        previewDiv.textContent = fileName; // fallback plain name
                    }
                }
            });
        });
    </script>

    <!-- 
    <script>
        window.addEventListener('DOMContentLoaded', () => {
            const fileFields = [
                'aadhaarpreview', 'personalpanpreview', 'photographpreview',
                'addressfilepreview', 'coifilepreview', 'moafilepreview',
                'aoafilepreview', 'brfilepreview', 'udyamfilepreview',
                'gstinfilepreview', 'bofilepreview', 'rentfilepreview',
                'annexurebfilepreview', 'cancelledchequefile', 'cancelledchequefileadn', 'aadhaaradnfilepreview', 'personalpanadnfilepreview', 'signatoryphotoadnfilepreview', 'addressadnfilepreview', 'signatorysignfilepreview', 'signatorysignadnfilepreview', 'signphoto1', 'signphoto2', 'sign1', 'sign2'
            ];

            fileFields.forEach(field => {
                const previewId = field + 'preview';
                const previewEl = document.getElementById(previewId);

                if (!previewEl) return;

                // Look for anchor tag (already added by PHP)
                const linkEl = document.querySelector(`a[href*="${field}"]`);
                if (!linkEl) return;

                const fileUrl = linkEl.getAttribute('href');
                const fileName = fileUrl.split('/').pop();

                // Show file name and working preview link
                previewEl.innerHTML = `
            <strong>${fileName}</strong><br>
            <a href="${fileUrl}" target="_blank">📄 View File</a>
        `;
            });
        });
    </script> -->




    <!-- //////////////// -->


    <!-- timestamp for pdf -->
    <!-- <script>
        window.onload = function() {
            const now = new Date();
            const formatted = now.toLocaleString('en-IN', {
                dateStyle: 'medium',
                timeStyle: 'short'
            });

            document.getElementById('currentDateTime').textContent = formatted;
        };
    </script> -->

    <!--  -->

    <!-- //////////// -->

    <!-- value transfer to pdf elements -->
    <script>
        function setPreviewValue(el, targetId) {
            const target = document.getElementById(targetId);
            let value = el.value?.trim(); // remove extra spaces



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
            if (!form.checkValidity()) {
                pos3_warning_noti();
                return;
            }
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
    <!-- <script>
        async function validateGSTIN() {
            const gstinEl = document.getElementById('gstin');
            const errorEl = document.getElementById('gstin-error');
            const infoDiv = document.getElementById('gstin-info');
            const companyNameEl = document.getElementById('companyName');
            const gstinStatusEl = document.getElementById('gstinStatus');

            const gstin = gstinEl.value.trim().toUpperCase();
            if (gstin.length !== 15) {
                errorEl.textContent = '⚠️ GSTIN must be 15 characters';
                errorEl.classList.remove('d-none');
                infoDiv.classList.add('d-none');
                return;
            }
            errorEl.classList.add('d-none');

            try {
                const response = await fetch('https://api.cleartax.in/gst/api/v0.2/returns/gstin/gstin-verification', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-Cleartax-Auth-Token': 'YOUR_CLEARTAX_TOKEN'
                    },
                    body: JSON.stringify({
                        gstin
                    })
                });

                if (!response.ok) throw new Error('API error');

                const data = await response.json();

                companyNameEl.textContent = data.lgnm || data.legal_name || 'Not available';
                gstinStatusEl.textContent = data.sts || data.status || 'Unknown';
                infoDiv.classList.remove('d-none');
            } catch (err) {
                console.error('GST fetch error:', err);
                errorEl.textContent = '⚠️ Error verifying GST details';
                errorEl.classList.remove('d-none');
                infoDiv.classList.add('d-none');
            }
        }
    </script> -->

    <!-- ////////////////// -->



    <!-- //////////////  image validation-->

    <script>
        document.addEventListener("DOMContentLoaded", function() {
            window.stepper3 = new Stepper(document.querySelector("#stepper3"), {
                linear: false,
                animation: true
            });
        });


        // function validateFile(fileInput, spanId, previewId) {
        //     const messageSpan = document.getElementById(spanId);
        //     const previewDiv = document.getElementById(previewId);
        //     const file = fileInput.files[0];

        //     messageSpan.innerText = '';
        //     previewDiv.innerHTML = '';


        //     const allowedTypes = ["application/pdf", "image/jpeg", "image/jpg", "image/png", "image/webp"];
        //     const maxSize = 2 * 1024 * 1024; // 2 MB

        //     if (!file) {
        //         messageSpan.innerText = "❌ No file selected.";
        //         messageSpan.style.color = "red";
        //         return false;
        //     }

        //     if (!allowedTypes.includes(file.type)) {
        //         messageSpan.innerText = "❌ Invalid file type.";
        //         messageSpan.style.color = "red";
        //         fileInput.value = "";
        //         return false;
        //     }

        //     if (file.size > maxSize) {
        //         messageSpan.innerText = "❌ File size exceeds 2MB.";
        //         messageSpan.style.color = "red";
        //         fileInput.value = "";
        //         return false;
        //     }

        //     messageSpan.innerText = "✅ File is valid.";
        //     messageSpan.style.color = "green";



        //     const fileURL = URL.createObjectURL(file);

        //     // Show Preview
        //     if (file.type.startsWith("image/")) {
        //         const reader = new FileReader();
        //         reader.onload = function(e) {
        //             const img = document.createElement('img');
        //             img.src = e.target.result;
        //             img.style.maxWidth = '60%';
        //             img.style.border = '1px solid #ccc';
        //             img.style.marginTop = '8px';
        //             previewDiv.appendChild(img);
        //         };
        //         reader.readAsDataURL(file);
        //     } else if (file.type === "application/pdf") {
        //         const link = document.createElement('a');
        //         link.href = URL.createObjectURL(file);
        //         link.target = "_blank";
        //         link.innerHTML = `📄 ${file.name}`;
        //         link.style.display = "inline-block";
        //         link.style.marginTop = "8px";
        //         previewDiv.appendChild(link);

        //     }





        //     return true;




        // }
    </script>

    <!-- on file preview code -->

    <!-- <script>
        window.addEventListener('DOMContentLoaded', () => {
            document.querySelectorAll('div[id$="preview"]').forEach(container => {
                const link = container.querySelector('a');
                if (link) {
                    const url = link.href;

                    // Remove duplicate previews if already added
                    const existingIframe = container.querySelector('iframe');
                    const existingImg = container.querySelector('img');
                    if (existingIframe || existingImg) return;

                    if (url.match(/\.pdf$/i)) {
                        const iframe = document.createElement('iframe');
                        iframe.src = url;
                        iframe.style.width = '100%';
                        iframe.style.height = '800px';
                        iframe.style.border = '1px solid #ccc';
                        container.appendChild(iframe);
                    } else if (url.match(/\.(jpe?g|png|webp)$/i)) {
                        const img = document.createElement('img');
                        img.src = url;
                        img.style.maxWidth = '60%';
                        img.style.border = '1px solid #ccc';
                        img.style.marginTop = '10px';
                        container.appendChild(img);
                    }
                }
            });
        });
    </script> -->


    <!-- reflecting value on onload function -->

    <!-- <script>
        window.addEventListener('DOMContentLoaded', () => {
            // 👉 1. For normal inputs (text/date/email etc.)
            document.querySelectorAll('input[name]:not([type="file"]), select[name], textarea[name]').forEach(el => {
                const name = el.name;
                const targetId = name + 'value';
                const target = document.getElementById(targetId);
                let value = el.value?.trim() || '—';

                // Format date as DD/MM/YYYY if applicable
                if (el.type === 'date' && value.includes('-')) {
                    const parts = value.split("-");
                    if (parts.length === 3) {
                        value = `${parts[2]}/${parts[1]}/${parts[0]}`;
                    }
                }

                if (target) target.textContent = value;
            });

            // 👉 2. For file inputs — we show just the filename in preview
            document.querySelectorAll('input[type="file"][name]').forEach(input => {
                const name = input.name; // e.g., 'aadhaarfile'
                const previewId = name + 'preview'; // e.g., 'aadhaarpreview'
                const preview = document.getElementById(previewId);

                consol.log("ds")

                // Extract filename if already filled (from server-rendered value)
                const fileName = input.defaultValue || input.getAttribute('value') || ''; // fallback
                if (preview && fileName) {
                    const base = fileName.split(/[\\/]/).pop(); // clean up path if present
                    preview.innerHTML = `<strong>${base}</strong>`;
                }
            });
        });
    </script> -->

    <!-- Step 2: Show all uploaded files in their respective preview divs -->
    <!-- <script>
        window.addEventListener('DOMContentLoaded', () => {
            if (!uploadedFileData || typeof uploadedFileData !== 'object') return;

            Object.entries(uploadedFileData).forEach(([key, fileName]) => {
                if (!fileName || typeof fileName !== 'string') return;

                // Transform 'aadhaarfile' => 'aadhaarpreview', 'panfile' => 'panpreview'
                const previewId = key.replace('file', 'preview');
                const previewDiv = document.getElementById(previewId);
                const fileUrl = `uploads/${fileName}`; // Adjust if your upload path is different

                if (previewDiv) {
                    previewDiv.innerHTML = ''; // Clear any old content

                    const ext = fileName.split('.').pop().toLowerCase();
                    const isImage = ['jpg', 'jpeg', 'png', 'webp'].includes(ext);

                    if (ext === 'pdf') {
                        const link = document.createElement('a');
                        link.href = fileUrl;
                        link.textContent = `📄 ${fileName}`;
                        link.target = '_blank';
                        link.style.display = 'inline-block';
                        link.style.marginTop = '6px';
                        link.style.color = '#0d6efd';
                        previewDiv.appendChild(link);
                    } else if (isImage) {
                        const img = document.createElement('img');
                        img.src = fileUrl;
                        img.alt = fileName;
                        img.style.maxWidth = '150px';
                        img.style.border = '1px solid #ccc';
                        img.style.marginTop = '6px';
                        previewDiv.appendChild(img);
                    } else {
                        previewDiv.textContent = fileName; // fallback plain name
                    }
                }
            });
        });
    </script> -->

    <!-- main end preview code -->
    <!-- <script>
        window.addEventListener('DOMContentLoaded', () => {
            document.querySelectorAll('div[id$="preview"]').forEach(container => {
                const fileUrl = container.dataset.fileurl;

                if (!fileUrl) return;

                if (fileUrl.match(/\.pdf$/i)) {
                    const iframe = document.createElement('iframe');
                    iframe.src = fileUrl;
                    iframe.style.width = '100%';
                    iframe.style.height = '700px';
                    iframe.style.border = '1px solid #ccc';
                    iframe.style.marginTop = '10px';
                    container.appendChild(iframe);
                } else if (fileUrl.match(/\.(jpe?g|png|webp)$/i)) {
                    const img = document.createElement('img');
                    img.src = fileUrl;
                    img.style.maxWidth = '60%';
                    img.style.border = '1px solid #ccc';
                    img.style.marginTop = '10px';
                    container.appendChild(img);
                }
            });
        });
    </script> -->


    <!-- show media preview -->


    <!-- <script>
        document.querySelectorAll('.file-preview').forEach(div => {
            const fileUrl = div.dataset.fileurl;
            if (!fileUrl) return;

            let previewElement;

            if (/\.(jpg|jpeg|png|gif|webp)$/i.test(fileUrl)) {
                // If image
                previewElement = document.createElement('img');
                previewElement.src = fileUrl;
                previewElement.style.maxWidth = "200px";
                previewElement.style.display = "block";
            } else if (/\.pdf$/i.test(fileUrl)) {
                // If PDF
                previewElement = document.createElement('embed');
                previewElement.src = fileUrl;
                previewElement.type = "application/pdf";
                previewElement.width = "300";
                previewElement.height = "200";
            } else {
                // Other file types
                previewElement = document.createElement('a');
                previewElement.href = fileUrl;
                previewElement.textContent = "Download File";
                previewElement.target = "_blank";
            }

            div.appendChild(previewElement);
        });
    </script> -->


<!-- 🔼🔽 Floating scroll-toggle button (top ↔ bottom) -->
<style>
    .scroll-fab {
        position: fixed !important;
        right: 22px !important;
        bottom: 28px !important;
        z-index: 2147483000 !important;  /* above splash screen + every overlay */
        width: 48px;
        height: 48px;
        border-radius: 50%;
        border: none;
        cursor: pointer;
        display: grid;
        place-items: center;
        background: linear-gradient(135deg, #3b82f6, #1d4ed8);
        color: #fff !important;
        font-size: 22px;
        line-height: 1;
        padding: 0;
        box-shadow: 0 10px 24px rgba(59, 130, 246, 0.40),
                    0 0 0 4px rgba(59, 130, 246, 0.10);
        opacity: 1;
        transform: none;
        pointer-events: auto;
        transition: background 0.2s, transform 0.18s, box-shadow 0.18s;
    }
    .scroll-fab.hidden { opacity: 0; pointer-events: none; transform: translateY(12px) scale(0.92); }
    .scroll-fab:hover {
        background: linear-gradient(135deg, #2563eb, #1e40af);
        transform: translateY(-2px) scale(1.04);
        box-shadow: 0 14px 30px rgba(59, 130, 246, 0.50),
                    0 0 0 6px rgba(59, 130, 246, 0.12);
    }
    .scroll-fab:active { transform: translateY(0) scale(0.96); }
    .scroll-fab i { line-height: 1; transition: transform 0.3s ease; }
    @media (max-width: 640px) {
        .scroll-fab { right: 16px; bottom: 18px; width: 42px; height: 42px; font-size: 20px; }
    }
    @media (prefers-reduced-motion: reduce) {
        .scroll-fab, .scroll-fab i { transition: none; }
    }
</style>

<button type="button" id="scrollFab" class="scroll-fab" aria-label="Scroll to top" title="Scroll to top">
    <i class='bx bx-chevron-up'></i>
</button>

<script>
(function () {
    var fab = document.getElementById('scrollFab');
    if (!fab) return;
    var icon = fab.querySelector('i');

    /* threshold for showing the button at all */
    var SHOW_AT = 220;

    /* ──────────────────────────────────────────────────────────────────
       This page scrolls inside .bs-stepper-content, NOT on window.
       Find the real scroll container; fall back to window if absent.
    ────────────────────────────────────────────────────────────────── */
    function findScroller() {
        /* explicit known container first */
        var el = document.querySelector('.bs-stepper-content');
        if (el && el.scrollHeight > el.clientHeight + 10) return el;

        /* generic fallback: largest descendant with vertical scroll */
        var best = null, bestDelta = 0;
        var all = document.querySelectorAll('div, section, main, article');
        for (var i = 0; i < all.length; i++) {
            var e = all[i];
            var cs = getComputedStyle(e);
            if (cs.overflowY !== 'auto' && cs.overflowY !== 'scroll') continue;
            var delta = e.scrollHeight - e.clientHeight;
            if (delta > bestDelta && delta > SHOW_AT) {
                best = e;
                bestDelta = delta;
            }
        }
        return best; /* may be null → window */
    }

    var scroller = null;     /* resolved scroll container (or null = window) */

    function getMax() {
        if (scroller) return scroller.scrollHeight - scroller.clientHeight;
        return (document.documentElement.scrollHeight || document.body.scrollHeight) - window.innerHeight;
    }
    function getY() {
        if (scroller) return scroller.scrollTop;
        return window.scrollY || window.pageYOffset || 0;
    }
    function scrollToY(y) {
        try {
            if (scroller) scroller.scrollTo({ top: y, behavior: 'smooth' });
            else          window.scrollTo({ top: y, behavior: 'smooth' });
        } catch (e) {
            if (scroller) scroller.scrollTop = y;
            else          window.scrollTo(0, y);
        }
    }

    function tick() {
        /* resolve scroller lazily — content may not exist on first tick */
        if (!scroller) scroller = findScroller();

        var max = getMax();
        var y   = getY();

        if (max < SHOW_AT) { fab.classList.add('hidden'); return; }
        fab.classList.remove('hidden');

        var nearTop = y < (max / 2);
        if (nearTop) {
            icon.className = 'bx bx-chevron-down';
            fab.setAttribute('aria-label', 'Scroll to bottom');
            fab.setAttribute('title', 'Scroll to bottom');
            fab.dataset.dir = 'down';
        } else {
            icon.className = 'bx bx-chevron-up';
            fab.setAttribute('aria-label', 'Scroll to top');
            fab.setAttribute('title', 'Scroll to top');
            fab.dataset.dir = 'up';
        }
    }

    /* rAF-throttled — listen on BOTH window and the discovered scroller */
    var pending = false;
    function onScroll() {
        if (pending) return;
        pending = true;
        requestAnimationFrame(function () { tick(); pending = false; });
    }
    window.addEventListener('scroll', onScroll, { passive: true });
    window.addEventListener('resize', tick, { passive: true });
    /* attach after DOM is ready so the inner container exists */
    function attachInnerListener() {
        if (!scroller) scroller = findScroller();
        if (scroller && !scroller.__fabHooked) {
            scroller.__fabHooked = true;
            scroller.addEventListener('scroll', onScroll, { passive: true });
        }
        tick();
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', attachInnerListener);
    } else {
        attachInnerListener();
    }
    window.addEventListener('load', attachInnerListener);

    fab.addEventListener('click', function () {
        if (!scroller) scroller = findScroller();
        var target;
        if (fab.dataset.dir === 'down') {
            target = scroller ? scroller.scrollHeight : document.documentElement.scrollHeight;
        } else {
            target = 0;
        }
        scrollToY(target);
    });

    /* default direction so first click works even before scrolling */
    fab.dataset.dir = 'down';
})();
</script>

</body>

</html>