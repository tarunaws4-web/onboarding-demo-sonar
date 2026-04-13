<!-- authorised signatory 2 -->

<?php if ($fieldhide): ?>
<!-- name 40 -->
<div class="col-md-8 step-section " id="step40">
    <div class="mb-3">
        <span class="back-btn" onclick="goPrev(40)">← Back</span>
    </div>
    <h2 class="rz-title">Authorized Director 2</h2>
    <p class="text-muted mb-4">
        Add details of the second authorized director (optional).
    </p>
    <hr class="my-4">
    <!-- <h6 class="text-primary mb-3">Full Name</h6> -->
    <div class="col-md-12 mb-3">
        <label class="form-label">Full Name</label>
        <input type="text" class="form-control" id="fullnameadn" name="fullnameadn"
            value="<?= $appData['fullnameadn'] ?>" placeholder="Enter full name"
            onblur="setPreviewValue(this,'fullnameadnvalue')">
    </div>
    <div id="fullnameadn-error" class="text-danger small d-none"></div>
    <div class=" ">
        <!-- Continue -->
        <button type="button" class="btn btn-primary im-button" onclick="saveAndNext(40,41)">
            Continue
        </button>
    </div>
</div>
<?php endif; ?>

<!-- mobile 41-->
<div class="col-md-8 step-section " id="step41">
    <div class="mb-3">
        <!-- <span class="back-btn" onclick="goPrev(41)">← Back</span> -->
    </div>
    <h6 class="text-muted mb-3">Authorized Signatory 2</h6>
    <h2 class="rz-title">Add Mobile Number</h2>
    <p class="mb-4 text-muted">
        Enter mobile number for Authorized Director 2.
    </p>
    <hr class="my-4">
    <label class="form-label">Mobile Number</label>
    <div class="input-group">
        <span class="input-group-text bg-light text-muted" style="font-weight:500;">
            +91
        </span>
        <input type="text" inputmode="numeric" pattern="[0-9]*" class="form-control" name="numberadn" id="numberadn"
            placeholder="9876543210" maxlength="10" onblur="validatePhone(this,'numberadn-error','numberadnvalue')"
            value="<?= $appData['numberadn'] ?>" oninput="this.value = this.value.replace(/[^0-9]/g,'')">
    </div>
    <div id="numberadn-error" class="text-danger small d-none">
        Enter valid 10-digit mobile number
    </div>
    <button type="button" class="btn btn-primary im-button" onclick="saveAndNext(41);">
        Next
    </button>
</div>

<?php if ($fieldhide): ?>
<!-- verify otp 42 -->
<div class="col-md-8 step-section " id="step42">
    <div class="mb-3">
        <span class="back-btn" onclick="goPrev(42)">← Back</span>
    </div>
    <h6 class="text-muted mb-3">Authorized Signatory 2</h6>
    <h2 class="rz-title">Verify Mobile Number</h2>
    <p class="mb-4 text-muted">
        We require this to verify your identity. Your details will remain safe.
    </p>
    <hr class="my-4">
    <label class="form-label">Enter OTP</label>
    <div class="otp-wrapper">
        <input type="text" maxlength="1" class="otp-auth2">
        <input type="text" maxlength="1" class="otp-auth2">
        <input type="text" maxlength="1" class="otp-auth2">
        <input type="text" maxlength="1" class="otp-auth2">
        <input type="text" maxlength="1" class="otp-auth2">
        <input type="text" maxlength="1" class="otp-auth2">
    </div>
    <div class="mt-2">
        <a href="#" class="otp-resend" onclick="sendAuth2Otp()">Resend OTP</a>
    </div>
    <button type="button" class="btn btn-primary im-button" onclick="verifyAuth2Otp()">
        Continue
    </button>
</div>
<?php endif; ?>

<!-- Email  43-->
<div class="col-md-8 step-section " id="step43">
    <div class="mb-3">
        <span class="back-btn" onclick="goPrev(43)">← Back</span>
    </div>
    <h6 class="text-muted mb-3">Authorized Signatory 2</h6>
    <h2 class="rz-title">Verify Email Address</h2>
    <p class="mb-4 text-muted">
        Enter email for Authorized Director 2.
    </p>
    <hr class="my-4">
    <label class="form-label">Email ID</label>
    <input type="email" class="form-control" id="personalemailadn" name="personalemailadn"
        placeholder="name@example.com" value="<?= $appData['personalemailadn'] ?>"
        onblur="validateEmail(this,'personalemailadn-error','personalemailadnvalue')">

    <div id="personalemailadn-error" class="text-danger mt-1 d-none">
        Please enter a valid email address
    </div>
    <button type="button" class="btn btn-primary im-button" onclick="saveAndNext(43);">
        Next
    </button>
</div>

<?php if ($fieldhide): ?>
<!-- verify email otp 44 -->
<div class="col-md-8 step-section" id="step44">
    <div class="mb-3">
        <span class="back-btn" onclick="goPrev(44)">← Back</span>
    </div>
    <h6 class="text-muted mb-3">Authorized Signatory 2</h6>
    <h2 class="rz-title">Verify Email Address</h2>
    <p class="mb-4 text-muted">
        Enter OTP sent to your email.
    </p>
    <hr class="my-4">
    <label class="form-label">Enter OTP</label>
    <div class="otp-wrapper">
        <input type="text" maxlength="1" class="otp-emailadn">
        <input type="text" maxlength="1" class="otp-emailadn">
        <input type="text" maxlength="1" class="otp-emailadn">
        <input type="text" maxlength="1" class="otp-emailadn">
        <input type="text" maxlength="1" class="otp-emailadn">
        <input type="text" maxlength="1" class="otp-emailadn">
    </div>
    <div class="mt-2">
        <a href="#" class="otp-resend" onclick="sendAuth2EmailOtp()">Resend OTP</a>
    </div>
    <button type="button" class="btn btn-primary im-button" onclick="verifyAuth2EmailOtp()">
        Continue
    </button>
</div>
<?php endif; ?>

<?php if ($fieldhide): ?>
<!-- pan 45 -->
<div class="col-md-8 step-section " id="step99">
    <div class="mb-3">
        <span class="back-btn" onclick="goPrev(45)">← Back</span>
    </div>
    <h6 class="text-muted mb-3">Authorized Signatory 2</h6>
    <h2 class="rz-title">Enter PAN Number</h2>
    <p class="mb-4 text-muted">
        Enter PAN of Authorized Director 2 to verify identity.
    </p>
    <hr class="my-4">
    <label class="form-label">PAN Number</label>
    <input type="text" class="form-control" name="pannumberadn" id="pannumberadn" maxlength="10"
        placeholder="ABCDE1234F" value="<?= $appData['pannumberadn'] ?>"
        oninput="this.value = this.value.replace(/\s/g,'').toUpperCase()">

    <div class="text-danger mt-1 d-none" id="error-pannumberadn">
        Invalid PAN format (e.g., AAAAA9999A)
    </div>
    <div id="pannumberadn-error" class="text-danger small d-none"></div>
    <button type="button" class="btn btn-primary im-button" onclick="verifyPanAdn()">
        Continue
    </button>
</div>
<?php endif; ?>

<!-- kyc flow 2-->
<div class="col-md-8 step-section " id="step45">

    <div class="mb-3">
        <span class="back-btn" onclick="goPrev(45)">← Back</span>
    </div>

    <h2 class="rzz-title">Authorized Director 2</h2>
    <h2 class="rz-title">Verify Your Identity</h2>

    <p class="text-muted mb-4">
        Complete your KYC to verify your identity and enable secure transactions.
    </p>

    <hr class="my-4">
    <div id="kyc-fireworks2"></div>

    <?php
    $isVerified2 = ($appData['kyc_status_auth2'] ?? '') === 'verified';
    $isLocked2 = ($appData['kyc_locked_auth2'] ?? '') === 'yes';
    ?>

    <div class="kyc-wrapper">

        <?php if (!$isVerified2): ?>

            <!-- ❌ NOT VERIFIED -->
            <!-- 
            <div class="kyc-hero">

                <img src="assets/images/kyc2.png" alt="KYC" />

            </div> -->
            <div class="spline-container">
                <iframe src="https://my.spline.design/jumpingrabbit-Vu1T7Zu4HrOLLU7VTmok4JVS/" frameborder="0">
                </iframe>
                <div class="spline-overlay-text">
                    Let’s know you better
                </div>
            </div>

            <div class="kyc-header">
                <h2>Let’s verify KYC</h2>
                <p>Please submit the following documents to verify your profile</p>
            </div>

            <button class="kyc-btn" id="startKycBtn2" onclick="startKYCadn()">
                Start KYC for Signatory 2
            </button>

        <?php else: ?>

            <!-- ✅ VERIFIED -->

            <?php if ($isLocked2): ?>
                <div class="kyc-locked-msg2">
                    🔒 Your KYC is verified and locked. You cannot edit it.
                </div>
            <?php endif; ?>

            <!-- AADHAAR -->
            <div class="kyc-card aadhaar-card">
                <div class="kyc-top" style="display:flex;justify-content:space-between;align-items:center;">

                    <span style="display:flex;align-items:center;gap:8px;">

                        <img src="https://upload.wikimedia.org/wikipedia/commons/thumb/e/ee/Aadhaar.svg/3840px-Aadhaar.svg.png"
                            style="height:22px;">

                        <span>Aadhaar Card</span>

                    </span>

                    <span class="verified">✔ Digilocker Verified</span>

                </div>

                <div class="aadhaar-main" style="display:flex;gap:20px;">

                    <div style="width:40%;text-align:center;" class="kyc_box">
                        <?php if (!empty($photo2)): ?>
                            <img src="<?= $photo2 ?>" style="width:95px;border-radius:8px;">
                        <?php endif; ?>

                        <div class="aadhaar-name"><?= $name2 ?></div>
                        <div class="aadhaar-info">DOB: <?= $dob2 ?></div>
                        <div class="aadhaar-info"><?= $aadhaarMasked2 ?></div>
                    </div>

                    <div style="width:60%;background:#f7f7f7;padding:10px;border-radius:10px;
word-wrap: break-word; overflow-wrap: break-word; white-space: normal;" class="kyc_box">
                        <b>Address</b><br>
                        <?= $address2 ?>
                    </div>

                </div>
                <div class="aadhaar-bottom">
                    <span>
                        <img src="https://upload.wikimedia.org/wikipedia/commons/5/55/Emblem_of_India.svg" height="18">
                        Verified via DigiLocker
                    </span>
                    <div class="qr">▦▦</div>
                </div>

            </div>

            <!-- PAN -->
            <div class="kyc-card pan-card">
                <div class="kyc-top" style="display:flex;justify-content:space-between;align-items:center;">

                    <span style="display:flex;align-items:center;gap:8px;">

                        <img src="https://upload.wikimedia.org/wikipedia/commons/thumb/1/13/Logo_of_Income_Tax_Department_India.png/250px-Logo_of_Income_Tax_Department_India.png"
                            style="height:22px;">

                        <span>PAN Card</span>

                    </span>

                    <span class="verified">✔ Digilocker Verified</span>

                </div>

                <div class="pan-main">
                    <div>
                        <small>PAN</small>
                        <p><?= $panMasked2 ?></p>
                    </div>

                    <div>
                        <small>Name</small>
                        <p><?= $name2 ?></p>
                    </div>

                    <div>
                        <small>DOB</small>
                        <p><?= $dob2 ?></p>
                    </div>
                </div>
            </div>
            <div class="aadhaar-bottom">
                <span>
                    <img src="https://upload.wikimedia.org/wikipedia/commons/5/55/Emblem_of_India.svg" height="18">
                    Verified via DigiLocker
                </span>
                <div class="qr">▦▦</div>

            </div>



            <!-- BUTTONS -->
            <div class="kyc-btn-group">

                <?php if (!$isLocked2): ?>
                    <button class="kyc-btn-secondary" onclick="resetKYCadn()">
                        Not You?
                    </button>
                <?php endif; ?>

                <button class="kyc-btn-primary" onclick="continueKYCadn(<?= $isLocked2 ? 'true' : 'false' ?>)">
                    Continue
                </button>

            </div>

        <?php endif; ?>

    </div>

</div>

<?php if ($fieldhide): ?>
<!-- pan verify 46 -->
<div class="col-md-8 step-section " id="step46">
    <div class="mb-3">
        <span class="back-btn" onclick="goPrev(46)">← Back</span>
    </div>
    <h6 class="text-muted mb-3">Authorized Signatory 2</h6>
    <h2 class="rz-title">Review PAN Name</h2>
    <p class="mb-4 text-muted">
        Ensure PAN details are correct
    </p>
    <hr class="my-4">
    <div class="pan-preview-card">
        <div class="pan-header">
            INCOME TAX DEPARTMENT
            <span>GOVERNMENT OF INDIA</span>
        </div>
        <div class="pan-name" id="preview_pan_adn_name">
            —
        </div>
        <div class="pan-number">
            Permanent Account Number
            <br>
            <strong id="preview_pan_adn_number"></strong>
        </div>
    </div>
    <div class="d-flex gap-3 mt-5">
        <button class="btn btn-light border flex-fill" onclick="goPrev(46)">
            Edit PAN
        </button>
        <button class="btn btn-primary flex-fill" onclick="confirmPanAdnName()">
            Yes, Confirm
        </button>
    </div>
</div>

<!-- aadhaar number 47-->
<div class="col-md-8 step-section " id="step47">
    <div class="mb-3">
        <span class="back-btn" onclick="goPrev(47)">← Back</span>
    </div>
    <h6 class="text-muted mb-3">Authorized Signatory 2</h6>
    <h2 class="rz-title">Enter Aadhaar Number</h2>
    <p class="mb-4 text-muted">
        We will verify Aadhaar of Authorized Director 2 using OTP.
    </p>
    <hr class="my-4">
    <label class="form-label">Aadhaar Number</label>
    <input type="text" class="form-control" name="aadhaarnumberadn" id="aadhaarnumberadn" maxlength="12"
        placeholder="Enter 12-digit Aadhaar number" value="<?= $appData['aadhaarnumberadn'] ?>"
        oninput="this.value=this.value.replace(/[^0-9]/g,'')" onblur="validateAadhaar(this,'aadhaarnumberadn-error')">

    <div id="aadhaarnumberadn-error" class="text-danger d-none">
        Please enter a valid 12-digit Aadhaar number.
    </div>
    <div id="aadhaarnumberadn-error2" class="text-danger small d-none"></div>
    <button type="button" class="btn btn-primary im-button" onclick="goNext(47)">
        Continue
    </button>
</div>
<!-- aadhaar verify otp 48 -->
<div class="col-md-8 step-section" id="step48">
    <div class="mb-3">
        <span class="back-btn" onclick="goPrev(48)">← Back</span>
    </div>
    <h6 class="text-muted mb-3">Authorized Signatory 2</h6>
    <h2 class="rz-title">Verify Aadhaar</h2>
    <p class="mb-4 text-muted">
        Enter OTP sent to Aadhaar registered mobile number.
    </p>
    <hr class="my-4">
    <label class="form-label">Enter OTP</label>
    <div class="otp-wrapper">
        <input type="text" maxlength="1" class="otp-aadhaaradn">
        <input type="text" maxlength="1" class="otp-aadhaaradn">
        <input type="text" maxlength="1" class="otp-aadhaaradn">
        <input type="text" maxlength="1" class="otp-aadhaaradn">
        <input type="text" maxlength="1" class="otp-aadhaaradn">
        <input type="text" maxlength="1" class="otp-aadhaaradn">
    </div>
    <div class="mt-2">
        <a href="#" class="otp-resend" onclick="sendAadhaarAdnOtp()">Resend OTP</a>
    </div>
    <button type="button" class="btn btn-primary im-button" onclick="verifyAadhaarAdnOtp()">
        Verify & Continue
    </button>
</div>
<?php endif; ?>


<?php if ($fieldhide): ?>
<!-- signatory 2 -->
<!-- need to add skip button here -->
<!-- pan file -->
<div class="col-md-8 step-section " id="step49">
    <div class="mb-3">
        <span class="back-btn" onclick="goPrev(49)">← Back</span>
    </div>
    <h6 class="text-muted mb-3">Authorized Signatory 2</h6>
    <h2 class="rz-title">Upload PAN Card</h2>
    <p class="text-muted mb-4">
        Upload PAN card of Authorized Director 2.
    </p>
    <hr class="my-4">
    <label class="form-label">PAN Card</label>
    <div class="upload-box" id="panadnUploadBox">
        <input type="file" id="personalpanadnfile" name="personalpanadnfile" accept=".pdf,.jpeg,.jpg,.png,.webp" hidden
            onchange="previewAndUpload(this,'personalpanadnfilepreview','personalpanadnfile')">
        <p class="upload-text">
            Drag files here or
            <span class="upload-link" onclick="document.getElementById('personalpanadnfile').click()">
                Upload
            </span>
        </p>
    </div>
    <div id="personalpanadnfilepreview" class="file-preview">
        <?php
        if (!empty($docData['personalpanadnfile'])) {
            $ext = strtolower(pathinfo($docData['personalpanadnfile'], PATHINFO_EXTENSION));
            if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'])) {
                ?>
                <img src="<?= $docData['personalpanadnfile'] ?>">
                <div><?= basename($docData['personalpanadnfile']) ?></div>
                <?php
            } else {
                ?>
                <div>
                    📄 <a href="<?= $docData['personalpanadnfile'] ?>" target="_blank">
                        View Document
                    </a>
                </div>
                <?php
            }
        }
        ?>
    </div>
    <div id="PanadnMsg" class="text-danger small mt-2"></div>
    <button class="btn btn-primary im-button" onclick="goNext(49)">
        Continue
    </button>
</div>
<?php endif; ?>


<?php if ($fieldhide): ?>
<!-- aadhaar file 2 50-->
<div class="col-md-8 step-section" id="step50">
    <div class="mb-3">
        <span class="back-btn" onclick="goPrev(50)">← Back</span>
    </div>
    <h6 class="text-muted mb-3">Authorized Signatory 2</h6>
    <h2 class="rz-title">Upload Aadhaar Card</h2>
    <p class="text-muted mb-4">
        Upload Aadhaar card of Authorized Director 2.
    </p>
    <hr class="my-4">
    <label class="form-label">Aadhaar Card</label>
    <div class="upload-box" id="aadhaaradnUploadBox">
        <input type="file" id="aadhaaradnfile" name="aadhaaradnfile" accept=".pdf,.jpeg,.jpg,.png,.webp" hidden
            onchange="previewAndUpload(this,'aadhaaradnfilepreview','aadhaaradnfile')">
        <p class="upload-text">
            Drag files here or
            <span class="upload-link" onclick="document.getElementById('aadhaaradnfile').click()">
                Upload
            </span>
        </p>
    </div>
    <div id="aadhaaradnfilepreview" class="file-preview">
        <?php
        if (!empty($docData['aadhaaradnfile'])) {
            $ext = strtolower(pathinfo($docData['aadhaaradnfile'], PATHINFO_EXTENSION));
            if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'])) {
                ?>
                <img src="<?= $docData['aadhaaradnfile'] ?>">
                <div><?= basename($docData['aadhaaradnfile']) ?></div>
                <?php
            } else {
                ?>
                <div>
                    📄 <a href="<?= $docData['aadhaaradnfile'] ?>" target="_blank">
                        View Document
                    </a>
                </div>
                <?php
            }
        }
        ?>
    </div>
    <div id="AadhaaradnMsg" class="text-danger small mt-2"></div>
    <button class="btn btn-primary im-button" onclick="goNext(50)">
        Continue
    </button>
</div>
<?php endif; ?>

<?php if ($fieldhide): ?>
<!-- upload photo & signature -->
<div class="col-md-8 step-section " id="step52">

    <div class="mb-3">
        <span class="back-btn" onclick="goPrev(52)">← Back</span>
    </div>

    <h6 class="text-muted mb-3">Authorized Signatory 2</h6>
    <h2 class="rz-title">Upload Photo & Signature</h2>

    <p class="text-muted mb-4">
        Upload a clear photo and signature of Authorized Director 2.
    </p>

    <hr class="my-4">


    <!-- PHOTO -->

    <label class="form-label">Photo</label>

    <div class="upload-box" id="photoadnUploadBox">

        <input type="file" id="signatoryphotoadnfile" name="signatoryphotoadnfile" accept=".jpeg,.jpg,.png,.webp" hidden
            onchange="previewAndUpload(this,'signatoryphotoadnfilepreview','signatoryphotoadnfile')">

        <p class="upload-text">
            Drag files here or
            <span class="upload-link" onclick="document.getElementById('signatoryphotoadnfile').click()">
                Upload
            </span>
        </p>

    </div>


    <div id="signatoryphotoadnfilepreview" class="file-preview">

        <?php
        if (!empty($docData['signatoryphotoadnfile'])) {

            $ext = strtolower(pathinfo($docData['signatoryphotoadnfile'], PATHINFO_EXTENSION));

            if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'])) { ?>

                <img src="<?= $docData['signatoryphotoadnfile'] ?>">
                <div><?= basename($docData['signatoryphotoadnfile']) ?></div>

            <?php } else { ?>

                <div>📄 <a href="<?= $docData['signatoryphotoadnfile'] ?>" target="_blank">View Document</a></div>

            <?php }
        } ?>

    </div>

    <div id="signatoryphotoadnMsg" class="text-danger small mt-2"></div>


    <hr class="my-4">


    <!-- SIGNATURE -->

    <label class="form-label">Signature</label>

    <div class="upload-box" id="signatureadnUploadBox">

        <input type="file" id="signatorysignadnfile" name="signatorysignadnfile" accept=".jpeg,.jpg,.png,.webp" hidden
            onchange="previewAndUpload(this,'signatorysignadnfilepreview','signatorysignadnfile')">

        <p class="upload-text">
            Drag files here or
            <span class="upload-link" onclick="document.getElementById('signatorysignadnfile').click()">
                Upload
            </span>
        </p>

    </div>


    <div id="signatorysignadnfilepreview" class="file-preview">

        <?php
        if (!empty($docData['signatorysignadnfile'])) {

            $ext = strtolower(pathinfo($docData['signatorysignadnfile'], PATHINFO_EXTENSION));

            if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'])) { ?>

                <img src="<?= $docData['signatorysignadnfile'] ?>">
                <div><?= basename($docData['signatorysignadnfile']) ?></div>

            <?php } else { ?>

                <div>📄 <a href="<?= $docData['signatorysignadnfile'] ?>" target="_blank">View Document</a></div>

            <?php }
        } ?>

    </div>

    <div id="signatorysignadnMsg" class="text-danger small mt-2"></div>


    <button class="btn btn-primary im-button mt-4" onclick="goNext(52)">
        Continue
    </button>

</div>
<?php endif; ?>

<?php if ($fieldhide): ?>
<!-- photo file auth 2 52-->
<!-- <div class="col-md-8 step-section" id="step52">
    <div class="mb-3">
        <span class="back-btn" onclick="goPrev(52)">← Back</span>
    </div>
    <h2 class="rz-title">Upload Your Photo</h2>
    <p class="text-muted mb-4">
        Upload a clear passport-size photo of Authorized Director 2.
    </p>
    <hr class="my-4">
    <label class="form-label">Photo</label>
    <div class="upload-box" id="photoadnUploadBox">
        <input type="file" id="signatoryphotoadnfile" name="signatoryphotoadnfile" accept=".jpeg,.jpg,.png,.webp" hidden
            onchange="previewAndUpload(this,'signatoryphotoadnfilepreview','signatoryphotoadnfile')">
        <p class="upload-text">
            Drag files here or
            <span class="upload-link" onclick="document.getElementById('signatoryphotoadnfile').click()">
                Upload
            </span>
        </p>
    </div>
    <div id="signatoryphotoadnfilepreview" class="file-preview">
       
    </div>
    <div id="signatoryphotoadnMsg" class="text-danger small mt-2"></div>
    <button class="btn btn-primary im-button" onclick="goNext(52)">
        Continue
    </button>
</div> -->

<!-- sign file auth 53 -->
<!-- <div class="col-md-8 step-section " id="step53">
    <div class="mb-3">
        <span class="back-btn" onclick="goPrev(53)">← Back</span>
    </div>
    <h2 class="rz-title">Upload Your Signature</h2>
    <p class="text-muted mb-4">
        Upload a clear signature of Authorized Director 2.
    </p>
    <hr class="my-4">
    <label class="form-label">Signature</label>
    <div class="upload-box" id="signatureadnUploadBox">
        <input type="file" id="signatorysignadnfile" name="signatorysignadnfile" accept=".jpeg,.jpg,.png,.webp" hidden
            onchange="previewAndUpload(this,'signatorysignadnfilepreview','signatorysignadnfile')">
        <p class="upload-text">
            Drag files here or
            <span class="upload-link" onclick="document.getElementById('signatorysignadnfile').click()">
                Upload
            </span>
        </p>
    </div>
    <div id="signatorysignadnfilepreview" class="file-preview">
        <?php
        if (!empty($docData['signatorysignadnfile'])) {
            $ext = strtolower(pathinfo($docData['signatorysignadnfile'], PATHINFO_EXTENSION));
            if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'])) { ?>
                <img src="<?= $docData['signatorysignadnfile'] ?>">
                <div><?= basename($docData['signatorysignadnfile']) ?></div>
            <?php } else { ?>
                <div>📄 <a href="<?= $docData['signatorysignadnfile'] ?>" target="_blank">View Document</a></div>
            <?php }
        }
        ?>
    </div>
    <div id="signatorysignadnMsg" class="text-danger small mt-2"></div>
    <button class="btn btn-primary im-button" onclick="goNext(53)">
        Continue
    </button>
</div> -->

<?php endif; ?>