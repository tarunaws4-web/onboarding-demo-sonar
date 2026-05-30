<?php
/* ============================================================================
 *  Security Center — admin-only command centre for blocks, lockouts, and
 *  suspicious activity.
 *
 *   1. Blocked / locked merchants (auto-locked from failed logins OR
 *      admin-blocked)
 *   2. Blocked IPs (with reason, expiry, source)
 *   3. Recent registration attempts (IP, status, reason)
 *
 *  Admin-only. KMS-decrypts every encrypted field for display.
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
require_perm('view_security', 'merchants-list.php');
$canUnblockIp = has_perm('act_unblock_ip');

require_once __DIR__ . '/lib/admin_session_guard.php';
include __DIR__ . '/auth/kms/kms_config.php';

/* ============ safe decrypt ============ */
function safe($val) {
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

/* ============ Stats ============ */
$stat_locked_merchants = 0;
$stat_blocked_ips      = 0;
$stat_attempts_24h     = 0;
$stat_blocked_attempts = 0;

$rs = mysqli_query($mysqli, "SELECT COUNT(*) c FROM merchant_info WHERE merchant_blocked='yes'");
if ($rs) $stat_locked_merchants = (int) mysqli_fetch_assoc($rs)['c'];

try {
    $rs = mysqli_query($mysqli, "SELECT COUNT(*) c FROM blocked_ips WHERE blocked_until IS NULL OR blocked_until > NOW()");
    if ($rs) $stat_blocked_ips = (int) mysqli_fetch_assoc($rs)['c'];
} catch (\Throwable $e) {}

try {
    $rs = mysqli_query($mysqli, "SELECT COUNT(*) c FROM registration_attempts WHERE created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)");
    if ($rs) $stat_attempts_24h = (int) mysqli_fetch_assoc($rs)['c'];
    $rs = mysqli_query($mysqli, "SELECT COUNT(*) c FROM registration_attempts WHERE status='blocked' AND created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)");
    if ($rs) $stat_blocked_attempts = (int) mysqli_fetch_assoc($rs)['c'];
} catch (\Throwable $e) {}

/* ============ Locked merchants ============ */
$lockedMerchants = [];
$q = mysqli_query($mysqli, "
    SELECT merchant_id, username, email, application_id,
           failed_login_attempts, login_lockout_until,
           last_failed_login_at, last_failed_login_ip,
           merchant_blocked, block_reason, blocked_by_admin, blocked_at
      FROM merchant_info
     WHERE merchant_blocked = 'yes'
        OR (login_lockout_until IS NOT NULL AND login_lockout_until > NOW())
     ORDER BY COALESCE(login_lockout_until, blocked_at) DESC
");
if ($q) while ($r = mysqli_fetch_assoc($q)) {
    $r['username']         = safe($r['username']);
    $r['email']            = safe($r['email']);
    $r['block_reason']     = safe($r['block_reason']     ?? '');
    $r['blocked_by_admin'] = safe($r['blocked_by_admin'] ?? '');
    $r['last_failed_login_ip'] = safe($r['last_failed_login_ip'] ?? '');
    $lockedMerchants[] = $r;
}

/* ============ Blocked IPs ============ */
$blockedIps = [];
try {
    $q = mysqli_query($mysqli, "
        SELECT ip_hash, ip_enc, reason, blocked_at, blocked_until, blocked_by
          FROM blocked_ips
         WHERE blocked_until IS NULL OR blocked_until > NOW()
         ORDER BY blocked_at DESC
         LIMIT 100
    ");
    if ($q) while ($r = mysqli_fetch_assoc($q)) {
        $r['ip']     = safe($r['ip_enc'] ?? '');
        $r['reason']= safe($r['reason']  ?? '');
        $blockedIps[] = $r;
    }
} catch (\Throwable $e) {}

/* ============ Recent registration attempts (last 50) ============ */
$regAttempts = [];
try {
    $q = mysqli_query($mysqli, "
        SELECT ip_hash, ip_enc, status, reason, created_at, user_agent
          FROM registration_attempts
         ORDER BY created_at DESC
         LIMIT 50
    ");
    if ($q) while ($r = mysqli_fetch_assoc($q)) {
        $r['ip'] = safe($r['ip_enc'] ?? '');
        $regAttempts[] = $r;
    }
} catch (\Throwable $e) {}

$adminEmail = $_SESSION['user']['email'] ?? '';
$__currentPage = basename($_SERVER['PHP_SELF']);
?>
<?php include 'template/header.php'; ?>

<style>
:root {
    --sv-ink: #0e1726;
    --sv-muted: #64748b;
    --sv-line: #e6eaf2;
    --sv-brand: #3b82f6;
}

/* HERO */
.sv-hero {
    background: linear-gradient(135deg, #1e1b4b 0%, #3f0e0e 100%);
    color: #fff;
    border-radius: 16px;
    padding: 22px 26px;
    margin-bottom: 18px;
    position: relative;
    overflow: hidden;
}
.sv-hero::after {
    content: '';
    position: absolute;
    top: -80px; right: -80px;
    width: 300px; height: 300px;
    background: radial-gradient(circle, rgba(239,68,68,0.20) 0%, transparent 70%);
    border-radius: 50%;
}
.sv-hero > * { position: relative; z-index: 1; }
.sv-hero h1 { font-size: 22px; font-weight: 800; margin: 0; letter-spacing: -0.5px; color: #fff !important; display:flex; align-items:center; gap:10px; }
.sv-hero h1 i { font-size: 24px; color: #fca5a5; }
.sv-hero p  { font-size: 13px; color: #cbd5e1 !important; margin: 4px 0 0; }

/* KPI strip */
.sv-kpi-row { display:grid; grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)); gap:12px; margin-bottom:18px; }
.sv-kpi {
    background:#fff; border:1px solid var(--sv-line); border-radius:14px; padding:14px 16px;
    transition: 0.2s ease;
}
.sv-kpi:hover { border-color:#cbd5e1; transform: translateY(-1px); box-shadow: 0 8px 22px rgba(11,18,32,0.05); }
.sv-kpi .ic { width:32px; height:32px; border-radius:9px; display:grid; place-items:center; font-size:17px; margin-bottom:8px; }
.sv-kpi.r .ic { background:#fef2f2; color:#b91c1c; }
.sv-kpi.a .ic { background:#fffbeb; color:#b45309; }
.sv-kpi.b .ic { background:#eff6ff; color:#1d4ed8; }
.sv-kpi.s .ic { background:#f1f5f9; color:#334155; }
.sv-kpi .lbl { font-size: 10.5px; text-transform: uppercase; letter-spacing: 0.6px; color: var(--sv-muted); font-weight: 700; }
.sv-kpi .val { font-size: 22px; font-weight: 800; color: var(--sv-ink); letter-spacing: -0.4px; line-height: 1.15; margin-top: 2px; }
.sv-kpi .sub { font-size: 10.5px; color: #94a3b8; margin-top: 2px; }

/* Section card */
.sv-section {
    background:#fff; border:1px solid var(--sv-line); border-radius:14px; padding:18px 20px;
    margin-bottom:14px;
}
.sv-sec-head {
    display: flex; align-items: center; justify-content: space-between; gap: 10px;
    padding-bottom: 12px; border-bottom: 1px dashed #e2e8f0; margin-bottom: 12px;
}
.sv-sec-head h2 {
    font-size: 14px; font-weight: 800; color: var(--sv-ink); margin: 0;
    display: flex; align-items: center; gap: 9px; letter-spacing: -0.2px;
}
.sv-sec-head h2 .pin {
    width: 26px; height: 26px; border-radius: 8px;
    display: grid; place-items: center; font-size: 14px;
}
.sv-sec-head h2 .pin.red    { background:#fef2f2; color:#b91c1c; }
.sv-sec-head h2 .pin.amber  { background:#fffbeb; color:#b45309; }
.sv-sec-head h2 .pin.blue   { background:#eff6ff; color:#1d4ed8; }
.sv-sec-head .count { font-size:11px; color:var(--sv-muted); font-weight:600; }

/* Table */
.sv-table { width:100%; border-collapse: separate; border-spacing:0; font-size:12.5px; }
.sv-table thead th {
    background:#f8fafc; padding:10px 12px; text-align:left;
    font-size:10.5px; text-transform:uppercase; letter-spacing:0.5px;
    font-weight:700; color:var(--sv-muted);
    border-bottom:1px solid var(--sv-line); white-space:nowrap;
}
.sv-table tbody td {
    padding:11px 12px; border-bottom:1px solid #f1f5f9;
    color: var(--sv-ink); vertical-align:top;
}
.sv-table tbody tr:last-child td { border-bottom:none; }
.sv-table tbody tr:hover td { background:#fafbfd; }
.sv-table .mono { font-family:'JetBrains Mono','Courier New',monospace; font-size:11.5px; color:#1d4ed8; font-weight:700; }
.sv-table .muted { color:var(--sv-muted); font-size:11px; }

/* Pills */
.sv-pill {
    display:inline-flex; align-items:center; gap:5px;
    padding:3px 9px; border-radius:100px;
    font-size:10.5px; font-weight:700; letter-spacing:0.3px;
}
.sv-pill i { font-size:12px; }
.sv-pill.red   { background:#fee2e2; color:#b91c1c; box-shadow: 0 0 0 1px #fca5a5 inset; }
.sv-pill.amber { background:#fef3c7; color:#92400e; box-shadow: 0 0 0 1px #fde68a inset; }
.sv-pill.green { background:#dcfce7; color:#15803d; box-shadow: 0 0 0 1px #86efac inset; }
.sv-pill.slate { background:#f1f5f9; color:#475569; box-shadow: 0 0 0 1px #e2e8f0 inset; }

/* Reason cell */
.sv-reason {
    background:#fef2f2; border:1px solid #fecaca; border-radius:8px;
    padding:6px 10px; max-width:340px; line-height:1.45;
    color:#7f1d1d; font-size:11.5px;
}
.sv-reason b { font-size:9.5px; text-transform:uppercase; letter-spacing:0.4px; color:#991b1b; }

/* Action button */
.sv-act {
    display:inline-flex; align-items:center; gap:5px;
    padding:6px 11px; border-radius:8px;
    background:#fff; border:1px solid #c7d2fe; color:#4338ca;
    font-size:11px; font-weight:700;
    cursor:pointer; text-decoration:none !important;
    transition: 0.2s ease;
}
.sv-act:hover { background:linear-gradient(135deg, #6366f1, #4338ca); color:#fff; border-color:transparent; box-shadow:0 4px 10px rgba(99,102,241,0.30); transform:translateY(-1px); }
.sv-act.danger { color:#b91c1c; border-color:#fca5a5; }
.sv-act.danger:hover { background:linear-gradient(135deg, #ef4444, #dc2626); color:#fff; box-shadow:0 4px 10px rgba(239,68,68,0.30); }
.sv-act.success { color:#15803d; border-color:#86efac; }
.sv-act.success:hover { background:linear-gradient(135deg, #16a34a, #15803d); color:#fff; box-shadow:0 4px 10px rgba(34,197,94,0.30); }
.sv-act:disabled { opacity:0.6; cursor:not-allowed; transform:none; }

/* empty */
.sv-empty { text-align:center; padding:24px; color:var(--sv-muted); font-size:12.5px; }
.sv-empty i { font-size:32px; color:#cbd5e1; display:block; margin-bottom:8px; }

/* Toast */
.sv-toast { position:fixed; bottom:24px; right:24px; padding:12px 18px; border-radius:10px; background:#0f172a; color:#fff; font-size:13px; font-weight:600; box-shadow:0 12px 30px rgba(0,0,0,0.20); z-index:10000; display:none; }
.sv-toast.ok { background:linear-gradient(135deg, #16a34a, #15803d); }
.sv-toast.err { background:linear-gradient(135deg, #ef4444, #dc2626); }
</style>

<div class="wrapper">
<?php include 'template/sidebar-header.php'; ?>

<div class="page-wrapper">
<div class="page-content">

    <!-- HERO -->
    <div class="sv-hero">
        <h1><i class='bx bx-shield-quarter'></i> Security Center</h1>
        <p>Locked merchants, blocked IPs, and recent registration activity — all in one place.</p>
    </div>

    <!-- KPI -->
    <div class="sv-kpi-row">
        <div class="sv-kpi r">
            <div class="ic"><i class='bx bx-lock-alt'></i></div>
            <div class="lbl">Locked / Blocked Merchants</div>
            <div class="val"><?= $stat_locked_merchants ?></div>
            <div class="sub">Currently restricted</div>
        </div>
        <div class="sv-kpi a">
            <div class="ic"><i class='bx bx-shield-x'></i></div>
            <div class="lbl">Blocked IPs (active)</div>
            <div class="val"><?= $stat_blocked_ips ?></div>
            <div class="sub">Suspicious activity blocks</div>
        </div>
        <div class="sv-kpi b">
            <div class="ic"><i class='bx bx-user-plus'></i></div>
            <div class="lbl">Registration Attempts · 24h</div>
            <div class="val"><?= $stat_attempts_24h ?></div>
            <div class="sub"><?= $stat_blocked_attempts ?> blocked</div>
        </div>
        <div class="sv-kpi s">
            <div class="ic"><i class='bx bx-time-five'></i></div>
            <div class="lbl">Updated</div>
            <div class="val" style="font-size:14px;font-weight:700;"><?= date('h:i A') ?></div>
            <div class="sub"><?= date('d M Y') ?></div>
        </div>
    </div>

    <!-- ============ 1. LOCKED MERCHANTS ============ -->
    <div class="sv-section">
        <div class="sv-sec-head">
            <h2><span class="pin red"><i class='bx bx-lock-alt'></i></span> Locked / Blocked Merchants</h2>
            <span class="count"><?= count($lockedMerchants) ?> active</span>
        </div>

        <?php if (empty($lockedMerchants)): ?>
            <div class="sv-empty"><i class='bx bx-shield'></i>No merchant currently locked or blocked.</div>
        <?php else: ?>
            <div style="overflow-x:auto;">
            <table class="sv-table">
                <thead>
                    <tr>
                        <th>Merchant</th>
                        <th>Status</th>
                        <th>Reason</th>
                        <th>Failed Attempts</th>
                        <th>Last Failed IP</th>
                        <th>Locked Until</th>
                        <th style="text-align:right;">Action</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($lockedMerchants as $m):
                    $blockedBy = (string)$m['blocked_by_admin'];
                    $isAuto    = (stripos($blockedBy, 'SYSTEM_AUTO') !== false);
                    $lockUntil = $m['login_lockout_until'] ?? null;
                    $minsLeft  = ($lockUntil && strtotime($lockUntil) > time())
                                    ? (int) ceil((strtotime($lockUntil) - time()) / 60)
                                    : null;
                ?>
                    <tr>
                        <td>
                            <div style="font-weight:700;color:var(--sv-ink);"><?= htmlspecialchars($m['username'] ?: '—') ?></div>
                            <div class="muted">ID: <?= htmlspecialchars($m['merchant_id']) ?></div>
                            <div class="muted"><?= htmlspecialchars($m['email'] ?: '—') ?></div>
                        </td>
                        <td>
                            <?php if ($isAuto): ?>
                                <span class="sv-pill red"><i class='bx bx-shield-x'></i>AUTO-BLOCKED</span>
                            <?php else: ?>
                                <span class="sv-pill amber"><i class='bx bx-block'></i>BLOCKED</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if (!empty($m['block_reason'])): ?>
                                <div class="sv-reason">
                                    <b>Reason</b><br>
                                    <?= htmlspecialchars($m['block_reason']) ?>
                                </div>
                            <?php else: ?>
                                <span class="muted">—</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div style="font-weight:700;color:#b91c1c;"><?= (int)$m['failed_login_attempts'] ?></div>
                            <?php if (!empty($m['last_failed_login_at'])): ?>
                                <div class="muted"><?= date('d M, h:i A', strtotime($m['last_failed_login_at'])) ?></div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if (!empty($m['last_failed_login_ip'])): ?>
                                <span class="mono"><?= htmlspecialchars($m['last_failed_login_ip']) ?></span>
                            <?php else: ?>
                                <span class="muted">—</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($minsLeft !== null): ?>
                                <div style="font-weight:700;color:#b91c1c;font-family:'JetBrains Mono',monospace;font-size:11.5px;"><?= $minsLeft ?> min left</div>
                                <div class="muted"><?= date('d M, h:i A', strtotime($lockUntil)) ?></div>
                            <?php else: ?>
                                <span class="muted">—</span>
                            <?php endif; ?>
                        </td>
                        <td style="text-align:right;white-space:nowrap;">
                            <?php if ($canUnblockIp): ?>
                            <button class="sv-act success js-unlock-mid"
                                    data-merchant-id="<?= htmlspecialchars($m['merchant_id'], ENT_QUOTES) ?>"
                                    data-name="<?= htmlspecialchars($m['username'] ?: '—', ENT_QUOTES) ?>"
                                    data-ip="<?= htmlspecialchars($m['last_failed_login_ip'] ?: '', ENT_QUOTES) ?>">
                                <i class='bx bx-check'></i> Allow to Continue
                            </button>
                            <?php else: ?>
                            <span class="muted">view-only</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>
        <?php endif; ?>
    </div>

    <!-- ============ 2. BLOCKED IPs ============ -->
    <div class="sv-section">
        <div class="sv-sec-head">
            <h2><span class="pin amber"><i class='bx bx-shield-x'></i></span> Blocked IPs (Suspicious activity)</h2>
            <span class="count"><?= count($blockedIps) ?> active</span>
        </div>

        <?php if (empty($blockedIps)): ?>
            <div class="sv-empty"><i class='bx bx-shield-alt'></i>No IPs currently blocked.</div>
        <?php else: ?>
            <div style="overflow-x:auto;">
            <table class="sv-table">
                <thead>
                    <tr>
                        <th>IP Address</th>
                        <th>Reason</th>
                        <th>Blocked At</th>
                        <th>Expires</th>
                        <th>Source</th>
                        <th style="text-align:right;">Action</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($blockedIps as $ip):
                    $exp = $ip['blocked_until'] ?? null;
                    $minsLeft = ($exp && strtotime($exp) > time())
                                    ? (int) ceil((strtotime($exp) - time()) / 60)
                                    : null;
                ?>
                    <tr>
                        <td><span class="mono"><?= htmlspecialchars($ip['ip'] ?: '—') ?></span></td>
                        <td>
                            <?php if (!empty($ip['reason'])): ?>
                                <div class="sv-reason"><b>Reason</b><br><?= htmlspecialchars($ip['reason']) ?></div>
                            <?php else: ?>
                                <span class="muted">—</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if (!empty($ip['blocked_at'])): ?>
                                <div style="font-size:11.5px;"><?= date('d M, h:i A', strtotime($ip['blocked_at'])) ?></div>
                            <?php else: ?><span class="muted">—</span><?php endif; ?>
                        </td>
                        <td>
                            <?php if ($exp): ?>
                                <div style="font-weight:700;color:#b45309;font-family:'JetBrains Mono',monospace;font-size:11.5px;"><?= $minsLeft ?> min left</div>
                                <div class="muted"><?= date('d M, h:i A', strtotime($exp)) ?></div>
                            <?php else: ?>
                                <span class="sv-pill red">Permanent</span>
                            <?php endif; ?>
                        </td>
                        <td><span class="sv-pill slate"><?= htmlspecialchars($ip['blocked_by'] ?: 'SYSTEM_AUTO') ?></span></td>
                        <td style="text-align:right;">
                            <?php if ($canUnblockIp): ?>
                            <button class="sv-act success js-unblock-ip"
                                    data-ip="<?= htmlspecialchars($ip['ip'] ?: '', ENT_QUOTES) ?>">
                                <i class='bx bx-shield'></i> Unblock IP
                            </button>
                            <?php else: ?>
                            <span class="muted">view-only</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>
        <?php endif; ?>
    </div>

    <!-- ============ 3. RECENT REGISTRATION ATTEMPTS ============ -->
    <div class="sv-section">
        <div class="sv-sec-head">
            <h2><span class="pin blue"><i class='bx bx-user-plus'></i></span> Recent Registration Attempts</h2>
            <span class="count">last 50</span>
        </div>

        <?php if (empty($regAttempts)): ?>
            <div class="sv-empty"><i class='bx bx-search'></i>No registration attempts logged yet.</div>
        <?php else: ?>
            <div style="overflow-x:auto;">
            <table class="sv-table">
                <thead>
                    <tr>
                        <th>Time</th>
                        <th>IP</th>
                        <th>Status</th>
                        <th>Reason</th>
                        <th>User-Agent</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($regAttempts as $a):
                    $s = strtolower(trim((string)$a['status']));
                    if ($s === 'success')        $pillCls = 'green';
                    elseif ($s === 'blocked')    $pillCls = 'red';
                    elseif ($s === 'duplicate')  $pillCls = 'amber';
                    else                          $pillCls = 'slate';
                ?>
                    <tr>
                        <td><div class="mono" style="color:#475569;"><?= date('d M, h:i:s A', strtotime($a['created_at'])) ?></div></td>
                        <td><span class="mono"><?= htmlspecialchars($a['ip'] ?: '—') ?></span></td>
                        <td><span class="sv-pill <?= $pillCls ?>"><?= htmlspecialchars(strtoupper($a['status'])) ?></span></td>
                        <td style="max-width:280px;"><?= htmlspecialchars($a['reason'] ?: '—') ?></td>
                        <td class="muted" style="max-width:240px;font-size:11px;"><?= htmlspecialchars(substr((string)$a['user_agent'], 0, 80) . (strlen((string)$a['user_agent']) > 80 ? '…' : '')) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>
        <?php endif; ?>
    </div>

</div>
</div>

<div class="sv-toast" id="svToast"></div>

<script>
(function () {
    const toast = document.getElementById('svToast');
    function showToast(msg, type) {
        toast.textContent = msg;
        toast.className = 'sv-toast ' + (type || 'ok');
        toast.style.display = 'block';
        setTimeout(() => { toast.style.display = 'none'; }, 3000);
    }

    /* ===== Allow to Continue (unlock merchant + clear lockout) ===== */
    document.querySelectorAll('.js-unlock-mid').forEach(btn => {
        btn.addEventListener('click', async () => {
            if (btn.disabled) return;
            const mid  = btn.dataset.merchantId;
            const name = btn.dataset.name || 'this merchant';
            const ip   = btn.dataset.ip   || '';
            if (!mid) return;

            const pw = prompt(`Confirm with your admin password to unblock "${name}":`);
            if (pw === null || pw.trim() === '') return;

            btn.disabled = true;
            const orig = btn.innerHTML;
            btn.innerHTML = "<i class='bx bx-loader-alt bx-spin'></i> Unlocking…";

            try {
                /* 1. Unblock merchant (clears block + lockout counters) */
                const fd = new FormData();
                fd.append('merchant_id', mid);
                fd.append('password', pw);
                fd.append('action', 'unblock');

                const res = await fetch('ajax_admin/block_merchant.php', { method:'POST', body: fd, credentials: 'same-origin' });
                const j = await res.json();

                if (j.status !== 'success') {
                    showToast(j.message || 'Unblock failed', 'err');
                    btn.disabled = false;
                    btn.innerHTML = orig;
                    return;
                }

                /* 2. Best-effort: unblock the merchant's last failed IP too */
                if (ip) {
                    const fd2 = new FormData();
                    fd2.append('merchant_id', mid);
                    await fetch('ajax_admin/unblock_ip.php', { method:'POST', body: fd2, credentials:'same-origin' }).catch(()=>{});
                }

                showToast('Allowed to continue — counters reset.', 'ok');
                setTimeout(() => window.location.reload(), 800);
            } catch (e) {
                showToast('Network error', 'err');
                btn.disabled = false;
                btn.innerHTML = orig;
            }
        });
    });

    /* ===== Unblock IP ===== */
    document.querySelectorAll('.js-unblock-ip').forEach(btn => {
        btn.addEventListener('click', async () => {
            if (btn.disabled) return;
            const ip = btn.dataset.ip;
            if (!ip) return;
            if (!confirm(`Unblock IP ${ip}?`)) return;

            btn.disabled = true;
            const orig = btn.innerHTML;
            btn.innerHTML = "<i class='bx bx-loader-alt bx-spin'></i> Unblocking…";

            try {
                const fd = new FormData();
                fd.append('ip', ip);
                const res = await fetch('ajax_admin/unblock_ip.php', { method:'POST', body: fd, credentials:'same-origin' });
                const j = await res.json();
                showToast(j.message || (j.status === 'success' ? 'IP unblocked' : 'Failed'), j.status === 'success' ? 'ok' : 'err');
                if (j.status === 'success') setTimeout(() => window.location.reload(), 700);
                else { btn.disabled = false; btn.innerHTML = orig; }
            } catch (e) {
                showToast('Network error', 'err');
                btn.disabled = false;
                btn.innerHTML = orig;
            }
        });
    });
})();
</script>

<?php include 'template/footer-copyright.php'; ?>
</div>
