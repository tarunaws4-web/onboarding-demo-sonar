<?php


// error_reporting(E_ALL);
// ini_set('display_errors', 1);
session_start();

include "../db.php";

/* 🔥 KMS */
include '../auth/kms/kms_config.php';
include '../auth/kms/kms_helper.php';

/* full-response columns + blob builder */
require_once __DIR__ . '/../lib/pg_push_helper.php';
pg_ensure_response_columns($mysqli);

$FAST2SMS = $_ENV['FAST2SMS'];

// echo $FAST2SMS;

function decryptData($encrypted)
{
    if (!$encrypted) return '';

    $key = $_ENV['AWS_KMS_KEY'];   // same key jo encrypt me use hua
    $data = json_decode($encrypted, true);

    if (!$data || !isset($data['ciphertext'], $data['iv'])) {
        return '';
    }

    $ciphertext = base64_decode($data['ciphertext']);
    $iv = base64_decode($data['iv']);

    return openssl_decrypt(
        $ciphertext,
        'AES-256-GCM',
        $key,
        OPENSSL_RAW_DATA,
        $iv
    );
}

/* ============================================================
   🔐 ENCRYPT COMPLETE PAYLOAD — AWS KMS + AES-256-GCM
============================================================ */
function encryptFullPayload($payload)
{
    global $kmsClient, $KMS_KEY_ID;

    if (empty($payload) || !is_array($payload)) {
        return '';
    }

    /* payload -> json */
    $jsonPayload = json_encode(
        $payload,
        JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
    );

    if (!$jsonPayload) return '';

    /* generate AES key from AWS KMS */
    $result = $kmsClient->generateDataKey([
        'KeyId'   => $KMS_KEY_ID,
        'KeySpec' => 'AES_256'
    ]);

    $plainKey     = $result['Plaintext'];
    $encryptedKey = $result['CiphertextBlob'];

    /* AES GCM */
    $iv  = random_bytes(12);
    $tag = '';

    $ciphertext = openssl_encrypt(
        $jsonPayload,
        'aes-256-gcm',
        $plainKey,
        OPENSSL_RAW_DATA,
        $iv,
        $tag
    );

    if ($ciphertext === false) return '';

    /* final encrypted blob */
    return base64_encode(json_encode([
        'ciphertext' => base64_encode($ciphertext),
        'iv'         => base64_encode($iv),
        'tag'        => base64_encode($tag),
        'key'        => base64_encode($encryptedKey)
    ]));
}


header('Content-Type: application/json');

/* 🔐 VALIDATION */
if(!isset($_POST['application_id'])){
    echo json_encode([
        "status"=>"error",
        "message"=>"Application ID missing"
    ]);
    exit;
}



if(
    !isset($_SESSION['merchant_info']['application_id']) ||
    $_SESSION['merchant_info']['application_id'] !== $_POST['application_id']
){
    echo json_encode([
        "status"=>"error",
        "message"=>"Unauthorized request"
    ]);
    exit;
}


$id = $_SESSION['merchant_info']['application_id'];
$place = $_POST['place'] ?? '';

$getUser = mysqli_query($mysqli, "
    SELECT number, fullname 
    FROM business_applications 
    WHERE id = '$id'
");


$user = mysqli_fetch_assoc($getUser);

$phone = $user['number'] ?? '';
$name  = $user['fullname'] ?? '';

// echo $phone;
// echo $name;
// exit;

// check field email and phone is verified or not
/* 🔥 FETCH BOTH TABLE DATA */


$getCheck = mysqli_query($mysqli, "
    SELECT 
        ba.personalemail,
        ba.email_verified,
        ba.number,
        ba.phone_verified,
        mi.email AS merchant_email,
        mi.phone AS merchant_mobile
    FROM business_applications ba
    LEFT JOIN merchant_info mi 
        ON ba.id = mi.application_id
    WHERE ba.id = '$id'
");

$row = mysqli_fetch_assoc($getCheck);

/* 🔓 DECRYPT VALUES */
$personalEmail   = trim(decryptData($row['personalemail'] ?? ''));
$merchantEmail   = trim(decryptData($row['merchant_email'] ?? ''));

$personalPhone   = trim(decryptData($row['number'] ?? ''));
$merchantPhone   = trim(decryptData($row['merchant_mobile'] ?? ''));

$emailVerified   = $row['email_verified'] ?? 0;
$phoneVerified   = $row['phone_verified'] ?? 0;


/* =========================
   🔥 EMAIL CHECK
========================= */
if ($personalEmail !== '') {

    if ($personalEmail !== $merchantEmail) {

        if ($emailVerified != 1) {

            echo json_encode([
                "status" => "error",
                "message" => "Please verify your email first"
            ]);
            exit;

        }

    }

}


/* =========================
   🔥 PHONE CHECK
========================= */
if ($personalPhone !== '') {

    if ($personalPhone !== $merchantPhone) {

        if ($phoneVerified != 1) {

            echo json_encode([
                "status" => "error",
                "message" => "Please verify your mobile number first"
            ]);
            exit;

        }
    }
}

/* 🔐 ONLY THIS FIELD ENCRYPT */
$place = encryptData($place);

/* 🔥 UPDATE QUERY */
$q = mysqli_query($mysqli,"
UPDATE business_applications
SET 
    onboarding_step = '5',
    placevalue = '$place',
    submitted_at = NOW(),

    /* 🔥 NEW FIELDS (PLAIN TEXT) */
    documentsverification = 'In Review',
    bankverification = 'In Review',
    kycverification = 'In Review',
    status = 'In Review'
WHERE id = '$id'
");

if($q){

/* ⚙️ Settings — feature flags (also gates auto-push blocks below) */
require_once __DIR__ . '/../lib/settings_helper.php';

/* 📩 Successful onboarding/KYC SMS — gated by setting */
if (setting_is_on('successful_kyc_sms_enabled')) {
    include "send_onboarding_sms.php";
    sendOnboardingSMS($phone, $name);
} else {
    error_log("[SMS] Skipped sendOnboardingSMS — disabled in admin Settings.");
}

    /* ============================================================
       🔁 OPTIONAL — Push full application to PG (KMS encrypted)
       Uncomment to enable. Pre-validations included in function.
       File: ajax/push_application_to_pg.php
    ============================================================ */
    include __DIR__ . '/push_application_to_pg.php';
    $pgResult = pushApplicationToPG($mysqli, $id);
    error_log('[PG-PUSH-RESULT] id=' . $id . ' result=' . json_encode($pgResult));

    /* ⚙️ Settings — feature flags */
    require_once __DIR__ . '/../lib/settings_helper.php';

    /* ============================================================
       🚀 SEND FULL APPLICATION TO AUTH SERVER (KMS encrypted)
       Gated by auto_push_application setting.
    ============================================================ */
    if (setting_is_on('auto_push_application')):
    try {

        /* fetch full application row */
        $fullRow = mysqli_fetch_assoc(mysqli_query(
            $mysqli,
            "SELECT * FROM business_applications WHERE id = '$id'"
        )) ?: [];

        /* build payload */
        $appPayload = [
            "application_id" => $id,
            "submitted_at"   => date('Y-m-d H:i:s'),
            "application"    => "merchant_onboarding",
            "data"           => $fullRow
        ];

        /* encrypt full payload via KMS */
        $encryptedPayload = encryptFullPayload($appPayload);

        if ($encryptedPayload) {

            $apiBody = [
                "encrypted_data" => $encryptedPayload
            ];

            $authToken = $_ENV['PAYLOAD_TOKEN'] ?? '';

            $pushStartedAt = microtime(true);
            $pushCh = curl_init();
            curl_setopt_array($pushCh, [
                CURLOPT_URL            => $_ENV['IMONEYPG_CALLBACK_URL'],
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => json_encode($apiBody),
                CURLOPT_HTTPHEADER     => [
                    'Content-Type: application/json',
                    'Accept: application/json'
                ],
                /* PHP libcurl sends NO User-Agent by default → AWS WAF blocks it (403). */
                CURLOPT_USERAGENT      => 'Mozilla/5.0 (compatible; iMoneyPay-Onboarding/1.0; +https://uatonboarding.imoneypg.com)',
                CURLOPT_TIMEOUT        => 30,
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_FOLLOWLOCATION => false,
            ]);

            $pushHeaders = [];
            curl_setopt($pushCh, CURLOPT_HEADERFUNCTION, function ($c, $hl) use (&$pushHeaders) {
                $t = trim($hl); if ($t !== '') $pushHeaders[] = $t;
                return strlen($hl);
            });

            $pushResp  = curl_exec($pushCh);
            $pushCode  = (int) curl_getinfo($pushCh, CURLINFO_HTTP_CODE);
            $pushErr   = curl_error($pushCh);
            $pushCtype = (string) curl_getinfo($pushCh, CURLINFO_CONTENT_TYPE);
            $pushDur   = round(microtime(true) - $pushStartedAt, 3);
            curl_close($pushCh);

            if ($pushResp === false) $pushResp = '';

            /* log only — fail ho to bhi user ka submit success hi rahe */
            error_log("[APP-PUSH] id=$id code=$pushCode err=$pushErr took={$pushDur}s body_len=" . strlen($pushResp));

            /* =========================
               💾 SAVE APP-PUSH STATUS to business_applications
               columns: application_create_pg / _msg / _response / _at
            ========================== */
            $appPgStatus  = 'error';
            $appPgMsg     = $pushErr ?: 'Unknown error';
            $appRawJson   = null;

            $appDecoded = json_decode($pushResp, true);
            if (is_array($appDecoded)) {
                $appRawJson = $appDecoded;
                $rawStatus = strtolower(trim((string)($appDecoded['status'] ?? '')));
                if ($rawStatus === 'success') {
                    $appPgStatus = 'success';
                    $appPgMsg    = (string)($appDecoded['message'] ?? 'Application created successfully.');
                } else {
                    $appPgStatus = 'error';
                    $appPgMsg    = (string)($appDecoded['message'] ?? ('HTTP ' . $pushCode));
                }
            } elseif ($pushCode >= 200 && $pushCode < 300) {
                $appPgStatus = 'success';
                $appPgMsg    = $pushResp !== '' ? substr($pushResp, 0, 240) : ('OK (HTTP ' . $pushCode . ')');
            } else {
                $appPgStatus = 'error';
                $appPgMsg    = $pushErr ?: ($pushResp !== '' ? substr($pushResp, 0, 240) : ('HTTP ' . $pushCode));
            }

            $appFullBlob = pg_build_full_blob(
                $pushCode, $pushErr, $pushDur,
                (string)($_ENV['IMONEYPG_CALLBACK_URL'] ?? ''),
                $pushCtype, $pushHeaders, (string)$pushResp, $appRawJson
            );

            try {
                $upApp = $mysqli->prepare("
                    UPDATE business_applications
                       SET application_create_pg          = ?,
                           application_create_pg_msg      = ?,
                           application_create_pg_response = ?,
                           application_create_pg_at       = NOW()
                     WHERE id = ?
                     LIMIT 1
                ");
                if ($upApp) {
                    $upApp->bind_param("ssss", $appPgStatus, $appPgMsg, $appFullBlob, $id);
                    $upApp->execute();
                    $upApp->close();
                }
            } catch (\Throwable $e) {
                error_log('[APP-PUSH save status] ' . $e->getMessage());
            }
        }

    } catch (\Throwable $e) {
        error_log("[APP-PUSH] exception: " . $e->getMessage());
    }
    endif; /* end auto_push_application gate */


    /* ============================================================
       🚀 SECOND PAYLOAD — Merchant tech push
       Gated by auto_push_merchant_tech setting.
    ============================================================ */
    if (setting_is_on('auto_push_merchant_tech')):
    try {

        /* fetch latest business + merchant info + (optional) parent channel */
        $rowMer = mysqli_fetch_assoc(mysqli_query(
            $mysqli,
            "SELECT
                ba.businessname, ba.gstin, ba.fullname,
                mi.email, mi.phone, mi.password,
                mi.parent_channel_id, mi.parent_channel_code,
                p.channel_code AS parent_channel_code_authoritative,
                p.channel_display_name AS parent_channel_name
             FROM business_applications ba
             LEFT JOIN merchant_info mi ON mi.application_id = ba.id
             LEFT JOIN merchant_info p  ON p.merchant_id = mi.parent_channel_id
             WHERE ba.id = '$id'"
        )) ?: [];

        /* decrypt fields (KMS) */
        $tech_business = trim((string) decryptData($rowMer['businessname'] ?? ''));
        $tech_gst      = trim((string) decryptData($rowMer['gstin']        ?? ''));
        $tech_fullname = trim((string) decryptData($rowMer['fullname']     ?? ''));
        $tech_email    = strtolower(trim((string) decryptData($rowMer['email'] ?? '')));   /* 🔡 lowercase email */
        $tech_phone    = trim((string) decryptData($rowMer['phone']        ?? ''));
        $tech_password = (string) decryptData($rowMer['password']          ?? '');         /* 🔐 same as push_merchant_tech.php */

        /* required-field guard — same checks as push_merchant_tech.php */
        if ($tech_email === '' || $tech_business === '') {
            throw new Exception('TECH-PUSH skipped: required fields missing (email / business_name)');
        }
        if ($tech_password === '') {
            throw new Exception('TECH-PUSH skipped: could not decrypt merchant password (pre-KMS row?)');
        }

        /* split fullname → first + last (same as registration.php) */
        $parts            = preg_split('/\s+/', $tech_fullname, 2);
        $tech_first_name  = $parts[0] ?? '';
        $tech_last_name   = $parts[1] ?? '';
        if ($tech_last_name === '') {
            $tech_last_name = $tech_first_name;
        }

        /* prepaid/postpaid flag — defaults to postpaid (false) here; admin can
           change it later from the Quick Status modal (stored in is_prepaid). */
        @mysqli_query($mysqli, "ALTER TABLE business_applications ADD COLUMN is_prepaid TINYINT(1) NOT NULL DEFAULT 0");
        $__isPrepaid = false;
        if ($__pr = $mysqli->prepare("SELECT is_prepaid FROM business_applications WHERE id = ? LIMIT 1")) {
            $__pr->bind_param("s", $id); $__pr->execute();
            $__prow = $__pr->get_result()->fetch_assoc(); $__pr->close();
            $__isPrepaid = ((int)($__prow['is_prepaid'] ?? 0) === 1);
        }

        /* build merchant tech payload — emp_id = our application_id (unique per merchant on our side) */
        $techPayload = [
            "emp_id"        => $id,
            "email"         => $tech_email,
            "first_name"    => $tech_first_name,
            "last_name"     => $tech_last_name,
            "contact_no"    => $tech_phone,
            "password"      => $tech_password,     /* 🔐 decrypted merchant_info.password — same as push_merchant_tech.php */
            "user_type"     => "merchant",
            "business_name" => $tech_business,
            "mpin"          => "1234",                 /* placeholder */
            "gst_no"        => $tech_gst,
            "is_prepaid"    => $__isPrepaid,
            "service_slugs" => [9819, 7314]                  /* placeholder array */
        ];

        /* Channel partner linkage — if this merchant is a sub-merchant,
           tell PG so reporting can roll up under the channel. */
        $_parent_id   = (int)($rowMer['parent_channel_id'] ?? 0);
        $_parent_code = trim((string)($rowMer['parent_channel_code_authoritative'] ?? $rowMer['parent_channel_code'] ?? ''));
        if ($_parent_id > 0 && $_parent_code !== '') {
            $techPayload['parent_channel_id']   = $_parent_id;
            $techPayload['parent_channel_code'] = $_parent_code;
            $techPayload['parent_channel_name'] = trim((string) decryptData($rowMer['parent_channel_name'] ?? ''));
            $techPayload['user_type']           = 'sub_merchant';
        }

        /* encrypt full payload (same KMS flow as registration.php) */
        $techEncrypted = encryptFullPayload($techPayload);

        if ($techEncrypted) {

            $techBody = [
                "encrypted_data" => $techEncrypted
            ];

            $techToken = $_ENV['PAYLOAD_TOKEN'] ?? '';
            $techUrl   = $_ENV['IMONEYPG_MERCHANT_CREATE'];

            $techStartedAt = microtime(true);
            $techCh = curl_init();
            curl_setopt_array($techCh, [
                CURLOPT_URL            => $techUrl,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => json_encode($techBody),
                CURLOPT_HTTPHEADER     => [
                    'Content-Type: application/json',
                    'Accept: application/json'
                ],
                /* PHP libcurl sends NO User-Agent by default → AWS WAF blocks it (403). */
                CURLOPT_USERAGENT      => 'Mozilla/5.0 (compatible; iMoneyPay-Onboarding/1.0; +https://uatonboarding.imoneypg.com)',
                CURLOPT_TIMEOUT        => 30,
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_FOLLOWLOCATION => false,
            ]);

            $techHeaders = [];
            curl_setopt($techCh, CURLOPT_HEADERFUNCTION, function ($c, $hl) use (&$techHeaders) {
                $t = trim($hl); if ($t !== '') $techHeaders[] = $t;
                return strlen($hl);
            });

            $techResp  = curl_exec($techCh);
            $techCode  = (int) curl_getinfo($techCh, CURLINFO_HTTP_CODE);
            $techErr   = curl_error($techCh);
            $techCtype = (string) curl_getinfo($techCh, CURLINFO_CONTENT_TYPE);
            $techDur   = round(microtime(true) - $techStartedAt, 3);
            curl_close($techCh);

            if ($techResp === false) $techResp = '';

            error_log("[TECH-PUSH] id=$id code=$techCode err=$techErr took={$techDur}s body_len=" . strlen($techResp));

            /* =========================
               💾 SAVE TECH-PUSH (merchant create) STATUS to business_applications
               columns: merchant_on_pg / _msg / _response / _at
            ========================== */
            $techPgStatus = 'error';
            $techPgMsg    = $techErr ?: 'Unknown error';
            $techRawJson  = null;

            $techDecoded = json_decode($techResp, true);
            if (is_array($techDecoded)) {
                $techRawJson = $techDecoded;
                $rawStatus = strtolower(trim((string)($techDecoded['status'] ?? '')));
                if ($rawStatus === 'success') {
                    $techPgStatus = 'success';
                    $techPgMsg    = (string)($techDecoded['message'] ?? 'Merchant created successfully.');
                } else {
                    $techPgStatus = 'error';
                    $techPgMsg    = (string)($techDecoded['message'] ?? ('HTTP ' . $techCode));
                }
            } elseif ($techCode >= 200 && $techCode < 300) {
                $techPgStatus = 'success';
                $techPgMsg    = $techResp !== '' ? substr($techResp, 0, 240) : ('OK (HTTP ' . $techCode . ')');
            } else {
                $techPgStatus = 'error';
                $techPgMsg    = $techErr ?: ($techResp !== '' ? substr($techResp, 0, 240) : ('HTTP ' . $techCode));
            }

            $techFullBlob = pg_build_full_blob(
                $techCode, $techErr, $techDur, $techUrl,
                $techCtype, $techHeaders, (string)$techResp, $techRawJson
            );

            /* 🔑 extract pg_merchant_id from response.data.merchant_id */
            $pgMerchantId = null;
            if (is_array($techRawJson) && isset($techRawJson['data']['merchant_id'])) {
                $pgMerchantId = (string) $techRawJson['data']['merchant_id'];
                if ($pgMerchantId === '') $pgMerchantId = null;
            }

            try {
                /* unified update: existing merchant_on_pg_* AND new pg_merchant_* columns */
                $upTech = $mysqli->prepare("
                    UPDATE business_applications
                       SET merchant_on_pg            = ?,
                           merchant_on_pg_msg        = ?,
                           merchant_on_pg_response   = ?,
                           merchant_on_pg_at         = NOW(),
                           pg_merchant_id            = COALESCE(?, pg_merchant_id),
                           pg_merchant_response      = ?,
                           pg_merchant_response_time = NOW()
                     WHERE id = ?
                     LIMIT 1
                ");
                if ($upTech) {
                    $upTech->bind_param("ssssss",
                        $techPgStatus, $techPgMsg, $techFullBlob,
                        $pgMerchantId, $techFullBlob, $id);
                    $upTech->execute();
                    $upTech->close();
                }
            } catch (\Throwable $e) {
                error_log('[TECH-PUSH save status] ' . $e->getMessage());
            }

            /* 📋 audit log — record tech push outcome */
            try {
                if (function_exists('createAuditLog')) {
                    createAuditLog(
                        $mysqli,
                        $id,
                        ($_SESSION['merchant_info']['email'] ?? 'merchant'),
                        'TECH_PUSH_RESULT',
                        'business_applications',
                        $id,
                        json_encode([
                            'status'         => $techPgStatus,
                            'msg'            => $techPgMsg,
                            'http_code'      => $techCode,
                            'pg_merchant_id' => $pgMerchantId,
                        ], JSON_UNESCAPED_UNICODE),
                        ''
                    );
                }
            } catch (\Throwable $e) {
                error_log('[TECH-PUSH audit] ' . $e->getMessage());
            }
        }

    } catch (\Throwable $e) {
        error_log("[TECH-PUSH] exception: " . $e->getMessage());
    }
    endif; /* end auto_push_merchant_tech gate */


    /* ============================================================
       💾  Build final-submit response, save it on the application row,
       and audit-log it so it shows in Application Logs.
       Reuses the secondary-bank helper migration (final_submit_response,
       final_submit_at columns).
    ============================================================ */
    @require_once __DIR__ . '/../lib/secondary_bank_helper.php';
    if (function_exists('sb_ensure_columns')) sb_ensure_columns($mysqli);

    $finalResp = [
        "status"         => "success",
        "application_id" => $id,
    ];
    $finalRespJson = json_encode($finalResp, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    try {
        $up = $mysqli->prepare("
            UPDATE business_applications
               SET final_submit_response = ?, final_submit_at = NOW()
             WHERE id = ? LIMIT 1
        ");
        if ($up) {
            $up->bind_param("ss", $finalRespJson, $id);
            $up->execute();
            $up->close();
        }
    } catch (\Throwable $e) {
        error_log('[final_submit save resp] ' . $e->getMessage());
    }

    try {
        if (function_exists('createAuditLog')) {
            createAuditLog(
                $mysqli, $id,
                (string)($_SESSION['merchant_info']['email'] ?? 'merchant'),
                'FINAL_SUBMIT_SUCCESS',
                'business_applications', $id,
                $finalRespJson, ''
            );
        }
    } catch (\Throwable $e) { error_log('[final_submit audit] ' . $e->getMessage()); }

    echo $finalRespJson;

}else{

    $errResp = [
        "status"  => "error",
        "message" => mysqli_error($mysqli),
    ];
    $errRespJson = json_encode($errResp, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    /* Save error response too — admin should see DB-level failures in logs. */
    try {
        @require_once __DIR__ . '/../lib/secondary_bank_helper.php';
        if (function_exists('sb_ensure_columns')) sb_ensure_columns($mysqli);
        if (!empty($id)) {
            $up = $mysqli->prepare("
                UPDATE business_applications
                   SET final_submit_response = ?, final_submit_at = NOW()
                 WHERE id = ? LIMIT 1
            ");
            if ($up) {
                $up->bind_param("ss", $errRespJson, $id);
                $up->execute();
                $up->close();
            }
        }
        if (function_exists('createAuditLog') && !empty($id)) {
            createAuditLog(
                $mysqli, $id,
                (string)($_SESSION['merchant_info']['email'] ?? 'merchant'),
                'FINAL_SUBMIT_ERROR',
                'business_applications', $id,
                $errRespJson, ''
            );
        }
    } catch (\Throwable $e) { error_log('[final_submit save err resp] ' . $e->getMessage()); }

    echo $errRespJson;

}

?>

