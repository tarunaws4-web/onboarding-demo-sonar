<?php
include 'middleware.php';
include 'db.php';
require_once __DIR__ . '/lib/permissions_helper.php';
perm_ensure_schema();

/* 🔐 PERMISSION GATE — viewing the admin/user list */
require_perm('view_admin_list', 'merchants-list.php');

/* Convenience flag for hiding action buttons further down. */
$canManageUsers = has_perm('act_manage_users');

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

/* delete (red) variant */
.us-act-del {
    background: #fee2e2 !important;
    color: #b91c1c !important;
    border: 1px solid #fca5a5 !important;
    margin-left: 5px;
    cursor: pointer;
}
.us-act-del:hover {
    background: #b91c1c !important;
    color: #fff !important;
}
.us-act-del:disabled,
.us-act-del.disabled {
    background: #f1f5f9 !important;
    color: #94a3b8 !important;
    border-color: #e2e8f0 !important;
    cursor: not-allowed;
    pointer-events: none;
}
.us-action-row { display: inline-flex; align-items: center; }

/* delete modal */
.usm-modal {
    position: fixed; inset: 0;
    background: rgba(11,18,32,0.6);
    backdrop-filter: blur(8px);
    z-index: 9999; display: none;
    align-items: center; justify-content: center;
}
.usm-modal.show { display: flex; }
.usm-card {
    background: #fff; border-radius: 18px; padding: 30px;
    width: 95%; max-width: 420px;
    box-shadow: 0 30px 80px rgba(0,0,0,0.25);
    animation: usmPop 0.3s ease;
}
@keyframes usmPop {
    from { transform: scale(0.85); opacity: 0; }
    to { transform: scale(1); opacity: 1; }
}
.usm-ic {
    width: 64px; height: 64px; border-radius: 50%;
    background: linear-gradient(135deg, #fee2e2, #fecaca);
    color: #dc2626; display: grid; place-items: center;
    font-size: 32px; margin: 0 auto 18px;
}
.usm-card h3 {
    font-size: 20px; font-weight: 800; color: var(--us-ink);
    margin: 0 0 6px; text-align: center;
}
.usm-sub {
    color: var(--us-muted); font-size: 13.5px; text-align: center;
    margin: 0 0 20px; line-height: 1.5;
}
.usm-target {
    background: #fef2f2; border: 1px solid #fecaca;
    color: #b91c1c; padding: 8px 14px;
    border-radius: 10px; text-align: center;
    font-size: 12.5px; font-weight: 600; margin-bottom: 18px;
}
.usm-error {
    background: #fef2f2; border-left: 3px solid #ef4444;
    color: #b91c1c; padding: 9px 12px; border-radius: 8px;
    font-size: 12.5px; margin-bottom: 14px; display: none;
}
.usm-error.show { display: block; }
.usm-input-wrap { position: relative; margin-bottom: 14px; }
.usm-input-wrap i.ic-prefix {
    position: absolute; left: 14px; top: 50%; transform: translateY(-50%);
    color: #94a3b8; font-size: 18px;
}
.usm-input {
    width: 100%; height: 46px; padding: 0 14px 0 42px;
    border: 1px solid var(--us-line); border-radius: 10px;
    font-size: 14px; background: #f8fafc;
}
.usm-input:focus {
    outline: none; background: #fff;
    border-color: #ef4444;
    box-shadow: 0 0 0 4px rgba(239,68,68,0.10);
}
.usm-actions { display: flex; gap: 10px; }
.usm-btn {
    flex: 1; padding: 12px; border-radius: 10px;
    font-weight: 600; font-size: 14px; border: 1px solid transparent;
    cursor: pointer; transition: 0.2s;
    display: inline-flex; align-items: center; justify-content: center; gap: 6px;
}
.usm-btn-cancel { background: #f1f5f9; color: #475569; border-color: #e2e8f0; }
.usm-btn-cancel:hover { background: #e2e8f0; }
.usm-btn-delete {
    background: linear-gradient(135deg, #ef4444, #dc2626); color: #fff;
    box-shadow: 0 6px 18px rgba(239,68,68,0.30);
}
.usm-btn-delete:hover { transform: translateY(-1px); box-shadow: 0 10px 24px rgba(239,68,68,0.40); }
.usm-btn-delete:disabled { opacity: 0.7; cursor: not-allowed; transform: none; }
.usm-spinner {
    width: 14px; height: 14px;
    border: 2px solid rgba(255,255,255,0.4); border-top-color: #fff;
    border-radius: 50%; animation: usmSpin 0.7s linear infinite;
}
@keyframes usmSpin { to { transform: rotate(360deg); } }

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
                    <?php if ($canManageUsers): ?>
                    <a href="admin_register.php" class="us-add-btn">
                        <i class="bx bx-user-plus"></i> Add User
                    </a>
                    <?php endif; ?>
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
                                    <div class="us-action-row">
                                        <?php if ($canManageUsers): ?>
                                        <a href="update_user.php?id=<?= urlencode($row['id']) ?>" target="_blank" class="us-act">
                                            <i class="bx bxs-edit"></i> Edit
                                        </a>
                                        <?php
                                            $isCurrentSelf = ($email === $current_email);
                                        ?>
                                        <button type="button" class="us-act us-act-del<?= $isCurrentSelf ? ' disabled' : '' ?>"
                                                <?= $isCurrentSelf ? 'disabled title="You cannot delete your own account"' : '' ?>
                                                onclick="openUserDeleteModal('<?= htmlspecialchars($row['id'], ENT_QUOTES) ?>', '<?= htmlspecialchars($name, ENT_QUOTES) ?>', '<?= htmlspecialchars($email, ENT_QUOTES) ?>')">
                                            <i class="bx bxs-trash"></i> Delete
                                        </button>
                                        <?php else: ?>
                                            <span class="text-muted" style="font-size:11.5px">View only</span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>

            </div>

        </div>
    </div>

    <!-- ============ DELETE MODAL ============ -->
    <div class="usm-modal" id="userDeleteModal">
        <div class="usm-card">
            <div class="usm-ic"><i class="bx bxs-error"></i></div>
            <h3>Permanently Delete User?</h3>
            <p class="usm-sub">
                This action is <b>irreversible</b>. Confirm by entering <b>your admin password</b>.
            </p>
            <div class="usm-target" id="usmTargetInfo"></div>
            <div class="usm-error" id="usmError"></div>
            <div class="usm-input-wrap">
                <i class="bx bx-lock-alt ic-prefix"></i>
                <input type="password" class="usm-input" id="usmPassword"
                       placeholder="Enter your admin password" autocomplete="new-password">
            </div>
            <div class="usm-actions">
                <button type="button" class="usm-btn usm-btn-cancel" onclick="closeUserDeleteModal()">Cancel</button>
                <button type="button" class="usm-btn usm-btn-delete" id="usmConfirmBtn" onclick="confirmUserDelete()">
                    <i class="bx bxs-trash"></i> Delete Forever
                </button>
            </div>
        </div>
    </div>

    <script>
    /* USER DELETE modal */
    let usmCurrentId = null;
    function openUserDeleteModal(id, name, email) {
        usmCurrentId = id;
        document.getElementById('usmTargetInfo').textContent = name + ' · ' + email + ' (ID #' + id + ')';
        document.getElementById('usmPassword').value = '';
        document.getElementById('usmError').classList.remove('show');
        document.getElementById('usmError').textContent = '';
        document.getElementById('userDeleteModal').classList.add('show');
        setTimeout(() => document.getElementById('usmPassword').focus(), 200);
    }
    function closeUserDeleteModal() {
        document.getElementById('userDeleteModal').classList.remove('show');
        usmCurrentId = null;
    }
    function showUsmError(msg) {
        const e = document.getElementById('usmError');
        e.textContent = msg;
        e.classList.add('show');
    }
    function confirmUserDelete() {
        const pwd = document.getElementById('usmPassword').value.trim();
        if (!pwd) { showUsmError('Please enter your admin password'); return; }
        if (!usmCurrentId) { showUsmError('No user selected'); return; }

        const btn = document.getElementById('usmConfirmBtn');
        const orig = btn.innerHTML;
        btn.innerHTML = '<span class="usm-spinner"></span> Deleting…';
        btn.disabled = true;

        const fd = new FormData();
        fd.append('id', usmCurrentId);
        fd.append('password', pwd);

        fetch('delete_user.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(d => {
                if (d.status === 'success') {
                    btn.innerHTML = '<i class="bx bx-check"></i> Deleted';
                    setTimeout(() => location.reload(), 500);
                } else {
                    showUsmError(d.message || 'Delete failed');
                    btn.innerHTML = orig;
                    btn.disabled = false;
                }
            })
            .catch(() => {
                showUsmError('Server error');
                btn.innerHTML = orig;
                btn.disabled = false;
            });
    }
    document.getElementById('usmPassword').addEventListener('keyup', function (e) {
        if (e.key === 'Enter') confirmUserDelete();
    });
    document.addEventListener('keyup', function (e) {
        if (e.key === 'Escape' && document.getElementById('userDeleteModal').classList.contains('show')) {
            closeUserDeleteModal();
        }
    });
    </script>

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
