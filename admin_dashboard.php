<?php
/* ============================================================================
 *  Admin Dashboard — premium analytics homepage.
 *  KPIs · funnel · weekly signups · status donut · entity bar · review queues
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
require_perm('view_dashboard', 'merchants-list.php');

require_once __DIR__ . '/lib/admin_session_guard.php';
include __DIR__ . '/auth/kms/kms_config.php';

/* small safe-decrypt for entity etc. */
function dashDecrypt($val) {
    static $kms = [], $cache = [];
    if (is_null($val)) return '';
    if (!is_string($val)) return $val;
    if (isset($cache[$val])) return $cache[$val];
    global $kmsClient;
    $decoded = json_decode(base64_decode($val), true);
    if (!is_array($decoded) || !isset($decoded['key'])) { $cache[$val] = $val; return $val; }
    try {
        $kh = $decoded['key'];
        if (isset($kms[$kh])) $plainKey = $kms[$kh];
        else { $r = $kmsClient->decrypt(['CiphertextBlob' => base64_decode($decoded['key'])]); $plainKey = $r['Plaintext']; $kms[$kh] = $plainKey; }
        $p = openssl_decrypt(base64_decode($decoded['ciphertext']), 'aes-256-gcm', $plainKey, OPENSSL_RAW_DATA, base64_decode($decoded['iv']), base64_decode($decoded['tag']));
        $cache[$val] = $p !== false ? $p : '';
        return $cache[$val];
    } catch (\Throwable $e) { return ''; }
}

/* ============ KPIs ============ */
$kpi = [
    'total'         => 0,
    'submitted'     => 0,
    'approved'      => 0,
    'rejected'      => 0,
    'inreview'      => 0,
    'pg_pushed'     => 0,
    'pg_failed'     => 0,
    'pg_add'        => 0,   /* application created on PG (application_create_pg=success) */
    'pg_create'     => 0,   /* merchant created on PG (pg_merchant_id generated) */
    'blocked'       => 0,
    'merchants'     => 0,
    'active_sess'   => 0,
];

$r = mysqli_query($mysqli, "SELECT COUNT(*) c FROM business_applications WHERE merchant_trash='n'");
$kpi['total'] = $r ? (int)mysqli_fetch_assoc($r)['c'] : 0;

$r = mysqli_query($mysqli, "SELECT COUNT(*) c FROM business_applications WHERE merchant_trash='n' AND submitted_at IS NOT NULL");
$kpi['submitted'] = $r ? (int)mysqli_fetch_assoc($r)['c'] : 0;

$r = mysqli_query($mysqli, "SELECT COUNT(*) c FROM business_applications WHERE merchant_trash='n' AND LOWER(status) IN ('approved','verified')");
$kpi['approved'] = $r ? (int)mysqli_fetch_assoc($r)['c'] : 0;

$r = mysqli_query($mysqli, "SELECT COUNT(*) c FROM business_applications WHERE merchant_trash='n' AND LOWER(status) IN ('rejected','cancelled')");
$kpi['rejected'] = $r ? (int)mysqli_fetch_assoc($r)['c'] : 0;

$r = mysqli_query($mysqli, "SELECT COUNT(*) c FROM business_applications WHERE merchant_trash='n' AND LOWER(status) IN ('in review','pending')");
$kpi['inreview'] = $r ? (int)mysqli_fetch_assoc($r)['c'] : 0;

/* PG ADD — merchant created on PG (merchant_info.merchant_create_pg). This is
   the same "Created" pill shown on merchants_info.php. */
$r = mysqli_query($mysqli, "SELECT COUNT(*) c FROM merchant_info WHERE LOWER(TRIM(merchant_create_pg))='success'");
$kpi['pg_add']    = $r ? (int)mysqli_fetch_assoc($r)['c'] : 0;
$kpi['pg_pushed'] = $kpi['pg_add'];   /* keep legacy key for funnel/success-rate */

$r = mysqli_query($mysqli, "SELECT COUNT(*) c FROM merchant_info WHERE LOWER(TRIM(merchant_create_pg))='error'");
$kpi['pg_failed'] = $r ? (int)mysqli_fetch_assoc($r)['c'] : 0;

/* PG CREATE — merchant created on PG (pg_merchant_id generated). Count works
   whether or not pg_merchant_id is encrypted, since we only check presence. */
$r = mysqli_query($mysqli, "SELECT COUNT(*) c FROM business_applications WHERE pg_merchant_id IS NOT NULL AND TRIM(pg_merchant_id) <> ''");
$kpi['pg_create'] = $r ? (int)mysqli_fetch_assoc($r)['c'] : 0;

$r = mysqli_query($mysqli, "SELECT COUNT(*) c FROM merchant_info WHERE merchant_blocked='yes'");
$kpi['blocked'] = $r ? (int)mysqli_fetch_assoc($r)['c'] : 0;

$r = mysqli_query($mysqli, "SELECT COUNT(*) c FROM merchant_info");
$kpi['merchants'] = $r ? (int)mysqli_fetch_assoc($r)['c'] : 0;

$r = mysqli_query($mysqli, "SELECT COUNT(*) c FROM user_sessions WHERE status='active'");
$kpi['active_sess'] = $r ? (int)mysqli_fetch_assoc($r)['c'] : 0;

/* ============ FUNNEL ============ */
$funnel = [
    'registered' => $kpi['merchants'],
    'started'    => 0,
    'submitted'  => $kpi['submitted'],
    'approved'   => $kpi['approved'],
    'pushed'     => $kpi['pg_pushed'],
];
$r = mysqli_query($mysqli, "SELECT COUNT(*) c FROM business_applications WHERE merchant_trash='n' AND onboarding_step >= 1");
$funnel['started'] = $r ? (int)mysqli_fetch_assoc($r)['c'] : 0;

/* ============ WEEKLY SIGNUPS (last 14 days) ============ */
$signupSeries = [];
for ($i = 13; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-$i day"));
    $signupSeries[$d] = 0;
}
$r = mysqli_query($mysqli, "
    SELECT DATE(created_at) d, COUNT(*) c
      FROM business_applications
     WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 13 DAY)
     GROUP BY DATE(created_at)
");
if ($r) while ($row = mysqli_fetch_assoc($r)) {
    if (isset($signupSeries[$row['d']])) $signupSeries[$row['d']] = (int)$row['c'];
}

/* ============ STATUS DISTRIBUTION ============ */
$statusDist = [];
$r = mysqli_query($mysqli, "
    SELECT LOWER(TRIM(IFNULL(status,'Pending'))) s, COUNT(*) c
      FROM business_applications WHERE merchant_trash='n'
     GROUP BY s
");
if ($r) while ($row = mysqli_fetch_assoc($r)) {
    $s = $row['s'] ?: 'pending';
    $statusDist[$s] = (int)$row['c'];
}

/* ============ ENTITY DISTRIBUTION ============ */
$entityDist = [];
$r = mysqli_query($mysqli, "SELECT entity FROM business_applications WHERE merchant_trash='n' AND entity IS NOT NULL");
if ($r) while ($row = mysqli_fetch_assoc($r)) {
    $e = trim((string) dashDecrypt($row['entity'] ?? ''));
    if ($e === '') $e = 'Unknown';
    if (!isset($entityDist[$e])) $entityDist[$e] = 0;
    $entityDist[$e]++;
}
arsort($entityDist);
$entityDist = array_slice($entityDist, 0, 6, true);

/* ============ REVIEW QUEUES ============ */
$queueCounts = [
    'pep_flagged' => 0,
    'kyc_pending' => 0,
    'bank_pending' => 0,
    'pg_failed'   => $kpi['pg_failed'],
];
$r = mysqli_query($mysqli, "SELECT merchant_pep_flag, merchant_pep_flag_adn FROM business_applications WHERE merchant_trash='n'");
if ($r) while ($row = mysqli_fetch_assoc($r)) {
    $a = strtolower(trim((string) dashDecrypt($row['merchant_pep_flag']     ?? '')));
    $b = strtolower(trim((string) dashDecrypt($row['merchant_pep_flag_adn'] ?? '')));
    if ($a === 'flagged' || $a === 'under_review' || $b === 'flagged' || $b === 'under_review') {
        $queueCounts['pep_flagged']++;
    }
}
$r = mysqli_query($mysqli, "SELECT kycverification FROM business_applications WHERE merchant_trash='n'");
if ($r) while ($row = mysqli_fetch_assoc($r)) {
    $v = strtolower(trim((string) dashDecrypt($row['kycverification'] ?? '')));
    if ($v === 'in review' || $v === 'pending') $queueCounts['kyc_pending']++;
}
$r = mysqli_query($mysqli, "SELECT bankverification FROM business_applications WHERE merchant_trash='n'");
if ($r) while ($row = mysqli_fetch_assoc($r)) {
    $v = strtolower(trim((string) dashDecrypt($row['bankverification'] ?? '')));
    if ($v === 'in review' || $v === 'pending') $queueCounts['bank_pending']++;
}

/* ============ RECENT ACTIVITY ============ */
$recent = [];
$r = mysqli_query($mysqli, "SELECT id, application_id, admin_email, action_type, created_at FROM audit_logs ORDER BY id DESC LIMIT 8");
if ($r) while ($row = mysqli_fetch_assoc($r)) $recent[] = $row;

/* ============ RECENT MERCHANTS ============ */
$recentMerchants = [];
$r = mysqli_query($mysqli, "
    SELECT id, businessname, status, created_at
      FROM business_applications
     WHERE merchant_trash='n'
     ORDER BY created_at DESC LIMIT 6
");
if ($r) while ($row = mysqli_fetch_assoc($r)) {
    $row['businessname'] = dashDecrypt($row['businessname']);
    $recentMerchants[] = $row;
}

/* PG success rate */
$pgTotal = $kpi['pg_pushed'] + $kpi['pg_failed'];
$pgSuccessRate = $pgTotal > 0 ? round(($kpi['pg_pushed'] / $pgTotal) * 100, 1) : 0;

/* Conversion rate */
$convRate = $funnel['registered'] > 0 ? round(($funnel['pushed'] / $funnel['registered']) * 100, 1) : 0;

$__currentPage = basename($_SERVER['PHP_SELF']);
$adminName = htmlspecialchars($_SESSION['user']['username'] ?? 'Admin');
?>
<?php include 'template/header.php'; ?>

<style>
:root {
    --ad-ink: #0e1726;
    --ad-muted: #64748b;
    --ad-line: #e6eaf2;
}

/* HERO — minimal flat */
.ad-hero {
    background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);
    color: #fff;
    border-radius: 16px;
    padding: 20px 24px;
    margin-bottom: 18px;
    position: relative;
    overflow: hidden;
    box-shadow: 0 1px 0 rgba(255,255,255,0.04) inset, 0 6px 20px rgba(11,18,32,0.18);
}
.ad-hero > * { position: relative; z-index: 1; }
.ad-hero-row { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 18px; }
.ad-hero,
.ad-hero h1,
.ad-hero h2,
.ad-hero p,
.ad-hero span,
.ad-hero div { color: #fff !important; }
.ad-hero h1 { font-size: 20px; font-weight: 700; letter-spacing: -0.4px; margin: 0; color: #ffffff !important; }
.ad-hero .ad-sub { font-size: 12.5px; color: #94a3b8 !important; margin-top: 3px; }
.ad-hero-stat {
    display: inline-flex;
    flex-direction: column;
    padding: 8px 14px;
    background: rgba(255,255,255,0.05);
    border: 1px solid rgba(255,255,255,0.08);
    border-radius: 10px;
    min-width: 110px;
}
.ad-hero-stat .lbl { font-size: 9.5px; text-transform: uppercase; letter-spacing: 0.6px; color: #94a3b8; font-weight: 600; }
.ad-hero-stat .val { font-size: 17px; font-weight: 700; letter-spacing: -0.3px; margin-top: 1px; }
.ad-hero-stat .delta { font-size: 10px; color: #86efac; margin-top: 1px; font-weight: 500; }

/* KPI cards — premium with subtle gradient + glow accent */
.ad-kpi-row {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(190px, 1fr));
    gap: 12px;
    margin-bottom: 18px;
}
.ad-kpi {
    background: #fff;
    border: 1px solid var(--ad-line);
    border-radius: 14px;
    padding: 16px 18px 14px;
    transition: 0.25s cubic-bezier(.4,0,.2,1);
    position: relative;
    overflow: hidden;
}
/* Subtle colored accent line on the LEFT edge */
.ad-kpi::before {
    content: '';
    position: absolute;
    left: 0; top: 18px; bottom: 18px;
    width: 3px;
    border-radius: 0 100px 100px 0;
    background: #cbd5e1;
    transition: 0.25s ease;
}
/* Decorative blurred glow blob in the bottom-right corner */
.ad-kpi::after {
    content: '';
    position: absolute;
    bottom: -30px; right: -30px;
    width: 100px; height: 100px;
    border-radius: 50%;
    background: radial-gradient(circle, rgba(59,130,246,0.10) 0%, transparent 70%);
    opacity: 0;
    transition: 0.35s ease;
    pointer-events: none;
}
.ad-kpi:hover {
    transform: translateY(-2px);
    border-color: transparent;
    box-shadow: 0 12px 28px rgba(11,18,32,0.08);
}
.ad-kpi:hover::after { opacity: 1; }
.ad-kpi:hover::before { width: 5px; }
.ad-kpi .ic {
    width: 36px; height: 36px;
    border-radius: 10px;
    display: grid; place-items: center;
    font-size: 18px;
    margin-bottom: 10px;
    background: #f1f5f9;
    color: #64748b;
    box-shadow: 0 4px 10px rgba(11,18,32,0.04);
    transition: 0.25s ease;
}
.ad-kpi:hover .ic { transform: scale(1.05); }

/* Per-color theming — gradient icon, matching accent line, matching glow */
.ad-kpi.c-blue::before   { background: linear-gradient(180deg, #3b82f6, #1d4ed8); }
.ad-kpi.c-blue   .ic     { background: linear-gradient(135deg, #dbeafe, #bfdbfe); color: #1d4ed8; box-shadow: 0 4px 14px rgba(59,130,246,0.20); }
.ad-kpi.c-blue:hover::after  { background: radial-gradient(circle, rgba(59,130,246,0.18) 0%, transparent 70%); }

.ad-kpi.c-green::before  { background: linear-gradient(180deg, #22c55e, #15803d); }
.ad-kpi.c-green  .ic     { background: linear-gradient(135deg, #dcfce7, #bbf7d0); color: #15803d; box-shadow: 0 4px 14px rgba(34,197,94,0.20); }
.ad-kpi.c-green:hover::after { background: radial-gradient(circle, rgba(34,197,94,0.18) 0%, transparent 70%); }

.ad-kpi.c-amber::before  { background: linear-gradient(180deg, #f59e0b, #b45309); }
.ad-kpi.c-amber  .ic     { background: linear-gradient(135deg, #fef3c7, #fde68a); color: #b45309; box-shadow: 0 4px 14px rgba(245,158,11,0.20); }
.ad-kpi.c-amber:hover::after { background: radial-gradient(circle, rgba(245,158,11,0.18) 0%, transparent 70%); }

.ad-kpi.c-red::before    { background: linear-gradient(180deg, #ef4444, #b91c1c); }
.ad-kpi.c-red    .ic     { background: linear-gradient(135deg, #fee2e2, #fecaca); color: #b91c1c; box-shadow: 0 4px 14px rgba(239,68,68,0.20); }
.ad-kpi.c-red:hover::after   { background: radial-gradient(circle, rgba(239,68,68,0.18) 0%, transparent 70%); }

.ad-kpi.c-indigo::before { background: linear-gradient(180deg, #6366f1, #4338ca); }
.ad-kpi.c-indigo .ic     { background: linear-gradient(135deg, #eef2ff, #c7d2fe); color: #4338ca; box-shadow: 0 4px 14px rgba(99,102,241,0.20); }
.ad-kpi.c-indigo:hover::after{ background: radial-gradient(circle, rgba(99,102,241,0.18) 0%, transparent 70%); }

.ad-kpi.c-cyan::before   { background: linear-gradient(180deg, #06b6d4, #0e7490); }
.ad-kpi.c-cyan   .ic     { background: linear-gradient(135deg, #cffafe, #a5f3fc); color: #0e7490; box-shadow: 0 4px 14px rgba(6,182,212,0.20); }
.ad-kpi.c-cyan:hover::after  { background: radial-gradient(circle, rgba(6,182,212,0.18) 0%, transparent 70%); }

.ad-kpi.c-pink::before   { background: linear-gradient(180deg, #ec4899, #be185d); }
.ad-kpi.c-pink   .ic     { background: linear-gradient(135deg, #fce7f3, #fbcfe8); color: #be185d; box-shadow: 0 4px 14px rgba(236,72,153,0.20); }
.ad-kpi.c-pink:hover::after  { background: radial-gradient(circle, rgba(236,72,153,0.18) 0%, transparent 70%); }

.ad-kpi.c-slate::before  { background: linear-gradient(180deg, #64748b, #334155); }
.ad-kpi.c-slate  .ic     { background: linear-gradient(135deg, #f1f5f9, #cbd5e1); color: #334155; box-shadow: 0 4px 14px rgba(71,85,105,0.20); }
.ad-kpi.c-slate:hover::after { background: radial-gradient(circle, rgba(71,85,105,0.18) 0%, transparent 70%); }

.ad-kpi .lbl { font-size: 10.5px; text-transform: uppercase; letter-spacing: 0.7px; color: var(--ad-muted); font-weight: 700; }
.ad-kpi .val {
    font-size: 26px;
    font-weight: 800;
    color: var(--ad-ink);
    letter-spacing: -0.6px;
    line-height: 1.1;
    margin-top: 4px;
    /* subtle text gradient for premium feel */
    background: linear-gradient(135deg, #0e1726 0%, #334155 100%);
    -webkit-background-clip: text;
    background-clip: text;
    -webkit-text-fill-color: transparent;
}
.ad-kpi .sub {
    font-size: 11px;
    color: #94a3b8;
    margin-top: 4px;
    font-weight: 500;
}

/* Section card — minimal flat */
.ad-card {
    background: #fff;
    border: 1px solid var(--ad-line);
    border-radius: 12px;
    padding: 16px 18px;
    margin-bottom: 14px;
}
.ad-card-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    margin-bottom: 12px;
}
.ad-card-head h3 {
    font-size: 13px;
    font-weight: 700;
    color: var(--ad-ink);
    margin: 0;
    display: flex;
    align-items: center;
    gap: 8px;
    letter-spacing: -0.2px;
}
.ad-card-head h3 .pin {
    width: 22px; height: 22px;
    border-radius: 6px;
    background: #eef2ff;
    color: #4338ca;
    display: grid; place-items: center;
    font-size: 12px;
}
.ad-card-head .meta { font-size: 11px; color: var(--ad-muted); font-weight: 500; }

/* Grid layouts — compact */
.ad-grid-2  { display: grid; grid-template-columns: 1.5fr 1fr; gap: 12px; align-items: stretch; }
.ad-grid-3  { display: grid; grid-template-columns: repeat(3, 1fr); gap: 12px; }
.ad-grid-22 { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
.ad-grid-2 > div, .ad-grid-22 > div, .ad-grid-3 > div { min-width: 0; }
@media (max-width: 1280px) { .ad-grid-3 { grid-template-columns: 1fr 1fr; } }
@media (max-width: 900px)  { .ad-grid-2, .ad-grid-22, .ad-grid-3 { grid-template-columns: 1fr; } }

/* Funnel — premium glowing bars */
.ad-funnel { display: flex; flex-direction: column; gap: 14px; }
.ad-funnel-row {
    display: grid;
    grid-template-columns: 130px 1fr auto;
    align-items: center;
    gap: 14px;
    padding: 0;
    position: relative;
}
.ad-funnel-row .lbl {
    font-size: 12px;
    font-weight: 700;
    color: var(--ad-ink);
    display: flex;
    align-items: center;
    gap: 7px;
    letter-spacing: -0.1px;
}
.ad-funnel-row .lbl::before {
    content: '';
    width: 6px; height: 6px;
    border-radius: 50%;
    flex-shrink: 0;
    box-shadow: 0 0 0 3px rgba(255,255,255,0.6);
}
.ad-funnel-row .bar {
    height: 10px;
    background: #f1f5f9;
    border-radius: 100px;
    overflow: hidden;
    position: relative;
    box-shadow: 0 0 0 1px rgba(11,18,32,0.03) inset;
}
.ad-funnel-row .fill {
    height: 100%;
    border-radius: 100px;
    transition: width 0.8s cubic-bezier(.16, 1, .3, 1);
    position: relative;
    overflow: hidden;
}
/* shimmer sweep across each bar */
.ad-funnel-row .fill::after {
    content: '';
    position: absolute;
    inset: 0;
    background: linear-gradient(90deg,
        transparent 0%,
        rgba(255,255,255,0.45) 50%,
        transparent 100%);
    transform: translateX(-100%);
    animation: funnelShimmer 3.2s ease-in-out infinite;
}
@keyframes funnelShimmer {
    0%   { transform: translateX(-100%); }
    60%  { transform: translateX(220%); }
    100% { transform: translateX(220%); }
}

/* Per-step colors — bar + glow + dot */
.ad-funnel-row.s1 .lbl::before { background: #3b82f6; box-shadow: 0 0 0 3px rgba(59,130,246,0.20); }
.ad-funnel-row.s1 .fill { background: linear-gradient(90deg, #60a5fa, #3b82f6 50%, #1d4ed8); box-shadow: 0 4px 14px rgba(59,130,246,0.45), 0 0 18px rgba(59,130,246,0.25); }

.ad-funnel-row.s2 .lbl::before { background: #6366f1; box-shadow: 0 0 0 3px rgba(99,102,241,0.20); }
.ad-funnel-row.s2 .fill { background: linear-gradient(90deg, #818cf8, #6366f1 50%, #4338ca); box-shadow: 0 4px 14px rgba(99,102,241,0.45), 0 0 18px rgba(99,102,241,0.25); }

.ad-funnel-row.s3 .lbl::before { background: #8b5cf6; box-shadow: 0 0 0 3px rgba(139,92,246,0.20); }
.ad-funnel-row.s3 .fill { background: linear-gradient(90deg, #a78bfa, #8b5cf6 50%, #6d28d9); box-shadow: 0 4px 14px rgba(139,92,246,0.45), 0 0 18px rgba(139,92,246,0.25); }

.ad-funnel-row.s4 .lbl::before { background: #16a34a; box-shadow: 0 0 0 3px rgba(34,197,94,0.20); }
.ad-funnel-row.s4 .fill { background: linear-gradient(90deg, #4ade80, #22c55e 50%, #15803d); box-shadow: 0 4px 14px rgba(34,197,94,0.45), 0 0 18px rgba(34,197,94,0.25); }

.ad-funnel-row.s5 .lbl::before { background: #f59e0b; box-shadow: 0 0 0 3px rgba(245,158,11,0.20); }
.ad-funnel-row.s5 .fill { background: linear-gradient(90deg, #fbbf24, #f59e0b 50%, #b45309); box-shadow: 0 4px 14px rgba(245,158,11,0.45), 0 0 18px rgba(245,158,11,0.25); }

.ad-funnel-row .num {
    font-size: 13px;
    font-weight: 800;
    color: var(--ad-ink);
    min-width: 78px;
    text-align: right;
    letter-spacing: -0.3px;
}
.ad-funnel-row .num small {
    display: inline-block;
    margin-left: 6px;
    padding: 1px 7px;
    border-radius: 100px;
    background: #f1f5f9;
    color: #64748b;
    font-weight: 700;
    font-size: 10px;
    vertical-align: middle;
}

/* Action Queue card — give it a soft inner glow header */
.ad-funnel-card-head-glow {
    position: relative;
}
.ad-funnel-card-head-glow::after {
    content: '';
    position: absolute;
    top: -16px; right: -16px;
    width: 160px; height: 160px;
    background: radial-gradient(circle, rgba(99,102,241,0.10) 0%, transparent 70%);
    border-radius: 50%;
    pointer-events: none;
    z-index: 0;
}

/* Queue widgets — premium polish */
.ad-queue {
    background: #fafbfc;
    border: 1px solid #eef2f7;
    border-radius: 12px;
    padding: 12px 14px;
    display: flex;
    align-items: center;
    gap: 12px;
    transition: 0.25s cubic-bezier(.4,0,.2,1);
    position: relative;
    overflow: hidden;
}
.ad-queue::after {
    content: '';
    position: absolute;
    top: -20px; right: -20px;
    width: 80px; height: 80px;
    border-radius: 50%;
    opacity: 0;
    transition: 0.3s ease;
}
.ad-queue:hover {
    background: #fff;
    border-color: transparent;
    transform: translateX(2px);
    box-shadow: 0 8px 22px rgba(11,18,32,0.07);
}
.ad-queue:hover::after { opacity: 1; }
.ad-queue.red:hover::after    { background: radial-gradient(circle, rgba(239,68,68,0.15) 0%, transparent 70%); }
.ad-queue.amber:hover::after  { background: radial-gradient(circle, rgba(245,158,11,0.15) 0%, transparent 70%); }
.ad-queue.cyan:hover::after   { background: radial-gradient(circle, rgba(6,182,212,0.15) 0%, transparent 70%); }
.ad-queue.indigo:hover::after { background: radial-gradient(circle, rgba(99,102,241,0.15) 0%, transparent 70%); }
.ad-queue > * { position: relative; z-index: 1; }

.ad-queue .qic {
    width: 36px; height: 36px;
    border-radius: 10px;
    display: grid; place-items: center;
    font-size: 18px;
    flex-shrink: 0;
    transition: 0.25s ease;
}
.ad-queue:hover .qic { transform: scale(1.08); }
.ad-queue.red    .qic { background: linear-gradient(135deg, #fee2e2, #fecaca); color: #b91c1c; box-shadow: 0 4px 12px rgba(239,68,68,0.18); }
.ad-queue.amber  .qic { background: linear-gradient(135deg, #fef3c7, #fde68a); color: #b45309; box-shadow: 0 4px 12px rgba(245,158,11,0.18); }
.ad-queue.cyan   .qic { background: linear-gradient(135deg, #cffafe, #a5f3fc); color: #0e7490; box-shadow: 0 4px 12px rgba(6,182,212,0.18); }
.ad-queue.indigo .qic { background: linear-gradient(135deg, #eef2ff, #c7d2fe); color: #4338ca; box-shadow: 0 4px 12px rgba(99,102,241,0.18); }

.ad-queue .qbody { flex: 1; min-width: 0; }
.ad-queue .qcount { font-size: 19px; font-weight: 800; color: var(--ad-ink); line-height: 1; letter-spacing: -0.4px; }
.ad-queue .qlbl { font-size: 11px; color: var(--ad-muted); margin-top: 3px; font-weight: 600; }
.ad-queue .qbtn {
    padding: 6px 12px;
    border-radius: 8px;
    background: #fff;
    border: 1px solid #e2e8f0;
    color: #475569;
    font-size: 11px;
    font-weight: 700;
    cursor: pointer;
    text-decoration: none !important;
    transition: 0.2s ease;
}
.ad-queue.red:hover    .qbtn { background: linear-gradient(135deg, #ef4444, #dc2626); color: #fff !important; border-color: transparent; box-shadow: 0 4px 12px rgba(239,68,68,0.30); }
.ad-queue.amber:hover  .qbtn { background: linear-gradient(135deg, #f59e0b, #d97706); color: #fff !important; border-color: transparent; box-shadow: 0 4px 12px rgba(245,158,11,0.30); }
.ad-queue.cyan:hover   .qbtn { background: linear-gradient(135deg, #06b6d4, #0e7490); color: #fff !important; border-color: transparent; box-shadow: 0 4px 12px rgba(6,182,212,0.30); }
.ad-queue.indigo:hover .qbtn { background: linear-gradient(135deg, #6366f1, #4338ca); color: #fff !important; border-color: transparent; box-shadow: 0 4px 12px rgba(99,102,241,0.30); }

/* Activity feed — minimal */
.ad-act { display: flex; flex-direction: column; gap: 2px; }
.ad-act-item {
    display: flex;
    align-items: flex-start;
    gap: 11px;
    padding: 8px 4px;
    border-bottom: 1px solid #f1f5f9;
    transition: 0.15s;
}
.ad-act-item:last-child { border-bottom: none; }
.ad-act-item:hover { background: #fafbfc; }
.ad-act-item .aic {
    width: 26px; height: 26px;
    border-radius: 6px;
    background: #eef2ff;
    color: #4338ca;
    display: grid; place-items: center;
    font-size: 13px;
    flex-shrink: 0;
}
.ad-act-item .ab { flex: 1; min-width: 0; }
.ad-act-item .at { font-size: 12.5px; font-weight: 600; color: var(--ad-ink); }
.ad-act-item .am { font-size: 10.5px; color: var(--ad-muted); margin-top: 2px; font-family: 'JetBrains Mono', monospace; }

/* Recent merchants table */
.ad-rec-table { width: 100%; font-size: 12.5px; }
.ad-rec-table th {
    text-align: left;
    padding: 8px 10px;
    font-size: 10.5px;
    text-transform: uppercase;
    color: var(--ad-muted);
    font-weight: 700;
    letter-spacing: 0.4px;
    border-bottom: 1px solid var(--ad-line);
}
.ad-rec-table td { padding: 10px; border-bottom: 1px solid #f1f5f9; }
.ad-rec-table tr:last-child td { border-bottom: none; }
.ad-rec-table .biz { font-weight: 700; color: var(--ad-ink); }
.ad-rec-table .idc { font-family: 'JetBrains Mono', monospace; color: #1d4ed8; font-weight: 700; }
.ad-rec-pill {
    display: inline-block;
    padding: 2px 9px;
    border-radius: 100px;
    font-size: 10px;
    font-weight: 700;
}
.ad-rec-pill.s-app   { background: #dcfce7; color: #15803d; }
.ad-rec-pill.s-rev   { background: #fef3c7; color: #92400e; }
.ad-rec-pill.s-rej   { background: #fee2e2; color: #b91c1c; }
.ad-rec-pill.s-other { background: #f1f5f9; color: #475569; }

/* 🔧 Compact chart heights */
.ad-chart-box {
    position: relative;
    width: 100%;
    height: 180px;          /* tighter visual height */
}
.ad-chart-box canvas {
    width: 100% !important;
    height: 100% !important;
    max-height: 180px !important;
}
.ad-chart-box.compact { height: 160px; }
.ad-chart-box.compact canvas { max-height: 160px !important; }
.ad-chart-box.tall { height: 220px; }
.ad-chart-box.tall canvas { max-height: 220px !important; }

/* Empty-state placeholder for charts with no data */
.ad-empty-chart {
    height: 100%;
    width: 100%;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 8px;
    color: #94a3b8;
    text-align: center;
    background: repeating-linear-gradient(
        45deg,
        #fafbfd,
        #fafbfd 8px,
        #f4f6fa 8px,
        #f4f6fa 16px
    );
    border-radius: 12px;
    border: 1px dashed #e2e8f0;
}
.ad-empty-chart i { font-size: 32px; color: #cbd5e1; }
.ad-empty-chart .et-t { font-size: 13px; font-weight: 700; color: #64748b; }
.ad-empty-chart .et-s { font-size: 11px; color: #94a3b8; max-width: 220px; }

canvas { max-width: 100%; }
</style>

<div class="wrapper">
<?php include 'template/sidebar-header.php'; ?>

<div class="page-wrapper">
<div class="page-content">

    <!-- ============ HERO ============ -->
    <div class="ad-hero">
        <div class="ad-hero-row">
            <div>
                <h1>Hi, <?= $adminName ?> 👋</h1>
                <div class="ad-sub">Here's what's happening across iMoneyPG today · <?= date('l, d M Y') ?></div>
            </div>
            <div class="d-flex gap-3 flex-wrap">
                <div class="ad-hero-stat">
                    <span class="lbl">PG Success Rate</span>
                    <span class="val"><?= $pgSuccessRate ?>%</span>
                    <span class="delta">▲ live</span>
                </div>
                <div class="ad-hero-stat">
                    <span class="lbl">Conversion</span>
                    <span class="val"><?= $convRate ?>%</span>
                    <span class="delta">registered → pushed</span>
                </div>
                <div class="ad-hero-stat">
                    <span class="lbl">Active Sessions</span>
                    <span class="val"><?= $kpi['active_sess'] ?></span>
                    <span class="delta">right now</span>
                </div>
            </div>
        </div>
    </div>

    <!-- ============ KPI ROW ============ -->
    <div class="ad-kpi-row">
        <div class="ad-kpi c-blue">
            <div class="ic"><i class='bx bx-buildings'></i></div>
            <div class="lbl">Applications</div>
            <div class="val"><?= $kpi['total'] ?></div>
            <div class="sub">Total in system</div>
        </div>
        <div class="ad-kpi c-cyan">
            <div class="ic"><i class='bx bx-user-circle'></i></div>
            <div class="lbl">Merchants</div>
            <div class="val"><?= $kpi['merchants'] ?></div>
            <div class="sub">Registered accounts</div>
        </div>
        <div class="ad-kpi c-amber">
            <div class="ic"><i class='bx bx-time-five'></i></div>
            <div class="lbl">In Review</div>
            <div class="val"><?= $kpi['inreview'] ?></div>
            <div class="sub">Needs attention</div>
        </div>
        <div class="ad-kpi c-green">
            <div class="ic"><i class='bx bx-check-double'></i></div>
            <div class="lbl">Approved</div>
            <div class="val"><?= $kpi['approved'] ?></div>
            <div class="sub">Live merchants</div>
        </div>
        <div class="ad-kpi c-red">
            <div class="ic"><i class='bx bx-x-circle'></i></div>
            <div class="lbl">Rejected</div>
            <div class="val"><?= $kpi['rejected'] ?></div>
            <div class="sub">Including cancelled</div>
        </div>
        <div class="ad-kpi c-indigo">
            <div class="ic"><i class='bx bx-cloud-upload'></i></div>
            <div class="lbl">PG ADD</div>
            <div class="val"><?= $kpi['pg_add'] ?></div>
            <div class="sub"><?= $kpi['pg_failed'] ?> failed · application on PG</div>
        </div>
        <div class="ad-kpi c-indigo">
            <div class="ic"><i class='bx bx-id-card'></i></div>
            <div class="lbl">PG CREATE</div>
            <div class="val"><?= $kpi['pg_create'] ?></div>
            <div class="sub">Merchant ID generated</div>
        </div>
        <div class="ad-kpi c-slate">
            <div class="ic"><i class='bx bx-block'></i></div>
            <div class="lbl">Blocked</div>
            <div class="val"><?= $kpi['blocked'] ?></div>
            <div class="sub">Merchant accounts</div>
        </div>
        <div class="ad-kpi c-pink">
            <div class="ic"><i class='bx bx-broadcast'></i></div>
            <div class="lbl">Live Now</div>
            <div class="val"><?= $kpi['active_sess'] ?></div>
            <div class="sub">Active sessions</div>
        </div>
    </div>

    <!-- ============ QUICK ACTIONS RIBBON ============ -->
    <style>
        .ad-quick-row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(190px, 1fr));
            gap: 12px;
            margin-bottom: 18px;
        }
        .ad-quick {
            position: relative;
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 14px 16px;
            border-radius: 14px;
            text-decoration: none !important;
            color: #fff !important;
            overflow: hidden;
            transition: 0.25s cubic-bezier(.4,0,.2,1);
            box-shadow: 0 8px 22px rgba(11,18,32,0.10);
        }
        .ad-quick::after {
            content: '';
            position: absolute;
            top: -40px; right: -40px;
            width: 140px; height: 140px;
            border-radius: 50%;
            background: rgba(255,255,255,0.12);
            transition: 0.3s ease;
        }
        .ad-quick:hover { transform: translateY(-3px); box-shadow: 0 14px 30px rgba(11,18,32,0.18); }
        .ad-quick:hover::after { transform: scale(1.2); }
        .ad-quick .qa-ic {
            width: 42px; height: 42px;
            border-radius: 12px;
            background: rgba(255,255,255,0.22);
            backdrop-filter: blur(8px);
            display: grid; place-items: center;
            font-size: 22px;
            flex-shrink: 0;
            position: relative; z-index: 1;
        }
        .ad-quick .qa-body { position: relative; z-index: 1; }
        .ad-quick .qa-lbl {
            font-size: 10.5px; font-weight: 700;
            text-transform: uppercase; letter-spacing: 0.7px;
            opacity: 0.85;
        }
        .ad-quick .qa-title {
            font-size: 14px; font-weight: 800;
            letter-spacing: -0.2px;
            margin-top: 1px;
        }
        .ad-quick .qa-sub {
            font-size: 11px;
            opacity: 0.80;
            margin-top: 1px;
        }
        .ad-quick.qa-blue   { background: linear-gradient(135deg, #3b82f6, #1d4ed8); }
        .ad-quick.qa-green  { background: linear-gradient(135deg, #22c55e, #15803d); }
        .ad-quick.qa-amber  { background: linear-gradient(135deg, #f59e0b, #b45309); }
        .ad-quick.qa-purple { background: linear-gradient(135deg, #8b5cf6, #6d28d9); }
        .ad-quick.qa-rose   { background: linear-gradient(135deg, #ec4899, #be185d); }
        .ad-quick.qa-slate  { background: linear-gradient(135deg, #475569, #1e293b); }

        /* ============ INSIGHTS STRIP ============ */
        .ad-insights {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(230px, 1fr));
            gap: 12px;
            margin-bottom: 18px;
        }
        .ad-insight {
            background: #fff;
            border: 1px solid var(--ad-line);
            border-radius: 14px;
            padding: 14px 16px;
            transition: 0.2s ease;
        }
        .ad-insight:hover { border-color: #cbd5e1; }
        .ad-insight .in-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 8px;
        }
        .ad-insight .in-title {
            font-size: 10.5px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: var(--ad-muted);
            display: flex; align-items: center; gap: 6px;
        }
        .ad-insight .in-title i { font-size: 13px; }
        .ad-insight .in-trend {
            font-size: 10.5px;
            font-weight: 700;
            padding: 2px 8px;
            border-radius: 100px;
        }
        .ad-insight .in-val {
            font-size: 24px;
            font-weight: 800;
            color: var(--ad-ink);
            letter-spacing: -0.5px;
            line-height: 1;
        }
        .ad-insight .in-val small {
            font-size: 12px;
            font-weight: 600;
            color: var(--ad-muted);
            margin-left: 4px;
        }
        .ad-insight .in-bar {
            margin-top: 10px;
            height: 6px;
            background: #f1f5f9;
            border-radius: 100px;
            overflow: hidden;
        }
        .ad-insight .in-bar-fill {
            height: 100%;
            border-radius: 100px;
            transition: width 0.7s cubic-bezier(.16,1,.3,1);
        }
        .ad-insight .in-foot {
            font-size: 10.5px;
            color: var(--ad-muted);
            margin-top: 6px;
            font-weight: 500;
        }
        .ad-insight.ic-blue  .in-bar-fill { background: linear-gradient(90deg, #60a5fa, #1d4ed8); box-shadow: 0 0 12px rgba(59,130,246,0.40); }
        .ad-insight.ic-green .in-bar-fill { background: linear-gradient(90deg, #4ade80, #15803d); box-shadow: 0 0 12px rgba(34,197,94,0.40); }
        .ad-insight.ic-amber .in-bar-fill { background: linear-gradient(90deg, #fbbf24, #b45309); box-shadow: 0 0 12px rgba(245,158,11,0.40); }
        .ad-insight.ic-pink  .in-bar-fill { background: linear-gradient(90deg, #f472b6, #be185d); box-shadow: 0 0 12px rgba(236,72,153,0.40); }
        .ad-insight.ic-blue  .in-title i { color: #1d4ed8; }
        .ad-insight.ic-green .in-title i { color: #15803d; }
        .ad-insight.ic-amber .in-title i { color: #b45309; }
        .ad-insight.ic-pink  .in-title i { color: #be185d; }
        .ad-trend-up   { background: #dcfce7; color: #15803d; }
        .ad-trend-down { background: #fee2e2; color: #b91c1c; }
        .ad-trend-flat { background: #f1f5f9; color: #64748b; }
    </style>

    <div class="ad-quick-row">
        <?php if (has_perm('view_merchants')): ?>
        <a class="ad-quick qa-blue" href="merchants-list.php">
            <div class="qa-ic"><i class='bx bx-grid-alt'></i></div>
            <div class="qa-body">
                <div class="qa-lbl">Browse</div>
                <div class="qa-title">All Merchants</div>
                <div class="qa-sub">View &amp; manage applications</div>
            </div>
        </a>
        <a class="ad-quick qa-amber" href="merchants-list.php?filter=in+review">
            <div class="qa-ic"><i class='bx bx-task'></i></div>
            <div class="qa-body">
                <div class="qa-lbl">Action</div>
                <div class="qa-title">Review Queue</div>
                <div class="qa-sub"><?= $queueCounts['kyc_pending'] + $queueCounts['bank_pending'] ?> pending</div>
            </div>
        </a>
        <?php endif; ?>
        <?php if (has_perm('view_security')): ?>
        <a class="ad-quick qa-rose" href="security_view.php">
            <div class="qa-ic"><i class='bx bx-shield-quarter'></i></div>
            <div class="qa-body">
                <div class="qa-lbl">Security</div>
                <div class="qa-title">Security Center</div>
                <div class="qa-sub"><?= $kpi['blocked'] ?> blocked</div>
            </div>
        </a>
        <?php endif; ?>
        <?php if (has_perm('view_logs')): ?>
        <a class="ad-quick qa-green" href="logs_view.php">
            <div class="qa-ic"><i class='bx bx-file-find'></i></div>
            <div class="qa-body">
                <div class="qa-lbl">Audit</div>
                <div class="qa-title">Application Logs</div>
                <div class="qa-sub">Full timeline</div>
            </div>
        </a>
        <?php endif; ?>
        <?php if (has_perm('view_settings')): ?>
        <a class="ad-quick qa-purple" href="settings.php">
            <div class="qa-ic"><i class='bx bx-cog'></i></div>
            <div class="qa-body">
                <div class="qa-lbl">Configure</div>
                <div class="qa-title">Settings</div>
                <div class="qa-sub">Toggle features</div>
            </div>
        </a>
        <?php endif; ?>
        <?php if (has_perm('view_merchant_sessions')): ?>
        <a class="ad-quick qa-slate" href="merchants_info.php">
            <div class="qa-ic"><i class='bx bx-user-pin'></i></div>
            <div class="qa-body">
                <div class="qa-lbl">Sessions</div>
                <div class="qa-title">Merchant Sessions</div>
                <div class="qa-sub"><?= $kpi['active_sess'] ?> live</div>
            </div>
        </a>
        <?php endif; ?>
    </div>

    <!-- ============ INSIGHTS STRIP ============ -->
    <?php
        /* tiny insight calculations */
        $kycDone     = $kpi['approved'];
        $kycPct      = $kpi['total'] > 0 ? min(100, round(($kycDone / max(1,$kpi['total'])) * 100)) : 0;
        $reviewPct   = $kpi['total'] > 0 ? min(100, round(($kpi['inreview'] / max(1,$kpi['total'])) * 100)) : 0;
        $submitPct   = $kpi['total'] > 0 ? min(100, round(($kpi['submitted'] / max(1,$kpi['total'])) * 100)) : 0;
    ?>
    <div class="ad-insights">
        <div class="ad-insight ic-blue">
            <div class="in-head">
                <div class="in-title"><i class='bx bx-trending-up'></i>Conversion</div>
                <div class="in-trend ad-trend-up"><?= $convRate ?>%</div>
            </div>
            <div class="in-val"><?= $kpi['pg_pushed'] ?><small>/ <?= $kpi['merchants'] ?></small></div>
            <div class="in-bar"><div class="in-bar-fill" style="width: <?= $convRate ?>%;"></div></div>
            <div class="in-foot">Registered → Pushed to PG</div>
        </div>

        <div class="ad-insight ic-green">
            <div class="in-head">
                <div class="in-title"><i class='bx bx-check-shield'></i>KYC Approved</div>
                <div class="in-trend ad-trend-up"><?= $kycPct ?>%</div>
            </div>
            <div class="in-val"><?= $kycDone ?><small>/ <?= $kpi['total'] ?></small></div>
            <div class="in-bar"><div class="in-bar-fill" style="width: <?= $kycPct ?>%;"></div></div>
            <div class="in-foot">of total applications</div>
        </div>

        <div class="ad-insight ic-amber">
            <div class="in-head">
                <div class="in-title"><i class='bx bx-time-five'></i>In Review</div>
                <div class="in-trend ad-trend-flat"><?= $reviewPct ?>%</div>
            </div>
            <div class="in-val"><?= $kpi['inreview'] ?><small>/ <?= $kpi['total'] ?></small></div>
            <div class="in-bar"><div class="in-bar-fill" style="width: <?= $reviewPct ?>%;"></div></div>
            <div class="in-foot">need admin attention</div>
        </div>

        <div class="ad-insight ic-pink">
            <div class="in-head">
                <div class="in-title"><i class='bx bx-check-double'></i>Submitted</div>
                <div class="in-trend ad-trend-flat"><?= $submitPct ?>%</div>
            </div>
            <div class="in-val"><?= $kpi['submitted'] ?><small>/ <?= $kpi['total'] ?></small></div>
            <div class="in-bar"><div class="in-bar-fill" style="width: <?= $submitPct ?>%;"></div></div>
            <div class="in-foot">completed onboarding</div>
        </div>
    </div>

    <!-- ============ FUNNEL + REVIEW QUEUES ============ -->
    <div class="ad-grid-2">
        <div class="ad-card ad-funnel-card-head-glow" style="position:relative;overflow:hidden;">
            <div class="ad-card-head" style="position:relative;z-index:1;">
                <h3>
                    <span class="pin" style="background:linear-gradient(135deg,#dbeafe,#c7d2fe);color:#1d4ed8;box-shadow:0 4px 12px rgba(99,102,241,0.20);">
                        <i class='bx bx-stats'></i>
                    </span>
                    Onboarding Funnel
                </h3>
                <span class="meta">Drop-off across stages</span>
            </div>
            <?php
            $fmax = max(1, $funnel['registered']);
            $fdata = [
                ['Registered',  $funnel['registered'], 's1'],
                ['Onboarding Started', $funnel['started'], 's2'],
                ['Submitted',   $funnel['submitted'], 's3'],
                ['Approved',    $funnel['approved'],  's4'],
                ['Pushed to PG',$funnel['pushed'],    's5'],
            ];
            ?>
            <div class="ad-funnel">
                <?php foreach ($fdata as $f):
                    $pct = $fmax > 0 ? round(($f[1] / $fmax) * 100) : 0;
                ?>
                <div class="ad-funnel-row <?= $f[2] ?>">
                    <div class="lbl"><?= htmlspecialchars($f[0]) ?></div>
                    <div class="bar"><div class="fill" style="width: <?= $pct ?>%;"></div></div>
                    <div class="num"><?= $f[1] ?><small><?= $pct ?>%</small></div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="ad-card">
            <div class="ad-card-head">
                <h3><span class="pin" style="background:linear-gradient(135deg,#fee2e2,#fca5a5);color:#b91c1c;"><i class='bx bx-task'></i></span> Action Queue</h3>
                <span class="meta">Needs your review</span>
            </div>
            <div class="d-flex flex-column gap-2">
                <div class="ad-queue red">
                    <div class="qic"><i class='bx bx-error'></i></div>
                    <div class="qbody">
                        <div class="qcount"><?= $queueCounts['pep_flagged'] ?></div>
                        <div class="qlbl">PEP Flagged / Under Review</div>
                    </div>
                    <a class="qbtn" href="merchants-list.php">Review</a>
                </div>
                <div class="ad-queue amber">
                    <div class="qic"><i class='bx bx-id-card'></i></div>
                    <div class="qbody">
                        <div class="qcount"><?= $queueCounts['kyc_pending'] ?></div>
                        <div class="qlbl">KYC Pending</div>
                    </div>
                    <a class="qbtn" href="merchants-list.php">Review</a>
                </div>
                <div class="ad-queue cyan">
                    <div class="qic"><i class='bx bx-credit-card'></i></div>
                    <div class="qbody">
                        <div class="qcount"><?= $queueCounts['bank_pending'] ?></div>
                        <div class="qlbl">Bank Verification Pending</div>
                    </div>
                    <a class="qbtn" href="merchants-list.php">Review</a>
                </div>
                <div class="ad-queue indigo">
                    <div class="qic"><i class='bx bx-cloud'></i></div>
                    <div class="qbody">
                        <div class="qcount"><?= $queueCounts['pg_failed'] ?></div>
                        <div class="qlbl">PG Push Failed</div>
                    </div>
                    <a class="qbtn" href="merchants-list.php">Retry</a>
                </div>
            </div>
        </div>
    </div>

    <!-- ============ CHARTS — single 3-col row ============ -->
    <?php
        $sumSignups   = array_sum(array_values($signupSeries));
        $sumStatus    = array_sum($statusDist);
        $sumEntity    = array_sum($entityDist);
        $pgChartTotal = $kpi['pg_pushed'] + $kpi['pg_failed'];
    ?>
    <div class="ad-grid-3">
        <div class="ad-card">
            <div class="ad-card-head">
                <h3><span class="pin" style="background:#f0fdf4;color:#15803d;"><i class='bx bx-line-chart'></i></span> Signups · 14d</h3>
                <span class="meta"><?= $sumSignups ?> new</span>
            </div>
            <div class="ad-chart-box">
                <?php if ($sumSignups > 0): ?>
                    <canvas id="ad-signups"></canvas>
                <?php else: ?>
                    <div class="ad-empty-chart">
                        <i class='bx bx-line-chart-down'></i>
                        <div class="et-t">No signups yet</div>
                        <div class="et-s">Daily signups will chart here.</div>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="ad-card">
            <div class="ad-card-head">
                <h3><span class="pin" style="background:#fffbeb;color:#b45309;"><i class='bx bx-pie-chart-alt-2'></i></span> Status</h3>
                <span class="meta"><?= $sumStatus ?> total</span>
            </div>
            <div class="ad-chart-box">
                <?php if ($sumStatus > 0): ?>
                    <canvas id="ad-status"></canvas>
                <?php else: ?>
                    <div class="ad-empty-chart">
                        <i class='bx bx-pie-chart-alt-2'></i>
                        <div class="et-t">No data</div>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="ad-card">
            <div class="ad-card-head">
                <h3><span class="pin" style="background:#eef2ff;color:#4338ca;"><i class='bx bx-bar-chart-alt-2'></i></span> Entity Types</h3>
                <span class="meta">top categories</span>
            </div>
            <div class="ad-chart-box">
                <?php if ($sumEntity > 0): ?>
                    <canvas id="ad-entity"></canvas>
                <?php else: ?>
                    <div class="ad-empty-chart">
                        <i class='bx bx-buildings'></i>
                        <div class="et-t">No entity data</div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- ============ PG HEALTH + RECENT ACTIVITY + RECENT APPS (3-col) ============ -->
    <div class="ad-grid-3">

        <!-- PG Push Health -->
        <div class="ad-card">
            <div class="ad-card-head">
                <h3><span class="pin" style="background:#ecfeff;color:#0e7490;"><i class='bx bx-cloud-upload'></i></span> PG Push Health</h3>
                <span class="meta"><?= $pgSuccessRate ?>%</span>
            </div>
            <div class="ad-chart-box compact">
                <?php if ($pgChartTotal > 0): ?>
                    <canvas id="ad-pg"></canvas>
                <?php else: ?>
                    <div class="ad-empty-chart">
                        <i class='bx bx-cloud-upload'></i>
                        <div class="et-t">No PG pushes yet</div>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Recent Activity (moved here, scrollable) -->
        <div class="ad-card">
            <div class="ad-card-head">
                <h3><span class="pin" style="background:#fdf2f8;color:#be185d;"><i class='bx bx-history'></i></span> Recent Activity</h3>
                <a href="audit/view_audit.php" target="_blank" class="meta" style="color:#1d4ed8;text-decoration:none;">all →</a>
            </div>
            <div style="max-height: 200px; overflow-y: auto; margin: 0 -4px; padding: 0 4px;">
                <?php if (empty($recent)): ?>
                    <div style="text-align:center;padding:14px;color:var(--ad-muted);font-size:12px;">No activity</div>
                <?php else: ?>
                    <div class="ad-act">
                        <?php foreach (array_slice($recent, 0, 6) as $a):
                            $iconMap = [
                                'MERCHANT_BLOCK'           => 'bx-block',
                                'MERCHANT_UNBLOCK'         => 'bx-lock-open-alt',
                                'MERCHANT_DELETE'          => 'bx-trash',
                                'REJECTED_APP_DELETE'      => 'bx-trash',
                                'FORCE_LOGOUT_ALL'         => 'bx-power-off',
                                'FORCE_LOGOUT_MERCHANT'    => 'bx-power-off',
                                'PUSH_APPLICATION_TO_PG'   => 'bx-cloud-upload',
                                'PUSH_MERCHANT_TECH_TO_PG' => 'bx-cloud-upload',
                                'PUSH_MERCHANT_TO_PG'      => 'bx-cloud-upload',
                                'EXPORT_MERCHANTS_XLSX'    => 'bxs-file-export',
                            ];
                            $ic = $iconMap[$a['action_type']] ?? 'bx-pulse';
                        ?>
                        <div class="ad-act-item">
                            <div class="aic"><i class='bx <?= $ic ?>'></i></div>
                            <div class="ab">
                                <div class="at" style="font-size:11.5px;"><?= htmlspecialchars($a['action_type']) ?></div>
                                <div class="am" style="font-size:10px;"><?= htmlspecialchars($a['application_id'] ?: '—') ?> · <?= htmlspecialchars(date('d M, h:i A', strtotime($a['created_at']))) ?></div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Recent Applications -->
        <div class="ad-card">
            <div class="ad-card-head">
                <h3><span class="pin" style="background:#eff6ff;color:#1d4ed8;"><i class='bx bx-building-house'></i></span> Recent Apps</h3>
                <a href="merchants-list.php" class="meta" style="color:#1d4ed8;text-decoration:none;">all →</a>
            </div>
            <div style="max-height: 200px; overflow-y: auto;">
                <table class="ad-rec-table">
                    <tbody>
                    <?php if (empty($recentMerchants)): ?>
                        <tr><td colspan="2" style="text-align:center;padding:14px;color:var(--ad-muted);font-size:12px;">No apps</td></tr>
                    <?php else: foreach (array_slice($recentMerchants, 0, 6) as $m):
                        $s = strtolower(trim((string)$m['status']));
                        if (in_array($s, ['approved','verified'])) $pcls = 's-app';
                        elseif (in_array($s, ['in review','pending'])) $pcls = 's-rev';
                        elseif (in_array($s, ['rejected','cancelled'])) $pcls = 's-rej';
                        else $pcls = 's-other';
                    ?>
                        <tr>
                            <td style="padding:8px 4px;">
                                <div class="idc" style="font-size:10.5px;">#<?= htmlspecialchars($m['id']) ?></div>
                                <div class="biz" style="font-size:11.5px;" title="<?= htmlspecialchars($m['businessname'], ENT_QUOTES) ?>"><?= htmlspecialchars(strlen($m['businessname']) > 16 ? substr($m['businessname'],0,16).'…' : $m['businessname']) ?: '—' ?></div>
                            </td>
                            <td style="padding:8px 4px;text-align:right;">
                                <span class="ad-rec-pill <?= $pcls ?>"><?= htmlspecialchars($m['status'] ?: '—') ?></span>
                            </td>
                        </tr>
                    <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>


</div>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.0/chart.umd.min.js"></script>
<script>
(function () {
    if (typeof Chart === 'undefined') return;

    Chart.defaults.font.family = "'Inter', sans-serif";
    Chart.defaults.font.size = 11;
    Chart.defaults.color = '#64748b';

    /* ===== Signups ===== */
    const signupLabels = <?= json_encode(array_map(fn($d) => date('d M', strtotime($d)), array_keys($signupSeries))) ?>;
    const signupData   = <?= json_encode(array_values($signupSeries)) ?>;
    const ctxSign = document.getElementById('ad-signups');
    if (ctxSign) {
        const grad = ctxSign.getContext('2d').createLinearGradient(0, 0, 0, 200);
        grad.addColorStop(0, 'rgba(59,130,246,0.45)');
        grad.addColorStop(1, 'rgba(59,130,246,0.02)');
        new Chart(ctxSign, {
            type: 'line',
            data: {
                labels: signupLabels,
                datasets: [{
                    label: 'Signups',
                    data: signupData,
                    borderColor: '#1d4ed8',
                    borderWidth: 2.5,
                    backgroundColor: grad,
                    tension: 0.35,
                    fill: true,
                    pointRadius: 3,
                    pointBackgroundColor: '#1d4ed8',
                    pointHoverRadius: 6,
                    pointHoverBackgroundColor: '#fff',
                    pointHoverBorderWidth: 3,
                    pointHoverBorderColor: '#1d4ed8'
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: {
                    y: { beginAtZero: true, grid: { color: '#f1f5f9' }, ticks: { precision: 0 } },
                    x: { grid: { display: false } }
                }
            }
        });
    }

    /* ===== Status distribution ===== */
    const statusObj = <?= json_encode($statusDist ?: []) ?>;
    const sLabels = Object.keys(statusObj).map(s => s.charAt(0).toUpperCase() + s.slice(1));
    const sValues = Object.values(statusObj);
    const sColors = sLabels.map(l => {
        const v = l.toLowerCase();
        if (v.includes('approv') || v.includes('verif'))  return '#16a34a';
        if (v.includes('review')  || v.includes('pend'))  return '#f59e0b';
        if (v.includes('reject')  || v.includes('cancel')) return '#dc2626';
        return '#64748b';
    });
    const ctxSt = document.getElementById('ad-status');
    if (ctxSt) {
        new Chart(ctxSt, {
            type: 'doughnut',
            data: {
                labels: sLabels,
                datasets: [{ data: sValues, backgroundColor: sColors, borderWidth: 0, hoverOffset: 8 }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '62%',
                plugins: {
                    legend: { position: 'right', labels: { boxWidth: 12, padding: 12, font: { size: 11.5 } } }
                }
            }
        });
    }

    /* ===== Entity types ===== */
    const eLabels = <?= json_encode(array_keys($entityDist)) ?>;
    const eValues = <?= json_encode(array_values($entityDist)) ?>;
    const ctxE = document.getElementById('ad-entity');
    if (ctxE) {
        new Chart(ctxE, {
            type: 'bar',
            data: {
                labels: eLabels,
                datasets: [{
                    data: eValues,
                    backgroundColor: ['#4338ca','#6366f1','#3b82f6','#0ea5e9','#14b8a6','#8b5cf6'],
                    borderRadius: 8,
                    barThickness: 22
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                indexAxis: 'y',
                plugins: { legend: { display: false } },
                scales: {
                    x: { beginAtZero: true, grid: { color: '#f1f5f9' }, ticks: { precision: 0 } },
                    y: { grid: { display: false } }
                }
            }
        });
    }

    /* ===== PG Push health donut ===== */
    const pgOk = <?= (int)$kpi['pg_pushed'] ?>;
    const pgErr = <?= (int)$kpi['pg_failed'] ?>;
    const ctxPg = document.getElementById('ad-pg');
    if (ctxPg) {
        new Chart(ctxPg, {
            type: 'doughnut',
            data: {
                labels: ['Success', 'Failed'],
                datasets: [{ data: [pgOk, pgErr], backgroundColor: ['#16a34a', '#dc2626'], borderWidth: 0, hoverOffset: 8 }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '70%',
                plugins: {
                    legend: { position: 'right', labels: { boxWidth: 12, padding: 12, font: { size: 11.5 } } }
                }
            }
        });
    }
})();
</script>

<?php include 'template/footer-copyright.php'; ?>
</div>
