<?php

// ini_set('display_errors', 1);
// error_reporting(E_ALL);

session_start();

/* ✅ Any logged-in STAFF account (role = admin OR user) may view GST returns.
   Merchant sessions & anonymous visitors are blocked. */
$role    = strtolower(trim((string)($_SESSION['user']['role'] ?? '')));
$isStaff = isset($_SESSION['user']) && in_array($role, ['admin', 'user'], true);
if (!$isStaff) {
    header("Location: ../admin_login.php");
    exit();
}

include __DIR__ . '/../db.php';
include __DIR__ . '/../auth/kms/kms_config.php';
include __DIR__ . '/../auth/kms/kms_helper.php';

/* =========================
   🔓 DECRYPT FUNCTION
========================= */
function decryptData($val)
{
    if (empty($val))
        return '';

    if (!is_string($val))
        return $val;

    global $kmsClient;

    $decoded = json_decode(base64_decode($val), true);

    if (!is_array($decoded) || !isset($decoded['key'])) {
        return $val;
    }

    try {
        $result = $kmsClient->decrypt([
            'CiphertextBlob' => base64_decode($decoded['key'])
        ]);

        $plainKey = $result['Plaintext'];

        return openssl_decrypt(
            base64_decode($decoded['ciphertext']),
            'aes-256-gcm',
            $plainKey,
            OPENSSL_RAW_DATA,
            base64_decode($decoded['iv']),
            base64_decode($decoded['tag'])
        ) ?: '';

    } catch (Exception $e) {
        return '';
    }
}

/* =========================
   🔥 INPUT
========================= */
$application_id = $_GET['application_id'] ?? '';
if (empty($application_id))
    die("Application ID required");

/* =========================
   🔥 FETCH JSON
========================= */
$stmt = $mysqli->prepare("SELECT gst_json FROM gst_return_json WHERE application_id = ?");
$stmt->bind_param("s", $application_id);
$stmt->execute();
$result = $stmt->get_result()->fetch_assoc();

if (!$result)
    die("No GST Data Found");

/* =========================
   🔓 PARSE JSON
========================= */
$data = json_decode(decryptData($result['gst_json']), true);
$filingData = $data['filing_status'] ?? [];
krsort($filingData);

/* =========================
   🔥 COMPANY INFO
========================= */
$company = $data['name'] ?? 'N/A';
$status = $data['details']['sts'] ?? 'N/A';
$category = implode(', ', $data['details']['nba'] ?? []);
$address = $data['details']['pradr']['addr']['loc'] ?? '';
$gstin    = $data['gstin'] ?? ($data['details']['gstin'] ?? ($_GET['gstin'] ?? ''));
$regDateRaw = $data['details']['rgdt'] ?? '';
$regDate = '';
if ($regDateRaw) {
    $__rd = DateTime::createFromFormat('d/m/Y', $regDateRaw);
    $regDate = $__rd ? $__rd->format('d M Y') : $regDateRaw;
}

/* =========================
   📊 SUMMARY STATS
========================= */
$totalReturns = 0; $filedCount = 0; $latestTs = 0; $latestStr = '';
$g3bTotal = 0; $g3bFiled = 0;
foreach ($filingData as $yr => $recs) {
    foreach ($recs as $rr) {
        $totalReturns++;
        $isFiled = strtolower(trim($rr['status'] ?? '')) === 'filed';
        if ($isFiled) $filedCount++;
        if (strtoupper(trim($rr['rtntype'] ?? '')) === 'GSTR3B') {
            $g3bTotal++; if ($isFiled) $g3bFiled++;
        }
        if (!empty($rr['dof'])) {
            $d = DateTime::createFromFormat('d/m/Y', $rr['dof']);
            if ($d && $d->getTimestamp() > $latestTs) { $latestTs = $d->getTimestamp(); $latestStr = $d->format('d M Y'); }
        }
    }
}
$notFiledCount = $totalReturns - $filedCount;
$compliance    = $totalReturns ? round($filedCount / $totalReturns * 100) : 0;
$g3bCompliance = $g3bTotal ? round($g3bFiled / $g3bTotal * 100) : 0;
$statusActive  = (strtolower(trim($status)) === 'active');


/* =========================
   📋 GST PROFILE (extra fields from API response)
========================= */
$gd = $data['details'] ?? [];
$fmtD2 = function ($v) {
    $v = trim((string)$v);
    if ($v === '' || strpos($v, '0000-00-00') === 0) return '';
    $dt = DateTime::createFromFormat('d/m/Y', $v);
    return $dt ? $dt->format('d M Y') : $v;
};
$legalName   = $gd['lgnm'] ?? '';
$tradeName   = $gd['tradeNam'] ?? ($data['trade_nam'] ?? '');
$ctb         = $gd['ctb'] ?? '';            // Constitution of Business
$dty         = $gd['dty'] ?? '';            // Taxpayer type (Regular/Composition)
$lstupdt     = $fmtD2($gd['lstupdt'] ?? '');
$adhrV       = $gd['adhrVFlag'] ?? '';      // Aadhaar authenticated
$ekycV       = $gd['ekycVFlag'] ?? '';      // e-KYC verified
$einv        = $gd['einvoiceStatus'] ?? ''; // e-Invoice enabled
$cmpRt       = $gd['cmpRt'] ?? '';          // Composition rate
$fieldVisit  = $gd['isFieldVisitConducted'] ?? '';
$ctj         = $gd['ctj'] ?? '';            // Centre jurisdiction
$stj         = $gd['stj'] ?? '';            // State jurisdiction
$addlPlaces  = is_array($gd['adadr'] ?? null) ? count($gd['adadr']) : 0;
/* full principal place of business */
$pa = $gd['pradr']['addr'] ?? [];
$paParts = [];
foreach (['flno','bno','bnm','st','loc','dst','stcd','pncd'] as $k) {
    $v = trim((string)($pa[$k] ?? ''));
    if ($v !== '') $paParts[] = $v;
}
$principalAddr = implode(', ', $paParts);
/* filing frequency (per quarter: M=Monthly, Q=Quarterly) */
$ffResp = $data['filing_frequency']['data']['response'] ?? [];
$ffLabel = function ($p) { $p = strtoupper(trim((string)$p)); return $p === 'M' ? 'Monthly' : ($p === 'Q' ? 'Quarterly' : ($p ?: '—')); };
$cancelDate = $fmtD2($gd['cxdt'] ?? '');         // GST cancellation date (if any)
$coreBiz    = $gd['ntcrbs'] ?? '';               // nature of core business code
$ctjCd      = $gd['ctj_cd'] ?? '';
$stjCd      = $gd['stj_cd'] ?? '';
$addrList   = is_array($gd['adadr'] ?? null) ? $gd['adadr'] : [];

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta charset="utf-8">
    <link rel="icon" href="../assets/images/imoneypayfav.jpg" type="image/png"/>
    <title>GST Returns &middot; <?= htmlspecialchars($company) ?> &middot; iMoneyPG</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css" rel="stylesheet">
    <style>
        *{box-sizing:border-box}
        body{margin:0;font-family:'Inter',sans-serif;background:#f4f6fb;color:#0f172a;-webkit-font-smoothing:antialiased;}
        .gr-wrap{max-width:1180px;margin:0 auto;padding:26px 20px 60px;}

        /* hero */
        .gr-hero{position:relative;overflow:hidden;border-radius:22px;padding:26px 28px;color:#fff;
            background:linear-gradient(135deg,#1d4ed8 0%,#3b82f6 48%,#06b6d4 100%);
            box-shadow:0 18px 50px rgba(29,78,216,.28);}
        .gr-hero::after{content:"";position:absolute;right:-60px;top:-60px;width:240px;height:240px;border-radius:50%;background:rgba(255,255,255,.12);}
        .gr-hero-top{display:flex;align-items:flex-start;justify-content:space-between;gap:16px;position:relative;z-index:1;flex-wrap:wrap;}
        .gr-logo{height:26px;filter:brightness(0) invert(1);opacity:.95;}
        .gr-company{font-size:24px;font-weight:800;margin:14px 0 4px;line-height:1.2;position:relative;z-index:1;}
        .gr-gstin{font-size:13px;font-weight:600;letter-spacing:.5px;opacity:.92;font-family:'JetBrains Mono',monospace;position:relative;z-index:1;}
        .gr-meta{display:flex;flex-wrap:wrap;gap:8px 22px;margin-top:14px;position:relative;z-index:1;}
        .gr-meta div{font-size:12.5px;opacity:.9;}
        .gr-meta b{font-weight:700;opacity:1;}
        .gr-pill{display:inline-flex;align-items:center;gap:6px;padding:5px 13px;border-radius:999px;font-size:12px;font-weight:800;
            background:rgba(255,255,255,.2);backdrop-filter:blur(6px);}
        .gr-pill.ok{background:rgba(220,252,231,.95);color:#166534;}
        .gr-pill.bad{background:rgba(254,226,226,.95);color:#991b1b;}

        /* stat cards */
        .gr-stats{display:grid;grid-template-columns:repeat(4,1fr);gap:14px;margin:18px 0;}
        .gr-stat{background:#fff;border:1px solid #e6eaf2;border-radius:16px;padding:16px 18px;box-shadow:0 6px 20px rgba(11,18,32,.05);position:relative;overflow:hidden;}
        .gr-stat .ic{width:38px;height:38px;border-radius:11px;display:grid;place-items:center;font-size:20px;margin-bottom:10px;}
        .gr-stat .n{font-size:26px;font-weight:800;line-height:1;color:#0f172a;}
        .gr-stat .l{font-size:11.5px;color:#94a3b8;font-weight:600;text-transform:uppercase;letter-spacing:.4px;margin-top:5px;}
        .b-blue{background:#eff4ff;color:#3b82f6} .b-green{background:#dcfce7;color:#16a34a}
        .b-red{background:#fee2e2;color:#dc2626} .b-amber{background:#fef3c7;color:#d97706}
        .gr-bar{height:6px;border-radius:999px;background:#eef2f7;margin-top:10px;overflow:hidden;}
        .gr-bar span{display:block;height:100%;border-radius:999px;background:linear-gradient(90deg,#22c55e,#16a34a);}

        /* card + toolbar */
        .gr-card{background:#fff;border:1px solid #e6eaf2;border-radius:18px;box-shadow:0 10px 30px rgba(11,18,32,.06);overflow:hidden;}
        .gr-toolbar{display:flex;align-items:center;gap:12px;padding:16px 18px;border-bottom:1px solid #eef2f7;flex-wrap:wrap;}
        .gr-toolbar h4{margin:0;font-size:15px;font-weight:800;color:#0f172a;display:flex;align-items:center;gap:8px;}
        .gr-toolbar h4 i{color:#3b82f6;}
        .gr-tools{margin-left:auto;display:flex;gap:8px;flex-wrap:wrap;}
        .gr-search{position:relative;}
        .gr-search i{position:absolute;left:11px;top:50%;transform:translateY(-50%);color:#94a3b8;font-size:16px;}
        .gr-search input{padding:8px 12px 8px 34px;border:1px solid #e2e8f0;border-radius:10px;font-size:12.5px;width:190px;background:#f8fafc;outline:none;}
        .gr-search input:focus{border-color:#3b82f6;background:#fff;box-shadow:0 0 0 3px rgba(59,130,246,.12);}
        .gr-sel{padding:8px 12px;border-radius:10px;border:1px solid #e2e8f0;font-size:12.5px;background:#f8fafc;color:#0f172a;outline:none;cursor:pointer;}
        .gr-sel:focus{border-color:#3b82f6;background:#fff;}

        /* table */
        .gr-tablebox{max-height:62vh;overflow:auto;}
        .gr-tablebox::-webkit-scrollbar{width:7px;height:7px} .gr-tablebox::-webkit-scrollbar-thumb{background:#cbd5e1;border-radius:10px}
        table{width:100%;border-collapse:collapse;font-size:12.5px;min-width:560px;}
        thead th{position:sticky;top:0;background:#f8fafc;text-align:left;padding:11px 16px;font-weight:700;color:#475569;
            font-size:11px;text-transform:uppercase;letter-spacing:.5px;border-bottom:1px solid #e6eaf2;z-index:2;}
        tbody td{padding:11px 16px;border-bottom:1px solid #f1f5f9;color:#334155;}
        tbody tr:hover td{background:#f6f9ff;}
        tr.gr-year td{background:#eef4ff;font-weight:800;color:#1d4ed8;font-size:12px;letter-spacing:.3px;}
        .badge{display:inline-flex;align-items:center;gap:5px;padding:3px 10px;border-radius:999px;font-size:11px;font-weight:800;}
        .filed{background:#dcfce7;color:#166534;} .notfiled{background:#fee2e2;color:#991b1b;}
        .rtn-chip{font-weight:700;color:#0f172a;background:#f1f5f9;border-radius:7px;padding:2px 9px;font-size:11.5px;}
        .gr-empty{padding:40px;text-align:center;color:#94a3b8;font-size:13px;}
        @media(max-width:760px){ .gr-stats{grid-template-columns:repeat(2,1fr)} .gr-search input{width:150px} }
    </style>
</head>
<body>
<div class="gr-wrap">

    <!-- HERO -->
    <div class="gr-hero">
        <div class="gr-hero-top">
            <img src="../assets/images/imoneypaylogo.png" class="gr-logo" alt="iMoneyPG">
            <span class="gr-pill <?= $statusActive ? 'ok' : 'bad' ?>">
                <i class='bx <?= $statusActive ? "bx-check-shield" : "bx-error-circle" ?>'></i> <?= htmlspecialchars($status) ?>
            </span>
        </div>
        <div class="gr-company"><?= htmlspecialchars($company) ?></div>
        <?php if ($gstin): ?><div class="gr-gstin"><?= htmlspecialchars($gstin) ?></div><?php endif; ?>
        <div class="gr-meta">
            <?php if ($category): ?><div><b>Nature:</b> <?= htmlspecialchars($category) ?></div><?php endif; ?>
            <?php if ($address): ?><div><b>Location:</b> <?= htmlspecialchars($address) ?></div><?php endif; ?>
            <?php if ($regDate): ?><div><b>Registered:</b> <?= htmlspecialchars($regDate) ?></div><?php endif; ?>
            <?php if ($latestStr): ?><div><b>Last filed:</b> <?= htmlspecialchars($latestStr) ?></div><?php endif; ?>
            <?php if ($cancelDate): ?><div style="color:#fee2e2;"><b>Cancelled:</b> <?= htmlspecialchars($cancelDate) ?></div><?php endif; ?>
        </div>
    </div>

    <!-- STATS -->
    <div class="gr-stats">
        <div class="gr-stat">
            <div class="ic b-blue"><i class='bx bx-file'></i></div>
            <div class="n"><?= $totalReturns ?></div><div class="l">Total Returns</div>
        </div>
        <div class="gr-stat">
            <div class="ic b-green"><i class='bx bx-check-double'></i></div>
            <div class="n"><?= $filedCount ?></div><div class="l">Filed</div>
        </div>
        <div class="gr-stat">
            <div class="ic b-red"><i class='bx bx-x-circle'></i></div>
            <div class="n"><?= $notFiledCount ?></div><div class="l">Not Filed</div>
        </div>
        <div class="gr-stat">
            <div class="ic b-amber"><i class='bx bx-pie-chart-alt-2'></i></div>
            <div class="n"><?= $compliance ?>%</div><div class="l">Compliance &middot; GSTR3B <?= $g3bCompliance ?>%</div>
            <div class="gr-bar"><span style="width:<?= $compliance ?>%"></span></div>
        </div>
    </div>

        <!-- GST PROFILE -->
    <div class="gr-card" style="margin-bottom:18px;">
        <div class="gr-toolbar"><h4><i class='bx bx-id-card'></i> GST Profile</h4></div>
        <div style="padding:14px 18px;">
            <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:12px 26px;">
                <?php
                $prof = [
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
                    ['Additional Places of Business', $addlPlaces > 0 ? (string)$addlPlaces : '0'],
                ];
                foreach ($prof as $row):
                    $val = trim((string)$row[1]);
                    if ($val === '') $val = '—';
                ?>
                <div>
                    <div style="font-size:10.5px;text-transform:uppercase;letter-spacing:.4px;color:#94a3b8;font-weight:700;margin-bottom:2px;"><?= htmlspecialchars($row[0]) ?></div>
                    <div style="font-size:13px;font-weight:600;color:#0f172a;word-break:break-word;"><?= htmlspecialchars($val) ?></div>
                </div>
                <?php endforeach; ?>
            </div>

            <?php if ($principalAddr): ?>
            <div style="margin-top:14px;padding-top:12px;border-top:1px solid #eef2f7;">
                <div style="font-size:10.5px;text-transform:uppercase;letter-spacing:.4px;color:#94a3b8;font-weight:700;margin-bottom:3px;">Principal Place of Business</div>
                <div style="font-size:13px;color:#334155;line-height:1.5;"><?= htmlspecialchars($principalAddr) ?></div>
            </div>
            <?php endif; ?>

            <?php if (!empty($ffResp)): ?>
            <div style="margin-top:14px;padding-top:12px;border-top:1px solid #eef2f7;">
                <div style="font-size:10.5px;text-transform:uppercase;letter-spacing:.4px;color:#94a3b8;font-weight:700;margin-bottom:7px;">GSTR-1 / 3B Filing Frequency</div>
                <div style="display:flex;flex-wrap:wrap;gap:8px;">
                    <?php foreach ($ffResp as $q):
                        $pref = strtoupper(trim((string)($q['preference'] ?? '')));
                        $col = $pref === 'M' ? ['#1d4ed8','#eff4ff'] : ($pref === 'Q' ? ['#d97706','#fef3c7'] : ['#64748b','#f1f5f9']);
                    ?>
                    <span style="display:inline-flex;align-items:center;gap:6px;padding:5px 12px;border-radius:999px;font-size:12px;font-weight:700;color:<?= $col[0] ?>;background:<?= $col[1] ?>;">
                        <?= htmlspecialchars($q['quarter'] ?? '') ?> · <?= htmlspecialchars($ffLabel($pref)) ?>
                    </span>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>

            <?php if ($ctj || $stj): ?>
            <div style="margin-top:14px;padding-top:12px;border-top:1px solid #eef2f7;display:grid;grid-template-columns:1fr 1fr;gap:14px;">
                <?php if ($ctj): ?><div><div style="font-size:10.5px;text-transform:uppercase;letter-spacing:.4px;color:#94a3b8;font-weight:700;margin-bottom:2px;">Centre Jurisdiction</div><div style="font-size:12px;color:#334155;line-height:1.45;"><?= htmlspecialchars($ctj) ?></div></div><?php endif; ?>
                <?php if ($stj): ?><div><div style="font-size:10.5px;text-transform:uppercase;letter-spacing:.4px;color:#94a3b8;font-weight:700;margin-bottom:2px;">State Jurisdiction</div><div style="font-size:12px;color:#334155;line-height:1.45;"><?= htmlspecialchars($stj) ?></div></div><?php endif; ?>
            </div>
            <?php endif; ?>
        </div>
    </div>

        <?php if (!empty($addrList)): ?>
    <!-- ADDITIONAL PLACES OF BUSINESS -->
    <details class="gr-card" style="margin-bottom:18px;">
        <summary style="list-style:none;cursor:pointer;padding:16px 18px;display:flex;align-items:center;gap:8px;font-weight:800;font-size:15px;color:#0f172a;">
            <i class='bx bx-map' style="color:#3b82f6;"></i> Additional Places of Business
            <span style="margin-left:auto;font-weight:800;color:#3b82f6;background:#eff6ff;padding:3px 11px;border-radius:999px;font-size:12px;"><?= count($addrList) ?></span>
            <i class='bx bx-chevron-down' style="color:#94a3b8;"></i>
        </summary>
        <div style="max-height:340px;overflow:auto;border-top:1px solid #eef2f7;">
            <table style="min-width:560px;">
                <thead><tr><th>#</th><th>Location</th><th>District</th><th>Pincode</th></tr></thead>
                <tbody>
                <?php foreach ($addrList as $i => $ad):
                    $a = $ad['addr'] ?? [];
                    $loc = trim(($a['bno'] ?? '') . ' ' . ($a['st'] ?? '') . ', ' . ($a['loc'] ?? ''), ' ,');
                ?>
                    <tr>
                        <td style="color:#94a3b8;"><?= $i + 1 ?></td>
                        <td><?= htmlspecialchars($loc ?: '—') ?></td>
                        <td><?= htmlspecialchars($a['dst'] ?? '—') ?></td>
                        <td style="font-family:'JetBrains Mono',monospace;"><?= htmlspecialchars($a['pncd'] ?? '—') ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </details>
    <?php endif; ?>

    <!-- TABLE CARD -->
    <div class="gr-card">
        <div class="gr-toolbar">
            <h4><i class='bx bx-receipt'></i> GST Return Filings</h4>
            <div class="gr-tools">
                <div class="gr-search"><i class='bx bx-search'></i><input type="text" id="searchInput" placeholder="Search period / type…"></div>
                <select class="gr-sel" id="yearFilter">
                    <option value="">All Years</option>
                    <?php foreach (array_keys($filingData) as $y) { ?><option value="<?= htmlspecialchars($y) ?>"><?= htmlspecialchars($y) ?></option><?php } ?>
                </select>
                <select class="gr-sel" id="typeFilter">
                    <option value="">All Types</option>
                    <option>GSTR1</option><option>GSTR3B</option><option>GSTR9</option><option>GSTR9C</option>
                </select>
            </div>
        </div>
        <div class="gr-tablebox">
            <table>
                <thead>
                    <tr><th>Year</th><th>Period</th><th>Type</th><th>Filed Date</th><th>ARN</th><th>Status</th></tr>
                </thead>
                <tbody id="tableBody">
                    <?php if (empty($filingData)): ?>
                        <tr><td colspan="6" class="gr-empty">No GST return data available.</td></tr>
                    <?php else: foreach ($filingData as $year => $records): ?>
                        <tr class="gr-year" data-yearhead="<?= htmlspecialchars($year) ?>"><td colspan="6"><?= htmlspecialchars($year) ?></td></tr>
                        <?php foreach ($records as $r):
                            $statusClass = (strtolower(trim($r['status'] ?? '')) === 'filed') ? 'filed' : 'notfiled';
                            $formattedDate = '—';
                            if (!empty($r['dof'])) { $dt = DateTime::createFromFormat('d/m/Y', $r['dof']); if ($dt) $formattedDate = $dt->format('d M Y'); }
                        ?>
                        <tr data-year="<?= htmlspecialchars($year) ?>" data-type="<?= htmlspecialchars($r['rtntype'] ?? '') ?>" data-period="<?= htmlspecialchars(strtolower($r['taxp'] ?? '')) ?>">
                            <td><?= htmlspecialchars($year) ?></td>
                            <td><?= htmlspecialchars($r['taxp'] ?? '') ?></td>
                            <td><span class="rtn-chip"><?= htmlspecialchars($r['rtntype'] ?? '') ?></span></td>
                            <td style="font-weight:600;color:#374151;"><?= $formattedDate ?></td>
                            <td style="font-size:11.5px;color:#64748b;font-family:'JetBrains Mono',monospace;"><?= htmlspecialchars(($r['arn'] ?? '') ?: '—') ?></td>
                            <td><span class="badge <?= $statusClass ?>"><i class='bx <?= $statusClass==="filed" ? "bx-check" : "bx-x" ?>'></i><?= htmlspecialchars($r['status'] ?? '') ?></span></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>

</div>

<script>
    function applyFilters(){
        var year = document.getElementById('yearFilter').value;
        var type = document.getElementById('typeFilter').value;
        var q = (document.getElementById('searchInput').value || '').trim().toLowerCase();
        var visibleByYear = {};
        document.querySelectorAll('#tableBody tr[data-year]').forEach(function(row){
            var rYear=row.getAttribute('data-year'), rType=row.getAttribute('data-type')||'';
            var rPeriod=row.getAttribute('data-period')||'';
            var show=true;
            if(year && rYear!==year) show=false;
            if(type && rType!==type) show=false;
            if(q && rPeriod.indexOf(q)===-1 && rType.toLowerCase().indexOf(q)===-1) show=false;
            row.style.display = show ? '' : 'none';
            if(show) visibleByYear[rYear]=true;
        });
        /* hide a year header if none of its rows are visible */
        document.querySelectorAll('#tableBody tr[data-yearhead]').forEach(function(h){
            h.style.display = visibleByYear[h.getAttribute('data-yearhead')] ? '' : 'none';
        });
    }
    ['yearFilter','typeFilter'].forEach(function(id){ document.getElementById(id).addEventListener('change', applyFilters); });
    document.getElementById('searchInput').addEventListener('input', applyFilters);
</script>
</body>
</html>