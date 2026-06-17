<?php
include 'middleware.php';
include 'db.php';
require_once __DIR__ . '/lib/permissions_helper.php';
perm_ensure_schema();
include __DIR__ . '/auth/kms/kms_config.php';
include __DIR__ . '/auth/kms/kms_helper.php';
include __DIR__ . '/audit/audit_helper.php';

/* ============================================================
   🗑 PERMANENT DELETE — AJAX HANDLER
   Requires admin session + correct password
============================================================ */
if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && isset($_POST['action'])
    && $_POST['action'] === 'permanent_delete'
) {

    header('Content-Type: application/json');

    /* must be logged-in + have restore-trash permission (admins bypass) */
    if (!isset($_SESSION['user'])) {
        echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
        exit;
    }
    if (!has_perm('act_restore_trash')) {
        http_response_code(403);
        echo json_encode(['status' => 'error', 'message' => "You don't have permission to permanently delete merchants."]);
        exit;
    }

    $app_id     = trim($_POST['id']       ?? '');
    $password   = trim($_POST['password'] ?? '');
    $admin_id   = $_SESSION['user']['id']    ?? '';
    $admin_mail = $_SESSION['user']['email'] ?? 'unknown';

    if ($app_id === '' || $password === '') {
        echo json_encode(['status' => 'error', 'message' => 'Application ID and password required']);
        exit;
    }

    /* fetch current admin password hash */
    $stmt = $mysqli->prepare("SELECT password FROM users WHERE id = ? LIMIT 1");
    $stmt->bind_param("s", $admin_id);
    $stmt->execute();
    $u = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$u || empty($u['password'])) {
        echo json_encode(['status' => 'error', 'message' => 'Admin not found']);
        exit;
    }

    /* verify password */
    if (!password_verify($password, $u['password'])) {
        echo json_encode(['status' => 'error', 'message' => 'Incorrect password']);
        exit;
    }

    /* fetch row for audit snapshot */
    $appStmt = $mysqli->prepare("SELECT id, businessname, gstin, pan FROM business_applications WHERE id = ? LIMIT 1");
    $appStmt->bind_param("s", $app_id);
    $appStmt->execute();
    $appRow = $appStmt->get_result()->fetch_assoc();
    $appStmt->close();

    if (!$appRow) {
        echo json_encode(['status' => 'error', 'message' => 'Application not found']);
        exit;
    }

    /* cascade delete */
    $mysqli->begin_transaction();
    try {
        /* business_documents */
        $d1 = $mysqli->prepare("DELETE FROM business_documents WHERE application_id = ?");
        $d1->bind_param("s", $app_id);
        $d1->execute();
        $d1->close();

        /* gst_return_json */
        $d2 = $mysqli->prepare("DELETE FROM gst_return_json WHERE application_id = ?");
        $d2->bind_param("s", $app_id);
        $d2->execute();
        $d2->close();

        /* chat thread + messages (non-fatal if chat tables don't exist yet) */
        $__appEsc = $mysqli->real_escape_string($app_id);
        @$mysqli->query("DELETE FROM chat_messages WHERE application_id = '$__appEsc'");
        @$mysqli->query("DELETE FROM chat_threads  WHERE application_id = '$__appEsc'");

        /* business_applications */
        $d3 = $mysqli->prepare("DELETE FROM business_applications WHERE id = ?");
        $d3->bind_param("s", $app_id);
        $d3->execute();
        $d3->close();

        /* audit log — record the permanent delete */
        $snapshot = json_encode([
            'id'           => $appRow['id'],
            'businessname' => $appRow['businessname'],
            'gstin'        => $appRow['gstin'],
            'pan'          => $appRow['pan']
        ], JSON_UNESCAPED_UNICODE);

        createAuditLog(
            $mysqli,
            $app_id,
            $admin_mail,
            'PERMANENT_DELETE',
            'business_applications',
            '__row__',
            $snapshot,
            ''
        );

        $mysqli->commit();
        echo json_encode(['status' => 'success', 'message' => 'Application permanently deleted']);

    } catch (\Throwable $e) {
        $mysqli->rollback();
        echo json_encode(['status' => 'error', 'message' => 'Delete failed: ' . $e->getMessage()]);
    }

    exit;
}

/* 🔐 PAGE GATE — viewing the Trash list */
require_perm('view_trash', 'merchants-list.php');
$canRestoreTrash = has_perm('act_restore_trash');
?>

<?php include 'template/header.php'; ?>

<style>
    :root {
        --tr-ink: #0e1726;
        --tr-muted: #64748b;
        --tr-line: #e6eaf2;
        --tr-brand: #3b82f6;
    }

    .page-breadcrumb .breadcrumb-title {
        font-weight: 700;
        font-size: 18px;
        color: var(--tr-ink);
    }

    .trash-card {
        background: #fff;
        border-radius: 18px;
        border: 1px solid var(--tr-line);
        box-shadow: 0 4px 20px rgba(11,18,32,0.04);
    }

    /* search bar */
    .tr-search {
        position: relative;
        max-width: 420px;
        flex: 1 1 320px;
    }
    .tr-search input {
        width: 100%;
        padding: 11px 16px 11px 42px;
        border: 1px solid var(--tr-line);
        border-radius: 12px;
        background: #f8fafc;
        font-size: 13.5px;
        transition: 0.2s;
    }
    .tr-search input:focus {
        outline: none;
        background: #fff;
        border-color: var(--tr-brand);
        box-shadow: 0 0 0 4px rgba(59,130,246,0.10);
    }
    .tr-search i {
        position: absolute;
        left: 14px; top: 50%;
        transform: translateY(-50%);
        color: #94a3b8;
        font-size: 18px;
        pointer-events: none;
    }

    /* table */
    .tr-table { font-size: 13px; }
    .tr-table th {
        font-size: 10.5px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.6px;
        background: #f8fafc;
        color: var(--tr-muted);
        padding: 12px 14px;
        border-bottom: 1px solid var(--tr-line);
    }
    .tr-table td { padding: 12px 14px; vertical-align: middle; }

    /* action buttons */
    .tr-action-group {
        display: inline-flex;
        gap: 6px;
    }
    .tr-act {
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
        cursor: pointer;
        background: none;
    }
    .tr-act i { font-size: 14px; }
    .tr-act-restore {
        background: #dcfce7;
        color: #15803d;
        border-color: #86efac;
    }
    .tr-act-restore:hover {
        background: #15803d;
        color: #fff;
    }
    .tr-act-delete {
        background: #fee2e2;
        color: #b91c1c;
        border-color: #fca5a5;
    }
    .tr-act-delete:hover {
        background: #b91c1c;
        color: #fff;
    }
    .tr-act-pdf {
        background: #dbeafe;
        color: #1d4ed8;
        border-color: #bfdbfe;
    }
    .tr-act-pdf:hover {
        background: #1d4ed8;
        color: #fff;
    }

    /* status badge */
    .tr-status {
        display: inline-block;
        padding: 4px 10px;
        border-radius: 100px;
        font-size: 10.5px;
        font-weight: 700;
        background: #f1f5f9;
        color: #64748b;
    }

    /* ============ DELETE MODAL ============ */
    .pd-modal {
        position: fixed;
        inset: 0;
        background: rgba(11, 18, 32, 0.6);
        backdrop-filter: blur(8px);
        z-index: 9999;
        display: none;
        align-items: center;
        justify-content: center;
        animation: pdFadeIn 0.2s ease;
    }
    .pd-modal.show { display: flex; }
    @keyframes pdFadeIn {
        from { opacity: 0; }
        to   { opacity: 1; }
    }
    .pd-card {
        background: #fff;
        border-radius: 18px;
        padding: 30px;
        width: 95%;
        max-width: 420px;
        box-shadow: 0 30px 80px rgba(0,0,0,0.25);
        animation: pdPop 0.3s ease;
    }
    @keyframes pdPop {
        from { transform: scale(0.85); opacity: 0; }
        to   { transform: scale(1); opacity: 1; }
    }
    .pd-icon {
        width: 64px;
        height: 64px;
        border-radius: 50%;
        background: linear-gradient(135deg, #fee2e2, #fecaca);
        color: #dc2626;
        display: grid;
        place-items: center;
        font-size: 32px;
        margin: 0 auto 18px;
    }
    .pd-card h3 {
        font-size: 20px;
        font-weight: 800;
        color: var(--tr-ink);
        margin: 0 0 6px;
        text-align: center;
    }
    .pd-card .pd-sub {
        color: var(--tr-muted);
        font-size: 13.5px;
        text-align: center;
        margin: 0 0 20px;
        line-height: 1.5;
    }
    .pd-card .pd-app-id {
        background: #fef2f2;
        border: 1px solid #fecaca;
        color: #b91c1c;
        padding: 8px 14px;
        border-radius: 10px;
        text-align: center;
        font-family: 'JetBrains Mono', monospace;
        font-size: 12.5px;
        font-weight: 600;
        margin-bottom: 18px;
    }
    .pd-input-wrap {
        position: relative;
        margin-bottom: 16px;
    }
    .pd-input-wrap i {
        position: absolute;
        left: 14px; top: 50%;
        transform: translateY(-50%);
        color: #94a3b8;
        font-size: 18px;
    }
    .pd-input {
        width: 100%;
        padding: 12px 14px 12px 42px;
        border: 1.5px solid var(--tr-line);
        border-radius: 10px;
        font-size: 14px;
        background: #f8fafc;
        transition: 0.2s;
    }
    .pd-input:focus {
        outline: none;
        background: #fff;
        border-color: #ef4444;
        box-shadow: 0 0 0 4px rgba(239,68,68,0.10);
    }
    .pd-error {
        background: #fef2f2;
        border-left: 3px solid #ef4444;
        color: #b91c1c;
        padding: 9px 12px;
        border-radius: 8px;
        font-size: 12.5px;
        margin-bottom: 14px;
        display: none;
    }
    .pd-error.show { display: block; }
    .pd-actions {
        display: flex;
        gap: 10px;
    }
    .pd-btn {
        flex: 1;
        padding: 12px;
        border-radius: 10px;
        font-weight: 600;
        font-size: 14px;
        border: 1px solid transparent;
        cursor: pointer;
        transition: 0.2s;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 6px;
    }
    .pd-btn-cancel {
        background: #f1f5f9;
        color: #475569;
        border-color: #e2e8f0;
    }
    .pd-btn-cancel:hover {
        background: #e2e8f0;
    }
    .pd-btn-delete {
        background: linear-gradient(135deg, #ef4444, #dc2626);
        color: #fff;
        box-shadow: 0 6px 18px rgba(239,68,68,0.30);
    }
    .pd-btn-delete:hover {
        transform: translateY(-1px);
        box-shadow: 0 10px 24px rgba(239,68,68,0.40);
    }
    .pd-btn-delete:disabled {
        opacity: 0.7;
        cursor: not-allowed;
        transform: none;
    }
    .pd-spinner {
        width: 14px; height: 14px;
        border: 2px solid rgba(255,255,255,0.4);
        border-top-color: #fff;
        border-radius: 50%;
        animation: pdSpin 0.7s linear infinite;
    }
    @keyframes pdSpin { to { transform: rotate(360deg); } }

    /* empty state */
    .tr-empty {
        text-align: center;
        padding: 60px 20px;
        color: var(--tr-muted);
    }
    .tr-empty i {
        font-size: 48px;
        color: #cbd5e1;
        display: block;
        margin-bottom: 10px;
    }
</style>

<div class="wrapper">
    <?php include 'template/sidebar-header.php'; ?>

    <div class="page-wrapper">
        <div class="page-content">

            <!-- Breadcrumb -->
            <div class="page-breadcrumb d-none d-sm-flex align-items-center mb-3">
                <div class="breadcrumb-title pe-3">
                    <i class="bx bx-trash"></i> Trash
                </div>
            </div>

            <?php
            // Pagination setup
            $limit = 10;
            $page = isset($_GET['page']) && is_numeric($_GET['page']) ? (int) $_GET['page'] : 1;
            if ($page <= 0) $page = 1;
            $offset = ($page - 1) * $limit;

            // Total
            $total_result = mysqli_query($mysqli, "SELECT COUNT(*) AS total FROM business_applications WHERE merchant_trash = 'y'");
            $total_row    = mysqli_fetch_assoc($total_result);
            $total_records = (int)$total_row['total'];
            $total_pages = max(1, ceil($total_records / $limit));

            $sql = "SELECT * FROM business_applications WHERE merchant_trash = 'y' ORDER BY id DESC LIMIT $limit OFFSET $offset";
            $result = mysqli_query($mysqli, $sql);
            ?>

            <div class="trash-card">
                <div class="card-body p-4">

                    <!-- Toolbar -->
                    <div class="d-flex align-items-center mb-4 gap-3 flex-wrap">
                        <div class="tr-search">
                            <i class="bx bx-search"></i>
                            <input type="text" id="searchInput" placeholder="Search by business name, signatory, application ID…">
                        </div>
                        <div class="ms-auto">
                            <span class="tr-status">Total in Trash: <?= $total_records ?></span>
                        </div>
                    </div>

                    <!-- Table -->
                    <div class="table-responsive">
                        <table class="table tr-table mb-0">
                            <thead>
                                <tr>
                                    <th>App ID</th>
                                    <th>Business Name</th>
                                    <th>Signatory</th>
                                    <th>Status</th>
                                    <th>Trashed On</th>
                                    <th>Comment</th>
                                    <th class="text-center">Actions</th>
                                </tr>
                            </thead>
                            <tbody id="merchantTable">
                            <?php
                            if ($result && mysqli_num_rows($result) > 0):
                                $isAdmin = isset($_SESSION['user']) && $_SESSION['user']['role'] === 'admin';
                                while ($row = mysqli_fetch_assoc($result)):
                                    $row = autoDecryptRow($row);
                                    $id           = $row['id'];
                                    $businessname = $row['businessname'] ?: '—';
                                    $fullname     = $row['fullname']     ?: '—';
                                    $status       = $row['status']       ?: '—';
                                    $coment       = $row['coment']       ?: '';
                                    $created_at   = date('d M Y', strtotime($row['created_at']));
                            ?>
                                <tr>
                                    <td><b>#<?= htmlspecialchars($id) ?></b></td>
                                    <td><?= htmlspecialchars($businessname) ?></td>
                                    <td><?= htmlspecialchars($fullname) ?></td>
                                    <td><span class="tr-status"><?= htmlspecialchars($status) ?></span></td>
                                    <td><small class="text-muted"><?= $created_at ?></small></td>
                                    <td><small><?= htmlspecialchars(mb_strimwidth($coment, 0, 60, '…')) ?></small></td>
                                    <td>
                                        <div class="tr-action-group">

                                            <a href="view-pdf.php?id=<?= urlencode($id) ?>"
                                               target="_blank" class="tr-act tr-act-pdf">
                                                <i class="bx bxs-file-pdf"></i> PDF
                                            </a>

                                            <?php if ($canRestoreTrash): ?>
                                                <a href="archive.php?id=<?= urlencode($id) ?>"
                                                   class="tr-act tr-act-restore"
                                                   onclick="return confirm('Restore this application?')">
                                                    <i class="bx bx-undo"></i> Restore
                                                </a>

                                                <button type="button"
                                                        class="tr-act tr-act-delete"
                                                        onclick="openDeleteModal('<?= htmlspecialchars($id, ENT_QUOTES) ?>', '<?= htmlspecialchars($businessname, ENT_QUOTES) ?>')">
                                                    <i class="bx bxs-trash"></i> Delete
                                                </button>
                                            <?php endif; ?>

                                        </div>
                                    </td>
                                </tr>
                            <?php
                                endwhile;
                            else:
                            ?>
                                <tr>
                                    <td colspan="7" class="tr-empty">
                                        <i class="bx bx-trash-alt"></i>
                                        Trash is empty
                                    </td>
                                </tr>
                            <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <!-- Pagination -->
                    <?php if ($total_records > 0): ?>
                    <div class="mt-4 text-center">
                        <nav>
                            <ul class="pagination justify-content-center">
                                <li class="page-item <?= ($page <= 1) ? 'disabled' : '' ?>">
                                    <a class="page-link" href="?page=<?= max(1, $page - 1) ?>">Previous</a>
                                </li>
                                <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                                    <li class="page-item <?= ($i == $page) ? 'active' : '' ?>">
                                        <a class="page-link" href="?page=<?= $i ?>"><?= $i ?></a>
                                    </li>
                                <?php endfor; ?>
                                <li class="page-item <?= ($page >= $total_pages) ? 'disabled' : '' ?>">
                                    <a class="page-link" href="?page=<?= min($total_pages, $page + 1) ?>">Next</a>
                                </li>
                            </ul>
                        </nav>
                    </div>
                    <?php endif; ?>

                </div>
            </div>

        </div>
    </div>

    <!-- ============ PERMANENT DELETE MODAL ============ -->
    <div class="pd-modal" id="pdModal">
        <div class="pd-card">

            <div class="pd-icon">
                <i class="bx bxs-error"></i>
            </div>

            <h3>Permanent Delete</h3>
            <p class="pd-sub">
                This action is <b>irreversible</b>. The application, documents, and GST data will be permanently removed from the database.
            </p>

            <div class="pd-app-id" id="pdAppId"></div>

            <div class="pd-error" id="pdError"></div>

            <div class="pd-input-wrap">
                <i class="bx bx-lock-alt"></i>
                <input type="password" id="pdPassword" class="pd-input"
                       placeholder="Enter your admin password to confirm"
                       autocomplete="new-password">
            </div>

            <div class="pd-actions">
                <button type="button" class="pd-btn pd-btn-cancel" onclick="closeDeleteModal()">
                    Cancel
                </button>
                <button type="button" class="pd-btn pd-btn-delete" id="pdConfirmBtn" onclick="confirmDelete()">
                    <i class="bx bxs-trash"></i> Delete Forever
                </button>
            </div>

        </div>
    </div>

    <!-- Search Filter Script -->
    <script>
        document.getElementById('searchInput').addEventListener('keyup', function() {
            const filter = this.value.toUpperCase();
            document.querySelectorAll('#merchantTable tr').forEach(row => {
                const text = row.textContent || row.innerText;
                row.style.display = text.toUpperCase().includes(filter) ? '' : 'none';
            });
        });

        /* ============ PERMANENT DELETE MODAL ============ */
        let pdCurrentId = null;

        function openDeleteModal(id, name) {
            pdCurrentId = id;
            document.getElementById('pdAppId').textContent = '#' + id + ' · ' + name;
            document.getElementById('pdPassword').value = '';
            document.getElementById('pdError').classList.remove('show');
            document.getElementById('pdError').textContent = '';
            document.getElementById('pdModal').classList.add('show');
            setTimeout(() => document.getElementById('pdPassword').focus(), 250);
        }

        function closeDeleteModal() {
            document.getElementById('pdModal').classList.remove('show');
            pdCurrentId = null;
        }

        function showPdError(msg) {
            const e = document.getElementById('pdError');
            e.textContent = msg;
            e.classList.add('show');
        }

        function confirmDelete() {
            const pwd = document.getElementById('pdPassword').value.trim();
            if (!pwd) { showPdError('Please enter your password'); return; }
            if (!pdCurrentId) { showPdError('No application selected'); return; }

            const btn = document.getElementById('pdConfirmBtn');
            const orig = btn.innerHTML;
            btn.innerHTML = '<span class="pd-spinner"></span> Deleting…';
            btn.disabled = true;

            const fd = new FormData();
            fd.append('action', 'permanent_delete');
            fd.append('id', pdCurrentId);
            fd.append('password', pwd);

            fetch(location.pathname, { method: 'POST', body: fd })
                .then(r => r.json())
                .then(d => {
                    if (d.status === 'success') {
                        btn.innerHTML = '<i class="bx bx-check"></i> Deleted';
                        setTimeout(() => location.reload(), 600);
                    } else {
                        showPdError(d.message || 'Delete failed');
                        btn.innerHTML = orig;
                        btn.disabled = false;
                    }
                })
                .catch(() => {
                    showPdError('Server error');
                    btn.innerHTML = orig;
                    btn.disabled = false;
                });
        }

        /* enter key submits */
        document.getElementById('pdPassword').addEventListener('keyup', function (e) {
            if (e.key === 'Enter') confirmDelete();
        });
        /* esc closes */
        document.addEventListener('keyup', function (e) {
            if (e.key === 'Escape' && document.getElementById('pdModal').classList.contains('show')) {
                closeDeleteModal();
            }
        });
    </script>

    <?php include 'template/footer-copyright.php'; ?>
</div>
