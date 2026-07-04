<?php
include 'db.php';

// ini_set('display_errors', 1);
// ini_set('display_startup_errors', 1);
// error_reporting(E_ALL);

session_start();




include __DIR__ . '/auth/kms/kms_config.php';
if (!function_exists('encryptData')) { require_once __DIR__ . '/auth/kms/kms_helper.php'; }



if (isset($_SESSION['merchant_info']) && !empty($_SESSION['merchant_info']['email'])) {
	// ✅ MERCHANT LOGIN
	header("Location: merchants/dashboard.php");
	exit;
}

/* F-26 / RBAC: only logged-in staff with view_merchants perm */
if (!isset($_SESSION['user']) || !is_array($_SESSION['user'])) {
	header("Location: admin_login.php");
	exit;
}
require_once __DIR__ . '/lib/permissions_helper.php';
perm_ensure_schema();
require_once __DIR__ . '/lib/pg_push_helper.php';
pg_ensure_response_columns($mysqli);
require_once __DIR__ . '/lib/settings_helper.php';
$deleteButtonsEnabled = setting_is_on('enable_delete_buttons');

/* Secondary bank feature flags */
require_once __DIR__ . '/lib/secondary_bank_helper.php';
sb_ensure_columns($mysqli);
$secondaryBankEnabled = sb_is_enabled();
$canSecondaryBank     = $secondaryBankEnabled && has_perm('act_secondary_bank');

/* Channel partner feature */
require_once __DIR__ . '/lib/channel_helper.php';
/* per-channel sub-merchant-panel allow flag (admin-controlled) */
@mysqli_query($mysqli, "ALTER TABLE merchant_info ADD COLUMN cp_submerchant_allowed TINYINT(1) NOT NULL DEFAULT 0");
chc_ensure_schema($mysqli);
$canMakeChannel = has_perm('act_make_channel');
/* No redirect target → inline 403 deny page if the user lacks the perm.
   (Redirecting to admin_login.php here could cause a loop for a logged-in
    user who happens to have no useful permissions.) */
/* ── VERIFICATION VIEW (maker) ──
   ?view=verification → same page, same buttons & perms, but ONLY
   checker-passed applications. Gate = view_verification instead of
   view_merchants (maker ko merchants ka full access dena zaroori nahi). */
$__isVerifView = (($_GET['view'] ?? '') === 'verification');
if ($__isVerifView) {
    require_perm('view_verification', 'admin_dashboard.php');
} else {
    require_perm('view_merchants');
}
$canEditMerchant   = has_perm('act_edit_merchant');
$canPushMerchant   = has_perm('act_push_merchant');
$canDeleteMerchant = has_perm('act_delete_merchant') && $deleteButtonsEnabled;
$canCheckerPass    = has_perm('act_checker_pass');   /* maker-checker: checker role */
$canRequestDocs    = has_perm('act_request_documents');   /* request extra documents */
/* Status button:
   - act_edit_merchant     → har jagah (normal merchants list + verification)
   - act_update_status     → SIRF verification view me (maker ka scope wahi tak) */
$canQuickStatus    = has_perm('act_edit_merchant') || ($__isVerifView && has_perm('act_update_status'));

/* checker columns may not exist yet on a fresh DB (created on first pass) */
$__chkColExists = false;
$__r = @mysqli_query($mysqli, "SHOW COLUMNS FROM business_applications LIKE 'checker_status'");
if ($__r) { $__chkColExists = mysqli_num_rows($__r) > 0; mysqli_free_result($__r); }

/* ── "Approved by" — stores the staff EMAIL that set status to Approved/Verified.
      Auto-add the column, then one-time best-effort backfill from audit_logs
      for existing approved/verified rows. The list joins users by this email
      to show username + email. ── */
$__abr = @mysqli_query($mysqli, "SHOW COLUMNS FROM business_applications LIKE 'approved_by'");
if ($__abr) {
    if (mysqli_num_rows($__abr) === 0) {
        /* TEXT — holds the KMS-encrypted email envelope (much longer than an email) */
        @mysqli_query($mysqli, "ALTER TABLE business_applications ADD COLUMN `approved_by` TEXT NULL");
    } else {
        $__abrow = mysqli_fetch_assoc($__abr);
        if (stripos((string)($__abrow['Type'] ?? ''), 'varchar') !== false) {
            @mysqli_query($mysqli, "ALTER TABLE business_applications MODIFY `approved_by` TEXT NULL");
        }
    }
    mysqli_free_result($__abr);
}
/* merchant_on_pg_by — who pushed Merchant-on-PG (encrypted email) */
$__mbr = @mysqli_query($mysqli, "SHOW COLUMNS FROM business_applications LIKE 'merchant_on_pg_by'");
if ($__mbr) {
    if (mysqli_num_rows($__mbr) === 0) {
        @mysqli_query($mysqli, "ALTER TABLE business_applications ADD COLUMN `merchant_on_pg_by` TEXT NULL");
    }
    mysqli_free_result($__mbr);
}
if (function_exists('encryptData')) {
    $__mbf = @mysqli_query($mysqli, "
        SELECT src.application_id AS aid, src.admin_email AS em
          FROM (
                SELECT al.application_id, al.admin_email
                  FROM audit_logs al
                  JOIN (
                        SELECT application_id, MAX(id) AS mid
                          FROM audit_logs
                         WHERE action_type = 'PUSH_MERCHANT_TECH_TO_PG'
                           AND admin_email IS NOT NULL AND admin_email <> '' AND admin_email <> 'unknown'
                      GROUP BY application_id
                       ) lk ON lk.application_id = al.application_id AND lk.mid = al.id
               ) src
          JOIN business_applications ba ON ba.id = src.application_id
         WHERE (ba.merchant_on_pg_by IS NULL OR ba.merchant_on_pg_by = '')
           AND ba.pg_merchant_id IS NOT NULL AND TRIM(ba.pg_merchant_id) <> ''
    ");
    if ($__mbf) {
        $__mbUp = $mysqli->prepare("UPDATE business_applications SET merchant_on_pg_by = ? WHERE id = ? LIMIT 1");
        while ($__mbr2 = mysqli_fetch_assoc($__mbf)) {
            $__enc = encryptData((string)$__mbr2['em']);
            $__aid = (string)$__mbr2['aid'];
            if ($__mbUp) { $__mbUp->bind_param("ss", $__enc, $__aid); $__mbUp->execute(); }
        }
        if ($__mbUp) $__mbUp->close();
        mysqli_free_result($__mbf);
    }
}

/* approved_at — when the application was approved/verified (plaintext datetime) */
$__atr = @mysqli_query($mysqli, "SHOW COLUMNS FROM business_applications LIKE 'approved_at'");
if ($__atr) {
    if (mysqli_num_rows($__atr) === 0) {
        @mysqli_query($mysqli, "ALTER TABLE business_applications ADD COLUMN `approved_at` DATETIME NULL");
    }
    mysqli_free_result($__atr);
}
/* Backfill (best-effort, ENCRYPTED email + date) for ANY approved/verified row
   still missing approved_by, using the latest audit_logs row whose change set the
   status to Approved/Verified. Only touches NULL rows → no-op once filled. */
if (function_exists('encryptData')) {
    $__bf = @mysqli_query($mysqli, "
        SELECT src.application_id AS aid, src.admin_email AS em, src.created_at AS dt
          FROM (
                SELECT al.application_id, al.admin_email, al.created_at
                  FROM audit_logs al
                  JOIN (
                        SELECT application_id, MAX(id) AS mid
                          FROM audit_logs
                         WHERE (new_value LIKE '%Verified%' OR new_value LIKE '%Approved%')
                           AND admin_email IS NOT NULL AND admin_email <> '' AND admin_email <> 'unknown'
                      GROUP BY application_id
                       ) lk ON lk.application_id = al.application_id AND lk.mid = al.id
               ) src
          JOIN business_applications ba ON ba.id = src.application_id
         WHERE (ba.approved_by IS NULL OR ba.approved_by = '')
           AND LOWER(ba.status) IN ('approved','verified')
    ");
    if ($__bf) {
        $__bfUp = $mysqli->prepare("UPDATE business_applications SET approved_by = ?, approved_at = ? WHERE id = ? LIMIT 1");
        while ($__bfr = mysqli_fetch_assoc($__bf)) {
            $__enc = encryptData((string)$__bfr['em']);
            $__dt  = (string)($__bfr['dt'] ?? '');
            $__aid = (string)$__bfr['aid'];
            if ($__bfUp) { $__bfUp->bind_param("sss", $__enc, $__dt, $__aid); $__bfUp->execute(); }
        }
        if ($__bfUp) $__bfUp->close();
        mysqli_free_result($__bf);
    }
}

/* email → username lookup (users.email/username are KMS-encrypted, so we
   decrypt in PHP and key by lowercased email). Used to show the approver's name. */
$__approverMap = [];
$__ures = @mysqli_query($mysqli, "SELECT username, email FROM users");
if ($__ures) {
    while ($__u = mysqli_fetch_assoc($__ures)) {
        $__em = strtolower(trim((string) safe($__u['email'] ?? '')));
        if ($__em !== '') $__approverMap[$__em] = trim((string) safe($__u['username'] ?? ''));
    }
    mysqli_free_result($__ures);
}

/* verification view ka SQL filter (sirf checker-passed rows) */
$__verifWhere   = ($__isVerifView && $__chkColExists) ? " AND checker_status = 'passed' "    : ($__isVerifView ? " AND 1=0 " : "");
$__verifWhereBa = ($__isVerifView && $__chkColExists) ? " AND ba.checker_status = 'passed' " : ($__isVerifView ? " AND 1=0 " : "");

// echo "<pre>";
// print_r($_SESSION['user']);
// exit;

/* 🔐 AUTO SAFE DECRYPT */

function safe($val)
{
	static $kmsCache = [];   // 🔥 KMS key cache
	static $valueCache = []; // 🔥 full value cache (SUPER FAST)

	if (is_null($val))
		return '';
	if (!is_string($val))
		return $val;

	/* 🔥 VALUE CACHE HIT (BIGGEST SPEED BOOST) */
	if (isset($valueCache[$val])) {
		return $valueCache[$val];
	}

	global $kmsClient;

	$decoded = json_decode(base64_decode($val), true);

	// NOT ENCRYPTED
	if (!is_array($decoded) || !isset($decoded['key'])) {
		$valueCache[$val] = $val;
		return $val;
	}

	try {

		$keyHash = $decoded['key'];

		/* 🔥 KMS CACHE */
		if (isset($kmsCache[$keyHash])) {
			$plainKey = $kmsCache[$keyHash];
		} else {
			$result = $kmsClient->decrypt([
				'CiphertextBlob' => base64_decode($decoded['key'])
			]);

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

		/* 🔥 STORE FINAL VALUE */
		$valueCache[$val] = $final;

		return $final;
	} catch (Exception $e) {
		return '';
	}
}

function autoDecryptRow($row)
{
	if (!is_array($row))
		return $row;

	/* 🔥 ONLY THESE FIELDS WILL DECRYPT */
	$allowedFields = [
		'businessname',
		'fullname',
		'entity',
		'gstin',
		'pan',
		'status',
		'coment',
		'merchant_flag',
		'merchant_pep_flag',
		'merchant_pep_flag_adn',
		'merchant_username',   /* joined from merchant_info; encrypted in DB */
	];

	foreach ($row as $key => $val) {

		if (in_array($key, $allowedFields)) {
			$row[$key] = safe($val); // 🔐 decrypt only needed
		} else {
			// ❌ skip decrypt → huge speed boost
			$row[$key] = $val;
		}
	}

	return $row;
}


/* 🔥 AUTO DECRYPT SESSION */
if (isset($_SESSION['user'])) {
	foreach ($_SESSION['user'] as $k => $v) {
		$_SESSION['user'][$k] = safe($v);
	}
}

?>

<?php include 'template/header.php'; ?>

<style>
	/* PEP eye button — yahan (head) define taaki page load pe FOUC (unstyled box) na ho */
	.pep-eye { display:inline-flex; align-items:center; justify-content:center; width:20px; height:20px; margin-left:6px;
		border:1px solid #cbd5e1; background:#fff; color:#475569; border-radius:6px; cursor:pointer; font-size:12px; padding:0; transition:.15s; }
	.pep-eye:hover { background:linear-gradient(135deg,#3b82f6,#1d4ed8); color:#fff; border-color:transparent; }

	/* Cute "fetch name" button — shown when business name is blank */
	.js-refetch-name { display:inline-flex; align-items:center; gap:5px; padding:4px 11px; border-radius:100px;
		border:1px dashed #c7d2fe; background:#eef2ff; color:#4f46e5; font-size:11.5px; font-weight:700;
		cursor:pointer; transition:.16s; white-space:nowrap; }
	.js-refetch-name:hover { background:#4f46e5; color:#fff; border-color:#4f46e5; box-shadow:0 4px 12px rgba(79,70,229,.28); }
	.js-refetch-name i { font-size:14px; }
	.js-refetch-name:disabled { opacity:.6; cursor:default; }
	.js-refetch-name .bx-spin { animation:bx-spin 1s linear infinite; }

	/* ================= MERCHANT CARD ================= */
	.merchant-card {
		border-radius: 22px;
		border: 1px solid #ececec;
		box-shadow: 0 12px 40px rgba(0, 0, 0, 0.04);
		background: #ffffff;
	}

	/* ================= SEARCH ================= */
	.radius-30 {
		border-radius: 30px !important;
	}

	#searchInput {
		border: 1px solid #e5e7eb;
		padding-left: 45px;
		transition: 0.2s ease;
	}

	#searchInput:focus {
		border-color: #3b82f6;
		box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
	}

	/* ================= TABLE ================= */
	.table {
		border-collapse: separate;
		border-spacing: 0 5px;
	}

	.table tbody tr {
		/* background: #ffffff; */
		border-radius: 16px;
		box-shadow: 0 4px 14px rgba(0, 0, 0, 0.03);
		transition: 0.2s ease;
	}

	.table tbody tr:hover {
		transform: translateY(-3px);
		box-shadow: 0 10px 25px rgba(0, 0, 0, 0.06);
	}

	.table td,
	.table th {
		vertical-align: middle;
		border-top: none !important;
		padding: 14px 18px;
	}

	/* ================= HEAD ================= */
	.merchant-head th {
		background: transparent;
		border-bottom: 1px solid #f1f1f1;
		font-weight: 600;
		font-size: 13px;
		color: #6b7280;
	}

	/* ================= STATUS BADGE ================= */
	.badge.bg-warning {
		background: #ffc107;
		color: #000;
	}

	.badge.bg-secondary {
		background: #6c757d;
	}

	.badge.bg-success {
		background: #28a745;
	}

	.badge.bg-danger {
		background: #dc3545;
	}

	.status-badge {
		border-radius: 20px;
		padding: 6px 14px;
		font-size: 12px;
		font-weight: 500;
	}

	/* ================= BUTTON ================= */
	.btn-primary {
		border-radius: 25px;
		padding: 6px 18px;
		font-weight: 500;
		box-shadow: 0 6px 18px rgba(59, 130, 246, 0.25);
	}

	.btn-primary:hover {
		transform: translateY(-2px);
	}

	/* ================= ACTION ICONS ================= */
	.order-actions a {
		padding: 6px 10px;
		border-radius: 10px;
		transition: 0.2s ease;
		font-size: 13px;
	}

	.order-actions a:hover {
		background: #f3f4f6;
	}

	/* ================= PAGINATION ================= */
	.pagination .page-link {
		border-radius: 12px;
		margin: 0 4px;
		border: 1px solid #e5e7eb;
		color: #374151;
	}

	.pagination .page-item.active .page-link {
		background: linear-gradient(135deg, #0071e3, #3b82f6);
		border: none;
	}

	.pagination .page-link:hover {
		background: #f3f4f6;
	}

	/* ================= BREADCRUMB ================= */
	.page-breadcrumb {
		/* background: #ffffff; */
		padding: 14px 20px;
		border-radius: 18px;
		box-shadow: 0 6px 20px rgba(0, 0, 0, 0.03);
		z-index: 0;
	}

	.truncate-text {
		max-width: 220px;
		/* adjust kar sakte ho */
		white-space: nowrap;
		overflow: hidden;
		text-overflow: ellipsis;
		display: block;
	}

	.comment-cell {
		max-width: 220px;
		/* 👈 fix width */
		white-space: nowrap;
		overflow: hidden;
		text-overflow: ellipsis;
	}

	/* 🚩 flag reason eye button */
	.flag-eye {
		display:inline-flex; align-items:center; justify-content:center;
		width:20px; height:20px; border-radius:6px; border:1px solid #e2e8f0;
		background:#fff; color:#64748b; cursor:pointer; font-size:12px; padding:0; transition:.18s;
	}
	.flag-eye:hover { background:linear-gradient(135deg,#3b82f6,#1d4ed8); color:#fff; border-color:transparent; box-shadow:0 3px 8px rgba(59,130,246,.3); }

	/* 🚩 flag reason slide-over panel */
	.fl-overlay { position:fixed; inset:0; background:rgba(11,18,32,.45); backdrop-filter:blur(3px); opacity:0; visibility:hidden; transition:.25s; z-index:10000; }
	.fl-overlay.open { opacity:1; visibility:visible; }
	.fl-panel { position:fixed; top:0; right:0; height:100vh; width:440px; max-width:92vw; background:#f8fafc; box-shadow:-20px 0 60px rgba(0,0,0,.22); transform:translateX(100%); transition:transform .3s cubic-bezier(.4,0,.2,1); z-index:10001; display:flex; flex-direction:column; font-family:'Inter',sans-serif; }
	.fl-overlay.open .fl-panel { transform:translateX(0); }
	.fl-head { padding:20px 22px; background:linear-gradient(135deg,#fff7ed,#ffedd5); border-bottom:1px solid #fed7aa; }
	.fl-head .fl-ic { width:40px; height:40px; border-radius:12px; background:#fff; color:#c2410c; display:grid; place-items:center; font-size:22px; box-shadow:0 4px 12px rgba(194,65,12,.18); margin-bottom:10px; }
	.fl-head h3 { margin:0; font-size:17px; font-weight:800; color:#7c2d12; letter-spacing:-.3px; }
	.fl-head p { margin:3px 0 0; font-size:12px; color:#9a3412; }
	.fl-close { position:absolute; top:16px; right:16px; width:32px; height:32px; border-radius:8px; border:none; background:rgba(0,0,0,.06); color:#7c2d12; cursor:pointer; font-size:18px; display:grid; place-items:center; }
	.fl-close:hover { background:rgba(0,0,0,.12); }
	.fl-body { flex:1; overflow-y:auto; padding:20px 22px; }
	.fl-sec-title { font-size:11px; font-weight:800; text-transform:uppercase; letter-spacing:.6px; color:#94a3b8; margin:0 0 10px; }
	.fl-reason { display:flex; gap:10px; align-items:flex-start; background:#fff; border:1px solid #fee2e2; border-left:3px solid #ef4444; border-radius:10px; padding:11px 13px; margin-bottom:9px; font-size:13px; color:#0f172a; line-height:1.45; }
	.fl-reason i { color:#ef4444; font-size:16px; flex:0 0 auto; margin-top:1px; }
	.fl-empty { text-align:center; color:#16a34a; font-size:13px; padding:30px 10px; }
	.fl-empty i { font-size:40px; display:block; margin-bottom:8px; }
	.fl-kv { background:#fff; border:1px solid #e2e8f0; border-radius:10px; overflow:hidden; margin-top:6px; }
	.fl-kv-row { display:flex; justify-content:space-between; gap:12px; padding:8px 13px; border-bottom:1px solid #f1f5f9; font-size:12.5px; }
	.fl-kv-row:last-child { border-bottom:none; }
	.fl-kv-row .k { color:#64748b; font-weight:600; }
	.fl-kv-row .v { color:#0f172a; font-weight:700; font-family:ui-monospace,monospace; text-align:right; word-break:break-all; }

	/* ============================================================
	   📊 COMPACT MERCHANTS TABLE
	============================================================ */
	.merchant-compact-table { font-size: 13px; }
	.merchant-compact-table th {
		font-size: 11.5px;
		font-weight: 700;
		text-transform: uppercase;
		letter-spacing: 0.4px;
		padding: 10px 8px;
		white-space: nowrap;
	}
	.merchant-compact-table td { padding: 6px 8px; vertical-align: middle; }
	/* ── compact PG cells so rows stay short & more rows fit ── */
	.merchant-compact-table .appg-cell { gap: 3px; }
	.merchant-compact-table .appg-push { padding: 3px 8px; font-size: 10px; }
	.merchant-compact-table .appg-pill { padding: 2px 8px; font-size: 10px; }
	.merchant-compact-table .appg-sub  { font-size: 9px; }
	.merchant-compact-table .appg-eye  { width: 20px; height: 20px; font-size: 12px; }
	.merchant-compact-table .step-pill { margin-top: 2px; }
	.merchant-compact-table .action-group { gap: 4px; }
	.merchant-compact-table .truncate-text { max-width: 160px; }
	.merchant-compact-table .comment-cell { max-width: 150px; font-size: 12px; }
	.status-badge { font-size: 11px; padding: 5px 9px; }

	/* 🚩 Flag pill (pushed / flagged / empty) */
	.flag-pill {
		display: inline-block;
		padding: 4px 10px;
		border-radius: 100px;
		font-size: 10.5px;
		font-weight: 700;
		letter-spacing: 0.3px;
		white-space: nowrap;
	}
	.flag-pill.flag-pushed {
		background: #dcfce7;
		color: #15803d;
		box-shadow: 0 0 0 1px #86efac inset;
	}
	.flag-pill.flag-flagged {
		background: #fee2e2;
		color: #b91c1c;
		box-shadow: 0 0 0 1px #fca5a5 inset;
		animation: flagPulse 2s ease-in-out infinite;
	}
	.flag-pill.flag-empty {
		background: #f1f5f9;
		color: #94a3b8;
		font-weight: 600;
	}
	@keyframes flagPulse {
		0%, 100% { box-shadow: 0 0 0 1px #fca5a5 inset, 0 0 0 0 rgba(239,68,68,0); }
		50%      { box-shadow: 0 0 0 1px #fca5a5 inset, 0 0 0 5px rgba(239,68,68,0.15); }
	}

	/* 🎯 Action chips — icon + label (clearer UX) */
	.action-group {
		display: inline-flex;
		gap: 5px;
		align-items: center;
		justify-content: flex-start;
		flex-wrap: nowrap;
	}
	.act-btn {
		display: inline-flex;
		align-items: center;
		justify-content: center;
		gap: 4px;
		padding: 5px 8px;
		border-radius: 8px;
		text-decoration: none;
		transition: 0.18s ease;
		font-size: 11px;
		font-weight: 600;
		letter-spacing: 0.2px;
		border: 1px solid transparent;
		line-height: 1;
		white-space: nowrap;
	}
	.act-btn:hover {
		transform: translateY(-1px);
		text-decoration: none;
		box-shadow: 0 4px 10px rgba(0,0,0,0.08);
	}
	.act-btn i {
		font-size: 14px;
		line-height: 1;
	}
	.act-blue    { background: #dbeafe; color: #1d4ed8; border-color: #bfdbfe; }
	.act-indigo  { background: #e0e7ff; color: #4338ca; border-color: #c7d2fe; }
	.act-green   { background: #dcfce7; color: #15803d; border-color: #86efac; }
	.act-cyan    { background: #cffafe; color: #0e7490; border-color: #67e8f9; }
	.act-amber   { background: #fef3c7; color: #92400e; border-color: #fde68a; }
	.act-red     { background: #fee2e2; color: #b91c1c; border-color: #fca5a5; }

	.act-blue:hover    { background: #1d4ed8; color: #fff; border-color: #1d4ed8; }
	.act-indigo:hover  { background: #4338ca; color: #fff; border-color: #4338ca; }
	.act-green:hover   { background: #15803d; color: #fff; border-color: #15803d; }
	.act-cyan:hover    { background: #0e7490; color: #fff; border-color: #0e7490; }
	.act-amber:hover   { background: #d97706; color: #fff; border-color: #d97706; }
	.act-red:hover     { background: #b91c1c; color: #fff; border-color: #b91c1c; }

	@media (max-width: 1200px) {
		.act-btn .label-txt { display: none; }
		.act-btn { padding: 6px 8px; }
		.act-btn i { font-size: 16px; }
	}
	@media (max-width: 991px) {
		.merchant-compact-table .truncate-text { max-width: 120px; }
		.merchant-compact-table .comment-cell  { max-width: 100px; }
	}

	/* ============================================================
	   ✨ PROFESSIONAL DESIGN — Stat cards + Toolbar + Chips
	============================================================ */

	/* page bg */
	.page-content { background: transparent; }

	/* breadcrumb cleaner */
	.page-breadcrumb {
		background: #ffffff;
		border: 1px solid #eef2f7;
	}
	.page-breadcrumb .breadcrumb-title {
		font-weight: 700;
		font-size: 18px;
		color: #0e1726;
	}
	.page-breadcrumb .btn-primary {
		background: linear-gradient(135deg, #3b82f6, #1d4ed8);
		border: none;
		border-radius: 10px;
		padding: 9px 20px;
		font-weight: 600;
		font-size: 13px;
	}
	.page-breadcrumb .btn-primary a { color: #fff !important; text-decoration: none; }

	/* 📊 STAT CARDS */
	.stat-row {
		display: grid;
		grid-template-columns: repeat(4, 1fr);
		gap: 12px;
		margin-bottom: 18px;
	}
	.stat-card {
		position: relative;
		background: #fff;
		border: 1px solid #eef2f7;
		border-radius: 14px;
		padding: 12px 15px;
		display: flex;
		align-items: center;
		gap: 12px;
		transition: transform .22s cubic-bezier(.4,0,.2,1), box-shadow .22s ease;
		overflow: hidden;
	}
	.stat-card::after {
		content: '';
		position: absolute;
		top: -34px; right: -34px;
		width: 100px; height: 100px;
		border-radius: 50%;
		opacity: 0.10;
		pointer-events: none;
	}
	.stat-ic {
		width: 40px;
		height: 40px;
		border-radius: 12px;
		display: grid;
		place-items: center;
		font-size: 21px;
		color: #fff;
		flex-shrink: 0;
	}
	/* soft tinted base + premium colored glow per accent */
	.stat-card.stat-blue  { background: linear-gradient(135deg,#f5f8ff,#fff); box-shadow: 0 1px 3px rgba(11,18,32,.04), 0 8px 22px -12px rgba(37,99,235,.30); }
	.stat-card.stat-green { background: linear-gradient(135deg,#f3fdf7,#fff); box-shadow: 0 1px 3px rgba(11,18,32,.04), 0 8px 22px -12px rgba(22,163,74,.30); }
	.stat-card.stat-amber { background: linear-gradient(135deg,#fffaf0,#fff); box-shadow: 0 1px 3px rgba(11,18,32,.04), 0 8px 22px -12px rgba(217,119,6,.30); }
	.stat-card.stat-red   { background: linear-gradient(135deg,#fff5f5,#fff); box-shadow: 0 1px 3px rgba(11,18,32,.04), 0 8px 22px -12px rgba(220,38,38,.28); }
	.stat-card.stat-blue  .stat-ic { background: linear-gradient(135deg,#3b82f6,#2563eb); box-shadow:0 6px 15px -5px rgba(37,99,235,.60); }
	.stat-card.stat-green .stat-ic { background: linear-gradient(135deg,#22c55e,#16a34a); box-shadow:0 6px 15px -5px rgba(22,163,74,.60); }
	.stat-card.stat-amber .stat-ic { background: linear-gradient(135deg,#fbbf24,#d97706); box-shadow:0 6px 15px -5px rgba(217,119,6,.60); }
	.stat-card.stat-red   .stat-ic { background: linear-gradient(135deg,#f87171,#dc2626); box-shadow:0 6px 15px -5px rgba(220,38,38,.60); }
	.stat-card.stat-blue::after  { background: #2563eb; }
	.stat-card.stat-green::after { background: #16a34a; }
	.stat-card.stat-amber::after { background: #d97706; }
	.stat-card.stat-red::after   { background: #dc2626; }
	/* lift + intensify glow on hover */
	.stat-card.stat-blue:hover  { transform: translateY(-3px); box-shadow: 0 2px 6px rgba(11,18,32,.06), 0 18px 34px -14px rgba(37,99,235,.45); }
	.stat-card.stat-green:hover { transform: translateY(-3px); box-shadow: 0 2px 6px rgba(11,18,32,.06), 0 18px 34px -14px rgba(22,163,74,.45); }
	.stat-card.stat-amber:hover { transform: translateY(-3px); box-shadow: 0 2px 6px rgba(11,18,32,.06), 0 18px 34px -14px rgba(217,119,6,.45); }
	.stat-card.stat-red:hover   { transform: translateY(-3px); box-shadow: 0 2px 6px rgba(11,18,32,.06), 0 18px 34px -14px rgba(220,38,38,.42); }

	.stat-body { min-width: 0; }
	.stat-label {
		font-size: 10px;
		font-weight: 700;
		text-transform: uppercase;
		letter-spacing: 0.8px;
		color: #94a3b8;
	}
	.stat-value {
		font-size: 21px;
		font-weight: 800;
		color: #0e1726;
		line-height: 1.05;
		margin-top: 2px;
		letter-spacing: -0.5px;
	}

	/* 🔍 TOOLBAR — search + filter chips */
	.toolbar-row {
		display: flex;
		align-items: center;
		gap: 16px;
		flex-wrap: wrap;
	}
	.search-wrapper {
		position: relative;
		flex: 1 1 320px;
		max-width: 420px;
	}
	.search-icon {
		position: absolute;
		left: 14px;
		top: 50%;
		transform: translateY(-50%);
		color: #94a3b8;
		font-size: 18px;
		pointer-events: none;
	}
	.search-input {
		width: 100%;
		padding: 11px 16px 11px 42px;
		border: 1px solid #e5e7eb;
		border-radius: 12px;
		background: #f8fafc;
		font-size: 13.5px;
		transition: 0.2s ease;
	}
	.search-input:focus {
		outline: none;
		border-color: #3b82f6;
		background: #fff;
		box-shadow: 0 0 0 4px rgba(59,130,246,0.10);
	}

	.filter-chips {
		display: inline-flex;
		gap: 6px;
		flex-wrap: wrap;
	}
	/* export button — matches the action-tab pills (subtle green, hover fills) */
	.btn-export-mini {
		display: inline-flex; align-items: center; justify-content: center; gap: 5px;
		margin-left: auto; padding: 7px 13px; border-radius: 9px;
		font-size: 11.5px; font-weight: 700; letter-spacing: .2px;
		background: #dcfce7; color: #15803d; border: 1px solid #86efac;
		cursor: pointer; white-space: nowrap; line-height: 1;
		transition: .18s ease;
	}
	.btn-export-mini i { font-size: 14px; line-height: 1; }
	.btn-export-mini:hover {
		background: #15803d; color: #fff; border-color: #15803d;
		transform: translateY(-1px); box-shadow: 0 4px 10px rgba(21,128,61,.25);
	}
	.btn-export-mini:focus-visible { outline: 2px solid #86efac; outline-offset: 2px; }
	@media (max-width: 860px) { .btn-export-mini { margin-left: 0; } }

	/* tiny entity-type chip under the business name */
	.entity-chip {
		display: inline-flex; align-items: center; gap: 4px; margin-top: 4px;
		padding: 1px 8px; border-radius: 100px;
		background: #f5f3ff; color: #6d28d9; border: 1px solid #ddd6fe;
		font-size: 9.5px; font-weight: 700; letter-spacing: .2px;
		text-transform: uppercase; white-space: nowrap;
	}
	.entity-chip i { font-size: 11px; }

	/* Docs+ : blinking red dot when merchant has submitted docs awaiting review */
	.js-xdocs-btn.has-docs-pending { position: relative; }
	.docs-pending-dot {
		position: absolute; top: -4px; right: -4px;
		width: 10px; height: 10px; border-radius: 50%;
		background: #ef4444; border: 2px solid #fff;
		box-shadow: 0 0 0 0 rgba(239,68,68,.55);
		animation: docsPulse 1.25s infinite; pointer-events: none;
	}
	@keyframes docsPulse {
		0%   { box-shadow: 0 0 0 0 rgba(239,68,68,.55); transform: scale(1); }
		70%  { box-shadow: 0 0 0 7px rgba(239,68,68,0);  transform: scale(1.05); }
		100% { box-shadow: 0 0 0 0 rgba(239,68,68,0);    transform: scale(1); }
	}
	.chip {
		display: inline-flex;
		align-items: center;
		gap: 6px;
		padding: 8px 14px;
		border-radius: 100px;
		font-size: 12.5px;
		font-weight: 600;
		border: 1px solid #e5e7eb;
		background: #fff;
		color: #475569;
		cursor: pointer;
		transition: 0.2s ease;
		white-space: nowrap;
	}
	.chip:hover {
		background: #f1f5f9;
		border-color: #cbd5e1;
	}
	.chip.chip-active {
		background: linear-gradient(135deg, #3b82f6, #1d4ed8);
		color: #fff;
		border-color: transparent;
		box-shadow: 0 4px 14px rgba(59,130,246,0.30);
	}
	.chip-count {
		display: inline-flex;
		align-items: center;
		justify-content: center;
		min-width: 20px;
		height: 20px;
		padding: 0 5px;
		box-sizing: border-box;
		border-radius: 999px;
		background: rgba(0,0,0,0.07);
		font-size: 10.5px;
		font-weight: 700;
		line-height: 1;
	}
	.chip.chip-active .chip-count {
		background: rgba(255,255,255,0.25);
	}

	/* status badges — refined pastels */
	.merchant-compact-table .badge.bg-success { background: #16a34a !important; }
	.merchant-compact-table .badge.bg-danger  { background: #dc2626 !important; }
	.merchant-compact-table .badge.bg-warning { background: #f59e0b !important; color: #fff !important; }
	.merchant-compact-table .badge.bg-secondary { background: #64748b !important; }
	.status-badge {
		border-radius: 100px !important;
		padding: 5px 12px !important;
		font-weight: 600 !important;
		letter-spacing: 0.3px;
	}

	/* table row separation */
	.merchant-compact-table tbody tr {
		background: #fff;
		border-radius: 12px;
	}
	.merchant-compact-table tbody tr td:first-child { border-radius: 12px 0 0 12px; }
	.merchant-compact-table tbody tr td:last-child  { border-radius: 0 12px 12px 0; }

	/* ============================================================
	   ❄️ FREEZE — sticky header (vertical scroll) + sticky App ID
	   column (horizontal scroll), so row actions stay easy to target.
	============================================================ */
	.table-responsive.blr {
		max-height: 72vh;
		overflow: auto;                 /* this box becomes the scroller */
	}
	/* header row freezes at the top while the body scrolls under it */
	.merchant-compact-table thead th {
		position: sticky;
		top: 0;
		z-index: 3;
		background: #f8fafc;            /* solid so rows scroll behind it */
	}
	/* App ID column (1st) freezes to the left on horizontal scroll */
	.merchant-compact-table tbody tr:not(.no-results-row) td:first-child {
		position: sticky;
		left: 0;
		z-index: 2;
		background: #fff;               /* covers columns sliding underneath */
		box-shadow: 6px 0 10px -6px rgba(15, 23, 42, 0.18);
	}
	/* top-left corner cell must sit above both sticky layers */
	.merchant-compact-table thead th:first-child {
		left: 0;
		z-index: 4;
		box-shadow: 6px 0 10px -6px rgba(15, 23, 42, 0.18);
	}

	/* pagination — modern pills */
	.pagination .page-link {
		min-width: 38px;
		text-align: center;
		font-weight: 600;
		font-size: 13px;
	}

	/* empty state row */
	.no-results-row td {
		text-align: center;
		padding: 40px !important;
		color: #94a3b8;
		font-size: 14px;
	}

	/* responsive */
	@media (max-width: 1100px) {
		.stat-row { grid-template-columns: repeat(2, 1fr); }
	}
	@media (max-width: 600px) {
		.stat-row { grid-template-columns: 1fr; }
		.toolbar-row { flex-direction: column; align-items: stretch; }
		.search-wrapper { max-width: 100%; }
	}


	/* 🛡 PEP Pills (in merchants-list) */
	.pep-stack {
		display: flex;
		flex-direction: column;
		gap: 3px;
	}
	.pep-row {
		display: inline-flex;
		align-items: center;
		gap: 5px;
		white-space: nowrap;
	}
	.pep-lbl {
		font-size: 9px;
		font-weight: 800;
		color: #94a3b8;
		background: #f1f5f9;
		padding: 1px 5px;
		border-radius: 4px;
		letter-spacing: 0.4px;
	}
	.pep-pill {
		display: inline-block;
		padding: 2px 7px;
		border-radius: 100px;
		font-size: 9.5px;
		font-weight: 700;
		letter-spacing: 0.3px;
	}
	.pep-pill.pp-flag  { background:#fee2e2; color:#b91c1c; box-shadow:0 0 0 1px #fca5a5 inset; }
	.pep-pill.pp-rev   { background:#fef3c7; color:#92400e; box-shadow:0 0 0 1px #fde68a inset; }
	.pep-pill.pp-safe  { background:#dcfce7; color:#15803d; box-shadow:0 0 0 1px #86efac inset; }
	.pep-pill.pp-empty { background:#f1f5f9; color:#94a3b8; }

	/* ============ APPLICATION-CREATE-PG COLUMN (pill + eye + push) ============ */
	.appg-cell {
		display: inline-flex;
		flex-direction: column;
		gap: 5px;
		align-items: flex-start;
	}
	.appg-row {
		display: inline-flex;
		align-items: center;
		gap: 5px;
	}
	.appg-pill {
		display: inline-flex;
		align-items: center;
		gap: 4px;
		padding: 3px 9px;
		border-radius: 100px;
		font-size: 10.5px;
		font-weight: 700;
		letter-spacing: 0.3px;
		white-space: nowrap;
	}
	.appg-pill i { font-size: 12px; }
	.appg-pill.s-ok   { background:#dcfce7; color:#15803d; box-shadow: 0 0 0 1px #86efac inset; }
	.appg-pill.s-err  { background:#fee2e2; color:#b91c1c; box-shadow: 0 0 0 1px #fca5a5 inset; }
	.appg-pill.s-none { background:#f1f5f9; color:#94a3b8; box-shadow: 0 0 0 1px #e2e8f0 inset; }

	/* Onboarding step pill — small, sits below status badge */
	.step-pill {
		display: inline-flex; align-items: center; gap: 3px;
		margin-top: 4px;
		padding: 2px 7px;
		font-size: 9.5px; font-weight: 700;
		border-radius: 100px;
		letter-spacing: 0.2px;
		line-height: 1.4;
	}
	.step-pill i { font-size: 11px; }
	.step-pill.done  { background:#dcfce7; color:#15803d; box-shadow: 0 0 0 1px #86efac inset; }
	.step-pill.mid   { background:#dbeafe; color:#1d4ed8; box-shadow: 0 0 0 1px #93c5fd inset; }
	.step-pill.early { background:#fef3c7; color:#b45309; box-shadow: 0 0 0 1px #fcd34d inset; }
	.step-pill.none  { background:#f1f5f9; color:#94a3b8; box-shadow: 0 0 0 1px #e2e8f0 inset; }
	.step-pill.submit-resp { background:#ede9fe; color:#6d28d9; box-shadow: 0 0 0 1px #c4b5fd inset; cursor:pointer; border:none; }
	.step-pill.submit-resp:hover { background:#6d28d9; color:#fff; box-shadow: 0 0 0 1px #6d28d9 inset; }

	/* Final-submit response popup */
	.fr-overlay { position:fixed; inset:0; background:rgba(11,18,32,0.55); backdrop-filter:blur(6px); display:none; align-items:center; justify-content:center; z-index:9999; padding:20px; }
	.fr-overlay.show { display:flex; }
	.fr-modal { background:#fff; border-radius:16px; width:100%; max-width:680px; max-height:88vh; overflow:hidden; box-shadow:0 30px 80px rgba(0,0,0,0.25); font-family:'Inter',sans-serif; display:flex; flex-direction:column; }
	.fr-head { padding:18px 22px; border-bottom:1px solid #e6eaf2; display:flex; align-items:center; gap:10px; }
	.fr-head h3 { margin:0; font-size:16px; font-weight:800; color:#0e1726; flex:1; }
	.fr-head .fr-when { font-size:11.5px; color:#64748b; }
	.fr-head .fr-close { background:#f1f5f9; color:#475569; border:none; width:30px; height:30px; border-radius:8px; cursor:pointer; }
	.fr-body { padding:0; overflow:auto; flex:1; }
	.fr-body pre { margin:0; padding:18px 22px; background:#0f172a; color:#e2e8f0; font-family:'JetBrains Mono', Menlo, monospace; font-size:12px; line-height:1.55; white-space:pre-wrap; word-break:break-word; }
	.fr-foot { padding:12px 22px; border-top:1px solid #e6eaf2; display:flex; gap:8px; justify-content:flex-end; background:#fafbff; }
	.fr-foot button { height:36px; padding:0 14px; border-radius:8px; font-weight:600; font-size:12.5px; border:none; cursor:pointer; }
	.fr-foot .fr-copy { background:#6d28d9; color:#fff; }
	.fr-foot .fr-copy.copied { background:#16a34a; }
	.fr-foot .fr-logs { background:#fff; color:#1d4ed8; border:1px solid #bfdbfe; }

	.appg-sub {
		font-size: 9.5px;
		color: #94a3b8;
		font-weight: 500;
		letter-spacing: 0;
	}

	.appg-eye {
		display: inline-flex;
		align-items: center;
		justify-content: center;
		width: 22px; height: 22px;
		border-radius: 6px;
		border: 1px solid #e2e8f0;
		background: #fff;
		color: #64748b;
		cursor: pointer;
		font-size: 13px;
		transition: 0.18s ease;
		padding: 0;
	}
	.appg-eye:hover {
		background: linear-gradient(135deg, #3b82f6, #1d4ed8);
		color: #fff;
		border-color: transparent;
		box-shadow: 0 3px 8px rgba(59,130,246,0.30);
		transform: translateY(-1px);
	}
	.appg-eye:disabled { opacity: 0.4; cursor: not-allowed; }

	.appg-push {
		display: inline-flex;
		align-items: center;
		gap: 5px;
		padding: 4px 9px;
		border: 1px solid #c7d2fe;
		background: #eef2ff;
		color: #4338ca;
		border-radius: 7px;
		font-size: 10.5px;
		font-weight: 700;
		cursor: pointer;
		transition: 0.2s ease;
	}
	.appg-push:hover {
		background: linear-gradient(135deg, #6366f1, #4338ca);
		color: #fff;
		border-color: transparent;
		box-shadow: 0 4px 10px rgba(99,102,241,0.30);
		transform: translateY(-1px);
	}
	.appg-push i { font-size: 12px; }
	.appg-push:disabled { opacity: 0.6; cursor: not-allowed; transform: none; }

	/* ============ APP-PG MODALS (view-saved + push-result) ============ */
	.appg-overlay {
		position: fixed; inset: 0;
		background: rgba(15, 23, 42, 0.55);
		backdrop-filter: blur(6px);
		display: none;
		align-items: center;
		justify-content: center;
		z-index: 10000;
	}
	.appg-overlay.show { display: flex; }
	.appg-modal {
		background: #fff;
		border-radius: 18px;
		width: 100%; max-width: 460px;
		overflow: hidden;
		box-shadow: 0 30px 80px rgba(0,0,0,0.30);
		animation: appgSlide 0.25s ease;
	}
	@keyframes appgSlide {
		from { opacity: 0; transform: translateY(20px) scale(.98); }
		to   { opacity: 1; transform: translateY(0) scale(1); }
	}
	.appg-mhead {
		padding: 24px 28px 8px;
		text-align: center;
		position: relative;
	}
	.appg-mclose {
		position: absolute; top: 14px; right: 14px;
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
	.appg-mclose:hover { background: #e2e8f0; color: #0f172a; }
	.appg-micon {
		width: 60px; height: 60px;
		border-radius: 50%;
		margin: 0 auto 12px;
		display: grid; place-items: center;
		font-size: 30px;
	}
	.appg-micon.ok      { background: linear-gradient(135deg, #dcfce7, #bbf7d0); color: #15803d; }
	.appg-micon.err     { background: linear-gradient(135deg, #fee2e2, #fecaca); color: #dc2626; }
	.appg-micon.none    { background: linear-gradient(135deg, #f1f5f9, #e2e8f0); color: #64748b; }
	.appg-micon.loading { background: linear-gradient(135deg, #eef2ff, #c7d2fe); color: #4338ca; }
	.appg-micon.loading i { animation: appgSpin 0.9s linear infinite; }
	@keyframes appgSpin { to { transform: rotate(360deg); } }

	/* PG-response viewer (PG Create + Merchant on PG eyes) → right-side slide panel */
	#appgViewOverlay { justify-content: flex-end; align-items: stretch; backdrop-filter: none; background: rgba(15,23,42,0.45); }
	#appgViewOverlay .appg-modal {
		width: min(460px, 100%); max-width: none; height: 100%;
		border-radius: 0; box-shadow: -14px 0 44px rgba(0,0,0,0.22);
		display: flex; flex-direction: column;
		animation: appgSlideRight .28s cubic-bezier(.4,0,.2,1);
	}
	@keyframes appgSlideRight { from { transform: translateX(48px); opacity: .3; } to { transform: translateX(0); opacity: 1; } }
	/* compact inline header: small icon + title/sub stacked beside it */
	#appgViewOverlay .appg-mhead {
		display: flex; align-items: center; gap: 12px; text-align: left;
		padding: 16px 18px; border-bottom: 1px solid #eef2f7;
	}
	#appgViewOverlay .appg-micon { width: 40px; height: 40px; font-size: 21px; margin: 0; flex-shrink: 0; }
	#appgViewOverlay .appg-mhead-txt { min-width: 0; }
	#appgViewOverlay .appg-mtitle { font-size: 15px; margin: 0 0 2px; }
	#appgViewOverlay .appg-msub { font-size: 11.5px; }
	#appgViewOverlay .appg-mclose { top: 12px; right: 12px; width: 30px; height: 30px; font-size: 16px; }
	#appgViewOverlay .appg-mbody { flex: 1 1 auto; overflow-y: auto; padding: 14px 18px 6px; }
	#appgViewOverlay .appg-mfoot { flex-shrink: 0; padding: 12px 18px; border-top: 1px solid #eef2f7; }
	#appgViewOverlay .appg-meta pre, #appgViewOverlay .appg-msgbox { font-size: 11.5px; }

	.appg-mtitle {
		font-size: 17px;
		font-weight: 800;
		color: #0f172a;
		margin: 0 0 4px;
		letter-spacing: -0.3px;
	}
	.appg-msub {
		font-size: 12.5px;
		color: #64748b;
		margin: 0;
		word-break: break-word;
	}
	.appg-mbody { padding: 12px 28px 6px; }
	.appg-msgbox {
		background: #f8fafc;
		border: 1px solid #e2e8f0;
		border-radius: 12px;
		padding: 14px 16px;
		margin-bottom: 12px;
	}
	.appg-msgbox-lbl {
		font-size: 10.5px;
		font-weight: 700;
		color: #64748b;
		text-transform: uppercase;
		letter-spacing: 0.6px;
		margin-bottom: 6px;
	}
	.appg-msgbox-text {
		font-size: 13px;
		color: #0f172a;
		line-height: 1.55;
		word-break: break-word;
		font-family: 'JetBrains Mono', 'Courier New', monospace;
		white-space: pre-wrap;
	}
	.appg-meta {
		background: #fff;
		border: 1px solid #eef2f7;
		border-radius: 12px;
		padding: 10px 14px;
		font-size: 12px;
	}
	.appg-meta .appg-mrow {
		display: flex; justify-content: space-between; gap: 12px; padding: 3px 0;
	}
	.appg-meta .appg-mrow .lbl { color: #64748b; font-weight: 600; }
	.appg-meta .appg-mrow .val { color: #0f172a; font-weight: 600; text-align: right; word-break: break-all; }

	.appg-mfoot {
		padding: 12px 28px 22px;
		display: flex;
		gap: 10px;
		justify-content: center;
	}
	.appg-mbtn {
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
	.appg-mbtn-close { background: #f1f5f9; color: #334155; }
	.appg-mbtn-close:hover { background: #e2e8f0; }
	.appg-mbtn-copy {
		background: linear-gradient(135deg, #3b82f6, #1d4ed8);
		color: #fff;
		box-shadow: 0 4px 12px rgba(59,130,246,0.30);
	}
	.appg-mbtn-copy:hover { transform: translateY(-1px); box-shadow: 0 6px 16px rgba(59,130,246,0.40); }
	.appg-mbtn-copy.copied { background: linear-gradient(135deg, #16a34a, #15803d); }

	/* ============ EXPORT TO EXCEL BUTTON ============ */
	.btn-export-excel {
		display: inline-flex;
		align-items: center;
		gap: 8px;
		padding: 9px 16px;
		background: linear-gradient(135deg, #16a34a, #15803d);
		color: #fff !important;
		font-size: 13px;
		font-weight: 600;
		border: none;
		border-radius: 10px;
		cursor: pointer;
		transition: 0.2s ease;
		box-shadow: 0 4px 14px rgba(22, 163, 74, 0.25);
		text-decoration: none;
	}
	.btn-export-excel:hover {
		transform: translateY(-1px);
		box-shadow: 0 6px 18px rgba(22, 163, 74, 0.35);
		background: linear-gradient(135deg, #15803d, #166534);
	}
	.btn-export-excel:disabled {
		opacity: 0.7;
		cursor: not-allowed;
		transform: none;
	}
	.btn-export-excel i { font-size: 17px; }

	/* ============ EXPORT MODAL/LOADER ============ */
	.exp-overlay {
		position: fixed;
		inset: 0;
		background: rgba(15, 23, 42, 0.55);
		backdrop-filter: blur(6px);
		display: none;
		align-items: center;
		justify-content: center;
		z-index: 9999;
	}
	.exp-overlay.show { display: flex; }
	.exp-modal {
		background: #fff;
		border-radius: 18px;
		padding: 32px 36px;
		min-width: 320px;
		max-width: 420px;
		text-align: center;
		box-shadow: 0 30px 80px rgba(0,0,0,0.30);
		animation: expSlide 0.25s ease;
	}
	@keyframes expSlide {
		from { opacity: 0; transform: translateY(20px) scale(.98); }
		to   { opacity: 1; transform: translateY(0) scale(1); }
	}
	.exp-spinner {
		width: 56px; height: 56px;
		margin: 0 auto 16px;
		border-radius: 50%;
		border: 4px solid #dcfce7;
		border-top-color: #16a34a;
		animation: expSpin 0.9s linear infinite;
	}
	@keyframes expSpin { to { transform: rotate(360deg); } }
	.exp-title {
		font-size: 16px;
		font-weight: 700;
		color: #0f172a;
		margin: 0 0 6px;
	}
	.exp-sub {
		font-size: 12.5px;
		color: #64748b;
		margin: 0;
	}
	.exp-success-icon {
		width: 60px; height: 60px;
		margin: 0 auto 14px;
		border-radius: 50%;
		background: linear-gradient(135deg, #dcfce7, #bbf7d0);
		color: #15803d;
		display: grid; place-items: center;
		font-size: 32px;
	}
	.exp-error-icon {
		width: 60px; height: 60px;
		margin: 0 auto 14px;
		border-radius: 50%;
		background: linear-gradient(135deg, #fee2e2, #fecaca);
		color: #dc2626;
		display: grid; place-items: center;
		font-size: 32px;
	}
	.exp-close-btn {
		display: inline-block;
		margin-top: 18px;
		padding: 9px 22px;
		border: none;
		background: #f1f5f9;
		color: #334155;
		font-weight: 600;
		border-radius: 9px;
		font-size: 13px;
		cursor: pointer;
		transition: 0.2s;
	}
	.exp-close-btn:hover { background: #e2e8f0; }

</style>

<div class="wrapper autth-img-cover-login">
	<?php include 'template/sidebar-header.php'; ?>

	<div class="page-wrapper blr1">
		<div class="page-content">
			<?php
				/* Export visibility: admin ALWAYS; other users only if setting ON (default on). */
				$__isAdminUser = isset($_SESSION['user']) && ($_SESSION['user']['role'] ?? '') === 'admin';
				$__canExport   = $__isAdminUser || (!function_exists('setting_is_on') || setting_is_on('export_show_users'));
			?>

			<?php
			// 📊 STAT COUNTS for cards
			$statsRes = mysqli_query($mysqli, "
				SELECT status, COUNT(*) AS c
				FROM business_applications
				WHERE merchant_trash='n'
				  AND (rejected_application IS NULL OR rejected_application = 'no')
				  $__verifWhere
				GROUP BY status
			");
			$stat_total = 0;
			$stat_approved = 0;
			$stat_review = 0;
			$stat_rejected = 0;
			$stat_pending = 0;
			if ($statsRes) {
				while ($r = mysqli_fetch_assoc($statsRes)) {
					$cnt = (int)$r['c'];
					$stat_total += $cnt;
					$s = strtolower(trim((string)$r['status']));
					if ($s === 'approved' || $s === 'verified') $stat_approved += $cnt;
					elseif ($s === 'in review' || $s === 'pending') $stat_review += $cnt;
					elseif ($s === 'rejected' || $s === 'cancelled') $stat_rejected += $cnt;
					else                                     $stat_pending += $cnt;
				}
			}
			?>

			<!-- 📊 STAT CARDS -->
			<div class="stat-row">
				<div class="stat-card stat-blue">
					<div class="stat-ic"><i class="bx bx-buildings"></i></div>
					<div class="stat-body">
						<div class="stat-label">Total Merchants</div>
						<div class="stat-value"><?= $stat_total ?></div>
					</div>
				</div>
				<div class="stat-card stat-green">
					<div class="stat-ic"><i class="bx bx-check-circle"></i></div>
					<div class="stat-body">
						<div class="stat-label">Approved</div>
						<div class="stat-value"><?= $stat_approved ?></div>
					</div>
				</div>
				<div class="stat-card stat-amber">
					<div class="stat-ic"><i class="bx bx-time-five"></i></div>
					<div class="stat-body">
						<div class="stat-label">In Review</div>
						<div class="stat-value"><?= $stat_review ?></div>
					</div>
				</div>
				<div class="stat-card stat-red">
					<div class="stat-ic"><i class="bx bx-x-circle"></i></div>
					<div class="stat-body">
						<div class="stat-label">Rejected</div>
						<div class="stat-value"><?= $stat_rejected ?></div>
					</div>
				</div>
			</div>

			<?php
			// Pagination setup
			$limit = 10;
			$page = isset($_GET['page']) && is_numeric($_GET['page']) ? (int) $_GET['page'] : 1;
			if ($page <= 0)
				$page = 1;
			$offset = ($page - 1) * $limit;
			// Filter merchant_id (static 'n' or dynamic via session)
			$merchant_id = 'n';
			// Total records with condition
			$total_result = mysqli_query($mysqli, "SELECT COUNT(*) AS total FROM business_applications WHERE merchant_trash = '$merchant_id' AND (rejected_application IS NULL OR rejected_application = 'no') $__verifWhere");
			if (!$total_result) {
				die("Count Query Failed: " . mysqli_error($mysqli));
			}
			$total_row = mysqli_fetch_assoc($total_result);
			$total_records = $total_row['total'];
			$total_pages = ceil($total_records / $limit);

			// Paginated data with same condition (LEFT JOIN merchant_info for username fallback)
			// + channel partner linkage:
			//   ba.is_channel / channel_code / channel_display_name → this merchant IS a channel
			//   mi.parent_channel_id / parent_channel_code           → this merchant is a SUB-merchant of a channel
			//   pba.channel_display_name (parent app)                → display name of the parent channel
			$sql = "SELECT ba.*,
			               mi.username AS merchant_username,
			               mi.merchant_id AS mi_merchant_id,
			               mi.is_channel            AS is_channel,
			               mi.cp_submerchant_allowed AS cp_allowed,
			               mi.channel_code          AS channel_code,
			               mi.channel_status        AS channel_status,
			               mi.parent_channel_id     AS parent_channel_id,
			               mi.parent_channel_code   AS parent_channel_code,
			               mi.channel_locked        AS sub_channel_locked,
			               p.channel_display_name   AS parent_channel_name,
			               p.channel_status         AS parent_channel_status,
			               pba.business_pan_name    AS parent_channel_pan_name,
			               (bd.aadhaarfile IS NOT NULL AND bd.aadhaarfile <> '')           AS has_aadhaar1,
			               (bd.personalpanfile IS NOT NULL AND bd.personalpanfile <> '')   AS has_pan1,
			               (bd.aadhaaradnfile IS NOT NULL AND bd.aadhaaradnfile <> '')         AS has_aadhaar2,
			               (bd.personalpanadnfile IS NOT NULL AND bd.personalpanadnfile <> '') AS has_pan2
			          FROM business_applications ba
			          LEFT JOIN merchant_info mi  ON mi.application_id = ba.id
			          LEFT JOIN merchant_info p   ON p.merchant_id = mi.parent_channel_id
			          LEFT JOIN business_applications pba ON pba.id = p.application_id
			          LEFT JOIN business_documents bd ON bd.application_id = ba.id
			         WHERE ba.merchant_trash = '$merchant_id'
			           AND (ba.rejected_application IS NULL OR ba.rejected_application = 'no')
			           $__verifWhereBa
			      ORDER BY ba.created_at DESC, ba.id DESC
			         LIMIT $limit OFFSET $offset";
			/* VKYC done map: latest locked session per application -> who marked it done. */
			$vkycDoneMap = [];
			$__vkq = @mysqli_query($mysqli, "SELECT t.application_id AS aid, t.locked_email AS em FROM vkyc_sessions t JOIN (SELECT application_id, MAX(id) mid FROM vkyc_sessions GROUP BY application_id) m ON m.application_id = t.application_id AND m.mid = t.id WHERE t.locked_email IS NOT NULL AND t.locked_email <> ''");
			if ($__vkq) { while ($__vr = mysqli_fetch_assoc($__vkq)) { $vkycDoneMap[(string)$__vr['aid']] = (string)$__vr['em']; } mysqli_free_result($__vkq); }
			/* VKYC allow map: applications an admin has explicitly unlocked so a normal
			   user can perform Video KYC even though the application is already Verified. */
			$vkycAllowMap = [];
			@mysqli_query($mysqli, "CREATE TABLE IF NOT EXISTS vkyc_allow (application_id VARCHAR(64) NOT NULL PRIMARY KEY, allowed_by VARCHAR(190) NULL, allowed_at DATETIME NULL)");
			if ($__vaq = @mysqli_query($mysqli, "SELECT application_id FROM vkyc_allow")) { while ($__va = mysqli_fetch_assoc($__vaq)) { $vkycAllowMap[(string)$__va['application_id']] = true; } mysqli_free_result($__vaq); }
			/* App IDs that have a saved GST log (gst_return_json) — "Fetch name"
			   button sirf inke liye dikhega (kyunki naam wahin se decrypt hota hai). */
			$gstLogSet = [];
			if ($__gl = @mysqli_query($mysqli, "SELECT application_id FROM gst_return_json")) {
				while ($__g = mysqli_fetch_assoc($__gl)) { $gstLogSet[(string)$__g['application_id']] = true; }
				mysqli_free_result($__gl);
			}

			/* Extra-docs pending review (merchant ne upload/submit kiya, abhi accept nahi hua)
			   → Docs+ button par blinking red dot. accept/reject hone par apne aap band. */
			$xdPendingMap = [];
			if ($__xd = @mysqli_query($mysqli, "SELECT application_id, COUNT(*) c FROM merchant_extra_docs WHERE status IN ('uploaded','submitted') GROUP BY application_id")) {
				while ($__xr = mysqli_fetch_assoc($__xd)) { $xdPendingMap[(string)$__xr['application_id']] = (int)$__xr['c']; }
				mysqli_free_result($__xd);
			}
			$result = mysqli_query($mysqli, $sql);
			if (!$result) {
				die("Data Query Failed: " . mysqli_error($mysqli));
			}
			?>
			<div class="card blr merchant-card">
				<div class="card-body">

					<!-- 🔍 SEARCH + FILTER -->
					<div class="toolbar-row mb-4">
						<div class="search-wrapper">
							<i class="bx bx-search search-icon"></i>
							<input type="text" class="search-input" placeholder="Search by business name, signatory, application ID…"
								id="searchInput">
						</div>
						<div class="filter-chips">
							<button class="chip chip-active" data-filter="all">All <span class="chip-count"><?= $stat_total ?></span></button>
							<button class="chip" data-filter="approved">Approved <span class="chip-count"><?= $stat_approved ?></span></button>
							<button class="chip" data-filter="in review">In Review <span class="chip-count"><?= $stat_review ?></span></button>
							<button class="chip" data-filter="rejected">Rejected <span class="chip-count"><?= $stat_rejected ?></span></button>
						</div>
						<?php if ($__canExport): ?>
							<button type="button" id="exportExcelBtn" class="btn-export-mini" title="Export all merchants data to Excel">
								<i class='bx bxs-file-export'></i><span>Export XLS</span>
							</button>
						<?php endif; ?>
					</div>

					<!-- Table -->
					<div class="table-responsive blr">
						<table class="table mb-0 blr merchant-compact-table">
							<thead class="table-light blr merchant-head">
								<tr>
									<th>App ID</th>
									<th>Business Name</th>
									<th>Signatory</th>
									<th>Status</th>
									<th>Approved By</th>
									<?php if (function_exists('is_admin_session') && is_admin_session()): ?><th>PG Create</th><?php endif; ?>
									<th>Merchant on PG</th>
									<th>Flag</th>
									<th>Politically Exposed</th>
									<th>Date</th>
									<th class="text-center">Actions</th>
									<th>Comment</th>
								</tr>
							</thead>
							<tbody id="merchantTable blr">
																<?php while ($row = mysqli_fetch_assoc($result)) {

									$row = autoDecryptRow($row);

									$id = $row['id'];
									$gstin = $row['gstin'];
									$pan = $row['pan'];
									$businessname = $row['businessname'];
									$fullname = $row['fullname'];
									$status = $row['status'];
									/* PG push allowed only when application status = Verified */
									$__isVerified = strtolower(trim((string)$status)) === 'verified';
									$coment = $row['coment'];
									$created_at  = !empty($row['created_at'])   ? date('d M Y', strtotime($row['created_at']))   : '';
									$submitted_at = (!empty($row['submitted_at']) && $row['submitted_at'] !== '0000-00-00 00:00:00')
									                ? date('d M Y', strtotime($row['submitted_at'])) : '';

									// 🔥 STATUS BADGE
									$badgeClass = 'badge bg-secondary';
									if ($status == 'Approved') {
										$badgeClass = 'badge bg-success';
									} elseif ($status == 'Rejected') {
										$badgeClass = 'badge bg-danger';
									} elseif ($status == 'Pending' || $status == 'In Review') {
										$badgeClass = 'badge bg-warning text-dark';
									} elseif ($status == 'Verified') {
										$badgeClass = 'badge bg-success';
									} elseif ($status == 'Not Completed') {
										$badgeClass = 'badge bg-secondary';
									}

									// 🚩 MERCHANT FLAG BADGE
									$flagRaw = strtolower(trim(isset($row['merchant_flag']) ? $row['merchant_flag'] : ''));
									if ($flagRaw === 'pushed') {
										$flagBadge = '<span class="flag-pill flag-pushed" title="Pushed to PG">✓ Pushed</span>';
									} elseif ($flagRaw === 'pass') {
										$flagBadge = '<span class="flag-pill flag-pushed" title="Checker passed the flag">✓ Pass</span>';
									} elseif ($flagRaw === 'flagged') {
										$flagBadge = '<span class="flag-pill flag-flagged" title="Flagged — needs review">⚠ Flagged</span>';
									} else {
										$flagBadge = '<span class="flag-pill flag-empty">Not Set</span>';
									}

									$isAdmin = function_exists('is_admin_session') ? is_admin_session()
									           : (isset($_SESSION['user']['role']) && strtolower(trim((string)$_SESSION['user']['role'])) === 'admin');
								?>

									<?php
										/* ── Channel partner row decorations ──
										   $row->is_channel              = this merchant IS a channel
										   $row->parent_channel_*        = this merchant is a sub-merchant */
										$isChannelRow      = (int)($row['is_channel'] ?? 0) === 1;
										$channelCodeRow    = (string)($row['channel_code'] ?? '');
										$channelStatusRow  = strtolower((string)($row['channel_status'] ?? 'active'));
										$parentChannelId   = (int)($row['parent_channel_id'] ?? 0);
										$parentChannelCode = (string)($row['parent_channel_code'] ?? '');
										$parentChannelName = chc_clean_name(chc_safe_decrypt((string)($row['parent_channel_name'] ?? '')));
										if ($parentChannelName === '') $parentChannelName = chc_clean_name(chc_safe_decrypt((string)($row['parent_channel_pan_name'] ?? '')));
										if ($parentChannelName === '' && $parentChannelId > 0) $parentChannelName = 'Channel #' . $parentChannelId;
									?>
									<tr>
										<td>
											<b>#<?= $id ?></b><?php if ($parentChannelId > 0): ?><span style="color:#cbd5e1;margin:0 4px;font-weight:700">·</span><span title="Sub-merchant of a channel partner" style="display:inline-flex;align-items:center;gap:3px;background:#eff6ff;color:#1d4ed8;border:1px solid #bfdbfe;padding:1px 6px;border-radius:100px;font-size:8.5px;font-weight:800;letter-spacing:0.4px;text-transform:uppercase;vertical-align:middle"><i class='bx bx-link' style="font-size:10px"></i> Sub</span><?php endif; ?>
											<?php if ($isChannelRow): ?>
												<div style="margin-top:4px">
													<span title="Channel partner code"
													      style="display:inline-flex;align-items:center;gap:4px;background:#fef3c7;color:#92400e;border:1px solid #fcd34d;padding:1px 7px;border-radius:100px;font-size:9.5px;font-weight:800;letter-spacing:0.5px;text-transform:uppercase">
														<i class='bx bx-broadcast' style="font-size:11px"></i> CHANNEL
													</span>
													<?php if ($channelCodeRow !== ''): ?>
														<div style="margin-top:3px;font-family:'JetBrains Mono',monospace;font-size:10.5px;color:#7c2d12;font-weight:700">
															<?= htmlspecialchars($channelCodeRow) ?>
														</div>
													<?php endif; ?>
													<?php if (is_admin_session()): $cpAllowed = (int)($row['cp_allowed'] ?? 0) === 1; ?>
														<button type="button" class="js-cp-allow" data-mid="<?= htmlspecialchars((string)($row['mi_merchant_id'] ?? ''), ENT_QUOTES) ?>" data-allowed="<?= $cpAllowed ? '1' : '0' ?>" title="<?= $cpAllowed ? 'Sub-merchant panel ALLOWED — click to revoke' : 'Click to ALLOW this channel partner to use the sub-merchant panel' ?>" style="margin-top:5px;display:inline-flex;align-items:center;gap:4px;padding:3px 9px;border-radius:100px;font-size:9.5px;font-weight:800;letter-spacing:.4px;text-transform:uppercase;cursor:pointer;<?= $cpAllowed ? 'background:#dcfce7;color:#166534;border:1px solid #86efac' : 'background:#f1f5f9;color:#64748b;border:1px solid #e2e8f0' ?>"><i class='bx <?= $cpAllowed ? "bx-check-shield" : "bx-lock-alt" ?>' style="font-size:11px"></i> <?= $cpAllowed ? 'Sub-merchant ON' : 'Allow sub-merchant' ?></button>
													<?php endif; ?>
												</div>
											<?php endif; ?>

											<?php if ($parentChannelId > 0): ?>
												<div style="margin-top:3px;max-width:190px">
													<div title="under <?= htmlspecialchars($parentChannelName) ?>" style="font-size:10px;color:#64748b;line-height:1.3;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">
														under <b style="color:#334155"><?= htmlspecialchars($parentChannelName) ?></b>
													</div>
													<?php if ($parentChannelCode !== ''): ?>
														<div style="margin-top:2px;font-family:'JetBrains Mono',monospace;font-size:9.5px;color:#1d4ed8;font-weight:700;white-space:nowrap;overflow:hidden;text-overflow:ellipsis"><?= htmlspecialchars($parentChannelCode) ?></div>
													<?php endif; ?>
												</div>
											<?php endif; ?>
										</td>

										<td>
											<?php if (trim((string)$businessname) !== ''): ?>
												<span class="truncate-text" title="<?= $businessname ?>">
													<?= $businessname ?>
												</span>
											<?php elseif (isset($gstLogSet[(string)$id])): ?>
												<button type="button" class="js-refetch-name" data-app-id="<?= htmlspecialchars($id, ENT_QUOTES) ?>"
												        title="Fetch business name from the saved GST data">
													<i class='bx bx-refresh'></i><span class="rf-txt">Fetch name</span>
												</button>
											<?php else: ?>
												<span class="text-muted">—</span>
											<?php endif; ?>
											<?php $entity = trim((string)($row['entity'] ?? '')); if ($entity !== ''): ?>
												<div><span class="entity-chip" title="Entity type"><i class="bx bx-buildings"></i><?= htmlspecialchars($entity) ?></span></div>
											<?php endif; ?>
										</td>

										<td>
											<?php
												$signDisplay = trim((string) $fullname);
												$signIsMerchantFallback = false;
												if ($signDisplay === '') {
													$muser = trim((string)($row['merchant_username'] ?? ''));
													if ($muser !== '') {
														$signDisplay = $muser;
														$signIsMerchantFallback = true;
													}
												}
											?>
											<span class="truncate-text" title="<?= htmlspecialchars($signDisplay, ENT_QUOTES) ?>">
												<?= htmlspecialchars($signDisplay) ?: '<span class="text-muted">—</span>' ?>
												<?php if ($signIsMerchantFallback): ?>
													<span style="display:inline-block;margin-left:6px;background:#f0fdf4;color:#15803d;border:1px solid #bbf7d0;padding:1px 7px;border-radius:100px;font-size:9.5px;font-weight:700;letter-spacing:0.4px;text-transform:uppercase;vertical-align:middle"
														  title="No signatory yet — falling back to merchant account name">Merchant</span>
												<?php endif; ?>
											</span>
										</td>

										<td>
											<div style="display:flex;align-items:center;gap:6px;flex-wrap:nowrap">
												<span class="<?= $badgeClass ?> status-badge">
													<?= $status ?>
												</span>
												<?php
													$obStep = (int)($row['onboarding_step'] ?? 0);
													if ($obStep >= 5)     $stepCls = 'step-pill done';
													elseif ($obStep >= 3) $stepCls = 'step-pill mid';
													elseif ($obStep >= 1) $stepCls = 'step-pill early';
													else                  $stepCls = 'step-pill none';
												?>
												<span class="<?= $stepCls ?>" title="Onboarding progress">
													<i class="bx bx-check-circle"></i> <?= $obStep ?>/5
												</span>
											</div>
											<?php $finalResp = (string)($row['final_submit_response'] ?? ''); $finalAt = $row['final_submit_at'] ?? null; ?>
											<?php if ($finalResp !== ''): ?>
											<div style="margin-top:5px">
												<button type="button" class="step-pill submit-resp js-final-resp"
													title="View final-submit response body"
													data-app-id="<?= htmlspecialchars($id, ENT_QUOTES) ?>"
													data-resp="<?= htmlspecialchars($finalResp, ENT_QUOTES) ?>"
													data-at="<?= $finalAt ? htmlspecialchars(date('d M Y, h:i A', strtotime($finalAt)), ENT_QUOTES) : '' ?>">
													<i class="bx bx-message-square-detail"></i> Submit Resp
												</button>
											</div>
											<?php endif; ?>
										</td>

										<td>
											<?php
												$abEmail = trim((string) safe($row['approved_by'] ?? ''));
												$abName  = $abEmail !== '' ? ($__approverMap[strtolower($abEmail)] ?? '') : '';
												$abAtRaw = trim((string)($row['approved_at'] ?? ''));
												$abAt    = ($abAtRaw !== '' && $abAtRaw !== '0000-00-00 00:00:00') ? strtotime($abAtRaw) : 0;
											?>
											<?php if ($abEmail !== '' || $abName !== ''): ?>
												<div style="display:flex;flex-direction:column;line-height:1.3">
													<?php if ($abName !== ''): ?>
														<span style="font-weight:700;font-size:12px;color:#0f172a"><?= htmlspecialchars($abName) ?></span>
													<?php endif; ?>
													<?php if ($abEmail !== ''): ?>
														<span style="font-size:10.5px;color:#64748b;font-family:ui-monospace,monospace" title="<?= htmlspecialchars($abEmail, ENT_QUOTES) ?>"><?= htmlspecialchars($abEmail) ?></span>
													<?php endif; ?>
													<?php if ($abAt > 0): ?>
														<span style="font-size:10px;color:#16a34a;font-weight:600;margin-top:2px">
															<i class="bx bx-calendar-check" style="font-size:11px;vertical-align:-1px"></i>
															<?= date('d M Y, h:i A', $abAt) ?>
														</span>
													<?php endif; ?>
												</div>
											<?php else: ?>
												<span class="text-muted">—</span>
											<?php endif; ?>
										</td>

										<?php if ($isAdmin): /* PG Create column - admin only */ ?>
										<td>
											<?php
												$appPgStatusRaw = strtolower(trim((string)($row['application_create_pg'] ?? '')));
												$appPgMsg       = (string)($row['application_create_pg_msg'] ?? '');
												$appPgAt        = $row['application_create_pg_at'] ?? null;
													$appPgResp      = (string)($row['application_create_pg_response'] ?? '');

												if ($appPgStatusRaw === 'success') {
													$appPillCls = 's-ok';   $appPillIcon = 'bx-check-circle'; $appPillText = 'Created';
												} elseif ($appPgStatusRaw === 'error' || $appPgStatusRaw === 'failed') {
													$appPillCls = 's-err';  $appPillIcon = 'bx-x-circle';     $appPillText = 'Failed';
												} else {
													$appPillCls = 's-none'; $appPillIcon = 'bx-minus-circle'; $appPillText = 'Not Pushed';
												}
											?>
											<div class="appg-cell">
												<div class="appg-row">
													<span class="appg-pill <?= $appPillCls ?>" title="<?= htmlspecialchars($appPgMsg, ENT_QUOTES) ?>">
														<i class="bx <?= $appPillIcon ?>"></i><?= $appPillText ?>
													</span>
													<?php if ($appPgMsg !== '' || $appPgAt): ?>
														<button type="button"
																class="appg-eye js-appg-eye"
																	data-response="<?= htmlspecialchars($appPgResp, ENT_QUOTES) ?>"
																title="View saved PG response"
																data-status="<?= htmlspecialchars($appPgStatusRaw, ENT_QUOTES) ?>"
																data-pill="<?= htmlspecialchars($appPillText, ENT_QUOTES) ?>"
																data-msg="<?= htmlspecialchars($appPgMsg, ENT_QUOTES) ?>"
																data-at="<?= $appPgAt ? htmlspecialchars(date('d M Y, h:i A', strtotime($appPgAt)), ENT_QUOTES) : '' ?>"
																data-app-id="<?= htmlspecialchars($id, ENT_QUOTES) ?>">
															<i class="bx bx-show"></i>
														</button>
													<?php endif; ?>
												</div>
												<?php if ($appPgAt): ?>
													<span class="appg-sub"><?= date('d M, h:i A', strtotime($appPgAt)) ?></span>
												<?php endif; ?>
												<?php
													/* PG ADD: success -> locked for users (admin can re-push); failed/not-done -> user can try */
													$appSuccess  = ($appPgStatusRaw === 'success');
													$appLocked   = ($appSuccess && !$isAdmin);
													$appDisabled = $isAdmin ? false : ((!$__isVerified) || $appSuccess);
													$appTitle    = $isAdmin
														? ($appSuccess ? 'Re-push application payload to PG' : 'Push application payload to PG')
														: ($appLocked ? 'Already created on PG -- only an admin can re-push'
														  : (!$__isVerified ? 'Enabled only when application status is Verified' : 'Push application payload to PG'));
												?>
												<button type="button"
														class="appg-push js-appg-push"
														title="<?= htmlspecialchars($appTitle, ENT_QUOTES) ?>"
														data-app-id="<?= htmlspecialchars($id, ENT_QUOTES) ?>"
														data-business="<?= htmlspecialchars($businessname, ENT_QUOTES) ?>"
														<?= $appDisabled ? 'disabled' : '' ?>>
													<i class='bx <?= $appLocked ? "bx-lock-alt" : "bx-upload" ?>'></i> <?= $appLocked ? 'Locked' : ($appSuccess ? 'Re-push' : 'Push to PG') ?>
												</button>
											</div>
										</td>
										<?php endif; /* /PG Create */ ?>

										<td>
											<?php
												$monPgStatusRaw = strtolower(trim((string)($row['merchant_on_pg'] ?? '')));
												$monPgMsg       = (string)($row['merchant_on_pg_msg'] ?? '');
												$monPgAt        = $row['merchant_on_pg_at'] ?? null;
													$monPgResp      = (string)($row['merchant_on_pg_response'] ?? '');
													$pgMerchantId   = trim((string)($row['pg_merchant_id'] ?? ''));

												if ($monPgStatusRaw === 'success') {
													$monPillCls = 's-ok';   $monPillIcon = 'bx-check-circle'; $monPillText = 'Created';
												} elseif ($monPgStatusRaw === 'error' || $monPgStatusRaw === 'failed') {
													$monPillCls = 's-err';  $monPillIcon = 'bx-x-circle';     $monPillText = 'Failed';
												} else {
													$monPillCls = 's-none'; $monPillIcon = 'bx-minus-circle'; $monPillText = 'Not Pushed';
												}
											?>
											<div class="appg-cell">
												<div class="appg-row">
													<span class="appg-pill <?= $monPillCls ?>" title="<?= htmlspecialchars($monPgMsg, ENT_QUOTES) ?>">
														<i class="bx <?= $monPillIcon ?>"></i><?= $monPillText ?>
													</span>
													<?php if ($monPgMsg !== '' || $monPgAt): ?>
														<button type="button"
																class="appg-eye js-monpg-eye"
																	data-response="<?= htmlspecialchars($monPgResp, ENT_QUOTES) ?>"
																title="View saved merchant-create response"
																data-status="<?= htmlspecialchars($monPgStatusRaw, ENT_QUOTES) ?>"
																data-pill="<?= htmlspecialchars($monPillText, ENT_QUOTES) ?>"
																data-msg="<?= htmlspecialchars($monPgMsg, ENT_QUOTES) ?>"
																data-at="<?= $monPgAt ? htmlspecialchars(date('d M Y, h:i A', strtotime($monPgAt)), ENT_QUOTES) : '' ?>"
																data-app-id="<?= htmlspecialchars($id, ENT_QUOTES) ?>">
															<i class="bx bx-show"></i>
														</button>
													<?php endif; ?>
												<?php if ($pgMerchantId !== ''): ?><span style="display:inline-flex;align-items:center;gap:3px;margin-left:4px;background:#eff6ff;color:#1d4ed8;border:1px solid #bfdbfe;padding:1px 7px;border-radius:6px;font-family:'JetBrains Mono',monospace;font-size:9.5px;font-weight:700" title="PG Merchant ID"><i class="bx bx-id-card" style="font-size:11px"></i><?= htmlspecialchars($pgMerchantId) ?></span><button type="button" class="js-api-hits" data-pg="<?= htmlspecialchars($pgMerchantId) ?>" data-app="<?= htmlspecialchars((string)($row['id'] ?? '')) ?>" data-name="<?= htmlspecialchars($pgMerchantId) ?>" title="View API fetch hits (when the PG pulled this merchant)" style="margin-left:4px;border:1px solid #bfdbfe;background:#fff;color:#1d4ed8;border-radius:6px;width:22px;height:20px;cursor:pointer;display:inline-flex;align-items:center;justify-content:center;padding:0"><i class="bx bx-show" style="font-size:12px"></i></button><?php endif; ?>
										</div>
												<?php
													$pushedBy = $pgMerchantId !== '' ? trim((string) safe($row['merchant_on_pg_by'] ?? '')) : '';
												?>
												<?php if ($monPgAt || $pushedBy !== ''): ?>
													<div style="display:flex;justify-content:space-between;align-items:center;gap:10px;width:100%">
														<span class="appg-sub"><?= $monPgAt ? date('d M, h:i A', strtotime($monPgAt)) : '' ?></span>
														<?php if ($pushedBy !== ''): ?><span style="font-size:9.5px;color:#94a3b8;white-space:nowrap" title="Pushed by">by <?= htmlspecialchars($pushedBy) ?></span><?php endif; ?>
													</div>
												<?php endif; ?>
												<button type="button"
														class="appg-push js-monpg-push"
														title="<?= ($isAdmin || $__isVerified) ? ('Push merchant tech payload to PG' . ($pgMerchantId !== '' ? ' · PG ID: '.htmlspecialchars($pgMerchantId, ENT_QUOTES) : '')) : 'Enabled only when application status is Verified' ?>"
															data-pg-merchant-id="<?= htmlspecialchars($pgMerchantId, ENT_QUOTES) ?>"
														data-app-id="<?= htmlspecialchars($id, ENT_QUOTES) ?>"
														data-business="<?= htmlspecialchars($businessname, ENT_QUOTES) ?>"
														<?= $isAdmin ? '' : (((!$__isVerified) || $pgMerchantId !== '') ? 'disabled' : '') ?>>
													<i class='bx <?= ($pgMerchantId !== '' && !$isAdmin) ? "bx-lock-alt" : "bx-upload" ?>'></i> <?= ($pgMerchantId !== '' && !$isAdmin) ? 'Locked' : ($pgMerchantId !== '' ? 'Re-push' : 'Push to PG') ?>
												</button>
											</div>
										</td>

										<td>
											<?php $flagReasonRaw = trim((string) safe($row['flag_reason'] ?? '')); ?>
											<span style="display:inline-flex;align-items:center;gap:4px">
												<?= $flagBadge ?>
												<?php if ($flagRaw === 'flagged' || $flagRaw === 'pass' || $flagReasonRaw !== ''): ?>
													<?php
													$flagBy = trim((string) safe($row['flag_by'] ?? ''));
													$flagAtRaw = trim((string)($row['flag_at'] ?? ''));
													$flagAt = ($flagAtRaw !== '' && $flagAtRaw !== '0000-00-00 00:00:00') ? date('d M Y, h:i A', strtotime($flagAtRaw)) : '';
												?>
												<button type="button" class="flag-eye js-flag-eye"
														title="View flag reason"
														data-app-id="<?= htmlspecialchars($id, ENT_QUOTES) ?>"
														data-biz="<?= htmlspecialchars($businessname, ENT_QUOTES) ?>"
														data-flag="<?= htmlspecialchars($flagRaw, ENT_QUOTES) ?>"
														data-by="<?= htmlspecialchars($flagBy, ENT_QUOTES) ?>"
														data-at="<?= htmlspecialchars($flagAt, ENT_QUOTES) ?>"
														data-reason="<?= htmlspecialchars($flagReasonRaw, ENT_QUOTES) ?>">
														<i class="bx bx-show"></i>
													</button>
												<?php endif; ?>
											</span>
										</td>

										<td>
											<?php
												$pep1 = strtolower(trim($row['merchant_pep_flag']     ?? ''));
												$pep2 = strtolower(trim($row['merchant_pep_flag_adn'] ?? ''));

												if (!function_exists('_pepPill')) {
													function _pepPill($v) {
														if ($v === 'flagged')      return '<span class="pep-pill pp-flag">⚠ Flag</span>';
														if ($v === 'under_review') return '<span class="pep-pill pp-rev">Review</span>';
														if ($v === 'safe')         return '<span class="pep-pill pp-safe">✓ Safe</span>';
														return '<span class="pep-pill pp-empty">Not Set</span>';
													}
												}
											?>
											<div class="pep-stack">
												<div class="pep-row">
													<span class="pep-lbl">S1</span><?= _pepPill($pep1) ?>
													<button type="button" class="pep-eye js-pep-eye" data-id="<?= htmlspecialchars($id, ENT_QUOTES) ?>" data-sig="1" title="View / recheck PEP — Signatory 1"><i class="bx bx-show"></i></button>
												</div>
												<div class="pep-row">
													<span class="pep-lbl">S2</span><?= _pepPill($pep2) ?>
													<button type="button" class="pep-eye js-pep-eye" data-id="<?= htmlspecialchars($id, ENT_QUOTES) ?>" data-sig="2" title="View / recheck PEP — Signatory 2"><i class="bx bx-show"></i></button>
												</div>
											</div>
										</td>

										<td>
											<div style="line-height:1.35;font-size:11px;white-space:nowrap">
												<div><span style="color:#94a3b8">Start:</span> <b style="color:#0f172a"><?= $created_at ?: '—' ?></b></div>
												<div><span style="color:#94a3b8">Submit:</span> <b style="color:<?= $submitted_at ? '#15803d' : '#cbd5e1' ?>"><?= $submitted_at ?: '—' ?></b></div>
											</div>
										</td>

										<!-- COMBINED ACTIONS — all buttons icon-only with tooltips -->
										<td>
											<div class="action-group">

												<a href="merchants/merchant_application.php?id=<?= $id ?>&gstin=<?= $gstin ?>&pan=<?= $pan ?>"
													target="_blank" class="act-btn act-blue" title="View PDF">
													<i class="bx bxs-file-pdf"></i>
													<span class="label-txt">PDF</span>
												</a>

												<a href="ajax/view_gst_returns.php?gstin=<?= $gstin ?>&application_id=<?= $id ?>"
													target="_blank" class="act-btn act-indigo" title="GST Returns">
													<i class="bx bxs-report"></i>
													<span class="label-txt">GST</span>
												</a>

												<?php if ($canPushMerchant): ?>
													<?php if ($isAdmin || $__isVerified): /* admin → always enabled; users → only when Verified */ ?>
														<a href="ajax_admin/pgonboard.php?id=<?= $id ?>"
															target="_blank" class="act-btn act-green" title="Push to PG">
															<i class="bx bx-upload"></i>
															<span class="label-txt">Push</span>
														</a>
													<?php else: ?>
														<a href="javascript:;" class="act-btn act-green" title="Enabled only when application status is Verified"
															style="opacity:.5;cursor:not-allowed" onclick="return false;">
															<i class="bx bx-upload"></i>
															<span class="label-txt">Push</span>
														</a>
													<?php endif; ?>
												<?php endif; ?>

												<a href="audit/view_audit.php?id=<?= $id ?>"
													target="_blank" class="act-btn act-cyan" title="View Change Logs" style="<?= has_perm('view_audit') ? '' : 'display:none' ?>">
													<i class="bx bx-history"></i>
													<span class="label-txt">Logs</span>
												</a>

												<?php if ($canEditMerchant || $canDeleteMerchant || $canQuickStatus || $canSecondaryBank || has_perm('view_vkyc')) { ?>
													<a href="update_application.php?id=<?= $id ?>"
														target="_blank" class="act-btn act-amber" title="Edit" data-perm="act_edit_merchant" style="<?= $canEditMerchant ? '' : 'display:none' ?>">
															<i class="bx bxs-edit"></i>
															<span class="label-txt">Edit</span>
														</a>

														<?php if ($canSecondaryBank): ?>
														<button type="button" class="act-btn act-indigo js-sb-open"
																title="Add / manage secondary bank account"
																data-app-id="<?= htmlspecialchars($id, ENT_QUOTES) ?>"
																data-biz="<?= htmlspecialchars($businessname, ENT_QUOTES) ?>">
															<i class="bx bx-credit-card-front"></i>
															<span class="label-txt">Bank+</span>
														</button>
														<?php endif; ?>


														<?php if ($__isVerified && !$isAdmin): ?><button type="button" class="act-btn" disabled title="Verified — only an admin can change the status now" style="<?= $canQuickStatus ? '' : 'display:none' ?>;background:#f1f5f9;color:#94a3b8;cursor:not-allowed"><i class="bx bx-lock-alt"></i><span class="label-txt">Locked</span></button><?php else: ?><button type="button" class="act-btn act-purple js-qs-open"
																title="Quick Status Update"
																data-app-id="<?= htmlspecialchars($id, ENT_QUOTES) ?>"
																data-biz="<?= htmlspecialchars($businessname, ENT_QUOTES) ?>"
																data-status="<?= htmlspecialchars((string)($row['status'] ?? ''), ENT_QUOTES) ?>"
																data-age-days="<?= !empty($row['created_at']) ? (int)floor((time() - strtotime((string)$row['created_at'])) / 86400) : 0 ?>"
																data-delay="<?= htmlspecialchars((string)($row['delay_reason'] ?? ''), ENT_QUOTES) ?>"
																data-kyc="<?= htmlspecialchars((string)($row['kycverification'] ?? ''), ENT_QUOTES) ?>"
																data-docs="<?= htmlspecialchars((string)($row['documentsverification'] ?? ''), ENT_QUOTES) ?>"
																data-bank="<?= htmlspecialchars((string)($row['bankverification'] ?? ''), ENT_QUOTES) ?>"
																data-prepaid="<?= htmlspecialchars((string)($row['is_prepaid'] ?? ''), ENT_QUOTES) ?>"
																data-coment="<?= htmlspecialchars((string)($row['coment'] ?? ''), ENT_QUOTES) ?>"
																data-kyccomment="<?= htmlspecialchars((string)($row['kyccomment'] ?? ''), ENT_QUOTES) ?>"
																data-docscomment="<?= htmlspecialchars((string)($row['documentscomment'] ?? ''), ENT_QUOTES) ?>"
																data-bankcomment="<?= htmlspecialchars((string)($row['bankcomment'] ?? ''), ENT_QUOTES) ?>"
																data-kyc1="<?= htmlspecialchars((string) safe($row['kyc_status_auth1'] ?? ''), ENT_QUOTES) ?>"
																data-kyc2="<?= htmlspecialchars((string) safe($row['kyc_status_auth2'] ?? ''), ENT_QUOTES) ?>"
																style="<?= $canQuickStatus ? '' : 'display:none' ?>; background:transparent">
															<i class="bx bx-list-check"></i>
															<span class="label-txt">Status</span>
														</button><?php endif; ?>

														<?php if (has_perm('view_vkyc')):
															$__vkDoneBy = $vkycDoneMap[(string)$id] ?? '';
															$__vkDone   = ($__vkDoneBy !== ''); $__vkAllowed = isset($vkycAllowMap[(string)$id]); $__vkGated = ($__vkDone || $__isVerified); $__vkLocked = (!$isAdmin && $__vkGated && !$__vkAllowed);
														?>
															<span class="vkyc-cell" data-app-id="<?= htmlspecialchars($id, ENT_QUOTES) ?>">
																<span class="vkyc-row">
																<?php if ($__vkLocked): ?>
																<button type="button" class="act-btn" disabled title="<?= $__vkDone ? 'Video KYC already done - ask an admin to Allow re-KYC' : 'Application is Verified - ask an admin to Allow Video KYC' ?>" style="background:#f1f5f9;color:#94a3b8;cursor:not-allowed;"><i class="bx bx-lock-alt"></i><span class="label-txt">Video KYC</span></button>
																<?php else: ?>
																<button type="button" class="act-btn js-vkyc-start" title="<?= $__vkDone ? 'Re-do Video KYC (admin)' : 'Start Video KYC call' ?>" data-app-id="<?= htmlspecialchars($id, ENT_QUOTES) ?>" style="background:transparent;color:#0ea5e9;"><i class="bx bx-video"></i><span class="label-txt"><?= $__vkDone ? 'Re-KYC' : 'Video KYC' ?></span></button>
																<?php endif; ?>
																<?php if ($isAdmin && $__vkGated): ?><button type="button" class="act-btn js-vkyc-allow" data-app-id="<?= htmlspecialchars($id, ENT_QUOTES) ?>" data-allowed="<?= $__vkAllowed ? '1' : '0' ?>" title="<?= $__vkAllowed ? 'Allowed - a user can perform Video KYC now (click to revoke)' : 'Allow a user to perform Video KYC on this Verified application' ?>" style="background:transparent;color:<?= $__vkAllowed ? '#16a34a' : '#d97706' ?>;padding:0 9px;"><i class="bx <?= $__vkAllowed ? 'bx-check-shield' : 'bx-lock-open-alt' ?>"></i><span class="label-txt"><?= $__vkAllowed ? 'Allowed' : 'Allow' ?></span></button><?php endif; ?><button type="button" class="act-btn js-vkyc-report" title="View Video KYC report" data-app-id="<?= htmlspecialchars($id, ENT_QUOTES) ?>" style="background:transparent;color:#6366f1;padding:0 9px;"><i class="bx bx-show"></i></button>
																</span>
																<span class="vkyc-done-line"><?php if ($__vkDone): ?><span class="vkyc-doneby" title="Video KYC done by <?= htmlspecialchars($__vkDoneBy, ENT_QUOTES) ?>"><i class="bx bx-check-shield"></i> done · <?= htmlspecialchars($__vkDoneBy, ENT_QUOTES) ?></span><?php endif; ?></span>

															</span>
															<?php endif; ?>

																<?php
																	/* Digio re-validate (regenerate KYC PDFs) — staff with push perm */
																	if (is_admin_session() || has_perm('act_push_merchant')):
																		$__hasA1 = !empty($row['has_aadhaar1']); $__hasP1 = !empty($row['has_pan1']);
																		$__hasA2 = !empty($row['has_aadhaar2']); $__hasP2 = !empty($row['has_pan2']);
																		$dotColor = function ($has) { return $has ? '#16a34a' : '#ef4444'; };
																?>
																<span class="digio-cell" style="display:inline-flex;flex-direction:column;align-items:center;gap:3px;margin-left:4px;vertical-align:middle">
																	<button type="button" class="act-btn js-digio-revalidate" title="Re-validate KYC - regenerate Aadhaar / PAN / KYC-report PDFs from Digio" data-app-id="<?= htmlspecialchars($id, ENT_QUOTES) ?>" style="background:transparent;color:#7c3aed">
																		<i class="bx bx-refresh"></i><span class="label-txt">Digio</span>
																	</button>
																	<span class="digio-dots" style="display:inline-flex;gap:8px;font-size:9px;line-height:1;color:#94a3b8">
																		<span class="js-kyc-open" data-id="<?= htmlspecialchars($id, ENT_QUOTES) ?>" data-sig="1" style="cursor:pointer" title="View KYC files & logs — Signatory 1">S1
																			<i class="bx bxs-circle" data-dot="a1" style="font-size:8px;color:<?= $dotColor($__hasA1) ?>" title="Aadhaar PDF"></i>
																			<i class="bx bxs-circle" data-dot="p1" style="font-size:8px;color:<?= $dotColor($__hasP1) ?>" title="PAN PDF"></i>
																		</span>
																		<span class="js-kyc-open" data-id="<?= htmlspecialchars($id, ENT_QUOTES) ?>" data-sig="2" style="cursor:pointer" title="View KYC files & logs — Signatory 2">S2
																			<i class="bx bxs-circle" data-dot="a2" style="font-size:8px;color:<?= $dotColor($__hasA2) ?>" title="Aadhaar PDF"></i>
																			<i class="bx bxs-circle" data-dot="p2" style="font-size:8px;color:<?= $dotColor($__hasP2) ?>" title="PAN PDF"></i>
																		</span>
																	</span>
																</span>
																<?php endif; ?>

															<a href="javascript:;" class="act-btn act-amber" title="placeholder" data-perm="act_edit_merchant" style="display:none">
														<i class="bx bxs-edit"></i>
														<span class="label-txt">Edit</span>
													</a>

													<?php if ($isChannelRow): ?>
														<a href="javascript:;" class="act-btn" title="Channel partners cannot be deleted — suspend the channel instead"
														   style="<?= $canDeleteMerchant ? '' : 'display:none' ?>;background:#f1f5f9;color:#94a3b8;cursor:not-allowed">
															<i class="bx bx-shield"></i>
															<span class="label-txt">Protected</span>
														</a>
													<?php else: ?>
														<a href="archive.php?id=<?= $id ?>" class="act-btn act-red" title="Delete" data-perm="act_delete_merchant" style="<?= $canDeleteMerchant ? '' : 'display:none' ?>"
															onclick="return confirm('⚠️ Are you sure you want to delete this application? This action cannot be undone.')">
															<i class="bx bxs-trash"></i>
															<span class="label-txt">Del</span>
														</a>
													<?php endif; ?>
												<?php } ?>

												<?php
													/* ── MAKER-CHECKER: checker final-pass button ── */
													$__chkPassed = $__chkColExists && strtolower((string)($row['checker_status'] ?? '')) === 'passed';
												?>
												<?php if ($__chkPassed): ?>
													<?php
													/* checker_by / checker_comment KMS-encrypted — decrypt for display */
													$__ckBy  = function_exists('safe') ? safe((string)($row['checker_by'] ?? '')) : (string)($row['checker_by'] ?? '');
													$__ckCmt = function_exists('safe') ? safe((string)($row['checker_comment'] ?? '')) : (string)($row['checker_comment'] ?? '');
												?>
												<a href="javascript:;" class="act-btn js-checker-view" title="View checker verification details"
													   data-app-id="<?= htmlspecialchars((string)$id, ENT_QUOTES) ?>"
													   data-biz="<?= htmlspecialchars((string)$businessname, ENT_QUOTES) ?>"
													   data-checklist="<?= htmlspecialchars((string)($row['checker_checklist'] ?? ''), ENT_QUOTES) ?>"
													   data-comment="<?= htmlspecialchars($__ckCmt, ENT_QUOTES) ?>"
													   data-flag="<?= htmlspecialchars($flagRaw, ENT_QUOTES) ?>"
													   data-by="<?= htmlspecialchars($__ckBy, ENT_QUOTES) ?>"
													   data-at="<?= htmlspecialchars((string)($row['checker_at'] ?? ''), ENT_QUOTES) ?>"
													   style="background:#dcfce7;color:#166534;border:1px solid #86efac">
														<i class="bx bx-check-shield"></i>
														<span class="label-txt">Passed</span>
													</a>
												<?php if ($isAdmin): ?>
												<a href="javascript:;" class="act-btn js-checker-btn" title="Re-run checker (admin only)"
												   data-app-id="<?= htmlspecialchars((string)$id, ENT_QUOTES) ?>"
												   data-biz="<?= htmlspecialchars((string)$businessname, ENT_QUOTES) ?>"
												   style="background:#fff7ed;color:#c2410c;border:1px solid #fed7aa">
													<i class="bx bx-revision"></i>
													<span class="label-txt">Re-check</span>
												</a>
												<?php endif; ?>
												<?php elseif ($canCheckerPass): ?>
													<a href="javascript:;" class="act-btn js-checker-btn" title="Checker — final pass this application"
													   data-app-id="<?= htmlspecialchars((string)$id, ENT_QUOTES) ?>"
													   data-biz="<?= htmlspecialchars((string)$businessname, ENT_QUOTES) ?>"
													   style="background:#f5f3ff;color:#6d28d9;border:1px solid #c4b5fd">
														<i class="bx bx-check-shield"></i>
														<span class="label-txt">Checker</span>
													</a>
												<?php endif; ?>

												<?php if ($canRequestDocs): $__xdPend = (int)($xdPendingMap[(string)$id] ?? 0); ?>
													<a href="javascript:;" class="act-btn js-xdocs-btn<?= $__xdPend > 0 ? ' has-docs-pending' : '' ?>"
													   title="Request / manage additional documents<?= $__xdPend > 0 ? ' — ' . $__xdPend . ' document(s) received, pending review' : '' ?>"
													   data-app-id="<?= htmlspecialchars((string)$id, ENT_QUOTES) ?>"
													   data-biz="<?= htmlspecialchars((string)$businessname, ENT_QUOTES) ?>"
													   style="background:#eef2ff;color:#4338ca;border:1px solid #c7d2fe">
														<i class="bx bx-folder-plus"></i>
														<span class="label-txt">Docs+</span>
														<?php if ($__xdPend > 0): ?><span class="docs-pending-dot" aria-label="Documents received, pending review"></span><?php endif; ?>
													</a>
												<?php endif; ?>

											</div>
										</td>

										<td class="comment-cell"><?= $coment ?></td>
									</tr>

								<?php } ?>
							</tbody>
						</table>
					</div>

					<!-- Pagination -->
					<div class="mt-4 text-center">
						<nav aria-label="Page navigation example">
							<ul class="pagination justify-content-center">

								<!-- Previous Button -->
								<li class="page-item <?php echo ($page <= 1) ? 'disabled' : ''; ?>">
									<a class="page-link" href="?page=<?php echo max(1, $page - 1); ?><?= $__isVerifView ? '&view=verification' : '' ?>">Previous</a>
								</li>

								<!-- Page Numbers -->
								<?php for ($i = 1; $i <= $total_pages; $i++): ?>
									<li class="page-item <?php echo ($i == $page) ? 'active' : ''; ?>">
										<a class="page-link" href="?page=<?php echo $i; ?><?= $__isVerifView ? '&view=verification' : '' ?>"><?php echo $i; ?></a>
									</li>
								<?php endfor; ?>

								<!-- Next Button -->
								<li class="page-item <?php echo ($page >= $total_pages) ? 'disabled' : ''; ?>">
									<a class="page-link"
										href="?page=<?php echo min($total_pages, $page + 1); ?><?= $__isVerifView ? '&view=verification' : '' ?>">Next</a>
								</li>

							</ul>
						</nav>
					</div>

				</div>
			</div>

		</div>
	</div>

	<!-- Search + Filter Script -->
	<script>
		(function () {
			const searchInput = document.getElementById('searchInput');
			const chips       = document.querySelectorAll('.chip');
			const rows        = document.querySelectorAll('#merchantTable\\ blr tr, .merchant-compact-table tbody tr');

			let activeFilter = 'all';
			let searchText   = '';

			function applyFilters () {
				let visibleCount = 0;
				rows.forEach(row => {
					if (row.classList.contains('no-results-row')) return;

					const text       = (row.textContent || row.innerText || '').toLowerCase();
					const statusCell = row.querySelector('.status-badge');
					const statusText = statusCell ? statusCell.textContent.trim().toLowerCase() : '';

					const matchSearch = !searchText || text.includes(searchText);
					/* "approved" chip also matches verified rows */
					const matchFilter = activeFilter === 'all'
						|| statusText === activeFilter
						|| (activeFilter === 'approved' && statusText === 'verified');

					if (matchSearch && matchFilter) {
						row.style.display = '';
						visibleCount++;
					} else {
						row.style.display = 'none';
					}
				});

				// empty state
				const tbody = document.querySelector('.merchant-compact-table tbody');
				if (tbody) {
					let empty = tbody.querySelector('.no-results-row');
					if (visibleCount === 0) {
						if (!empty) {
							const colCount = document.querySelectorAll('.merchant-compact-table thead th').length;
							empty = document.createElement('tr');
							empty.className = 'no-results-row';
							empty.innerHTML = '<td colspan="' + colCount + '"><i class="bx bx-search" style="font-size:32px;color:#cbd5e1;display:block;margin-bottom:6px"></i>No merchants match your filters</td>';
							tbody.appendChild(empty);
						}
						empty.style.display = '';
					} else if (empty) {
						empty.style.display = 'none';
					}
				}
			}

			if (searchInput) {
				searchInput.addEventListener('input', function () {
					searchText = this.value.trim().toLowerCase();
					applyFilters();
				});
			}

			chips.forEach(chip => {
				chip.addEventListener('click', function () {
					chips.forEach(c => c.classList.remove('chip-active'));
					this.classList.add('chip-active');
					activeFilter = (this.dataset.filter || 'all').toLowerCase();
					applyFilters();
				});
			});
		})();
	</script>

	<!-- ============ EXPORT TO EXCEL — MODAL + LIBRARY ============ -->
	<div class="exp-overlay" id="expOverlay">
		<div class="exp-modal" id="expModal">
			<!-- States get rendered by JS -->
			<div id="expState">
				<div class="exp-spinner"></div>
				<p class="exp-title" id="expTitle">Preparing your export…</p>
				<p class="exp-sub" id="expSub">Fetching all merchants data securely.</p>
			</div>
		</div>
	</div>

	<!-- SheetJS for client-side XLSX (CDN) -->
	<script src="https://cdnjs.cloudflare.com/ajax/libs/xlsx/0.18.5/xlsx.full.min.js"></script>

	<script>
	(function () {
		const exportBtn = document.getElementById('exportExcelBtn');
		if (!exportBtn) return;

		const overlay = document.getElementById('expOverlay');
		const stateBox = document.getElementById('expState');

		function setLoading(title, sub) {
			stateBox.innerHTML =
				'<div class="exp-spinner"></div>' +
				'<p class="exp-title">' + title + '</p>' +
				'<p class="exp-sub">' + sub + '</p>';
		}
		function setSuccess(title, sub) {
			stateBox.innerHTML =
				'<div class="exp-success-icon"><i class="bx bx-check"></i></div>' +
				'<p class="exp-title">' + title + '</p>' +
				'<p class="exp-sub">' + sub + '</p>' +
				'<button type="button" class="exp-close-btn" id="expCloseOk">Close</button>';
			document.getElementById('expCloseOk').addEventListener('click', closeOverlay);
		}
		function setError(title, sub) {
			stateBox.innerHTML =
				'<div class="exp-error-icon"><i class="bx bx-x"></i></div>' +
				'<p class="exp-title">' + title + '</p>' +
				'<p class="exp-sub">' + sub + '</p>' +
				'<button type="button" class="exp-close-btn" id="expCloseErr">Close</button>';
			document.getElementById('expCloseErr').addEventListener('click', closeOverlay);
		}
		function openOverlay() { overlay.classList.add('show'); }
		function closeOverlay() { overlay.classList.remove('show'); }

		function pad2(n) { return n < 10 ? '0' + n : '' + n; }
		function stamp() {
			const d = new Date();
			return d.getFullYear() + pad2(d.getMonth()+1) + pad2(d.getDate()) + '_' +
				   pad2(d.getHours()) + pad2(d.getMinutes()) + pad2(d.getSeconds());
		}

		/**
		 * Style helpers for SheetJS (XLSX) — minimal beautiful design
		 * Header: dark navy background, white bold text, centered
		 * Body  : alternating row tone via header tinting, thin borders
		 */
		function applySheetStyles(ws, headers, rowCount) {
			if (!ws || !headers || !headers.length) return;

			// Auto column widths based on header + sample
			const colWidths = headers.map(h => ({ wch: Math.min(Math.max(String(h).length + 4, 14), 40) }));
			ws['!cols'] = colWidths;

			// Freeze top row
			ws['!freeze'] = { xSplit: 0, ySplit: 1 };
			ws['!views'] = [{ state: 'frozen', ySplit: 1, xSplit: 0 }];

			// Note: SheetJS Community edition does NOT apply cell styles in writeFile.
			// For the visual minimal look in MS Excel, cell-style support requires xlsx-style.
			// We still set column widths + freeze pane which are universally supported.
		}

		exportBtn.addEventListener('click', async function () {
			if (exportBtn.disabled) return;
			exportBtn.disabled = true;

			openOverlay();
			setLoading('Preparing your export…', 'Fetching all merchants data securely.');

			try {
				const res = await fetch('ajax_admin/export_merchants_data.php', {
					method: 'GET',
					credentials: 'same-origin',
					cache: 'no-store'
				});

				if (!res.ok) throw new Error('HTTP ' + res.status);
				const data = await res.json();

				if (data.status !== 'success') {
					throw new Error(data.message || 'Export failed');
				}

				setLoading('Building Excel workbook…', 'Formatting sheets and columns.');

				const wb = XLSX.utils.book_new();

				// ----- Sheet 1: Applications + Documents -----
				const sheet1Rows = data.sheet1 || [];
				const sheet1Headers = data.sheet1_headers || (sheet1Rows[0] ? Object.keys(sheet1Rows[0]) : []);
				const ws1 = XLSX.utils.json_to_sheet(sheet1Rows, { header: sheet1Headers });
				applySheetStyles(ws1, sheet1Headers, sheet1Rows.length);
				XLSX.utils.book_append_sheet(wb, ws1, 'Applications & Documents');

				// ----- Sheet 2: Merchant Info -----
				const sheet2Rows = data.sheet2 || [];
				const sheet2Headers = data.sheet2_headers || (sheet2Rows[0] ? Object.keys(sheet2Rows[0]) : []);
				const ws2 = XLSX.utils.json_to_sheet(sheet2Rows, { header: sheet2Headers });
				applySheetStyles(ws2, sheet2Headers, sheet2Rows.length);
				XLSX.utils.book_append_sheet(wb, ws2, 'Merchant Info');

				const fname = 'merchants_export_' + stamp() + '.xlsx';
				XLSX.writeFile(wb, fname);

				const total1 = sheet1Rows.length;
				const total2 = sheet2Rows.length;
				setSuccess('Export ready!', 'Downloaded ' + total1 + ' application(s) and ' + total2 + ' merchant record(s).');
			} catch (err) {
				console.error('Export failed:', err);
				setError('Export failed', (err && err.message) ? err.message : 'Please try again.');
			} finally {
				exportBtn.disabled = false;
			}
		});

		// Close overlay on backdrop click / Escape
		overlay.addEventListener('click', (e) => { if (e.target === overlay) closeOverlay(); });
		document.addEventListener('keydown', (e) => {
			if (e.key === 'Escape' && overlay.classList.contains('show')) closeOverlay();
		});
	})();
	</script>

	<!-- ============ APP-PG: SAVED RESPONSE VIEWER ============ -->
	<div class="appg-overlay" id="appgViewOverlay">
		<div class="appg-modal" role="dialog" aria-modal="true">
			<div class="appg-mhead">
				<button type="button" class="appg-mclose" id="appgViewClose" aria-label="Close">
					<i class='bx bx-x'></i>
				</button>
				<div class="appg-micon" id="appgViewIcon"><i class='bx bx-info-circle'></i></div>
				<div class="appg-mhead-txt">
					<h3 class="appg-mtitle" id="appgViewTitle">Saved PG Response</h3>
					<p class="appg-msub" id="appgViewSub">This is the response stored in the database.</p>
				</div>
			</div>
			<div class="appg-mbody">
				<div class="appg-msgbox">
					<div class="appg-msgbox-lbl">Response Message</div>
					<div class="appg-msgbox-text" id="appgViewMsg">—</div>
				</div>
				<div class="appg-meta" id="appgViewMeta"></div>
				<div class="appg-hist" id="appgViewHistory"></div>
			</div>
			<div class="appg-mfoot">
				<button type="button" class="appg-mbtn appg-mbtn-copy" id="appgViewCopy">
					<i class='bx bx-copy'></i> Copy
				</button>
				<button type="button" class="appg-mbtn appg-mbtn-close" id="appgViewDone">Close</button>
			</div>
		</div>
	</div>

	<!-- ============ PEP SCREENING — RIGHT SLIDE PANEL ============ -->
	<style>
		.pep-eye { display:inline-flex; align-items:center; justify-content:center; width:20px; height:20px; margin-left:6px;
			border:1px solid #cbd5e1; background:#fff; color:#475569; border-radius:6px; cursor:pointer; font-size:12px; padding:0; transition:.15s; }
		.pep-eye:hover { background:linear-gradient(135deg,#3b82f6,#1d4ed8); color:#fff; border-color:transparent; }
		.pepx-back { position:fixed; inset:0; background:rgba(15,23,42,.45); z-index:99998; display:none; }
		.pepx-back.show { display:block; }
		.pepx-panel { position:fixed; top:0; right:0; height:100%; width:480px; max-width:94vw; background:#fff; z-index:99999;
			box-shadow:-14px 0 40px -12px rgba(15,23,42,.35); transform:translateX(100%); transition:transform .28s cubic-bezier(.2,.9,.3,1);
			display:flex; flex-direction:column; }
		.pepx-panel.show { transform:translateX(0); }
		.pepx-head { padding:18px 20px; border-bottom:1px solid #e2e8f0; display:flex; align-items:center; gap:10px; }
		.pepx-head h3 { margin:0; font-size:15px; color:#0f172a; flex:1; }
		.pepx-close { border:0; background:#f1f5f9; width:30px; height:30px; border-radius:8px; cursor:pointer; font-size:18px; color:#475569; }
		.pepx-badge { font-size:11px; font-weight:700; padding:3px 10px; border-radius:999px; }
		.pp-flag  { background:#fee2e2; color:#b91c1c; } .pp-rev { background:#fef3c7; color:#92400e; }
		.pp-safe  { background:#dcfce7; color:#15803d; } .pp-empty { background:#f1f5f9; color:#94a3b8; }
		.pepx-body { padding:16px 20px; overflow:auto; flex:1; }
		.pepx-meta { display:grid; grid-template-columns:1fr 1fr; gap:8px 14px; margin-bottom:16px; }
		.pepx-meta .k { font-size:10.5px; text-transform:uppercase; letter-spacing:.4px; color:#94a3b8; }
		.pepx-meta .v { font-size:13px; color:#0f172a; font-weight:600; word-break:break-word; }
		.pepx-sec-lbl { font-size:11px; font-weight:700; color:#475569; text-transform:uppercase; letter-spacing:.4px; margin:14px 0 6px; }
		.pepx-pre { background:#0f172a; color:#e2e8f0; padding:12px; border-radius:10px; max-height:230px; overflow:auto; font-size:11.5px;
			line-height:1.5; white-space:pre-wrap; word-break:break-word; margin:0; font-family:'JetBrains Mono',Menlo,monospace; }
		.pepx-foot { padding:14px 20px; border-top:1px solid #e2e8f0; display:flex; gap:10px; }
		.pepx-btn { flex:1; border:0; padding:11px; border-radius:9px; font-size:13px; font-weight:600; cursor:pointer; }
		.pepx-recheck { background:linear-gradient(135deg,#2563eb,#1d4ed8); color:#fff; }
		.pepx-recheck:disabled { opacity:.55; cursor:not-allowed; }
		.pepx-dismiss { background:#f1f5f9; color:#334155; }
		.pepx-note { font-size:12px; color:#64748b; }
		.pepx-hist { display:flex; flex-direction:column; gap:6px; }
		.pepx-hist-row { display:flex; flex-wrap:wrap; align-items:baseline; gap:4px 10px; background:#f8fafc; border:1px solid #eef2f7; border-radius:8px; padding:8px 10px; }
		.pepx-hist-row .who { font-size:12.5px; font-weight:700; color:#0f172a; }
		.pepx-hist-row .when { font-size:11px; color:#94a3b8; }
		.pepx-hist-row .det { flex-basis:100%; font-size:11px; color:#475569; }
	</style>
	<div class="pepx-back" id="pepxBack"></div>
	<div class="pepx-panel" id="pepxPanel" role="dialog" aria-modal="true">
		<div class="pepx-head">
			<h3 id="pepxTitle">PEP Screening</h3>
			<span class="pepx-badge pp-empty" id="pepxFlag">—</span>
			<button type="button" class="pepx-close" id="pepxClose" aria-label="Close">&times;</button>
		</div>
		<div class="pepx-body">
			<div class="pepx-meta" id="pepxMeta"></div>
			<div class="pepx-sec-lbl">Request sent</div>
			<pre class="pepx-pre" id="pepxReq">—</pre>
			<div class="pepx-sec-lbl">Response / Error</div>
			<pre class="pepx-pre" id="pepxResp">—</pre>
			<div class="pepx-sec-lbl">Recheck history (<span id="pepxHistCount">0</span>)</div>
			<div id="pepxHist" class="pepx-hist"><span class="pepx-note">—</span></div>
		</div>
		<div class="pepx-foot">
			<?php if (is_admin_session()): ?>
			<button type="button" class="pepx-btn pepx-recheck" id="pepxRecheck"><i class="bx bx-refresh"></i> Recheck PEP</button>
			<?php endif; ?>
			<button type="button" class="pepx-btn pepx-dismiss" id="pepxDismiss">Close</button>
		</div>
	</div>
	<script>
	(function () {
		const back = document.getElementById('pepxBack');
		const panel = document.getElementById('pepxPanel');
		const elTitle = document.getElementById('pepxTitle');
		const elFlag  = document.getElementById('pepxFlag');
		const elMeta  = document.getElementById('pepxMeta');
		const elReq   = document.getElementById('pepxReq');
		const elResp  = document.getElementById('pepxResp');
		const btnRe   = document.getElementById('pepxRecheck');
		let cur = { id: '', sig: 1, btn: null };

		const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]));
		const flagCls = f => ({flagged:'pp-flag', under_review:'pp-rev', safe:'pp-safe'}[f] || 'pp-empty');
		const flagTxt = f => ({flagged:'⚠ Flagged', under_review:'Under Review', safe:'✓ Safe'}[f] || 'Not Screened');
		const pretty = v => { if (v == null) return '—'; if (typeof v === 'string') { try { return JSON.stringify(JSON.parse(v), null, 2); } catch(e){ return v; } } try { return JSON.stringify(v, null, 2); } catch(e){ return String(v); } };

		function open()  { back.classList.add('show'); panel.classList.add('show'); }
		function close() { back.classList.remove('show'); panel.classList.remove('show'); }

		function render(d) {
			const f = (d.flag || '').toLowerCase();
			elFlag.className = 'pepx-badge ' + flagCls(f);
			elFlag.textContent = flagTxt(f);
			const rows = {
				'Flag': flagTxt(f), 'Risk': d.risk || '—', 'PEP Found': d.found || '—',
				'Alerts': d.alerts || '0', 'Top score': d.score || '—',
				'Client ID': d.client_id || '—', 'Checked at': d.checked_at || '—'
			};
			elMeta.innerHTML = Object.keys(rows).map(k =>
				'<div><div class="k">' + esc(k) + '</div><div class="v">' + esc(rows[k]) + '</div></div>').join('');
			elReq.textContent  = d.request ? pretty(d.request) : '(request will appear here after a recheck)';
			elResp.textContent = d.response ? pretty(d.response) : (d.message || '(no saved response — click Recheck)');

			/* recheck history — kitni baar, kisne, kab */
			const h = d.history || { count: 0, items: [] };
			const cntEl = document.getElementById('pepxHistCount');
			const histEl = document.getElementById('pepxHist');
			if (cntEl) cntEl.textContent = h.count || 0;
			if (histEl) {
				if (!h.items || !h.items.length) {
					histEl.innerHTML = '<span class="pepx-note">No recheck has been done yet.</span>';
				} else {
					histEl.innerHTML = h.items.map(it =>
						'<div class="pepx-hist-row"><span class="who">' + esc(it.by || '—') + '</span>' +
						'<span class="when">' + esc(it.at || '') + '</span>' +
						(it.detail ? '<span class="det">' + esc(it.detail) + '</span>' : '') + '</div>'
					).join('');
				}
			}
		}

		function load(action) {
			if (btnRe) btnRe.disabled = true;
			elResp.textContent = action === 'recheck' ? 'Rechecking… calling Digio AML…' : 'Loading…';
			const body = new URLSearchParams({ id: cur.id, sig: cur.sig, action });
			fetch('ajax_admin/pep_screen.php', { method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'}, body })
				.then(r => r.json())
				.then(d => {
					render(d);
					if (action === 'recheck' && d.status === 'success' && cur.btn) {
						const row = cur.btn.closest('.pep-row');
						const pill = row && row.querySelector('.pep-pill');
						if (pill) {
							const f = (d.flag || '').toLowerCase();
							pill.className = 'pep-pill ' + ({flagged:'pp-flag',under_review:'pp-rev',safe:'pp-safe'}[f] || 'pp-empty');
							pill.textContent = ({flagged:'⚠ Flag',under_review:'Review',safe:'✓ Safe'}[f] || 'Not Set');
						}
					}
				})
				.catch(() => { elResp.textContent = 'Network error — please try again.'; })
				.finally(() => { if (btnRe) btnRe.disabled = false; });
		}

		document.querySelectorAll('.js-pep-eye').forEach(b => {
			b.addEventListener('click', e => {
				e.stopPropagation();
				cur = { id: b.dataset.id, sig: b.dataset.sig, btn: b };
				elTitle.textContent = 'PEP Screening — Signatory ' + cur.sig;
				elMeta.innerHTML = ''; elReq.textContent = '—'; elResp.textContent = 'Loading…';
				elFlag.className = 'pepx-badge pp-empty'; elFlag.textContent = '—';
				open();
				load('view');
			});
		});
		if (btnRe) btnRe.addEventListener('click', () => load('recheck'));
		document.getElementById('pepxClose').addEventListener('click', close);
		document.getElementById('pepxDismiss').addEventListener('click', close);
		back.addEventListener('click', close);
	})();
	</script>

	<!-- ============ KYC DOCS — RIGHT SLIDE PANEL ============ -->
	<style>
		.kycx-back { position:fixed; inset:0; background:rgba(15,23,42,.45); z-index:99998; display:none; }
		.kycx-back.show { display:block; }
		.kycx-panel { position:fixed; top:0; right:0; height:100%; width:560px; max-width:96vw; background:#f8fafc; z-index:99999;
			box-shadow:-14px 0 40px -12px rgba(15,23,42,.35); transform:translateX(100%); transition:transform .28s cubic-bezier(.2,.9,.3,1);
			display:flex; flex-direction:column; }
		.kycx-panel.show { transform:translateX(0); }
		.kycx-head { padding:16px 20px; border-bottom:1px solid #e2e8f0; display:flex; align-items:center; gap:10px; background:#fff; }
		.kycx-head h3 { margin:0; font-size:15px; color:#0f172a; flex:1; }
		.kycx-close { border:0; background:#f1f5f9; width:30px; height:30px; border-radius:8px; cursor:pointer; font-size:18px; color:#475569; }
		.kycx-body { padding:16px 18px; overflow:auto; flex:1; }
		.kycx-sig { background:#fff; border:1px solid #e8edf3; border-radius:12px; padding:14px; margin-bottom:16px; }
		.kycx-sig.hl { box-shadow:0 0 0 2px #93c5fd; }
		.kycx-sig h4 { margin:0 0 3px; font-size:13.5px; color:#0f172a; }
		.kycx-sig .meta { font-size:11.5px; color:#64748b; margin-bottom:10px; }
		.kycx-sig .badge { font-size:10px; font-weight:700; padding:2px 8px; border-radius:999px; margin-left:6px; }
		.kycx-b-ok { background:#dcfce7; color:#15803d; } .kycx-b-no { background:#f1f5f9; color:#94a3b8; }
		.kycx-files { display:grid; grid-template-columns:1fr 1fr; gap:10px; }
		.kycx-file { border:1px solid #eef2f7; border-radius:10px; overflow:hidden; background:#fbfdff; display:flex; flex-direction:column; }
		.kycx-file .flbl { font-size:10.5px; font-weight:700; text-transform:uppercase; letter-spacing:.4px; color:#475569; padding:7px 9px; border-bottom:1px solid #eef2f7; display:flex; justify-content:space-between; align-items:center; }
		.kycx-file .flbl a { font-size:10px; color:#2563eb; text-decoration:none; font-weight:600; }
		.kycx-file .prev { height:150px; display:flex; align-items:center; justify-content:center; background:#f1f5f9; }
		.kycx-file .prev img { max-width:100%; max-height:100%; object-fit:contain; }
		.kycx-file .prev iframe { width:100%; height:100%; border:0; }
		.kycx-file .prev .none { font-size:11px; color:#94a3b8; }
		.kycx-sec { font-size:11px; font-weight:700; color:#475569; text-transform:uppercase; letter-spacing:.4px; margin:6px 2px 8px; }
		.kycx-hist { display:flex; flex-direction:column; gap:6px; }
		.kycx-hrow { display:flex; flex-wrap:wrap; align-items:baseline; gap:4px 10px; background:#fff; border:1px solid #eef2f7; border-radius:8px; padding:8px 10px; }
		.kycx-hrow .who { font-size:12.5px; font-weight:700; color:#0f172a; }
		.kycx-hrow .when { font-size:11px; color:#94a3b8; }
		.kycx-hrow .det { flex-basis:100%; font-size:11px; color:#475569; }
		.kycx-note { font-size:12px; color:#64748b; }
		.kycx-foot { padding:12px 20px; border-top:1px solid #e2e8f0; background:#fff; }
		.kycx-foot button { width:100%; border:0; padding:11px; border-radius:9px; background:#f1f5f9; color:#334155; font-size:13px; font-weight:600; cursor:pointer; }
	</style>
	<div class="kycx-back" id="kycxBack"></div>
	<div class="kycx-panel" id="kycxPanel" role="dialog" aria-modal="true">
		<div class="kycx-head">
			<h3 id="kycxTitle">KYC Documents</h3>
			<button type="button" class="kycx-close" id="kycxClose" aria-label="Close">&times;</button>
		</div>
		<div class="kycx-body" id="kycxBody">
			<div class="kycx-note">Loading…</div>
		</div>
		<div class="kycx-foot"><button type="button" id="kycxDismiss">Close</button></div>
	</div>
	<script>
	(function () {
		const back = document.getElementById('kycxBack');
		const panel = document.getElementById('kycxPanel');
		const body = document.getElementById('kycxBody');
		const title = document.getElementById('kycxTitle');
		let focusSig = 1;

		const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]));
		function open(){ back.classList.add('show'); panel.classList.add('show'); }
		function close(){ back.classList.remove('show'); panel.classList.remove('show'); }

		function filePrev(label, f) {
			let inner, link = '';
			if (!f || !f.url) {
				inner = '<div class="prev"><span class="none">Not available</span></div>';
			} else {
				link = '<a href="' + esc(f.url) + '" target="_blank" rel="noopener">Open ↗</a>';
				if (f.type === 'image')      inner = '<div class="prev"><img src="' + esc(f.url) + '" alt="' + esc(label) + '"></div>';
				else if (f.type === 'pdf')   inner = '<div class="prev"><iframe src="' + esc(f.url) + '#toolbar=0"></iframe></div>';
				else                          inner = '<div class="prev"><span class="none">Preview N/A</span></div>';
			}
			return '<div class="kycx-file"><div class="flbl"><span>' + esc(label) + '</span>' + link + '</div>' + inner + '</div>';
		}

		function sigBlock(s) {
			const verified = String(s.kyc_status || '').toLowerCase() === 'verified';
			return '<div class="kycx-sig ' + (s.sig === focusSig ? 'hl' : '') + '" id="kycxSig' + s.sig + '">' +
				'<h4>Signatory ' + s.sig + ' — ' + esc(s.name || '—') +
					'<span class="badge ' + (verified ? 'kycx-b-ok' : 'kycx-b-no') + '">' + (s.kyc_status || 'not verified') + '</span></h4>' +
				'<div class="meta">DOB: ' + esc(s.dob || '—') + '</div>' +
				'<div class="kycx-files">' +
					filePrev('Aadhaar', s.files.aadhaar) +
					filePrev('PAN', s.files.pan) +
					filePrev('KYC Report', s.files.kyc_report) +
				'</div></div>';
		}

		function render(d) {
			if (d.status !== 'success') { body.innerHTML = '<div class="kycx-note">' + esc(d.message || 'Error') + '</div>'; return; }
			let html = (d.signatories || []).map(sigBlock).join('');
			const h = d.history || { count: 0, items: [] };
			html += '<div class="kycx-sec">Digio revalidate logs (' + (h.count || 0) + ')</div>';
			if (!h.items || !h.items.length) {
				html += '<div class="kycx-note">No Digio revalidate has been done yet.</div>';
			} else {
				html += '<div class="kycx-hist">' + h.items.map(it =>
					'<div class="kycx-hrow"><span class="who">' + esc(it.by || '—') + '</span>' +
					'<span class="when">' + esc(it.at || '') + '</span>' +
					(it.detail ? '<span class="det">' + esc(it.detail) + '</span>' : '') + '</div>').join('') + '</div>';
			}
			body.innerHTML = html;
			const tgt = document.getElementById('kycxSig' + focusSig);
			if (tgt) tgt.scrollIntoView({ block: 'nearest' });
		}

		document.querySelectorAll('.js-kyc-open').forEach(el => {
			el.addEventListener('click', e => {
				e.stopPropagation();
				focusSig = parseInt(el.dataset.sig || '1', 10);
				title.textContent = 'KYC Documents — #' + el.dataset.id;
				body.innerHTML = '<div class="kycx-note">Loading…</div>';
				open();
				fetch('ajax_admin/kyc_docs.php', { method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'}, body:new URLSearchParams({ id: el.dataset.id }) })
					.then(r => r.json()).then(render)
					.catch(() => { body.innerHTML = '<div class="kycx-note">Network error — please try again.</div>'; });
			});
		});
		document.getElementById('kycxClose').addEventListener('click', close);
		document.getElementById('kycxDismiss').addEventListener('click', close);
		back.addEventListener('click', close);
	})();
	</script>

	<!-- ============ APP-PG: PUSH-RESULT POPUP ============ -->
	<div class="appg-overlay" id="appgPushOverlay">
		<div class="appg-modal" role="dialog" aria-modal="true">
			<div class="appg-mhead">
				<button type="button" class="appg-mclose" id="appgPushClose" aria-label="Close">
					<i class='bx bx-x'></i>
				</button>
				<div class="appg-micon loading" id="appgPushIcon"><i class='bx bx-loader-alt'></i></div>
				<h3 class="appg-mtitle" id="appgPushTitle">Pushing application…</h3>
				<p class="appg-msub" id="appgPushSub">Encrypting payload and contacting PG server.</p>
			</div>
			<div class="appg-mbody">
				<div class="appg-meta" id="appgPushMeta" style="display:none;"></div>
			</div>
			<div class="appg-mfoot">
				<button type="button" class="appg-mbtn appg-mbtn-close" id="appgPushDone" style="display:none;">Close</button>
			</div>
		</div>
	</div>

	<!-- ============ QUICK STATUS UPDATE MODAL ============ -->
	<div class="qs-overlay" id="qsOverlay" aria-hidden="true">
		<div class="qs-modal" role="dialog" aria-modal="true" aria-labelledby="qsTitle">
			<div class="qs-head">
				<button type="button" class="qs-close" id="qsClose" aria-label="Close"><i class="bx bx-x"></i></button>
				<div class="qs-icon"><i class="bx bx-list-check"></i></div>
				<h3 class="qs-title" id="qsTitle">Quick Status Update</h3>
				<p class="qs-sub" id="qsSub">Set application + KYC + documents + bank status with one form.</p>
			</div>
			<form id="qsForm" class="qs-body" autocomplete="off">
				<input type="hidden" name="application_id" id="qsAppId" value="">

				<div class="qs-grid">
					<div class="qs-pair">
						<label><i class='bx bx-list-check ic-app'></i> Application Status</label>
						<select name="status" id="qsStatus" class="qs-input">
							<option value="">-- no change --</option>
							<option>Not Completed</option><option>In Review</option><option>Verified</option>
							<option>Cancelled</option><option>Pending</option><option>Documents not completed</option>
							<option>Approved</option><option>Rejected</option>
						</select>
						<input type="text" name="coment" id="qsComent" class="qs-input qs-cmt" placeholder="Comment (optional)">
					</div>

					<div class="qs-pair">
						<label><i class='bx bx-user-check ic-kyc'></i> KYC Status</label>
						<select name="kycverification" id="qsKyc" class="qs-input">
							<option value="">-- no change --</option>
							<option>Not Completed</option><option>In Review</option><option>Verified</option>
							<option>Cancelled</option><option>Pending</option><option>Documents not completed</option>
						</select>
						<input type="text" name="kyccomment" id="qsKycCmt" class="qs-input qs-cmt" placeholder="KYC comment (optional)">
					</div>

					<div class="qs-pair">
						<label><i class='bx bx-folder ic-doc'></i> Documents Status</label>
						<select name="documentsverification" id="qsDocs" class="qs-input">
							<option value="">-- no change --</option>
							<option>Not Completed</option><option>In Review</option><option>Verified</option>
							<option>Cancelled</option><option>Pending</option><option>Documents not completed</option>
						</select>
						<input type="text" name="documentscomment" id="qsDocsCmt" class="qs-input qs-cmt" placeholder="Documents comment (optional)">
					</div>

					<div class="qs-pair">
						<label><i class='bx bx-credit-card ic-bank'></i> Bank Status</label>
						<select name="bankverification" id="qsBank" class="qs-input">
							<option value="">-- no change --</option>
							<option>Not Completed</option><option>In Review</option><option>Verified</option>
							<option>Cancelled</option><option>Pending</option><option>Documents not completed</option>
						</select>
						<input type="text" name="bankcomment" id="qsBankCmt" class="qs-input qs-cmt" placeholder="Bank comment (optional)">
					</div>
					<div class="qs-pair" style="grid-column:1 / -1;">
						<label><i class='bx bx-wallet ic-bill'></i> Billing Type <span style="color:#dc2626">*</span></label>
						<select name="billing_type" id="qsBilling" class="qs-input" required>
							<option value="">-- select --</option>
							<option value="prepaid">Prepaid (is_prepaid: true)</option>
							<option value="postpaid">Postpaid (is_prepaid: false)</option>
						</select>
						<span class="qs-cmt" style="font-size:11px;color:#94a3b8;">Sent to PG on push as is_prepaid.</span>
					</div>

					<!-- ⏱ Delayed decision reason — shown only when app is >3 days old and a decision is chosen -->
					<div class="qs-pair" id="qsDelayWrap" style="display:none;grid-column:1 / -1;padding:9px 12px;gap:4px;">
						<label><i class='bx bx-time-five ic-delay'></i> Reason for delayed decision <span style="color:#dc2626">*</span></label>
						<textarea name="delay_reason" id="qsDelay" class="qs-input" rows="2" style="resize:vertical;font-family:inherit;min-height:42px;height:42px;line-height:1.4;padding:8px 11px;width:100%;box-sizing:border-box;" placeholder="Why was this decision delayed?"></textarea>
						<span class="qs-cmt" style="font-size:10.5px;color:#b45309;" id="qsDelayHint">Required for applications older than 3 days. Saved to the audit log.</span>
					</div>
				</div>

				<!-- 🔁 Re-onboard danger zone -->
				<div class="qs-reonboard" id="qsReonboardZone">
					<div class="qs-reonboard-head">
						<div class="qs-reonboard-ic"><i class="bx bx-revision"></i></div>
						<div class="qs-reonboard-text">
							<div class="qs-reonboard-title">Want him to re-onboard?</div>
							<div class="qs-reonboard-sub">Resets <code>onboarding_step</code> to <b>0</b> — merchant will be sent back to the very start of the wizard next time they log in. Existing data stays, but they must walk through every step again.</div>
						</div>
						<label class="qs-reonboard-switch">
							<input type="checkbox" name="reonboard" id="qsReonboard" value="1">
							<span class="qs-reonboard-slider"></span>
						</label>
					</div>
				</div>

				<!-- 🔁 Re-KYC signatories -->
				<div class="qs-rekyc">
					<div class="qs-rekyc-head">
						<div class="qs-rekyc-ic"><i class="bx bx-id-card"></i></div>
						<div class="qs-rekyc-text">
							<div class="qs-rekyc-title">Re-KYC a signatory</div>
							<div class="qs-rekyc-sub">Resets the signatory's KYC to <b>not verified</b> and unlocks it, so they can redo their KYC.</div>
						</div>
					</div>
					<div class="qs-rekyc-btns">
						<div class="qs-rekyc-item">
							<button type="button" class="qs-rekyc-btn js-rekyc" data-auth="1"><i class="bx bx-reset"></i> Re-KYC Signatory 1</button>
							<span class="qs-kyc-state" id="qsKycState1">—</span>
						</div>
						<div class="qs-rekyc-item">
							<button type="button" class="qs-rekyc-btn js-rekyc" data-auth="2"><i class="bx bx-reset"></i> Re-KYC Signatory 2</button>
							<span class="qs-kyc-state" id="qsKycState2">—</span>
						</div>
					</div>
				</div>

				<div class="qs-alert" id="qsAlert"></div>

				<div class="qs-foot">
					<button type="button" class="qs-btn qs-btn-cancel" id="qsCancel">Cancel</button>
					<button type="submit" class="qs-btn qs-btn-save" id="qsSave">
						<i class="bx bx-save"></i> Save Changes
					</button>
				</div>
			</form>
		</div>
	</div>

	<style>
	.qs-overlay { position:fixed; inset:0; background:rgba(15,23,42,0.32); backdrop-filter:blur(16px) saturate(120%); -webkit-backdrop-filter:blur(16px) saturate(120%); display:none; align-items:center; justify-content:center; z-index:9999; padding:22px;
		font-family:-apple-system,BlinkMacSystemFont,'Inter','Segoe UI',sans-serif; }
	.qs-overlay.show { display:flex; }
	.qs-modal { position:relative; width:100%; max-width:640px; max-height:90vh; overflow-y:auto; border-radius:26px; animation:qsPop 0.32s cubic-bezier(.2,.9,.3,1.2);
		background:linear-gradient(165deg, rgba(255,255,255,0.72) 0%, rgba(243,240,255,0.66) 55%, rgba(235,243,255,0.66) 100%);
		backdrop-filter:blur(44px) saturate(200%); -webkit-backdrop-filter:blur(44px) saturate(200%);
		border:1px solid rgba(255,255,255,0.85); box-shadow:0 44px 100px -24px rgba(76,29,149,0.40), inset 0 1px 0 rgba(255,255,255,0.85); }
	@keyframes qsPop { from { transform:scale(0.94) translateY(10px); opacity:0 } to { transform:none; opacity:1 } }
	.qs-head { padding:18px 22px 12px; position:sticky; top:0; z-index:2; backdrop-filter:blur(24px) saturate(180%); -webkit-backdrop-filter:blur(24px) saturate(180%);
		background:linear-gradient(180deg,rgba(255,255,255,0.6),rgba(255,255,255,0.25)); border-bottom:1px solid rgba(15,23,42,0.05); }
	.qs-close { position:absolute; top:14px; right:14px; width:30px; height:30px; border-radius:50%; background:rgba(120,130,150,0.14); color:#475569; border:none; cursor:pointer; font-size:16px; display:grid; place-items:center; transition:.15s; }
	.qs-close:hover { background:rgba(120,130,150,0.26); color:#0e1726; }
	.qs-icon { width:38px; height:38px; border-radius:12px; background:linear-gradient(135deg,#a855f7,#6d28d9); color:#fff; display:grid; place-items:center; font-size:19px; margin-bottom:9px; box-shadow:0 8px 20px rgba(168,85,247,0.4); }
	.qs-title { margin:0 0 2px; font-size:19px; font-weight:700; color:#0e1726; letter-spacing:-0.4px; }
	.qs-sub   { margin:0; font-size:12.5px; color:#64748b; }
	.qs-body  { padding:16px 22px 18px; }
	.qs-grid  { display:grid; grid-template-columns:1fr 1fr; gap:11px 12px; }
	@media (max-width: 640px) { .qs-grid { grid-template-columns:1fr; } }
	.qs-pair { display:flex; flex-direction:column; gap:7px; background:rgba(255,255,255,0.92); border:1px solid rgba(255,255,255,0.9); box-shadow:0 4px 16px -6px rgba(15,23,42,0.12); border-radius:16px; padding:12px 14px; }
	.qs-pair label { display:flex; align-items:center; gap:7px; font-size:10.5px; font-weight:700; letter-spacing:0.7px; text-transform:uppercase; color:#64748b; }
	.qs-pair label i { width:22px; height:22px; border-radius:7px; display:grid; place-items:center; font-size:13px; }
	.qs-pair label .ic-app  { background:#eff6ff; color:#2563eb; }
	.qs-pair label .ic-kyc  { background:#f0fdf4; color:#16a34a; }
	.qs-pair label .ic-doc  { background:#fffbeb; color:#d97706; }
	.qs-pair label .ic-bank { background:#f5f3ff; color:#7c3aed; }
	.qs-pair label .ic-bill { background:#fdf2f8; color:#db2777; }
	.qs-pair label .ic-delay{ background:#fff7ed; color:#ea580c; }
	.qs-input { width:100%; height:36px; padding:0 12px; border:1px solid rgba(15,23,42,0.10); border-radius:10px; font-size:13px; background:rgba(255,255,255,0.85); color:#0e1726; font-family:inherit; transition:0.18s; }
	.qs-input:focus { outline:none; border-color:#a855f7; background:#fff; box-shadow:0 0 0 4px rgba(168,85,247,0.14); }
	.qs-input.qs-cmt { font-size:12.5px; }
	select.qs-input { appearance:none; background-image:url("data:image/svg+xml;utf8,<svg xmlns='http://www.w3.org/2000/svg' fill='%2364748b' width='14' height='14' viewBox='0 0 24 24'><path d='M7 10l5 5 5-5z'/></svg>"); background-repeat:no-repeat; background-position:right 10px center; padding-right:30px; }
	.qs-reonboard { margin-top:11px; background:rgba(254,242,242,0.7); border:1px solid rgba(252,165,165,0.6); border-radius:14px; padding:11px 14px; }
	.qs-reonboard-head { display:flex; align-items:center; gap:11px; }
	.qs-reonboard-ic { width:32px; height:32px; border-radius:9px; background:#fecaca; color:#b91c1c; display:grid; place-items:center; font-size:16px; flex-shrink:0; }
	.qs-reonboard-text { flex:1; min-width:0; }
	.qs-reonboard-title { font-size:13px; font-weight:800; color:#b91c1c; }
	.qs-reonboard-sub   { font-size:11.5px; color:#7f1d1d; line-height:1.45; margin-top:2px; }
	.qs-reonboard-sub code { background:#fff; padding:1px 5px; border-radius:4px; font-size:10.5px; color:#b91c1c; }
	.qs-reonboard-switch { position:relative; display:inline-block; width:44px; height:24px; flex-shrink:0; }
	.qs-reonboard-switch input { opacity:0; width:0; height:0; }
	.qs-reonboard-slider { position:absolute; inset:0; background:#cbd5e1; border-radius:24px; cursor:pointer; transition:0.2s; }
	.qs-reonboard-slider::before { content:''; position:absolute; left:3px; top:3px; width:18px; height:18px; background:#fff; border-radius:50%; transition:0.2s; box-shadow:0 1px 4px rgba(0,0,0,0.15); }
	.qs-reonboard-switch input:checked + .qs-reonboard-slider { background:linear-gradient(135deg,#ef4444,#dc2626); box-shadow:0 0 0 4px rgba(239,68,68,0.15); }
	.qs-reonboard-switch input:checked + .qs-reonboard-slider::before { transform:translateX(20px); }
	.qs-alert { display:none; padding:10px 14px; border-radius:10px; margin-top:14px; font-size:13px; font-weight:600; }
	.qs-alert.show { display:block; }
	.qs-rekyc { margin-top:11px; background:rgba(239,246,255,0.7); border:1px solid rgba(191,219,254,0.7); border-radius:14px; padding:11px 14px; }
	.qs-rekyc-head { display:flex; align-items:center; gap:11px; }
	.qs-rekyc-ic { width:32px; height:32px; border-radius:9px; background:#dbeafe; color:#1d4ed8; display:grid; place-items:center; font-size:16px; flex-shrink:0; }
	.qs-rekyc-title { font-size:13px; font-weight:800; color:#1d4ed8; }
	.qs-rekyc-sub { font-size:11.5px; color:#1e3a8a; line-height:1.45; margin-top:2px; }
	.qs-rekyc-btns { display:flex; flex-wrap:wrap; gap:10px; margin-top:9px; }
	.qs-rekyc-item { display:flex; flex-direction:column; gap:6px; align-items:flex-start; }
	.qs-kyc-state { font-size:11px; font-weight:800; padding:2px 9px; border-radius:99px; letter-spacing:0.3px; }
	.qs-kyc-state.kv-verified { background:#dcfce7; color:#15803d; }
	.qs-kyc-state.kv-pending  { background:#fef9c3; color:#854d0e; }
	.qs-kyc-state.kv-none     { background:#f1f5f9; color:#94a3b8; }
	.qs-kyc-state.kv-reset    { background:#dbeafe; color:#1d4ed8; }
	.qs-rekyc-btn { display:inline-flex; align-items:center; gap:6px; padding:8px 14px; border:1px solid #93c5fd; background:#fff; color:#1d4ed8; border-radius:9px; font-size:12.5px; font-weight:700; cursor:pointer; transition:0.18s; font-family:inherit; }
	.qs-rekyc-btn:hover { background:linear-gradient(135deg,#3b82f6,#1d4ed8); color:#fff; border-color:transparent; box-shadow:0 4px 12px rgba(59,130,246,0.30); }
	.qs-rekyc-btn:disabled { opacity:0.6; cursor:not-allowed; }
	.qs-alert.ok  { background:#f0fdf4; color:#15803d; border:1px solid #bbf7d0; }
	.qs-alert.err { background:#fef2f2; color:#b91c1c; border:1px solid #fecaca; }
	.qs-foot { display:flex; gap:10px; justify-content:flex-end; margin-top:12px; padding-top:11px; border-top:1px dashed #e6eaf2; }
	.qs-btn { height:38px; padding:0 18px; border-radius:10px; font-weight:600; font-size:13.5px; border:1px solid transparent; cursor:pointer; display:inline-flex; align-items:center; gap:6px; transition:0.18s; }
	.qs-btn-cancel { background:rgba(120,130,150,0.12); color:#475569; border-color:transparent; }
	.qs-btn-cancel:hover { background:rgba(120,130,150,0.2); }
	.qs-btn-save { background:linear-gradient(135deg,#a855f7,#6d28d9); color:#fff; box-shadow:0 8px 20px rgba(168,85,247,0.4); }
	.qs-btn-save:hover { transform:translateY(-1px); box-shadow:0 10px 22px rgba(168,85,247,0.42); }
	.qs-btn-save:disabled { opacity:0.7; cursor:not-allowed; transform:none; }
	.act-btn.act-purple { background:#faf5ff !important; color:#7c3aed !important; border:1px solid #ddd6fe !important; }
	.act-btn.act-purple:hover { background:#7c3aed !important; color:#fff !important; }
	</style>

	<script>
	/* =========== Quick Status modal =========== */
	(function () {
		const overlay = document.getElementById('qsOverlay');
		const closeX  = document.getElementById('qsClose');
		const cancel  = document.getElementById('qsCancel');
		const form    = document.getElementById('qsForm');
		const alertB  = document.getElementById('qsAlert');
		const saveBtn = document.getElementById('qsSave');
		if (!overlay || !form) return;

		const appIdEl   = document.getElementById('qsAppId');
		const statusEl  = document.getElementById('qsStatus');
		const kycEl     = document.getElementById('qsKyc');
		const docsEl    = document.getElementById('qsDocs');
		const bankEl    = document.getElementById('qsBank');
		const comentEl  = document.getElementById('qsComent');
		const kycCmtEl  = document.getElementById('qsKycCmt');
		const docsCmtEl = document.getElementById('qsDocsCmt');
		const bankCmtEl = document.getElementById('qsBankCmt');
		const billingEl = document.getElementById('qsBilling');
		const subEl     = document.getElementById('qsSub');
		const kycState1 = document.getElementById('qsKycState1');
		const kycState2 = document.getElementById('qsKycState2');
		const delayWrap = document.getElementById('qsDelayWrap');
		const delayEl   = document.getElementById('qsDelay');
		let   qsAgeDays = 0;
		const DECISION_STATUSES = ['verified','approved','rejected','cancelled'];
		function toggleDelay(){
			const dec  = DECISION_STATUSES.includes((statusEl.value || '').toLowerCase());
			const need = qsAgeDays > 3 && dec;
			if (delayWrap) delayWrap.style.display = need ? '' : 'none';
			return need;
		}

		/* paint a KYC status badge from a raw status value */
		function renderKycState(el, val) {
			if (!el) return;
			const v = (val || '').toString().trim().toLowerCase();
			if (v === 'verified')      { el.textContent = 'Verified';     el.className = 'qs-kyc-state kv-verified'; }
			else if (v === 'pending')  { el.textContent = 'Pending';      el.className = 'qs-kyc-state kv-pending'; }
			else if (v === '')         { el.textContent = 'Not started';  el.className = 'qs-kyc-state kv-none'; }
			else                       { el.textContent = val;            el.className = 'qs-kyc-state kv-pending'; }
		}

		function showAlert(msg, ok) {
			alertB.textContent = msg;
			alertB.className = 'qs-alert show ' + (ok ? 'ok' : 'err');
		}
		function hideAlert() { alertB.className = 'qs-alert'; alertB.textContent = ''; }
		function openModal() { overlay.classList.add('show'); document.body.style.overflow = 'hidden'; }
		function closeModal() { overlay.classList.remove('show'); document.body.style.overflow = ''; hideAlert(); }

		closeX.addEventListener('click', closeModal);
		cancel.addEventListener('click', closeModal);
		overlay.addEventListener('click', e => { if (e.target === overlay) closeModal(); });
		document.addEventListener('keydown', e => { if (e.key === 'Escape' && overlay.classList.contains('show')) closeModal(); });

		const reonboardEl = document.getElementById('qsReonboard');
		let qsOrigStatus = '';   /* status when the modal opened — to detect the verify transition */

		document.querySelectorAll('.js-qs-open').forEach(btn => {
			btn.addEventListener('click', () => {
				appIdEl.value   = btn.dataset.appId    || '';
				statusEl.value  = btn.dataset.status   || '';
				qsOrigStatus    = (btn.dataset.status || '').toLowerCase();
				kycEl.value     = btn.dataset.kyc      || '';
				docsEl.value    = btn.dataset.docs     || '';
				bankEl.value    = btn.dataset.bank     || '';
				comentEl.value  = btn.dataset.coment      || '';
				kycCmtEl.value  = btn.dataset.kyccomment  || '';
				docsCmtEl.value = btn.dataset.docscomment || '';
				bankCmtEl.value = btn.dataset.bankcomment || '';
				if (billingEl) {
					const pp = (btn.dataset.prepaid || '').toString().trim();
					billingEl.value = (pp === '1') ? 'prepaid' : (pp === '0' ? 'postpaid' : '');
				}
				if (reonboardEl) reonboardEl.checked = false;     /* reset on every open */
				qsAgeDays = parseInt(btn.dataset.ageDays || '0', 10) || 0;
				if (delayEl) delayEl.value = btn.dataset.delay || '';
				toggleDelay();
				renderKycState(kycState1, btn.dataset.kyc1);
				renderKycState(kycState2, btn.dataset.kyc2);
				subEl.textContent = 'Application #' + (btn.dataset.appId || '') + ' · ' + (btn.dataset.biz || '');
				hideAlert();
				openModal();
			});
		});

		/* show/hide the delayed-reason box when the chosen status changes */
		if (statusEl) statusEl.addEventListener('change', toggleDelay);

		/* 🔁 Re-KYC signatory buttons — reset that signatory's KYC to not-verified. */
		document.querySelectorAll('.js-rekyc').forEach(btn => {
			btn.addEventListener('click', async () => {
				const auth = btn.dataset.auth || '';
				const aid  = appIdEl.value || '';
				if (!aid || (auth !== '1' && auth !== '2')) return;
				if (!window.confirm('Re-KYC Signatory ' + auth + ' for application #' + aid + '?\n\nThis sets their KYC back to "not verified" and unlocks it so they can redo KYC.')) return;

				const orig = btn.innerHTML;
				btn.disabled = true;
				btn.innerHTML = "<i class='bx bx-loader-alt bx-spin'></i> Resetting…";
				hideAlert();
				try {
					const fd = new FormData();
					fd.append('application_id', aid);
					fd.append('rekyc', auth);
					const res = await fetch('ajax_admin/quick_status.php', { method:'POST', body: fd, credentials:'same-origin' });
					const j = await res.json();
					if (j.status === 'success') {
						/* reflect the reset right here in the modal */
						const stEl = (auth === '1') ? kycState1 : kycState2;
						if (stEl) { stEl.textContent = 'Pending · reset ✓'; stEl.className = 'qs-kyc-state kv-reset'; }
						showAlert('Signatory ' + auth + ' KYC reset to NOT VERIFIED — they can re-KYC now.', true);
					} else {
						showAlert(j.message || 'Re-KYC reset failed', false);
					}
				} catch (e) {
					showAlert('Network error: ' + (e && e.message ? e.message : 'unknown'), false);
				} finally {
					btn.disabled = false;
					btn.innerHTML = orig;
				}
			});
		});

		/* When reonboard is toggled ON, change save button label so admin knows
		   exactly what's about to happen. */
		if (reonboardEl) {
			reonboardEl.addEventListener('change', () => {
				saveBtn.innerHTML = reonboardEl.checked
					? "<i class='bx bx-revision'></i> Reset & Re-onboard"
					: "<i class='bx bx-save'></i> Save Changes";
			});
		}

		form.addEventListener('submit', async (e) => {
			e.preventDefault();

			/* Extra confirm prompt when re-onboard is checked — irreversible enough
			   to warrant a double-tap. */
			if (reonboardEl && reonboardEl.checked) {
				const ok = window.confirm(
					'Reset onboarding for application #' + appIdEl.value + '?\n\n' +
					'This sets onboarding_step = 0 and blanks the four status flags.\n' +
					'The merchant will be sent back to step 0 of the wizard next login.\n\n' +
					'Continue?'
				);
				if (!ok) return;
			}

			/* Billing Type is required */
			if (billingEl && !billingEl.value) {
				showAlert('Please select Billing Type (Prepaid / Postpaid).', false);
				billingEl.focus();
				return;
			}

			/* Delayed-decision reason required when app > 3 days old and a decision is chosen */
			if (toggleDelay() && delayEl && delayEl.value.trim() === '') {
				showAlert('This application is ' + qsAgeDays + ' days old — please add a reason for the delayed decision.', false);
				delayEl.focus();
				return;
			}

			hideAlert();
			const origLbl = saveBtn.innerHTML;
			saveBtn.disabled = true;
			saveBtn.innerHTML = "<i class='bx bx-loader-alt bx-spin'></i> Saving…";

			try {
				const fd = new FormData(form);
				/* Skip selects with no value chosen — backend treats absent fields as "no change" */
				['status','kycverification','documentsverification','bankverification'].forEach(k => {
					if (fd.get(k) === '') fd.delete(k);
				});
				/* Drop unchecked reonboard so backend doesn't see it as "on". */
				if (reonboardEl && !reonboardEl.checked) fd.delete('reonboard');
				const res = await fetch('ajax_admin/quick_status.php', {
					method: 'POST', body: fd, credentials: 'same-origin'
				});
				const j = await res.json();
				if (j.status === 'success') {
					showAlert('Saved · ' + (j.updated_fields || []).join(', '), true);

					/* Verified → SMS + Email status toast (only present on verified transition). */
					var __hadNotify = !!(j && j.notify);
					if (__hadNotify && typeof window.showVerifyNotify === 'function') {
						window.showVerifyNotify(j.notify);
					}

					/* 🚀 AUTO PUSH — jaise hi status Verified hua (pehle verified nahi tha),
					   turant Merchant-on-PG push (ajax_admin/push_merchant_tech.php) fire karo. */
					const savedStatus = (statusEl.value || '').toLowerCase();
					const aidNow      = appIdEl.value || '';
					if (savedStatus === 'verified' && qsOrigStatus !== 'verified' && aidNow) {
						showAlert('Verified · auto-pushing Merchant on PG…', true);
						try {
							const pf = new FormData();
							pf.append('application_id', aidNow);
							const pres = await fetch('ajax_admin/push_merchant_tech.php', {
								method: 'POST', body: pf, credentials: 'same-origin'
							});
							const pj = await pres.json();
							showAlert((pj && pj.status === 'success')
								? 'Verified · Merchant pushed to PG ✓'
								: 'Verified · PG push failed — retry from the Merchant on PG button', !!(pj && pj.status === 'success'));
						} catch (e) {
							showAlert('Verified · PG push request error — retry from the Merchant on PG button', false);
						}
					}

					setTimeout(() => { window.location.reload(); }, __hadNotify ? 6200 : 1100);
				} else {
					showAlert(j.message || 'Update failed', false);
				}
			} catch (err) {
				showAlert('Network error: ' + (err && err.message ? err.message : 'unknown'), false);
			} finally {
				saveBtn.disabled = false;
				saveBtn.innerHTML = origLbl;
			}
		});
	})();
	</script>

	<!-- ============ FINAL SUBMIT RESPONSE POPUP ============ -->
	<div class="fr-overlay" id="frOverlay" aria-hidden="true">
		<div class="fr-modal" role="dialog" aria-modal="true">
			<div class="fr-head">
				<i class="bx bx-message-square-detail" style="font-size:22px;color:#6d28d9"></i>
				<h3>Final-Submit Response</h3>
				<span class="fr-when" id="frWhen"></span>
				<button type="button" class="fr-close" id="frClose"><i class="bx bx-x"></i></button>
			</div>
			<div class="fr-body"><pre id="frBody">(no response saved)</pre></div>
			<div class="fr-foot">
				<a class="fr-logs" id="frLogsLink" target="_blank"><i class="bx bx-history"></i> Open Application Logs</a>
				<button type="button" class="fr-copy" id="frCopy"><i class="bx bx-copy"></i> Copy JSON</button>
			</div>
		</div>
	</div>

	<script>
	(function () {
		const ov = document.getElementById('frOverlay');
		const body = document.getElementById('frBody');
		const when = document.getElementById('frWhen');
		const logsA = document.getElementById('frLogsLink');
		const copyBtn = document.getElementById('frCopy');
		if (!ov) return;
		function open(){ ov.classList.add('show'); document.body.style.overflow='hidden'; }
		function close(){ ov.classList.remove('show'); document.body.style.overflow=''; }
		document.getElementById('frClose').addEventListener('click', close);
		ov.addEventListener('click', e => { if (e.target === ov) close(); });
		document.addEventListener('keydown', e => { if (e.key === 'Escape' && ov.classList.contains('show')) close(); });
		document.querySelectorAll('.js-final-resp').forEach(btn => {
			btn.addEventListener('click', () => {
				const raw = btn.dataset.resp || '';
				let pretty = raw;
				try { pretty = JSON.stringify(JSON.parse(raw), null, 2); } catch(e){}
				body.textContent = pretty || '(no response saved)';
				when.textContent = btn.dataset.at ? ('Submitted on ' + btn.dataset.at) : '';
				logsA.href = 'logs_detail.php?id=' + encodeURIComponent(btn.dataset.appId || '');
				open();
			});
		});
		copyBtn.addEventListener('click', async () => {
			const text = body.textContent || '';
			try { await navigator.clipboard.writeText(text); }
			catch(e){ const ta=document.createElement('textarea'); ta.value=text; ta.style.position='fixed'; ta.style.opacity='0'; document.body.appendChild(ta); ta.select(); try{document.execCommand('copy');}catch(_){} document.body.removeChild(ta); }
			copyBtn.classList.add('copied');
			const o = copyBtn.innerHTML;
			copyBtn.innerHTML = "<i class='bx bx-check'></i> Copied";
			setTimeout(() => { copyBtn.classList.remove('copied'); copyBtn.innerHTML = o; }, 1400);
		});
	})();
	</script>

	<!-- ============ SECONDARY BANK MODAL ============ -->
	<div class="sb-overlay" id="sbOverlay" aria-hidden="true">
		<div class="sb-modal" role="dialog" aria-modal="true" aria-labelledby="sbTitle">
			<div class="sb-head">
				<button type="button" class="sb-close" id="sbClose" aria-label="Close"><i class="bx bx-x"></i></button>
				<div class="sb-icon"><i class="bx bx-credit-card-front"></i></div>
				<h3 class="sb-title" id="sbTitle">Secondary Bank Account</h3>
				<p class="sb-sub" id="sbSub">Add or manage the merchant's secondary bank account.</p>
			</div>

			<!-- Locked banner -->
			<div class="sb-lock-banner" id="sbLockBanner" style="display:none;">
				<i class='bx bxs-lock-alt'></i>
				<div>
					<b>Locked</b>
					<div>This secondary bank was finalised. Only an admin can unlock for re-edit.</div>
				</div>
				<button type="button" class="sb-unlock-btn" id="sbUnlockBtn">Unlock</button>
			</div>

			<form id="sbForm" class="sb-body" autocomplete="off" enctype="multipart/form-data">
				<input type="hidden" name="application_id" id="sbAppId" value="">

				<div class="sb-grid">
					<div class="sb-field full">
						<label>Why is a secondary bank being added? <span class="req">*</span></label>
						<input type="text" name="reason" id="sbReason" class="sb-input"
							   placeholder="Mandatory — e.g. Primary account in dispute, settlement routing change…">
					</div>

					<div class="sb-field">
						<label>Account Holder Name <span class="req">*</span></label>
						<input type="text" name="accountname" id="sbAcctName" class="sb-input"
							   style="text-transform:uppercase"
							   oninput="this.value=this.value.replace(/[^A-Za-z\s]/g,'').toUpperCase()">
					</div>

					<div class="sb-field">
						<label>Account Number <span class="req">*</span></label>
						<input type="text" inputmode="numeric" name="accountnumber" id="sbAcctNo" class="sb-input"
							   maxlength="18" oninput="this.value=this.value.replace(/[^0-9]/g,'')">
					</div>

					<div class="sb-field">
						<label>IFSC Code <span class="req">*</span></label>
						<input type="text" name="ifsccode" id="sbIfsc" class="sb-input" maxlength="11"
							   style="text-transform:uppercase"
							   oninput="this.value=this.value.toUpperCase(); sbMaybeFetchIfsc();"
							   onblur="sbMaybeFetchIfsc()">
						<small id="sbIfscStatus" class="sb-ifsc-status"></small>
					</div>

					<div class="sb-field">
						<label>Bank Name <span class="req">*</span></label>
						<input type="text" name="bankname" id="sbBankName" class="sb-input"
							   style="text-transform:uppercase"
							   oninput="this.value=this.value.replace(/[^A-Za-z\s]/g,'').toUpperCase()">
					</div>

					<div class="sb-field">
						<label>Branch Name <span class="req">*</span></label>
						<input type="text" name="branchname" id="sbBranchName" class="sb-input"
							   style="text-transform:uppercase"
							   oninput="this.value=this.value.replace(/[^A-Za-z\s]/g,'').toUpperCase()">
					</div>

					<div class="sb-field">
						<label>Account Type <span class="req">*</span></label>
						<select name="accounttype" id="sbAcctType" class="sb-input">
							<option value="">— select —</option>
							<option>Saving Account</option>
							<option>Current Account</option>
						</select>
					</div>

					<!-- Cheque fallback (shown when verify fails) -->
					<div class="sb-field full sb-cheque-zone" id="sbChequeZone" style="display:none;">
						<label>Upload Cancelled Cheque <span class="req">*</span></label>
						<div class="sb-cheque-row">
							<div class="sb-cheque-upload" id="sbChequeDrop">
								<input type="file" id="cancelledcheque2" name="cancelledcheque2"
									   accept=".pdf,.jpg,.jpeg,.png,.webp" hidden>
								<p class="sb-cheque-text">
									<i class="bx bx-cloud-upload" style="font-size:22px;display:block;margin-bottom:4px;color:#6366f1"></i>
									Drag file here or
									<span class="sb-cheque-link" onclick="document.getElementById('cancelledcheque2').click()">Upload</span>
								</p>
								<small class="sb-help">PDF / JPG / PNG · max 5 MB.</small>
							</div>
							<div class="sb-cheque-preview" id="sbChequePreview">
								<div class="sb-cheque-status muted" id="sbChequeStatus">
									<i class="bx bx-info-circle"></i> No file yet
								</div>
							</div>
						</div>
					</div>

					<!-- Current status pill -->
					<div class="sb-field full" id="sbStatusZone" style="display:none;">
						<label>Verification Status</label>
						<div class="sb-status-row">
							<span class="sb-status-pill" id="sbStatusPill">Pending</span>
							<span class="sb-status-when" id="sbStatusWhen"></span>
						</div>
					</div>
				</div>

				<div class="sb-alert" id="sbAlert"></div>

				<div class="sb-foot">
					<button type="button" class="sb-btn sb-btn-cancel" id="sbCancel">Cancel</button>
					<button type="button" class="sb-btn sb-btn-save"     id="sbSave"     ><i class="bx bx-save"></i> Save Draft</button>
					<button type="button" class="sb-btn sb-btn-verify"   id="sbVerify"   ><i class="bx bx-shield-quarter"></i> Verify</button>
					<button type="button" class="sb-btn sb-btn-continue" id="sbContinue" ><i class="bx bx-check"></i> Final Continue (Lock)</button>
				</div>
			</form>

			<!-- Admin-only eject panel (toggle for primary + secondary) -->
			<div class="sb-eject-panel" id="sbEjectPanel">
				<div class="sb-eject-title"><i class="bx bx-log-out-circle"></i> Eject Bank Account (admin only)</div>
				<div class="sb-eject-row">
					<div>
						<b>Primary Bank</b>
						<small id="sbEject1Now">Currently: <span>—</span></small>
					</div>
					<div class="sb-eject-actions">
						<input type="text" id="sbEject1Reason" placeholder="Reason (min 6 chars)" class="sb-input small">
						<button type="button" class="sb-mini-btn" data-target="1" data-flag="yes">Eject</button>
						<button type="button" class="sb-mini-btn ghost" data-target="1" data-flag="no">Restore</button>
					</div>
				</div>
				<div class="sb-eject-row">
					<div>
						<b>Secondary Bank</b>
						<small id="sbEject2Now">Currently: <span>—</span></small>
					</div>
					<div class="sb-eject-actions">
						<input type="text" id="sbEject2Reason" placeholder="Reason (min 6 chars)" class="sb-input small">
						<button type="button" class="sb-mini-btn" data-target="2" data-flag="yes">Eject</button>
						<button type="button" class="sb-mini-btn ghost" data-target="2" data-flag="no">Restore</button>
					</div>
				</div>
			</div>
		</div>
	</div>

	<style>
	.sb-overlay { position:fixed; inset:0; background:rgba(11,18,32,0.55); backdrop-filter:blur(6px); display:none; align-items:center; justify-content:center; z-index:9999; padding:20px; }
	.sb-overlay.show { display:flex; }
	.sb-modal { background:#fff; border-radius:18px; width:100%; max-width:760px; max-height:94vh; overflow-y:auto; box-shadow:0 30px 80px rgba(0,0,0,0.25); font-family:'Inter',sans-serif; animation:sbPop 0.25s ease; }
	@keyframes sbPop { from { transform:scale(0.92); opacity:0 } to { transform:scale(1); opacity:1 } }
	.sb-head { padding:22px 24px 14px; border-bottom:1px solid #e6eaf2; position:relative; }
	.sb-close { position:absolute; top:14px; right:14px; width:32px; height:32px; border-radius:8px; background:#f1f5f9; color:#475569; border:none; cursor:pointer; font-size:18px; display:grid; place-items:center; }
	.sb-close:hover { background:#e2e8f0; color:#0e1726; }
	.sb-icon { width:44px; height:44px; border-radius:12px; background:linear-gradient(135deg,#6366f1,#4338ca); color:#fff; display:grid; place-items:center; font-size:22px; margin-bottom:10px; box-shadow:0 6px 16px rgba(99,102,241,0.30); }
	.sb-title { margin:0 0 4px; font-size:20px; font-weight:800; color:#0e1726; letter-spacing:-0.3px; }
	.sb-sub   { margin:0; font-size:13px; color:#64748b; }
	.sb-lock-banner { margin:14px 24px 0; padding:12px 14px; background:#fff7ed; border:1px solid #fdba74; border-radius:12px; display:flex; align-items:center; gap:12px; font-size:13px; color:#9a3412; }
	.sb-lock-banner i { font-size:22px; color:#c2410c; }
	.sb-lock-banner b { display:block; }
	.sb-lock-banner > div:nth-child(2) { flex:1; }
	.sb-unlock-btn { background:linear-gradient(135deg,#ef4444,#dc2626); color:#fff; border:none; padding:7px 14px; border-radius:8px; font-weight:700; font-size:12px; cursor:pointer; }
	.sb-body  { padding:18px 24px 16px; }
	.sb-grid  { display:grid; grid-template-columns:1fr 1fr; gap:12px 16px; }
	.sb-field.full { grid-column:span 2; }
	@media (max-width:640px) { .sb-grid { grid-template-columns:1fr; } .sb-field.full { grid-column:span 1; } }
	.sb-field label { display:block; font-size:11px; font-weight:800; letter-spacing:0.6px; text-transform:uppercase; color:#64748b; margin-bottom:4px; }
	.sb-field label .req { color:#dc2626; }
	.sb-input { width:100%; height:40px; padding:0 12px; border:1px solid #e6eaf2; border-radius:9px; font-size:13px; background:#fff; color:#0e1726; font-family:inherit; transition:0.18s; }
	.sb-input.small { height:34px; font-size:12px; }
	.sb-input:focus { outline:none; border-color:#6366f1; box-shadow:0 0 0 4px rgba(99,102,241,0.10); }
	.sb-ifsc-status { display:inline-block; margin-top:4px; font-size:11.5px; }
	.sb-help { font-size:11.5px; color:#64748b; }
	.sb-cheque-zone { background:#fff7ed; border:1px dashed #fed7aa; border-radius:12px; padding:12px 14px; }
	.sb-cheque-row { display:flex; gap:12px; align-items:stretch; margin-top:8px; }
	@media (max-width: 600px) { .sb-cheque-row { flex-direction:column; } }
	.sb-cheque-upload { flex:1; border:2px dashed #d7e0ec; border-radius:10px; padding:18px 14px; text-align:center; background:#fbfcff; cursor:pointer; transition:0.18s; min-height:120px; display:flex; flex-direction:column; justify-content:center; }
	.sb-cheque-upload.dragging,
	.sb-cheque-upload:hover { border-color:#6366f1; background:#eef2ff; }
	.sb-cheque-text { font-size:13px; color:#475569; margin:0 0 4px; }
	.sb-cheque-link { color:#4338ca; font-weight:700; cursor:pointer; }
	.sb-cheque-link:hover { text-decoration:underline; }
	.sb-cheque-preview { width:140px; flex-shrink:0; padding:12px; background:#fff; border:1px solid #e6eaf2; border-radius:10px; display:flex; flex-direction:column; align-items:flex-start; gap:6px; }
	.sb-cheque-preview img { width:100%; height:80px; border-radius:8px; object-fit:cover; border:1px solid #e6eaf2; }
	.sb-cheque-preview .sb-pdf-ic { width:100%; height:80px; display:grid; place-items:center; background:#fef2f2; border:1px solid #fecaca; border-radius:8px; color:#b91c1c; font-size:32px; }
	.sb-cheque-fname { font-size:11.5px; color:#0e1726; word-break:break-all; font-weight:600; line-height:1.3; }
	.sb-cheque-status { font-size:11.5px; padding:5px 9px; border-radius:6px; display:inline-flex; align-items:center; gap:5px; font-weight:600; align-self:stretch; justify-content:center; }
	.sb-cheque-status.muted    { background:#f1f5f9; color:#64748b; }
	.sb-cheque-status.upload   { background:#eff6ff; color:#1d4ed8; }
	.sb-cheque-status.ok       { background:#dcfce7; color:#15803d; }
	.sb-cheque-status.err      { background:#fef2f2; color:#b91c1c; }
	.sb-cheque-status i { font-size:13px; }
	.sb-cheque-preview a.sb-cheque-view { font-size:11px; color:#1d4ed8; font-weight:700; }
	.sb-status-row { display:flex; align-items:center; gap:10px; }
	.sb-status-pill { padding:4px 10px; border-radius:100px; font-size:11.5px; font-weight:700; background:#f1f5f9; color:#475569; }
	.sb-status-pill.ok   { background:#dcfce7; color:#15803d; }
	.sb-status-pill.err  { background:#fef2f2; color:#b91c1c; }
	.sb-status-pill.wait { background:#fef3c7; color:#b45309; }
	.sb-status-when { font-size:11px; color:#64748b; }
	.sb-alert { display:none; padding:10px 14px; border-radius:10px; margin-top:14px; font-size:13px; font-weight:600; }
	.sb-alert.show { display:block; }
	.sb-alert.ok  { background:#f0fdf4; color:#15803d; border:1px solid #bbf7d0; }
	.sb-alert.err { background:#fef2f2; color:#b91c1c; border:1px solid #fecaca; }
	.sb-foot { display:flex; gap:8px; justify-content:flex-end; flex-wrap:wrap; margin-top:14px; padding-top:12px; border-top:1px dashed #e6eaf2; }
	.sb-btn { height:38px; padding:0 16px; border-radius:9px; font-weight:600; font-size:13px; border:1px solid transparent; cursor:pointer; display:inline-flex; align-items:center; gap:6px; transition:0.18s; }
	.sb-btn-cancel { background:#f1f5f9; color:#475569; border-color:#e2e8f0; }
	.sb-btn-cancel:hover { background:#e2e8f0; }
	.sb-btn-save { background:#fff; color:#1d4ed8; border-color:#bfdbfe; }
	.sb-btn-save:hover { background:#eff6ff; }
	.sb-btn-verify { background:linear-gradient(135deg,#3b82f6,#1d4ed8); color:#fff; box-shadow:0 4px 12px rgba(59,130,246,0.30); }
	.sb-btn-verify:hover { transform:translateY(-1px); box-shadow:0 8px 18px rgba(59,130,246,0.40); }
	.sb-btn-continue { background:linear-gradient(135deg,#16a34a,#15803d); color:#fff; box-shadow:0 4px 12px rgba(22,163,74,0.30); }
	.sb-btn-continue:hover { transform:translateY(-1px); box-shadow:0 8px 18px rgba(22,163,74,0.40); }
	.sb-btn:disabled { opacity:0.6; cursor:not-allowed; transform:none; }
	.sb-eject-panel { margin:0 24px 22px; padding:14px 16px; background:#fafbff; border:1px solid #e6eaf2; border-radius:12px; display:none; }
	.sb-eject-panel.show { display:block; }
	.sb-eject-title { font-size:12px; font-weight:800; letter-spacing:0.6px; text-transform:uppercase; color:#475569; margin-bottom:10px; }
	.sb-eject-row { display:flex; align-items:center; gap:10px; padding:8px 0; border-bottom:1px dashed #e6eaf2; }
	.sb-eject-row:last-child { border-bottom:none; }
	.sb-eject-row > div:first-child { flex:1; min-width:0; }
	.sb-eject-row b { font-size:13px; color:#0e1726; }
	.sb-eject-row small { display:block; font-size:11px; color:#64748b; margin-top:1px; }
	.sb-eject-actions { display:flex; gap:6px; align-items:center; }
	.sb-mini-btn { height:30px; padding:0 12px; border-radius:7px; background:#ef4444; color:#fff; border:none; font-size:11.5px; font-weight:700; cursor:pointer; }
	.sb-mini-btn:hover { background:#dc2626; }
	.sb-mini-btn.ghost { background:#fff; color:#475569; border:1px solid #cbd5e1; }
	.sb-mini-btn.ghost:hover { background:#f1f5f9; color:#0e1726; }
	.act-btn.act-indigo { background:#eef2ff !important; color:#4338ca !important; border-color:#c7d2fe !important; }
	.act-btn.act-indigo:hover { background:#4338ca !important; color:#fff !important; }
	</style>

	<script>
	/* ===================== Secondary Bank modal ===================== */
	(function () {
		const overlay   = document.getElementById('sbOverlay');
		const closeX    = document.getElementById('sbClose');
		const cancel    = document.getElementById('sbCancel');
		const form      = document.getElementById('sbForm');
		const alertB    = document.getElementById('sbAlert');
		const lockBan   = document.getElementById('sbLockBanner');
		const unlockBtn = document.getElementById('sbUnlockBtn');
		const ejectPnl  = document.getElementById('sbEjectPanel');
		if (!overlay || !form) return;

		const appIdEl   = document.getElementById('sbAppId');
		const reasonEl  = document.getElementById('sbReason');
		const nameEl    = document.getElementById('sbAcctName');
		const noEl      = document.getElementById('sbAcctNo');
		const ifscEl    = document.getElementById('sbIfsc');
		const bankEl    = document.getElementById('sbBankName');
		const branchEl  = document.getElementById('sbBranchName');
		const typeEl    = document.getElementById('sbAcctType');
		const chequeZ   = document.getElementById('sbChequeZone');
		const statusZ   = document.getElementById('sbStatusZone');
		const statusPil = document.getElementById('sbStatusPill');
		const statusWhe = document.getElementById('sbStatusWhen');
		const ifscStat  = document.getElementById('sbIfscStatus');
		const saveBtn   = document.getElementById('sbSave');
		const verifyBtn = document.getElementById('sbVerify');
		const contBtn   = document.getElementById('sbContinue');
		const subEl     = document.getElementById('sbSub');

		const IS_ADMIN  = <?= is_admin_session() ? 'true' : 'false' ?>;

		function openModal() { overlay.classList.add('show'); document.body.style.overflow = 'hidden'; }
		function closeModal() { overlay.classList.remove('show'); document.body.style.overflow = ''; hideAlert(); }
		function showAlert(msg, ok) { alertB.textContent = msg; alertB.className = 'sb-alert show ' + (ok ? 'ok' : 'err'); }
		function hideAlert() { alertB.className = 'sb-alert'; alertB.textContent = ''; }

		function setLocked(locked) {
			lockBan.style.display = locked ? 'flex' : 'none';
			[reasonEl, nameEl, noEl, ifscEl, bankEl, branchEl, typeEl].forEach(el => el.disabled = locked);
			saveBtn.disabled = locked;
			verifyBtn.disabled = locked;
			contBtn.disabled = locked;
		}

		function setStatus(stVal, at) {
			if (!stVal) { statusZ.style.display = 'none'; return; }
			statusZ.style.display = '';
			statusPil.textContent = stVal;
			statusPil.className = 'sb-status-pill ' + (stVal === 'Verified' ? 'ok' : (stVal === 'Failed' ? 'err' : 'wait'));
			statusWhe.textContent = at ? ('Updated ' + at) : '';
			if (stVal === 'Failed') chequeZ.style.display = '';
		}

		closeX.addEventListener('click', closeModal);
		cancel.addEventListener('click', closeModal);
		overlay.addEventListener('click', e => { if (e.target === overlay) closeModal(); });
		document.addEventListener('keydown', e => { if (e.key === 'Escape' && overlay.classList.contains('show')) closeModal(); });

		/* IFSC auto-fetch (mirror of merchant flow) */
		let _sbIfscPending = '';
		function _sbSetIfscStatus(state, text) {
			if (!ifscStat) return;
			if (state === 'loading') { ifscStat.innerHTML = '<i class="bx bx-loader-alt bx-spin" style="vertical-align:-2px;margin-right:4px;color:#1d4ed8"></i><span style="color:#1d4ed8;font-weight:600">' + (text || 'Fetching bank details…') + '</span>'; }
			else if (state === 'ok')   { ifscStat.innerHTML = '<i class="bx bx-check-circle" style="vertical-align:-2px;margin-right:4px;color:#16a34a"></i><span style="color:#15803d;font-weight:600">' + (text || 'Bank detected') + '</span>'; }
			else if (state === 'err')  { ifscStat.innerHTML = '<span style="color:#b91c1c;font-weight:600">' + (text || 'Invalid IFSC') + '</span>'; }
			else                       { ifscStat.innerHTML = ''; }
		}
		window.sbMaybeFetchIfsc = function () {
			const ifsc = (ifscEl.value || '').toUpperCase().trim();
			ifscEl.value = ifsc;
			if (ifsc.length !== 11) { _sbSetIfscStatus(ifsc.length === 0 ? 'clear' : 'err', 'IFSC must be 11 chars'); return; }
			if (_sbIfscPending === ifsc) return;
			_sbIfscPending = ifsc;
			_sbSetIfscStatus('loading', 'Fetching bank details…');
			fetch('https://ifsc.razorpay.com/' + ifsc)
				.then(r => { if (!r.ok) throw new Error('invalid'); return r.json(); })
				.then(d => {
					bankEl.value   = (d.BANK   || '').toUpperCase();
					branchEl.value = (d.BRANCH || '').toUpperCase();
					_sbSetIfscStatus('ok', 'Bank detected · ' + (bankEl.value || '—'));
				})
				.catch(() => { _sbSetIfscStatus('err', 'Could not fetch — check IFSC'); })
				.finally(() => { _sbIfscPending = ''; });
		};

		/* Open + pre-populate */
		document.querySelectorAll('.js-sb-open').forEach(btn => {
			btn.addEventListener('click', () => {
				const aid = btn.dataset.appId || '';
				const biz = btn.dataset.biz   || '';
				appIdEl.value = aid;
				subEl.textContent = 'Application #' + aid + ' · ' + biz;
				/* reset */
				reasonEl.value = ''; nameEl.value = ''; noEl.value = '';
				ifscEl.value = ''; bankEl.value = ''; branchEl.value = ''; typeEl.value = '';
				chequeZ.style.display = 'none'; hideAlert(); _sbSetIfscStatus('clear');
				setStatus('', '');
				ejectPnl.classList.toggle('show', IS_ADMIN);
				if (chequeInput) chequeInput.value = '';
				if (chequePrev) chequePrev.innerHTML = '<div class="sb-cheque-status muted"><i class="bx bx-info-circle"></i> No file yet</div>';

				/* fetch existing */
				const fd = new FormData(); fd.append('action','fetch'); fd.append('application_id', aid);
				fetch('ajax_admin/secondary_bank.php', { method:'POST', body: fd, credentials:'same-origin' })
					.then(r => r.json())
					.then(j => {
						if (j.status === 'success') {
							const d = j.data || {};
							reasonEl.value = d.bank_reason_adn || '';
							nameEl.value   = d.accountnameadn  || '';
							noEl.value     = d.accountnumberadn|| '';
							ifscEl.value   = d.ifsccodeadn     || '';
							bankEl.value   = d.banknameadn     || '';
							branchEl.value = d.branchnameadn   || '';
							typeEl.value   = d.accounttypeadn  || '';
							setStatus(d.bankverificationadn || '', d.bank_verify_at_adn || '');
							setLocked(!!j.locked);
							/* eject "currently" labels */
							const e1 = document.querySelector('#sbEject1Now span'); if (e1) e1.textContent = d.bankeject    || 'no';
							const e2 = document.querySelector('#sbEject2Now span'); if (e2) e2.textContent = d.bankejectadn || 'no';
							/* if a cancelled cheque #2 already exists on file, surface the preview */
							if (d.chequefileadn) {
								chequeZ.style.display = '';
								const url = d.chequefileadn;
								const fname = (url.split('/').pop() || 'cheque2').split('?')[0];
								const isImg = /\.(jpe?g|png|webp|gif)$/i.test(fname);
								renderChequePreview({
									state:'ok', text:'On file', name:fname, url:url, isImage:isImg
								});
							}
						}
					})
					.catch(() => { /* ignore — modal still usable for fresh entry */ });

				openModal();
			});
		});

		function postAction(action, extra) {
			const fd = new FormData(form);
			fd.append('action', action);
			if (extra) for (const k in extra) fd.append(k, extra[k]);
			return fetch('ajax_admin/secondary_bank.php', { method:'POST', body: fd, credentials:'same-origin' })
				.then(r => r.json());
		}

		saveBtn.addEventListener('click', () => {
			hideAlert(); saveBtn.disabled = true;
			const lbl = saveBtn.innerHTML;
			saveBtn.innerHTML = "<i class='bx bx-loader-alt bx-spin'></i> Saving…";
			postAction('save').then(j => {
				if (j.status === 'success') showAlert('Draft saved. Run Verify next.', true);
				else                        showAlert(j.message || 'Save failed', false);
			}).catch(() => showAlert('Network error', false))
			  .finally(() => { saveBtn.disabled = false; saveBtn.innerHTML = lbl; });
		});

		verifyBtn.addEventListener('click', () => {
			hideAlert(); verifyBtn.disabled = true;
			const lbl = verifyBtn.innerHTML;
			verifyBtn.innerHTML = "<i class='bx bx-loader-alt bx-spin'></i> Verifying…";
			/* save first so latest fields are in DB */
			postAction('save')
				.then(j => {
					if (j.status !== 'success') throw new Error(j.message || 'Save failed');
					return postAction('verify');
				})
				.then(j => {
					setStatus(j.status_value || (j.verified ? 'Verified' : 'Failed'), new Date().toLocaleString());
					if (j.verified) { chequeZ.style.display = 'none'; showAlert('✓ ' + (j.message || 'Verified'), true); }
					else            { chequeZ.style.display = '';     showAlert(j.message || 'Verification failed. Upload cancelled cheque #2.', false); }
				})
				.catch(err => showAlert('Error: ' + err.message, false))
				.finally(() => { verifyBtn.disabled = false; verifyBtn.innerHTML = lbl; });
		});

		contBtn.addEventListener('click', () => {
			if (!confirm('Lock the secondary bank after this save? Only an admin can re-open.')) return;
			hideAlert(); contBtn.disabled = true;
			const lbl = contBtn.innerHTML;
			contBtn.innerHTML = "<i class='bx bx-loader-alt bx-spin'></i> Locking…";
			postAction('continue').then(j => {
				if (j.status === 'success') { showAlert('Locked. Admin must unlock to re-edit.', true); setLocked(true); }
				else                         showAlert(j.message || 'Could not finalise', false);
			}).catch(() => showAlert('Network error', false))
			  .finally(() => { contBtn.disabled = false; contBtn.innerHTML = lbl; });
		});

		unlockBtn.addEventListener('click', () => {
			const note = prompt('Note for unlock (optional):', '');
			postAction('unlock', { note: note || '' }).then(j => {
				if (j.status === 'success') { setLocked(false); showAlert('Unlocked.', true); }
				else                          showAlert(j.message || 'Unlock failed', false);
			});
		});

		/* ───── Cancelled-cheque #2 — drag/drop + preview + upload ───── */
		const chequeInput  = document.getElementById('cancelledcheque2');
		const chequeDrop   = document.getElementById('sbChequeDrop');
		const chequePrev   = document.getElementById('sbChequePreview');

		function setChequeStatus(state, text) {
			if (!chequePrev) return;
			const statusEl = chequePrev.querySelector('.sb-cheque-status');
			if (statusEl) {
				statusEl.className = 'sb-cheque-status ' + state;
				statusEl.innerHTML = (state === 'upload'
						? "<i class='bx bx-loader-alt bx-spin'></i> "
						: (state === 'ok'   ? "<i class='bx bx-check-circle'></i> "
						 : state === 'err'  ? "<i class='bx bx-x-circle'></i> "
						 :                    "<i class='bx bx-info-circle'></i> ")) + (text || '');
			}
		}

		function renderChequePreview(opts) {
			if (!chequePrev) return;
			/* opts: { state, text, url, name, isImage } */
			let html = '';
			if (opts.isImage && opts.url) {
				html += '<img src="' + escapeHtml(opts.url) + '" alt="cheque">';
			} else if (opts.url) {
				html += '<div class="sb-pdf-ic"><i class="bx bxs-file-pdf"></i></div>';
			}
			if (opts.name) {
				html += '<div class="sb-cheque-fname">' + escapeHtml(opts.name) + '</div>';
			}
			if (opts.url) {
				html += '<a class="sb-cheque-view" href="' + escapeHtml(opts.url) + '" target="_blank">View</a>';
			}
			html += '<div class="sb-cheque-status ' + (opts.state || 'muted') + '">'
				 + (opts.state === 'upload' ? "<i class='bx bx-loader-alt bx-spin'></i> "
				  : opts.state === 'ok'    ? "<i class='bx bx-check-circle'></i> "
				  : opts.state === 'err'   ? "<i class='bx bx-x-circle'></i> "
				  :                          "<i class='bx bx-info-circle'></i> ")
				 + escapeHtml(opts.text || '') + '</div>';
			chequePrev.innerHTML = html;
		}

		function escapeHtml(s) {
			return String(s ?? '').replace(/[&<>"']/g, m => ({
				'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'
			}[m]));
		}

		function uploadCheque(file) {
			if (!file) return;
			const aid = appIdEl.value || '';
			if (!aid) { renderChequePreview({state:'err', text:'No application id'}); return; }
			if (file.size > 5 * 1024 * 1024) {
				renderChequePreview({state:'err', name:file.name, text:'Too large (>5MB)'});
				return;
			}

			/* immediate local preview */
			const isImg  = /^image\//i.test(file.type);
			const reader = new FileReader();
			if (isImg) {
				reader.onload = e => {
					renderChequePreview({
						state:'upload', text:'Uploading…', name:file.name, url:e.target.result, isImage:true
					});
				};
				reader.readAsDataURL(file);
			} else {
				renderChequePreview({state:'upload', text:'Uploading…', name:file.name, url:'', isImage:false});
			}

			const fd = new FormData();
			fd.append('application_id', aid);
			fd.append('chequefileadn', file);    /* matches whitelisted field name on backend */

			fetch('ajax/upload_document.php', { method:'POST', body:fd, credentials:'same-origin' })
				.then(r => r.json())
				.then(j => {
					if (j.status === 'success' && j.files && j.files.chequefileadn) {
						renderChequePreview({
							state:'ok', text:'Uploaded', name:file.name,
							url:'',           /* server returns encrypted URL; we just show success */
							isImage:isImg
						});
					} else {
						renderChequePreview({state:'err', name:file.name, text:'Upload failed'});
					}
				})
				.catch(() => renderChequePreview({state:'err', name:file.name, text:'Network error'}));
		}

		if (chequeInput) {
			chequeInput.addEventListener('change', e => {
				const f = e.target.files && e.target.files[0];
				if (f) uploadCheque(f);
			});
		}
		if (chequeDrop) {
			['dragenter','dragover'].forEach(ev =>
				chequeDrop.addEventListener(ev, e => { e.preventDefault(); chequeDrop.classList.add('dragging'); })
			);
			['dragleave','drop'].forEach(ev =>
				chequeDrop.addEventListener(ev, e => { e.preventDefault(); chequeDrop.classList.remove('dragging'); })
			);
			chequeDrop.addEventListener('drop', e => {
				const f = e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files[0];
				if (f) { chequeInput.files = e.dataTransfer.files; uploadCheque(f); }
			});
		}

		ejectPnl.querySelectorAll('.sb-mini-btn').forEach(b => {
			b.addEventListener('click', () => {
				const target = b.dataset.target;
				const flag   = b.dataset.flag;
				const reason = (target === '1' ? document.getElementById('sbEject1Reason') : document.getElementById('sbEject2Reason')).value;
				if (flag === 'yes' && reason.trim().length < 6) { showAlert('Eject reason required (min 6 chars)', false); return; }
				postAction('eject', { target, flag, reason }).then(j => {
					if (j.status === 'success') {
						showAlert('Eject flag updated.', true);
						const el = document.querySelector('#sbEject' + target + 'Now span');
						if (el) el.textContent = flag;
					} else showAlert(j.message || 'Eject failed', false);
				});
			});
		});
	})();
	</script>

	<script>
	(function () {
		/* =========== Shared helpers =========== */
		function escapeHtml(s) {
			return String(s ?? '').replace(/[&<>"']/g, m => ({
				'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;','\'':'&#39;'
			}[m]));
		}

		/* =========== VIEW SAVED PG RESPONSE =========== */
		const vOverlay = document.getElementById('appgViewOverlay');
		const vCloseX  = document.getElementById('appgViewClose');
		const vDone    = document.getElementById('appgViewDone');
		const vCopy    = document.getElementById('appgViewCopy');
		const vIcon    = document.getElementById('appgViewIcon');
		const vTitle   = document.getElementById('appgViewTitle');
		const vSub     = document.getElementById('appgViewSub');
		const vMsg     = document.getElementById('appgViewMsg');
		const vMeta    = document.getElementById('appgViewMeta');
		const vHist    = document.getElementById('appgViewHistory');

		function loadPushHistory(aid, kind) {
			if (!vHist) return;
			vHist.innerHTML = '<div style="font-size:11px;color:#94a3b8;margin-top:12px">Loading attempt history…</div>';
			const fd = new FormData(); fd.append('application_id', aid); fd.append('kind', kind);
			fetch('ajax_admin/pg_push_history.php', { method:'POST', body:fd, credentials:'same-origin' })
				.then(r => r.json()).then(j => {
					if (!j || j.status !== 'success' || !j.history || !j.history.length) {
						vHist.innerHTML = '<div style="margin-top:14px;font-size:11.5px;color:#94a3b8;border-top:1px dashed #eef2f7;padding-top:10px">No push attempts logged yet.</div>';
						return;
					}
					let h = '<div style="margin-top:14px;border-top:1px dashed #e2e8f0;padding-top:12px">'
						+ '<div style="font-size:11px;font-weight:800;letter-spacing:.4px;color:#0f172a;margin-bottom:8px">'
						+ '<i class="bx bx-history" style="vertical-align:-2px;color:#4338ca"></i> ATTEMPT HISTORY '
						+ '<span style="color:#94a3b8;font-weight:600">· '+j.count+' time(s)</span></div>';
					h += j.history.map(function(x,i){
						var ok = (String(x.pg_status).toLowerCase()==='success');
						var sb = ok ? 'background:#dcfce7;color:#166534' : 'background:#fee2e2;color:#991b1b';
						return '<div style="background:#fff;border:1px solid #e6eaf2;border-radius:9px;padding:8px 10px;margin-bottom:7px">'
							+ '<div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">'
								+ '<span style="font-weight:800;font-size:11.5px;color:#0f172a">#'+(j.count-i)+'</span>'
								+ '<span style="padding:1px 8px;border-radius:999px;font-size:10px;font-weight:700;'+sb+'">'+escapeHtml(x.pg_status||'—')+(x.http_code?' · '+escapeHtml(x.http_code):'')+'</span>'
								+ '<span style="margin-left:auto;font-size:10.5px;color:#64748b">'+escapeHtml(x.when||'')+'</span>'
							+ '</div>'
							+ '<div style="font-size:10.5px;color:#475569;margin-top:4px"><b>By:</b> '+escapeHtml(x.by||'—')+'</div>'
							+ (x.pg_msg ? '<div style="font-size:10.5px;color:'+(ok?'#166534':'#b91c1c')+';margin-top:3px;word-break:break-word;background:#f8fafc;border:1px solid #eef2f7;border-radius:6px;padding:5px 7px;line-height:1.45"><b style="color:#64748b">Response:</b> '+escapeHtml(String(x.pg_msg))+'</div>' : '')
						+ '</div>';
					}).join('');
					h += '</div>';
					vHist.innerHTML = h;
				})
				.catch(function(){ vHist.innerHTML=''; });
		}

		function vOpen()  { vOverlay.classList.add('show'); }
		function vClose() { vOverlay.classList.remove('show'); }

		if (vCloseX) vCloseX.addEventListener('click', vClose);
		if (vDone)   vDone.addEventListener('click', vClose);
		if (vOverlay) vOverlay.addEventListener('click', (e) => { if (e.target === vOverlay) vClose(); });

		if (vCopy) vCopy.addEventListener('click', async () => {
			/* Prefer the <pre> (full response) when present, else fall back to text. */
			const pre  = vMsg.querySelector('pre');
			const text = pre ? pre.textContent : (vMsg.textContent || '');
			try {
				await navigator.clipboard.writeText(text);
				vCopy.classList.add('copied');
				const orig = vCopy.innerHTML;
				vCopy.innerHTML = "<i class='bx bx-check'></i> Copied";
				setTimeout(() => { vCopy.classList.remove('copied'); vCopy.innerHTML = orig; }, 1500);
			} catch (e) {
				const ta = document.createElement('textarea');
				ta.value = text; ta.style.position = 'fixed'; ta.style.opacity = '0';
				document.body.appendChild(ta); ta.select();
				try { document.execCommand('copy'); } catch (e2) {}
				document.body.removeChild(ta);
			}
		});

		function openViewPopup(btn, kindLabel, kind) {
			const status   = (btn.dataset.status || '').toLowerCase();
			const pill     = btn.dataset.pill   || 'Saved Response';
			const msg      = btn.dataset.msg    || '';
			const at       = btn.dataset.at     || '';
			const aid      = btn.dataset.appId  || '';
			const fullResp = btn.dataset.response || '';

			vIcon.classList.remove('ok','err','none');
			if (status === 'success') {
				vIcon.classList.add('ok');   vIcon.innerHTML = "<i class='bx bx-check'></i>";
			} else if (status === 'error' || status === 'failed') {
				vIcon.classList.add('err');  vIcon.innerHTML = "<i class='bx bx-x'></i>";
			} else {
				vIcon.classList.add('none'); vIcon.innerHTML = "<i class='bx bx-info-circle'></i>";
			}

			vTitle.textContent = (kindLabel || 'PG Response') + ' — ' + pill;
			vSub.textContent   = 'This is the response stored in the database.';

			/* Body: short message first, then a pretty-printed full-response code block. */
			let bodyHtml = '';
			if (msg !== '') {
				bodyHtml += '<div class="appg-line"><b>Message:</b> ' + escapeHtml(msg) + '</div>';
			}
			if (fullResp !== '') {
				let pretty = fullResp;
				try { pretty = JSON.stringify(JSON.parse(fullResp), null, 2); } catch (e) {}
				bodyHtml += '<div class="appg-line" style="margin-top:10px"><b>Full response:</b></div>'
				         +  '<pre style="background:#0f172a;color:#e2e8f0;padding:12px;border-radius:10px;'
				         +  'max-height:380px;overflow:auto;font-size:11.5px;line-height:1.5;white-space:pre-wrap;'
				         +  'word-break:break-word;margin:6px 0 0;font-family:JetBrains Mono,Menlo,monospace">'
				         +  escapeHtml(pretty) + '</pre>';
			}
			if (bodyHtml === '') bodyHtml = '<div class="appg-line">(no response saved)</div>';
			vMsg.innerHTML = bodyHtml;

			let html = '';
			if (aid) html += '<div class="appg-mrow"><span class="lbl">Application ID</span><span class="val">#' + escapeHtml(aid) + '</span></div>';
			html += '<div class="appg-mrow"><span class="lbl">Status</span><span class="val">' + escapeHtml(pill) + '</span></div>';
			if (at)  html += '<div class="appg-mrow"><span class="lbl">Last Updated</span><span class="val">' + escapeHtml(at) + '</span></div>';
			vMeta.innerHTML = html;

			if (vHist) vHist.innerHTML = '';
			vOpen();
			if (aid) loadPushHistory(aid, kind || 'app');
		}

		document.querySelectorAll('.js-appg-eye').forEach(btn => {
			btn.addEventListener('click', (e) => {
				e.stopPropagation();
				openViewPopup(btn, 'Application Push', 'app');
			});
		});

		document.querySelectorAll('.js-monpg-eye').forEach(btn => {
			btn.addEventListener('click', (e) => {
				e.stopPropagation();
				openViewPopup(btn, 'Merchant on PG', 'merchant');
			});
		});

		/* =========== PUSH TO PG (re-fire payload) =========== */
		const pOverlay = document.getElementById('appgPushOverlay');
		const pCloseX  = document.getElementById('appgPushClose');
		const pDone    = document.getElementById('appgPushDone');
		const pIcon    = document.getElementById('appgPushIcon');
		const pTitle   = document.getElementById('appgPushTitle');
		const pSub     = document.getElementById('appgPushSub');
		const pMeta    = document.getElementById('appgPushMeta');

		function pOpen()  { pOverlay.classList.add('show'); }
		function pClose() { pOverlay.classList.remove('show'); }

		function pSetLoading() {
			pIcon.className = 'appg-micon loading';
			pIcon.innerHTML = "<i class='bx bx-loader-alt'></i>";
			pTitle.textContent = 'Pushing application…';
			pSub.textContent   = 'Encrypting payload and contacting PG server.';
			pMeta.style.display = 'none';
			pMeta.innerHTML = '';
			pDone.style.display = 'none';
		}
		function pSetResult(ok, msg, meta, fullBlob) {
			pIcon.className = 'appg-micon ' + (ok ? 'ok' : 'err');
			pIcon.innerHTML = ok ? "<i class='bx bx-check'></i>" : "<i class='bx bx-x'></i>";
			pTitle.textContent = ok ? 'Pushed Successfully' : 'Push Failed';
			pSub.textContent   = msg || (ok ? 'Application created on PG.' : 'See details below.');

			let html = '';
			if (meta && typeof meta === 'object') {
				Object.keys(meta).forEach(k => {
					const v = meta[k];
					if (v === null || v === undefined || v === '') return;
					html += '<div class="appg-mrow"><span class="lbl">' + escapeHtml(k) + '</span><span class="val">' + escapeHtml(String(v)) + '</span></div>';
				});
			}

			/* Full response code-block. */
			if (fullBlob) {
				let pretty = fullBlob;
				if (typeof pretty !== 'string') {
					try { pretty = JSON.stringify(pretty, null, 2); } catch (e) { pretty = String(pretty); }
				} else {
					try { pretty = JSON.stringify(JSON.parse(pretty), null, 2); } catch (e) {}
				}
				html += '<div class="appg-mrow" style="display:block"><span class="lbl" style="display:block;margin-bottom:6px">Full response</span>'
				     +  '<pre style="background:#0f172a;color:#e2e8f0;padding:12px;border-radius:10px;'
				     +  'max-height:340px;overflow:auto;font-size:11.5px;line-height:1.5;white-space:pre-wrap;'
				     +  'word-break:break-word;margin:0;font-family:JetBrains Mono,Menlo,monospace">'
				     +  escapeHtml(pretty) + '</pre></div>';
			}

			if (html) { pMeta.innerHTML = html; pMeta.style.display = ''; }
			pDone.style.display = '';
		}

		if (pCloseX) pCloseX.addEventListener('click', pClose);
		if (pDone)   pDone.addEventListener('click', () => { pClose(); window.location.reload(); });
		if (pOverlay) pOverlay.addEventListener('click', (e) => { if (e.target === pOverlay) pClose(); });
		document.addEventListener('keydown', (e) => {
			if (e.key === 'Escape') {
				if (pOverlay && pOverlay.classList.contains('show')) pClose();
				if (vOverlay && vOverlay.classList.contains('show')) vClose();
			}
		});

		async function firePush(btn, endpoint, kindLabel, loadingNoun) {
			if (btn.disabled) return;
			const aid  = btn.dataset.appId   || '';
			const biz  = btn.dataset.business || '';
			if (!aid) return;

			btn.disabled = true;
			const origHtml = btn.innerHTML;
			btn.innerHTML = "<i class='bx bx-loader-alt bx-spin'></i> Pushing…";

			pSetLoading();
			pTitle.textContent = 'Pushing ' + (loadingNoun || 'payload') + '…';
			if (biz) pSub.textContent = 'Sending "' + biz + '" ' + (loadingNoun || 'payload') + ' to PG…';
			pOpen();

			try {
				const fd = new FormData();
				fd.append('application_id', aid);

				const res = await fetch(endpoint, {
					method: 'POST',
					body: fd,
					credentials: 'same-origin'
				});
				const j = await res.json();

				const ok = (j && j.status === 'success');
				pTitle.textContent = ok ? ((kindLabel || 'Push') + ' — Success') : ((kindLabel || 'Push') + ' — Failed');
				/* Prefer pretty-printed saved blob; fall back to raw body. */
				const fullBlob = (j && (j.saved_response || j.response_body)) || '';
				pSetResult(ok, j.message || (ok ? 'Created on PG.' : 'Failed to push.'), {
					'Application ID': '#' + aid,
					'HTTP Code':      j.http_code || '—',
					'Duration (s)':   (j.duration_s !== undefined && j.duration_s !== null) ? j.duration_s : '—',
					'Content-Type':   j.content_type || '—',
					'Pushed At':      j.pushed_at || '—'
				}, fullBlob);
				/* Verified → SMS + Email status toast (only present when it fired). */
				if (j && j.notify && typeof window.showVerifyNotify === 'function') {
					window.showVerifyNotify(j.notify);
				}
			} catch (err) {
				pSetResult(false, 'Network error: ' + (err && err.message ? err.message : 'request failed'), {
					'Application ID': '#' + aid
				});
			} finally {
				btn.disabled = false;
				btn.innerHTML = origHtml;
			}
		}

		document.querySelectorAll('.js-appg-push').forEach(btn => {
			btn.addEventListener('click', () => {
				firePush(btn, 'ajax_admin/push_application_payload.php', 'Application Push', 'application payload');
			});
		});

		document.querySelectorAll('.js-monpg-push').forEach(btn => {
			btn.addEventListener('click', () => {
				firePush(btn, 'ajax_admin/push_merchant_tech.php', 'Merchant on PG', 'merchant payload');
			});
		});
	})();
	</script>


	// <?php include 'template/footer-copyright.php'; ?>

<?php /* checker pass modal + readonly view — view part needed by makers too */ ?>
<!-- ═══════════ ✅ MAKER-CHECKER: checker final-pass modal ═══════════ -->
<style>
.ckr-overlay { position:fixed; inset:0; background:rgba(10,18,35,.6); backdrop-filter:blur(7px);
               -webkit-backdrop-filter:blur(7px); z-index:1900; display:none;
               align-items:center; justify-content:center; padding:18px; }
.ckr-overlay.open { display:flex; }
.ckr-modal { width:430px; max-width:96vw; background:#fff; border-radius:20px; overflow:hidden;
             max-height:92vh; display:flex; flex-direction:column;
             box-shadow:0 30px 90px rgba(2,6,23,.4); animation:ckrRise .4s cubic-bezier(.2,.9,.3,1.25) both; }
.ckr-head { flex:0 0 auto; }
.ckr-body { flex:1 1 auto; overflow-y:auto; }
@keyframes ckrRise { from { opacity:0; transform:translateY(24px) scale(.95);} to { opacity:1; transform:none;} }
.ckr-head { background:linear-gradient(135deg,#064e3b,#022c22); padding:24px 26px 20px; text-align:center; color:#fff; }
.ckr-ic { width:58px; height:58px; margin:0 auto 10px; border-radius:18px; display:grid; place-items:center;
          background:linear-gradient(135deg,#10b981,#059669); font-size:26px;
          box-shadow:0 12px 28px -6px rgba(16,185,129,.6);
          animation:ckrPulse 1.9s ease-in-out infinite; }
@keyframes ckrPulse { 0%,100% { box-shadow:0 12px 28px -6px rgba(16,185,129,.6), 0 0 0 0 rgba(16,185,129,.3);}
                      50%      { box-shadow:0 12px 28px -6px rgba(16,185,129,.6), 0 0 0 14px rgba(16,185,129,0);} }
.ckr-head h3 { margin:0 0 3px; font-size:17px; font-weight:800; }
.ckr-head p  { margin:0; font-size:12px; color:#a7f3d0; }
.ckr-body { padding:20px 24px 24px; }
.ckr-msg { background:#ecfdf5; border:1px solid #a7f3d0; border-radius:12px; padding:12px 14px;
           font-size:13px; color:#065f46; line-height:1.55; }
.ckr-body label { font-size:12px; font-weight:700; color:#334155; margin:14px 0 5px; display:block; }
.ckr-body textarea { width:100%; border:1.5px solid #e2e8f0; border-radius:10px; padding:10px 13px;
                     font-size:13px; min-height:74px; resize:vertical; outline:none; }
.ckr-body textarea:focus { border-color:#10b981; box-shadow:0 0 0 4px rgba(16,185,129,.12); }
.ckr-warn { display:flex; gap:8px; align-items:flex-start; margin-top:12px; background:#fef2f2;
            border:1px solid #fecaca; border-radius:10px; padding:10px 12px;
            font-size:12px; color:#b91c1c; font-weight:600; line-height:1.5; }
.ckr-err { color:#dc2626; font-size:12px; font-weight:600; margin-top:8px; min-height:15px; }
.ckr-actions { display:flex; gap:10px; margin-top:14px; position:sticky; bottom:0;
               background:#fff; padding-top:12px; box-shadow:0 -8px 12px -8px rgba(0,0,0,.12); }
.ckr-cancel { flex:1; border:1.5px solid #e2e8f0; background:#fff; color:#475569; border-radius:11px;
              padding:11px; font-size:13.5px; font-weight:700; cursor:pointer; }
.ckr-cancel:hover { background:#f8fafc; }
.ckr-go { flex:1.4; border:none; border-radius:11px; padding:11px;
          background:linear-gradient(135deg,#10b981,#059669); color:#fff; font-size:13.5px;
          font-weight:800; cursor:pointer; transition:transform .15s, box-shadow .15s, opacity .15s; }
.ckr-go:hover:not(:disabled) { transform:translateY(-1px); box-shadow:0 10px 22px -6px rgba(5,150,105,.55); }
.ckr-go:disabled { opacity:.55; cursor:not-allowed; }
/* checklist */
.ckr-checklist { margin-top:12px; border:1px solid #eef2f7; border-radius:12px; overflow:hidden; }
.ckr-ci { display:flex; align-items:center; justify-content:space-between; gap:10px;
          padding:9px 12px; border-bottom:1px solid #f1f5f9; }
.ckr-ci:last-child { border-bottom:none; }
.ckr-ci .lbl { font-size:12.5px; font-weight:600; color:#334155; }
.ckr-seg { display:inline-flex; border:1px solid #e2e8f0; border-radius:8px; overflow:hidden; }
.ckr-seg button { border:none; background:#fff; padding:5px 11px; font-size:11px; font-weight:700;
                  color:#94a3b8; cursor:pointer; border-right:1px solid #e2e8f0; transition:all .12s; }
.ckr-seg button:last-child { border-right:none; }
.ckr-seg button.on-ok    { background:#16a34a; color:#fff; }
.ckr-seg button.on-issue { background:#dc2626; color:#fff; }
.ckr-seg button.on-na    { background:#64748b; color:#fff; }
/* readonly view (maker) */
.ckv-list { margin-top:4px; }
.ckv-row { display:flex; align-items:center; justify-content:space-between; gap:10px;
           padding:8px 0; border-bottom:1px solid #f1f5f9; font-size:12.5px; }
.ckv-row:last-child { border-bottom:none; }
.ckv-row .lbl { color:#334155; font-weight:600; }
.ckv-badge { font-size:10px; font-weight:800; padding:2px 9px; border-radius:99px; }
.ckv-ok    { background:#dcfce7; color:#166534; }
.ckv-issue { background:#fee2e2; color:#b91c1c; }
.ckv-na    { background:#e2e8f0; color:#475569; }
</style>

<!-- readonly checker view (maker + everyone) -->
<div class="ckr-overlay" id="ckvOverlay">
    <div class="ckr-modal">
        <div class="ckr-head" style="background:linear-gradient(135deg,#065f46,#022c22)">
            <div class="ckr-ic" style="background:linear-gradient(135deg,#22c55e,#16a34a)">🛡️</div>
            <h3 style="color:white;">Checker Verification</h3>
            <p id="ckvSub">App #—</p>
        </div>
        <div class="ckr-body">
            <div class="ckv-list" id="ckvList"></div>
            <div id="ckvFlagWrap" class="ckv-row" style="margin-top:6px;display:none">
                <span class="lbl">Flag decision</span>
                <span id="ckvFlag" class="ckv-badge"></span>
            </div>
            <div id="ckvCommentWrap" style="margin-top:12px;display:none">
                <label style="font-size:12px;font-weight:700;color:#334155;margin-bottom:5px;display:block">Checker comment</label>
                <div id="ckvComment" style="background:#f8fafc;border:1px solid #eef2f7;border-radius:10px;padding:10px 12px;font-size:12.5px;color:#475569"></div>
            </div>
            <div id="ckvMeta" style="margin-top:12px;font-size:11.5px;color:#94a3b8"></div>
            <div class="ckr-actions">
                <button class="ckr-cancel" id="ckvClose" style="flex:1">Close</button>
                <button class="ckr-go" id="ckvEdit" style="flex:1.2;display:none;background:linear-gradient(135deg,#f59e0b,#d97706)"><i class="bx bx-revision"></i> Re-check / Edit</button>
            </div>
        </div>
    </div>
</div>

<!-- ============ FLAG REASON SLIDE-OVER ============ -->
<div class="fl-overlay" id="flOverlay">
    <div class="fl-panel" role="dialog" aria-modal="true">
        <button type="button" class="fl-close" id="flClose"><i class="bx bx-x"></i></button>
        <div class="fl-head">
            <div class="fl-ic"><i class="bx bx-flag"></i></div>
            <h3 id="flTitle">Flag Reason</h3>
            <p id="flSub">—</p>
        </div>
        <div class="fl-body" id="flBody"></div>
    </div>
</div>

<script>
(function () {
    const ov    = document.getElementById('flOverlay');
    const body  = document.getElementById('flBody');
    const title = document.getElementById('flTitle');
    const sub   = document.getElementById('flSub');
    if (!ov) return;

    function esc(s){ return (s==null?'':String(s)).replace(/[&<>"]/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c])); }
    function openP(){ ov.classList.add('open'); document.body.style.overflow='hidden'; }
    function closeP(){ ov.classList.remove('open'); document.body.style.overflow=''; }

    document.getElementById('flClose').addEventListener('click', closeP);
    ov.addEventListener('click', e => { if (e.target === ov) closeP(); });
    document.addEventListener('keydown', e => { if (e.key === 'Escape' && ov.classList.contains('open')) closeP(); });

    document.querySelectorAll('.js-flag-eye').forEach(btn => {
        btn.addEventListener('click', () => {
            const flag   = (btn.dataset.flag || '').toLowerCase();
            const reason = btn.dataset.reason || '';
            title.textContent = flag === 'flagged' ? 'Flagged — reason' : (flag === 'pass' ? 'Flag passed' : 'Flag details');
            sub.textContent = 'Application #' + (btn.dataset.appId || '') + (btn.dataset.biz ? ' · ' + btn.dataset.biz : '');

            const who = btn.dataset.by || '';
            const when = btn.dataset.at || '';
            let whoHtml = '';
            if (who || when) {
                const label = flag === 'flagged' ? 'Flagged by' : (flag === 'pass' ? 'Passed by' : 'Set by');
                whoHtml = '<div class="fl-kv" style="margin-bottom:16px">'
                        + (who  ? '<div class="fl-kv-row"><span class="k">' + esc(label) + '</span><span class="v">' + esc(who) + '</span></div>' : '')
                        + (when ? '<div class="fl-kv-row"><span class="k">When</span><span class="v">' + esc(when) + '</span></div>' : '')
                        + '</div>';
            }

            let html = whoHtml;
            if (!reason.trim()) {
                html += '<div class="fl-empty"><i class="bx bx-check-shield"></i>No issues recorded for this application.</div>';
            } else {
                /* split: "err | err | [DB VALUES] k=v, k=v" */
                let errPart = reason, dbPart = '';
                const m = reason.match(/\|\s*\[DB VALUES\]\s*(.+)$/i);
                if (m) { dbPart = m[1].trim(); errPart = reason.slice(0, reason.search(/\|\s*\[DB VALUES\]/i)).trim(); }

                const errs = errPart.split('|').map(s => s.trim()).filter(Boolean);
                if (errs.length) {
                    html += '<p class="fl-sec-title">Reasons</p>';
                    errs.forEach(e => { html += '<div class="fl-reason"><i class="bx bx-error-circle"></i><span>' + esc(e) + '</span></div>'; });
                }
                if (dbPart) {
                    html += '<p class="fl-sec-title" style="margin-top:16px">Captured values</p><div class="fl-kv">';
                    dbPart.split(',').forEach(pair => {
                        pair = pair.trim(); if (!pair) return;
                        const i = pair.indexOf('=');
                        const k = i >= 0 ? pair.slice(0, i).trim() : pair;
                        const v = i >= 0 ? pair.slice(i + 1).trim() : '';
                        html += '<div class="fl-kv-row"><span class="k">' + esc(k) + '</span><span class="v">' + esc(v) + '</span></div>';
                    });
                    html += '</div>';
                }
            }
            body.innerHTML = html;
            openP();
        });
    });
})();
</script>

<div class="ckr-overlay" id="ckrOverlay">
    <div class="ckr-modal">
        <div class="ckr-head">
            <div class="ckr-ic">✅</div>
            <h3>Checker Final Pass</h3>
            <p id="ckrSub">App #—</p>
        </div>
        <div class="ckr-body">
            <div class="ckr-msg">
                Quickly mark each item. <b>OK</b> = verified fine, <b>Issue</b> = problem found, <b>N/A</b> = not applicable.
            </div>
            <div id="ckrChecklist" class="ckr-checklist"></div>

            <!-- 🚩 FLAG decision — sets the FLAG column -->
            <div class="ckr-ci ckr-flag-row">
                <span class="lbl">Flag <small style="color:#94a3b8;font-weight:600">(FLAG column)</small></span>
                <span class="ckr-seg ckr-flagseg" id="ckrFlagSeg">
                    <button type="button" data-v="pass">Pass</button>
                    <button type="button" data-v="flag">Flag</button>
                </span>
            </div>

            <label style="margin-top:14px">Comment (optional)</label>
            <textarea id="ckrComment" maxlength="500" placeholder="Anything extra for the maker… (optional)"></textarea>
            <div class="ckr-warn">
                <i class='bx bx-error-circle' style="font-size:16px;flex:0 0 auto"></i>
                <span>You can't undo this once you continue. The pass is permanent and audit-logged.</span>
            </div>
            <div class="ckr-err" id="ckrErr"></div>
            <div class="ckr-actions">
                <button class="ckr-cancel" id="ckrCancel">Cancel</button>
                <button class="ckr-go" id="ckrGo">Continue — Final Pass</button>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    const ov   = document.getElementById('ckrOverlay');
    const sub  = document.getElementById('ckrSub');
    const cmt  = document.getElementById('ckrComment');
    const err  = document.getElementById('ckrErr');
    const go   = document.getElementById('ckrGo');
    const clEl = document.getElementById('ckrChecklist');
    let curApp = '', curBtn = null, checklist = {};
    let flagChoice = '';
    const flagSeg = document.getElementById('ckrFlagSeg');
    if (flagSeg) {
        flagSeg.querySelectorAll('button').forEach(btn => btn.addEventListener('click', () => {
            flagChoice = btn.dataset.v;
            flagSeg.querySelectorAll('button').forEach(b2 => b2.className = '');
            btn.className = (flagChoice === 'flag') ? 'on-issue' : 'on-ok';
            refreshGo();
        }));
    }

    /* checklist items — keep concise; checker just taps OK/Issue/NA */
    const ITEMS = [
        ['documents', 'Documents complete & valid'],
        ['email',     'Email verified'],
        ['phone',     'Phone verified'],
        ['pan',       'PAN / Business PAN'],
        ['gst',       'GSTIN / GST status'],
        ['bank',      'Bank account details'],
        ['kyc',       'KYC (signatory)'],
        ['name',      'Name match (PAN ↔ business)'],
    ];

    function buildChecklist() {
        checklist = {};
        clEl.innerHTML = ITEMS.map(([k, label]) =>
            '<div class="ckr-ci"><span class="lbl">' + label + '</span>' +
            '<span class="ckr-seg" data-k="' + k + '">' +
            '<button type="button" data-v="ok">OK</button>' +
            '<button type="button" data-v="issue">Issue</button>' +
            '<button type="button" data-v="na">N/A</button>' +
            '</span></div>').join('');
        clEl.querySelectorAll('.ckr-seg').forEach(seg => {
            seg.querySelectorAll('button').forEach(btn => btn.addEventListener('click', () => {
                const k = seg.dataset.k, v = btn.dataset.v;
                checklist[k] = v;
                seg.querySelectorAll('button').forEach(b2 => b2.className = '');
                btn.className = 'on-' + v;
                refreshGo();
            }));
        });
    }
    function refreshGo() {
        const allSet = ITEMS.every(([k]) => checklist[k]) && !!flagChoice;
        go.disabled = !allSet;
        if (allSet) err.textContent = '';
    }

    document.querySelectorAll('.js-checker-btn').forEach(b =>
        b.addEventListener('click', () => {
            curApp = b.dataset.appId || '';
            curBtn = b;
            sub.textContent = 'App #' + curApp + (b.dataset.biz ? ' · ' + b.dataset.biz : '');
            cmt.value = ''; err.textContent = '';
            buildChecklist();
            flagChoice = '';
            if (flagSeg) flagSeg.querySelectorAll('button').forEach(b2 => b2.className = '');
            go.disabled = true; go.innerHTML = 'Continue — Final Pass';
            ov.classList.add('open');
        }));

    function close() { ov.classList.remove('open'); }
    document.getElementById('ckrCancel').addEventListener('click', close);
    ov.addEventListener('click', e => { if (e.target === ov) close(); });
    document.addEventListener('keydown', e => { if (e.key === 'Escape') close(); });

    go.addEventListener('click', () => {
        if (!curApp) return;
        if (!ITEMS.every(([k]) => checklist[k]) || !flagChoice) {
            err.textContent = 'Please mark every item and the Flag (Pass / Flag) before passing.';
            return;
        }
        go.disabled = true;
        go.innerHTML = 'Saving…';
        const fd = new FormData();
        fd.append('action', 'pass');
        fd.append('app_id', curApp);
        fd.append('comment', cmt.value.trim());
        fd.append('checklist', JSON.stringify(checklist));
        fd.append('flag', flagChoice);
        fetch('ajax_admin/checker_pass.php', { method: 'POST', body: fd, credentials: 'same-origin' })
            .then(r => r.json())
            .then(d => {
                if (d.ok) {
                    go.innerHTML = '✓ Passed';
                    /* row button → green PASSED view state (clickable to view) */
                    if (curBtn) {
                        curBtn.classList.remove('js-checker-btn');
                        curBtn.classList.add('js-checker-view');
                        curBtn.style.cssText = 'background:#dcfce7;color:#166534;border:1px solid #86efac';
                        curBtn.innerHTML = "<i class='bx bx-check-shield'></i><span class='label-txt'>Passed</span>";
                        curBtn.title = 'View checker verification details';
                        curBtn.dataset.checklist = JSON.stringify(checklist);
                        curBtn.dataset.comment = cmt.value.trim();
                        curBtn.dataset.by = '';   /* current actor; refreshed on reload */
                        curBtn.dataset.at = '';
                        curBtn.addEventListener('click', () => openCheckerView(curBtn));
                        /* reflect the flag decision in the row's FLAG column */
                        const tr = curBtn.closest('tr');
                        const fp = tr ? tr.querySelector('.flag-pill') : null;
                        if (fp && d.flag) {
                            if (d.flag === 'flagged') { fp.className = 'flag-pill flag-flagged'; fp.title = 'Flagged — needs review'; fp.textContent = '⚠ Flagged'; }
                            else                      { fp.className = 'flag-pill flag-pushed';  fp.title = 'Checker passed the flag'; fp.textContent = '✓ Pass'; }
                        }
                    }
                    setTimeout(close, 700);
                } else {
                    err.textContent = d.message || 'Could not save';
                    go.disabled = false;
                    go.innerHTML = 'Continue — Final Pass';
                }
            })
            .catch(() => {
                err.textContent = 'Network error — try again';
                go.disabled = false;
                go.innerHTML = 'Continue — Final Pass';
            });
    });

    /* ── readonly checker view (maker & all) ── */
    const LABELS = {
        documents:'Documents complete & valid', email:'Email verified', phone:'Phone verified',
        pan:'PAN / Business PAN', gst:'GSTIN / GST status', bank:'Bank account details',
        kyc:'KYC (signatory)', name:'Name match (PAN ↔ business)'
    };
    const vOv = document.getElementById('ckvOverlay');
    function vClose(){ vOv.classList.remove('open'); }
    document.getElementById('ckvClose').addEventListener('click', vClose);
    vOv.addEventListener('click', e => { if (e.target === vOv) vClose(); });

    window.openCheckerView = function (btn) {
        document.getElementById('ckvSub').textContent =
            'App #' + (btn.dataset.appId || '') + (btn.dataset.biz ? ' · ' + btn.dataset.biz : '');
        let cl = {};
        try { cl = JSON.parse(btn.dataset.checklist || '{}') || {}; } catch (e) {}
        const order = ['documents','email','phone','pan','gst','bank','kyc','name'];
        const bcls = { ok:'ckv-ok', issue:'ckv-issue', na:'ckv-na' };
        const btxt = { ok:'OK', issue:'ISSUE', na:'N/A' };
        let html = '';
        order.forEach(k => {
            if (!cl[k]) return;
            html += '<div class="ckv-row"><span class="lbl">' + LABELS[k] + '</span>' +
                    '<span class="ckv-badge ' + (bcls[cl[k]]||'ckv-na') + '">' + (btxt[cl[k]]||cl[k]) + '</span></div>';
        });
        document.getElementById('ckvList').innerHTML = html ||
            '<div style="color:#94a3b8;font-size:12.5px;padding:10px 0">No checklist recorded (passed before this feature).</div>';

        /* flag decision */
        const fw = document.getElementById('ckvFlagWrap');
        const fb = document.getElementById('ckvFlag');
        const fl = (btn.dataset.flag || '').toLowerCase().trim();
        if (fl === 'pass' || fl === 'pushed') { fb.textContent = '✓ PASS'; fb.className = 'ckv-badge ckv-ok'; fw.style.display = ''; }
        else if (fl === 'flagged') { fb.textContent = '⚠ FLAGGED'; fb.className = 'ckv-badge ckv-issue'; fw.style.display = ''; }
        else fw.style.display = 'none';

        const cw = document.getElementById('ckvCommentWrap');
        const comment = (btn.dataset.comment || '').trim();
        if (comment) { document.getElementById('ckvComment').textContent = comment; cw.style.display = ''; }
        else cw.style.display = 'none';

        const by = (btn.dataset.by || '').trim(), at = (btn.dataset.at || '').trim();
        document.getElementById('ckvMeta').textContent =
            (by ? 'Passed by ' + by : 'Checker-passed') + (at ? ' · ' + at : '');

        /* admin can re-check/edit an already-passed application */
        const ed = document.getElementById('ckvEdit');
        if (ed) {
            if (<?= is_admin_session() ? 'true' : 'false' ?>) {
                ed.style.display = '';
                const aid = btn.dataset.appId || '', biz = btn.dataset.biz || '';
                ed.onclick = function () {
                    vOv.classList.remove('open');
                    /* prefer the row's own checker button; else fake one */
                    let t = document.querySelector('.js-checker-btn[data-app-id="' + (window.CSS && CSS.escape ? CSS.escape(aid) : aid) + '"]');
                    if (t) { t.click(); return; }
                    const fake = document.createElement('a');
                    fake.className = 'js-checker-btn'; fake.dataset.appId = aid; fake.dataset.biz = biz;
                    document.body.appendChild(fake);
                    if (typeof window.openCheckerModal === 'function') window.openCheckerModal(fake);
                    else fake.click();
                };
            } else { ed.style.display = 'none'; }
        }
        vOv.classList.add('open');
    };
    document.querySelectorAll('.js-checker-view').forEach(b =>
        b.addEventListener('click', () => window.openCheckerView(b)));
})();
</script>

<?php if ($canRequestDocs): ?>
<!-- ═══════════ 📁 ADDITIONAL DOCUMENTS (request / manage) ═══════════ -->
<style>
.xd-overlay { position:fixed; inset:0; background:rgba(10,18,35,.6); backdrop-filter:blur(7px);
              -webkit-backdrop-filter:blur(7px); z-index:12000; display:none; align-items:center; justify-content:center; padding:18px; }
.xd-who { margin-top:8px; padding-top:8px; border-top:1px dashed #e6eaf2; display:flex; flex-wrap:wrap; gap:14px; }
.xd-who-item { font-size:11px; }
.xd-who-lbl { display:block; color:#94a3b8; font-weight:600; text-transform:uppercase; letter-spacing:.3px; font-size:9.5px; margin-bottom:1px; }
.xd-who-name { font-weight:700; color:#0f172a; font-size:12px; line-height:1.2; }
.xd-who-mail { color:#94a3b8; font-size:10px; }
.xd-overlay.open { display:flex; }
.xd-modal { width:560px; max-width:97vw; max-height:92vh; display:flex; flex-direction:column;
            background:#fff; border-radius:20px; overflow:hidden; box-shadow:0 30px 90px rgba(2,6,23,.4);
            animation:ckrRise .4s cubic-bezier(.2,.9,.3,1.25) both; }
.xd-head { flex:0 0 auto; background:linear-gradient(135deg,#312e81,#1e1b4b); padding:20px 24px 16px; color:#fff; }
.xd-head h3 { margin:0 0 3px; font-size:17px; font-weight:800; }
.xd-head p { margin:0; font-size:12px; color:#c7d2fe; }
.xd-body { flex:1 1 auto; overflow-y:auto; padding:18px 24px; }
.xd-sec { font-size:11px; font-weight:800; letter-spacing:.6px; text-transform:uppercase; color:#64748b; margin:4px 0 10px; }
.xd-row { display:flex; gap:8px; align-items:flex-start; margin-bottom:8px; }
.xd-row input { flex:1; border:1.5px solid #e2e8f0; border-radius:9px; padding:9px 11px; font-size:13px; outline:none; }
.xd-row input:focus { border-color:#6366f1; box-shadow:0 0 0 3px rgba(99,102,241,.12); }
.xd-row .ttl { flex:1.3; }
.xd-rm { border:none; background:#fee2e2; color:#b91c1c; width:36px; border-radius:9px; cursor:pointer; font-size:16px; flex:0 0 auto; }
.xd-add { border:1.5px dashed #c7d2fe; background:#eef2ff; color:#4338ca; border-radius:9px; padding:8px;
          font-size:12.5px; font-weight:700; cursor:pointer; width:100%; }
.xd-send { border:none; border-radius:11px; padding:11px; background:linear-gradient(135deg,#4f46e5,#4338ca);
           color:#fff; font-size:13.5px; font-weight:800; cursor:pointer; }
.xd-send:disabled { opacity:.55; cursor:not-allowed; }
.xd-existing { margin-top:18px; border-top:1px solid #eef2f7; padding-top:14px; }
.xd-card { border:1px solid #e6eaf2; border-radius:11px; padding:11px 13px; margin-bottom:9px; }
.xd-card .t { font-size:13px; font-weight:700; color:#0f172a; }
.xd-card .n { font-size:11.5px; color:#64748b; margin-top:2px; }
.xd-pill { font-size:9.5px; font-weight:800; padding:2px 9px; border-radius:99px; }
.xp-pending  { background:#fef9c3; color:#854d0e; }
.xp-uploaded { background:#dbeafe; color:#1d4ed8; }
.xp-accepted { background:#dcfce7; color:#166534; }
.xp-rejected { background:#fee2e2; color:#b91c1c; }
.xd-mini { font-size:11px; font-weight:700; border-radius:7px; padding:5px 10px; cursor:pointer; border:1px solid transparent; }
.xd-acc { background:#dcfce7; color:#166534; } .xd-rej { background:#fee2e2; color:#b91c1c; }
.xd-vw  { background:#eff6ff; color:#1d4ed8; text-decoration:none; }
.xd-del { background:#f1f5f9; color:#64748b; }
.xd-err { color:#dc2626; font-size:12px; font-weight:600; min-height:15px; margin-top:8px; }
</style>

<div class="xd-overlay" id="xdOverlay">
    <div class="xd-modal">
        <div class="xd-head">
            <h3 style="color:white;">Additional Documents</h3>
            <p id="xdSub">App #—</p>
        </div>
        <div class="xd-body">
            <div class="xd-sec">Request new documents</div>
            <div id="xdRows"></div>
            <button type="button" class="xd-add" id="xdAdd">+ Add another document</button>
            <div class="xd-err" id="xdErr"></div>
            <button type="button" class="xd-send" id="xdSend" style="width:100%;margin-top:8px">Send request to merchant</button>

            <div class="xd-existing">
                <div class="xd-sec">Requested so far</div>
                <div id="xdList"><div style="color:#94a3b8;font-size:12.5px">Loading…</div></div>
            </div>
            <button type="button" class="ckr-cancel" id="xdClose" style="width:100%;margin-top:8px">Close</button>
        </div>
    </div>
</div>

<script>
(function () {
    const ov   = document.getElementById('xdOverlay');
    const rows = document.getElementById('xdRows');
    const sub  = document.getElementById('xdSub');
    const err  = document.getElementById('xdErr');
    const list = document.getElementById('xdList');
    let curApp = '';
    const esc = s => String(s ?? '').replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m]));

    function rowHtml() {
        return '<div class="xd-row">' +
            '<input class="ttl" type="text" maxlength="180" placeholder="Document title (e.g. Cancelled Cheque)">' +
            '<input type="text" maxlength="400" placeholder="Note / instruction (optional)">' +
            '<button type="button" class="xd-rm" title="Remove">×</button></div>';
    }
    function addRow() {
        const d = document.createElement('div'); d.innerHTML = rowHtml();
        const el = d.firstChild;
        el.querySelector('.xd-rm').addEventListener('click', () => { if (rows.children.length > 1) el.remove(); });
        rows.appendChild(el);
    }
    document.getElementById('xdAdd').addEventListener('click', addRow);

    function open(b) {
        curApp = b.dataset.appId || '';
        sub.textContent = 'App #' + curApp + (b.dataset.biz ? ' · ' + b.dataset.biz : '');
        rows.innerHTML = ''; addRow();
        err.textContent = '';
        document.getElementById('xdSend').disabled = false;
        document.getElementById('xdSend').textContent = 'Send request to merchant';
        ov.classList.add('open');
        loadList();
    }
    function close(){ ov.classList.remove('open'); }
    document.querySelectorAll('.js-xdocs-btn').forEach(b => b.addEventListener('click', () => open(b)));
    document.getElementById('xdClose').addEventListener('click', close);
    ov.addEventListener('click', e => { if (e.target === ov) close(); });

    function loadList() {
        const fd = new FormData(); fd.append('action','summary'); fd.append('app_id', curApp);
        fetch('ajax_admin/extra_docs_action.php', { method:'POST', body: fd, credentials:'same-origin' })
            .then(r => r.json())
            .then(d => {
                if (!d.ok) { list.innerHTML = '<div style="color:#94a3b8;font-size:12.5px">' + esc(d.message||'—') + '</div>'; return; }
                if (!d.docs.length) { list.innerHTML = '<div style="color:#94a3b8;font-size:12.5px">No documents requested yet.</div>'; return; }
                const pc = { pending:'xp-pending', uploaded:'xp-uploaded', submitted:'xp-uploaded', accepted:'xp-accepted', rejected:'xp-rejected' };
                const fmtD = v => { if (!v) return ''; const t = new Date(String(v).replace(' ','T')); return isNaN(t) ? '' : t.toLocaleDateString('en-IN',{day:'2-digit',month:'short',year:'numeric'}); };
                const whoItem = (lbl, name, mail, date) => {
                    if (!name && !mail) return '';
                    return '<div class="xd-who-item"><span class="xd-who-lbl">' + lbl + (date ? ' · ' + esc(date) : '') + '</span>' +
                           '<span class="xd-who-name">' + esc(name || mail) + '</span>' +
                           (mail ? '<div class="xd-who-mail">' + esc(mail) + '</div>' : '') + '</div>';
                };
                list.innerHTML = d.docs.map(x => {
                    const st = (x.status||'pending').toLowerCase();
                    let actions = '';
                    if (x.file_url) actions += '<a class="xd-mini xd-vw" href="' + esc(x.file_url) + '" target="_blank">View</a> ';
                    if (st === 'uploaded' || st === 'submitted') {
                        actions += '<button class="xd-mini xd-acc" data-acc="' + x.id + '">Accept</button> ' +
                                   '<button class="xd-mini xd-rej" data-rej="' + x.id + '">Reject</button> ';
                    }
                    actions += '<button class="xd-mini xd-del" data-del="' + x.id + '">Delete</button>';

                    /* who requested / who accepted-rejected */
                    let who = '';
                    who += whoItem('Requested by', x.requested_by_name, x.requested_by_email, fmtD(x.requested_at));
                    if (st === 'accepted' || st === 'rejected') {
                        who += whoItem((st === 'accepted' ? 'Accepted by' : 'Rejected by'),
                                       x.reviewed_by_name, x.reviewed_by_email, fmtD(x.reviewed_at));
                    }
                    if (who) who = '<div class="xd-who">' + who + '</div>';

                    return '<div class="xd-card"><div style="display:flex;justify-content:space-between;gap:8px;align-items:flex-start">' +
                        '<div><div class="t">' + esc(x.title) + '</div>' +
                        (x.instructions ? '<div class="n">' + esc(x.instructions) + '</div>' : '') +
                        (x.review_note ? '<div class="n" style="color:#b91c1c">↳ ' + esc(x.review_note) + '</div>' : '') +
                        '</div><span class="xd-pill ' + (pc[st]||'xp-pending') + '">' + st.toUpperCase() + '</span></div>' +
                        who +
                        '<div style="margin-top:8px;display:flex;gap:6px;flex-wrap:wrap">' + actions + '</div></div>';
                }).join('');
                list.querySelectorAll('[data-acc]').forEach(b => b.addEventListener('click', () => act('accept', b.dataset.acc)));
                list.querySelectorAll('[data-rej]').forEach(b => b.addEventListener('click', () => {
                    const note = prompt('Reason for rejecting (merchant will see this)?') || ''; act('reject', b.dataset.rej, note);
                }));
                list.querySelectorAll('[data-del]').forEach(b => b.addEventListener('click', () => {
                    if (confirm('Remove this document request?')) act('delete', b.dataset.del);
                }));
            })
            .catch(() => { list.innerHTML = '<div style="color:#dc2626;font-size:12.5px">Network error</div>'; });
    }

    function act(action, docId, note) {
        const fd = new FormData(); fd.append('action', action); fd.append('doc_id', docId);
        if (note != null) fd.append('note', note);
        fetch('ajax_admin/extra_docs_action.php', { method:'POST', body: fd, credentials:'same-origin' })
            .then(r => r.json()).then(d => { if (!d.ok) alert(d.message||'Failed'); loadList(); })
            .catch(() => alert('Network error'));
    }

    document.getElementById('xdSend').addEventListener('click', () => {
        const titles = [], notes = [];
        rows.querySelectorAll('.xd-row').forEach(r => {
            const ins = r.querySelectorAll('input');
            const t = ins[0].value.trim();
            if (t) { titles.push(t); notes.push(ins[1].value.trim()); }
        });
        if (!titles.length) { err.textContent = 'Add at least one document title.'; return; }
        const btn = document.getElementById('xdSend');
        btn.disabled = true; btn.textContent = 'Sending…';
        const fd = new FormData(); fd.append('action','request'); fd.append('app_id', curApp);
        titles.forEach(t => fd.append('titles[]', t));
        notes.forEach(n => fd.append('notes[]', n));
        fetch('ajax_admin/extra_docs_action.php', { method:'POST', body: fd, credentials:'same-origin' })
            .then(r => r.json()).then(d => {
                btn.disabled = false; btn.textContent = 'Send request to merchant';
                if (d.ok) { rows.innerHTML=''; addRow(); err.textContent=''; loadList(); }
                else err.textContent = d.message || 'Failed';
            })
            .catch(() => { btn.disabled = false; btn.textContent = 'Send request to merchant'; err.textContent = 'Network error'; });
    });
})();
</script>
<?php endif; ?>

</div>
<script>
/* Start Video KYC — creates a room then opens the agent video page in a new tab */
document.addEventListener('click', function(e){
    var b = e.target.closest('.js-vkyc-start');
    if(!b) return;
    e.preventDefault();
    var app = b.getAttribute('data-app-id'); if(!app) return;
    var orig = b.innerHTML; b.disabled = true; b.innerHTML = "<i class='bx bx-loader-alt bx-spin'></i><span class='label-txt'>Calling…</span>";
    var fd = new FormData(); fd.append('application_id', app);
    fetch('vkyc/start.php', { method:'POST', body: fd, credentials:'same-origin' })
        .then(r=>r.json()).then(function(d){
            b.disabled=false; b.innerHTML=orig;
            if(d && d.ok){ window.open('vkyc/'+d.agent_url, '_blank'); }
            else { alert((d&&d.message)||'Could not start Video KYC'); }
        }).catch(function(){ b.disabled=false; b.innerHTML=orig; alert('Network error'); });
});

/* Admin: Allow / revoke a user to perform Video KYC on a Verified application */
document.addEventListener('click', function(e){
    var b = e.target.closest('.js-vkyc-allow'); if(!b) return; e.preventDefault();
    var app = b.getAttribute('data-app-id'); if(!app) return;
    var allowed = b.getAttribute('data-allowed') === '1';
    var orig = b.innerHTML; b.disabled = true; b.innerHTML = "<i class='bx bx-loader-alt bx-spin'></i><span class='label-txt'>...</span>";
    var fd = new FormData(); fd.append('application_id', app); fd.append('action', allowed ? 'revoke' : 'grant');
    fetch('vkyc/allow.php', { method:'POST', body: fd, credentials:'same-origin' })
        .then(r=>r.json()).then(function(d){
            b.disabled=false;
            if(d && d.ok){
                var now = !!d.allowed;
                b.setAttribute('data-allowed', now ? '1' : '0');
                b.style.color = now ? '#16a34a' : '#d97706';
                b.title = now ? 'Allowed - a user can perform Video KYC now (click to revoke)' : 'Allow a user to perform Video KYC on this Verified application';
                b.innerHTML = "<i class='bx "+(now?'bx-check-shield':'bx-lock-open-alt')+"'></i><span class='label-txt'>"+(now?'Allowed':'Allow')+"</span>";
            } else { b.innerHTML=orig; alert((d&&d.message)||'Failed'); }
        }).catch(function(){ b.disabled=false; b.innerHTML=orig; alert('Network error'); });
});
</script>


<!-- ===== Video KYC Report (right slide-over drawer) ===== -->
<style>
  #vkrOv{position:fixed;inset:0;z-index:21000;display:none;background:rgba(10,14,26,.42);backdrop-filter:blur(4px);font-family:-apple-system,BlinkMacSystemFont,'Inter','Segoe UI',sans-serif;}
  #vkrOv.show{display:block;}
  .vkr-panel{position:fixed;top:0;right:0;height:100vh;width:430px;max-width:94vw;display:flex;flex-direction:column;
    background:linear-gradient(170deg,rgba(255,255,255,.96),rgba(244,247,252,.94));backdrop-filter:blur(40px) saturate(180%);-webkit-backdrop-filter:blur(40px) saturate(180%);
    border-left:1px solid rgba(255,255,255,.9);box-shadow:-30px 0 80px rgba(15,23,42,.4);transform:translateX(100%);transition:transform .34s cubic-bezier(.4,0,.2,1);}
  #vkrOv.show .vkr-panel{transform:translateX(0);}
  .vkr-hd{flex:0 0 auto;display:flex;align-items:center;gap:11px;padding:18px 20px 14px;border-bottom:1px solid rgba(15,23,42,.06);}
  .vkr-hd .ic{width:34px;height:34px;border-radius:10px;display:grid;place-items:center;background:linear-gradient(135deg,#0ea5e9,#2563eb);color:#fff;font-size:18px;}
  .vkr-hd h3{margin:0;font-size:16px;font-weight:800;color:#0f172a;letter-spacing:-.3px;}
  .vkr-hd .sub{font-size:11.5px;color:#94a3b8;margin-top:1px;}
  .vkr-x{margin-left:auto;width:30px;height:30px;border-radius:50%;border:none;background:rgba(15,23,42,.07);color:#475569;cursor:pointer;font-size:16px;}
  .vkr-x:hover{background:rgba(15,23,42,.14);}
  .vkr-body{flex:1;overflow-y:auto;padding:16px 20px 28px;}
  .vkr-vwrap{position:relative;width:100%;aspect-ratio:16/10;background:#0b1220;border-radius:16px;overflow:hidden;box-shadow:0 12px 30px rgba(15,23,42,.18);}
  .vkr-vwrap video{width:100%;height:100%;object-fit:contain;background:#000;}
  .vkr-vwrap .none{position:absolute;inset:0;display:flex;flex-direction:column;gap:7px;align-items:center;justify-content:center;color:#7e8aa3;font-size:12px;} .vkr-vwrap .none i{font-size:28px;}
  .vkr-badge{display:inline-flex;align-items:center;gap:5px;font-size:11px;font-weight:800;padding:3px 11px;border-radius:99px;}
  .vkr-badge.approve{background:#dcfce7;color:#15803d;} .vkr-badge.reject{background:#fee2e2;color:#b91c1c;} .vkr-badge.none{background:#eef2f7;color:#64748b;}
  .vkr-shots{display:flex;gap:7px;overflow-x:auto;margin-top:11px;padding-bottom:3px;}
  .vkr-shots .s{flex:0 0 auto;width:56px;height:56px;border-radius:10px;overflow:hidden;border:1.5px solid #e2e8f0;cursor:pointer;transition:.15s;} .vkr-shots .s:hover{transform:scale(1.06);border-color:#60a5fa;} .vkr-shots .s img{width:100%;height:100%;object-fit:cover;} .vkr-shots .lbl{align-self:center;font-size:11px;color:#94a3b8;white-space:nowrap;}
  .vkr-time{display:grid;grid-template-columns:1fr 1fr;gap:9px;margin:16px 0 4px;}
  .vkr-t{display:flex;align-items:center;gap:9px;background:#fff;border:1px solid #eef2f7;border-radius:13px;padding:9px 11px;}
  .vkr-t .tic{width:30px;height:30px;border-radius:9px;display:grid;place-items:center;font-size:16px;flex:0 0 auto;background:#eef4ff;color:#2563eb;}
  .vkr-t .k{font-size:9.5px;color:#94a3b8;text-transform:uppercase;letter-spacing:.5px;font-weight:700;} .vkr-t .v{font-size:12.5px;color:#0f172a;font-weight:700;margin-top:1px;}
  .vkr-sec{font-size:10.5px;font-weight:800;text-transform:uppercase;letter-spacing:.6px;color:#94a3b8;margin:18px 0 9px;}
  .vkr-row{display:flex;justify-content:space-between;gap:12px;padding:8px 0;border-bottom:1px solid rgba(15,23,42,.06);font-size:13px;}
  .vkr-row .k{color:#64748b;} .vkr-row .v{font-weight:700;color:#0f172a;text-align:right;} .vkr-row .v .db{display:block;font-size:10.5px;color:#94a3b8;font-weight:500;margin-top:1px;}
  .vkr-checks{display:grid;grid-template-columns:1fr 1fr;gap:7px;margin:11px 0 4px;}
  .vkr-chk{display:flex;align-items:center;gap:8px;font-size:12.5px;background:#fff;border:1px solid #eef2f7;border-radius:10px;padding:8px 10px;color:#334155;} .vkr-chk i{font-size:17px;} .vkr-chk .yes{color:#16a34a;} .vkr-chk .no{color:#cbd5e1;}
  .vkr-note{background:#fffbeb;border:1px solid #fde68a;border-radius:12px;padding:11px 13px;font-size:12.5px;color:#854d0e;margin-top:12px;}
  .vkr-empty{display:flex;flex-direction:column;gap:10px;align-items:center;justify-content:center;height:70%;color:#94a3b8;font-size:13px;text-align:center;padding:30px;} .vkr-empty i{font-size:38px;}
  #vkrLb{position:fixed;inset:0;z-index:22000;background:rgba(0,0,0,.92);display:none;align-items:center;justify-content:center;padding:24px;cursor:zoom-out;backdrop-filter:blur(6px);} #vkrLb.show{display:flex;} #vkrLb img{max-width:94vw;max-height:94vh;border-radius:12px;}
  /* --- VKYC report enhancements --- */
  .vkr-loc{display:flex;gap:11px;align-items:flex-start;background:linear-gradient(135deg,#eef4ff,#f5f8ff);border:1px solid #dbe6fb;border-radius:14px;padding:12px 14px;margin-bottom:14px;}
  .vkr-loc-ic{width:34px;height:34px;flex:0 0 auto;border-radius:10px;background:linear-gradient(135deg,#2563eb,#1d4ed8);color:#fff;display:grid;place-items:center;font-size:18px;}
  .vkr-loc-t{font-size:10px;font-weight:800;text-transform:uppercase;letter-spacing:.5px;color:#64748b;}
  .vkr-loc-addr{font-size:12.5px;font-weight:700;color:#0f172a;margin-top:2px;line-height:1.35;}
  .vkr-loc-co{font-size:11px;color:#64748b;margin-top:3px;} .vkr-loc-co a{color:#2563eb;text-decoration:none;font-weight:700;}
  .vkr-recwrap{position:relative;}
  .vkr-reup{position:absolute;left:10px;bottom:10px;z-index:4;display:none;align-items:center;gap:6px;background:rgba(15,23,42,.78);color:#fff;border:none;border-radius:10px;padding:7px 11px;font-size:11.5px;font-weight:700;cursor:pointer;backdrop-filter:blur(6px);}
  .vkr-reup.show{display:inline-flex;} .vkr-reup i{font-size:15px;} .vkr-reup.ok{background:rgba(22,163,74,.9);} .vkr-reup.err{background:rgba(220,38,38,.9);}
  .vkr-pendnote{display:flex;gap:7px;align-items:flex-start;background:#fffbeb;border:1px solid #fde68a;border-radius:11px;padding:9px 11px;font-size:11.5px;color:#854d0e;margin-top:9px;line-height:1.4;} .vkr-pendnote i{font-size:15px;margin-top:1px;}
  .vkr-shots .s.pend{border-color:#f59e0b;} .vkr-shots .s{position:relative;} .vkr-shots .pbadge{position:absolute;right:2px;bottom:2px;background:rgba(245,158,11,.95);color:#fff;border-radius:6px;font-size:9px;padding:1px 3px;display:flex;}
  .vkr-syncbtn{width:100%;margin-top:10px;border:1px solid #bfdbfe;background:#eff6ff;color:#1d4ed8;border-radius:11px;padding:10px;font-size:12px;font-weight:800;cursor:pointer;display:flex;align-items:center;justify-content:center;gap:7px;}
  .vkr-syncbtn:disabled{opacity:.7;cursor:default;}
  .vkr-livedot{display:inline-block;width:8px;height:8px;border-radius:50%;background:#22c55e;margin-right:5px;animation:vkrPulse 1.7s ease-in-out infinite;}
  @keyframes vkrPulse{0%,100%{box-shadow:0 0 0 2px rgba(34,197,94,.35);}50%{box-shadow:0 0 0 7px rgba(34,197,94,0);}}
  .vkr-lock{display:inline-flex;align-items:center;gap:6px;font-size:11.5px;font-weight:800;padding:6px 11px;border-radius:9px;border:none;cursor:pointer;background:#eef2f7;color:#475569;}
  .vkr-lock.on{background:#fee2e2;color:#b91c1c;} .vkr-lock:disabled{opacity:.5;cursor:not-allowed;}
  .vkr-cor{display:grid;grid-template-columns:1fr;gap:9px;margin:8px 0 4px;}
  .vkr-cf{background:#fff;border:1px solid #eef2f7;border-radius:11px;padding:9px 11px;}
  .vkr-cf .cl{font-size:10px;font-weight:800;text-transform:uppercase;letter-spacing:.4px;color:#94a3b8;}
  .vkr-cf .db{font-size:12.5px;color:#0f172a;font-weight:700;margin:2px 0 0;word-break:break-word;}
  .vkr-cf .noted{font-size:12px;font-weight:700;margin-top:5px;color:#15803d;display:flex;align-items:center;gap:5px;word-break:break-word;}
  .vkr-cf .noted i{font-size:14px;} .vkr-cf .nonote{color:#94a3b8;font-weight:600;font-style:italic;}
  /* fixed footer with the single Video KYC Done action */
  .vkr-foot{flex:0 0 auto;border-top:1px solid rgba(15,23,42,.08);background:rgba(255,255,255,.92);backdrop-filter:blur(20px);padding:14px 20px;}
  /* merchants-list action cell: Video KYC button with the "done · email" line below it */
  .vkyc-cell{display:inline-flex;flex-direction:column;align-items:flex-start;gap:1px;vertical-align:middle;}
  .vkyc-row{display:inline-flex;align-items:center;gap:2px;}
  .vkyc-doneby{font-size:10px;font-weight:700;color:#16a34a;white-space:nowrap;display:inline-flex;align-items:center;gap:3px;max-width:160px;overflow:hidden;text-overflow:ellipsis;padding-left:4px;}
  .vkyc-doneby i{font-size:12px;}
  .vkr-donewrap{margin:18px 0 4px;}
  .vkr-done{width:100%;border:none;border-radius:13px;padding:14px;font-weight:800;font-size:14px;cursor:pointer;background:linear-gradient(135deg,#16a34a,#15803d);color:#fff;display:flex;align-items:center;justify-content:center;gap:8px;box-shadow:0 10px 26px rgba(22,163,74,.28);}
  .vkr-done:hover{filter:brightness(1.05);} .vkr-done:disabled{opacity:.6;cursor:not-allowed;}
  .vkr-donebadge{display:flex;align-items:center;gap:8px;font-weight:800;font-size:14px;color:#15803d;background:#dcfce7;border:1px solid #bbf7d0;border-radius:12px;padding:13px 15px;}
  .vkr-doneby{font-size:12px;color:#64748b;font-weight:600;margin-top:7px;}
  .vkr-donenote{font-size:11.5px;color:#94a3b8;margin-top:7px;}
  .vkr-reopen{margin-top:9px;width:100%;border:1px solid #e2e8f0;background:#fff;color:#475569;border-radius:10px;padding:9px;font-size:12px;font-weight:700;cursor:pointer;}
  .vkr-savebar{display:flex;gap:8px;margin:10px 0 2px;}
  .vkr-save{flex:1;border:none;border-radius:10px;padding:10px;font-weight:800;font-size:12.5px;cursor:pointer;background:linear-gradient(135deg,#2563eb,#1d4ed8);color:#fff;}
  .vkr-save:disabled{opacity:.5;cursor:not-allowed;} .vkr-savemsg{font-size:11.5px;font-weight:700;margin-top:6px;min-height:14px;} .vkr-savemsg.ok{color:#16a34a;} .vkr-savemsg.err{color:#dc2626;}
  .vkr-docs{display:grid;grid-template-columns:repeat(3,1fr);gap:8px;margin:6px 0 2px;}
  .vkr-doc{position:relative;aspect-ratio:1;border-radius:11px;overflow:hidden;border:1px solid #e2e8f0;background:#f8fafc;cursor:pointer;display:flex;flex-direction:column;align-items:center;justify-content:center;text-align:center;}
  .vkr-doc img{width:100%;height:100%;object-fit:cover;} .vkr-doc .pdfic{font-size:26px;color:#dc2626;} .vkr-doc .dl{position:absolute;left:0;right:0;bottom:0;background:rgba(15,23,42,.72);color:#fff;font-size:8.5px;font-weight:700;padding:3px 4px;line-height:1.2;}
  .vkr-chatbtn{display:flex;align-items:center;gap:8px;width:100%;border:1px solid #e2e8f0;background:#fff;border-radius:11px;padding:11px 13px;font-size:12.5px;font-weight:700;color:#1d4ed8;cursor:pointer;margin-top:6px;}
  .vkr-chatbtn:hover{background:#f5f8ff;} .vkr-chatbtn .cnt{margin-left:auto;background:#eef4ff;color:#1d4ed8;border-radius:99px;padding:2px 9px;font-size:11px;}
  #vkcOv{position:fixed;inset:0;z-index:23000;display:none;background:rgba(10,14,26,.42);backdrop-filter:blur(4px);}
  #vkcOv.show{display:block;}
  .vkc-panel{position:fixed;top:0;right:0;height:100vh;width:380px;max-width:92vw;display:flex;flex-direction:column;background:linear-gradient(170deg,#fff,#f4f7fc);box-shadow:-30px 0 80px rgba(15,23,42,.4);transform:translateX(100%);transition:transform .3s cubic-bezier(.4,0,.2,1);}
  #vkcOv.show .vkc-panel{transform:translateX(0);}
  .vkc-hd{display:flex;align-items:center;gap:10px;padding:16px 18px;border-bottom:1px solid rgba(15,23,42,.07);font-weight:800;color:#0f172a;}
  .vkc-hd .vkr-x{margin-left:auto;}
  .vkc-body{flex:1;overflow-y:auto;padding:16px 16px 28px;display:flex;flex-direction:column;gap:9px;background:#f1f5f9;}
  .vkc-m{max-width:82%;padding:9px 12px;border-radius:14px;font-size:13px;line-height:1.4;}
  .vkc-m .who{font-size:9.5px;font-weight:800;text-transform:uppercase;letter-spacing:.4px;opacity:.7;margin-bottom:2px;}
  .vkc-m.agent{align-self:flex-end;background:#1d4ed8;color:#fff;border-bottom-right-radius:5px;}
  .vkc-m.merchant{align-self:flex-start;background:#fff;color:#0f172a;border:1px solid #e2e8f0;border-bottom-left-radius:5px;}
  .vkc-m .tm{font-size:9.5px;opacity:.6;margin-top:3px;}
  .vkc-empty{margin:auto;color:#94a3b8;font-size:13px;text-align:center;}
</style>
<div id="vkrOv">
  <div class="vkr-panel">
    <div class="vkr-hd"><div class="ic"><i class='bx bx-video'></i></div><div><h3>Video KYC Report</h3><div class="sub" id="vkrSub">—</div></div>
      <a id="vkrPdf" href="#" target="_blank" rel="noopener" title="Download PDF report" style="display:none;margin-left:auto;background:#eef4ff;color:#1d4ed8;font-weight:800;font-size:12px;padding:7px 12px;border-radius:9px;text-decoration:none;display:none;align-items:center;gap:6px;"><i class='bx bxs-file-pdf'></i> PDF</a>
      <button class="vkr-x" id="vkrClose" style="margin-left:10px;">&times;</button></div>
    <div class="vkr-body" id="vkrBody"></div>
    <div class="vkr-foot" id="vkrFoot" style="display:none;"></div>
  </div>
</div>
<div id="vkrLb"><img src="" alt=""></div>
<div id="vkcOv"><div class="vkc-panel">
  <div class="vkc-hd"><i class='bx bx-message-rounded-dots'></i> <span>Call conversation</span><button class="vkr-x" id="vkcClose">&times;</button></div>
  <div class="vkc-body" id="vkcBody"></div>
</div></div>
<script>
(function(){
  var ov=document.getElementById('vkrOv'),body=document.getElementById('vkrBody'),sub=document.getElementById('vkrSub'),lb=document.getElementById('vkrLb');
  var cov=document.getElementById('vkcOv'),cbody=document.getElementById('vkcBody');
  var pdfBtn=document.getElementById('vkrPdf');
  var CUR={app:'',room:'',canEdit:false};
  var VK_IS_ADMIN = <?= is_admin_session() ? 'true' : 'false' ?>;
  function esc(s){var d=document.createElement('div');d.textContent=s==null?'':String(s);return d.innerHTML.replace(/"/g,'&quot;').replace(/'/g,'&#39;');}
  /* live-update the merchants-list action cell after Done / Reopen (no page reload) */
  function vkStartBtn(app,done){
    if(done && !VK_IS_ADMIN) return '<button type="button" class="act-btn" disabled title="Video KYC already done - only an admin can re-do" style="background:#f1f5f9;color:#94a3b8;cursor:not-allowed;"><i class="bx bx-video"></i><span class="label-txt">Video KYC</span></button>';
    return '<button type="button" class="act-btn js-vkyc-start" title="'+(done?'Re-do Video KYC (admin)':'Start Video KYC call')+'" data-app-id="'+esc(app)+'" style="background:transparent;color:#0ea5e9;"><i class="bx bx-video"></i><span class="label-txt">'+(done?'Re-KYC':'Video KYC')+'</span></button>';
  }
  function vkRowUpdate(app,done,email){
    var cell=document.querySelector('.vkyc-cell[data-app-id="'+String(app).replace(/["\\]/g,'')+'"]'); if(!cell) return;
    var rowEl=cell.querySelector('.vkyc-row'), lineEl=cell.querySelector('.vkyc-done-line');
    var eye='<button type="button" class="act-btn js-vkyc-report" title="View Video KYC report" data-app-id="'+esc(app)+'" style="background:transparent;color:#6366f1;padding:0 9px;"><i class="bx bx-show"></i></button>';
    if(rowEl) rowEl.innerHTML=vkStartBtn(app,done)+eye;
    if(lineEl) lineEl.innerHTML=(done&&email)?('<span class="vkyc-doneby" title="Video KYC done by '+esc(email)+'"><i class="bx bx-check-shield"></i> done · '+esc(email)+'</span>'):'';
  }
  function fmt(t){ if(!t) return '—'; try{var d=new Date(String(t).replace(' ','T'));return isNaN(d)?t:d.toLocaleString('en-IN',{day:'2-digit',month:'short',hour:'2-digit',minute:'2-digit'});}catch(e){return t;} }
  function dur(s){ if(s==null) return '—'; s=parseInt(s,10); var m=Math.floor(s/60),x=s%60; return (m?m+'m ':'')+x+'s'; }
  function chk(ok,l){ return '<div class="vkr-chk">'+(ok?'<i class="bx bxs-check-circle yes"></i>':'<i class="bx bx-circle no"></i>')+esc(l)+'</div>'; }
  function row(k,v){ return '<div class="vkr-row"><span class="k">'+esc(k)+'</span><span class="v">'+(v||'—')+'</span></div>'; }
  function close(){ ov.classList.remove('show'); }
  /* READ-ONLY field: shows what's in DB + what the agent noted on the live VKYC.
     (No editing here — corrections are entered only on the live VKYC screen.) */
  function cf(section,field,label,dbVal,corr){
    var noted=(corr&&corr[field]&&corr[field]['new'])?corr[field]['new']:'';
    return '<div class="vkr-cf"><div class="cl">'+esc(label)+'</div><div class="db">DB: '+esc(dbVal||'—')+'</div>'
      +'<div class="noted">'+(noted!==''?('<i class="bx bx-edit-alt"></i> VKYC: '+esc(noted)):'<span class="nonote">No note in VKYC</span>')+'</div></div>';
  }

  function open(app){
    CUR={app:app,room:'',canEdit:false};
    ov.classList.add('show'); sub.textContent='#'+app; pdfBtn.style.display='none';
    body.innerHTML='<div class="vkr-empty"><i class="bx bx-loader-alt bx-spin"></i> Loading report…</div>';
    fetch('vkyc/report.php?application_id='+encodeURIComponent(app),{credentials:'same-origin'}).then(r=>r.json()).then(function(d){
      if(!d||!d.ok){ body.innerHTML='<div class="vkr-empty"><i class="bx bx-error-circle"></i> Could not load report.</div>'; return; }
      var A=d.app||{}, B=A.business||{}, S1=A.sig1||{}, S2=A.sig2||{}, BK=A.bank||{}, F=A.final||{}, COR=d.corrections||{};
      var canEdit=!!d.can_edit; CUR.room=d.room||''; CUR.canEdit=canEdit;
      pdfBtn.href='vkyc/report_pdf.php?application_id='+encodeURIComponent(app); pdfBtn.style.display='inline-flex';
      var badge=d.decision==='approve'?'<span class="vkr-badge approve"><i class="bx bx-check"></i> Approved</span>':d.decision==='reject'?'<span class="vkr-badge reject"><i class="bx bx-x"></i> Rejected</span>':'<span class="vkr-badge none">'+esc(d.has?(d.status||'—'):'No session')+'</span>';
      sub.innerHTML='#'+esc(app)+' &nbsp; '+badge+(d.has&&d.status==='live'?' <span class="vkr-livedot"></span>':'');
      var c=d.checklist||{};
      var h='';

      var lk=d.lock||{locked:false};

      /* merchant join location — shown at the TOP */
      if(d.has){
        var ml0=d.mloc||{}, mapU0=(ml0.lat&&ml0.lng)?('https://maps.google.com/?q='+encodeURIComponent(ml0.lat+','+ml0.lng)):'';
        h+='<div class="vkr-loc"><div class="vkr-loc-ic"><i class="bx bx-map"></i></div><div class="vkr-loc-b"><div class="vkr-loc-t">Merchant join location</div>'
          +((ml0.lat&&ml0.lng)
            ? ('<div class="vkr-loc-addr">'+(ml0.addr?esc(ml0.addr):'Address unavailable')+'</div><div class="vkr-loc-co">'+esc(ml0.lat)+', '+esc(ml0.lng)+' &middot; <a href="'+mapU0+'" target="_blank" rel="noopener">View on map ↗</a></div>')
            : '<div class="vkr-loc-addr" style="color:#94a3b8">Not shared by merchant</div>')
          +'</div></div>';
      }

      /* recording + reupload */
      if(d.has){
        var liveNow=(d.status==='live'||d.status==='ringing');
        if(d.recording){
          h+='<div class="vkr-vwrap vkr-recwrap"><video id="vkrVid" src="vkyc/'+esc(d.recording)+'&t='+Date.now()+'" controls playsinline preload="metadata"></video>'
            +'<button class="vkr-reup'+(d.rec_pending?' show':'')+'" id="vkrReup"><i class="bx bx-cloud-upload"></i> <span>'+(d.rec_pending?'Saved locally · upload to cloud':'On cloud')+'</span></button></div>';
          if(d.rec_pending) h+='<div class="vkr-pendnote"><i class="bx bx-info-circle"></i> Recording is saved <b>locally</b> &amp; plays from the local copy. Cloud upload pending'+(d.rec_err?(' — reason: '+esc(d.rec_err)):'')+'. It auto-retries on open; use the button to retry.</div>';
        } else if(liveNow){ h+='<div class="vkr-vwrap"><div class="none"><i class="bx bx-loader-alt bx-spin"></i> Recording in progress — appears after the call ends</div></div>'; }
        else { h+='<div class="vkr-vwrap"><div class="none"><i class="bx bx-video-off"></i> No recording saved</div></div>'; }
        if(d.captures&&d.captures.length){ h+='<div class="vkr-shots"><span class="lbl">'+d.captures.length+' shots'+(d.caps_pending?(' · '+d.caps_pending+' local'):'')+'</span>'+d.captures.map(function(x){return '<div class="s'+(x.pending?' pend':'')+'" data-u="vkyc/'+esc(x.url)+'"><img src="vkyc/'+esc(x.url)+'" onerror="this.closest(\'.s\').style.display=\'none\'">'+(x.pending?'<span class="pbadge" title="Saved locally - pending cloud upload"><i class=\'bx bx-cloud\'></i></span>':'')+'</div>';}).join('')+'</div>'; }
        else h+='<div class="vkr-shots"><span class="lbl">No screenshots captured</span></div>';
        if(d.pending_uploads>0) h+='<button class="vkr-syncbtn" id="vkrSync"><i class="bx bx-cloud-upload"></i> Sync '+d.pending_uploads+' local file(s) to cloud</button>';
        /* conversation */
        h+='<button class="vkr-chatbtn" id="vkrChatBtn"><i class="bx bx-message-rounded-dots"></i> See conversation <span class="cnt">'+(d.chat_count||0)+'</span></button>';
        /* timeline (correct IST timestamps) */
        h+='<div class="vkr-time">'
          +'<div class="vkr-t"><div class="tic"><i class="bx bx-play-circle"></i></div><div><div class="k">Started</div><div class="v">'+fmt(d.created_at)+'</div></div></div>'
          +'<div class="vkr-t"><div class="tic" style="background:#f0fdf4;color:#16a34a"><i class="bx bx-check-circle"></i></div><div><div class="k">Accepted</div><div class="v">'+fmt(d.accepted_at)+'</div></div></div>'
          +'<div class="vkr-t"><div class="tic" style="background:#fef2f2;color:#dc2626"><i class="bx bx-stop-circle"></i></div><div><div class="k">Ended</div><div class="v">'+fmt(d.ended_at)+'</div></div></div>'
          +'<div class="vkr-t"><div class="tic" style="background:#f5f3ff;color:#7c3aed"><i class="bx bx-time-five"></i></div><div><div class="k">Duration</div><div class="v">'+dur(d.duration_sec)+'</div></div></div>'
          +'</div>';
      }

      /* ===== Business info (with correction inputs) ===== */
      h+='<div class="vkr-sec">Business info</div>';
      h+=row('Business name', esc(B.businessname));
      h+='<div class="vkr-cor">'+cf('business','pan','PAN',B.pan,COR.business,canEdit)+cf('business','gstin','GSTIN',B.gstin,COR.business,canEdit)+'</div>';

      /* ===== Signatory 1 ===== */
      h+='<div class="vkr-sec">Signatory 1</div>';
      h+='<div class="vkr-cor">'+cf('sig1','name','Name',S1.name,COR.sig1,canEdit)+cf('sig1','dob','DOB',S1.dob,COR.sig1,canEdit)
        +cf('sig1','address','Address',S1.address,COR.sig1,canEdit)+cf('sig1','pan','PAN',S1.pan,COR.sig1,canEdit)+cf('sig1','aadhaar','Aadhaar number',S1.aadhaar,COR.sig1,canEdit)+'</div>';

      /* ===== Signatory 2 ===== */
      h+='<div class="vkr-sec">Signatory 2</div>';
      h+='<div class="vkr-cor">'+cf('sig2','name','Name',S2.name,COR.sig2,canEdit)+cf('sig2','dob','DOB',S2.dob,COR.sig2,canEdit)
        +cf('sig2','address','Address',S2.address,COR.sig2,canEdit)+cf('sig2','pan','PAN',S2.pan,COR.sig2,canEdit)+cf('sig2','aadhaar','Aadhaar number',S2.aadhaar,COR.sig2,canEdit)+'</div>';

      /* ===== Bank account ===== */
      h+='<div class="vkr-sec">Bank account</div>';
      h+=row('Account name', esc(BK.accountname));
      h+=row('Account number', esc(BK.accountnumber));
      h+=row('Bank / Branch', esc((BK.bankname||'—')+(BK.branchname?(' · '+BK.branchname):'')));
      h+=row('IFSC', esc(BK.ifsccode));
      h+=row('Type', esc(BK.accounttype));
      h+=row('Verification status', BK.status?'<span style="color:#16a34a">'+esc(BK.status)+'</span>':'—');

      /* ===== Final submit + location ===== */
      h+='<div class="vkr-sec">Final submission</div>';
      h+=row('Submitted', F.submitted?('<span style="color:#16a34a">Yes</span> · '+fmt(F.submitted_at)):'<span style="color:#dc2626">Not submitted</span>');
      h+=row('Status', esc(F.status));
      h+=row('Documents', esc(F.docverify));
      h+='<div class="vkr-cor">'+cf('location','place','Place value',F.place,COR.location,canEdit)+'</div>';

      /* ===== Provided documents ===== */
      h+='<div class="vkr-sec">Provided documents '+(d.documents&&d.documents.length?('('+d.documents.length+')'):'')+'</div>';
      if(d.documents&&d.documents.length){
        h+='<div class="vkr-docs">'+d.documents.map(function(x){
          var inner = x.type==='image' ? '<img src="'+esc(x.url)+'" onerror="this.style.display=\'none\'">' : (x.type==='pdf'?'<i class="bx bxs-file-pdf pdfic"></i>':'<i class="bx bxs-file pdfic" style="color:#64748b"></i>');
          return '<div class="vkr-doc" data-u="'+esc(x.url)+'" data-t="'+esc(x.type)+'">'+inner+'<div class="dl">'+esc(x.label)+'</div></div>';
        }).join('')+'</div>';
      } else h+='<div style="font-size:12.5px;color:#94a3b8">No documents found.</div>';

      /* ===== Checklist ===== */
      h+='<div class="vkr-sec">Verification checklist</div>';
      if(c&&Object.keys(c).length){
        h+=row('Document shown', esc(c.doc_type||'—'));
        h+='<div class="vkr-row"><span class="k">Name on ID</span><span class="v">'+esc(c.doc_name||'—')+'<span class="db">records: '+esc(c.db_name||'—')+'</span></span></div>';
        h+='<div class="vkr-row"><span class="k">ID / number</span><span class="v">'+esc(c.doc_number||'—')+'<span class="db">PAN records: '+esc(c.db_pan||'—')+'</span></span></div>';
        h+='<div class="vkr-checks">'+chk(c.face_match,'Face match')+chk(c.live_person,'Live person')+chk(c.pan_match,'PAN match')+chk(c.docs_clear,'Docs valid')+'</div>';
        if(c.extra) h+=row('Notes', esc(c.extra));
      } else h+='<div style="font-size:12.5px;color:#94a3b8">No checklist recorded.</div>';
      if(d.note) h+='<div class="vkr-note"><b>Agent note:</b> '+esc(d.note)+'</div>';
      if(d.has) h+='<div class="vkr-sec">Audit</div>'+row('Started by',esc(d.started_by||'—'))+row('Decided by',esc(d.decided_by||'—'));

      /* ===== Video KYC logs — how many times, when, by whom ===== */
      if(d.history && d.history.length){
        h+='<div class="vkr-sec">Video KYC logs ('+(d.history_count||d.history.length)+' time'+((d.history_count||d.history.length)===1?'':'s')+')</div>';
        h+=d.history.map(function(it,i){
          var out=it.kyc||(it.status||'—');
          var col=it.kyc==='Verified'?'#16a34a':(it.kyc==='Rejected'?'#b91c1c':'#64748b');
          var n=d.history.length-i;
          return '<div class="vkr-row"><span class="k">#'+n+' · '+fmt(it.started_at)+'</span>'
               +'<span class="v"><span style="color:'+col+'">'+esc(out)+'</span>'
               +'<span class="db">by '+esc(it.by||'—')+(it.decided_at?(' · '+fmt(it.decided_at)):'')+'</span></span></div>';
        }).join('');
      }

      body.innerHTML=h;

      /* ===== fixed footer — single Video KYC Done action (locks the session) ===== */
      var foot=document.getElementById('vkrFoot');
      if(d.has){
        if(lk.locked){
          foot.innerHTML='<div class="vkr-donebadge"><i class="bx bxs-check-circle"></i> Video KYC done</div>'
            +'<div class="vkr-doneby">by '+esc(lk.email||lk.by||'agent')+(lk.at?(' · '+fmt(lk.at)):'')+'</div>'
            +(d.can_unlock?'<button class="vkr-reopen" id="vkrReopen"><i class="bx bx-lock-open-alt"></i> Reopen for re-KYC</button>':'<div class="vkr-donenote">Locked — only an admin can reopen.</div>');
        } else {
          foot.innerHTML='<button class="vkr-done" id="vkrDoneBtn"><i class="bx bx-check-double"></i> Video KYC Done</button><div class="vkr-savemsg" id="vkrDoneMsg"></div>';
        }
        foot.style.display='block';
      } else { foot.innerHTML=''; foot.style.display='none'; }

      /* shots → lightbox */
      body.querySelectorAll('.vkr-shots .s').forEach(function(s){ s.onclick=function(){ lb.querySelector('img').src=this.dataset.u; lb.classList.add('show'); }; });
      /* documents → image lightbox or open in new tab */
      body.querySelectorAll('.vkr-doc').forEach(function(el){ el.onclick=function(){ var u=this.dataset.u; if(this.dataset.t==='image'){ lb.querySelector('img').src=u; lb.classList.add('show'); } else { window.open(u,'_blank','noopener'); } }; });
      /* conversation */
      var cb=document.getElementById('vkrChatBtn'); if(cb) cb.onclick=function(){ openChat(d.room); };

      /* Video KYC Done = lock the session */
      var doneBtn=document.getElementById('vkrDoneBtn');
      if(doneBtn) doneBtn.onclick=function(){
        var msg=document.getElementById('vkrDoneMsg'); doneBtn.disabled=true; if(msg){ msg.className='vkr-savemsg'; msg.textContent='Finalizing…'; }
        var fd=new FormData(); fd.append('room',d.room); fd.append('action','lock');
        fetch('vkyc/lock.php',{method:'POST',body:fd,credentials:'same-origin'}).then(r=>r.json()).then(function(j){
          if(j.ok){ vkRowUpdate(app,true,(j.lock&&j.lock.email)||''); open(app); } else { doneBtn.disabled=false; if(msg){ msg.className='vkr-savemsg err'; msg.textContent=j.message||'Failed'; } }
        }).catch(function(){ doneBtn.disabled=false; if(msg){ msg.className='vkr-savemsg err'; msg.textContent='Network error'; } });
      };
      var reopenBtn=document.getElementById('vkrReopen');
      if(reopenBtn) reopenBtn.onclick=function(){
        var fd=new FormData(); fd.append('room',d.room); fd.append('action','unlock');
        fetch('vkyc/lock.php',{method:'POST',body:fd,credentials:'same-origin'}).then(r=>r.json()).then(function(j){ if(j.ok){ vkRowUpdate(app,false,''); open(app); } else { alert(j.message||'Failed'); } });
      };
      /* re-upload local-retained recording + captures to S3; on success the
         server deletes the local copy, then we refresh the panel to show cloud state. */
      var reup=document.getElementById('vkrReup'), syncBtn=document.getElementById('vkrSync');
      var syncing=false;
      function doSync(manual){
        if(syncing) return; syncing=true;
        if(reup){ reup.className='vkr-reup show'; reup.innerHTML='<i class="bx bx-loader-alt bx-spin"></i> <span>Uploading…</span>'; }
        if(syncBtn){ syncBtn.disabled=true; syncBtn.innerHTML='<i class="bx bx-loader-alt bx-spin"></i> Syncing to cloud…'; }
        fetch('vkyc/reupload.php?room='+encodeURIComponent(d.room),{credentials:'same-origin'}).then(r=>r.json()).then(function(j){
          syncing=false;
          var moved=(j&&j.ok&&((j.recording&&d.rec_pending)||(j.captures>0)));
          if(j&&j.ok&&moved){ if(reup){ reup.className='vkr-reup show ok'; reup.innerHTML='<i class="bx bx-check"></i> <span>On cloud</span>'; } CUR.synced=true; open(app); }
          else { if(reup){ reup.className='vkr-reup show err'; reup.innerHTML='<i class="bx bx-error"></i> <span>Retry upload</span>'; } if(syncBtn){ syncBtn.disabled=false; syncBtn.innerHTML='<i class="bx bx-error"></i> Cloud unreachable — retry'; } }
        }).catch(function(){ syncing=false; if(reup){ reup.className='vkr-reup show err'; reup.innerHTML='<i class="bx bx-error"></i> <span>Retry upload</span>'; } if(syncBtn){ syncBtn.disabled=false; syncBtn.innerHTML='<i class="bx bx-error"></i> Retry'; } });
      }
      if(reup) reup.onclick=function(){ doSync(true); };
      if(syncBtn) syncBtn.onclick=function(){ doSync(true); };
      /* auto-attempt once when anything is pending (but not if a sync just ran this open) */
      if(d.pending_uploads>0 && !CUR.synced) doSync(false);
      CUR.synced=false;
    }).catch(function(){ body.innerHTML='<div class="vkr-empty"><i class="bx bx-error-circle"></i> Network error.</div>'; });
  }

  /* conversation side-panel */
  function openChat(room){
    cov.classList.add('show'); cbody.innerHTML='<div class="vkc-empty"><i class="bx bx-loader-alt bx-spin"></i> Loading…</div>';
    fetch('vkyc/chat_log.php?room='+encodeURIComponent(room||''),{credentials:'same-origin'}).then(r=>r.json()).then(function(j){
      if(!j.ok||!j.chat||!j.chat.length){ cbody.innerHTML='<div class="vkc-empty"><i class="bx bx-message-x" style="font-size:30px"></i><br>No messages in this call.</div>'; return; }
      cbody.innerHTML=j.chat.map(function(m){ var who=m.sender==='agent'?'agent':'merchant'; return '<div class="vkc-m '+who+'"><div class="who">'+(who==='agent'?'Agent':'Merchant')+'</div>'+esc(m.text)+'<div class="tm">'+fmt(m.at)+'</div></div>'; }).join('');
      cbody.scrollTop=cbody.scrollHeight;
    }).catch(function(){ cbody.innerHTML='<div class="vkc-empty">Network error.</div>'; });
  }
  document.getElementById('vkcClose').onclick=function(){ cov.classList.remove('show'); };
  cov.addEventListener('click',function(e){ if(e.target===cov) cov.classList.remove('show'); });

  document.getElementById('vkrClose').onclick=close;
  ov.addEventListener('click',function(e){ if(e.target===ov) close(); });
  lb.addEventListener('click',function(){ lb.classList.remove('show'); lb.querySelector('img').src=''; });
  document.addEventListener('keydown',function(e){ if(e.key==='Escape'){ if(cov.classList.contains('show')) cov.classList.remove('show'); else if(ov.classList.contains('show')) close(); } });
  document.addEventListener('click',function(e){ var b=e.target.closest('.js-vkyc-report'); if(b){ e.preventDefault(); var app=b.getAttribute('data-app-id');
    /* eye click → immediately kick off any pending S3 upload (don't wait for the panel to render) */
    try{ fetch('vkyc/reupload.php?application_id='+encodeURIComponent(app),{credentials:'same-origin'}).catch(function(){}); }catch(_){}
    open(app);
  } });
})();
</script>

<!-- ════════ API FETCH-HITS SIDE PANEL (PG pulled this merchant) ════════ -->
<div id="apiHitsOv" style="position:fixed;inset:0;background:rgba(15,23,42,.45);z-index:99999;display:none;">
  <div style="position:absolute;top:0;right:0;height:100%;width:min(640px,100%);background:#fff;box-shadow:-12px 0 40px rgba(0,0,0,.18);display:flex;flex-direction:column;">
    <div style="display:flex;align-items:center;gap:10px;padding:16px 20px;border-bottom:1px solid #eef2f7;">
      <i class="bx bx-cloud-download" style="font-size:22px;color:#1d4ed8;"></i>
      <div>
        <div style="font-size:15px;font-weight:800;color:#0f172a;">API Fetch Hits</div>
        <div id="apiHitsSub" style="font-size:11.5px;color:#64748b;">When the payment gateway pulled this merchant's data</div>
      </div>
      <button id="apiHitsClose" style="margin-left:auto;border:none;background:#f1f5f9;width:32px;height:32px;border-radius:8px;cursor:pointer;font-size:18px;color:#475569;">&times;</button>
    </div>
    <div id="vnSection" style="padding:14px 20px 0;background:#f8fafc;"></div>
    <div id="apiHitsBody" style="flex:1;overflow:auto;padding:14px 20px;background:#f8fafc;"></div>
  </div>
</div>

<!-- Verified-notification full history (per channel) — slides over the panel -->
<div id="vnHistOv" style="position:fixed;inset:0;background:rgba(15,23,42,.5);z-index:100001;display:none;">
  <div style="position:absolute;top:0;right:0;height:100%;width:min(560px,100%);background:#fff;box-shadow:-12px 0 40px rgba(0,0,0,.2);display:flex;flex-direction:column;">
    <div style="display:flex;align-items:center;gap:10px;padding:16px 20px;border-bottom:1px solid #eef2f7;">
      <i class="bx bx-history" style="font-size:22px;color:#4338ca;"></i>
      <div>
        <div id="vnHistTitle" style="font-size:15px;font-weight:800;color:#0f172a;">Notification History</div>
        <div id="vnHistSub" style="font-size:11.5px;color:#64748b;">Every send attempt — who, when, result</div>
      </div>
      <button id="vnHistClose" style="margin-left:auto;border:none;background:#f1f5f9;width:32px;height:32px;border-radius:8px;cursor:pointer;font-size:18px;color:#475569;">&times;</button>
    </div>
    <div id="vnHistBody" style="flex:1;overflow:auto;padding:16px 20px;background:#f8fafc;"></div>
  </div>
</div>
<script>
(function(){
  var ov=document.getElementById('apiHitsOv'),
      body=document.getElementById('apiHitsBody'),
      vn=document.getElementById('vnSection'),
      sub=document.getElementById('apiHitsSub');
  var vnApp='', vnData=null;
  function esc(s){return String(s==null?'':s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');}
  function close(){ ov.style.display='none'; body.innerHTML=''; if(vn) vn.innerHTML=''; }
  document.getElementById('apiHitsClose').onclick=close;
  ov.addEventListener('click',function(e){ if(e.target===ov) close(); });
  document.addEventListener('keydown',function(e){ if(e.key==='Escape' && ov.style.display!=='none') close(); });

  /* only entries where THIS channel was actually attempted (not "not requested") */
  function vnChanHist(d, kind){
    var noteKey = (kind==='sms') ? 'sms_note' : 'email_note';
    return (d.history||[]).filter(function(h){
      var n = String(h[noteKey]||'').toLowerCase();
      return n !== '' && n.indexOf('not requested') !== 0 && n.indexOf('not attempted') !== 0;
    });
  }
  /* ── Verified notification (SMS + Email) top section — 2 isolated columns ── */
  function vnCol(d, kind, canResend){
    var isSms = (kind==='sms');
    var icon  = isSms ? 'bx bx-message-detail' : 'bx bx-envelope';
    var label = isSms ? 'SMS' : 'Email';
    var okKey = isSms ? 'sms_ok' : 'email_ok';
    var noteKey = isSms ? 'sms_note' : 'email_note';
    var ch = vnChanHist(d, kind);           /* only this channel's real attempts */
    var runs = ch.length, ok = 0, lastErr = '';
    for (var i=0;i<ch.length;i++){
      if (ch[i][okKey]) ok++;
      else if (!lastErr && ch[i][noteKey]) lastErr = ch[i][noteKey];
    }
    var lastEntry = ch[0] || {};
    var lastOk = !!lastEntry[okKey];
    var col = runs===0 ? '#94a3b8' : (lastOk ? '#16a34a' : '#ef4444');
    var txt = runs===0 ? 'Never sent' : (lastOk ? 'Sent' : 'Not sent');
    var resend = '<button class="vn-resend" data-ch="'+kind+'" '+(canResend?'':'disabled')
            + ' style="flex:1;border:1px solid #c7d2fe;background:#eef2ff;color:#4338ca;border-radius:7px;font-size:10.5px;font-weight:700;padding:5px 0;cursor:'+(canResend?'pointer':'not-allowed')+';'+(canResend?'':'opacity:.5')+'">'
            + '<i class="bx bx-revision" style="font-size:12px;vertical-align:-2px"></i> Resend</button>';
    var eye = '<button class="vn-eye" data-ch="'+kind+'" title="View full history"'
            + ' style="width:34px;border:1px solid #e2e8f0;background:#fff;color:#475569;border-radius:7px;cursor:pointer;display:inline-flex;align-items:center;justify-content:center">'
            + '<i class="bx bx-show" style="font-size:14px"></i></button>';
    var line = function(k,v){ return '<div style="display:flex;gap:5px;font-size:10.5px;line-height:1.5"><span style="color:#94a3b8;min-width:36px">'+k+'</span><span style="color:#475569;font-weight:600;word-break:break-word">'+v+'</span></div>'; };
    return '<div style="flex:1;min-width:0;background:#fff;border:1px solid #e6eaf2;border-radius:10px;padding:9px 10px">'
      + '<div style="display:flex;align-items:center;gap:6px;margin-bottom:6px">'
        + '<i class="'+icon+'" style="font-size:14px;color:#475569"></i><b style="font-size:11.5px;color:#0f172a">'+label+'</b>'
        + '<span style="margin-left:auto;display:inline-flex;align-items:center;gap:4px;color:'+col+';font-weight:700;font-size:11px"><span style="width:7px;height:7px;border-radius:50%;background:'+col+';display:inline-block"></span>'+txt+'</span>'
      + '</div>'
      + line('Runs', runs + ' &nbsp;·&nbsp; <span style="color:#16a34a">✓ '+ok+'</span>' + (runs-ok? ' &nbsp;<span style="color:#ef4444">✕ '+(runs-ok)+'</span>':''))
      + line('By', esc(lastEntry.by||'—'))
      + line('When', esc(lastEntry.when||'—'))
      + line('Error', lastErr ? '<span style="color:#b91c1c">'+esc(String(lastErr).slice(0,60))+'</span>' : '—')
      + '<div style="margin-top:7px;display:flex;gap:6px">'+resend+eye+'</div>'
      + '</div>';
  }
  function renderVn(d){
    if(!vn) return;
    vnData = d;
    if(!d || d.status!=='success'){ vn.innerHTML=''; return; }
    var canResend = !!d.is_admin || (!!d.app_verified && !!d.setting_on);
    var hint = d.is_admin ? '' : (!d.setting_on ? 'OFF in Settings'
             : (!d.app_verified ? 'Only when Verified' : ''));
    vn.innerHTML =
      '<div style="background:#f1f5f9;border:1px solid #e6eaf2;border-radius:12px;padding:10px 11px">'
      + '<div style="display:flex;align-items:center;gap:6px;margin-bottom:8px">'
        + '<i class="bx bx-bell" style="font-size:14px;color:#4338ca"></i>'
        + '<span style="font-size:11px;font-weight:800;letter-spacing:.3px;color:#0f172a">VERIFIED NOTIFICATION</span>'
        + (d.is_admin?'<span style="margin-left:auto;font-size:9px;color:#4338ca;background:#eef2ff;border:1px solid #c7d2fe;padding:1px 7px;border-radius:99px;font-weight:800">ADMIN</span>'
          : (hint?'<span title="'+esc(hint)+'" style="margin-left:auto;font-size:9px;color:#b45309;background:#fef3c7;border:1px solid #fde68a;padding:1px 7px;border-radius:99px;font-weight:700">'+esc(hint)+'</span>':''))
      + '</div>'
      + '<div style="display:flex;gap:8px">'
        + vnCol(d,'sms',canResend)
        + vnCol(d,'email',canResend)
      + '</div>'
      + '</div>';
  }
  function loadVn(app){
    if(!vn) return;
    vn.innerHTML='<div style="font-size:11px;color:#94a3b8;padding:2px 0 8px">Loading notification status…</div>';
    var fd=new FormData(); fd.append('application_id',app);
    fetch('ajax_admin/verify_notify_status.php',{method:'POST',body:fd,credentials:'same-origin'})
      .then(function(r){return r.json();}).then(renderVn).catch(function(){ vn.innerHTML=''; });
  }
  /* full history right panel (per channel) */
  var histOv=document.getElementById('vnHistOv'),
      histBody=document.getElementById('vnHistBody'),
      histTitle=document.getElementById('vnHistTitle'),
      histSub=document.getElementById('vnHistSub');
  function histClose(){ if(histOv){ histOv.style.display='none'; histBody.innerHTML=''; } }
  if(document.getElementById('vnHistClose')) document.getElementById('vnHistClose').onclick=histClose;
  if(histOv) histOv.addEventListener('click',function(e){ if(e.target===histOv) histClose(); });
  document.addEventListener('keydown',function(e){ if(e.key==='Escape' && histOv && histOv.style.display!=='none') histClose(); });

  document.addEventListener('click',function(e){
    var b=e.target.closest('.vn-eye'); if(!b) return;
    e.preventDefault();
    var kind=b.getAttribute('data-ch')||'sms';
    var label=(kind==='sms')?'SMS':'Email';
    var okKey=(kind==='sms')?'sms_ok':'email_ok';
    var noteKey=(kind==='sms')?'sms_note':'email_note';
    var ch=vnData?vnChanHist(vnData,kind):[];
    histTitle.textContent=label+' Notification History';
    histSub.textContent=(ch.length? ch.length+' attempt(s) · latest first' : 'No attempts yet');
    if(!ch.length){
      histBody.innerHTML='<div style="text-align:center;color:#94a3b8;padding:44px"><i class="bx bx-bell-off" style="font-size:34px"></i><br>No '+label+' sent yet for this merchant.</div>';
    } else {
      histBody.innerHTML=ch.map(function(h,i){
        var ok=!!h[okKey];
        var sb=ok?'background:#dcfce7;color:#166534':'background:#fee2e2;color:#991b1b';
        return '<div style="background:#fff;border:1px solid #e6eaf2;border-radius:12px;margin-bottom:12px;overflow:hidden">'
          +'<div style="padding:10px 14px;display:flex;align-items:center;gap:10px;flex-wrap:wrap;border-bottom:1px solid #f1f5f9">'
            +'<span style="font-weight:800;color:#0f172a;font-size:12.5px">#'+(ch.length-i)+'</span>'
            +'<span style="padding:2px 9px;border-radius:999px;font-size:10.5px;font-weight:700;'+sb+'">'+(ok?'Sent ✓':'Failed ✕')+'</span>'
            +'<span style="margin-left:auto;font-size:11px;color:#64748b">'+esc(h.when||'—')+'</span>'
          +'</div>'
          +'<div style="padding:9px 14px;font-size:11.5px;color:#475569">'
            +'<div><b>By:</b> '+esc(h.by||'—')+'</div>'
            +'<div style="margin-top:4px"><b>Response:</b> <span style="color:'+(ok?'#166534':'#b91c1c')+'">'+esc(h[noteKey]||'—')+'</span></div>'
          +'</div>'
        +'</div>';
      }).join('');
    }
    histOv.style.display='block';
  });

  /* resend */
  document.addEventListener('click',function(e){
    var b=e.target.closest('.vn-resend'); if(!b||b.disabled) return;
    e.preventDefault();
    var ch=b.getAttribute('data-ch')||'both';
    b.disabled=true; var old=b.innerHTML; b.innerHTML='<i class="bx bx-loader-alt bx-spin" style="font-size:12px"></i> Sending…';
    var fd=new FormData(); fd.append('application_id',vnApp); fd.append('channel',ch);
    fetch('ajax_admin/verify_notify_resend.php',{method:'POST',body:fd,credentials:'same-origin'})
      .then(function(r){return r.json();}).then(function(j){
        if(j && j.status==='success'){
          if(typeof window.showVerifyNotify==='function') window.showVerifyNotify(j.notify);
          loadVn(vnApp);
        } else { b.disabled=false; b.innerHTML=old; alert((j&&j.message)||'Resend failed'); }
      }).catch(function(){ b.disabled=false; b.innerHTML=old; alert('Network error'); });
  });

  document.addEventListener('click',function(e){
    var b=e.target.closest('.js-api-hits'); if(!b) return;
    e.preventDefault(); e.stopPropagation();
    var pg=b.getAttribute('data-pg')||'', app=b.getAttribute('data-app')||'', name=b.getAttribute('data-name')||pg;
    vnApp=app;
    ov.style.display='block';
    sub.textContent='Merchant '+name;
    loadVn(app);
    body.innerHTML='<div style="text-align:center;color:#94a3b8;padding:40px;">Loading…</div>';
    var fd=new FormData(); fd.append('pg_merchant_id',pg); fd.append('application_id',app);
    fetch('ajax/get_api_hits.php',{method:'POST',body:fd,credentials:'same-origin'})
      .then(function(r){return r.json();})
      .then(function(j){
        if(!j||j.status!=='success'){ body.innerHTML='<div style="color:#991b1b;padding:20px;">'+esc(j&&j.message||'Failed to load')+'</div>'; return; }
        if(!j.hits||!j.hits.length){ body.innerHTML='<div style="text-align:center;color:#94a3b8;padding:40px;"><i class="bx bx-cloud" style="font-size:34px"></i><br>No API fetches yet for this merchant.</div>'; return; }
        sub.textContent='Merchant '+name+' · pulled '+j.count+' time(s)';
        body.innerHTML=j.hits.map(function(h,i){
          var ok=h.status_code && h.status_code<400;
          var sb=ok?'background:#dcfce7;color:#166534;':'background:#fee2e2;color:#991b1b;';
          return '<div style="background:#fff;border:1px solid #e6eaf2;border-radius:12px;margin-bottom:12px;overflow:hidden;">'
            +'<div style="padding:11px 14px;display:flex;align-items:center;gap:10px;flex-wrap:wrap;border-bottom:1px solid #f1f5f9;">'
              +'<span style="font-weight:800;color:#0f172a;font-size:12.5px;">#'+(i+1)+'</span>'
              +'<span style="font-size:12px;color:#334155;">'+esc(h.when)+'</span>'
              +'<span style="padding:2px 9px;border-radius:999px;font-size:10.5px;font-weight:700;'+sb+'">'+esc(h.status_code)+' '+esc(h.result)+'</span>'
              +'<span style="margin-left:auto;font-size:11px;color:#64748b;">from '+esc(h.ip)+'</span>'
            +'</div>'
            +'<div style="padding:8px 14px;font-size:11.5px;color:#475569;">'
              +'<b>Requested ID:</b> '+esc(h.req_app_id||'—')+(h.message?' &nbsp;·&nbsp; <b>Msg:</b> '+esc(h.message):'')
              +(h.ua?'<div style="font-size:10.5px;color:#94a3b8;margin-top:3px;word-break:break-word;">'+esc(h.ua)+'</div>':'')
            +'</div>'
            +'<details style="border-top:1px solid #f1f5f9;"><summary style="cursor:pointer;padding:8px 14px;font-size:11.5px;font-weight:700;color:#1d4ed8;">View response returned</summary>'
              +'<pre style="margin:0;padding:10px 14px;background:#0f172a;color:#e2e8f0;font-size:10.5px;line-height:1.5;white-space:pre-wrap;word-break:break-word;max-height:340px;overflow:auto;">'+esc(h.response||'(empty)')+'</pre>'
            +'</details>'
          +'</div>';
        }).join('');
      })
      .catch(function(){ body.innerHTML='<div style="color:#991b1b;padding:20px;">Network error.</div>'; });
  });
})();
</script>
<script>
/* Admin: allow/revoke a channel partner's sub-merchant panel */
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
        b.style.cssText = 'margin-top:5px;display:inline-flex;align-items:center;gap:4px;padding:3px 9px;border-radius:100px;font-size:9.5px;font-weight:800;letter-spacing:.4px;text-transform:uppercase;cursor:pointer;' + (on ? 'background:#dcfce7;color:#166534;border:1px solid #86efac' : 'background:#f1f5f9;color:#64748b;border:1px solid #e2e8f0');
        b.innerHTML = '<i class="bx ' + (on ? 'bx-check-shield' : 'bx-lock-alt') + '" style="font-size:11px"></i> ' + (on ? 'Sub-merchant ON' : 'Allow sub-merchant');
      } else { alert(d.message || 'Failed'); }
    })
    .catch(function () { b.disabled = false; alert('Network error'); });
});
</script>
<script>
/* Digio re-validate — regenerate KYC PDFs; inline loading + toast + live dots */
(function () {
  function toast(t, ok) {
    var el = document.createElement('div');
    el.style.cssText = 'position:fixed;top:18px;left:50%;transform:translateX(-50%) translateY(-20px);z-index:1000003;background:#fff;color:#0f172a;padding:13px 18px;border-radius:13px;font-size:13px;font-weight:700;display:flex;align-items:center;gap:9px;max-width:520px;box-shadow:0 16px 40px -12px rgba(15,23,42,.35);border:1px solid #e2e8f0;border-left:4px solid ' + (ok === false ? '#ef4444' : '#16a34a') + ';opacity:0;transition:all .3s ease;';
    el.innerHTML = '<i class="bx ' + (ok === false ? 'bx-error-circle' : 'bx-check-shield') + '" style="font-size:19px;color:' + (ok === false ? '#ef4444' : '#16a34a') + '"></i><span>' + t + '</span>';
    document.body.appendChild(el);
    requestAnimationFrame(function () { el.style.opacity = '1'; el.style.transform = 'translateX(-50%) translateY(0)'; });
    setTimeout(function () { el.style.opacity = '0'; el.style.transform = 'translateX(-50%) translateY(-20px)'; setTimeout(function () { el.remove(); }, 320); }, 4200);
  }
  document.addEventListener('click', function (e) {
    var b = e.target.closest('.js-digio-revalidate'); if (!b) return;
    e.preventDefault();
    var app = b.getAttribute('data-app-id');
    var cell = b.closest('.digio-cell');
    var ico = b.querySelector('i'), txt = b.querySelector('.label-txt');
    var oldIco = ico ? ico.className : '';
    if (ico) ico.className = 'bx bx-loader-alt bx-spin';
    if (txt) txt.textContent = '...';
    b.disabled = true;
    var fd = new FormData(); fd.append('application_id', app);
    fetch('ajax_admin/digio_revalidate.php', { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        if (ico) ico.className = oldIco || 'bx bx-refresh';
        if (txt) txt.textContent = 'Digio';
        b.disabled = false;
        if (d.status === 'success') {
          var ok = !(d.failed && d.failed.length) || (d.regenerated && d.regenerated.length);
          toast(d.message || 'Done', ok ? true : false);
          /* live dots: any regenerated doc → green */
          if (cell && d.regenerated) {
            var map = { 'S1 Aadhaar': 'a1', 'S1 PAN': 'p1', 'S2 Aadhaar': 'a2', 'S2 PAN': 'p2' };
            d.regenerated.forEach(function (s) {
              var k = map[s]; if (!k) return;
              var dot = cell.querySelector('[data-dot="' + k + '"]'); if (dot) dot.style.color = '#16a34a';
            });
          }
        } else { toast(d.message || 'Failed', false); }
      })
      .catch(function () {
        if (ico) ico.className = oldIco || 'bx bx-refresh'; if (txt) txt.textContent = 'Digio'; b.disabled = false;
        toast('Network error', false);
      });
  });
})();
</script>

<script>
/* Refetch business name — decrypt the saved GST log & pull the name (no new API call).
   Har refetch server-side audit_logs me record hota hai. */
(function () {
  function toast(t, ok) {
    var el = document.createElement('div');
    el.style.cssText = 'position:fixed;top:18px;left:50%;transform:translateX(-50%) translateY(-20px);z-index:1000003;background:#fff;color:#0f172a;padding:13px 18px;border-radius:13px;font-size:13px;font-weight:700;display:flex;align-items:center;gap:9px;max-width:520px;box-shadow:0 16px 40px -12px rgba(15,23,42,.35);border:1px solid #e2e8f0;border-left:4px solid ' + (ok === false ? '#ef4444' : '#16a34a') + ';opacity:0;transition:all .3s ease;';
    el.innerHTML = '<i class="bx ' + (ok === false ? 'bx-error-circle' : 'bx-check-shield') + '" style="font-size:19px;color:' + (ok === false ? '#ef4444' : '#16a34a') + '"></i><span>' + t + '</span>';
    document.body.appendChild(el);
    requestAnimationFrame(function () { el.style.opacity = '1'; el.style.transform = 'translateX(-50%) translateY(0)'; });
    setTimeout(function () { el.style.opacity = '0'; el.style.transform = 'translateX(-50%) translateY(-20px)'; setTimeout(function () { el.remove(); }, 320); }, 4200);
  }
  function esc(s){ return String(s == null ? '' : s).replace(/[&<>"]/g, function(c){ return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]; }); }

  /* Global: Verified → SMS + Email status toast (used by quick-status + app push). */
  window.showVerifyNotify = function (notify) {
    if (!notify) return;                       // not a verified-transition → nothing
    if (notify.enabled === false) {
      toast('Verified notifications are OFF in Settings', false);
      return;
    }
    var sms = notify.sms || {}, mail = notify.email || {};
    var line = function (icon, label, o) {
      var ok = !!o.ok;
      return '<div style="display:flex;align-items:center;gap:7px;margin:2px 0">'
           + '<i class="bx ' + icon + '" style="font-size:16px;color:#475569"></i>'
           + '<b>' + label + ':</b> '
           + '<span style="color:' + (ok ? '#16a34a' : '#ef4444') + ';font-weight:700">'
           + (ok ? 'Sent ✓' : 'Not sent') + '</span>'
           + (o.note && !ok ? '<span style="color:#94a3b8;font-weight:500"> — ' + esc(String(o.note).slice(0,80)) + '</span>' : '')
           + '</div>';
    };
    var bothOk = !!sms.ok && !!mail.ok;
    var el = document.createElement('div');
    el.style.cssText = 'position:fixed;top:18px;left:50%;transform:translateX(-50%) translateY(-20px);z-index:1000004;background:#fff;color:#0f172a;padding:14px 18px;border-radius:13px;font-size:13px;display:flex;flex-direction:column;gap:2px;max-width:560px;box-shadow:0 16px 40px -12px rgba(15,23,42,.35);border:1px solid #e2e8f0;border-left:4px solid ' + (bothOk ? '#16a34a' : '#f59e0b') + ';opacity:0;transition:all .3s ease;';
    el.innerHTML = '<div style="font-weight:800;margin-bottom:4px">Merchant notification</div>'
                 + line('bx-message-detail', 'SMS', sms)
                 + line('bx-envelope', 'Email', mail);
    document.body.appendChild(el);
    requestAnimationFrame(function () { el.style.opacity = '1'; el.style.transform = 'translateX(-50%) translateY(0)'; });
    setTimeout(function () { el.style.opacity = '0'; el.style.transform = 'translateX(-50%) translateY(-20px)'; setTimeout(function () { el.remove(); }, 320); }, 6000);
  };

  document.addEventListener('click', function (e) {
    var b = e.target.closest('.js-refetch-name'); if (!b) return;
    e.preventDefault();
    var app = b.getAttribute('data-app-id');
    var ico = b.querySelector('i'), txt = b.querySelector('.rf-txt');
    if (ico) ico.className = 'bx bx-loader-alt bx-spin';
    if (txt) txt.textContent = 'Fetching…';
    b.disabled = true;

    var fd = new FormData(); fd.append('application_id', app);
    fetch('ajax_admin/refetch_business_name.php', { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        if (d && d.ok && d.name) {
          toast('Name fetched: ' + esc(d.name), true);
          var td = b.closest('td');
          if (td) td.innerHTML = '<span class="truncate-text" title="' + esc(d.name) + '">' + esc(d.name) + '</span>';
        } else {
          if (ico) ico.className = 'bx bx-refresh';
          if (txt) txt.textContent = 'Fetch name';
          b.disabled = false;
          toast((d && d.message) ? d.message : 'Could not fetch name', false);
        }
      })
      .catch(function () {
        if (ico) ico.className = 'bx bx-refresh';
        if (txt) txt.textContent = 'Fetch name';
        b.disabled = false;
        toast('Network error', false);
      });
  });
})();
</script>
