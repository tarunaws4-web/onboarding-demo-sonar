<?php
session_start();

include '../../auth/kms/kms_config.php';
include '../../auth/kms/kms_helper.php';
include '../../db.php';
include '../../auth/aws_config.php';

use Aws\S3\S3Client;

// error_reporting(E_ALL);
// ini_set('display_errors', 1);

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
    <html>

    <head>
        <title>Session Expired</title>
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <style>
            body {
                margin: 0;
                font-family: -apple-system, BlinkMacSystemFont, sans-serif;
                background: #f9fafb;
                display: flex;
                justify-content: center;
                align-items: center;
                height: 100vh;
                text-align: center;
            }

            .card {
                background: #fff;
                padding: 30px 25px;
                border-radius: 12px;
                box-shadow: 0 10px 30px rgba(0, 0, 0, 0.08);
                max-width: 320px;
                width: 100%;
            }

            .icon {
                font-size: 40px;
                margin-bottom: 10px;
            }

            h2 {
                margin: 10px 0;
                font-size: 20px;
                color: #111827;
            }

            p {
                font-size: 14px;
                color: #6b7280;
                margin-bottom: 20px;
            }

            .loader {
                width: 30px;
                height: 30px;
                border: 3px solid #e5e7eb;
                border-top: 3px solid #3b82f6;
                border-radius: 50%;
                margin: auto;
                animation: spin 1s linear infinite;
            }

            @keyframes spin {
                to {
                    transform: rotate(360deg);
                }
            }
        </style>

        <script>
            setTimeout(() => {
                window.location.href = "../merchants/merchant_login.php";
            }, 2500);
        </script>
    </head>

    <body>

        <div class="card">
            <div class="icon">⚠️</div>
            <h2>Session Expired</h2>
            <p>Redirecting to login...</p>

            <div class="loader"></div>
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
    CURLOPT_URL => "https://ext.digio.in:444/client/kyc/v2/$kid/response",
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

    echo "
    <html>
    <head>
        <title>Security Alert</title>
        <script>
            setTimeout(function() {
                window.location.href = '../../merchants/merchant_logout.php';
            }, 3000);
        </script>
    </head>
    <body style='font-family: Arial; text-align:center; margin-top:50px;'>
        <h2 style='color:red;'>⚠️ Security validation failed</h2>
        <p>Redirecting to logout...</p>
    </body>
    </html>
    ";
    exit;
    die("❌ Security validation failed");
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
            "user_details" => [
                "client_id"   => $pepClientId,
                "name"        => $pepName,
                "pan"         => $pepPan,
                "dob"         => $pepDob,
                "gender"      => $pepGender,
                "nationality" => "INDIA"
            ],
            "rules" => [],
            "screeningtype" => "SCREEN_AND_RAISE_ALERT"
        ];

        $pepCh = curl_init();
        curl_setopt_array($pepCh, [
            CURLOPT_URL            => 'https://ext.digio.in:444/digio-aml/case-manager/client/v1/user/screen',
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
    CURLOPT_URL => "https://ext.digio.in:444/client/kyc/v2/media/$rid?doc_type=AADHAAR&xml=true",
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

$url = "https://uat-static.imoneypg.com/".$_ENV['AWS_BUCKET_FOLDER'] . $fileName;

/* 🔐 ENCRYPT URL */
$encUrl = enc($url);

/* DELETE LOCAL */
unlink($tempPath);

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