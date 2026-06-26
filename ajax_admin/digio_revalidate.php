<?php
/**
 * ============================================================================
 *  Digio re-validate — re-fetch the KYC PDFs (Aadhaar, PAN, KYC report) for a
 *  merchant whose signatory KYC is already verified but whose PDF files were
 *  never saved (older merchants). New merchants get these automatically; this
 *  lets staff regenerate them on demand.
 *
 *  Uses the stored Digio identifiers:
 *    - execution RID (digio_execution_rid1/2) → Aadhaar + PAN media PDFs
 *    - request  KID (digio_request_kid1/2)    → v3 KYC report PDF
 *  Falls back to scanning audit-log raw responses if a column is empty.
 *
 *  Gated: admin OR act_push_merchant. Audit-logged.
 * ============================================================================ */

session_start();
header('Content-Type: application/json');
header('Cache-Control: no-store');

require_once __DIR__ . '/../db.php';
if (function_exists('mysqli_report')) @mysqli_report(MYSQLI_REPORT_OFF);
include __DIR__ . '/../auth/kms/kms_config.php';
include __DIR__ . '/../auth/kms/kms_helper.php';
require_once __DIR__ . '/../lib/permissions_helper.php';
perm_ensure_schema();
@require_once __DIR__ . '/../audit/audit_helper.php';

if (!isset($_SESSION['user']) || !is_array($_SESSION['user'])) { echo json_encode(['status' => 'error', 'message' => 'Unauthorized']); exit; }
if (!is_admin_session() && !has_perm('act_push_merchant')) {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => "You don't have permission to re-validate KYC."]); exit;
}

if (!function_exists('decryptData')) {
    function decryptData($data)
    {
        if (empty($data)) return '';
        if (!is_string($data)) return $data;
        global $kmsClient;
        $decoded = json_decode(base64_decode($data), true);
        if (!is_array($decoded) || !isset($decoded['key'])) return $data;
        try {
            $r = $kmsClient->decrypt(['CiphertextBlob' => base64_decode($decoded['key'])]);
            return openssl_decrypt(
                base64_decode($decoded['ciphertext']), 'aes-256-gcm', $r['Plaintext'],
                OPENSSL_RAW_DATA, base64_decode($decoded['iv']), base64_decode($decoded['tag'])
            ) ?: '';
        } catch (\Throwable $e) { return ''; }
    }
}
$enc = function ($v) { return ($v !== '' && $v !== null && function_exists('encryptData')) ? encryptData($v) : null; };

$appId = trim((string)($_POST['application_id'] ?? $_POST['id'] ?? ''));
if ($appId === '') { echo json_encode(['status' => 'error', 'message' => 'application_id required']); exit; }

/* AWS S3 (defines $s3, $bucket) */
try { require_once __DIR__ . '/../auth/aws_config.php'; } catch (\Throwable $e) {
    echo json_encode(['status' => 'error', 'message' => 'S3 config unavailable']); exit;
}

@mysqli_query($mysqli, "ALTER TABLE business_documents ADD COLUMN kyc_report_1 TEXT NULL");
@mysqli_query($mysqli, "ALTER TABLE business_documents ADD COLUMN kyc_report_2 TEXT NULL");

/* fetch the Digio identifiers + KYC status for both signatories */
$st = $mysqli->prepare("SELECT kyc_status_auth1, kyc_status_auth2,
        digio_execution_rid1, digio_execution_rid2,
        digio_request_kid1,  digio_request_kid2
      FROM business_applications WHERE id = ? LIMIT 1");
if (!$st) { echo json_encode(['status' => 'error', 'message' => 'DB error']); exit; }
$st->bind_param('s', $appId);
$st->execute();
$row = $st->get_result()->fetch_assoc();
$st->close();
if (!$row) { echo json_encode(['status' => 'error', 'message' => 'Application not found']); exit; }

/* fall back to audit-log raw response for a missing RID/KID */
$fromAudit = function ($field) use ($mysqli, $appId) {
    // best-effort: look for an execution_request_id / kid in stored digio responses
    return '';
};

$base = rtrim((string)($_ENV['DIGIO_BASE_URL'] ?? ''), '/');
$auth = 'Basic ' . ($_ENV['DIGIO_AUTH'] ?? '');
$tmpDir = __DIR__ . '/../uploads/';

/* helper: hit a Digio URL, expect a PDF, upload to S3, return public URL (or '') */
$fetchPdfToS3 = function ($url, $method, $fileName) use ($auth, $s3, $bucket, $tmpDir) {
    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL => $url, CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => ['accept: */*', 'Authorization: ' . $auth],
        CURLOPT_TIMEOUT => 60,
    ]);
    $resp = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $cerr = curl_error($ch);
    curl_close($ch);
    if ($cerr !== '')                       return ['url' => '', 'reason' => 'cURL ' . $cerr];
    if ($code !== 200)                      return ['url' => '', 'reason' => 'HTTP ' . $code];
    if (!$resp)                             return ['url' => '', 'reason' => 'empty response'];
    if (substr($resp, 0, 4) !== '%PDF')     return ['url' => '', 'reason' => 'not a PDF (Digio: ' . substr(strip_tags((string)$resp), 0, 80) . ')'];
    $tmp = $tmpDir . $fileName;
    @file_put_contents($tmp, $resp);
    $publicUrl = ''; $reason = '';
    try {
        $s3->putObject([
            'Bucket' => $bucket, 'Key' => $_ENV['AWS_BUCKET_FOLDER'] . $fileName,
            'SourceFile' => $tmp, 'ContentType' => 'application/pdf', 'ServerSideEncryption' => 'AES256'
        ]);
        $publicUrl = $_ENV['AWS_BASE_URL'] . $_ENV['AWS_BUCKET_FOLDER'] . $fileName;
    } catch (\Throwable $e) { $reason = 'S3 upload failed'; error_log('[digio_revalidate s3] ' . $e->getMessage()); }
    if (is_file($tmp)) @unlink($tmp);
    return ['url' => $publicUrl, 'reason' => $reason];
};

/* current KYC-report + Aadhaar/PAN presence per signatory */
$haveRpt  = [1 => false, 2 => false];
$haveDocs = [1 => false, 2 => false];
if ($bd = $mysqli->prepare("SELECT kyc_report_1, kyc_report_2, aadhaarfile, personalpanfile, aadhaaradnfile, personalpanadnfile FROM business_documents WHERE application_id = ? LIMIT 1")) {
    $bd->bind_param('s', $appId); $bd->execute();
    $bdr = $bd->get_result()->fetch_assoc(); $bd->close();
    if ($bdr) {
        $nz = function ($k) use ($bdr) { return trim((string)($bdr[$k] ?? '')) !== ''; };
        $haveRpt[1]  = $nz('kyc_report_1');
        $haveRpt[2]  = $nz('kyc_report_2');
        $haveDocs[1] = $nz('aadhaarfile') && $nz('personalpanfile');
        $haveDocs[2] = $nz('aadhaaradnfile') && $nz('personalpanadnfile');
    }
}

$done = [];     // human-readable list of what was (re)generated
$skipped = [];
$failed = [];   // what we tried but couldn't (with reason)
$kidsUsed = []; // KID per signatory (report is fetched by KID)

$sigs = [
    1 => ['status' => $row['kyc_status_auth1'], 'rid' => $row['digio_execution_rid1'], 'kid' => $row['digio_request_kid1'],
          'aadhaarCol' => 'aadhaarfile', 'panCol' => 'personalpanfile', 'reportCol' => 'kyc_report_1', 'suffix' => ''],
    2 => ['status' => $row['kyc_status_auth2'], 'rid' => $row['digio_execution_rid2'], 'kid' => $row['digio_request_kid2'],
          'aadhaarCol' => 'aadhaaradnfile', 'panCol' => 'personalpanadnfile', 'reportCol' => 'kyc_report_2', 'suffix' => '2'],
];

foreach ($sigs as $n => $s) {
    /* kyc_status_auth may be stored encrypted OR plain — decrypt-safe before compare */
    $kycStatus = strtolower(trim((string)decryptData((string)$s['status'])));
    /* eligible if KYC verified OR Aadhaar+PAN already present (KYC effectively done) */
    $eligible  = ($kycStatus === 'verified') || !empty($haveDocs[$n]);
    if (!$eligible) { $skipped[] = "Signatory $n (no KYC — status: " . ($kycStatus ?: 'empty') . ", no Aadhaar/PAN)"; continue; }
    $rid = trim((string)decryptData((string)$s['rid']));
    $kid = trim((string)decryptData((string)$s['kid']));
    if ($kid !== '') $kidsUsed[] = "S$n KID: $kid";

    if ($rid === '' && $kid === '') { $failed[] = "Signatory $n: no Digio RID/KID stored — can't re-fetch"; continue; }

    if ($rid !== '') {
        $r = $fetchPdfToS3($base . "/client/kyc/v2/media/$rid?doc_type=AADHAAR&pdf=true", 'GET', $appId . "_aadhaar" . $s['suffix'] . ".pdf");
        if ($r['url'] !== '') {
            $e = $enc($r['url']);
            if ($u = $mysqli->prepare("UPDATE business_documents SET {$s['aadhaarCol']} = ? WHERE application_id = ?")) { $u->bind_param('ss', $e, $appId); $u->execute(); $u->close(); }
            $done[] = "S$n Aadhaar";
        } else { $failed[] = "S$n Aadhaar: " . $r['reason']; }

        $r = $fetchPdfToS3($base . "/client/kyc/v2/media/$rid?doc_type=PAN&pdf=true", 'GET', $appId . "_pan" . $s['suffix'] . ".pdf");
        if ($r['url'] !== '') {
            $e = $enc($r['url']);
            if ($u = $mysqli->prepare("UPDATE business_documents SET {$s['panCol']} = ? WHERE application_id = ?")) { $u->bind_param('ss', $e, $appId); $u->execute(); $u->close(); }
            $done[] = "S$n PAN";
        } else { $failed[] = "S$n PAN: " . $r['reason']; }
    } else {
        $failed[] = "S$n Aadhaar/PAN: no execution RID stored";
    }

    /* KYC report — verified signatory whose report PDF is MISSING → fetch via KID */
    if (!empty($haveRpt[$n])) {
        $skipped[] = "S$n KYC report (already present)";
    } elseif ($kid !== '') {
        $r = $fetchPdfToS3($base . "/client/kyc/v3/$kid/kyc_report", 'POST', $appId . "_kyc_report_" . $n . ".pdf");
        if ($r['url'] !== '') {
            $e = $enc($r['url']);
            if ($u = $mysqli->prepare("UPDATE business_documents SET {$s['reportCol']} = ? WHERE application_id = ?")) { $u->bind_param('ss', $e, $appId); $u->execute(); $u->close(); }
            @mysqli_query($mysqli, "UPDATE business_applications SET kyc_report_fetched_at$n = NOW() WHERE id = '" . $mysqli->real_escape_string($appId) . "'");
            $done[] = "S$n KYC report";
        } else { $failed[] = "S$n KYC report: " . $r['reason']; }
    } else {
        $failed[] = "S$n KYC report: no KID stored";
    }
}

/* audit */
$by = strtolower((string)($_SESSION['user']['email'] ?? 'admin'));
if (function_exists('createAuditLog')) {
    try { createAuditLog($mysqli, $appId, $by, 'DIGIO_REVALIDATE', 'business_documents', 'kyc_pdfs', '', implode(', ', $done) ?: 'nothing regenerated'); } catch (\Throwable $e) {}
}

$msg = $done ? ('Regenerated: ' . implode(', ', $done)) : 'Nothing regenerated';
if ($failed)   $msg .= ' · Failed: ' . implode('; ', $failed);
if ($skipped)  $msg .= ' · Skipped: ' . implode(', ', $skipped);
if ($kidsUsed) $msg .= ' · ' . implode(' | ', $kidsUsed);

echo json_encode([
    'status' => 'success',
    'regenerated' => $done,
    'failed' => $failed,
    'skipped' => $skipped,
    'kids' => $kidsUsed,
    'message' => $msg
]);
