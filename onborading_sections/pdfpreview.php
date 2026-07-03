<style>
    /* top accent line — gradient TOP border jo rounded corners follow kare
       (padding-box/border-box trick: sirf top 5px pe gradient dikhta hai, radius intact) */
    #kycPreview {
        border: 0 solid transparent !important;
        border-top-width: 5px !important;
        border-radius: 16px !important;
        background-image:
            linear-gradient(#ffffff, #ffffff),
            linear-gradient(90deg, #3b82f6 0%, #8b5cf6 50%, #10b981 100%) !important;
        background-origin: border-box !important;
        background-clip: padding-box, border-box !important;
    }

    /* ── data tables + signature table — halka premium UI (structure same) ──
       (.table-bordered = data tables, table[border] = signature "border=1" table;
        timestamp table inline "border:none" se untouched rehti hai) */
    #kycPreview .table-bordered,
    #kycPreview table[border] {
        border-collapse: collapse !important;
        width: 100% !important;
        table-layout: fixed !important;       /* dono columns barabar, content column ko force na kare */
        border: 1px solid #e6eaf2 !important;
        border-radius: 12px !important;
        overflow: hidden !important;          /* rounded corners clip */
        box-shadow: 0 1px 3px rgba(15, 23, 42, .05) !important;
        margin-bottom: 22px !important;
    }
    /* label + value dono 50% (equal) */
    #kycPreview .table-bordered tr td { width: 50% !important; }
    #kycPreview table[border] td, #kycPreview table[border] th { width: 50% !important; }
    #kycPreview .table-bordered td, #kycPreview table[border] td { word-break: break-word; overflow-wrap: anywhere; }
    #kycPreview .table-bordered td, #kycPreview .table-bordered th,
    #kycPreview table[border] td, #kycPreview table[border] th {
        border: 1px solid #eef2f7 !important;
        padding: 11px 16px !important;
        font-size: 12.5px !important;
        line-height: 1.5 !important;
        color: #0f172a !important;
        vertical-align: middle !important;
    }
    /* label column (pehla cell) — soft shaded + muted (sirf data tables) */
    #kycPreview .table-bordered tr td:first-child {
        background: #f8fafc !important;
        color: #475569 !important;
        font-weight: 600 !important;
        width: 50% !important;
    }
    #kycPreview .table-bordered tr td:last-child {
        color: #0f172a !important;
        font-weight: 500 !important;
    }
    #kycPreview .table-bordered tr:hover td:last-child { background: #fafbff !important; }
    /* signature table headers polish */
    #kycPreview table[border] th {
        background: #f8fafc !important;
        color: #475569 !important;
        font-weight: 700 !important;
    }

    /* declarations list (preview) — spacing + green check */
    #kycPreview ul { padding-left: 0 !important; }
    #kycPreview ul li.d-flex {
        gap: 10px !important;
        margin: 0 0 12px !important;
        font-size: 12.7px !important;
        line-height: 1.6 !important;
        color: #334155 !important;
    }
    #kycPreview ul li .bx { color: #16a34a !important; margin-top: 1px; }

    /* ── mobile / narrow: box full-width + cells stack full-width (50% wala gap gaya) ── */
    @media (max-width: 1008px) {
        #kycPreview { width: 100% !important; padding: 16px !important; }
        #kycPreview .table-bordered, #kycPreview table[border] { table-layout: auto !important; }
        #kycPreview .table-bordered td, #kycPreview .table-bordered th,
        #kycPreview table[border] td, #kycPreview table[border] th {
            display: block !important;
            width: 100% !important;
        }
        #kycPreview .table-bordered tr td:first-child { width: 100% !important; }
    }
</style>
<div class="container border p-4 bg-white blr " id="kycPreview" style="
                                            width:190mm;
                                            height: auto;
                                            overflow-y: scroll;
                                            padding: 10mm 10mm;
                                            background: white;
                                            border-radius:10px;
                                            background: rgba(255,255,255,0.75);
backdrop-filter: blur(20px);
border-radius: 16px;
box-shadow: 0 10px 40px rgba(0,0,0,0.08);
                                            
                                            font-size: 12px; h4,
                                            h5 {
                                               page-break-after: avoid;
                                               margin-top: 24px;
                                               font-weight: bold;
                                               color:rgb(1, 60, 123);
                                            }">

    <!-- header (clean, compact) -->
    <div style="display:flex; justify-content:flex-end; margin-bottom:2px;">
        <span style="font-size:11.5px; color:#64748b;">
            <strong style="color:#334155;">Date &amp; Time:</strong> <span id="currentDateTime"></span>
        </span>
    </div>

    <div class="text-center" id="logoimage" style="margin-bottom:16px;">
        <img src="./assets/images/imoneypaylogo.jpg" alt="Logo" id="itlg"
             style="max-height:42px; width:auto; display:block; margin:0 auto 6px;">
        <h4 class="text-medium" style="margin:0 0 2px; font-size:18px; font-weight:800; color:#0f172a;">
            I Money Pay Private Limited</h4>
        <h5 class="fw-bold" style="margin:0; font-size:13px; letter-spacing:.6px; color:rgb(3, 106, 216);">
            MERCHANT ONBOARDING FORM</h5>
    </div>

    <!-- 1. Business Details -->
    <div>
        <h5 class="fw-bold businesssdetailstitle" style="color:rgb(3, 106, 216); margin-top:0">1.
            Business Details</h5>
        <table class="table table-bordered align-middle">
            <tr>
                <td style="width: 40%;">Business Name</td>
                <td style="width: 60%;"><span id="businessnamevalue"></span>
                </td>
            </tr>
            <tr>
                <td>Type of Entity</td>
                <td><span id="entityvalue"></span></td>
            </tr>
            <tr>
                <td>Date of Incorporation</td>
                <td><span id="doivalue"></span></td>
            </tr>
            <tr>
                <td>Nature of Business</td>
                <td><span id="nobvalue"></span></td>
            </tr>
            <tr>
                <td>Business Category</td>
                <td><span id="businesscategoryvalue"></span></td>
            </tr>
            <tr>
                <td>Business Sub-Category</td>
                <td><span id="businesssubcategoryvalue"></span></td>
            </tr>
            <tr>
                <td>GSTIN</td>
                <td><span id="gstinvalue"></span></td>
            </tr>

            <tr style="<?= $isProprietorship ? 'display:none;' : '' ?>">
                <td>Business PAN Number</td>
                <td><span id="businesspanvalue"></span></td>
            </tr>
            <tr style="<?= $isProprietorship ? 'display:none;' : '' ?>">
                <td>Business PAN Name</td>
                <td><span id="business_pan_namevalue"></span></td>
            </tr>
            <tr>
                <td>Registered Business Address</td>
                <td><span id="registeredbsuinessvalue"></span></td>
            </tr>
            <tr>
                <td>Operating Address (if different)</td>
                <td><span id="operatingaddressvalue"></span></td>
            </tr>
            <tr>
                <td>Website URL</td>
                <td><span id="urlvalue"></span></td>
            </tr>
            <tr>
                <td>App URL (android)</td>
                <td><span id="appurl1value"></span></td>
            </tr>
            <tr>
                <td>App URL (ios)</td>
                <td><span id="appurl2value"></span></td>
            </tr>
            <tr>
                <td>Other URL </td>
                <td><span id="otherurlvalue"></span></td>
            </tr>
            <tr>
                <td>Applicant Name</td>
                <td><span id="applicantnamevalue"></span></td>
            </tr>
            <tr>
                <td>Business Contact Number</td>
                <td><span id="businessnumbervalue"></span></td>
            </tr>
            <tr>
                <td>Support Email ID</td>
                <td><span id="supportemailvalue"></span></td>
            </tr>
        </table>
    </div>

    <!-- 2. Authorized Signatory 1-->
    <div style="">
        <div>
            <h5 class="fw-bold  mt-1" style="color:rgb(3, 106, 216); page-break-before: always;">2.
                Authorized Signatory Details</h5>
            <table class="table table-bordered align-middle">
                <tr>
                    <td>Full Name</td>
                    <td><span id="fullnamevalue"></span></td>
                </tr>
                <tr>
                    <td>Designation</td>
                    <td><span id="designationvalue"><?= strtolower(trim($appData['entity'])) == 'proprietorship'
    ? 'Proprietor'
    : (!empty($app['designation']) ? decryptData($app['designation']) : 'Not added')
?></span></td>
                </tr>
                <tr>
                    <td>Mobile Number</td>
                    <td><span id="numbervalue"></span></td>
                </tr>
                <tr>
                    <td>Email ID</td>
                    <td><span id="personalemailvalue"></span></td>
                </tr>
                <tr>
                    <td>Aadhaar Number</td>
                    <td><span id="aadhaarnumbervalue"></span></td>
                </tr>
                <tr>
                    <td>Date of Birth</td>
                    <td><span id="dob_auth1value"></span></td>
                </tr>
                <tr>
                    <td>PAN Number</td>
                    <td><span id="pannumbervalue"></span></td>
                </tr>
                <tr>
                    <td>Address</td>
                    <td><span id="address_auth1value"></span></td>
                </tr>
                <tr>
                    <td>Passport-size Photograph</td>
                    <td>
                        <?= !empty($docData['photograph']) ? 'Attached below' : 'Not added' ?>
                    </td>
                </tr>
            </table>
        </div><br>

        <!-- 3. Authorized Signatory 2 -->

        
        <h5 class="fw-bold mt-2" style="color:rgb(3, 106, 216); <?= $isProprietorship ? 'display:none;' : '' ?>" >3. Authorized
            Signatory Details 2 (If any)</h5>
        <table class="table table-bordered align-middle" style="<?= $isProprietorship ? 'display:none;' : '' ?>">
            <tr>
                <td>Full Name</td>
                <td><span id="fullnameadnvalue"></span></td>
            </tr>
            <tr>
                <td>Designation</td>
                <td><span id="designationadnvalue"></span></td>
            </tr>
            <tr>
                <td>Mobile Number</td>
                <td><span id="numberadnvalue"></span></td>
            </tr>
            <tr>
                <td>Email ID</td>
                <td><span id="personalemailadnvalue"></span></td>
            </tr>
            <tr>
                <td>Aadhaar Number</td>
                <td><span id="aadhaarnumberadnvalue"></span></td>
            </tr>
            <tr>
                <td>PAN Number</td>
                <td><span id="pannumberadnvalue"></span></td>
            </tr>
            <tr>
                <td>Date of Birth</td>
                <td><span id="dob_auth2value"></span></td>
            </tr>
            <tr>
                <td>Address</td>
                <td><span id="address_auth2value"></span></td>
            </tr>
            <tr>
                <td>Passport-size Photograph</td>
                <td>
                    <?= !empty($docData['signatoryphotoadnfile']) ? 'Attached below' : 'Not added' ?>
                </td>
            </tr>
        </table>

    </div>

    <!-- 4. Bank Account Details -->
    <div style="page-break-before: always;">
        <h5 class="fw-bold  mt-4" style="color:rgb(3, 106, 216);">4. Bank
            Account Details</h5>
        <table class="table table-bordered align-middle">
            <tr>
                <td>Account Holder Name</td>
                <td><span id="accountnamevalue"></span></td>
            </tr>
            <tr>
                <td>Bank Name</td>
                <td><span id="banknamevalue"></span></td>
            </tr>
            <tr>
                <td>Branch Name</td>
                <td><span id="branchnamevalue"></span></td>
            </tr>
            <tr>
                <td>Account Number</td>
                <td><span id="accountnumbervalue"></span></td>
            </tr>
            <tr>
                <td>IFSC Code</td>
                <td><span id="ifsccodevalue"></span></td>
            </tr>
            <tr>
                <td>Account Type</td>
                <td><span id="accounttypevalue"></span></td>
            </tr>
            <tr>
                <td>Cancelled Cheque</td>
                <td>
                    <?= !empty($docData['cancelledchequefile']) ? 'Attached below' : 'Not added' ?>
                </td>
            </tr>
        </table>
    </div>

    <!-- document -->

    <div style="page-break-before: always;">
        <!-- <h5 class="fw-bold  " style="color:rgb(3, 106, 216);">5. Documents uploaded</h5> -->
        <table class="table table-bordered mt-4">
            <thead>
                <tr>
                    <td colspan="2" class="text-primary fw-bold fs-5" style="color:rgb(3, 106, 216);">5. Documents
                        uploaded
                    </td>
                </tr>
                <tr>
                    <th>Document</th>
                    <th>Uploaded File</th>
                </tr>
            </thead>
            <tbody>

                <tr>
                    <td colspan="2" class="text-primary" style="margin-bottom: -10px;">Authorized Director 1</td>
                </tr>
                <tr>
                    <td>Aadhaar Card</td>
                    <td>
                        <div id="aadhaarpreview_file" class="file-finalpreview"></div>
                    </td>
                </tr>
                <tr>
                    <td>PAN Card</td>
                    <td>
                        <div id="panpreview_file" class="file-finalpreview"></div>
                    </td>
                </tr>
                <tr>
                    <td>Photograph</td>
                    <td>
                        <div id="photographpreview_file" class="file-finalpreview"></div>
                    </td>
                </tr>
                <tr>
                    <td>Signature</td>
                    <td>
                        <div id="signatorysignfilepreview_file" class="file-finalpreview"></div>
                    </td>
                </tr>
                <tr>
                    <td>Address (Aadhaar Card/ Electricity Bill / Telephonic
                        Bill / Proof of gas connection / Water Bi/ Voter ID
                        Card)</td>
                    <td>
                        <div id="addressfilepreview_file" class="file-finalpreview"></div>
                    </td>
                </tr>

                <!-- for signatory 2 -->
                <tr>
                    <td colspan="2" class="text-primary" style="margin-bottom: -10px; <?= $isProprietorship ? 'display:none;' : '' ?>">Authorized Director 2</td>
                </tr>
                <tr style="<?= $isProprietorship ? 'display:none;' : '' ?>">
                    <td>Aadhaar Card</td>
                    <td>
                        <div id="aadhaaradnfilepreview_file" class="file-finalpreview"></div>
                    </td>
                </tr>
                <tr style="<?= $isProprietorship ? 'display:none;' : '' ?>">
                    <td>PAN Card</td>
                    <td>
                        <div id="personalpanadnfilepreview_file" class="file-finalpreview"></div>
                    </td>
                </tr>
                <tr style="<?= $isProprietorship ? 'display:none;' : '' ?>">
                    <td>Photograph</td>
                    <td>
                        <div id="signatoryphotoadnfilepreview_file" class="file-finalpreview"></div>
                    </td>
                </tr>
                <tr style="<?= $isProprietorship ? 'display:none;' : '' ?>">
                    <td>Signature</td>
                    <td>
                        <div id="signatorysignadnfilepreview_file" class="file-finalpreview"></div>
                    </td>
                </tr>
                <tr style="<?= $isProprietorship ? 'display:none;' : '' ?>">
                    <td>Address (Aadhaar Card/ Electricity Bill / Telephonic
                        Bill / Proof of gas connection / Water Bi/ Voter ID
                        Card)</td>
                    <td>
                        <div id="addressadnfilepreview_file" class="file-finalpreview"></div>
                    </td>
                </tr>
                <!-- //////////// -->
                <tr>
                    <td colspan="2" class="text-primary" style="margin-bottom: -10px;">Business Documents</td>
                </tr>
                <tr style="<?= $isProprietorship ? 'display:none;' : '' ?>">
                    <td>Certificate of Incorporation (COI) / Business
                        Registration Certificate</td>
                    <td>
                        <div id="coifilepreview_file" class="file-finalpreview"></div>
                    </td>
                </tr>
                <tr style="<?= $isProprietorship ? 'display:none;' : '' ?>">
                    <td>Memorandum of Association (MOA)</td>
                    <td>
                        <div id="moafilepreview_file" class="file-finalpreview"></div>
                    </td>
                </tr>
                <tr style="<?= $isProprietorship ? 'display:none;' : '' ?>">
                    <td>Articles of Association (AOA) </td>
                    <td>
                        <div id="aoafilepreview_file" class="file-finalpreview"></div>
                    </td>
                </tr>
                <tr style="<?= $isProprietorship ? 'display:none;' : '' ?>">
                    <td>Board Resolution (BR) / Letter of Authorization for
                        Signatory</td>
                    <td>
                        <div id="brfilepreview_file" class="file-finalpreview"></div>
                    </td>
                </tr>
                <tr>
                    <td>UDYAM Registration Certificate (If Available)</td>
                    <td>
                        <div id="udyamfilepreview_file" class="file-finalpreview"></div>
                    </td>
                </tr>
                <tr>
                    <td>GSTIN Certificate</td>
                    <td>
                        <div id="gstinfilepreview_file" class="file-finalpreview"></div>
                    </td>
                </tr>
                <tr style="<?= $isProprietorship ? 'display:none;' : '' ?>">
                    <td>Business Pan Card</td>
                    <td>
                        <div id="businesspanfile_file" class="file-finalpreview"></div>
                    </td>
                </tr>
                <tr style="<?= $isProprietorship ? 'display:none;' : '' ?>">
                    <td>List of Directors/Partners/Beneficial Ownership (BO)
                    </td>
                    <td>
                        <div id="bofilepreview_file" class="file-finalpreview"></div>
                    </td>
                </tr>
                </tr>
                <tr>
                    <td>Cancelled Cheque</td>
                    <td>
                        <div id="cancelledchequefile_file" class="file-finalpreview"></div>
                    </td>
                </tr>
                <tr>
                    <td>Rent Agreement / Lease Agreement / Property Tax Receipt
                        (Mandatory if there is a change in address of Principal
                        Place Of Business ) *</td>
                    <td>
                        <div id="rentfilepreview_file" class="file-finalpreview"></div>
                    </td>
                </tr>
                <tr style="<?= $isProprietorship ? 'display:none;' : '' ?>">
                    <td >Registered Trust Deed Document</td>
                    <td>
                        <div id="trustdeedfilepreview_file" class="file-finalpreview"></div>
                    </td>
                </tr>
                <tr>
                    <td>ANNEXURE B Form with Signature and Stamp</td>
                    <td>
                        <div id="annexurebfilepreview_file" class="file-finalpreview"></div>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
    <!-- aanexure a -->
 

    <div style="page-break-before: always;">
        <h5 class="fw-bold text-primary mb-3">Annexure A</h5>
        <table class="table table-bordered">
            <tbody>
                <tr>
                    <td class="fw-semibold">1. Previous 12 Months Transaction Volumes</td>
                    <td>
                        a. Transaction Value (Amount): <span id="totalvolumevalue"></span><br>
                        b. Number of Users / Customers: <span id="numberofusersvalue"></span>
                    </td>
                </tr>
                <tr>
                    <td class="fw-semibold">2. Next 12 Months Business Projections</td>
                    <td>
                        a. Transaction Value (Amount): <span id="sixmonthprojectionamountvalue"></span><br>
                        b. Number of Users / Customers: <span id="sixmonthprojectionuservalue"></span>
                    </td>
                </tr>
                <tr>
                    <td class="fw-semibold">3. Number of transactions /
                        frequencies in a day</td>
                    <td><span id="numoftransactionsvalue"></span></td>
                </tr>
                <tr>
                    <td class="fw-semibold">4. Average Ticket Size of Amount Processed Daily</td>
                    <td><span id="disbursedamountvalue"></span></td>
                </tr>
                <tr>
                    <td class="fw-semibold">5. Minimum and Maximum transaction
                        amount</td>
                    <td>
                        a. Minimum Amount: <span id="mintransactionvalue"></span><br>
                        b. Maximum Amount: <span id="maxtransactionvalue"></span>
                    </td>
                </tr>
                <tr>
                    <td class="fw-semibold">6. Settlement Frequency</td>
                    <td><span id="thresholdlimitvalue"></span></td>
                </tr>
            </tbody>
        </table>
    </div>


    <!-- documents preview -->

    <!-- <h5 class="mt-5 text-primary"> Attched Documents</h5>
                                            <div id="documentsPreviewSection" style="border:1px solid #ddd; padding:15px; margin-top:15px;">
                                                <div class="mb-3">
                                                    <strong>Aadhaar Card:</strong><br>
                                                    <div class="pdfpreview" id="aadhaardisplay" class="mt-2"></div>
                                                </div>

                                                <div class="mb-3">
                                                    <strong>PAN Card:</strong><br>
                                                    <div id="pandisplay" class="mt-2"></div>
                                                </div>

                                                <div class="mb-3">
                                                    <strong>Photograph:</strong><br>
                                                    <div id="photodisplay" class="mt-2"></div>
                                                </div>
                                            </div> -->

    <!-- section for signatory photo and sign -->
    <table border="1" cellpadding="10" style="width: 100%; text-align: center;">
        <tr>
            <th>Authorized Signatory 1</th>
            <th>Authorized Signatory 2</th>
        </tr>
        <tr>
            <td>
                <!-- Photo placeholder -->
                <span id="signphoto1_file" class="file-finalpreview_auth"></span><br><br>
                <!-- Signature placeholder -->
                <span id="sign1_file" class="file-finalpreview_auth"></span>
            </td>
            <td>
                <!-- Photo placeholder -->
                <span id="signphoto2_file" class="file-finalpreview_auth"></span><br><br>
                <!-- Signature placeholder -->
                <span id="sign2_file" class="file-finalpreview_auth"></span>
            </td>
        </tr>
    </table>


    <!-- 5. Declaration -->

    <div>
        <h5 class="fw-bold  mt-5 declaration-section"
            style="color:rgb(3, 106, 216); list-style:none;      page-break-inside: avoid;">
            5. Declarations</h5>
        <ul style="list-style: none;">
            <li class="d-flex align-items-start" style="margin-top: -5px;"><i id="check1" style="font-size:16px;"
                    class='bx'></i> I/We confirm that the information provided is true and accurate.</li>
            <li class="d-flex align-items-start" style="margin-top: 5px;"><i id="check2" style="font-size:16px;"
                    class='bx '></i> I/We authorize iMoney to verify the submitted information and
                    documents, and agree to comply with all applicable RBI, AML, and
                    KYC guidelines.</li>
            <li class="d-flex align-items-start" style="margin-top: 5px;"><i id="check3" style="font-size:16px;"
                    class='bx '></i> <div><b>Data Protection Declaration:</b> I hereby give my consent to
                    I Money Pay Private Limited to collect, store, use, process, share
                    and retain my personal data for the purpose of onboarding,
                    duediligence, KYC verification, payment processing, fraud
                    prevention, risk management, regulatory compliance in accordance
                    with the DPDP Act, RBI Master Directions and other applicable laws.</div></li>
            <!-- <li class="d-flex align-items-center" style="margin-top: 95px;"></li> -->

        </ul>
        <div class="col-12 col-lg-6 mb-3" style="margin-bottom:190px;">
            <label class="form-label ">Place : <span id="placevalue"></span></label>
        </div>
    </div>


</div>