<?php
/* ============================================================================
 *  Application Logs — admin-only timeline overview of every application.
 *  Lists all business_applications with event-status chips per row.
 *  Click "Open Logs" → goes to logs_detail.php for full decrypted timeline.
 * ============================================================================ */

include 'db.php';
session_start();

/* 🚫 no-cache */
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

/* 🔐 LOGIN + PERMISSION GATE */
if (!isset($_SESSION['user'])) {
    header("Location: index.php");
    exit;
}

require_once __DIR__ . '/lib/permissions_helper.php';
perm_ensure_schema();
require_perm('view_logs', 'merchants-list.php');

require_once __DIR__ . '/lib/admin_session_guard.php';
include __DIR__ . '/auth/kms/kms_config.php';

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

/* ============ load applications ============ */
$query = "
SELECT
    ba.id, ba.businessname, ba.gstin, ba.pan, ba.fullname, ba.status, ba.entity,
    ba.created_at, ba.submitted_at,
    ba.gst_verified, ba.pan_status, ba.pan_verified_at, ba.kyc_updated_at,
    ba.kycverification, ba.bankverification, ba.documentsverification,
    ba.merchant_pep_flag, ba.merchant_pep_flag_adn,
    ba.application_create_pg, ba.application_create_pg_at,
    ba.merchant_on_pg, ba.merchant_on_pg_at,
    ba.rejected_application,
    (SELECT COUNT(*) FROM gst_return_json grj WHERE grj.application_id = ba.id) AS gst_returns_count,
    (SELECT COUNT(*) FROM business_documents bd WHERE bd.application_id = ba.id) AS docs_count,
    (SELECT COUNT(*) FROM audit_logs al WHERE al.application_id = ba.id) AS audit_count,
    mi.merchant_id, mi.merchant_create_pg, mi.merchant_create_pg_at
FROM business_applications ba
LEFT JOIN merchant_info mi ON mi.application_id = ba.id
WHERE ba.merchant_trash = 'n'
ORDER BY ba.created_at DESC
";
$result = mysqli_query($mysqli, $query);

/* aggregate counts */
$stat_total      = 0;
$stat_submitted  = 0;
$stat_pgpushed   = 0;
$stat_with_resp  = 0;
$rows = [];
if ($result) {
    while ($r = mysqli_fetch_assoc($result)) {
        // decrypt only the visible fields
        $r['businessname'] = safe($r['businessname'] ?? '');
        $r['fullname']     = safe($r['fullname']     ?? '');
        $r['gstin']        = safe($r['gstin']        ?? '');
        $r['pan']          = safe($r['pan']          ?? '');
        $r['entity']       = safe($r['entity']       ?? '');
        $r['gst_verified'] = safe($r['gst_verified'] ?? '');
        $r['pan_status']   = safe($r['pan_status']   ?? '');
        $r['kycverification']    = safe($r['kycverification']    ?? '');
        $r['bankverification']   = safe($r['bankverification']   ?? '');
        $r['documentsverification'] = safe($r['documentsverification'] ?? '');
        $r['merchant_pep_flag']     = safe($r['merchant_pep_flag']     ?? '');
        $r['merchant_pep_flag_adn'] = safe($r['merchant_pep_flag_adn'] ?? '');

        $rows[] = $r;
        $stat_total++;
        if (!empty($r['submitted_at']))                       $stat_submitted++;
        if (strtolower($r['application_create_pg'] ?? '') === 'success') $stat_pgpushed++;
        if ((int)$r['gst_returns_count'] > 0)                 $stat_with_resp++;
    }
}
?>
<?php include 'template/header.php'; ?>

<style>
:root {
    --lv-ink: #0e1726;
    --lv-muted: #64748b;
    --lv-line: #e6eaf2;
    --lv-brand: #3b82f6;
}

/* ============ STAT CARDS ============ */
.lv-stat-row {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 14px;
    margin-bottom: 22px;
}
.lv-stat {
    background: #fff;
    border: 1px solid var(--lv-line);
    border-radius: 16px;
    padding: 18px 20px;
    display: flex;
    align-items: center;
    gap: 14px;
    transition: 0.25s ease;
    box-shadow: 0 2px 10px rgba(11,18,32,0.03);
}
.lv-stat:hover { transform: translateY(-3px); box-shadow: 0 12px 30px rgba(11,18,32,0.08); }
.lv-stat .lv-ic {
    width: 48px; height: 48px;
    border-radius: 14px;
    display: grid; place-items: center;
    font-size: 26px;
}
.lv-stat.s-blue   .lv-ic { background: #eff6ff; color: #2563eb; }
.lv-stat.s-green  .lv-ic { background: #f0fdf4; color: #16a34a; }
.lv-stat.s-indigo .lv-ic { background: #eef2ff; color: #4338ca; }
.lv-stat.s-amber  .lv-ic { background: #fffbeb; color: #d97706; }
.lv-stat .lv-label { font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.8px; color: var(--lv-muted); }
.lv-stat .lv-value { font-size: 24px; font-weight: 800; color: var(--lv-ink); line-height: 1.1; margin-top: 3px; letter-spacing: -0.5px; }

/* ============ TOOLBAR ============ */
.lv-toolbar { display: flex; align-items: center; gap: 16px; flex-wrap: wrap; margin-bottom: 16px; }
.lv-search { position: relative; flex: 1 1 360px; max-width: 480px; }
.lv-search i { position: absolute; left: 14px; top: 50%; transform: translateY(-50%); color: #94a3b8; font-size: 18px; pointer-events: none; }
.lv-search input {
    width: 100%;
    padding: 11px 16px 11px 42px;
    border: 1px solid var(--lv-line);
    border-radius: 12px;
    background: #f8fafc;
    font-size: 13.5px;
    transition: 0.2s ease;
}
.lv-search input:focus {
    outline: none; border-color: var(--lv-brand); background: #fff;
    box-shadow: 0 0 0 4px rgba(59,130,246,0.10);
}

/* ============ TABLE ============ */
.lv-card {
    background: #fff;
    border-radius: 18px;
    border: 1px solid var(--lv-line);
    box-shadow: 0 4px 20px rgba(11,18,32,0.04);
}
.lv-table { width: 100%; border-collapse: separate; border-spacing: 0; font-size: 13px; }
.lv-table thead th {
    background: #f8fafc;
    padding: 12px 14px;
    text-align: left;
    font-weight: 700;
    text-transform: uppercase;
    font-size: 10.5px;
    letter-spacing: 0.6px;
    color: var(--lv-muted);
    border-bottom: 1px solid var(--lv-line);
    white-space: nowrap;
}
.lv-table tbody td { padding: 12px 14px; border-bottom: 1px solid #f1f5f9; color: var(--lv-ink); vertical-align: middle; }
.lv-table tbody tr:last-child td { border-bottom: none; }
.lv-table tbody tr:hover td { background: #fafbfd; }
.lv-table th:first-child, .lv-table td:first-child { padding-left: 20px; }
.lv-table th:last-child, .lv-table td:last-child   { padding-right: 20px; }

/* App ID */
.lv-id { font-weight: 800; color: #1d4ed8; font-family: 'JetBrains Mono', 'Courier New', monospace; font-size: 12px; }

/* Business cell */
.lv-biz { font-weight: 700; color: var(--lv-ink); font-size: 13px; max-width: 220px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.lv-sub { font-size: 11px; color: var(--lv-muted); margin-top: 2px; font-family: 'JetBrains Mono', 'Courier New', monospace; }

/* Event chip row */
.lv-events {
    display: inline-flex;
    flex-wrap: wrap;
    gap: 4px;
    align-items: center;
    max-width: 380px;
}
.lv-chip {
    display: inline-flex;
    align-items: center;
    gap: 3px;
    padding: 3px 8px;
    border-radius: 100px;
    font-size: 10px;
    font-weight: 700;
    letter-spacing: 0.2px;
    white-space: nowrap;
}
.lv-chip i { font-size: 11px; }
.lv-chip.c-ok    { background: #dcfce7; color: #15803d; box-shadow: 0 0 0 1px #86efac inset; }
.lv-chip.c-pend  { background: #fef3c7; color: #92400e; box-shadow: 0 0 0 1px #fde68a inset; }
.lv-chip.c-fail  { background: #fee2e2; color: #b91c1c; box-shadow: 0 0 0 1px #fca5a5 inset; }
.lv-chip.c-none  { background: #f1f5f9; color: #94a3b8; box-shadow: 0 0 0 1px #e2e8f0 inset; }

/* Open button */
.lv-open-btn {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 7px 13px;
    background: linear-gradient(135deg, #3b82f6, #1d4ed8);
    color: #fff !important;
    border: none;
    border-radius: 9px;
    font-size: 12px;
    font-weight: 700;
    cursor: pointer;
    text-decoration: none !important;
    transition: 0.2s ease;
    box-shadow: 0 4px 12px rgba(59,130,246,0.30);
}
.lv-open-btn:hover { transform: translateY(-1px); box-shadow: 0 6px 16px rgba(59,130,246,0.40); }
.lv-open-btn i { font-size: 14px; }

/* Empty */
.lv-empty { text-align: center; padding: 60px 20px; color: var(--lv-muted); }
.lv-empty i { font-size: 48px; color: #cbd5e1; display: block; margin-bottom: 10px; }

/* Status pill */
.lv-status-pill {
    display: inline-block;
    padding: 3px 9px;
    border-radius: 100px;
    font-size: 10.5px;
    font-weight: 700;
    letter-spacing: 0.3px;
}
.lv-status-pill.b-app    { background: #dcfce7; color: #15803d; box-shadow: 0 0 0 1px #86efac inset; }
.lv-status-pill.b-rev    { background: #fef3c7; color: #92400e; box-shadow: 0 0 0 1px #fde68a inset; }
.lv-status-pill.b-rej    { background: #fee2e2; color: #b91c1c; box-shadow: 0 0 0 1px #fca5a5 inset; }
.lv-status-pill.b-other  { background: #f1f5f9; color: #475569; }

@media (max-width: 1100px) { .lv-stat-row { grid-template-columns: repeat(2, 1fr); } }
@media (max-width: 600px)  { .lv-stat-row { grid-template-columns: 1fr; } }
</style>

<div class="wrapper">
<?php include 'template/sidebar-header.php'; ?>

<div class="page-wrapper">
<div class="page-content">

    <!-- Breadcrumb -->
    <div class="page-breadcrumb d-none d-sm-flex align-items-center mb-3">
        <div class="breadcrumb-title pe-3" style="font-weight:700;font-size:18px;color:var(--lv-ink);">
            <i class="bx bx-file-find"></i> Application Logs
        </div>
    </div>

    <!-- 📊 STATS -->
    <div class="lv-stat-row">
        <div class="lv-stat s-blue">
            <div class="lv-ic"><i class="bx bx-buildings"></i></div>
            <div>
                <div class="lv-label">Total Applications</div>
                <div class="lv-value"><?= $stat_total ?></div>
            </div>
        </div>
        <div class="lv-stat s-green">
            <div class="lv-ic"><i class="bx bx-check-double"></i></div>
            <div>
                <div class="lv-label">Submitted</div>
                <div class="lv-value"><?= $stat_submitted ?></div>
            </div>
        </div>
        <div class="lv-stat s-indigo">
            <div class="lv-ic"><i class="bx bx-cloud-upload"></i></div>
            <div>
                <div class="lv-label">Pushed to PG</div>
                <div class="lv-value"><?= $stat_pgpushed ?></div>
            </div>
        </div>
        <div class="lv-stat s-amber">
            <div class="lv-ic"><i class="bx bx-data"></i></div>
            <div>
                <div class="lv-label">With GST Data</div>
                <div class="lv-value"><?= $stat_with_resp ?></div>
            </div>
        </div>
    </div>

    <!-- TOOLBAR -->
    <div class="lv-toolbar">
        <div class="lv-search">
            <i class="bx bx-search"></i>
            <input type="text" id="lvSearch" placeholder="Search by App ID, business, signatory, GSTIN, PAN…">
        </div>
    </div>

    <!-- TABLE -->
    <div class="lv-card">
        <div class="table-responsive">
            <table class="lv-table">
                <thead>
                    <tr>
                        <th>App ID</th>
                        <th>Business / Identity</th>
                        <th>Status</th>
                        <th>Events</th>
                        <th>Created</th>
                        <th class="text-end">Action</th>
                    </tr>
                </thead>
                <tbody id="lvBody">
                <?php if (empty($rows)): ?>
                    <tr><td colspan="6" class="lv-empty"><i class="bx bx-search-alt"></i> No applications found</td></tr>
                <?php else: foreach ($rows as $r):
                    $id    = $r['id'];
                    $biz   = $r['businessname'] ?: '—';
                    $sig   = $r['fullname']     ?: '—';
                    $gstin = $r['gstin']        ?: '';
                    $pan   = $r['pan']          ?: '';
                    $status = trim((string)($r['status'] ?? ''));
                    $statusL = strtolower($status);

                    $stCls = 'b-other';
                    if (in_array($statusL, ['approved','verified'])) $stCls = 'b-app';
                    elseif (in_array($statusL, ['pending','in review'])) $stCls = 'b-rev';
                    elseif (in_array($statusL, ['rejected','cancelled'])) $stCls = 'b-rej';

                    /* event chip helper */
                    $chip = function($label, $iconOk, $cls, $tooltip = '') {
                        $tipHtml = $tooltip !== '' ? ' title="' . htmlspecialchars($tooltip, ENT_QUOTES) . '"' : '';
                        return '<span class="lv-chip ' . $cls . '"' . $tipHtml . '><i class="bx ' . $iconOk . '"></i>' . htmlspecialchars($label) . '</span>';
                    };

                    /* compute event chips */
                    $events = [];

                    // PAN
                    $panStr = strtolower(trim((string)$r['pan_status']));
                    if (in_array($panStr, ['valid','verified','success'])) {
                        $events[] = $chip('PAN', 'bx-check', 'c-ok', 'Verified ' . ($r['pan_verified_at'] ?? ''));
                    } elseif ($panStr !== '') {
                        $events[] = $chip('PAN', 'bx-x', 'c-fail', $panStr);
                    } else {
                        $events[] = $chip('PAN', 'bx-minus', 'c-none', 'Not verified');
                    }

                    // GST
                    $gstStr = strtolower(trim((string)$r['gst_verified']));
                    if ($gstStr === 'yes' || $gstStr === '1' || $gstStr === 'true') {
                        $events[] = $chip('GST', 'bx-check', 'c-ok', 'GST verified');
                    } elseif ($gstStr !== '') {
                        $events[] = $chip('GST', 'bx-x', 'c-fail', 'GST: ' . $gstStr);
                    } else {
                        $events[] = $chip('GST', 'bx-minus', 'c-none', 'GST not verified');
                    }

                    // KYC
                    $kycStr = strtolower(trim((string)$r['kycverification']));
                    if ($kycStr === 'approved' || $kycStr === 'verified' || $kycStr === 'success') {
                        $events[] = $chip('KYC', 'bx-check', 'c-ok', $kycStr);
                    } elseif ($kycStr === 'in review' || $kycStr === 'pending') {
                        $events[] = $chip('KYC', 'bx-time', 'c-pend', $kycStr);
                    } elseif ($kycStr !== '') {
                        $events[] = $chip('KYC', 'bx-x', 'c-fail', $kycStr);
                    } else {
                        $events[] = $chip('KYC', 'bx-minus', 'c-none', '—');
                    }

                    // Bank
                    $bankStr = strtolower(trim((string)$r['bankverification']));
                    if ($bankStr === 'approved' || $bankStr === 'verified' || $bankStr === 'success') {
                        $events[] = $chip('Bank', 'bx-check', 'c-ok', $bankStr);
                    } elseif ($bankStr === 'in review' || $bankStr === 'pending') {
                        $events[] = $chip('Bank', 'bx-time', 'c-pend', $bankStr);
                    } elseif ($bankStr !== '') {
                        $events[] = $chip('Bank', 'bx-x', 'c-fail', $bankStr);
                    } else {
                        $events[] = $chip('Bank', 'bx-minus', 'c-none', '—');
                    }

                    // Digio / Docs
                    $docStr = strtolower(trim((string)$r['documentsverification']));
                    if ($docStr === 'approved' || $docStr === 'verified' || $docStr === 'success') {
                        $events[] = $chip('Docs', 'bx-check', 'c-ok', $docStr);
                    } elseif ($docStr === 'in review' || $docStr === 'pending') {
                        $events[] = $chip('Docs', 'bx-time', 'c-pend', $docStr);
                    } elseif ($docStr !== '') {
                        $events[] = $chip('Docs', 'bx-x', 'c-fail', $docStr);
                    } else {
                        $events[] = $chip('Docs', 'bx-minus', 'c-none', '—');
                    }

                    // PEP S1
                    $pepS1 = strtolower(trim((string)$r['merchant_pep_flag']));
                    if ($pepS1 === 'safe') {
                        $events[] = $chip('PEP-1', 'bx-check', 'c-ok', 'Safe');
                    } elseif ($pepS1 === 'flagged') {
                        $events[] = $chip('PEP-1', 'bx-error', 'c-fail', 'Flagged');
                    } elseif ($pepS1 === 'under_review') {
                        $events[] = $chip('PEP-1', 'bx-time', 'c-pend', 'Review');
                    }

                    // PG App push
                    $appPg = strtolower(trim((string)$r['application_create_pg']));
                    if ($appPg === 'success') {
                        $events[] = $chip('PG-App', 'bx-cloud-upload', 'c-ok', 'Pushed ' . ($r['application_create_pg_at'] ?? ''));
                    } elseif ($appPg === 'error') {
                        $events[] = $chip('PG-App', 'bx-cloud', 'c-fail', 'Failed');
                    } else {
                        $events[] = $chip('PG-App', 'bx-cloud', 'c-none', 'Not pushed');
                    }

                    // PG Merchant push
                    $mPg = strtolower(trim((string)$r['merchant_on_pg']));
                    if ($mPg === 'success') {
                        $events[] = $chip('PG-Mer', 'bx-cloud-upload', 'c-ok', 'Pushed ' . ($r['merchant_on_pg_at'] ?? ''));
                    } elseif ($mPg === 'error') {
                        $events[] = $chip('PG-Mer', 'bx-cloud', 'c-fail', 'Failed');
                    }

                    // GST returns count
                    if ((int)$r['gst_returns_count'] > 0) {
                        $events[] = $chip('GST-R: ' . (int)$r['gst_returns_count'], 'bx-data', 'c-ok', $r['gst_returns_count'] . ' GST return records');
                    }

                    // Audit count
                    if ((int)$r['audit_count'] > 0) {
                        $events[] = $chip('Audit: ' . (int)$r['audit_count'], 'bx-history', 'c-ok', $r['audit_count'] . ' audit entries');
                    }

                    $searchBlob = strtolower($id . ' ' . $biz . ' ' . $sig . ' ' . $gstin . ' ' . $pan);
                ?>
                    <tr data-search="<?= htmlspecialchars($searchBlob, ENT_QUOTES) ?>">
                        <td><span class="lv-id">#<?= htmlspecialchars($id) ?></span></td>
                        <td>
                            <div class="lv-biz" title="<?= htmlspecialchars($biz, ENT_QUOTES) ?>"><?= htmlspecialchars($biz) ?></div>
                            <div class="lv-sub">
                                <?= htmlspecialchars($sig) ?> · <?= htmlspecialchars($gstin ?: '—') ?> · <?= htmlspecialchars($pan ?: '—') ?>
                            </div>
                        </td>
                        <td><span class="lv-status-pill <?= $stCls ?>"><?= htmlspecialchars($status ?: '—') ?></span></td>
                        <td>
                            <div class="lv-events">
                                <?= implode('', $events) ?>
                            </div>
                        </td>
                        <td>
                            <div style="font-size:12px;font-weight:700;color:var(--lv-ink);">
                                <?= $r['created_at'] ? date('d M Y', strtotime($r['created_at'])) : '—' ?>
                            </div>
                            <div style="font-size:10.5px;color:var(--lv-muted);">
                                <?= $r['created_at'] ? date('h:i A', strtotime($r['created_at'])) : '' ?>
                            </div>
                        </td>
                        <td class="text-end">
                            <a href="logs_detail.php?id=<?= urlencode($id) ?>" target="" class="lv-open-btn" title="Open full log">
                                <i class="bx bx-show"></i> Open Logs
                            </a>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>

</div>
</div>

<script>
(function () {
    const input = document.getElementById('lvSearch');
    const rows  = document.querySelectorAll('#lvBody tr[data-search]');
    if (!input) return;
    input.addEventListener('input', function () {
        const q = (this.value || '').trim().toLowerCase();
        rows.forEach(r => {
            r.style.display = (!q || (r.dataset.search || '').includes(q)) ? '' : 'none';
        });
    });
})();
</script>

<?php include 'template/footer-copyright.php'; ?>
</div>
