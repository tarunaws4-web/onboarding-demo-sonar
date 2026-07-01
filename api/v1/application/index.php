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

/* ── Response ko categories me group karo ─────────────────────────────
   Saari values upar $data me already decrypt ho chuki hain — yahan sirf
   readable groups (signatory 1 / signatory 2 / business / bank ...) me
   reshape kar rahe hain. Koi field drop nahi hoti. */
$g = function (string $k) use ($data) { return $data[$k] ?? ''; };

$payload = [
    /* ── top-level meta ── */
    'application_id'       => $g('application_id'),
    'status'              => $g('status'),
    'onboarding_step'     => $g('onboarding_step'),
    'submitted_at'        => $g('submitted_at'),
    'created_at'          => $g('created_at'),
    'rejected_application'=> $g('rejected_application'),
    'rejection_reason'    => $g('rejection_reason'),

    /* ── business / entity ── */
    'business_details' => [
        'businessname'       => $g('businessname'),
        'entity'             => $g('entity'),
        'gstin'              => $g('gstin'),
        'pan'                => $g('pan'),
        'pannumber'          => $g('pannumber'),
        'business_pan_name'  => $g('business_pan_name'),
        'businessnumber'     => $g('businessnumber'),
        'supportemail'       => $g('supportemail'),
        'registeredbsuiness' => $g('registeredbsuiness'),
        'operatingaddress'   => $g('operatingaddress'),
        'url'                => $g('url'),
        'gststatus'          => $g('gststatus'),
        'gst_verified'       => $g('gst_verified'),
        'pan_status'         => $g('pan_status'),
        'pan_confirmation'   => $g('pan_confirmation'),
    ],

    /* ── signatory 1 (primary applicant) ── */
    'signatory_1_details' => [
        'fullname'      => $g('fullname'),
        'applicantname' => $g('applicantname'),
        'personalemail' => $g('personalemail'),
        'number'        => $g('number'),
        'aadhaarnumber' => $g('aadhaarnumber'),
        'pannumber'     => $g('pannumber'),
        'pep_flag'      => $g('merchant_pep_flag'),
        'kyc_status'    => $g('kyc_status_auth1'),
        'kyc_locked'    => $g('kyc_locked_auth1'),
    ],

    /* ── signatory 2 (additional / adn) ── */
    'signatory_2_details' => [
        'fullname'      => $g('fullnameadn'),
        'designation'   => $g('designationadn'),
        'number'        => $g('numberadn'),
        'personalemail' => $g('personalemailadn'),
        'aadhaarnumber' => $g('aadhaarnumberadn'),
        'pannumber'     => $g('pannumberadn'),
        'pep_flag'      => $g('merchant_pep_flag_adn'),
        'kyc_status'    => $g('kyc_status_auth2'),
        'kyc_locked'    => $g('kyc_locked_auth2'),
    ],

    /* ── bank ── */
    'bank_details' => [
        'accountname'      => $g('accountname'),
        'accountnumber'    => $g('accountnumber'),
        'ifsccode'         => $g('ifsccode'),
        'bankname'         => $g('bankname'),
        'branchname'       => $g('branchname'),
        'accounttype'      => $g('accounttype'),
        'bankverification' => $g('bankverification'),
    ],

    /* ── volume & projections ── */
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

    /* ── verification / risk flags ── */
    'verification' => [
        'email_verified'        => $g('email_verified'),
        'phone_verified'        => $g('phone_verified'),
        'gst_verified'          => $g('gst_verified'),
        'kycverification'       => $g('kycverification'),
        'documentsverification' => $g('documentsverification'),
        'merchant_flag'         => $g('merchant_flag'),
        'flag_reason'           => $g('flag_reason'),
    ],

    /* ── PG-side identifiers + push status ── */
    'pg_status' => [
        'pg_merchant_id'            => $g('pg_merchant_id'),
        'application_create_pg'     => $g('application_create_pg'),
        'application_create_pg_msg' => $g('application_create_pg_msg'),
        'application_create_pg_at'  => $g('application_create_pg_at'),
        'merchant_on_pg'            => $g('merchant_on_pg'),
        'merchant_on_pg_msg'        => $g('merchant_on_pg_msg'),
        'merchant_on_pg_at'         => $g('merchant_on_pg_at'),
    ],

    /* ── merchant account linkage ── */
    'merchant_account' => [
        'merchant_id_internal' => $data['merchant_id_internal'] ?? '',
        'merchant_email'       => $data['merchant_email'] ?? '',
        'merchant_phone'       => $data['merchant_phone'] ?? '',
    ],

    /* ── generated files ── */
    'files' => [
        'app_file'      => $g('app_file'),
        'agreement_pdf' => $g('agreement_pdf'),
        'gst_return'    => $data['gst_return'] ?? null,
    ],

    /* ── uploaded documents (unchanged) ── */
    'documents'              => $data['documents'] ?? [],
    'documents_verification' => $data['documents_verification'] ?? '',
];

/* ── timeline dates (started / submit / verified / approved / checker) ──
   $row me poori business_applications row hai (SELECT *), isliye ye columns
   yahin se nikaal rahe hain. Column-name variations ke liye fallback. */
$rowStr = function (string $k) use ($row) { return array_key_exists($k, $row) ? (string)$row[$k] : ''; };

$payload['timeline'] = [
    'started_at'   => $rowStr('started_at') ?: $rowStr('start_date'),
    'submitted_at' => $g('submitted_at'),
    'verified_at'  => $rowStr('verified_at'),
    'approved_at'  => $rowStr('approved_at'),
    'checker_at'   => $rowStr('checker_at'),
    'created_at'   => $g('created_at'),
];

/* ── maker-checker workflow (encrypted emails/comments → decrypt) ──
   maker   = jisne application approve/verify kiya (approved_by / created_by)
   checker = jisne checker-pass kiya (checker_by) + uska checklist */
$checklistRaw = $rowStr('checker_checklist');
$checklist    = $checklistRaw !== '' ? json_decode($checklistRaw, true) : null;

$payload['maker_checker'] = [
    'maker' => [
        'created_by'  => $safeDec($row['created_by']  ?? ''),
        'approved_by' => $safeDec($row['approved_by'] ?? ''),
        'approved_at' => $rowStr('approved_at'),
    ],
    'checker' => [
        'checker_status'  => $rowStr('checker_status'),
        'checker_by'      => $safeDec($row['checker_by'] ?? ''),
        'checker_at'      => $rowStr('checker_at'),
        'checker_comment' => $safeDec($row['checker_comment'] ?? ''),
    ],
    'checklist' => is_array($checklist) ? $checklist : [],
];

/* ── advance GST (Digio GST_ADVANCED — full saved response) ──
   gst_return upar decrypt ho ke $data['gst_return'] me aa chuka hai;
   yahan clear alias de rahe hain. */
$payload['advance_gst'] = $data['gst_return'] ?? null;

/* PEP full screening payload (best-effort) — respective signatory ke andar */
if (isset($data['pep_screening']))     $payload['signatory_1_details']['pep_screening'] = $data['pep_screening'];
if (isset($data['pep_screening_adn'])) $payload['signatory_2_details']['pep_screening'] = $data['pep_screening_adn'];

/* ── COMPLETE DUMP: business_applications ki HAR column, decrypted ──────
   Upar wale grouped fields readable views hain; ye `all_fields` poora raw
   set hai taaki DB ki koi bhi cheez (reason, comments, checker/maker
   status+comment, flags, dates, hashes — sab) response me miss na ho.
   $safeDec: encrypted value ho to decrypt, warna as-is. */
$allFields = [];
foreach ($row as $col => $val) {
    $allFields[$col] = $safeDec($val);
}

/* checker_checklist ko usable JSON me bhi de do (raw string ke saath) */
if (isset($allFields['checker_checklist']) && $allFields['checker_checklist'] !== '') {
    $__cl = json_decode((string)$allFields['checker_checklist'], true);
    if (is_array($__cl)) $allFields['checker_checklist_parsed'] = $__cl;
}

$payload['all_fields'] = $allFields;

sendJson(200, [
    'status'  => 'success',
    'payload' => $payload
]);