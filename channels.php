<?php
/**
 * ============================================================================
 *  Channel Partners admin page.
 *  Lists every channel + its sub-merchant count. Click → drill-down opens
 *  the existing Manage modal (lives on merchants-list.php) or jumps there.
 * ============================================================================ */

include 'middleware.php';
include 'db.php';
include 'auth/kms/kms_config.php';
require_once __DIR__ . '/lib/permissions_helper.php';
require_once __DIR__ . '/lib/channel_helper.php';
perm_ensure_schema();
chc_ensure_schema($mysqli);

require_perm('view_channels', 'merchants-list.php');

$canMakeChannel = has_perm('act_make_channel');

/* ── Fetch all channels + counts in one query ── */
$channels = [];
$sql = "
    SELECT ba.id, ba.channel_code, ba.channel_display_name, ba.channel_status,
           ba.channel_enabled_at, ba.channel_enabled_by,
           ba.businessname, ba.business_pan_name, ba.status,
           (SELECT COUNT(*) FROM merchant_info mi WHERE mi.parent_channel_id = ba.id) AS sub_count
      FROM business_applications ba
     WHERE ba.is_channel = 1
       AND ba.merchant_trash = 'n'
  ORDER BY ba.channel_enabled_at DESC, ba.id DESC
";
$r = mysqli_query($mysqli, $sql);
if ($r) {
    while ($row = mysqli_fetch_assoc($r)) {
        /* Live-derive display name from actual businessname (most reliable);
           reject any value that still looks like an envelope blob. */
        $row['display_name'] = chc_clean_name(chc_safe_decrypt($row['businessname'] ?? ''));
        if ($row['display_name'] === '') $row['display_name'] = chc_clean_name(chc_safe_decrypt($row['business_pan_name'] ?? ''));
        if ($row['display_name'] === '') $row['display_name'] = chc_clean_name(chc_safe_decrypt($row['channel_display_name'] ?? ''));
        if ($row['display_name'] === '') $row['display_name'] = 'Channel ' . $row['channel_code'];
        $row['channel_enabled_by_plain'] = chc_safe_decrypt($row['channel_enabled_by'] ?? '');
        $channels[] = $row;
    }
    mysqli_free_result($r);
}

$totalChannels = count($channels);
$totalSubs     = array_sum(array_column($channels, 'sub_count'));
$activeCount   = count(array_filter($channels, fn($c) => strtolower((string)$c['channel_status']) === 'active'));
?>
<?php include 'template/header.php'; ?>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">

<style>
:root {
    --ch-ink: #0e1726; --ch-muted: #64748b; --ch-line: #e6eaf2;
    --ch-brand: #f59e0b; --ch-brand-dark: #d97706; --ch-bg: #f6f7fb;
}
body { font-family: 'Inter', -apple-system, sans-serif; background: var(--ch-bg); }

.ch-page { padding: 24px 30px; }
.ch-hero {
    background: linear-gradient(135deg, #1e293b 0%, #0f172a 100%);
    color: #fff; border-radius: 18px; padding: 28px 32px; margin-bottom: 22px;
    display: grid; grid-template-columns: 1fr auto; align-items: center; gap: 24px;
}
.ch-hero h1 { margin: 0 0 4px; font-size: 22px; font-weight: 800; letter-spacing: -0.3px; }
.ch-hero p  { margin: 0; font-size: 13.5px; color: #cbd5e1; max-width: 620px; line-height: 1.55; }
.ch-stats { display: flex; gap: 18px; }
.ch-stat { background: rgba(255,255,255,0.08); padding: 12px 18px; border-radius: 12px; min-width: 110px; text-align: center; }
.ch-stat .n { font-size: 26px; font-weight: 800; line-height: 1; }
.ch-stat .l { font-size: 10.5px; color: #cbd5e1; margin-top: 4px; text-transform: uppercase; letter-spacing: .6px; }

.ch-toolbar { display: flex; align-items: center; justify-content: space-between; margin-bottom: 16px; gap: 12px; }
.ch-search  { flex: 1; max-width: 360px; position: relative; }
.ch-search input { width: 100%; padding: 10px 14px 10px 38px; border: 1px solid var(--ch-line);
                   border-radius: 10px; font-size: 13.5px; background: #fff; }
.ch-search i { position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: #94a3b8; font-size: 18px; }

.ch-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(320px, 1fr)); gap: 16px; }
.ch-card {
    background: #fff; border: 1px solid var(--ch-line); border-radius: 16px; padding: 20px;
    transition: all 180ms ease; cursor: pointer;
}
.ch-card:hover { box-shadow: 0 14px 40px rgba(15,23,42,0.10); transform: translateY(-2px); border-color: #fcd34d; }
.ch-card .row1 { display: flex; align-items: center; justify-content: space-between; margin-bottom: 12px; }
.ch-card .code { font-family: 'JetBrains Mono', ui-monospace, monospace; font-size: 11.5px;
                 color: #7c2d12; font-weight: 700; background: #fef3c7; padding: 3px 9px; border-radius: 6px; }
.ch-card h3 { margin: 0 0 6px; font-size: 16.5px; font-weight: 800; color: var(--ch-ink); line-height: 1.3;
              overflow: hidden; text-overflow: ellipsis; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; }
.ch-card .appid { color: var(--ch-muted); font-size: 11.5px; margin-bottom: 14px; }
.ch-card .stats { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
.ch-card .stat { background: #f8fafc; border-radius: 10px; padding: 10px 12px; }
.ch-card .stat .n { font-size: 18px; font-weight: 800; color: var(--ch-ink); line-height: 1; }
.ch-card .stat .l { font-size: 9.5px; color: var(--ch-muted); text-transform: uppercase; letter-spacing: .5px; margin-top: 4px; font-weight: 700; }
.ch-card .footer { display: flex; align-items: center; justify-content: space-between; margin-top: 14px;
                   padding-top: 12px; border-top: 1px solid var(--ch-line); font-size: 11px; color: var(--ch-muted); }
.ch-pill { display: inline-block; padding: 2px 8px; border-radius: 99px; font-size: 9.5px;
           font-weight: 800; letter-spacing: .5px; text-transform: uppercase; }
.ch-pill.s-active   { background: #dcfce7; color: #166534; }
.ch-pill.s-suspended{ background: #fee2e2; color: #b91c1c; }

.ch-empty { background: #fff; border: 2px dashed var(--ch-line); border-radius: 18px;
            padding: 60px 30px; text-align: center; color: var(--ch-muted); }
.ch-empty i { font-size: 48px; color: #cbd5e1; margin-bottom: 12px; }
.ch-empty h3 { margin: 0 0 6px; font-size: 17px; color: var(--ch-ink); font-weight: 800; }
</style>

<div class="ch-page">

    <div class="ch-hero">
        <div>
            <h1><i class='bx bx-broadcast' style="vertical-align:middle"></i> Channel Partners</h1>
            <p>Channels are merchants you've marked as resellers. Each channel can have unlimited sub-merchants onboarded under its code. Sub-merchants type the channel code at registration — the link is locked at that moment and cannot be changed by the merchant.</p>
        </div>
        <div class="ch-stats">
            <div class="ch-stat"><div class="n"><?= $totalChannels ?></div><div class="l">Channels</div></div>
            <div class="ch-stat"><div class="n"><?= $activeCount ?></div><div class="l">Active</div></div>
            <div class="ch-stat"><div class="n"><?= $totalSubs ?></div><div class="l">Sub-merchants</div></div>
        </div>
    </div>

    <div class="ch-toolbar">
        <div class="ch-search">
            <i class='bx bx-search'></i>
            <input type="text" id="chSearch" placeholder="Search by name or code…">
        </div>
        <?php if ($canMakeChannel): ?>
            <a href="merchants_info.php" style="background:linear-gradient(135deg,#f59e0b,#d97706);color:#fff;padding:10px 18px;border-radius:10px;font-size:13px;font-weight:700;text-decoration:none">
                <i class='bx bx-plus' style="vertical-align:middle"></i> Mark a merchant as channel
            </a>
        <?php endif; ?>
    </div>

    <?php if ($totalChannels === 0): ?>
        <div class="ch-empty">
            <i class='bx bx-broadcast'></i>
            <h3>No channel partners yet</h3>
            <p>Go to <a href="merchants-list.php">Merchants</a>, find an approved merchant, and click <b>Make Channel</b> to enable them as a reseller.</p>
        </div>
    <?php else: ?>
        <div class="ch-grid" id="chGrid">
            <?php foreach ($channels as $c):
                $stCls = (strtolower((string)$c['channel_status']) === 'suspended') ? 's-suspended' : 's-active';
                $when  = $c['channel_enabled_at'] ? date('d M Y', strtotime($c['channel_enabled_at'])) : '—';
            ?>
                <div class="ch-card" data-name="<?= htmlspecialchars(strtolower($c['display_name']), ENT_QUOTES) ?>"
                                       data-code="<?= htmlspecialchars(strtolower($c['channel_code']), ENT_QUOTES) ?>"
                     onclick="window.location.href='merchants_info.php'">
                    <div class="row1">
                        <span class="code"><?= htmlspecialchars($c['channel_code']) ?></span>
                        <span class="ch-pill <?= $stCls ?>"><?= htmlspecialchars($c['channel_status'] ?: 'active') ?></span>
                    </div>
                    <h3><?= htmlspecialchars($c['display_name']) ?></h3>
                    <div class="appid">App #<?= htmlspecialchars($c['id']) ?></div>
                    <div class="stats">
                        <div class="stat"><div class="n"><?= (int)$c['sub_count'] ?></div><div class="l">Sub-merchants</div></div>
                        <div class="stat"><div class="n" style="font-size:13px"><?= $when ?></div><div class="l">Enabled</div></div>
                    </div>
                    <div class="footer">
                        <span><i class='bx bx-user'></i> <?= htmlspecialchars($c['channel_enabled_by_plain'] ?: '—') ?></span>
                        <span style="color:#1d4ed8;font-weight:700">Open →</span>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<script>
(function () {
    const input = document.getElementById('chSearch');
    const cards = document.querySelectorAll('#chGrid .ch-card');
    if (!input) return;
    input.addEventListener('input', () => {
        const q = input.value.trim().toLowerCase();
        cards.forEach(c => {
            const n = (c.dataset.name || '') + ' ' + (c.dataset.code || '');
            c.style.display = n.includes(q) ? '' : 'none';
        });
    });
})();
</script>

<?php include 'template/footer-copyright.php'; ?>
