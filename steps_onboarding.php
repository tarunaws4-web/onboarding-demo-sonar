  <!-- STEP 1 -->
        <div class="col-md-6 step-section active" id="step1">

            <div class="mb-3">
                <span class="back-btn d-none" onclick="goBack(1)">
                    ← Back
                </span>
            </div>

            <h2 class="rz-title">Verify your Contact Details</h2>
            <p class="mb-4 text-muted ">We require this to verify your identity. Your details will remain safe.</p>
            <hr class="my-4">
            <label class="form-label">Email ID</label>
            <input type="email" class="form-control" id="personalemail" name="personalemail"
                onblur="validateEmail(this, 'personalemail-error', 'personalemailvalue')" placeholder="name@example.com"
                value="<?= $appData['personalemail'] ?>">
            <div id="personalemail-error" class="text-danger mt-1 d-none">
                Please enter a valid email address
            </div>
            <button type="button" style="box-shadow: 0 0.5rem 1rem rgba(13, 110, 253, 0.3); width:100%; "
                class="btn btn-primary im-button" onclick="saveAndNext(1,2)">Next</button>
        </div>

        <!-- STEP 2 -->
        <div class="col-md-6 step-section" id="step2">
            <div class="mb-3">
                <span class="back-btn" onclick="goBack(1)">← Back</span>
            </div>

            <h2 class="rz-title">Verify your Contact Details</h2>
            <p class="mb-4 text-muted">
                We require this to verify your identity. Your details will remain safe.
            </p>
            <hr class="my-4">
            <label class="form-label">Enter OTP</label>
            <div class="otp-wrapper">
                <input type="text" maxlength="1" class="otp-input">
                <input type="text" maxlength="1" class="otp-input">
                <input type="text" maxlength="1" class="otp-input">
                <input type="text" maxlength="1" class="otp-input">
                <input type="text" maxlength="1" class="otp-input">
                <input type="text" maxlength="1" class="otp-input">
            </div>
            <div class="mt-2">
                <a href="#" class="otp-resend">Resend OTP</a>
            </div>
            <button type="button" class="btn btn-primary im-button " onclick="verifyOTP()">
                Continue
            </button>
        </div>

        <!-- STEP 3 phone -->

        <div class="col-md-6 step-section" id="step3">
            <div class="mb-3">
                <span class="back-btn" onclick="goBack(2)">
                    ← Back
                </span>
            </div>
            <h2 class="rz-title">Add your Phone Number</h2>
            <p class="mb-4 text-muted">
                We require this to verify your identity. Your details will remain safe.
            </p>
            <hr class="my-4">
            <label class="form-label">Mobile Number</label>
            <div class="input-group">
                <span class="input-group-text bg-light text-muted" style="font-weight:500;">
                    +91
                </span>
                <input type="text" class="form-control" name="number" id="number" placeholder="9876543210"
                    maxlength="10" onblur="validatePhone(this,'number-error','numbervalue')"
                    value="<?= $appData['number'] ?>">
            </div>
            <div id="number-error" class="text-danger small d-none">
                ❌ Enter valid 10-digit mobile number
            </div>
            <button type="button" style="box-shadow:0 0.5rem 1rem rgba(13,110,253,.3); width:100%;"
                class="btn btn-primary im-button" onclick="saveAndNext(3,4)">
                Next
            </button>
        </div>

        <!-- STEP 4 phone otp -->
        <div class="col-md-6 step-section" id="step4">
            <div class="mb-3">
                <span class="back-btn" onclick="goBack(3)">← Back</span>
            </div>

            <h2 class="rz-title">Verify your Phone Number</h2>
            <p class="mb-4 text-muted">
                We require this to verify your identity. Your details will remain safe.
            </p>
            <hr class="my-4">
            <label class="form-label">Enter OTP</label>
            <div class="otp-wrapper">
                <input type="text" maxlength="1" class="otp-phoneinput">
                <input type="text" maxlength="1" class="otp-phoneinput">
                <input type="text" maxlength="1" class="otp-phoneinput">
                <input type="text" maxlength="1" class="otp-phoneinput">
                <input type="text" maxlength="1" class="otp-phoneinput">
                <input type="text" maxlength="1" class="otp-phoneinput">
            </div>
            <div class="mt-2">
                <a href="#" class="otp-resend">Resend OTP</a>
            </div>
            <button type="button" class="btn btn-primary im-button " onclick="verifyphoneOTP()">
                Continue
            </button>
        </div>

        <!-- STEP 5 website-->
        <div class="col-md-6 step-section" id="step5">
            <div class="mb-3">
                <span class="back-btn" onclick="goBack(4)">← Back</span>
            </div>
            <h2 class="rz-title">Accept Payments on</h2>
            <p class="mb-4 text-muted">
                Tell us where customers will make payments.
            </p>
            <hr class="my-4">

            <!-- Website -->
            <label class="form-label">Website</label>
            <input type="text" class="form-control mb-3" id="url" placeholder="https://example.com"
                value="<?= $appData['url'] ?>">
            <!-- Android -->
            <label class="form-label">Android App URL</label>
            <input type="text" class="form-control mb-3" id="appurl1"
                placeholder="https://play.google.com/store/apps/..." value="<?= $appData['appurl1'] ?? '' ?>">
            <!-- iOS -->
            <label class="form-label">iOS App URL</label>
            <input type="text" class="form-control mb-3" id="appurl2" placeholder="https://apps.apple.com/..."
                value="<?= $appData['appurl2'] ?? '' ?>">
            <!-- Other -->
            <label class="form-label">Other Link (Instagram / WhatsApp / etc)</label>
            <input type="text" class="form-control" id="otherurl" placeholder="https://..."
                value="<?= $appData['otherurl'] ?? '' ?>">
            <button type="button" class="btn btn-primary im-button mt-4" onclick="savePlatformLinks()">
                Continue
            </button>
        </div>
        <!-- step 6 name-->
        <div class="col-md-6 step-section" id="step6">
            <div class="mb-3">
                <span class="back-btn" onclick="goBack(5)">← Back</span>
            </div>
            <h2 class="rz-title">Add your Name</h2>

            <p class="mb-4 text-muted">
                Let us know the name of the person who'll be completing the onboarding
            </p>
            <hr class="my-4">
            <label class="form-label">applicant Name</label>
            <input type="text" class="form-control" id="applicantname" name="applicantname"
                placeholder="Add your name here" value="<?= $appData['applicantname'] ?>">
            <button type="button" class="btn btn-primary im-button" onclick="saveAndNext(6,7)">
                Continue
            </button>
        </div>
        <!-- step 7 for confirm and save-->
        <div class="col-md-6 step-section" id="step7">
            <div class="mb-3">
                <span class="back-btn" onclick="goBack(6)">← Back</span>
            </div>
            <h2 class="rz-title">Review / Edit</h2>
            <h4 class="text-muted mb-4">Basic details</h4>
            <hr>
            <!-- EMAIL -->
            <div class="review-item">
                <div>
                    <label class="review-label">Verify your Email Details</label>
                    <div class="review-value" id="preview_personalemail">
                        <?= $appData['personalemail'] ?>
                    </div>
                </div>
                <a href="javascript:void(0)" onclick="goBack(1)">
                    ✏
                </a>
            </div>
            <hr>
            <!-- phone -->
            <div class="review-item">
                <div>
                    <label class="review-label">Verify your Phone Details</label>
                    <div class="review-value" id="preview_businessnumber">
                        <?= $appData['businessnumber'] ?>
                    </div>
                </div>
                <a href="javascript:void(0)" onclick="goBack(3)">
                    ✏
                </a>
            </div>
            <hr>
            <!-- NAME -->
            <div class="review-item">
                <div>
                    <label class="review-label">Add your Name</label>
                    <div class="review-value" id="preview_applicantname">
                        <?= $appData['applicantname'] ?>
                    </div>
                </div>
                <a href="javascript:void(0)" onclick="goBack(6)">
                    ✏
                </a>
            </div>

            <!-- PLATFORM LINKS -->
            <hr>
            <div class="review-item">
                <div>
                    <label class="review-label">Website</label>
                    <div class="review-value" id="preview_url">
                        <?= !empty($appData['url']) ? $appData['url'] : "Not Provided" ?>
                    </div>
                </div>
                <a href="javascript:void(0)" onclick="goBack(5)">✏</a>
            </div>

            <hr>
            <div class="review-item">
                <div>
                    <label class="review-label">Android App</label>
                    <div class="review-value" id="preview_appurl1">
                        <?= !empty($appData['appurl1']) ? $appData['appurl1'] : "Not Provided" ?>
                    </div>
                </div>
                <a href="javascript:void(0)" onclick="goBack(5)">✏</a>
            </div>

            <hr>
            <div class="review-item">
                <div>
                    <label class="review-label">iOS App</label>
                    <div class="review-value" id="preview_appurl2">
                        <?= !empty($appData['appurl2']) ? $appData['appurl2'] : "Not Provided" ?>
                    </div>
                </div>
                <a href="javascript:void(0)" onclick="goBack(5)">✏</a>
            </div>

            <hr>
            <div class="review-item">
                <div>
                    <label class="review-label">Other Platform</label>
                    <div class="review-value" id="preview_otherurl">
                        <?= !empty($appData['otherurl']) ? $appData['otherurl'] : "Not Provided" ?>
                    </div>
                </div>
                <a href="javascript:void(0)" onclick="goBack(5)">✏</a>
            </div>

            <button type="button" class="btn btn-primary im-button mt-4" onclick="nextStepUI(8)">
                Save & Continue
            </button>
        </div>
        <!-- step 8 select business type-->
        <div class="col-md-6 step-section" id="step8">
            <div class="mb-3">
                <span class="back-btn" onclick="goBack(7)">← Back</span>
            </div>
            <h2 class="rz-title text-left">Select your Business Type</h2>
            <p class="text-muted text-left mb-4">
                Choose the category that best describes your business
            </p>
            <hr>
            <!-- hidden field -->
            <input type="hidden" id="entity" value="<?= $appData['entity'] ?>">
            <div class="business-grid">
                <?php
                    /* ⚙️ Entity list driven by admin Settings → Entity Types */
                    require_once __DIR__ . '/lib/settings_helper.php';
                    $__se_enabled = settings_enabled_entities();
                    if (empty($__se_enabled)) {
                        $__se_enabled = ['Public Ltd','Pvt Ltd','Partnership','LLP','Proprietorship'];
                    }
                    /* Maps settings-key → form-value (kept exactly as the DB has stored them historically) + label + next-step */
                    $__se_map = [
                        'Public Ltd'     => ['Public Ltd.',     'Public Limited',            8],
                        'Pvt Ltd'        => ['Pvt. Ltd.',       'Pvt Ltd.',                  8],
                        'Partnership'    => ['Partnership',     'Partnership',               8],
                        'LLP'            => ['LLP',             'LLP',                       8],
                        'Proprietorship' => ['Proprietorship',  'Individual / Proprietorship', 9],
                        'OPC'            => ['OPC',             'One Person Company',        8],
                        'HUF'            => ['HUF',             'HUF',                       8],
                        'Trust'          => ['Trust',           'Trust',                     8],
                        'Society'        => ['Society',         'Society',                   8],
                    ];
                    foreach ($__se_enabled as $__ent) {
                        if (!isset($__se_map[$__ent])) continue;
                        list($__val, $__label, $__nextStep) = $__se_map[$__ent];
                        $__valEsc   = htmlspecialchars($__val, ENT_QUOTES);
                        $__labelEsc = htmlspecialchars($__label);
                        echo '<button class="biz-btn" data-value="' . $__valEsc . '" onclick="selectEntity(this,\'' . $__valEsc . '\',' . (int)$__nextStep . ')">' . $__labelEsc . '</button>';
                    }
                ?>
            </div>
        </div>

        <!-- business details -->
        <!-- signatory details personal 1-->

        <!-- personal 9 pan -->
        <div class="col-md-6 step-section" id="step9">
            <div class="mb-3">
                <span class="back-btn" onclick="goBack(8)">← Back</span>
            </div>
            <h2 class="rz-title">Enter your PAN Number</h2>
            <p class="mb-4 text-muted">
                We will use this PAN to verify your identity and fetch your business details.
            </p>
            <hr class="my-4">
            <div class="col-md-12">
                <label class="form-label">PAN Number</label>
                <input type="text" class="form-control" name="pannumber" id="pannumber" maxlength="10"
                    placeholder="ABCDE1234F" value="<?= $appData['pannumber'] ?>"
                    oninput="this.value=this.value.toUpperCase()"
                    onblur="validatePAN(this,'error-pannumber','pannumbervalue')">
                <div class="text-danger mt-1 d-none" id="error-pannumber">
                    Invalid PAN format (e.g., AAAAA9999A)
                </div>
            </div>
            <button type="button" class="btn btn-primary im-button" onclick="savePanAndNext()">
                Continue
            </button>
        </div>

        <!-- step 10 pan verify -->
        <div class="col-md-6 step-section" id="step10">
            <div class="mb-3">
                <span class="back-btn" onclick="goBack(9)">← Back</span>
            </div>
            <h2 class="rz-title">Review your Personal PAN Name</h2>
            <p class="mb-4 text-muted">
                Ensure your PAN details are correct
            </p>
            <hr class="my-4">
            <!-- PAN Card Preview -->
            <div class="pan-preview-card">
                <div class="pan-header">
                    INCOME TAX DEPARTMENT
                    <span>GOVERNMENT OF INDIA</span>
                </div>
                <div class="pan-name" id="preview_pan_name">
                    <?= $appData['businessname'] ?>
                </div>
                <div class="pan-number">
                    Permanent Account Number
                    <br>
                    <strong id="preview_pan_number"></strong>
                </div>
            </div>
            <div class="d-flex gap-3 " style="margin-top: 140px;">
                <button class="btn btn-light border flex-fill" onclick="goBack(9)">
                    Edit PAN
                </button>
                <button class="btn btn-primary flex-fill" onclick="confirmPANName()">
                    Yes, Confirm
                </button>
            </div>
        </div>

        <!-- aadhaar card 12-->
        <!-- STEP 11 -->

        <div class="col-md-6 step-section" id="step11">
            <div class="mb-3">
                <span class="back-btn" onclick="goBack(10)">← Back</span>
            </div>
            <h2 class="rz-title">Enter your Aadhaar Number</h2>
            <p class="mb-4 text-muted">
                We will verify your Aadhaar number using OTP.
            </p>
            <hr class="my-4">
            <div class="col-md-12">
                <label class="form-label">Aadhaar Number</label>
                <input type="text" class="form-control" name="aadhaarnumber" id="aadhaarnumber"
                    placeholder="Enter 12-digit Aadhaar number" maxlength="12" value="<?= $appData['aadhaarnumber'] ?>"
                    oninput="this.value=this.value.replace(/[^0-9]/g,'')"
                    onblur="validateAadhaar(this,'aadhaarnumber-error')">
                <div id="aadhaarnumber-error" class="text-danger d-none">
                    Please enter a valid 12-digit Aadhaar number.
                </div>
            </div>
            <button type="button" class="btn btn-primary im-button" onclick="saveAndNext(11,12)">
                Continue
            </button>
        </div>

        <!-- step 12 for otp verify -->
        <!-- STEP 12 -->

        <div class="col-md-6 step-section" id="step12">
            <div class="mb-3">
                <span class="back-btn" onclick="goBack(11)">← Back</span>
            </div>
            <h2 class="rz-title">Verify Aadhaar</h2>
            <p class="mb-4 text-muted">
                Enter the OTP sent to your Aadhaar registered mobile number.
            </p>
            <hr class="my-4">
            <label class="form-label">Enter OTP</label>
            <div class="otp-wrapper">
                <input type="text" maxlength="1" class="otp-inputaadhaar">
                <input type="text" maxlength="1" class="otp-inputaadhaar">
                <input type="text" maxlength="1" class="otp-inputaadhaar">
                <input type="text" maxlength="1" class="otp-inputaadhaar">
                <input type="text" maxlength="1" class="otp-inputaadhaar">
                <input type="text" maxlength="1" class="otp-inputaadhaar">
            </div>
            <div class="mt-2">
                <a href="#" class="otp-resend">Resend OTP</a>
            </div>
            <button type="button" class="btn btn-primary im-button" onclick="verifyAadhaarOTP()">
                Verify & Continue
            </button>
        </div>

        <!-- step 13 business-category  -->
        <div class="col-md-6 step-section" id="step13">
            <div class="mb-3"><span class="back-btn" onclick="goBack(12)">← Back</span></div>
            <h2 class="rz-title">Select your Business Category</h2>
            <p class="text-muted mb-3">Choose the category that best describes your business.</p>
            <hr>

            <input type="hidden" id="businesscategory" value="<?= $appData['businesscategory'] ?>">
            <input type="hidden" id="businesssubcategory" value="<?= $appData['businesssubcategory'] ?>">

            <div id="category-list" class="chip-wrap"></div>

            <div id="subcategory-box" style="display:none;margin-top:20px">
                <label class="form-label">Business Sub-Category</label>
                <div id="subcategory-list" class="chip-wrap"></div>
            </div>

            <button class="btn btn-primary im-button" onclick="saveBusinessCategory()">Continue</button>
        </div>

        <!-- authorised signatory 2 -->

        <!-- name 40 -->
        <div class="col-md-6 step-section " id="step40">
            <div class="mb-3">
                <span class="back-btn" onclick="goBack(39)">← Back</span>
            </div>
            <h2 class="rz-title">Authorized Director 2</h2>
            <p class="text-muted mb-4">
                Add details of the second authorized director (optional).
            </p>
            <hr class="my-4">
            <h6 class="text-primary mb-3">Authorized Director 2 (If any)</h6>
            <div class="col-md-12 mb-3">
                <label class="form-label">Full Name</label>
                <input type="text" class="form-control" id="fullnameadn" name="fullnameadn"
                    value="<?= $appData['fullnameadn'] ?>" placeholder="Enter full name"
                    onblur="setPreviewValue(this,'fullnameadnvalue')">
            </div>
            <div class="d-flex gap-2 ">
                <!-- Skip -->
                <button type="" class="btn btn-light im-skip" onclick="nextStepUI(14)">
                    Skip
                </button>
                <!-- Continue -->
                <button type="button" class="btn btn-primary im-button" onclick="saveAndNext(40,41)">
                    Continue
                </button>
            </div>
        </div>
        <!-- mobile 41-->
        <div class="col-md-6 step-section " id="step41">
            <div class="mb-3">
                <span class="back-btn" onclick="goBack(40)">← Back</span>
            </div>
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
                <input type="text" class="form-control" name="numberadn" id="numberadn" placeholder="9876543210"
                    maxlength="10" onblur="validatePhone(this,'numberadn-error','numberadnvalue')"
                    value="<?= $appData['numberadn'] ?>">
            </div>
            <div id="numberadn-error" class="text-danger small d-none">
                Enter valid 10-digit mobile number
            </div>
            <button type="button" class="btn btn-primary im-button" onclick="nextStepUI(42);">
                Next
            </button>
        </div>
        <!-- verify otp 42 -->
        <div class="col-md-6 step-section " id="step42">
            <div class="mb-3">
                <span class="back-btn" onclick="goBack(41)">← Back</span>
            </div>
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
        <!-- Email  43-->
        <div class="col-md-6 step-section " id="step43">
            <div class="mb-3">
                <span class="back-btn" onclick="goBack(42)">← Back</span>
            </div>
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
            <button type="button" class="btn btn-primary im-button" onclick="nextStepUI(44);">
                Next
            </button>
        </div>
        <!-- verify email otp 44 -->
        <div class="col-md-6 step-section" id="step44">
            <div class="mb-3">
                <span class="back-btn" onclick="goBack(43)">← Back</span>
            </div>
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
        <!-- pan 45 -->
        <div class="col-md-6 step-section " id="step45">
            <div class="mb-3">
                <span class="back-btn" onclick="goBack(44)">← Back</span>
            </div>
            <h2 class="rz-title">Enter PAN Number</h2>
            <p class="mb-4 text-muted">
                Enter PAN of Authorized Director 2 to verify identity.
            </p>
            <hr class="my-4">
            <label class="form-label">PAN Number</label>
            <input type="text" class="form-control" name="pannumberadn" id="pannumberadn" maxlength="10"
                placeholder="ABCDE1234F" value="<?= $appData['pannumberadn'] ?>"
                oninput="this.value=this.value.toUpperCase()"
                onblur="validatePAN(this,'error-pannumberadn','pannumberadnvalue')">

            <div class="text-danger mt-1 d-none" id="error-pannumberadn">
                Invalid PAN format (e.g., AAAAA9999A)
            </div>
            <button type="button" class="btn btn-primary im-button" onclick="nextStepUI(46)">
                Continue
            </button>
        </div>
        <!-- pan verify 46 -->
        <div class="col-md-6 step-section " id="step46">
            <div class="mb-3">
                <span class="back-btn" onclick="goBack(45)">← Back</span>
            </div>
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
                <button class="btn btn-light border flex-fill" onclick="goBack(45)">
                    Edit PAN
                </button>
                <button class="btn btn-primary flex-fill" onclick="confirmPanAdnName()">
                    Yes, Confirm
                </button>
            </div>
        </div>
        <!-- aadhaar number 47-->
        <div class="col-md-6 step-section " id="step47">
            <div class="mb-3">
                <span class="back-btn" onclick="goBack(46)">← Back</span>
            </div>
            <h2 class="rz-title">Enter Aadhaar Number</h2>
            <p class="mb-4 text-muted">
                We will verify Aadhaar of Authorized Director 2 using OTP.
            </p>
            <hr class="my-4">
            <label class="form-label">Aadhaar Number</label>
            <input type="text" class="form-control" name="aadhaarnumberadn" id="aadhaarnumberadn" maxlength="12"
                placeholder="Enter 12-digit Aadhaar number" value="<?= $appData['aadhaarnumberadn'] ?>"
                oninput="this.value=this.value.replace(/[^0-9]/g,'')"
                onblur="validateAadhaar(this,'aadhaarnumberadn-error')">

            <div id="aadhaarnumberadn-error" class="text-danger d-none">
                Please enter a valid 12-digit Aadhaar number.
            </div>
            <button type="button" class="btn btn-primary im-button" onclick="nextStepUI(48)">
                Continue
            </button>
        </div>

        <!-- aadhaar verify otp 48 -->

        <div class="col-md-6 step-section" id="step48">
            <div class="mb-3">
                <span class="back-btn" onclick="goBack(47)">← Back</span>
            </div>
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




        <!-- upload documents -->

        <!-- step 14 aadhar upload -->
        <div class="col-md-6 step-section" id="step14">
            <div class="mb-3">
                <span class="back-btn" onclick="goBack(13)">← Back</span>
            </div>
            <h2 class="rz-title">Upload your Aadhaar Card</h2>
            <p class="text-muted mb-4">
                This is a regulatory requirement. Your document will be securely stored.
            </p>
            <hr class="my-4">
            <label class="form-label">Aadhaar Card</label>
            <div class="upload-box" id="aadhaarUploadBox">
                <input type="file" id="aadhaarfile" name="aadhaarfile" accept=".pdf,.jpeg,.jpg,.png,.webp" hidden
                    onchange="previewAndUpload(this,'aadhaarpreview','aadhaarfile')">
                <p class="upload-text">
                    Drag files here or
                    <span class="upload-link" onclick="document.getElementById('aadhaarfile').click()">Upload</span>
                </p>
            </div>
            <div id="aadhaarpreview" class="file-preview">
                <?php if (!empty($docData['aadhaarfile'])) {
                    $ext = strtolower(pathinfo($docData['aadhaarfile'], PATHINFO_EXTENSION));
                    if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'])) { ?>
                        <img src="<?= $docData['aadhaarfile'] ?>">
                        <div><?= basename($docData['aadhaarfile']) ?></div>
                    <?php } else { ?>
                        <div>📄 <a href="<?= $docData['aadhaarfile'] ?>" target="_blank">View Document</a></div>
                    <?php }
                } ?>
            </div>
            <div id="AadhaarMsg" class="text-danger small mt-2"></div>
            <button class="btn btn-primary im-button mt-4" onclick="nextStepUI(15)">
                Continue
            </button>
        </div>

        <!-- step 15 pan upload -->
        <div class="col-md-6 step-section" id="step15">
            <div class="mb-3"><span class="back-btn" onclick="goBack(14)">← Back</span></div>
            <h2 class="rz-title">Upload your PAN Card</h2>
            <p class="text-muted mb-4">This document is required to verify your identity.</p>
            <hr class="my-4">
            <label class="form-label">PAN Card</label>
            <div class="upload-box" id="panUploadBox">
                <input type="file" id="personalpanfile" name="personalpanfile" accept=".pdf,.jpeg,.jpg,.png,.webp"
                    hidden onchange="previewAndUpload(this,'panpreview','personalpanfile')">
                <p class="upload-text">
                    Drag files here or
                    <span class="upload-link" onclick="document.getElementById('personalpanfile').click()">Upload</span>
                </p>
            </div>
            <div id="panpreview" class="file-preview">
                <?php if (!empty($docData['personalpanfile'])) {
                    $ext = strtolower(pathinfo($docData['personalpanfile'], PATHINFO_EXTENSION));
                    if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'])) { ?>
                        <img src="<?= $docData['personalpanfile'] ?>">
                        <div><?= basename($docData['personalpanfile']) ?></div>
                    <?php } else { ?>
                        <div>📄 <a href="<?= $docData['personalpanfile'] ?>" target="_blank">View Document</a></div>
                    <?php }
                } ?>
            </div>
            <div id="PanMsg" class="text-danger small mt-2"></div>
            <button class="btn btn-primary im-button" onclick="nextStepUI(16)">Continue</button>
        </div>

        <!-- step 16 address file -->
        <div class="col-md-6 step-section" id="step16">
            <div class="mb-3"><span class="back-btn" onclick="goBack(15)">← Back</span></div>
            <h2 class="rz-title">Upload your Address Proof</h2>
            <p class="text-muted mb-4">This document helps us verify your residential address.</p>
            <hr class="my-4">
            <label class="form-label fw-semibold">Address Proof</label>
            <div class="upload-box">
                <input type="file" id="addressfile" name="addressfile" accept=".pdf,.jpeg,.jpg,.png,.webp" hidden
                    onchange="previewAndUpload(this,'addressfilepreview','addressfile')">

                <p class="upload-text">
                    Drag files here or
                    <span class="upload-link" onclick="document.getElementById('addressfile').click()">Upload</span>
                </p>
            </div>
            <p style="color:red;font-size:13px;margin-top:10px">
                (Aadhaar Card / Electricity Bill / Telephone Bill / Gas Connection / Water Bill / Voter ID) — Not older
                than 3 months
            </p>
            <div id="addressfilepreview" class="file-preview">
                <?php if (!empty($docData['addressfile'])) {
                    $ext = strtolower(pathinfo($docData['addressfile'], PATHINFO_EXTENSION));
                    if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'])) { ?>
                        <img src="<?= $docData['addressfile'] ?>">
                        <div><?= basename($docData['addressfile']) ?></div>
                    <?php } else { ?>
                        <div>📄 <a href="<?= $docData['addressfile'] ?>" target="_blank">View Document</a></div>
                    <?php }
                } ?>
            </div>
            <div id="AddressMsg" class="text-danger small mt-2"></div>
            <button class="btn btn-primary im-button" onclick="nextStepUI(17)">Continue</button>
        </div>

        <!-- step 17 for photograph -->
        <div class="col-md-6 step-section " id="step17">
            <div class="mb-3"><span class="back-btn" onclick="goBack(16)">← Back</span></div>
            <h2 class="rz-title">Upload Your Photograph</h2>
            <p class="text-muted mb-4">Please upload a clear photo for identity verification.</p>
            <hr class="my-4">
            <label class="form-label fw-semibold">Your Photo</label>
            <div class="upload-box">
                <input type="file" id="photograph" name="photograph" accept=".jpeg,.jpg,.png,.webp" hidden
                    onchange="previewAndUpload(this,'photographpreview','photograph')">
                <p class="upload-text">
                    Drag files here or
                    <span class="upload-link" onclick="document.getElementById('photograph').click()">Upload</span>
                </p>
            </div>
            <div id="photographpreview" class="file-preview">
                <?php if (!empty($docData['photograph'])) {
                    $ext = strtolower(pathinfo($docData['photograph'], PATHINFO_EXTENSION));
                    if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'])) { ?>
                        <img src="<?= $docData['photograph'] ?>">
                        <div><?= basename($docData['photograph']) ?></div>
                    <?php } else { ?>
                        <div>📄 <a href="<?= $docData['photograph'] ?>" target="_blank">View Document</a></div>
                    <?php }
                } ?>
            </div>
            <div id="PhotoMsg" class="text-danger small mt-2"></div>
            <button class="btn btn-primary im-button" onclick="nextStepUI(18)">Continue</button>
        </div>

        <!-- step 18 for signature -->
        <div class="col-md-6 step-section " id="step18">
            <div class="mb-3"><span class="back-btn" onclick="goBack(17)">← Back</span></div>
            <h2 class="rz-title">Upload Your Signature</h2>
            <p class="text-muted mb-4">Please upload your clear signature for verification.</p>
            <hr class="my-4">
            <label class="form-label fw-semibold">Signature</label>

            <div class="upload-box">
                <input type="file" id="signatorysignfile" name="signatorysignfile" accept=".jpeg,.jpg,.png,.webp" hidden
                    onchange="previewAndUpload(this,'signatorysignfilepreview','signatorysignfile')">

                <p class="upload-text">
                    Drag files here or
                    <span class="upload-link"
                        onclick="document.getElementById('signatorysignfile').click()">Upload</span>
                </p>
            </div>
            <div id="signatorysignfilepreview" class="file-preview">
                <?php if (!empty($docData['signatorysignfile'])) {
                    $ext = strtolower(pathinfo($docData['signatorysignfile'], PATHINFO_EXTENSION));
                    if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'])) { ?>
                        <img src="<?= $docData['signatorysignfile'] ?>">
                        <div><?= basename($docData['signatorysignfile']) ?></div>
                    <?php } else { ?>
                        <div>📄 <a href="<?= $docData['signatorysignfile'] ?>" target="_blank">View Document</a></div>
                    <?php }
                } ?>
            </div>
            <div id="signatorysignMsg" class="text-danger small mt-2"></div>
            <button class="btn btn-primary im-button" onclick="nextStepUI(19)">Continue</button>
        </div>

        <!-- bank account step 19-->
        <div class="col-md-6 step-section" id="step19">
            <div class="mb-3"><span class="back-btn" onclick="goBack(18)">← Back</span></div>

            <h2 class="rz-title">Add your Bank Account Details</h2>
            <p class="text-muted mb-4">Settlement will be sent to this account.</p>
            <hr class="my-4">

            <div class="row g-3">

                <div class="col-md-6">
                    <label class="form-label">Account Holder Name</label>
                    <input type="text" class="form-control" id="accountname" value="<?= $appData['accountname'] ?>"
                        onblur="saveField(this)">
                </div>

                <div class="col-md-6">
                    <label class="form-label">Account Number</label>
                    <input type="text" class="form-control" id="accountnumber" placeholder="230000000049"
                        value="<?= $appData['accountnumber'] ?>" onblur="saveField(this)">
                </div>

                <div class="col-md-6">
                    <label class="form-label">IFSC Code</label>
                    <input type="text" class="form-control" id="ifsccode" placeholder="SBIN0001234"
                        value="<?= $appData['ifsccode'] ?>" oninput="this.value=this.value.toUpperCase()"
                        onblur="fetchIFSC(this)">
                    <p class="text-danger" id="ifscerror"></p>
                    <p class="text-success" id="ifscsuccess"></p>
                </div>

                <div class="col-md-6">
                    <label class="form-label">Bank Name</label>
                    <input type="text" class="form-control" id="bankname" value="<?= $appData['bankname'] ?>"
                        onblur="saveField(this)">
                </div>

                <div class="col-md-6">
                    <label class="form-label">Branch Name</label>
                    <input type="text" class="form-control" id="branchname" value="<?= $appData['branchname'] ?>"
                        onblur="saveField(this)">
                </div>

                <div class="col-md-6">
                    <label class="form-label">Account Type</label>
                    <select class="form-select" id="accounttype" onchange="saveField(this)">
                        <option disabled <?= empty($appData['accounttype']) ? 'selected' : '' ?>>
                            --Select--
                        </option>
                        <option value="Saving Account" <?= ($appData['accounttype'] ?? '') == "Saving Account" ? 'selected' : '' ?>>
                            Saving Account
                        </option>
                        <option value="Current Account" <?= ($appData['accounttype'] ?? '') == "Current Account" ? 'selected' : '' ?>>
                            Current Account
                        </option>
                    </select>
                </div>
            </div>
            <button class="btn btn-primary im-button " onclick="nextStepUI(20)">
                Continue
            </button>
        </div>

        <!-- cancelled cheque 20 -->
        <div class="col-md-6 step-section " id="step20">
            <div class="mb-3"><span class="back-btn" onclick="goBack(19)">← Back</span></div>
            <h2 class="rz-title">Upload Cancelled Cheque</h2>
            <p class="text-muted mb-4">Upload a cancelled cheque for bank verification.</p>
            <hr class="my-4">
            <label class="form-label">Cancelled Cheque</label>
            <div class="upload-box">
                <input type="file" id="cancelledchequefile" name="cancelledchequefile"
                    accept=".pdf,.jpeg,.jpg,.png,.webp" hidden
                    onchange="previewAndUpload(this,'cancelledchequepreview','cancelledchequefile')">
                <p class="upload-text">
                    Drag files here or
                    <span class="upload-link"
                        onclick="document.getElementById('cancelledchequefile').click()">Upload</span>
                </p>
            </div>
            <div id="cancelledchequepreview" class="file-preview">
                <?php if (!empty($docData['cancelledchequefile'])) {
                    $ext = strtolower(pathinfo($docData['cancelledchequefile'], PATHINFO_EXTENSION));
                    if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'])) { ?>
                        <img src="<?= $docData['cancelledchequefile'] ?>">
                        <div><?= basename($docData['cancelledchequefile']) ?></div>
                    <?php } else { ?>
                        <div>📄 <a href="<?= $docData['cancelledchequefile'] ?>" target="_blank">View Document</a></div>
                    <?php }
                } ?>
            </div>
            <div id="ChequeMsg" class="text-danger small mt-2"></div>
            <button class="btn btn-primary im-button" onclick="nextStepUI(21)">
                Continue
            </button>

        </div>

        <!-- signatory file 2 -->

        <!-- pan file auth2 49-->
        <div class="col-md-6 step-section " id="step49">
            <div class="mb-3">
                <span class="back-btn" onclick="goBack(48)">← Back</span>
            </div>
            <h2 class="rz-title">Upload PAN Card</h2>
            <p class="text-muted mb-4">
                Upload PAN card of Authorized Director 2.
            </p>
            <hr class="my-4">
            <label class="form-label">PAN Card</label>
            <div class="upload-box" id="panadnUploadBox">
                <input type="file" id="personalpanadnfile" name="personalpanadnfile" accept=".pdf,.jpeg,.jpg,.png,.webp"
                    hidden onchange="previewAndUpload(this,'personalpanadnfilepreview','personalpanadnfile')">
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
            <button class="btn btn-primary im-button" onclick="nextStepUI(50)">
                Continue
            </button>
        </div>

        <!-- aadhaar file 2 50-->
        <div class="col-md-6 step-section" id="step50">
            <div class="mb-3">
                <span class="back-btn" onclick="goBack(49)">← Back</span>
            </div>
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
            <button class="btn btn-primary im-button" onclick="nextStepUI(51)">
                Continue
            </button>
        </div>

        <!-- address file auth 2 51-->
        <div class="col-md-6 step-section" id="step51">
            <div class="mb-3">
                <span class="back-btn" onclick="goBack(50)">← Back</span>
            </div>
            <h2 class="rz-title">Upload Address Proof</h2>
            <p class="text-muted mb-4">
                Upload address proof of Authorized Director 2.
            </p>
            <hr class="my-4">
            <label class="form-label">Address Proof</label>
            <div class="upload-box" id="addressadnUploadBox">
                <input type="file" id="addressadnfile" name="addressadnfile" accept=".pdf,.jpeg,.jpg,.png,.webp" hidden
                    onchange="previewAndUpload(this,'addressadnfilepreview','addressadnfile')">
                <p class="upload-text">
                    Drag files here or
                    <span class="upload-link" onclick="document.getElementById('addressadnfile').click()">
                        Upload
                    </span>
                </p>
            </div>
            <p class="text-danger mt-2 small">
                (Aadhaar Card / Electricity Bill / Telephonic Bill / Gas Connection Proof /
                Water Bill / Voter ID Card) – Not older than 3 months
            </p>
            <div id="addressadnfilepreview" class="file-preview">
                <?php
                if (!empty($docData['addressadnfile'])) {
                    $ext = strtolower(pathinfo($docData['addressadnfile'], PATHINFO_EXTENSION));
                    if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'])) {
                        ?>
                        <img src="<?= $docData['addressadnfile'] ?>">
                        <div><?= basename($docData['addressadnfile']) ?></div>
                        <?php
                    } else {
                        ?>
                        <div>
                            📄 <a href="<?= $docData['addressadnfile'] ?>" target="_blank">
                                View Document
                            </a>
                        </div>
                        <?php
                    }
                }
                ?>
            </div>
            <div id="AddressadnMsg" class="text-danger small mt-2"></div>
            <button class="btn btn-primary im-button" onclick="nextStepUI(52)">
                Continue
            </button>
        </div>

        <!-- photo file auth 2 52-->
        <div class="col-md-6 step-section" id="step52">
            <div class="mb-3">
                <span class="back-btn" onclick="goBack(51)">← Back</span>
            </div>
            <h2 class="rz-title">Upload Your Photo</h2>
            <p class="text-muted mb-4">
                Upload a clear passport-size photo of Authorized Director 2.
            </p>
            <hr class="my-4">
            <label class="form-label">Photo</label>
            <div class="upload-box" id="photoadnUploadBox">
                <input type="file" id="signatoryphotoadnfile" name="signatoryphotoadnfile"
                    accept=".jpeg,.jpg,.png,.webp" hidden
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
                }
                ?>
            </div>
            <div id="signatoryphotoadnMsg" class="text-danger small mt-2"></div>
            <button class="btn btn-primary im-button" onclick="nextStepUI(53)">
                Continue
            </button>
        </div>

        <!-- sign file auth 53 -->
        <div class="col-md-6 step-section " id="step53">
            <div class="mb-3">
                <span class="back-btn" onclick="goBack(52)">← Back</span>
            </div>
            <h2 class="rz-title">Upload Your Signature</h2>
            <p class="text-muted mb-4">
                Upload a clear signature of Authorized Director 2.
            </p>
            <hr class="my-4">
            <label class="form-label">Signature</label>
            <div class="upload-box" id="signatureadnUploadBox">
                <input type="file" id="signatorysignadnfile" name="signatorysignadnfile" accept=".jpeg,.jpg,.png,.webp"
                    hidden onchange="previewAndUpload(this,'signatorysignadnfilepreview','signatorysignadnfile')">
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
            <button class="btn btn-primary im-button" onclick="nextStepUI(54)">
                Continue
            </button>
        </div>

        <!-- additional business information 54 -->
        <div class="col-md-6 step-section " id="step54">
            <div class="mb-3">
                <span class="back-btn" onclick="goBack(53)">← Back</span>
            </div>
            <h2 class="rz-title">Additional Business Information</h2>
            <p class="mb-4 text-muted">
                Provide contact details for your business.
            </p>
            <hr class="my-4">
            <label class="form-label">Business Contact Number</label>
            <input type="text" class="form-control mb-3" id="businessnumber" placeholder="9876543210" maxlength="10"
                value="<?= $appData['businessnumber'] ?>">
            <label class="form-label">Alternate Contact Number</label>
            <input type="text" class="form-control mb-3" id="alternnumber" placeholder="9876543210" maxlength="10"
                value="<?= $appData['alternnumber'] ?>">
            <label class="form-label">Support Email ID</label>
            <input type="email" class="form-control" id="supportemail" placeholder="name@example.com"
                value="<?= $appData['supportemail'] ?>">
            <button type="button" class="btn btn-primary im-button" onclick="saveBusinessContact()">
                Continue
            </button>
        </div>



        <!-- Step 21 GST Details -->
        <div class="col-md-6 step-section " id="step21">
            <div class="mb-3">
                <span class="back-btn" onclick="goBack(20)">← Back</span>
            </div>
            <h2 class="rz-title">Enter your GSTIN Number</h2>
            <p class="text-muted mb-4">
                We will use this GSTIN to fetch your business details.
            </p>
            <hr class="my-4">
            <label for="gstin" class="form-label">GSTIN</label>
            <input type="text" class="form-control" id="gstin" name="gstin" maxlength="15" placeholder="22ABCDE1234F1Z5"
                value="<?= $appData['gstin'] ?>" oninput="this.value=this.value.toUpperCase()" onblur="saveGSTIN()">
            <div id="gstin-error" class="text-danger mt-1 d-none">
                Enter a valid 15-character GSTIN
            </div>
            <button class="btn btn-primary im-button " onclick="nextStepUI(22)">
                Continue
            </button>
        </div>

        <!-- step22 Company Name -->

        <div class="col-md-6 step-section" id="step22">
            <div class="mb-3">
                <span class="back-btn" onclick="goBack(21)">← Back</span>
            </div>
            <h2 class="rz-title">Verify Business Name</h2>
            <p class="text-muted mb-4">
                We fetched your company name from GSTIN. You can edit it if required.
            </p>

            <hr class="my-4">
            <div class="col-md-12">
                <label class="form-label">Company Name</label>

                <input type="text" class="form-control" id="businessname" placeholder="Company Name"
                    value="<?= $appData['businessname'] ?>">
            </div>
            <div class="col-md-12 mt-3">
                <label class="form-label">GST Status</label>
                <input type="text" class="form-control" id="gststatus" readonly>
            </div>
            <button class="btn btn-primary im-button " onclick="saveAndNext(22,23)">
                Continue
            </button>
        </div>

        <!-- step23 DOI -->
        <div class="col-md-6 step-section" id="step23">
            <div class="mb-3">
                <span class="back-btn" onclick="goBack(22)">← Back</span>
            </div>
            <h2 class="rz-title">Date of Incorporation</h2>
            <p class="text-muted mb-4">
                Enter the official incorporation date of your business.
            </p>
            <hr class="my-4">
            <div class="col-md-12">
                <label class="form-label">Date of Incorporation</label>
                <input type="date" class="form-control" id="doi" value="<?= $appData['doi'] ?>" onchange="formatDOI()">
                <small class="text-muted">
                    Preview: <span id="doiPreview">
                        <?= !empty($appData['doi']) ? date("d M Y", strtotime($appData['doi'])) : '' ?>
                    </span>
                </small>
            </div>
            <button class="btn btn-primary im-button " onclick="saveAndNext(23,24)">
                Continue
            </button>
        </div>

        <!-- step24 Business Address -->

        <div class="col-md-6 step-section " id="step24">
            <div class="mb-3">
                <span class="back-btn" onclick="goBack(23)">← Back</span>
            </div>
            <h2 class="rz-title">Registered Business Address</h2>
            <p class="text-muted mb-4">
                Enter the registered address of your business as per GST or company records.
            </p>
            <hr class="my-4">
            <div class="col-md-12">
                <label class="form-label">Registered Business Address</label>
                <input type="text" class="form-control" id="registeredbsuiness"
                    placeholder="Enter Registered Business Address" value="<?= $appData['registeredbsuiness'] ?>"
                    onblur="setPreviewValue(this,'registeredbsuinessvalue')">
            </div>
            <button class="btn btn-primary im-button " onclick="saveAndNext(24,25)">
                Continue
            </button>
        </div>

        <!-- step25 operating address -->
        <div class="col-md-6 step-section " id="step25">
            <div class="mb-3">
                <span class="back-btn" onclick="goBack(24)">← Back</span>
            </div>
            <h2 class="rz-title">Operating Address</h2>
            <p class="text-muted mb-4">
                Enter the address where your business operates from. This can be same as your registered address.
            </p>
            <hr class="my-4">
            <div class="col-md-12">
                <label class="form-label">Operating Address</label>
                <input type="text" class="form-control" id="operatingaddress" placeholder="Enter Operating Address"
                    value="<?= $appData['operatingaddress'] ?>" onblur="setPreviewValue(this,'operatingaddressvalue')">
            </div>
            <button class="btn btn-primary im-button " onclick="saveAndNext(25,26)">
                Continue
            </button>
        </div>


        <!-- Business Docs -->

        <!-- Gstin File -->

        <div class="col-md-6 step-section " id="step26">
            <div class="mb-3">
                <span class="back-btn" onclick="goBack(25)">← Back</span>
            </div>
            <h2 class="rz-title">Upload GSTIN Certificate</h2>
            <p class="text-muted mb-4">
                Upload your GST registration certificate issued by the GST department.
            </p>
            <hr class="my-4">
            <label class="form-label">GSTIN Certificate</label>
            <div class="upload-box">
                <input type="file" id="gstinfile" name="gstinfile" accept=".pdf,.jpeg,.jpg,.png,.webp" hidden
                    onchange="previewAndUpload(this,'gstinfilepreview','gstinfile')">

                <p class="upload-text">
                    Drag files here or
                    <span class="upload-link" onclick="document.getElementById('gstinfile').click()">Upload</span>
                </p>
            </div>
            <div id="gstinfilepreview" class="file-preview">
                <?php
                if (!empty($docData['gstinfile'])) {
                    $ext = strtolower(pathinfo($docData['gstinfile'], PATHINFO_EXTENSION));
                    if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'])) { ?>
                        <img src="<?= $docData['gstinfile'] ?>">
                        <div><?= basename($docData['gstinfile']) ?></div>
                    <?php } else { ?>
                        <div>
                            📄
                            <a href="<?= $docData['gstinfile'] ?>" target="_blank">
                                View Document
                            </a>
                        </div>
                    <?php }
                }
                ?>
            </div>
            <div id="GstinMsg" class="text-danger small mt-2"></div>
            <button class="btn btn-primary im-button" onclick="nextStepUI(27)">
                Continue
            </button>
        </div>

        <!-- Business pancard -->
        <div class="col-md-6 step-section " id="step27">
            <div class="mb-3">
                <span class="back-btn" onclick="goBack(26)">← Back</span>
            </div>
            <h2 class="rz-title">Business PAN Number</h2>
            <p class="text-muted mb-4">
                Enter the PAN number of your business as per official records.
            </p>
            <hr class="my-4">
            <div class="col-md-12">
                <label class="form-label">Business PAN Number</label>
                <input type="text" class="form-control" id="pan" name="pan" placeholder="ABCDE1234F"
                    value="<?= $appData['pan'] ?>" onblur="validatePAN(this,'error-businesspan','businesspanvalue')">
                <div class="text-danger mt-1 d-none" id="error-businesspan">
                    Invalid PAN format (e.g., AAAAA9999A)
                </div>
            </div>
            <button class="btn btn-primary im-button" onclick="saveAndNext(27,28)">
                Continue
            </button>
        </div>

        <!-- Business panfile -->

        <div class="col-md-6 step-section " id="step28">
            <div class="mb-3">
                <span class="back-btn" onclick="goBack(27)">← Back</span>
            </div>
            <h2 class="rz-title">Upload Business PAN</h2>
            <p class="text-muted mb-4">
                Upload the PAN card of your business for verification.
            </p>
            <hr class="my-4">
            <label class="form-label">Business PAN Document</label>
            <div class="upload-box">
                <input type="file" id="businesspanfile" name="businesspanfile" accept=".pdf,.jpeg,.jpg,.png,.webp"
                    hidden onchange="previewAndUpload(this,'businesspanfilepreview','businesspanfile')">
                <p class="upload-text">
                    Drag files here or
                    <span class="upload-link" onclick="document.getElementById('businesspanfile').click()">Upload</span>
                </p>
            </div>
            <div id="businesspanfilepreview" class="file-preview">
                <?php
                if (!empty($docData['businesspanfile'])) {
                    $ext = strtolower(pathinfo($docData['businesspanfile'], PATHINFO_EXTENSION));
                    if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'])) { ?>
                        <img src="<?= $docData['businesspanfile'] ?>">
                        <div><?= basename($docData['businesspanfile']) ?></div>
                    <?php } else { ?>
                        <div>
                            📄 <a href="<?= $docData['businesspanfile'] ?>" target="_blank">
                                View Document
                            </a>
                        </div>
                    <?php }
                }
                ?>
            </div>
            <div id="BusinessPanMsg" class="text-danger small mt-2"></div>
            <button class="btn btn-primary im-button" onclick="nextStepUI(29)">
                Continue
            </button>
        </div>

        <!-- coi file -->
        <div class="col-md-6 step-section " id="step29">
            <div class="mb-3">
                <span class="back-btn" onclick="goBack(28)">← Back</span>
            </div>
            <h2 class="rz-title">Upload Certificate of Incorporation</h2>
            <p class="text-muted mb-4">
                Upload your Certificate of Incorporation (COI) or Business Registration Certificate.
            </p>
            <hr class="my-4">
            <label class="form-label">Certificate of Incorporation (COI)</label>
            <div class="upload-box">
                <input type="file" id="coifile" name="coifile" accept=".pdf,.jpeg,.jpg,.png,.webp" hidden
                    onchange="previewAndUpload(this,'coifilepreview','coifile')">
                <p class="upload-text">
                    Drag files here or
                    <span class="upload-link" onclick="document.getElementById('coifile').click()">Upload</span>
                </p>
            </div>
            <div id="coifilepreview" class="file-preview">
                <?php
                if (!empty($docData['coifile'])) {
                    $ext = strtolower(pathinfo($docData['coifile'], PATHINFO_EXTENSION));
                    if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'])) { ?>
                        <img src="<?= $docData['coifile'] ?>">
                        <div><?= basename($docData['coifile']) ?></div>
                    <?php } else { ?>
                        <div>
                            📄
                            <a href="<?= $docData['coifile'] ?>" target="_blank">
                                View Document
                            </a>
                        </div>
                    <?php }
                }
                ?>
            </div>
            <div id="CoiMsg" class="text-danger small mt-2"></div>
            <button class="btn btn-primary im-button" onclick="nextStepUI(30)">
                Continue
            </button>
        </div>

        <!-- moa -->
        <div class="col-md-6 step-section " id="step30">
            <div class="mb-3">
                <span class="back-btn" onclick="goBack(29)">← Back</span>
            </div>
            <h2 class="rz-title">Upload Memorandum of Association</h2>
            <p class="text-muted mb-4">
                Upload the Memorandum of Association (MOA) of your company.
            </p>
            <hr class="my-4">
            <label class="form-label">Memorandum of Association (MOA)</label>
            <div class="upload-box">
                <input type="file" id="moafile" name="moafile" accept=".pdf,.jpeg,.jpg,.png,.webp" hidden
                    onchange="previewAndUpload(this,'moafilepreview','moafile')">
                <p class="upload-text">
                    Drag files here or
                    <span class="upload-link" onclick="document.getElementById('moafile').click()">Upload</span>
                </p>
            </div>
            <div id="moafilepreview" class="file-preview">
                <?php
                if (!empty($docData['moafile'])) {
                    $ext = strtolower(pathinfo($docData['moafile'], PATHINFO_EXTENSION));
                    if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'])) { ?>
                        <img src="<?= $docData['moafile'] ?>">
                        <div><?= basename($docData['moafile']) ?></div>
                    <?php } else { ?>
                        <div>
                            📄
                            <a href="<?= $docData['moafile'] ?>" target="_blank">
                                View Document
                            </a>
                        </div>
                    <?php }
                }
                ?>
            </div>
            <div id="MoaMsg" class="text-danger small mt-2"></div>
            <button class="btn btn-primary im-button" onclick="nextStepUI(31)">
                Continue
            </button>
        </div>

        <!-- aoa -->
        <div class="col-md-6 step-section " id="step31">
            <div class="mb-3">
                <span class="back-btn" onclick="goBack(30)">← Back</span>
            </div>
            <h2 class="rz-title">Upload Articles of Association</h2>
            <p class="text-muted mb-4">
                Upload the Articles of Association (AOA) of your company.
            </p>
            <hr class="my-4">
            <label class="form-label">Articles of Association (AOA)</label>
            <div class="upload-box">
                <input type="file" id="aoafile" name="aoafile" accept=".pdf,.jpeg,.jpg,.png,.webp" hidden
                    onchange="previewAndUpload(this,'aoafilepreview','aoafile')">
                <p class="upload-text">
                    Drag files here or
                    <span class="upload-link" onclick="document.getElementById('aoafile').click()">Upload</span>
                </p>
            </div>
            <div id="aoafilepreview" class="file-preview">
                <?php
                if (!empty($docData['aoafile'])) {
                    $ext = strtolower(pathinfo($docData['aoafile'], PATHINFO_EXTENSION));
                    if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'])) { ?>
                        <img src="<?= $docData['aoafile'] ?>">
                        <div><?= basename($docData['aoafile']) ?></div>
                    <?php } else { ?>
                        <div>
                            📄
                            <a href="<?= $docData['aoafile'] ?>" target="_blank">
                                View Document
                            </a>
                        </div>
                    <?php }
                }
                ?>
            </div>
            <div id="AoaMsg" class="text-danger small mt-2"></div>
            <button class="btn btn-primary im-button" onclick="nextStepUI(32)">
                Continue
            </button>
        </div>

        <!-- br file board resolution -->
        <div class="col-md-6 step-section" id="step32">
            <div class="mb-3"><span class="back-btn" onclick="goBack(31)">← Back</span></div>
            <h2 class="rz-title">Upload Board Resolution</h2>
            <p class="text-muted mb-4">Upload Board Resolution (BR) or Letter of Authorization for the authorised
                signatory.</p>

            <hr class="my-4">

            <label class="form-label">Board Resolution / Authorization Letter</label>

            <div class="upload-box">
                <input type="file" id="brfile" name="brfile" accept=".pdf,.jpeg,.jpg,.png,.webp" hidden
                    onchange="previewAndUpload(this,'brfilepreview','brfile')">
                <p class="upload-text">Drag files here or <span class="upload-link"
                        onclick="document.getElementById('brfile').click()">Upload</span></p>
            </div>

            <div id="brfilepreview" class="file-preview">
                <?php
                if (!empty($docData['brfile'])) {
                    $ext = strtolower(pathinfo($docData['brfile'], PATHINFO_EXTENSION));
                    if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'])) { ?>
                        <img src="<?= $docData['brfile'] ?>">
                        <div><?= basename($docData['brfile']) ?></div>
                    <?php } else { ?>
                        <div>📄 <a href="<?= $docData['brfile'] ?>" target="_blank">View Document</a></div>
                    <?php }
                } ?>
            </div>

            <div id="BrMsg" class="text-danger small mt-2"></div>

            <button class="btn btn-primary im-button" onclick="nextStepUI(33)">Continue</button>
        </div>

        <!-- udyam file -->
        <div class="col-md-6 step-section" id="step33">
            <div class="mb-3"><span class="back-btn" onclick="goBack(32)">← Back</span></div>
            <h2 class="rz-title">Upload UDYAM Certificate</h2>
            <p class="text-muted mb-4">Upload your UDYAM Registration Certificate (optional).</p>
            <hr class="my-4">
            <label class="form-label">UDYAM Registration Certificate</label>
            <div class="upload-box">
                <input type="file" id="udyamfile" name="udyamfile" accept=".pdf,.jpeg,.jpg,.png,.webp" hidden
                    onchange="previewAndUpload(this,'udyamfilepreview','udyamfile')">
                <p class="upload-text">Drag files here or <span class="upload-link"
                        onclick="document.getElementById('udyamfile').click()">Upload</span></p>
            </div>
            <div id="udyamfilepreview" class="file-preview">
                <?php
                if (!empty($docData['udyamfile'])) {
                    $ext = strtolower(pathinfo($docData['udyamfile'], PATHINFO_EXTENSION));
                    if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'])) { ?>
                        <img src="<?= $docData['udyamfile'] ?>">
                        <div><?= basename($docData['udyamfile']) ?></div>
                    <?php } else { ?>
                        <div>📄 <a href="<?= $docData['udyamfile'] ?>" target="_blank">View Document</a></div>
                    <?php }
                } ?>
            </div>
            <div id="UdyamMsg" class="text-danger small mt-2"></div>
            <button class="btn btn-primary im-button" onclick="nextStepUI(34)">Continue</button>
        </div>

        <!-- BO file -->
        <div class="col-md-6 step-section" id="step34">
            <div class="mb-3"><span class="back-btn" onclick="goBack(33)">← Back</span></div>
            <h2 class="rz-title">Upload Directors / Partners List</h2>
            <p class="text-muted mb-4">Upload the list of Directors, Partners or Beneficial Owners (BO).</p>
            <hr class="my-4">
            <label class="form-label">List of Directors / Partners / BO</label>
            <div class="upload-box">
                <input type="file" id="bofile" name="bofile" accept=".pdf,.jpeg,.jpg,.png,.webp" hidden
                    onchange="previewAndUpload(this,'bofilepreview','bofile')">
                <p class="upload-text">Drag files here or <span class="upload-link"
                        onclick="document.getElementById('bofile').click()">Upload</span></p>
            </div>
            <div id="bofilepreview" class="file-preview">
                <?php
                if (!empty($docData['bofile'])) {
                    $ext = strtolower(pathinfo($docData['bofile'], PATHINFO_EXTENSION));
                    if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'])) { ?>
                        <img src="<?= $docData['bofile'] ?>">
                        <div><?= basename($docData['bofile']) ?></div>
                    <?php } else { ?>
                        <div>📄 <a href="<?= $docData['bofile'] ?>" target="_blank">View Document</a></div>
                    <?php }
                } ?>
            </div>
            <div id="BoMsg" class="text-danger small mt-2"></div>
            <button class="btn btn-primary im-button" onclick="nextStepUI(35)">Continue</button>
        </div>

        <!-- Rent Agreement -->
        <div class="col-md-6 step-section" id="step35">
            <div class="mb-3"><span class="back-btn" onclick="goBack(34)">← Back</span></div>
            <h2 class="rz-title">Upload Address Proof</h2>
            <p class="text-muted mb-4">Upload Rent Agreement / Lease Agreement / Property Tax Receipt.</p>
            <hr class="my-4">
            <label class="form-label">Rent Agreement / Lease Agreement / Property Tax Receipt</label>
            <div class="upload-box">
                <input type="file" id="rentfile" name="rentfile" accept=".pdf,.jpeg,.jpg,.png,.webp" hidden
                    onchange="previewAndUpload(this,'rentfilepreview','rentfile')">
                <p class="upload-text">Drag files here or <span class="upload-link"
                        onclick="document.getElementById('rentfile').click()">Upload</span></p>
            </div>
            <p class="text-danger small mt-2">(Mandatory if there is a change in address of Principal Place Of Business)
            </p>
            <div id="rentfilepreview" class="file-preview">
                <?php
                if (!empty($docData['rentfile'])) {
                    $ext = strtolower(pathinfo($docData['rentfile'], PATHINFO_EXTENSION));
                    if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'])) { ?>
                        <img src="<?= $docData['rentfile'] ?>">
                        <div><?= basename($docData['rentfile']) ?></div>
                    <?php } else { ?>
                        <div>📄 <a href="<?= $docData['rentfile'] ?>" target="_blank">View Document</a></div>
                    <?php }
                } ?>
            </div>
            <div id="RentMsg" class="text-danger small mt-2"></div>
            <button class="btn btn-primary im-button" onclick="nextStepUI(36)">Continue</button>
        </div>

        <!-- desclaration -->

        <!-- 1 -->
        <div class="col-md-6 step-section active" id="step36">
            <div class="mb-3">
                <span class="back-btn" onclick="goBack(35)">← Back</span>
            </div>
            <h2 class="rz-title">Annexure A</h2>
            <p class="text-muted mb-4">Provide estimated transaction volumes and projections.</p>

            <hr class="my-4">
            <div class="row g-3">
                <!-- 1 Total Volume -->
                <div class="col-12">
                    <label class="form-label fw-semibold">
                        1. Total Volumes in Amount and Number of Users
                    </label>
                    <div class="row g-2 mt-1">
                        <div class="col-md-6">
                            <p class="mb-1">a. Volume in Amount</p>
                            <select class="form-select" name="totalvolume" onchange="">
                                <option value="">Select Volume</option>
                                <option value="Below 1 Lakh" <?= ($appData['totalvolume'] == "Below 1 Lakh") ? "selected" : "" ?>>
                                    Below ₹1 Lakh
                                </option>
                                <option value="1 - 5 Lakh" <?= ($appData['totalvolume'] == "1 - 5 Lakh") ? "selected" : "" ?>>
                                    ₹1 Lakh – ₹5 Lakh
                                </option>
                                <option value="5 - 10 Lakh" <?= ($appData['totalvolume'] == "5 - 10 Lakh") ? "selected" : "" ?>>
                                    ₹5 Lakh – ₹10 Lakh
                                </option>
                                <option value="10 - 25 Lakh" <?= ($appData['totalvolume'] == "10 - 25 Lakh") ? "selected" : "" ?>>
                                    ₹10 Lakh – ₹25 Lakh
                                </option>
                                <option value="25 - 50 Lakh" <?= ($appData['totalvolume'] == "25 - 50 Lakh") ? "selected" : "" ?>>
                                    ₹25 Lakh – ₹50 Lakh
                                </option>
                                <option value="50 Lakh - 1 Cr" <?= ($appData['totalvolume'] == "50 Lakh - 1 Cr") ? "selected" : "" ?>>
                                    ₹50 Lakh – ₹1 Cr
                                </option>
                                <option value="Above 1 Cr" <?= ($appData['totalvolume'] == "Above 1 Cr") ? "selected" : "" ?>>
                                    Above ₹1 Cr
                                </option>
                            </select>

                        </div>
                        <div class="col-md-6">
                            <p class="mb-1">b. Number of Users</p>
                            <input type="number" class="form-control" name="numberofusers"
                                value="<?= $appData['numberofusers'] ?>" placeholder="e.g. 1000" onblur="">
                        </div>
                    </div>

                    <p class="text-danger small mt-2">
                        (Rough / ballpark numbers for reference)
                    </p>

                </div>

                <!-- 2 Six Month Projection -->
                <div class="col-12">
                    <label class="form-label fw-semibold">
                        2. Projections for the Next Six Months
                    </label>

                    <div class="row g-2 mt-1">
                        <div class="col-md-6">
                            <p class="mb-1">a. Amount</p>
                            <input type="text" class="form-control" name="sixmonthprojectionamount"
                                value="<?= $appData['sixmonthprojectionamount'] ?>" placeholder="e.g. 25,00,000"
                                onblur="">
                        </div>

                        <div class="col-md-6">
                            <p class="mb-1">b. Number of Users</p>
                            <input type="number" class="form-control" name="sixmonthprojectionuser"
                                value="<?= $appData['sixmonthprojectionuser'] ?>" placeholder="e.g. 5000" onblur="">
                        </div>
                    </div>
                    <p class="text-danger small mt-2">
                        (Rough / ballpark numbers for reference)
                    </p>
                </div>
            </div>
            <button class="btn btn-primary im-button mt-4" onclick="saveAnnexure(36,37);">
                Continue
            </button>
        </div>
        <!-- 2 -->
        <div class="col-md-6 step-section" id="step37">
            <div class="mb-3">
                <span class="back-btn" onclick="goBack(36)">← Back</span>
            </div>
            <h2 class="rz-title">Annexure A</h2>
            <p class="text-muted mb-4">Provide daily transaction estimates.</p>
            <hr class="my-4">
            <!-- 3 -->
            <div class="col-12 mb-3">
                <label class="form-label fw-semibold">3. Number of transactions / frequencies in a day</label>
                <input type="number" class="form-control" placeholder="No. of transactions" name="numoftransactions"
                    value="<?= $appData['numoftransactions'] ?>"
                    onblur="setPreviewValue(this,'numoftransactionsvalue')">
            </div>

            <!-- 4 -->
            <div class="col-12 mb-3">
                <label class="form-label fw-semibold">4. Volume of total amount disbursed / distributed in a day</label>
                <input type="text" class="form-control" placeholder="Amount" name="disbursedamount"
                    value="<?= $appData['disbursedamount'] ?>" onblur="setPreviewValue(this,'disbursedamountvalue')">
            </div>
            <button class="btn btn-primary im-button" onclick="saveAnnexure(37,38);">
                Continue
            </button>
        </div>
        <!-- 3 -->
        <div class="col-md-6 step-section " id="step38">
            <div class="mb-3"><span class="back-btn" onclick="goBack(37)">← Back</span></div>
            <h2 class="rz-title">Annexure A</h2>
            <p class="text-muted mb-4">Provide transaction limits and payout thresholds.</p>
            <hr class="my-4">
            <!-- 5 Minimum / Maximum transaction -->

            <div class="col-12 mb-3">
                <label class="form-label fw-semibold">5. Minimum and Maximum transaction amount</label>
                <div class="d-flex gap-2 mt-1">
                    <div class="w-50">
                        <p class="mb-1">a. Minimum Amount</p>
                        <input type="text" class="form-control" name="mintransaction"
                            value="<?= $appData['mintransaction'] ?>" placeholder="e.g. ₹10"
                            onblur="setPreviewValue(this,'mintransactionvalue')">
                    </div>
                    <div class="w-50">
                        <p class="mb-1">b. Maximum Amount</p>
                        <input type="text" class="form-control" name="maxtransaction"
                            value="<?= $appData['maxtransaction'] ?>" placeholder="e.g. ₹1,00,000"
                            onblur="setPreviewValue(this,'maxtransactionvalue')">
                    </div>
                </div>
                <p class="text-danger small mt-2">(rough / ballpark numbers for reference)</p>
            </div>

            <!-- 6 Threshold limit -->

            <div class="col-12 mb-3">
                <label class="form-label fw-semibold">
                    6. Threshold limit and/or daily payout that can be fixed
                </label>
                <input type="text" class="form-control" name="thresholdlimit" value="<?= $appData['thresholdlimit'] ?>"
                    placeholder="e.g. ₹5,00,000" onblur="setPreviewValue(this,'thresholdlimitvalue')">
            </div>
            <button class="btn btn-primary im-button" onclick="saveAnnexure(38,39);">
                Continue
            </button>
        </div>
        <!-- Annexure B -->

        <div class="col-md-6 step-section" id="step39">
            <div class="mb-3">
                <span class="back-btn" onclick="goBack(38)">← Back</span>
            </div>
            <h2 class="rz-title">Annexure B</h2>
            <p class="text-muted mb-4">
                Download the form, sign and stamp it, then upload it back.
            </p>
            <hr class="my-4">
            <!-- PDF Preview -->

            <div class="card shadow-sm mb-4" style="max-width:520px;">
                <div class="card-body">
                    <h6 class="fw-bold mb-2">Preview Annexure B</h6>
                    <iframe src="assets/pdf/ANNEXUREB.pdf" width="100%" height="250"
                        style="border:1px solid #ddd;border-radius:6px;">
                    </iframe>
                    <div class="mt-3">
                        <a href="assets/pdf/ANNEXUREB.pdf" download class="btn btn-primary btn-sm px-3 py-2"
                            style="border-radius:18px;font-size:13px;">
                            <i class="bx bx-download me-1"></i>Download Annexure B
                        </a>
                    </div>
                </div>
            </div>
            <!-- Upload signed form -->

            <label class="form-label fw-semibold">
                Upload Signed Annexure B
            </label>
            <div class="upload-box">
                <input type="file" id="annexurebfile" name="annexurebfile" accept=".pdf,.jpeg,.jpg,.png,.webp" hidden
                    onchange="previewAndUpload(this,'annexurebfilepreview','annexurebfile')">
                <p class="upload-text">
                    Drag file here or
                    <span class="upload-link" onclick="document.getElementById('annexurebfile').click()">
                        Upload
                    </span>
                </p>
            </div>

            <!-- preview -->
            <div id="annexurebfilepreview" class="file-preview">
                <?php
                if (!empty($docData['annexurebfile'])) {
                    $ext = strtolower(pathinfo($docData['annexurebfile'], PATHINFO_EXTENSION));
                    if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'])) {
                        ?>
                        <img src="<?= $docData['annexurebfile'] ?>">
                        <div><?= basename($docData['annexurebfile']) ?></div>
                    <?php } else { ?>
                        <div>
                            📄
                            <a href="<?= $docData['annexurebfile'] ?>" target="_blank">
                                View Uploaded Document
                            </a>
                        </div>
                    <?php }
                } ?>
            </div>
            <div id="UploadtMsg" class="text-danger small mt-2"></div>
            <button class="btn btn-primary im-button mt-3" onclick="nextStepUI(40)">
                Continue
            </button>
        </div>

<!-- this is the end -->