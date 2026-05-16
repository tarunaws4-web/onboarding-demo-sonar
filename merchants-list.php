<?php

include 'db.php';

session_start();


include __DIR__ . '/auth/kms/kms_config.php';

// error_reporting(E_ALL);
// ini_set('display_errors', 1);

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
		'coment'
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
						<table class="table mb-0 blr">
							<thead class="table-light blr merchant-head">
								<tr>
									<th>Application ID</th>
									<th>Business Name</th>
									<th>Signatory Name</th>
									<th>Status</th>
									<th>Date</th>
									<th>View Details</th>
									<th>Gst Return</th>
									<th>PG Onboard</th>
									<th>Actions</th>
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
									$created_at = date('F d, Y', strtotime($row['created_at']));

									// 🔥 STATUS BADGE LOGIC (FIXED)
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
								?>

									<tr>
										<td>#<?= $id ?></td>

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

										<td><?= $created_at ?></td>

										<td>
											<a href="merchants/merchant_application.php?id=<?= $id ?>&gstin=<?= $gstin ?>&pan=<?= $pan ?>"
												target="_blank" class="btn btn-primary btn-sm radius-30 px-4">
												View PDF
											</a>
										</td>
										<td>
											<a href="ajax/view_gst_returns.php?gstin=<?= $gstin ?>&application_id=<?= $id ?>"
												target="_blank" class="btn btn-primary btn-sm radius-30 px-4">
												Gst Returns
											</a>
										</td>
										<td>
											<a href="ajax_admin/pgonboard.php?id=<?= $id ?>"
												target="_blank" class="btn btn-success shadow btn-sm radius-30 px-4">
												Push to PG
											</a>
										</td>

										<?php if (isset($_SESSION['user']) && $_SESSION['user']['role'] === 'admin') { ?>
											<td>
												<div class="d-flex order-actions">
													<a href="update_application.php?id=<?= $id ?>"
														target="_blank">
														<i class='bx bxs-edit'></i> edit
													</a>

													<a href="archive.php?id=<?= $id ?>" class="ms-3"
														style="background-color: #ffb2b2d1; border: 1px solid #ff6767; color: #e20505;"
														onclick="return confirm('⚠️ Are you sure you want to delete this application? This action cannot be undone.')">
														<i class='bx bxs-trash'></i>
													</a>
												</div>
											</td>
										<?php } else { ?>
											<td>-</td>
										<?php } ?>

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