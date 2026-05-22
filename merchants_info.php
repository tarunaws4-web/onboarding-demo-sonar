<?php
include 'middleware.php';
include 'db.php';

/* 🔐 ADMIN CHECK */
if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'admin') {
    echo "❌ Access Denied";
    header("Location: merchant_login.php");
    exit;
}

/* 🔥 QUERY (ONLY LATEST SESSION PER MERCHANT) */
$query = "
SELECT 
    m.merchant_id,
    m.username,
    m.application_id,
    m.email,
    m.phone,
    s.device,
    s.browser,
    s.location,
    s.ip_address,
    s.status,
    s.last_activity
FROM merchant_info m
LEFT JOIN user_sessions s 
ON s.id = (
    SELECT id FROM user_sessions 
    WHERE merchant_id = m.merchant_id 
    ORDER BY last_activity DESC 
    LIMIT 1
)
ORDER BY m.merchant_id DESC
";

$result = mysqli_query($mysqli, $query);

/* 📊 STATS */
$stat_total = 0;
$stat_active = 0;
$stat_loggedout = 0;
$stat_inactive = 0;
$rows = [];
if ($result) {
    while ($r = mysqli_fetch_assoc($result)) {
        $r = autoDecryptRow($r);
        $rows[] = $r;
        $stat_total++;
        $s = strtolower(trim((string)($r['status'] ?? '')));
        if      ($s === 'active')     $stat_active++;
        elseif  ($s === 'logged_out') $stat_loggedout++;
        else                          $stat_inactive++;
    }
}
?>

<?php include 'template/header.php'; ?>

<style>
:root {
    --mi-ink: #0e1726;
    --mi-muted: #64748b;
    --mi-line: #e6eaf2;
    --mi-brand: #3b82f6;
}

/* ============ STAT CARDS ============ */
.mi-stat-row {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 14px;
    margin-bottom: 22px;
}
.mi-stat {
    background: #fff;
    border: 1px solid var(--mi-line);
    border-radius: 16px;
    padding: 18px 20px;
    display: flex;
    align-items: center;
    gap: 14px;
    transition: 0.25s ease;
    box-shadow: 0 2px 10px rgba(11,18,32,0.03);
}
.mi-stat:hover {
    transform: translateY(-3px);
    box-shadow: 0 12px 30px rgba(11,18,32,0.08);
}
.mi-stat .mi-ic {
    width: 48px; height: 48px;
    border-radius: 14px;
    display: grid; place-items: center;
    font-size: 26px;
    flex-shrink: 0;
}
.mi-stat.s-blue   .mi-ic { background: #eff6ff; color: #2563eb; }
.mi-stat.s-green  .mi-ic { background: #f0fdf4; color: #16a34a; }
.mi-stat.s-amber  .mi-ic { background: #fffbeb; color: #d97706; }
.mi-stat.s-gray   .mi-ic { background: #f1f5f9; color: #64748b; }
.mi-stat .mi-label {
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.8px;
    color: var(--mi-muted);
}
.mi-stat .mi-value {
    font-size: 24px;
    font-weight: 800;
    color: var(--mi-ink);
    line-height: 1.1;
    margin-top: 3px;
    letter-spacing: -0.5px;
}

/* ============ TOOLBAR ============ */
.mi-toolbar {
    display: flex;
    align-items: center;
    gap: 16px;
    flex-wrap: wrap;
    margin-bottom: 16px;
}
.mi-search {
    position: relative;
    flex: 1 1 320px;
    max-width: 420px;
}
.mi-search-icon {
    position: absolute;
    left: 14px; top: 50%;
    transform: translateY(-50%);
    color: #94a3b8;
    font-size: 18px;
    pointer-events: none;
}
.mi-search input {
    width: 100%;
    padding: 11px 16px 11px 42px;
    border: 1px solid var(--mi-line);
    border-radius: 12px;
    background: #f8fafc;
    font-size: 13.5px;
    transition: 0.2s ease;
}
.mi-search input:focus {
    outline: none;
    border-color: var(--mi-brand);
    background: #fff;
    box-shadow: 0 0 0 4px rgba(59,130,246,0.10);
}

.mi-chips { display: inline-flex; gap: 6px; flex-wrap: wrap; }
.mi-chip {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 8px 14px;
    border-radius: 100px;
    font-size: 12.5px;
    font-weight: 600;
    border: 1px solid var(--mi-line);
    background: #fff;
    color: #475569;
    cursor: pointer;
    transition: 0.2s ease;
    white-space: nowrap;
}
.mi-chip:hover { background: #f1f5f9; border-color: #cbd5e1; }
.mi-chip.active {
    background: linear-gradient(135deg, #3b82f6, #1d4ed8);
    color: #fff;
    border-color: transparent;
    box-shadow: 0 4px 14px rgba(59,130,246,0.30);
}
.mi-chip-count {
    display: inline-block;
    padding: 1px 7px;
    border-radius: 100px;
    background: rgba(0,0,0,0.07);
    font-size: 10.5px;
    font-weight: 700;
}
.mi-chip.active .mi-chip-count { background: rgba(255,255,255,0.25); }

/* ============ MAIN CARD ============ */
.mi-card {
    background: #fff;
    border-radius: 18px;
    border: 1px solid var(--mi-line);
    box-shadow: 0 4px 20px rgba(11,18,32,0.04);
}

.page-breadcrumb .breadcrumb-title {
    font-weight: 700;
    font-size: 18px;
    color: var(--mi-ink);
}

/* ============ TABLE ============ */
.mi-table {
    width: 100%;
    border-collapse: separate;
    border-spacing: 0;
    font-size: 13px;
}
.mi-table thead th {
    background: #f8fafc;
    padding: 12px 14px;
    text-align: left;
    font-weight: 700;
    text-transform: uppercase;
    font-size: 10.5px;
    letter-spacing: 0.6px;
    color: var(--mi-muted);
    border-bottom: 1px solid var(--mi-line);
    white-space: nowrap;
}
.mi-table tbody td {
    padding: 12px 14px;
    border-bottom: 1px solid #f1f5f9;
    color: var(--mi-ink);
    vertical-align: middle;
}
.mi-table tbody tr:last-child td { border-bottom: none; }
.mi-table tbody tr:hover td { background: #fafbfd; }

.mi-table th:first-child, .mi-table td:first-child { padding-left: 20px; }
.mi-table th:last-child,  .mi-table td:last-child  { padding-right: 20px; }

/* ID cell */
.mi-id { font-weight: 700; color: #1d4ed8; }

/* Name cell — avatar + name */
.mi-name-cell {
    display: inline-flex;
    align-items: center;
    gap: 10px;
}
.mi-avatar {
    width: 32px; height: 32px;
    border-radius: 50%;
    background: linear-gradient(135deg, #3b82f6, #1d4ed8);
    color: #fff;
    display: grid; place-items: center;
    font-size: 12px;
    font-weight: 700;
    flex-shrink: 0;
}
.mi-name-text {
    font-weight: 600;
    color: var(--mi-ink);
    font-size: 13px;
}

/* App ID monospace */
.mi-app-id {
    font-family: 'JetBrains Mono', 'Courier New', monospace;
    font-size: 11.5px;
    background: #f1f5f9;
    padding: 3px 8px;
    border-radius: 6px;
    color: #475569;
}

/* Contact cell — small stack */
.mi-stack { line-height: 1.4; font-size: 12px; }
.mi-stack .mi-pri { color: var(--mi-ink); font-weight: 500; }
.mi-stack .mi-sec { color: var(--mi-muted); font-size: 11.5px; }

/* Device icon */
.mi-device {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    font-size: 12px;
}
.mi-device i { font-size: 16px; color: #64748b; }

/* Location truncate */
.mi-loc {
    display: inline-block;
    max-width: 180px;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    font-size: 11.5px;
    color: var(--mi-muted);
    cursor: help;
}

/* IP monospace */
.mi-ip {
    font-family: 'JetBrains Mono', 'Courier New', monospace;
    font-size: 11px;
    color: var(--mi-muted);
}

/* Status badges */
.mi-badge {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 4px 10px;
    border-radius: 100px;
    font-size: 10.5px;
    font-weight: 700;
    letter-spacing: 0.3px;
}
.mi-badge.b-active {
    background: #dcfce7;
    color: #15803d;
    box-shadow: 0 0 0 1px #86efac inset;
}
.mi-badge.b-active::before {
    content: '';
    width: 6px; height: 6px;
    border-radius: 50%;
    background: #16a34a;
    box-shadow: 0 0 0 3px rgba(34,197,94,0.25);
    animation: pulse 1.8s ease infinite;
}
.mi-badge.b-loggedout {
    background: #f1f5f9;
    color: #64748b;
    box-shadow: 0 0 0 1px #cbd5e1 inset;
}
.mi-badge.b-inactive {
    background: #fee2e2;
    color: #b91c1c;
    box-shadow: 0 0 0 1px #fca5a5 inset;
}
@keyframes pulse {
    0%, 100% { box-shadow: 0 0 0 0 rgba(34,197,94,0.4); }
    50%      { box-shadow: 0 0 0 6px rgba(34,197,94,0); }
}

/* Last activity */
.mi-activity {
    font-size: 11.5px;
    color: var(--mi-muted);
    white-space: nowrap;
}
.mi-activity b {
    display: block;
    color: var(--mi-ink);
    font-size: 12px;
    font-weight: 700;
    margin-bottom: 1px;
}

/* Empty state */
.mi-empty {
    text-align: center;
    padding: 60px 20px;
    color: var(--mi-muted);
}
.mi-empty i {
    font-size: 48px;
    color: #cbd5e1;
    display: block;
    margin-bottom: 10px;
}

/* Responsive */
@media (max-width: 1100px) {
    .mi-stat-row { grid-template-columns: repeat(2, 1fr); }
}
@media (max-width: 600px) {
    .mi-stat-row { grid-template-columns: 1fr; }
    .mi-toolbar { flex-direction: column; align-items: stretch; }
    .mi-search { max-width: 100%; }
}
</style>

<div class="wrapper">
<?php include 'template/sidebar-header.php'; ?>

<div class="page-wrapper">
<div class="page-content">

    <!-- Breadcrumb -->
    <div class="page-breadcrumb d-none d-sm-flex align-items-center mb-3">
        <div class="breadcrumb-title pe-3">
            <i class="bx bx-user-pin"></i> Merchant Sessions
        </div>
    </div>

    <!-- 📊 STAT CARDS -->
    <div class="mi-stat-row">
        <div class="mi-stat s-blue">
            <div class="mi-ic"><i class="bx bx-user"></i></div>
            <div>
                <div class="mi-label">Total Merchants</div>
                <div class="mi-value"><?= $stat_total ?></div>
            </div>
        </div>
        <div class="mi-stat s-green">
            <div class="mi-ic"><i class="bx bx-wifi"></i></div>
            <div>
                <div class="mi-label">Active Now</div>
                <div class="mi-value"><?= $stat_active ?></div>
            </div>
        </div>
        <div class="mi-stat s-gray">
            <div class="mi-ic"><i class="bx bx-log-out-circle"></i></div>
            <div>
                <div class="mi-label">Logged Out</div>
                <div class="mi-value"><?= $stat_loggedout ?></div>
            </div>
        </div>
        <div class="mi-stat s-amber">
            <div class="mi-ic"><i class="bx bx-time-five"></i></div>
            <div>
                <div class="mi-label">Inactive</div>
                <div class="mi-value"><?= $stat_inactive ?></div>
            </div>
        </div>
    </div>

    <div class="mi-card">

        <!-- TOOLBAR -->
        <div class="mi-toolbar p-3">
            <div class="mi-search">
                <i class="bx bx-search mi-search-icon"></i>
                <input type="text" id="searchInput" placeholder="Search by name, email, phone, application ID…">
            </div>
            <div class="mi-chips">
                <button class="mi-chip active" data-filter="all">All <span class="mi-chip-count"><?= $stat_total ?></span></button>
                <button class="mi-chip" data-filter="active">Active <span class="mi-chip-count"><?= $stat_active ?></span></button>
                <button class="mi-chip" data-filter="logged_out">Logged Out <span class="mi-chip-count"><?= $stat_loggedout ?></span></button>
                <button class="mi-chip" data-filter="inactive">Inactive <span class="mi-chip-count"><?= $stat_inactive ?></span></button>
            </div>
        </div>

        <!-- TABLE -->
        <div class="table-responsive">
            <table class="mi-table">
                <thead>
                    <tr>
                        <th>Merchant</th>
                        <th>Application</th>
                        <th>Contact</th>
                        <th>Device</th>
                        <th>Location</th>
                        <th>IP Address</th>
                        <th>Status</th>
                        <th>Last Activity</th>
                    </tr>
                </thead>

                <tbody id="userlist">
                <?php if (count($rows) === 0): ?>
                    <tr>
                        <td colspan="8" class="mi-empty">
                            <i class="bx bx-user-x"></i>
                            No merchants found
                        </td>
                    </tr>
                <?php else: foreach ($rows as $row):
                    $status = strtolower(trim((string)($row['status'] ?? '')));
                    if      ($status === 'active') {
                        $badgeCls = 'b-active';   $badgeText = 'Active';
                    } elseif ($status === 'logged_out') {
                        $badgeCls = 'b-loggedout'; $badgeText = 'Logged Out';
                    } else {
                        $badgeCls = 'b-inactive'; $badgeText = 'Inactive';
                        $status = 'inactive';
                    }

                    $name    = htmlspecialchars($row['username'] ?? '');
                    $initial = strtoupper(substr(trim($name), 0, 1) ?: '?');
                    $last    = $row['last_activity'] ?? null;
                    $lastIso = $last ? date('c', strtotime($last)) : '';
                ?>
                    <tr data-status="<?= $status ?>" data-search="<?= strtolower($name . ' ' . ($row['email'] ?? '') . ' ' . ($row['phone'] ?? '') . ' ' . ($row['application_id'] ?? '')) ?>">
                        <td>
                            <div class="mi-name-cell">
                                <div class="mi-avatar"><?= htmlspecialchars($initial) ?></div>
                                <div>
                                    <div class="mi-name-text"><?= $name ?></div>
                                    <div class="mi-stack">
                                        <span class="mi-sec">ID: <?= htmlspecialchars($row['merchant_id'] ?? '') ?></span>
                                    </div>
                                </div>
                            </div>
                        </td>
                        <td><span class="mi-app-id"><?= htmlspecialchars($row['application_id'] ?? '—') ?></span></td>
                        <td>
                            <div class="mi-stack">
                                <div class="mi-pri"><?= htmlspecialchars($row['email'] ?? '—') ?></div>
                                <div class="mi-sec"><?= htmlspecialchars($row['phone'] ?? '—') ?></div>
                            </div>
                        </td>
                        <td>
                            <?php
                                $dev = strtolower($row['device'] ?? '');
                                $devIcon = 'bx-devices';
                                if (strpos($dev, 'mobile') !== false || strpos($dev, 'phone') !== false || strpos($dev, 'android') !== false || strpos($dev, 'ios') !== false || strpos($dev, 'iphone') !== false) $devIcon = 'bx-mobile-alt';
                                elseif (strpos($dev, 'tablet') !== false || strpos($dev, 'ipad') !== false) $devIcon = 'bx-tab';
                                elseif (strpos($dev, 'desktop') !== false || strpos($dev, 'mac') !== false || strpos($dev, 'windows') !== false || strpos($dev, 'linux') !== false) $devIcon = 'bx-desktop';
                            ?>
                            <div class="mi-device">
                                <i class="bx <?= $devIcon ?>"></i>
                                <div class="mi-stack">
                                    <div class="mi-pri"><?= htmlspecialchars($row['device'] ?? '—') ?></div>
                                    <div class="mi-sec"><?= htmlspecialchars($row['browser'] ?? '—') ?></div>
                                </div>
                            </div>
                        </td>
                        <td><span class="mi-loc" title="<?= htmlspecialchars($row['location'] ?? '', ENT_QUOTES) ?>"><?= htmlspecialchars($row['location'] ?? '—', ENT_QUOTES) ?></span></td>
                        <td><span class="mi-ip"><?= htmlspecialchars($row['ip_address'] ?? '—') ?></span></td>
                        <td><span class="mi-badge <?= $badgeCls ?>"><?= $badgeText ?></span></td>
                        <td>
                            <?php if ($last): ?>
                                <div class="mi-activity">
                                    <b><?= date('d M Y', strtotime($last)) ?></b>
                                    <?= date('h:i A', strtotime($last)) ?>
                                </div>
                            <?php else: ?>
                                <span class="mi-sec">—</span>
                            <?php endif; ?>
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
    const searchInput = document.getElementById('searchInput');
    const chips       = document.querySelectorAll('.mi-chip');
    const rows        = document.querySelectorAll('#userlist tr[data-status]');
    let activeFilter  = 'all';
    let searchText    = '';

    function apply() {
        rows.forEach(r => {
            const matchSearch = !searchText || (r.dataset.search || '').includes(searchText);
            const matchFilter = activeFilter === 'all' || r.dataset.status === activeFilter;
            r.style.display = (matchSearch && matchFilter) ? '' : 'none';
        });
    }

    if (searchInput) searchInput.addEventListener('input', function () {
        searchText = this.value.trim().toLowerCase();
        apply();
    });

    chips.forEach(c => c.addEventListener('click', function () {
        chips.forEach(x => x.classList.remove('active'));
        this.classList.add('active');
        activeFilter = this.dataset.filter || 'all';
        apply();
    }));
})();
</script>

<?php include 'template/footer-copyright.php'; ?>
</div>
