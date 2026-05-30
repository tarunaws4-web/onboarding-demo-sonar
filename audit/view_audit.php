<?php
/* 🚫 Prevent browser / proxy caching — audit data must always be fresh */
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Cache-Control: post-check=0, pre-check=0', false);
header('Pragma: no-cache');
header('Expires: Sat, 01 Jan 2000 00:00:00 GMT');

include '../db.php';
session_start();
include '../auth/kms/kms_config.php';

function decryptData($data)
{
    if (empty($data))
        return '';

    global $kmsClient;

    $decoded = json_decode(base64_decode($data), true);

    if (!is_array($decoded) || !isset($decoded['key'])) {
        return $data;
    }

    try {
        $result = $kmsClient->decrypt([
            'CiphertextBlob' => base64_decode($decoded['key'])
        ]);

        $plainKey = $result['Plaintext'];

        $decrypted = openssl_decrypt(
            base64_decode($decoded['ciphertext']),
            'aes-256-gcm',
            $plainKey,
            OPENSSL_RAW_DATA,
            base64_decode($decoded['iv']),
            base64_decode($decoded['tag'])
        );

        return $decrypted !== false ? $decrypted : '';

    } catch (Exception $e) {
        return '';
    }
}


/* 🔐 require login + view_audit permission */
if (!isset($_SESSION['user'])) {
    header("Location: ../admin_login.php");
    exit;
}
require_once __DIR__ . '/../lib/permissions_helper.php';
perm_ensure_schema();
require_perm('view_audit', '../merchants-list.php');
$adminname = $_SESSION['user']['username'] ?? '';

$selected_id = trim($_GET['id'] ?? '');
$search = trim($_GET['search'] ?? '');

$merchantQuery = "
    SELECT id, businessname, gstin, pan 
    FROM business_applications
";

if ($search != '') {
    $searchEsc = $mysqli->real_escape_string($search);
    $merchantQuery .= " WHERE 
        businessname LIKE '%$searchEsc%' 
        OR gstin LIKE '%$searchEsc%' 
        OR pan LIKE '%$searchEsc%'
    ";
}

$merchantQuery .= " ORDER BY id DESC";
$merchants = $mysqli->query($merchantQuery);

/* 🔥 Deleted applications — pull from audit_logs PERMANENT_DELETE entries
   that no longer exist in business_applications */
$deletedQuery = "
    SELECT
        a.application_id AS id,
        a.old_value      AS snapshot,
        a.admin_email,
        a.created_at,
        a.ip_address
    FROM audit_logs a
    LEFT JOIN business_applications b ON b.id = a.application_id
    WHERE a.action_type = 'PERMANENT_DELETE'
      AND b.id IS NULL
    ORDER BY a.created_at DESC
";
$deletedMerchants = $mysqli->query($deletedQuery);

$adminname = $_SESSION['user']['username'];
// echo \$username;

$auditResult = null;

if ($selected_id) {
    $stmt = $mysqli->prepare("
        SELECT * FROM audit_logs 
        WHERE application_id = ?
        ORDER BY created_at DESC
    ");
    $stmt->bind_param("s", $selected_id);
    $stmt->execute();
    $auditResult = $stmt->get_result();
}
?>



<!DOCTYPE html>
<html>

<head>
    <!-- 🚫 No-cache meta (browser-level fallback) -->
    <meta http-equiv="Cache-Control" content="no-store, no-cache, must-revalidate, max-age=0">
    <meta http-equiv="Pragma" content="no-cache">
    <meta http-equiv="Expires" content="0">

    <title>Audit Dashboard</title>
    <!-- <link href="dark_theme.css" rel="stylesheet"> -->
    <link rel="icon" href="../assets/images/imoneypayfav.jpg" type="image/png" />
    <link href="../assets/plugins/bs-stepper/css/bs-stepper.css" rel="stylesheet" />

    <!-- loader-->
    <link href="../assets/css/pace.min.css" rel="stylesheet" />
    <script src="../assets/js/pace.min.js"></script>

    <link href="../assets/css/bootstrap.min.css" rel="stylesheet">
    <link href="../assets/css/bootstrap-extended.css" rel="stylesheet">
    <link href="../assets/css/app.css" rel="stylesheet">
    <link href="../assets/css/icons.css" rel="stylesheet">

    <link rel="stylesheet" href="../assets/css/dark-theme.css" />
    <!-- <link rel="stylesheet" href="../assets/css/semi-dark.css" /> -->
    <link rel="stylesheet" href="../assets/css/header-colors.css" />
    <link href="style.css?v=5" rel="stylesheet">


    <style>
        /* ============================================================
           ✨ AUDIT TRAIL — PREMIUM REDESIGN
        ============================================================ */
        :root {
            --aud-bg: #f4f6fb;
            --aud-ink: #0e1726;
            --aud-muted: #64748b;
            --aud-line: #e6eaf2;
            --aud-brand: #3b82f6;
        }
        body { background: var(--aud-bg) !important; }
        .container-box { gap: 16px; padding: 16px; }

        /* SIDEBAR */
        .sidebar {
            border-radius: 18px !important;
            border: 1px solid var(--aud-line) !important;
            box-shadow: 0 2px 12px rgba(11,18,32,0.04) !important;
            background: #fff !important;
        }
        .sidebar-title {
            font-size: 18px !important;
            font-weight: 800 !important;
            color: var(--aud-ink) !important;
            padding: 18px 18px 12px !important;
        }
        .search-box input {
            border: 1px solid var(--aud-line) !important;
            border-radius: 10px !important;
            padding: 10px 14px !important;
            font-size: 13px !important;
            background: #f8fafc !important;
        }
        .search-box input:focus {
            outline: none;
            border-color: var(--aud-brand) !important;
            background: #fff !important;
            box-shadow: 0 0 0 3px rgba(59,130,246,0.10);
        }
        .merchant-item {
            border-radius: 12px !important;
            margin: 4px 10px !important;
            padding: 12px 14px !important;
            border: 1px solid transparent !important;
            transition: 0.2s ease;
        }
        .merchant-item:hover {
            background: #f1f5f9 !important;
            border-color: #e2e8f0 !important;
        }
        .merchant-item.active {
            background: linear-gradient(135deg, #dbeafe, #eef2ff) !important;
            border-color: #93c5fd !important;
        }
        .merchant-name {
            font-weight: 700 !important;
            color: var(--aud-ink) !important;
            font-size: 13.5px !important;
        }
        .merchant-meta {
            color: var(--aud-muted) !important;
            font-size: 11px !important;
            margin-top: 3px;
        }

        /* CONTENT */
        .content-card {
            background: #fff !important;
            border-radius: 18px !important;
            border: 1px solid var(--aud-line) !important;
            box-shadow: 0 4px 20px rgba(11,18,32,0.04) !important;
            padding: 24px !important;
        }
        .content-title {
            font-size: 20px !important;
            font-weight: 800 !important;
            color: var(--aud-ink) !important;
            margin-bottom: 20px !important;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .content-title::before {
            content: '';
            width: 5px; height: 22px;
            border-radius: 4px;
            background: linear-gradient(180deg, #3b82f6, #1d4ed8);
        }

        /* AUDIT STATS — top row */
        .audit-stats {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 12px;
            margin-bottom: 20px;
        }
        .audit-stat {
            background: #f8fafc;
            border: 1px solid var(--aud-line);
            border-radius: 14px;
            padding: 14px 16px;
            display: flex;
            align-items: center;
            gap: 12px;
        }
        .audit-stat .as-ic {
            width: 38px; height: 38px;
            border-radius: 10px;
            display: grid; place-items: center;
            font-size: 20px;
        }
        .audit-stat.s-blue  .as-ic { background: #eff6ff; color: #2563eb; }
        .audit-stat.s-green .as-ic { background: #f0fdf4; color: #16a34a; }
        .audit-stat.s-amber .as-ic { background: #fffbeb; color: #d97706; }
        .audit-stat .as-label {
            font-size: 10.5px;
            text-transform: uppercase;
            font-weight: 700;
            letter-spacing: 0.6px;
            color: var(--aud-muted);
        }
        .audit-stat .as-value {
            font-size: 18px;
            font-weight: 800;
            color: var(--aud-ink);
            line-height: 1.1;
            margin-top: 2px;
        }

        /* FILTER BAR */
        .audit-filters {
            display: flex;
            gap: 10px;
            align-items: center;
            flex-wrap: wrap;
            padding: 14px;
            background: #f8fafc;
            border: 1px solid var(--aud-line);
            border-radius: 12px;
            margin-bottom: 16px;
        }
        .audit-filters .f-input {
            border: 1px solid var(--aud-line);
            border-radius: 8px;
            padding: 7px 12px;
            font-size: 12.5px;
            background: #fff;
            flex: 1 1 180px;
            min-width: 140px;
        }
        .audit-filters .f-input:focus {
            outline: none;
            border-color: var(--aud-brand);
            box-shadow: 0 0 0 3px rgba(59,130,246,0.10);
        }
        .audit-filters select.f-input {
            cursor: pointer;
            flex: 0 0 140px;
        }
        .audit-filters .f-btn-clear {
            padding: 7px 14px;
            border-radius: 8px;
            border: 1px solid #e5e7eb;
            background: #fff;
            color: var(--aud-muted);
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
            transition: 0.2s;
        }
        .audit-filters .f-btn-clear:hover {
            background: #fee2e2;
            color: #b91c1c;
            border-color: #fecaca;
        }

        /* TABLE */
        .table-wrapper {
            overflow-x: auto;
            border-radius: 12px;
            border: 1px solid var(--aud-line);
        }
        .table-wrapper table {
            width: 100%;
            border-collapse: collapse;
            font-size: 12.5px;
        }
        .table-wrapper th {
            background: #f8fafc;
            padding: 12px 14px;
            text-align: left;
            font-weight: 700;
            text-transform: uppercase;
            font-size: 10.5px;
            letter-spacing: 0.6px;
            color: var(--aud-muted);
            border-bottom: 1px solid var(--aud-line);
            white-space: nowrap;
        }
        .table-wrapper td {
            padding: 12px 14px;
            border-bottom: 1px solid #f1f5f9;
            color: var(--aud-ink);
            vertical-align: top;
        }
        .table-wrapper tr:last-child td { border-bottom: none; }
        .table-wrapper tr:hover td { background: #fafbfd; }

        /* ACTION BADGES */
        .act-pill {
            display: inline-block;
            padding: 3px 10px;
            border-radius: 100px;
            font-size: 10.5px;
            font-weight: 700;
            letter-spacing: 0.4px;
        }
        .act-pill.act-update   { background: #dbeafe; color: #1d4ed8; }
        .act-pill.act-insert   { background: #dcfce7; color: #15803d; }
        .act-pill.act-delete   { background: #fee2e2; color: #b91c1c; }
        .act-pill.act-reupload { background: #f5f3ff; color: #7c3aed; }
        .act-pill.act-upload   { background: #ecfeff; color: #0e7490; }
        .act-pill.act-default  { background: #f1f5f9; color: #475569; }

        /* FIELD NAME */
        .field-name {
            font-family: 'JetBrains Mono', 'Courier New', monospace;
            font-size: 11.5px;
            background: #f1f5f9;
            padding: 3px 8px;
            border-radius: 6px;
            color: #475569;
        }

        /* TABLE NAME */
        .table-name {
            font-size: 11px;
            color: var(--aud-muted);
            font-weight: 600;
        }

        /* VALUE CELLS — diff style */
        .v-cell {
            max-width: 280px;
            word-break: break-word;
            white-space: pre-wrap;
            font-size: 12px;
            line-height: 1.4;
        }
        .v-old {
            background: #fef2f2;
            color: #7f1d1d;
            border-left: 3px solid #fca5a5;
            padding: 6px 10px;
            border-radius: 0 6px 6px 0;
        }
        .v-new {
            background: #f0fdf4;
            color: #14532d;
            border-left: 3px solid #86efac;
            padding: 6px 10px;
            border-radius: 0 6px 6px 0;
        }
        .v-empty {
            color: #cbd5e1;
            font-style: italic;
        }

        /* DATE */
        .date-cell {
            white-space: nowrap;
            font-size: 11.5px;
            color: var(--aud-muted);
            font-weight: 500;
        }
        .date-cell b {
            display: block;
            color: var(--aud-ink);
            font-size: 12.5px;
            font-weight: 700;
            margin-bottom: 1px;
        }

        /* ADMIN avatar+email */
        .admin-cell {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            font-size: 12px;
        }
        .admin-avatar {
            width: 26px; height: 26px;
            border-radius: 50%;
            background: linear-gradient(135deg, #3b82f6, #1d4ed8);
            color: #fff;
            display: grid; place-items: center;
            font-size: 11px;
            font-weight: 700;
            flex-shrink: 0;
        }

        .no-data {
            text-align: center;
            padding: 60px 20px;
            color: var(--aud-muted);
            font-size: 14px;
        }
        .no-data i {
            font-size: 40px;
            color: #cbd5e1;
            display: block;
            margin-bottom: 10px;
        }
    
        /* DELETED section in sidebar */
        .deleted-section-title {
            margin: 18px 10px 6px;
            padding: 8px 12px;
            font-size: 10.5px;
            font-weight: 800;
            letter-spacing: 1px;
            text-transform: uppercase;
            color: #b91c1c;
            background: #fef2f2;
            border-radius: 8px;
            display: flex;
            align-items: center;
            gap: 6px;
        }
        .deleted-section-title i { font-size: 14px; }
        .deleted-count {
            margin-left: auto;
            background: #b91c1c;
            color: #fff;
            font-size: 10px;
            font-weight: 700;
            padding: 1px 7px;
            border-radius: 100px;
        }

        .deleted-item {
            background: #fef9f9 !important;
            border-left: 3px solid #fca5a5 !important;
        }
        .deleted-item.active {
            background: linear-gradient(135deg, #fee2e2, #fef2f2) !important;
            border-color: #ef4444 !important;
        }
        .deleted-badge {
            display: inline-block;
            margin-left: 6px;
            font-size: 9.5px;
            font-weight: 800;
            letter-spacing: 0.6px;
            background: #fee2e2;
            color: #b91c1c;
            padding: 1px 7px;
            border-radius: 100px;
            vertical-align: middle;
        }
        .deleted-meta {
            font-size: 10.5px;
            color: #94a3b8;
            margin-top: 6px;
            padding-top: 6px;
            border-top: 1px dashed #fecaca;
            line-height: 1.4;
        }
        .deleted-meta b { color: #b91c1c; font-weight: 700; }

        /* PERMANENT_DELETE action badge for table */
        .act-pill.act-permanent_delete,
        .act-pill.act-permanent-delete {
            background: #fef2f2;
            color: #b91c1c;
            box-shadow: 0 0 0 1px #fca5a5 inset;
        }
\n    </style>

</head>

<body>

    <div class=" topbaar">
        <div class="logo"><img src="../assets/images/imoneypaylogo.jpg" alt="Logo" id="itlg"
                style="max-height: 25px; margin-top:5px"></div>
        <!-- <div class="top-right">Audit Dashboard</div> -->

        <div class="profile-dropdown d-flex align-items-center gap-2">
            <div class="nav-item dark-mode d-none d-sm-flex">
                <a class="nav-link dark-mode-icon" href="javascript:;"><i class='bx bx-moon'></i>
                </a>
            </div>
            <div class="dropdown">
                <button class="profile-btn dropdown-toggle" type="button" data-bs-toggle="dropdown"
                    aria-expanded="false">


                    <div class="avatar-circle">
                        <?php echo strtoupper(substr($adminname, 0, 1)); ?>
                    </div>



                    <div class="profile-text">
                        <span class="welcome-text">Welcome</span>
                        <span class="username-text"><?php
                        echo $adminname; ?></span>
                    </div>




                    <i class="bx bx-chevron-down arrow-icon"></i>
                </button>

                <ul class="dropdown-menu dropdown-menu-end profile-menu">
                    <li>
                        <a class="dropdown-item" href=".././merchants-list.php">
                            <i class='bx bx-user'></i> View Profile
                        </a>
                    </li>

                    <li>
                        <hr class="dropdown-divider">
                    </li>

                    <li>
                        <a class="dropdown-item logout-item" href="logout.php">
                            <i class='bx bx-log-out'></i> Logout
                        </a>
                    </li>
                </ul>
            </div>
        </div>
    </div>

    <div class="container-box">

        <!-- SIDEBAR -->
        <div class="sidebar">
            <div class="sidebar-title">Merchants</div>

            <div class="search-box">
                <form method="GET" id="searchForm">
                    <input type="text" id="searchInput" placeholder="Search by Name, GST or PAN..." autocomplete="off">
                </form>
            </div>

            <?php while ($m = $merchants->fetch_assoc()): ?>

                <?php
                $m['businessname'] = decryptData($m['businessname']);
                $m['gstin'] = decryptData($m['gstin']);
                $m['pan'] = decryptData($m['pan']);
                ?>

                <div class="merchant-item <?= ($selected_id == $m['id']) ? 'active' : '' ?>" data-id="<?= $m['id'] ?>"
                    data-search="<?= strtolower($m['businessname'] . ' ' . $m['gstin'] . ' ' . $m['pan']) ?>">

                    <div class="merchant-name"><?= htmlspecialchars($m['businessname']) ?></div>

                    <div class="merchant-meta">
                        ID: <?= htmlspecialchars($m['id']) ?> •
                        GST: <?= htmlspecialchars($m['gstin']) ?>
                    </div>

                </div>

            <?php endwhile; ?>

            <?php if ($deletedMerchants && $deletedMerchants->num_rows > 0): ?>
                <div class="deleted-section-title">
                    <i class='bx bxs-trash'></i> Permanently Deleted
                    <span class="deleted-count"><?= $deletedMerchants->num_rows ?></span>
                </div>
                <?php while ($d = $deletedMerchants->fetch_assoc()):
                    $snap = json_decode($d['snapshot'] ?? '', true);
                    $delName  = !empty($snap['businessname']) ? decryptData($snap['businessname']) : '(unknown)';
                    $delGst   = !empty($snap['gstin'])        ? decryptData($snap['gstin'])        : '';
                    $delById  = htmlspecialchars($d['admin_email'] ?? 'unknown');
                    $delWhen  = !empty($d['created_at']) ? date('d M Y · h:i A', strtotime($d['created_at'])) : '';
                ?>
                    <div class="merchant-item deleted-item <?= ($selected_id == $d['id']) ? 'active' : '' ?>"
                         data-id="<?= htmlspecialchars($d['id']) ?>"
                         data-search="<?= strtolower($delName . ' ' . $delGst . ' ' . $d['id'] . ' deleted') ?>">

                        <div class="merchant-name">
                            <?= htmlspecialchars($delName) ?>
                            <span class="deleted-badge">DELETED</span>
                        </div>

                        <div class="merchant-meta">
                            ID: <?= htmlspecialchars($d['id']) ?>
                            <?php if ($delGst): ?> • GST: <?= htmlspecialchars($delGst) ?><?php endif; ?>
                        </div>

                        <div class="deleted-meta">
                            🗑 by <b><?= $delById ?></b> on <?= $delWhen ?>
                        </div>

                    </div>
                <?php endwhile; ?>
            <?php endif; ?>
        </div>

        <!-- CONTENT -->
        <div class="content">

            <div class="content-card">

                <?php if (!$selected_id): ?>
                    <div class="no-data">
                        Select a merchant to view audit logs.
                    </div>
                <?php else: ?>

                    <div class="content-title">
                        Audit Trail · <?= htmlspecialchars($selected_id) ?>
                    </div>

                    <?php
                        // Collect rows for stats + filter dropdown options
                        $allRows = [];
                        $actionCounts = [];
                        $fieldSet = [];
                        if ($auditResult && $auditResult->num_rows > 0) {
                            while ($r = $auditResult->fetch_assoc()) {
                                $allRows[] = $r;
                                $a = strtoupper(trim($r['action_type'] ?? ''));
                                $actionCounts[$a] = ($actionCounts[$a] ?? 0) + 1;
                                $fieldSet[$r['field_name']] = true;
                            }
                        }
                        $totalChanges = count($allRows);
                        $uniqueFields = count($fieldSet);
                        $lastUpdate = $totalChanges > 0
                            ? date('d M Y · h:i A', strtotime($allRows[0]['created_at']))
                            : '—';
                    ?>

                    <?php if ($totalChanges > 0): ?>

                        <!-- 📊 stats -->
                        <div class="audit-stats">
                            <div class="audit-stat s-blue">
                                <div class="as-ic"><i class="bx bx-list-ul"></i></div>
                                <div>
                                    <div class="as-label">Total Changes</div>
                                    <div class="as-value"><?= $totalChanges ?></div>
                                </div>
                            </div>
                            <div class="audit-stat s-green">
                                <div class="as-ic"><i class="bx bx-edit"></i></div>
                                <div>
                                    <div class="as-label">Unique Fields</div>
                                    <div class="as-value"><?= $uniqueFields ?></div>
                                </div>
                            </div>
                            <div class="audit-stat s-amber">
                                <div class="as-ic"><i class="bx bx-time-five"></i></div>
                                <div>
                                    <div class="as-label">Last Update</div>
                                    <div class="as-value" style="font-size:13px"><?= $lastUpdate ?></div>
                                </div>
                            </div>
                        </div>

                        <!-- 🔍 filters -->
                        <div class="audit-filters">
                            <input type="text" class="f-input" id="f-search" placeholder="Search field, value, or admin…">
                            <select class="f-input" id="f-action">
                                <option value="">All Actions</option>
                                <?php foreach ($actionCounts as $act => $cnt): ?>
                                    <option value="<?= htmlspecialchars($act) ?>"><?= htmlspecialchars($act) ?> (<?= $cnt ?>)</option>
                                <?php endforeach; ?>
                            </select>
                            <input type="date" class="f-input" id="f-from" style="flex:0 0 150px">
                            <input type="date" class="f-input" id="f-to" style="flex:0 0 150px">
                            <button type="button" class="f-btn-clear" onclick="clearAuditFilters()">Clear</button>
                        </div>

                        <div class="table-wrapper">
                            <table id="auditTable">
                                <thead>
                                    <tr>
                                        <th>Date</th>
                                        <th>Admin</th>
                                        <th>Action</th>
                                        <th>Field · Table</th>
                                        <th>Old Value</th>
                                        <th>New Value</th>
                                    </tr>
                                </thead>
                                <tbody>
                                <?php foreach ($allRows as $row):
                                    $act = strtoupper(trim($row['action_type'] ?? ''));
                                    $cls = 'act-default';
                                    if     ($act === 'UPDATE')           $cls = 'act-update';
                                    elseif ($act === 'INSERT')           $cls = 'act-insert';
                                    elseif ($act === 'DELETE')           $cls = 'act-delete';
                                    elseif ($act === 'PERMANENT_DELETE') $cls = 'act-permanent_delete';
                                    elseif ($act === 'REUPLOAD')         $cls = 'act-reupload';
                                    elseif ($act === 'UPLOAD')           $cls = 'act-upload';

                                    $email   = $row['admin_email'] ?? '';
                                    $initial = strtoupper(substr($email, 0, 1) ?: '?');
                                    $dt      = strtotime($row['created_at']);
                                    $isoDate = date('Y-m-d', $dt);
                                ?>
                                    <tr data-action="<?= htmlspecialchars($act) ?>" data-date="<?= $isoDate ?>">
                                        <td>
                                            <div class="date-cell">
                                                <b><?= date('d M Y', $dt) ?></b>
                                                <?= date('h:i A', $dt) ?>
                                            </div>
                                        </td>
                                        <td>
                                            <div class="admin-cell">
                                                <div class="admin-avatar"><?= htmlspecialchars($initial) ?></div>
                                                <span><?= htmlspecialchars($email) ?></span>
                                            </div>
                                        </td>
                                        <td><span class="act-pill <?= $cls ?>"><?= htmlspecialchars($act) ?></span></td>
                                        <td>
                                            <span class="field-name"><?= htmlspecialchars($row['field_name']) ?></span>
                                            <div class="table-name"><?= htmlspecialchars($row['table_name']) ?></div>
                                        </td>
                                        <td class="v-cell">
                                            <?php if (trim((string)$row['old_value']) === ''): ?>
                                                <span class="v-empty">(empty)</span>
                                            <?php else: ?>
                                                <div class="v-old"><?= nl2br(htmlspecialchars($row['old_value'])) ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td class="v-cell">
                                            <?php if (trim((string)$row['new_value']) === ''): ?>
                                                <span class="v-empty">(empty)</span>
                                            <?php else: ?>
                                                <div class="v-new"><?= nl2br(htmlspecialchars($row['new_value'])) ?></div>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                    <?php else: ?>
                        <div class="no-data">
                            <i class="bx bx-history"></i>
                            No audit records found for this merchant.
                        </div>
                    <?php endif; ?>

                <?php endif; ?>

            </div>

        </div>

    </div>

    <?php include 'footer.php'; ?>


    <script>document.body.classList.toggle("dark-theme")</script>
    <script>$(".dark-mode").on("click", function () {

            if ($(".dark-mode-icon i").attr("class") == 'bx bx-sun') {
                $(".dark-mode-icon i").attr("class", "bx bx-moon");
                $("html").attr("class", "light-theme")
            } else {
                $(".dark-mode-icon i").attr("class", "bx bx-sun");
                $("html").attr("class", "dark-theme")
            }

        })</script>


    <script>
        const searchInput = document.getElementById("searchInput");
        const merchants = document.querySelectorAll(".merchant-item");

        searchInput.addEventListener("input", function () {

            const value = this.value.toLowerCase().trim();

            merchants.forEach(item => {
                const data = item.getAttribute("data-search");

                if (data.includes(value)) {
                    item.style.display = "block";
                } else {
                    item.style.display = "none";
                }
            });

        });

    </script>

    <!-- ///////////////// -->

    <script>
        document.querySelectorAll(".merchant-item").forEach(item => {

            item.addEventListener("click", function () {

                /* sabka active remove */
                document.querySelectorAll(".merchant-item").forEach(i => {
                    i.classList.remove("active");
                });

                /* current ko active */
                this.classList.add("active");

                let id = this.getAttribute("data-id");

                /* URL update */
                history.pushState(null, null, "?id=" + id);

                /* AJAX — cache-busted with timestamp so browser never re-serves stale html */
                fetch("get_audit_logs.php?id=" + encodeURIComponent(id) + "&_t=" + Date.now(), {
                    cache: 'no-store',
                    headers: { 'Cache-Control': 'no-cache' }
                })
                    .then(res => res.text())
                    .then(data => {

                        document.querySelector(".content-card").innerHTML = data;

                    });

            });

        });
    </script>



    <script>
        // 🔍 Audit filter wiring
        (function () {
            const fSearch = document.getElementById('f-search');
            const fAction = document.getElementById('f-action');
            const fFrom   = document.getElementById('f-from');
            const fTo     = document.getElementById('f-to');
            const rows    = document.querySelectorAll('#auditTable tbody tr');

            function applyFilters() {
                const q = (fSearch && fSearch.value || '').toLowerCase().trim();
                const a = (fAction && fAction.value || '').toUpperCase();
                const f = fFrom && fFrom.value;
                const t = fTo && fTo.value;

                rows.forEach(r => {
                    const text = (r.textContent || '').toLowerCase();
                    const ra   = (r.dataset.action || '').toUpperCase();
                    const rd   = r.dataset.date;

                    let show = true;
                    if (q && !text.includes(q)) show = false;
                    if (a && ra !== a)          show = false;
                    if (f && rd && rd < f)      show = false;
                    if (t && rd && rd > t)      show = false;

                    r.style.display = show ? '' : 'none';
                });
            }

            [fSearch, fAction, fFrom, fTo].forEach(el => {
                if (el) el.addEventListener('input', applyFilters);
                if (el) el.addEventListener('change', applyFilters);
            });

            window.clearAuditFilters = function () {
                if (fSearch) fSearch.value = '';
                if (fAction) fAction.value = '';
                if (fFrom)   fFrom.value   = '';
                if (fTo)     fTo.value     = '';
                applyFilters();
            };
        })();
    </script>

</body>

</html>