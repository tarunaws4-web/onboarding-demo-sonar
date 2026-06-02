  <!-- desclaration -->

        <!-- 1 -->
        <div class="col-md-8 step-section" id="step36">
            <div class="mb-3">
                <span class="back-btn" onclick="goPrev(36)">← Back</span>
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
                        <input type="number" inputmode="numeric"
    pattern="[0-9]*" class="form-control" name="numberofusers"
    value="<?= $appData['numberofusers'] ?>"
    placeholder="e.g. 1000"
    min="1"
    max="100000000"
   oninput="this.value = this.value.replace(/[^0-9]/g, '').slice(0,8)">
                        </div>
                    </div>

                    <p class="text-primary small mt-2">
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
                            <input type="text" inputmode="numeric"
    pattern="[0-9]*" class="form-control" name="sixmonthprojectionamount"
    value="<?= $appData['sixmonthprojectionamount'] ?>"
    placeholder="e.g. 25,00,000"
    maxlength="15"
    oninput="this.value = this.value.replace(/[^0-9]/g, '').slice(0,8)">
                        </div>

                        <div class="col-md-6">
                            <p class="mb-1">b. Number of Users</p>
                            <input type="number" inputmode="numeric"
    pattern="[0-9]*" class="form-control" name="sixmonthprojectionuser"
    value="<?= $appData['sixmonthprojectionuser'] ?>"
    placeholder="e.g. 5000"
    min="1"
    max="100000000"
    oninput="this.value = this.value.replace(/[^0-9]/g, '').slice(0,8)">
                        </div>
                    </div>
                    <p class="text-primary small mt-2">
                        (Rough / ballpark numbers for reference)
                    </p>
                </div>
            </div>

            <div class="d-flex gap-2">
                <button class="btn btn-light im-skip mt-4" onclick="saveAnnexure(36,37);">
            Skip
        </button>
                <button class="btn btn-primary im-button mt-4" onclick="saveAnnexure(36,37);">
                Continue
            </button>
            </div>

            
        </div>
        <!-- 2 -->
        <div class="col-md-8 step-section" id="step37">
            <div class="mb-3">
                <span class="back-btn" onclick="goPrev(37)">← Back</span>
            </div>
            <h2 class="rz-title">Annexure A</h2>
            <p class="text-muted mb-4">Provide daily transaction estimates.</p>
            <hr class="my-4">
            <!-- 3 -->
            <div class="col-12 mb-3">
                <label class="form-label fw-semibold">3. Number of transactions / frequencies in a day</label>
                <input type="number" inputmode="numeric"
    pattern="[0-9]*" class="form-control"
    name="numoftransactions"
    value="<?= $appData['numoftransactions'] ?>"
    min="1"
    max="10000000"
    oninput="this.value = this.value.replace(/[^0-9]/g, '').slice(0,8)">
            </div>

            <!-- 4 -->
            <div class="col-12 mb-3">
                <label class="form-label fw-semibold">4. Volume of total amount disbursed / distributed in a day</label>
                <input type="text" inputmode="numeric"
    pattern="[0-9]*" class="form-control"
    name="disbursedamount"
    value="<?= $appData['disbursedamount'] ?>"
    maxlength="15"
    oninput="this.value = this.value.replace(/[^0-9]/g, '').slice(0,8)">
            </div>

            <div class="d-flex gap-2">
                <button class="btn btn-light im-skip mt-4" onclick="saveAnnexure(37,38);">
            Skip
        </button>
                <button class="btn btn-primary im-button mt-4" onclick="saveAnnexure(37,38);">
                Continue
            </button>
            </div>
            
        </div>
        <!-- 3 -->
        <div class="col-md-8 step-section " id="step38">
            <div class="mb-3"><span class="back-btn" onclick="goPrev(38)">← Back</span></div>
            <h2 class="rz-title">Annexure A</h2>
            <p class="text-muted mb-4">Provide transaction limits and payout thresholds.</p>
            <hr class="my-4">
            <!-- 5 Minimum / Maximum transaction -->

            <div class="col-12 mb-3">
                <label class="form-label fw-semibold">5. Minimum and Maximum transaction amount</label>
                <div class="d-flex gap-2 mt-1">
                    <div class="w-50">
                        <p class="mb-1">a. Minimum Amount</p>
                        <input type="text" inputmode="numeric"
    pattern="[0-9]*" class="form-control"
    name="mintransaction"
    value="<?= $appData['mintransaction'] ?>"
    maxlength="10"
    oninput="this.value = this.value.replace(/[^0-9]/g, '').slice(0,8)">
                    </div>
                    <div class="w-50">
                        <p class="mb-1">b. Maximum Amount</p>
                        <input type="text" inputmode="numeric"
    pattern="[0-9]*" class="form-control"
    name="maxtransaction"
    value="<?= $appData['maxtransaction'] ?>"
    maxlength="12"
    oninput="this.value = this.value.replace(/[^0-9]/g, '').slice(0,8)">
                    </div>
                </div>
                <p class="text-primary small mt-2">(rough / ballpark numbers for reference)</p>
            </div>

            <!-- 6 Threshold limit -->

            <div class="col-12 mb-3">
                <label class="form-label fw-semibold">
                    6. Threshold limit and/or daily payout that can be fixed
                </label>
                <input type="text" inputmode="numeric"
    pattern="[0-9]*" class="form-control"
    name="thresholdlimit"
    value="<?= $appData['thresholdlimit'] ?>"
    maxlength="15"
   oninput="this.value = this.value.replace(/[^0-9]/g, '').slice(0,8)">
            </div>

            <div class="d-flex gap-2">
                <button class="btn btn-light im-skip mt-4" onclick="saveAnnexure(38,39);">
            Skip
        </button>
        <button class="btn btn-primary im-button mt-4" onclick="saveAnnexure(38,39);">
                Continue
            </button>
        </div>
            
        </div>
        <!-- Annexure B -->

        <div class="col-md-8 step-section " id="step39">
            <div class="mb-3">
                <span class="back-btn" onclick="goPrev(39)">← Back</span>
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
                Upload Signed Annexure B <span class="text-danger">*</span>
            </label>
            <div class="upload-box">
                <input type="file" id="annexurebfile" name="annexurebfile" accept=".pdf,.jpeg,.jpg,.png,.webp" hidden
                    onchange="previewAndUpload(this,'annexurebfilepreview','annexurebfile'); document.getElementById('UploadtMsg').innerText='';">
                <p class="upload-text">
                    Drag file here or
                    <span class="upload-link" onclick="document.getElementById('annexurebfile').click()">
                        Upload
                    </span>
                </p>
            </div>

            <!-- hidden marker — non-empty when a previously saved annexure exists -->
            <input type="hidden" id="db_annexurebfile" value="<?= !empty($docData['annexurebfile']) ? '1' : '' ?>">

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
            <button class="btn btn-primary im-button mt-3" onclick="validateAnnexureB() && goNext(39)">
                Continue
            </button>

            <script>
            /* validate that signed Annexure B is uploaded (or was previously uploaded) */
            function validateAnnexureB() {
                var f  = document.getElementById('annexurebfile');
                var db = document.getElementById('db_annexurebfile');
                var msg = document.getElementById('UploadtMsg');
                var hasNew = f && f.files && f.files.length > 0;
                var hasOld = db && db.value.trim() !== '';
                if (!hasNew && !hasOld) {
                    if (msg) msg.innerText = 'Please upload the signed Annexure B before continuing.';
                    /* gentle scroll to the upload box */
                    var box = document.querySelector('#step39 .upload-box');
                    if (box && box.scrollIntoView) box.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    return false;
                }
                if (msg) msg.innerText = '';
                return true;
            }
            </script>
        </div>