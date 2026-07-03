<!-- business details -->

<div id="test-vl-1" class="bs-stepper-pane fade  p-5 boxinside" style="border-radius:6px" role="tabpanel"
    aria-labelledby="stepper3trigger1">
    <div class="row g-3 ">

        <?php require_once('onboarding_business.php'); ?>

        <!-- error box -->
        <div id="formErrors" class="error-box"></div>

    </div>
</div>



<!-- authorization details -->
<div id="test-vl-2" class="bs-stepper-pane fade  p-5 boxinside" style="border-radius:6px" role="tabpanel"
    aria-labelledby="stepper3trigger2">

<?php if (($appData['entity'] ?? '') !== 'Proprietorship') { ?>
    <div class="row g-3">
        <?php require_once('onboarding_signatory.php'); ?>
    </div>
<?php } ?>
    <!-- error box -->
    <div id="formErrors2" class="error-box"></div>
</div>



<!-- document submission -->
<div id="test-vl-4" class="bs-stepper-pane fade  p-5  boxinside" role="tabpanel" style="border-radius:6px"
    aria-labelledby="stepper3trigger4">

    <div class="row g-3">
        <?php require_once('onboarding_upload1.php'); ?>
    </div>
    <!-- error box -->
    <div id="formErrors4" class="error-box"></div>

</div>



<!-- Bank Account details -->
<div id="test-vl-3" class="bs-stepper-pane fade  p-5 boxinside" style="border-radius:6px" role="tabpanel"
    aria-labelledby="stepper3trigger3">

    <div class="row g-3">
        <?php require_once('onboarding_bank.php'); ?>
    </div>

    <!-- error box -->
    <div id="formErrors3" class="error-box"></div>
</div>



<!-- declarations -->
<div id="test-vl-5" role="tabpanel" style="border-radius:6px" class="bs-stepper-pane   p-5 fade boxinside"
    aria-labelledby="stepper3trigger5">

    <div class="row g-3">
        <?php require_once('onboarding_declaration.php'); ?>
    </div>
    <!-- Declarations -->


</div>




<!-- submission form -->
<div id="test-vl-6" role="tabpanel" style="border-radius:6px" class="bs-stepper-pane   p-4 fade boxinside"
    aria-labelledby="stepper3trigger6">

    <div class="step-section" id="step55">
        <div class="mb-3">
            <span class="back-btn" onclick="goPrev(55)">← Back</span>
        </div>
        <span style="display:inline-flex;align-items:center;gap:6px;font-size:11px;font-weight:700;
            letter-spacing:.6px;text-transform:uppercase;color:#2563eb;background:#eff6ff;
            border:1px solid #dbeafe;padding:4px 11px;border-radius:999px;margin-bottom:2px;">
            <i class='bx bx-check-shield' style="font-size:14px;"></i> Final Step
        </span>

        <h2 class="fs-2" style="display:block;font-size:26px;font-weight:600;letter-spacing:-.3px;
            color:#2563eb;margin:2px 0 8px;">
            Submit Your Application</h2>

        <div class="secdesc">
            <p class="secdesc text-muted" style="font-size:14px;line-height:1.65;color:#64748b;max-width:620px;margin:0;">
                This is the final step. Ensure all fields are correctly filled and documents uploaded.
                After submission, you’ll receive a confirmation shortly.</p>
        </div>

        <hr style="border:none;border-top:1px solid #e9edf3;margin:22px 0 26px;">



        <!-- pdf html template -->
        <?php include('./onborading_sections/pdfpreview.php') ?>


        <!--  -->
        <!-- declaration points -->
        <style>
            #declaration-point > p {
                font-size: 12.5px !important; color: #64748b !important; font-weight: 600 !important;
                margin-bottom: 4px !important; letter-spacing: .2px;
            }
            #declaration-point .form-check {
                display: flex !important; align-items: flex-start; gap: 10px;
                background: #fff; border: 1px solid #e8ecf3; border-radius: 10px;
                padding: 9px 13px !important; margin: 0 0 7px !important;
                box-shadow: 0 1px 2px rgba(15,23,42,.03); transition: .15s; cursor: pointer;
            }
            #declaration-point .form-check:hover { border-color: #c7d2fe; }
            #declaration-point .form-check-input {
                width: 17px !important; height: 17px !important; margin: 2px 0 0 0 !important;
                flex-shrink: 0; float: none !important; cursor: pointer;
                border: 1.5px solid #cbd5e1 !important; border-radius: 5px !important;
            }
            #declaration-point .form-check-input:checked { background-color: #2563eb !important; border-color: #2563eb !important; }
            #declaration-point .form-check-label { font-size: 12.8px !important; line-height: 1.5 !important; color: #334155 !important; cursor: pointer; margin: 0 !important; }
            /* checked → soft green card highlight (modern browsers) */
            #declaration-point .form-check:has(.form-check-input:checked) { border-color: #86efac; background: #f0fdf4; }
        </style>
        <div class="row g-3 mt-4" id="declaration-point">
            <p class=" text-muted">
                Kindly confirm your acceptance of the terms outlined below before
                continuing.
            </p>
            <div class="form-check ">
                <input class="form-check-input" type="checkbox" value="" id="termsCheckbox"
                    onchange="updateIcon(this, 'check1')">
                <label class="form-check-label" for="termsCheckbox">
                    I/We confirm that the information provided is true and accurate.
                </label>
            </div>

            <div class="form-check ">
                <input class="form-check-input" type="checkbox" value="" id="privacyCheckbox"
                    onchange="updateIcon(this, 'check2')">
                <label class="form-check-label" for="privacyCheckbox">
                    I/We authorize iMoney to verify the submitted information and
                    documents, and agree to comply with all applicable RBI, AML, and
                    KYC guidelines.
                </label>
            </div>

            <!-- ////// -->

            <div class="form-check mb-3">
                <input class="form-check-input" type="checkbox" value="" id="marketingCheckbox"
                    onchange="updateIcon(this, 'check3')">
                <label class="form-check-label" for="marketingCheckbox">
                    <b>Data Protection Declaration:</b> I hereby give my consent to
                    I Money Pay Private Limited to collect, store, use, process, share
                    and retain my personal data for the purpose of onboarding,
                    duediligence, KYC verification, payment processing, fraud
                    prevention, risk management, regulatory compliance in accordance
                    with the DPDP Act, RBI Master Directions and other applicable laws.
                </label>
            </div>

            <!-- 3 -->

            <!-- <div style="position: relative;">
                <div class="spline-mini">
                    <iframe src="https://my.spline.design/circleparticle-Afs3nE1izw0UzSMyPPOuku3v/" frameborder="0">
                    </iframe>
                </div>
            </div> -->
            

            <div class="col-12 col-lg-4 mb-3" style="position: relative;">
                <label class="form-label fw-semibold">Place :</label>
                <input type="text" class="form-control" placeholder="Enter your Place" name="placevalue" id="placefield"
                    onclick="getLocation()" onchange="updatePlace(this)">
                <!-- 🔥 FETCH BUTTON -->
                <button type="button" id="fetchPlaceBtn" class="fetch-btn" onclick="getLocation()">
                    📍 Fetch location
                </button>
                <div id="locationMsg" class="mt-2 small text-danger d-none"></div>


            </div>


            <!-- box for error -->
            <div class="row">
                <div class="col-12 col-lg-12 mb-3">
                    <div id="errorBox"></div>
                </div>
            </div>
            <!-- ////////// -->


            <div id="submitErrorBox" class="alert alert-danger d-none mt-3"></div>


            <div class="col-12">
                <div class="d-flex gap-3">

                    <button type="button" class="btn btn-outline-secondary px-4" onclick="goPrev(55)">Previous</button>
                    <button type="button" id="finalSubmitBtn" class="btn btn-success px-4"
                        style="box-shadow: 0 0.5rem 1rem rgba(13, 253, 137, 0.62);"
                        onclick="submitFinal()">Submit</button>
                </div>
            </div>
        </div>
    </div>

    <!-- success msg -->
    <div class="col-md-12 step-section text-center" id="step56">

        <div class="success-wrap">

            <div class="success-flower">
                <div class="petal p1"></div>
                <div class="petal p2"></div>
                <div class="petal p3"></div>
                <div class="petal p4"></div>
                <div class="petal p5"></div>
                <div class="petal p6"></div>

                <div class="center">✓</div>
            </div>

            <h1 class="success-title">Application Submitted</h1>

            <p class="success-sub">
                Your onboarding form was submitted successfully.
                <br>
                Please check your email for confirmation.
            </p>

            <div class="success-box ">

                <div class="row-line">
                    <span>Application ID</span>
                    <strong id="success_app_id"><?php echo $application_id ?></strong>
                </div>

                <div class="row-line">
                    <span>Status</span>
                    <strong class="status">Submitted</strong>
                </div>

            </div>

            <button class="success-btn" onclick="window.location.href='merchants/dashboard.php'">
                Go to Dashboard
            </button>

        </div>
        <!-- confetti canvas -->
        <canvas id="confetti-canvas"></canvas>

    </div>

</div>

<script>
/* ============================================================================
   📍 Auto-fetch location on page load — saves the merchant a manual click.
   - Fires once after DOM is ready.
   - Skips if #placefield already has a value (preserves typed/saved input).
   - Skips if getLocation() isn't defined yet (script ordering safety).
   - Silently no-ops on permission denial — user can still click the button.
============================================================================ */
(function () {
    function tryAutoFetch() {
        try {
            var pf = document.getElementById('placefield');
            if (!pf) return;
            if ((pf.value || '').trim() !== '') return;          // already populated → skip
            if (typeof getLocation !== 'function') return;       // function not loaded yet

            /* Permissions API — if user already denied, don't pop the prompt again */
            if (navigator.permissions && navigator.permissions.query) {
                navigator.permissions.query({ name: 'geolocation' })
                    .then(function (res) {
                        if (res.state === 'denied') return;       // user blocked → skip
                        getLocation();
                    })
                    .catch(function () { getLocation(); });       // browsers without Permissions API
            } else {
                getLocation();
            }
        } catch (e) { /* silent — auto-fetch is a nicety, never block flow */ }
    }

    /* small delay so script_single.js definitely loaded */
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () {
            setTimeout(tryAutoFetch, 600);
        });
    } else {
        setTimeout(tryAutoFetch, 600);
    }
})();
</script>