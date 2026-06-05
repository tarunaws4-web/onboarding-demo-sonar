<!-- business details -->

<div id="test-vl-1" class="bs-stepper-pane fade  p-5 boxinside" style="border-radius:6px" role="tabpanel"
    aria-labelledby="stepper3trigger1">
    <div class="row g-3 ">

        <?php require_once('admin_update_steps/onboarding_business.php'); ?>

        <!-- error box -->
        <div id="formErrors" class="error-box"></div>

    </div>
</div>



<!-- authorization details -->
<div id="test-vl-2" class="bs-stepper-pane fade  p-5 boxinside" style="border-radius:6px" role="tabpanel"
    aria-labelledby="stepper3trigger2">

    <?php if (($appData['entity'] ?? '') !== 'Proprietorship') { ?>
        <div class="row g-3">
            <?php require_once('admin_update_steps/onboarding_signatory.php'); ?>
        </div>
    <?php } ?>
    <!-- error box -->
    <div id="formErrors2" class="error-box"></div>
</div>



<!-- document submission -->
<div id="test-vl-4" class="bs-stepper-pane fade  p-5  boxinside" role="tabpanel" style="border-radius:6px"
    aria-labelledby="stepper3trigger4">

    <div class="row g-3">
        <?php require_once('admin_update_steps/onboarding_upload1.php'); ?>
    </div>
    <!-- error box -->
    <div id="formErrors4" class="error-box"></div>

</div>



<!-- Bank Account details -->
<div id="test-vl-3" class="bs-stepper-pane fade  p-5 boxinside" style="border-radius:6px" role="tabpanel"
    aria-labelledby="stepper3trigger3">

    <div class="row g-3">
        <?php require_once('admin_update_steps/onboarding_bank.php'); ?>
    </div>

    <!-- error box -->
    <div id="formErrors3" class="error-box"></div>
</div>



<!-- declarations -->
<div id="test-vl-5" role="tabpanel" style="border-radius:6px" class="bs-stepper-pane   p-5 fade boxinside"
    aria-labelledby="stepper3trigger5">

    <div class="row g-3">
        <?php require_once('admin_update_steps/onboarding_declaration.php'); ?>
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
        <h2 class=" fs-2 " style="color:rgb(7, 104, 231)">Submit Your Application
        </h2>

        <div class="secdesc" style="margin-right: 300px;">
            <p class="secdesc mb-4 text-muted ">This is the final step. Ensure all
                fields are correctly filled and documents uploaded. After
                submission,
                you’ll receive a confirmation shortly.</p>
        </div>

        <hr class="my-4">



        <!-- pdf html template -->
        <?php include('./onborading_sections/pdfpreview.php') ?>


        <!--  -->
        <!-- declaration points -->
        <div class="row g-3 mt-4" id="declaration-point">
            <p class=" text-muted">
                Kindly confirm your acceptance of the terms outlined below before
                continuing.
            </p>
            <div class="form-check ">
                <input class="form-check-input" type="checkbox" value="" id="termsCheckbox"
                    onchange="updateIcon(this, 'check1')" checked disabled>
                <label class="form-check-label" for="termsCheckbox">
                    I/We confirm that the information provided is true and accurate.
                </label>
            </div>

            <div class="form-check ">
                <input class="form-check-input" type="checkbox" value="" id="privacyCheckbox"
                    onchange="updateIcon(this, 'check2')" checked disabled>
                <label class="form-check-label" for="privacyCheckbox">
                   <div><b>Data Protection Declaration:</b> I hereby give my consent to
                    I Money Pay Private Limited to collect, store, use, process, share
                    and retain my personal data for the purpose of onboarding,
                    duediligence, KYC verification, payment processing, fraud
                    prevention, risk management, regulatory compliance in accordance
                    with the DPDP Act, RBI Master Directions and other applicable laws.</div>
                </label>
            </div>

            <!-- ////// -->

            <div class="form-check mb-3">
                <input class="form-check-input" type="checkbox" value="" id="marketingCheckbox"
                    onchange="updateIcon(this, 'check3')" checked disabled>
                <label class="form-check-label" for="marketingCheckbox">
                    I/We agree to comply with all applicable RBI, AML, and KYC
                    guidelines.
                </label>
            </div>

            <!-- update application status -->
             <div class="row">
                <div class="col-8">

                <!--  -->
                <!-- declaration points -->
                <div class="row g-3 mt-4">
                    <p class=" text-muted">
                        Kindly update merchant's application status.*
                    </p>
                    <div class="col-md-6 ">
                        <?php $selectedEntity3 = $appData['status'] ?? ''; ?>
                        <label class="form-label">Appplication Status</label>
                        <select class="form-select" name="status" onblur="setPreviewValue(this, 'statusvalue')">
                            <option value="" disabled>-- please select -- </option>
                            <option value="Not Completed" <?= $selectedEntity3 === 'Not Completed' ? 'selected' : '' ?>>Not Completed
                            </option>
                            <option value="In Review" <?= $selectedEntity3 === 'In Review' ? 'selected' : '' ?>>In Review
                            </option>
                            <option value="Verified" <?= $selectedEntity3 === 'Verified' ? 'selected' : '' ?>>Verified
                            </option>
                            <option value="Cancelled" <?= $selectedEntity3 === 'Cancelled' ? 'selected' : '' ?>>Cancelled
                            </option>
                            <option value="Pending" <?= $selectedEntity3 === 'Pending' ? 'selected' : '' ?>>Pending
                            </option>
                            <option value="Documents not completed" <?= $selectedEntity3 === 'Documents not completed' ? 'selected' : '' ?>>Documents not completed</option>
                        </select>
                    </div>
                    <div class="col-md-6 mb-4">
                        <label class="form-label">Comment</label>
                        <input type="text" class="form-control" name="coment" id="coment"
                            placeholder="Reason of Pending or Cancellation"
                            value="<?= htmlspecialchars($appData['coment']) ?>">
                    </div>

                </div>
                <!-- Kyc Status -->
                <div class="row g-3 ">
                    <p class=" text-muted">
                        Kindly update merchant's KYC status.*
                    </p>
                    <div class="col-md-6 ">
                        <?php $selectedEntity3 = $appData['kycverification'] ?? ''; ?>
                        <label class="form-label">KYC Status</label>
                        <select class="form-select" name="kycverification"
                            onblur="setPreviewValue(this, 'statusvalue')">
                            <option value="" disabled>-- please select -- </option>
                            <option value="Not Completed" <?= $selectedEntity3 === 'Not Completed' ? 'selected' : '' ?>>Not Completed
                            </option>
                            <option value="In Review" <?= $selectedEntity3 === 'In Review' ? 'selected' : '' ?>>In Review
                            </option>
                            <option value="Verified" <?= $selectedEntity3 === 'Verified' ? 'selected' : '' ?>>Verified
                            </option>
                            <option value="Cancelled" <?= $selectedEntity3 === 'Cancelled' ? 'selected' : '' ?>>Cancelled
                            </option>
                            <option value="Pending" <?= $selectedEntity3 === 'Pending' ? 'selected' : '' ?>>Pending
                            </option>
                            <option value="Documents not completed" <?= $selectedEntity3 === 'Documents not completed' ? 'selected' : '' ?>>Documents not completed</option>
                        </select>
                    </div>
                    <div class="col-md-6 mb-4">
                        <label class="form-label">KYC Comment</label>
                        <input type="text" class="form-control" name="kyccomment" id="kyccomment"
                            placeholder="Reason of Pending or Cancellation"
                            value="<?= htmlspecialchars($appData['kyccomment']) ?>">
                    </div>

                </div>

                <!-- Documents Status -->
                <div class="row g-3">
                    <p class=" text-muted">
                        Kindly update merchant's Documents status.*
                    </p>
                    <div class="col-md-6 ">
                        <?php $selectedEntity3 = $appData['documentsverification'] ?? ''; ?>
                        <label class="form-label">Documents Status</label>
                        <select class="form-select" name="documentsverification"
                            onblur="setPreviewValue(this, 'statusvalue')">
                            <option value="" disabled>-- please select -- </option>
                            <option value="Not Completed" <?= $selectedEntity3 === 'Not Completed' ? 'selected' : '' ?>>Not Completed
                            </option>
                            <option value="In Review" <?= $selectedEntity3 === 'In Review' ? 'selected' : '' ?>>In Review
                            </option>
                            <option value="Verified" <?= $selectedEntity3 === 'Verified' ? 'selected' : '' ?>>Verified
                            </option>
                            <option value="Cancelled" <?= $selectedEntity3 === 'Cancelled' ? 'selected' : '' ?>>Cancelled
                            </option>
                            <option value="Pending" <?= $selectedEntity3 === 'Pending' ? 'selected' : '' ?>>Pending
                            </option>
                            <option value="Documents not completed" <?= $selectedEntity3 === 'Documents not completed' ? 'selected' : '' ?>>Documents not completed</option>
                        </select>
                    </div>
                    <div class="col-md-6 mb-4">
                        <label class="form-label">Comment</label>
                        <input type="text" class="form-control" name="documentscomment" id="documentscomment"
                            placeholder="Reason of Pending or Cancellation"
                            value="<?= htmlspecialchars($appData['documentscomment']) ?>">
                    </div>

                </div>
                <!-- Bank Status -->
                <div class="row g-3 ">
                    <p class=" text-muted">
                        Kindly update merchant's bank account Status.*
                    </p>
                    <div class="col-md-6 ">
                        <?php $selectedEntity3 = $appData['bankverification'] ?? ''; ?>
                        <label class="form-label">Bank Account Status</label>
                        <select class="form-select" name="bankverification"
                            onblur="setPreviewValue(this, 'statusvalue')">
                            <option value="" disabled>-- please select -- </option>
                            <option value="Not Completed" <?= $selectedEntity3 === 'Not Completed' ? 'selected' : '' ?>>Not Completed
                            </option>
                            <option value="In Review" <?= $selectedEntity3 === 'In Review' ? 'selected' : '' ?>>In Review
                            </option>
                            <option value="Verified" <?= $selectedEntity3 === 'Verified' ? 'selected' : '' ?>>Verified
                            </option>
                            <option value="Cancelled" <?= $selectedEntity3 === 'Cancelled' ? 'selected' : '' ?>>Cancelled
                            </option>
                            <option value="Pending" <?= $selectedEntity3 === 'Pending' ? 'selected' : '' ?>>Pending
                            </option>
                            <option value="Documents not completed" <?= $selectedEntity3 === 'Documents not completed' ? 'selected' : '' ?>>Documents not completed</option>
                        </select>
                    </div>
                    <div class="col-md-6 mb-4">
                        <label class="form-label">Comment</label>
                        <input type="text" class="form-control" name="bankcomment" id="bankcomment"
                            placeholder="Reason of Pending or Cancellation"
                            value="<?= htmlspecialchars($appData['bankcomment']) ?>">
                    </div>

                </div>


                <div class="col-12">
                    <div class="d-flex gap-3">

                        <!-- <button type="button" class="btn btn-outline-secondary px-4"
                        onclick="stepper3.previous()">Previous</button> -->
                        <button type="submit" class="btn btn-success px-4" id="updateform"
                           onclick="updateApplicationStatus()" style="box-shadow: 0 0.5rem 1rem rgba(13, 253, 137, 0.62);">Update Application</button>
                    </div>
                </div>

            </div>
             </div>
            

            <!-- //////////// -->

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
                    onclick="getLocation()" onchange="updatePlace(this)" value="<?= $appData['placevalue'] ?>" disabled>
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