<?php
/**
 * ============================================================================
 *  Channel Partners admin page.
 *  Source of truth: merchant_info (channel state survives a
 *  business_applications row deletion).
 *  Click a channel card → sub-merchant panel; eye button → detail popup.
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

/* ── Fetch all channels + counts — FROM merchant_info ── */
$channels = [];
$sql = "
    SELECT mi.merchant_id, mi.application_id,
           mi.channel_code, mi.channel_display_name, mi.channel_status,
           mi.channel_enabled_at, mi.channel_enabled_by,
           ba.businessname, ba.business_pan_name,
           (SELECT COUNT(*) FROM merchant_info s WHERE s.parent_channel_id = mi.merchant_id) AS sub_count
      FROM merchant_info mi
      LEFT JOIN business_applications ba ON ba.id = mi.application_id
     WHERE mi.is_channel = 1
  ORDER BY mi.channel_enabled_at DESC, mi.merchant_id DESC
";
$r = mysqli_query($mysqli, $sql);
if ($r) {
    while ($row = mysqli_fetch_assoc($r)) {
        /* Live-derive display name; reject envelope blobs. */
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

/* ── Sub-merchants slide-over panel ── */
.chp-overlay { position: fixed; inset: 0; background: rgba(15,23,42,.45); z-index: 1050;
               opacity: 0; pointer-events: none; transition: opacity 180ms ease; }
.chp-overlay.open { opacity: 1; pointer-events: auto; }
.chp-panel { position: fixed; top: 0; right: -680px; width: 660px; max-width: 96vw; height: 100vh;
             background: #fff; z-index: 1051; box-shadow: -18px 0 50px rgba(15,23,42,.18);
             transition: right 220ms cubic-bezier(.4,0,.2,1); display: flex; flex-direction: column; }
.chp-panel.open { right: 0; }
.chp-head { padding: 20px 24px 16px; border-bottom: 1px solid var(--ch-line);
            display: flex; align-items: flex-start; justify-content: space-between; gap: 12px; }
.chp-head h2 { margin: 0 0 4px; font-size: 17px; font-weight: 800; color: var(--ch-ink); }
.chp-head .sub { font-size: 12px; color: var(--ch-muted); }
.chp-head .code { font-family: ui-monospace, monospace; font-size: 11px; font-weight: 700;
                  background: #fef3c7; color: #7c2d12; padding: 2px 8px; border-radius: 6px; }
.chp-close { border: none; background: #f1f5f9; width: 34px; height: 34px; border-radius: 10px;
             cursor: pointer; font-size: 18px; color: #475569; flex: 0 0 auto; }
.chp-close:hover { background: #e2e8f0; }
.chp-meta { display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px; padding: 14px 24px; }
.chp-meta .m { background: #f8fafc; border: 1px solid var(--ch-line); border-radius: 10px; padding: 10px 12px; }
.chp-meta .m .v { font-size: 14px; font-weight: 800; color: var(--ch-ink); }
.chp-meta .m .k { font-size: 9.5px; color: var(--ch-muted); text-transform: uppercase; letter-spacing: .5px; font-weight: 700; margin-top: 2px; }
.chp-body { flex: 1; overflow-y: auto; padding: 4px 24px 24px; }
.chp-tbl { width: 100%; border-collapse: collapse; font-size: 12.5px; }
.chp-tbl th { text-align: left; font-size: 10px; text-transform: uppercase; letter-spacing: .6px;
              color: var(--ch-muted); padding: 10px 8px; border-bottom: 1px solid var(--ch-line);
              position: sticky; top: 0; background: #fff; }
.chp-tbl td { padding: 11px 8px; border-bottom: 1px solid #f1f5f9; color: var(--ch-ink); vertical-align: middle; }
.chp-tbl tr:hover td { background: #fafbff; }
.chp-name { font-weight: 700; }
.chp-dim  { color: var(--ch-muted); font-size: 11.5px; }
.chp-eye  { border: 1px solid var(--ch-line); background: #fff; width: 30px; height: 30px;
            border-radius: 8px; cursor: pointer; color: #1d4ed8; font-size: 15px; }
.chp-eye:hover { background: #eff6ff; border-color: #bfdbfe; }
.chp-loading, .chp-none { text-align: center; padding: 50px 20px; color: var(--ch-muted); font-size: 13px; }
.st-pill { display: inline-block; padding: 2px 8px; border-radius: 99px; font-size: 9.5px; font-weight: 800; text-transform: uppercase; letter-spacing:.4px; }
.st-approved, .st-active { background:#dcfce7; color:#166534; }
.st-pending  { background:#fef9c3; color:#854d0e; }
.st-rejected, .st-suspended { background:#fee2e2; color:#b91c1c; }
.st-other    { background:#e2e8f0; color:#475569; }

/* ── Sub-merchant detail popup ── */
.chd-overlay { position: fixed; inset: 0; background: rgba(15,23,42,.55); z-index: 1060;
               display: none; align-items: center; justify-content: center; padding: 20px; }
.chd-overlay.open { display: flex; }
.chd-modal { background: #fff; border-radius: 18px; width: 460px; max-width: 95vw; max-height: 88vh;
             overflow-y: auto; box-shadow: 0 30px 80px rgba(15,23,42,.3); }
.chd-head { padding: 20px 22px 14px; border-bottom: 1px solid var(--ch-line);
            display: flex; justify-content: space-between; align-items: flex-start; }
.chd-head h3 { margin: 0; font-size: 16px; font-weight: 800; color: var(--ch-ink); }
.chd-rows { padding: 8px 22px 20px; }
.chd-row { display: grid; grid-template-columns: 130px 1fr; gap: 10px; padding: 9px 0;
           border-bottom: 1px solid #f1f5f9; font-size: 12.5px; }
.chd-row:last-child { border-bottom: none; }
.chd-row .k { color: var(--ch-muted); font-weight: 600; }
.chd-row .v { color: var(--ch-ink); font-weight: 600; word-break: break-word; }
</style>

<div class="ch-page">

    <div class="ch-hero">
        <div>
            <h1 style="color:white !important;"><i class='bx bx-broadcast' style="vertical-align:middle"></i> Channel Partners</h1>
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
                                     data-code="<?= htmlspecialchars(strtolower((string)$c['channel_code']), ENT_QUOTES) ?>"
                                     data-mid="<?= (int)$c['merchant_id'] ?>"
                                     data-display="<?= htmlspecialchars($c['display_name'], ENT_QUOTES) ?>"
                                     data-chcode="<?= htmlspecialchars((string)$c['channel_code'], ENT_QUOTES) ?>">
                    <div class="row1">
                        <span class="code"><?= htmlspecialchars((string)$c['channel_code']) ?></span>
                        <span class="ch-pill <?= $stCls ?>"><?= htmlspecialchars($c['channel_status'] ?: 'active') ?></span>
                    </div>
                    <h3><?= htmlspecialchars($c['display_name']) ?></h3>
                    <div class="appid">Merchant #<?= (int)$c['merchant_id'] ?><?= $c['application_id'] ? ' · App #' . htmlspecialchars((string)$c['application_id']) : '' ?></div>
                    <div class="stats">
                        <div class="stat"><div class="n"><?= (int)$c['sub_count'] ?></div><div class="l">Sub-merchants</div></div>
                        <div class="stat"><div class="n" style="font-size:13px"><?= $when ?></div><div class="l">Enabled</div></div>
                    </div>
                    <div class="footer">
                        <span><i class='bx bx-user'></i> <?= htmlspecialchars($c['channel_enabled_by_plain'] ?: '—') ?></span>
                        <span style="display:inline-flex;align-items:center;gap:10px">
                            <a href="javascript:;" class="js-copy-invite" data-code="<?= htmlspecialchars((string)$c['channel_code'], ENT_QUOTES) ?>"
                               title="Copy registration invite link for this channel"
                               style="color:#0f766e;font-weight:700;text-decoration:none">
                                <i class='bx bx-link' style="vertical-align:middle"></i> Copy invite link
                            </a>
                            <span style="color:#1d4ed8;font-weight:700">View sub-merchants →</span>
                        </span>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<!-- Sub-merchants slide-over -->
<div class="chp-overlay" id="chpOverlay"></div>
<div class="chp-panel" id="chpPanel">
    <div class="chp-head">
        <div>
            <h2 id="chpTitle">Channel</h2>
            <div class="sub"><span class="code" id="chpCode">—</span></div>
        </div>
        <button class="chp-close" id="chpClose" title="Close">✕</button>
    </div>
    <div class="chp-meta" id="chpMeta" style="display:none">
        <div class="m"><div class="v" id="chpMCount">0</div><div class="k">Sub-merchants</div></div>
        <div class="m"><div class="v" id="chpMStatus">—</div><div class="k">Status</div></div>
        <div class="m"><div class="v" id="chpMEnabled" style="font-size:12px">—</div><div class="k">Enabled</div></div>
    </div>
    <div class="chp-body" id="chpBody">
        <div class="chp-loading">Loading…</div>
    </div>
</div>

<!-- Sub-merchant detail popup -->
<div class="chd-overlay" id="chdOverlay">
    <div class="chd-modal">
        <div class="chd-head">
            <h3 id="chdTitle">Sub-merchant</h3>
            <button class="chp-close" id="chdClose" title="Close">✕</button>
        </div>
        <div class="chd-rows" id="chdRows"></div>
    </div>
</div>

<script>
(function () {
    /* search */
    const input = document.getElementById('chSearch');
    const cards = document.querySelectorAll('#chGrid .ch-card');
    if (input) {
        input.addEventListener('input', () => {
            const q = input.value.trim().toLowerCase();
            cards.forEach(c => {
                const n = (c.dataset.name || '') + ' ' + (c.dataset.code || '');
                c.style.display = n.includes(q) ? '' : 'none';
            });
        });
    }

    const esc = s => String(s ?? '').replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m]));
    const fmtDt = s => { if (!s) return '—'; const d = new Date(String(s).replace(' ', 'T')); return isNaN(d) ? esc(s) : d.toLocaleDateString('en-IN', {day:'2-digit',month:'short',year:'numeric'}); };
    const stPill = s => {
        const v = String(s || '').toLowerCase();
        let cls = 'st-other';
        if (['approved','active','submitted'].includes(v)) cls = 'st-approved';
        else if (['pending','in progress','draft'].includes(v)) cls = 'st-pending';
        else if (['rejected','suspended'].includes(v)) cls = 'st-rejected';
        return '<span class="st-pill ' + cls + '">' + esc(s || '—') + '</span>';
    };

    /* slide-over */
    const overlay = document.getElementById('chpOverlay');
    const panel   = document.getElementById('chpPanel');
    const body    = document.getElementById('chpBody');
    let lastSubs  = [];

    function openPanel(mid, name, code) {
        document.getElementById('chpTitle').textContent = name;
        document.getElementById('chpCode').textContent  = code;
        document.getElementById('chpMeta').style.display = 'none';
        body.innerHTML = '<div class="chp-loading">Loading…</div>';
        overlay.classList.add('open');
        panel.classList.add('open');

        const fd = new FormData();
        fd.append('action', 'summary');
        fd.append('merchant_id', mid);
        fetch('ajax_admin/channel_action.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(j => {
                if (!j.ok) { body.innerHTML = '<div class="chp-none">' + esc(j.message || 'Failed to load') + '</div>'; return; }
                lastSubs = j.sub_merchants || [];
                document.getElementById('chpMeta').style.display = '';
                document.getElementById('chpMCount').textContent   = j.channel.submerchant_count;
                document.getElementById('chpMStatus').textContent  = (j.channel.status || 'active').toUpperCase();
                document.getElementById('chpMEnabled').textContent = fmtDt(j.channel.enabled_at);
                if (!lastSubs.length) {
                    body.innerHTML = '<div class="chp-none"><i class="bx bx-group" style="font-size:34px;color:#cbd5e1"></i><br>No sub-merchants under this channel yet.</div>';
                    return;
                }
                let html = '<table class="chp-tbl"><thead><tr><th>Business</th><th>Signatory</th><th>Status</th><th>Linked</th><th></th></tr></thead><tbody>';
                lastSubs.forEach((s, i) => {
                    html += '<tr>'
                          + '<td><div class="chp-name">' + esc(s.business_name || s.username || ('Merchant #' + s.merchant_id)) + '</div>'
                          + '<div class="chp-dim">#' + s.merchant_id + (s.application_id ? ' · App ' + esc(s.application_id) : '') + '</div></td>'
                          + '<td class="chp-dim">' + esc(s.signatory || '—') + '</td>'
                          + '<td>' + stPill(s.status) + '</td>'
                          + '<td class="chp-dim">' + fmtDt(s.linked_at) + '</td>'
                          + '<td><button class="chp-eye" data-i="' + i + '" title="View details"><i class="bx bx-show"></i></button></td>'
                          + '</tr>';
                });
                html += '</tbody></table>';
                body.innerHTML = html;
                body.querySelectorAll('.chp-eye').forEach(b =>
                    b.addEventListener('click', e => { e.stopPropagation(); openDetail(lastSubs[+b.dataset.i]); }));
            })
            .catch(() => { body.innerHTML = '<div class="chp-none">Network error — try again.</div>'; });
    }
    function closePanel() { overlay.classList.remove('open'); panel.classList.remove('open'); }
    overlay.addEventListener('click', closePanel);
    document.getElementById('chpClose').addEventListener('click', closePanel);

    cards.forEach(c => c.addEventListener('click', () =>
        openPanel(c.dataset.mid, c.dataset.display, c.dataset.chcode)));

    /* copy registration invite link (deep-link auto-locks the channel) */
    document.querySelectorAll('.js-copy-invite').forEach(a =>
        a.addEventListener('click', e => {
            e.stopPropagation();
            const url = 'https://onboarding.imoneypg.com/merchants/merchant_register.php?channel_partner=' +
                        encodeURIComponent(a.dataset.code || '');
            (navigator.clipboard ? navigator.clipboard.writeText(url) : Promise.reject())
                .catch(() => { const t = document.createElement('textarea'); t.value = url;
                               document.body.appendChild(t); t.select(); document.execCommand('copy'); t.remove(); })
                .finally(() => {
                    const old = a.innerHTML;
                    a.innerHTML = "<i class='bx bx-check'></i> Copied!";
                    setTimeout(() => { a.innerHTML = old; }, 1500);
                });
        }));

    /* detail popup */
    const dOverlay = document.getElementById('chdOverlay');
    function openDetail(s) {
        if (!s) return;
        document.getElementById('chdTitle').textContent = s.business_name || s.username || ('Merchant #' + s.merchant_id);
        const rows = [
            ['Merchant ID',    '#' + s.merchant_id],
            ['Application ID', s.application_id || '—'],
            ['Business name',  s.business_name  || '—'],
            ['Signatory',      s.signatory      || '—'],
            ['Username',       s.username       || '—'],
            ['Email',          s.email          || '—'],
            ['Phone',          s.phone          || '—'],
            ['App status',     s.status         || '—'],
            ['Channel code',   s.channel_code   || '—'],
            ['Linked to channel', fmtDt(s.linked_at)],
            ['Application created', fmtDt(s.created_at)],
        ];
        document.getElementById('chdRows').innerHTML = rows.map(r =>
            '<div class="chd-row"><div class="k">' + esc(r[0]) + '</div><div class="v">' + esc(r[1]) + '</div></div>').join('');
        dOverlay.classList.add('open');
    }
    function closeDetail() { dOverlay.classList.remove('open'); }
    dOverlay.addEventListener('click', e => { if (e.target === dOverlay) closeDetail(); });
    document.getElementById('chdClose').addEventListener('click', closeDetail);
    document.addEventListener('keydown', e => { if (e.key === 'Escape') { closeDetail(); closePanel(); } });
})();
</script>

<?php include 'template/footer-copyright.php'; ?>
