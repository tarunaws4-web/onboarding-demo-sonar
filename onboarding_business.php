<script>
    const entityFromPHP = <?= json_encode($appData['entity'] ?? '') ?>;
</script>
<!-- STEP 1 email-->
<div class="col-md-8 step-section " id="step1">

    <div class="mb-3">
        <span class="back-btn " onclick="goPrev(1)">
            ← Back
        </span>
    </div>
    <h6 class="text-muted mb-3">Authorized Signatory 1</h6>
    <h2 class="rz-title">Verify your Email Details</h2>
    <p class="mb-4 text-muted ">We require this to verify your identity. Your details will remain safe.</p>
    <hr class="my-4">

    <label class="form-label">Email ID</label>

    <?php if ($appData['email_verified'] == 1): ?>
        <input type="email" class="form-control" id="" name="" placeholder="name@example.com"
            value="<?= $appData['personalemail'] ?>" disabled>
        <!-- <div id="personalemail-error" class="text-danger mt-1 d-none"></div>
    <div id="email-otp-error" class="text-danger small d-none"></div> -->

        <button type="button" style="box-shadow: 0 0.5rem 1rem rgba(13, 110, 253, 0.3); width:100%; "
            class="btn btn-primary im-button" onclick="goNext(1)">Continue</button>

    <?php else: ?>
        <!-- ❌ NORMAL FLOW -->
        <input type="email" class="form-control" id="personalemail" name="personalemail"
            onblur="validateEmail(this, 'personalemail-error', 'personalemailvalue')" placeholder="name@example.com"
            value="<?= $appData['personalemail'] ?>">

        <input type="hidden" id="registered_email" value="<?= $merData['email'] ?>">

        <div class="form-check mt-2">
            <input class="form-check-input" type="checkbox" id="sameAsRegistered">
            <label class="form-check-label" for="sameAsRegistered">
                Same as registered email
            </label>
        </div>

        <div id="personalemail-error" class="text-danger mt-1 d-none"></div>
        <div id="email-otp-error" class="text-danger small d-none"></div>

        <button type="button" style="box-shadow: 0 0.5rem 1rem rgba(13, 110, 253, 0.3); width:100%; "
            class="btn btn-primary im-button" onclick="saveAndNext(1,2)">Next</button>

    <?php endif; ?>


</div>

<!-- STEP 2 email otp-->
<div class="col-md-8 step-section" id="step2">
    <div class="mb-3">
        <span class="back-btn" onclick="goPrev(2)">← Back</span>
    </div>

    <h6 class="text-muted mb-3">Authorized Signatory 1</h6>
    <h2 class="rz-title">Verify your Email Details</h2>
    <p class="mb-4 text-muted">
        We require this to verify your identity. Your details will remain safe.
    </p>
    <hr class="my-4">
    <label class="form-label">Enter OTP</label>
    <div class="otp-wrapper">
        <input type="text" inputmode="numeric" pattern="[0-9]*" maxlength="1" class="otp-input">
        <input type="text" inputmode="numeric" pattern="[0-9]*" maxlength="1" class="otp-input">
        <input type="text" inputmode="numeric" pattern="[0-9]*" maxlength="1" class="otp-input">
        <input type="text" inputmode="numeric" pattern="[0-9]*" maxlength="1" class="otp-input">
        <input type="text" inputmode="numeric" pattern="[0-9]*" maxlength="1" class="otp-input">
        <input type="text" inputmode="numeric" pattern="[0-9]*" maxlength="1" class="otp-input">
    </div>

    <div class="mt-2">
        <a href="javascript:void(0)" class="otp-resend" onclick="resendEmailOtp()">Resend OTP</a>
    </div>
    <div id="otp-error" class="text-danger small mt-2 d-none"></div>
    <button type="button" class="btn btn-primary im-button " onclick="verifyOTP()">
        Continue
    </button>
</div>

<!-- STEP 3 phone -->

<div class="col-md-8 step-section" id="step3">
    <div class="mb-3">
        <span class="back-btn" onclick="goPrev(2)">
            ← Back
        </span>
    </div>
    <h6 class="text-muted mb-3">Authorized Signatory 1</h6>
    <h2 class="rz-title">Add your Phone Number</h2>
    <p class="mb-4 text-muted">
        We require this to verify your identity. Your details will remain safe.
    </p>
    <hr class="my-4">
    <label class="form-label">Mobile Number</label>
    <?php if ($appData['phone_verified'] == 1): ?>

        <div class="input-group">
            <span class="input-group-text bg-light text-muted" style="font-weight:500;">
                +91
            </span>
            <input type="num" inputmode="numeric" pattern="[0-9]*" class="form-control" placeholder="9876543210"
                maxlength="10" value="<?= $appData['number'] ?>" disabled
                oninput="this.value = this.value.replace(/[^0-9]/g,'')">
        </div>
        <!-- <div id="number-error" class="text-danger small d-none"></div> -->
        <button type="button" style="box-shadow:0 0.5rem 1rem rgba(13,110,253,.3); width:100%;"
            class="btn btn-primary im-button" onclick="goNext(3)">
            continue
        </button>
    <?php else: ?>
        <div class="input-group">
            <span class="input-group-text bg-light text-muted" style="font-weight:500;">
                +91
            </span>
            <input type="text" class="form-control" name="number" id="number" placeholder="9876543210" maxlength="10"
                onblur="validatePhone(this,'number-error','numbervalue')" value="<?= $appData['number'] ?>"
                oninput="this.value = this.value.replace(/[^0-9]/g,'')">

        </div>
        <input type="hidden" id="registered_mobile" value="<?= $merData['phone'] ?>">

        <div class="form-check mt-2">
            <input class="form-check-input" type="checkbox" id="sameAsRegisteredMobile">
            <label class="form-check-label" for="sameAsRegisteredMobile">
                Same as registered mobile number
            </label>
        </div>
        <div id="number-error" class="text-danger small d-none"></div>
        <button type="button" style="box-shadow:0 0.5rem 1rem rgba(13,110,253,.3); width:100%;"
            class="btn btn-primary im-button" onclick="saveAndNext(3,4)">
            Next
        </button>

    <?php endif; ?>


</div>

<!-- STEP 4 phone otp -->
<div class="col-md-8 step-section" id="step4">
    <div class="mb-3">
        <span class="back-btn" onclick="goPrev(4)">← Back</span>
    </div>

    <h6 class="text-muted mb-3">Authorized Signatory 1</h6>
    <h2 class="rz-title">Verify your Phone Number</h2>
    <p class="mb-4 text-muted">
        We require this to verify your identity. Your details will remain safe.
    </p>
    <hr class="my-4">
    <label class="form-label">Enter OTP</label>
    <div class="otp-wrapper">
        <input type="text" inputmode="numeric" pattern="[0-9]*" maxlength="1" class="otp-phoneinput">
        <input type="text" inputmode="numeric" pattern="[0-9]*" maxlength="1" class="otp-phoneinput">
        <input type="text" inputmode="numeric" pattern="[0-9]*" maxlength="1" class="otp-phoneinput">
        <input type="text" inputmode="numeric" pattern="[0-9]*" maxlength="1" class="otp-phoneinput">
        <input type="text" inputmode="numeric" pattern="[0-9]*" maxlength="1" class="otp-phoneinput">
        <input type="text" inputmode="numeric" pattern="[0-9]*" maxlength="1" class="otp-phoneinput">
    </div>
    <div class="mt-2">
        <a href="javascript:void(0)" class="otp-phoneresend" onclick="resendPhoneOtp()">
            Resend OTP
        </a>

        <span id="phoneOtpTimer" class="text-muted small ms-2"></span>

        <div id="phone-otp-error" class="text-danger mt-1 d-none"></div>
        <div id="phone-verify-error" class="text-danger mt-2 d-"></div>
    </div>
    <button type="button" class="btn btn-primary im-button verify-phone-btn" onclick="verifyphoneOTP()">
        Continue
    </button>
</div>

<!-- STEP 5 website-->
<div class="col-md-8 step-section " id="step5">
    <div class="mb-3">
        <span class="back-btn" onclick="goPrev(5)">← Back</span>
    </div>
    <h2 class="rz-title">Accept Payments on</h2>
    <p class="mb-4 text-muted">
        Tell us where customers will make payments.
    </p>
    <hr class="my-4">

    <!-- Website -->
    <!-- <label class="form-label">Website</label>
    <input type="text" class="form-control mb-3" id="url" placeholder="https://example.com"
        value="<?= $appData['url'] ?>" oninput="validateLink(this,'url_error')">
        <div class="text-dangr small" id="url_error">v</div> -->
    <!-- Android -->
    <!-- <label class="form-label">Android App URL</label>
    <input type="text" class="form-control mb-3" id="appurl1" placeholder="https://play.google.com/store/apps/..."
        value="<?= $appData['appurl1'] ?? '' ?>" oninput="validateLink(this,'appurl1_error')">
        <div class="text-danger small d-none" id="appurl1_error"></div> -->
    <!-- iOS -->
    <!-- <label class="form-label">iOS App URL</label>
    <input type="text" class="form-control mb-3" id="appurl2" placeholder="https://apps.apple.com/..."
        value="<?= $appData['appurl2'] ?? '' ?>" oninput="validateLink(this,'appurl2_error')">
        <div class="text-danger small d-none" id="appurl2_error"></div> -->
    <!-- Other -->
    <!-- <label class="form-label">Other Link (Instagram / WhatsApp / etc)</label>
    <input type="text" class="form-control" id="otherurl" placeholder="https://..."
        value="<?= $appData['otherurl'] ?? '' ?>" oninput="validateLink(this,'otherurl_error')">
        <div class="text-danger small d-none" id="otherurl_error"></div> -->

    <!-- 
    <button type="button" class="btn btn-primary im-button mt-4" onclick="savePlatformLinks()">
        Continue
    </button> -->
</div>

<!-- step 6 name-->
<div class="col-md-8 step-section" id="step6">
    <div class="mb-3">
        <span class="back-btn" onclick="goPrev(6)">← Back</span>
    </div>
    <h6 class="text-muted mb-3">Authorized Signatory 1</h6>
    <h2 class="rz-title">Add your Name</h2>

    <p class="mb-4 text-muted">
        Let us know the name of the person who'll be completing the onboarding
    </p>
    <hr class="my-4">
    <label class="form-label">Applicant Name</label>
    <input type="text" class="form-control" id="applicantname" name="applicantname" placeholder="Add your name here"
        value="<?= $appData['applicantname'] ?>">
    <div id="applicantname-error" class="text-danger small d-none"></div>
    <button type="button" class="btn btn-primary im-button" onclick="saveAndNext(6,7)">
        Continue
    </button>
</div>

<!-- review -->

<div class="col-md-8 step-section " id="step777777">

    <div class="mb-3">
        <span class="back-btn" onclick="goPrev(7)">← Back</span>
    </div>
    <h6 class="text-muted mb-3">Authorized Signatory 1</h6>

    <h2 class="rz-title">Review Your Personal Info</h2>
    <h4 class="text-muted mb-4">Basic details</h4>

    <hr>

    <!-- PERSONAL PAN -->
    <div class="review-item">
        <div>
            <label class="review-label">Personal PAN</label>
            <div class="review-value" id="preview_pannumber">
                <?= $appData['pannumber'] ?>
            </div>
        </div>
        <!-- <a onclick="goPrev(10)">✏</a> -->
    </div>

    <hr>

    <!-- PAN FILE -->
    <div class="review-item">
        <div style="max-width:300px !important">
            <label class="review-label">PAN Upload</label>

            <div class="review-value" id="preview_panfile" style="max-width:300px !important">

                <?php if (!empty($docData['personalpanfile'])) { ?>

                    <a href="<?= $docData['personalpanfile'] ?>" target="_blank">
                        View Document
                    </a>

                <?php } else { ?>

                    Not Uploaded

                <?php } ?>

            </div>

        </div>
        <!-- <a onclick="goPrev(16)">✏</a> -->
    </div>

    <hr>

    <!-- NAME -->
    <div class="review-item">
        <div>
            <label class="review-label">Full Name</label>
            <div class="review-value" id="preview_applicantname">
                <?= $appData['applicantname'] ?>
            </div>
        </div>
        <!-- <a onclick="goPrev(7)">✏</a> -->
    </div>

    <hr>

    <!-- AADHAAR -->
    <div class="review-item">
        <div>
            <label class="review-label">Aadhaar Number</label>
            <div class="review-value" id="preview_aadhaarnumber">
                <?= $appData['aadhaarnumber'] ?>
            </div>
        </div>
        <!-- <a onclick="goPrev(12)">✏</a> -->
    </div>

    <hr>

    <!-- AADHAAR FILE -->
    <div class="review-item">
        <div>
            <label class="review-label">Aadhaar Upload</label>

            <div class="review-value" id="preview_aadhaarfile" style="max-width:300px !important">

                <?php if (!empty($docData['aadhaarfile'])) { ?>

                    <a href="<?= $docData['aadhaarfile'] ?>" target="_blank">
                        View Document
                    </a>

                <?php } else { ?>

                    Not Uploaded

                <?php } ?>

            </div>

        </div>
        <!-- <a onclick="goPrev(15)">✏</a> -->
    </div>

    <hr>

    <!-- ADDRESS PROOF -->
    <div class="review-item">
        <div>
            <label class="review-label">Address Proof</label>

            <div class="review-value" id="preview_addressfile" style="max-width:300px !important">

                <?php if (!empty($docData['addressfile'])) { ?>

                    <a href="<?= $docData['addressfile'] ?>" target="_blank">
                        View Document
                    </a>

                <?php } else { ?>

                    Not Uploaded

                <?php } ?>

            </div>

        </div>
        <!-- <a onclick="goPrev(17)">✏</a> -->
    </div>

    <hr>

    <!-- PHOTO -->
    <div class="review-item">
        <div>
            <label class="review-label">Photograph</label>

            <div class="review-value" id="preview_photo" style="max-width:300px !important">

                <?php if (!empty($docData['photograph'])) { ?>

                    <img src="<?= $docData['photograph'] ?>" style="height:60px;border-radius:6px">

                <?php } else { ?>

                    Not Uploaded

                <?php } ?>

            </div>

        </div>
        <!-- <a onclick="goPrev(18)">✏</a> -->
    </div>

    <hr>

    <!-- SIGNATURE -->
    <div class="review-item">
        <div>
            <label class="review-label">Signature</label>

            <div class="review-value" id="preview_signature" style="max-width:300px !important">

                <?php if (!empty($docData['signatorysignfile'])) { ?>

                    <img src="<?= $docData['signatorysignfile'] ?>" style="height:40px">

                <?php } else { ?>

                    Not Uploaded

                <?php } ?>

            </div>

        </div>
        <!-- <a onclick="goPrev(19)">✏</a> -->
    </div>

    <hr>

    <div class="d-flex gap-2 ">

        <button class="btn btn-light im-skip skipBtn" onclick="skipSection()">
            Skip
        </button>

        <button class="btn btn-primary im-skip addSignatoryBtn" onclick="goNext(7)">
            Add Signatory
        </button>

        <button class="btn btn-primary im-skip ctnbtn" onclick="goNext(7)">
            Continue
        </button>


    </div>

</div>

<!-- add  signatory or skip -->
<div class="col-md-8 step-section " id="step7" style="min-height:70vh;">

    <div class="w-100" style="max-width:520px;">

        <!-- BACK -->
        <div class="mb-3">
            <span class="back-btn" onclick="goPrev(7)">← Back</span>
        </div>

        <!-- CARD -->
        <div class="d-flex align-items-center justify-content-center" style="min-height:70vh;">

            <div class="card border-0 shadow-md rounded-4 text-center p-4 p-md-5" style="max-width:520px; width:100%;">

                <h6 class="text-muted mb-2">Authorized Signatory</h6>

                <h2 class="fw-bold mb-3" style="font-size:42px; line-height:1.2;">
                    Add Another <br> Signatory?
                </h2>

                <p class="text-muted mb-4">
                    You can add another authorized person for your business.
                    Or continue if not required.
                </p>

                <hr class="my-4">

                <div class="d-grid gap-3">

                    <button class="btn btn-primary rounded-pill py-2 fw-semibold premium-btn-primary "
                        onclick="saveOnboardingStep(2); goNext(7)">
                        + Add Signatory
                    </button>

                    <button class="btn rounded-pill py-2 fw-semibold premium-btn-secondary skipBtn"
                        onclick="saveOnboardingStep(2); skipSection()">
                        Skip for now
                    </button>

                </div>

            </div>

        </div>

    </div>

</div>

<!-- business category -->
<div class="col-md-8 step-section active" id="step8">

    <div class="mb-3">
        <span class="back-btn d-none" onclick="goPrev(8)">← Back</span>
    </div>

    <h2 class="rz-title text-left">Select your Business Type</h2>
    <p class="text-muted text-left mb-4">
        Choose the category that best describes your business
    </p>

    <hr>

    <?php
    $entitySaved      = trim((string)($appData['entity'] ?? ''));
    $panConfirmation  = strtolower(trim((string)($appData['pan_confirmation'] ?? '')));
    $entityLocked     = ($panConfirmation === 'verified' && $entitySaved !== '');

    /* icon mapping for locked card */
    $entityIcons = [
        'Public Ltd.'    => 'bx-buildings',
        'Pvt. Ltd.'      => 'bx-building-house',
        'Partnership'    => 'bx-group',
        'LLP'            => 'bx-briefcase',
        'Proprietorship' => 'bx-user',
        'Trust' => 'bx-building',
    ];
    $lockedIcon = $entityIcons[$entitySaved] ?? 'bx-buildings';
    ?>

    <input type="hidden" id="entity" value="<?= htmlspecialchars($entitySaved) ?>">

    <?php if ($entityLocked): ?>

        <!-- ===== LOCKED ENTITY CARD ===== -->
        <style>
            .entity-lock-wrap {
                margin-top: 12px;
            }

            .entity-lock-card {
                background:
                    linear-gradient(135deg, rgba(240, 253, 244, 0.78), rgba(255, 255, 255, 0.96) 42%, rgba(239, 246, 255, 0.72));
                border: 1px solid rgba(187, 247, 208, 0.82);
                border-radius: 18px;
                padding: 24px;
                box-shadow:
                    0 1px 0 rgba(255, 255, 255, 0.9) inset,
                    0 14px 38px rgba(22, 163, 74, 0.10),
                    0 3px 10px rgba(15, 23, 42, 0.04);
                position: relative;
                overflow: hidden;
            }

            .entity-lock-card::before {
                content: "";
                position: absolute;
                inset: -35% -20% auto auto;
                width: 220px;
                height: 220px;
                background: radial-gradient(circle, rgba(34, 197, 94, 0.16), transparent 68%);
                pointer-events: none;
            }

            .entity-lock-head {
                display: flex;
                align-items: center;
                gap: 16px;
                position: relative;
                z-index: 1;
            }

            .entity-lock-ic {
                width: 54px;
                height: 54px;
                border-radius: 16px;
                background: rgba(239, 246, 255, 0.92);
                color: #2563eb;
                display: grid;
                place-items: center;
                font-size: 28px;
                flex-shrink: 0;
                box-shadow: 0 8px 20px rgba(37, 99, 235, 0.10);
            }

            .entity-lock-body {
                flex: 1;
                min-width: 0;
            }

            .entity-lock-label {
                font-size: 13px;
                font-weight: 700;
                color: #64748b;
                margin: 0 0 4px;
                display: flex;
                align-items: center;
                gap: 6px;
                letter-spacing: 0.4px;
            }

            .entity-lock-label i {
                font-size: 15px;
                color: #64748b;
            }

            .entity-lock-name {
                font-size: 24px;
                font-weight: 800;
                color: #111827;
                margin: 0;
                letter-spacing: -0.2px;
            }

            .entity-lock-sub {
                font-size: 13px;
                color: #64748b;
                margin: 5px 0 0;
            }

            .entity-lock-msg {
                margin-top: 18px;
                padding: 13px 15px;
                background: rgba(248, 250, 252, 0.78);
                border: 1px solid rgba(226, 232, 240, 0.95);
                border-radius: 14px;
                color: #475569;
                font-size: 13.5px;
                font-weight: 650;
                display: flex;
                align-items: center;
                gap: 10px;
                position: relative;
                z-index: 1;
            }

            .entity-lock-msg i {
                font-size: 20px;
                color: #16a34a;
                flex-shrink: 0;
            }

            .entity-lock-continue {
                display: inline-flex;
                align-items: center;
                justify-content: center;
                gap: 9px;
                margin-top: 20px;
                padding: 13px 18px;
                background: linear-gradient(135deg, #2563eb, #1d4ed8);
                color: #fff;
                border: none;
                border-radius: 13px;
                font-size: 15px;
                font-weight: 700;
                cursor: pointer;
                transition: 0.2s ease;
                width: 100%;
                box-shadow: 0 10px 24px rgba(37, 99, 235, 0.20);
                position: relative;
                z-index: 1;
            }

            .entity-lock-continue:hover {
                transform: translateY(-1px);
                box-shadow: 0 14px 30px rgba(37, 99, 235, 0.26);
            }

            .entity-lock-continue i {
                font-size: 18px;
            }
        </style>

        <div class="entity-lock-wrap">
            <div class="entity-lock-card">

                <div class="entity-lock-head">
                    <div class="entity-lock-ic">
                        <i class="bx <?= htmlspecialchars($lockedIcon) ?>"></i>
                    </div>
                    <div class="entity-lock-body">
                        <div class="entity-lock-label">
                            <i class="bx bxs-lock-alt"></i> Verified Entity Type
                        </div>
                        <h3 class="entity-lock-name"><?= htmlspecialchars($entitySaved) ?></h3>
                        <p class="entity-lock-sub">Locked based on your verified PAN details</p>
                    </div>
                </div>

                <div class="entity-lock-msg">
                    <i class="bx bxs-check-shield"></i>
                    <span>You can't edit the entity type once your PAN is verified.</span>
                </div>

                <button type="button" class="entity-lock-continue"
                    onclick="selectEntity(this, '<?= htmlspecialchars($entitySaved, ENT_QUOTES) ?>', 8)">
                    Continue <i class="bx bx-right-arrow-alt"></i>
                </button>

            </div>
        </div>

    <?php else: ?>

        <!-- ===== SELECTION GRID — driven by admin Settings → Entity Types ===== -->
        <div class="business-grid">
            <?php
                require_once __DIR__ . '/lib/settings_helper.php';
                $__ob_enabled = settings_enabled_entities();
                if (empty($__ob_enabled)) {
                    $__ob_enabled = ['Public Ltd','Pvt Ltd','Partnership','LLP','Proprietorship','Trust'];
                }
                /* settings-key → [form value (kept as historic DB value), icon, label, next-step] */
                $__ob_map = [
                    'Public Ltd'     => ['Public Ltd.',    'bx-buildings',      'Public Ltd.',    8],
                    'Pvt Ltd'        => ['Pvt. Ltd.',      'bx-building-house', 'Pvt Ltd.',       8],
                    'Partnership'    => ['Partnership',    'bx-group',          'Partnership',    8],
                    'LLP'            => ['LLP',            'bx-briefcase',      'LLP',            8],
                    'Proprietorship' => ['Proprietorship', 'bx-user',           'Proprietorship', 8],
                    'Trust'          => ['Trust',          'bx-building',       'Trust',          8],
                
                    // 'Society'        => ['Society',        'bx-group',          'Society',        8],
                ];
                foreach ($__ob_enabled as $__ent) {
                    if (!isset($__ob_map[$__ent])) continue;
                    list($__val, $__icon, $__lbl, $__nxt) = $__ob_map[$__ent];
                    $__vEsc = htmlspecialchars($__val, ENT_QUOTES);
                    $__lEsc = htmlspecialchars($__lbl);
                    echo '<button class="biz-card" data-value="' . $__vEsc . '" onclick="selectEntity(this,\'' . $__vEsc . '\',' . (int)$__nxt . ')">'
                       . '<i class="bx ' . $__icon . '"></i><span>' . $__lEsc . '</span></button>';
                }
            ?>
        </div>

    <?php endif; ?>

</div>


<?php if ($fieldhide): ?>
    <!-- business details -->
    <!-- signatory details personal 1-->

    <!-- personal 9 pan -->

    <div class="col-md-8 step-section " id="step555">
        <div class="mb-3">
            <span class="back-btn" onclick="goPrev(4)">← Back</span>
        </div>
        <h6 class="text-muted mb-3">Authorized Signatory 1</h6>
        <h2 class="rz-title">Enter your Personal PAN Number</h2>
        <p class="mb-4 text-muted">
            We will use this PAN to verify your identity and fetch your business details.
        </p>
        <hr class="my-4">
        <div class="col-md-12">
            <label class="form-label">PAN Number</label>
            <input type="text" class="form-control" name="pannumber" id="pannumber" maxlength="10" placeholder="ABCDE1234F"
                value="<?= $appData['pannumber'] ?>" oninput="this.value=this.value.toUpperCase()">
            <div class="text-danger mt-1 d-none" id="error-pannumber">
                Invalid PAN format (e.g., AAAAA9999A)
            </div>
            <div id="pannumber-error" class="text-danger small d-none"></div>
            <div class="text-danger mt-1 d-none" id="error-pannumber"></div>
            <small class="text-muted">
                Only Individual PAN allowed
            </small>
        </div>
        <button type="button" class="btn btn-primary im-button" onclick="savePanAndNext()">
            Continue
        </button>
    </div>

<?php endif; ?>

<!-- kyc flow -->
<div class="col-md-8 step-section " id="step9">

    <div class="mb-3">
        <span class="back-btn" onclick="goPrev(9)">← Back</span>
    </div>

    <h2 class="rz-title">Verify Your Identity</h2>

    <p class="text-muted mb-4">
        Complete your KYC to verify your identity and enable secure transactions.
    </p>

    <hr class="my-4">
    <div id="kyc-fireworks"></div>

    <?php
    $isVerified = ($appData['kyc_status_auth1'] ?? '') === 'verified';
    $isLocked = ($appData['kyc_locked_auth1'] ?? '') === 'yes';
    ?>

    <div class="kyc-wrapper">

        <?php if (!$isVerified): ?>

            <!-- ❌ NOT VERIFIED -->

            <!-- <div class="kyc-hero">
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

            <button class="kyc-btn" id="startKycBtn" onclick="startKYC()">
                Start KYC
            </button>

        <?php else: ?>

            <!-- ✅ VERIFIED -->

            <?php if ($isLocked): ?>
                <div class="kyc-locked-msg">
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
                        <?php if (!empty($photo)): ?>
                            <img src="<?= $photo ?>" style="width:95px;border-radius:8px;">
                        <?php endif; ?>

                        <div class="aadhaar-name"><?= $name ?></div>
                        <div class="aadhaar-info">DOB: <?= $dob ?></div>
                        <div class="aadhaar-info"><?= $aadhaarMasked ?></div>
                    </div>

                    <div style="width:60%;background:#f7f7f7;padding:10px;border-radius:10px;
word-wrap: break-word; overflow-wrap: break-word; white-space: normal;" class="kyc_box">
                        <b>Address</b><br>
                        <?= $address ?>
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
                        <p><?= $panMasked ?></p>
                    </div>

                    <div>
                        <small>Name</small>
                        <p><?= $name ?></p>
                    </div>

                    <div>
                        <small>DOB</small>
                        <p><?= $dob ?></p>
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

                <?php if (!$isLocked): ?>
                    <div id="notYouBtn">
<button id="notYouBtn" class="kyc-btn-secondary" onclick="resetKYC()">
                        Not You?
                    </button>
                    </div>
                <?php endif; ?>

                <button class="kyc-btn-primary" onclick="continueKYC(<?= $isLocked ? 'true' : 'false' ?>)">
                    Continue
                </button>

            </div>

        <?php endif; ?>

    </div>

</div>


<?php if ($fieldhide): ?>
    <!-- step 10 pan verify -->
    <div class="col-md-8 step-section" id="step10">
        <div class="mb-3">
            <span class="back-btn" onclick="goPrev(10)">← Back</span>
        </div>
        <h6 class="text-muted mb-3">Authorized Signatory 1</h6>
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
            <button class="btn btn-light border flex-fill" onclick="goPrev(9)">
                Edit PAN
            </button>
            <button class="btn btn-primary flex-fill" onclick="confirmPANName()">
                Yes, Confirm
            </button>
        </div>
    </div>
<?php endif; ?>


<?php if ($fieldhide): ?>
    <!-- aadhaar card 12-->
    <!-- STEP 11 -->
    <div class="col-md-8 step-section" id="step11">
        <div class="mb-3">
            <span class="back-btn" onclick="goPrev(11)">← Back</span>
        </div>
        <h6 class="text-muted mb-3">Authorized Signatory 1</h6>
        <h2 class="rz-title">Enter your Aadhaar Number</h2>
        <p class="mb-4 text-muted">
            We will verify your Aadhaar number using OTP.
        </p>
        <hr class="my-4">
        <div class="col-md-12">
            <label class="form-label">Aadhaar Number</label>
            <input type="text" inputmode="numeric" pattern="[0-9]*" class="form-control" name="aadhaarnumber"
                id="aadhaarnumber" placeholder="Enter 12-digit Aadhaar number" maxlength="12"
                value="<?= $appData['aadhaarnumber'] ?>" oninput="this.value=this.value.replace(/[^0-9]/g,'')"
                onblur="validateAadhaar(this,'aadhaarnumber-error')">
            <div id="aadhaarnumber-error" class="text-danger d-none">
                Please enter a valid 12-digit Aadhaar number.
            </div>

            <div id="aadhaarnumber-error" class="text-danger small d-none"></div>
        </div>
        <button type="button" class="btn btn-primary im-button" onclick="saveAndNext(11,12)">
            Continue
        </button>
    </div>
<?php endif; ?>


<?php if ($fieldhide): ?>
    <!-- step 12 for otp verify -->
    <!-- STEP 12 -->
    <div class="col-md-8 step-section" id="step12">
        <div class="mb-3">
            <span class="back-btn" onclick="goPrev(12)">← Back</span>
        </div>
        <h6 class="text-muted mb-3">Authorized Signatory 1</h6>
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
            <a href="#" class="otp-aadhaarresend">Resend OTP</a>
        </div>
        <div id="aadhaar-otp-error" class="text-danger mt-2 d-none"></div>
        <button type="button" class="btn btn-primary im-button" onclick="verifyAadhaarOTP()">
            Verify & Continue
        </button>
    </div>
<?php endif; ?>

<?php if ($fieldhide): ?>
    <!-- step 13 business-category  -->
    <!-- <div class="col-md-8 step-section" id="step13">
    <div class="mb-3"><span class="back-btn" onclick="goPrev(13)">← Back</span></div>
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
</div> -->
<?php endif; ?>

<div class="col-md-8 step-section" id="step13">

    <div class="mb-3">
        <span class="back-btn" onclick="goPrev(13)">← Back</span>
    </div>

    <h2 class="rz-title">Business Category</h2>
    <p class="text-muted mb-4">
        Select the category that best describes your business.
    </p>

    <hr>

    <!-- CATEGORY -->

    <label class="form-label">Business Category</label>



    <select class="form-control mb-3" id="businesscategory" onchange="loadSubCategories()" data-saved="<?= htmlspecialchars($appData['businesscategory'] ?? '', ENT_QUOTES) ?>">

        <option value="">Select Category</option>

        <option value="Automotive" <?= ($appData['businesscategory'] == "Automotive") ? 'selected' : '' ?>>
            Automotive
        </option>

        <option value="Bill Payments" <?= ($appData['businesscategory'] == "Bill Payments") ? 'selected' : '' ?>>
            Bill Payments
        </option>

        <option value="Digital Goods" <?= ($appData['businesscategory'] == "Digital Goods") ? 'selected' : '' ?>>
            Digital Goods
        </option>

        <option value="Ecommerce/Retail" <?= ($appData['businesscategory'] == "Ecommerce/Retail") ? 'selected' : '' ?>>
            Ecommerce / Retail
        </option>

        <option value="Education" <?= ($appData['businesscategory'] == "Education") ? 'selected' : '' ?>>
            Education
        </option>

        <option value="Financial Services" <?= ($appData['businesscategory'] == "Financial Services") ? 'selected' : '' ?>>
            Financial Services
        </option>

        <option value="Gaming" <?= ($appData['businesscategory'] == "Gaming") ? 'selected' : '' ?>>
            Gaming
        </option>

        <option value="Healthcare & Medical" <?= ($appData['businesscategory'] == "Healthcare & Medical") ? 'selected' : '' ?>>
            Healthcare & Medical
        </option>

        <option value="Restaurants & Dining" <?= ($appData['businesscategory'] == "Restaurants & Dining") ? 'selected' : '' ?>>
            Restaurants & Dining
        </option>

        <option value="Travel" <?= ($appData['businesscategory'] == "Travel") ? 'selected' : '' ?>>
            Travel
        </option>

    </select>


    <input type="hidden" id="saved_subcategory" value="<?= htmlspecialchars($appData['businesssubcategory'] ?? '') ?>">

    <!-- SUB CATEGORY -->

    <div id="subcategory-wrapper" style="">

        <label class="form-label">Business Sub Category</label>

        <select class="form-control mb-3" id="businesssubcategory"
            data-selected="<?= $appData['businesssubcategory'] ?>">
            <option value="">Select Sub Category</option>
        </select>

    </div>


    <hr class="my-4">


    <!-- WEBSITE SECTION (UNCHANGED) -->

    <h5 class="rz-title mt-2" style="font-size: 40px;">Accept Payments on</h5>

    <p class="mb-4 text-muted">
        Tell us where customers will make payments.
    </p>


    <label class="form-label">Website
        <span style="font-size:12px;color:#888;font-weight:400;">(Optional)</span>
    </label>
    <input type="text" class="form-control mb-3" id="url" placeholder="https://example.com"
        value="<?= $appData['url'] ?>" oninput="validateLink(this,'url_error')">
    <div class="text-danger small " id="url_error"></div>


    <label class="form-label">Android App URL
        <span style="font-size:12px;color:#888;font-weight:400;">(Optional)</span>
    </label>
    <input type="text" class="form-control mb-3" id="appurl1" placeholder="https://play.google.com/store/apps/..."
        value="<?= $appData['appurl1'] ?? '' ?>" oninput="validateLink(this,'appurl1_error')">
    <div class="text-danger small d-none" id="appurl1_error"></div>


    <label class="form-label">iOS App URL
        <span style="font-size:12px;color:#888;font-weight:400;">(Optional)</span>
    </label>
    <input type="text" class="form-control mb-3" id="appurl2" placeholder="https://apps.apple.com/..."
        value="<?= $appData['appurl2'] ?? '' ?>" oninput="validateLink(this,'appurl2_error')">
    <div class="text-danger small d-none" id="appurl2_error"></div>


    <label class="form-label">Other Link (Instagram / WhatsApp / etc)
        <span style="font-size:12px;color:#888;font-weight:400;">(Optional)</span>
    </label>
    <input type="text" class="form-control" id="otherurl" placeholder="https://..."
        value="<?= $appData['otherurl'] ?? '' ?>" oninput="validateLink(this,'otherurl_error')">
    <div class="text-danger small d-none" id="otherurl_error"></div>


    <div id="businesscategory-error" class="text-danger small d-none"></div>

    <div id="businesssubcategory-error" class="text-danger small d-none"></div>

    <button class="btn btn-primary im-button mt-4" onclick="validateAndSaveCategory()">
        Continue
    </button>

</div>

<!-- Step 21 GST Details -->
<div class="col-md-8 step-section " id="step21">

    <div class="mb-3">
        <span class="back-btn" onclick="goPrev(21)">← Back</span>
    </div>
    <h2 class="rz-title">Enter your GSTIN Number</h2>
    <p class="text-muted mb-4">
        We will use this GSTIN to fetch your business details.
    </p>
    <hr class="my-4">
    <?php if (($appData['gst_verified'] ?? '') !== 'verified') { ?>

        <div id="gstin_box">
            <label for="gstin" class="form-label">GSTIN</label>
            <input type="text" class="form-control" id="gstin" name="gstin" maxlength="15" placeholder="22ABCDE1234F1Z5"
                value="<?= $appData['gstin'] ?>"
                oninput="this.value=this.value.toUpperCase().replace(/[^A-Z0-9]/g, '').slice(0,15)" onblur="saveGSTIN()">
            <div id="gstin-error" class="text-danger mt-1 d-none">
                Enter a valid 15-character GSTIN
            </div>

            <!-- Loader -->
            <div id="gstLoader" class="mt-2 text-muted d-none">
                Fetching GST details...
            </div>

            <!-- Error -->
            <div id="gstErrorBox" class="text-danger mt-2 d-none"></div>

            <div id="gstin-error" class="text-danger small d-none"></div>



            <?php if (strtolower(trim($appData['entity'])) == 'proprietorship' ||  strtolower(trim($appData['entity'])) == 'trust') { ?>

                <!-- Proprietorship: GST optional, but skipping requires declaration consent -->
                <?php $__gstConsented = (strtolower(trim((string)($appData['gst_declaration'] ?? ''))) === 'yes'); ?>

                <div class="mt-4" id="gstDeclBox"
                     style="background:#eff6ff;border:1px solid #bfdbfe;border-radius:10px;padding:14px 16px;">
                    <label style="display:flex;align-items:flex-start;gap:10px;cursor:pointer;margin:0;">
                        <input type="checkbox" id="gstDeclChk" onchange="gstDeclToggle()"
                               <?= $__gstConsented ? 'checked' : '' ?>
                               style="margin-top:3px;width:16px;height:16px;accent-color:#2563eb;flex:0 0 auto;">
                        <span style="font-size:13px;color:#1e3a5f;line-height:1.55;">
                            I don't have a GSTIN. I have read &amp; agree to the
                            <a href="assets/pdf/gstdeclaration.pdf" target="_blank"
                               onclick="event.stopPropagation()"
                               style="color:#2563eb;font-weight:600;text-decoration:underline;">GST&nbsp;Declaration</a>.
                            <br><small class="text-muted">Ticking this will automatically attach the declaration as your GST document.</small>
                        </span>
                    </label>
                    <div id="gstDeclErr" class="text-danger small mt-2 d-none"></div>
                </div>

                <div class="d-flex gap-2 mt-4">
                    <button id="gstSkipBtn" class="btn btn-light im-skip mt-4"
                            onclick="gstSkipWithDecl()" <?= $__gstConsented ? '' : 'disabled' ?>
                            style="<?= $__gstConsented ? '' : 'opacity:.55;cursor:not-allowed;' ?>">
                        Skip
                    </button>
                    <button id="gstBtn" class="btn btn-primary im-skip mt-4" onclick="saveGSTIN()">
                        Continue
                    </button>
                </div>

                <script>
                    function gstDeclToggle() {
                        var cb  = document.getElementById('gstDeclChk');
                        var btn = document.getElementById('gstSkipBtn');
                        var err = document.getElementById('gstDeclErr');
                        if (!cb || !btn) return;
                        btn.disabled = !cb.checked;
                        btn.style.opacity = cb.checked ? '' : '.55';
                        btn.style.cursor  = cb.checked ? '' : 'not-allowed';
                        if (err) err.classList.add('d-none');
                    }

                    /* Skip = consent + auto-attach declaration PDF as GST doc, then move on.
                       Without the checkbox, skip is blocked (server re-checks too). */
                    function gstSkipWithDecl() {
                        var cb  = document.getElementById('gstDeclChk');
                        var btn = document.getElementById('gstSkipBtn');
                        var err = document.getElementById('gstDeclErr');
                        if (!cb || !cb.checked) {
                            if (err) {
                                err.innerText = 'Please tick the GST Declaration consent to continue without a GSTIN.';
                                err.classList.remove('d-none');
                            }
                            return;
                        }
                        btn.disabled = true;
                        btn.innerText = 'Saving…';
                        var id = document.getElementById('application_id').value;
                        fetch('ajax/gst_declaration_consent.php', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                            body: 'application_id=' + encodeURIComponent(id)
                        })
                        .then(function (r) { return r.json(); })
                        .then(function (d) {
                            btn.innerText = 'Skip';
                            btn.disabled = false;
                            if (d.status === 'success') {
                                /* reflect auto-attached doc in the GST upload step preview */
                                var pv = document.getElementById('gstinfilepreview');
                                if (pv) pv.innerHTML = '<div>📄 <a href="assets/pdf/gstdeclaration.pdf" target="_blank">GST Declaration (auto-attached)</a></div>';
                                goNext(21);
                            } else {
                                if (err) {
                                    err.innerText = d.message || 'Could not save consent — try again.';
                                    err.classList.remove('d-none');
                                }
                            }
                        })
                        .catch(function () {
                            btn.innerText = 'Skip';
                            btn.disabled = false;
                            if (err) {
                                err.innerText = 'Network error — try again.';
                                err.classList.remove('d-none');
                            }
                        });
                    }
                </script>

            <?php } else { ?>

                <!-- Normal button -->
                <button id="gstBtn" class="btn btn-primary im-button" onclick="saveGSTIN()">
                    Continue
                </button>

            <?php } ?>


        </div>
    <?php } else { ?>
        <div
            style="background:#ecfdf5; border:1px solid #bbf7d0; padding:10px 14px; border-radius:8px; display:flex; justify-content:space-between; align-items:center; margin-top:10px;">
            <input type="text" hidden class="form-control" id="gstin" name="gstin" maxlength="15"
                placeholder="22ABCDE1234F1Z5" value="<?= $appData['gstin'] ?>"
                oninput="this.value=this.value.toUpperCase().replace(/[^A-Z0-9]/g, '').slice(0,15)" onblur="saveGSTIN()">
            <div style="font-size:13px; color:#065f46;">
                GSTIN: <strong id="verifiedGST"><?= $appData['gstin'] ?></strong>
                <span style="margin-left:8px;">✅ You're verified</span>
            </div>

        </div>

        <button id="gstBtn" class="btn btn-primary im-button mt-4" onclick="goNext(21)">
            Continue
        </button>
    <?php } ?>
</div>

<!-- step22 Company/Business Name -->
<div class="col-md-8 step-section " id="step22">

    <div class="mb-3">
        <span class="back-btn" onclick="goPrev(22)">← Back</span>
    </div>

    <h2 class="rz-title">Verify Business Details</h2>

    <p class="text-muted mb-4">
        We fetched your business details from GSTIN. Please review and update if required.
    </p>

    <hr class="my-4">

    <?php if (($appData['gst_verified'] ?? '') !== 'verified') { ?>

        <div id="confirm_box">


            <!-- Business Name -->

            <div class="col-md-12 mb-3">

                <label class="form-label">Company Name</label>

                <input type="text" class="form-control" id="businessname" value="<?= $appData['businessname'] ?>"
                    placeholder="Company Name" <?= ($isProprietorship || $isTrust)? '' : 'readonly' ?>>
            </div>
            <div id="businessError"

                class="text-danger small mt-1 d-none">

            </div>

            <!-- GST STATUS -->

            <div class="col-md-12 mb-3">

                <label class="form-label">GST Status</label>

                <input type="text" class="form-control" id="gststatus" maxlength="20"
                    value="<?= !empty($appData['gststatus']) ? htmlspecialchars($appData['gststatus']) : 'Not Defined' ?>"
                    readonly disabled style="cursor:not-allowed;background:#f1f5f9;">
            </div>

            <!-- GST STATUS -->

            <div class="col-md-12 mb-3"<?= ($isProprietorship || $isTrust) ? ' style="display:none"' : '' ?>>

                <label class="form-label">Nature of Business</label>

                <input type="text" class="form-control" id="nob" maxlength="20"
                    value="<?= !empty($appData['nob']) ? htmlspecialchars($appData['nob']) : 'Not Defined' ?>" <?= ($isProprietorship || $isTrust) ? '' : 'readonly' ?>>

            </div>

            <!-- DATE OF INCORPORATION -->

            <div class="col-md-12 mb-3">

                <label class="form-label">Date of Incorporation</label>

                <input type="date" class="form-control" id="doi" value="<?= $appData['doi'] ?>" onchange="formatDOI()"
                    <?= ($isProprietorship || $isTrust) ? '' : 'readonly' ?>>

                <small class="text-muted">

                    Preview :
                    <span id="doiPreview">

                        <?= !empty($appData['doi']) ? date("d M Y", strtotime($appData['doi'])) : '' ?>

                    </span>

                </small>

            </div>

            <div>

                <!-- <div class="mt-2 text-danger small">
                    Once you continue, you won't be able to edit your GST number.* 
                </div> -->

                <div class="d-flex gap-2 mt-4">

                    <?php if (strtolower(trim($appData['entity'])) == 'proprietorship' || strtolower(trim($appData['entity'])) == 'trust' ) { ?>

                        <!-- Proprietorship button -->
                        <button class="btn btn-primary im-skip mt-4" onclick="savePropBusinessDetails()">
                            Continue
                        </button>

                    <?php } else { ?>

                        <!-- Normal button -->
                        <button class="btn btn-light im-skip mt-4" onclick="nextStepUI(26)">
                            Not You?
                        </button>
                        <button class="btn btn-primary im-skip mt-4" onclick="saveBusinessDetails()">
                            Continue
                        </button>

                    <?php } ?>



                </div>

            </div>

        </div>
    <?php } else { ?>

        <div
            style="background:#f0fdf4; border:1px solid #bbf7d0; padding:12px 14px; border-radius:8px; font-size:13px; color:#065f46; margin-top:10px;">

            <div><strong>Company:</strong> <?= $appData['businessname'] ?></div>
            <div><strong>GST Status:</strong>
                <?= !empty($appData['gststatus']) ? htmlspecialchars($appData['gststatus']) : 'Not Defined' ?></div>
            <div><strong>Nature of Business:</strong>
                <?= !empty($appData['nob']) ? htmlspecialchars($appData['nob']) : 'Not Defined' ?></div>

            <div style="margin-top:6px;">
                ✅ Verified &nbsp; • &nbsp; 🔒 Editing Disabled
            </div>

        </div>
        <button class="btn btn-primary im-button mt-4" style="background: #0163ad;" onclick="goNext(22)">
            Continue
        </button>

    <?php } ?>

</div>

<!-- step24 Business Address & operating address -->
<div class="col-md-8 step-section" id="step24">

    <div class="mb-3">
        <span class="back-btn" onclick="goPrev(24)">← Back</span>
    </div>

    <h2 class="rz-title">Business Address</h2>

    <p class="text-muted mb-4">
        Enter your registered and operating business address.
    </p>

    <hr class="my-4">

    <!-- Registered Address -->
    <div class="mb-3">
        <label class="form-label">Registered Business Address</label>
        <input type="text" class="form-control" id="registeredbsuiness" placeholder="Enter Registered Address"
            value="<?= $appData['registeredbsuiness'] ?>"<?= ($isProprietorship || $isTrust ) ? '' : 'readonly' ?>>
    </div>


    <!-- checkbox -->
    <div class="form-check mb-3">
        <input class="form-check-input" type="checkbox" id="sameAddress" onchange="copyRegisteredAddress(this)">

        <label class="form-check-label" for="sameAddress">
            Operating address same as registered address
        </label>
    </div>

    <!-- Operating Address -->
    <div class="mb-3">
        <label class="form-label">Operating Address</label>

        <input type="text" class="form-control" id="operatingaddress" placeholder="Enter Operating Address"
            value="<?= $appData['operatingaddress'] ?>">
    </div>


    <div id="operatingaddress-error" class="text-danger small d-none"></div>

    <button class="btn btn-primary im-button" onclick="saveBusinessAddress()">
        Continue
    </button>

</div>
<!-- Business pancard -->
<div class="col-md-8 step-section" id="step27">

    <div class="mb-3">
        <span class="back-btn" onclick="goPrev(27)">← Back</span>
    </div>

    <h2 class="rz-title">Business PAN Number</h2>

    <p class="text-muted mb-4">
        Enter the PAN number of your business as per official records.
    </p>

    <hr class="my-4">

    <div>

    </div>

    <div id="step27_box">

        <?php if ($appData['pan_confirmation'] === 'verified') { ?>

            <!-- ✅ VERIFIED UI -->
            <div class="pan-verified-card text-center p-4">

                <div class="verified-icon mb-3">
                    ✔
                </div>

                <h4 class="mb-2">PAN Verified</h4>

                <div class="pan-number-box mb-2">
                    <?= substr($appData['pan'], 0, 5) . "****" . substr($appData['pan'], -1) ?>
                </div>

                <p class="text-muted small mb-4">
                    This PAN is verified. You cannot edit it.
                </p>

                <button class="btn btn-primary im-button w-100 mt-2" onclick="goNext(27)">
                    Continue
                </button>

            </div>

        <?php } else { ?>

            <!-- 🔥 NORMAL INPUT FLOW -->

            <div class="col-md-12">
                <label class="form-label">Business PAN Number</label>

                <input type="text" class="form-control" id="pan" name="pan" placeholder="ABCCE1234F"
                    value="<?= $appData['pan'] ?>"
                    oninput="this.value = this.value.toUpperCase().replace(/[^A-Z0-9]/g, '').slice(0,10)" maxlength="10">

                <div class="text-danger mt-1 d-none" id="error-businesspan">
                    Invalid PAN format (e.g., AAAAA9999A)
                </div>
            </div>

            <div id="pan-error" class="text-danger small d-none">
                <small class="text-muted">
                    Allowed: Company (C), Firm/LLP (F), Trust (T)
                </small>
            </div>

            <div id="panLoaderOverlay">
                <div class="pan-loader-box">

                    <div class="pan-card">
                        <div class="pan-title">Verifying PAN</div>
                        <div class="pan-number" id="panPreviewText">ABCDE1234F</div>
                    </div>

                    <div class="loader-dots">
                        <span></span>
                        <span></span>
                        <span></span>
                    </div>

                    <p class="loader-text">Checking government records...</p>

                </div>
            </div>

            <button class="btn btn-primary im-button mt-3" onclick="verifyBusinessPAN()">
                Continue
            </button>

        <?php } ?>

    </div>

</div>

<!-- step 57 business pan review -->
<?php
$panDecrypted = '';
$panStatus = '';

if (!empty($appData['pan'])) {
    $panDecrypted = strtoupper($appData['pan']);
}

if (!empty($appData['pan_status'])) {
    $panStatus = strtoupper($appData['pan_status']);
}
?>

<div class="col-md-8 step-section" id="step57">

    <div class="mb-3">
        <span class="back-btn" onclick="goPrev(57)">← Back</span>
    </div>

    <h2 class="rz-title">Review your Business PAN Name</h2>

    <p class="mb-4 text-muted">
        Ensure your Business PAN details are correct
    </p>

    <hr class="my-4">

    <!-- PAN Card Preview -->
    <div class="pan-preview-card text-center">

        <div class="pan-header">
            INCOME TAX DEPARTMENT
            <span>GOVERNMENT OF INDIA</span>
        </div>

        <div class="pan-name" id="preview_business_pan_name">
            <?= $appData['business_pan_name'] ?>
        </div>

        <!-- 🔥 PAN + STATUS -->
        <div class="pan-number mt-2">
            <strong id="preview_business_pan_number">
                <?= substr($panDecrypted, 0, 5) . "****" . substr($panDecrypted, -1) ?>
                -
                <span class="<?= ($panStatus === 'VALID') ? 'text-success' : 'text-danger' ?>">
                    <?= $panStatus ?>
                </span>
            </strong>
            <!-- - <span id="preview_business_pan_status"></span> -->
        </div>

    </div>

    <!-- 🔥 MESSAGE AREA (FIXED POSITION) -->
    <div class="mt-4 text-center">

        <?php if ($appData['pan_confirmation'] === 'verified') { ?>

            <!-- ✅ LOCKED MESSAGE -->
            <div class="text-success small mb-3">
                ✔ PAN already verified & locked
            </div>

        <?php } else { ?>

            <!-- ⚠ WARNING -->
            <div class="pan-lock-warning mb-3">
                🔒 Once you continue, you cannot edit your PAN details.
            </div>

        <?php } ?>

    </div>

    <!-- 🔥 BUTTONS -->
    <div class="d-flex gap-3 step57_box">

        <?php if ($appData['pan_confirmation'] === 'verified') { ?>

            <button class="btn btn-primary flex-fill" onclick="goNext(57)">
                Continue
            </button>

        <?php } else { ?>

            <button class="btn btn-light border flex-fill" onclick="goPrev(57)">
                Edit PAN
            </button>

            <button class="btn btn-primary flex-fill " id="confirmbtn" onclick="confirmBusinessPAN()">
                Yes, Confirm
            </button>

        <?php } ?>

    </div>

</div>



<?php if ($fieldhide): ?>
    <!-- additional business information 54 -->
    <div class="col-md-8 step-section " id="step54">
        <div class="mb-3">
            <span class="back-btn" onclick="goPrev(54)">← Back</span>
        </div>
        <h2 class="rz-title">Additional Business Information</h2>
        <p class="mb-4 text-muted">
            Provide contact details for your business.
        </p>
        <hr class="my-4">
        <label class="form-label">Business Contact Number</label>
        <input type="text" inputmode="numeric" pattern="[0-9]*" class="form-control mb-3" id="businessnumber"
            placeholder="9876543210" maxlength="10" value="<?= $appData['businessnumber'] ?>">
        <label class="form-label">Alternate Contact Number</label>
        <input type="text" inputmode="numeric" pattern="[0-9]*" class="form-control mb-3" id="alternnumber"
            placeholder="9876543210" maxlength="10" value="<?= $appData['alternnumber'] ?>">
        <label class="form-label">Support Email ID</label>
        <input type="email" class="form-control" id="supportemail" placeholder="name@example.com"
            value="<?= $appData['supportemail'] ?>" onblur="validateEmail(this,'supportemail-error','supportemailvalue')">
        <div id="supportemail-error" class="text-danger mt-1 d-none">
            Please enter a valid email address
        </div>
        <button type="button" class="btn btn-primary im-button" onclick="saveBusinessContact()">
            Continue
        </button>
    </div>
<?php endif; ?>


<!-- files -->


<?php if ($fieldhide): ?>
    <!-- Business panfile -->
    <div class="col-md-8 step-section " id="step28">
        <div class="mb-3">
            <span class="back-btn" onclick="goPrev(28)">← Back</span>
        </div>
        <h2 class="rz-title">Upload Business PAN</h2>
        <p class="text-muted mb-4">
            Upload the PAN card of your business for verification.
        </p>
        <hr class="my-4">
        <label class="form-label">Business PAN Document</label>
        <div class="upload-box">
            <input type="file" id="businesspanfile" name="businesspanfile" accept=".pdf,.jpeg,.jpg,.png,.webp" hidden
                onchange="previewAndUpload(this,'businesspanfilepreview','businesspanfile')">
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
        <button class="btn btn-primary im-button" onclick="goNext(28)">
            Continue
        </button>
    </div>
<?php endif; ?>


<!-- Gstin File -->

<div class="col-md-8 step-section " id="step26">
    <div class="mb-3">
        <span class="back-btn" onclick="goPrev(26)">← Back</span>
    </div>
    <h2 class="rz-title">Upload GSTIN Certificate</h2>
    <p class="text-muted mb-4">
        Upload your GST registration certificate issued by the GST department.
    </p>
    <hr class="my-4">
    <?php if (($appData['gst_verified'] ?? '') !== 'verified') { ?>

        <div id="gst_upload_box">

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
            <button class="btn btn-primary im-button" onclick="goNext(26)">
                Continue
            </button>

        </div>
    <?php }  ?>


</div>




<?php if ($fieldhide): ?>
    <!-- personal docs -->
    <!-- step 15 pan upload -->
    <div class="col-md-8 step-section" id="step15">
        <div class="mb-3"><span class="back-btn" onclick="goPrev(15)">← Back</span></div>
        <h6 class="text-muted mb-3">Authorized Signatory 1</h6>
        <h2 class="rz-title">Upload your PAN Card</h2>
        <p class="text-muted mb-4">This document is required to verify your identity.</p>
        <hr class="my-4">
        <label class="form-label">PAN Card</label>
        <div class="upload-box" id="panUploadBox">
            <input type="file" id="personalpanfile" name="personalpanfile" accept=".pdf,.jpeg,.jpg,.png,.webp" hidden
                onchange="previewAndUpload(this,'panpreview','personalpanfile')">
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
        <button class="btn btn-primary im-button" onclick="goNext(15)">Continue</button>
    </div>
<?php endif; ?>


<?php if ($fieldhide): ?>
    <!-- step 14 aadhar upload -->
    <div class="col-md-8 step-section" id="step14">
        <div class="mb-3">
            <span class="back-btn" onclick="goPrev(14)">← Back</span>
        </div>
        <h6 class="text-muted mb-3">Authorized Signatory 1</h6>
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
        <button class="btn btn-primary im-button mt-4" onclick="goNext(14)">
            Continue
        </button>
    </div>
<?php endif; ?>


<?php if ($fieldhide): ?>
    <!-- step 16 address file -->
    <div class="col-md-8 step-section" id="step16">
        <div class="mb-3"><span class="back-btn" onclick="goPrev(16)">← Back</span></div>
        <h6 class="text-muted mb-3">Authorized Signatory 1</h6>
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
        <button class="btn btn-primary im-button" onclick="goNext(16)">Continue</button>
    </div>
<?php endif; ?>


<?php if ($fieldhide): ?>

    <!-- step 17 for photograph -->
    <!-- <div class="col-md-8 step-section " id="step17">
    <div class="mb-3"><span class="back-btn" onclick="goPrev(17)">← Back</span></div>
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
    <button class="btn btn-primary im-button" onclick="goNext(17)">Continue</button>
</div> -->

<!-- for taking designation -->
    
    <!-- step 18 for signature -->
    <!-- <div class="col-md-8 step-section " id="step18">
    <div class="mb-3"><span class="back-btn" onclick="goPrev(18)">← Back</span></div>
    <h2 class="rz-title">Upload Your Signature</h2>
    <p class="text-muted mb-4">Please upload your clear signature for verification.</p>
    <hr class="my-4">
    <label class="form-label fw-semibold">Signature</label>

    <div class="upload-box">
        <input type="file" id="signatorysignfile" name="signatorysignfile" accept=".jpeg,.jpg,.png,.webp" hidden
            onchange="previewAndUpload(this,'signatorysignfilepreview','signatorysignfile')">

        <p class="upload-text">
            Drag files here or
            <span class="upload-link" onclick="document.getElementById('signatorysignfile').click()">Upload</span>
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
    <button class="btn btn-primary im-button" onclick="goNext(18)">Continue</button>
</div> -->


    <!-- STEP 17 : PHOTO + SIGNATURE -->

    <div class="col-md-8 step-section" id="step17">

        <div class="mb-3">
            <span class="back-btn" onclick="goPrev(17)">← Back</span>
        </div>
        <h6 class="text-muted mb-3">Authorized Signatory 1</h6>

        <h2 class="rz-title">Upload Photo & Signature</h2>

        <p class="text-muted mb-4">
            Please upload your photograph and signature for identity verification.
        </p>

        <hr class="my-4">

        <div class="row">

            <!-- PHOTO -->
            <div class="col-md-6">

                <label class="form-label fw-semibold">Your Photograph</label>

                <div class="upload-box">

                    <input type="file" id="photograph" name="photograph" accept=".jpeg,.jpg,.png,.webp" hidden
                        onchange="previewAndUpload(this,'photographpreview','photograph')">

                    <p class="upload-text">
                        Drag files here or
                        <span class="upload-link" onclick="document.getElementById('photograph').click()">
                            Upload
                        </span>
                    </p>

                </div>


                <div id="photographpreview" class="file-preview">

                    <?php if (!empty($docData['photograph'])) { ?>

                        <div class="file-item">

                            <img src="<?= $docData['photograph'] ?>">

                            <div class="file-item-name">
                                <?= basename($docData['photograph']) ?>
                            </div>

                        </div>

                    <?php } ?>

                </div>

                <div id="PhotoMsg" class="text-danger small mt-2"></div>

            </div>


            <!-- SIGNATURE -->
            <div class="col-md-6">

                <label class="form-label fw-semibold">Your Signature</label>

                <div class="upload-box">

                    <input type="file" id="signatorysignfile" name="signatorysignfile" accept=".jpeg,.jpg,.png,.webp" hidden
                        onchange="previewAndUpload(this,'signatorysignfilepreview','signatorysignfile')">

                    <p class="upload-text">
                        Drag files here or
                        <span class="upload-link" onclick="document.getElementById('signatorysignfile').click()">
                            Upload
                        </span>
                    </p>

                </div>


                <div id="signatorysignfilepreview" class="file-preview">

                    <?php if (!empty($docData['signatorysignfile'])) { ?>

                        <div class="file-item">

                            <img src="<?= $docData['signatorysignfile'] ?>">

                            <div class="file-item-name">
                                <?= basename($docData['signatorysignfile']) ?>
                            </div>

                        </div>

                    <?php } ?>

                </div>

                <div id="signatorysignMsg" class="text-danger small mt-2"></div>

            </div>

        </div>


        <button class="btn btn-primary im-button mt-4" onclick="goNext(17)">
            Continue
        </button>

    </div>
<?php endif; ?>