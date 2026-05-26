   <!-- bank account step 19-->
        <div class="col-md-8 step-section" id="step19">
            <div class="mb-3"><span class="back-btn" onclick="goPrev(19)">← Back</span></div>

            <h2 class="rz-title">Add your Bank Account Details</h2>
            <p class="text-muted mb-4">Settlement will be sent to this account.</p>
            <hr class="my-4">

            <div class="row g-3">

                <div class="col-md-6">
                    <label class="form-label">Account Holder Name</label>
                    <input type="text" class="form-control" id="accountname" value="<?= $appData['accountname'] ?>"
                        onblur="saveField(this)" oninput="this.value = this.value.replace(/[^A-Za-z\s]/g, '')">
                        <div id="accountname-error" class="text-danger small d-none"></div>
                </div>

                <div class="col-md-6">
                    <label class="form-label">Account Number</label>
                    <input type="text" inputmode="numeric"
    pattern="[0-9]*" class="form-control" id="accountnumber" placeholder="230000000049"
                        value="<?= $appData['accountnumber'] ?>" maxlength="30"  onblur="saveField(this)" oninput="this.value = this.value.replace(/[^0-9]/g, '')">
                        <div id="accountnumber-error" class="text-danger small d-none"></div>
                </div>

                <div class="col-md-6">
                    <label class="form-label">IFSC Code</label>
                    <input type="text" class="form-control" id="ifsccode" placeholder="SBIN0001234"
                        value="<?= $appData['ifsccode'] ?>" oninput="this.value=this.value.toUpperCase()"
                        onblur="fetchIFSC(this)" maxlength="11">
                    <p class="text-danger" id="ifscerror"></p>
                    <p class="text-success" id="ifscsuccess"></p>
                    <div id="ifsccode-error" class="text-danger small d-none"></div>
                </div>

                <div class="col-md-6">
                    <label class="form-label">Bank Name</label>
                    <input type="text" class="form-control" id="bankname" value="<?= $appData['bankname'] ?>"
                        onblur="saveField(this)" oninput="this.value = this.value.replace(/[^A-Za-z\s]/g, '')">
                        <div id="bankname-error" class="text-danger small d-none"></div>
                </div>

                <div class="col-md-6">
                    <label class="form-label">Branch Name</label>
                    <input type="text" class="form-control" id="branchname" value="<?= $appData['branchname'] ?>"
                        onblur="saveField(this)" oninput="this.value = this.value.replace(/[^A-Za-z\s]/g, '')">
                        <div id="branchname-error" class="text-danger small d-none"></div>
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
                    <div id="accounttype-error" class="text-danger small d-none"></div>
                </div>
            </div>
            <button class="btn btn-primary im-button " onclick="goNext(19)">
                Continue
            </button>
        </div>

    <!-- cancelled cheque 20 -->
<div class="col-md-8 step-section " id="step20">
    <div class="mb-3"><span class="back-btn" onclick="goPrev(20)">← Back</span></div>

    <?php
        $bankVerStatus = strtolower(trim((string)($appData['bankverification'] ?? '')));
        $bankVerified  = ($bankVerStatus === 'verified');
    ?>
    <!-- 🔥 bankverification status — read by script_single.js to enforce cheque upload only when NOT verified -->
    <input type="hidden" id="bankverification_status" value="<?= htmlspecialchars($bankVerStatus) ?>">

    <h2 class="rz-title">Upload Cancelled Cheque</h2>
    <p class="text-muted mb-4">
        <?php if ($bankVerified): ?>
            Bank is already verified — uploading a cancelled cheque is optional.
        <?php else: ?>
            Upload a cancelled cheque for bank verification.
        <?php endif; ?>
    </p>
    <hr class="my-4">
    <label class="form-label">
        Cancelled Cheque
        <?php if (!$bankVerified): ?>
            <span style="color:#dc2626;font-weight:600">*</span>
        <?php else: ?>
            <span class="badge bg-success" style="font-size:10px;padding:3px 8px;border-radius:100px;margin-left:6px">Bank Verified · Optional</span>
        <?php endif; ?>
    </label>
    <div class="upload-box">
        <input type="file" id="cancelledchequefile" name="cancelledchequefile" accept=".pdf,.jpeg,.jpg,.png,.webp"
            hidden onchange="previewAndUpload(this,'cancelledchequepreview','cancelledchequefile')">
        <p class="upload-text">
            Drag files here or
            <span class="upload-link" onclick="document.getElementById('cancelledchequefile').click()">Upload</span>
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
    <button class="btn btn-primary im-button" onclick="goNext(20)">
        Continue
    </button>

</div>