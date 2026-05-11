<?php include 'header.php'; ?>
<!--wrapper-->

<?php



session_start();

if (isset($_SESSION['user']) && !empty($_SESSION['user']['email'])) {

	// ✅ ADMIN LOGIN
	header("Location: ../merchants-list.php");
	exit;

} elseif (isset($_SESSION['merchant_info']) || isset($_SESSION['merchant_info']['username'])) {
	// Redirect to registration page
	header("Location: dashboard.php");
	exit();

}

session_start();

/* CLEAN SESSION */
unset($_SESSION['otp']);
unset($_SESSION['phone_otp']);
unset($_SESSION['otp_data']);

unset($_SESSION['forgot_otp_data']);
unset($_SESSION['forgot_verified']);

?>

<link rel="icon" href="../assets/images/imoneypayfav.jpg" type="image/png" />
<style>
	.autth-img-cover-login {
		background-image: url('../assets/images/thankyou3.jpg');
		background-size: cover;
		background-position: center center;
		background-repeat: no-repeat;
		width: 100%;
		height: 100%;
		/* or set a fixed height like 400px if needed */
		position: relative;
		overflow: hidden;
	}
	.auth-cover-left{
		position: relative;
		overflow: hidden;
		    z-index: 2;
			min-height: 100vh;
	}
	.auth-cover-left::after {
    content: "";
    position: absolute;
    bottom: 0;
    left: 0;
    width: 100%;
    height: 60%; /* 🔥 adjust kar sakte ho */

    background: linear-gradient(
        to top,
        rgba(0, 0, 0, 0.85) 0%,
        rgba(0, 0, 0, 0.6) 40%,
        rgba(0, 0, 0, 0.2) 70%,
        rgba(0, 0, 0, 0) 100%
    );

    z-index: 1;
}

	.blr {
		/* background-color: rgba(251, 251, 251, 0.97) !important; */
		background: linear-gradient(135deg, #f8fbfffc, #f3f6ff);
		backdrop-filter: blur(10px) !important;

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

	.blr1 {
		/* background-color: rgba(22, 22, 22, 0.5) !important; */
		/* backdrop-filter: blur(20px) !important; */
		color: white;
		z-index: 2;
		display: flex;
		justify-content: space-between;
		flex-direction: column;

	}

	.card {
		text-align: left !important;
	}

	.login-title {
		font-size: 50px;
		line-height: 1;
	}

	/* 🔥 RIGHT PANEL ENTRY ANIMATION */
	.loginbody {
		opacity: 0;
		transform: translateX(40px) scale(0.98);
		animation: rightFadeIn 0.4s ease-out forwards;
	}

	.video-bg {
		position: absolute;
		top: 0;
		left: 0;
		width: 100%;
		height: 100%;
		overflow: hidden;
		z-index: 0;
	}

	.video-bg video {
		width: 100%;
		height: 100%;
		object-fit: cover;
	}


	/* animation */
	@keyframes rightFadeIn {
		to {
			opacity: 1;
			transform: translateX(0) scale(1);
		}
	}

	@media screen and (max-width: 500px) {
		.login-title {
			font-size: 28px !important;
		}

		.blr {
			background-color: rgba(251, 251, 251, 0.94) !important;
			backdrop-filter: blur(0px) !important;

		}
	}
</style>

<div class="autth-img-cover-login">

	<div class="wrapper">
		<div class="section-authentication-cover ">
			<div class="">
				<div class="row g-0 autth-img-cover-login">

					<div
						class="col-12 col-xl-6 col-xxl-7 auth-cover-left align-items-center justify-content-center d-none d-xl-flex">
						<!-- 🔥 VIDEO BACKGROUND -->
					<div class="video-bg">
							<video autoplay muted loop playsinline>
								<source src="https://v1.pinimg.com/videos/iht/720p/eb/91/20/eb9120cd48ef56676b103ac2cc9233b9.mp4" type="video/mp4">
							</video>
						</div>
						<div class="card shadow-none bg-transparent shadow-none rounded-0 mb-0 autth-img-cover-login ">

							<div class="card-body d-flex p-3"
								style="flex-direction:row;justify-content:space-between;align-items:start; flex-direction:column;">

								<img src="../assets/images/imoneypaylogosquare.png"
     style="margin-left:20px; width:30px; box-shadow: 0 4px 10px rgba(1, 81, 116, 0.69); border-radius:6px;"
     class="mt-3">

								<div class="blr1 p-4 rounded " style="width:560px; ">
									

									<div class="mt-3 d-flex align-items-center flex-cols">

										<div style="font-size:45px;font-weight:500; line-height:1; color:white">
											<!-- Join <span style="color:green;font-weight:700;font-size:26px;">8
												Million+</span> -->
											Simplifying Payments for Modern Businesses
										</div>
									</div>

									<div class="mt-3 text-gray" style="font-size:14px;">
										<span>✔ 100+ Payment Methods</span>
										&nbsp;&nbsp;|&nbsp;&nbsp;
										<span>✔ Easy Integration</span>
										&nbsp;&nbsp;|&nbsp;&nbsp;
										<span>✔ Powerful Dashboard</span>
									</div>

								</div>

							</div>
						</div>
					</div>
					<div
						class="col-12 col-xl-6 col-xxl-5 auth-cover-right align-items-center justify-content-center blr  ">

						<div class="card rounded-0 m-3 shadow-none bg-transparent mb-0">
							<div class="card-body p-sm-5 loginbody">
								<div class="">
									<div class="mb-3 text-left">
										<img src="../assets/images/imoneypaylogo.png" width="120" alt="">
									</div>
									<div class="text-left mb-4">
										<h5 class="mb-4" style="font-size:14px; color:gray; font-weight:100;">Welcome to
											iMoneyPG</h5>
										<p class="mb-0 login-title" style="font-weight:500;">Get
											started with your email or phone number</p>
									</div>
									<hr class="my-4">
									<div class="form-body">
										<form class="row g-3" method="" id="loginForm">
											<div class="col-12">
												<!-- <label for="inputEmailAddress" class="form-label">Email or
													Number</label> -->
												<input type="text" class="form-control" name="emailorphone"
													id="inputEmailAddress" placeholder="jhon@example.com or 9876543210"
													autocomplete="off" required>
											</div>

											<div class="col-12">
												<label for="inputChoosePassword" class="form-label">Password</label>
												<div class="input-group" id="show_hide_password">
													<input type="password" class="form-control border-end-0"
														name="password" id="inputChoosePassword"
														placeholder="Enter Password" autocomplete="off" required>
													<a href="javascript:;" class="input-group-text bg-transparent"><i
															class="bx bx-hide"></i></a><br>

												</div>
												<div id="loginError"
													style="color:red; font-size:13px; margin-top:10px;"></div>
												<div id="signup-erro" class="text-primary small mt-2"
													style="width: 100%;"><a href="forgot_password.php"
														style="text-align: right;">Forgot Password</a></div>

											</div>


											<div class="col-12">
												<div class="d-grid">
													<button type="buttom" id="loginBtn" class="btn btn-primary">
														Sign in
													</button>
												</div>
												<div class="policy-text">
													By continuing, you agree to our
													<a href="#">Privacy Policy</a> and
													<a href="#">Terms of Use</a>.
												</div>

												<style>
													.policy-text {
														font-size: 13px;
														color: #6b7280;
														margin-top: 12px;
														text-align: center;
													}

													.policy-text a {
														color: #2563eb;
														text-decoration: none;
														font-weight: 500;
													}

													.policy-text a:hover {
														text-decoration: underline;
													}
												</style>


												<div class="col-12 mt-3">
													<div class="text-center">
														<p class="mb-0">Don't have an account yet?
															<a href="merchant_register.php">Sign up here</a>
														</p>
													</div>
												</div>

										</form>
									</div>
								</div>
							</div>
						</div>
					</div>

				</div>
				<!--end row-->
			</div>
		</div>
	</div>
</div>


<script>
	// login by ajaax
	document.addEventListener("DOMContentLoaded", function () {

		const btn = document.getElementById("loginBtn");
		// 🔥 BUTTON LOADING START
		let originalText = btn.innerHTML;

		btn.addEventListener("click", function (e) {

			e.preventDefault();

			// 🔥 prevent double click
			if (btn.disabled) return;

			let email = document.getElementById("inputEmailAddress").value;
			let password = document.getElementById("inputChoosePassword").value;
			let errorDiv = document.getElementById("loginError");

			errorDiv.innerText = "";

			if (!email || !password) {
				errorDiv.innerText = "Please enter email/phone and password";
				return;
			}


			btn.innerHTML = `Signing in <span class="spinner-border spinner-border-sm"></span>`;
			btn.disabled = true;

			// 🔥 GET GPS LOCATION
			if (navigator.geolocation) {

				navigator.geolocation.getCurrentPosition(function (pos) {

					sendLogin(email, password, pos.coords.latitude, pos.coords.longitude);

				}, function () {

					// ❌ user denied
					sendLogin(email, password, '', '');
				});

			} else {
				sendLogin(email, password, '', '');
			}

		});

		function sendLogin(email, password, lat, lng) {

			fetch("loginprocess.php", {
				method: "POST",
				headers: {
					"Content-Type": "application/x-www-form-urlencoded"
				},
				body:
					"emailorphone=" + encodeURIComponent(email) +
					"&password=" + encodeURIComponent(password) +
					"&lat=" + lat +
					"&lng=" + lng
			})
				.then(res => res.json())
				.then(res => {

					// 🔥 RESET BUTTON
					btn.innerHTML = originalText;
					btn.disabled = false;

					if (res.status === "success") {
						// 🔥 SUCCESS FEEL
						btn.innerHTML = "Welcome, you're signing...";
						// btn.classList.remove("btn-primary");
						// btn.classList.add("btn-success");
						window.location.href = res.redirect;
					} else {
						document.getElementById("loginError").innerText = res.message;
					}
				}).catch(() => {

					// 🔥 ERROR CASE RESET
					btn.innerHTML = originalText;
					btn.disabled = false;

					document.getElementById("loginError").innerText = "Server error";
				});

		}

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

	 document.addEventListener("DOMContentLoaded", function() {

            document.addEventListener("contextmenu", function(e) {
                e.preventDefault();
            });
            document.addEventListener("keydown", function(e) {

                if (e.key === "F12") {
                    e.preventDefault();
                }

                if (e.ctrlKey && e.shiftKey && e.key === "I") {
                    e.preventDefault();
                }

                if (e.ctrlKey && e.key === "u") {
                    e.preventDefault();
                }

                if (e.ctrlKey && e.shiftKey && e.key === "C") {
                    e.preventDefault();
                }

            });

        });

</script>