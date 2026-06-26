<?php
session_start();

include '../../auth/kms/kms_config.php';
include '../../auth/kms/kms_helper.php';
include '../../db.php';
include '../../auth/aws_config.php';

use Aws\S3\S3Client;

error_reporting(E_ALL);
ini_set('display_errors', 1);

/* 🔥 GET DATA */
$kid = $_GET['request_id'] ?? '';
$encKid = enc($kid);
$appId = $_SESSION['merchant_info']['application_id'] ?? '';
// echo $appId;
// exit;

if (!$kid)
    die("❌ No request id");
if (!$appId) {
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>Session Expired</title>
        <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
        <script>
            setTimeout(function () { window.location.href = '../../merchants/merchant_login.php'; }, 5000);
        </script>
        <style>
            * { margin:0; padding:0; box-sizing:border-box; }
            body {
                font-family:'Inter',-apple-system,sans-serif; min-height:100vh;
                display:flex; align-items:center; justify-content:center;
                background:radial-gradient(1200px 600px at 50% -10%, #1e293b 0%, #0f172a 55%, #020617 100%);
                overflow:hidden;
            }
            .glow-orb {
                position:fixed; border-radius:50%; filter:blur(90px); opacity:.32; pointer-events:none;
                animation:float 7s ease-in-out infinite alternate;
            }
            .orb1 { width:380px; height:380px; background:#3b82f6; top:-120px; left:-100px; }
            .orb2 { width:300px; height:300px; background:#f59e0b; bottom:-100px; right:-80px; animation-delay:2s; }
            @keyframes float { from { transform:translateY(0) scale(1);} to { transform:translateY(30px) scale(1.08);} }
            .card {
                position:relative; width:420px; max-width:92vw; text-align:center;
                background:rgba(255,255,255,.06); backdrop-filter:blur(22px); -webkit-backdrop-filter:blur(22px);
                border:1px solid rgba(255,255,255,.12); border-radius:24px; padding:48px 38px 40px;
                box-shadow:0 0 0 1px rgba(59,130,246,.08), 0 30px 80px rgba(2,6,23,.7), 0 0 80px rgba(59,130,246,.12);
                animation:rise .5s cubic-bezier(.2,.9,.3,1.2) both;
            }
            @keyframes rise { from { opacity:0; transform:translateY(22px) scale(.97);} to { opacity:1; transform:translateY(0) scale(1);} }
            .clock {
                width:84px; height:84px; margin:0 auto 22px; border-radius:26px; display:grid; place-items:center;
                background:linear-gradient(135deg,#f59e0b,#d97706); font-size:38px;
                box-shadow:0 14px 40px -8px rgba(245,158,11,.6), inset 0 1px 0 rgba(255,255,255,.25);
                animation:pulse 1.8s ease-in-out infinite;
            }
            @keyframes pulse {
                0%,100% { box-shadow:0 14px 40px -8px rgba(245,158,11,.6), 0 0 0 0 rgba(245,158,11,.32); }
                50%      { box-shadow:0 14px 40px -8px rgba(245,158,11,.6), 0 0 0 18px rgba(245,158,11,0); }
            }
            h2 { color:#f8fafc; font-size:21px; font-weight:800; letter-spacing:-.3px; margin-bottom:10px; }
            p  { color:#94a3b8; font-size:13.5px; line-height:1.65; }
            .sub { margin-top:6px; color:#64748b; font-size:12px; }
            .bar-wrap { margin-top:28px; height:5px; border-radius:99px; background:rgba(255,255,255,.08); overflow:hidden; }
            .bar { height:100%; width:100%; border-radius:99px;
                   background:linear-gradient(90deg,#3b82f6,#f59e0b);
                   box-shadow:0 0 14px rgba(59,130,246,.7);
                   animation:drain 5S linear forwards; transform-origin:left; }
            @keyframes drain { from { transform:scaleX(1);} to { transform:scaleX(0);} }
            .badge { display:inline-flex; align-items:center; gap:6px; margin-top:18px;
                     font-size:10.5px; font-weight:700; letter-spacing:.8px; text-transform:uppercase;
                     color:#93c5fd; background:rgba(59,130,246,.12); border:1px solid rgba(59,130,246,.3);
                     padding:5px 14px; border-radius:99px; }
        </style>
    </head>
    <body>
        <div class="glow-orb orb1"></div>
        <div class="glow-orb orb2"></div>
        <div class="card">
            <div class="clock">⏳</div>
            <h2>Session expired</h2>
            <p>Your session timed out for your security.<br>Please sign in again to continue your KYC.</p>
            <p class="sub">Taking you to login&hellip;</p>
            <div class="bar-wrap"><div class="bar"></div></div>
            <div class="badge">🔒 iMoneyPay · Secure Session</div>
        </div>
    </body>
    </html>
    <?php
    exit;
}

/* 🔥 ENCRYPT FUNCTION */
function enc($val)
{
    return $val ? encryptData($val) : null;
}

/* =====================================================
   🔥 STEP 1: DIGIO KYC RESPONSE
===================================================== */
$ch = curl_init();
curl_setopt_array($ch, [
    CURLOPT_URL => $_ENV['DIGIO_BASE_URL']."/client/kyc/v2/$kid/response",
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CUSTOMREQUEST => "POST",
    CURLOPT_HTTPHEADER => [
        'accept: application/json',
        'Authorization: Basic ' . $_ENV['DIGIO_AUTH']
    ]
]);

$response = curl_exec($ch);
if (curl_errno($ch))
    die("❌ CURL Error: " . curl_error($ch));
curl_close($ch);

$data = json_decode($response, true);


if (!$data || !isset($data['status']))
    die("❌ Invalid response");

$digioStatus = $data['status'] ?? 'unknown';
$rawResponse = $response;
$encRawResponse = enc($rawResponse);
// if ($data['status'] !== "approved") {
//     echo "⏳ Processing...";
//     exit;
// }

/* 🔥 EXTRACT */
$action = $data['actions'][0] ?? [];
$details = $action['details'] ?? [];

$aadhaar = $details['aadhaar'] ?? [];
$pan = $details['pan'] ?? [];

$plainPan = strtoupper(trim($pan['id_number'] ?? ''));
$pan_hash = hash_hmac('sha256', $plainPan, $_ENV['AWS_KMS_KEY_ID']);

$rid = $action['execution_request_id'] ?? '';
$encRid = enc($rid);


if (!$aadhaar || !$pan)
    die("❌ Aadhaar/PAN missing");
if (!$rid)
    die("❌ RID missing");

// duplicate check
/* 🚫 DUPLICATE CHECK */

$checkQuery = "
SELECT id FROM business_applications 
WHERE 
(
    id = ? 
    AND (
        pan_hash=?
        OR pannumberadn_hash = ?
    )
)
OR
(
    id != ?
    AND (
        pan_hash = ? 
        OR pannumber_hash = ? 
        OR pannumberadn_hash = ?
    )
)
";

$checkStmt = $mysqli->prepare($checkQuery);

$checkStmt->bind_param(
    "sssssss",
    $appId,
    $pan_hash,
    $pan_hash,
    $appId,
    $pan_hash,
    $pan_hash,
    $pan_hash
);

$checkStmt->execute();
$checkStmt->store_result();

if ($checkStmt->num_rows > 0) {
    // error_log("Suspicious activity detected. Please contact support.");
    error_log("Suspicious activity detected. AppID: " . $appId);

    echo <<<'SECHTML'
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Security Alert</title>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<script>
    setTimeout(function () { window.location.href = '../../merchants/merchant_logout.php'; }, 5000);
</script>
<style>
    * { margin:0; padding:0; box-sizing:border-box; }
    body {
        font-family:'Inter',-apple-system,sans-serif; min-height:100vh;
        display:flex; align-items:center; justify-content:center;
        background:radial-gradient(1200px 600px at 50% -10%, #1e293b 0%, #0f172a 55%, #020617 100%);
        overflow:hidden;
    }
    .glow-orb {
        position:fixed; border-radius:50%; filter:blur(90px); opacity:.35; pointer-events:none;
        animation:float 7s ease-in-out infinite alternate;
    }
    .orb1 { width:380px; height:380px; background:#ef4444; top:-120px; left:-100px; }
    .orb2 { width:300px; height:300px; background:#f97316; bottom:-100px; right:-80px; animation-delay:2s; }
    @keyframes float { from { transform:translateY(0) scale(1);} to { transform:translateY(30px) scale(1.08);} }
    .card {
        position:relative; width:420px; max-width:92vw; text-align:center;
        background:rgba(255,255,255,.06); backdrop-filter:blur(22px); -webkit-backdrop-filter:blur(22px);
        border:1px solid rgba(255,255,255,.12); border-radius:24px; padding:48px 38px 40px;
        box-shadow:0 0 0 1px rgba(239,68,68,.08), 0 30px 80px rgba(2,6,23,.7), 0 0 80px rgba(239,68,68,.14);
        animation:rise .5s cubic-bezier(.2,.9,.3,1.2) both;
    }
    @keyframes rise { from { opacity:0; transform:translateY(22px) scale(.97);} to { opacity:1; transform:translateY(0) scale(1);} }
    .shield {
        width:84px; height:84px; margin:0 auto 22px; border-radius:26px; display:grid; place-items:center;
        background:linear-gradient(135deg,#ef4444,#b91c1c); font-size:38px;
        box-shadow:0 14px 40px -8px rgba(239,68,68,.65), inset 0 1px 0 rgba(255,255,255,.25);
        animation:pulse 1.8s ease-in-out infinite;
    }
    @keyframes pulse {
        0%,100% { box-shadow:0 14px 40px -8px rgba(239,68,68,.65), 0 0 0 0 rgba(239,68,68,.35); }
        50%      { box-shadow:0 14px 40px -8px rgba(239,68,68,.65), 0 0 0 18px rgba(239,68,68,0); }
    }
    h1 { color:#f8fafc; font-size:21px; font-weight:800; letter-spacing:-.3px; margin-bottom:10px; }
    p  { color:#94a3b8; font-size:13.5px; line-height:1.65; }
    .sub { margin-top:6px; color:#64748b; font-size:12px; }
    .bar-wrap { margin-top:28px; height:5px; border-radius:99px; background:rgba(255,255,255,.08); overflow:hidden; }
    .bar { height:100%; width:100%; border-radius:99px;
           background:linear-gradient(90deg,#ef4444,#f97316);
           box-shadow:0 0 14px rgba(239,68,68,.7);
           animation:drain 3s linear forwards; transform-origin:left; }
    @keyframes drain { from { transform:scaleX(1);} to { transform:scaleX(0);} }
    .badge { display:inline-flex; align-items:center; gap:6px; margin-top:18px;
             font-size:10.5px; font-weight:700; letter-spacing:.8px; text-transform:uppercase;
             color:#fca5a5; background:rgba(239,68,68,.12); border:1px solid rgba(239,68,68,.3);
             padding:5px 14px; border-radius:99px; }
</style>
</head>
<body>
    <div class="glow-orb orb1"></div>
    <div class="glow-orb orb2"></div>
    <div class="card">
        <div class="shield">🛡️</div>
        <h1>Security validation failed</h1>
        <p>We detected something unusual with this request,<br>so your session is being closed for safety.</p>
        <p class="sub">Signing you out &amp; redirecting…</p>
        <div class="bar-wrap"><div class="bar"></div></div>
        <div class="badge">⚠ iMoneyPay · Session Protection</div>
    </div>
</body>
</html>
SECHTML;
    exit;
}

/* =====================================================
   🔥 STEP 2: SAVE BASIC KYC (AUTH1 ONLY)
===================================================== */

$fullname = enc($aadhaar['name'] ?? '');
$aadhaar_no = enc($aadhaar['id_number'] ?? '');
$pan_no = enc($pan['id_number'] ?? '');
$dob = enc($aadhaar['dob'] ?? '');

$gender = enc($aadhaar['gender'] ?? '');
$address = enc($aadhaar['current_address'] ?? '');
$father_name = enc($aadhaar['father_name'] ?? '');

$stmt = $mysqli->prepare("UPDATE business_applications SET
    fullname = ?,
    applicantname = ?, 
    aadhaarnumber = ?, 
    pannumber = ?,
    pannumber_hash = ?,
    dob_auth1 = ?,
    gender_auth1 = ?,
    address_auth1 = ?,
    fathername_auth1 = ?,
     digio_request_kid1 = ?,
     digio_execution_rid1 = ?,
     digio_status1 = ?,
     digio_raw_response1 = ?, 
     kyc_fetched_at1 = NOW(),
    kyc_status_auth1 = 'verified',
    kyc_type = 'digilocker',
    kyc_updated_at = NOW()
WHERE id = ?");

$stmt->bind_param(
    "ssssssssssssss",
    $fullname,
    $fullname,
    $aadhaar_no,
    $pan_no,
    $pan_hash,
    $dob,
    $gender,
    $address,
    $father_name,
    $encKid,
    $encRid,
    $digioStatus,
    $encRawResponse,
    $appId
);

$stmt->execute();


/* =====================================================
   🔥 STEP 2.5: PEP SCREENING (DigiShield AML)
   Uses plaintext KYC fields fetched above
===================================================== */
try {

    /* 🎲 unique client_id = application_id + 6 digit random */
    $pepClientId = $appId . random_int(100000, 999999);

    /* extract plaintext fields from already-fetched Aadhaar + PAN response */
    $pepName   = strtoupper(trim($aadhaar['name']      ?? ''));
    $pepDob    = trim($aadhaar['dob']                  ?? '');
    $pepGender = strtoupper(trim($aadhaar['gender']    ?? ''));
    $pepPan    = strtoupper(trim($pan['id_number']     ?? ''));

    /* short-circuit if essential fields empty */
    if ($pepName !== '' && $pepPan !== '') {

        /* DigiO rejects empty/badly-formatted dates → normalise to DD-MM-YYYY
           and only include dob/gender when present. */
        $pepDobTs   = $pepDob !== '' ? strtotime($pepDob) : false;
        $pepDobNorm = $pepDobTs !== false ? date('d-m-Y', $pepDobTs) : '';

        $pepUserDetails = [
            "client_id"   => $pepClientId,
            "name"        => $pepName,
            "pan"         => $pepPan,
            "nationality" => "INDIA",
        ];
        if ($pepDobNorm !== '')        $pepUserDetails["dob"]    = $pepDobNorm;
        if (trim($pepGender) !== '')   $pepUserDetails["gender"] = $pepGender;

        $pepPayload = [
            "screening_mode" => "SCREENING",
            "screening_settings" => [
                "lists"             => ["PEP"],
                "risk_thresholds"   => "LOW",
                "enable_monitoring" => false,
                "screening_type"    => "SCREEN_AND_RAISE_ALERT",
                "response_mode"     => "DETAILED",
                "cut_off_threshold" => 20
            ],
            "user_details" => $pepUserDetails,
            "rules" => [],
            "screeningtype" => "SCREEN_AND_RAISE_ALERT"
        ];

        $pepCh = curl_init();
        curl_setopt_array($pepCh, [
            CURLOPT_URL            => $_ENV['DIGIO_BASE_URL'].'/digio-aml/case-manager/client/v1/user/screen',
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($pepPayload),
            CURLOPT_HTTPHEADER     => [
                'accept: application/json',
                'content-type: application/json',
                'Authorization: Basic ' . $_ENV['PEP_KEY']
            ],
            CURLOPT_TIMEOUT => 25
        ]);

        $pepRawResp = curl_exec($pepCh);
        $pepCode    = curl_getinfo($pepCh, CURLINFO_HTTP_CODE);
        $pepErr     = curl_error($pepCh);
        curl_close($pepCh);

        if ($pepCode >= 200 && $pepCode < 300 && $pepRawResp) {

            $pepData = json_decode($pepRawResp, true) ?: [];

            /* ✦ parse fields */
            $pepFound       = !empty($pepData['found']);
            $pepRiskLvl     = strtoupper(trim((string)($pepData['risk_level'] ?? 'LOW')));
            $pepTotalAlerts = (int)($pepData['total_alerts']         ?? 0);
            $pepHighAlerts  = (int)($pepData['high_severity_alerts'] ?? 0);
            $pepTopScore    = (float)($pepData['top_match_score']    ?? 0);

            /* ✦ decision logic — strict mode */
            $isPEP =
                $pepFound === true ||
                $pepRiskLvl === 'HIGH' ||
                $pepHighAlerts > 0;

            if      ($isPEP)              $pepFlagVal = 'flagged';
            elseif  ($pepTotalAlerts > 0) $pepFlagVal = 'under_review';
            else                          $pepFlagVal = 'safe';

            /* ✦ encrypt all values */
            $encPepClientId = encryptData($pepClientId);
            $encPepFound    = encryptData($pepFound ? 'yes' : 'no');
            $encPepRisk     = encryptData($pepRiskLvl);
            $encPepAlerts   = encryptData((string)$pepTotalAlerts);
            $encPepScore    = encryptData((string)$pepTopScore);
            $encPepResp     = encryptData($pepRawResp);
            $encPepFlag     = encryptData($pepFlagVal);

            /* ✦ save to DB */
            $pepStmt = $mysqli->prepare("
                UPDATE business_applications SET
                    merchant_pep_client_id  = ?,
                    merchant_pep_found      = ?,
                    merchant_pep_risk       = ?,
                    merchant_pep_alerts     = ?,
                    merchant_pep_score      = ?,
                    merchant_pep_response   = ?,
                    merchant_pep_flag       = ?,
                    merchant_pep_checked_at = NOW()
                WHERE id = ?
            ");

            if ($pepStmt) {
                $pepStmt->bind_param(
                    "ssssssss",
                    $encPepClientId,
                    $encPepFound,
                    $encPepRisk,
                    $encPepAlerts,
                    $encPepScore,
                    $encPepResp,
                    $encPepFlag,
                    $appId
                );
                $pepStmt->execute();
                $pepStmt->close();
            }

            error_log("[PEP] appId=$appId client_id=$pepClientId flag=$pepFlagVal found=" . ($pepFound ? '1' : '0') . " risk=$pepRiskLvl alerts=$pepTotalAlerts");

        } else {
            error_log("[PEP] appId=$appId HTTP=$pepCode err=$pepErr resp=" . substr((string)$pepRawResp, 0, 300));
        }
    } else {
        error_log("[PEP] appId=$appId skipped — missing name/pan");
    }

} catch (\Throwable $e) {
    /* PEP fail = log only, KYC flow continue ho */
    error_log("[PEP] appId=$appId exception: " . $e->getMessage());
}


/* =====================================================
   🔥 STEP 3: IMAGE FETCH (RID SE)
===================================================== */

$imgCurl = curl_init();
curl_setopt_array($imgCurl, [
    CURLOPT_URL => $_ENV['DIGIO_BASE_URL']."/client/kyc/v2/media/$rid?doc_type=AADHAAR&xml=true",
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER => [
        'accept: */*',
        'Authorization: Basic ' . $_ENV['DIGIO_AUTH']
    ]
]);

$imgResponse = curl_exec($imgCurl);
curl_close($imgCurl);

/* 🔥 CHECK XML */
if (strpos($imgResponse, '<?xml') === false) {
    die("❌ Digio sent non-XML (maybe PDF)");
}

/* 🔥 PARSE XML */
$xml = simplexml_load_string($imgResponse);

if (!$xml)
    die("❌ XML parse failed");

/* 🔥 GET PHOTO */
$photoBase64 = (string) $xml->CertificateData->KycRes->UidData->Pht;

if (!$photoBase64)
    die("❌ Photo not found");

/* 🔥 CONVERT IMAGE */
$imageData = base64_decode($photoBase64);

/* =====================================================
   🔥 STEP 3B: AADHAAR PDF FETCH (RID SE, pdf=true)
===================================================== */

$encPdfUrl = null; // default, in case PDF fetch fails — flow break na ho

$pdfCurl = curl_init();
curl_setopt_array($pdfCurl, [
    CURLOPT_URL => $_ENV['DIGIO_BASE_URL']."/client/kyc/v2/media/$rid?doc_type=AADHAAR&pdf=true",
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER => [
        'accept: */*',
        'Authorization: Basic ' . $_ENV['DIGIO_AUTH']
    ]
]);

$pdfResponse = curl_exec($pdfCurl);
$pdfHttpCode = curl_getinfo($pdfCurl, CURLINFO_HTTP_CODE);
$pdfCurlErr  = curl_error($pdfCurl);
curl_close($pdfCurl);

if ($pdfHttpCode === 200 && $pdfResponse && substr($pdfResponse, 0, 4) === '%PDF') {

    $pdfFileName = $appId . "_aadhaar.pdf";
    $pdfTempPath = "../../uploads/" . $pdfFileName;

    file_put_contents($pdfTempPath, $pdfResponse);

    try {
        $s3->putObject([
            'Bucket' => $bucket,
            'Key' => $_ENV['AWS_BUCKET_FOLDER'] . $pdfFileName,
            'SourceFile' => $pdfTempPath,
            'ContentType' => 'application/pdf',
            'ServerSideEncryption' => 'AES256'
        ]);

        $pdfUrl = $_ENV['AWS_BASE_URL'] . $_ENV['AWS_BUCKET_FOLDER'] . $pdfFileName;
        $encPdfUrl = enc($pdfUrl);

        error_log("[AADHAAR_PDF] appId=$appId uploaded OK -> $pdfFileName");

    } catch (\Throwable $e) {
        error_log("[AADHAAR_PDF] appId=$appId S3 upload failed: " . $e->getMessage());
    }

    if (file_exists($pdfTempPath)) {
        unlink($pdfTempPath);
    }

} else {
    error_log("[AADHAAR_PDF] appId=$appId fetch failed. HTTP=$pdfHttpCode curlErr=$pdfCurlErr");
}

/* =====================================================
   🔥 STEP 3C: PAN PDF FETCH (RID SE, pdf=true)
===================================================== */

$encPanUrl = null; // default, in case PDF fetch fails — flow break na ho

$panCurl = curl_init();
curl_setopt_array($panCurl, [
    CURLOPT_URL => $_ENV['DIGIO_BASE_URL']."/client/kyc/v2/media/$rid?doc_type=PAN&pdf=true",
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER => [
        'accept: */*',
        'Authorization: Basic ' . $_ENV['DIGIO_AUTH']
    ]
]);

$panResponse = curl_exec($panCurl);
$panHttpCode = curl_getinfo($panCurl, CURLINFO_HTTP_CODE);
$panCurlErr  = curl_error($panCurl);
curl_close($panCurl);

if ($panHttpCode === 200 && $panResponse && substr($panResponse, 0, 4) === '%PDF') {

    $panFileName = $appId . "_pan.pdf";
    $panTempPath = "../../uploads/" . $panFileName;

    file_put_contents($panTempPath, $panResponse);

    try {
        $s3->putObject([
            'Bucket' => $bucket,
            'Key' => $_ENV['AWS_BUCKET_FOLDER'] . $panFileName,
            'SourceFile' => $panTempPath,
            'ContentType' => 'application/pdf',
            'ServerSideEncryption' => 'AES256'
        ]);

        $panUrl = $_ENV['AWS_BASE_URL'] . $_ENV['AWS_BUCKET_FOLDER'] . $panFileName;
        $encPanUrl = enc($panUrl);

        error_log("[PAN_PDF] appId=$appId uploaded OK -> $panFileName");

    } catch (\Throwable $e) {
        error_log("[PAN_PDF] appId=$appId S3 upload failed: " . $e->getMessage());
    }

    if (file_exists($panTempPath)) {
        unlink($panTempPath);
    }

} else {
    error_log("[PAN_PDF] appId=$appId fetch failed. HTTP=$panHttpCode curlErr=$panCurlErr");
}



/* =====================================================
   🔥 STEP 3D: KYC REPORT PDF (Digio v3, by KID) → business_documents.kyc_report_1
===================================================== */
@mysqli_query($mysqli, "ALTER TABLE business_documents ADD COLUMN kyc_report_1 TEXT NULL");
@mysqli_query($mysqli, "ALTER TABLE business_documents ADD COLUMN kyc_report_2 TEXT NULL");
@mysqli_query($mysqli, "ALTER TABLE business_applications ADD COLUMN kyc_report_fetched_at1 DATETIME NULL");

$rptCurl = curl_init();
curl_setopt_array($rptCurl, [
    CURLOPT_URL            => $_ENV['DIGIO_BASE_URL']."/client/kyc/v3/$kid/kyc_report",
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CUSTOMREQUEST  => 'POST',
    CURLOPT_HTTPHEADER     => ['accept: application/json', 'Authorization: Basic ' . $_ENV['DIGIO_AUTH']],
    CURLOPT_TIMEOUT        => 60,
]);
$rptResp = curl_exec($rptCurl);
$rptCode = curl_getinfo($rptCurl, CURLINFO_HTTP_CODE);
curl_close($rptCurl);

if ($rptCode === 200 && $rptResp && substr($rptResp, 0, 4) === '%PDF') {
    $rptName = $appId . "_kyc_report_1.pdf";
    $rptTmp  = "../../uploads/" . $rptName;
    file_put_contents($rptTmp, $rptResp);
    try {
        $s3->putObject([
            'Bucket' => $bucket, 'Key' => $_ENV['AWS_BUCKET_FOLDER'] . $rptName,
            'SourceFile' => $rptTmp, 'ContentType' => 'application/pdf', 'ServerSideEncryption' => 'AES256'
        ]);
        $encRptUrl = enc($_ENV['AWS_BASE_URL'] . $_ENV['AWS_BUCKET_FOLDER'] . $rptName);
        if ($rs = $mysqli->prepare("UPDATE business_documents SET kyc_report_1 = ? WHERE application_id = ?")) {
            $rs->bind_param("ss", $encRptUrl, $appId); $rs->execute(); $rs->close();
        }
        @mysqli_query($mysqli, "UPDATE business_applications SET kyc_report_fetched_at1 = NOW() WHERE id = '" . $mysqli->real_escape_string($appId) . "'");
        try {
            @require_once __DIR__ . '/../../audit/audit_helper.php';
            if (function_exists('createAuditLog')) createAuditLog($mysqli, $appId, 'merchant', 'KYC_REPORT_FETCHED_S1', 'business_documents', 'kyc_report_1', '', 'fetched');
        } catch (\Throwable $e) {}
        error_log("[KYC_REPORT1] appId=$appId uploaded OK");
    } catch (\Throwable $e) {
        error_log("[KYC_REPORT1] appId=$appId S3 fail: " . $e->getMessage());
    }
    if (file_exists($rptTmp)) unlink($rptTmp);
} else {
    error_log("[KYC_REPORT1] appId=$appId fetch failed HTTP=$rptCode");
}

/* =====================================================
   🔥 STEP 4: SAVE → S3
===================================================== */

$fileName = $appId . "_photo.jpg";
$tempPath = "../../uploads/" . $fileName;

file_put_contents($tempPath, $imageData);

$result = $s3->putObject([
    'Bucket' => $bucket,
    'Key' => $_ENV['AWS_BUCKET_FOLDER'] . $fileName,
    'SourceFile' => $tempPath,
    'ContentType' => 'image/jpeg',
    'ServerSideEncryption' => 'AES256'
]);

$url = $_ENV['AWS_BASE_URL'].$_ENV['AWS_BUCKET_FOLDER'] . $fileName;

/* 🔐 ENCRYPT URL */
$encUrl = enc($url);

/* DELETE LOCAL */
unlink($tempPath);

/* =====================================================
   🔥 STEP 4B: SAVE AADHAAR PDF URL → business_documents
===================================================== */

if ($encPdfUrl) {
    $aadhaarStmt = $mysqli->prepare("
        UPDATE business_documents 
        SET aadhaarfile = ?
        WHERE application_id = ?
    ");
    $aadhaarStmt->bind_param("ss", $encPdfUrl, $appId);
    $aadhaarStmt->execute();
    $aadhaarStmt->close();
}

/* =====================================================
   🔥 STEP 4C: SAVE PAN PDF URL → business_documents
===================================================== */

if ($encPanUrl) {
    $panStmt = $mysqli->prepare("
        UPDATE business_documents 
        SET personalpanfile = ?
        WHERE application_id = ?
    ");
    $panStmt->bind_param("ss", $encPanUrl, $appId);
    $panStmt->execute();
    $panStmt->close();
}


/* =====================================================
   🔥 STEP 5: SAVE IN business_documents
===================================================== */

mysqli_query($mysqli, "
    UPDATE business_documents 
    SET photograph = '$encUrl'
    WHERE application_id = '$appId'
");

/* =====================================================
   🔥 STEP 6: PREVIEW (DEBUG)
===================================================== */

// header("Content-Type: image/jpeg");
// echo $imageData;


header("Location: ../../index.php?request_id=" . $kid . '&kyc=success');
exit;