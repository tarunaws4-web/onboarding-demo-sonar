<?php
/**
 * ============================================================================
 *  SLA / AGING — pending applications by age.
 *
 *  Har non-final application (Approved / Rejected / Cancelled ke alawa SAB)
 *  kitne din se padi hai — age basis: submitted_at (agar submit ho chuki)
 *  warna created_at.
 *
 *  Buckets:  🟢 < 24h   🟡 1–3 din   🔴 3+ din (SLA breach)
 *  Saath me: verification stages (KYC / Bank / Docs) + checker state —
 *  bottleneck turant dikh jata hai.
 *
 *  Gate: admin OR view_sla_aging perm.
 * ============================================================================ */

include 'middleware.php';
include 'db.php';
include 'auth/kms/kms_config.php';
require_once __DIR__ . '/lib/permissions_helper.php';
perm_ensure_schema();

require_perm('view_sla_aging', 'merchants-list.php');

/* checker column optional */
$__hasChk = false;
$r = @mysqli_query($mysqli, "SHOW COLUMNS FROM business_applications LIKE 'checker_status'");
if ($r) { $__hasChk = mysqli_num_rows($r) > 0; mysqli_free_result($r); }
$chkSel = $__hasChk ? ", ba.checker_status" : ", NULL AS checker_status";

/* FINAL statuses — inke alawa sab PENDING mana jayega */
$q = mysqli_query($mysqli, "
    SELECT ba.id, ba.businessname, ba.fullname, ba.status,
           ba.kycverification, ba.bankverification, ba.documentsverification,
           ba.onboarding_step, ba.created_at, ba.submitted_at,
           mi.username AS mi_username
           $chkSel
      FROM business_applications ba
      LEFT JOIN merchant_info mi ON mi.application_id = ba.id
     WHERE ba.merchant_trash = 'n'
       AND (ba.rejected_application IS NULL OR ba.rejected_application = 'no')
       AND LOWER(TRIM(COALESCE(ba.status,''))) NOT IN ('approved','rejected','cancelled')
");

$apps = [];
$now = time();
if ($q) {
    while ($row = mysqli_fetch_assoc($q)) {
        $row['businessname'] = safe($row['businessname']);
        $row['fullname']     = safe($row['fullname']);
        $row['mi_username']  = safe($row['mi_username']);

        /* age basis: submitted_at > created_at */
        $baseTs = !empty($row['submitted_at']) ? strtotime($row['submitted_at'])
                : (!empty($row['created_at'])  ? strtotime($row['created_at']) : $now);
        $row['age_sec']   = max(0, $now - $baseTs);
        $row['age_base']  = !empty($row['submitted_at']) ? 'submitted' : 'created';
        $row['bucket']    = $row['age_sec'] >= 3*86400 ? 'red' : ($row['age_sec'] >= 86400 ? 'amber' : 'green');
        $apps[] = $row;
    }
    mysqli_free_result($q);
}

/* oldest first — bottleneck sabse upar */
usort($apps, fn($a, $b) => $b['age_sec'] <=> $a['age_sec']);

$total   = count($apps);
$cRed    = count(array_filter($apps, fn($a) => $a['bucket'] === 'red'));
$cAmber  = count(array_filter($apps, fn($a) => $a['bucket'] === 'amber'));
$cGreen  = count(array_filter($apps, fn($a) => $a['bucket'] === 'green'));
$avgDays = $total ? round(array_sum(array_column($apps, 'age_sec')) / $total / 86400, 1) : 0;

function sla_age_label(int $sec): string {
    $d = intdiv($sec, 86400);
    $h = intdiv($sec % 86400, 3600);
    if ($d > 0) return $d . 'd ' . $h . 'h';
    $m = intdiv($sec % 3600, 60);
    return $h > 0 ? ($h . 'h ' . $m . 'm') : ($m . 'm');
}
function sla_stage(string $v): string {
    $v = strtolower(trim($v));
    if ($v === 'verified' || $v === 'approved') return '<span class="sg sg-ok">✓</span>';
    if ($v === '' || $v === 'not completed')    return '<span class="sg sg-no">—</span>';
    return '<span class="sg sg-wait">●</span>';
}
?>
<?php include 'template/header.php'; ?>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">

<style>
:root { --sl-ink:#0e1726; --sl-muted:#64748b; --sl-line:#e6eaf2; }
body { font-family:'Inter',-apple-system,sans-serif; background:#f6f7fb; }
.sl-page { padding:24px 30px; }
.sl-hero { background:linear-gradient(135deg,#1e293b,#0f172a); color:#fff; border-radius:18px;
           padding:24px 30px; margin-bottom:20px; display:flex; justify-content:space-between; align-items:center; gap:18px; flex-wrap:wrap; }
.sl-hero h1 { margin:0 0 4px; font-size:20px; font-weight:800; color:#fff; }
.sl-hero p  { margin:0; font-size:12.5px; color:#94a3b8; max-width:560px; line-height:1.5; }
.sl-stats { display:flex; gap:12px; flex-wrap:wrap; }
.sl-stat { padding:12px 18px; border-radius:12px; text-align:center; min-width:92px; cursor:pointer;
           border:2px solid transparent; transition:transform .15s; }
.sl-stat:hover { transform:translateY(-2px); }
.sl-stat.active { border-color:rgba(255,255,255,.6); }
.sl-stat .n { font-size:24px; font-weight:800; line-height:1; }
.sl-stat .l { font-size:9.5px; margin-top:4px; text-transform:uppercase; letter-spacing:.5px; font-weight:700; }
.st-all   { background:rgba(255,255,255,.1);  color:#fff; }
.st-red   { background:rgba(239,68,68,.18);   color:#fca5a5; }
.st-amber { background:rgba(245,158,11,.16);  color:#fcd34d; }
.st-green { background:rgba(34,197,94,.16);   color:#86efac; }
.st-avg   { background:rgba(59,130,246,.16);  color:#93c5fd; cursor:default; }
.sl-search { max-width:360px; position:relative; margin-bottom:14px; }
.sl-search input { width:100%; padding:10px 14px 10px 38px; border:1px solid var(--sl-line);
                   border-radius:10px; font-size:13.5px; background:#fff; }
.sl-search i { position:absolute; left:12px; top:50%; transform:translateY(-50%); color:#94a3b8; font-size:18px; }
.sl-card { background:#fff; border:1px solid var(--sl-line); border-radius:16px; overflow:hidden; }
.sl-tbl { width:100%; border-collapse:collapse; font-size:12.5px; }
.sl-tbl th { text-align:left; font-size:10px; text-transform:uppercase; letter-spacing:.6px;
             color:var(--sl-muted); padding:12px 14px; border-bottom:1px solid var(--sl-line); background:#fafbfd; }
.sl-tbl td { padding:12px 14px; border-bottom:1px solid #f1f5f9; color:var(--sl-ink); vertical-align:middle; }
.sl-tbl tr:hover td { background:#fafbff; }
.sl-name { font-weight:700; }
.sl-dim  { color:var(--sl-muted); font-size:11px; }
.age-pill { display:inline-flex; align-items:center; gap:5px; padding:4px 11px; border-radius:99px;
            font-size:11px; font-weight:800; font-family:ui-monospace,monospace; }
.age-red   { background:#fee2e2; color:#b91c1c; animation:slPulse 1.6s ease-in-out infinite; }
.age-amber { background:#fef3c7; color:#92400e; }
.age-green { background:#dcfce7; color:#166534; }
@keyframes slPulse { 0%,100% { box-shadow:0 0 0 0 rgba(239,68,68,.35);} 50% { box-shadow:0 0 0 6px rgba(239,68,68,0);} }
.sg { display:inline-grid; place-items:center; width:20px; height:20px; border-radius:6px; font-size:11px; font-weight:800; }
.sg-ok   { background:#dcfce7; color:#166534; }
.sg-wait { background:#fef3c7; color:#b45309; }
.sg-no   { background:#f1f5f9; color:#94a3b8; }
.stage-row { display:flex; gap:6px; align-items:center; }
.stage-row .lb { font-size:9px; color:#94a3b8; font-weight:700; }
.chip { display:inline-block; padding:2px 9px; border-radius:99px; font-size:10px; font-weight:800; }
.ch-passed  { background:#dcfce7; color:#166534; }
.ch-waiting { background:#fef3c7; color:#92400e; }
.ch-na      { background:#f1f5f9; color:#94a3b8; }
.sl-empty { padding:60px 30px; text-align:center; color:var(--sl-muted); }
.sl-empty i { font-size:46px; color:#cbd5e1; }
</style>

<div class="sl-page">
    <div class="sl-hero">
        <div>
            <h1><i class='bx bx-time-five' style="vertical-align:middle"></i> SLA / Aging</h1>
            <p>Har pending application kitni purani hai — age = submit hone se (ya create hone se, agar abhi submit nahi hui). 3+ din wali red-flag hain.</p>
        </div>
        <div class="sl-stats">
            <div class="sl-stat st-all active" data-bucket="all"><div class="n"><?= $total ?></div><div class="l">Pending</div></div>
            <div class="sl-stat st-red"   data-bucket="red"><div class="n"><?= $cRed ?></div><div class="l">🔴 3+ days</div></div>
            <div class="sl-stat st-amber" data-bucket="amber"><div class="n"><?= $cAmber ?></div><div class="l">🟡 1–3 days</div></div>
            <div class="sl-stat st-green" data-bucket="green"><div class="n"><?= $cGreen ?></div><div class="l">🟢 &lt; 24h</div></div>
            <div class="sl-stat st-avg"><div class="n"><?= $avgDays ?>d</div><div class="l">Avg age</div></div>
        </div>
    </div>

    <div class="sl-search">
        <i class='bx bx-search'></i>
        <input type="text" id="slSearch" placeholder="Search by business, app ID, status…">
    </div>

    <div class="sl-card">
        <?php if ($total === 0): ?>
            <div class="sl-empty">
                <i class='bx bx-party'></i>
                <h3 style="margin:10px 0 4px;font-size:16px;font-weight:800;color:#0e1726">Sab clear!</h3>
                <p>Koi pending application nahi hai.</p>
            </div>
        <?php else: ?>
            <div style="overflow-x:auto;">
            <table class="sl-tbl" id="slTbl">
                <thead>
                    <tr>
                        <th>Age</th>
                        <th>App ID</th>
                        <th>Business / Signatory</th>
                        <th>Status</th>
                        <th>Stages (KYC · Bank · Docs)</th>
                        <th>Checker</th>
                        <th>Since</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($apps as $a):
                    $biz   = trim((string)$a['businessname']) ?: trim((string)$a['mi_username']) ?: '—';
                    $bk    = $a['bucket'];
                    $since = $a['age_base'] === 'submitted'
                           ? ('Submitted ' . date('d M, h:i A', strtotime($a['submitted_at'])))
                           : ('Created '   . date('d M, h:i A', strtotime($a['created_at'])));
                    $submitted = ((int)($a['onboarding_step'] ?? 0)) >= 5;
                    $chkRaw = strtolower((string)($a['checker_status'] ?? ''));
                    if ($chkRaw === 'passed')   $chk = '<span class="chip ch-passed">✓ PASSED</span>';
                    elseif ($submitted)         $chk = '<span class="chip ch-waiting">⏳ WAITING</span>';
                    else                        $chk = '<span class="chip ch-na">NOT SUBMITTED</span>';
                ?>
                    <tr data-bucket="<?= $bk ?>"
                        data-q="<?= htmlspecialchars(strtolower($a['id'].' '.$biz.' '.$a['status']), ENT_QUOTES) ?>">
                        <td>
                            <span class="age-pill age-<?= $bk ?>">
                                <?= $bk === 'red' ? '🔴' : ($bk === 'amber' ? '🟡' : '🟢') ?>
                                <?= sla_age_label((int)$a['age_sec']) ?>
                            </span>
                        </td>
                        <td><b>#<?= htmlspecialchars($a['id']) ?></b></td>
                        <td>
                            <div class="sl-name"><?= htmlspecialchars($biz) ?></div>
                            <div class="sl-dim"><?= htmlspecialchars($a['fullname'] ?: '—') ?></div>
                        </td>
                        <td><?= htmlspecialchars($a['status'] ?: 'Not Completed') ?></td>
                        <td>
                            <div class="stage-row">
                                <span class="lb">KYC</span><?= sla_stage((string)$a['kycverification']) ?>
                                <span class="lb">BANK</span><?= sla_stage((string)$a['bankverification']) ?>
                                <span class="lb">DOCS</span><?= sla_stage((string)$a['documentsverification']) ?>
                            </div>
                        </td>
                        <td><?= $chk ?></td>
                        <td class="sl-dim"><?= htmlspecialchars($since) ?></td>
                        <td>
                            <a href="update_application.php?id=<?= urlencode($a['id']) ?>"
                               style="font-size:12px;font-weight:700;color:#1d4ed8;text-decoration:none">Open →</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<script>
(function () {
    const inp = document.getElementById('slSearch');
    let bucket = 'all';

    function apply() {
        const q = (inp?.value || '').trim().toLowerCase();
        document.querySelectorAll('#slTbl tbody tr').forEach(tr => {
            const okB = bucket === 'all' || tr.dataset.bucket === bucket;
            const okQ = (tr.dataset.q || '').includes(q);
            tr.style.display = (okB && okQ) ? '' : 'none';
        });
    }
    if (inp) inp.addEventListener('input', apply);

    document.querySelectorAll('.sl-stat[data-bucket]').forEach(s => s.addEventListener('click', () => {
        document.querySelectorAll('.sl-stat').forEach(x => x.classList.remove('active'));
        s.classList.add('active');
        bucket = s.dataset.bucket;
        apply();
    }));
})();
</script>

<?php include 'template/footer-copyright.php'; ?>
