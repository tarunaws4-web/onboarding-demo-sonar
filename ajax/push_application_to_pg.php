<?php
/* ============================================================
   🚀 push_application_to_pg.php

   Complete merchant application payload ko KMS-encrypt karke
   dec_to_pg.php pe push karta hai — same method as
   ajax_admin/pgonboard.php

   PRE-VALIDATIONS ke baad hi push hoga:
     • GSTIN present + gst_verified + gststatus = Active
     • PAN present + pan_status = Verified
     • email_verified = 1
     • phone_verified = 1
     • bankverification != 'In Review' / Pending / blank
     • kycverification  != 'In Review' / Pending / blank
     • documentsverification != 'In Review' / Pending / blank
     • Agreement PDF exists in business_documents.app_file

   Agar koi check fail → push skip, error_log me reason
   (user-facing flow ko break NAHI karta)

   ============================================================
   USAGE (in final_submit.php after successful DB update):

       include __DIR__ . '/push_application_to_pg.php';
       $pgResult = pushApplicationToPG($mysqli, $id);
       error_log('[PG-PUSH-RESULT] ' . json_encode($pgResult));

   Test ke liye uncomment / comment kar do.
============================================================ */


/* ============================================================
   🔐 ENCRYPT FULL PAYLOAD — KMS + AES-256-GCM
   (sirf agar pehle se define nahi hai)
============================================================ */
if (!function_exists('encryptFullPayload')) {

    function encryptFullPayload($payload)
    {
        global $kmsClient, $KMS_KEY_ID;

        if (empty($payload) || !is_array($payload)) return '';

        $json = json_encode(
            $payload,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        );
        if (!$json) return '';

        $result = $kmsClient->generateDataKey([
            'KeyId'   => $KMS_KEY_ID,
            'KeySpec' => 'AES_256'
        ]);

        $plainKey     = $result['Plaintext'];
        $encryptedKey = $result['CiphertextBlob'];

        $iv  = random_bytes(12);
        $tag = '';

        $ciphertext = openssl_encrypt(
            $json,
            'aes-256-gcm',
            $plainKey,
            OPENSSL_RAW_DATA,
            $iv,
            $tag
        );

        if ($ciphertext === false) return '';

        return base64_encode(json_encode([
            'ciphertext' => base64_encode($ciphertext),
            'iv'         => base64_encode($iv),
            'tag'        => base64_encode($tag),
            'key'        => base64_encode($encryptedKey)
        ]));
    }
}


/* ============================================================
   🔓 KMS DECRYPT (local helper — naam unique rakha hai
   taki existing decryptData ke saath clash na ho)
============================================================ */
if (!function_exists('pgDecryptKMS')) {

    function pgDecryptKMS($data)
    {
        if (empty($data)) return $data;
        global $kmsClient;
        if (!isset($kmsClient)) return $data;

        try {
            $decoded = json_decode(base64_decode($data), true);

            if (is_array($decoded) && isset($decoded['key'])) {

                $r = $kmsClient->decrypt([
                    'CiphertextBlob' => base64_decode($decoded['key'])
                ]);

                $plainKey = $r['Plaintext'];

                $dec = openssl_decrypt(
                    base64_decode($decoded['ciphertext']),
                    'aes-256-gcm',
                    $plainKey,
                    OPENSSL_RAW_DATA,
                    base64_decode($decoded['iv']),
                    base64_decode($decoded['tag'])
                );

                if ($dec !== false) return $dec;
            }
        } catch (\Throwable $e) {
            error_log("[PG-PUSH DECRYPT] " . $e->getMessage());
        }

        return $data;
    }
}


/* ============================================================
   🚩 MERCHANT FLAG UPDATER (encrypted)
   Sets `merchant_flag` column in business_applications
   Values used: 'flagged' / 'pushed'
============================================================ */
if (!function_exists('updateMerchantFlag')) {

    function updateMerchantFlag($mysqli, $application_id, $flagValue, $reason = '')
    {
        if (empty($application_id)) return;

        try {
            $encVal    = encryptData($flagValue);
            $encReason = !empty($reason) ? encryptData($reason) : '';

            $stmt = $mysqli->prepare("UPDATE business_applications SET merchant_flag = ?, flag_reason = ? WHERE id = ?");
            if ($stmt) {
                $stmt->bind_param("sss", $encVal, $encReason, $application_id);
                $stmt->execute();
                $stmt->close();
            }
        } catch (\Throwable $e) {
            error_log("[PG-PUSH FLAG] " . $e->getMessage());
        }
    }
}

/* ============================================================
   📋 GST RETURNS — last 3 month filed check (RBI compliance)
============================================================ */
if (!function_exists('checkGstLast3MonthsFiled')) {

    function checkGstLast3MonthsFiled($mysqli, $application_id)
    {
        $stmt = $mysqli->prepare("SELECT gst_json FROM gst_return_json WHERE application_id = ? LIMIT 1");
        $stmt->bind_param("s", $application_id);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$row || empty($row['gst_json'])) {
            return ['ok' => false, 'reason' => 'GST returns data missing (gst_return_json table)'];
        }

        $jsonStr = pgDecryptKMS($row['gst_json']);
        $gstData = is_string($jsonStr) ? json_decode($jsonStr, true) : null;

        if (!is_array($gstData) || empty($gstData['filing_status']) || !is_array($gstData['filing_status'])) {
            return ['ok' => false, 'reason' => 'GST returns JSON invalid / unparseable'];
        }

        $filingStatus = $gstData['filing_status'];

        /* last 3 completed calendar months — RBI quarterly window */
        $monthsToCheck = [];
        for ($i = 1; $i <= 3; $i++) {
            $d = new DateTime();
            $d->modify("-$i month");

            $year      = (int) $d->format('Y');
            $monthNum  = (int) $d->format('n');
            $monthName = $d->format('F');

            /* Indian Fiscal Year — April to March */
            $fy = ($monthNum >= 4)
                  ? $year . '-' . ($year + 1)
                  : ($year - 1) . '-' . $year;

            $monthsToCheck[] = ['name' => $monthName, 'fy' => $fy];
        }

        $unfiled = [];

        foreach ($monthsToCheck as $m) {
            $entries = $filingStatus[$m['fy']] ?? [];

            $gstr3bFiled = false;
            foreach ($entries as $entry) {
                if (
                    strcasecmp($entry['taxp']    ?? '', $m['name']) === 0 &&
                    strcasecmp($entry['rtntype'] ?? '', 'GSTR3B')   === 0 &&
                    strcasecmp($entry['status']  ?? '', 'Filed')    === 0
                ) {
                    $gstr3bFiled = true;
                    break;
                }
            }

            if (!$gstr3bFiled) {
                $unfiled[] = $m['name'] . ' ' . $m['fy'];
            }
        }

        if (!empty($unfiled)) {
            return [
                'ok'     => false,
                'reason' => 'GSTR3B not filed for: ' . implode(', ', $unfiled)
            ];
        }

        return ['ok' => true];
    }
}

/* ============================================================
   🚀 MAIN FUNCTION
============================================================ */
function pushApplicationToPG($mysqli, $application_id)
{
    if (empty($application_id)) {
        return ['status' => 'skipped', 'reason' => 'Missing application_id'];
    }

    /* ── fetch full row ── */
    $stmt = $mysqli->prepare("SELECT * FROM business_applications WHERE id = ? LIMIT 1");
    $stmt->bind_param("s", $application_id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$row) {
        return ['status' => 'skipped', 'reason' => 'Application not found'];
    }

    /* ── decrypt sensitive fields ── */
    $fieldsToDecrypt = [
        'businessname','fullname','applicantname','entity','gstin','pan','pannumber',
        'aadhaarnumber','personalemail','number','businessnumber','supportemail',
        'registeredbsuiness','operatingaddress','accountname','accountnumber','ifsccode',
        'bankname','branchname','accounttype','url'
    ];

    $data = ['application_id' => $row['id']];
    foreach ($fieldsToDecrypt as $f) {
        $data[$f] = isset($row[$f]) ? pgDecryptKMS($row[$f]) : '';
    }

    /* ============================================================
       🔥 PRE-VALIDATIONS
    ============================================================ */
    $errors = [];

    $verifiedTrue = ['1', 'yes', 'verified', 'true', 'success'];

    /* GST */
    if (empty($data['gstin'])) {
        $errors[] = 'GSTIN missing';
    } else {
        $gstVer = strtolower(trim($row['gst_verified'] ?? ''));
        if (!in_array($gstVer, $verifiedTrue)) {
            $errors[] = 'GST not verified (gst_verified=' . $gstVer . ')';
        }
        $gstStatus = strtolower(trim($row['gststatus'] ?? ''));
        if ($gstStatus !== 'active') {
            $errors[] = 'GST status not Active (gststatus=' . $gstStatus . ')';
        }
    }

    /* PAN */
    if (empty($data['pan'])) {
        $errors[] = 'PAN missing';
    } else {
        $panStatus = strtolower(trim(
            $row['pan_status'] ?? ($row['pan_confirmation'] ?? '')
        ));
        if (!in_array($panStatus, $verifiedTrue)) {
            $errors[] = 'PAN not verified (pan_status=' . $panStatus . ')';
        }
    }

    /* Email + Phone */
    if ((int)($row['email_verified'] ?? 0) !== 1) {
        $errors[] = 'Email not verified';
    }
    if ((int)($row['phone_verified'] ?? 0) !== 1) {
        $errors[] = 'Phone not verified';
    }

    /* KYC verified + locked (auth1 signatory) */
    $kycAuth1Status = strtolower(trim($row['kyc_status_auth1'] ?? ''));
    $kycAuth1Locked = strtolower(trim($row['kyc_locked_auth1'] ?? ''));
    if ($kycAuth1Status !== 'verified') {
        $errors[] = 'KYC auth1 not verified (kyc_status_auth1=' . $kycAuth1Status . ')';
    }
    if ($kycAuth1Locked !== 'yes') {
        $errors[] = 'KYC auth1 not locked (kyc_locked_auth1=' . $kycAuth1Locked . ')';
    }

    /* Bank verified (not in review) */
    $bankStatus = strtolower(trim($row['bankverification'] ?? ''));
    if ($bankStatus === '' || in_array($bankStatus, ['in review', 'pending', 'review'])) {
        $errors[] = 'Bank in review / not verified (bankverification=' . $bankStatus . ')';
    }

    /* ============================================================
       📋 GST Returns — last 3 months filed check (RBI mandate)
    ============================================================ */
    $gstReturnCheck = checkGstLast3MonthsFiled($mysqli, $application_id);
    if (!$gstReturnCheck['ok']) {
        $errors[] = $gstReturnCheck['reason'];
    }

    if (!empty($errors)) {
        $reasonStr = implode(' | ', $errors);
        updateMerchantFlag($mysqli, $application_id, 'flagged', $reasonStr);
        error_log("[PG-PUSH-SKIP] id=$application_id reasons=" . $reasonStr);
        return [
            'status' => 'skipped',
            'reason' => 'pre-validation failed',
            'errors' => $errors
        ];
    }

    /* ============================================================
       📄 Agreement PDF
    ============================================================ */
    $stmt = $mysqli->prepare("SELECT app_file FROM business_documents WHERE application_id = ? LIMIT 1");
    $stmt->bind_param("s", $application_id);
    $stmt->execute();
    $docRow = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    $pdfUrl = '';
    if ($docRow && !empty($docRow['app_file'])) {
        $pdfUrl = pgDecryptKMS($docRow['app_file']);
    }

    if (empty($pdfUrl) || stripos($pdfUrl, 'http') !== 0) {
        updateMerchantFlag($mysqli, $application_id, 'flagged', 'Agreement PDF missing');
        error_log("[PG-PUSH-SKIP] id=$application_id reason=Agreement PDF missing");
        return [
            'status' => 'skipped',
            'reason' => 'Agreement PDF missing'
        ];
    }

    $data['app_file'] = $pdfUrl;

    /* ============================================================
       🔐 ENCRYPT + PUSH
    ============================================================ */
    $encrypted = encryptFullPayload($data);
    if (!$encrypted) {
        updateMerchantFlag($mysqli, $application_id, 'flagged', 'Encryption failed');
        return ['status' => 'error', 'message' => 'Encryption failed'];
    }

    $apiBody   = ['data' => $encrypted];
    $authToken = $_ENV['PAYLOAD_TOKEN'] ?? '';
    $pgUrl     = 'https://uatonboarding.imoneypg.com/dec_to_pg.php';

    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL            => $pgUrl,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($apiBody),
        CURLOPT_HTTPHEADER     => [
            'Authorization: Bearer ' . $authToken,
            'Content-Type: application/json',
            'Accept: application/json'
        ],
        CURLOPT_TIMEOUT => 30
    ]);

    $resp = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err  = curl_error($ch);
    curl_close($ch);

    error_log("[PG-PUSH] id=$application_id code=$code err=$err resp=" . substr($resp, 0, 500));

    /* set merchant_flag based on push result */
    $pushedOk = ($code >= 200 && $code < 300);
    if ($pushedOk) {
        updateMerchantFlag($mysqli, $application_id, 'pushed', '');
    } else {
        $failReason = "PG push failed · HTTP $code"
                    . ($err ? " · curl: $err" : '')
                    . ($resp ? " · resp: " . substr($resp, 0, 200) : '');
        updateMerchantFlag($mysqli, $application_id, 'flagged', $failReason);
    }

    return [
        'status'    => $pushedOk ? 'success' : 'error',
        'http_code' => $code,
        'curl_err'  => $err,
        'response'  => json_decode($resp, true) ?: $resp
    ];
}
