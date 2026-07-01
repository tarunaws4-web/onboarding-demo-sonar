<?php

require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../../../auth/kms/kms_config.php';
require_once __DIR__ . '/../../../auth/kms/kms_helper.php';
require_once __DIR__ . '/../../../lib/api_fetch_log.php';

session_start();

/* request context for the fetch-log (filled in as we resolve the merchant) */
$GLOBALS['__afl_appId'] = '';
$GLOBALS['__afl_pgId']  = '';
$GLOBALS['__afl_reqId'] = trim($_SERVER['HTTP_X_APPLICATION_ID'] ?? '');

function sendJson(int $code, array $body): void
{
    /* log EVERY hit (success or failure) before responding */
    global $mysqli;
    try {
        if (isset($mysqli) && $mysqli instanceof mysqli) {
            api_fetch_log_record($mysqli, [
                'application_id' => $GLOBALS['__afl_appId'] ?? '',
                'pg_merchant_id' => $GLOBALS['__afl_pgId'] ?? '',
                'status_code'    => $code,
                'result'         => (string)($body['status'] ?? ($code < 400 ? 'success' : 'error')),
                'message'        => (string)($body['message'] ?? ''),
                'req_app_id'     => $GLOBALS['__afl_reqId'] ?? '',
                'response'       => $body,
            ]);
        }
    } catch (\Throwable $e) { error_log('[api/v1/application log] ' . $e->getMessage()); }

    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function kmsDecrypt(string $data): string
{
    global $kmsClient;

    if (empty($data)) return '';

    $decoded = json_decode(base64_decode($data), true);

    if (!is_array($decoded) || !isset($decoded['key'], $decoded['ciphertext'], $decoded['iv'], $decoded['tag'])) {
        throw new \InvalidArgumentException('Invalid encrypted format');
    }

    $r = $kmsClient->decrypt([
        'CiphertextBlob' => base64_decode($decoded['key'])
    ]);

    $dec = openssl_decrypt(
        base64_decode($decoded['ciphertext']),
        'aes-256-gcm',
        $r['Plaintext'],
        OPENSSL_RAW_DATA,
        base64_decode($decoded['iv']),
        base64_decode($decoded['tag'])
    );

    if ($dec === false) throw new \RuntimeException('openssl_decrypt failed');

    return $dec;
}

/* ── only GET ── */
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendJson(405, ['status' => 'error', 'message' => 'Method Not Allowed']);
}

/* ============================================================
   1️⃣  AUTH — X-DATA-RETRIVE header → decrypt → AWS_KMS_ID match
============================================================ */
$encryptedToken = trim($_SERVER['HTTP_X_DATA_RETRIVE'] ?? '');

if (empty($encryptedToken)) {
    sendJson(401, ['status' => 'error', 'message' => 'X-DATA-RETRIVE header missing']);
}

try {
    $decryptedToken = kmsDecrypt($encryptedToken);
} catch (\Throwable $e) {
    error_log('[DEC-TO-PG] Token decrypt failed: ' . $e->getMessage());
    sendJson(401, ['status' => 'error', 'message' => $e->getMessage()]);
}

$awsKmsId = $_ENV['AWS_KMS_KEY_ID'] ?? '';

if (empty($awsKmsId) || !hash_equals($awsKmsId, $decryptedToken)) {
    error_log('[DEC-TO-PG] Token mismatch');
    sendJson(401, ['status' => 'error', 'message' => 'Unauthorized']);
}

/* ============================================================
   2️⃣  APPLICATION ID
============================================================ */
$application_id = trim($_SERVER['HTTP_X_APPLICATION_ID'] ?? '');

if (empty($application_id) || !preg_match('/^[a-zA-Z0-9_\-]+$/', $application_id)) {
    sendJson(400, ['status' => 'error', 'message' => 'X-Application-ID missing or invalid']);
}

// first decrypt pg_merchant_id

/* ============================================================
   3️⃣  DB SE FETCH + DECRYPT + BHEJO
============================================================ */
$stmt = $mysqli->prepare("SELECT * FROM business_applications WHERE pg_merchant_id = ? OR id = ? LIMIT 1");
if (!$stmt) {
    sendJson(500, ['status' => 'error', 'message' => 'DB error']);
}
$stmt->bind_param("ss", $application_id ,$application_id );
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$row) {
    sendJson(404, ['status' => 'error', 'message' => 'Application not found']);
}

/* fetch-log context — real ids now known */
$GLOBALS['__afl_appId'] = (string)($row['id'] ?? $application_id);
$GLOBALS['__afl_pgId']  = (string)($row['pg_merchant_id'] ?? '');

/* helper — safe-decrypt: if a value isn't a KMS envelope, return as-is. */
$safeDec = function ($v) {
    if ($v === null || $v === '') return '';
    if (!is_string($v))            return $v;
    try { return kmsDecrypt($v); } catch (\Throwable $e) { return $v; }
};

/* ── PII / business fields (KMS-encrypted in DB) ─────────────────────── */
$fieldsToSave = [
    'businessname', 'fullname', 'applicantname', 'entity',
    'gstin', 'pan', 'pannumber', 'aadhaarnumber',
    'personalemail', 'number', 'businessnumber', 'supportemail',
    'registeredbsuiness', 'operatingaddress',
    'accountname', 'accountnumber', 'ifsccode',
    'bankname', 'branchname', 'accounttype', 'url',
    /* 2nd signatory */
    'fullnameadn', 'designationadn', 'numberadn', 'personalemailadn',
    'aadhaarnumberadn', 'pannumberadn',
    /* business volume & projections */
    'totalvolume', 'numberofusers', 'sixmonthprojectionamount',
    'sixmonthprojectionuser', 'numoftransactions', 'disbursedamount',
    'mintransaction', 'maxtransaction', 'thresholdlimit',
];

$data = ['application_id' => $application_id];

foreach ($fieldsToSave as $field) {
    $data[$field] = isset($row[$field]) ? $safeDec($row[$field]) : '';
}

/* ── Status / verification flags (may be plain OR KMS-encrypted) ─────── */
$statusFields = [
    /* verification flags */
    'email_verified', 'phone_verified',
    'gst_verified', 'gststatus',
    'pan_status', 'pan_confirmation', 'business_pan_name',
    'kycverification', 'kyc_status_auth1', 'kyc_status_auth2',
    'kyc_locked_auth1', 'kyc_locked_auth2',
    'bankverification', 'documentsverification',
    /* PEP screening flags (both signatories) */
    'merchant_pep_flag', 'merchant_pep_flag_adn',
    /* admin flag / rejection */
    'merchant_flag', 'flag_reason',
    'rejected_application', 'rejection_reason',
    /* timeline */
    'onboarding_step', 'submitted_at', 'created_at',
    'status',
    /* PG-side identifiers + push status */
    'pg_merchant_id',
    'application_create_pg', 'application_create_pg_msg', 'application_create_pg_at',
    'merchant_on_pg',        'merchant_on_pg_msg',        'merchant_on_pg_at',
];

foreach ($statusFields as $f) {
    if (!array_key_exists($f, $row)) { $data[$f] = ''; continue; }
    $data[$f] = $safeDec($row[$f]);
}

/* ── Agreement PDF ───────────────────────────────────────────────────
   Prefer business_documents.app_file; fallback business_applications.app_url
   (merchant final-submit auto-PDF). Multi-pass decrypt handles legacy
   double-encrypted rows. Failures are error_logged (not silently blanked). */
/* ⚠️ IMPORTANT: caller may pass pg_merchant_id (e.g. SP4487) — the REAL
   application id is $row['id']. business_documents is keyed on that. */
$realAppId = (string)($row['id'] ?? $application_id);

$pdfRaw = '';
$pdfStmt = $mysqli->prepare("SELECT app_file FROM business_documents WHERE application_id = ? LIMIT 1");
if ($pdfStmt) {
    $pdfStmt->bind_param("s", $realAppId);
    $pdfStmt->execute();
    $pdfRow = $pdfStmt->get_result()->fetch_assoc();
    $pdfStmt->close();
    $pdfRaw = (string)($pdfRow['app_file'] ?? '');
}
if ($pdfRaw === '') {
    /* fallback: app_url — already in $row (SELECT * fetched the whole row) */
    $pdfRaw = (string)($row['app_url'] ?? '');
}

$pdfUrl = '';
if ($pdfRaw !== '') {
    /* multi-pass — peels accidental double encryption */
    $val = $pdfRaw;
    for ($i = 0; $i < 3; $i++) {
        $next = $safeDec($val);
        if (!is_string($next) || $next === $val) break;
        $val = $next;
        if (stripos($val, 'http') === 0) break;
    }
    if (stripos((string)$val, 'http') === 0) {
        $pdfUrl = $val;
    } else {
        error_log('[api/v1/application] app_file decrypt FAILED for ' . $realAppId
                . ' — stored value present but not a URL after decrypt (len=' . strlen($pdfRaw) . ')');
    }
}
$data['app_file']        = $pdfUrl;
$data['agreement_pdf']   = $data['app_file'];   /* alias for clarity */

/* ── GST returns (encrypted JSON blob in gst_return_json table) ────── */
/* ⚠️ gst_return_json real application id ($row['id']) par keyed hai, pg_merchant_id par nahi */
$gstStmt = $mysqli->prepare("SELECT gst_json FROM gst_return_json WHERE application_id = ? LIMIT 1");
if ($gstStmt) {
    $gstStmt->bind_param("s", $realAppId);
    $gstStmt->execute();
    $gstRow = $gstStmt->get_result()->fetch_assoc();
    $gstStmt->close();
    $gstReturn = null;
    if ($gstRow && !empty($gstRow['gst_json'])) {
        $rawGst = $safeDec($gstRow['gst_json']);
        $parsed = is_string($rawGst) ? json_decode($rawGst, true) : null;
        $gstReturn = is_array($parsed) ? $parsed : $rawGst;   /* fallback to raw */
    }
    $data['gst_return'] = $gstReturn;
}

/* ── PEP screening full payload (may live in a separate table; best-effort) ── */
foreach (['pep_screening', 'pep_screening_adn'] as $col) {
    if (array_key_exists($col, $row)) {
        $raw = $safeDec($row[$col] ?? '');
        $parsed = is_string($raw) ? json_decode($raw, true) : null;
        $data[$col] = is_array($parsed) ? $parsed : $raw;
    }
}

/* ── Merchant account snapshot (email/phone/password are all on merchant_info,
      but we keep this endpoint identity-friendly — only surface the
      merchant_id linkage here, not credentials) ───────────────────────── */
$miStmt = $mysqli->prepare("SELECT merchant_id, email, phone FROM merchant_info WHERE application_id = ? LIMIT 1");
if ($miStmt) {
    $miStmt->bind_param("s", $application_id);
    $miStmt->execute();
    $miRow = $miStmt->get_result()->fetch_assoc();
    $miStmt->close();
    if ($miRow) {
        $data['merchant_id_internal'] = $miRow['merchant_id'];
        $data['merchant_email']       = strtolower($safeDec($miRow['email'] ?? ''));
        $data['merchant_phone']       = $safeDec($miRow['phone'] ?? '');
    }
}

/* ── Documents list (business_documents ki saari uploaded files) ──────
   Har value ek S3 URL hai jo KMS-encrypted store hoti hai — app_file ki
   tarah multi-pass decrypt karke plain https URL nikaalte hain.
   [label, category] map se response readable + groupable ban jaata hai. */
$docLabels = [
    /* signatory 1 */
    'photograph'            => ['Signatory 1 Photograph',       'signatory_1'],
    'aadhaarfile'           => ['Signatory 1 Aadhaar',          'signatory_1'],
    'personalpanfile'       => ['Signatory 1 PAN',              'signatory_1'],
    'addressfile'           => ['Signatory 1 Address Proof',    'signatory_1'],
    'signatorysignfile'     => ['Signatory 1 Signature',        'signatory_1'],
    /* signatory 2 (adn) */
    'signatoryphotoadnfile' => ['Signatory 2 Photograph',       'signatory_2'],
    'aadhaaradnfile'        => ['Signatory 2 Aadhaar',          'signatory_2'],
    'personalpanadnfile'    => ['Signatory 2 PAN',              'signatory_2'],
    'addressadnfile'        => ['Signatory 2 Address Proof',    'signatory_2'],
    'signatorysignadnfile'  => ['Signatory 2 Signature',        'signatory_2'],
    /* business / entity */
    'businesspanfile'       => ['Business PAN',                 'business'],
    'gstinfile'             => ['GSTIN Certificate',            'business'],
    'coifile'               => ['Certificate of Incorporation', 'business'],
    'moafile'               => ['MOA',                          'business'],
    'aoafile'               => ['AOA',                          'business'],
    'brfile'                => ['Board Resolution',             'business'],
    'udyamfile'             => ['Udyam Certificate',            'business'],
    'bofile'                => ['Beneficial Owner Declaration', 'business'],
    'rentfile'              => ['Rent Agreement / Address',     'business'],
    'annexurebfile'         => ['Annexure B',                   'business'],
    /* bank */
    'cancelledchequefile'   => ['Cancelled Cheque',            'bank'],
    /* generated */
    'app_file'              => ['Application PDF',               'application'],
];

$documents = [];
$docStmt = $mysqli->prepare("SELECT * FROM business_documents WHERE application_id = ? LIMIT 1");
if ($docStmt) {
    $docStmt->bind_param("s", $realAppId);
    $docStmt->execute();
    $docRow = $docStmt->get_result()->fetch_assoc();
    $docStmt->close();

    if ($docRow) {
        foreach ($docLabels as $col => $meta) {
            [$label, $category] = $meta;
            $raw = (string)($docRow[$col] ?? '');
            $url = '';
            if ($raw !== '') {
                $val = $raw;
                for ($i = 0; $i < 3; $i++) {          /* peel double-encryption */
                    $next = $safeDec($val);
                    if (!is_string($next) || $next === $val) break;
                    $val = $next;
                    if (stripos($val, 'http') === 0) break;
                }
                if (stripos((string)$val, 'http') === 0) $url = $val;
            }
            $documents[] = [
                'key'      => $col,
                'label'    => $label,
                'category' => $category,
                'uploaded' => $url !== '',
                'url'      => $url,
            ];
        }
    }
}
$data['documents']              = $documents;
$data['documents_verification'] = $data['documentsverification'] ?? '';

/* ═══════════════════════════════════════════════════════════════════════
   RESPONSE — sab kuch clean nested sections me. Har cheez apne section ke
   andar (bewajah bahar kuch nahi). Digio KID / RID / raw base64 response
   intentionally EXCLUDE — sirf kaam ki extracted KYC info bhej rahe hain.
   ═══════════════════════════════════════════════════════════════════════ */

/* poori business_applications row ko ek baar decrypt kar lo */
$dec = [];
foreach ($row as $k => $v) { $dec[$k] = $safeDec($v); }

$g = function (string $k) use ($data) { return $data[$k] ?? ''; };          /* already-decrypted PII ($data) */
$d = function (string $k) use ($dec)  { return $dec[$k]  ?? ''; };          /* full decrypted row ($dec)     */

/* plain JSON columns (pg/pep/bank responses) → array me parse */
$J = function (string $k) use ($dec) {
    $v = $dec[$k] ?? '';
    if (!is_string($v) || $v === '') return null;
    $p = json_decode($v, true);
    return is_array($p) ? $p : $v;
};

/* "verified?" boolean helper */
$isVer = function ($v) {
    return in_array(strtolower(trim((string)$v)), ['verified', 'yes', 'approved', 'valid', 'active'], true);
};

$payload = [

    /* ── APPLICATION (meta / lifecycle) ── */
    'application' => [
        'application_id'        => $g('application_id'),
        'internal_id'           => (string)($row['id'] ?? ''),
        'status'                => $d('status'),
        'comment'               => $d('coment'),
        'onboarding_step'       => $d('onboarding_step'),
        'flow_step'             => $d('flow_step'),
        'admin_step'            => $d('admin_step'),
        'is_test'               => $d('is_test'),
        'is_prepaid'            => $d('is_prepaid'),
        'is_channel'            => (int)($row['is_channel'] ?? 0),
        'started_at'            => $d('started_at'),
        'submitted_at'          => $d('submitted_at'),
        'created_at'            => $d('created_at'),
        'final_submit_at'       => $d('final_submit_at'),
        'final_submit_response' => $J('final_submit_response'),
    ],

    /* ── BUSINESS DETAILS ── */
    'business_details' => [
        'businessname'        => $g('businessname'),
        'entity'              => $g('entity'),
        'doi'                 => $d('doi'),
        'nob'                 => $d('nob'),
        'businesscategory'    => $d('businesscategory'),
        'businesssubcategory' => $d('businesssubcategory'),
        'gstin'               => $g('gstin'),
        'gststatus'           => $d('gststatus'),
        'gst_verified'        => $d('gst_verified'),
        'pan'                 => $g('pan'),
        'pannumber'           => $g('pannumber'),
        'business_pan_name'   => $d('business_pan_name'),
        'pan_status'          => $d('pan_status'),
        'pan_confirmation'    => $d('pan_confirmation'),
        'pan_verified_at'     => $d('pan_verified_at'),
        'businessnumber'      => $g('businessnumber'),
        'alternnumber'        => $d('alternnumber'),
        'supportemail'        => $g('supportemail'),
        'registeredbsuiness'  => $g('registeredbsuiness'),
        'operatingaddress'    => $g('operatingaddress'),
        'placevalue'          => $d('placevalue'),
        'url'                 => $g('url'),
        'appurl1'             => $d('appurl1'),
        'appurl2'             => $d('appurl2'),
        'otherurl'            => $d('otherurl'),
    ],

    /* ── SIGNATORY 1 (primary applicant) ── */
    'signatory_1' => [
        'fullname'       => $g('fullname'),
        'applicantname'  => $g('applicantname'),
        'designation'    => $d('designation'),
        'designation_by' => $safeDec($row['designation_by'] ?? ''),
        'designation_at' => $d('designation_at'),
        'number'         => $g('number'),
        'personalemail'  => $g('personalemail'),
        'email_verified' => (int)($dec['email_verified'] ?? 0),
        'phone_verified' => (int)($dec['phone_verified'] ?? 0),
        'aadhaarnumber'  => $g('aadhaarnumber'),
        'pannumber'      => $g('pannumber'),
        'kyc' => [
            'verified'     => $isVer($d('kyc_status_auth1')) || $isVer($d('digio_status1')),
            'status'       => $d('kyc_status_auth1'),
            'digio_status' => $d('digio_status1'),
            'type'         => $d('kyc_type'),
            'locked'       => $d('kyc_locked_auth1'),
            'updated_at'   => $d('kyc_updated_at'),
            'fetched_at'   => $d('kyc_fetched_at1'),
            'dob'          => $d('dob_auth1'),
            'gender'       => $d('gender_auth1'),
            'father_name'  => $d('fathername_auth1'),
            'address'      => $d('address_auth1'),
        ],
        'pep' => [
            'flag'       => $d('merchant_pep_flag'),
            'found'      => $d('merchant_pep_found'),
            'risk'       => $d('merchant_pep_risk'),
            'alerts'     => $d('merchant_pep_alerts'),
            'score'      => $d('merchant_pep_score'),
            'checked_at' => $d('merchant_pep_checked_at'),
            'result'     => $J('merchant_pep_response'),
        ],
    ],

    /* ── SIGNATORY 2 (additional signatory / adn) ── */
    'signatory_2' => [
        'fullname'       => $g('fullnameadn'),
        'designation'    => $d('designationadn'),
        'designation_by' => $safeDec($row['designationadn_by'] ?? ''),
        'designation_at' => $d('designationadn_at'),
        'number'         => $g('numberadn'),
        'personalemail'  => $g('personalemailadn'),
        'aadhaarnumber'  => $g('aadhaarnumberadn'),
        'pannumber'      => $g('pannumberadn'),
        'kyc' => [
            'verified'     => $isVer($d('kyc_status_auth2')) || $isVer($d('digio_status2')),
            'status'       => $d('kyc_status_auth2'),
            'digio_status' => $d('digio_status2'),
            'type'         => $d('kyc_type2'),
            'locked'       => $d('kyc_locked_auth2'),
            'updated_at'   => $d('kyc_update_at2'),
            'fetched_at'   => $d('kyc_fetched_at2'),
            'dob'          => $d('dob_auth2'),
            'gender'       => $d('gender_auth2'),
            'father_name'  => $d('fathername_auth2'),
            'address'      => $d('address_auth2'),
        ],
        'pep' => [
            'flag'       => $d('merchant_pep_flag_adn'),
            'found'      => $d('merchant_pep_found_adn'),
            'risk'       => $d('merchant_pep_risk_adn'),
            'alerts'     => $d('merchant_pep_alerts_adn'),
            'score'      => $d('merchant_pep_score_adn'),
            'checked_at' => $d('merchant_pep_checked_at_adn'),
            'result'     => $J('merchant_pep_response_adn'),
        ],
    ],

    /* ── BANK — PRIMARY ── */
    'bank_primary' => [
        'accountname'      => $g('accountname'),
        'accountnumber'    => $g('accountnumber'),
        'ifsccode'         => $g('ifsccode'),
        'bankname'         => $g('bankname'),
        'branchname'       => $g('branchname'),
        'accounttype'      => $g('accounttype'),
        'bankverification' => $d('bankverification'),
        'bankcomment'      => $d('bankcomment'),
        'bankeject'        => $d('bankeject'),
        'added_by'         => $safeDec($row['bank_added_by'] ?? ''),
        'added_at'         => $d('bank_added_at'),
        'verified_at'      => $d('bank_verify_at'),
        'verify_response'  => $J('bank_verify_resp'),
    ],

    /* ── BANK — SECONDARY (adn: kisne add kiya, kya info) ── */
    'bank_secondary' => [
        'accountname'      => $d('accountnameadn'),
        'accountnumber'    => $d('accountnumberadn'),
        'ifsccode'         => $d('ifsccodeadn'),
        'bankname'         => $d('banknameadn'),
        'branchname'       => $d('branchnameadn'),
        'accounttype'      => $d('accounttypeadn'),
        'bankverification' => $d('bankverificationadn'),
        'reason'           => $d('bank_reason_adn'),
        'locked'           => $d('bank_locked_adn'),
        'eject'            => $d('bankejectadn'),
        'added_by'         => $safeDec($row['bank_added_by_adn'] ?? ''),
        'added_at'         => $d('bank_added_at_adn'),
        'verified_at'      => $d('bank_verify_at_adn'),
        'verify_response'  => $J('bank_verify_resp_adn'),
    ],

    /* ── BUSINESS VOLUME / PROJECTIONS ── */
    'business_volume' => [
        'totalvolume'              => $g('totalvolume'),
        'numberofusers'            => $g('numberofusers'),
        'sixmonthprojectionamount' => $g('sixmonthprojectionamount'),
        'sixmonthprojectionuser'   => $g('sixmonthprojectionuser'),
        'numoftransactions'        => $g('numoftransactions'),
        'disbursedamount'          => $g('disbursedamount'),
        'mintransaction'           => $g('mintransaction'),
        'maxtransaction'           => $g('maxtransaction'),
        'thresholdlimit'           => $g('thresholdlimit'),
    ],

    /* ── VERIFICATION SUMMARY (+ section comments) ── */
    'verification' => [
        'email_verified'        => (int)($dec['email_verified'] ?? 0),
        'phone_verified'        => (int)($dec['phone_verified'] ?? 0),
        'gst_verified'          => $d('gst_verified'),
        'kycverification'       => $d('kycverification'),
        'kyccomment'            => $d('kyccomment'),
        'documentsverification' => $d('documentsverification'),
        'documentscomment'      => $d('documentscomment'),
        'bankverification'      => $d('bankverification'),
        'bankcomment'           => $d('bankcomment'),
    ],

    /* ── FLAG (risk decision + reason) ── */
    'flag' => [
        'merchant_flag' => $d('merchant_flag'),
        'flag_reason'   => $d('flag_reason'),
        'flag_by'       => $safeDec($row['flag_by'] ?? ''),
        'flag_at'       => $d('flag_at'),
    ],

    /* ── MAKER (jisne banaya / approve kiya) ── */
    'maker' => [
        'created_by'        => $safeDec($row['created_by'] ?? ''),
        'approved_by'       => $safeDec($row['approved_by'] ?? ''),
        'approved_at'       => $d('approved_at'),
        'merchant_on_pg_by' => $safeDec($row['merchant_on_pg_by'] ?? ''),
    ],

    /* ── CHECKER (maker-checker verification + checklist) ── */
    'checker' => [
        'status'     => $d('checker_status'),
        'checked_by' => $safeDec($row['checker_by'] ?? ''),
        'checked_at' => $d('checker_at'),
        'comment'    => $safeDec($row['checker_comment'] ?? ''),
        'checklist'  => (function () use ($dec) {
            $raw = (string)($dec['checker_checklist'] ?? '');
            $p = $raw !== '' ? json_decode($raw, true) : null;
            return is_array($p) ? $p : [];
        })(),
    ],

    /* ── REJECTION / DELETION ── */
    'rejection' => [
        'rejected'         => $d('rejected_application'),
        'rejected_by'      => $safeDec($row['rejected_by_admin'] ?? ''),
        'rejected_at'      => $d('rejected_at'),
        'rejection_reason' => $d('rejection_reason'),
        'deleted_by'       => $safeDec($row['deleted_by'] ?? ''),
        'deleted_at'       => $d('deleted_at'),
    ],

    /* ── CONSENTS ── */
    'consents' => [
        'annexureb_consent'    => $d('annexureb_consent'),
        'annexureb_consent_at' => $d('annexureb_consent_at'),
        'gst_declaration'      => $d('gst_declaration'),
        'gst_declaration_at'   => $d('gst_declaration_at'),
    ],

    /* ── PG PUSH STATUS (full parsed responses) ── */
    'pg_status' => [
        'pg_merchant_id'                 => $d('pg_merchant_id'),
        'application_create_pg'          => $d('application_create_pg'),
        'application_create_pg_msg'      => $d('application_create_pg_msg'),
        'application_create_pg_at'       => $d('application_create_pg_at'),
        'application_create_pg_response' => $J('application_create_pg_response'),
        'merchant_on_pg'                 => $d('merchant_on_pg'),
        'merchant_on_pg_msg'             => $d('merchant_on_pg_msg'),
        'merchant_on_pg_at'              => $d('merchant_on_pg_at'),
        'merchant_on_pg_by'              => $safeDec($row['merchant_on_pg_by'] ?? ''),
        'merchant_on_pg_response'        => $J('merchant_on_pg_response'),
    ],

    /* ── GST RETURN (advance GST — decrypted full) ── */
    'gst_return' => $data['gst_return'] ?? null,

    /* ── FILES ── */
    'files' => [
        'app_file'      => $g('app_file'),
        'agreement_pdf' => $g('agreement_pdf'),
        'app_url'       => $d('app_url'),
    ],

    /* ── DOCUMENTS ── */
    'documents'              => $data['documents'] ?? [],
    'documents_verification' => $data['documents_verification'] ?? '',
];

/* ═══ CHANNEL PARTNER + SUB-MERCHANTS ═══
   is_channel=1 → ye khud ek channel partner hai. Sub-merchants merchant_info
   me parent_channel_code = is channel ke channel_code se linked hote hain. */
$channelCode = (string)($dec['channel_code'] ?? '');
$isChannel   = (int)($row['is_channel'] ?? 0) === 1;

$subMerchants = [];
if ($isChannel && $channelCode !== '') {
    $cst = $mysqli->prepare(
        "SELECT merchant_id, application_id, username, email, phone
           FROM merchant_info
          WHERE parent_channel_code = ?
       ORDER BY merchant_id DESC LIMIT 500"
    );
    if ($cst) {
        $cst->bind_param("s", $channelCode);
        $cst->execute();
        $cres = $cst->get_result();
        while ($r2 = $cres->fetch_assoc()) {
            $subMerchants[] = [
                'merchant_id'    => $r2['merchant_id'],
                'application_id' => $r2['application_id'],
                'username'       => $safeDec($r2['username'] ?? ''),
                'email'          => strtolower($safeDec($r2['email'] ?? '')),
                'phone'          => $safeDec($r2['phone'] ?? ''),
            ];
        }
        $cst->close();
    }
}

$payload['channel_partner'] = [
    'is_channel'           => $isChannel,
    'channel_code'         => $channelCode,
    'channel_display_name' => $safeDec($row['channel_display_name'] ?? ''),
    'channel_status'       => $d('channel_status'),
    'enabled_at'           => $d('channel_enabled_at'),
    'enabled_by'           => $safeDec($row['channel_enabled_by'] ?? ''),
    'sub_merchant_count'   => count($subMerchants),
    'sub_merchants'        => $subMerchants,
];

/* ═══ MERCHANT INFO (poora account section; password/session/hash skip) ═══ */
$merchantInfo = [];
$miFull = null;
foreach ([$realAppId, $application_id] as $__mid) {
    $st = $mysqli->prepare("SELECT * FROM merchant_info WHERE application_id = ? LIMIT 1");
    if (!$st) continue;
    $st->bind_param("s", $__mid);
    $st->execute();
    $miFull = $st->get_result()->fetch_assoc();
    $st->close();
    if ($miFull) break;
}
if ($miFull) {
    $miSkip = ['password', 'session_token'];
    foreach ($miFull as $k => $v) {
        if (in_array($k, $miSkip, true)) continue;
        if (substr($k, -5) === '_hash') continue;      /* HMAC lookup cols — koi readable value nahi */
        $merchantInfo[$k] = $safeDec($v);
    }
}
$payload['merchant_info'] = $merchantInfo;

sendJson(200, [
    'status'  => 'success',
    'payload' => $payload
]);