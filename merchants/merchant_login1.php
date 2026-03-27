<?php include 'header.php'; ?>
<?php
session_start();
if (isset($_SESSION['merchant_info']) || isset($_SESSION['merchant_info']['username'])) {
	header("Location: dashboard.php");
	exit();
}

unset($_SESSION['otp']);
unset($_SESSION['phone_otp']);
unset($_SESSION['otp_data']);
unset($_SESSION['forgot_otp_data']);
unset($_SESSION['forgot_verified']);
?>

<link rel="icon" href="../assets/images/imoneypayfav.jpg" type="image/png" />

<style>
body {
	margin: 0;
	background: #f3f4f6;
	font-family: -apple-system, BlinkMacSystemFont, sans-serif;
}

/* FULL SCREEN LAYOUT */
.main-wrapper {
	display: flex;
	height: 100vh;
	width: 100%;
}

/* LEFT LOGIN */
.left-panel {
	width: 45%;
	background: #fafafc;
	display: flex;
	align-items: center;
	justify-content: center;
	padding: 60px;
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

/* BUTTON */
.btn-primary {
	height: 46px;
	border-radius: 8px;
	background: linear-gradient(to right, #2b2f3a, #1c1f26);
	border: none;
}

/* RIGHT IMAGE PANEL */
.right-panel {
	width: 55%;
	position: relative;
	background: url('../assets/images/thankyou3.jpg') no-repeat center center;
	background-size: cover;
	display: flex;
	align-items: end;
	justify-content: center;
    padding: 50px;
}

/* DARK OVERLAY */
.right-panel::before {
	content: "";
	position: absolute;
	width: 100%;
	height: 100%;
	background: rgba(10, 15, 25, 0);
	top: 0;
	left: 0;
}

.right-content {
	position: relative;
	color: white;
	max-width: 450px;
	text-align: center;
}

.right-content h2 {
	font-size: 32px;
	font-weight: 600;
    color: white;
}

.right-content p {
	font-size: 14px;
	margin-top: 10px;
}

/* MOBILE */
@media(max-width: 992px){
	.main-wrapper {
		flex-direction: column;
	}
	.left-panel {
		width: 100%;
	}
	.right-panel {
		display: none;
	}
}
</style>

<div class="main-wrapper">

	<!-- LEFT SIDE -->
	<div class="left-panel">

		<div class="login-box">

			<div class="mb-3">
				<img src="../assets/images/imoneypaylogo.png" width="120">
			</div>

			<div class="mb-4">
				<h5 style="font-size:14px; color:gray;">Welcome to I MoneyPG</h5>
				<p class="login-title">Get started with your email or phone number</p>
			</div>

			<form id="loginForm">

				<div class="mb-3">
					<input type="text"
						class="form-control"
						name="emailorphone"
						id="inputEmailAddress"
						placeholder="jhon@example.com or 9876543210"
						required>
				</div>

				<div class="mb-3">
					<div class="input-group" id="show_hide_password">
						<input type="password"
							class="form-control border-end-0"
							name="password"
							id="inputChoosePassword"
							placeholder="Enter Password"
							required>
						<a href="javascript:;" class="input-group-text bg-transparent">
							<i class="bx bx-hide"></i>
						</a>
					</div>

					<div id="loginError" style="color:red; font-size:13px; margin-top:10px;"></div>

					<div class="mt-2">
						<a href="forgot_password.php" style="font-size:13px;">Forgot Password</a>
					</div>
				</div>

				<div class="d-grid mb-3">
					<button type="button" id="loginBtn" class="btn btn-primary">
						Sign in
					</button>
				</div>

				<div class="text-center">
					<p>Don't have an account?
						<a href="merchant_register.php">Sign up here</a>
					</p>
				</div>

			</form>

		</div>

	</div>

	<!-- RIGHT SIDE -->
	<div class="right-panel">
		<div class="right-content">
			<h2>Simplifying Payments for Modern Businesses</h2>
			<p>100+ payment methods • Easy integration • Powerful dashboard</p>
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