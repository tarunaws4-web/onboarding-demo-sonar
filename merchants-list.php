<?php



include 'db.php';

// ini_set('display_errors', 1);
// ini_set('display_startup_errors', 1);
// error_reporting(E_ALL);

session_start();




include __DIR__ . '/auth/kms/kms_config.php';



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
/* No redirect target → inline 403 deny page if the user lacks the perm.
   (Redirecting to admin_login.php here could cause a loop for a logged-in
    user who happens to have no useful permissions.) */
require_perm('view_merchants');
$canEditMerchant   = has_perm('act_edit_merchant');
$canPushMerchant   = has_perm('act_push_merchant');
$canDeleteMerchant = has_perm('act_delete_merchant') && $deleteButtonsEnabled;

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
		border-spacing: 0 8px;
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
	.merchant-compact-table td { padding: 8px; vertical-align: middle; }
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
		gap: 14px;
		margin-bottom: 22px;
	}
	.stat-card {
		background: #fff;
		border: 1px solid #eef2f7;
		border-radius: 16px;
		padding: 18px 20px;
		display: flex;
		align-items: center;
		gap: 14px;
		transition: 0.25s ease;
		box-shadow: 0 2px 10px rgba(11,18,32,0.03);
	}
	.stat-card:hover {
		transform: translateY(-3px);
		box-shadow: 0 12px 30px rgba(11,18,32,0.08);
	}
	.stat-ic {
		width: 48px;
		height: 48px;
		border-radius: 14px;
		display: grid;
		place-items: center;
		font-size: 26px;
		flex-shrink: 0;
	}
	.stat-card.stat-blue  .stat-ic { background: #eff6ff; color: #2563eb; }
	.stat-card.stat-green .stat-ic { background: #f0fdf4; color: #16a34a; }
	.stat-card.stat-amber .stat-ic { background: #fffbeb; color: #d97706; }
	.stat-card.stat-red   .stat-ic { background: #fef2f2; color: #dc2626; }

	.stat-body { min-width: 0; }
	.stat-label {
		font-size: 11px;
		font-weight: 700;
		text-transform: uppercase;
		letter-spacing: 0.8px;
		color: #94a3b8;
	}
	.stat-value {
		font-size: 24px;
		font-weight: 800;
		color: #0e1726;
		line-height: 1.1;
		margin-top: 3px;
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
		display: inline-block;
		padding: 1px 7px;
		border-radius: 100px;
		background: rgba(0,0,0,0.07);
		font-size: 10.5px;
		font-weight: 700;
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
			<!-- Breadcrumb -->
			<div class="page-breadcrumb d-none d-sm-flex align-items-center mb-3">
				<div class="breadcrumb-title pe-3">Merchants List</div>
				<div class="ps-3">
					<nav aria-label="breadcrumb">
						<ol class="breadcrumb mb-0 p-0">
							<li class="breadcrumb-item"><i class="bx bx-home-alt"></i></li>
							<li class="breadcrumb-item active" aria-current="page">Home</li>
						</ol>
					</nav>
				</div>
				<div class="ms-auto d-flex align-items-center gap-2">
					<?php if (isset($_SESSION['user']) && ($_SESSION['user']['role'] ?? '') === 'admin'): ?>
					<button type="button" id="exportExcelBtn" class="btn-export-excel" title="Export all merchants data to Excel">
						<i class='bx bxs-file-export'></i>
						<span>Export to Excel</span>
					</button>
					<?php endif; ?>
					<div class="btn-group">
						<button type="button" class="btn btn-primary"><a href="#" style="color:white"
								target="">Add New Merchant</a></button>
					</div>
				</div>
			</div>
			<!-- End Breadcrumb -->

			<?php
			// 📊 STAT COUNTS for cards
			$statsRes = mysqli_query($mysqli, "
				SELECT status, COUNT(*) AS c
				FROM business_applications
				WHERE merchant_trash='n'
				  AND (rejected_application IS NULL OR rejected_application = 'no')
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
					if ($s === 'approved')                   $stat_approved += $cnt;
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
			$total_result = mysqli_query($mysqli, "SELECT COUNT(*) AS total FROM business_applications WHERE merchant_trash = '$merchant_id' AND (rejected_application IS NULL OR rejected_application = 'no')");
			if (!$total_result) {
				die("Count Query Failed: " . mysqli_error($mysqli));
			}
			$total_row = mysqli_fetch_assoc($total_result);
			$total_records = $total_row['total'];
			$total_pages = ceil($total_records / $limit);

			// Paginated data with same condition (LEFT JOIN merchant_info for username fallback)
			$sql = "SELECT ba.*, mi.username AS merchant_username
			          FROM business_applications ba
			          LEFT JOIN merchant_info mi ON mi.application_id = ba.id
			         WHERE ba.merchant_trash = '$merchant_id'
			           AND (ba.rejected_application IS NULL OR ba.rejected_application = 'no')
			      ORDER BY ba.id DESC
			         LIMIT $limit OFFSET $offset";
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
									<th>PG Create</th>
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
									$coment = $row['coment'];
									$created_at = date('d M Y', strtotime($row['created_at']));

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
									} elseif ($flagRaw === 'flagged') {
										$flagBadge = '<span class="flag-pill flag-flagged" title="Flagged — needs review">⚠ Flagged</span>';
									} else {
										$flagBadge = '<span class="flag-pill flag-empty">Not Set</span>';
									}

									$isAdmin = isset($_SESSION['user']) && $_SESSION['user']['role'] === 'admin';
								?>

									<tr>
										<td><b>#<?= $id ?></b></td>

										<td>
											<span class="truncate-text" title="<?= $businessname ?>">
												<?= $businessname ?>
											</span>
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
											<span class="<?= $badgeClass ?> status-badge">
												<?= $status ?>
											</span>
										</td>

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
												<button type="button"
														class="appg-push js-appg-push"
														title="Push application payload to PG"
														data-app-id="<?= htmlspecialchars($id, ENT_QUOTES) ?>"
														data-business="<?= htmlspecialchars($businessname, ENT_QUOTES) ?>">
													<i class='bx bx-upload'></i> Push to PG
												</button>
											</div>
										</td>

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
												</div>
												<?php if ($monPgAt): ?>
													<span class="appg-sub"><?= date('d M, h:i A', strtotime($monPgAt)) ?></span>
												<?php endif; ?>
												<button type="button"
														class="appg-push js-monpg-push"
														title="Push merchant tech payload to PG <?= $pgMerchantId !== '' ? '· PG ID: '.htmlspecialchars($pgMerchantId, ENT_QUOTES) : '' ?>"
															data-pg-merchant-id="<?= htmlspecialchars($pgMerchantId, ENT_QUOTES) ?>"
														data-app-id="<?= htmlspecialchars($id, ENT_QUOTES) ?>"
														data-business="<?= htmlspecialchars($businessname, ENT_QUOTES) ?>">
													<i class='bx bx-upload'></i> <?= $pgMerchantId !== '' ? 'Re-push' : 'Push to PG' ?>
												</button>
												<?php if ($pgMerchantId !== ''): ?>
													<span style="display:inline-flex;align-items:center;gap:4px;margin-top:6px;background:#eff6ff;color:#1d4ed8;border:1px solid #bfdbfe;padding:3px 9px;border-radius:6px;font-family:'JetBrains Mono',monospace;font-size:10.5px;font-weight:700"
														title="Merchant ID assigned by PG side">
														<i class="bx bx-id-card" style="font-size:13px"></i>
														<?= htmlspecialchars($pgMerchantId) ?>
													</span>
												<?php endif; ?>
											</div>
										</td>

										<td><?= $flagBadge ?></td>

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
												<div class="pep-row"><span class="pep-lbl">S1</span><?= _pepPill($pep1) ?></div>
												<div class="pep-row"><span class="pep-lbl">S2</span><?= _pepPill($pep2) ?></div>
											</div>
										</td>

										<td><small class="text-muted"><?= $created_at ?></small></td>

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

												<a href="ajax_admin/pgonboard.php?id=<?= $id ?>"
													target="_blank" class="act-btn act-green" title="Push to PG" style="<?= $canPushMerchant ? '' : 'display:none' ?>">
													<i class="bx bx-upload"></i>
													<span class="label-txt">Push</span>
												</a>

												<a href="audit/view_audit.php?id=<?= $id ?>"
													target="_blank" class="act-btn act-cyan" title="View Change Logs" style="<?= has_perm('view_audit') ? '' : 'display:none' ?>">
													<i class="bx bx-history"></i>
													<span class="label-txt">Logs</span>
												</a>

												<?php if ($canEditMerchant || $canDeleteMerchant) { ?>
													<a href="update_application.php?id=<?= $id ?>"
														target="_blank" class="act-btn act-amber" title="Edit" data-perm="act_edit_merchant" style="<?= $canEditMerchant ? '' : 'display:none' ?>">
															<i class="bx bxs-edit"></i>
															<span class="label-txt">Edit</span>
														</a>

														<button type="button" class="act-btn act-purple js-qs-open"
																title="Quick Status Update"
																data-app-id="<?= htmlspecialchars($id, ENT_QUOTES) ?>"
																data-biz="<?= htmlspecialchars($businessname, ENT_QUOTES) ?>"
																data-status="<?= htmlspecialchars((string)($row['status'] ?? ''), ENT_QUOTES) ?>"
																data-kyc="<?= htmlspecialchars((string)($row['kycverification'] ?? ''), ENT_QUOTES) ?>"
																data-docs="<?= htmlspecialchars((string)($row['documentsverification'] ?? ''), ENT_QUOTES) ?>"
																data-bank="<?= htmlspecialchars((string)($row['bankverification'] ?? ''), ENT_QUOTES) ?>"
																data-coment="<?= htmlspecialchars((string)($row['coment'] ?? ''), ENT_QUOTES) ?>"
																data-kyccomment="<?= htmlspecialchars((string)($row['kyccomment'] ?? ''), ENT_QUOTES) ?>"
																data-docscomment="<?= htmlspecialchars((string)($row['documentscomment'] ?? ''), ENT_QUOTES) ?>"
																data-bankcomment="<?= htmlspecialchars((string)($row['bankcomment'] ?? ''), ENT_QUOTES) ?>"
																style="<?= $canEditMerchant ? '' : 'display:none' ?>; background:transparent">
															<i class="bx bx-list-check"></i>
															<span class="label-txt">Status</span>
														</button>

														<a href="javascript:;" class="act-btn act-amber" title="placeholder" data-perm="act_edit_merchant" style="display:none">
														<i class="bx bxs-edit"></i>
														<span class="label-txt">Edit</span>
													</a>

													<a href="archive.php?id=<?= $id ?>" class="act-btn act-red" title="Delete" data-perm="act_delete_merchant" style="<?= $canDeleteMerchant ? '' : 'display:none' ?>"
														onclick="return confirm('⚠️ Are you sure you want to delete this application? This action cannot be undone.')">
														<i class="bx bxs-trash"></i>
														<span class="label-txt">Del</span>
													</a>
												<?php } ?>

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
									<a class="page-link" href="?page=<?php echo max(1, $page - 1); ?>">Previous</a>
								</li>

								<!-- Page Numbers -->
								<?php for ($i = 1; $i <= $total_pages; $i++): ?>
									<li class="page-item <?php echo ($i == $page) ? 'active' : ''; ?>">
										<a class="page-link" href="?page=<?php echo $i; ?>"><?php echo $i; ?></a>
									</li>
								<?php endfor; ?>

								<!-- Next Button -->
								<li class="page-item <?php echo ($page >= $total_pages) ? 'disabled' : ''; ?>">
									<a class="page-link"
										href="?page=<?php echo min($total_pages, $page + 1); ?>">Next</a>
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
					const matchFilter = activeFilter === 'all' || statusText === activeFilter;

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
				<h3 class="appg-mtitle" id="appgViewTitle">Saved PG Response</h3>
				<p class="appg-msub" id="appgViewSub">This is the response stored in the database.</p>
			</div>
			<div class="appg-mbody">
				<div class="appg-msgbox">
					<div class="appg-msgbox-lbl">Response Message</div>
					<div class="appg-msgbox-text" id="appgViewMsg">—</div>
				</div>
				<div class="appg-meta" id="appgViewMeta"></div>
			</div>
			<div class="appg-mfoot">
				<button type="button" class="appg-mbtn appg-mbtn-copy" id="appgViewCopy">
					<i class='bx bx-copy'></i> Copy
				</button>
				<button type="button" class="appg-mbtn appg-mbtn-close" id="appgViewDone">Close</button>
			</div>
		</div>
	</div>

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
						<label>Application Status</label>
						<select name="status" id="qsStatus" class="qs-input">
							<option value="">-- no change --</option>
							<option>Not Completed</option><option>In Review</option><option>Verified</option>
							<option>Cancelled</option><option>Pending</option><option>Documents not completed</option>
							<option>Approved</option><option>Rejected</option>
						</select>
						<input type="text" name="coment" id="qsComent" class="qs-input qs-cmt" placeholder="Comment (optional)">
					</div>

					<div class="qs-pair">
						<label>KYC Status</label>
						<select name="kycverification" id="qsKyc" class="qs-input">
							<option value="">-- no change --</option>
							<option>Not Completed</option><option>In Review</option><option>Verified</option>
							<option>Cancelled</option><option>Pending</option><option>Documents not completed</option>
						</select>
						<input type="text" name="kyccomment" id="qsKycCmt" class="qs-input qs-cmt" placeholder="KYC comment (optional)">
					</div>

					<div class="qs-pair">
						<label>Documents Status</label>
						<select name="documentsverification" id="qsDocs" class="qs-input">
							<option value="">-- no change --</option>
							<option>Not Completed</option><option>In Review</option><option>Verified</option>
							<option>Cancelled</option><option>Pending</option><option>Documents not completed</option>
						</select>
						<input type="text" name="documentscomment" id="qsDocsCmt" class="qs-input qs-cmt" placeholder="Documents comment (optional)">
					</div>

					<div class="qs-pair">
						<label>Bank Status</label>
						<select name="bankverification" id="qsBank" class="qs-input">
							<option value="">-- no change --</option>
							<option>Not Completed</option><option>In Review</option><option>Verified</option>
							<option>Cancelled</option><option>Pending</option><option>Documents not completed</option>
						</select>
						<input type="text" name="bankcomment" id="qsBankCmt" class="qs-input qs-cmt" placeholder="Bank comment (optional)">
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
	.qs-overlay { position:fixed; inset:0; background:rgba(11,18,32,0.55); backdrop-filter:blur(6px); display:none; align-items:center; justify-content:center; z-index:9999; padding:20px; }
	.qs-overlay.show { display:flex; }
	.qs-modal { background:#fff; border-radius:18px; width:100%; max-width:680px; max-height:92vh; overflow-y:auto; box-shadow:0 30px 80px rgba(0,0,0,0.25); animation:qsPop 0.25s ease; }
	@keyframes qsPop { from { transform:scale(0.92); opacity:0 } to { transform:scale(1); opacity:1 } }
	.qs-head { padding:22px 24px 14px; border-bottom:1px solid #e6eaf2; position:relative; }
	.qs-close { position:absolute; top:14px; right:14px; width:32px; height:32px; border-radius:8px; background:#f1f5f9; color:#475569; border:none; cursor:pointer; font-size:18px; display:grid; place-items:center; }
	.qs-close:hover { background:#e2e8f0; color:#0e1726; }
	.qs-icon { width:44px; height:44px; border-radius:12px; background:linear-gradient(135deg,#a855f7,#6d28d9); color:#fff; display:grid; place-items:center; font-size:22px; margin-bottom:10px; box-shadow:0 6px 16px rgba(168,85,247,0.30); }
	.qs-title { margin:0 0 4px; font-size:20px; font-weight:800; color:#0e1726; letter-spacing:-0.3px; font-family:'Inter',sans-serif; }
	.qs-sub   { margin:0; font-size:13px; color:#64748b; font-family:'Inter',sans-serif; }
	.qs-body  { padding:18px 24px 22px; font-family:'Inter',sans-serif; }
	.qs-grid  { display:grid; grid-template-columns:1fr 1fr; gap:14px 18px; }
	@media (max-width: 640px) { .qs-grid { grid-template-columns:1fr; } }
	.qs-pair { display:flex; flex-direction:column; gap:6px; background:#f8fafc; border:1px solid #e6eaf2; border-radius:12px; padding:12px 14px; }
	.qs-pair label { font-size:11px; font-weight:800; letter-spacing:0.6px; text-transform:uppercase; color:#64748b; }
	.qs-input { width:100%; height:38px; padding:0 12px; border:1px solid #e6eaf2; border-radius:8px; font-size:13px; background:#fff; color:#0e1726; font-family:inherit; transition:0.18s; }
	.qs-input:focus { outline:none; border-color:#a855f7; box-shadow:0 0 0 4px rgba(168,85,247,0.12); }
	.qs-input.qs-cmt { font-size:12.5px; }
	select.qs-input { appearance:none; background-image:url("data:image/svg+xml;utf8,<svg xmlns='http://www.w3.org/2000/svg' fill='%2364748b' width='14' height='14' viewBox='0 0 24 24'><path d='M7 10l5 5 5-5z'/></svg>"); background-repeat:no-repeat; background-position:right 10px center; padding-right:30px; }
	.qs-reonboard { margin-top:16px; background:#fef2f2; border:1px solid #fecaca; border-radius:12px; padding:14px 16px; }
	.qs-reonboard-head { display:flex; align-items:center; gap:12px; }
	.qs-reonboard-ic { width:36px; height:36px; border-radius:10px; background:#fecaca; color:#b91c1c; display:grid; place-items:center; font-size:18px; flex-shrink:0; }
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
	.qs-alert.ok  { background:#f0fdf4; color:#15803d; border:1px solid #bbf7d0; }
	.qs-alert.err { background:#fef2f2; color:#b91c1c; border:1px solid #fecaca; }
	.qs-foot { display:flex; gap:10px; justify-content:flex-end; margin-top:18px; padding-top:14px; border-top:1px dashed #e6eaf2; }
	.qs-btn { height:42px; padding:0 18px; border-radius:10px; font-weight:600; font-size:13.5px; border:1px solid transparent; cursor:pointer; display:inline-flex; align-items:center; gap:6px; transition:0.18s; }
	.qs-btn-cancel { background:#f1f5f9; color:#475569; border-color:#e2e8f0; }
	.qs-btn-cancel:hover { background:#e2e8f0; }
	.qs-btn-save { background:linear-gradient(135deg,#a855f7,#6d28d9); color:#fff; box-shadow:0 6px 16px rgba(168,85,247,0.30); }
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
		const subEl     = document.getElementById('qsSub');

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

		document.querySelectorAll('.js-qs-open').forEach(btn => {
			btn.addEventListener('click', () => {
				appIdEl.value   = btn.dataset.appId    || '';
				statusEl.value  = btn.dataset.status   || '';
				kycEl.value     = btn.dataset.kyc      || '';
				docsEl.value    = btn.dataset.docs     || '';
				bankEl.value    = btn.dataset.bank     || '';
				comentEl.value  = btn.dataset.coment      || '';
				kycCmtEl.value  = btn.dataset.kyccomment  || '';
				docsCmtEl.value = btn.dataset.docscomment || '';
				bankCmtEl.value = btn.dataset.bankcomment || '';
				if (reonboardEl) reonboardEl.checked = false;     /* reset on every open */
				subEl.textContent = 'Application #' + (btn.dataset.appId || '') + ' · ' + (btn.dataset.biz || '');
				hideAlert();
				openModal();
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
					setTimeout(() => { window.location.reload(); }, 700);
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

		function openViewPopup(btn, kindLabel) {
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

			vOpen();
		}

		document.querySelectorAll('.js-appg-eye').forEach(btn => {
			btn.addEventListener('click', (e) => {
				e.stopPropagation();
				openViewPopup(btn, 'Application Push');
			});
		});

		document.querySelectorAll('.js-monpg-eye').forEach(btn => {
			btn.addEventListener('click', (e) => {
				e.stopPropagation();
				openViewPopup(btn, 'Merchant on PG');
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

</div>