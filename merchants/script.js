
document.addEventListener("DOMContentLoaded", function () {

     // ❌ Right click block
    document.addEventListener("contextmenu", function (e) {
        e.preventDefault();
    });

    // ❌ F12 block
    document.addEventListener("keydown", function (e) {

        if (e.key === "F12") {
            e.preventDefault();
        }

        // ❌ Ctrl+Shift+I
        if (e.ctrlKey && e.shiftKey && e.key === "I") {
            e.preventDefault();
        }

        // ❌ Ctrl+U (view source)
        if (e.ctrlKey && e.key === "u") {
            e.preventDefault();
        }

        // ❌ Ctrl+Shift+C (inspect element)
        if (e.ctrlKey && e.shiftKey && e.key === "C") {
            e.preventDefault();
        }

    });

});

function showStep(stepNumber) {

    // sab steps hide karo
    document.querySelectorAll(".step-section").forEach(step => {
        step.classList.remove("active")
    })

    // sirf target step show karo
    let target = document.getElementById("step" + stepNumber)

    if (target) target.classList.add("active")

}


// NEXT
function goNext(current) {
    showStep(current + 1)
}

// PREV
function goPrev(current) {
    showStep(current - 1)
}

let forgotPasswordStrong = false

document.addEventListener("DOMContentLoaded", function () {

    console.log("gv")

    const passwordInput = document.getElementById("password")
    const bar = document.getElementById("strengthBar")

    const lengthEl = document.getElementById("length")
    const upperEl = document.getElementById("uppercase")
    const numberEl = document.getElementById("numberRule")
    const symbolEl = document.getElementById("symbol")

    passwordInput.addEventListener("input", function () {

        let value = this.value

        let lengthValid = value.length >= 12
        let upperValid = /[A-Z]/.test(value)
        let numberValid = /[0-9]/.test(value)
        let symbolValid = /[!@#$%^&*(),.?":{}|<>]/.test(value)

        // ✅ checklist update
        lengthEl.className = lengthValid ? "text-success" : "text-muted"
        upperEl.className = upperValid ? "text-success" : "text-muted"
        numberEl.className = numberValid ? "text-success" : "text-muted"
        symbolEl.className = symbolValid ? "text-success" : "text-muted"

        // ✅ strength count
        let strength = 0
        if (lengthValid) strength++
        if (upperValid) strength++
        if (numberValid) strength++
        if (symbolValid) strength++

        // ✅ width update
        bar.style.width = (strength * 25) + "%"

        // ✅ color reset
        bar.className = "progress-bar"

        if (strength <= 1) {
            bar.classList.add("bg-danger")
        } else if (strength == 2) {
            bar.classList.add("bg-warning")
        } else if (strength == 3) {
            bar.classList.add("bg-info")
        } else {
            bar.classList.add("bg-success")
        }

        // last me add karo
        forgotPasswordStrong = (lengthValid && upperValid && numberValid && symbolValid)

    })

})

// automove 1
document.querySelectorAll(".otp-input").forEach((input, index, inputs) => {

    // INPUT TYPE
    input.addEventListener("input", function () {

        // only numbers
        this.value = this.value.replace(/[^0-9]/g, '');

        // auto next
        if (this.value.length === 1 && inputs[index + 1]) {
            inputs[index + 1].focus();
        }

    });

    // BACKSPACE
    input.addEventListener("keydown", function (e) {

        if (e.key === "Backspace") {

            if (this.value === "" && inputs[index - 1]) {
                inputs[index - 1].focus();
            } else {
                this.value = "";
            }

        }

    });

    // PASTE FULL OTP 🔥
    input.addEventListener("paste", function (e) {

        e.preventDefault();

        let pasteData = (e.clipboardData || window.clipboardData).getData("text");

        // only numbers
        pasteData = pasteData.replace(/\D/g, '');

        if (!pasteData) return;

        inputs.forEach((box, i) => {
            box.value = pasteData[i] || '';
        });

        // focus last filled
        let lastIndex = Math.min(pasteData.length, inputs.length) - 1;
        if (inputs[lastIndex]) inputs[lastIndex].focus();

    });

});

// automove 2
document.querySelectorAll(".otp-phoneinput").forEach((input, index, inputs) => {

    // INPUT TYPE
    input.addEventListener("input", function () {

        // only numbers
        this.value = this.value.replace(/[^0-9]/g, '');

        // auto next
        if (this.value.length === 1 && inputs[index + 1]) {
            inputs[index + 1].focus();
        }

    });

    // BACKSPACE
    input.addEventListener("keydown", function (e) {

        if (e.key === "Backspace") {

            if (this.value === "" && inputs[index - 1]) {
                inputs[index - 1].focus();
            } else {
                this.value = "";
            }

        }

    });

    // PASTE FULL OTP 🔥
    input.addEventListener("paste", function (e) {

        e.preventDefault();

        let pasteData = (e.clipboardData || window.clipboardData).getData("text");

        // only numbers
        pasteData = pasteData.replace(/\D/g, '');

        if (!pasteData) return;

        inputs.forEach((box, i) => {
            box.value = pasteData[i] || '';
        });

        // focus last filled
        let lastIndex = Math.min(pasteData.length, inputs.length) - 1;
        if (inputs[lastIndex]) inputs[lastIndex].focus();

    });

});


function sendPhoneOtp() {

    let phone = document.getElementById("number").value.trim()
    let btn = document.querySelector("#step3 button")
    let errorDiv = document.getElementById("number-error")

    const phoneRegex = /^[6-9]\d{9}$/

    // ❌ empty
    if (phone === "") {

        errorDiv.innerText = "Please enter your mobile number"
        errorDiv.classList.remove("d-none")
        return

    }

    // ❌ invalid
    if (!phoneRegex.test(phone)) {

        errorDiv.innerText = "Please enter a valid 10 digit mobile number"
        errorDiv.classList.remove("d-none")
        return

    }

    errorDiv.classList.add("d-none")

    btn.innerHTML = `Checking <span class="spinner-border spinner-border-sm"></span>`
    btn.disabled = true


    // 🔹 CHECK PHONE IN DB

    fetch("check_phone.php", {

        method: "POST",
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: "phone=" + encodeURIComponent(phone)

    })

        .then(res => res.json())

        .then(data => {

            console.log("PHONE CHECK:", data)

            // ❌ already registered
            if (data.status === "exists") {

                btn.innerHTML = "send phone code"
                btn.disabled = false

                errorDiv.innerText = data.message
                errorDiv.classList.remove("d-none")

                return
            }

            // ✅ number available → send OTP

            btn.innerHTML = `Sending <span class="spinner-border spinner-border-sm"></span>`

            fetch("send_phone_otp.php", {

                method: "POST",
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: "phone=" + encodeURIComponent(phone)

            })

                .then(res => res.json())

                .then(data => {

                    console.log("PHONE OTP RESPONSE:", data)

                    btn.innerHTML = "send phone code"
                    btn.disabled = false

                    if (data.status === "success") {

                        goNext(3)

                    } else {

                        errorDiv.innerText = "Failed to send OTP. Try again."
                        errorDiv.classList.remove("d-none")

                    }

                })

        })

        .catch(err => {

            console.error(err)

            btn.innerHTML = "send phone code"
            btn.disabled = false

            errorDiv.innerText = "Server error. Please try again."
            errorDiv.classList.remove("d-none")

        })

}

// verify otp

function verifyphoneOTP() {

    let otp = ""

    document.querySelectorAll(".otp-phoneinput").forEach(i => {
        otp += i.value
    })

    fetch("verify_phone_otp.php", {
        method: "POST",
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: "otp=" + otp
    })
        .then(res => res.json())
        .then(data => {

            if (data.status === "success") {
                goNext(4)
            }
            else {
                alert("Invalid OTP")
            }

        })

}

// interval
let phoneTimerInterval = null

document.getElementById("resendPhoneOtp").onclick = function () {

    let btn = this

    btn.style.pointerEvents = "none"

    fetch("send_phone_otp.php", {
        method: "POST",
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: "phone=" + document.getElementById("number").value
    })

    startPhoneTimer()

}

// timer

function startPhoneTimer() {

    let timer = document.getElementById("phoneTimer")
    let btn = document.getElementById("resendPhoneOtp")

    let time = 60

    timer.innerText = "Resend available in " + time + "s"

    phoneTimerInterval = setInterval(() => {

        time--

        timer.innerText = "Resend available in " + time + "s"

        if (time <= 0) {

            clearInterval(phoneTimerInterval)

            timer.innerText = ""

            btn.style.pointerEvents = "auto"

        }

    }, 1000)

}

// /////////////

function sendEmailOtp() {


    let name = document.getElementById("applicantname").value.trim()
    let email = document.getElementById("email").value.trim()

    let btn = document.getElementById("sendEmailBtn")

    let errorDiv = document.getElementById("email-error")
    let nameError = document.getElementById("name-error")

    const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/

    // ❌ NAME EMPTY
    if (name === "") {

        nameError.innerText = "Please enter your name"
        nameError.classList.remove("d-none")
        return

    } else {
        nameError.classList.add("d-none")
    }

    // ❌ EMAIL EMPTY
    if (email === "") {

        errorDiv.innerText = "Please enter your email address"
        errorDiv.classList.remove("d-none")
        return

    }

    // ❌ EMAIL INVALID
    if (!emailRegex.test(email)) {

        errorDiv.innerText = "Please enter a valid email address"
        errorDiv.classList.remove("d-none")
        return

    }

    errorDiv.classList.add("d-none")

    btn.innerHTML = `Checking <span class="spinner-border spinner-border-sm"></span>`
    btn.disabled = true


    // 🔹 EMAIL CHECK

    fetch("check_email.php", {

        method: "POST",
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: "email=" + encodeURIComponent(email)

    })

        .then(res => res.json())

        .then(data => {

            console.log("EMAIL CHECK:", data)

            // ❌ EXISTS
            if (data.status === "exists") {

                btn.innerHTML = "Send email code"
                btn.disabled = false

                errorDiv.innerText = data.message
                errorDiv.classList.remove("d-none")

                return
            }

            // ✅ SAVE NAME IN SESSION + SEND OTP

            btn.innerHTML = `Sending <span class="spinner-border spinner-border-sm"></span>`

            fetch("send_email_otp.php", {

                method: "POST",
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },

                body:
                    "email=" + encodeURIComponent(email) +
                    "&name=" + encodeURIComponent(name)

            })

                .then(res => res.json())

                .then(data => {

                    btn.innerHTML = "Send email code"
                    btn.disabled = false

                    if (data.status === "success") {

                        goNext(1)

                    } else {

                        errorDiv.innerText = "Failed to send OTP"
                        errorDiv.classList.remove("d-none")

                    }

                })

        })

        .catch(err => {

            console.error(err)

            btn.innerHTML = "Send email code"
            btn.disabled = false

            errorDiv.innerText = "Server error"
            errorDiv.classList.remove("d-none")

        })

}

// verify otp

function verifyEmailOtp() {

    let otp = ""

    document.querySelectorAll(".otp-input").forEach(i => {
        otp += i.value
    })

    let email = document.getElementById("email").value   // 🔥 ADD THIS

    let errorDiv = document.getElementById("otp-error")

    fetch("verify_email_otp.php", {
        method: "POST",
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },

        body:
            "otp=" + encodeURIComponent(otp) +
            "&email=" + encodeURIComponent(email)   // 🔥 IMPORTANT

    })
        .then(res => res.json())
        .then(data => {

            console.log("VERIFY:", data)

            if (data.status === "success") {

                errorDiv.classList.add("d-none")
                goNext(2)

            } else {

                errorDiv.innerText = data.message
                errorDiv.classList.remove("d-none")

            }

        })
}




function resendEmailOtp() {

    let resendBtn = document.getElementById("resendBtn")
    let timer = document.getElementById("otpTimer")

    // stop multiple click
    if (resendBtn.classList.contains("disabled"))
        // resendBtn.innerHTML="OTP Sent";
        return

    let email = document.getElementById("email").value

    // disable button
    resendBtn.classList.add("disabled")
    resendBtn.style.pointerEvents = "none"
    resendBtn.style.opacity = "0.5"

    fetch("send_email_otp.php", {
        method: "POST",
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: "email=" + encodeURIComponent(email)
    })
        .then(res => res.json())
        .then(data => {

            if (data.status === "success") {

                startOtpTimer();

            }

        })

}


// resend otp email
let otpTimerInterval = null

function startOtpTimer() {

    let resendBtn = document.getElementById("resendBtn")
    let timer = document.getElementById("otpTimer")

    let time = 60

    // 🔥 SHOW TIMER
    timer.classList.remove("d-none")

    // 🔥 HIDE BUTTON TEXT (optional UX)
    resendBtn.innerText = "Resend OTP"

    // clear previous timer
    if (otpTimerInterval) {
        clearInterval(otpTimerInterval)
    }

    timer.innerText = "Resend in " + time + "s"

    otpTimerInterval = setInterval(() => {

        time--

        timer.innerText = "Resend in " + time + "s"

        if (time <= 0) {

            clearInterval(otpTimerInterval)

            // 🔥 HIDE TIMER AGAIN
            timer.classList.add("d-none")

            resendBtn.classList.remove("disabled")
            resendBtn.style.pointerEvents = "auto"
            resendBtn.style.opacity = "1"

        }

    }, 1000)

}


// OTP auto move

document.querySelectorAll(".otp").forEach((input, i, arr) => {

    input.addEventListener("input", () => {

        if (input.value.length == 1 && arr[i + 1]) {
            arr[i + 1].focus()
        }

    })

})

// ==========================
// PASSWORD STRENGTH
// ==========================
let isPasswordStrong = false

// 🚫 commonly-used / leaked password fragments (lowercase)
const COMMON_PASSWORDS = [
    "password", "passw0rd", "pass1234", "p@ssword", "p@ssw0rd",
    "qwerty", "qwerty123", "asdfgh", "zxcvbn",
    "12345678", "123456789", "1234567890", "11111111", "00000000",
    "abcdefgh", "letmein", "iloveyou", "welcome", "welcome123",
    "admin", "admin123", "administrator", "root", "rootroot",
    "merchant", "imoneypg", "imoneypay",
    "test1234", "test@1234", "demo1234", "user1234", "login123",
    "monkey", "dragon", "football", "sunshine", "princess",
    "changeme", "default", "secret123"
]

function isCommonPassword(pwLower) {
    if (!pwLower) return false
    // direct match OR password contains a known common stem as a big chunk
    for (let i = 0; i < COMMON_PASSWORDS.length; i++) {
        const c = COMMON_PASSWORDS[i]
        if (pwLower === c) return true
        // contains a long common stem (>=6 chars) — flags variants like "Password@123"
        if (c.length >= 6 && pwLower.includes(c)) return true
    }
    // sequential or repeated patterns
    if (/^(.)\1{5,}$/.test(pwLower))           return true   // aaaaaaa
    if (/0123456|1234567|2345678|3456789/.test(pwLower)) return true
    if (/abcdef|bcdefg|cdefgh|defghi/.test(pwLower))     return true
    if (/qwerty|asdfgh|zxcvbn/.test(pwLower))            return true
    return false
}

function evaluatePasswordStrength() {

    const pwEl = document.getElementById("inputChoosePassword")
    if (!pwEl) return
    let value = pwEl.value

    let lengthValid = value.length >= 12
    let upperValid  = /[A-Z]/.test(value)
    let numberValid = /[0-9]/.test(value)
    let symbolValid = /[!@#$%^&*(),.?":{}|<>]/.test(value)

    // 🆕 password should not match / contain user's name or email
    let nameVal      = (document.getElementById("applicantname")?.value || "").trim()
    let emailVal     = (document.getElementById("email")?.value || "").trim()
    let emailLocal   = emailVal.split("@")[0] || ""
    let pwLower      = value.toLowerCase()
    let nameLower    = nameVal.toLowerCase()
    let emailLower   = emailVal.toLowerCase()
    let emailLLower  = emailLocal.toLowerCase()

    // identity rule passes only when password has enough length AND
    // doesn't contain (or equal) the name / email / email-local-part
    let notIdentityValid = value.length >= 4 && (
        (nameLower    === ""  || !pwLower.includes(nameLower)) &&
        (emailLower   === ""  || !pwLower.includes(emailLower)) &&
        (emailLLower  === ""  || !pwLower.includes(emailLLower)) &&
        pwLower !== nameLower &&
        pwLower !== emailLower &&
        pwLower !== emailLLower
    )

    // 🆕 password should not be a common / normal password
    let notCommonValid = value.length >= 4 && !isCommonPassword(pwLower)

    document.getElementById("length").className      = lengthValid      ? "text-success" : "text-muted"
    document.getElementById("uppercase").className   = upperValid       ? "text-success" : "text-muted"
    document.getElementById("numberRule").className  = numberValid      ? "text-success" : "text-muted"
    document.getElementById("symbol").className      = symbolValid      ? "text-success" : "text-muted"
    document.getElementById("notIdentity").className = notIdentityValid ? "text-success" : "text-muted"
    document.getElementById("notCommon").className   = notCommonValid   ? "text-success" : "text-muted"

    let rules = [lengthValid, upperValid, numberValid, symbolValid, notIdentityValid, notCommonValid]
    let strength = rules.filter(Boolean).length

    let bar = document.getElementById("strengthBar")
    bar.style.width = Math.round((strength / rules.length) * 100) + "%"

    // color change (6 rules now)
    bar.className = "progress-bar"
    if      (strength <= 2) bar.classList.add("bg-danger")
    else if (strength == 3) bar.classList.add("bg-warning")
    else if (strength == 4) bar.classList.add("bg-info")
    else if (strength == 5) bar.classList.add("bg-info")
    else                    bar.classList.add("bg-success")

    // final condition — ALL rules must pass
    isPasswordStrong = (lengthValid && upperValid && numberValid && symbolValid && notIdentityValid && notCommonValid)

    // message div
    let msg = document.getElementById("password-error")

    if (!isPasswordStrong) {
        if (value.length > 0 && !notIdentityValid) {
            msg.innerText = "Password must not match your name or email"
        } else if (value.length > 0 && !notCommonValid) {
            msg.innerText = "Password is too common — please pick something less obvious"
        } else {
            msg.innerText = "Please create a strong password (12+ chars, uppercase, number, symbol)"
        }
        msg.classList.remove("d-none")
    } else {
        msg.classList.add("d-none")
    }
}

document.getElementById("inputChoosePassword").addEventListener("input", evaluatePasswordStrength)

// 🔁 re-run the checklist if user later changes name or email
;["applicantname", "email"].forEach(function (id) {
    const el = document.getElementById(id)
    if (el) el.addEventListener("input", evaluatePasswordStrength)
})

function updateRule(id, valid) {

    let el = document.getElementById(id)

    if (valid) {

        el.classList.remove("text-muted")
        el.classList.add("text-success")

    } else {

        el.classList.remove("text-success")
        el.classList.add("text-muted")

    }

}




function toggleRule(id, valid) {

    let el = document.getElementById(id)

    if (valid) {

        el.classList.remove("text-muted")

        el.classList.add("text-success")

    }
    else {

        el.classList.remove("text-success")

        el.classList.add("text-muted")

    }

}


// ==========================
// REGISTER USER (FINAL STEP)
// ==========================
function registerUser() {

    let name = document.getElementById("applicantname").value.trim()
    let email = document.getElementById("email").value.trim()
    let phone = document.getElementById("number").value.trim()
    let password = document.getElementById("inputChoosePassword").value.trim()

    let btn = document.getElementById("submitBtn")
    let errorDiv = document.getElementById("signup-error")

    // reset error
    errorDiv.classList.add("d-none")

    // validation
    if (name == "" || email == "" || phone == "" || password == "") {

        errorDiv.innerText = "Please complete all fields"
        errorDiv.classList.remove("d-none")
        return

    }

    // password check
    if (!isPasswordStrong) {

        errorDiv.innerText = "Please create a strong password"
        errorDiv.classList.remove("d-none")
        return

    }

    /* ── CHANNEL PARTNER (optional) ──
       If user ticked "I'm a sub-merchant" but didn't tick the confirmation
       checkbox after verifying the channel, block the submit so they don't
       accidentally onboard without the linkage they intended. */
    let isSub = document.getElementById("isSubMerchant")
    let chanCodeEl = document.getElementById("confirmedChannelCode")
    let channelCode = ""
    if (isSub && isSub.checked) {
        let chanInput = document.getElementById("channelCodeInput")
        let typed = chanInput ? (chanInput.value || "").trim() : ""
        if (typed === "") {
            errorDiv.innerText = "Enter your channel code (or untick 'sub-merchant')."
            errorDiv.classList.remove("d-none")
            return
        }
        if (!chanCodeEl || chanCodeEl.value === "") {
            errorDiv.innerText = "Verify your channel code and tick the confirmation box before continuing."
            errorDiv.classList.remove("d-none")
            return
        }
        channelCode = chanCodeEl.value
    }

    btn.innerHTML = `Creating account <span class="spinner-border spinner-border-sm"></span>`
    btn.disabled = true

    let body =
        "name=" + encodeURIComponent(name) +
        "&email=" + encodeURIComponent(email) +
        "&phone=" + encodeURIComponent(phone) +
        "&password=" + encodeURIComponent(password)
    if (channelCode !== "") {
        body += "&channel_code=" + encodeURIComponent(channelCode)
    }

    fetch("registration.php", {

        method: "POST",
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },

        body: body

    })

        .then(res => res.text())   // 🔥 SAFE PARSE
        .then(text => {

            console.log("RAW:", text)

            let data

            try {
                data = JSON.parse(text)
            } catch (e) {

                errorDiv.innerText = "Server response error"
                errorDiv.classList.remove("d-none")

                btn.innerHTML = "Sign up"
                btn.disabled = false
                return
            }

            // console.log("PARSED:", data)

            btn.innerHTML = "Sign up"
            btn.disabled = false

            if (data.status === "success") {

                /* Debug: log channel link result (visible in browser console) */
                if (data.channel_link) {
                    if (data.channel_link.ok) {
                        console.log("[CHANNEL LINKED ✓] code=" + data.channel_link.code
                                  + " parent_id=" + data.channel_link.id);
                    } else {
                        console.warn("[CHANNEL LINK FAILED] " + (data.channel_link.message || "unknown"));
                        alert("Account created, but channel linking failed:\n" +
                              (data.channel_link.message || "unknown") +
                              "\nContact support to link manually.");
                    }
                }

                window.location.href = "thankyou_registration.php"

            } else {

                errorDiv.innerText = data.message || "Something went wrong"
                errorDiv.classList.remove("d-none")

            }

        })

        .catch(err => {

            console.error(err)

            btn.innerHTML = "Sign up"
            btn.disabled = false

            errorDiv.innerText = "Server error"
            errorDiv.classList.remove("d-none")

        })

}


// email forgot 
function forgotEmailOtp() {

    let input = document.getElementById("email").value.trim()
    let errorDiv = document.getElementById("email-error")
    let btn = document.getElementById("sendEmailBtn")

    const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/
    const phoneRegex = /^[6-9]\d{9}$/

    if (input === "") {
        errorDiv.innerText = "Enter email or phone"
        errorDiv.classList.remove("d-none")
        return
    }

    errorDiv.classList.add("d-none")

    btn.innerHTML = "Sending..."
    btn.disabled = true

    // 🔥 detect type
    let type = ""

    if (emailRegex.test(input)) {
        type = "email"
    }
    else if (phoneRegex.test(input)) {
        type = "phone"
    }
    else {
        errorDiv.innerText = "Invalid email or phone"
        errorDiv.classList.remove("d-none")
        btn.innerHTML = "Send code"
        btn.disabled = false
        return
    }


    // 🔥 SEND OTP
    fetch("send_forgot_otp.php", {
        method: "POST",
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: "value=" + encodeURIComponent(input) + "&type=" + type
    })
        .then(res => res.json())
        .then(data => {

            btn.innerHTML = "Send code"
            btn.disabled = false

            if (data.status === "success") {
                goNext(1)
            } else {
                errorDiv.innerText = data.message
                errorDiv.classList.remove("d-none")
            }

        })
}

// verify otp

function verifyforgotEmailOtp() {


    let pass = document.getElementById("password")
    pass.value = '';

    let otp = ""
    document.querySelectorAll(".otp-input").forEach(i => {
        otp += i.value
    })

    let errorDiv = document.getElementById("otp-error")

    fetch("verify_forgot_otp.php", {
        method: "POST",
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: "otp=" + otp
    })
        .then(res => res.json())
        .then(data => {

            if (data.status === "success") {
                goNext(2)
            } else {
                errorDiv.innerText = "Invalid OTP"
                errorDiv.classList.remove("d-none")
            }

        })

}

// resend
let forgotOtpTimer = null

function resendForgotOtp() {

    let resendBtn = document.getElementById("resendBtn")
    let timer = document.getElementById("otpTimer")


    let time = 60

    let input = document.getElementById("email").value.trim()

    const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/
    const phoneRegex = /^[6-9]\d{9}$/

    // ❌ prevent multiple click
    if (resendBtn.classList.contains("disabled")) return

    // 🔥 detect type
    let type = ""

    if (emailRegex.test(input)) {
        type = "email"
    }
    else if (phoneRegex.test(input)) {
        type = "phone"
    }
    else {
        alert("Invalid email or phone")
        return
    }

    // 🔒 disable button
    resendBtn.classList.add("disabled")
    resendBtn.style.pointerEvents = "none"
    resendBtn.style.opacity = "0.5"

    // 🔥 show timer
    timer.classList.remove("d-none")
    timer.innerText = "Sending..."

    // 🔥 API call
    fetch("send_forgot_otp.php", {
        method: "POST",
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body:
            "value=" + encodeURIComponent(input) +
            "&type=" + encodeURIComponent(type)
    })
        .then(res => res.json())
        .then(data => {

            if (data.status === "success") {

                timer.innerText = "OTP Sent";

                setTimeout(() => {
                    startForgotOtpTimer();
                }, 300); // 👈 important

            } else {

                timer.classList.add("d-none")

                resendBtn.classList.remove("disabled")
                resendBtn.style.pointerEvents = "auto"
                resendBtn.style.opacity = "1"

                alert(data.message)
            }

        })
}

// otp timer

function startForgotOtpTimer() {
    let forgotOtpTimer = null

    // console.log("entered");

    let resendBtn = document.getElementById("resendBtn")
    let timer = document.getElementById("otpTimer")

    let time = 60

    timer.classList.remove("d-none")  // 👈 IMPORTANT

    // purana timer band karo
    if (forgotOtpTimer) {
        clearInterval(forgotOtpTimer)
    }

    timer.innerText = "Resend in 60s" // 👈 yaha start hoga

    forgotOtpTimer = setInterval(() => {

        time--

        timer.innerText = "Resend in " + time + "s"

        if (time <= 0) {

            clearInterval(forgotOtpTimer)

            timer.classList.add("d-none")

            resendBtn.classList.remove("disabled")
            resendBtn.style.pointerEvents = "auto"
            resendBtn.style.opacity = "1"

        }

    }, 1000)
}


// update password 
function updatepassword() {

    let pass = document.getElementById("password").value.trim()
    let confirm = document.getElementById("confirmPassword").value.trim()

    let error = document.getElementById("password-error")
    let confirmError = document.getElementById("confirm-error")

    // 🔥 STRONG PASSWORD CHECK (MAIN FIX)
    if (!forgotPasswordStrong) {
        error.innerText = "Please create a strong password (12+, uppercase, number, symbol)"
        error.classList.remove("d-none")
        return
    } else {
        error.classList.add("d-none")
    }

    // 🔥 CONFIRM MATCH
    if (pass !== confirm) {
        confirmError.innerText = "Passwords do not match"
        confirmError.classList.remove("d-none")
        return
    } else {
        confirmError.classList.add("d-none")
    }

    // ✅ API CALL
    fetch("update_password.php", {
        method: "POST",
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: "password=" + encodeURIComponent(pass)
    })
        .then(res => res.json())
        .then(data => {

            if (data.status === "success") {
                alert("Password updated")
                window.location = "merchant_login.php"
            } else {
                alert(data.message || "Something went wrong")
            }

        })
}

// redirect to login
function goToLogin() {
    window.location.href = "merchant_login.php";
}




