<?php
include 'db.php';

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

session_start();

include __DIR__ . '/auth/kms/kms_config.php';

/* 🔐 login + view permission gate */
if (!isset($_SESSION['user']) || !is_array($_SESSION['user'])) {
    header('Location: index.php');
    exit;
}
require_once __DIR__ . '/lib/permissions_helper.php';
perm_ensure_schema();
require_perm('view_rejected', 'merchants-list.php');
$canDeleteRejected = has_perm('act_delete_rejected');

/* shared decrypt helpers (copied from merchants-list.php pattern) */
function safe($val)
{
    static $kmsCache = [];
    static $valueCache = [];

    if (is_null($val)) return '';
    if (!is_string($val)) return $val;

    if (isset($valueCache[$val])) return $valueCache[$val];

    global $kmsClient;

    $decoded = json_decode(base64_decode($val), true);

    if (!is_array($decoded) || !isset($decoded['key'])) {
        $valueCache[$val] = $val;
        return $val;
    }

    try {
        $keyHash = $decoded['key'];
        if (isset($kmsCache[$keyHash])) {
            $plainKey = $kmsCache[$keyHash];
        } else {
            $result = $kmsClient->decrypt(['CiphertextBlob' => base64_decode($decoded['key'])]);
            $plainKey = $result['Plaintext'];
            $kmsCache[$keyHash] = $plainKey;
        }

        $decrypted = openssl_decrypt(
            base64_decode($decoded['ciphertext']),
            'aes-256-gcm',
            $plainKey,
            OPENSSL_RAW_DATA,
            base64_decode($decoded['iv']),
            base64_decode($decoded['tag'])
        );

        $final = $decrypted !== false ? $decrypted : '';
        $valueCache[$val] = $final;
        return $final;
    } catch (Exception $e) {
        return '';
    }
}

function autoDecryptRow($row)
{
    if (!is_array($row)) return $row;
    $allowedFields = [
        'businessname', 'fullname', 'fullnameadn', 'gstin', 'pan',
        'status', 'coment', 'merchant_flag', 'rejected_by_admin'
    ];
    foreach ($row as $key => $val) {
        if (in_array($key, $allowedFields)) {
            $row[$key] = safe($val);
        }
    }
    return $row;
}

if (isset($_SESSION['user'])) {
    foreach ($_SESSION['user'] as $k => $v) {
        $_SESSION['user'][$k] = safe($v);
    }
}
?>

<?php include 'template/header.php'; ?>

<style>
    :root {
        --rj-ink: #0e1726;
        --rj-muted: #64748b;
        --rj-line: #e6eaf2;
        --rj-brand: #b91c1c;
    }
    body { background: #f4f6fb; font-family: 'Inter', sans-serif; }

    .rj-card {
        background: #fff;
        border-radius: 18px;
        border: 1px solid var(--rj-line);
        box-shadow: 0 4px 20px rgba(11,18,32,0.04);
    }
    .rj-table { font-size: 13px; }
    .rj-table th {
        font-size: 10.5px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.6px;
        background: #fef2f2;
        color: #991b1b;
        padding: 12px 14px;
        border-bottom: 1px solid #fecaca;
    }
    .rj-table td { padding: 12px 14px; vertical-align: middle; }
    .rj-action-row { display: inline-flex; gap: 5px; }
    .rj-act {
        display: inline-flex; align-items: center; gap: 4px;
        padding: 6px 11px; border-radius: 8px;
        font-size: 11.5px; font-weight: 600;
        text-decoration: none !important;
        border: 1px solid transparent;
        transition: 0.2s;
    }
    .rj-act i { font-size: 13px; }
    .rj-pdf    { background: #dbeafe; color: #1d4ed8; border-color: #bfdbfe; }
    .rj-pdf:hover    { background: #1d4ed8; color: #fff; }
    .rj-gst    { background: #e0e7ff; color: #4338ca; border-color: #c7d2fe; }
    .rj-gst:hover    { background: #4338ca; color: #fff; }
    .rj-logs   { background: #cffafe; color: #0e7490; border-color: #67e8f9; }
    .rj-logs:hover   { background: #0e7490; color: #fff; }
    .rj-del    { background: #fee2e2; color: #b91c1c; border-color: #fca5a5; cursor: pointer; }
    .rj-del:hover    { background: #b91c1c; color: #fff; }

    .rj-rejected-pill {
        display: inline-flex; align-items: center; gap: 4px;
        padding: 4px 10px; border-radius: 100px;
        background: #fee2e2; color: #b91c1c;
        font-size: 10.5px; font-weight: 700;
        letter-spacing: 0.3px;
    }
    .rj-by {
        font-size: 11px; color: var(--rj-muted);
        font-family: 'JetBrains Mono', monospace;
    }
    .rj-search {
        position: relative; max-width: 420px; flex: 1 1 320px;
    }
    .rj-search input {
        width: 100%; padding: 11px 16px 11px 42px;
        border: 1px solid var(--rj-line); border-radius: 12px;
        background: #f8fafc; font-size: 13.5px;
    }
    .rj-search i {
        position: absolute; left: 14px; top: 50%; transform: translateY(-50%);
        color: #94a3b8; font-size: 18px;
    }

    /* modal */
    .rjm-modal { position: fixed; inset: 0; background: rgba(11,18,32,0.6); backdrop-filter: blur(8px); z-index: 9999; display: none; align-items: center; justify-content: center; }
    .rjm-modal.show { display: flex; }
    .rjm-card { background: #fff; border-radius: 18px; padding: 30px; width: 95%; max-width: 420px; box-shadow: 0 30px 80px rgba(0,0,0,0.25); animation: rjmPop .3s ease; }
    @keyframes rjmPop { from { transform: scale(0.85); opacity: 0; } to { transform: scale(1); opacity: 1; } }
    .rjm-ic { width: 64px; height: 64px; border-radius: 50%; background: linear-gradient(135deg, #fee2e2, #fecaca); color: #dc2626; display: grid; place-items: center; font-size: 32px; margin: 0 auto 18px; }
    .rjm-card h3 { font-size: 20px; font-weight: 800; color: var(--rj-ink); margin: 0 0 6px; text-align: center; }
    .rjm-sub { color: var(--rj-muted); font-size: 13.5px; text-align: center; margin: 0 0 20px; }
    .rjm-target { background: #fef2f2; border: 1px solid #fecaca; color: #b91c1c; padding: 8px 14px; border-radius: 10px; text-align: center; font-size: 12.5px; font-weight: 600; margin-bottom: 18px; font-family: 'JetBrains Mono', monospace; }
    .rjm-error { background: #fef2f2; border-left: 3px solid #ef4444; color: #b91c1c; padding: 9px 12px; border-radius: 8px; font-size: 12.5px; margin-bottom: 14px; display: none; }
    .rjm-error.show { display: block; }
    .rjm-input-wrap { position: relative; margin-bottom: 14px; }
    .rjm-input-wrap i { position: absolute; left: 14px; top: 50%; transform: translateY(-50%); color: #94a3b8; font-size: 18px; }
    .rjm-input { width: 100%; height: 46px; padding: 0 14px 0 42px; border: 1px solid var(--rj-line); border-radius: 10px; font-size: 14px; background: #f8fafc; }
    .rjm-input:focus { outline: none; background: #fff; border-color: #ef4444; box-shadow: 0 0 0 4px rgba(239,68,68,0.10); }
    .rjm-actions { display: flex; gap: 10px; }
    .rjm-btn { flex: 1; padding: 12px; border-radius: 10px; font-weight: 600; font-size: 14px; border: 1px solid transparent; cursor: pointer; transition: 0.2s; display: inline-flex; align-items: center; justify-content: center; gap: 6px; }
    .rjm-btn-cancel { background: #f1f5f9; color: #475569; border-color: #e2e8f0; }
    .rjm-btn-cancel:hover { background: #e2e8f0; }
    .rjm-btn-delete { background: linear-gradient(135deg, #ef4444, #dc2626); color: #fff; box-shadow: 0 6px 18px rgba(239,68,68,0.30); }
    .rjm-btn-delete:hover { transform: translateY(-1px); box-shadow: 0 10px 24px rgba(239,68,68,0.40); }
    .rjm-btn-delete:disabled { opacity: 0.7; cursor: not-allowed; }
    .rjm-spinner { width: 14px; height: 14px; border: 2px solid rgba(255,255,255,0.4); border-top-color: #fff; border-radius: 50%; animation: rjmSpin 0.7s linear infinite; }
    @keyframes rjmSpin { to { transform: rotate(360deg); } }
</style>

<div class="wrapper">
    <?php include 'template/sidebar-header.php'; ?>

    <div class="page-wrapper">
        <div class="page-content">

            <div class="page-breadcrumb d-none d-sm-flex align-items-center mb-3">
                <div class="breadcrumb-title pe-3">
                    <i class='bx bx-x-circle' style="color:#b91c1c"></i> Rejected Applications
                </div>
            </div>

            <?php
            // Pagination
            $limit = 10;
            $page  = isset($_GET['page']) && is_numeric($_GET['page']) ? (int)$_GET['page'] : 1;
            if ($page <= 0) $page = 1;
            $offset = ($page - 1) * $limit;

            $totalRes  = mysqli_query($mysqli, "SELECT COUNT(*) AS total FROM business_applications WHERE rejected_application = 'yes'");
            $totalRow  = mysqli_fetch_assoc($totalRes);
            $totalRecs = (int)$totalRow['total'];
            $totalPages = max(1, ceil($totalRecs / $limit));

            $sql = "SELECT * FROM business_applications WHERE rejected_application = 'yes' ORDER BY rejected_at DESC LIMIT $limit OFFSET $offset";
            $result = mysqli_query($mysqli, $sql);
            ?>

            <div class="rj-card">
                <div class="card-body p-4">

                    <!-- toolbar -->
                    <div class="d-flex align-items-center gap-3 mb-4 flex-wrap">
                        <div class="rj-search">
                            <i class="bx bx-search"></i>
                            <input type="text" id="searchInput" placeholder="Search by business name, signatory, application ID…">
                        </div>
                        <div class="ms-auto">
                            <span class="rj-rejected-pill">⚠ Total Rejected: <?= $totalRecs ?></span>
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="table rj-table mb-0">
                            <thead>
                                <tr>
                                    <th>App ID</th>
                                    <th>Business Name</th>
                                    <th>Signatory</th>
                                    <th>Rejected By</th>
                                    <th>Rejected On</th>
                                    <th class="text-center">Actions</th>
                                </tr>
                            </thead>
                            <tbody id="merchantTable">
                            <?php while ($row = mysqli_fetch_assoc($result)):
                                $row = autoDecryptRow($row);
                                $id           = $row['id'];
                                $businessname = $row['businessname'] ?: '—';
                                $fullname     = $row['fullname']     ?: $row['fullnameadn'] ;
                                $gstin        = $row['gstin']        ?: '';
                                $pan          = $row['pan']          ?: '';
                                $rejBy        = $row['rejected_by_admin'] ?: '—';
                                $rejAt        = $row['rejected_at']   ? date('d M Y · h:i A', strtotime($row['rejected_at'])) : '—';
                            ?>
                                <tr>
                                    <td><b>#<?= htmlspecialchars($id) ?></b></td>
                                    <td><?= htmlspecialchars($businessname) ?></td>
                                    <td><?= htmlspecialchars($fullname) ?></td>
                                    <td><span class="rj-by"><?= htmlspecialchars($rejBy) ?></span></td>
                                    <td><small class="text-muted"><?= $rejAt ?></small></td>
                                    <td class="text-center">
                                        <div class="rj-action-row">
                                            <a href="merchants/merchant_application.php?id=<?= urlencode($id) ?>&gstin=<?= urlencode($gstin) ?>&pan=<?= urlencode($pan) ?>" target="_blank" class="rj-act rj-pdf">
                                                <i class="bx bxs-file-pdf"></i> PDF
                                            </a>
                                            <a href="ajax/view_gst_returns.php?gstin=<?= urlencode($gstin) ?>&application_id=<?= urlencode($id) ?>" target="_blank" class="rj-act rj-gst">
                                                <i class="bx bxs-report"></i> GST
                                            </a>
                                            <a href="audit/view_audit.php?id=<?= urlencode($id) ?>" target="_blank" class="rj-act rj-logs">
                                                <i class="bx bx-history"></i> Logs
                                            </a>
                                            <?php if ($canDeleteRejected): ?>
                                            <button type="button" class="rj-act rj-del" onclick="openRejDelete('<?= htmlspecialchars($id, ENT_QUOTES) ?>', '<?= htmlspecialchars($businessname, ENT_QUOTES) ?>')">
                                                <i class="bx bxs-trash"></i> Delete
                                            </button>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endwhile; ?>

                            <?php if ($totalRecs === 0): ?>
                                <tr><td colspan="6" class="text-center text-muted p-5"><i class="bx bx-check-circle" style="font-size:42px;display:block;margin-bottom:8px;color:#cbd5e1"></i>No rejected applications</td></tr>
                            <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <?php if ($totalRecs > 0): ?>
                    <div class="mt-4 text-center">
                        <nav>
                            <ul class="pagination justify-content-center">
                                <li class="page-item <?= ($page <= 1) ? 'disabled' : '' ?>">
                                    <a class="page-link" href="?page=<?= max(1, $page - 1) ?>">Previous</a>
                                </li>
                                <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                                    <li class="page-item <?= ($i == $page) ? 'active' : '' ?>">
                                        <a class="page-link" href="?page=<?= $i ?>"><?= $i ?></a>
                                    </li>
                                <?php endfor; ?>
                                <li class="page-item <?= ($page >= $totalPages) ? 'disabled' : '' ?>">
                                    <a class="page-link" href="?page=<?= min($totalPages, $page + 1) ?>">Next</a>
                                </li>
                            </ul>
                        </nav>
                    </div>
                    <?php endif; ?>

                </div>
            </div>

        </div>
    </div>

    <!-- ============ DELETE MODAL ============ -->
    <div class="rjm-modal" id="rejDeleteModal">
        <div class="rjm-card">
            <div class="rjm-ic"><i class="bx bxs-error"></i></div>
            <h3>Delete Rejected Application?</h3>
            <p class="rjm-sub">This is <b>irreversible</b>. The application + documents will be permanently removed.</p>
            <div class="rjm-target" id="rjmTargetInfo"></div>
            <div class="rjm-error" id="rjmError"></div>
            <div class="rjm-input-wrap">
                <i class="bx bx-lock-alt"></i>
                <input type="password" class="rjm-input" id="rjmPassword" placeholder="Your admin password" autocomplete="new-password">
            </div>
            <div class="rjm-actions">
                <button type="button" class="rjm-btn rjm-btn-cancel" onclick="closeRejDelete()">Cancel</button>
                <button type="button" class="rjm-btn rjm-btn-delete" id="rjmConfirmBtn" onclick="confirmRejDelete()"><i class="bx bxs-trash"></i> Delete Forever</button>
            </div>
        </div>
    </div>

    <script>
        document.getElementById('searchInput').addEventListener('keyup', function() {
            const filter = this.value.toUpperCase();
            document.querySelectorAll('#merchantTable tr').forEach(row => {
                const text = row.textContent || row.innerText;
                row.style.display = text.toUpperCase().includes(filter) ? '' : 'none';
            });
        });

        let rjmId = null;
        function openRejDelete(id, name) {
            rjmId = id;
            document.getElementById('rjmTargetInfo').textContent = '#' + id + ' · ' + name;
            document.getElementById('rjmPassword').value = '';
            document.getElementById('rjmError').classList.remove('show');
            document.getElementById('rejDeleteModal').classList.add('show');
            setTimeout(() => document.getElementById('rjmPassword').focus(), 200);
        }
        function closeRejDelete() {
            document.getElementById('rejDeleteModal').classList.remove('show');
            rjmId = null;
        }
        function showRjmError(msg) {
            const e = document.getElementById('rjmError');
            e.textContent = msg;
            e.classList.add('show');
        }
        function confirmRejDelete() {
            const pwd = document.getElementById('rjmPassword').value.trim();
            if (!pwd) { showRjmError('Please enter your admin password'); return; }
            if (!rjmId) { showRjmError('No application selected'); return; }

            const btn = document.getElementById('rjmConfirmBtn');
            const orig = btn.innerHTML;
            btn.innerHTML = '<span class="rjm-spinner"></span> Deleting…';
            btn.disabled = true;

            const fd = new FormData();
            fd.append('id', rjmId);
            fd.append('password', pwd);

            fetch('delete_reject_application.php', { method: 'POST', body: fd })
                .then(r => r.json())
                .then(d => {
                    if (d.status === 'success') {
                        btn.innerHTML = '<i class="bx bx-check"></i> Deleted';
                        setTimeout(() => location.reload(), 500);
                    } else {
                        showRjmError(d.message || 'Delete failed');
                        btn.innerHTML = orig;
                        btn.disabled = false;
                    }
                })
                .catch(() => {
                    showRjmError('Server error');
                    btn.innerHTML = orig;
                    btn.disabled = false;
                });
        }
        document.getElementById('rjmPassword').addEventListener('keyup', function(e) { if (e.key === 'Enter') confirmRejDelete(); });
        document.addEventListener('keyup', function(e) { if (e.key === 'Escape' && document.getElementById('rejDeleteModal').classList.contains('show')) closeRejDelete(); });
    </script>

</div>
