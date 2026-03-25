<!-- Business Docs -->


<!-- coi file -->
<div class="col-md-8 step-section " id="step29">
    <div class="mb-3">
        <span class="back-btn" onclick="goPrev(29)">← Back</span>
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
    <button class="btn btn-primary im-button" onclick="goNext(29)">
        Continue
    </button>
</div>

<!-- moa -->
<div class="col-md-8 step-section " id="step30">
    <div class="mb-3">
        <span class="back-btn" onclick="goPrev(30)">← Back</span>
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
    <button class="btn btn-primary im-button" onclick="goNext(30)">
        Continue
    </button>
</div>


<!-- aoa -->
<div class="col-md-8 step-section " id="step31">
    <div class="mb-3">
        <span class="back-btn" onclick="goPrev(31)">← Back</span>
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
    <button class="btn btn-primary im-button" onclick="goNext(31)">
        Continue
    </button>
</div>

<!-- br file board resolution -->
<div class="col-md-8 step-section" id="step32">
    <div class="mb-3"><span class="back-btn" onclick="goPrev(32)">← Back</span></div>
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

    <button class="btn btn-primary im-button" onclick="goNext(32)">Continue</button>
</div>

<!-- udyam file -->
<div class="col-md-8 step-section" id="step33">
    <div class="mb-3"><span class="back-btn" onclick="goPrev(33)">← Back</span></div>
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
    <button class="btn btn-primary im-button" onclick="goNext(33)">Continue</button>
</div>

<!-- BO file -->
<div class="col-md-8 step-section" id="step34">
    <div class="mb-3"><span class="back-btn" onclick="goPrev(34)">← Back</span></div>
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
    <button class="btn btn-primary im-button" onclick="goNext(34)">Continue</button>
</div>

<!-- Rent Agreement -->
<div class="col-md-8 step-section" id="step35">
    <div class="mb-3"><span class="back-btn" onclick="goPrev(35)">← Back</span></div>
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
    <button class="btn btn-primary im-button" onclick="goNext(35)">Continue</button>
</div>



<!-- personal upload documents -->



<!-- signatory file 2 -->


<!-- pan file auth2 49 -->
<!-- address file auth 2 51-->
<div class="col-md-8 step-section" id="step51">
    <div class="mb-3">
        <span class="back-btn" onclick="goPrev(51)">← Back</span>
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
    <button class="btn btn-primary im-button" onclick="goNext(51)">
        Continue
    </button>
</div>



