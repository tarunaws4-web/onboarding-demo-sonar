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
                        1. Previous 12 Months Transaction Volumes
                    </label>
                    <div class="row g-2 mt-1">
                        <div class="col-md-6">
                            <p class="mb-1">a. Transaction Value (Amount)</p>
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
                            <p class="mb-1">b. Number of Users / Customers</p>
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
                        2. Next 12 Months Business Projections
                    </label>

                    <div class="row g-2 mt-1">
                        <div class="col-md-6">
                            <p class="mb-1">a. Transaction Value (Amount)</p>
                            <input type="text" inputmode="numeric"
    pattern="[0-9]*" class="form-control" name="sixmonthprojectionamount"
    value="<?= $appData['sixmonthprojectionamount'] ?>"
    placeholder="e.g. 25,00,000"
    maxlength="15"
    oninput="this.value = this.value.replace(/[^0-9]/g, '').slice(0,8)">
                        </div>

                        <div class="col-md-6">
                            <p class="mb-1">b. Number of Users / Customers</p>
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
                <label class="form-label fw-semibold">4. Average Ticket Size of Amount Processed Daily</label>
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
                    6. Settlement Frequency
                </label>
                <select class="form-select" name="thresholdlimit">
                    <option value="">Select settlement frequency</option>
                    <option value="T+0" <?= ($appData['thresholdlimit'] == "T+0") ? "selected" : "" ?>>T+0 — Same day settlement</option>
                    <option value="T+1" <?= ($appData['thresholdlimit'] == "T+1") ? "selected" : "" ?>>T+1 — Next working day</option>
                    <option value="T+2" <?= ($appData['thresholdlimit'] == "T+2") ? "selected" : "" ?>>T+2 — After 2 working days</option>
                    <option value="T+3" <?= ($appData['thresholdlimit'] == "T+3") ? "selected" : "" ?>>T+3 — After 3 working days</option>
                    <option value="Weekly" <?= ($appData['thresholdlimit'] == "Weekly") ? "selected" : "" ?>>Weekly</option>
                </select>
                <p class="text-primary small mt-2">
                    e.g. T+1 means money received today is settled to your bank the next working day.
                </p>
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
                Review the document below and accept the terms to continue.
            </p>
            <hr class="my-4">
            <!-- PDF Preview -->

            <?php $__abAccepted = !empty($docData['annexurebfile']); ?>

            <div class="card shadow-sm mb-4" style="max-width:520px;">
                <div class="card-body">
                    <h6 class="fw-bold mb-2">Preview Annexure B</h6>
                    <iframe src="assets/pdf/tnc.pdf" width="100%" height="250"
                        style="border:1px solid #ddd;border-radius:6px;">
                    </iframe>
                    <div class="mt-3">
                        <a href="assets/pdf/tnc.pdf" target="_blank" class="btn btn-outline-primary btn-sm px-3 py-2"
                            style="border-radius:18px;font-size:13px;">
                            <i class="bx bx-link-external me-1"></i>Open in new tab
                        </a>
                    </div>
                </div>
            </div>

            <!-- Accept terms -->
            <div style="background:#eff6ff;border:1px solid #bfdbfe;border-radius:10px;padding:14px 16px;max-width:520px;">
                <label style="display:flex;align-items:flex-start;gap:10px;cursor:pointer;margin:0;">
                    <input type="checkbox" id="abAcceptChk" onchange="abToggleContinue()"
                           <?= $__abAccepted ? 'checked' : '' ?>
                           style="margin-top:3px;width:16px;height:16px;accent-color:#2563eb;flex:0 0 auto;">
                    <span style="font-size:13px;color:#1e3a5f;line-height:1.55;">
                        I have read and accept the terms of
                        <a href="assets/pdf/ANNEXUREB.pdf" target="_blank"
                           onclick="event.stopPropagation()"
                           style="color:#2563eb;font-weight:600;text-decoration:underline;">Annexure&nbsp;B</a>.
                    </span>
                </label>
            </div>

            <!-- Upload box — kept for the previewAndUpload pipeline but fully
                 hidden & inert; the PDF is auto-attached server-side on accept. -->
            <div class="d-none" style="display:none!important;pointer-events:none;" aria-hidden="true">
                <input type="file" id="annexurebfile" name="annexurebfile" accept=".pdf" hidden>
                <div id="annexurebfilepreview" class="file-preview"></div>
            </div>

            <input type="hidden" id="db_annexurebfile" value="<?= $__abAccepted ? '1' : '' ?>">

            <div id="UploadtMsg" class="text-danger small mt-2"></div>
            <button class="btn btn-primary im-button mt-3" id="abContinueBtn"
                    onclick="acceptAnnexureB()" <?= $__abAccepted ? '' : 'disabled' ?>
                    style="<?= $__abAccepted ? '' : 'opacity:.55;cursor:not-allowed;' ?>">
                Continue
            </button>

            <script>
            function abToggleContinue() {
                var cb  = document.getElementById('abAcceptChk');
                var btn = document.getElementById('abContinueBtn');
                var msg = document.getElementById('UploadtMsg');
                if (!cb || !btn) return;
                btn.disabled = !cb.checked;
                btn.style.opacity = cb.checked ? '' : '.55';
                btn.style.cursor  = cb.checked ? '' : 'not-allowed';
                if (msg) msg.innerText = '';
            }

            /* Continue = consent + server auto-attaches the standard Annexure B
               PDF as the merchant's annexurebfile, then moves on. */
            function acceptAnnexureB() {
                var cb  = document.getElementById('abAcceptChk');
                var btn = document.getElementById('abContinueBtn');
                var msg = document.getElementById('UploadtMsg');
                var db  = document.getElementById('db_annexurebfile');
                if (!cb || !cb.checked) {
                    if (msg) msg.innerText = 'Please accept the terms of Annexure B to continue.';
                    return;
                }
                /* ALWAYS (re-)attach on continue — overwrites any existing file
                   so business_documents.annexurebfile is guaranteed current. */
                btn.disabled = true;
                btn.innerText = 'Saving…';
                var id = document.getElementById('application_id').value;
                fetch('ajax/annexureb_consent.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: 'application_id=' + encodeURIComponent(id)
                })
                .then(function (r) { return r.json(); })
                .then(function (d) {
                    btn.innerText = 'Continue';
                    btn.disabled = false;
                    if (d.status === 'success') {
                        if (db) db.value = '1';
                        goNext(39);
                    } else {
                        if (msg) msg.innerText = d.message || 'Could not save — try again.';
                    }
                })
                .catch(function () {
                    btn.innerText = 'Continue';
                    btn.disabled = false;
                    if (msg) msg.innerText = 'Network error — try again.';
                });
            }
            </script>
        </div>