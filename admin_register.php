<?php
session_start();

// Redirect if user is not logged in
// if (!isset($_SESSION['user']) || !is_array($_SESSION['user'])) {
//     header("Location: login.php");
//     exit();
// }

if (isset($_SESSION['merchant_info']) && !empty($_SESSION['merchant_info']['email'])) {

    // ✅ MERCHANT LOGIN
    header("Location: merchant/dashboard.php");
    exit;
}

// Redirect if user is not admin
// elseif ($_SESSION['user']['role'] !== 'admin') {
// 	echo "❌ Access Denied: Admins only.";

// 	exit();
// }

// Continue with registration logic below...
require_once './db.php';
?>
 <?php //include 'middleware.php' ?>
<?php include 'template/header.php'; ?>

<link rel="icon" href="assets/images/imoneypayfav.jpg" type="image/png" />

<style>
	.autth-img-cover-login {
		background-image: url('./assets/images/sales2.jpg');
		background-size: cover;
		background-position: right center;
		background-repeat: no-repeat;
		width: 100%;
		height: 100%;
		/* or set a fixed height like 400px if needed */
	}

	.blr {
		background-color: rgba(254, 254, 254, 0.92) !important;
		backdrop-filter: blur(20px) !important;

	}

	.blr1 {
		background-color: rgba(254, 254, 254, 0.84) !important;
		backdrop-filter: blur(20px) !important;

	}

	.login-box {
		width: 100%;
		max-width: 380px;
	}

	.login-title {
		font-size: 28px;
		font-weight: 600;
	}

	.form-control {
		height: 46px;
		border-radius: 8px;
	}

	.btn-primary {
		height: 46px;
		border-radius: 8px;
		background: linear-gradient(to right, #2b2f3a, #1c1f26);
		border: none;
	}


	@keyframes pop {
		from {
			transform: scale(0.8);
			opacity: 0;
		}

		to {
			transform: scale(1);
			opacity: 1;
		}
	}
</style>

<!--wrapper-->
<div class="wrapper autth-img-cover-login">
	<div class="section-authentication-cover">
		<div class="">
			<div class="row g-0">

				<div
					class="col-12 col-xl-7 col-xxl-7 auth-cover-left align-items-center justify-content-center d-none d-xl-flex">

					<div class="card shadow-none bg-transparent shadow-none rounded-0 mb-0 autth-img-cover-login">
						<div class="card-body d-flex p- "
							style="flex-direction: row;  justify-content: start; align-items:end;">
							<!-- <img src="assets/images/login-images/register-cover.svg" class="img-fluid auth-img-cover-login" width="550" alt="" /> -->
							<div class="blr1 p-3 rounded" style="height: auto; width:600px">
								<button class="btn blr border rounded-pill shadow"> View Your Application
									Status</button>
								<p class="mt-2">iMoney is your trusted partner for streamlined vendor payouts and HRMS
									solutions. Manage payments, compliance, and onboarding in one place.</p>
							</div>
						</div>
					</div>

				</div>

				<div class="col-12 col-xl-5 col-xxl-5 auth-cover-right align-items-center justify-content-center blr">
					<div class="card rounded-0 m-3 shadow-none bg-transparent mb-0">
						<div class="card-body p-sm-5">
							<div class="">
								<div class="mb-3 text-center">
									<img src="assets/images/imoneypaylogo.png" width="200" alt="" />
								</div>
								<div class="text-center mb-4">
									<h5 class="">iMoneyPG Admin</h5>
									<p class="mb-0">Please fill the below details to create your account</p>
								</div>
								<div class="form-body">
									<form action="auth/register_process.php" method="POST">
										<div class="col-12">
											<label for="inputUsername" class="form-label">Username</label>
											<input type="text" class="form-control" name="username" id="inputUsername"
												placeholder="Jhon" required>
										</div>

										<div class="col-12 mt-2 mb-2">
											<label for="inputEmailAddress" class="form-label">Email Address</label>
											<input type="email" class="form-control" name="email" id="inputEmailAddress"
												placeholder="example@user.com" required>
										</div>

										<div class="col-12 mt-2 mb-2">
											<label for="inputChoosePassword" class="form-label">Password</label>
											<div class="input-group" id="show_hide_password">
												<input type="password" class="form-control border-end-0" name="password"
													id="inputChoosePassword" placeholder="Enter Password" required>
												<a href="javascript:;" class="input-group-text bg-transparent"><i
														class='bx bx-hide'></i></a>
											</div>
										</div>
										<div class="col-12 mt-2 mb-2">
											<label for="inputSelectCountry" class="form-label">Select Role</label>
											<select class="form-select" name="role" aria-label="Select role" required>
												<option value="user" selected>User</option>
												<option value="admin">Admin</option>
											</select>

										</div>

										<div class="col-12 mt-3 mb-2">
											<div class="d-grid ">
												<button type="submit" class="btn btn-primary">Sign up</button>
											</div>
										</div>

										<div class="col-12">
											<div class="text-center">
												<p class="mb-0">Already have an account? <a href="admin_login.php">Sign
														in here</a></p>
											</div>
										</div>
									</form>


								</div>
								<div class="login-separater text-center mb-5"> <span>OR SIGN UP WITH EMAIL</span>
									<hr />
								</div>
							</div>
						</div>
					</div>
				</div>

				<div id="successOverlay" style="
display:none;
position:fixed;
top:0;left:0;
width:100%;height:100%;
background:rgba(173, 173, 173, 0.6);
backdrop-filter: blur(10px);
z-index:9999;
justify-content:center;
align-items:center;
">

					<div style="
background:rgba(255, 255, 255, 0.84);
backdrop-filter: blur(10px);
padding:40px;
border-radius:20px;
text-align:center;
box-shadow:0 20px 60px rgba(0,0,0,0.2);
animation:pop 0.4s ease;
">

						<h4 style="color:#28a745;">✅ Success</h4>
						<p id="successText">Registration successful</p>

					</div>
				</div>

			</div>
			<!--end row-->
		</div>
	</div>
</div>

<!-- Search Filter Script -->

<script>
	document.querySelector("form").addEventListener("submit", function (e) {
		e.preventDefault();

		let btn = this.querySelector("button");
		btn.innerText = "Creating...";
		btn.disabled = true;

		let formData = new FormData(this);

		fetch("auth/register_process.php", {
			method: "POST",
			body: formData
		})
			.then(res => res.json())
			.then(data => {

				if (data.status === "success") {
					showSuccessUI(data.message);

					setTimeout(() => {
						window.location.href = data.redirect;
					}, 2000);

				} else {
					alert(data.message);
					btn.innerText = "Sign up";
					btn.disabled = false;
				}

			})
			.catch(() => {
				alert("Server error");
				btn.innerText = "Sign up";
				btn.disabled = false;
			});
	});
</script>


<script>
	document.getElementById('searchInput').addEventListener('keyup', function () {
		const filter = this.value.toUpperCase();
		const rows = document.querySelectorAll('tbody tr');

		rows.forEach(row => {
			const text = row.textContent || row.innerText;
			row.style.display = text.toUpperCase().includes(filter) ? '' : 'none';
		});
	});
</script>


<script>
	function showSuccessUI(msg) {
		document.getElementById("successText").innerText = msg;
		document.getElementById("successOverlay").style.display = "flex";
	}
</script>

<script>
	document.addEventListener("DOMContentLoaded", function () {
		const togglePassword = document.querySelector("#show_hide_password a");
		const passwordInput = document.querySelector("#show_hide_password input");
		const icon = document.querySelector("#show_hide_password i");

		togglePassword.addEventListener("click", function (e) {
			e.preventDefault();
			if (passwordInput.type === "password") {
				passwordInput.type = "text";
				icon.classList.remove("bx-hide");
				icon.classList.add("bx-show");
			} else {
				passwordInput.type = "password";
				icon.classList.remove("bx-show");
				icon.classList.add("bx-hide");
			}
		});
	});
</script>