   <!-- bank account step 19-->
        <div class="col-md-8 step-section" id="step19">
            <div class="mb-3"><span class="back-btn" onclick="goPrev(19)">← Back</span></div>

            <?php $bankAlreadyVerified = (strtolower(trim((string)($appData['bankverification'] ?? ''))) === 'verified'); ?>

            <h2 class="rz-title">Add your Bank Account Details</h2>
            <p class="text-muted mb-4">Please add your bank account details to continue the verification process.</p>
            <hr class="my-4">

            <!-- 🔒 SMALL "verified" message — shown only when verified (no form, no extra UI) -->
            <div id="bankVerifiedMsg19" class="bank-verified-mini" style="<?= $bankAlreadyVerified ? '' : 'display:none' ?>">
                <i class="bx bxs-check-shield"></i>
                <div class="bvm-text">
                    <strong>You are verified</strong>
                    <span>You can't edit these bank details.</span>
                </div>
                <button type="button" class="bvm-btn" onclick="goNext(19)">
                    Continue <i class="bx bx-right-arrow-alt"></i>
                </button>
            </div>

            <!-- FORM WRAP — PHP restricts: completely OMIT when verified -->
            <?php if (!$bankAlreadyVerified): ?>
            <div id="bankFormWrap">

            <div class="row g-3">

                <div class="col-md-6">
                    <label class="form-label">Account Holder Name</label>
                    <input type="text" class="form-control" id="accountname" value="<?= strtoupper($appData['accountname'] ?? '') ?>"
                        onblur="saveField(this)" oninput="this.value = this.value.replace(/[^A-Za-z\s]/g, '').toUpperCase()" style="text-transform:uppercase">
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
                        value="<?= $appData['ifsccode'] ?>"
                        oninput="this.value=this.value.toUpperCase(); if(this.value.length===11) fetchIFSC(this);"
                        onblur="fetchIFSC(this)" maxlength="11">
                    <p class="text-danger" id="ifscerror"></p>
                    <p class="text-success" id="ifscsuccess"></p>
                    <div id="ifsccode-error" class="text-danger small d-none"></div>
                </div>

                <div class="col-md-6">
                    <label class="form-label">Bank Name</label>
                    <input type="text" class="form-control" id="bankname" value="<?= strtoupper($appData['bankname'] ?? '') ?>"
                        onblur="saveField(this)" oninput="this.value = this.value.replace(/[^A-Za-z\s]/g, '').toUpperCase()" style="text-transform:uppercase">
                        <div id="bankname-error" class="text-danger small d-none"></div>
                </div>

                <div class="col-md-6">
                    <label class="form-label">Branch Name</label>
                    <input type="text" class="form-control" id="branchname" value="<?= strtoupper($appData['branchname'] ?? '') ?>"
                        onblur="saveField(this)" oninput="this.value = this.value.replace(/[^A-Za-z\s]/g, '').toUpperCase()" style="text-transform:uppercase">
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
            <button class="btn btn-primary im-button " onclick="verifyBankAndContinue()" id="bankContinueBtn">
                Verify &amp; Continue
            </button>

            </div><!-- /bankFormWrap -->
            <?php endif; ?>

        </div>

<!-- ============ PREMIUM BANK VERIFY LOADER ============ -->
<div id="bankVerifyLoader" class="bvl-overlay">
    <div class="bvl-card">
        <div class="bvl-rings">
            <div class="bvl-ring r1"></div>
            <div class="bvl-ring r2"></div>
            <div class="bvl-ring r3"></div>
            <div class="bvl-center">
                <i class="bx bx-rupee"></i>
            </div>
        </div>
        <div class="bvl-title">Verifying your bank account…</div>
        <div class="bvl-sub" id="bvlSub">Connecting to bank servers · Please wait</div>
        <div class="bvl-steps">
            <div class="bvl-step active" id="bvlStep1"><i class="bx bx-check-circle"></i> Validating IFSC</div>
            <div class="bvl-step"  id="bvlStep2"><i class="bx bx-circle"></i> Verifying account holder</div>
            <div class="bvl-step"  id="bvlStep3"><i class="bx bx-circle"></i> Confirming bank details</div>
        </div>
    </div>
</div>

<style>
/* ============ SMALL "VERIFIED" MINI MESSAGE (step 19) ============ */
.bank-verified-mini {
    display: flex;
    align-items: center;
    gap: 14px;
    padding: 18px 20px;
    background: linear-gradient(135deg, #f0fdf4, #ecfdf5);
    border: 1px solid #86efac;
    border-radius: 14px;
    box-shadow: 0 4px 16px rgba(34,197,94,0.10);
    margin-top: 4px;
}
.bank-verified-mini > i {
    font-size: 32px;
    color: #16a34a;
    flex-shrink: 0;
}
.bank-verified-mini .bvm-text {
    flex: 1;
    line-height: 1.4;
}
.bank-verified-mini .bvm-text strong {
    display: block;
    font-size: 15px;
    font-weight: 800;
    color: #15803d;
    margin-bottom: 2px;
}
.bank-verified-mini .bvm-text span {
    display: block;
    font-size: 12.5px;
    color: #475569;
}
.bank-verified-mini .bvm-btn {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 9px 18px;
    background: linear-gradient(135deg, #3b82f6, #1d4ed8);
    color: #fff;
    border: none;
    border-radius: 10px;
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
    box-shadow: 0 6px 16px rgba(59,130,246,0.30);
    transition: 0.2s ease;
    flex-shrink: 0;
}
.bank-verified-mini .bvm-btn:hover { transform: translateY(-1px); box-shadow: 0 10px 22px rgba(59,130,246,0.40); }
.bank-verified-mini .bvm-btn i { transition: transform 0.2s; }
.bank-verified-mini .bvm-btn:hover i { transform: translateX(3px); }
@media (max-width: 600px) {
    .bank-verified-mini { flex-direction: column; align-items: flex-start; text-align: left; }
    .bank-verified-mini .bvm-btn { width: 100%; justify-content: center; }
}

/* ============ LOCKED CARD ============ */
.bank-lock-wrap { margin-top: 4px; }
.bank-lock-card {
    position: relative;
    background: linear-gradient(135deg, #f0fdf4 0%, #ffffff 60%, #eff6ff 100%);
    border: 1px solid #bbf7d0;
    border-radius: 18px;
    padding: 26px;
    box-shadow: 0 10px 30px rgba(16, 185, 129, 0.12);
    overflow: hidden;
}
.bank-lock-card::before {
    content: '';
    position: absolute;
    top: -70px; right: -70px;
    width: 200px; height: 200px;
    border-radius: 50%;
    background: radial-gradient(circle, rgba(34,197,94,0.12), transparent 70%);
}
.bank-lock-head {
    display: flex;
    align-items: center;
    gap: 16px;
    position: relative;
    z-index: 1;
}
.bank-lock-ic {
    width: 60px; height: 60px;
    border-radius: 16px;
    background: linear-gradient(135deg, #22c55e, #16a34a);
    color: #fff;
    display: grid; place-items: center;
    font-size: 30px;
    box-shadow: 0 10px 24px rgba(34,197,94,0.40);
    flex-shrink: 0;
}
.bank-lock-body { flex: 1; min-width: 0; }
.bank-lock-label {
    font-size: 10.5px;
    font-weight: 800;
    letter-spacing: 1.5px;
    text-transform: uppercase;
    color: #15803d;
    margin: 0 0 3px;
    display: inline-flex;
    align-items: center;
    gap: 5px;
}
.bank-lock-name {
    font-size: 19px;
    font-weight: 800;
    color: #0e1726;
    margin: 0 0 3px;
    letter-spacing: -0.3px;
}
.bank-lock-sub { font-size: 12.5px; color: #64748b; margin: 0; }
.bank-lock-msg {
    margin-top: 16px;
    padding: 11px 14px;
    background: rgba(34,197,94,0.10);
    border: 1px solid #86efac;
    border-radius: 11px;
    color: #15803d;
    font-size: 13px;
    font-weight: 600;
    display: flex;
    align-items: center;
    gap: 8px;
}
.bank-lock-continue {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    margin-top: 18px;
    padding: 12px 28px;
    background: linear-gradient(135deg, #3b82f6, #1d4ed8);
    color: #fff;
    border: none;
    border-radius: 12px;
    font-size: 14px;
    font-weight: 600;
    cursor: pointer;
    box-shadow: 0 8px 22px rgba(59,130,246,0.35);
    transition: 0.2s ease;
}
.bank-lock-continue:hover { transform: translateY(-2px); box-shadow: 0 12px 28px rgba(59,130,246,0.45); }
.bank-lock-continue i { transition: transform 0.2s; }
.bank-lock-continue:hover i { transform: translateX(4px); }

/* ============ PREMIUM LOADER ============ */
.bvl-overlay {
    position: fixed; inset: 0;
    background: rgba(15, 23, 42, 0.70);
    backdrop-filter: blur(18px);
    -webkit-backdrop-filter: blur(18px);
    z-index: 99999;
    display: none;
    align-items: center;
    justify-content: center;
    animation: bvlFadeIn 0.25s ease;
}
.bvl-overlay.show { display: flex; }
@keyframes bvlFadeIn { from { opacity: 0; } to { opacity: 1; } }

.bvl-card {
    background: #fff;
    border-radius: 22px;
    padding: 40px 44px;
    text-align: center;
    box-shadow: 0 30px 80px rgba(0,0,0,0.30);
    width: 92%;
    max-width: 380px;
    animation: bvlPop 0.4s cubic-bezier(.4,0,.2,1);
}
@keyframes bvlPop { from { transform: scale(0.85); opacity: 0; } to { transform: scale(1); opacity: 1; } }

.bvl-rings {
    position: relative;
    width: 120px;
    height: 120px;
    margin: 0 auto 22px;
}
.bvl-ring {
    position: absolute;
    inset: 0;
    border-radius: 50%;
    border: 3px solid transparent;
}
.bvl-ring.r1 {
    border-top-color: #3b82f6;
    border-right-color: #3b82f6;
    animation: bvlSpin1 1.2s linear infinite;
}
.bvl-ring.r2 {
    inset: 12px;
    border-top-color: #8b5cf6;
    border-left-color: #8b5cf6;
    animation: bvlSpin2 1.6s linear infinite reverse;
}
.bvl-ring.r3 {
    inset: 24px;
    border-bottom-color: #16a34a;
    border-right-color: #16a34a;
    animation: bvlSpin1 2s linear infinite;
}
@keyframes bvlSpin1 { to { transform: rotate(360deg); } }
@keyframes bvlSpin2 { to { transform: rotate(-360deg); } }

.bvl-center {
    position: absolute;
    inset: 36px;
    border-radius: 50%;
    background: linear-gradient(135deg, #3b82f6, #1d4ed8);
    color: #fff;
    display: grid; place-items: center;
    font-size: 28px;
    box-shadow: 0 8px 24px rgba(59,130,246,0.40);
    animation: bvlPulse 1.5s ease-in-out infinite;
}
@keyframes bvlPulse {
    0%, 100% { transform: scale(1); }
    50%      { transform: scale(1.08); }
}

.bvl-title {
    font-size: 17px;
    font-weight: 800;
    color: #0e1726;
    margin-bottom: 6px;
    letter-spacing: -0.2px;
}
.bvl-sub {
    font-size: 12.5px;
    color: #64748b;
    margin-bottom: 22px;
}

.bvl-steps {
    text-align: left;
    display: flex;
    flex-direction: column;
    gap: 8px;
}
.bvl-step {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 9px 12px;
    background: #f8fafc;
    border-radius: 10px;
    font-size: 12.5px;
    color: #94a3b8;
    font-weight: 500;
    transition: 0.3s ease;
}
.bvl-step i {
    font-size: 16px;
    color: #cbd5e1;
    transition: 0.3s ease;
}
.bvl-step.active {
    background: #eff6ff;
    color: #1d4ed8;
    font-weight: 700;
}
.bvl-step.active i {
    color: #3b82f6;
    animation: bvlStepPulse 1s ease-in-out infinite;
}
.bvl-step.done {
    background: #f0fdf4;
    color: #15803d;
    font-weight: 600;
}
.bvl-step.done i {
    color: #16a34a;
    animation: none;
}
.bvl-step.fail {
    background: #fef2f2;
    color: #b91c1c;
    font-weight: 700;
}
.bvl-step.fail i {
    color: #dc2626;
    animation: none;
}
@keyframes bvlStepPulse {
    0%, 100% { opacity: 1; }
    50%      { opacity: 0.5; }
}
</style>

<script>
/* ============ BANK VERIFY FLOW ============ */
function bvlShow() {
    document.getElementById('bankVerifyLoader').classList.add('show');
}
function bvlHide() {
    document.getElementById('bankVerifyLoader').classList.remove('show');
}
function bvlSetSub(t) {
    document.getElementById('bvlSub').innerText = t;
}
function bvlStep(stepNum, state) {
    /* state: active | done | fail */
    const el = document.getElementById('bvlStep' + stepNum);
    if (!el) return;
    el.classList.remove('active', 'done', 'fail');
    el.classList.add(state);
    const ic = el.querySelector('i');
    if (state === 'done')      { ic.className = 'bx bx-check-circle'; }
    else if (state === 'fail') { ic.className = 'bx bx-x-circle'; }
    else if (state === 'active') { ic.className = 'bx bx-circle'; }
}

async function verifyBankAndContinue() {

    /* read fields */
    const application_id = document.getElementById('application_id')?.value || '';
    const accountname    = document.getElementById('accountname').value.trim();
    const accountnumber  = document.getElementById('accountnumber').value.trim();
    const ifsccode       = document.getElementById('ifsccode').value.trim().toUpperCase();
    const bankname       = document.getElementById('bankname').value.trim();
    const branchname     = document.getElementById('branchname').value.trim();
    const accounttype    = document.getElementById('accounttype').value.trim();

    /* basic client-side guard */
    if (!accountname || !accountnumber || !ifsccode || !bankname || !branchname || !accounttype || accounttype.startsWith('--')) {
        alert('Please fill all bank fields before continuing.');
        return;
    }

    /* open loader, reset steps */
    bvlShow();
    bvlStep(1, 'active');
    bvlStep(2, 'active');  /* reset to neutral via JS below */
    document.getElementById('bvlStep2').classList.remove('active');
    document.getElementById('bvlStep3').classList.remove('active');
    bvlSetSub('Connecting to bank servers · Please wait');

    /* fake progressive steps for UX */
    await new Promise(r => setTimeout(r, 700));
    bvlStep(1, 'done');
    bvlStep(2, 'active');
    bvlSetSub('Matching account holder name…');

    /* hit verify endpoint */
    const fd = new FormData();
    fd.append('application_id', application_id);
    fd.append('accountname',    accountname);
    fd.append('accountnumber',  accountnumber);
    fd.append('ifsccode',       ifsccode);
    fd.append('bankname',       bankname);
    fd.append('branchname',     branchname);
    fd.append('accounttype',    accounttype);

    let data = null;
    try {
        const res = await fetch('ajax/verify_bank.php', { method: 'POST', body: fd });
        data = await res.json();
    } catch (err) {
        bvlStep(2, 'fail');
        bvlSetSub('Network error');
        setTimeout(() => { bvlHide(); alert('Server error. Please try again.'); }, 1200);
        return;
    }

    await new Promise(r => setTimeout(r, 600));

    if (data && data.status === 'verified') {

        bvlStep(2, 'done');
        bvlStep(3, 'active');
        bvlSetSub('Confirming bank details…');

        await new Promise(r => setTimeout(r, 700));

        bvlStep(3, 'done');
        bvlSetSub('✓ Bank account verified successfully');

        setTimeout(() => {
            bvlHide();

            /* step 19 → blank out form section, show small "verified" message */
            const formWrap   = document.getElementById('bankFormWrap');
            const miniMsg    = document.getElementById('bankVerifiedMsg19');
            const bankStatus = document.getElementById('bankverification_status');

            if (formWrap) formWrap.innerHTML = '';   /* div.innerHTML = '' */
            if (miniMsg)  miniMsg.style.display = 'flex';
            if (bankStatus) bankStatus.value = 'verified';

            /* now jump to step 20 — verified card already pre-rendered there via PHP on reload,
               but since this is mid-session we need to inject it dynamically */
            const step20 = document.getElementById('step20');
            if (step20) {
                step20.innerHTML = `
                    <div class="mb-3"><span class="back-btn" onclick="goPrev(20)">← Back</span></div>
                    <input type="hidden" id="bankverification_status" value="verified">

                    <h2 class="rz-title">Bank Verified</h2>
                    <p class="text-muted mb-4">Your bank account has been successfully verified.</p>
                    <hr class="my-4">

                    <div class="bank-lock-card">
                        <div class="bank-lock-head">
                            <div class="bank-lock-ic"><i class="bx bxs-check-shield"></i></div>
                            <div class="bank-lock-body">
                                <div class="bank-lock-label">
                                    <i class="bx bxs-lock-alt"></i> Bank Account Verified
                                </div>
                                <h3 class="bank-lock-name">${data.holder_name || accountname}</h3>
                                <p class="bank-lock-sub">${bankname} · ${ifsccode}</p>
                            </div>
                        </div>
                        <div class="bank-lock-msg">
                            <i class="bx bxs-check-circle"></i>
                            <span>Your bank account has been verified. You can't edit these details.</span>
                        </div>
                        <button type="button" class="bank-lock-continue" onclick="goNext(20)">
                            Continue <i class="bx bx-right-arrow-alt"></i>
                        </button>
                    </div>
                `;
            }

            /* navigate to step 20 (now shows verified card) */
            if (typeof nextStepUI === 'function') {
                nextStepUI(20);
                if (typeof updateSidebar === 'function') updateSidebar(20);
                if (typeof saveFlowStep === 'function')  saveFlowStep(20);
            }
        }, 900);

    } else {
        /* fail → step 20 me cheque upload dikhaye */
        bvlStep(2, 'fail');
        bvlSetSub(data?.message || 'Verification failed — please upload cancelled cheque');

        setTimeout(() => {
            bvlHide();
            if (typeof nextStepUI === 'function') {
                nextStepUI(20);
                if (typeof updateSidebar === 'function') updateSidebar(20);
                if (typeof saveFlowStep === 'function')  saveFlowStep(20);
            } else {
                document.getElementById('step19').classList.remove('active');
                document.getElementById('step20').classList.add('active');
            }
        }, 1500);
    }
}

/* called when locked card "Continue" pressed — proceed to next step
   (skips cheque step since bank already verified) */
function bankProceedAfterVerify() {
    if (typeof nextStepUI === 'function') {
        /* skip cheque step (20) — go directly to step 21 (business etc) */
        goNext(20);
        if (typeof updateSidebar === 'function') updateSidebar(21);
        if (typeof saveFlowStep === 'function')  saveFlowStep(21);
    } else {
        document.getElementById('step19').classList.remove('active');
        document.getElementById('step21').classList.add('active');
    }
}
</script>

    <!-- step 20 — Verified box (if verified) OR Cancelled cheque (if not verified) -->
<div class="col-md-8 step-section " id="step20">
    <div class="mb-3"><span class="back-btn" onclick="goPrev(20)">← Back</span></div>

    <?php
        $bankVerStatus = strtolower(trim((string)($appData['bankverification'] ?? '')));
        $bankVerified  = ($bankVerStatus === 'verified');
    ?>
    <input type="hidden" id="bankverification_status" value="<?= htmlspecialchars($bankVerStatus) ?>">

    <?php if ($bankVerified): ?>

        <!-- 🔒 VERIFIED BOX (PHP-level — cheque section completely omitted) -->
        <h2 class="rz-title">Bank Verified</h2>
        <p class="text-muted mb-4">Your bank account has been successfully verified.</p>
        <hr class="my-4">

        <div class="bank-lock-card">
            <div class="bank-lock-head">
                <div class="bank-lock-ic"><i class="bx bxs-check-shield"></i></div>
                <div class="bank-lock-body">
                    <div class="bank-lock-label">
                        <i class="bx bxs-lock-alt"></i> Bank Account Verified
                    </div>
                    <h3 class="bank-lock-name" id="bankLockHolder">
                        <?= htmlspecialchars($appData['accountname'] ?? '') ?>
                    </h3>
                    <p class="bank-lock-sub">
                        <span id="bankLockBank"><?= htmlspecialchars($appData['bankname'] ?? '') ?></span>
                        · <span id="bankLockIfsc"><?= htmlspecialchars($appData['ifsccode'] ?? '') ?></span>
                    </p>
                </div>
            </div>
            <div class="bank-lock-msg">
                <i class="bx bxs-check-circle"></i>
                <span>Your bank account has been verified. You can't edit these details.</span>
            </div>
            <button type="button" class="bank-lock-continue" onclick="goNext(20)">
                Continue <i class="bx bx-right-arrow-alt"></i>
            </button>
        </div>

    <?php else: ?>

        <!-- 🧾 CANCELLED CHEQUE UPLOAD (PHP-level — only shown when NOT verified) -->
        <h2 class="rz-title">Upload Cancelled Cheque</h2>
        <p class="text-muted mb-4">
            Bank verification failed. Upload a cancelled cheque to continue.
        </p>
        <hr class="my-4">
        <label class="form-label">
            Cancelled Cheque
            <span style="color:#dc2626;font-weight:600">*</span>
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

    <?php endif; ?>

</div><!-- /step20 -->