<?php
include 'middleware.php';
include 'db.php';

if ($_SESSION['user']['role'] !== 'admin') {
    echo "❌ Access Denied: Admins only.";
    exit();
}

$query  = "SELECT id, username, email, role, created_at, created_by FROM users ORDER BY id DESC";
$result = mysqli_query($mysqli, $query);

/* 📊 STATS */
$stat_total = 0;
$stat_admin = 0;
$stat_user  = 0;
$rows = [];
if ($result) {
    while ($r = mysqli_fetch_assoc($result)) {
        $r = autoDecryptRow($r);
        $rows[] = $r;
        $stat_total++;
        $role = strtolower(trim((string)($r['role'] ?? '')));
        if      ($role === 'admin') $stat_admin++;
        else                        $stat_user++;
    }
}
$current_email = $_SESSION['user']['email'] ?? '';
?>

<?php include 'template/header.php'; ?>

<style>
:root {
    --us-ink: #0e1726;
    --us-muted: #64748b;
    --us-line: #e6eaf2;
    --us-brand: #3b82f6;
}

/* STAT CARDS */
.us-stat-row {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 14px;
    margin-bottom: 22px;
}
.us-stat {
    background: #fff;
    border: 1px solid var(--us-line);
    border-radius: 16px;
    padding: 18px 20px;
    display: flex;
    align-items: center;
    gap: 14px;
    transition: 0.25s ease;
    box-shadow: 0 2px 10px rgba(11,18,32,0.03);
}
.us-stat:hover {
    transform: translateY(-3px);
    box-shadow: 0 12px 30px rgba(11,18,32,0.08);
}
.us-stat .us-ic {
    width: 48px; height: 48px;
    border-radius: 14px;
    display: grid; place-items: center;
    font-size: 26px;
    flex-shrink: 0;
}
.us-stat.s-blue   .us-ic { background: #eff6ff; color: #2563eb; }
.us-stat.s-purple .us-ic { background: #f5f3ff; color: #7c3aed; }
.us-stat.s-green  .us-ic { background: #f0fdf4; color: #16a34a; }
.us-stat .us-label {
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.8px;
    color: var(--us-muted);
}
.us-stat .us-value {
    font-size: 24px;
    font-weight: 800;
    color: var(--us-ink);
    line-height: 1.1;
    margin-top: 3px;
    letter-spacing: -0.5px;
}

/* TOOLBAR */
.us-toolbar {
    display: flex;
    align-items: center;
    gap: 16px;
    flex-wrap: wrap;
    margin-bottom: 16px;
}
.us-search {
    position: relative;
    flex: 1 1 320px;
    max-width: 420px;
}
.us-search-icon {
    position: absolute;
    left: 14px; top: 50%;
    transform: translateY(-50%);
    color: #94a3b8;
    font-size: 18px;
    pointer-events: none;
}
.us-search input {
    width: 100%;
    padding: 11px 16px 11px 42px;
    border: 1px solid var(--us-line);
    border-radius: 12px;
    background: #f8fafc;
    font-size: 13.5px;
    transition: 0.2s ease;
}
.us-search input:focus {
    outline: none;
    border-color: var(--us-brand);
    background: #fff;
    box-shadow: 0 0 0 4px rgba(59,130,246,0.10);
}

.us-chips { display: inline-flex; gap: 6px; flex-wrap: wrap; }
.us-chip {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 8px 14px;
    border-radius: 100px;
    font-size: 12.5px;
    font-weight: 600;
    border: 1px solid var(--us-line);
    background: #fff;
    color: #475569;
    cursor: pointer;
    transition: 0.2s ease;
    white-space: nowrap;
}
.us-chip:hover { background: #f1f5f9; border-color: #cbd5e1; }
.us-chip.active {
    background: linear-gradient(135deg, #3b82f6, #1d4ed8);
    color: #fff;
    border-color: transparent;
    box-shadow: 0 4px 14px rgba(59,130,246,0.30);
}
.us-chip-count {
    display: inline-block;
    padding: 1px 7px;
    border-radius: 100px;
    background: rgba(0,0,0,0.07);
    font-size: 10.5px;
    font-weight: 700;
}
.us-chip.active .us-chip-count { background: rgba(255,255,255,0.25); }

/* ADD USER BUTTON */
.us-add-btn {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 10px 18px;
    border-radius: 10px;
    background: linear-gradient(135deg, #3b82f6, #1d4ed8);
    color: #fff !important;
    font-size: 13px;
    font-weight: 600;
    text-decoration: none;
    box-shadow: 0 6px 16px rgba(59,130,246,0.30);
    transition: 0.2s;
    margin-left: auto;
}
.us-add-btn:hover {
    transform: translateY(-1px);
    box-shadow: 0 10px 22px rgba(59,130,246,0.40);
    color: #fff !important;
}

/* MAIN CARD */
.us-card {
    background: #fff;
    border-radius: 18px;
    border: 1px solid var(--us-line);
    box-shadow: 0 4px 20px rgba(11,18,32,0.04);
}

/* TABLE */
.us-table {
    width: 100%;
    border-collapse: separate;
    border-spacing: 0;
    font-size: 13px;
}
.us-table thead th {
    background: #f8fafc;
    padding: 12px 14px;
    text-align: left;
    font-weight: 700;
    text-transform: uppercase;
    font-size: 10.5px;
    letter-spacing: 0.6px;
    color: var(--us-muted);
    border-bottom: 1px solid var(--us-line);
    white-space: nowrap;
}
.us-table tbody td {
    padding: 12px 14px;
    border-bottom: 1px solid #f1f5f9;
    color: var(--us-ink);
    vertical-align: middle;
}
.us-table tbody tr:last-child td { border-bottom: none; }
.us-table tbody tr:hover td { background: #fafbfd; }

.us-table th:first-child, .us-table td:first-child { padding-left: 20px; }
.us-table th:last-child,  .us-table td:last-child  { padding-right: 20px; }

/* USER NAME CELL */
.us-name-cell {
    display: inline-flex;
    align-items: center;
    gap: 10px;
}
.us-avatar {
    width: 36px; height: 36px;
    border-radius: 50%;
    color: #fff;
    display: grid; place-items: center;
    font-size: 13px;
    font-weight: 700;
    flex-shrink: 0;
}
.us-avatar.av-admin { background: linear-gradient(135deg, #7c3aed, #6d28d9); }
.us-avatar.av-user  { background: linear-gradient(135deg, #3b82f6, #1d4ed8); }
.us-name-text {
    font-weight: 600;
    color: var(--us-ink);
    font-size: 13px;
    line-height: 1.2;
}
.us-name-meta {
    font-size: 11.5px;
    color: var(--us-muted);
    margin-top: 1px;
}

/* ID monospace */
.us-id {
    font-family: 'JetBrains Mono', 'Courier New', monospace;
    font-size: 11.5px;
    background: #f1f5f9;
    padding: 3px 8px;
    border-radius: 6px;
    color: #475569;
    font-weight: 600;
}

/* Role badges */
.us-badge {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 4px 10px;
    border-radius: 100px;
    font-size: 10.5px;
    font-weight: 700;
    letter-spacing: 0.3px;
}
.us-badge.b-admin {
    background: #f5f3ff;
    color: #6d28d9;
    box-shadow: 0 0 0 1px #ddd6fe inset;
}
.us-badge.b-user {
    background: #eff6ff;
    color: #1d4ed8;
    box-shadow: 0 0 0 1px #bfdbfe inset;
}

/* "You" tag */
.us-you-tag {
    display: inline-block;
    padding: 1px 7px;
    margin-left: 6px;
    background: #dcfce7;
    color: #15803d;
    font-size: 9.5px;
    font-weight: 800;
    letter-spacing: 0.6px;
    border-radius: 100px;
    text-transform: uppercase;
}

/* Created at */
.us-date {
    font-size: 11.5px;
    color: var(--us-muted);
    white-space: nowrap;
}
.us-date b {
    display: block;
    color: var(--us-ink);
    font-size: 12px;
    font-weight: 700;
    margin-bottom: 1px;
}

/* action button */
.us-act {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 6px 12px;
    border-radius: 8px;
    font-size: 11.5px;
    font-weight: 600;
    text-decoration: none !important;
    transition: 0.2s;
    border: 1px solid transparent;
    background: #fef3c7;
    color: #92400e;
    border-color: #fde68a;
}
.us-act:hover {
    background: #d97706;
    color: #fff !important;
}
.us-act i { font-size: 14px; }

/* Empty state */
.us-empty {
    text-align: center;
    padding: 60px 20px;
    color: var(--us-muted);
}
.us-empty i {
    font-size: 48px;
    color: #cbd5e1;
    display: block;
    margin-bottom: 10px;
}

/* Page breadcrumb */
.page-breadcrumb .breadcrumb-title {
    font-weight: 700;
    font-size: 18px;
    color: var(--us-ink);
}

@media (max-width: 1100px) {
    .us-stat-row { grid-template-columns: repeat(3, 1fr); }
}
@media (max-width: 700px) {
    .us-stat-row { grid-template-columns: 1fr; }
    .us-toolbar { flex-direction: column; align-items: stretch; }
    .us-search { max-width: 100%; }
    .us-add-btn { margin-left: 0; justify-content: center; }
}
</style>

<div class="wrapper">
    <?php include 'template/sidebar-header.php'; ?>

    <div class="page-wrapper">
        <div class="page-content">

            <!-- Breadcrumb -->
            <div class="page-breadcrumb d-none d-sm-flex align-items-center mb-3">
                <div class="breadcrumb-title pe-3">
                    <i class="bx bx-shield-quarter"></i> Admin & User List
                </div>
            </div>

            <!-- STATS -->
            <div class="us-stat-row">
                <div class="us-stat s-blue">
                    <div class="us-ic"><i class="bx bx-group"></i></div>
                    <div>
                        <div class="us-label">Total Users</div>
                        <div class="us-value"><?= $stat_total ?></div>
                    </div>
                </div>
                <div class="us-stat s-purple">
                    <div class="us-ic"><i class="bx bx-shield-alt-2"></i></div>
                    <div>
                        <div class="us-label">Admins</div>
                        <div class="us-value"><?= $stat_admin ?></div>
                    </div>
                </div>
                <div class="us-stat s-green">
                    <div class="us-ic"><i class="bx bx-user"></i></div>
                    <div>
                        <div class="us-label">Standard Users</div>
                        <div class="us-value"><?= $stat_user ?></div>
                    </div>
                </div>
            </div>

            <div class="us-card">

                <!-- Toolbar -->
                <div class="us-toolbar p-3">
                    <div class="us-search">
                        <i class="bx bx-search us-search-icon"></i>
                        <input type="text" id="searchInput" placeholder="Search by name, email, or role…">
                    </div>
                    <div class="us-chips">
                        <button class="us-chip active" data-filter="all">All <span class="us-chip-count"><?= $stat_total ?></span></button>
                        <button class="us-chip" data-filter="admin">Admin <span class="us-chip-count"><?= $stat_admin ?></span></button>
                        <button class="us-chip" data-filter="user">User <span class="us-chip-count"><?= $stat_user ?></span></button>
                    </div>
                    <a href="admin_register.php" class="us-add-btn">
                        <i class="bx bx-user-plus"></i> Add User
                    </a>
                </div>

                <!-- TABLE -->
                <div class="table-responsive">
                    <table class="us-table">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>User</th>
                                <th>Email</th>
                                <th>Role</th>
                                <th>Created</th>
                                <th>Created By</th>
                                <th class="text-center">Action</th>
                            </tr>
                        </thead>
                        <tbody id="userlist">
                        <?php if (count($rows) === 0): ?>
                            <tr>
                                <td colspan="7" class="us-empty">
                                    <i class="bx bx-user-x"></i>
                                    No users found
                                </td>
                            </tr>
                        <?php else: foreach ($rows as $row):
                            $role    = strtolower(trim((string)($row['role'] ?? 'user')));
                            $name    = htmlspecialchars($row['username'] ?? '');
                            $email   = htmlspecialchars($row['email'] ?? '');
                            $initial = strtoupper(substr(trim($name), 0, 1) ?: '?');
                            $isYou   = ($email === $current_email);
                            $created = !empty($row['created_at']) ? strtotime($row['created_at']) : 0;
                            $createdBy = !empty($row['created_by']) ? htmlspecialchars($row['created_by']) : 'Self';

                            $avatarCls = $role === 'admin' ? 'av-admin' : 'av-user';
                            $badgeCls  = $role === 'admin' ? 'b-admin'  : 'b-user';
                            $badgeIcon = $role === 'admin' ? 'bx-shield-alt-2' : 'bx-user';
                        ?>
                            <tr data-role="<?= $role ?>" data-search="<?= strtolower($name . ' ' . $email . ' ' . $role) ?>">
                                <td><span class="us-id">#<?= htmlspecialchars($row['id']) ?></span></td>
                                <td>
                                    <div class="us-name-cell">
                                        <div class="us-avatar <?= $avatarCls ?>"><?= htmlspecialchars($initial) ?></div>
                                        <div>
                                            <div class="us-name-text">
                                                <?= $name ?>
                                                <?php if ($isYou): ?><span class="us-you-tag">You</span><?php endif; ?>
                                            </div>
                                            <div class="us-name-meta"><?= ucfirst($role) ?> account</div>
                                        </div>
                                    </div>
                                </td>
                                <td><?= $email ?></td>
                                <td>
                                    <span class="us-badge <?= $badgeCls ?>">
                                        <i class="bx <?= $badgeIcon ?>"></i>
                                        <?= ucfirst($role) ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ($created): ?>
                                        <div class="us-date">
                                            <b><?= date('d M Y', $created) ?></b>
                                            <?= date('h:i A', $created) ?>
                                        </div>
                                    <?php else: ?>
                                        <span class="us-date">—</span>
                                    <?php endif; ?>
                                </td>
                                <td><small class="text-muted"><?= $createdBy ?></small></td>
                                <td class="text-center">
                                    <a href="update_user.php?id=<?= urlencode($row['id']) ?>" target="_blank" class="us-act">
                                        <i class="bx bxs-edit"></i> Edit
                                    </a>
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
        const chips       = document.querySelectorAll('.us-chip');
        const rows        = document.querySelectorAll('#userlist tr[data-role]');
        let activeFilter  = 'all';
        let searchText    = '';

        function apply() {
            rows.forEach(r => {
                const matchSearch = !searchText || (r.dataset.search || '').includes(searchText);
                const matchFilter = activeFilter === 'all' || r.dataset.role === activeFilter;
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
