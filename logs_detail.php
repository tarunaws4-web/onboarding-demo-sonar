<?php
/* ============================================================================
 *  Per-application full log timeline — admin-only.
 *  Decrypts everything stored against this application_id.
 *
 *  Includes timeline blocks for:
 *   - business_applications (created, submitted, kyc, bank, docs)
 *   - PAN verification (timestamps + status)
 *   - GST verification + GST returns (eye → JSON popup)
 *   - PEP screening (S1 + S2, eye → full response JSON popup)
 *   - business_documents (per-file presence)
 *   - merchant_info (registration + PG-create status)
 *   - PG application push + merchant push (eye → message popup)
 *   - audit_logs trail
 * ============================================================================ */

include 'db.php';
session_start();

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

if (!isset($_SESSION['user'])) {
    header("Location: index.php");
    exit;
}

require_once __DIR__ . '/lib/permissions_helper.php';
perm_ensure_schema();
require_perm('view_logs', 'merchants-list.php');

include __DIR__ . '/auth/kms/kms_config.php';

$application_id = trim($_GET['id'] ?? '');
if ($application_id === '') {
    header("Location: logs_view.php");
    exit;
}

/* ============ safe decrypt with caching ============ */
function safe($val) {
    static $kms = [], $cache = [];
    if (is_null($val)) return '';
    if (!is_string($val)) return $val;
    if (isset($cache[$val])) return $cache[$val];

    global $kmsClient;
    $decoded = json_decode(base64_decode($val), true);
    if (!is_array($decoded) || !isset($decoded['key'])) {
        $cache[$val] = $val;
        return $val;
    }
    try {
        $keyHash = $decoded['key'];
        if (isset($kms[$keyHash])) {
            $plainKey = $kms[$keyHash];
        } else {
            $result = $kmsClient->decrypt(['CiphertextBlob' => base64_decode($decoded['key'])]);
            $plainKey = $result['Plaintext'];
            $kms[$keyHash] = $plainKey;
        }
        $plain = openssl_decrypt(
            base64_decode($decoded['ciphertext']),
            'aes-256-gcm',
            $plainKey,
            OPENSSL_RAW_DATA,
            base64_decode($decoded['iv']),
            base64_decode($decoded['tag'])
        );
        $cache[$val] = $plain !== false ? $plain : '';
        return $cache[$val];
    } catch (\Throwable $e) {
        return '';
    }
}

/* ============ Load row ============ */
$stmt = $mysqli->prepare("SELECT * FROM business_applications WHERE id = ? LIMIT 1");
$stmt->bind_param("s", $application_id);
$stmt->execute();
$app = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$app) {
    echo "<div style='padding:60px;text-align:center;font-family:Inter;color:#64748b;'>"
       . "<h2>Application not found</h2>"
       . "<a href='logs_view.php'>← Back to logs</a></div>";
    exit;
}

/* decrypt application fields we'll display */
$DEC_FIELDS = [
    'businessname','fullname','fullnameadn','entity','gstin','pan','pannumber','pannumberadn',
    'gststatus','gst_verified','pan_status','pan_confirmation','business_pan_name',
    'kycverification','bankverification','documentsverification','status',
    'aadhaarnumber','aadhaarnumberadn','personalemail','personalemailadn','number','numberadn',
    'designation','designationadn','accountname','accountnumber','ifsccode','bankname','branchname','accounttype',
    'merchant_flag','flag_reason',
    /* 🔥 KYC / Digio — both signatories */
    'kyc_status_auth1','kyc_status_auth2','kyc_locked_auth1','kyc_locked_auth2',
    'digio_request_kid1','digio_request_kid2','digio_execution_rid1','digio_execution_rid2',
    'digio_status1','digio_status2','digio_raw_response1','digio_raw_response2',
    'dob_auth1','dob_auth2','gender_auth1','gender_auth2',
    'address_auth1','address_auth2','fathername_auth1','fathername_auth2',
    'merchant_pep_found','merchant_pep_risk','merchant_pep_alerts','merchant_pep_score',
    'merchant_pep_flag','merchant_pep_response','merchant_pep_client_id',
    'merchant_pep_found_adn','merchant_pep_risk_adn','merchant_pep_alerts_adn','merchant_pep_score_adn',
    'merchant_pep_flag_adn','merchant_pep_response_adn','merchant_pep_client_id_adn',
    'rejected_by_admin'
];
foreach ($DEC_FIELDS as $f) {
    if (isset($app[$f])) $app[$f] = safe($app[$f]);
}

/* ============ Load related: business_documents ============ */
$docs = null;
if ($s = $mysqli->prepare("SELECT * FROM business_documents WHERE application_id = ? LIMIT 1")) {
    $s->bind_param("s", $application_id);
    $s->execute();
    $docs = $s->get_result()->fetch_assoc();
    $s->close();
}

/* ============ Load gst_return_json rows ============ */
$gstReturns = [];
if ($s = $mysqli->prepare("SELECT id, created_at, updated_at, gst_json FROM gst_return_json WHERE application_id = ? ORDER BY id DESC")) {
    $s->bind_param("s", $application_id);
    $s->execute();
    $r = $s->get_result();
    while ($row = $r->fetch_assoc()) {
        // gst_json can be raw JSON or KMS envelope
        $decoded = safe($row['gst_json']);
        // try to pretty-print if it's JSON
        $parsed = json_decode($decoded, true);
        if (is_array($parsed)) {
            $row['gst_json_pretty'] = json_encode($parsed, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        } else {
            $row['gst_json_pretty'] = $decoded;
        }
        $gstReturns[] = $row;
    }
    $s->close();
}

/* ============ Load merchant_info ============ */
$merchant = null;
if ($s = $mysqli->prepare("SELECT merchant_id, username, email, phone, date, merchant_create_pg, merchant_create_pg_msg, merchant_create_pg_at FROM merchant_info WHERE application_id = ? LIMIT 1")) {
    $s->bind_param("s", $application_id);
    $s->execute();
    $merchant = $s->get_result()->fetch_assoc();
    if ($merchant) {
        $merchant['username'] = safe($merchant['username']);
        $merchant['email']    = safe($merchant['email']);
        $merchant['phone']    = safe($merchant['phone']);
    }
    $s->close();
}

/* ============ Load audit_logs ============ */
$audits = [];
if ($s = $mysqli->prepare("SELECT id, admin_email, action_type, table_name, field_name, old_value, new_value, ip_address, created_at FROM audit_logs WHERE application_id = ? ORDER BY created_at DESC, id DESC LIMIT 200")) {
    $s->bind_param("s", $application_id);
    $s->execute();
    $r = $s->get_result();
    while ($row = $r->fetch_assoc()) {
        // some old_value/new_value may be encrypted
        $row['old_value_dec'] = safe($row['old_value']);
        $row['new_value_dec'] = safe($row['new_value']);
        $audits[] = $row;
    }
    $s->close();
}

/* helper to render a chip */
function statusChip($val, $okSet = ['approved','verified','success','yes','1','true','safe']) {
    $v = strtolower(trim((string)$val));
    if (in_array($v, $okSet))                          { $cls = 'c-ok';   $ic = 'bx-check-circle'; }
    elseif (in_array($v, ['in review','pending','under_review','review'])) { $cls = 'c-pend'; $ic = 'bx-time'; }
    elseif (in_array($v, ['rejected','failed','no','error','flagged']))    { $cls = 'c-fail'; $ic = 'bx-x-circle'; }
    elseif ($v === '')                                  { $cls = 'c-none'; $ic = 'bx-minus-circle'; $v = '—'; }
    else                                                { $cls = 'c-none'; $ic = 'bx-info-circle'; }
    return '<span class="ld-chip ' . $cls . '"><i class="bx ' . $ic . '"></i>' . htmlspecialchars(ucfirst($v)) . '</span>';
}

function fmtTime($t) {
    if (!$t) return '—';
    $ts = strtotime($t);
    if ($ts === false) return htmlspecialchars($t);
    return date('d M Y · h:i:s A', $ts);
}
?>
<?php include 'template/header.php'; ?>

<style>
:root {
    --ld-ink: #0e1726;
    --ld-muted: #64748b;
    --ld-line: #e6eaf2;
    --ld-brand: #3b82f6;
}

.ld-hero {
    background: linear-gradient(135deg, #1e3a8a 0%, #1d4ed8 60%, #3b82f6 100%);
    color: #fff;
    border-radius: 18px;
    padding: 22px 26px;
    margin-bottom: 22px;
    box-shadow: 0 12px 30px rgba(30,58,138,0.30);
}
.ld-hero-top { display: flex; justify-content: space-between; align-items: center; gap: 18px; flex-wrap: wrap; }
.ld-hero h1 { margin: 0; font-size: 22px; font-weight: 800; letter-spacing: -0.5px; }
.ld-hero .ld-appid {
    display: inline-block;
    padding: 4px 12px;
    margin-left: 6px;
    background: rgba(255,255,255,0.18);
    border-radius: 100px;
    font-size: 13px;
    font-family: 'JetBrains Mono', 'Courier New', monospace;
    backdrop-filter: blur(8px);
}
.ld-hero .ld-sub { font-size: 13px; color: #c7d2fe; margin-top: 4px; }
.ld-back {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 8px 14px;
    background: rgba(255,255,255,0.15);
    color: #fff !important;
    text-decoration: none !important;
    border-radius: 9px;
    font-size: 13px;
    font-weight: 600;
    transition: 0.2s ease;
}
.ld-back:hover { background: rgba(255,255,255,0.25); }

/* Section card */
.ld-section {
    background: #fff;
    border: 1px solid var(--ld-line);
    border-radius: 16px;
    padding: 20px 22px;
    margin-bottom: 16px;
    box-shadow: 0 4px 14px rgba(11,18,32,0.04);
}
.ld-sec-head {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-bottom: 14px;
    padding-bottom: 10px;
    border-bottom: 1px dashed #e2e8f0;
}
.ld-sec-icon {
    width: 36px; height: 36px;
    border-radius: 10px;
    background: linear-gradient(135deg, #eef2ff, #c7d2fe);
    color: #4338ca;
    display: grid; place-items: center;
    font-size: 18px;
}
.ld-sec-icon.green  { background: linear-gradient(135deg, #dcfce7, #bbf7d0); color: #15803d; }
.ld-sec-icon.amber  { background: linear-gradient(135deg, #fef3c7, #fde68a); color: #92400e; }
.ld-sec-icon.red    { background: linear-gradient(135deg, #fee2e2, #fecaca); color: #b91c1c; }
.ld-sec-icon.cyan   { background: linear-gradient(135deg, #cffafe, #a5f3fc); color: #0e7490; }
.ld-sec-icon.pink   { background: linear-gradient(135deg, #fce7f3, #fbcfe8); color: #be185d; }
.ld-sec-title { font-size: 14px; font-weight: 800; color: var(--ld-ink); flex: 1; }
.ld-sec-meta  { font-size: 11px; color: var(--ld-muted); font-weight: 600; letter-spacing: 0.3px; }

/* Key-value grid */
.ld-kv {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
    gap: 10px 18px;
}
.ld-kv .ld-row { padding: 6px 0; border-bottom: 1px dotted #f1f5f9; }
.ld-kv .ld-lbl { font-size: 10.5px; font-weight: 700; color: var(--ld-muted); text-transform: uppercase; letter-spacing: 0.5px; display: block; margin-bottom: 2px; }
.ld-kv .ld-val { font-size: 13px; color: var(--ld-ink); word-break: break-word; font-weight: 500; }
.ld-kv .ld-val.mono { font-family: 'JetBrains Mono', 'Courier New', monospace; font-size: 12px; color: #1d4ed8; }

/* Chips */
.ld-chip {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 3px 10px;
    border-radius: 100px;
    font-size: 10.5px;
    font-weight: 700;
    letter-spacing: 0.3px;
}
.ld-chip i { font-size: 12px; }
.ld-chip.c-ok    { background: #dcfce7; color: #15803d; box-shadow: 0 0 0 1px #86efac inset; }
.ld-chip.c-pend  { background: #fef3c7; color: #92400e; box-shadow: 0 0 0 1px #fde68a inset; }
.ld-chip.c-fail  { background: #fee2e2; color: #b91c1c; box-shadow: 0 0 0 1px #fca5a5 inset; }
.ld-chip.c-none  { background: #f1f5f9; color: #94a3b8; box-shadow: 0 0 0 1px #e2e8f0 inset; }

/* Eye button */
.ld-eye {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 6px 12px;
    border-radius: 9px;
    background: #fff;
    border: 1px solid #c7d2fe;
    color: #4338ca;
    font-size: 12px;
    font-weight: 700;
    cursor: pointer;
    transition: 0.2s ease;
    margin-left: 6px;
}
.ld-eye:hover {
    background: linear-gradient(135deg, #6366f1, #4338ca);
    color: #fff;
    border-color: transparent;
    box-shadow: 0 4px 12px rgba(99,102,241,0.30);
    transform: translateY(-1px);
}
.ld-eye i { font-size: 14px; }

/* Timeline */
.ld-timeline {
    list-style: none;
    padding: 0;
    margin: 0;
    border-left: 2px solid #e2e8f0;
    margin-left: 8px;
}
.ld-timeline li {
    position: relative;
    padding: 8px 0 8px 22px;
}
.ld-timeline li::before {
    content: '';
    position: absolute;
    left: -8px; top: 14px;
    width: 14px; height: 14px;
    border-radius: 50%;
    background: #fff;
    border: 3px solid var(--ld-brand);
}
.ld-timeline li.ok::before   { border-color: #16a34a; }
.ld-timeline li.fail::before { border-color: #dc2626; }
.ld-timeline li.warn::before { border-color: #d97706; }
.ld-timeline li.none::before { border-color: #cbd5e1; }
.ld-tl-title { font-size: 13px; font-weight: 700; color: var(--ld-ink); margin-bottom: 2px; }
.ld-tl-time  { font-size: 11px; color: var(--ld-muted); font-family: 'JetBrains Mono', 'Courier New', monospace; }
.ld-tl-meta  { font-size: 12px; color: var(--ld-muted); margin-top: 4px; }
.ld-tl-meta b { color: var(--ld-ink); }

/* Doc grid */
.ld-doc-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
    gap: 8px;
}
.ld-doc-item {
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 9px;
    padding: 8px 10px;
    font-size: 11.5px;
    display: flex;
    align-items: center;
    gap: 6px;
    color: var(--ld-muted);
}
.ld-doc-item.has {
    background: #f0fdf4;
    border-color: #bbf7d0;
    color: #15803d;
    font-weight: 600;
}
.ld-doc-item i { font-size: 14px; }

/* Audit table */
.ld-audit { width: 100%; border-collapse: separate; border-spacing: 0; font-size: 12.5px; }
.ld-audit thead th {
    background: #f8fafc;
    padding: 8px 10px;
    text-align: left;
    font-weight: 700;
    text-transform: uppercase;
    font-size: 10px;
    letter-spacing: 0.6px;
    color: var(--ld-muted);
    border-bottom: 1px solid var(--ld-line);
    white-space: nowrap;
}
.ld-audit tbody td { padding: 8px 10px; border-bottom: 1px solid #f1f5f9; vertical-align: top; }
.ld-audit tbody tr:hover td { background: #fafbfd; }

.ld-empty-mini { color: var(--ld-muted); font-style: italic; font-size: 12.5px; padding: 8px 0; }

/* JSON viewer modal */
.ldj-overlay {
    position: fixed; inset: 0;
    background: rgba(15, 23, 42, 0.55);
    backdrop-filter: blur(6px);
    display: none;
    align-items: center;
    justify-content: center;
    z-index: 10000;
}
.ldj-overlay.show { display: flex; }
.ldj-modal {
    background: #fff;
    border-radius: 16px;
    width: 90%; max-width: 800px;
    max-height: 85vh;
    overflow: hidden;
    display: flex; flex-direction: column;
    box-shadow: 0 30px 80px rgba(0,0,0,0.30);
    animation: ldjFade 0.25s ease;
}
@keyframes ldjFade { from { opacity: 0; transform: scale(.96); } to { opacity: 1; transform: scale(1); } }
.ldj-head { padding: 18px 22px 12px; display: flex; align-items: center; justify-content: space-between; border-bottom: 1px solid var(--ld-line); }
.ldj-head h3 { font-size: 15px; font-weight: 800; color: var(--ld-ink); margin: 0; }
.ldj-head .ldj-close {
    width: 32px; height: 32px;
    border: none;
    background: #f1f5f9;
    color: #64748b;
    border-radius: 50%;
    cursor: pointer;
    font-size: 18px;
    display: grid; place-items: center;
    transition: 0.2s;
}
.ldj-head .ldj-close:hover { background: #e2e8f0; color: #0f172a; }
.ldj-body {
    padding: 16px 22px;
    overflow: auto;
    flex: 1;
}
.ldj-body pre {
    margin: 0;
    background: #0b1220;
    color: #e2e8f0;
    padding: 16px;
    border-radius: 10px;
    font-family: 'JetBrains Mono', 'Courier New', monospace;
    font-size: 12px;
    line-height: 1.55;
    white-space: pre-wrap;
    word-break: break-word;
    max-height: 60vh;
    overflow: auto;
}
.ldj-foot { padding: 12px 22px; border-top: 1px solid var(--ld-line); display: flex; justify-content: flex-end; gap: 10px; }
.ldj-btn {
    padding: 8px 16px;
    border-radius: 9px;
    border: none;
    font-weight: 700;
    font-size: 12.5px;
    cursor: pointer;
    transition: 0.2s ease;
}
.ldj-btn.copy { background: linear-gradient(135deg, #3b82f6, #1d4ed8); color: #fff; box-shadow: 0 4px 12px rgba(59,130,246,0.30); }
.ldj-btn.copy:hover { transform: translateY(-1px); box-shadow: 0 6px 16px rgba(59,130,246,0.40); }
.ldj-btn.copy.copied { background: linear-gradient(135deg, #16a34a, #15803d); }
.ldj-btn.close { background: #f1f5f9; color: #334155; }
.ldj-btn.close:hover { background: #e2e8f0; }
</style>

<div class="wrapper">
<?php include 'template/sidebar-header.php'; ?>

<div class="page-wrapper">
<div class="page-content">

    <!-- HERO -->
    <div class="ld-hero">
        <div class="ld-hero-top">
            <div>
                <h1 style="color: white;">
                    Application Log
                    <span class="ld-appid">#<?= htmlspecialchars($application_id) ?></span>
                </h1>
                <div class="ld-sub">
                    <?= htmlspecialchars($app['businessname'] ?: 'Unknown business') ?> ·
                    Signatory: <?= htmlspecialchars($app['fullname'] ?: '—') ?> ·
                    Entity: <?= htmlspecialchars($app['entity'] ?: '—') ?>
                </div>
            </div>
            <div>
                <a href="logs_view.php" class="ld-back"><i class='bx bx-arrow-back'></i> Back to logs</a>
            </div>
        </div>
    </div>

    <!-- ============ 1. APPLICATION OVERVIEW ============ -->
    <div class="ld-section">
        <div class="ld-sec-head">
            <div class="ld-sec-icon"><i class='bx bx-buildings'></i></div>
            <div class="ld-sec-title">Application Overview</div>
            <div class="ld-sec-meta">Step <?= htmlspecialchars((string)($app['onboarding_step'] ?? 0)) ?> / 8</div>
        </div>
        <div class="ld-kv">
            <div class="ld-row"><span class="ld-lbl">Business Name</span><span class="ld-val"><?= htmlspecialchars($app['businessname'] ?: '—') ?></span></div>
            <div class="ld-row"><span class="ld-lbl">Entity Type</span><span class="ld-val"><?= htmlspecialchars($app['entity'] ?: '—') ?></span></div>
            <div class="ld-row"><span class="ld-lbl">GSTIN</span><span class="ld-val mono"><?= htmlspecialchars($app['gstin'] ?: '—') ?></span></div>
            <div class="ld-row"><span class="ld-lbl">PAN</span><span class="ld-val mono"><?= htmlspecialchars($app['pan'] ?: '—') ?></span></div>
            <div class="ld-row"><span class="ld-lbl">Status</span><span class="ld-val"><?= statusChip($app['status']) ?></span></div>
            <div class="ld-row"><span class="ld-lbl">Application Started</span><span class="ld-val"><?= fmtTime($app['started_at'] ?? null) ?></span></div>
            <div class="ld-row"><span class="ld-lbl">Application Submitted</span><span class="ld-val"><?= fmtTime($app['submitted_at'] ?? null) ?></span></div>
            <div class="ld-row"><span class="ld-lbl">Rejected</span><span class="ld-val">
                <?php $rej = strtolower((string)$app['rejected_application'] ?? '');
                if ($rej === 'yes') {
                    echo '<span class="ld-chip c-fail"><i class="bx bx-x-circle"></i>Yes — ' . fmtTime($app['rejected_at'] ?? null) . '</span>';
                } else {
                    echo '<span class="ld-chip c-ok"><i class="bx bx-check-circle"></i>No</span>';
                } ?>
            </span></div>
        </div>
    </div>

    <!-- ============ 2. VERIFICATION TIMELINE ============ -->
    <div class="ld-section">
        <div class="ld-sec-head">
            <div class="ld-sec-icon green"><i class='bx bx-check-shield'></i></div>
            <div class="ld-sec-title">Verification Timeline</div>
            <div class="ld-sec-meta">All verification events chronologically</div>
        </div>
        <ul class="ld-timeline">
            <?php
            $events = [];

            if (!empty($app['started_at'])) {
                $events[] = ['t' => $app['started_at'], 'cls' => 'ok', 'title' => 'Application Started', 'meta' => 'Onboarding flow initiated'];
            }
            if (!empty($app['pan_verified_at'])) {
                $events[] = ['t' => $app['pan_verified_at'], 'cls' => 'ok', 'title' => 'PAN Verified', 'meta' => 'Status: <b>' . htmlspecialchars($app['pan_status'] ?: '—') . '</b> · Confirmation: <b>' . htmlspecialchars($app['pan_confirmation'] ?: '—') . '</b> · PAN-Name: ' . htmlspecialchars($app['business_pan_name'] ?: '—')];
            }
            $gstv = strtolower(trim((string)$app['gst_verified']));
            if ($gstv !== '') {
                $cls = in_array($gstv, ['yes','1','true']) ? 'ok' : 'fail';
                $events[] = ['t' => $app['submitted_at'] ?? $app['created_at'], 'cls' => $cls, 'title' => 'GST Verification', 'meta' => 'Result: <b>' . htmlspecialchars($app['gst_verified']) . '</b> · GST Status: ' . htmlspecialchars($app['gststatus'] ?: '—')];
            }
            if (!empty($app['merchant_pep_checked_at'])) {
                $events[] = ['t' => $app['merchant_pep_checked_at'], 'cls' => (strtolower($app['merchant_pep_flag']) === 'flagged' ? 'fail' : 'ok'), 'title' => 'PEP Screening — Signatory 1', 'meta' => 'Flag: <b>' . htmlspecialchars($app['merchant_pep_flag'] ?: '—') . '</b> · Risk: <b>' . htmlspecialchars($app['merchant_pep_risk'] ?: '—') . '</b> · Alerts: ' . htmlspecialchars($app['merchant_pep_alerts'] ?: '—') . ' · Score: ' . htmlspecialchars($app['merchant_pep_score'] ?: '—') . ' <button class="ld-eye" data-payload="pep1"><i class="bx bx-show"></i> View Response</button>'];
            }
            if (!empty($app['merchant_pep_checked_at_adn'])) {
                $events[] = ['t' => $app['merchant_pep_checked_at_adn'], 'cls' => (strtolower($app['merchant_pep_flag_adn']) === 'flagged' ? 'fail' : 'ok'), 'title' => 'PEP Screening — Signatory 2', 'meta' => 'Flag: <b>' . htmlspecialchars($app['merchant_pep_flag_adn'] ?: '—') . '</b> · Risk: <b>' . htmlspecialchars($app['merchant_pep_risk_adn'] ?: '—') . '</b> · Alerts: ' . htmlspecialchars($app['merchant_pep_alerts_adn'] ?: '—') . ' · Score: ' . htmlspecialchars($app['merchant_pep_score_adn'] ?: '—') . ' <button class="ld-eye" data-payload="pep2"><i class="bx bx-show"></i> View Response</button>'];
            }
            if (!empty($app['kyc_updated_at'])) {
                $cls = in_array(strtolower((string)$app['kycverification']), ['approved','verified','success']) ? 'ok' : 'warn';
                $events[] = ['t' => $app['kyc_updated_at'], 'cls' => $cls, 'title' => 'KYC ' . ucfirst((string)$app['kycverification']), 'meta' => 'KYC Type: <b>' . htmlspecialchars($app['kyc_type'] ?: '—') . '</b>'];
            }
            if (!empty($app['application_create_pg_at'])) {
                $cls = strtolower((string)$app['application_create_pg']) === 'success' ? 'ok' : 'fail';
                $events[] = ['t' => $app['application_create_pg_at'], 'cls' => $cls, 'title' => 'Pushed Application Payload to PG', 'meta' => 'Status: <b>' . htmlspecialchars($app['application_create_pg'] ?: '—') . '</b> <button class="ld-eye" data-payload="apppg"><i class="bx bx-show"></i> View Response</button>'];
            }
            if (!empty($app['merchant_on_pg_at'])) {
                $cls = strtolower((string)$app['merchant_on_pg']) === 'success' ? 'ok' : 'fail';
                $events[] = ['t' => $app['merchant_on_pg_at'], 'cls' => $cls, 'title' => 'Created Merchant on PG (tech payload)', 'meta' => 'Status: <b>' . htmlspecialchars($app['merchant_on_pg'] ?: '—') . '</b> <button class="ld-eye" data-payload="merpg"><i class="bx bx-show"></i> View Response</button>'];
            }
            if ($merchant && !empty($merchant['merchant_create_pg_at'])) {
                $cls = strtolower((string)$merchant['merchant_create_pg']) === 'success' ? 'ok' : 'fail';
                $events[] = ['t' => $merchant['merchant_create_pg_at'], 'cls' => $cls, 'title' => 'Merchant Registration → PG Auth', 'meta' => 'Status: <b>' . htmlspecialchars($merchant['merchant_create_pg'] ?: '—') . '</b> <button class="ld-eye" data-payload="regpg"><i class="bx bx-show"></i> View Response</button>'];
            }
            if (!empty($app['rejected_at'])) {
                $events[] = ['t' => $app['rejected_at'], 'cls' => 'fail', 'title' => 'Application Rejected', 'meta' => 'By: <b>' . htmlspecialchars(safe($app['rejected_by_admin'] ?? '') ?: '—') . '</b>'];
            }

            usort($events, function($a, $b) {
                return strtotime($a['t']) <=> strtotime($b['t']);
            });

            if (empty($events)) {
                echo '<li class="none"><div class="ld-tl-title">No verification events recorded yet</div></li>';
            } else {
                foreach ($events as $e) {
                    echo '<li class="' . $e['cls'] . '">';
                    echo   '<div class="ld-tl-title">' . $e['title'] . '</div>';
                    echo   '<div class="ld-tl-time">' . htmlspecialchars(fmtTime($e['t'])) . '</div>';
                    echo   '<div class="ld-tl-meta">' . $e['meta'] . '</div>';
                    echo '</li>';
                }
            }
            ?>
        </ul>
    </div>

    <!-- ============ 2b. KYC — DIGIO VERIFICATION (S1 + S2) ============ -->
    <div class="ld-section">
        <div class="ld-sec-head">
            <div class="ld-sec-icon green"><i class='bx bx-id-card'></i></div>
            <div class="ld-sec-title">KYC — Digio Verification</div>
            <div class="ld-sec-meta">Both signatories · full detail</div>
        </div>

        <?php
        /* helper: render one signatory's KYC card */
        $renderKycCard = function($app, $n) {
            $suffix1 = '1';       // for fetched_at, digio_*1
            $suffixA = '_auth1';  // for kyc_status_auth1
            $kidCol  = 'digio_request_kid1';
            $ridCol  = 'digio_execution_rid1';
            $statusCol = 'digio_status1';
            $rawCol  = 'digio_raw_response1';
            $fetchedAt = 'kyc_fetched_at1';
            $updateAt  = 'kyc_updated_at';
            $kycTypeCol= 'kyc_type';
            $dobCol    = 'dob_auth1';
            $genCol    = 'gender_auth1';
            $addrCol   = 'address_auth1';
            $fatherCol = 'fathername_auth1';
            $lockCol   = 'kyc_locked_auth1';
            $nameCol   = 'fullname';

            if ($n === 2) {
                $suffix1 = '2';
                $suffixA = '_auth2';
                $kidCol  = 'digio_request_kid2';
                $ridCol  = 'digio_execution_rid2';
                $statusCol = 'digio_status2';
                $rawCol  = 'digio_raw_response2';
                $fetchedAt = 'kyc_fetched_at2';
                $updateAt  = 'kyc_update_at2';
                $kycTypeCol= 'kyc_type2';
                $dobCol    = 'dob_auth2';
                $genCol    = 'gender_auth2';
                $addrCol   = 'address_auth2';
                $fatherCol = 'fathername_auth2';
                $lockCol   = 'kyc_locked_auth2';
                $nameCol   = 'fullnameadn';
            }

            $name   = $app[$nameCol] ?? '';
            $status = $app['kyc_status' . $suffixA] ?? '';
            $locked = $app[$lockCol] ?? '';
            $kid    = $app[$kidCol] ?? '';
            $rid    = $app[$ridCol] ?? '';
            $digSt  = $app[$statusCol] ?? '';
            $rawJSON= $app[$rawCol] ?? '';
            $kycType= $app[$kycTypeCol] ?? '';
            $fetched= $app[$fetchedAt] ?? '';
            $updated= $app[$updateAt] ?? '';
            $dob    = $app[$dobCol] ?? '';
            $gen    = $app[$genCol] ?? '';
            $addr   = $app[$addrCol] ?? '';
            $father = $app[$fatherCol] ?? '';

            $sigLabel = $n === 1 ? 'Signatory 1' : 'Signatory 2';
            $kycKey   = 'kycraw' . $n;

            ?>
            <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:14px;padding:16px 18px;margin-bottom:12px;">
                <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:12px;flex-wrap:wrap;">
                    <div style="display:flex;align-items:center;gap:10px;">
                        <span style="background:#eef2ff;color:#4338ca;width:30px;height:30px;border-radius:50%;display:grid;place-items:center;font-weight:800;font-size:13px;">
                            S<?= $n ?>
                        </span>
                        <div>
                            <div style="font-weight:800;font-size:14px;color:#0e1726;"><?= $sigLabel ?> — <?= htmlspecialchars($name ?: '—') ?></div>
                            <div style="font-size:11.5px;color:#64748b;">KYC Type: <b><?= htmlspecialchars($kycType ?: '—') ?></b></div>
                        </div>
                    </div>
                    <div style="display:flex;gap:6px;align-items:center;">
                        <?= statusChip($status) ?>
                        <?php if (strtolower((string)$locked) === 'yes'): ?>
                            <span class="ld-chip c-ok"><i class="bx bx-lock-alt"></i>Locked</span>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="ld-kv">
                    <div class="ld-row"><span class="ld-lbl">Digio KID (Request)</span><span class="ld-val mono"><?= htmlspecialchars($kid ?: '—') ?></span></div>
                    <div class="ld-row"><span class="ld-lbl">Digio RID (Execution)</span><span class="ld-val mono"><?= htmlspecialchars($rid ?: '—') ?></span></div>
                    <div class="ld-row"><span class="ld-lbl">Digio Status</span><span class="ld-val"><?= htmlspecialchars($digSt ?: '—') ?></span></div>
                    <div class="ld-row"><span class="ld-lbl">Fetched At</span><span class="ld-val"><?= htmlspecialchars(fmtTime($fetched ?: null)) ?></span></div>
                    <div class="ld-row"><span class="ld-lbl">KYC Updated At</span><span class="ld-val"><?= htmlspecialchars(fmtTime($updated ?: null)) ?></span></div>
                    <div class="ld-row"><span class="ld-lbl">DOB</span><span class="ld-val"><?= htmlspecialchars($dob ?: '—') ?></span></div>
                    <div class="ld-row"><span class="ld-lbl">Gender</span><span class="ld-val"><?= htmlspecialchars($gen ?: '—') ?></span></div>
                    <div class="ld-row"><span class="ld-lbl">Father's Name</span><span class="ld-val"><?= htmlspecialchars($father ?: '—') ?></span></div>
                    <div class="ld-row" style="grid-column: 1 / -1;"><span class="ld-lbl">Address</span><span class="ld-val"><?= htmlspecialchars($addr ?: '—') ?></span></div>
                </div>

                <?php if (!empty($rawJSON)): ?>
                    <div style="margin-top:12px;">
                        <button class="ld-eye"
                                data-payload="<?= $kycKey ?>"
                                data-title="Digio KYC Response — <?= $sigLabel ?>">
                            <i class="bx bx-show"></i> View Full Digio Response
                        </button>
                        <script type="application/json" id="payload-<?= $kycKey ?>"><?= htmlspecialchars((string)$rawJSON, ENT_NOQUOTES) ?></script>
                    </div>
                <?php else: ?>
                    <div class="ld-empty-mini" style="margin-top:8px;">No raw Digio response saved for <?= $sigLabel ?>.</div>
                <?php endif; ?>
            </div>
            <?php
        };

        $renderKycCard($app, 1);
        $renderKycCard($app, 2);
        ?>
    </div>

    <!-- ============ 2c. PEP SCREENING — FULL DETAIL ============ -->
    <div class="ld-section">
        <div class="ld-sec-head">
            <div class="ld-sec-icon red"><i class='bx bx-shield-quarter'></i></div>
            <div class="ld-sec-title">PEP Screening</div>
            <div class="ld-sec-meta">Politically Exposed Person check · S1 + S2</div>
        </div>

        <?php
        $renderPepCard = function($app, $n) {
            if ($n === 1) {
                $name      = $app['fullname'] ?? '';
                $clientId  = $app['merchant_pep_client_id'] ?? '';
                $found     = $app['merchant_pep_found'] ?? '';
                $risk      = $app['merchant_pep_risk'] ?? '';
                $alerts    = $app['merchant_pep_alerts'] ?? '';
                $score     = $app['merchant_pep_score'] ?? '';
                $flag      = $app['merchant_pep_flag'] ?? '';
                $response  = $app['merchant_pep_response'] ?? '';
                $checkedAt = $app['merchant_pep_checked_at'] ?? '';
            } else {
                $name      = $app['fullnameadn'] ?? '';
                $clientId  = $app['merchant_pep_client_id_adn'] ?? '';
                $found     = $app['merchant_pep_found_adn'] ?? '';
                $risk      = $app['merchant_pep_risk_adn'] ?? '';
                $alerts    = $app['merchant_pep_alerts_adn'] ?? '';
                $score     = $app['merchant_pep_score_adn'] ?? '';
                $flag      = $app['merchant_pep_flag_adn'] ?? '';
                $response  = $app['merchant_pep_response_adn'] ?? '';
                $checkedAt = $app['merchant_pep_checked_at_adn'] ?? '';
            }
            $sigLabel = $n === 1 ? 'Signatory 1' : 'Signatory 2';
            $pepKey   = 'pepfull' . $n;
            $flagL    = strtolower(trim((string)$flag));
            ?>
            <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:14px;padding:16px 18px;margin-bottom:12px;">
                <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:12px;flex-wrap:wrap;">
                    <div style="display:flex;align-items:center;gap:10px;">
                        <span style="background:#fef2f2;color:#b91c1c;width:30px;height:30px;border-radius:50%;display:grid;place-items:center;font-weight:800;font-size:13px;">
                            S<?= $n ?>
                        </span>
                        <div>
                            <div style="font-weight:800;font-size:14px;color:#0e1726;"><?= $sigLabel ?> — <?= htmlspecialchars($name ?: '—') ?></div>
                            <div style="font-size:11.5px;color:#64748b;">Checked: <?= htmlspecialchars(fmtTime($checkedAt ?: null)) ?></div>
                        </div>
                    </div>
                    <div>
                        <?php
                        if ($flagL === 'flagged')          echo '<span class="ld-chip c-fail"><i class="bx bx-error"></i>Flagged</span>';
                        elseif ($flagL === 'under_review') echo '<span class="ld-chip c-pend"><i class="bx bx-time"></i>Under Review</span>';
                        elseif ($flagL === 'safe')         echo '<span class="ld-chip c-ok"><i class="bx bx-check-circle"></i>Safe</span>';
                        elseif ($flagL === '')             echo '<span class="ld-chip c-none"><i class="bx bx-minus-circle"></i>Not checked</span>';
                        else                                echo '<span class="ld-chip c-none">' . htmlspecialchars($flag) . '</span>';
                        ?>
                    </div>
                </div>

                <div class="ld-kv">
                    <div class="ld-row"><span class="ld-lbl">Client ID (sent to Digio)</span><span class="ld-val mono"><?= htmlspecialchars($clientId ?: '—') ?></span></div>
                    <div class="ld-row"><span class="ld-lbl">PEP Found</span><span class="ld-val"><?= htmlspecialchars($found ?: '—') ?></span></div>
                    <div class="ld-row"><span class="ld-lbl">Risk Level</span><span class="ld-val"><?= htmlspecialchars($risk ?: '—') ?></span></div>
                    <div class="ld-row"><span class="ld-lbl">Total Alerts</span><span class="ld-val"><?= htmlspecialchars($alerts ?: '—') ?></span></div>
                    <div class="ld-row"><span class="ld-lbl">Top Match Score</span><span class="ld-val"><?= htmlspecialchars($score ?: '—') ?></span></div>
                    <div class="ld-row"><span class="ld-lbl">Final Flag</span><span class="ld-val"><?= htmlspecialchars($flag ?: '—') ?></span></div>
                </div>

                <?php if (!empty($response)): ?>
                    <div style="margin-top:12px;">
                        <button class="ld-eye"
                                data-payload="<?= $pepKey ?>"
                                data-title="PEP Screening Response — <?= $sigLabel ?>">
                            <i class="bx bx-show"></i> View Full PEP Response
                        </button>
                        <script type="application/json" id="payload-<?= $pepKey ?>"><?= htmlspecialchars((string)$response, ENT_NOQUOTES) ?></script>
                    </div>
                <?php else: ?>
                    <div class="ld-empty-mini" style="margin-top:8px;">No PEP response saved for <?= $sigLabel ?>.</div>
                <?php endif; ?>
            </div>
            <?php
        };

        $renderPepCard($app, 1);
        $renderPepCard($app, 2);
        ?>
    </div>

    <!-- ============ 3. GST RETURNS ============ -->
    <div class="ld-section">
        <div class="ld-sec-head">
            <div class="ld-sec-icon cyan"><i class='bx bx-receipt'></i></div>
            <div class="ld-sec-title">GST Returns</div>
            <div class="ld-sec-meta"><?= count($gstReturns) ?> record<?= count($gstReturns) === 1 ? '' : 's' ?></div>
        </div>
        <?php if (empty($gstReturns)): ?>
            <div class="ld-empty-mini">No GST returns saved for this application.</div>
        <?php else: ?>
            <table class="ld-audit">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Created</th>
                        <th>Updated</th>
                        <th>Payload Size</th>
                        <th class="text-end">View</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($gstReturns as $g): ?>
                        <tr>
                            <td><b>#<?= htmlspecialchars((string)$g['id']) ?></b></td>
                            <td><?= htmlspecialchars(fmtTime($g['created_at'])) ?></td>
                            <td><?= htmlspecialchars(fmtTime($g['updated_at'])) ?></td>
                            <td><?= number_format(strlen($g['gst_json_pretty'])) ?> chars</td>
                            <td class="text-end">
                                <button class="ld-eye"
                                        data-payload="gst-<?= htmlspecialchars((string)$g['id'], ENT_QUOTES) ?>"
                                        data-title="GST Return #<?= htmlspecialchars((string)$g['id'], ENT_QUOTES) ?>">
                                    <i class="bx bx-show"></i> View JSON
                                </button>
                                <script type="application/json" id="payload-gst-<?= htmlspecialchars((string)$g['id'], ENT_QUOTES) ?>"><?= htmlspecialchars($g['gst_json_pretty'], ENT_NOQUOTES) ?></script>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>

    <!-- ============ 4. DOCUMENTS ============ -->
    <div class="ld-section">
        <div class="ld-sec-head">
            <div class="ld-sec-icon amber"><i class='bx bx-folder-open'></i></div>
            <div class="ld-sec-title">Uploaded Documents</div>
            <div class="ld-sec-meta">Document presence by slot</div>
        </div>
        <?php
        $docSlots = [
            'aadhaarfile' => 'Aadhaar (S1)',
            'personalpanfile' => 'Personal PAN (S1)',
            'photograph' => 'Photo (S1)',
            'addressfile' => 'Address (S1)',
            'aadhaaradnfile' => 'Aadhaar (S2)',
            'personalpanadnfile' => 'Personal PAN (S2)',
            'signatoryphotoadnfile' => 'Photo (S2)',
            'addressadnfile' => 'Address (S2)',
            'coifile' => 'COI',
            'moafile' => 'MOA',
            'aoafile' => 'AOA',
            'brfile' => 'Board Resolution',
            'udyamfile' => 'Udyam',
            'gstinfile' => 'GST Certificate',
            'businesspanfile' => 'Business PAN',
            'bofile' => 'Business Ownership',
            'rentfile' => 'Rent Agreement',
            'annexurebfile' => 'Annexure B',
            'cancelledchequefile' => 'Cancelled Cheque',
            'signatorysignfile' => 'Signature (S1)',
            'signatorysignadnfile' => 'Signature (S2)',
            'app_file' => 'Application PDF'
        ];
        ?>
        <div class="ld-doc-grid">
            <?php foreach ($docSlots as $col => $label):
                $has = $docs && !empty($docs[$col]); ?>
                <div class="ld-doc-item <?= $has ? 'has' : '' ?>">
                    <i class="bx <?= $has ? 'bx-check-circle' : 'bx-x-circle' ?>"></i>
                    <?= htmlspecialchars($label) ?>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- ============ 5. BANK ============ -->
    <div class="ld-section">
        <div class="ld-sec-head">
            <div class="ld-sec-icon pink"><i class='bx bx-credit-card'></i></div>
            <div class="ld-sec-title">Bank Details</div>
            <div class="ld-sec-meta"><?= statusChip($app['bankverification']) ?></div>
        </div>
        <div class="ld-kv">
            <div class="ld-row"><span class="ld-lbl">Account Name</span><span class="ld-val"><?= htmlspecialchars($app['accountname'] ?: '—') ?></span></div>
            <div class="ld-row"><span class="ld-lbl">Bank Name</span><span class="ld-val"><?= htmlspecialchars($app['bankname'] ?: '—') ?></span></div>
            <div class="ld-row"><span class="ld-lbl">Branch</span><span class="ld-val"><?= htmlspecialchars($app['branchname'] ?: '—') ?></span></div>
            <div class="ld-row"><span class="ld-lbl">A/c Number</span><span class="ld-val mono"><?= htmlspecialchars($app['accountnumber'] ?: '—') ?></span></div>
            <div class="ld-row"><span class="ld-lbl">IFSC</span><span class="ld-val mono"><?= htmlspecialchars($app['ifsccode'] ?: '—') ?></span></div>
            <div class="ld-row"><span class="ld-lbl">A/c Type</span><span class="ld-val"><?= htmlspecialchars($app['accounttype'] ?: '—') ?></span></div>
        </div>
    </div>

    <!-- ============ 6. MERCHANT REGISTRATION ============ -->
    <?php if ($merchant): ?>
    <div class="ld-section">
        <div class="ld-sec-head">
            <div class="ld-sec-icon"><i class='bx bx-user-pin'></i></div>
            <div class="ld-sec-title">Merchant Account (merchant_info)</div>
            <div class="ld-sec-meta">ID: <?= htmlspecialchars((string)$merchant['merchant_id']) ?></div>
        </div>
        <div class="ld-kv">
            <div class="ld-row"><span class="ld-lbl">Username</span><span class="ld-val"><?= htmlspecialchars($merchant['username'] ?: '—') ?></span></div>
            <div class="ld-row"><span class="ld-lbl">Email</span><span class="ld-val"><?= htmlspecialchars($merchant['email'] ?: '—') ?></span></div>
            <div class="ld-row"><span class="ld-lbl">Phone</span><span class="ld-val mono"><?= htmlspecialchars($merchant['phone'] ?: '—') ?></span></div>
            <div class="ld-row"><span class="ld-lbl">Registered At</span><span class="ld-val"><?= htmlspecialchars(fmtTime($merchant['date'] ?? null)) ?></span></div>
            <div class="ld-row"><span class="ld-lbl">PG Auth Create</span><span class="ld-val">
                <?= statusChip($merchant['merchant_create_pg']) ?>
                <?php if (!empty($merchant['merchant_create_pg_msg'])): ?>
                    <button class="ld-eye" data-payload="regpg" data-title="Merchant Registration → PG Response"><i class="bx bx-show"></i></button>
                    <script type="application/json" id="payload-regpg"><?= htmlspecialchars($merchant['merchant_create_pg_msg'], ENT_NOQUOTES) ?></script>
                <?php endif; ?>
            </span></div>
        </div>
    </div>
    <?php endif; ?>

    <!-- ============ 7. AUDIT LOG ============ -->
    <div class="ld-section">
        <div class="ld-sec-head">
            <div class="ld-sec-icon red"><i class='bx bx-history'></i></div>
            <div class="ld-sec-title">Audit Trail</div>
            <div class="ld-sec-meta"><?= count($audits) ?> entries</div>
        </div>
        <?php if (empty($audits)): ?>
            <div class="ld-empty-mini">No audit entries for this application.</div>
        <?php else: ?>
            <table class="ld-audit">
                <thead>
                    <tr>
                        <th>Time</th>
                        <th>Admin</th>
                        <th>Action</th>
                        <th>Field</th>
                        <th>Old → New</th>
                        <th>IP</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($audits as $i => $a):
                        $oldVal = $a['old_value_dec'] !== '' ? $a['old_value_dec'] : ($a['old_value'] ?? '');
                        $newVal = $a['new_value_dec'] !== '' ? $a['new_value_dec'] : ($a['new_value'] ?? '');
                        $oldShort = strlen((string)$oldVal) > 80 ? substr((string)$oldVal, 0, 80) . '…' : $oldVal;
                        $newShort = strlen((string)$newVal) > 80 ? substr((string)$newVal, 0, 80) . '…' : $newVal;
                        $needsEye = strlen((string)$oldVal) > 80 || strlen((string)$newVal) > 80;
                    ?>
                        <tr>
                            <td style="font-family:'JetBrains Mono',monospace;font-size:11px;color:#475569;white-space:nowrap;"><?= htmlspecialchars(fmtTime($a['created_at'])) ?></td>
                            <td style="font-size:11.5px;"><?= htmlspecialchars($a['admin_email'] ?: '—') ?></td>
                            <td><span class="ld-chip c-none" style="font-size:9.5px;"><?= htmlspecialchars($a['action_type'] ?: '—') ?></span></td>
                            <td style="font-family:'JetBrains Mono',monospace;font-size:11px;"><?= htmlspecialchars($a['field_name'] ?: '—') ?></td>
                            <td style="font-size:11.5px;color:#475569;max-width:280px;">
                                <div><b style="color:#dc2626;">−</b> <?= htmlspecialchars((string)$oldShort ?: '—') ?></div>
                                <div><b style="color:#16a34a;">+</b> <?= htmlspecialchars((string)$newShort ?: '—') ?></div>
                                <?php if ($needsEye): ?>
                                    <button class="ld-eye" style="margin-top:4px;margin-left:0" data-payload="audit-<?= $i ?>" data-title="Audit #<?= htmlspecialchars((string)$a['id']) ?>"><i class="bx bx-show"></i> Full</button>
                                    <script type="application/json" id="payload-audit-<?= $i ?>"><?= htmlspecialchars(json_encode(['old' => $oldVal, 'new' => $newVal], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), ENT_NOQUOTES) ?></script>
                                <?php endif; ?>
                            </td>
                            <td style="font-family:'JetBrains Mono',monospace;font-size:11px;color:#94a3b8;"><?= htmlspecialchars($a['ip_address'] ?: '—') ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>

</div>
</div>

<!-- ============ Big JSON popup ============ -->
<div class="ldj-overlay" id="ldjOverlay">
    <div class="ldj-modal">
        <div class="ldj-head">
            <h3 id="ldjTitle">Response</h3>
            <button class="ldj-close" id="ldjClose"><i class='bx bx-x'></i></button>
        </div>
        <div class="ldj-body">
            <pre id="ldjBody">—</pre>
        </div>
        <div class="ldj-foot">
            <button class="ldj-btn copy" id="ldjCopy"><i class='bx bx-copy'></i> Copy</button>
            <button class="ldj-btn close" id="ldjDone">Close</button>
        </div>
    </div>
</div>

<!-- payloads embedded for eye buttons -->
<script type="application/json" id="payload-pep1"><?= htmlspecialchars((string)($app['merchant_pep_response'] ?? ''), ENT_NOQUOTES) ?></script>
<script type="application/json" id="payload-pep2"><?= htmlspecialchars((string)($app['merchant_pep_response_adn'] ?? ''), ENT_NOQUOTES) ?></script>
<script type="application/json" id="payload-apppg"><?= htmlspecialchars((string)($app['application_create_pg_msg'] ?? ''), ENT_NOQUOTES) ?></script>
<script type="application/json" id="payload-merpg"><?= htmlspecialchars((string)($app['merchant_on_pg_msg'] ?? ''), ENT_NOQUOTES) ?></script>

<script>
(function () {
    const overlay = document.getElementById('ldjOverlay');
    const closeX  = document.getElementById('ldjClose');
    const done    = document.getElementById('ldjDone');
    const titleEl = document.getElementById('ldjTitle');
    const body    = document.getElementById('ldjBody');
    const copyBtn = document.getElementById('ldjCopy');

    function open(title, content) {
        titleEl.textContent = title || 'Response';
        // try to pretty-print JSON
        let display = (content || '').toString();
        try {
            const parsed = JSON.parse(display);
            display = JSON.stringify(parsed, null, 2);
        } catch (e) { /* keep raw */ }
        body.textContent = display !== '' ? display : '(no content saved)';
        overlay.classList.add('show');
    }
    function close() { overlay.classList.remove('show'); }

    closeX.addEventListener('click', close);
    done.addEventListener('click', close);
    overlay.addEventListener('click', (e) => { if (e.target === overlay) close(); });
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && overlay.classList.contains('show')) close(); });

    copyBtn.addEventListener('click', async () => {
        try {
            await navigator.clipboard.writeText(body.textContent || '');
            copyBtn.classList.add('copied');
            const orig = copyBtn.innerHTML;
            copyBtn.innerHTML = "<i class='bx bx-check'></i> Copied";
            setTimeout(() => { copyBtn.classList.remove('copied'); copyBtn.innerHTML = orig; }, 1500);
        } catch (e) {
            const ta = document.createElement('textarea');
            ta.value = body.textContent || ''; ta.style.position='fixed'; ta.style.opacity='0';
            document.body.appendChild(ta); ta.select();
            try { document.execCommand('copy'); } catch (e2) {}
            document.body.removeChild(ta);
        }
    });

    const titlesByKey = {
        'pep1'  : 'PEP Screening Response — Signatory 1',
        'pep2'  : 'PEP Screening Response — Signatory 2',
        'apppg' : 'PG Application Push Response',
        'merpg' : 'PG Merchant Tech Push Response',
        'regpg' : 'Merchant Registration → PG Response'
    };

    document.querySelectorAll('.ld-eye').forEach(btn => {
        btn.addEventListener('click', () => {
            const key  = btn.dataset.payload;
            const node = document.getElementById('payload-' + key);
            const customTitle = btn.dataset.title;
            const title = customTitle || titlesByKey[key] || ('Payload — ' + key);
            const content = node ? node.textContent : '';
            open(title, content);
        });
    });
})();
</script>

<?php include 'template/footer-copyright.php'; ?>
</div>
