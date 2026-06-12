<div class="col-md-8 step-section" id="step29">

    <input type="hidden" id="db_coifile" value="<?= $docData['coifile'] ?>">
    <input type="hidden" id="db_moafile" value="<?= $docData['moafile'] ?>">
    <input type="hidden" id="db_aoafile" value="<?= $docData['aoafile'] ?>">
    <input type="hidden" id="db_brfile" value="<?= $docData['brfile'] ?>">
    <input type="hidden" id="db_udyamfile" value="<?= $docData['udyamfile'] ?>">
    <input type="hidden" id="db_bofile" value="<?= $docData['bofile'] ?>">
    <input type="hidden" id="db_rentfile" value="<?= $docData['rentfile'] ?>">
    <input type="hidden" id="db_trustdeedfile" value="<?= $docData['trustdeedfile'] ?>">

    <div class="mb-3">
        <span class="back-btn" onclick="goPrev(29)">← Back</span>
    </div>

    <h2 class="rz-title">Upload Business Documents</h2>

    <p class="text-muted mb-4">
        Upload required documents based on your business type.
    </p>

    <hr class="my-4">

    <?php

    $entity = $appData['entity'] ?? '';

    // echo $entity;


    $allowedDocs = [];

    if ($entity === "Proprietorship") {

        $allowedDocs = ['udyamfile', 'rentfile'];
    } elseif ($entity === "Partnership") {

        $allowedDocs = ['brfile', 'bofile', 'rentfile'];
    } elseif (in_array($entity, ["LLP", "Pvt. Ltd.", "Public Ltd.", "Trust"])) {

        $allowedDocs = ['coifile', 'moafile', 'aoafile', 'bofile', 'rentfile', 'annexurebfile', 'trustdeedfile'];
    }

    // helper function
    function allow($doc, $allowedDocs)
    {
        return in_array($doc, $allowedDocs);
    }

    ?>

    <!-- trust deed file -->
    <?php if (allow('trustdeedfile', $allowedDocs)): ?>
        <!-- COI -->
        <div id="doc_trustdeed" class="doc-block" data-doc="trustdeedfile">

            <h5 class="doc_title">Upload Trust Deed</h5>

            <p class="text-muted mb-3">
                Upload your registered Trust Deed containing trust and trustee details.
            </p>

            <label class="form-label">Registered Trust Deed Certificate</label>

            <div class="docui-row">

                <div class="docui-upload">

                    <input type="file" id="trustdeedfile" name="trustdeedfile" accept=".pdf,.jpeg,.jpg,.png,.webp" hidden
                        onchange="previewAndUpload(this,'trustdeedfilepreview','trustdeedfile')">

                    <p class="docui-text">

                        Drag files here or
                        <span class="docui-link" onclick="document.getElementById('trustdeedfile').click()">Upload</span>

                    </p>

                </div>


                <div id="trustdeedfilepreview" class="docui-preview">

                    <?php


                    if (!empty($docData['trustdeedfile'])) {

                        $ext = strtolower(pathinfo($docData['trustdeedfile'], PATHINFO_EXTENSION));
                        $name = basename($docData['trustdeedfile']);

                        if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'])) { ?>

                            <img src="<?= $docData['trustdeedfile'] ?>">
                            <div class="docui-filename"><?= $name ?></div>

                        <?php } else { ?>

                            <div class="docui-pdf">📄</div>
                            <div class="docui-filename"><?= $name ?></div>
                            <a href="<?= $docData['trustdeedfile'] ?>" target="_blank">View Document</a>

                    <?php }
                    }

                    ?>

                </div>

            </div>

            <div id="TrustdeedMsg" class="text-danger small mt-2 doc-error"></div>

            <div class="docui-divider"></div>

        </div>
    <?php endif; ?>
    <!--  -->
    <?php if (allow('coifile', $allowedDocs)): ?>
        <!-- COI -->
        <div id="doc_coi" class="doc-block" data-doc="coifile">

            <h5 class="doc_title">Upload Certificate of Incorporation</h5>

            <p class="text-muted mb-3">
                Upload your Certificate of Incorporation (COI) or Business Registration Certificate.
            </p>

            <label class="form-label">Certificate of Incorporation (COI)</label>

            <div class="docui-row">

                <div class="docui-upload">

                    <input type="file" id="coifile" name="coifile" accept=".pdf,.jpeg,.jpg,.png,.webp" hidden
                        onchange="previewAndUpload(this,'coifilepreview','coifile')">

                    <p class="docui-text">

                        Drag files here or
                        <span class="docui-link" onclick="document.getElementById('coifile').click()">Upload</span>

                    </p>

                </div>


                <div id="coifilepreview" class="docui-preview">

                    <?php


                    if (!empty($docData['coifile'])) {

                        $ext = strtolower(pathinfo($docData['coifile'], PATHINFO_EXTENSION));
                        $name = basename($docData['coifile']);

                        if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'])) { ?>

                            <img src="<?= $docData['coifile'] ?>">
                            <div class="docui-filename"><?= $name ?></div>

                        <?php } else { ?>

                            <div class="docui-pdf">📄</div>
                            <div class="docui-filename"><?= $name ?></div>
                            <a href="<?= $docData['coifile'] ?>" target="_blank">View Document</a>

                    <?php }
                    }

                    ?>

                </div>

            </div>

            <div id="CoiMsg" class="text-danger small mt-2 doc-error"></div>

            <div class="docui-divider"></div>

        </div>
    <?php endif; ?>


    <?php if (allow('moafile', $allowedDocs)): ?>
        <!-- MOA -->
        <div id="doc_moa" class="doc-block" data-doc="moafile">

            <h5 class="doc_title">Upload Memorandum of Association</h5>

            <p class="text-muted mb-3">
                Upload the Memorandum of Association (MOA) of your company.
            </p>

            <label class="form-label">Memorandum of Association (MOA)</label>

            <div class="docui-row">

                <div class="docui-upload">

                    <input type="file" id="moafile" name="moafile" accept=".pdf,.jpeg,.jpg,.png,.webp" hidden
                        onchange="previewAndUpload(this,'moafilepreview','moafile')">

                    <p class="docui-text">
                        Drag files here or
                        <span class="docui-link" onclick="document.getElementById('moafile').click()">Upload</span>
                    </p>

                </div>


                <div id="moafilepreview" class="docui-preview">

                    <?php

                    if (!empty($docData['moafile'])) {

                        $ext = strtolower(pathinfo($docData['moafile'], PATHINFO_EXTENSION));
                        $name = basename($docData['moafile']);

                        if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'])) { ?>

                            <img src="<?= $docData['moafile'] ?>">
                            <div class="docui-filename"><?= $name ?></div>

                        <?php } else { ?>

                            <div class="docui-pdf">📄</div>
                            <div class="docui-filename"><?= $name ?></div>
                            <a href="<?= $docData['moafile'] ?>" target="_blank">View Document</a>

                    <?php }
                    }

                    ?>

                </div>

            </div>

            <div id="MoaMsg" class="text-danger small mt-2 doc-error"></div>

            <div class="docui-divider"></div>

        </div>
    <?php endif; ?>


    <?php if (allow('aoafile', $allowedDocs)): ?>
        <!-- AOA -->
        <div id="doc_aoa" class="doc-block" data-doc="aoafile">

            <h5 class="doc_title">Upload Articles of Association</h5>

            <p class="text-muted mb-3">
                Upload the Articles of Association (AOA) of your company.
            </p>

            <label class="form-label">Articles of Association (AOA)</label>

            <div class="docui-row">

                <div class="docui-upload">

                    <input type="file" id="aoafile" name="aoafile" accept=".pdf,.jpeg,.jpg,.png,.webp" hidden
                        onchange="previewAndUpload(this,'aoafilepreview','aoafile')">

                    <p class="docui-text">
                        Drag files here or
                        <span class="docui-link" onclick="document.getElementById('aoafile').click()">Upload</span>
                    </p>

                </div>


                <div id="aoafilepreview" class="docui-preview">

                    <?php

                    if (!empty($docData['aoafile'])) {

                        $ext = strtolower(pathinfo($docData['aoafile'], PATHINFO_EXTENSION));
                        $name = basename($docData['aoafile']);

                        if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'])) { ?>

                            <img src="<?= $docData['aoafile'] ?>">
                            <div class="docui-filename"><?= $name ?></div>

                        <?php } else { ?>

                            <div class="docui-pdf">📄</div>
                            <div class="docui-filename"><?= $name ?></div>
                            <a href="<?= $docData['aoafile'] ?>" target="_blank">View Document</a>

                    <?php }
                    }

                    ?>

                </div>

            </div>

            <div id="AoaMsg" class="text-danger small mt-2 doc-error"></div>

            <div class="docui-divider"></div>
        </div>
    <?php endif; ?>

    <?php if (allow('brfile', $allowedDocs)): ?>
        <!-- BR -->
        <div id="doc_br" class="doc-block" data-doc="brfile">

            <h5 class="doc_title">Upload Board Resolution</h5>

            <label class="form-label">Board Resolution</label>

            <div class="docui-row">

                <div class="docui-upload">

                    <input type="file" id="brfile" name="brfile" accept=".pdf,.jpeg,.jpg,.png,.webp" hidden
                        onchange="previewAndUpload(this,'brfilepreview','brfile')">

                    <p class="docui-text">
                        Drag files here or
                        <span class="docui-link" onclick="document.getElementById('brfile').click()">Upload</span>
                    </p>

                </div>


                <div id="brfilepreview" class="docui-preview">

                    <?php

                    if (!empty($docData['brfile'])) {

                        $ext = strtolower(pathinfo($docData['brfile'], PATHINFO_EXTENSION));
                        $name = basename($docData['brfile']);

                        if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'])) { ?>

                            <img src="<?= $docData['brfile'] ?>">
                            <div class="docui-filename"><?= $name ?></div>

                        <?php } else { ?>

                            <div class="docui-pdf">📄</div>
                            <div class="docui-filename"><?= $name ?></div>
                            <a href="<?= $docData['brfile'] ?>" target="_blank">View Document</a>

                    <?php }
                    }

                    ?>

                </div>

            </div>

            <div id="BrMsg" class="text-danger small mt-2 doc-error"></div>

            <div class="docui-divider"></div>
        </div>
    <?php endif; ?>

    <?php if (allow('udyamfile', $allowedDocs)): ?>
        <!-- UDYAM -->
        <div id="doc_udyam" class="doc-block" data-doc="udyamfile">

            <h5 class="doc_title">Upload UDYAM Certificate</h5>

            <label class="form-label">GST Certificate / UDYAM Certificate / Shop & Establishment Certificate / Trade License / FSSAI License (if applicable)</label>

            <div class="docui-row">

                <div class="docui-upload">

                    <input type="file" id="udyamfile" name="udyamfile" accept=".pdf,.jpeg,.jpg,.png,.webp" hidden
                        onchange="previewAndUpload(this,'udyamfilepreview','udyamfile')">

                    <p class="docui-text">
                        Drag files here or
                        <span class="docui-link" onclick="document.getElementById('udyamfile').click()">Upload</span>
                    </p>

                </div>


                <div id="udyamfilepreview" class="docui-preview">

                    <?php

                    if (!empty($docData['udyamfile'])) {

                        $ext = strtolower(pathinfo($docData['udyamfile'], PATHINFO_EXTENSION));
                        $name = basename($docData['udyamfile']);

                        if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'])) { ?>

                            <img src="<?= $docData['udyamfile'] ?>">
                            <div class="docui-filename"><?= $name ?></div>

                        <?php } else { ?>

                            <div class="docui-pdf">📄</div>
                            <div class="docui-filename"><?= $name ?></div>
                            <a href="<?= $docData['udyamfile'] ?>" target="_blank">View Document</a>

                    <?php }
                    }

                    ?>

                </div>

            </div>

            <div id="UdyamMsg" class="text-danger small mt-2 doc-error"></div>

            <div class="docui-divider"></div>

        </div>
    <?php endif; ?>

    <?php if (allow('bofile', $allowedDocs)): ?>
        <!-- BO -->
        <div id="doc_bo" class="doc-block" data-doc="bofile">

            <h5 class="doc_title"><?= (strtolower($entity) == "trust")

                                            ? "Trustee / Board of Trustees Details"

                                            : "Upload Directors / Partners List"; ?></h5>

            <label class="form-label"><?= (strtolower($entity) == "trust")

                                            ? "Trustees / Settlor / Beneficiaries"

                                            : "Directors / Partners / BO"; ?></label>

            <div class="docui-row">

                <div class="docui-upload">

                    <input type="file" id="bofile" name="bofile" accept=".pdf,.jpeg,.jpg,.png,.webp" hidden
                        onchange="previewAndUpload(this,'bofilepreview','bofile')">

                    <p class="docui-text">
                        Drag files here or
                        <span class="docui-link" onclick="document.getElementById('bofile').click()">Upload</span>
                    </p>

                </div>


                <div id="bofilepreview" class="docui-preview">

                    <?php

                    if (!empty($docData['bofile'])) {

                        $ext = strtolower(pathinfo($docData['bofile'], PATHINFO_EXTENSION));
                        $name = basename($docData['bofile']);

                        if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'])) { ?>

                            <img src="<?= $docData['bofile'] ?>">
                            <div class="docui-filename"><?= $name ?></div>

                        <?php } else { ?>

                            <div class="docui-pdf">📄</div>
                            <div class="docui-filename"><?= $name ?></div>
                            <a href="<?= $docData['bofile'] ?>" target="_blank">View Document</a>

                    <?php }
                    }

                    ?>

                </div>

            </div>

            <div id="BoMsg" class="text-danger small mt-2 doc-error"></div>

            <div class="docui-divider"></div>
        </div>
    <?php endif; ?>

    <?php if (allow('rentfile', $allowedDocs)): ?>
        <!-- RENT -->
        <div id="doc_rent" class="doc-block" data-doc="rentfile">

            <h5 class="doc_title">Upload Address Proof</h5>

            <label class="form-label">Rent Agreement / Electricity Bill / Lease / Property Tax</label>

            <div class="docui-row">

                <div class="docui-upload">

                    <input type="file" id="rentfile" name="rentfile" accept=".pdf,.jpeg,.jpg,.png,.webp" hidden
                        onchange="previewAndUpload(this,'rentfilepreview','rentfile')">

                    <p class="docui-text">
                        Drag files here or
                        <span class="docui-link" onclick="document.getElementById('rentfile').click()">Upload</span>
                    </p>

                </div>


                <div id="rentfilepreview" class="docui-preview">

                    <?php

                    if (!empty($docData['rentfile'])) {

                        $ext = strtolower(pathinfo($docData['rentfile'], PATHINFO_EXTENSION));
                        $name = basename($docData['rentfile']);

                        if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'])) { ?>

                            <img src="<?= $docData['rentfile'] ?>">
                            <div class="docui-filename"><?= $name ?></div>

                        <?php } else { ?>

                            <div class="docui-pdf">📄</div>
                            <div class="docui-filename"><?= $name ?></div>
                            <a href="<?= $docData['rentfile'] ?>" target="_blank">View Document</a>

                    <?php }
                    }

                    ?>

                </div>

            </div>

            <div id="RentMsg" class="text-danger small mt-2 doc-error"></div>
        </div>
    <?php endif; ?>


    <button class="btn btn-primary im-button mt-4" onclick="if(validateStep29Docs()) { saveOnboardingStep(4); goNext(29); }">
        Continue
    </button>

</div>