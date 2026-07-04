<?php
/* current page detection for active highlighting */
$__currentPage = basename($_SERVER['PHP_SELF'] ?? '');
if (!function_exists('isActive')) {
    function isActive($file, $cur) {
        return $cur === $file ? 'is-active' : '';
    }
}

/* Permissions: defensive include (template may be rendered from any depth). */
if (!function_exists('has_perm')) {
    @require_once __DIR__ . '/../lib/permissions_helper.php';
}

/* Chat icon (admin/staff) — settings toggle 'chat_show_admin'. OFF => icon hide
   sidebar + header dono se (aur chat JS bhi nahi chalega kyunki trigger hi nahi). */
if (!function_exists('setting_is_on')) {
    @require_once __DIR__ . '/../lib/settings_helper.php';
}
/* default ON — sirf jab admin ne explicitly 'off' kiya ho tabhi icon hide */
$__showChatIcon = !function_exists('setting') ? true
                : (strtolower(trim((string) setting('chat_show_admin', 'on'))) !== 'off');

$__userName = isset($_SESSION['user']['username']) ? htmlspecialchars($_SESSION['user']['username']) : 'Guest';
$__userRole = isset($_SESSION['user']['role'])     ? ucfirst(htmlspecialchars($_SESSION['user']['role'])) : '—';
$__userMail = isset($_SESSION['user']['email'])    ? htmlspecialchars($_SESSION['user']['email']) : '';
$__userInit = strtoupper(substr(trim($__userName), 0, 1) ?: 'U');
?>

<style>
    :root {
        --sb-bg: #ffffff;
        --sb-ink: #0e1726;
        --sb-muted: #64748b;
        --sb-line: #eef2f7;
        --sb-hover: #f1f5f9;
        --sb-brand: #3b82f6;
        --sb-brand-dark: #1d4ed8;
    }

    body {
        font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
        background: #f4f6fb;
        color: var(--sb-ink);
    }

    /* ============ SIDEBAR — sticky layout ============ */
    .sidebar-wrapper {
        background: var(--sb-bg);
        border-right: 1px solid var(--sb-line);
        box-shadow: 4px 0 30px rgba(11, 18, 32, 0.04);
        display: flex !important;
        flex-direction: column;
        height: 100vh;
        overflow: hidden !important; /* prevent simplebar parasitic scroll */
    }

    /* Sticky header — must override the stale app.css rule that pins this
       fixed (position:fixed; width:250px; height:60px; z-index:5), which
       pulled the logo bar out of the sidebar flex column and hid it behind
       the top navbar. Force it back to an in-flow flex child. */
    .sidebar-header {
        position: relative !important;
        top: auto !important;
        bottom: auto !important;
        left: auto !important;
        width: 100% !important;
        height: auto !important;
        z-index: auto !important;
        flex-shrink: 0;
        padding: 18px 18px 14px;
        border-bottom: 1px solid var(--sb-line);
        display: flex;
        align-items: center;
        justify-content: space-between;
        background: linear-gradient(180deg, #ffffff 0%, #fafbfc 100%);
    }
    .sidebar-header .logo-icon { width: auto !important; height: 32px !important; }
    .sidebar-header .logo-wrap { display: flex; align-items: center; gap: 10px; }
    .sidebar-header .logo-icon {
        height: 30px;
        width: auto;
        transition: 0.3s ease;
    }
    .sidebar-header .brand-text {
        font-size: 15px;
        font-weight: 800;
        color: var(--sb-ink);
        letter-spacing: -0.3px;
    }
    .sidebar-header .toggle-icon {
        width: 30px; height: 30px;
        border-radius: 8px;
        background: #f1f5f9;
        color: #64748b;
        display: grid; place-items: center;
        cursor: pointer;
        transition: 0.2s;
    }
    .sidebar-header .toggle-icon:hover {
        background: #e2e8f0;
        color: var(--sb-ink);
    }

    /* Scrollable middle */
    .sidebar-scroll {
        flex: 1 1 auto;
        overflow-y: auto;
        overflow-x: hidden;
        padding-bottom: 8px;
        /* slim scrollbar */
        scrollbar-width: thin;
        scrollbar-color: #cbd5e1 transparent;
    }
    .sidebar-scroll::-webkit-scrollbar { width: 6px; }
    .sidebar-scroll::-webkit-scrollbar-track { background: transparent; }
    .sidebar-scroll::-webkit-scrollbar-thumb {
        background: #cbd5e1;
        border-radius: 100px;
    }
    .sidebar-scroll::-webkit-scrollbar-thumb:hover { background: #94a3b8; }

    /* Section labels */
    .nav-section-label {
        padding: 16px 22px 6px;
        font-size: 10px;
        font-weight: 700;
        letter-spacing: 1.5px;
        text-transform: uppercase;
        color: #94a3b8;
        display: flex;
        align-items: center;
        gap: 8px;
    }
    .nav-section-label::after {
        content: '';
        flex: 1;
        height: 1px;
        background: linear-gradient(90deg, #e2e8f0 0%, transparent 100%);
    }

    /* Menu items */
    .metismenu {
        padding: 6px 12px;
        margin: 0;
        list-style: none;
    }
    .metismenu li { margin-bottom: 2px; }
    .metismenu a {
        display: flex !important;
        align-items: center;
        gap: 12px;
        padding: 10px 14px !important;
        border-radius: 10px !important;
        font-size: 13.5px;
        font-weight: 500;
        color: #475569 !important;
        text-decoration: none;
        transition: all 0.2s ease;
        position: relative;
    }
    .metismenu a:hover {
        background: var(--sb-hover) !important;
        color: var(--sb-ink) !important;
        transform: none !important;
    }
    .metismenu a .parent-icon i,
    .metismenu a > i {
        font-size: 18px !important;
        color: #64748b;
        transition: 0.2s;
    }
    .metismenu a:hover .parent-icon i,
    .metismenu a:hover > i {
        color: var(--sb-brand);
    }
    .metismenu a .menu-title { flex: 1; }

    /* Active state */
    .metismenu a.is-active,
    .metismenu .mm-active > a {
        background: linear-gradient(135deg, #3b82f6, #1d4ed8) !important;
        color: #fff !important;
        box-shadow: 0 8px 20px rgba(59, 130, 246, 0.30) !important;
        font-weight: 600;
    }
    .metismenu a.is-active .parent-icon i,
    .metismenu a.is-active > i,
    .metismenu .mm-active > a .parent-icon i,
    .metismenu .mm-active > a > i { color: #fff !important; }

    /* Trash special */
    .nav-trash a { color: #dc2626 !important; }
    .nav-trash a:hover { background: #fef2f2 !important; color: #b91c1c !important; }
    .nav-trash a > i, .nav-trash a .parent-icon i { color: #ef4444 !important; }
    .nav-trash a.is-active {
        background: linear-gradient(135deg, #ef4444, #dc2626) !important;
        color: #fff !important;
        box-shadow: 0 8px 20px rgba(239, 68, 68, 0.30) !important;
    }
    .nav-trash a.is-active > i, .nav-trash a.is-active .parent-icon i { color: #fff !important; }

    /* Rejected special */
    .nav-rejected a { color: #b45309 !important; }
    .nav-rejected a:hover { background: #fffbeb !important; color: #92400e !important; }
    .nav-rejected a > i, .nav-rejected a .parent-icon i { color: #f59e0b !important; }
    .nav-rejected a.is-active {
        background: linear-gradient(135deg, #f59e0b, #d97706) !important;
        color: #fff !important;
        box-shadow: 0 8px 20px rgba(245, 158, 11, 0.30) !important;
    }
    .nav-rejected a.is-active > i, .nav-rejected a.is-active .parent-icon i { color: #fff !important; }

    /* Badges */
    .nav-badge {
        background: #dbeafe;
        color: #1d4ed8;
        font-size: 10px;
        font-weight: 700;
        padding: 2px 8px;
        border-radius: 100px;
    }
    .metismenu a.is-active .nav-badge,
    .metismenu .mm-active > a .nav-badge {
        background: rgba(255,255,255,0.25);
        color: #fff;
    }
    .nav-rejected .nav-badge { background: #fef3c7; color: #b45309; }
    .nav-rejected a.is-active .nav-badge { background: rgba(255,255,255,0.25); color: #fff; }

    /* ============ Sticky FOOTER — profile box ============ */
    .sidebar-footer {
        flex-shrink: 0;
        padding: 12px;
        border-top: 1px solid var(--sb-line);
        background: linear-gradient(180deg, #ffffff 0%, #f8fafc 100%);
    }
    .sb-profile-box {
        position: relative;
        background: linear-gradient(135deg, #f1f5ff 0%, #eef2ff 100%);
        border: 1px solid #e0e7ff;
        border-radius: 14px;
        padding: 10px 12px;
        display: flex;
        align-items: center;
        gap: 11px;
        cursor: pointer;
        transition: 0.2s ease;
    }
    .sb-profile-box:hover {
        border-color: #c7d2fe;
        box-shadow: 0 8px 20px rgba(99, 102, 241, 0.14);
        transform: translateY(-1px);
    }
    .sb-avatar {
        width: 38px; height: 38px;
        border-radius: 50%;
        background: linear-gradient(135deg, #3b82f6, #1d4ed8);
        color: #fff;
        display: grid; place-items: center;
        font-size: 14px;
        font-weight: 800;
        flex-shrink: 0;
        box-shadow: 0 4px 10px rgba(59,130,246,0.30);
    }
    .sb-uinfo { flex: 1; min-width: 0; overflow: hidden; }
    .sb-uname {
        font-size: 12.5px;
        font-weight: 700;
        color: var(--sb-ink);
        line-height: 1.25;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    .sb-urole {
        font-size: 10.5px;
        color: #64748b;
        line-height: 1.25;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        font-weight: 600;
    }
    .sb-caret {
        width: 24px; height: 24px;
        border-radius: 7px;
        background: rgba(255,255,255,0.6);
        color: #475569;
        display: grid; place-items: center;
        font-size: 14px;
        transition: 0.2s;
    }
    .sb-profile-box:hover .sb-caret { background: #fff; color: #1d4ed8; }

    /* Profile dropup menu */
    .sb-profile-menu {
        position: absolute;
        bottom: calc(100% + 10px);
        left: 0; right: 0;
        background: #fff;
        border-radius: 14px;
        border: 1px solid var(--sb-line);
        box-shadow: 0 20px 50px rgba(11, 18, 32, 0.12);
        padding: 8px;
        opacity: 0;
        visibility: hidden;
        transform: translateY(8px);
        transition: 0.22s ease;
        z-index: 1000;
    }
    .sb-profile-menu.show {
        opacity: 1;
        visibility: visible;
        transform: translateY(0);
    }
    .sb-menu-head {
        padding: 10px 12px 8px;
        border-bottom: 1px dashed #e2e8f0;
        margin-bottom: 6px;
    }
    .sb-menu-head .nm { font-size: 13px; font-weight: 800; color: var(--sb-ink); }
    .sb-menu-head .em { font-size: 11px; color: var(--sb-muted); margin-top: 1px; word-break: break-word; }

    .sb-menu-item {
        display: flex !important;
        align-items: center;
        gap: 10px;
        padding: 9px 12px;
        border-radius: 9px;
        color: #334155;
        font-size: 13px;
        font-weight: 500;
        text-decoration: none !important;
        transition: 0.15s;
    }
    .sb-menu-item i { font-size: 16px; color: #64748b; }
    .sb-menu-item:hover {
        background: #f1f5f9;
        color: var(--sb-ink);
    }
    .sb-menu-item:hover i { color: var(--sb-brand); }
    .sb-menu-item.danger { color: #b91c1c; }
    .sb-menu-item.danger i { color: #ef4444; }
    .sb-menu-item.danger:hover { background: #fef2f2; color: #b91c1c; }
    .sb-menu-divider { height: 1px; background: #f1f5f9; margin: 6px -2px; }

    /* ============ TOP HEADER — sticky + blurred ============ */
    header {
        position: sticky !important;
        top: 0;
        z-index: 3000;
        -webkit-backdrop-filter: blur(20px) saturate(160%);
        backdrop-filter: blur(20px) saturate(160%);
        background: rgba(255, 255, 255, 0.78) !important;
        border-bottom: 1px solid var(--sb-line);
    }
    .topbar { z-index: 3000; }
    .navbar { padding: 12px 24px !important; }

    .topbar-search {
        position: relative;
        max-width: 340px;
        flex: 1;
        margin-left: 18px;
    }
    .topbar-search input {
        width: 100%;
        height: 38px;
        padding: 0 14px 0 38px;
        border: 1px solid var(--sb-line);
        border-radius: 100px;
        background: #f8fafc;
        font-size: 13px;
        transition: 0.2s;
    }
    .topbar-search input:focus {
        outline: none;
        background: #fff;
        border-color: var(--sb-brand);
        box-shadow: 0 0 0 4px rgba(59,130,246,0.10);
    }
    .topbar-search i {
        position: absolute;
        left: 14px; top: 50%;
        transform: translateY(-50%);
        color: #94a3b8;
        font-size: 16px;
    }

    .topbar-icon-btn {
        width: 38px; height: 38px;
        border-radius: 10px;
        background: #f1f5f9;
        color: #475569 !important;
        display: grid !important;
        place-items: center;
        transition: 0.2s;
        position: relative;
    }
    .topbar-icon-btn:hover {
        background: #e2e8f0;
        color: var(--sb-ink) !important;
    }
    .topbar-icon-btn i { font-size: 18px; }
    .topbar-icon-btn .notif-dot {
        position: absolute;
        top: 8px; right: 9px;
        width: 8px; height: 8px;
        border-radius: 50%;
        background: #ef4444;
        border: 2px solid #fff;
    }

    /* keep existing user-box dropdown working (not used now but harmless) */
    .user-box { display: none !important; }

    .dark-mode-icon { font-size: 20px; transition: 0.3s ease; }
    .dark-mode-icon:hover { transform: rotate(20deg); }

    /* navbar profile avatar + dropdown */
    .tb-profile-item { position: relative; }
    .tb-avatar {
        width: 38px; height: 38px; border-radius: 50%;
        display: grid !important; place-items: center;
        background: linear-gradient(135deg, var(--sb-brand), var(--sb-brand-dark));
        color: #fff !important; font-weight: 800; font-size: 14px;
        text-decoration: none; box-shadow: 0 4px 12px rgba(29,78,216,.28);
    }
    .tb-pmenu {
        position: absolute; top: 48px; right: 0; min-width: 210px;
        background: #fff; border: 1px solid #e6eaf2; border-radius: 14px;
        box-shadow: 0 16px 40px rgba(11,18,32,.16); padding: 8px; display: none; z-index: 6000;
    }
    .tb-pmenu.show { display: block; }
    .tb-pmenu-head { display: flex; align-items: center; gap: 10px; padding: 8px 8px 10px; border-bottom: 1px solid #eef2f7; margin-bottom: 6px; }
    .tb-pmenu-av { width: 36px; height: 36px; border-radius: 50%; display: grid; place-items: center; background: linear-gradient(135deg, var(--sb-brand), var(--sb-brand-dark)); color: #fff; font-weight: 800; font-size: 13px; flex: 0 0 auto; }
    .tb-pmenu-id .nm { font-weight: 800; color: #0f172a; font-size: 13px; line-height: 1.2; }
    .tb-pmenu-id .rl { font-size: 11px; color: #94a3b8; }
    .tb-pmenu-link { display: flex; align-items: center; gap: 9px; padding: 9px 10px; border-radius: 9px; color: #dc2626; font-weight: 700; font-size: 13px; text-decoration: none; }
    .tb-pmenu-link:hover { background: #fef2f2; }
    .tb-pmenu-link i { font-size: 17px; }

    /* ============ MOBILE / RESPONSIVE (custom, robust) ============ */
    .mobile-toggle-menu { cursor: pointer; }
    /* navbar logo — hidden on desktop (sidebar already shows it), shown on mobile */
    .topbar-logo { display: none; align-items: center; margin-right: 4px; }
    .topbar-logo img { height: 26px; width: auto; display: block; }
    .cw-sb-backdrop {
        position: fixed; inset: 0; background: rgba(11,18,32,.45);
        z-index: 4998; opacity: 0; visibility: hidden; transition: .25s;
    }
    @media (max-width: 1200px) {
        /* off-canvas sidebar */
        .sidebar-wrapper {
            position: fixed !important; top: 0; left: 0;
            width: 260px !important; max-width: 84vw;
            z-index: 5000 !important; height: 100vh;   /* must beat the .sidebar-wrapper{z-index:20} rule in responsive-fixes.css and sit above the backdrop (4998) */
            background: #ffffff !important;
            transform: translateX(-100%);
            transition: transform .3s cubic-bezier(.4,0,.2,1);
            box-shadow: 12px 0 40px rgba(11,18,32,.18);
        }
        .wrapper.cw-sb-open .sidebar-wrapper { transform: translateX(0); }
        .wrapper.cw-sb-open .cw-sb-backdrop  { opacity: 1; visibility: visible; }
        /* content takes full width */
        .page-wrapper, .page-footer { margin-left: 0 !important; }
        .navbar { padding: 10px 14px !important; }
        .mobile-toggle-menu { display: flex !important; align-items: center; }
        .topbar-logo { display: inline-flex !important; }
        .topbar-search { display: none; }
        /* KPI / stat grids → 2 columns on tablets, 1 on phones */
        .stat-row, .ad-kpi-row { grid-template-columns: repeat(2, 1fr) !important; }
        /* wide tables scroll horizontally instead of breaking layout */
        .table-responsive, .merchant-card .table-responsive { overflow-x: auto !important; -webkit-overflow-scrolling: touch; }
        /* sticky-scroll table boxes: drop the height cap, keep horizontal scroll so rows show */
        .table-responsive.blr { max-height: none !important; overflow: auto !important; }
        /* footer is position:fixed (left:250) in the theme — on mobile that overlaps content; make it flow */
        .page-footer { position: static !important; left: 0 !important; width: 100% !important; }
        .page-wrapper, .page-content { padding-bottom: 16px !important; }
        /* keep table columns intact + horizontally scrollable instead of squashing to blank */
        .merchant-compact-table, .us-table, .mi-table { min-width: 760px; }
        /* sub-merchant workspace panel full width on mobile */
        #cwWs, #smPanel1, #smPanel2 { width: 100vw !important; min-width: 0 !important; max-width: 100vw !important; }

        /* ---- page heroes / section navs stack on mobile ---- */
        /* System status */
        .hs-hero { flex-direction: column; align-items: flex-start !important; gap: 14px !important; }
        .hs-hero-actions { margin-left: 0 !important; align-items: stretch !important; width: 100%; flex-direction: row !important; flex-wrap: wrap; }
        .hs-grid { grid-template-columns: 1fr !important; }
        /* Channels */
        .ch-hero { grid-template-columns: 1fr !important; }
        .ch-stats { flex-wrap: wrap; }
        .ch-grid { grid-template-columns: 1fr !important; }
        .ch-toolbar { flex-direction: column; align-items: stretch !important; }
        /* Settings — sidebar nav + save bar should not float/overlap content */
        .st-side { position: static !important; top: auto !important; }
        .st-savebar { position: static !important; top: auto !important; flex-wrap: wrap; gap: 10px; }
        /* SLA / aging + generic 3-4 col grids */
        .sla-row, .ad-quick-row { grid-template-columns: 1fr !important; }
        /* table toolbars (search + filter chips + actions) stack instead of squashing */
        .mi-toolbar, .toolbar-row { flex-direction: column !important; align-items: stretch !important; gap: 10px !important; }
        .mi-search, .search-wrapper { width: 100% !important; max-width: none !important; }
        .mi-chips, .filter-chips { flex-wrap: wrap !important; }
        .mi-flogout-all-btn { margin-left: 0 !important; }
    }
    @media (max-width: 560px) {
        .stat-row, .ad-kpi-row { grid-template-columns: 1fr 1fr !important; }
        .navbar { padding: 8px 10px !important; }
    }

    /* ============ COLLAPSED (icon-only) SIDEBAR — desktop only ============ */
    .wrapper.no-anim .sidebar-wrapper,
    .wrapper.no-anim .topbar,
    .wrapper.no-anim .page-wrapper,
    .wrapper.no-anim .page-footer { transition: none !important; }
    .sidebar-header { cursor: pointer; }
    .logo-fav { display: none; height: 34px !important; width: auto !important; }

    @media (min-width: 1201px) {
        .wrapper.sb-mini .sidebar-wrapper { width: 76px !important; }
        .wrapper.sb-mini .topbar          { left: 76px !important; }
        .wrapper.sb-mini .page-wrapper    { margin-left: 76px !important; }
        .wrapper.sb-mini .page-footer     { left: 76px !important; }

        /* header: small favicon, centered */
        .wrapper.sb-mini .sidebar-header      { justify-content: center; padding: 16px 6px 12px; }
        .wrapper.sb-mini .sidebar-header .logo-wrap { justify-content: center; gap: 0; }
        .wrapper.sb-mini .logo-full           { display: none; }
        .wrapper.sb-mini .logo-fav            { display: block; height: 28px !important; }
        .wrapper.sb-mini .toggle-icon         { display: none; }

        /* hide ALL text, labels & badges — icons only (no faint leftovers) */
        .wrapper.sb-mini .brand-text,
        .wrapper.sb-mini .menu-title,
        .wrapper.sb-mini .sb-uinfo,
        .wrapper.sb-mini .sb-caret,
        .wrapper.sb-mini .nav-section-label,
        .wrapper.sb-mini .nav-badge { display: none !important; }

        /* premium centered tiles — bigger icons, perfectly centered */
        .wrapper.sb-mini .metismenu         { padding: 8px 0; }
        .wrapper.sb-mini .metismenu li      { margin-bottom: 6px; }
        .wrapper.sb-mini .metismenu a       {
            width: 48px; height: 48px; margin: 0 auto !important;
            display: flex !important; align-items: center; justify-content: center;
            gap: 0; padding: 0 !important; border-radius: 14px !important;
        }
        .wrapper.sb-mini .metismenu a .parent-icon { margin: 0 !important; display: flex; }
        .wrapper.sb-mini .metismenu a .parent-icon i,
        .wrapper.sb-mini .metismenu a > i   { font-size: 22px !important; margin: 0 !important; }

        /* profile footer → avatar only, centered */
        .wrapper.sb-mini .sb-profile-box    { justify-content: center; padding: 10px 6px; }
        .wrapper.sb-mini .sidebar-footer    { padding-left: 8px; padding-right: 8px; }
        /* drop-up escapes the narrow rail (fixed → not clipped by overflow:hidden) */
        .wrapper.sb-mini .sb-profile-menu   {
            position: fixed; left: 84px; bottom: 16px; top: auto; right: auto;
            min-width: 230px; z-index: 6000;
        }

        /* smooth width transition */
        .sidebar-wrapper, .topbar, .page-wrapper, .page-footer { transition: width .22s ease, left .22s ease, margin-left .22s ease; }
    }
</style>


<div class="wrapper">

    <!-- ========== SIDEBAR ========== -->
    <div class="sidebar-wrapper">

        <!-- Sticky TOP: logo -->
        <div class="sidebar-header" id="sbHeader" title="Collapse / expand sidebar">
            <div class="logo-wrap">
                <img src="assets/images/imoneypaylogo.png" class="logo-icon logo-full" alt="iMoneyPG">
                <img src="assets/images/imoneypayfav.png" class="logo-icon logo-fav" alt="iMoneyPG">
            </div>
            <div class="toggle-icon" id="sbToggle"><i class='bx bx-arrow-back'></i></div>
        </div>

        <!-- Scrollable MIDDLE -->
        <div class="sidebar-scroll">

            <!-- Section: MAIN -->
            <?php
                /* Build section visibility flags up-front so we can skip
                   the section header entirely when nothing is visible. */
                $__hp = function_exists('has_perm') ? 'has_perm' : null;
                $__can = function ($k) use ($__hp) { return $__hp ? $__hp($k) : false; };

                $mainVis = $__can('view_dashboard') || $__can('view_merchants') || $__can('view_merchant_sessions');
                $admVis  = $__can('view_admin_list') || $__can('act_manage_users')
                        || $__can('view_audit') || $__can('view_rejected')
                        || $__can('view_logs') || $__can('view_security')
                        || $__can('view_settings')
                        || $__can('view_health_status')
                        || $__can('view_channels');
                $otherVis = true; // Support is always visible

                /* Messages inbox is for STAFF — gated only by the view_messages permission.
                   The chat_enabled setting controls the MERCHANT-facing bubble only, so staff
                   can always read/reply to existing conversations even if chat is paused. */
                $__msgVis  = $__can('view_messages') && $__showChatIcon;  /* setting 'chat_show_admin' OFF => icon hide (sidebar+header+panel) */
            ?>

            <?php if ($mainVis): ?>
            <div class="nav-section-label">Main</div>
            <ul class="metismenu">
                <?php if ($__can('view_dashboard')): ?>
                <li>
                    <a href="admin_dashboard.php" class="<?= isActive('admin_dashboard.php', $__currentPage) ?>">
                        <div class="parent-icon"><i class='bx bx-tachometer'></i></div>
                        <div class="menu-title">Dashboard</div>
                    </a>
                </li>
                <?php endif; ?>
                <?php if ($__can('view_merchants')): ?>
                <li>
                    <a href="merchants-list.php" class="<?= isActive('merchants-list.php', $__currentPage) ?>">
                        <div class="parent-icon"><i class='bx bx-grid-alt'></i></div>
                        <div class="menu-title">Merchants</div>
                    </a>
                </li>
                <?php endif; ?>
                <?php if ($__can('view_merchant_sessions')): ?>
                <li>
                    <a href="merchants_info.php" class="<?= isActive('merchants_info.php', $__currentPage) ?>">
                        <div class="parent-icon"><i class='bx bx-user-pin'></i></div>
                        <div class="menu-title">Merchant Sessions</div>
                    </a>
                </li>
                <?php endif; ?>
            </ul>
            <?php endif; ?>

            <?php if ($admVis): ?>

            <!-- Section: ADMINISTRATION -->
            <div class="nav-section-label">Administration</div>
            <ul class="metismenu">
                <?php if ($__can('view_admin_list')): ?>
                <li>
                    <a href="user.php" class="<?= isActive('user.php', $__currentPage) ?>">
                        <div class="parent-icon"><i class='bx bx-user'></i></div>
                        <div class="menu-title">Admin List</div>
                    </a>
                </li>
                <?php endif; ?>
                <?php if ($__can('act_manage_users')): ?>
                <li>
                    <a href="admin_register.php" class="<?= isActive('admin_register.php', $__currentPage) ?>">
                        <div class="parent-icon"><i class='bx bx-user-plus'></i></div>
                        <div class="menu-title">Add Access</div>
                    </a>
                </li>
                <?php endif; ?>
                <?php if ($__can('view_audit')): ?>
                <li>
                    <a href="audit/view_audit.php" target="_blank">
                        <div class="parent-icon"><i class='bx bx-history'></i></div>
                        <div class="menu-title">Change Logs</div>
                        <span class="nav-badge">NEW</span>
                    </a>
                </li>
                <?php endif; ?>
                <?php if ($__can('view_rejected')): ?>
                <li class="nav-rejected">
                    <a href="rejected_application.php" class="<?= isActive('rejected_application.php', $__currentPage) ?>">
                        <div class="parent-icon"><i class='bx bx-x-circle'></i></div>
                        <div class="menu-title">Rejected</div>
                    </a>
                </li>
                <?php endif; ?>
                <?php if ($__can('view_logs')): ?>
                <li>
                    <a href="logs_view.php" class="<?= isActive('logs_view.php', $__currentPage) ?>">
                        <div class="parent-icon"><i class='bx bx-file-find'></i></div>
                        <div class="menu-title">Appl. Logs</div>
                        <span class="nav-badge">NEW</span>
                    </a>
                </li>
                <?php endif; ?>
                <?php if ($__can('view_security')): ?>
                <li>
                    <a href="security_view.php" class="<?= isActive('security_view.php', $__currentPage) ?>">
                        <div class="parent-icon"><i class='bx bx-shield-quarter'></i></div>
                        <div class="menu-title">Security</div>
                        <span class="nav-badge">NEW</span>
                    </a>
                </li>
                <?php endif; ?>
                <?php if ($__can('view_settings')): ?>
                <li>
                    <a href="settings.php" class="<?= isActive('settings.php', $__currentPage) ?>">
                        <div class="parent-icon"><i class='bx bx-cog'></i></div>
                        <div class="menu-title">Settings</div>
                        <span class="nav-badge">NEW</span>
                    </a>
                </li>
                <?php endif; ?>
                <?php if ($__can('view_health_status')): ?>
                <li>
                    <a href="system_status.php" class="<?= isActive('system_status.php', $__currentPage) ?>">
                        <div class="parent-icon"><i class='bx bx-heart-circle'></i></div>
                        <div class="menu-title">Health Status</div>
                        <span class="nav-badge">NEW</span>
                    </a>
                </li>
                <?php endif; ?>
                <?php if ($__can('view_sla_aging')): ?>
                <li>
                    <a href="sla_aging.php" class="<?= isActive('sla_aging.php', $__currentPage) ?>">
                        <div class="parent-icon"><i class='bx bx-time-five'></i></div>
                        <div class="menu-title">SLA / Aging</div>
                        <span class="nav-badge">NEW</span>
                    </a>
                </li>
                <?php endif; ?>
                <?php if ($__can('view_verification')): ?>
                <li>
                    <a href="verification.php" class="<?= isActive('verification.php', $__currentPage) ?>">
                        <div class="parent-icon"><i class='bx bx-badge-check'></i></div>
                        <div class="menu-title">Verification</div>
                        <span class="nav-badge">NEW</span>
                    </a>
                </li>
                <?php endif; ?>
                <?php if ($__msgVis): ?>
                <li>
                    <a href="javascript:;" id="msgNavBtn">
                        <div class="parent-icon"><i class='bx bx-message-rounded-dots'></i></div>
                        <div class="menu-title">Messages</div>
                        <span class="nav-badge" id="msgNavBadge" style="display:none;background:#ef4444;color:#fff;">new</span>
                    </a>
                </li>
                <?php endif; ?>
                <?php if ($__can('view_developer')): ?>
                <li>
                    <a href="dev/index.php" target="_blank" rel="noopener" title="Developer tools (opens in new tab)">
                        <div class="parent-icon"><i class='bx bx-code-block'></i></div>
                        <div class="menu-title">Developer</div>
                        <span class="nav-badge" style="background:#0ea5e9;color:#fff;">dev</span>
                    </a>
                </li>
                <?php endif; ?>
                <?php if ($__can('view_channels')): ?>
                <li>
                    <a href="channels.php" class="<?= isActive('channels.php', $__currentPage) ?>">
                        <div class="parent-icon"><i class='bx bx-broadcast'></i></div>
                        <div class="menu-title">Ch. Partners</div>
                        <span class="nav-badge">NEW</span>
                    </a>
                </li>
                <?php endif; ?>
            </ul>

            <?php endif; /* admVis */ ?>

            <!-- Section: OTHER -->
            <div class="nav-section-label">Other</div>
            <ul class="metismenu">
                <li>
                    <a href="https://www.imoneypay.in/contact-us" target="_blank">
                        <div class="parent-icon"><i class='bx bx-support'></i></div>
                        <div class="menu-title">Support</div>
                    </a>
                </li>
                <?php if ($__can('view_trash')): ?>
                <li class="nav-trash">
                    <a href="trash.php" class="<?= isActive('trash.php', $__currentPage) ?>">
                        <div class="parent-icon"><i class='bx bx-trash'></i></div>
                        <div class="menu-title">Trash</div>
                    </a>
                </li>
                <?php endif; ?>
            </ul>

        </div>
        <!-- end .sidebar-scroll -->

        <!-- Sticky BOTTOM: profile box -->
        <div class="sidebar-footer">
            <div class="sb-profile-box" id="sbProfileBox" role="button" tabindex="0">
                <div class="sb-avatar"><?= $__userInit ?></div>
                <div class="sb-uinfo">
                    <div class="sb-uname"><?= $__userName ?></div>
                    <div class="sb-urole"><?= $__userRole ?></div>
                </div>
                <div class="sb-caret"><i class='bx bx-chevron-up'></i></div>

                <!-- Drop-up menu -->
                <div class="sb-profile-menu" id="sbProfileMenu" onclick="event.stopPropagation();">
                    <div class="sb-menu-head">
                        <div class="nm"><?= $__userName ?></div>
                        <?php if ($__userMail !== ''): ?><div class="em"><?= $__userMail ?></div><?php endif; ?>
                    </div>
                    <a class="sb-menu-item" href="index.php">
                        <i class='bx bx-home-circle'></i> Onboarding
                    </a>
                    <?php if ($__can('view_dashboard')): ?>
                    <a class="sb-menu-item" href="admin_dashboard.php">
                        <i class='bx bx-tachometer'></i> Dashboard
                    </a>
                    <?php endif; ?>
                    <?php if ($__can('view_admin_list')): ?>
                    <a class="sb-menu-item" href="user.php">
                        <i class='bx bx-cog'></i> Settings
                    </a>
                    <?php endif; ?>
                    <?php if ($__can('view_audit')): ?>
                    <a class="sb-menu-item" href="audit/view_audit.php" target="_blank">
                        <i class='bx bx-history'></i> Audit Logs
                    </a>
                    <?php endif; ?>
                    <div class="sb-menu-divider"></div>
                    <a class="sb-menu-item danger" href="logout.php">
                        <i class='bx bx-log-out-circle'></i> Logout
                    </a>
                </div>
            </div>
        </div>

    </div>
    <!-- end sidebar -->


    <!-- ========== TOP HEADER ========== -->
    <header>
        <div class="topbar d-flex align-items-center">
            <nav class="navbar navbar-expand gap-3">

                <div class="mobile-toggle-menu"><i class='bx bx-menu'></i></div>

                <!-- Navbar logo (shown on mobile, where the sidebar logo is off-canvas) -->
                <a href="admin_dashboard.php" class="topbar-logo">
                    <img src="assets/images/imoneypaylogo.png" alt="iMoneyPG">
                </a>

                <!-- Search bar -->
                <div class="topbar-search d-none d-md-block">
                    <i class='bx bx-search'></i>
                    <input type="text" placeholder="Quick search…" id="topbarSearchInput">
                </div>

                <div class="top-menu ms-auto">
                    <ul class="navbar-nav align-items-center gap-2">

                        <li class="nav-item d-flex d-md-none">
                            <a class="nav-link topbar-icon-btn" href="javascript:;">
                                <i class='bx bx-search'></i>
                            </a>
                        </li>

                        <li class="nav-item dark-mode d-flex">
                            <a class="nav-link topbar-icon-btn dark-mode-icon" href="javascript:;" title="Dark mode">
                                <i class='bx bx-moon'></i>
                            </a>
                        </li>

                        <?php if ($__msgVis): ?>
                        <li class="nav-item">
                            <a class="nav-link topbar-icon-btn" href="javascript:;" id="msgTopBtn" title="Messages">
                                <i class='bx bx-message-rounded-dots'></i>
                                <span class="msg-dot" id="msgDot"></span>
                            </a>
                        </li>
                        <?php endif; ?>

                        <li class="nav-item">
                            <a class="nav-link topbar-icon-btn" href="javascript:;" title="Notifications">
                                <i class='bx bx-bell'></i>
                                <span class="notif-dot"></span>
                            </a>
                        </li>

                        <li class="nav-item tb-profile-item">
                            <a class="nav-link tb-avatar" href="javascript:;" id="tbAvatar" title="<?= $__userName ?>"><?= $__userInit ?></a>
                            <div class="tb-pmenu" id="tbPmenu">
                                <div class="tb-pmenu-head">
                                    <div class="tb-pmenu-av"><?= $__userInit ?></div>
                                    <div class="tb-pmenu-id">
                                        <div class="nm"><?= $__userName ?></div>
                                        <div class="rl">Signed in</div>
                                    </div>
                                </div>
                                <a class="tb-pmenu-link" href="logout.php"><i class='bx bx-log-out-circle'></i> Logout</a>
                            </div>
                        </li>

                    </ul>
                </div>

            </nav>
        </div>
    </header>
    <!-- end header -->

<script>
/* ============ Sidebar profile drop-up toggle ============ */
(function () {
    var box  = document.getElementById('sbProfileBox');
    var menu = document.getElementById('sbProfileMenu');
    if (!box || !menu) return;
    var wrapper = document.querySelector('.wrapper');
    var homeParent = menu.parentNode;   /* where it lives in expanded mode */

    function isMini() { return wrapper && wrapper.classList.contains('sb-mini') && window.innerWidth > 1200; }

    /* In mini mode the rail is overflow:hidden → move the menu to <body> and
       position it (fixed) right next to the avatar so nothing clips it. */
    function place() {
        var r = box.getBoundingClientRect();
        menu.style.position = 'fixed';
        menu.style.left     = (r.right + 12) + 'px';
        menu.style.bottom   = (window.innerHeight - r.bottom) + 'px';
        menu.style.top      = 'auto';
        menu.style.right    = 'auto';
        menu.style.zIndex   = '6000';
        menu.style.minWidth = '230px';
    }
    function clearPlace() {
        menu.style.position = menu.style.left = menu.style.bottom = '';
        menu.style.top = menu.style.right = menu.style.zIndex = menu.style.minWidth = '';
    }
    function openMenu() {
        if (isMini() && menu.parentNode !== document.body) { document.body.appendChild(menu); }
        if (isMini()) place();
        menu.classList.add('show');
    }
    function closeMenu() {
        menu.classList.remove('show');
        setTimeout(function () {
            if (!menu.classList.contains('show')) {
                if (menu.parentNode !== homeParent) homeParent.appendChild(menu);
                clearPlace();
            }
        }, 240);
    }

    box.addEventListener('click', function (e) {
        e.stopPropagation();
        if (menu.classList.contains('show')) closeMenu(); else openMenu();
    });
    document.addEventListener('click', function (e) {
        if (!box.contains(e.target) && !menu.contains(e.target)) closeMenu();
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') closeMenu();
    });
    window.addEventListener('resize', function () { if (menu.classList.contains('show') && isMini()) place(); });
})();
</script>

<script>
/* ============ Sidebar collapse (icon-only) — desktop, persisted ============ */
(function () {
    var wrapper = document.querySelector('.wrapper');
    var header  = document.getElementById('sbHeader');
    if (!wrapper || !header) return;

    /* restore saved state without a load-time animation flash */
    try {
        if (localStorage.getItem('cwSidebarMini') === '1' && window.innerWidth > 1200) {
            wrapper.classList.add('no-anim', 'sb-mini');
            requestAnimationFrame(function () { wrapper.classList.remove('no-anim'); });
        }
    } catch (e) {}

    function toggleMini() {
        if (window.innerWidth <= 1200) return;           /* mobile uses off-canvas, not mini */
        var on = wrapper.classList.toggle('sb-mini');
        try { localStorage.setItem('cwSidebarMini', on ? '1' : '0'); } catch (e) {}
    }

    header.addEventListener('click', function (e) {
        e.preventDefault();
        toggleMini();
    });

    /* if user shrinks below desktop while collapsed, drop mini so off-canvas works */
    window.addEventListener('resize', function () {
        if (window.innerWidth <= 1200) wrapper.classList.remove('sb-mini');
        else { try { if (localStorage.getItem('cwSidebarMini') === '1') wrapper.classList.add('sb-mini'); } catch (e) {} }
    });
})();
</script>

<script>
/* ============ Mobile shell: hamburger off-canvas, dark mode, notif, search ============ */
(function () {
    var wrapper = document.querySelector('.wrapper');
    var burger  = document.querySelector('.mobile-toggle-menu');
    if (wrapper && !wrapper.querySelector('.cw-sb-backdrop')) {
        var bd = document.createElement('div');
        bd.className = 'cw-sb-backdrop';
        wrapper.appendChild(bd);
        bd.addEventListener('click', function(){ wrapper.classList.remove('cw-sb-open'); });
    }
    function closeSb(){ if(wrapper) wrapper.classList.remove('cw-sb-open'); }

    /* hamburger — own off-canvas; block the theme's desktop "toggled" behaviour on mobile */
    if (burger && wrapper) {
        burger.addEventListener('click', function (e) {
            if (window.innerWidth <= 1024) {
                e.preventDefault();
                e.stopImmediatePropagation();
                wrapper.classList.toggle('cw-sb-open');
                wrapper.classList.remove('toggled');   /* undo theme handler if it ran */
            }
        }, true);
    }
    /* close drawer when a sidebar link is tapped (mobile) */
    document.querySelectorAll('.sidebar-wrapper a').forEach(function(a){
        a.addEventListener('click', function(){ if (window.innerWidth <= 1024) closeSb(); });
    });
    window.addEventListener('resize', function(){ if (window.innerWidth > 1024) closeSb(); });

    /* ---- Dark mode (persisted) ---- */
    try {
        if (localStorage.getItem('cwTheme') === 'dark') document.documentElement.classList.add('dark-theme');
    } catch(e){}
    function syncDarkIcon(){
        var ic = document.querySelector('.dark-mode-icon i');
        if (!ic) return;
        var on = document.documentElement.classList.contains('dark-theme');
        ic.className = on ? 'bx bx-sun' : 'bx bx-moon';
    }
    syncDarkIcon();
    var darkBtn = document.querySelector('.dark-mode-icon');
    if (darkBtn) {
        darkBtn.addEventListener('click', function (e) {
            e.preventDefault(); e.stopImmediatePropagation();
            var on = document.documentElement.classList.toggle('dark-theme');
            try { localStorage.setItem('cwTheme', on ? 'dark' : 'light'); } catch(err){}
            syncDarkIcon();
        }, true);
    }

    /* ---- Notification button → live feed (ajax_admin/notifications.php) ---- */
    var notifBtn = document.querySelector('.topbar-icon-btn .bx-bell');
    if (notifBtn) {
        var nb  = notifBtn.closest('a');
        var dot = nb.querySelector('.notif-dot');
        if (dot) dot.style.display = 'none';        /* hidden until we know there's something */

        var TONES = { rd:'#ef4444', am:'#f59e0b', bl:'#3b82f6', gr:'#22c55e' };

        var pop = document.createElement('div');
        pop.style.cssText = 'position:absolute;top:48px;right:0;width:320px;max-height:70vh;overflow:auto;background:#fff;border:1px solid #e6eaf2;border-radius:14px;box-shadow:0 16px 44px rgba(11,18,32,.18);font-size:13px;color:#475569;display:none;z-index:6000';
        pop.innerHTML = '<div style="padding:13px 16px;border-bottom:1px solid #eef2f7;font-weight:800;color:#0f172a;display:flex;align-items:center;justify-content:space-between">Notifications<span id="nfTot" style="font-size:11px;font-weight:700;color:#94a3b8"></span></div><div id="nfBody" style="padding:8px"><div style="padding:18px 14px;color:#94a3b8;text-align:center">Loading…</div></div>';
        nb.style.position = 'relative';
        nb.appendChild(pop);

        var loaded = false;
        function render(d){
            var body = pop.querySelector('#nfBody');
            var tot  = pop.querySelector('#nfTot');
            var items = (d && d.items) || [];
            tot.textContent = (d && d.total > 0) ? (d.total + ' need attention') : '';
            if (!items.length) {
                body.innerHTML = '<div style="padding:22px 14px;color:#94a3b8;text-align:center">You’re all caught up — nothing pending.</div>';
                return;
            }
            body.innerHTML = items.map(function(it){
                var col = TONES[it.tone] || '#64748b';
                return '<a href="'+it.url+'" style="display:flex;align-items:center;gap:11px;padding:10px 11px;border-radius:10px;text-decoration:none;color:inherit;transition:.15s" onmouseover="this.style.background=\'#f6f8fc\'" onmouseout="this.style.background=\'transparent\'">'
                     + '<span style="flex:0 0 32px;width:32px;height:32px;border-radius:9px;display:grid;place-items:center;background:'+col+'1a;color:'+col+'"><i class="bx '+it.icon+'" style="font-size:17px"></i></span>'
                     + '<span style="flex:1;min-width:0"><span style="display:block;font-weight:700;color:#0f172a;line-height:1.2">'+it.label+'</span><span style="display:block;color:#94a3b8;font-size:11px">'+it.sub+'</span></span>'
                     + '<span style="flex:0 0 auto;font-weight:800;color:'+col+';background:'+col+'14;padding:2px 9px;border-radius:999px;font-size:12px">'+it.count+'</span></a>';
            }).join('');
        }
        function load(){
            fetch('ajax_admin/notifications.php', { credentials:'same-origin' })
                .then(function(r){ return r.json(); })
                .then(function(d){
                    loaded = true;
                    if (d && d.status === 'success') {
                        render(d);
                        if (dot) dot.style.display = (d.total > 0) ? 'block' : 'none';
                    } else {
                        render({ items: [] });
                    }
                })
                .catch(function(){ pop.querySelector('#nfBody').innerHTML = '<div style="padding:18px 14px;color:#ef4444;text-align:center">Could not load notifications.</div>'; });
        }

        load();   /* prime the red dot on page load */
        nb.addEventListener('click', function(e){
            e.preventDefault(); e.stopImmediatePropagation();
            var show = pop.style.display === 'none';
            pop.style.display = show ? 'block' : 'none';
            if (show) load();   /* refresh each open */
        });
        document.addEventListener('click', function(e){ if(!nb.contains(e.target)) pop.style.display='none'; });
    }

    /* ---- Mobile search icon → reveal the quick-search ---- */
    var mSearch = document.querySelector('.nav-item.d-md-none .bx-search');
    var searchBox = document.querySelector('.topbar-search');
    if (mSearch && searchBox) {
        mSearch.closest('a').addEventListener('click', function(e){
            e.preventDefault();
            searchBox.classList.toggle('d-none');
            searchBox.style.cssText = searchBox.classList.contains('d-none')
                ? '' : 'display:block;position:fixed;top:62px;right:12px;left:auto;width:min(300px,72vw);max-width:none;z-index:6000;background:#fff;padding:8px;border-radius:12px;box-shadow:0 12px 30px rgba(11,18,32,.18);';
            if (!searchBox.classList.contains('d-none')) { var inp = searchBox.querySelector('input'); if (inp) inp.focus(); }
        });
    }

    /* ---- Navbar profile avatar dropdown ---- */
    var tbAv = document.getElementById('tbAvatar');
    var tbMenu = document.getElementById('tbPmenu');
    if (tbAv && tbMenu) {
        tbAv.addEventListener('click', function (e) {
            e.preventDefault(); e.stopPropagation();
            tbMenu.classList.toggle('show');
        });
        document.addEventListener('click', function (e) {
            if (!tbMenu.contains(e.target) && e.target !== tbAv) tbMenu.classList.remove('show');
        });
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape') tbMenu.classList.remove('show'); });
    }
})();
</script>

<?php if ($__msgVis): ?>
<!-- ===================== 💬 MESSAGES (staff inbox) ===================== -->
<style>
    .msg-dot{position:absolute;top:8px;right:9px;width:9px;height:9px;border-radius:50%;background:#ef4444;border:2px solid #fff;display:none;animation:msgBlink 1.4s ease-in-out infinite;}
    @keyframes msgBlink{0%,100%{opacity:1}50%{opacity:.25}}
    #msgOverlay{position:fixed;inset:0;background:rgba(10,18,35,.5);-webkit-backdrop-filter:blur(4px);backdrop-filter:blur(4px);opacity:0;visibility:hidden;transition:.25s;z-index:13500;}
    #msgOverlay.open{opacity:1;visibility:visible;}
    #msgPanel{position:fixed;top:0;right:0;height:100vh;width:820px;max-width:97vw;background:#fff;box-shadow:-22px 0 60px rgba(11,18,32,.25);
        transform:translateX(100%);transition:transform .32s cubic-bezier(.4,0,.2,1);z-index:13501;display:flex;font-family:'Inter',sans-serif;overflow:hidden;}
    #msgOverlay.open #msgPanel{transform:translateX(0);}
    .msg-inbox{flex:0 0 340px;border-right:1px solid #eef2f7;display:flex;flex-direction:column;min-width:0;}
    .msg-inbox-head{padding:16px 16px 10px;border-bottom:1px solid #eef2f7;}
    .msg-inbox-head h3{margin:0 0 10px;font-size:16px;font-weight:800;color:#0f172a;display:flex;align-items:center;gap:8px;}
    .msg-search{position:relative;}
    .msg-search i{position:absolute;left:11px;top:50%;transform:translateY(-50%);color:#94a3b8;font-size:16px;}
    .msg-search input{width:100%;padding:9px 12px 9px 34px;border:1px solid #e2e8f0;border-radius:10px;font-size:12.5px;background:#f8fafc;outline:none;}
    .msg-list{flex:1;overflow-y:auto;}
    .msg-row{display:flex;gap:11px;padding:13px 15px;border-bottom:1px solid #f3f6fb;cursor:pointer;transition:.12s;position:relative;}
    .msg-row:hover{background:#f6f9ff;} .msg-row.active{background:#eff4ff;}
    .msg-row-more{position:absolute;top:50%;right:8px;transform:translateY(-50%);width:28px;height:28px;border:0;border-radius:7px;background:transparent;color:#94a3b8;cursor:pointer;display:none;align-items:center;justify-content:center;font-size:18px;}
    .msg-row:hover .msg-row-more{display:inline-flex;}
    .msg-row-more:hover{background:#e2e8f0;color:#475569;}
    .msg-row .av{width:38px;height:38px;border-radius:50%;flex:0 0 auto;background:linear-gradient(135deg,#1d4ed8,#3b82f6);color:#fff;display:grid;place-items:center;font-weight:800;font-size:14px;overflow:hidden;}
    .msg-row .av img{width:100%;height:100%;object-fit:cover;border-radius:50%;display:block;}
    .msg-row .mid{flex:1;min-width:0;}
    .msg-row .nm{font-weight:700;font-size:13px;color:#0f172a;display:flex;align-items:center;gap:5px;min-width:0;}
    .msg-row .nm .nmtext{white-space:nowrap;overflow:hidden;text-overflow:ellipsis;min-width:0;}
    .msg-row .dotonline,.msg-row .dotoffline{flex:0 0 auto;margin-left:0;}
    .msg-row .pv{font-size:11.5px;color:#94a3b8;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;margin-top:2px;}
    .msg-row .rt{flex:0 0 auto;text-align:right;display:flex;flex-direction:column;align-items:flex-end;gap:4px;}
    .msg-row .tm{font-size:10px;color:#94a3b8;}
    .msg-row .ub{display:inline-block;margin-top:4px;min-width:18px;height:18px;border-radius:99px;background:#ef4444;color:#fff;font-size:10px;font-weight:900;padding:0 5px;line-height:18px;}
    .msg-chat{flex:1;display:flex;flex-direction:column;min-width:0;}
    .msg-chat-head{flex:0 0 auto;padding:13px 16px;border-bottom:1px solid #eef2f7;display:flex;align-items:center;gap:11px;}
    .msg-chat-head .av{width:36px;height:36px;border-radius:50%;background:linear-gradient(135deg,#1d4ed8,#3b82f6);color:#fff;display:grid;place-items:center;font-weight:800;}
    .msg-chat-head .t{font-weight:800;font-size:14px;color:#0f172a;line-height:1.2;}
    .msg-chat-head .s{font-size:11px;color:#94a3b8;}
    .msg-chat-head .acts{margin-left:auto;display:flex;gap:6px;}
    .msg-iconbtn{width:32px;height:32px;border-radius:8px;border:none;background:#f1f5f9;color:#475569;cursor:pointer;font-size:17px;display:grid;place-items:center;}
    .msg-iconbtn:hover{background:#e2e8f0;}
    .msg-thread{flex:1;overflow-y:auto;padding:16px;background:#f6f8fc;display:flex;flex-direction:column;gap:9px;}
    .msg-empty{margin:auto;text-align:center;color:#94a3b8;font-size:13px;}
    .msg-b{max-width:74%;padding:9px 13px;border-radius:14px;font-size:13px;line-height:1.45;word-wrap:break-word;}
    .msg-b.staff{align-self:flex-end;background:linear-gradient(135deg,#1d4ed8,#3b82f6);color:#fff;border-bottom-right-radius:5px;}
    .msg-b.merchant{align-self:flex-start;background:#fff;border:1px solid #e6eaf2;color:#0f172a;border-bottom-left-radius:5px;}
    .msg-b .who{display:block;font-size:9.5px;font-weight:800;opacity:.8;margin-bottom:2px;}
    .msg-b.staff .who{color:rgba(255,255,255,.85);text-align:right;}
    .msg-b .mt{display:block;font-size:9.5px;opacity:.7;margin-top:4px;text-align:right;}
    .msg-b img{max-width:100%;border-radius:9px;margin-top:5px;display:block;}
    .msg-b a.doc{display:inline-flex;align-items:center;gap:6px;margin-top:5px;font-size:12px;font-weight:700;color:inherit;text-decoration:underline;}
    .msg-foot{flex:0 0 auto;border-top:1px solid #eef2f7;padding:11px;display:flex;gap:8px;align-items:flex-end;background:#fff;}
    .msg-foot textarea{flex:1;border:1px solid #e2e8f0;border-radius:11px;padding:9px 11px;font-size:13px;resize:none;max-height:90px;outline:none;font-family:inherit;}
    .msg-foot textarea:focus{border-color:#3b82f6;box-shadow:0 0 0 3px rgba(59,130,246,.12);}
    .msg-foot .snd{width:40px;height:40px;border-radius:11px;border:none;background:linear-gradient(135deg,#1d4ed8,#3b82f6);color:#fff;cursor:pointer;font-size:19px;}
    .msg-info{position:absolute;top:0;right:0;height:100vh;width:330px;max-width:90vw;background:#fff;border-left:1px solid #e6eaf2;box-shadow:-18px 0 50px rgba(11,18,32,.18);transform:translateX(100%);transition:.28s;z-index:13502;display:flex;flex-direction:column;}
    .msg-info.open{transform:translateX(0);}
    .msg-info-head{padding:16px;background:linear-gradient(135deg,#1d4ed8,#3b82f6);color:#fff;display:flex;align-items:center;gap:10px;}
    .msg-info-head .x{margin-left:auto;background:rgba(255,255,255,.18);border:none;color:#fff;width:30px;height:30px;border-radius:8px;cursor:pointer;font-size:17px;}
    .msg-info-body{flex:1;overflow-y:auto;padding:14px 16px;}
    .msg-info-row{display:flex;justify-content:space-between;gap:12px;padding:8px 0;border-bottom:1px dashed #f1f5f9;font-size:12.5px;}
    .msg-info-row .k{color:#64748b;font-weight:600;} .msg-info-row .v{color:#0f172a;font-weight:700;text-align:right;word-break:break-word;}
    .msg-online-dot{position:absolute;bottom:-1px;right:-1px;width:11px;height:11px;border-radius:50%;background:#22c55e;border:2px solid #fff;}
    .msg-tick{font-size:13px;margin-left:4px;vertical-align:middle;letter-spacing:-4px;padding-right:3px;}
    .msg-tick.sent{color:rgba(255,255,255,.65);} .msg-tick.seen{color:#7dd3fc;}
    .msg-loading{margin:auto;display:inline-flex;align-items:center;gap:6px;}
    .msg-loading span{width:9px;height:9px;border-radius:50%;background:#bcd0ff;display:inline-block;animation:msgBlink 1.2s infinite ease-in-out both;}
    .msg-loading span:nth-child(2){animation-delay:.18s;background:#7ea6ff;} .msg-loading span:nth-child(3){animation-delay:.36s;background:#3b82f6;}
    .msg-typing{align-self:flex-end;display:inline-flex;align-items:center;gap:5px;background:linear-gradient(135deg,#1d4ed8,#3b82f6);padding:11px 14px;border-radius:14px;border-bottom-right-radius:5px;}
    .msg-typing span{width:7px;height:7px;border-radius:50%;background:rgba(255,255,255,.9);display:inline-block;animation:msgBlink 1.2s infinite ease-in-out both;}
    .msg-typing span:nth-child(2){animation-delay:.18s;} .msg-typing span:nth-child(3){animation-delay:.36s;}
    @keyframes msgBlink{0%,80%,100%{transform:scale(.5);opacity:.4;}40%{transform:scale(1);opacity:1;}}
    .msg-typing.peer{align-self:flex-start;background:#fff;border:1px solid #e6eaf2;}
    .msg-typing.peer span{background:#94a3b8;}
    .msg-chat-head .av img{width:100%;height:100%;object-fit:cover;border-radius:50%;display:block;}
    .msg-chat-head .av{overflow:hidden;}
    .msg-filterbar{display:flex;gap:6px;padding:12px 14px 12px;margin-top:4px;border-top:1px solid #f3f6fb;border-bottom:1px solid #eef2f7;flex-wrap:wrap;}
    .msg-filterbar button{font-size:11.5px;font-weight:700;color:#64748b;background:#f1f5f9;border:0;border-radius:99px;padding:5px 12px;cursor:pointer;transition:.15s;}
    .msg-filterbar button:hover{background:#e2e8f0;}
    .msg-filterbar button.active{background:#2563eb;color:#fff;}
    .msg-file-chip{display:none;align-items:center;gap:8px;background:#eff4ff;border:1px solid #dbe7ff;border-radius:9px;padding:6px 10px;font-size:12px;color:#1d4ed8;font-weight:600;}
    .msg-file-chip .rm{margin-left:auto;cursor:pointer;color:#94a3b8;}
    .msg-row .dotonline{display:inline-block;width:8px;height:8px;border-radius:50%;background:#22c55e;margin-left:6px;vertical-align:middle;}
    .msg-row .dotoffline{display:inline-block;width:8px;height:8px;border-radius:50%;background:#cbd5e1;margin-left:6px;vertical-align:middle;}
    .msg-closed-tag{font-size:9px;font-weight:800;color:#64748b;background:#f1f5f9;border-radius:99px;padding:1px 7px;margin-left:0;}
    .msg-sysline{align-self:center;font-size:11px;color:#94a3b8;background:#eef2f7;border-radius:99px;padding:4px 12px;margin:4px 0;}
    .msg-older-btn{align-self:center;margin:2px 0 8px;font-size:11.5px;font-weight:700;color:#2563eb;background:#eff4ff;border:1px solid #dbe7ff;border-radius:99px;padding:6px 16px;cursor:pointer;}
    .msg-older-btn:hover{background:#dbe7ff;} .msg-older-btn:disabled{opacity:.6;cursor:default;}
    #chatLightbox{position:fixed;inset:0;background:rgba(2,6,23,.85);z-index:14000;display:none;align-items:center;justify-content:center;padding:30px;cursor:zoom-out;}
    #chatLightbox.open{display:flex;} #chatLightbox img{max-width:92vw;max-height:92vh;border-radius:10px;}
    @media(max-width:760px){ .msg-inbox{flex-basis:100%;} #msgPanel.show-chat .msg-inbox{display:none;} #msgPanel:not(.show-chat) .msg-chat{display:none;} }
</style>
<div id="chatLightbox"><img id="chatLightboxImg" src="" alt=""></div>

<div id="msgOverlay">
    <div id="msgPanel">
        <div class="msg-inbox">
            <div class="msg-inbox-head">
                <h3><i class='bx bx-message-rounded-dots' style="color:#3b82f6;"></i> All Inbox
                    <span style="margin-left:auto;display:flex;align-items:center;gap:10px;">
                        <button id="msgNewBtn" title="Start a new chat" style="display:inline-flex;align-items:center;gap:5px;background:#2563eb;color:#fff;border:0;cursor:pointer;font-weight:700;font-size:12px;padding:6px 11px;border-radius:9px;"><i class='bx bx-plus'></i> New</button>
                        <span id="msgClose" style="cursor:pointer;color:#94a3b8;font-weight:400;font-size:20px;line-height:1;">&times;</span>
                    </span>
                </h3>
                <div class="msg-search"><i class='bx bx-search'></i><input type="text" id="msgSearch" placeholder="Search merchant / app id…"></div>
                <div class="msg-filterbar" id="msgFilterBar">
                    <button data-f="all" class="active">All</button>
                    <button data-f="unread">Unread</button>
                    <button data-f="online">Online</button>
                    <button data-f="closed">Closed</button>
                </div>
            </div>
            <div id="msgNewBox" style="display:none;border-bottom:1px solid #eef0f4;background:#f8fafc;padding:12px 14px;">
                <div style="display:flex;align-items:center;gap:8px;margin-bottom:8px;">
                    <b style="font-size:12.5px;color:#0f172a;">Start a new chat</b>
                    <span id="msgNewCancel" style="margin-left:auto;cursor:pointer;color:#94a3b8;font-size:12px;">Cancel</span>
                </div>
                <div class="msg-search" style="margin:0;"><i class='bx bx-search'></i><input type="text" id="msgNewSearch" placeholder="Application ID, business, PAN, GST, name…" autocomplete="off"></div>
                <div id="msgNewResults" style="margin-top:8px;max-height:240px;overflow:auto;"></div>
            </div>
            <div class="msg-list" id="msgList"><div class="msg-empty" style="padding:30px 16px;">Loading…</div></div>
        </div>
        <div class="msg-chat">
            <div class="msg-chat-head" id="msgChatHead" style="display:none;">
                <span style="display:none;" id="msgBack" class="msg-iconbtn"><i class='bx bx-arrow-back'></i></span>
                <div class="av" id="msgCAv" style="position:relative;">M<span class="msg-online-dot" id="msgOnline" style="display:none;"></span></div>
                <div><div class="t" id="msgCName">—</div><div class="s" id="msgCSub">—</div></div>
                <div class="acts">
                    <button class="msg-iconbtn" id="msgCloseChat" title="Close chat (mark resolved)"><i class='bx bx-check-circle'></i></button>
                    <button class="msg-iconbtn" id="msgInfoBtn" title="Merchant / application info"><i class='bx bx-info-circle'></i></button>
                </div>
            </div>
            <div class="msg-thread" id="msgThread"><div class="msg-empty">Select a conversation to start chatting.</div></div>
            <div class="msg-foot" id="msgFoot" style="display:none;flex-direction:column;align-items:stretch;gap:8px;">
                <div class="msg-file-chip" id="msgFileChip"><i class='bx bx-paperclip'></i><span id="msgFileName"></span><span class="rm" id="msgFileRm">&times;</span></div>
                <div style="display:flex;align-items:flex-end;gap:8px;">
                    <button class="msg-iconbtn" id="msgAttach" title="Attach image / document"><i class='bx bx-paperclip'></i></button>
                    <input type="file" id="msgFile" accept="image/*,.pdf,.doc,.docx,.xls,.xlsx,.csv,.txt" style="display:none">
                    <textarea id="msgText" rows="1" placeholder="Type your reply…"></textarea>
                    <button class="snd" id="msgSend"><i class='bx bx-send'></i></button>
                </div>
            </div>
        </div>
        <div class="msg-info" id="msgInfo">
            <div class="msg-info-head"><i class='bx bx-buildings'></i><b>Merchant &amp; Application</b><button class="x" id="msgInfoClose">&times;</button></div>
            <div class="msg-info-body" id="msgInfoBody"></div>
        </div>
    </div>
</div>

<script>
(function(){
    var EP='ajax_admin/chat_admin.php';
    var btn=document.getElementById('msgTopBtn'), dot=document.getElementById('msgDot'),
        ov=document.getElementById('msgOverlay'), panel=document.getElementById('msgPanel'),
        list=document.getElementById('msgList'), search=document.getElementById('msgSearch'),
        thread=document.getElementById('msgThread'), foot=document.getElementById('msgFoot'),
        head=document.getElementById('msgChatHead'), txt=document.getElementById('msgText'),
        send=document.getElementById('msgSend'), closeB=document.getElementById('msgClose'),
        infoBtn=document.getElementById('msgInfoBtn'), info=document.getElementById('msgInfo'),
        infoBody=document.getElementById('msgInfoBody'), infoClose=document.getElementById('msgInfoClose'),
        backB=document.getElementById('msgBack'),
        navBtn=document.getElementById('msgNavBtn'), navBadge=document.getElementById('msgNavBadge'),
        closeChat=document.getElementById('msgCloseChat'), onlineDot=document.getElementById('msgOnline'),
        attach=document.getElementById('msgAttach'), fileInp=document.getElementById('msgFile'),
        chip=document.getElementById('msgFileChip'), chipName=document.getElementById('msgFileName'), chipRm=document.getElementById('msgFileRm'),
        lb=document.getElementById('chatLightbox'), lbImg=document.getElementById('chatLightboxImg');
    if(!btn && !navBtn) return;
    var curApp=null, curName='', lastId=0, pollT=null, open=false, seenUpto=0, pendingFile=null, threadsCanDelete=false, curFilter='all', firstId=0, threadInit=false;
    function esc(s){var d=document.createElement('div');d.textContent=s==null?'':String(s);return d.innerHTML;}
    function ini(s){s=(s||'').trim();return s?s[0].toUpperCase():'M';}
    function fmt(t){try{var d=new Date(String(t).replace(' ','T'));return isNaN(d)?'':d.toLocaleString('en-IN',{day:'2-digit',month:'short',hour:'2-digit',minute:'2-digit'});}catch(e){return''}}
    function fmtShort(t){try{var d=new Date(String(t).replace(' ','T'));if(isNaN(d))return'';var n=new Date();return d.toDateString()===n.toDateString()?d.toLocaleTimeString('en-IN',{hour:'2-digit',minute:'2-digit'}):d.toLocaleDateString('en-IN',{day:'2-digit',month:'short'});}catch(e){return''}}

    function loadThreads(){
        var q=encodeURIComponent(search.value.trim());
        fetch(EP+'?action=threads&q='+q,{credentials:'same-origin'}).then(r=>r.json()).then(d=>{
            if(!d||!d.ok){ list.innerHTML='<div class="msg-empty" style="padding:30px 16px;">'+((d&&d.message)||'Error')+'</div>'; return; }
            setDot(d.unread);
            threadsCanDelete=!!d.can_delete;
            var all=d.threads||[];
            var arr=all.filter(function(t){
                if(curFilter==='unread') return t.unread>0;
                if(curFilter==='online') return !!t.online;
                if(curFilter==='closed') return !!t.closed;
                return true;
            });
            if(!arr.length){ list.innerHTML='<div class="msg-empty" style="padding:30px 16px;">'+(all.length?'No '+curFilter+' conversations.':'No conversations yet.')+'</div>'; return; }
            d={threads:arr,unread:d.unread,can_delete:d.can_delete,ok:true};
            if(!d.threads.length){ list.innerHTML='<div class="msg-empty" style="padding:30px 16px;">No conversations yet.</div>'; return; }
            list.innerHTML=d.threads.map(function(t){
                var more=threadsCanDelete?'<button class="msg-row-more" data-app="'+esc(t.app_id)+'" data-name="'+esc(t.name)+'" title="Options"><i class="bx bx-dots-vertical-rounded"></i></button>':'';
                var av=t.avatar?'<div class="av"><img src="'+esc(t.avatar)+'" alt="" onerror="this.parentNode.textContent=\''+esc(ini(t.name))+'\'"></div>':'<div class="av">'+esc(ini(t.name))+'</div>';
                return '<div class="msg-row'+(t.app_id===curApp?' active':'')+'" data-app="'+esc(t.app_id)+'" data-name="'+esc(t.name)+'" data-avatar="'+esc(t.avatar||'')+'">'+
                    av+
                    '<div class="mid"><div class="nm"><span class="nmtext">'+esc(t.name)+'</span>'+(t.online?'<span class="dotonline" title="Online"></span>':'<span class="dotoffline" title="Offline"></span>')+'</div><div class="pv">'+esc(t.preview||'')+'</div></div>'+
                    '<div class="rt"><div class="tm">'+fmtShort(t.at)+'</div>'+(t.unread>0?'<span class="ub">'+t.unread+'</span>':'')+(t.closed?'<span class="msg-closed-tag">Closed</span>':'')+'</div>'+more+'</div>';
            }).join('');
            list.querySelectorAll('.msg-row').forEach(function(r){
                r.addEventListener('click',function(){ openThread(r.dataset.app, r.dataset.name, r.dataset.avatar); });
            });
            list.querySelectorAll('.msg-row-more').forEach(function(b){
                b.addEventListener('click',function(e){ e.stopPropagation(); openRowMenu(b); });
            });
        }).catch(()=>{});
    }
    function applyTicks(){
        thread.querySelectorAll('.msg-b.staff[data-id]').forEach(function(el){
            var id=parseInt(el.getAttribute('data-id'),10), tk=el.querySelector('.msg-tick'); if(!tk)return;
            if(id<=seenUpto){ tk.className='msg-tick seen'; tk.innerHTML='&#10003;&#10003;'; }
            else { tk.className='msg-tick sent'; tk.innerHTML='&#10003;'; }
        });
    }
    function buildMsgEl(m){
        if(m.sender==='system'){ var sl=document.createElement('div'); sl.className='msg-sysline'; sl.textContent=m.body||'Chat closed — marked resolved'; return sl; }
        var staff=(m.sender==='staff'); var div=document.createElement('div'); div.className='msg-b '+(staff?'staff':'merchant'); div.setAttribute('data-id',m.id);
        var h=''; if(m.label) h+='<span class="who">'+esc(m.label)+'</span>';
        if(m.body) h+=esc(m.body).replace(/\n/g,'<br>');
        if(m.attach_url){ if(m.attach_type==='image'){ h+='<img class="ch-img" src="'+esc(m.attach_url)+'" style="cursor:zoom-in">'; }
            else { h+='<a class="doc" href="'+esc(m.attach_url)+'" target="_blank" rel="noopener"><i class="bx bxs-file"></i> '+esc(m.attach_name||'Document')+'</a>'; } }
        h+='<span class="mt">'+fmt(m.at)+(staff?'<span class="msg-tick sent">&#10003;</span>':'')+'</span>';
        div.innerHTML=h; return div;
    }
    function renderMsgs(msgs){
        if(!msgs||!msgs.length){ applyTicks(); return; }
        if(thread.querySelector('.msg-empty')) thread.innerHTML='';
        msgs.forEach(function(m){ if(m.id<=lastId)return; lastId=m.id;
            if(firstId===0||m.id<firstId) firstId=m.id;
            thread.appendChild(buildMsgEl(m));
        });
        applyTicks();
        thread.scrollTop=thread.scrollHeight;
    }
    function showOlderBtn(){
        if(document.getElementById('msgOlderBtn')) return;
        var b=document.createElement('button'); b.id='msgOlderBtn'; b.className='msg-older-btn'; b.textContent='Load earlier messages';
        b.addEventListener('click',loadOlder);
        thread.insertBefore(b, thread.firstChild);
    }
    function loadOlder(){
        if(!curApp||!firstId) return;
        var b=document.getElementById('msgOlderBtn'); if(b){ b.textContent='Loading…'; b.disabled=true; }
        var prevH=thread.scrollHeight, prevTop=thread.scrollTop;
        fetch(EP+'?action=older&app_id='+encodeURIComponent(curApp)+'&before='+firstId,{credentials:'same-origin'})
            .then(r=>r.json()).then(d=>{
                if(!d||!d.ok){ if(b){b.textContent='Load earlier messages';b.disabled=false;} return; }
                var anchor=document.getElementById('msgOlderBtn');
                (d.messages||[]).forEach(function(m){ if(firstId===0||m.id<firstId) firstId=m.id;
                    thread.insertBefore(buildMsgEl(m), anchor ? anchor.nextSibling : thread.firstChild); });
                applyTicks();
                thread.scrollTop = prevTop + (thread.scrollHeight - prevH); /* keep position */
                if(d.has_more){ if(b){ b.textContent='Load earlier messages'; b.disabled=false; } }
                else if(b){ b.remove(); }
            }).catch(()=>{ if(b){b.textContent='Load earlier messages';b.disabled=false;} });
    }
    function setOnline(on){ if(onlineDot) onlineDot.style.display=on?'block':'none';
        var sub=document.getElementById('msgCSub'); }
    function loadThread(){ if(!curApp)return;
        fetch(EP+'?action=fetch&app_id='+encodeURIComponent(curApp)+'&after='+lastId,{credentials:'same-origin'})
            .then(r=>r.json()).then(d=>{ if(!d||!d.ok)return;
                var ld=document.getElementById('msgLoading'); if(ld) ld.remove();
                if(typeof d.seen_upto!=='undefined') seenUpto=d.seen_upto;
                setOnline(!!d.online);
                var sub=document.getElementById('msgCSub');
                if(sub) sub.innerHTML='#'+esc(curApp)+' · '+(d.online?'<span style="color:#16a34a;font-weight:700;">Online</span>':'<span style="color:#94a3b8;">Offline</span>')+(d.status==='closed'?' · <span style="color:#94a3b8;">Closed</span>':'');
                renderMsgs(d.messages);
                if(!threadInit){ threadInit=true; if((d.messages||[]).length>=30) showOlderBtn(); }
                setPeerTyping(!!d.peer_typing);
            }).catch(()=>{});
    }
    function setPeerTyping(on){
        var t=document.getElementById('msgPeerTyping');
        if(on){ if(!t){ t=document.createElement('div'); t.id='msgPeerTyping'; t.className='msg-typing peer'; t.innerHTML='<span></span><span></span><span></span>'; }
            thread.appendChild(t); thread.scrollTop=thread.scrollHeight; }
        else if(t){ t.remove(); }
    }
    function setClosedLine(isClosed){
        var ex=document.getElementById('msgClosedLine');
        if(isClosed){
            if(!ex){ ex=document.createElement('div'); ex.id='msgClosedLine'; ex.className='msg-sysline'; ex.textContent='Chat closed — marked resolved'; }
            thread.appendChild(ex); /* keep it pinned at the bottom */
        } else if(ex){ ex.remove(); }
    }
    function openThread(app,name,avatar){
        curApp=app; curName=name||app; lastId=0; firstId=0; threadInit=false; seenUpto=0; pendingFile=null; if(chip)chip.style.display='none';
        thread.innerHTML='<div class="msg-loading" id="msgLoading"><span></span><span></span><span></span></div>';
        head.style.display='flex'; foot.style.display='flex'; panel.classList.add('show-chat');
        var cav=document.getElementById('msgCAv');
        cav.innerHTML=(avatar?'<img src="'+esc(avatar)+'" alt="" onerror="this.outerHTML=\''+esc(ini(curName))+'\'">':esc(ini(curName)))+'<span class="msg-online-dot" id="msgOnline" style="display:none;"></span>';
        onlineDot=document.getElementById('msgOnline');
        document.getElementById('msgCName').textContent=curName;
        document.getElementById('msgCSub').textContent='#'+app;
        info.classList.remove('open');
        list.querySelectorAll('.msg-row').forEach(r=>r.classList.toggle('active', r.dataset.app===app));
        loadThread(); if(!window.EventSource) startPoll();   /* SSE ho to global stream refresh karta hai */
        setTimeout(()=>txt.focus(),150);
        loadThreads();  /* refresh unread badges */
    }
    function startPoll(){ stopPoll(); pollT=setInterval(function(){ loadThread(); },4000); }
    function stopPoll(){ if(pollT){clearInterval(pollT);pollT=null;} }
    /* 🔴 LIVE (SSE) — open thread ka naya message aate hi turant loadThread(); poll fallback */
    var es=null;
    function startStream(app){
        if(!window.EventSource || !app) return;
        stopStream();
        try{
            es=new EventSource('ajax_admin/chat_stream.php?app_id='+encodeURIComponent(app)+'&after='+lastId);
            es.onopen=function(){ stopPoll(); };                       // SSE up → 4s message poll BAND
            es.addEventListener('message',function(){ loadThread(); }); // instant fetch+render
            es.onerror=function(){ startPoll(); };                     // SSE fail → poll fallback
        }catch(e){ startPoll(); }
    }
    function stopStream(){ if(es){ try{es.close();}catch(e){} es=null; } }
    function setDot(n){ var show=(n>0)?'':'none';
        if(dot) dot.style.display=(n>0)?'block':'none';
        if(navBadge) navBadge.style.display=(n>0)?'inline-block':'none'; }

    var threadsT=null;
    function openPanel(){ open=true; ov.classList.add('open'); loadThreads();
        startGlobalStream();   /* 🔴 SSE panel khulne pe hi start */
        /* SSE nahi to hi fallback interval */
        if(!window.EventSource){ if(threadsT) clearInterval(threadsT); threadsT=setInterval(function(){ if(open && !document.hidden) loadThreads(); },15000); } }
    function closePanel(){ open=false; ov.classList.remove('open'); stopPoll(); stopStream(); stopGlobalStream(); if(threadsT){clearInterval(threadsT);threadsT=null;} }  /* panel band → SSE + sab band */
    if(btn) btn.addEventListener('click',function(e){ e.preventDefault(); openPanel(); });
    if(navBtn) navBtn.addEventListener('click',function(e){ e.preventDefault(); openPanel(); });
    closeB.addEventListener('click',closePanel);
    ov.addEventListener('click',function(e){ if(e.target===ov) closePanel(); });
    document.addEventListener('keydown',function(e){ if(e.key==='Escape'&&open) closePanel(); });
    if(backB) backB.addEventListener('click',function(){ panel.classList.remove('show-chat'); });

    var sBuf=null; search.addEventListener('input',function(){ clearTimeout(sBuf); sBuf=setTimeout(loadThreads,250); });

    /* inbox filter bar */
    var fbar=document.getElementById('msgFilterBar');
    if(fbar) fbar.querySelectorAll('button').forEach(function(b){
        b.addEventListener('click',function(){
            curFilter=b.getAttribute('data-f')||'all';
            fbar.querySelectorAll('button').forEach(function(x){x.classList.toggle('active',x===b);});
            loadThreads();
        });
    });

    /* typing ping (throttled) — tells the merchant "support is typing" */
    var typingPingAt=0;
    function pingTyping(){ if(!curApp)return; var now=Date.now(); if(now-typingPingAt<2500)return; typingPingAt=now;
        var fd=new FormData(); fd.append('action','typing'); fd.append('app_id',curApp);
        fetch(EP,{method:'POST',body:fd,credentials:'same-origin'}).catch(()=>{}); }

    /* ---- Start a new chat ---- */
    var newBtn=document.getElementById('msgNewBtn'), newBox=document.getElementById('msgNewBox'),
        newCancel=document.getElementById('msgNewCancel'), newSearch=document.getElementById('msgNewSearch'),
        newResults=document.getElementById('msgNewResults'), nBuf=null;
    function showNew(){ if(!newBox)return; newBox.style.display='block'; newResults.innerHTML='<div class="msg-empty" style="padding:14px;">Type to search a merchant…</div>'; newSearch.value=''; setTimeout(function(){newSearch.focus();},80); }
    function hideNew(){ if(newBox) newBox.style.display='none'; }
    function runSearch(){
        var q=newSearch.value.trim();
        if(q.length<2){ newResults.innerHTML='<div class="msg-empty" style="padding:14px;">Type at least 2 characters…</div>'; return; }
        newResults.innerHTML='<div class="msg-empty" style="padding:14px;">Searching…</div>';
        fetch(EP+'?action=search&q='+encodeURIComponent(q),{credentials:'same-origin'}).then(r=>r.json()).then(d=>{
            if(!d||!d.ok){ newResults.innerHTML='<div class="msg-empty" style="padding:14px;">'+((d&&d.message)||'Error')+'</div>'; return; }
            if(!d.results.length){ newResults.innerHTML='<div class="msg-empty" style="padding:14px;">No merchant found.</div>'; return; }
            newResults.innerHTML=d.results.map(function(x){
                return '<div class="msg-newrow" data-app="'+esc(x.app_id)+'" data-name="'+esc(x.name)+'" style="display:flex;align-items:center;gap:10px;padding:9px 10px;border-radius:9px;cursor:pointer;">'+
                    '<div class="av" style="width:34px;height:34px;border-radius:9px;background:#2563eb;color:#fff;display:grid;place-items:center;font-weight:800;font-size:13px;flex:0 0 auto;">'+esc(ini(x.name))+'</div>'+
                    '<div style="min-width:0;"><div style="font-weight:700;font-size:13px;color:#0f172a;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">'+esc(x.name)+'</div>'+
                    '<div style="font-size:11px;color:#64748b;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">#'+esc(x.app_id)+(x.sub?'  ·  '+esc(x.sub):'')+'</div></div></div>';
            }).join('');
            newResults.querySelectorAll('.msg-newrow').forEach(function(row){
                row.addEventListener('mouseenter',function(){row.style.background='#eef4ff';});
                row.addEventListener('mouseleave',function(){row.style.background='';});
                row.addEventListener('click',function(){ hideNew(); panel.classList.add('show-chat'); openThread(row.dataset.app,row.dataset.name); });
            });
        }).catch(()=>{ newResults.innerHTML='<div class="msg-empty" style="padding:14px;">Network error</div>'; });
    }
    if(newBtn) newBtn.addEventListener('click',function(){ if(newBox && newBox.style.display==='block') hideNew(); else showNew(); });
    if(newCancel) newCancel.addEventListener('click',hideNew);
    if(newSearch) newSearch.addEventListener('input',function(){ clearTimeout(nBuf); nBuf=setTimeout(runSearch,300); });

    /* ---- per-thread 3-dot menu (delete) ---- */
    var rowMenu=document.createElement('div');
    rowMenu.id='msgRowMenu';
    rowMenu.style.cssText='position:fixed;z-index:100000;display:none;background:#fff;border:1px solid #e5e7eb;border-radius:10px;box-shadow:0 10px 30px rgba(15,23,42,.18);min-width:160px;overflow:hidden;font-size:13px;';
    rowMenu.innerHTML='<button id="msgRowDelete" style="display:flex;align-items:center;gap:8px;width:100%;text-align:left;background:#fff;border:0;cursor:pointer;padding:11px 14px;color:#dc2626;font-weight:700;"><i class="bx bx-trash"></i> Delete chat</button>';
    document.body.appendChild(rowMenu);
    var menuApp=null, menuName='';
    function openRowMenu(b){
        menuApp=b.dataset.app; menuName=b.dataset.name||menuApp;
        var r=b.getBoundingClientRect();
        rowMenu.style.display='block';
        var top=r.bottom+4, left=r.right-160;
        if(left<8) left=8;
        if(top+60>window.innerHeight) top=r.top-60;
        rowMenu.style.top=top+'px'; rowMenu.style.left=left+'px';
    }
    function closeRowMenu(){ rowMenu.style.display='none'; menuApp=null; }
    document.addEventListener('click',function(e){ if(rowMenu.style.display==='block' && !rowMenu.contains(e.target) && !e.target.closest('.msg-row-more')) closeRowMenu(); });
    document.getElementById('msgRowDelete').addEventListener('click',function(){
        if(!menuApp) return; var app=menuApp, nm=menuName; closeRowMenu();
        if(!confirm('Permanently delete this chat with "'+nm+'"?\nAll messages will be removed from the database. This cannot be undone.')) return;
        var fd=new FormData(); fd.append('action','delete_thread'); fd.append('app_id',app);
        fetch(EP,{method:'POST',body:fd,credentials:'same-origin'}).then(r=>r.json()).then(d=>{
            if(d&&d.ok){
                if(curApp===app){ curApp=null; stopPoll(); thread.innerHTML='<div class="msg-empty">Select a conversation to start chatting.</div>'; head.style.display='none'; foot.style.display='none'; panel.classList.remove('show-chat'); }
                loadThreads();
            } else alert((d&&d.message)||'Failed');
        }).catch(()=>alert('Network error'));
    });

    function showTyping(){ var t=document.getElementById('msgTyping'); if(!t){ t=document.createElement('div'); t.id='msgTyping'; t.className='msg-typing'; t.innerHTML='<span></span><span></span><span></span>'; thread.appendChild(t); thread.scrollTop=thread.scrollHeight; } }
    function hideTyping(){ var t=document.getElementById('msgTyping'); if(t) t.remove(); }
    function doSend(){ var b=txt.value.trim(); if((!b&&!pendingFile)||!curApp)return; send.disabled=true; showTyping();
        var fd=new FormData(); fd.append('action','send'); fd.append('app_id',curApp); fd.append('body',b);
        if(pendingFile) fd.append('file',pendingFile);
        fetch(EP,{method:'POST',body:fd,credentials:'same-origin'}).then(r=>r.json()).then(d=>{ send.disabled=false; hideTyping();
            if(d&&d.ok){ txt.value=''; txt.style.height='auto'; pendingFile=null; if(fileInp)fileInp.value=''; if(chip)chip.style.display='none'; loadThread(); } else alert((d&&d.message)||'Failed'); })
            .catch(()=>{ send.disabled=false; hideTyping(); alert('Network error'); });
    }
    send.addEventListener('click',doSend);
    txt.addEventListener('keydown',function(e){ if(e.key==='Enter'&&!e.shiftKey){ e.preventDefault(); doSend(); } });
    txt.addEventListener('input',function(){ this.style.height='auto'; this.style.height=Math.min(this.scrollHeight,90)+'px'; pingTyping(); });

    /* attach (admin can send images/documents too) */
    if(attach){ attach.addEventListener('click',()=>fileInp.click());
        fileInp.addEventListener('change',function(){ pendingFile=fileInp.files[0]||null;
            if(pendingFile){ chipName.textContent=pendingFile.name; chip.style.display='flex'; } });
        chipRm.addEventListener('click',function(){ pendingFile=null; fileInp.value=''; chip.style.display='none'; });
    }
    /* close (resolve) chat session */
    if(closeChat) closeChat.addEventListener('click',function(){ if(!curApp)return;
        if(!confirm('Close this chat? The merchant will get a fresh chat box next time. Full history stays in your records.')) return;
        var fd=new FormData(); fd.append('action','close'); fd.append('app_id',curApp);
        fetch(EP,{method:'POST',body:fd,credentials:'same-origin'}).then(r=>r.json()).then(d=>{
            if(d&&d.ok){ loadThread(); loadThreads(); thread.scrollTop=thread.scrollHeight; }
            else alert((d&&d.message)||'Failed'); }).catch(()=>alert('Network error'));
    });
    /* image lightbox */
    thread.addEventListener('click',function(e){ var im=e.target.closest('img.ch-img'); if(im&&lb){ lbImg.src=im.src; lb.classList.add('open'); } });
    if(lb) lb.addEventListener('click',function(){ lb.classList.remove('open'); lbImg.src=''; });

    infoBtn.addEventListener('click',function(){
        if(!curApp)return; info.classList.add('open'); infoBody.innerHTML='<div class="msg-empty">Loading…</div>';
        fetch(EP+'?action=merchant_info&app_id='+encodeURIComponent(curApp),{credentials:'same-origin'})
            .then(r=>r.json()).then(d=>{ if(!d||!d.ok){infoBody.innerHTML='<div class="msg-empty">No info</div>';return;}
                var i=d.info, rows=[
                    ['Business',i.business],['Application ID',i.app_id],['Merchant ID',i.merchant_id],
                    ['Entity',i.entity],['Status',i.status],['Username',i.username],['Email',i.email],['Phone',i.phone],
                    ['GSTIN',i.gstin],['Business PAN',i.pan],['KYC',i.kyc],['Documents',i.docs],['Bank',i.bank]];
                infoBody.innerHTML=rows.map(function(r){ var v=(r[1]||'').toString().trim()||'—';
                    return '<div class="msg-info-row"><span class="k">'+esc(r[0])+'</span><span class="v">'+esc(v)+'</span></div>'; }).join('')+
                    '<a href="merchants/merchant_application.php?id='+encodeURIComponent(i.app_id)+'" target="_blank" style="display:block;margin-top:14px;text-align:center;background:#eff4ff;color:#1d4ed8;font-weight:800;font-size:12.5px;padding:10px;border-radius:10px;text-decoration:none;">Open full application →</a>';
            }).catch(()=>{ infoBody.innerHTML='<div class="msg-empty">Error</div>'; });
    });
    infoClose.addEventListener('click',function(){ info.classList.remove('open'); });

    /* background unread poll for the blinking dot */
    function pollUnread(){ fetch(EP+'?action=unread',{credentials:'same-origin'}).then(r=>r.json()).then(d=>{ if(d&&d.ok) setDot(d.unread); }).catch(()=>{}); }

    /* 🔴 SSE — SIRF jab chat panel khula ho tab chalta hai; band karte hi stop.
       (GLOBAL stream: koi bhi thread me activity => badge + inbox + open chat refresh) */
    var ges=null;
    function startGlobalStream(){
        if(!window.EventSource || ges) return;
        try{
            ges=new EventSource('ajax_admin/chat_stream.php');
            ges.addEventListener('message', function(){
                pollUnread();
                if(open){ loadThreads(); if(curApp) loadThread(); }
            });
        }catch(e){}
    }
    function stopGlobalStream(){ if(ges){ try{ges.close();}catch(e){} ges=null; } }
    pollUnread();   // sirf ek baar (load pe badge dikhane ke liye) — uske baad kuch nahi jab tak panel na khule
})();
</script>
<?php endif; ?>
