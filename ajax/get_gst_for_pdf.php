<?php
/**
 * ============================================================================
 *  Return the GST profile + return-filing data for ONE application as clean
 *  JSON, so it can be stamped into the downloaded KYC PDF (print-friendly,
 *  no gradients/fonts that html2canvas can't render).
 *
 *  Same access rule as ajax/view_gst_returns.php: any logged-in STAFF account
 *  (role = admin OR user). Merchants & anonymous visitors are blocked.
 * ============================================================================ */

session_start();
header('Content-Type: application/json');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

$role    = strtolower(trim((string)($_SESSION['user']['role'] ?? '')));
$isStaff = isset($_SESSION['user']) && in_array($role, ['admin', 'user'], true);
if (!$isStaff) {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => 'Staff only']);
    exit;
}

include __DIR__ . '/../db.php';
include __DIR__ . '/../auth/kms/kms_config.php';
include __DIR__ . '/../auth/kms/kms_helper.php';
if (function_exists('mysqli_report')) { @mysqli_report(MYSQLI_REPORT_OFF); }

if (!function_exists('decryptData')) {
    function decryptData($val)
    {
        if (empty($val)) return '';
        if (!is_string($val)) return $val;
        global $kmsClient;
        $decoded = json_decode(base64_decode($val), true);
        if (!is_array($decoded) || !isset($decoded['key'])) return $val;
        try {
            $result   = $kmsClient->decrypt(['CiphertextBlob' => base64_decode($decoded['key'])]);
            $plainKey = $result['Plaintext'];
            return openssl_decrypt(
                base64_decode($decoded['ciphertext']), 'aes-256-gcm', $plainKey,
                OPENSSL_RAW_DATA, base64_decode($decoded['iv']), base64_decode($decoded['tag'])
            ) ?: '';
        } catch (\Throwable $e) { return ''; }
    }
}

$application_id = trim((string)($_POST['application_id'] ?? $_GET['application_id'] ?? ''));
if ($application_id === '') {
    echo json_encode(['status' => 'error', 'message' => 'application_id missing']);
    exit;
}

$result = null;
try {
    $stmt = $mysqli->prepare("SELECT gst_json FROM gst_return_json WHERE application_id = ? LIMIT 1");
    if ($stmt) {
        $stmt->bind_param("s", $application_id);
        $stmt->execute();
        $result = $stmt->get_result()->fetch_assoc();
        $stmt->close();
    }
} catch (\Throwable $e) {
    error_log('[get_gst_for_pdf] ' . $e->getMessage());
}

if (!$result || empty($result['gst_json'])) {
    echo json_encode(['status' => 'success', 'has_data' => false]);
    exit;
}

$data = json_decode(decryptData($result['gst_json']), true);
if (!is_array($data)) {
    echo json_encode(['status' => 'success', 'has_data' => false]);
    exit;
}

$filingData = $data['filing_status'] ?? [];
krsort($filingData);

$company  = $data['name'] ?? 'N/A';
$status   = $data['details']['sts'] ?? 'N/A';
$category = implode(', ', $data['details']['nba'] ?? []);
$address  = $data['details']['pradr']['addr']['loc'] ?? '';
$gstin    = $data['gstin'] ?? ($data['details']['gstin'] ?? ($_GET['gstin'] ?? ''));

$fmtD = function ($v) {
    $v = trim((string)$v);
    if ($v === '' || strpos($v, '0000-00-00') === 0) return '';
    $dt = DateTime::createFromFormat('d/m/Y', $v);
    return $dt ? $dt->format('d M Y') : $v;
};
$regDate = $fmtD($data['details']['rgdt'] ?? '');

/* summary stats */
$totalReturns = 0; $filedCount = 0; $latestTs = 0; $latestStr = '';
$g3bTotal = 0; $g3bFiled = 0;
$filings = [];
foreach ($filingData as $yr => $recs) {
    $rows = [];
    foreach ($recs as $rr) {
        $totalReturns++;
        $isFiled = strtolower(trim($rr['status'] ?? '')) === 'filed';
        if ($isFiled) $filedCount++;
        if (strtoupper(trim($rr['rtntype'] ?? '')) === 'GSTR3B') { $g3bTotal++; if ($isFiled) $g3bFiled++; }
        if (!empty($rr['dof'])) {
            $d = DateTime::createFromFormat('d/m/Y', $rr['dof']);
            if ($d && $d->getTimestamp() > $latestTs) { $latestTs = $d->getTimestamp(); $latestStr = $d->format('d M Y'); }
        }
        $rows[] = [
            'period'  => (string)($rr['taxp'] ?? ''),
            'type'    => (string)($rr['rtntype'] ?? ''),
            'filed'   => !empty($rr['dof']) ? $fmtD($rr['dof']) : '—',
            'arn'     => (string)(($rr['arn'] ?? '') ?: '—'),
            'status'  => (string)($rr['status'] ?? ''),
            'is_filed' => $isFiled,
        ];
    }
    $filings[(string)$yr] = $rows;
}
$notFiledCount = $totalReturns - $filedCount;
$compliance    = $totalReturns ? round($filedCount / $totalReturns * 100) : 0;
$g3bCompliance = $g3bTotal ? round($g3bFiled / $g3bTotal * 100) : 0;

/* profile fields */
$gd        = $data['details'] ?? [];
$legalName = $gd['lgnm'] ?? '';
$tradeName = $gd['tradeNam'] ?? ($data['trade_nam'] ?? '');
$ctb       = $gd['ctb'] ?? '';
$dty       = $gd['dty'] ?? '';
$lstupdt   = $fmtD($gd['lstupdt'] ?? '');
$adhrV     = $gd['adhrVFlag'] ?? '';
$ekycV     = $gd['ekycVFlag'] ?? '';
$einv      = $gd['einvoiceStatus'] ?? '';
$cmpRt     = $gd['cmpRt'] ?? '';
$fieldVisit = $gd['isFieldVisitConducted'] ?? '';
$ctj       = $gd['ctj'] ?? '';
$stj       = $gd['stj'] ?? '';
$cancelDate = $fmtD($gd['cxdt'] ?? '');

$pa = $gd['pradr']['addr'] ?? [];
$paParts = [];
foreach (['flno','bno','bnm','st','loc','dst','stcd','pncd'] as $k) {
    $v = trim((string)($pa[$k] ?? ''));
    if ($v !== '') $paParts[] = $v;
}
$principalAddr = implode(', ', $paParts);

$ffResp  = $data['filing_frequency']['data']['response'] ?? [];
$ffLabel = function ($p) { $p = strtoupper(trim((string)$p)); return $p === 'M' ? 'Monthly' : ($p === 'Q' ? 'Quarterly' : ($p ?: '—')); };
$filingFreq = [];
foreach ($ffResp as $q) {
    $filingFreq[] = ['quarter' => (string)($q['quarter'] ?? ''), 'label' => $ffLabel($q['preference'] ?? '')];
}

$addrList = is_array($gd['adadr'] ?? null) ? $gd['adadr'] : [];
$addrTotal = count($addrList);
/* cap the PDF table — some GSTINs (e.g. govt depts) have 1000+ places which
   would balloon the PDF into dozens of pages. Show the first 25 + a note. */
$ADDR_CAP = 25;
$additional = [];
foreach (array_slice($addrList, 0, $ADDR_CAP) as $ad) {
    $a   = $ad['addr'] ?? [];
    $loc = trim(($a['bno'] ?? '') . ' ' . ($a['st'] ?? '') . ', ' . ($a['loc'] ?? ''), ' ,');
    $additional[] = ['loc' => $loc ?: '—', 'dst' => (string)($a['dst'] ?? '—'), 'pncd' => (string)($a['pncd'] ?? '—')];
}

$profile = [
    ['Legal Name', $legalName],
    ['Trade Name', $tradeName],
    ['Constitution of Business', $ctb],
    ['Taxpayer Type', $dty],
    ['Composition Rate', $cmpRt],
    ['Aadhaar Authenticated', $adhrV],
    ['e-KYC Verified', $ekycV],
    ['e-Invoice Enabled', $einv],
    ['Field Visit Conducted', $fieldVisit],
    ['Registered On', $regDate],
    ['Last Updated', $lstupdt],
    ['Additional Places of Business', count($addrList) > 0 ? (string)count($addrList) : '0'],
];

echo json_encode([
    'status'         => 'success',
    'has_data'       => true,
    'company'        => $company,
    'gstin'          => $gstin,
    'gst_status'     => $status,
    'status_active'  => (strtolower(trim($status)) === 'active'),
    'category'       => $category,
    'address'        => $address,
    'reg_date'       => $regDate,
    'latest_filed'   => $latestStr,
    'cancel_date'    => $cancelDate,
    'stats'          => [
        'total'          => $totalReturns,
        'filed'          => $filedCount,
        'not_filed'      => $notFiledCount,
        'compliance'     => $compliance,
        'g3b_compliance' => $g3bCompliance,
    ],
    'profile'        => $profile,
    'principal_addr' => $principalAddr,
    'filing_freq'    => $filingFreq,
    'ctj'            => $ctj,
    'stj'            => $stj,
    'additional'     => $additional,
    'additional_total' => $addrTotal,
    'filings'        => $filings,
]);
