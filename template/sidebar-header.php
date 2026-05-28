<?php
/* current page detection for active highlighting */
$__currentPage = basename($_SERVER['PHP_SELF'] ?? '');
function isActive($file, $cur) {
    return $cur === $file ? 'is-active' : '';
}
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

    /* ============ SIDEBAR ============ */
    .sidebar-wrapper {
        background: var(--sb-bg);
        border-right: 1px solid var(--sb-line);
        box-shadow: 4px 0 30px rgba(11, 18, 32, 0.04);
    }

    .sidebar-header {
        padding: 22px 18px 16px;
        border-bottom: 1px solid var(--sb-line);
        display: flex;
        align-items: center;
        justify-content: space-between;
    }
    .sidebar-header .logo-icon {
        height: 28px;
        width: auto;
        transition: 0.3s ease;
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

    /* Section labels */
    .nav-section-label {
        padding: 16px 22px 6px;
        font-size: 10px;
        font-weight: 700;
        letter-spacing: 1.5px;
        text-transform: uppercase;
        color: #94a3b8;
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
    .metismenu a .menu-title {
        flex: 1;
    }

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
    .metismenu .mm-active > a > i {
        color: #fff !important;
    }

    /* Trash special */
    .nav-trash a {
        color: #dc2626 !important;
    }
    .nav-trash a:hover {
        background: #fef2f2 !important;
        color: #b91c1c !important;
    }
    .nav-trash a > i {
        color: #ef4444 !important;
    }
    .nav-trash a.is-active {
        background: linear-gradient(135deg, #ef4444, #dc2626) !important;
        color: #fff !important;
        box-shadow: 0 8px 20px rgba(239, 68, 68, 0.30) !important;
    }
    .nav-trash a.is-active > i { color: #fff !important; }

    /* Rejected Application special */
    .nav-rejected a {
        color: #b45309 !important;
    }
    .nav-rejected a:hover {
        background: #fffbeb !important;
        color: #92400e !important;
    }
    .nav-rejected a > i {
        color: #f59e0b !important;
    }
    .nav-rejected a.is-active {
        background: linear-gradient(135deg, #f59e0b, #d97706) !important;
        color: #fff !important;
        box-shadow: 0 8px 20px rgba(245, 158, 11, 0.30) !important;
    }
    .nav-rejected a.is-active > i { color: #fff !important; }
    .nav-rejected .nav-badge {
        background: #fef3c7;
        color: #b45309;
    }
    .nav-rejected a.is-active .nav-badge {
        background: rgba(255,255,255,0.25);
        color: #fff;
    }

    /* Badge on items */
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

    /* Sidebar bottom — profile card */
    .sidebar-bottom {
        padding: 14px;
        margin: 16px 12px 12px;
        border-radius: 14px;
        background: linear-gradient(135deg, #f8fafc, #eff6ff);
        border: 1px solid #e0e7ff;
    }
    .sidebar-bottom-title {
        font-size: 11px;
        font-weight: 700;
        color: #1d4ed8;
        text-transform: uppercase;
        letter-spacing: 0.6px;
        margin-bottom: 4px;
    }
    .sidebar-bottom-desc {
        font-size: 11.5px;
        color: var(--sb-muted);
        line-height: 1.4;
        margin-bottom: 10px;
    }
    .sidebar-bottom-btn {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 7px 12px;
        background: linear-gradient(135deg, #3b82f6, #1d4ed8);
        color: #fff !important;
        font-size: 11.5px;
        font-weight: 600;
        border-radius: 8px;
        text-decoration: none !important;
        box-shadow: 0 4px 12px rgba(59,130,246,0.30);
    }
    .sidebar-bottom-btn:hover {
        transform: translateY(-1px);
        box-shadow: 0 6px 16px rgba(59,130,246,0.40);
    }

    /* ============ TOP HEADER ============ */
    header {
        backdrop-filter: blur(20px);
        background: rgba(255, 255, 255, 0.85) !important;
        border-bottom: 1px solid var(--sb-line);
    }
    .topbar { z-index: 2000; }
    .navbar {
        padding: 12px 24px !important;
    }

    /* search bar in topbar */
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

    /* topbar icon buttons */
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

    /* ============ USER PROFILE ============ */
    .user-box { position: relative; z-index: 3000; }
    .user-box > a {
        background: #fff !important;
        padding: 5px 14px 5px 5px !important;
        border-radius: 100px !important;
        border: 1px solid var(--sb-line) !important;
        box-shadow: 0 4px 14px rgba(0, 0, 0, 0.04) !important;
        transition: 0.2s ease !important;
        text-decoration: none !important;
    }
    .user-box > a:hover {
        background: #f8fafc !important;
        transform: translateY(-1px);
        border-color: #cbd5e1 !important;
    }
    .user-img {
        width: 34px !important;
        height: 34px !important;
        border-radius: 50% !important;
        border: 2px solid #e0e7ff !important;
    }
    .user-name {
        font-weight: 700 !important;
        font-size: 13px !important;
        color: var(--sb-ink) !important;
        margin: 0 !important;
        line-height: 1.2;
    }
    .designattion {
        font-size: 11px !important;
        color: var(--sb-muted) !important;
        margin: 0 !important;
        line-height: 1.2;
    }

    /* Dropdown */
    .user-box .dropdown-menu {
        border-radius: 14px !important;
        border: 1px solid var(--sb-line) !important;
        box-shadow: 0 20px 50px rgba(11, 18, 32, 0.12) !important;
        padding: 8px !important;
        animation: dropdownFade 0.25s ease;
        z-index: 9999;
        min-width: 220px;
        margin-top: 8px !important;
    }
    @keyframes dropdownFade {
        from { opacity: 0; transform: translateY(10px); }
        to   { opacity: 1; transform: translateY(0); }
    }
    .dropdown-item {
        border-radius: 10px !important;
        padding: 9px 12px !important;
        font-size: 13.5px !important;
        font-weight: 500 !important;
        color: #334155 !important;
        display: flex !important;
        align-items: center;
        gap: 10px;
        transition: 0.15s;
    }
    .dropdown-item i { font-size: 17px; color: #64748b; }
    .dropdown-item:hover {
        background: #f1f5f9 !important;
        color: var(--sb-ink) !important;
    }
    .dropdown-item:hover i { color: var(--sb-brand); }
    .dropdown-item.logout-item:hover {
        background: #fef2f2 !important;
        color: #b91c1c !important;
    }
    .dropdown-item.logout-item:hover i { color: #ef4444; }

    /* Dark mode toggle */
    .dark-mode-icon {
        font-size: 20px;
        transition: 0.3s ease;
    }
    .dark-mode-icon:hover {
        transform: rotate(20deg);
    }

    /* ============ MOBILE ============ */
    @media (max-width: 768px) {
        .sidebar-wrapper {
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.10);
        }
        .topbar-search { display: none; }
    }
</style>


<div class="wrapper">

    <!-- ========== SIDEBAR ========== -->
    <div class="sidebar-wrapper" data-simplebar="true">

        <div class="sidebar-header">
            <img src="assets/images/imoneypaylogo.png" class="logo-icon" alt="iMoneyPG">
            <div class="toggle-icon"><i class='bx bx-arrow-back'></i></div>
        </div>

        <!-- Section: MAIN -->
        <div class="nav-section-label">Main</div>
        <ul class="metismenu">
            <li>
                <a href="merchants-list.php" class="<?= isActive('merchants-list.php', $__currentPage) ?>">
                    <div class="parent-icon"><i class='bx bx-grid-alt'></i></div>
                    <div class="menu-title">Merchants</div>
                </a>
            </li>

            <?php if (isset($_SESSION['user']) && $_SESSION['user']['role'] === 'admin'): ?>
            <li>
                <a href="merchants_info.php" class="<?= isActive('merchants_info.php', $__currentPage) ?>">
                    <div class="parent-icon"><i class='bx bx-user-pin'></i></div>
                    <div class="menu-title">Merchant Sessions</div>
                </a>
            </li>
            <?php endif; ?>
        </ul>

        <?php if (isset($_SESSION['user']) && $_SESSION['user']['role'] === 'admin'): ?>

        <!-- Section: ADMINISTRATION -->
        <div class="nav-section-label">Administration</div>
        <ul class="metismenu">
            <li>
                <a href="user.php" class="<?= isActive('user.php', $__currentPage) ?>">
                    <div class="parent-icon"><i class='bx bx-user'></i></div>
                    <div class="menu-title">Admin List</div>
                </a>
            </li>
            <li>
                <a href="admin_register.php" class="<?= isActive('admin_register.php', $__currentPage) ?>">
                    <div class="parent-icon"><i class='bx bx-user-plus'></i></div>
                    <div class="menu-title">Add Access</div>
                </a>
            </li>
            <li>
                <a href="audit/view_audit.php" target="_blank">
                    <div class="parent-icon"><i class='bx bx-history'></i></div>
                    <div class="menu-title">Change Logs</div>
                    <span class="nav-badge">NEW</span>
                </a>
            </li>
            <li class="nav-rejected">
                <a href="rejected_application.php" class="<?= isActive('rejected_application.php', $__currentPage) ?>">
                    <div class="parent-icon"><i class='bx bx-x-circle'></i></div>
                    <div class="menu-title">Inactive Applications</div>
                </a>
            </li>
            <li>
                <a href="logs_view.php" class="<?= isActive('logs_view.php', $__currentPage) ?>">
                    <div class="parent-icon"><i class='bx bx-file-find'></i></div>
                    <div class="menu-title">View Logs</div>
                    <span class="nav-badge">NEW</span>
                </a>
            </li>
        </ul>

        <?php endif; ?>

        <!-- Section: OTHER -->
        <div class="nav-section-label">Other</div>
        <ul class="metismenu">
            <li>
                <a href="https://www.imoneypay.in/contact-us" target="_blank">
                    <div class="parent-icon"><i class='bx bx-support'></i></div>
                    <div class="menu-title">Support</div>
                </a>
            </li>

            <?php if (isset($_SESSION['user']) && $_SESSION['user']['role'] === 'admin'): ?>
            <li class="nav-trash">
                <a href="trash.php" class="<?= isActive('trash.php', $__currentPage) ?>">
                    <div class="parent-icon"><i class='bx bx-trash'></i></div>
                    <div class="menu-title">Trash</div>
                </a>
            </li>
            <?php endif; ?>
        </ul>

        <!-- Bottom profile card -->
        <?php if (isset($_SESSION['user']) && $_SESSION['user']['role'] === 'admin'): ?>
        <div class="sidebar-bottom">
            <div class="sidebar-bottom-title">🛡 Admin Console</div>
            <div class="sidebar-bottom-desc">
                Manage merchants &amp; track all changes from one place.
            </div>
            <a href="audit/view_audit.php" target="_blank" class="sidebar-bottom-btn">
                View Audit <i class='bx bx-right-arrow-alt'></i>
            </a>
        </div>
        <?php endif; ?>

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

                <!-- User profile -->
                <div class="user-box dropdown px-2" style="z-index:1000">
                    <a class="d-flex align-items-center nav-link dropdown-toggle gap-3 dropdown-toggle-nocaret" href="#"
                        role="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <img src="assets/images/user.webp" class="user-img" alt="user avatar">
                        <div class="user-info d-none d-sm-block">
                            <p class="user-name mb-0">
                                <?= isset($_SESSION['user']['username']) ? htmlspecialchars($_SESSION['user']['username']) : 'Guest' ?>
                            </p>
                            <p class="designattion mb-0">
                                <?= isset($_SESSION['user']['role']) ? ucfirst(htmlspecialchars($_SESSION['user']['role'])) : 'Unknown' ?>
                            </p>
                        </div>
                    </a>
                    <ul class="dropdown-menu dropdown-menu-end" style="z-index:1000 !important">
                        <li>
                            <a class="dropdown-item" href="index.php">
                                <i class='bx bx-home-circle'></i><span>Onboarding</span>
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item" href="merchants-list.php">
                                <i class='bx bx-grid-alt'></i><span>Dashboard</span>
                            </a>
                        </li>
                        <li><hr class="dropdown-divider"></li>
                        <li>
                            <a class="dropdown-item logout-item" href="logout.php">
                                <i class='bx bx-log-out-circle'></i><span>Logout</span>
                            </a>
                        </li>
                    </ul>
                </div>

            </nav>
        </div>
    </header>
    <!-- end header -->
