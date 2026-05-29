<div id="test-vl-1" class="bs-stepper-pane fade blr p-5 boxinside" style="border-radius:6px" role="tabpanel"
    aria-labelledby="stepper3trigger1">

    <!-- //////// -->
  

        <!-- //////// -->

        <h2 class="title">Set Up Your Business
            Profile
        </h2>
        <div class="secdesc">
            <p class="mb-4 text-muted ">Please fill in your business information to
                help
                us verify your identity and activate features like vendor payouts,
                salary disbursements, and invoice management & so more.</p>
        </div>
        <hr class="my-4">

        <div class="row g-3 ">
            
        <div class="col-md-6">
            <h2 class="rz-title">Verify your Contact Details</h2>
            <p class="mb-4 text-muted ">We require this to verify your identity. Your details will remain safe.</p>
            <hr class="my-4">
            <label class="form-label">Email ID</label>
                <input type="email" class="form-control" id="personalemail" name="personalemail"
                    onblur="validateEmail(this, 'personalemail-error', 'personalemailvalue')"
                    placeholder="name@example.com" value="<?= $appData['personalemail'] ?>">
                <div id="personalemail-error" class="text-danger mt-1 d-none">
                    Please enter a valid email address
                </div>
            <button type="button" style="box-shadow: 0 0.5rem 1rem rgba(13, 110, 253, 0.3); width:100%; " class="btn btn-primary im-button"
                    >Next</button>
        </div>

            <div class="col-md-6">
                <label class="form-label">Type of Entity</label>

                <?php
                    /* ⚙️ Entity options driven by admin settings (settings.php → Entity Types) */
                    require_once __DIR__ . '/lib/settings_helper.php';
                    $__enabledEntities = settings_enabled_entities();
                    /* Form historically saved "Pvt. Ltd." and "Public Ltd." with dots — keep those
                       as the option values so existing DB rows still match, but use the settings
                       array (without dots) to decide which entries to render. */
                    $__entityMap = [
                        'Proprietorship' => 'Proprietorship',
                        'Partnership'    => 'Partnership',
                        'Pvt Ltd'        => 'Pvt. Ltd.',
                        'Public Ltd'     => 'Public Ltd.',
                        'LLP'            => 'LLP',
                        'OPC'            => 'OPC',
                        'HUF'            => 'HUF',
                        'Trust'          => 'Trust',
                        'Society'        => 'Society',
                    ];
                    /* Fallback: if no settings exist, show the original 5 entities */
                    if (empty($__enabledEntities)) {
                        $__enabledEntities = ['Proprietorship','Partnership','Pvt Ltd','LLP','Public Ltd'];
                    }
                ?>
                <select class="form-select" name="entity" onblur="setPreviewValue(this, 'entityvalue')">

                    <option disabled <?= empty($appData['entity']) ? 'selected' : '' ?>>
                        --Select--</option>

                    <?php foreach ($__enabledEntities as $__entKey):
                        $__entVal = $__entityMap[$__entKey] ?? $__entKey;
                    ?>
                        <option value="<?= htmlspecialchars($__entVal) ?>" <?= ($appData['entity'] ?? '') === $__entVal ? 'selected' : '' ?>>
                            <?= htmlspecialchars($__entVal) ?>
                        </option>
                    <?php endforeach; ?>

                </select>
            </div>
            <div class="col-md-6">
                <label for="gstin" class="form-label">GSTIN</label>
                <input type="text" class="form-control" id="gstin" name="gstin"
                    onblur="setPreviewValue(this, 'gstinvalue')" value="<?= $appData['gstin'] ?>">
                <div id="gstin-error" class="text-danger mt-1 d-none">❌ Enter a
                    valid
                    15-character GSTIN</div>
                <div class=" d-none" id="gstin-info">
                    <label class="form-label">Company Info</label>
                    <div class="p-2 border rounded bg-light">
                        <p class="mb-1"><strong>Company Name:</strong> <span id="companyName">—</span></p>
                        <p class="mb-0"><strong>Status:</strong> <span id="gstinStatus">—</span></p>
                    </div>
                </div>
            </div>

            <div class="col-md-6 d-none" id="gstin-info">
                <label class="form-label">Company Info</label>
                <div class="p-2 border rounded bg-light">
                    <p class="mb-1"><strong>Company Name:</strong> <span id="companyName">—</span></p>
                    <p class="mb-0"><strong>Status:</strong> <span id="gstinStatus">—</span></p>
                </div>
            </div>
            <div class="col-md-6">
                <label class="form-label">Date of Incorporation</label>
                <input type="date" class="form-control" name="doi" placeholder="Enter Date in DD/MM/YYYY format"
                    onblur="setPreviewValue(this, 'doivalue')" value="<?= $appData['doi'] ?>"><br>
                <small class="text-muted">Enter date in DD/MM/YYYY format</small>
            </div>
            <div class="col-md-6">
                <label class="form-label">Nature of Business</label>
                <input type="text" class="form-control" name="nob" onblur="setPreviewValue(this, 'nobvalue')"
                    value="<?= $appData['nob'] ?>">
            </div>
            <div class="col-md-6">
                <label class="form-label">Business Category</label>
                <input type="text" class="form-control" name="businesscategory"
                    onblur="setPreviewValue(this, 'businesscategoryvalue')" value="<?= $appData['businesscategory'] ?>">
            </div>
            <div class="col-md-6">
                <label class="form-label">Business Sub-Category</label>
                <input type="text" class="form-control" name="businesssubcategory"
                    onblur="setPreviewValue(this, 'businesssubcategoryvalue')"
                    value="<?= $appData['businesssubcategory'] ?>">
            </div>
            <!-- <div class="col-md-6">
                                            <label class="form-label">GSTIN</label>
                                            <input type="text" class="form-control" name="gstin">
                                        </div> -->
            <div class="col-md-6">
                <label class="form-label">Business Name</label>
                <input type="text" value="<?= $appData['businessname'] ?>" class="form-control" name="businessname"
                    id="nob" onblur="setPreviewValue(this, 'businessnamevalue')"
                    value="<?= $appData['businessname'] ?>">
            </div>

            <div class="col-md-6">
                <label class="form-label">Business PAN Number</label>
                <input type="text" class="form-control " name="pan" id="businesspan"
                    onblur="validatePAN(this, 'error-businesspan','businesspanvalue')" placeholder="ABCDE1234F"
                    value="<?= $appData['pan'] ?>">
                <div class="text-danger mt-1 d-none" id="error-businesspan">Invalid
                    PAN
                    format (e.g., AAAAA9999A)</div>
            </div>
            <div class="col-md-6">
                <label class="form-label">Registered Business Address</label>
                <input type="text" class="form-control" name="registeredbsuiness"
                    onblur="setPreviewValue(this, 'registeredbsuinessvalue')"
                    value="<?= $appData['registeredbsuiness'] ?>">
            </div>
            <div class="col-md-6">
                <label class="form-label">Operating Address</label>
                <input type="text" class="form-control" name="operatingaddress"
                    onblur="setPreviewValue(this, 'operatingaddressvalue')" value="<?= $appData['operatingaddress'] ?>">
            </div>
            <div class="col-md-6">
                <label class="form-label">Website URL</label>
                <input type="text" class="form-control" name="url" onblur="setPreviewValue(this, 'urlvalue')"
                    value="<?= $appData['url'] ?>">
            </div>
            <div class="col-md-6">
                <label class="form-label">Application Name</label>
                <input type="text" class="form-control" name="applicantname"
                    onblur="setPreviewValue(this, 'applicantnamevalue')" value="<?= $appData['applicantname'] ?>">
            </div>
            <div class="col-md-6">
                <label class="form-label">Business Contact Number</label>
                <input type="text" class="form-control" name="businessnumber" id="businessnumber"
                    onblur="validatePhone(this, 'businessnumber-error', 'businessnumbervalue')" placeholder="9876543210"
                    value="<?= $appData['businessnumber'] ?>">
                <div id="businessnumber-error" class="text-danger small d-none">❌
                    Enter
                    valid 10-digit mobile number</div>
            </div>
            <div class="col-md-6">
                <label class="form-label">Alternate Contact Number</label>
                <input type="text" class="form-control" name="alternnumber" id="alternnumber"
                    onblur="validatePhone(this, 'alternnumber-error', 'alternnumbervalue')" placeholder="9876543210"
                    value="<?= $appData['alternnumber'] ?>">
                <div id="alternnumber-error" class="text-danger small d-none">❌
                    Enter
                    valid 10-digit mobile number</div>
            </div>

            <div class="col-md-6">
                <label for="supportemail" class="form-label">Support Email
                    ID</label>
                <input type="email" class="form-control" id="supportemail" name="supportemail"
                    onblur="validateEmail(this, 'supportemail-error', 'supportemailvalue')"
                    placeholder="name@example.com" value="<?= $appData['supportemail'] ?>">
                <div id="supportemail-error" class="text-danger mt-1 d-none">
                    ❌ Please enter a valid email address
                </div>
            </div>



            <!-- error box -->
            <div id="formErrors" class="error-box"></div>

            <div class="col-12">
                <button type="button" style="box-shadow: 0 0.5rem 1rem rgba(13, 110, 253, 0.3);" class="btn btn-primary"
                    onclick="confirmSaveBusiness()">Next</button>
            </div>
        </div>



    </div>
    <!-- authorization details -->
    <div id="test-vl-2" class="bs-stepper-pane fade blr p-5 boxinside" style="border-radius:6px" role="tabpanel"
        aria-labelledby="stepper3trigger2">

        <h2 class=" fs-2 " style="color:rgb(7, 104, 231)">Authorized Signatory
            Details
        </h2>
        <div class="secdesc" style="margin-right: 300px;">
            <p class="mb-4 text-muted ">Please provide the details of the person
                authorized to sign documents and make decisions on behalf of the
                business. This is required for verification and legal compliance.
            </p>
        </div>
        <hr class="my-4">

        <h6 class="mt-2 text-primary">Authorized Director 1</h6><br>
        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label">Full Name</label>
                <input type="text" class="form-control" name="fullname" onblur="setPreviewValue(this, 'fullnamevalue')"
                    value="<?= $appData['fullname'] ?>">
            </div>
            <div class="col-md-6">
                <label class="form-label">Designation</label>
                <input type="text" class="form-control" name="designation"
                    onblur="setPreviewValue(this, 'designationvalue')" value="<?= $appData['designation'] ?>">
            </div>
            <div class="col-md-6">
                <label class="form-label">Mobile Number</label>
                <input type="text" class="form-control" name="number" id="number"
                    onblur="validatePhone(this, 'number-error', 'numbervalue')" placeholder="9876543210"
                    value="<?= $appData['number'] ?>">
                <div id="number-error" class="text-danger small d-none">❌ Enter
                    valid
                    10-digit mobile number</div>
            </div>
            <div class="col-md-6">
                <label class="form-label">Email ID</label>
                <input type="email" class="form-control" id="personalemail" name="personalemail"
                    onblur="validateEmail(this, 'personalemail-error', 'personalemailvalue')"
                    placeholder="name@example.com" value="<?= $appData['personalemail'] ?>">
                <div id="personalemail-error" class="text-danger mt-1 d-none">
                    ❌ Please enter a valid email address
                </div>
            </div>
            <div class="col-md-6">
                <label class="form-label">Aadhaar Number</label>
                <input type="text" class="form-control" name="aadhaarnumber" id="aadhaarnumber"
                    placeholder="Enter 12-digit Aadhaar number" maxlength="12"
                    onblur="validateAadhaar(this, 'aadhaarnumber-error', 'aadhaarnumbervalue')"
                    value="<?= $appData['aadhaarnumber'] ?>">
                <div id="aadhaarnumber-error" class="text-danger d-none">Please
                    enter a
                    valid 12-digit Aadhaar number.</div>
            </div>
            <div class="col-md-6">
                <label class="form-label">PAN Number</label>
                <input type="text" class="form-control" name="pannumber" id="pannumber"
                    onblur="validatePAN(this, 'error-pannumber','pannumbervalue')" placeholder="ABCDE1234F"
                    value="<?= $appData['pannumber'] ?>">
                <div class="text-danger mt-1 d-none" id="error-pannumber">Invalid
                    PAN
                    format (e.g., AAAAA9999A)</div>
            </div>


            <h6 class="mt-4 text-primary">Authorized Director 2 (If any)</h6><br>

            <div class="col-md-6">
                <label class="form-label">Full Name</label>
                <input type="text" class="form-control" name="fullnameadn"
                    onblur="setPreviewValue(this, 'fullnameadnvalue')" value="<?= $appData['fullnameadn'] ?>">
            </div>
            <div class="col-md-6">
                <label class="form-label">Designation</label>
                <input type="text" class="form-control" name="designationadn"
                    onblur="setPreviewValue(this, 'designationadnvalue')" value="<?= $appData['designationadn'] ?>">
            </div>
            <div class="col-md-6">
                <label class="form-label">Mobile Number</label>
                <input type="text" class="form-control" name="numberadn" id="numberadn"
                    onblur="validatePhone(this, 'numberadn-error', 'numberadnvalue')" placeholder="9876543210"
                    value="<?= $appData['numberadn'] ?>">
                <div id="numberadn-error" class="text-danger small d-none">❌ Enter
                    valid
                    10-digit mobile number</div>
            </div>
            <div class="col-md-6">
                <label class="form-label">Email ID</label>
                <input type="email" class="form-control" id="personalemailadn" name="personalemailadn"
                    onblur="validateEmail(this, 'personalemailadn-error', 'personalemailadnvalue')"
                    placeholder="name@example.com" value="<?= $appData['personalemailadn'] ?>">
                <div id="personalemailadn-error" class="text-danger mt-1 d-none">
                    ❌ Please enter a valid email address
                </div>
            </div>
            <div class="col-md-6">
                <label class="form-label">Aadhaar Number</label>
                <input type="text" class="form-control" name="aadhaarnumberadn" id="aadhaarnumberadn"
                    placeholder="Enter 12-digit Aadhaar number" maxlength="12"
                    onblur="validateAadhaar(this, 'aadhaarnumberadn-error', 'aadhaarnumberadnvalue')"
                    value="<?= $appData['aadhaarnumberadn'] ?>">
                <div id="aadhaarnumberadn-error" class="text-danger d-none">Please
                    enter
                    a valid 12-digit Aadhaar number.</div>
            </div>
            <div class="col-md-6">
                <label class="form-label">PAN Number</label>
                <input type="text" class="form-control" name="pannumberadn" id="pannumberadn"
                    onblur="validatePAN(this, 'error-pannumberadn','pannumberadnvalue')" placeholder="ABCDE1234F"
                    value="<?= $appData['pannumberadn'] ?>">
                <div class="text-danger mt-1 d-none" id="error-pannumberadn">Invalid
                    PAN
                    format (e.g., AAAAA9999A)</div>
            </div>

            <!-- error box -->
            <div id="formErrors2" class="error-box"></div>


            <div class="d-flex gap-3">
                <button type="button" class="btn btn-outline-secondary px-4"
                    onclick="stepper3.previous()">Previous</button>
                <button type="button" style="box-shadow: 0 0.5rem 1rem rgba(13, 110, 253, 0.3);" class="btn btn-primary"
                    onclick="confirmSaveSignatory()">Next</button>
            </div>
        </div>




    </div>
    <!-- Bank Account details -->
    <div id="test-vl-3" class="bs-stepper-pane fade blr p-5 boxinside" style="border-radius:6px" role="tabpanel"
        aria-labelledby="stepper3trigger3">

        <h2 class=" fs-2 " style="color:rgb(7, 104, 231)">Bank Account Details</h2>
        <div class="secdesc" style="margin-right: 300px;">
            <p class="mb-4 text-muted ">Provide your complete bank details—including
                account number, IFSC, and branch info—to ensure smooth payouts,
                secure
                transactions, and successful verification.</p>
        </div>
        <hr class="my-4">

        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label">Account Holder Name</label>
                <input type="text" class="form-control" name="accountname"
                    onblur="setPreviewValue(this, 'accountnamevalue')" placeholder="Amit John"
                    value="<?= $appData['accountname'] ?>">
            </div>
            <!-- ifsc code -->
            <div class="col-md-6">
                <label class="form-label">IFSC Code</label>
                <input type="text" class="form-control" name="ifsccode" id="ifsccode" placeholder="Enter IFSC Code"
                    onblur="setPreviewValue(this, 'ifsccodevalue')" value="<?= $appData['ifsccode'] ?>">
                <p class="text-danger" id="ifscerror"></p>
                <p class="text-success" id="ifscsuccess"></p>

            </div>

            <div class="col-md-6">
                <label class="form-label">Bank Name</label>
                <input type="text" class="form-control" name="bankname" id="bankname"
                    onblur="setPreviewValue(this, 'banknamevalue')" placeholder="ABC Bank"
                    value="<?= $appData['bankname'] ?>">
                <p id="rzrbankname"></p>
            </div>
            <div class="col-md-6">
                <label class="form-label">Branch Name</label>
                <input type="text" class="form-control" name="branchname" id="branchname"
                    onblur="setPreviewValue(this, 'branchnamevalue')" value="<?= $appData['branchname'] ?>">
                <p id="rzrbranchname"></p>

            </div>
            <div class="col-md-6">
                <label class="form-label">Account Number</label>
                <input type="text" class="form-control" id="accountnumber" name="accountnumber"
                    onblur="setPreviewValue(this, 'accountnumbervalue')" placeholder="2300 0000 0049"
                    value="<?= $appData['accountname'] ?>">

            </div>

            <!-- saving account -->
            <div class="col-md-6">
                <label class="form-label">Account Type</label>

                <select class="form-select" name="accounttype" onblur="setPreviewValue(this, 'accounttypevalue')">

                    <option disabled <?= empty($appData['accounttype']) ? 'selected' : '' ?>>
                        --Select--
                    </option>

                    <option value="Saving Account" <?= ($appData['accounttype'] ?? '') == 'Saving Account' ? 'selected' : '' ?>>
                        Saving Account
                    </option>

                    <option value="Current Account" <?= ($appData['accounttype'] ?? '') == 'Current Account' ? 'selected' : '' ?>>
                        Current Account
                    </option>

                </select>

            </div>
            <!-- //////////// -->

            <div class="col-md-6">
                <label class="form-label">Cancelled Cheque</label>
                <div class="input-group mb-3 mb-3">
                    <input type="file" class="form-control" id="inputGroupFile017"
                        onchange="validateFile(this, 'ChequeMsg','cancelledchequefile')"
                        accept=".pdf,.jpeg,.jpg,.png,.webp" name="cancelledchequefile"
                        value="<?= $docData['cancelledchequefile'] ?>">
                    <label class="input-group-text" for="inputGroupFile017">Upload</label>
                </div>
                <span id="ChequeMsg"></span>
            </div>

            <div class="col-md-6"></div>

            <div class="col-md-6">
                <div class="cancelledchequefile"></div>
                <div class="col-md-6">

                    <div style="width:120px;height:90px;border:1px solid #ddd;border-radius:8px;overflow:hidden;">

                        <img src="<?= !empty($docData['cancelledchequefile']) ? $docData['cancelledchequefile'] : '' ?>"
                            style="width:100%;height:100%;object-fit:cover;">

                    </div>

                </div>
            </div>

            <!-- error box -->
            <div id="formErrors3" class="error-box"></div>

            <div class="d-flex gap-3">
                <button type="button" class="btn btn-outline-secondary px-4"
                    onclick="stepper3.previous()">Previous</button>
                <button type="button" style="box-shadow: 0 0.5rem 1rem rgba(13, 110, 253, 0.3);" class="btn btn-primary"
                    onclick="confirmSaveBank()">Next</button>
            </div>
        </div>

    </div>
    <!-- document submission -->
    <div id="test-vl-4" class="bs-stepper-pane fade blr p-5  boxinside" role="tabpanel" style="border-radius:6px"
        aria-labelledby="stepper3trigger4">

        <h2 class=" secdesc fs-2 " style="color:rgb(7, 104, 231)">Submit Required
            Documents</h2>
        <div class="secdesc" style="margin-right: 300px;">
            <p class="mb-4 text-muted ">Submit valid business and identity documents
                to
                proceed. We keep your data safe and use it only for verification
                purposes.</p>
        </div>
        <hr class="my-4">
        <h6 class="mt-4 text-primary">Personal identity (Authorized Director 1)</h6>
        <!-- Authorized Document 1 -->

        <div class="row g-3">
            <!-- 1 -->
            <div class="col-12 col-lg-6 mb-3">
                <label class="form-label fw-semibold">1. Aadhaar Card :</label>
                <div class="input-group mb-3">
                    <input type="file" onchange="validateFile(this, 'AadhaarMsg','aadhaarpreview')" class="form-control"
                        id="inputGroupFile01" accept=".pdf,.jpeg,.jpg,.png,.webp" name="aadhaarfile">
                    <label class="input-group-text" for="inputGroupFile01">Upload</label>

                </div>
                <span id="AadhaarMsg"></span>

            </div>
            <!-- 2 -->
            <div class="col-12 col-lg-6 mb-3">
                <label class="form-label fw-semibold">2. Pan Card :</label>
                <div class="input-group mb-3">
                    <input type="file" class="form-control" id="inputGroupFile02"
                        onchange="validateFile(this, 'PanMsg','panpreview')" accept=".pdf,.jpeg,.jpg,.png,.webp"
                        name="personalpanfile">
                    <label class="input-group-text" for="inputGroupFile02">Upload</label>
                </div>
                <span id="PanMsg"></span>
            </div>

            <!-- 3 -->
            <div class="col-12 col-lg-6 mb-3">

                <label class="form-label fw-semibold">3. Address :</label>
                <div class="input-group mb-3">
                    <input type="file" class="form-control" id="inputGroupFile04"
                        onchange="validateFile(this, 'AddressMsg','addressfilepreview')"
                        accept=".pdf,.jpeg,.jpg,.png,.webp" name="addressfile">
                    <label class="input-group-text" for="inputGroupFile04">Upload</label>
                </div>
                <p class="" style="color:red">(Aadhaar Card/ Electricity Bill /
                    Telephonic Bill / Proof of gas connection / Water Bill/ Voter ID
                    Card) Not older than 3 months </p>
                <span id="AddressMsg"></span>
            </div>

            <div class="row g-3 " style="margin-top: -10px;">
                <!-- signatory 1 photo -->
                <!-- 4 -->
                <div class="col-12 col-lg-6 mb-3">
                    <label class="form-label fw-semibold">4. Upload Your
                        Photo</label>

                    <div class="input-group mb-3">
                        <input type="file" class="form-control" id="inputGroupFile0111"
                            onchange="validateFile(this, 'PhotoMsg','photographpreview')" accept=".jpeg,.jpg,.png,.webp"
                            name="photograph">
                        <label class="input-group-text" for="inputGroupFile0111">Upload</label>
                    </div>
                    <span id="PhotoMsg"></span>

                </div>
                <!-- signatory 1 sign -->
                <!-- 5 -->
                <div class="col-12 col-lg-6 mb-3">
                    <label class="form-label fw-semibold">5. Upload Your
                        Signature</label>

                    <div class="input-group mb-3">
                        <input type="file" class="form-control" id="inputGroupFile0112"
                            onchange="validateFile(this, 'signatorysignMsg','signatorysignfilepreview')"
                            accept=".jpeg,.jpg,.png,.webp" name="signatorysignfile">
                        <label class="input-group-text" for="inputGroupFile0112">Upload</label>
                    </div>
                    <span id="signatorysignMsg"></span>

                </div>

            </div>

            <!-- Authorized Document 2 -->
            <h6 class="mt-4 mb-2 text-primary">Personal Identity (Authorized
                Director 2)
            </h6>

            <!-- 1 -->
            <div class="col-12 col-lg-6 mb-3">
                <label class="form-label fw-semibold">1. Aadhaar Card :</label>
                <div class="input-group mb-3">
                    <input type="file" onchange="validateFile(this, 'AadhaaradnMsg','aadhaaradnfilepreview')"
                        class="form-control" id="inputGroupFile0113" accept=".pdf,.jpeg,.jpg,.png,.webp"
                        name="aadhaaradnfile">
                    <label class="input-group-text" for="inputGroupFile0113">Upload</label>

                </div>
                <span id="AadhaaradnMsg"></span>

            </div>
            <!-- 2 -->
            <div class="col-12 col-lg-6 mb-3">
                <label class="form-label fw-semibold">2. Pan Card :</label>
                <div class="input-group mb-3">
                    <input type="file" class="form-control" id="inputGroupFile0114"
                        onchange="validateFile(this, 'PanadnMsg','personalpanadnfilepreview')"
                        accept=".pdf,.jpeg,.jpg,.png,.webp" name="personalpanadnfile">
                    <label class="input-group-text" for="inputGroupFile0114">Upload</label>
                </div>
                <span id="PanadnMsg"></span>
            </div>

            <!-- 3 -->
            <div class="col-12 col-lg-6 mb-3">

                <label class="form-label fw-semibold">3. Address :</label>
                <div class="input-group mb-3">
                    <input type="file" class="form-control" id="inputGroupFile0115"
                        onchange="validateFile(this, 'AddressadnMsg','addressadnfilepreview')"
                        accept=".pdf,.jpeg,.jpg,.png,.webp" name="addressadnfile">
                    <label class="input-group-text" for="inputGroupFile0115">Upload</label>
                </div>
                <p class="" style="color:red">(Aadhaar Card/ Electricity Bill /
                    Telephonic Bill / Proof of gas connection / Water Bill/ Voter ID
                    Card) Not older than 3 months </p>
                <span id="AddressadnMsg"></span>
            </div>

            <div class="row g-3 " style="margin-top: -10px;">
                <!-- signatory 2 photo -->
                <!-- 4 -->
                <div class="col-12 col-lg-6 mb-3">
                    <label class="form-label fw-semibold">4. Upload Your
                        Photo</label>

                    <div class="input-group mb-3">
                        <input type="file" class="form-control" id="inputGroupFile0116"
                            onchange="validateFile(this, 'signatoryphotoadnMsg','signatoryphotoadnfilepreview')"
                            accept=".jpeg,.jpg,.png,.webp" name="signatoryphotoadnfile">
                        <label class="input-group-text" for="inputGroupFile0116">Upload</label>
                    </div>
                    <span id="signatoryphotoadnMsg"></span>

                </div>
                <!-- signatory 2 sign -->
                <!-- 5 -->
                <div class="col-12 col-lg-6 mb-3">
                    <label class="form-label fw-semibold">5. Upload Your
                        Signature</label>

                    <div class="input-group mb-3">
                        <input type="file" class="form-control" id="inputGroupFile0117"
                            onchange="validateFile(this, 'signatorysignadnMsg','signatorysignadnfilepreview')"
                            accept=".jpeg,.jpg,.png,.webp" name="signatorysignadnfile">
                        <label class="input-group-text" for="inputGroupFile0117">Upload</label>
                    </div>
                    <span id="signatorysignadnMsg"></span>

                </div>

            </div>

            <h6 class="mt-4 mb-2 text-primary">Business identity</h6>
            <!-- 1 -->


            <div class="col-12 col-lg-6 mb-3">
                <label class="form-label fw-semibold ">5. Certificate of
                    Incorporation
                    (COI) / Business Registration Certificate :</label>
                <div class="input-group mb-3">
                    <input type="file" class="form-control" id="inputGroupFile05"
                        onchange="validateFile(this, 'CoiMsg','coifilepreview')" accept=".pdf,.jpeg,.jpg,.png,.webp"
                        name="coifile">
                    <label class="input-group-text" for="inputGroupFile05">Upload</label>
                </div>
                <span id="CoiMsg"></span>

            </div>
            <!-- 2 -->
            <div class="col-12 col-lg-6 mb-3">
                <label class="form-label fw-semibold">6. Memorandum of Association
                    (MOA)
                    :</label>
                <div class="input-group mb-3">
                    <input type="file" class="form-control" id="inputGroupFile06"
                        onchange="validateFile(this, 'MoaMsg','moafilepreview')" accept=".pdf,.jpeg,.jpg,.png,.webp"
                        name="moafile">
                    <label class="input-group-text" for="inputGroupFile06">Upload</label>
                </div>
                <span id="MoaMsg"></span>

            </div>
            <!-- 3 -->
            <div class="col-12 col-lg-6 mb-3">
                <label class="form-label fw-semibold">7. Articles of Association
                    (AOA)
                    :</label>
                <div class="input-group mb-3">
                    <input type="file" class="form-control" id="inputGroupFile07"
                        onchange="validateFile(this, 'AoaMsg','aoafilepreview')" accept=".pdf,.jpeg,.jpg,.png,.webp"
                        name="aoafile">
                    <label class="input-group-text" for="inputGroupFile07">Upload</label>
                </div>
                <span id="AoaMsg"></span>

            </div>
            <!-- 4 -->
            <div class="col-12 col-lg-6 mb-3">
                <label class="form-label fw-semibold">8. Board Resolution (BR) /
                    Letter
                    of Authorization for Signatory :</label>
                <div class="input-group mb-3">
                    <input type="file" class="form-control" id="inputGroupFile08"
                        onchange="validateFile(this, 'BrMsg','brfilepreview')" accept=".pdf,.jpeg,.jpg,.png,.webp"
                        name="brfile">
                    <label class="input-group-text" for="inputGroupFile08">Upload</label>
                </div>
                <span id="BrMsg"></span>

            </div>
            <!-- 5 -->
            <div class="col-12 col-lg-6 mb-3">
                <label class="form-label fw-semibold">9. UDYAM Registration
                    Certificate
                    (If Available) :</label>
                <div class="input-group mb-3">
                    <input type="file" class="form-control" id="inputGroupFile09"
                        onchange="validateFile(this, 'UdyamMsg','udyamfilepreview')" accept=".pdf,.jpeg,.jpg,.png,.webp"
                        name="udyamfile">
                    <label class="input-group-text" for="inputGroupFile09">Upload</label>
                </div>
                <span id="UdyamMsg"></span>

            </div>
            <!-- 6 -->
            <div class="col-12 col-lg-6 mb-3">
                <label class="form-label fw-semibold">10. GSTIN Certificate
                    :</label>
                <div class="input-group mb-3">
                    <input type="file" class="form-control" id="inputGroupFile010"
                        onchange="validateFile(this, 'GstinMsg','gstinfilepreview')" accept=".pdf,.jpeg,.jpg,.png,.webp"
                        name="gstinfile">
                    <label class="input-group-text" for="inputGroupFile010">Upload</label>
                </div>
                <span id="GstinMsg"></span>

            </div>
            <!-- 7 -->
            <div class="col-12 col-lg-6 mb-3">
                <label class="form-label fw-semibold">11. List of
                    Directors/Partners/Beneficial Ownership (BO) :</label>
                <div class="input-group mb-3">
                    <input type="file" class="form-control" id="inputGroupFile011"
                        onchange="validateFile(this, 'BoMsg','bofilepreview')" accept=".pdf,.jpeg,.jpg,.png,.webp"
                        name="bofile">
                    <label class="input-group-text" for="inputGroupFile011">Upload</label>
                </div>
                <span id="BoMsg"></span>

            </div>
            <!-- 8 -->
            <div class="col-12 col-lg-6 mb-3">
                <label class="form-label fw-semibold">12. Rent Agreement / Lease
                    Agreement / Property Tax Receipt :</label>

                <div class="input-group mb-3 mb-3">
                    <input type="file" class="form-control" id="inputGroupFile012"
                        onchange="validateFile(this, 'RentMsg','rentfilepreview')" accept=".pdf,.jpeg,.jpg,.png,.webp"
                        name="rentfile">
                    <label class="input-group-text" for="inputGroupFile012">Upload</label>
                </div>
                <p class="" style="color:red">(Mandatory if there is a change in
                    address
                    of Principal Place Of Business )</p>
                <span id="RentMsg"></span>

            </div>
            <!-- 9 -->

            <!-- error box -->
            <div id="formErrors4" class="error-box"></div>



            <div class="col-12">
                <div class="d-flex gap-3">
                    <button type="button" class="btn btn-outline-secondary px-4"
                        onclick="stepper3.previous()">Previous</button>
                    <button type="button" style="box-shadow: 0 0.5rem 1rem rgba(13, 110, 253, 0.3);"
                        class="btn btn-primary px-4" onclick="confirmSaveDocuments()">Next</button>
                </div>
            </div>
        </div>




    </div>
    <!-- declarations -->
    <div id="test-vl-5" role="tabpanel" style="border-radius:6px" class="bs-stepper-pane  blr p-5 fade boxinside"
        aria-labelledby="stepper3trigger5">
        <h2 class="fs-2 " style="color:rgb(7, 104, 231)">Authorized Declarations &
            Consent</h2>
        <div class="secdesc" style="margin-right: 300px;">
            <p class="mb-4 text-muted ">Read the following declarations carefully.
                These
                include your consent to data usage, identity verification, and
                acceptance of platform terms and conditions.</p>
        </div>
        <hr class="my-4">
        <h6 class="mt-4 text-primary mb-3">Annexure A</h6>
        <div class="row g-3">
            <!-- 1 -->

            <div class="col-12 col-lg-6">
                <label class="form-label fw-semibold ">1. Total Volumes in amount
                    and
                    number of users</label>
                <div class="d-flex gap-2 mt-1">
                    <div>
                        <p>a. Volumes in amount</p>
                        <input type="text" class="form-control mt-1" name="totalvolume"
                            onblur="setPreviewValue(this, 'totalvolumevalue')">
                    </div>
                    <div>
                        <p>b. Number of users</p>
                        <input type="text" class="form-control mt-1" name="numberofusers"
                            onblur="setPreviewValue(this, 'numberofusersvalue')">
                    </div>
                </div>
                <p class="" style="color:red">(rough/ballpark numbers for reference)
                </p>
            </div>
            <!-- 2 -->

            <div class="col-12 col-lg-6">
                <label class="form-label fw-semibold ">2. Projections for the next
                    six
                    months</label>
                <div class="d-flex gap-2 mt-1">
                    <div>
                        <p>a. Amount</p>
                        <input type="text" class="form-control mt-1" name="sixmonthprojectionamount"
                            onblur="setPreviewValue(this, 'sixmonthprojectionamountvalue')">
                    </div>
                    <div>
                        <p>b. Number of Users</p>
                        <input type="text" class="form-control mt-1" name="sixmonthprojectionuser"
                            onblur="setPreviewValue(this, 'sixmonthprojectionuservalue')">
                    </div>
                </div>
                <p class="" style="color:red">(rough/ballpark numbers for reference)
                </p>
            </div>

            <!-- 3 -->

            <div class="col-12 col-lg-6 mb-3">
                <label class="form-label fw-semibold">3. Number of transactions
                    /frequencies in a day</label>
                <input type="text" class="form-control" placeholder="No. of transactions" name="numoftransactions"
                    onblur="setPreviewValue(this, 'numoftransactionsvalue')">
            </div>

            <!-- 4 -->

            <div class="col-12 col-lg-6 mb-3">
                <label class="form-label fw-semibold">4. Volume of total amount
                    disbursed /distributed in a day</label>
                <input type="text" class="form-control" placeholder="Amount" name="disbursedamount"
                    onblur="setPreviewValue(this, 'disbursedamountvalue')">
            </div>

            <!-- 5 -->

            <div class="col-12 col-lg-6 mb-3">
                <label class="form-label fw-semibold ">5. Minimum and Maximum
                    transaction amount</label>
                <div class="d-flex gap-2 mt-1">
                    <div>
                        <p>a. Minimum Amount</p>
                        <input type="text" class="form-control mt-1" name="mintransaction"
                            onblur="setPreviewValue(this, 'mintransactionvalue')">
                    </div>
                    <div>
                        <p>b. Maximum Amount</p>
                        <input type="text" class="form-control mt-1" name="maxtransaction"
                            onblur="setPreviewValue(this, 'maxtransactionvalue')">
                    </div>
                </div>
                <p class="" style="color:red">(rough/ballpark numbers for reference)
                </p>
            </div>

            <!-- 6 -->

            <div class="col-12 col-lg-6">
                <label class="form-label fw-semibold">6. Threshold limit and/or
                    daily
                    payout that can be fixed</label>
                <input type="text" class="form-control" placeholder="" name="thresholdlimit"
                    onblur="setPreviewValue(this, 'thresholdlimitvalue')">
            </div>


            <h6 class="mt-4 text-primary ">Annexure B</h6>
            <!-- /////////////////////////////////// -->
            <div class="col-12 col-lg-12 mb-3">
                <div class="card shadow-sm" style="max-width: 500px;">
                    <div class="card-body">
                        <h5 class="card-title fw-bold">Download Your File</h5>
                        <p class="card-text text-muted mb-3">Click the button below
                            to
                            preview and download the file.</p>

                        <!-- File Preview (PDF in iframe) -->
                        <div class="mb-3">
                            <iframe src="assets/pdf/ANNEXUREB.pdf" width="100%" height="400px"
                                style="border: 1px solid #ccc;" title="File Preview"></iframe>
                        </div>

                        <!-- Download Button -->
                        <a href="/Onbording-Dashboard/assets/pdf/ANNEXUREB.pdf" download class="btn btn-primary "
                            style="box-shadow: 0 0.5rem 1rem rgba(13, 110, 253, 0.3); border-radius:30px; font-size:15px;">
                            <i class="bx bx-download me-2"></i>Download File
                        </a>
                    </div>
                </div>
            </div>

            <!-- //////////////////////////////////////// -->

            <div class="col-12 col-lg-6 mb-3">
                <label class="form-label fw-semibold">7. Download the form, add your
                    signature and stamp, and upload it back here</label>

                <div class="input-group mb-3 mb-3">
                    <input type="file" class="form-control" id="inputGroupFile012"
                        onchange="validateFile(this, 'UploadtMsg','annexurebfilepreview')"
                        accept=".pdf,.jpeg,.jpg,.png,.webp" name="annexurebfile">
                    <label class="input-group-text" for="inputGroupFile012">Upload</label>
                </div>
                <p class="text-secondary">Download the form, add your signature and
                    stamp, and upload it back here.</p>
                <span id="UploadtMsg"></span>

            </div>


            <div class="col-12">
                <div class="d-flex gap-3">
                    <button type="button" class="btn btn-outline-secondary px-4"
                        onclick="stepper3.previous()">Previous</button>
                    <button type="button" style="box-shadow: 0 0.5rem 1rem rgba(13, 110, 253, 0.3);"
                        class="btn btn-primary px-4" onclick="stepper3.next()">Next</button>
                </div>
            </div>


        </div>
    </div>
    <!-- submission form -->
    <div id="test-vl-6" role="tabpanel" style="border-radius:6px" class="bs-stepper-pane  blr p-5 fade boxinside"
        aria-labelledby="stepper3trigger6">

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
        <!-- bownload kyc form button -->
        <!-- <div id="downloadSection" class="d-flex justify-content-center align-items-center" style="flex-direction: column;">
                                            <p class="mb-2 mt-3"> File will be downloaded with your attached Documents * </p>
                                            <button type="button" class="btn text-center btn-primary mb-4" style="box-shadow: 0 0.5rem 1rem rgba(13, 110, 253, 0.3); border-radius:30px;" onclick="downloadKYC()">Download KYC PDF</button>
                                        </div> -->
        <!-- //////////////// -->


        <!--  -->
        <!-- declaration points -->
        <div class="row g-3 mt-4" id="declaration-point">
            <p class=" text-muted">
                Kindly confirm your acceptance of the terms outlined below before
                continuing.
            </p>
            <div class="form-check ">
                <input class="form-check-input" type="checkbox" value="" id="termsCheckbox"
                    onchange="updateIcon(this, 'check1')" required>
                <label class="form-check-label" for="termsCheckbox">
                    I/We confirm that the information provided is true and accurate.
                </label>
            </div>

            <div class="form-check ">
                <input class="form-check-input" type="checkbox" value="" id="privacyCheckbox"
                    onchange="updateIcon(this, 'check2')" required>
                <label class="form-check-label" for="privacyCheckbox">
                    I/We authorize iMoney to verify the submitted information and
                    documents.
                </label>
            </div>

            <!-- ////// -->

            <div class="form-check mb-3">
                <input class="form-check-input" type="checkbox" value="" id="marketingCheckbox"
                    onchange="updateIcon(this, 'check3')" required>
                <label class="form-check-label" for="marketingCheckbox">
                    I/We agree to comply with all applicable RBI, AML, and KYC
                    guidelines.
                </label>
            </div>

            <!-- 3 -->

            <div class="col-12 col-lg-4 mb-3">
                <label class="form-label fw-semibold">Place :</label>
                <input type="text" class="form-control" placeholder="Enter your Place" name="placevalue"
                    onblur="setPreviewValue(this, 'placevalue')" required>
            </div>

            <!-- box for error -->
            <div class="row">
                <div class="col-12 col-lg-12 mb-3">
                    <div id="errorBox"></div>
                </div>
            </div>
            <!-- ////////// -->




            <div class="col-12">
                <div class="d-flex gap-3">

                    <button type="button" class="btn btn-outline-secondary px-4"
                        onclick="stepper3.previous()">Previous</button>
                    <button type="submit" class="btn btn-success px-4"
                        style="box-shadow: 0 0.5rem 1rem rgba(13, 253, 137, 0.62);">Submit</button>
                </div>
            </div>
        </div>
    </div>
</div>