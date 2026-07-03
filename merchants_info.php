<?php
include 'middleware.php';
include 'db.php';
require_once __DIR__ . '/lib/permissions_helper.php';
perm_ensure_schema();

/* 🔐 PERMISSION GATE */
require_perm('view_merchant_sessions', 'merchants-list.php');

/* Schema auto-migration — ensure full-response column exists before SELECT.
   Mirrors the same logic in ajax_admin/push_merchant_to_pg.php so the column
   gets created on first page load too. */
(function() {
    global $mysqli;
    if (empty($_SESSION['__pg_resp_col_ok'])) {
        try {
            $r = @mysqli_query($mysqli, "SHOW COLUMNS FROM merchant_info LIKE 'merchant_create_pg_response'");
            if (!$r || mysqli_num_rows($r) === 0) {
                @mysqli_query($mysqli, "ALTER TABLE merchant_info ADD COLUMN merchant_create_pg_response LONGTEXT NULL");
            }
            if ($r) mysqli_free_result($r);
            $_SESSION['__pg_resp_col_ok'] = 1;
        } catch (\Throwable $e) { /* silent */ }
    }
})();

/* Convenience flags for action buttons in the table below. */
require_once __DIR__ . '/lib/settings_helper.php';
$deleteButtonsEnabled = setting_is_on('enable_delete_buttons');

$canPushMerchant     = has_perm('act_push_merchant');
$canDeleteMerchant   = has_perm('act_delete_merchant') && $deleteButtonsEnabled;
$canForceLogout      = has_perm('act_force_logout');
$canBlockMerchant    = has_perm('act_block_merchant');
$canViewMerchantInfo = has_perm('act_view_merchant_info');
$canAddMerchant      = setting_is_on('enable_add_merchant')
                       && ((function_exists('is_admin_session') && is_admin_session()) || has_perm('act_add_merchant'));

/* ── Channel partner feature ─────────────────────────────────────────────
   - Anyone with act_make_channel may initiate the enable (password-confirmed).
   - Once enabled, only admin role can update (set_channel_status, unlink).
   - act_admin_unlink_channel is reserved for the future when we want to
     grant unlink without full admin. */
require_once __DIR__ . '/lib/channel_helper.php';
@mysqli_query($mysqli, "ALTER TABLE merchant_info ADD COLUMN cp_submerchant_allowed TINYINT(1) NOT NULL DEFAULT 0");
@mysqli_query($mysqli, "ALTER TABLE merchant_info ADD COLUMN created_by_name TEXT NULL");
@mysqli_query($mysqli, "ALTER TABLE merchant_info ADD COLUMN created_by_email TEXT NULL");
@mysqli_query($mysqli, "ALTER TABLE merchant_info ADD COLUMN merchant_create_pg_by TEXT NULL");
@mysqli_query($mysqli, "ALTER TABLE merchant_info ADD COLUMN merchant_create_pg_by_name TEXT NULL");
chc_ensure_schema($mysqli);
$canMakeChannel     = has_perm('act_make_channel');
$isAdminViewer      = is_admin_session();

/* 🔥 QUERY (ONLY LATEST SESSION PER MERCHANT) */
$query = "
SELECT
    m.merchant_id,
    m.username,
    m.created_by_name,
    m.created_by_email,
    m.application_id,
    m.email,
    m.phone,
    m.merchant_create_pg,
    m.merchant_create_pg_by,
    m.merchant_create_pg_by_name,
    m.merchant_create_pg_msg,
    m.merchant_create_pg_at,
    m.merchant_create_pg_response,
    m.merchant_blocked,
    m.blocked_at,
    m.block_reason,
    m.parent_channel_id,
    m.parent_channel_code,
    m.channel_locked,
    s.device,
    s.browser,
    s.location,
    s.ip_address,
    s.status,
    s.last_activity,
    /* Channel state lives on merchant_info now (survives ba deletion) */
    m.is_channel,
    m.cp_submerchant_allowed,
    m.channel_code,
    m.channel_display_name,
    m.channel_status,
    m.channel_enabled_at,
    m.channel_enabled_by,
    ba.pan,
    /* Parent channel (parent_channel_id = parent merchant_info.merchant_id) */
    p.channel_display_name AS parent_channel_name,
    p.channel_status       AS parent_channel_status,
    pba.businessname       AS parent_businessname
FROM merchant_info m
LEFT JOIN user_sessions s
ON s.id = (
    SELECT id FROM user_sessions
    WHERE merchant_id = m.merchant_id
    ORDER BY last_activity DESC
    LIMIT 1
)
LEFT JOIN business_applications ba  ON ba.id  = m.application_id
LEFT JOIN merchant_info p           ON p.merchant_id = m.parent_channel_id
LEFT JOIN business_applications pba ON pba.id = p.application_id
ORDER BY m.date DESC, m.merchant_id DESC
";

$result = mysqli_query($mysqli, $query);

/* 🔥 Merchant inactivity threshold (minutes) — admin Settings →
   `merchant_session_timeout` (defaults 30). Any user_sessions row with
   status='active' but last_activity older than this is auto-flipped to
   'logged_out' so the badge always reflects the real DB value, never a
   stale "Active". The merchant-side guard (_block_session_guard.php) also
   touches last_activity on every ping + flips stale rows, so this is just
   a safety-net for sessions whose owner never came back at all. */
require_once __DIR__ . '/lib/settings_helper.php';
$__inactivityMins = max(5, (int) setting('merchant_session_timeout', '30'));

/* one-shot lazy cleanup — mark stale active sessions as logged_out */
$__stale = $mysqli->prepare("
    UPDATE user_sessions
       SET status = 'logged_out'
     WHERE status = 'active'
       AND last_activity IS NOT NULL
       AND last_activity < DATE_SUB(NOW(), INTERVAL ? MINUTE)
");
if ($__stale) {
    $__stale->bind_param("i", $__inactivityMins);
    $__stale->execute();
    $__stale->close();
}

/* 📊 STATS */
$stat_total = 0;
$stat_active = 0;
$stat_loggedout = 0;
$stat_inactive = 0;
$rows = [];

/* re-run main query so the badge & stat counts reflect the freshly-cleaned status */
$result = mysqli_query($mysqli, $query);

if ($result) {
    while ($r = mysqli_fetch_assoc($result)) {
        $r = autoDecryptRow($r);
        /* manually decrypt block-reason + blocked_by (not in autoDecrypt whitelist) */
        if (function_exists('safe')) {
            $r['block_reason']     = safe($r['block_reason']     ?? '');
            $r['blocked_by_admin'] = safe($r['blocked_by_admin'] ?? '');
            $r['created_by_name']  = safe($r['created_by_name']  ?? '');
            $r['created_by_email'] = safe($r['created_by_email'] ?? '');
            $r['merchant_create_pg_by']      = safe($r['merchant_create_pg_by']      ?? '');
            $r['merchant_create_pg_by_name'] = safe($r['merchant_create_pg_by_name'] ?? '');
        }

        /* defensive in-page recomputation — also handles rows whose
           last_activity is now older than the threshold even if the UPDATE
           above happened to skip them (race / null safety) */
        $__last = $r['last_activity'] ?? null;
        $__s    = strtolower(trim((string)($r['status'] ?? '')));
        if ($__s === 'active' && $__last && (strtotime($__last) < (time() - $__inactivityMins * 60))) {
            $__s = 'logged_out';
            $r['status'] = 'logged_out';
        }

        $rows[] = $r;
        $stat_total++;
        if      ($__s === 'active')     $stat_active++;
        elseif  ($__s === 'logged_out') $stat_loggedout++;
        else                            $stat_inactive++;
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
    padding: 7px 12px;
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
    padding: 6px 12px;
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
    width: 26px; height: 26px;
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

/* PG-create status pill (Sheet column) */
.pg-pill {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 4px 10px;
    border-radius: 100px;
    font-size: 10.5px;
    font-weight: 700;
    letter-spacing: 0.3px;
    white-space: nowrap;
}
.pg-pill i { font-size: 13px; }
.pg-pill.pg-ok {
    background: #dcfce7;
    color: #15803d;
    box-shadow: 0 0 0 1px #86efac inset;
}
.pg-pill.pg-fail {
    background: #fee2e2;
    color: #b91c1c;
    box-shadow: 0 0 0 1px #fca5a5 inset;
}
.pg-pill.pg-none {
    background: #f1f5f9;
    color: #94a3b8;
    box-shadow: 0 0 0 1px #e2e8f0 inset;
}
.pg-pill-sub {
    display: inline;
    margin: 0;
    font-size: 10px;
    color: var(--mi-muted);
    font-weight: 500;
    letter-spacing: 0;
    text-transform: none;
    white-space: nowrap;
}
/* PG-status cell: pill + eye + Push on one row, date on a small line below */
.pg-cell-wrap {
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    gap: 3px;
}

/* Eye button (view saved PG response) */
.pg-eye-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 22px;
    height: 22px;
    margin-left: 4px;
    border-radius: 6px;
    border: 1px solid var(--mi-line);
    background: #fff;
    color: #64748b;
    cursor: pointer;
    transition: 0.18s ease;
    font-size: 13px;
    vertical-align: middle;
    padding: 0;
}
.pg-eye-btn:hover {
    background: linear-gradient(135deg, #3b82f6, #1d4ed8);
    color: #fff;
    border-color: transparent;
    box-shadow: 0 3px 8px rgba(59,130,246,0.30);
    transform: translateY(-1px);
}
.pg-eye-btn:disabled {
    opacity: 0.4;
    cursor: not-allowed;
}
.pg-cell-row {
    display: inline-flex;
    align-items: center;
    gap: 4px;
}

/* Push-to-PG button (per row, in PG-status cell) */
.mi-push-btn {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    padding: 3px 9px;
    border: 1px solid #c7d2fe;
    background: #eef2ff;
    color: #4338ca;
    border-radius: 8px;
    font-size: 10.5px;
    font-weight: 700;
    cursor: pointer;
    transition: 0.2s ease;
    margin-top: 0;
}
.mi-push-btn:hover {
    background: linear-gradient(135deg, #6366f1, #4338ca);
    color: #fff;
    border-color: transparent;
    box-shadow: 0 4px 10px rgba(99, 102, 241, 0.30);
    transform: translateY(-1px);
}
.mi-push-btn i { font-size: 13px; }
.mi-push-btn:disabled {
    opacity: 0.6;
    cursor: not-allowed;
    transform: none;
}

/* Force-logout (single merchant) icon — slate */
.mi-flogout-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 34px; height: 34px;
    border-radius: 9px;
    background: #f1f5f9;
    color: #475569;
    border: 1px solid #cbd5e1;
    cursor: pointer;
    transition: 0.2s ease;
    font-size: 17px;
    margin-right: 4px;
}
.mi-flogout-btn:hover {
    background: linear-gradient(135deg, #64748b, #334155);
    color: #fff;
    border-color: transparent;
    box-shadow: 0 6px 14px rgba(71, 85, 105, 0.30);
    transform: translateY(-1px);
}
.mi-flogout-btn:disabled { opacity: 0.5; cursor: not-allowed; }

/* Block / Unblock toggle button — amber when active, red when blocked */
.mi-block-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 34px; height: 34px;
    border-radius: 9px;
    background: #fffbeb;
    color: #b45309;
    border: 1px solid #fde68a;
    cursor: pointer;
    transition: 0.2s ease;
    font-size: 17px;
    margin-right: 4px;
}
.mi-block-btn:hover {
    background: linear-gradient(135deg, #f59e0b, #d97706);
    color: #fff;
    border-color: transparent;
    box-shadow: 0 6px 14px rgba(245, 158, 11, 0.30);
    transform: translateY(-1px);
}
.mi-block-btn.is-blocked {
    background: #fee2e2;
    color: #b91c1c;
    border-color: #fca5a5;
}
.mi-block-btn.is-blocked:hover {
    background: linear-gradient(135deg, #22c55e, #15803d);
    color: #fff;
    box-shadow: 0 6px 14px rgba(34, 197, 94, 0.30);
}

/* Blocked-row indicator (subtle red tint on the avatar) */
tr.is-blocked .mi-avatar {
    background: linear-gradient(135deg, #ef4444, #b91c1c) !important;
}
.mi-blocked-label {
    display: inline-block;
    margin-left: 6px;
    font-size: 9.5px;
    font-weight: 700;
    color: #b91c1c;
    background: #fee2e2;
    padding: 2px 7px;
    border-radius: 100px;
    letter-spacing: 0.3px;
    box-shadow: 0 0 0 1px #fca5a5 inset;
    vertical-align: middle;
}

/* Force-Logout-ALL button in toolbar */
.mi-flogout-all-btn {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 9px 14px;
    border-radius: 10px;
    background: #fff;
    color: #b45309;
    border: 1px solid #fde68a;
    font-weight: 700;
    font-size: 12.5px;
    cursor: pointer;
    transition: 0.2s ease;
}
.mi-flogout-all-btn:hover {
    background: linear-gradient(135deg, #f59e0b, #d97706);
    color: #fff;
    border-color: transparent;
    box-shadow: 0 6px 16px rgba(245, 158, 11, 0.30);
    transform: translateY(-1px);
}
.mi-flogout-all-btn i { font-size: 16px; }

/* Block-reason input in block modal */
.mi-reason-input {
    width: 100%;
    padding: 11px 14px;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    background: #fff;
    font-size: 13px;
    transition: 0.2s ease;
    resize: vertical;
    min-height: 60px;
    font-family: inherit;
}
.mi-reason-input:focus {
    outline: none;
    border-color: #f59e0b;
    box-shadow: 0 0 0 4px rgba(245, 158, 11, 0.10);
}

/* Info (eye) action button */
.mi-info-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 34px; height: 34px;
    border-radius: 9px;
    background: #eff6ff;
    color: #1d4ed8;
    border: 1px solid #bfdbfe;
    cursor: pointer;
    transition: 0.2s ease;
    font-size: 17px;
    margin-right: 4px;
}
.mi-info-btn:hover {
    background: linear-gradient(135deg, #3b82f6, #1d4ed8);
    color: #fff;
    border-color: transparent;
    box-shadow: 0 6px 14px rgba(59, 130, 246, 0.30);
    transform: translateY(-1px);
}

/* ============ MERCHANT-INFO POPUP ============ */
.mi-info-overlay {
    position: fixed; inset: 0;
    background: rgba(15, 23, 42, 0.55);
    backdrop-filter: blur(5px);
    display: none;
    align-items: stretch;          /* full height */
    justify-content: flex-end;     /* dock to the right */
    z-index: 10001;
}
.mi-info-overlay.show { display: flex; }
.mi-info-modal {
    background: #fff;
    border-radius: 0;
    width: min(560px, 100%);
    max-width: none;
    height: 100%;
    max-height: 100%;
    overflow: hidden;
    display: flex; flex-direction: column;
    box-shadow: -18px 0 50px -12px rgba(15,23,42,0.35);
    animation: miSlideRight 0.3s cubic-bezier(.2,.9,.3,1);
}
@keyframes miSlideRight { from { transform: translateX(100%); } to { transform: translateX(0); } }
.mi-info-head {
    padding: 22px 26px 18px;
    background: linear-gradient(135deg, #1e3a8a 0%, #1d4ed8 60%, #4338ca 100%);
    color: #fff;
    position: relative;
    overflow: hidden;
}
.mi-info-head::after {
    content: '';
    position: absolute;
    top: -60px; right: -60px;
    width: 220px; height: 220px;
    background: radial-gradient(circle, rgba(255,255,255,0.12), transparent 70%);
    border-radius: 50%;
}
.mi-info-head > * { position: relative; z-index: 1; }
.mi-info-head .mi-i-avatar {
    width: 50px; height: 50px;
    border-radius: 50%;
    background: rgba(255,255,255,0.18);
    backdrop-filter: blur(8px);
    color: #fff;
    font-weight: 800;
    font-size: 18px;
    display: grid; place-items: center;
    margin-bottom: 10px;
}
.mi-info-head h3 { font-size: 19px; font-weight: 800; margin: 0; letter-spacing: -0.3px; color: #fff !important; }
.mi-info-head .sub { font-size: 12.5px; color: #cbd5e1 !important; margin-top: 3px; }
.mi-info-head .mi-i-close {
    position: absolute;
    top: 16px; right: 16px;
    width: 32px; height: 32px;
    border-radius: 50%;
    background: rgba(255,255,255,0.18);
    color: #fff;
    border: none;
    cursor: pointer;
    font-size: 18px;
    display: grid; place-items: center;
    z-index: 2;
    transition: 0.2s;
}
.mi-info-head .mi-i-close:hover { background: rgba(255,255,255,0.30); transform: rotate(90deg); }

.mi-info-body {
    padding: 18px 26px 22px;
    overflow-y: auto;
    flex: 1;
}

.mi-i-section {
    margin-bottom: 16px;
}
.mi-i-section-title {
    font-size: 10.5px;
    font-weight: 800;
    letter-spacing: 0.7px;
    text-transform: uppercase;
    color: #94a3b8;
    margin-bottom: 8px;
    display: flex;
    align-items: center;
    gap: 6px;
}
.mi-i-section-title i { font-size: 13px; }
.mi-i-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
    gap: 8px 14px;
}
.mi-i-row {
    background: #f8fafc;
    border: 1px solid #eef2f7;
    border-radius: 9px;
    padding: 8px 12px;
}
.mi-i-row .lbl {
    font-size: 10px;
    font-weight: 700;
    color: #64748b;
    text-transform: uppercase;
    letter-spacing: 0.4px;
}
.mi-i-row .val {
    font-size: 13px;
    font-weight: 600;
    color: #0e1726;
    word-break: break-word;
    margin-top: 2px;
}
.mi-i-row .val.mono {
    font-family: 'JetBrains Mono', 'Courier New', monospace;
    font-size: 11.5px;
    color: #1d4ed8;
}
.mi-i-row .val.muted { color: #94a3b8; font-weight: 500; }

.mi-i-pill {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    padding: 2px 8px;
    border-radius: 100px;
    font-size: 10px;
    font-weight: 700;
    letter-spacing: 0.3px;
}
.mi-i-pill.ok    { background: #dcfce7; color: #15803d; box-shadow: 0 0 0 1px #86efac inset; }
.mi-i-pill.warn  { background: #fef3c7; color: #92400e; box-shadow: 0 0 0 1px #fde68a inset; }
.mi-i-pill.fail  { background: #fee2e2; color: #b91c1c; box-shadow: 0 0 0 1px #fca5a5 inset; }
.mi-i-pill.slate { background: #f1f5f9; color: #475569; }

.mi-i-loading { text-align:center; padding:34px; color:#64748b; font-size:13px; }
.mi-i-loading i { font-size: 28px; color: #cbd5e1; display:block; margin-bottom:8px; animation: miSpin 0.9s linear infinite; }
@keyframes miSpin { to { transform: rotate(360deg); } }

.mi-info-foot {
    padding: 12px 26px 18px;
    text-align: right;
    border-top: 1px solid #f1f5f9;
    background: #fafbfc;
}
.mi-info-foot .btn-close {
    padding: 9px 22px;
    border: none;
    border-radius: 10px;
    background: #f1f5f9;
    color: #334155;
    font-weight: 700;
    font-size: 13px;
    cursor: pointer;
    transition: 0.2s ease;
}
.mi-info-foot .btn-close:hover { background: #e2e8f0; }

/* Delete action button */
.mi-action-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 34px; height: 34px;
    border-radius: 9px;
    background: #fef2f2;
    color: #dc2626;
    border: 1px solid #fecaca;
    cursor: pointer;
    transition: 0.2s ease;
    font-size: 17px;
}
.mi-action-btn:hover {
    background: linear-gradient(135deg, #ef4444, #dc2626);
    color: #fff;
    border-color: transparent;
    box-shadow: 0 6px 14px rgba(239, 68, 68, 0.30);
    transform: translateY(-1px);
}

/* ============ DELETE MODAL ============ */
.mi-modal-overlay {
    position: fixed;
    inset: 0;
    background: rgba(15, 23, 42, 0.55);
    backdrop-filter: blur(6px);
    display: none;
    align-items: center;
    justify-content: center;
    z-index: 9999;
    animation: miFade 0.2s ease;
}
.mi-modal-overlay.show { display: flex; }
@keyframes miFade { from { opacity: 0 } to { opacity: 1 } }

.mi-modal {
    background: #fff;
    border-radius: 20px;
    width: 100%;
    max-width: 440px;
    overflow: hidden;
    box-shadow: 0 30px 80px rgba(0,0,0,0.30);
    animation: miSlide 0.25s ease;
}
@keyframes miSlide {
    from { opacity: 0; transform: translateY(20px) scale(.98); }
    to   { opacity: 1; transform: translateY(0) scale(1); }
}

.mi-modal-header {
    padding: 28px 28px 6px;
    text-align: center;
    position: relative;
}
.mi-modal-close {
    position: absolute;
    top: 14px; right: 14px;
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
.mi-modal-close:hover { background: #e2e8f0; color: #0f172a; }

.mi-modal-icon {
    width: 64px; height: 64px;
    border-radius: 50%;
    margin: 0 auto 14px;
    background: linear-gradient(135deg, #fee2e2, #fecaca);
    color: #dc2626;
    display: grid; place-items: center;
    font-size: 32px;
    box-shadow: 0 8px 22px rgba(239, 68, 68, 0.18);
}
.mi-modal-title {
    font-size: 19px;
    font-weight: 800;
    color: #0f172a;
    margin: 0 0 6px;
    letter-spacing: -0.3px;
}
.mi-modal-sub {
    font-size: 13px;
    color: #64748b;
    line-height: 1.5;
    margin: 0;
}

.mi-modal-body {
    padding: 18px 28px 8px;
}
.mi-info-card {
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    padding: 12px 14px;
    margin-bottom: 14px;
    font-size: 12.5px;
}
.mi-info-card .mi-row {
    display: flex;
    justify-content: space-between;
    gap: 12px;
    padding: 3px 0;
}
.mi-info-card .mi-row .lbl {
    color: #64748b;
    font-weight: 600;
}
.mi-info-card .mi-row .val {
    color: #0f172a;
    font-weight: 600;
    text-align: right;
    word-break: break-all;
}

.mi-warn-box {
    background: #fffbeb;
    border: 1px solid #fde68a;
    border-radius: 10px;
    padding: 10px 12px;
    color: #92400e;
    font-size: 12px;
    line-height: 1.5;
    display: flex;
    gap: 8px;
    margin-bottom: 14px;
}
.mi-warn-box i { font-size: 17px; flex-shrink: 0; color: #d97706; }

.mi-pw-label {
    font-size: 12px;
    font-weight: 700;
    color: #334155;
    margin-bottom: 6px;
    display: block;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}
.mi-pw-input {
    width: 100%;
    padding: 12px 14px;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    background: #fff;
    font-size: 13.5px;
    transition: 0.2s ease;
}
.mi-pw-input:focus {
    outline: none;
    border-color: #ef4444;
    box-shadow: 0 0 0 4px rgba(239, 68, 68, 0.10);
}

.mi-modal-error {
    color: #dc2626;
    font-size: 12px;
    font-weight: 600;
    margin-top: 8px;
    min-height: 16px;
}

.mi-modal-footer {
    padding: 12px 28px 24px;
    display: flex;
    gap: 10px;
}
.mi-btn {
    flex: 1;
    padding: 11px 16px;
    border-radius: 10px;
    font-size: 13.5px;
    font-weight: 700;
    border: none;
    cursor: pointer;
    transition: 0.2s ease;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
}
.mi-btn-cancel {
    background: #f1f5f9;
    color: #475569;
}
.mi-btn-cancel:hover { background: #e2e8f0; }
.mi-btn-danger {
    background: linear-gradient(135deg, #ef4444, #dc2626);
    color: #fff;
    box-shadow: 0 6px 16px rgba(239, 68, 68, 0.30);
}
.mi-btn-danger:hover { transform: translateY(-1px); box-shadow: 0 8px 20px rgba(239, 68, 68, 0.40); }
.mi-btn-danger:disabled {
    opacity: 0.6;
    cursor: not-allowed;
    transform: none;
}

/* ============ SAVED PG-RESPONSE VIEWER POPUP ============ */
.pgview-overlay {
    position: fixed;
    inset: 0;
    background: rgba(15, 23, 42, 0.55);
    backdrop-filter: blur(6px);
    display: none;
    align-items: center;
    justify-content: center;
    z-index: 10000;
}
.pgview-overlay.show { display: flex; }
.pgview-modal {
    background: #fff;
    border-radius: 18px;
    width: 100%;
    max-width: 480px;
    overflow: hidden;
    box-shadow: 0 30px 80px rgba(0,0,0,0.30);
    animation: miSlide 0.25s ease;
}
.pgview-header {
    padding: 24px 28px 8px;
    text-align: center;
    position: relative;
}
.pgview-close {
    position: absolute;
    top: 14px; right: 14px;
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
.pgview-close:hover { background: #e2e8f0; color: #0f172a; }

.pgview-icon {
    width: 58px; height: 58px;
    border-radius: 50%;
    margin: 0 auto 12px;
    display: grid; place-items: center;
    font-size: 28px;
}
.pgview-icon.ok {
    background: linear-gradient(135deg, #dcfce7, #bbf7d0);
    color: #15803d;
}
.pgview-icon.err {
    background: linear-gradient(135deg, #fee2e2, #fecaca);
    color: #dc2626;
}
.pgview-icon.none {
    background: linear-gradient(135deg, #f1f5f9, #e2e8f0);
    color: #64748b;
}

.pgview-title {
    font-size: 17px;
    font-weight: 800;
    color: #0f172a;
    margin: 0 0 4px;
    letter-spacing: -0.3px;
}
.pgview-sub {
    font-size: 12.5px;
    color: #64748b;
    margin: 0;
}

.pgview-body {
    padding: 12px 28px 6px;
}
.pgview-msgbox {
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    padding: 14px 16px;
    margin-bottom: 12px;
}
.pgview-msgbox-label {
    font-size: 10.5px;
    font-weight: 700;
    color: #64748b;
    text-transform: uppercase;
    letter-spacing: 0.6px;
    margin-bottom: 6px;
}
.pgview-msgbox-text {
    font-size: 13px;
    color: #0f172a;
    line-height: 1.55;
    word-break: break-word;
    font-family: 'JetBrains Mono', 'Courier New', monospace;
    white-space: pre-wrap;
}
.pgview-meta {
    background: #fff;
    border: 1px solid #eef2f7;
    border-radius: 12px;
    padding: 10px 14px;
    font-size: 12px;
}
.pgview-meta .pgv-row {
    display: flex;
    justify-content: space-between;
    gap: 12px;
    padding: 3px 0;
}
.pgview-meta .pgv-row .lbl { color: #64748b; font-weight: 600; }
.pgview-meta .pgv-row .val { color: #0f172a; font-weight: 600; text-align: right; word-break: break-all; }

.pgview-footer {
    padding: 12px 28px 22px;
    display: flex;
    gap: 10px;
    justify-content: center;
}
.pgview-btn {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 9px 18px;
    border-radius: 10px;
    border: none;
    font-weight: 700;
    font-size: 13px;
    cursor: pointer;
    transition: 0.2s ease;
}
.pgview-btn-close {
    background: #f1f5f9;
    color: #334155;
}
.pgview-btn-close:hover { background: #e2e8f0; }
.pgview-btn-copy {
    background: linear-gradient(135deg, #3b82f6, #1d4ed8);
    color: #fff;
    box-shadow: 0 4px 12px rgba(59,130,246,0.30);
}
.pgview-btn-copy:hover { transform: translateY(-1px); box-shadow: 0 6px 16px rgba(59,130,246,0.40); }
.pgview-btn-copy.copied {
    background: linear-gradient(135deg, #16a34a, #15803d);
}

/* ============ PG-PUSH RESULT POPUP ============ */
.pg-result-overlay {
    position: fixed;
    inset: 0;
    background: rgba(15, 23, 42, 0.55);
    backdrop-filter: blur(6px);
    display: none;
    align-items: center;
    justify-content: center;
    z-index: 10000;
}
.pg-result-overlay.show { display: flex; }
.pg-result-modal {
    background: #fff;
    border-radius: 18px;
    width: 100%;
    max-width: 460px;
    overflow: hidden;
    box-shadow: 0 30px 80px rgba(0,0,0,0.30);
    animation: miSlide 0.25s ease;
}
.pg-result-header {
    padding: 26px 28px 8px;
    text-align: center;
    position: relative;
}
.pg-result-close {
    position: absolute;
    top: 14px; right: 14px;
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
.pg-result-close:hover { background: #e2e8f0; color: #0f172a; }
.pg-result-icon {
    width: 66px; height: 66px;
    border-radius: 50%;
    margin: 0 auto 14px;
    display: grid; place-items: center;
    font-size: 34px;
}
.pg-result-icon.ok {
    background: linear-gradient(135deg, #dcfce7, #bbf7d0);
    color: #15803d;
    box-shadow: 0 10px 24px rgba(34, 197, 94, 0.20);
}
.pg-result-icon.err {
    background: linear-gradient(135deg, #fee2e2, #fecaca);
    color: #dc2626;
    box-shadow: 0 10px 24px rgba(239, 68, 68, 0.20);
}
.pg-result-icon.loading {
    background: linear-gradient(135deg, #eef2ff, #c7d2fe);
    color: #4338ca;
}
.pg-result-icon.loading i { animation: pgSpin 0.9s linear infinite; }
@keyframes pgSpin { to { transform: rotate(360deg); } }

.pg-result-title {
    font-size: 18px;
    font-weight: 800;
    color: #0f172a;
    margin: 0 0 4px;
    letter-spacing: -0.3px;
}
.pg-result-sub {
    font-size: 13px;
    color: #64748b;
    line-height: 1.5;
    margin: 0;
    word-break: break-word;
}

.pg-result-body {
    padding: 14px 28px 6px;
}
.pg-result-meta {
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    padding: 12px 14px;
    font-size: 12px;
    margin-bottom: 8px;
}
.pg-result-meta .pg-row {
    display: flex;
    justify-content: space-between;
    gap: 12px;
    padding: 3px 0;
}
.pg-result-meta .pg-row .lbl { color: #64748b; font-weight: 600; }
.pg-result-meta .pg-row .val { color: #0f172a; font-weight: 600; text-align: right; word-break: break-all; }

.pg-result-footer {
    padding: 8px 28px 22px;
    text-align: center;
}
.pg-result-close-btn {
    display: inline-block;
    padding: 10px 26px;
    border-radius: 10px;
    border: none;
    background: #f1f5f9;
    color: #334155;
    font-weight: 700;
    font-size: 13px;
    cursor: pointer;
    transition: 0.2s ease;
}
.pg-result-close-btn:hover { background: #e2e8f0; }

/* Toast */
.mi-toast {
    position: fixed;
    bottom: 24px; right: 24px;
    padding: 12px 18px;
    border-radius: 10px;
    background: #0f172a;
    color: #fff;
    font-size: 13px;
    font-weight: 600;
    box-shadow: 0 12px 30px rgba(0,0,0,0.20);
    z-index: 10000;
    display: none;
    animation: miSlide 0.25s ease;
}
.mi-toast.ok { background: linear-gradient(135deg, #16a34a, #15803d); }
.mi-toast.err { background: linear-gradient(135deg, #ef4444, #dc2626); }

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
                <input type="search" id="searchInput" name="mi_search_q" placeholder="Search by name, email, phone, application ID…" autocomplete="off" autocorrect="off" autocapitalize="off" spellcheck="false" data-form-type="other" data-lpignore="true" data-1p-ignore>
            </div>
            <div class="mi-chips">
                <button class="mi-chip active" data-filter="all">All <span class="mi-chip-count"><?= $stat_total ?></span></button>
                <button class="mi-chip" data-filter="active">Active <span class="mi-chip-count"><?= $stat_active ?></span></button>
                <button class="mi-chip" data-filter="logged_out">Logged Out <span class="mi-chip-count"><?= $stat_loggedout ?></span></button>
                <button class="mi-chip" data-filter="inactive">Inactive <span class="mi-chip-count"><?= $stat_inactive ?></span></button>
            </div>
            <?php if ($canAddMerchant): ?>
            <button type="button" id="addMerchantBtn" class="<?= $canForceLogout ? '' : 'ms-auto' ?>"
                    title="Add a merchant manually (no OTP)"
                    style="display:inline-flex;align-items:center;gap:7px;padding:9px 16px;border-radius:10px;border:none;background:linear-gradient(135deg,#4f46e5,#4338ca);color:#fff;font-size:13px;font-weight:700;cursor:pointer;box-shadow:0 4px 12px -3px rgba(79,70,229,.5);<?= $canForceLogout ? 'margin-left:auto' : '' ?>">
                <i class='bx bx-user-plus' style="font-size:16px"></i> Add Merchant
            </button>
            <?php endif; ?>
            <?php if ($canForceLogout): ?>
            <button type="button" id="forceLogoutAllBtn" class="mi-flogout-all-btn <?= $canAddMerchant ? '' : 'ms-auto' ?>" title="Force-logout every merchant in one go">
                <i class='bx bx-power-off'></i> Force Logout All
            </button>
            <?php endif; ?>
        </div>

        <?php if ($canAddMerchant): ?>
        <!-- ─── Add Merchant SIDE PANEL ─── -->
        <div id="amOverlay" style="display:none;position:fixed;inset:0;z-index:100000;background:rgba(15,23,42,.5);-webkit-backdrop-filter:blur(3px);backdrop-filter:blur(3px);opacity:0;transition:opacity .25s ease;"></div>
        <aside id="amPanel" style="position:fixed;top:0;right:0;height:100%;width:min(440px,100%);z-index:100001;background:#fff;box-shadow:-18px 0 50px -12px rgba(15,23,42,.3);transform:translateX(100%);transition:transform .3s cubic-bezier(.2,.9,.3,1);display:flex;flex-direction:column;">
            <div style="display:flex;align-items:center;gap:12px;padding:20px 22px;border-bottom:1px solid #eef2f7;">
                <span style="width:38px;height:38px;border-radius:11px;background:#eef2ff;color:#4f46e5;display:grid;place-items:center;font-size:20px;flex-shrink:0;"><i class='bx bx-user-plus'></i></span>
                <div style="flex:1;min-width:0;">
                    <div style="font-size:16px;font-weight:800;color:#0f172a;letter-spacing:-.2px;">Add Merchant</div>
                    <div style="font-size:11.5px;color:#94a3b8;">No-OTP · manual create</div>
                </div>
                <button type="button" id="amClose" style="border:none;background:#f1f5f9;color:#64748b;width:34px;height:34px;border-radius:10px;font-size:22px;line-height:1;cursor:pointer;transition:all .15s ease;">&times;</button>
            </div>

            <div style="flex:1;overflow-y:auto;padding:20px 22px;">
                <div style="font-size:12px;color:#64748b;line-height:1.55;background:#f8fafc;border:1px solid #eef2f7;border-radius:10px;padding:11px 13px;margin-bottom:18px;">
                    <i class='bx bx-info-circle' style="color:#4f46e5;"></i> Creates the merchant login directly — they sign in with this email &amp; password and complete onboarding. <b>Not</b> pushed to PG until you push it manually.
                </div>

                <div class="am-field">
                    <label>Full Name</label>
                    <input type="text" id="amName" placeholder="John Smith" autocomplete="off" maxlength="40">
                    <div class="am-err" id="amNameErr"></div>
                </div>
                <div class="am-field">
                    <label>Email Address</label>
                    <input type="email" id="amEmail" placeholder="name@example.com" autocomplete="off">
                    <div class="am-err" id="amEmailErr"></div>
                </div>
                <div class="am-field">
                    <label>Phone Number</label>
                    <input type="text" id="amPhone" placeholder="9876543210" inputmode="numeric" autocomplete="off" maxlength="10">
                    <div class="am-err" id="amPhoneErr"></div>
                </div>
                <div class="am-field">
                    <label>Reason to Onboard</label>
                    <textarea id="amReason" rows="2" placeholder="Why is this merchant being added manually?" maxlength="1000" style="width:100%;padding:11px 13px;border:1.5px solid #e2e8f0;border-radius:11px;font-size:13.5px;outline:none;resize:vertical;font-family:inherit;"></textarea>
                    <div class="am-err" id="amReasonErr"></div>
                </div>
                <div class="am-field">
                    <label>Password</label>
                    <input type="text" id="amPass" placeholder="Create a strong password" autocomplete="new-password" style="font-family:ui-monospace,monospace;">
                    <ul id="amRules" style="list-style:none;padding:0;margin:10px 0 0;display:flex;flex-direction:column;gap:5px;">
                        <li data-rule="len"><i class='bx bx-circle'></i> 12 or more characters</li>
                        <li data-rule="upper"><i class='bx bx-circle'></i> At least one uppercase letter</li>
                        <li data-rule="num"><i class='bx bx-circle'></i> At least one number</li>
                        <li data-rule="sym"><i class='bx bx-circle'></i> At least one special character</li>
                        <li data-rule="safe"><i class='bx bx-circle'></i> Not common / not your name or email</li>
                    </ul>
                    <div class="am-err" id="amPassErr"></div>
                </div>

                <div id="amMsg" style="display:none;font-size:12.5px;font-weight:600;padding:10px 12px;border-radius:10px;margin-top:6px;"></div>
            </div>

            <div style="padding:16px 22px;border-top:1px solid #eef2f7;">
                <button type="button" id="amSubmit" disabled
                        style="width:100%;padding:13px;border:none;border-radius:11px;background:linear-gradient(135deg,#4f46e5,#4338ca);color:#fff;font-size:14px;font-weight:700;cursor:pointer;transition:opacity .15s ease;">
                    Create Merchant
                </button>
            </div>
        </aside>

        <style>
            .am-field { margin-bottom: 16px; }
            .am-field > label { display:block; font-size:11.5px; font-weight:700; color:#475569; margin-bottom:6px; }
            .am-field input { width:100%; padding:11px 13px; border:1.5px solid #e2e8f0; border-radius:11px; font-size:13.5px; outline:none; transition:border-color .15s ease, box-shadow .15s ease; }
            .am-field input:focus { border-color:#4f46e5; box-shadow:0 0 0 4px rgba(79,70,229,.1); }
            .am-field input.ok { border-color:#86efac; }
            .am-field input.bad { border-color:#fca5a5; }
            .am-err { font-size:11.5px; color:#dc2626; margin-top:5px; min-height:0; display:none; }
            .am-err.show { display:block; }
            #amRules li { font-size:11.5px; color:#94a3b8; display:flex; align-items:center; gap:7px; transition:color .15s ease; }
            #amRules li i { font-size:13px; }
            #amRules li.ok { color:#16a34a; }
            #amRules li.ok i { }
            #amSubmit:disabled { opacity:.5; cursor:not-allowed; }
        </style>

        <script>
        (function () {
            var ov = document.getElementById('amOverlay'),
                panel = document.getElementById('amPanel'),
                openB = document.getElementById('addMerchantBtn'),
                closeB = document.getElementById('amClose'),
                sub = document.getElementById('amSubmit'),
                msg = document.getElementById('amMsg'),
                elName = document.getElementById('amName'),
                elEmail = document.getElementById('amEmail'),
                elPhone = document.getElementById('amPhone'),
                elPass = document.getElementById('amPass'),
                elReason = document.getElementById('amReason'),
                rules = document.getElementById('amRules');

            function setMsg(t, ok) { msg.style.display = 'block'; msg.innerHTML = t; msg.style.cssText = 'display:block;font-size:12.5px;font-weight:600;padding:10px 12px;border-radius:10px;margin-top:6px;' + (ok ? 'background:#dcfce7;color:#166534' : 'background:#fee2e2;color:#991b1b'); }
            function fieldErr(input, errEl, m) {
                if (m) { input.classList.add('bad'); input.classList.remove('ok'); errEl.textContent = m; errEl.classList.add('show'); }
                else { input.classList.remove('bad'); if (input.value.trim() !== '') input.classList.add('ok'); errEl.classList.remove('show'); }
                return !m;
            }
            function open() { ov.style.display = 'block'; panel.style.display = 'flex'; requestAnimationFrame(function () { ov.style.opacity = '1'; panel.style.transform = 'translateX(0)'; }); setTimeout(function () { elName.focus(); }, 200); }
            function hidePanel() { ov.style.opacity = '0'; panel.style.transform = 'translateX(100%)'; setTimeout(function () { ov.style.display = 'none'; }, 300); }
            function close() {
                var had = elName.value || elEmail.value || elPhone.value || elReason.value || elPass.value;
                hidePanel();
                resetForm();
                if (had) amToast('Form cleared', '#64748b', 'bx-eraser');
            }
            if (openB) openB.onclick = open;
            if (closeB) closeB.onclick = close;
            ov.addEventListener('click', close);
            document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && panel.style.transform === 'translateX(0px)') close(); });

            var COMMON = ['password','passw0rd','pass1234','p@ssword','p@ssw0rd','qwerty','qwerty123','asdfgh','zxcvbn','12345678','123456789','1234567890','11111111','00000000','abcdefgh','letmein','iloveyou','welcome','welcome123','admin','admin123','administrator','root','merchant','imoneypg','imoneypay','test1234','demo1234','user1234','changeme','default','secret123'];
            function isCommon(p) { p = (p || '').toLowerCase(); for (var i = 0; i < COMMON.length; i++) { if (p === COMMON[i] || (COMMON[i].length >= 6 && p.indexOf(COMMON[i]) !== -1)) return true; } return false; }

            function vName() {
                var v = elName.value.replace(/[^a-zA-Z ]/g, '').replace(/\s{2,}/g, ' '); elName.value = v; v = v.trim();
                if (v === '') return fieldErr(elName, document.getElementById('amNameErr'), 'Name is required.');
                if (v.length < 3) return fieldErr(elName, document.getElementById('amNameErr'), 'At least 3 characters.');
                return fieldErr(elName, document.getElementById('amNameErr'), '');
            }
            function vEmail() {
                var v = elEmail.value.trim();
                if (v === '') return fieldErr(elEmail, document.getElementById('amEmailErr'), 'Email is required.');
                if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v)) return fieldErr(elEmail, document.getElementById('amEmailErr'), 'Enter a valid email address.');
                return fieldErr(elEmail, document.getElementById('amEmailErr'), '');
            }
            function vPhone() {
                elPhone.value = elPhone.value.replace(/\D/g, '').substring(0, 10);
                var v = elPhone.value;
                if (v === '') return fieldErr(elPhone, document.getElementById('amPhoneErr'), 'Phone is required.');
                if (!/^[6-9]\d{9}$/.test(v)) return fieldErr(elPhone, document.getElementById('amPhoneErr'), 'Valid 10-digit mobile (starts 6–9).');
                return fieldErr(elPhone, document.getElementById('amPhoneErr'), '');
            }
            function vPass() {
                var p = elPass.value, name = elName.value.trim().toLowerCase(), em = elEmail.value.split('@')[0].toLowerCase();
                var r = { len: p.length >= 12, upper: /[A-Z]/.test(p), num: /[0-9]/.test(p), sym: /[!@#$%^&*(),.?":{}|<>]/.test(p) };
                var safe = p !== '' && !isCommon(p) && (!name || p.toLowerCase().indexOf(name) === -1) && (!em || p.toLowerCase().indexOf(em) === -1);
                r.safe = safe;
                ['len','upper','num','sym','safe'].forEach(function (k) {
                    var li = rules.querySelector('[data-rule="' + k + '"]'); if (!li) return;
                    var ic = li.querySelector('i');
                    if (r[k]) { li.classList.add('ok'); ic.className = 'bx bx-check-circle'; }
                    else { li.classList.remove('ok'); ic.className = 'bx bx-circle'; }
                });
                var allOk = r.len && r.upper && r.num && r.sym && r.safe;
                var errEl = document.getElementById('amPassErr');
                if (p === '') { fieldErr(elPass, errEl, ''); errEl.classList.remove('show'); return false; }
                if (allOk) { fieldErr(elPass, errEl, ''); } else { elPass.classList.add('bad'); elPass.classList.remove('ok'); }
                return allOk;
            }
            function vReason() {
                var v = (elReason.value || '').trim();
                var e = document.getElementById('amReasonErr');
                if (v.length < 3) { elReason.classList.add('bad'); elReason.classList.remove('ok'); e.textContent = 'Add a reason to onboard.'; e.classList.add('show'); return false; }
                elReason.classList.remove('bad'); elReason.classList.add('ok'); e.classList.remove('show'); return true;
            }
            function refresh() {
                var ok = vName() & vEmail() & vPhone() & vReason() & vPass();
                sub.disabled = !ok;
                return !!ok;
            }
            elName.addEventListener('input', refresh);
            elEmail.addEventListener('input', refresh);
            elPhone.addEventListener('input', refresh);
            elReason.addEventListener('input', refresh);
            elPass.addEventListener('input', refresh);

            function amToast(t, accent, icon) {
                accent = accent || '#059669'; icon = icon || 'bx-check-shield';
                var el = document.createElement('div');
                el.style.cssText = 'position:fixed;top:18px;left:50%;transform:translateX(-50%) translateY(-20px);z-index:1000002;background:#fff;color:#0f172a;padding:13px 18px;border-radius:13px;font-size:13px;font-weight:700;display:flex;align-items:center;gap:9px;box-shadow:0 16px 40px -12px rgba(15,23,42,.35);border:1px solid #e2e8f0;border-left:4px solid ' + accent + ';opacity:0;transition:all .3s cubic-bezier(.2,.9,.3,1);';
                el.innerHTML = '<i class="bx ' + icon + '" style="font-size:19px;color:' + accent + '"></i><span>' + t + '</span>';
                document.body.appendChild(el);
                requestAnimationFrame(function () { el.style.opacity = '1'; el.style.transform = 'translateX(-50%) translateY(0)'; });
                setTimeout(function () { el.style.opacity = '0'; el.style.transform = 'translateX(-50%) translateY(-20px)'; setTimeout(function () { el.remove(); }, 320); }, 3200);
            }
            function resetForm() {
                [elName, elEmail, elPhone, elReason, elPass].forEach(function (i) { i.value = ''; i.classList.remove('ok', 'bad'); });
                ['amNameErr', 'amEmailErr', 'amPhoneErr', 'amReasonErr', 'amPassErr'].forEach(function (id) { var e = document.getElementById(id); if (e) e.classList.remove('show'); });
                rules.querySelectorAll('li').forEach(function (li) { li.classList.remove('ok'); var ic = li.querySelector('i'); if (ic) ic.className = 'bx bx-circle'; });
                msg.style.display = 'none'; sub.disabled = true;
            }

            sub.onclick = function () {
                if (!refresh()) { setMsg('Please fix the highlighted fields.', false); return; }
                sub.disabled = true; sub.textContent = 'Creating…';
                var fd = new FormData();
                fd.append('name', elName.value.trim()); fd.append('email', elEmail.value.trim());
                fd.append('phone', elPhone.value.trim()); fd.append('password', elPass.value);
                fd.append('reason', elReason.value.trim());
                fetch('ajax_admin/add_merchant.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                    .then(function (r) { return r.json(); })
                    .then(function (d) {
                        sub.textContent = 'Create Merchant';
                        if (d.status === 'success') {
                            amToast('Merchant added successfully ✓');
                            resetForm();                 /* blank the fields … */
                            hidePanel();                 /* … and close the panel … */
                            /* … then refresh so the new merchant shows in the list */
                            setTimeout(function () { location.reload(); }, 1000);
                        } else {
                            sub.disabled = false;
                            setMsg(d.message || 'Failed to create merchant.', false);
                            /* highlight the relevant field for "already exists" */
                            var lm = (d.message || '').toLowerCase();
                            if (lm.indexOf('email') !== -1) { elEmail.classList.add('bad'); elEmail.classList.remove('ok'); }
                            if (lm.indexOf('phone') !== -1) { elPhone.classList.add('bad'); elPhone.classList.remove('ok'); }
                        }
                    })
                    .catch(function () { sub.disabled = false; sub.textContent = 'Create Merchant'; setMsg('Network error.', false); });
            };
        })();
        </script>
        <?php endif; ?>

        <!-- TABLE -->
        <div class="table-responsive">
            <table class="mi-table">
                <thead>
                    <tr>
                        <th>Merchant</th>
                        <th>Created By</th>
                        <th>Application</th>
                        <th>Contact</th>
                        <th>PG Create</th>
                        <th>Pushed By</th>
                        <th>Device</th>
                        <th>Location</th>
                        <th>IP Address</th>
                        <th>Status</th>
                        <th>Last Activity</th>
                        <th style="text-align:center;">Action</th>
                    </tr>
                </thead>

                <tbody id="userlist">
                <?php if (count($rows) === 0): ?>
                    <tr>
                        <td colspan="12" class="mi-empty">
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
                    $isBlocked = strtolower(trim((string)($row['merchant_blocked'] ?? 'no'))) === 'yes';
                ?>
                    <tr data-status="<?= $status ?>"
                        class="<?= $isBlocked ? 'is-blocked' : '' ?>"
                        data-search="<?= strtolower($name . ' ' . ($row['email'] ?? '') . ' ' . ($row['phone'] ?? '') . ' ' . ($row['application_id'] ?? '')) ?>">
                        <td>
                            <div class="mi-name-cell">
                                <div class="mi-avatar"><?= htmlspecialchars($initial) ?></div>
                                <div>
                                    <div class="mi-name-text">
                                        <?= $name ?>
                                        <?php if ($isBlocked):
                                            $__blockBy = (string)($row['blocked_by_admin'] ?? '');
                                            $__isAuto  = (stripos($__blockBy, 'SYSTEM_AUTO') !== false);
                                            $__blockReason = (string)($row['block_reason'] ?? '');
                                            $__tip = $__blockReason . ($row['blocked_at'] ? ' · ' . $row['blocked_at'] : '');
                                        ?>
                                            <span class="mi-blocked-label" title="<?= htmlspecialchars($__tip, ENT_QUOTES) ?>">
                                                <i class='bx <?= $__isAuto ? 'bx-shield-x' : 'bx-block' ?>'></i>
                                                <?= $__isAuto ? 'AUTO-BLOCKED' : 'BLOCKED' ?>
                                            </span>
                                        <?php endif; ?>

                                        <?php
                                            /* ── Channel badge ──
                                               Parent channel name: use chc_clean_name() so any
                                               accidentally double-encrypted stored value gets
                                               rejected and the badge falls back to '#id'. */
                                            $__isCh   = (int)($row['is_channel'] ?? 0) === 1;
                                            $__chCode = (string)($row['channel_code'] ?? '');
                                            $__chSt   = strtolower((string)($row['channel_status'] ?? ''));
                                            $__parId  = (int)($row['parent_channel_id'] ?? 0);
                                            $__parName= chc_clean_name(chc_safe_decrypt((string)($row['parent_channel_name'] ?? '')));
                                            $__parCode= (string)($row['parent_channel_code'] ?? '');
                                        ?>
                                        <?php if ($__isCh): ?>
                                            <span style="display:inline-flex;align-items:center;gap:4px;margin-left:6px;background:#fef3c7;color:#92400e;border:1px solid #fcd34d;padding:1px 8px;border-radius:99px;font-size:9.5px;font-weight:800;letter-spacing:.5px;text-transform:uppercase"
                                                  title="Channel code: <?= htmlspecialchars($__chCode, ENT_QUOTES) ?>">
                                                <i class='bx bx-broadcast' style="font-size:11px"></i> CHANNEL<?php if ($__chSt === 'suspended'): ?> · SUSP<?php endif; ?>
                                            </span>
                                        <?php elseif ($__parId > 0): ?>
                                            <span style="display:inline-flex;align-items:center;gap:4px;margin-left:6px;background:#dbeafe;color:#1d4ed8;border:1px solid #93c5fd;padding:1px 8px;border-radius:99px;font-size:9.5px;font-weight:800;letter-spacing:.5px;text-transform:uppercase"
                                                  title="Sub-merchant under <?= htmlspecialchars($__parName ?: ('Channel #' . $__parId), ENT_QUOTES) ?> (<?= htmlspecialchars($__parCode, ENT_QUOTES) ?>)">
                                                <i class='bx bx-link' style="font-size:11px"></i> SUB
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    <?php if ($__isCh && $__chCode): ?>
                                        <div class="mi-sec" style="font-family:'JetBrains Mono',monospace;font-size:10.5px;color:#7c2d12;font-weight:700;margin-top:2px;display:flex;align-items:center;gap:6px">
                                            <?= htmlspecialchars($__chCode) ?>
                                            <a href="javascript:;" class="js-ch-invite-copy"
                                               data-code="<?= htmlspecialchars($__chCode, ENT_QUOTES) ?>"
                                               title="Copy registration invite link"
                                               style="display:inline-flex;align-items:center;justify-content:center;width:20px;height:20px;border-radius:6px;background:#fef3c7;border:1px solid #fcd34d;color:#92400e;font-size:12px;text-decoration:none;transition:all .15s ease">
                                                <i class='bx bx-link'></i>
                                            </a>
                                        </div>
                                    <?php elseif ($__parId > 0): ?>
                                        <div style="max-width:210px;margin-top:2px">
                                            <div title="under <?= htmlspecialchars($__parName ?: ('Channel #' . $__parId), ENT_QUOTES) ?>" style="font-size:10px;color:#64748b;line-height:1.3;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">
                                                under <b style="color:#334155"><?= htmlspecialchars($__parName ?: ('Channel #' . $__parId)) ?></b>
                                            </div>
                                            <?php if ($__parCode !== ''): ?>
                                                <div style="margin-top:1px;font-family:'JetBrains Mono',monospace;font-size:9.5px;color:#1d4ed8;font-weight:700;white-space:nowrap;overflow:hidden;text-overflow:ellipsis"><?= htmlspecialchars($__parCode) ?></div>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                    <div class="mi-stack">
                                        <span class="mi-sec">ID: <?= htmlspecialchars($row['merchant_id'] ?? '') ?></span>
                                        <?php if ($isBlocked && !empty($__blockReason)): ?>
                                            <div style="margin-top:4px;font-size:10.5px;color:#b91c1c;background:#fef2f2;border:1px solid #fecaca;border-radius:6px;padding:4px 7px;max-width:280px;line-height:1.4;">
                                                <b style="font-size:9.5px;text-transform:uppercase;letter-spacing:0.4px;color:#7f1d1d;">Reason</b>
                                                <div><?= htmlspecialchars($__blockReason) ?></div>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </td>
                        <td>
                            <?php
                                $__cbName  = trim((string)($row['created_by_name'] ?? ''));
                                $__cbEmail = trim((string)($row['created_by_email'] ?? ''));
                            ?>
                            <?php if ($__cbName !== '' || $__cbEmail !== ''): ?>
                                <div class="mi-stack">
                                    <div class="mi-pri" style="font-weight:700"><?= htmlspecialchars($__cbName ?: '—') ?></div>
                                    <?php if ($__cbEmail !== ''): ?><div class="mi-sec"><?= htmlspecialchars($__cbEmail) ?></div><?php endif; ?>
                                </div>
                            <?php else: ?>
                                <span style="display:inline-flex;align-items:center;gap:4px;background:#f1f5f9;color:#64748b;border:1px solid #e2e8f0;padding:2px 9px;border-radius:99px;font-size:10px;font-weight:800;letter-spacing:.4px;text-transform:uppercase">
                                    <i class='bx bx-user' style="font-size:11px"></i> Self
                                </span>
                            <?php endif; ?>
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
                                $pgStatusRaw  = strtolower(trim((string)($row['merchant_create_pg'] ?? '')));
                                $pgMsg        = (string)($row['merchant_create_pg_msg'] ?? '');
                                $pgAt         = $row['merchant_create_pg_at'] ?? null;
                                $pgFullResp   = (string)($row['merchant_create_pg_response'] ?? '');
                                if ($pgStatusRaw === 'success') {
                                    $pgPillCls = 'pg-ok';
                                    $pgPillIcon = 'bx-check-circle';
                                    $pgPillText = 'Created';
                                } elseif ($pgStatusRaw === 'error' || $pgStatusRaw === 'failed') {
                                    $pgPillCls = 'pg-fail';
                                    $pgPillIcon = 'bx-x-circle';
                                    $pgPillText = 'Failed';
                                } else {
                                    $pgPillCls = 'pg-none';
                                    $pgPillIcon = 'bx-minus-circle';
                                    $pgPillText = 'Not Pushed';
                                }
                            ?>
                            <div class="pg-cell-wrap">
                                <span class="pg-cell-row">
                                    <span class="pg-pill <?= $pgPillCls ?>" title="<?= htmlspecialchars($pgMsg, ENT_QUOTES) ?>">
                                        <i class="bx <?= $pgPillIcon ?>"></i><?= $pgPillText ?>
                                    </span>
                                    <?php if ($pgMsg !== '' || $pgAt || $pgFullResp !== ''): ?>
                                        <button type="button"
                                                class="pg-eye-btn js-pg-eye"
                                                title="View saved PG response"
                                                data-status="<?= htmlspecialchars($pgStatusRaw, ENT_QUOTES) ?>"
                                                data-pill="<?= htmlspecialchars($pgPillText, ENT_QUOTES) ?>"
                                                data-msg="<?= htmlspecialchars($pgMsg, ENT_QUOTES) ?>"
                                                data-at="<?= $pgAt ? htmlspecialchars(date('d M Y, h:i A', strtotime($pgAt)), ENT_QUOTES) : '' ?>"
                                                data-response="<?= htmlspecialchars($pgFullResp, ENT_QUOTES) ?>"
                                                data-merchant-id="<?= htmlspecialchars($row['merchant_id'] ?? '', ENT_QUOTES) ?>">
                                            <i class='bx bx-show'></i>
                                        </button>
                                    <?php endif; ?>
                                    <?php if ($canPushMerchant): ?>
                                    <button type="button"
                                            class="mi-push-btn js-push-btn"
                                            data-merchant-id="<?= htmlspecialchars($row['merchant_id'] ?? '', ENT_QUOTES) ?>"
                                            data-name="<?= htmlspecialchars($name, ENT_QUOTES) ?>"
                                            title="Push merchant to PG auth server">
                                        <i class='bx bx-upload'></i> Push
                                    </button>
                                    <?php endif; ?>
                                </span>
                                <?php if ($pgAt): ?>
                                    <span class="pg-pill-sub"><?= date('d M, h:i A', strtotime($pgAt)) ?></span>
                                <?php endif; ?>
                            </div>
                        </td>
                        <td>
                            <?php
                                $__pbName  = trim((string)($row['merchant_create_pg_by_name'] ?? ''));
                                $__pbEmail = trim((string)($row['merchant_create_pg_by'] ?? ''));
                                $__wasPushed = trim((string)($row['merchant_create_pg'] ?? '')) !== '';
                            ?>
                            <?php if ($__pbName !== '' || $__pbEmail !== ''): ?>
                                <div class="mi-stack">
                                    <div class="mi-pri" style="font-weight:700"><?= htmlspecialchars($__pbName ?: '—') ?></div>
                                    <?php if ($__pbEmail !== ''): ?><div class="mi-sec"><?= htmlspecialchars($__pbEmail) ?></div><?php endif; ?>
                                </div>
                            <?php elseif ($__wasPushed): ?>
                                <span style="display:inline-flex;align-items:center;gap:4px;background:#eef2ff;color:#4f46e5;border:1px solid #c7d2fe;padding:2px 9px;border-radius:99px;font-size:10px;font-weight:800;letter-spacing:.4px;text-transform:uppercase">
                                    <i class='bx bx-bot' style="font-size:12px"></i> System Auto
                                </span>
                            <?php else: ?>
                                <span style="color:#cbd5e1">—</span>
                            <?php endif; ?>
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
                        <td style="text-align:center; white-space: nowrap;">
                            <?php
                                /* ── Channel partner buttons ──
                                   - channel_display_name is KMS-encrypted, decrypt before passing
                                   - data-biz-suffix is the YYYY part of the auto-suggested code
                                     (first 4 alphanumeric chars of decrypted businessname).
                                     We need to fetch+decrypt businessname here since the SELECT
                                     above didn't carry it (we have m.username only). */
                                $isChannel      = (int)($row['is_channel'] ?? 0) === 1;
                                $parentChId     = (int)($row['parent_channel_id'] ?? 0);
                                $chCode         = (string)($row['channel_code'] ?? '');
                                $chStatus       = strtolower((string)($row['channel_status'] ?? 'active'));
                                $chDisplayPlain = chc_clean_name(chc_safe_decrypt((string)($row['channel_display_name'] ?? '')));
                                $appIdRow       = (string)($row['application_id'] ?? '');
                                $canMC          = $canMakeChannel
                                                  && $appIdRow !== ''
                                                  && !$isChannel
                                                  && $parentChId === 0;
                                /* Decrypt biz name on-the-fly for the suggested suffix.
                                   Only run for rows where the button will actually render. */
                                $bizSuffix = '';
                                if ($canMC) {
                                    $bizSuffix = chc_pick_biz_suffix($mysqli, $appIdRow);
                                }
                            ?>
                            <?php if ($isChannel): ?>
                                <button type="button"
                                        class="mi-info-btn js-ch-manage"
                                        style="background:#fef3c7;color:#92400e;border:1px solid #fcd34d"
                                        title="Manage channel · <?= htmlspecialchars($chCode, ENT_QUOTES) ?>"
                                        data-app-id="<?= htmlspecialchars($appIdRow, ENT_QUOTES) ?>"
                                        data-merchant-id="<?= (int)($row['merchant_id'] ?? 0) ?>"
                                        data-code="<?= htmlspecialchars($chCode, ENT_QUOTES) ?>"
                                        data-status="<?= htmlspecialchars($chStatus, ENT_QUOTES) ?>"
                                        data-biz="<?= htmlspecialchars($chDisplayPlain ?: $name, ENT_QUOTES) ?>">
                                    <i class='bx bx-broadcast'></i>
                                </button>
                                <?php if (function_exists('is_admin_session') && is_admin_session()):
                                    $cpAllowed = (int)($row['cp_submerchant_allowed'] ?? 0) === 1;
                                ?>
                                <button type="button"
                                        class="mi-info-btn js-cp-allow"
                                        style="<?= $cpAllowed ? 'background:#dcfce7;color:#166534;border:1px solid #86efac' : 'background:#f1f5f9;color:#64748b;border:1px solid #e2e8f0' ?>"
                                        title="<?= $cpAllowed ? 'Sub-merchant panel ALLOWED — click to revoke' : 'Allow this channel partner to use the sub-merchant panel' ?>"
                                        data-mid="<?= htmlspecialchars((string)($row['merchant_id'] ?? ''), ENT_QUOTES) ?>"
                                        data-allowed="<?= $cpAllowed ? '1' : '0' ?>">
                                    <i class='bx <?= $cpAllowed ? 'bx-group' : 'bx-lock-alt' ?>'></i>
                                </button>
                                <?php endif; ?>
                            <?php elseif ($canMC): ?>
                                <button type="button"
                                        class="mi-info-btn js-ch-make"
                                        style="background:#ede9fe;color:#5b21b6;border:1px solid #c4b5fd"
                                        title="Mark this merchant as a channel partner (password required)"
                                        data-app-id="<?= htmlspecialchars($appIdRow, ENT_QUOTES) ?>"
                                        data-merchant-id="<?= (int)($row['merchant_id'] ?? 0) ?>"
                                        data-biz="<?= htmlspecialchars($name, ENT_QUOTES) ?>"
                                        data-biz-suffix="<?= htmlspecialchars($bizSuffix, ENT_QUOTES) ?>">
                                    <i class='bx bx-broadcast'></i>
                                </button>
                            <?php endif; ?>

                            <?php if ($canViewMerchantInfo): ?>
                            <button type="button"
                                    class="mi-info-btn js-info-btn"
                                    title="View merchant info"
                                    data-merchant-id="<?= htmlspecialchars($row['merchant_id'] ?? '', ENT_QUOTES) ?>"
                                    data-name="<?= htmlspecialchars($name, ENT_QUOTES) ?>">
                                <i class="bx bx-show"></i>
                            </button>
                            <button type="button"
                                    class="mi-info-btn js-sesslog-btn"
                                    title="View login / logout history"
                                    data-merchant-id="<?= htmlspecialchars($row['merchant_id'] ?? '', ENT_QUOTES) ?>"
                                    data-name="<?= htmlspecialchars($name, ENT_QUOTES) ?>">
                                <i class="bx bx-history"></i>
                            </button>
                            <?php endif; ?>
                            <?php if ($canForceLogout): ?>
                            <button type="button"
                                    class="mi-flogout-btn js-flogout-btn"
                                    title="Force-logout this merchant (terminates all their active sessions)"
                                    data-merchant-id="<?= htmlspecialchars($row['merchant_id'] ?? '', ENT_QUOTES) ?>"
                                    data-name="<?= htmlspecialchars($name, ENT_QUOTES) ?>">
                                <i class="bx bx-power-off"></i>
                            </button>
                            <?php endif; ?>
                            <?php if ($canBlockMerchant): ?>
                            <button type="button"
                                    class="mi-block-btn js-block-btn <?= $isBlocked ? 'is-blocked' : '' ?>"
                                    title="<?= $isBlocked ? 'Unblock merchant' : 'Block merchant' ?>"
                                    data-merchant-id="<?= htmlspecialchars($row['merchant_id'] ?? '', ENT_QUOTES) ?>"
                                    data-name="<?= htmlspecialchars($name, ENT_QUOTES) ?>"
                                    data-blocked="<?= $isBlocked ? '1' : '0' ?>">
                                <i class="bx <?= $isBlocked ? 'bx-lock-open-alt' : 'bx-block' ?>"></i>
                            </button>
                            <?php endif; ?>
                            <?php if ($canDeleteMerchant && $isChannel): ?>
                            <button type="button"
                                    class="mi-action-btn"
                                    title="Channel partners cannot be deleted — suspend the channel instead"
                                    style="background:#f1f5f9;color:#94a3b8;cursor:not-allowed" disabled>
                                <i class="bx bx-shield"></i>
                            </button>
                            <?php elseif ($canDeleteMerchant): ?>
                            <button type="button"
                                    class="mi-action-btn js-del-btn"
                                    title="Delete merchant"
                                    data-merchant-id="<?= htmlspecialchars($row['merchant_id'] ?? '', ENT_QUOTES) ?>"
                                    data-name="<?= htmlspecialchars($name, ENT_QUOTES) ?>"
                                    data-email="<?= htmlspecialchars($row['email'] ?? '', ENT_QUOTES) ?>"
                                    data-app="<?= htmlspecialchars($row['application_id'] ?? '', ENT_QUOTES) ?>">
                                <i class="bx bx-trash"></i>
                            </button>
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

<!-- ============ DELETE CONFIRMATION MODAL ============ -->
<div class="mi-modal-overlay" id="delMerchantOverlay">
    <div class="mi-modal" role="dialog" aria-modal="true">
        <div class="mi-modal-header">
            <button type="button" class="mi-modal-close" id="delMerchantClose" aria-label="Close">
                <i class='bx bx-x'></i>
            </button>
            <div class="mi-modal-icon"><i class='bx bx-trash'></i></div>
            <h3 class="mi-modal-title">Delete Merchant?</h3>
            <p class="mi-modal-sub">This action cannot be undone.<br>The merchant's account &amp; sessions will be removed.</p>
        </div>

        <div class="mi-modal-body">
            <div class="mi-info-card" id="delMerchantInfo">
                <!-- info filled by JS -->
            </div>

            <div class="mi-warn-box">
                <i class='bx bx-info-circle'></i>
                <span>The application will be marked as <b>Rejected</b> and moved to the Rejected Applications tab. Original application data is preserved for audit.</span>
            </div>

            <label class="mi-pw-label" for="delMerchantPw">Confirm with admin password</label>
            <input type="password"
                   id="delMerchantPw"
                   class="mi-pw-input"
                   autocomplete="off"
                   placeholder="Enter your password">
            <div class="mi-modal-error" id="delMerchantError"></div>
        </div>

        <div class="mi-modal-footer">
            <button type="button" class="mi-btn mi-btn-cancel" id="delMerchantCancel">Cancel</button>
            <button type="button" class="mi-btn mi-btn-danger" id="delMerchantConfirm">
                <i class='bx bx-trash'></i> Delete
            </button>
        </div>
    </div>
</div>

<!-- ============ SAVED PG-RESPONSE VIEWER POPUP ============ -->
<div class="pgview-overlay" id="pgViewOverlay">
    <div class="pgview-modal" role="dialog" aria-modal="true">
        <div class="pgview-header">
            <button type="button" class="pgview-close" id="pgViewClose" aria-label="Close">
                <i class='bx bx-x'></i>
            </button>
            <div class="pgview-icon" id="pgViewIcon"><i class='bx bx-info-circle'></i></div>
            <h3 class="pgview-title" id="pgViewTitle">Saved PG Response</h3>
            <p class="pgview-sub" id="pgViewSub">This is the response stored in the database.</p>
        </div>
        <div class="pgview-body">
            <div class="pgview-msgbox">
                <div class="pgview-msgbox-label">Response Message</div>
                <div class="pgview-msgbox-text" id="pgViewMsg">—</div>
            </div>
            <div class="pgview-meta" id="pgViewMeta"></div>
        </div>
        <div class="pgview-footer">
            <button type="button" class="pgview-btn pgview-btn-copy" id="pgViewCopy">
                <i class='bx bx-copy'></i> Copy
            </button>
            <button type="button" class="pgview-btn pgview-btn-close" id="pgViewDone">Close</button>
        </div>
    </div>
</div>

<!-- ============ BLOCK / UNBLOCK MODAL ============ -->
<div class="mi-modal-overlay" id="blockMerchantOverlay">
    <div class="mi-modal" role="dialog" aria-modal="true">
        <div class="mi-modal-header">
            <button type="button" class="mi-modal-close" id="blockMerchantClose" aria-label="Close">
                <i class='bx bx-x'></i>
            </button>
            <div class="mi-modal-icon" id="blockMerchantIcon" style="background:linear-gradient(135deg, #fef3c7, #fde68a); color:#b45309;">
                <i class='bx bx-block'></i>
            </div>
            <h3 class="mi-modal-title" id="blockMerchantTitle">Block Merchant?</h3>
            <p class="mi-modal-sub" id="blockMerchantSub">They will not be able to continue onboarding or access the application page until unblocked.</p>
        </div>

        <div class="mi-modal-body">
            <div class="mi-info-card" id="blockMerchantInfo"></div>

            <div id="blockReasonWrap">
                <label class="mi-pw-label" for="blockReason">Reason (optional)</label>
                <textarea id="blockReason" class="mi-reason-input" placeholder="e.g. Suspicious activity, KYC mismatch…"></textarea>
            </div>

            <label class="mi-pw-label" for="blockMerchantPw" style="margin-top:12px;">Confirm with admin password</label>
            <input type="password" id="blockMerchantPw" class="mi-pw-input" autocomplete="off" placeholder="Enter your password">
            <div class="mi-modal-error" id="blockMerchantError"></div>
        </div>

        <div class="mi-modal-footer">
            <button type="button" class="mi-btn mi-btn-cancel" id="blockMerchantCancel">Cancel</button>
            <button type="button" class="mi-btn" id="blockMerchantConfirm"
                    style="background:linear-gradient(135deg, #f59e0b, #d97706); color:#fff; box-shadow:0 6px 16px rgba(245,158,11,0.30);">
                <i class='bx bx-block'></i> <span id="blockMerchantConfirmLabel">Block</span>
            </button>
        </div>
    </div>
</div>

<!-- ============ FORCE-LOGOUT-ALL MODAL ============ -->
<div class="mi-modal-overlay" id="flogoutAllOverlay">
    <div class="mi-modal" role="dialog" aria-modal="true">
        <div class="mi-modal-header">
            <button type="button" class="mi-modal-close" id="flogoutAllClose" aria-label="Close">
                <i class='bx bx-x'></i>
            </button>
            <div class="mi-modal-icon" style="background:linear-gradient(135deg, #f1f5f9, #cbd5e1); color:#334155;">
                <i class='bx bx-power-off'></i>
            </div>
            <h3 class="mi-modal-title">Force Logout All Merchants?</h3>
            <p class="mi-modal-sub">Every merchant with an active session will be logged out immediately. They can sign back in (unless blocked).</p>
        </div>

        <div class="mi-modal-body">
            <div class="mi-warn-box">
                <i class='bx bx-info-circle'></i>
                <span>This is a global action. Use it sparingly — usually after a security incident or maintenance window.</span>
            </div>
            <label class="mi-pw-label" for="flogoutAllPw">Confirm with admin password</label>
            <input type="password" id="flogoutAllPw" class="mi-pw-input" autocomplete="off" placeholder="Enter your password">
            <div class="mi-modal-error" id="flogoutAllError"></div>
        </div>

        <div class="mi-modal-footer">
            <button type="button" class="mi-btn mi-btn-cancel" id="flogoutAllCancel">Cancel</button>
            <button type="button" class="mi-btn" id="flogoutAllConfirm"
                    style="background:linear-gradient(135deg, #64748b, #334155); color:#fff; box-shadow:0 6px 16px rgba(71,85,105,0.30);">
                <i class='bx bx-power-off'></i> Logout All
            </button>
        </div>
    </div>
</div>

<!-- ============ PUSH-TO-PG RESULT POPUP ============ -->
<div class="pg-result-overlay" id="pgResultOverlay">
    <div class="pg-result-modal" role="dialog" aria-modal="true">
        <div class="pg-result-header">
            <button type="button" class="pg-result-close" id="pgResultClose" aria-label="Close">
                <i class='bx bx-x'></i>
            </button>
            <div class="pg-result-icon loading" id="pgResultIcon"><i class='bx bx-loader-alt'></i></div>
            <h3 class="pg-result-title" id="pgResultTitle">Pushing to PG…</h3>
            <p class="pg-result-sub" id="pgResultSub">Encrypting payload and contacting auth server.</p>
        </div>
        <div class="pg-result-body">
            <div class="pg-result-meta" id="pgResultMeta" style="display:none;"></div>
        </div>
        <div class="pg-result-footer">
            <button type="button" class="pg-result-close-btn" id="pgResultDone" style="display:none;">Close</button>
        </div>
    </div>
</div>

<!-- ============ MERCHANT INFO POPUP ============ -->
<div class="mi-info-overlay" id="miInfoOverlay">
    <div class="mi-info-modal" role="dialog" aria-modal="true">
        <div class="mi-info-head">
            <button type="button" class="mi-i-close" id="miInfoClose" aria-label="Close">
                <i class='bx bx-x'></i>
            </button>
            <div class="mi-i-avatar" id="miInfoAvatar">?</div>
            <h3 id="miInfoTitle">Merchant Details</h3>
            <div class="sub" id="miInfoSub">Loading…</div>
        </div>
        <div class="mi-info-body" id="miInfoBody">
            <div class="mi-i-loading"><i class='bx bx-loader-alt'></i>Loading merchant info…</div>
        </div>
        <div class="mi-info-foot">
            <button type="button" class="btn-close" id="miInfoDone">Close</button>
        </div>
    </div>
</div>

<!-- ============ LOGIN / LOGOUT HISTORY SIDE PANEL ============ -->
<div id="sessLogOv" style="position:fixed;inset:0;background:rgba(15,23,42,.45);backdrop-filter:blur(2px);display:none;z-index:6000;">
  <aside id="sessLogPanel" style="position:absolute;top:0;right:0;height:100%;width:440px;max-width:92vw;background:#fff;box-shadow:-18px 0 50px rgba(0,0,0,.22);display:flex;flex-direction:column;transform:translateX(100%);transition:transform .28s cubic-bezier(.4,0,.2,1);">
    <div style="padding:18px 20px;border-bottom:1px solid #eef2f7;display:flex;align-items:flex-start;gap:12px;">
      <div style="width:40px;height:40px;border-radius:11px;background:#eef2ff;color:#4f46e5;display:grid;place-items:center;font-size:22px;flex:none;"><i class="bx bx-history"></i></div>
      <div style="flex:1;min-width:0;">
        <div style="font-size:15px;font-weight:700;color:#0f172a;">Login &amp; Logout History</div>
        <div id="slpName" style="font-size:12.5px;color:#64748b;margin-top:2px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">—</div>
      </div>
      <button type="button" id="slpClose" aria-label="Close" style="border:none;background:#f1f5f9;color:#475569;width:32px;height:32px;border-radius:9px;font-size:20px;cursor:pointer;display:grid;place-items:center;flex:none;"><i class="bx bx-x"></i></button>
    </div>
    <div id="slpStats" style="display:flex;gap:10px;padding:14px 20px;border-bottom:1px solid #f1f5f9;"></div>
    <div id="slpBody" style="flex:1;overflow-y:auto;padding:8px 14px 18px;"></div>
  </aside>
</div>
<script>
(function(){
  var ov=document.getElementById('sessLogOv'), panel=document.getElementById('sessLogPanel');
  var nameEl=document.getElementById('slpName'), statsEl=document.getElementById('slpStats'), bodyEl=document.getElementById('slpBody');
  function esc(s){ return String(s==null?'':s).replace(/[&<>"]/g,function(c){return{'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c];}); }
  function fmt(t){ if(!t) return '—'; var d=new Date(String(t).replace(' ','T')); if(isNaN(d)) return esc(t);
    return d.toLocaleString('en-IN',{day:'2-digit',month:'short',year:'numeric',hour:'2-digit',minute:'2-digit'}); }
  function open(){ ov.style.display='block'; requestAnimationFrame(function(){ panel.style.transform='translateX(0)'; }); }
  function close(){ panel.style.transform='translateX(100%)'; setTimeout(function(){ ov.style.display='none'; }, 280); }
  document.getElementById('slpClose').onclick=close;
  ov.addEventListener('click',function(e){ if(e.target===ov) close(); });
  document.addEventListener('keydown',function(e){ if(e.key==='Escape' && ov.style.display==='block') close(); });

  function pill(n,label,color){ return '<div style="flex:1;background:'+color+'1a;border:1px solid '+color+'33;border-radius:11px;padding:10px;text-align:center;">'+
      '<div style="font-size:20px;font-weight:800;color:'+color+';line-height:1;">'+n+'</div>'+
      '<div style="font-size:11px;color:#64748b;margin-top:4px;">'+label+'</div></div>'; }

  function row(r){
    var on = r.status==='active';
    var dot = on ? '#16a34a' : '#94a3b8';
    var badge = on ? '<span style="font-size:10.5px;font-weight:700;color:#16a34a;background:#dcfce7;padding:2px 8px;border-radius:99px;">ACTIVE</span>'
                   : '<span style="font-size:10.5px;font-weight:700;color:#64748b;background:#f1f5f9;padding:2px 8px;border-radius:99px;">LOGGED OUT</span>';
    var meta=[]; if(r.device) meta.push(esc(r.device)); if(r.browser) meta.push(esc(r.browser)); if(r.ip) meta.push(esc(r.ip)); if(r.location) meta.push(esc(r.location));
    return '<div style="display:flex;gap:11px;padding:12px 6px;border-bottom:1px solid #f1f5f9;">'+
        '<div style="width:9px;height:9px;border-radius:50%;background:'+dot+';margin-top:5px;flex:none;'+(on?'box-shadow:0 0 0 3px #16a34a22;':'')+'"></div>'+
        '<div style="flex:1;min-width:0;">'+
          '<div style="display:flex;align-items:center;gap:8px;justify-content:space-between;">'+
            '<span style="font-size:13px;font-weight:600;color:#0f172a;"><i class="bx bx-log-in-circle" style="color:#4f46e5;"></i> '+fmt(r.login_time||r.last_activity)+'</span>'+badge+'</div>'+
          (meta.length?'<div style="font-size:11.5px;color:#94a3b8;margin-top:3px;">'+meta.join(' · ')+'</div>':'')+
          '<div style="font-size:11px;color:#cbd5e1;margin-top:2px;">Last activity: '+fmt(r.last_activity)+'</div>'+
        '</div></div>';
  }

  function load(mid,name){
    nameEl.textContent=name||('Merchant #'+mid);
    statsEl.innerHTML=''; bodyEl.innerHTML='<div style="text-align:center;padding:40px;color:#94a3b8;"><i class="bx bx-loader-alt bx-spin" style="font-size:26px;"></i><div style="margin-top:8px;font-size:13px;">Loading history…</div></div>';
    open();
    var fd=new FormData(); fd.append('merchant_id',mid);
    fetch('ajax_admin/merchant_sessions.php',{method:'POST',body:fd,credentials:'same-origin'})
      .then(function(r){ return r.json(); })
      .then(function(j){
        if(!j||j.status!=='success'){ bodyEl.innerHTML='<div style="text-align:center;padding:40px;color:#ef4444;font-size:13px;">'+esc((j&&j.message)||'Failed to load')+'</div>'; return; }
        var s=j.summary||{total:0,active:0,logged_out:0};
        statsEl.innerHTML=pill(s.total,'Total logins','#4f46e5')+pill(s.active,'Active now','#16a34a')+pill(s.logged_out,'Logged out','#64748b');
        /* data-retention line: how far back the stored session data goes */
        var ret='';
        if(j.oldest){ var dlbl=(j.span_days!=null)?(j.span_days+' day'+(j.span_days===1?'':'s')):''; ret='<div style="padding:10px 20px;border-bottom:1px solid #f1f5f9;font-size:11.5px;color:#64748b;"><i class="bx bx-data"></i> Showing stored session data of last <b>'+esc(dlbl||'—')+'</b> &middot; since '+fmt(j.oldest)+'</div>'; }
        if(!j.rows||!j.rows.length){ bodyEl.innerHTML=ret+'<div style="text-align:center;padding:40px;color:#94a3b8;font-size:13px;">No login activity recorded yet.</div>'; return; }
        bodyEl.innerHTML=ret+j.rows.map(row).join('');
      })
      .catch(function(){ bodyEl.innerHTML='<div style="text-align:center;padding:40px;color:#ef4444;font-size:13px;">Network error</div>'; });
  }

  document.querySelectorAll('.js-sesslog-btn').forEach(function(b){
    b.addEventListener('click',function(){ load(this.getAttribute('data-merchant-id'), this.getAttribute('data-name')); });
  });
})();
</script>

<div class="mi-toast" id="miToast"></div>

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

/* ============ DELETE MERCHANT FLOW ============ */
(function () {
    const overlay  = document.getElementById('delMerchantOverlay');
    const closeBtn = document.getElementById('delMerchantClose');
    const cancelBtn= document.getElementById('delMerchantCancel');
    const confirmBtn = document.getElementById('delMerchantConfirm');
    const infoBox  = document.getElementById('delMerchantInfo');
    const pwInput  = document.getElementById('delMerchantPw');
    const errBox   = document.getElementById('delMerchantError');
    const toast    = document.getElementById('miToast');

    let currentId  = null;
    let currentRow = null;

    function escapeHtml(s) {
        return String(s ?? '').replace(/[&<>"']/g, m => ({
            '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;','\'':'&#39;'
        }[m]));
    }

    function openModal(btn) {
        currentId  = btn.dataset.merchantId || '';
        currentRow = btn.closest('tr');
        const name  = btn.dataset.name  || '—';
        const email = btn.dataset.email || '—';
        const app   = btn.dataset.app   || '—';

        infoBox.innerHTML =
            '<div class="mi-row"><span class="lbl">Merchant ID</span><span class="val">' + escapeHtml(currentId) + '</span></div>' +
            '<div class="mi-row"><span class="lbl">Name</span><span class="val">' + escapeHtml(name) + '</span></div>' +
            '<div class="mi-row"><span class="lbl">Email</span><span class="val">' + escapeHtml(email) + '</span></div>' +
            '<div class="mi-row"><span class="lbl">Application</span><span class="val">' + escapeHtml(app) + '</span></div>';

        pwInput.value = '';
        errBox.textContent = '';
        confirmBtn.disabled = false;
        confirmBtn.innerHTML = "<i class='bx bx-trash'></i> Delete";

        overlay.classList.add('show');
        setTimeout(() => pwInput.focus(), 60);
    }

    function closeModal() {
        overlay.classList.remove('show');
        currentId  = null;
        currentRow = null;
        pwInput.value = '';
        errBox.textContent = '';
    }

    function showToast(msg, type) {
        toast.textContent = msg;
        toast.className = 'mi-toast ' + (type || 'ok');
        toast.style.display = 'block';
        setTimeout(() => { toast.style.display = 'none'; }, 3500);
    }

    document.querySelectorAll('.js-del-btn').forEach(btn => {
        btn.addEventListener('click', () => openModal(btn));
    });

    closeBtn.addEventListener('click', closeModal);
    cancelBtn.addEventListener('click', closeModal);
    overlay.addEventListener('click', (e) => { if (e.target === overlay) closeModal(); });
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && overlay.classList.contains('show')) closeModal();
    });

    pwInput.addEventListener('keydown', (e) => {
        if (e.key === 'Enter') confirmBtn.click();
    });

    confirmBtn.addEventListener('click', async () => {
        const pw = pwInput.value.trim();
        if (!pw) {
            errBox.textContent = 'Please enter your password.';
            pwInput.focus();
            return;
        }
        if (!currentId) {
            errBox.textContent = 'No merchant selected.';
            return;
        }

        confirmBtn.disabled = true;
        confirmBtn.innerHTML = "<i class='bx bx-loader-alt bx-spin'></i> Deleting…";
        errBox.textContent = '';

        try {
            const fd = new FormData();
            fd.append('merchant_id', currentId);
            fd.append('password', pw);

            const res = await fetch('delete_merchant.php', {
                method: 'POST',
                body: fd,
                credentials: 'same-origin'
            });
            const text = await res.text();

console.log(text);

const j = JSON.parse(text);


            if (j.status === 'success') {
                // remove row from table
                if (currentRow && currentRow.parentNode) currentRow.parentNode.removeChild(currentRow);
                showToast(j.message || 'Merchant deleted', 'ok');
                closeModal();
                // reload after a moment so stats refresh
                setTimeout(() => window.location.reload(), 900);
            } else {
                errBox.textContent = j.message || 'Delete failed.';
                confirmBtn.disabled = false;
                confirmBtn.innerHTML = "<i class='bx bx-trash'></i> Delete";
            }
        } catch (err) {
            errBox.textContent = console.log(err);
            confirmBtn.disabled = false;
            confirmBtn.innerHTML = "<i class='bx bx-trash'></i> Delete";
        }
    });
})();

/* ============ VIEW SAVED PG RESPONSE (eye button) ============ */
(function () {
    const overlay  = document.getElementById('pgViewOverlay');
    const closeX   = document.getElementById('pgViewClose');
    const doneBtn  = document.getElementById('pgViewDone');
    const copyBtn  = document.getElementById('pgViewCopy');
    const iconBox  = document.getElementById('pgViewIcon');
    const titleEl  = document.getElementById('pgViewTitle');
    const subEl    = document.getElementById('pgViewSub');
    const msgEl    = document.getElementById('pgViewMsg');
    const metaBox  = document.getElementById('pgViewMeta');

    function escapeHtml(s) {
        return String(s ?? '').replace(/[&<>"']/g, m => ({
            '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;','\'':'&#39;'
        }[m]));
    }
    function openOverlay() { overlay.classList.add('show'); }
    function closeOverlay() { overlay.classList.remove('show'); }

    if (closeX)  closeX.addEventListener('click', closeOverlay);
    if (doneBtn) doneBtn.addEventListener('click', closeOverlay);
    if (overlay) overlay.addEventListener('click', (e) => { if (e.target === overlay) closeOverlay(); });
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && overlay && overlay.classList.contains('show')) closeOverlay();
    });

    if (copyBtn) copyBtn.addEventListener('click', async () => {
        // Prefer the full response <pre> if present, else fall back to the visible text.
        const pre  = msgEl.querySelector('pre');
        const text = pre ? pre.textContent : (msgEl.textContent || '');
        try {
            await navigator.clipboard.writeText(text);
            copyBtn.classList.add('copied');
            const origHtml = copyBtn.innerHTML;
            copyBtn.innerHTML = "<i class='bx bx-check'></i> Copied";
            setTimeout(() => {
                copyBtn.classList.remove('copied');
                copyBtn.innerHTML = origHtml;
            }, 1500);
        } catch (e) {
            // fallback: select + execCommand
            const ta = document.createElement('textarea');
            ta.value = text;
            ta.style.position = 'fixed';
            ta.style.opacity = '0';
            document.body.appendChild(ta);
            ta.select();
            try { document.execCommand('copy'); } catch (e2) {}
            document.body.removeChild(ta);
        }
    });

    document.querySelectorAll('.js-pg-eye').forEach(btn => {
        btn.addEventListener('click', (e) => {
            e.stopPropagation();
            const status   = (btn.dataset.status || '').toLowerCase();
            const pill     = btn.dataset.pill || 'Saved Response';
            const msg      = btn.dataset.msg || '';
            const at       = btn.dataset.at || '';
            const mid      = btn.dataset.merchantId || '';
            const fullResp = btn.dataset.response || '';

            // icon by status
            iconBox.classList.remove('ok', 'err', 'none');
            if (status === 'success') {
                iconBox.classList.add('ok');
                iconBox.innerHTML = "<i class='bx bx-check'></i>";
            } else if (status === 'error' || status === 'failed') {
                iconBox.classList.add('err');
                iconBox.innerHTML = "<i class='bx bx-x'></i>";
            } else {
                iconBox.classList.add('none');
                iconBox.innerHTML = "<i class='bx bx-info-circle'></i>";
            }

            titleEl.textContent = 'PG Response — ' + pill;
            subEl.textContent   = 'This is the response stored in the database.';

            // Body — show short message first, then full response code-block below.
            let bodyHtml = '';
            if (msg !== '') {
                bodyHtml += '<div class="pgv-line"><b>Message:</b> ' + escapeHtml(msg) + '</div>';
            }
            if (fullResp !== '') {
                // try to pretty-print if it's JSON; else show as-is.
                let pretty = fullResp;
                try {
                    const parsed = JSON.parse(fullResp);
                    pretty = JSON.stringify(parsed, null, 2);
                } catch (e) { /* leave as raw text */ }
                bodyHtml += '<div class="pgv-line" style="margin-top:10px"><b>Full response:</b></div>'
                         +  '<pre style="background:#0f172a;color:#e2e8f0;padding:12px;border-radius:10px;'
                         +  'max-height:380px;overflow:auto;font-size:11.5px;line-height:1.5;white-space:pre-wrap;'
                         +  'word-break:break-word;margin:6px 0 0;font-family:JetBrains Mono,Menlo,monospace">'
                         +  escapeHtml(pretty) + '</pre>';
            }
            if (bodyHtml === '') bodyHtml = '<div class="pgv-line">(no response saved)</div>';
            msgEl.innerHTML = bodyHtml;

            // meta
            let metaHtml = '';
            if (mid) metaHtml += '<div class="pgv-row"><span class="lbl">Merchant ID</span><span class="val">' + escapeHtml(mid) + '</span></div>';
            metaHtml += '<div class="pgv-row"><span class="lbl">Status</span><span class="val">' + escapeHtml(pill) + '</span></div>';
            if (at) metaHtml += '<div class="pgv-row"><span class="lbl">Last Updated</span><span class="val">' + escapeHtml(at) + '</span></div>';
            metaBox.innerHTML = metaHtml;

            openOverlay();
        });
    });
})();

/* ============ BLOCK / UNBLOCK MERCHANT ============ */
(function () {
    const overlay   = document.getElementById('blockMerchantOverlay');
    const closeX    = document.getElementById('blockMerchantClose');
    const cancel    = document.getElementById('blockMerchantCancel');
    const confirmBt = document.getElementById('blockMerchantConfirm');
    const confirmLbl= document.getElementById('blockMerchantConfirmLabel');
    const title     = document.getElementById('blockMerchantTitle');
    const sub       = document.getElementById('blockMerchantSub');
    const icon      = document.getElementById('blockMerchantIcon');
    const infoBox   = document.getElementById('blockMerchantInfo');
    const reasonWrap= document.getElementById('blockReasonWrap');
    const reasonInp = document.getElementById('blockReason');
    const pwInp     = document.getElementById('blockMerchantPw');
    const errBox    = document.getElementById('blockMerchantError');
    const toast     = document.getElementById('miToast');

    let currentId   = null;
    let currentRow  = null;
    let currentAction = 'block';

    function escapeHtml(s) {
        return String(s ?? '').replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;','\'':'&#39;'}[m]));
    }
    function openModal(btn) {
        currentId   = btn.dataset.merchantId || '';
        currentRow  = btn.closest('tr');
        const isBlocked = btn.dataset.blocked === '1';
        currentAction = isBlocked ? 'unblock' : 'block';

        if (isBlocked) {
            title.textContent = 'Unblock Merchant?';
            sub.textContent   = 'They will be able to sign in and continue onboarding again.';
            icon.style.background = 'linear-gradient(135deg, #dcfce7, #bbf7d0)';
            icon.style.color = '#15803d';
            icon.innerHTML = "<i class='bx bx-lock-open-alt'></i>";
            confirmLbl.textContent = 'Unblock';
            confirmBt.style.background = 'linear-gradient(135deg, #16a34a, #15803d)';
            confirmBt.style.boxShadow  = '0 6px 16px rgba(34, 197, 94, 0.30)';
            reasonWrap.style.display = 'none';
        } else {
            title.textContent = 'Block Merchant?';
            sub.textContent   = 'They will not be able to continue onboarding or access the application page until unblocked.';
            icon.style.background = 'linear-gradient(135deg, #fef3c7, #fde68a)';
            icon.style.color = '#b45309';
            icon.innerHTML = "<i class='bx bx-block'></i>";
            confirmLbl.textContent = 'Block';
            confirmBt.style.background = 'linear-gradient(135deg, #f59e0b, #d97706)';
            confirmBt.style.boxShadow  = '0 6px 16px rgba(245, 158, 11, 0.30)';
            reasonWrap.style.display = '';
        }

        infoBox.innerHTML =
            '<div class="mi-row"><span class="lbl">Merchant ID</span><span class="val">' + escapeHtml(currentId) + '</span></div>' +
            '<div class="mi-row"><span class="lbl">Name</span><span class="val">' + escapeHtml(btn.dataset.name || '—') + '</span></div>';

        pwInp.value = '';
        reasonInp.value = '';
        errBox.textContent = '';
        confirmBt.disabled = false;
        overlay.classList.add('show');
        setTimeout(() => pwInp.focus(), 60);
    }
    function closeModal() {
        overlay.classList.remove('show');
        currentId = null;
        currentRow = null;
        pwInp.value = '';
        reasonInp.value = '';
        errBox.textContent = '';
    }
    function showToast(msg, type) {
        toast.textContent = msg;
        toast.className = 'mi-toast ' + (type || 'ok');
        toast.style.display = 'block';
        setTimeout(() => { toast.style.display = 'none'; }, 3500);
    }

    document.querySelectorAll('.js-block-btn').forEach(btn => {
        btn.addEventListener('click', () => openModal(btn));
    });
    closeX.addEventListener('click', closeModal);
    cancel.addEventListener('click', closeModal);
    overlay.addEventListener('click', (e) => { if (e.target === overlay) closeModal(); });
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && overlay.classList.contains('show')) closeModal(); });
    pwInp.addEventListener('keydown', (e) => { if (e.key === 'Enter') confirmBt.click(); });

    confirmBt.addEventListener('click', async () => {
        const pw = pwInp.value.trim();
        if (!pw) { errBox.textContent = 'Please enter your password.'; pwInp.focus(); return; }
        if (!currentId) { errBox.textContent = 'No merchant selected.'; return; }

        confirmBt.disabled = true;
        const orig = confirmBt.innerHTML;
        confirmBt.innerHTML = "<i class='bx bx-loader-alt bx-spin'></i> " + (currentAction === 'block' ? 'Blocking…' : 'Unblocking…');
        errBox.textContent = '';

        try {
            const fd = new FormData();
            fd.append('merchant_id', currentId);
            fd.append('password', pw);
            fd.append('action', currentAction);
            fd.append('reason', reasonInp.value.trim());

            const res = await fetch('ajax_admin/block_merchant.php', { method: 'POST', body: fd, credentials: 'same-origin' });
            const j = await res.json();

            if (j.status === 'success') {
                showToast(j.message || 'Done', 'ok');
                closeModal();
                setTimeout(() => window.location.reload(), 700);
            } else {
                errBox.textContent = j.message || 'Action failed.';
                confirmBt.disabled = false;
                confirmBt.innerHTML = orig;
            }
        } catch (err) {
            errBox.textContent = 'Network error. Please try again.';
            confirmBt.disabled = false;
            confirmBt.innerHTML = orig;
        }
    });
})();

/* ============ FORCE-LOGOUT (SINGLE MERCHANT) ============ */
(function () {
    const toast = document.getElementById('miToast');
    function showToast(msg, type) {
        toast.textContent = msg;
        toast.className = 'mi-toast ' + (type || 'ok');
        toast.style.display = 'block';
        setTimeout(() => { toast.style.display = 'none'; }, 3500);
    }
    document.querySelectorAll('.js-flogout-btn').forEach(btn => {
        btn.addEventListener('click', async () => {
            if (btn.disabled) return;
            const mid  = btn.dataset.merchantId || '';
            const name = btn.dataset.name || 'this merchant';
            if (!mid) return;
            if (!confirm('Force-logout "' + name + '"? All their active sessions will be terminated immediately.')) return;

            btn.disabled = true;
            const orig = btn.innerHTML;
            btn.innerHTML = "<i class='bx bx-loader-alt bx-spin'></i>";

            try {
                const fd = new FormData();
                fd.append('merchant_id', mid);
                const res = await fetch('ajax_admin/force_logout_merchant.php', { method: 'POST', body: fd, credentials: 'same-origin' });
                const j = await res.json();
                showToast(j.message || (j.status === 'success' ? 'Logged out' : 'Failed'), j.status === 'success' ? 'ok' : 'err');
                if (j.status === 'success') setTimeout(() => window.location.reload(), 800);
            } catch (e) {
                showToast('Network error', 'err');
            } finally {
                btn.disabled = false;
                btn.innerHTML = orig;
            }
        });
    });
})();

/* ============ FORCE-LOGOUT ALL ============ */
(function () {
    const trigger = document.getElementById('forceLogoutAllBtn');
    const overlay = document.getElementById('flogoutAllOverlay');
    if (!trigger || !overlay) return;

    const closeX   = document.getElementById('flogoutAllClose');
    const cancel   = document.getElementById('flogoutAllCancel');
    const confirm  = document.getElementById('flogoutAllConfirm');
    const pwInp    = document.getElementById('flogoutAllPw');
    const errBox   = document.getElementById('flogoutAllError');
    const toast    = document.getElementById('miToast');

    function openModal()  { overlay.classList.add('show'); setTimeout(() => pwInp.focus(), 60); }
    function closeModal() { overlay.classList.remove('show'); pwInp.value = ''; errBox.textContent = ''; }
    function showToast(msg, type) {
        toast.textContent = msg;
        toast.className = 'mi-toast ' + (type || 'ok');
        toast.style.display = 'block';
        setTimeout(() => { toast.style.display = 'none'; }, 3500);
    }

    trigger.addEventListener('click', openModal);
    closeX.addEventListener('click', closeModal);
    cancel.addEventListener('click', closeModal);
    overlay.addEventListener('click', (e) => { if (e.target === overlay) closeModal(); });
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && overlay.classList.contains('show')) closeModal(); });
    pwInp.addEventListener('keydown', (e) => { if (e.key === 'Enter') confirm.click(); });

    confirm.addEventListener('click', async () => {
        const pw = pwInp.value.trim();
        if (!pw) { errBox.textContent = 'Please enter your password.'; pwInp.focus(); return; }

        confirm.disabled = true;
        const orig = confirm.innerHTML;
        confirm.innerHTML = "<i class='bx bx-loader-alt bx-spin'></i> Logging out all…";
        errBox.textContent = '';

        try {
            const fd = new FormData();
            fd.append('password', pw);
            const res = await fetch('ajax_admin/force_logout_all.php', { method: 'POST', body: fd, credentials: 'same-origin' });
            const j = await res.json();

            if (j.status === 'success') {
                showToast(j.message || 'All merchants logged out', 'ok');
                closeModal();
                setTimeout(() => window.location.reload(), 900);
            } else {
                errBox.textContent = j.message || 'Failed';
                confirm.disabled = false;
                confirm.innerHTML = orig;
            }
        } catch (e) {
            errBox.textContent = 'Network error.';
            confirm.disabled = false;
            confirm.innerHTML = orig;
        }
    });
})();

/* ============ MERCHANT INFO POPUP (eye button) ============ */
(function () {
    const overlay  = document.getElementById('miInfoOverlay');
    const closeX   = document.getElementById('miInfoClose');
    const doneBtn  = document.getElementById('miInfoDone');
    const titleEl  = document.getElementById('miInfoTitle');
    const subEl    = document.getElementById('miInfoSub');
    const avatarEl = document.getElementById('miInfoAvatar');
    const bodyEl   = document.getElementById('miInfoBody');

    function escapeHtml(s) {
        return String(s ?? '').replace(/[&<>"']/g, m => ({
            '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;','\'':'&#39;'
        }[m]));
    }
    function openOverlay() { overlay.classList.add('show'); }
    function closeOverlay() { overlay.classList.remove('show'); }

    if (closeX)  closeX.addEventListener('click', closeOverlay);
    if (doneBtn) doneBtn.addEventListener('click', closeOverlay);
    if (overlay) overlay.addEventListener('click', (e) => { if (e.target === overlay) closeOverlay(); });
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && overlay && overlay.classList.contains('show')) closeOverlay();
    });

    function fmt(v, fallback) {
        if (v === null || v === undefined || v === '') return fallback || '—';
        return String(v);
    }
    function fmtDate(v) {
        if (!v) return '—';
        try {
            const d = new Date(v.replace(' ', 'T'));
            if (isNaN(d.getTime())) return v;
            return d.toLocaleString('en-IN', { day:'2-digit', month:'short', year:'numeric', hour:'2-digit', minute:'2-digit' });
        } catch (e) { return v; }
    }
    function row(label, value, opts) {
        opts = opts || {};
        const cls = opts.mono ? 'val mono' : (opts.muted ? 'val muted' : 'val');
        return '<div class="mi-i-row"><div class="lbl">' + escapeHtml(label) + '</div><div class="' + cls + '">' + (opts.html ? value : escapeHtml(value || '—')) + '</div></div>';
    }
    function pill(label, kind) {
        return '<span class="mi-i-pill ' + (kind || 'slate') + '">' + escapeHtml(label) + '</span>';
    }
    function section(title, icon, html) {
        return '<div class="mi-i-section">' +
                 '<div class="mi-i-section-title"><i class="bx ' + icon + '"></i>' + escapeHtml(title) + '</div>' +
                 '<div class="mi-i-grid">' + html + '</div>' +
               '</div>';
    }

    function pillFor(value, okSet, warnSet) {
        const v = String(value || '').toLowerCase().trim();
        if (!v || v === '—') return pill('—', 'slate');
        if ((okSet   || ['success','approved','verified','yes','active','on']).includes(v)) return pill(value, 'ok');
        if ((warnSet || ['in review','pending','under_review','review']).includes(v))      return pill(value, 'warn');
        if (['error','failed','rejected','no','flagged','blocked','logged_out'].includes(v)) return pill(value, 'fail');
        return pill(value, 'slate');
    }

    function renderPopup(data) {
        const m   = data.merchant     || {};
        const app = data.application  || null;
        const sess= data.last_session || null;

        const initial = (m.username || '?').toString().trim().substring(0, 1).toUpperCase();
        avatarEl.textContent = initial;
        titleEl.textContent  = m.username || '—';
        subEl.textContent    = (m.email ? m.email + ' · ' : '') + (m.application_id ? 'App #' + m.application_id : 'No application');

        let html = '';

        /* ==== 1. Merchant Account ==== */
        let s1 = '';
        s1 += row('Merchant ID', m.merchant_id, { mono: true });
        s1 += row('Username', m.username);
        s1 += row('Email', m.email);
        s1 += row('Phone', m.phone, { mono: true });
        s1 += row('Application ID', m.application_id || '—', { mono: true });
        s1 += row('Registered On', fmtDate(m.date));
        var cb = (m.created_by_name || m.created_by_email)
            ? (escapeHtml(m.created_by_name || '—') + (m.created_by_email ? ' · ' + escapeHtml(m.created_by_email) : ''))
            : 'Self (merchant registered)';
        s1 += row('Created By', cb, { html: true });
        if (m.onboard_reason) s1 += row('Reason to Onboard', m.onboard_reason);
        html += section('Merchant Account', 'bx-user', s1);

        /* ==== 2. Access / Block status ==== */
        let s2 = '';
        const blocked = String(m.merchant_blocked || 'no').toLowerCase() === 'yes';
        const isAuto  = ((m.blocked_by_admin || '').indexOf('SYSTEM_AUTO') !== -1);
        s2 += '<div class="mi-i-row"><div class="lbl">Status</div><div class="val">' +
              (blocked ? pill(isAuto ? 'AUTO-BLOCKED' : 'BLOCKED', 'fail') : pill('Active', 'ok')) + '</div></div>';
        if (blocked) {
            s2 += row('Block Reason', m.block_reason || '—');
            s2 += row('Blocked By', m.blocked_by_admin || '—');
            s2 += row('Blocked At', fmtDate(m.blocked_at));
        }
        if (m.unblocked_at) s2 += row('Last Unblocked', fmtDate(m.unblocked_at));
        s2 += row('Failed Login Attempts', fmt(m.failed_login_attempts, '0'));
        if (m.login_lockout_until)   s2 += row('Lockout Until', fmtDate(m.login_lockout_until));
        if (m.last_failed_login_at)  s2 += row('Last Failed Login', fmtDate(m.last_failed_login_at));
        if (m.last_failed_login_ip)  s2 += row('Last Failed IP', m.last_failed_login_ip, { mono: true });
        html += section('Access & Security', 'bx-shield-quarter', s2);

        /* ==== 3. PG Create Status ==== */
        let s3 = '';
        s3 += '<div class="mi-i-row"><div class="lbl">PG Auth Create</div><div class="val">' + pillFor(m.merchant_create_pg) + '</div></div>';
        if (m.merchant_create_pg_at)  s3 += row('Pushed At', fmtDate(m.merchant_create_pg_at));
        if (m.merchant_create_pg_msg) s3 += row('Response', m.merchant_create_pg_msg);
        html += section('PG Auth — Merchant Create', 'bx-cloud-upload', s3);

        /* ==== 4. Linked Application ==== */
        if (app) {
            let s4 = '';
            s4 += row('Business Name', app.businessname);
            s4 += row('Signatory', app.fullname);
            s4 += row('Entity', app.entity);
            s4 += row('GSTIN', app.gstin, { mono: true });
            s4 += row('PAN', app.pan, { mono: true });
            s4 += '<div class="mi-i-row"><div class="lbl">Status</div><div class="val">' + pillFor(app.status) + '</div></div>';
            s4 += row('Onboarding Step', fmt(app.onboarding_step, '0') + ' / 5');
            s4 += '<div class="mi-i-row"><div class="lbl">KYC</div><div class="val">' + pillFor(app.kycverification) + '</div></div>';
            s4 += '<div class="mi-i-row"><div class="lbl">Bank Verification</div><div class="val">' + pillFor(app.bankverification) + '</div></div>';
            s4 += '<div class="mi-i-row"><div class="lbl">Documents</div><div class="val">' + pillFor(app.documentsverification) + '</div></div>';
            s4 += '<div class="mi-i-row"><div class="lbl">GST Verified</div><div class="val">' + pillFor(app.gst_verified) + '</div></div>';
            s4 += '<div class="mi-i-row"><div class="lbl">PAN Status</div><div class="val">' + pillFor(app.pan_status) + '</div></div>';
            if (app.created_at)   s4 += row('Started', fmtDate(app.created_at));
            if (app.submitted_at) s4 += row('Submitted', fmtDate(app.submitted_at));
            html += section('Linked Application', 'bx-building', s4);

            /* ==== 5. PG App Push ==== */
            let s5 = '';
            s5 += '<div class="mi-i-row"><div class="lbl">Application Push</div><div class="val">' + pillFor(app.application_create_pg) + '</div></div>';
            if (app.application_create_pg_at) s5 += row('Pushed At', fmtDate(app.application_create_pg_at));
            s5 += '<div class="mi-i-row"><div class="lbl">Merchant on PG</div><div class="val">' + pillFor(app.merchant_on_pg) + '</div></div>';
            if (app.merchant_on_pg_at) s5 += row('Pushed At', fmtDate(app.merchant_on_pg_at));
            if (String(app.rejected_application || '').toLowerCase() === 'yes') {
                s5 += '<div class="mi-i-row"><div class="lbl">Rejected</div><div class="val">' + pill('YES', 'fail') + '</div></div>';
                if (app.rejected_at) s5 += row('Rejected At', fmtDate(app.rejected_at));
            }
            html += section('PG Push Status', 'bx-rocket', s5);
        }

        /* ==== 6. Last Session ==== */
        if (sess) {
            let s6 = '';
            s6 += row('Device', sess.device);
            s6 += row('Browser', sess.browser);
            s6 += row('Location', sess.location);
            s6 += row('IP Address', sess.ip_address, { mono: true });
            s6 += '<div class="mi-i-row"><div class="lbl">Status</div><div class="val">' + pillFor(sess.status) + '</div></div>';
            s6 += row('Last Activity', fmtDate(sess.last_activity));
            s6 += row('Session Created', fmtDate(sess.created_at));
            html += section('Last Session', 'bx-devices', s6);
        }

        bodyEl.innerHTML = html;
    }

    document.querySelectorAll('.js-info-btn').forEach(btn => {
        btn.addEventListener('click', async () => {
            if (btn.disabled) return;
            const mid  = btn.dataset.merchantId || '';
            const name = btn.dataset.name || 'Merchant';
            if (!mid) return;

            /* reset popup state */
            avatarEl.textContent = (name.trim().substring(0,1) || '?').toUpperCase();
            titleEl.textContent  = name;
            subEl.textContent    = 'Loading merchant info…';
            bodyEl.innerHTML     = '<div class="mi-i-loading"><i class="bx bx-loader-alt"></i>Loading merchant info…</div>';
            openOverlay();

            try {
                const fd = new FormData();
                fd.append('merchant_id', mid);
                const res = await fetch('ajax_admin/get_merchant_info.php', {
                    method: 'POST',
                    body: fd,
                    credentials: 'same-origin'
                });
                const j = await res.json();
                if (j.status !== 'success') {
                    bodyEl.innerHTML = '<div class="mi-i-loading" style="color:#b91c1c;"><i class="bx bx-error"></i>' +
                                       escapeHtml(j.message || 'Failed to load merchant info') + '</div>';
                    return;
                }
                renderPopup(j);
            } catch (err) {
                bodyEl.innerHTML = '<div class="mi-i-loading" style="color:#b91c1c;"><i class="bx bx-error"></i>Network error. Please try again.</div>';
            }
        });
    });
})();

/* ============ PUSH MERCHANT TO PG FLOW ============ */
(function () {
    const overlay   = document.getElementById('pgResultOverlay');
    const closeX    = document.getElementById('pgResultClose');
    const doneBtn   = document.getElementById('pgResultDone');
    const iconBox   = document.getElementById('pgResultIcon');
    const titleEl   = document.getElementById('pgResultTitle');
    const subEl     = document.getElementById('pgResultSub');
    const metaBox   = document.getElementById('pgResultMeta');

    function escapeHtml(s) {
        return String(s ?? '').replace(/[&<>"']/g, m => ({
            '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;','\'':'&#39;'
        }[m]));
    }

    function openOverlay() { overlay.classList.add('show'); }
    function closeOverlay() { overlay.classList.remove('show'); }

    function setLoading() {
        iconBox.className = 'pg-result-icon loading';
        iconBox.innerHTML = "<i class='bx bx-loader-alt'></i>";
        titleEl.textContent = 'Pushing to PG…';
        subEl.textContent = 'Encrypting payload and contacting auth server.';
        metaBox.style.display = 'none';
        metaBox.innerHTML = '';
        doneBtn.style.display = 'none';
    }

    function setResult(success, message, meta, fullBlob) {
        iconBox.className = 'pg-result-icon ' + (success ? 'ok' : 'err');
        iconBox.innerHTML = success
            ? "<i class='bx bx-check'></i>"
            : "<i class='bx bx-x'></i>";
        titleEl.textContent = success ? 'Pushed Successfully' : 'Push Failed';
        subEl.textContent = message || (success ? 'Merchant created on PG.' : 'See details below.');

        let html = '';
        if (meta && typeof meta === 'object') {
            Object.keys(meta).forEach(k => {
                const v = meta[k];
                if (v === null || v === undefined || v === '') return;
                html += '<div class="pg-row"><span class="lbl">' + escapeHtml(k) + '</span><span class="val">' + escapeHtml(String(v)) + '</span></div>';
            });
        }

        /* Full response code-block — same treatment as the eye-icon popup. */
        if (fullBlob) {
            let pretty = fullBlob;
            if (typeof pretty !== 'string') {
                try { pretty = JSON.stringify(pretty, null, 2); } catch (e) { pretty = String(pretty); }
            } else {
                try { pretty = JSON.stringify(JSON.parse(pretty), null, 2); } catch (e) { /* keep as-is */ }
            }
            html += '<div class="pg-row" style="display:block"><span class="lbl" style="display:block;margin-bottom:6px">Full response</span>'
                 +  '<pre style="background:#0f172a;color:#e2e8f0;padding:12px;border-radius:10px;'
                 +  'max-height:340px;overflow:auto;font-size:11.5px;line-height:1.5;white-space:pre-wrap;'
                 +  'word-break:break-word;margin:0;font-family:JetBrains Mono,Menlo,monospace">'
                 +  escapeHtml(pretty) + '</pre></div>';
        }

        if (html) {
            metaBox.innerHTML = html;
            metaBox.style.display = '';
        }
        doneBtn.style.display = '';
    }

    if (closeX) closeX.addEventListener('click', closeOverlay);
    if (doneBtn) doneBtn.addEventListener('click', () => {
        closeOverlay();
        window.location.reload();
    });
    if (overlay) overlay.addEventListener('click', (e) => { if (e.target === overlay) closeOverlay(); });
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && overlay && overlay.classList.contains('show')) closeOverlay();
    });

    document.querySelectorAll('.js-push-btn').forEach(btn => {
        btn.addEventListener('click', async () => {
            if (btn.disabled) return;
            const mid  = btn.dataset.merchantId || '';
            const name = btn.dataset.name || '';
            if (!mid) return;

            btn.disabled = true;
            const origHtml = btn.innerHTML;
            btn.innerHTML = "<i class='bx bx-loader-alt bx-spin'></i> Pushing…";

            setLoading();
            if (name) subEl.textContent = 'Sending “' + name + '” to auth server…';
            openOverlay();

            try {
                const fd = new FormData();
                fd.append('merchant_id', mid);

                const res = await fetch('ajax_admin/push_merchant_to_pg.php', {
                    method: 'POST',
                    body: fd,
                    credentials: 'same-origin'
                });
                const j = await res.json();

                const ok = (j && j.status === 'success');
                /* Prefer the pretty-printed `saved_response` blob (which is what
                   actually went into DB). Fall back to raw `response_body`. */
                const fullBlob = (j && (j.saved_response || j.response_body)) || '';
                setResult(ok, j.message || (ok ? 'Created on PG.' : 'Failed to push.'), {
                    'Merchant ID':  mid,
                    'HTTP Code':    j.http_code || '—',
                    'Duration (s)': (j.duration_s !== undefined && j.duration_s !== null) ? j.duration_s : '—',
                    'Content-Type': j.content_type || '—',
                    'Pushed At':    j.pushed_at || '—'
                }, fullBlob);
            } catch (err) {
                setResult(false, 'Network error: ' + (err && err.message ? err.message : 'request failed'), {
                    'Merchant ID': mid
                });
            } finally {
                btn.disabled = false;
                btn.innerHTML = origHtml;
            }
        });
    });
})();
</script>

<!-- ============================================================
     CHANNEL PARTNER — Make + Manage modals + JS
============================================================ -->
<style>
    .ch-overlay { position:fixed; inset:0; background:rgba(15,23,42,.62);
                  display:none; align-items:center; justify-content:center;
                  z-index:9999; padding:20px; }
    .ch-overlay.show { display:flex; }
    .ch-panel { background:#fff; border-radius:18px; width:100%; max-width:540px;
                max-height:90vh; overflow:auto; box-shadow:0 24px 60px rgba(0,0,0,.3); }
    .ch-panel.wide { max-width:780px; }
    .ch-head { padding:18px 22px; border-bottom:1px solid #e2e8f0;
               display:flex; align-items:center; gap:12px; }
    .ch-head .ic { width:40px; height:40px; border-radius:10px; background:#fef3c7;
                   color:#92400e; display:grid; place-items:center; font-size:20px; }
    .ch-head h3 { margin:0; font-size:17px; font-weight:800; color:#0e1726; }
    .ch-head p  { margin:0; font-size:12px; color:#64748b; }
    .ch-head .x { margin-left:auto; background:none; border:none; font-size:24px;
                  color:#94a3b8; cursor:pointer; }
    .ch-body  { padding:20px 22px; }
    .ch-row   { margin-bottom:14px; }
    .ch-row label { display:block; font-size:12px; font-weight:700; color:#475569; margin-bottom:6px; }
    .ch-row input, .ch-row textarea, .ch-row select {
        width:100%; padding:10px 12px; border:1px solid #cbd5e1; border-radius:9px;
        font-size:13px; font-family:inherit;
    }
    .ch-foot { padding:14px 22px; border-top:1px solid #e2e8f0;
               display:flex; justify-content:flex-end; gap:10px; }
    .ch-btn  { padding:9px 18px; border-radius:9px; border:none; font-weight:700;
               font-size:13px; cursor:pointer; }
    .ch-btn.primary  { background:linear-gradient(135deg,#f59e0b,#d97706); color:#fff; }
    .ch-btn.danger   { background:#dc2626; color:#fff; }
    .ch-btn.ghost    { background:#f1f5f9; color:#334155; }
    .ch-alert { padding:10px 14px; border-radius:8px; font-size:12.5px; margin-bottom:14px; display:none; }
    .ch-alert.show { display:block; }
    .ch-alert.ok   { background:#dcfce7; color:#166534; border:1px solid #86efac; }
    .ch-alert.err  { background:#fee2e2; color:#b91c1c; border:1px solid #fca5a5; }
    .ch-sub-table { width:100%; border-collapse:collapse; font-size:12px; }
    .ch-sub-table th, .ch-sub-table td { padding:8px 10px; text-align:left; border-bottom:1px solid #e2e8f0; }
    .ch-sub-table th { background:#f8fafc; color:#64748b; font-weight:700; font-size:10.5px; text-transform:uppercase; letter-spacing:.5px; }
    .ch-pill-status { display:inline-block; padding:2px 8px; border-radius:99px; font-size:10px; font-weight:700; letter-spacing:.4px; text-transform:uppercase; }
    .ch-pill-status.s-active   { background:#dcfce7; color:#166534; }
    .ch-pill-status.s-susp     { background:#fee2e2; color:#b91c1c; }
    .ch-meta-grid { display:grid; grid-template-columns: 1fr 1fr; gap:10px 18px; font-size:12.5px; color:#334155; margin-bottom:16px; }
    .ch-meta-grid .lbl { font-size:10.5px; color:#94a3b8; text-transform:uppercase; letter-spacing:.5px; font-weight:700; }
    .ch-meta-grid .val { font-weight:700; color:#0e1726; font-size:13px; }
    .ch-warn { background:#fffbeb; border:1px solid #fcd34d; color:#78350f; padding:10px 14px; border-radius:9px; font-size:12.5px; margin:0 0 14px; }
    .ch-warn b { color:#78350f; }
</style>

<!-- ─── MAKE CHANNEL modal (with password challenge) ─── -->
<div class="ch-overlay" id="chMakeOverlay">
    <div class="ch-panel">
        <div class="ch-head">
            <div class="ic"><i class='bx bx-broadcast'></i></div>
            <div>
                <h3>Mark as Channel Partner</h3>
                <p id="chMakeSubBiz">…</p>
            </div>
            <button class="x" id="chMakeClose">&times;</button>
        </div>
        <div class="ch-body">
            <div class="ch-alert" id="chMakeAlert"></div>

            <div class="ch-warn">
                <b>⚠ Irreversible:</b> Once enabled, this merchant becomes a channel partner
                and only an <b>admin</b> can change channel settings afterwards (suspend, unlink
                sub-merchants, etc). Sub-merchants can then onboard under this channel code.
            </div>

            <div class="ch-row">
                <label>Channel Code <span style="color:#94a3b8;font-weight:400">(auto-suggested, editable)</span></label>
                <input type="text" id="chMakeCode" maxlength="34"
                       oninput="this.value=this.value.toUpperCase().replace(/[^A-Z0-9\-]/g,'')"
                       placeholder="CH-IMONEY-123456-XXXX">
            </div>

            <div class="ch-row">
                <label>Reason <span style="color:#dc2626">*</span> <span style="color:#94a3b8;font-weight:400">(why is this merchant becoming a channel?)</span></label>
                <textarea id="chMakeReason" rows="3" maxlength="500" placeholder="e.g. Strategic reseller partnership signed on 04-Jun, 200 sub-merchants expected in Q3."></textarea>
                <small style="color:#94a3b8;font-size:11px;display:block;margin-top:4px">
                    Required (min 5 chars) — stored encrypted in DB, audit-logged.
                </small>
            </div>

            <div class="ch-row">
                <label>Confirm with your login password <span style="color:#dc2626">*</span></label>
                <input type="password" id="chMakePassword" placeholder="Your login password"
                       autocomplete="current-password" autocorrect="off" spellcheck="false">
                <small style="color:#94a3b8;font-size:11px;display:block;margin-top:4px">
                    Required — proves it's really you clicking "Enable Channel".
                </small>
            </div>

            <input type="hidden" id="chMakeAppId">
        </div>
        <div class="ch-foot">
            <button class="ch-btn ghost" id="chMakeCancel">Cancel</button>
            <button class="ch-btn primary" id="chMakeSubmit">Enable Channel</button>
        </div>
    </div>
</div>

<!-- ─── MANAGE CHANNEL modal ─── -->
<div class="ch-overlay" id="chMgrOverlay">
    <div class="ch-panel wide">
        <div class="ch-head">
            <div class="ic" style="background:#dbeafe;color:#1d4ed8"><i class='bx bx-broadcast'></i></div>
            <div>
                <h3 id="chMgrTitle">Channel Partner</h3>
                <p id="chMgrSub">…</p>
            </div>
            <button class="x" id="chMgrClose">&times;</button>
        </div>
        <div class="ch-body">
            <div class="ch-alert" id="chMgrAlert"></div>
            <?php if (!$isAdminViewer): ?>
                <div class="ch-warn">
                    <b>Read-only view:</b> Once a channel is enabled, only admin role can suspend
                    it or unlink sub-merchants. Contact an admin to make changes.
                </div>
            <?php endif; ?>

            <div class="ch-meta-grid" id="chMgrMeta"></div>

            <?php if ($isAdminViewer): ?>
            <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:14px;margin-bottom:14px">
                <div style="display:flex;align-items:center;gap:10px;margin-bottom:10px">
                    <label style="font-weight:700;font-size:12px;color:#475569;margin:0">Status:</label>
                    <select id="chMgrStatus" style="padding:6px 10px;border:1px solid #cbd5e1;border-radius:7px;font-size:12px;flex:1">
                        <option value="active">Active (accepting new sub-merchants)</option>
                        <option value="suspended">Suspended (blocks new sub-merchants)</option>
                    </select>
                </div>
                <textarea id="chMgrStatusReason" rows="2" maxlength="500"
                          style="width:100%;padding:8px 10px;border:1px solid #cbd5e1;border-radius:7px;font-size:12px;font-family:inherit"
                          placeholder="Reason for status change (required, min 5 chars) — audit-logged."></textarea>
                <div style="display:flex;justify-content:flex-end;margin-top:8px">
                    <button class="ch-btn primary" style="padding:6px 14px;font-size:12px" id="chMgrStatusBtn">Update Status</button>
                </div>
            </div>
            <?php endif; ?>

            <h4 style="margin:18px 0 8px;font-size:13px;font-weight:800;color:#0e1726">
                Sub-merchants <span id="chMgrSubCount" style="background:#fef3c7;color:#92400e;padding:2px 8px;border-radius:99px;font-size:11px;margin-left:6px"></span>
            </h4>
            <div style="border:1px solid #e2e8f0;border-radius:10px;overflow:hidden;max-height:340px;overflow-y:auto">
                <table class="ch-sub-table">
                    <thead>
                        <tr>
                            <th>Merchant</th>
                            <th>Application</th>
                            <th>Status</th>
                            <th>Linked</th>
                            <?php if ($isAdminViewer): ?><th></th><?php endif; ?>
                        </tr>
                    </thead>
                    <tbody id="chMgrSubBody">
                        <tr><td colspan="<?= $isAdminViewer ? 5 : 4 ?>" style="text-align:center;padding:24px;color:#94a3b8">Loading…</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
        <div class="ch-foot">
            <button class="ch-btn ghost" id="chMgrCloseBtn">Close</button>
        </div>
    </div>
</div>

<script>
/* ===================== Channel Partner modals (merchants_info) ===================== */
(function () {
    const isAdminViewer = <?= $isAdminViewer ? 'true' : 'false' ?>;
    const escapeHtml = s => String(s||'').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    const fmtDate = (iso) => {
        if (!iso) return '—';
        try { return new Date(String(iso).replace(' ','T')).toLocaleString(); } catch { return iso; }
    };

    /* ── MAKE CHANNEL flow ── */
    const mkO   = document.getElementById('chMakeOverlay');
    const mkBiz = document.getElementById('chMakeSubBiz');
    const mkApp = document.getElementById('chMakeAppId');
    const mkCode= document.getElementById('chMakeCode');
    const mkPwd = document.getElementById('chMakePassword');
    const mkAlert = document.getElementById('chMakeAlert');
    const mkClose = document.getElementById('chMakeClose');
    const mkCancel = document.getElementById('chMakeCancel');
    const mkSubmit = document.getElementById('chMakeSubmit');

    /* CH-IMONEY-XXXXXX-YYYY where XXXXXX is 6 random digits and YYYY is
       the first 4 alphanumeric chars of the merchant's business name
       (decrypted server-side and passed via data-biz-suffix). */
    function suggestCode(bizSuffix) {
        const prefix = 'CH-IMONEY-';
        const r = Math.floor(Math.random() * 1000000);
        const rand6 = String(r).padStart(6, '0');
        let suf = (bizSuffix || '').toUpperCase().replace(/[^A-Z0-9]/g, '');
        if (suf.length === 0) suf = 'XXXX';
        suf = (suf + 'XXXX').slice(0, 4);
        return prefix + rand6 + '-' + suf;
    }

    function openMake(btn) {
        mkAlert.classList.remove('show','ok','err'); mkAlert.textContent = '';
        let appId    = btn.dataset.appId      || '';
        let biz      = btn.dataset.biz        || '';
        let bizSuf   = btn.dataset.bizSuffix  || '';
        mkApp.value  = appId;
        mkApp.dataset.mid = btn.dataset.merchantId || '';
        mkBiz.textContent = biz + ' · #' + appId;
        mkCode.value = suggestCode(bizSuf);
        mkPwd.value  = '';
        const mkRsn = document.getElementById('chMakeReason');
        if (mkRsn) mkRsn.value = '';
        mkO.classList.add('show');
        setTimeout(() => mkRsn && mkRsn.focus(), 60);
    }
    function closeMake() { mkO.classList.remove('show'); mkPwd.value = ''; }

    document.querySelectorAll('.js-ch-make').forEach(b => b.addEventListener('click', () => openMake(b)));
    mkClose.addEventListener('click', closeMake);
    mkCancel.addEventListener('click', closeMake);
    mkO.addEventListener('click', e => { if (e.target === mkO) closeMake(); });

    mkSubmit.addEventListener('click', () => {
        let appId  = mkApp.value.trim();
        let code   = mkCode.value.trim();
        let pwd    = mkPwd.value;
        const mkRsn = document.getElementById('chMakeReason');
        let reason = (mkRsn ? mkRsn.value : '').trim();
        if (!appId) return;
        if (reason.length < 5) {
            mkAlert.classList.add('show','err');
            mkAlert.textContent = 'Reason is required (at least 5 characters).';
            if (mkRsn) mkRsn.focus();
            return;
        }
        if (!pwd) {
            mkAlert.classList.add('show','err');
            mkAlert.textContent = 'Password is required to confirm.';
            mkPwd.focus();
            return;
        }
        mkSubmit.disabled = true; mkSubmit.textContent = 'Enabling…';

        const fd = new FormData();
        fd.append('action','make_channel');
        fd.append('app_id', appId);
        if (mkApp.dataset.mid) fd.append('merchant_id', mkApp.dataset.mid);
        fd.append('password', pwd);
        fd.append('reason', reason);
        if (code) fd.append('code', code);

        fetch('ajax_admin/channel_action.php', { method:'POST', body: fd, credentials:'same-origin' })
            .then(r => r.json())
            .then(d => {
                mkSubmit.disabled = false; mkSubmit.textContent = 'Enable Channel';
                if (d.ok) {
                    mkAlert.classList.remove('err');
                    mkAlert.classList.add('show','ok');
                    mkAlert.textContent = 'Channel enabled · ' + (d.code || '');
                    setTimeout(() => location.reload(), 900);
                } else {
                    mkAlert.classList.remove('ok');
                    mkAlert.classList.add('show','err');
                    mkAlert.textContent = d.message || 'Could not enable channel';
                }
            })
            .catch(() => {
                mkSubmit.disabled = false; mkSubmit.textContent = 'Enable Channel';
                mkAlert.classList.add('show','err');
                mkAlert.textContent = 'Network error';
            });
    });

    /* ── MANAGE CHANNEL flow ── */
    const mgO   = document.getElementById('chMgrOverlay');
    const mgT   = document.getElementById('chMgrTitle');
    const mgS   = document.getElementById('chMgrSub');
    const mgA   = document.getElementById('chMgrAlert');
    const mgMeta= document.getElementById('chMgrMeta');
    const mgStat= document.getElementById('chMgrStatus');     /* may be null if non-admin */
    const mgStBn= document.getElementById('chMgrStatusBtn');  /* may be null */
    const mgBody= document.getElementById('chMgrSubBody');
    const mgCount=document.getElementById('chMgrSubCount');
    const mgClose=document.getElementById('chMgrClose');
    const mgCloseBtn=document.getElementById('chMgrCloseBtn');
    let mgAppId = '';
    let mgMid   = '';

    function openMgr(btn) {
        mgAppId = btn.dataset.appId || '';
        mgMid   = btn.dataset.merchantId || '';
        mgA.classList.remove('show','ok','err'); mgA.textContent='';
        mgT.textContent = (btn.dataset.biz || 'Channel');
        mgS.textContent = 'Code: ' + (btn.dataset.code || '') + ' · App #' + mgAppId;
        mgMeta.innerHTML = '';
        const cols = isAdminViewer ? 5 : 4;
        mgBody.innerHTML = '<tr><td colspan="'+cols+'" style="text-align:center;padding:24px;color:#94a3b8">Loading…</td></tr>';
        mgO.classList.add('show');
        loadSummary();
    }
    function closeMgr() { mgO.classList.remove('show'); }

    document.querySelectorAll('.js-ch-manage').forEach(b => b.addEventListener('click', () => openMgr(b)));
    mgClose.addEventListener('click', closeMgr);
    mgCloseBtn.addEventListener('click', closeMgr);
    mgO.addEventListener('click', e => { if (e.target === mgO) closeMgr(); });

    function loadSummary() {
        const fd = new FormData();
        fd.append('action','summary');
        fd.append('app_id', mgAppId);
        if (mgMid) fd.append('merchant_id', mgMid);
        fetch('ajax_admin/channel_action.php', { method:'POST', body: fd, credentials:'same-origin' })
            .then(r => r.json())
            .then(d => {
                if (!d.ok) {
                    mgA.classList.add('show','err'); mgA.textContent = d.message || 'Failed to load';
                    return;
                }
                const c = d.channel;
                mgT.textContent = c.display_name || ('Channel ' + c.code);
                mgS.textContent = 'Code: ' + c.code + ' · App #' + c.id;
                if (mgStat) mgStat.value = c.status || 'active';
                mgCount.textContent = (c.submerchant_count || 0) + ' sub-merchant(s)';

                mgMeta.innerHTML =
                    '<div><div class="lbl">Channel Code</div><div class="val" style="font-family:\'JetBrains Mono\',monospace">' + escapeHtml(c.code) + '</div></div>' +
                    '<div><div class="lbl">Status</div><div class="val"><span class="ch-pill-status ' +
                      (c.status==='suspended' ? 's-susp' : 's-active') + '">' + escapeHtml(c.status||'active') + '</span></div></div>' +
                    '<div><div class="lbl">Enabled at</div><div class="val">' + escapeHtml(fmtDate(c.enabled_at)) + '</div></div>' +
                    '<div><div class="lbl">Enabled by</div><div class="val">' + escapeHtml(c.enabled_by||'—') + '</div></div>' +
                    (c.enable_reason ? '<div style="grid-column:1/-1"><div class="lbl">Enable Reason</div><div class="val" style="font-weight:500;font-size:12.5px;color:#475569">' + escapeHtml(c.enable_reason) + '</div></div>' : '') +
                    (c.status_changed_at ? '<div><div class="lbl">Last Status Change</div><div class="val">' + escapeHtml(fmtDate(c.status_changed_at)) + (c.status_changed_by ? '<br><small style="font-weight:500;color:#94a3b8">by ' + escapeHtml(c.status_changed_by) + '</small>' : '') + '</div></div>' : '') +
                    (c.status_reason ? '<div><div class="lbl">Status Reason</div><div class="val" style="font-weight:500;font-size:12.5px;color:#475569">' + escapeHtml(c.status_reason) + '</div></div>' : '');

                const cols = isAdminViewer ? 5 : 4;
                if (!d.sub_merchants || d.sub_merchants.length === 0) {
                    mgBody.innerHTML = '<tr><td colspan="'+cols+'" style="text-align:center;padding:30px;color:#94a3b8">No sub-merchants yet</td></tr>';
                    return;
                }
                mgBody.innerHTML = d.sub_merchants.map(s => {
                    let row = '<tr>' +
                        '<td><b>' + escapeHtml(s.business_name || s.username || s.signatory || ('Merchant #' + s.merchant_id)) + '</b>' +
                            (s.username && s.business_name ? '<div style="font-size:10.5px;color:#94a3b8">' + escapeHtml(s.username) + '</div>' : '') +
                        '</td>' +
                        '<td><code style="font-size:11px">#' + escapeHtml(s.application_id || '—') + '</code></td>' +
                        '<td>' + escapeHtml(s.status || '—') + '</td>' +
                        '<td><small>' + escapeHtml(fmtDate(s.linked_at)) + '</small></td>';
                    if (isAdminViewer) {
                        row += '<td><button class="ch-btn ghost js-ch-unlink" data-mid="' + s.merchant_id +
                               '" style="padding:5px 10px;font-size:11px">Unlink</button></td>';
                    }
                    return row + '</tr>';
                }).join('');

                if (isAdminViewer) {
                    mgBody.querySelectorAll('.js-ch-unlink').forEach(btn => {
                        btn.addEventListener('click', () => {
                            const mid = btn.dataset.mid;
                            const reason = prompt('Reason for unlinking this sub-merchant? (audit-logged, min 5 chars)');
                            if (!reason || reason.trim().length < 5) return;
                            btn.disabled = true; btn.textContent = 'Unlinking…';
                            const fd2 = new FormData();
                            fd2.append('action','unlink_submerchant');
                            fd2.append('merchant_id', mid);
                            fd2.append('reason', reason);
                            fetch('ajax_admin/channel_action.php', { method:'POST', body: fd2, credentials:'same-origin' })
                                .then(r => r.json())
                                .then(rs => {
                                    if (rs.ok) loadSummary();
                                    else {
                                        btn.disabled = false; btn.textContent = 'Unlink';
                                        mgA.classList.add('show','err'); mgA.textContent = rs.message || 'Failed';
                                    }
                                })
                                .catch(() => {
                                    btn.disabled = false; btn.textContent = 'Unlink';
                                    mgA.classList.add('show','err'); mgA.textContent = 'Network error';
                                });
                        });
                    });
                }
            })
            .catch(() => { mgA.classList.add('show','err'); mgA.textContent='Network error'; });
    }

    if (mgStBn) {
        mgStBn.addEventListener('click', () => {
            const reasonEl = document.getElementById('chMgrStatusReason');
            const reason = (reasonEl ? reasonEl.value : '').trim();
            if (reason.length < 5) {
                mgA.classList.add('show','err');
                mgA.textContent = 'Reason is required (min 5 characters) for status change.';
                if (reasonEl) reasonEl.focus();
                return;
            }
            const fd = new FormData();
            fd.append('action','set_channel_status');
            fd.append('app_id', mgAppId);
            if (mgMid) fd.append('merchant_id', mgMid);
            fd.append('status', mgStat.value);
            fd.append('reason', reason);
            mgStBn.disabled = true; mgStBn.textContent = 'Updating…';
            fetch('ajax_admin/channel_action.php', { method:'POST', body: fd, credentials:'same-origin' })
                .then(r => r.json())
                .then(d => {
                    mgStBn.disabled = false; mgStBn.textContent = 'Update Status';
                    if (d.ok) {
                        mgA.classList.remove('err');
                        mgA.classList.add('show','ok');
                        mgA.textContent = d.message || 'Updated';
                        if (reasonEl) reasonEl.value = '';
                        loadSummary();
                    } else {
                        mgA.classList.remove('ok');
                        mgA.classList.add('show','err');
                        mgA.textContent = d.message || 'Failed';
                    }
                })
                .catch(() => { mgStBn.disabled = false; mgStBn.textContent = 'Update Status';
                              mgA.classList.add('show','err'); mgA.textContent = 'Network error'; });
        });
    }
})();
</script>

<!-- ── Channel invite-link copy (icon next to channel code) ── -->
<script>
(function () {
    var BASE = 'https://onboarding.imoneypg.com/merchants/merchant_register.php?channel_partner=';
    document.querySelectorAll('.js-ch-invite-copy').forEach(function (a) {
        a.addEventListener('click', function (e) {
            e.stopPropagation();
            var url = BASE + encodeURIComponent(a.dataset.code || '');
            var done = function () {
                var old = a.innerHTML;
                a.innerHTML = "<i class='bx bx-check'></i>";
                a.style.background = '#dcfce7';
                a.style.borderColor = '#86efac';
                a.style.color = '#166534';
                a.style.transform = 'scale(1.25)';
                /* tiny "Copied" bubble */
                var tip = document.createElement('span');
                tip.textContent = 'Copied!';
                tip.style.cssText = 'position:absolute;margin-top:-30px;background:#16a34a;color:#fff;font-size:10px;font-weight:800;padding:3px 8px;border-radius:6px;box-shadow:0 4px 10px rgba(22,163,74,.4);animation:fadeUp .2s ease;z-index:99';
                a.parentElement.style.position = 'relative';
                a.parentElement.appendChild(tip);
                setTimeout(function () { a.style.transform = 'scale(1)'; }, 180);
                setTimeout(function () {
                    a.innerHTML = old;
                    a.style.background = '#fef3c7';
                    a.style.borderColor = '#fcd34d';
                    a.style.color = '#92400e';
                    tip.remove();
                }, 1500);
            };
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(url).then(done).catch(function () {
                    var t = document.createElement('textarea'); t.value = url;
                    document.body.appendChild(t); t.select(); document.execCommand('copy'); t.remove(); done();
                });
            } else {
                var t = document.createElement('textarea'); t.value = url;
                document.body.appendChild(t); t.select(); document.execCommand('copy'); t.remove(); done();
            }
        });
    });
})();
</script>
<style>@keyframes fadeUp { from { opacity:0; transform:translateY(4px);} to { opacity:1; transform:translateY(0);} }</style>

<?php include 'template/footer-copyright.php'; ?>
</div>
<script>
/* Admin: allow/revoke a channel partner's sub-merchant panel access */
document.addEventListener('click', function (e) {
  var b = e.target.closest('.js-cp-allow'); if (!b) return;
  e.preventDefault();
  var cur = b.getAttribute('data-allowed') === '1';
  var next = cur ? 0 : 1;
  if (!confirm(next ? 'Allow this channel partner to use the sub-merchant panel?' : 'Revoke sub-merchant panel access for this channel partner?')) return;
  b.disabled = true;
  var fd = new FormData(); fd.append('merchant_id', b.dataset.mid); fd.append('allow', next);
  fetch('ajax_admin/toggle_cp_allowed.php', { method: 'POST', body: fd, credentials: 'same-origin' })
    .then(function (r) { return r.json(); })
    .then(function (d) {
      b.disabled = false;
      if (d.status === 'success') {
        var on = d.allow === 1;
        b.setAttribute('data-allowed', on ? '1' : '0');
        b.style.cssText = on ? 'background:#dcfce7;color:#166534;border:1px solid #86efac' : 'background:#f1f5f9;color:#64748b;border:1px solid #e2e8f0';
        b.title = on ? 'Sub-merchant panel ALLOWED — click to revoke' : 'Allow this channel partner to use the sub-merchant panel';
        var ic = b.querySelector('i'); if (ic) ic.className = 'bx ' + (on ? 'bx-group' : 'bx-lock-alt');
      } else { alert(d.message || 'Failed'); }
    })
    .catch(function () { b.disabled = false; alert('Network error'); });
});
</script>
