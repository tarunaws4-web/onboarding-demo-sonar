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

    /* Sticky header */
    .sidebar-header {
        flex-shrink: 0;
        padding: 18px 18px 14px;
        border-bottom: 1px solid var(--sb-line);
        display: flex;
        align-items: center;
        justify-content: space-between;
        background: linear-gradient(180deg, #ffffff 0%, #fafbfc 100%);
    }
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

    /* ============ TOP HEADER ============ */
    header {
        backdrop-filter: blur(20px);
        background: rgba(255, 255, 255, 0.85) !important;
        border-bottom: 1px solid var(--sb-line);
    }
    .topbar { z-index: 2000; }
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

    @media (max-width: 768px) {
        .sidebar-wrapper { box-shadow: 0 10px 40px rgba(0, 0, 0, 0.10); height: 100vh; }
        .topbar-search { display: none; }
    }
</style>


<div class="wrapper">

    <!-- ========== SIDEBAR ========== -->
    <div class="sidebar-wrapper">

        <!-- Sticky TOP: logo -->
        <div class="sidebar-header">
            <div class="logo-wrap">
                <img src="assets/images/imoneypaylogo.png" class="logo-icon" alt="iMoneyPG">
            </div>
            <div class="toggle-icon"><i class='bx bx-arrow-back'></i></div>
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
                        <div class="menu-title">Rejected Applications</div>
                    </a>
                </li>
                <?php endif; ?>
                <?php if ($__can('view_logs')): ?>
                <li>
                    <a href="logs_view.php" class="<?= isActive('logs_view.php', $__currentPage) ?>">
                        <div class="parent-icon"><i class='bx bx-file-find'></i></div>
                        <div class="menu-title">Application Logs</div>
                        <span class="nav-badge">NEW</span>
                    </a>
                </li>
                <?php endif; ?>
                <?php if ($__can('view_security')): ?>
                <li>
                    <a href="security_view.php" class="<?= isActive('security_view.php', $__currentPage) ?>">
                        <div class="parent-icon"><i class='bx bx-shield-quarter'></i></div>
                        <div class="menu-title">Security Center</div>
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
                <?php if ($__can('view_channels')): ?>
                <li>
                    <a href="channels.php" class="<?= isActive('channels.php', $__currentPage) ?>">
                        <div class="parent-icon"><i class='bx bx-broadcast'></i></div>
                        <div class="menu-title">Channel Partners</div>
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

                        <li class="nav-item dark-mode d-none d-sm-flex">
                            <a class="nav-link topbar-icon-btn dark-mode-icon" href="javascript:;">
                                <i class='bx bx-moon'></i>
                            </a>
                        </li>

                        <li class="nav-item">
                            <a class="nav-link topbar-icon-btn" href="javascript:;" title="Notifications">
                                <i class='bx bx-bell'></i>
                                <span class="notif-dot"></span>
                            </a>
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

    box.addEventListener('click', function () {
        menu.classList.toggle('show');
    });
    document.addEventListener('click', function (e) {
        if (!box.contains(e.target)) menu.classList.remove('show');
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') menu.classList.remove('show');
    });
})();
</script>
