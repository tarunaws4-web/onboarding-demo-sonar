<?php include 'header.php'; ?>
<?php
session_start();

if (isset($_SESSION['merchant_info']) && isset($_SESSION['merchant_info']['username'])) {
	header("Location: dashboard.php");
	exit();
}

// CLEAN SESSION
unset($_SESSION['otp']);
unset($_SESSION['phone_otp']);
unset($_SESSION['otp_data']);
unset($_SESSION['forgot_otp_data']);
unset($_SESSION['forgot_verified']);
?>

<link rel="icon" href="../assets/images/imoneypayfav.jpg" type="image/png" />

<style>
	body {
		background: #f6f8fc;
	}

	.login-container {
		min-height: 100vh;
		display: flex;
		align-items: center;
		justify-content: center;
	}

	.login-card {
		width: 100%;
		max-width: 420px;
		background: #fff;
		border-radius: 16px;
		padding: 35px;
		box-shadow: 0 10px 40px rgba(0,0,0,0.08);
	}

	.logo {
		height: 30px;
	}

	.login-title {
		font-size: 26px;
		font-weight: 600;
		margin-top: 15px;
	}

	.login-sub {
		font-size: 14px;
		color: #6c757d;
		margin-bottom: 20px;
	}

	.form-control {
		height: 48px;
		border-radius: 10px;
		font-size: 14px;
	}

	.btn-primary {
		height: 48px;
		border-radius: 10px;
		font-weight: 500;
		font-size: 15px;
	}

	#loginError {
		font-size: 13px;
		margin-top: 10px;
	}

	.right-panel {
		background: linear-gradient(135deg, #0d6efd, #3b82f6);
		color: white;
		padding: 60px;
		display: flex;
		flex-direction: column;
		justify-content: center;
	}

	.right-title {
		font-size: 34px;
		font-weight: 600;
	}

	.right-sub {
		margin-top: 20px;
		font-size: 14px;
		opacity: 0.9;
	}

	@media(max-width: 992px){
		.right-panel {
			display: none;
		}
	}
</style>

<div class="container-fluid">
	<div class="row login-container">

		<!-- LEFT SIDE (LOGIN) -->
		<div class="col-lg-5 d-flex justify-content-center">
			<div class="login-card">

				<img src="../assets/images/imoneypaylogo.png" class="logo" />

				<div class="login-title">
					Welcome back 👋
				</div>

				<div class="login-sub">
					Login to continue to your dashboard
				</div>

				<form id="loginForm">

					<div class="mb-3">
						<input type="text"
							class="form-control"
							name="emailorphone"
							id="inputEmailAddress"
							placeholder="Email or Phone"
							required>
					</div>

					<div class="mb-2">
						<div class="input-group" id="show_hide_password">
							<input type="password"
								class="form-control border-end-0"
								name="password"
								id="inputChoosePassword"
								placeholder="Enter Password"
								required>
							<a href="#" class="input-group-text bg-transparent">
								<i class="bx bx-hide"></i>
							</a>
						</div>
					</div>

					<div id="loginError" class="text-danger"></div>

					<div class="text-end mb-3">
						<a href="forgot_password.php" style="font-size:13px;">Forgot Password?</a>
					</div>

					<div class="d-grid">
						<button type="button" id="loginBtn" class="btn btn-primary">
							Sign in
						</button>
					</div>

					<div class="text-center mt-4">
						<p style="font-size:14px;">
							Don't have an account?
							<a href="merchant_register.php">Sign up</a>
						</p>
					</div>

				</form>

			</div>
		</div>

		<!-- RIGHT SIDE (BANNER) -->
		<div class="col-lg-7 right-panel">
			<div>
				<img src="../assets/images/imoneypaylogo.png" style="height:28px;">
				
				<div class="right-title mt-4">
					Simplifying Payments for Modern Businesses
				</div>

				<div class="right-sub">
					✔ 100+ Payment Methods <br>
					✔ Easy Integration <br>
					✔ Powerful Dashboard
				</div>
			</div>
		</div>

	</div>
</div>

<!-- 🔥 YOUR ORIGINAL JS (UNCHANGED) -->
<script>
document.addEventListener("DOMContentLoaded", function () {

	const btn = document.getElementById("loginBtn");

	btn.addEventListener("click", function (e) {

		e.preventDefault();

		let email = document.getElementById("inputEmailAddress").value;
		let password = document.getElementById("inputChoosePassword").value;
		let errorDiv = document.getElementById("loginError");

		errorDiv.innerText = "";

		if (!email || !password) {
			errorDiv.innerText = "Please enter email/phone and password";
			return;
		}

		fetch("loginprocess.php", {
			method: "POST",
			headers: {
				"Content-Type": "application/x-www-form-urlencoded"
			},
			body: "emailorphone=" + encodeURIComponent(email) + "&password=" + encodeURIComponent(password)
		})
		.then(res => res.json())
		.then(res => {
			if (res.status === "success") {
				window.location.href = res.redirect;
			} else {
				errorDiv.innerText = res.message;
			}
		})
		.catch(err => {
			errorDiv.innerText = "Something went wrong!";
		});

	});

});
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
			icon.classList.replace("bx-hide", "bx-show");
		} else {
			passwordInput.type = "password";
			icon.classList.replace("bx-show", "bx-hide");
		}
	});
});
</script>