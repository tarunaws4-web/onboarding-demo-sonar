<style>
	/* ================= GLOBAL ================= */
	body {
		font-family: -apple-system, BlinkMacSystemFont, "SF Pro Display", sans-serif;
		background: #f5f6f8;
		color: #1d1d1f;
	}

	/* ================= SIDEBAR ================= */
	.sidebar-wrapper {
		background: #ffffff;
		border-right: 1px solid #ececec;
		box-shadow: 4px 0 20px rgba(0, 0, 0, 0.03);
	}

	.sidebar-header {
		padding: 20px 15px;
		border-bottom: 1px solid #f1f1f1;
	}

	.logo-icon {
		transition: 0.3s ease;
	}

	.logo-icon:hover {
		transform: scale(1.05);
	}

	/* Menu */
	.metismenu a {
		display: flex;
		align-items: center;
		gap: 12px;
		padding: 12px 16px;
		border-radius: 14px;
		font-size: 14px;
		font-weight: 500;
		color: #374151;
		transition: all 0.2s ease;
	}

	.metismenu a:hover {
		background: #f3f4f6;
		transform: translateX(4px);
	}

	.metismenu .mm-active>a {
		background: linear-gradient(135deg, #0071e3, #3b82f6);
		color: #fff !important;
		box-shadow: 0 6px 18px rgba(59, 130, 246, 0.25);
	}

	.parent-icon i {
		font-size: 18px;
	}

	/* Trash Highlight */
	#menu1 a {
		border-radius: 12px;
	}

	/* ================= TOP HEADER ================= */
	header {
		backdrop-filter: blur(12px);
		background: rgba(255, 255, 255, 0.85);
		border-bottom: 1px solid #ececec;
	}

	.navbar {
		padding: 10px 20px;
	}

	/* Dark mode icon hover */
	.dark-mode-icon {
		font-size: 20px;
		transition: 0.2s ease;
	}

	.dark-mode-icon:hover {
		transform: rotate(20deg);
	}

	.topbar {
		/* position: relative; */
		z-index: 2000;
	}

	/* ================= USER PROFILE ================= */
	.user-box {
		position: relative;
		z-index: 3000;
	}

	.user-box>a {
		background: #ffffff;
		padding: 6px 12px;
		border-radius: 30px;
		border: 1px solid #ececec;
		box-shadow: 0 5px 15px rgba(0, 0, 0, 0.04);
		transition: 0.2s ease;
		z-index: 1000;
	}

	.user-box>a:hover {
		background: #f9fafb;
		transform: translateY(-2px);
	}

	.user-img {
		width: 36px;
		height: 36px;
		border-radius: 50%;
		border: 2px solid #e5e7eb;
	}

	.user-name {
		font-weight: 600;
		font-size: 14px;
	}

	.designattion {
		font-size: 12px;
		color: #6b7280;
	}

	/* Dropdown */
	.user-box .dropdown-menu {
		border-radius: 18px;
		border: 1px solid #ececec;
		box-shadow: 0 15px 40px rgba(0, 0, 0, 0.08);
		padding: 8px;
		animation: dropdownFade 0.25s ease;
		z-index: 9999;
	}

	@keyframes dropdownFade {
		from {
			opacity: 0;
			transform: translateY(10px);
		}

		to {
			opacity: 1;
			transform: translateY(0);
		}
	}

	.dropdown-item {
		border-radius: 12px;
		padding: 8px 12px;
		font-size: 14px;
	}

	.dropdown-item:hover {
		background: #f3f4f6;
	}

	

	/* ================= MOBILE ================= */
	@media (max-width: 768px) {
		.sidebar-wrapper {
			box-shadow: 0 10px 40px rgba(0, 0, 0, 0.08);
		}
	}
</style>


<div class="wrapper">
	<!--sidebar wrapper -->
	<div class="sidebar-wrapper" data-simplebar="true">
		<div class="sidebar-header">
			<div>
				<img src="assets/images/imoneypaylogo.png" class="logo-icon" alt="logo icon" width="100px;">
			</div>
			<div class="toggle-icon ms-auto"><i class='bx bx-arrow-back'></i>
			</div>
		</div>
		<!--navigation-->
		<ul class="metismenu" id="menu">

			<!-- <li>
				<a href="index.php">
					<div class="parent-icon"><i class='bx bx-home-alt'></i>
					</div>
					<div class="menu-title">Dashboard</div>
				</a>

			</li> -->
			<li>
				<a href="merchants-list.php">
					<div class="parent-icon"><i class='bx bx-grid-alt'></i>
					</div>
					<div class="menu-title">Merchants List</div>
				</a>
			</li>
			<?php if (isset($_SESSION['user']) && $_SESSION['user']['role'] === 'admin'): ?>
				<!-- authentication -->
				<!-- <li>
					<a class="has-arrow" href="#">
						<div class="parent-icon"><i class="bx bx-lock"></i>
						</div>
						<div class="menu-title">Authentication</div>
					</a>
					<ul>
						<li><a disabled><i class='bx bx-radio-circle'></i>Login</a></li>

						<li>
							<a href="admin_register.php" target="_blank">
								<i class='bx bx-radio-circle'></i> Add New User
							</a>
						</li>

					</ul>
				</li> -->
				<!-- ////// -->
				<li>
					<a href="admin_register.php">
						<i class='bx bx-plus' style="font-size: 24px;"></i>
						<div class="menu-title">Add Access</div>
					</a>
				</li>
				<li>
					<a href="user.php">
						<i class='bx bx-user' style="font-size: 24px;"></i>
						<div class="menu-title">Admin List</div>
					</a>
				</li>
				<li>
					<a href="merchants_info.php">
						<i class='bx bx-group' style="font-size: 24px;"></i>
						<div class="menu-title">Merchants Info</div>
					</a>
				</li>

				<li>
					<a href="audit/view_audit.php" target="_blank">
						<i class='bx bx-time' style="font-size: 24px;"></i>
						<div class="menu-title">View Changelogs</div>
					</a>
				</li>


			<?php endif; ?>
			<li>
				<a href="https://www.imoneypay.in/contact-us">
					<div class="parent-icon"><i class="bx bx-support"></i>
					</div>
					<div class="menu-title">Support</div>
				</a>
			</li>
		</ul>
		<hr class="mt-2">
		<?php if (isset($_SESSION['user']) && $_SESSION['user']['role'] === 'admin'): ?>
			<ul class="metismenu" id="menu1" style="margin-top: -15px !important;">
				<li>
					<a href="trash.php" style="color:#ff4e4e;">
						<div class="parent-icon"><i class="bx bx-trash"></i>
						</div>
						<div class="menu-title">Trash</div>
					</a>
				</li>
			</ul>
		<?php endif; ?>
		<!--end navigation-->
	</div>
	<!--end sidebar wrapper -->


	<!-- top header  -->

	<!--start header -->
	<header>
		<div class="topbar d-flex align-items-center">
			<nav class="navbar navbar-expand gap-3">
				<div class="mobile-toggle-menu"><i class='bx bx-menu'></i>
				</div>


				<div class="top-menu ms-auto">
					<ul class="navbar-nav align-items-center gap-1">
						<li class="nav-item mobile-search-icon d-flex d-lg-none" data-bs-toggle="modal"
							data-bs-target="#SearchModal">
							<a class="nav-link" href="avascript:;"><i class='bx bx-search'></i>
							</a>
						</li>

						<li class="nav-item dark-mode d-none d-sm-flex">
							<a class="nav-link dark-mode-icon" href="javascript:;"><i class='bx bx-moon'></i>
							</a>
						</li>

						<li class="nav-item dropdown dropdown-app">
							<div class="dropdown-menu dropdown-menu-end p-0">
								<div class="app-container p-2 my-2"></div>
							</div>
						</li>

						<li class="nav-item dropdown dropdown-large">

							<div class="dropdown-menu dropdown-menu-end">

								<div class="header-notifications-list"></div>

							</div>
						</li>
						<li class="nav-item dropdown dropdown-large">

							<div class="dropdown-menu dropdown-menu-end">

								<div class="header-message-list">

								</div>

							</div>
						</li>
					</ul>
				</div>
				<div class="user-box dropdown px-3" style="z-index:1000">
					<a class="d-flex align-items-center nav-link dropdown-toggle gap-3 dropdown-toggle-nocaret" href="#"
						role="button" data-bs-toggle="dropdown" aria-expanded="false">
						<img src="assets/images/user.webp" class="user-img" alt="user avatar">
						<div class="user-info">
							<p class="user-name mb-0">
								<?php echo isset($_SESSION['user']['username']) ? htmlspecialchars($_SESSION['user']['username']) : 'Guest'; ?>
							</p>
							<p class="designattion mb-0">
								<?php echo isset($_SESSION['user']['role']) ? ucfirst(htmlspecialchars($_SESSION['user']['role'])) : 'Unknown Role'; ?>
							</p>
						</div>

					</a>
					<ul class="dropdown-menu dropdown-menu-end" style="z-index:1000 !important">
						<li><a class="dropdown-item d-flex align-items-center" href="index.php"><i
									class="bx bx-home-circle fs-5"></i><span>Onboarding Page</span></a>
						</li>

						<li>
							<div class="dropdown-divider mb-0"></div>
						</li>
						<li><a class="dropdown-item d-flex align-items-center" href="logout.php"><i
									class="bx bx-log-out-circle"></i><span>Logout</span></a>
						</li>
					</ul>
				</div>
			</nav>
		</div>
	</header>
	<!--end header -->

	<!--end  top header  -->