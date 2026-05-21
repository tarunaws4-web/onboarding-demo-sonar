<?php



include 'db.php';

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

session_start();


include __DIR__ . '/auth/kms/kms_config.php';



if (isset($_SESSION['merchant_info']) && !empty($_SESSION['merchant_info']['email'])) {
	// ✅ MERCHANT LOGIN
	header("Location: merchants/dashboard.php");
	exit;
}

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
		'merchant_flag'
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
		gap: 6px;
		align-items: center;
		justify-content: flex-start;
		flex-wrap: wrap;
		max-width: 360px;
	}
	.act-btn {
		display: inline-flex;
		align-items: center;
		justify-content: center;
		gap: 5px;
		padding: 5px 9px 5px 7px;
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
				<div class="ms-auto">
					<div class="btn-group">
						<button type="button" class="btn btn-primary"><a href="#" style="color:white"
								target="">Add New Merchant</a></button>


					</div>
				</div>
			</div>
			<!-- End Breadcrumb -->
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
			$total_result = mysqli_query($mysqli, "SELECT COUNT(*) AS total FROM business_applications WHERE merchant_trash = '$merchant_id'");
			if (!$total_result) {
				die("Count Query Failed: " . mysqli_error($mysqli));
			}
			$total_row = mysqli_fetch_assoc($total_result);
			$total_records = $total_row['total'];
			$total_pages = ceil($total_records / $limit);

			// Paginated data with same condition
			$sql = "SELECT * FROM business_applications WHERE merchant_trash = '$merchant_id' ORDER BY id DESC LIMIT $limit OFFSET $offset";
			$result = mysqli_query($mysqli, $sql);
			if (!$result) {
				die("Data Query Failed: " . mysqli_error($mysqli));
			}
			?>
			<div class="card blr merchant-card">
				<div class="card-body">

					<!-- Search Bar -->
					<div class="d-lg-flex align-items-center mb-4 gap-3">
						<div class="position-relative">
							<input type="text" class="form-control ps-5 radius-30" placeholder="Search Merchant"
								id="searchInput">
							<span class="position-absolute top-50 product-show translate-middle-y">
								<i class="bx bx-search"></i>
							</span>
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
									<th>Flag</th>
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
										$flagBadge = '<span class="flag-pill flag-empty">—</span>';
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
											<span class="truncate-text" title="<?= $fullname ?>">
												<?= $fullname ?>
											</span>
										</td>

										<td>
											<span class="<?= $badgeClass ?> status-badge">
												<?= $status ?>
											</span>
										</td>

										<td><?= $flagBadge ?></td>

										<td><small class="text-muted"><?= $created_at ?></small></td>

										<!-- COMBINED ACTIONS — all buttons icon-only with tooltips -->
										<td>
											<div class="action-group">

												<a href="merchants/merchant_application.php?id=<?= $id ?>&gstin=<?= $gstin ?>&pan=<?= $pan ?>"
													target="_blank" class="act-btn act-blue" title="View PDF">
													<i class="bx bxs-file-pdf"></i>
												</a>

												<a href="ajax/view_gst_returns.php?gstin=<?= $gstin ?>&application_id=<?= $id ?>"
													target="_blank" class="act-btn act-indigo" title="GST Returns">
													<i class="bx bxs-report"></i>
												</a>

												<a href="ajax_admin/pgonboard.php?id=<?= $id ?>"
													target="_blank" class="act-btn act-green" title="Push to PG">
													<i class="bx bx-upload"></i>
												</a>

												<?php if ($isAdmin) { ?>
													<a href="update_application.php?id=<?= $id ?>"
														target="_blank" class="act-btn act-amber" title="Edit">
														<i class="bx bxs-edit"></i>
													</a>

													<a href="archive.php?id=<?= $id ?>" class="act-btn act-red" title="Delete"
														onclick="return confirm('⚠️ Are you sure you want to delete this application? This action cannot be undone.')">
														<i class="bx bxs-trash"></i>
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

	<!-- Search Filter Script -->
	<script>
		document.getElementById('searchInput').addEventListener('keyup', function() {
			const filter = this.value.toUpperCase();
			const rows = document.querySelectorAll('tbody tr');

			rows.forEach(row => {
				const text = row.textContent || row.innerText;
				row.style.display = text.toUpperCase().includes(filter) ? '' : 'none';
			});
		});
	</script>

	// <?php include 'template/footer-copyright.php'; ?>

</div>