/* ===== shared onboarding-step setter ============================
   Used by:
     - onboarding_business.php #step7  → step 2 (Add Signatory / Skip)
     - onboarding_upload1.php #step29  → step 3 (Continue, gated by validation)
     - bank step                       → handled server-side in save_bank.php
   Fire-and-forget — never blocks the UX.
================================================================== */
function saveOnboardingStep(step) {
    try {
        const fd = new FormData();
        fd.append('step', String(step));
        fetch('ajax/save_step.php', {
            method: 'POST',
            body: fd,
            credentials: 'same-origin',
            keepalive: true
        }).catch(function () { /* silent */ });
    } catch (e) { /* silent */ }
}
window.saveOnboardingStep = saveOnboardingStep;

/* ===== Generic onboarding-event logger ============================
   Captures validation errors / server errors / final-submit response
   into audit_logs so they show up in the Application Logs view.
   Fire-and-forget — never blocks the UX.
   Usage:
     merchantLogEvent('ONBOARDING_VALIDATION_ERROR', { field:'gstin', msg:'invalid format' })
     merchantLogEvent('SAVE_BUSINESS_ERROR', resp)
     merchantLogEvent('FINAL_SUBMIT_RESPONSE', { status:'success', application_id:42 })
================================================================== */
function merchantLogEvent(action, payload, opts) {
    try {
        opts = opts || {};
        const fd = new FormData();
        fd.append('action', String(action || 'ONBOARDING_EVENT'));
        let p = payload;
        if (typeof p !== 'string') {
            try { p = JSON.stringify(p); } catch (e) { p = String(p); }
        }
        fd.append('payload', p || '');
        fd.append('page', (location.pathname || '') + (location.search || ''));
        try {
            const stEl = document.getElementById('saved_step');
            if (stEl) fd.append('step', stEl.value || '');
        } catch (e) {}
        /* if staff session is logging on behalf of an app, allow override */
        if (opts.application_id) fd.append('application_id', String(opts.application_id));
        fetch('ajax/log_event.php', {
            method: 'POST',
            body: fd,
            credentials: 'same-origin',
            keepalive: true     /* survive page unload — important for final-submit */
        }).catch(function () { /* silent */ });
    } catch (e) { /* silent */ }
}
window.merchantLogEvent = merchantLogEvent;

// const container = document.getElementById("globeContainer")

// if (!container) {
//     console.error("Container not found ❌")
//     return
// }
// else{
//     console.log("found");
// }

const businessMap = {
    "Automotive": [
        "Auto Repair Shops", "Auto Paint Shops", "Auto Parts", "Car Dealerships", "Car Washes", "Cycle Stores", "Electric Vehicle Charging", "Fuel Stations", "Motorcycle Shops", "Tire Stores"
    ],
    "Bill Payments": [
        "Cable, Satellite Bill Payments", "Internet Services", "Phone Bills", "Wallet Loading - B2B Bill payment"
    ],
    "Digital Goods": [
        "Software Applications", "Gaming Applications", "Subscription Entertainment"
    ],
    "Ecommerce/Retail": [
        "Clothing Stores", "Furniture Stores", "Jewelry Stores", "Bookstores", "Electronics Stores", "Toy Stores", "Stationery Stores", "Gift Shops"
    ],
    "Education": [
        "Affiliated Schools", "Colleges & Universities"
    ],
    "Financial Services": [
        "Banks/NBFC", "Insurance Services", "Forex", "P2P Lending", "Stock broking/Mutual Funds"
    ],
    "Gaming": [
        "Real Money Gaming- Skill-based Gaming"
    ],
    "Healthcare & Medical": [
        "Hospitals", "Pharmacies", "Medical Labs", "Dental Services", "Eye Care"
    ],
    "Restaurants & Dining": [
        "Bars & Pubs", "Casual Dining", "Catering", "Fast Food"
    ],
    "Travel": [
        "Airlines", "Car Rentals", "Travel Agencies", "Cruises"
    ]
};

// disable right click
document.addEventListener("contextmenu", e => e.preventDefault());

// disable keys
document.addEventListener("keydown", function (e) {

    if (e.key === "F12") e.preventDefault();

    if (e.ctrlKey && e.shiftKey && ["I", "C", "J"].includes(e.key)) {
        e.preventDefault();
    }

    if (e.ctrlKey && ["u", "U"].includes(e.key)) {
        e.preventDefault();
    }

});

// 🔁 force reapply (every 2 sec)
setInterval(() => {
    document.oncontextmenu = () => false;
}, 2000);

let kycData = {};

let entityInput = document.getElementById("entity");

window.addEventListener("load", function () {


    setTimeout(function () {
        loadKycPreview();

        document.getElementById("splashScreen").style.opacity = "0"

        setTimeout(() => {
            document.getElementById("splashScreen").style.display = "none"
        }, 400)

    }, 500)

    gsap.from(".step-container", {
        opacity: 0,
        y: 40,
        duration: 0.8
    });

    let emailInput = document.getElementById("personalemail")
    let registeredEmail = document.getElementById("registered_email").value
    let checkbox1 = document.getElementById("sameAsRegistered")

    if (emailInput.value === registeredEmail && emailInput.value !== "") {
        checkbox1.checked = true
        emailInput.setAttribute("readonly", true)
    }

    let phoneInput = document.getElementById("number")
    let registeredMobile = document.getElementById("registered_mobile").value
    let checkbox = document.getElementById("sameAsRegisteredMobile")

    if (phoneInput && phoneInput.value === registeredMobile && phoneInput.value !== "") {
        checkbox.checked = true
        phoneInput.setAttribute("readonly", true)
    }

})

let emailVerified = Number(document.getElementById("email_verified")?.value);
let phoneVerified = Number(document.getElementById("phone_verified")?.value);

// console.log(emailVerified); // 1
// console.log(phoneVerified); // 1
let gstVerifiedCache = null;



// /////////


// //////////////////



// ///////////////////


// status bar
// let isInternetActive = true; // global state

let lastStatus = null;
let isInternetActive = navigator.onLine;

function checkInternetStatus(showUI = false) {

    const bar = document.getElementById("netStatusBar");
    const text = document.getElementById("netText");

    if (!bar || !text) return Promise.resolve(navigator.onLine);

    // ❌ browser says offline
    if (!navigator.onLine) {

        if (lastStatus !== false && showUI) {
            bar.className = "net-bar show offline";
            text.innerText = "No Internet Connection";
        }

        lastStatus = false;
        isInternetActive = false;

        return Promise.resolve(false);
    }

    // 🔥 real check
    return fetch("https://jsonplaceholder.typicode.com/posts/1", {
        cache: "no-store"
    })
        .then(res => {

            if (res.ok) {

                if (lastStatus !== true && showUI) {
                    bar.className = "net-bar show online";
                    text.innerText = "Internet Connected";
                    bar.className = "net-bar show online2";

                    setTimeout(() => {
                        bar.classList.remove("show");
                    }, 1200);
                }

                lastStatus = true;
                isInternetActive = true;

                return true;

            } else {
                throw new Error();
            }
        })
        .catch(() => {

            if (lastStatus !== false && showUI) {
                bar.className = "net-bar show offline";
                text.innerText = "No Internet Connection";
            }

            lastStatus = false;
            isInternetActive = false;

            return false;
        });
}

/* ================================
ENTITY BASED FLOW MAP
================================ */

// let currentStep = 1;   // global step tracker

document.addEventListener("DOMContentLoaded", function () {

    checkKYCStatusOnLoad();
    handleKYCReturn();


    setTimeout(() => {

        let name = document.getElementById("fullname")?.value
        let stepvalue = document.getElementById("entity").value;
        let stepInput = document.getElementById("saved_step")

        if (name) {
            updateApplicantName(name)
        }

        if (!stepInput) return

        let step = parseInt(stepInput.value)

        if (!step) return

        // console.log("Resume step:", step)

        updateSidebar(step)

        // 🔥 DIRECT GO NEXT LOGIC
        let emailVerified = Number(document.getElementById("email_verified")?.value) === 1;
        let phoneVerified = Number(document.getElementById("phone_verified")?.value) === 1;

        if (step === 2 && emailVerified) {
            goNext(2);
        }
        else if (step === 4 && phoneVerified) {
            goNext(4);
        }
        else if (stepvalue != '' && step === 8) {
            goNext(step);
        }
        else {
            nextStepUI(step);
        }

    }, 500)

    let savedEntity = document.getElementById("entity")?.value

    // 🔥 NEW: WAIT FOR ENTITY
    // waitForEntity(() => {

    //     let savedEntity = document.getElementById("entity")?.value;

    //     document.querySelectorAll(".biz-card").forEach(btn => {

    //         if (btn.dataset.value === savedEntity) {
    //             btn.classList.add("active");
    //         }

    //     });

    // });

    document.querySelectorAll(".biz-card").forEach(btn => {

        if (btn.dataset.value === savedEntity) {

            btn.classList.add("active")

        }

    })

})

// function waitForEntity(callback) {

//     let interval = setInterval(() => {

//         let savedEntity = document.getElementById("entity")?.value;

//         if (savedEntity) {
//             clearInterval(interval); // stop checking
//             callback(); // run your logic
//         } else {
//             showToast("Please select business type first");
//         }

//     }, 800);

// }
let netInterval = null;

window.addEventListener("DOMContentLoaded", function () {

    loadEntityDocuments();

    // 🔥 run once with UI
    checkInternetStatus(true);

    startInternetMonitor();

    // ✅ only on real change
    window.addEventListener("offline", () => {
        checkInternetStatus(true);
    });

    window.addEventListener("online", () => {
        checkInternetStatus(true);
    });

});


function startInternetMonitor() {

    // ❌ duplicate interval stop
    if (netInterval) clearInterval(netInterval);

    // 🔁 background check (NO UI)
    netInterval = setInterval(() => {
        checkInternetStatus(false); // ✅ silent check
    }, 5000);
}


const flowMap = {


    /* =========================================================
    PROPRIETORSHIP
    ========================================================= */

    "Proprietorship": [

        /* BUSINESS */

        8, // Business Entity

        13, // Business Category

        // 5, // Website / App

        // 24, // Registered Address & // Operating Address
        21, 22,24,


        /* SIGNATORY 1 */
        1, // Email
        2, // Email OTP

        3, // Phone
        4, // Phone OTP

        9, // Personal PAN & kyc
        // 10, // PAN Verify
        // 15, // PAN Upload

        // 6, // Name

        // 11, // Aadhaar
        // 12, // Aadhaar OTP
        // 14, // Aadhaar Upload

        // 16, // Address Proof
        // 17, // Photograph & signature
        // 18, // Signature


        /* PREVIEW */

        // 7, // Review

        /* BANK */

        19, // Bank Details
        20, // Cancelled Cheque

        /* DOCUMENTS */

        29, // all documents
        // 30, // - skip declaration

        // 33, // Udyam Certificate
        // 35, // Rent Agreement




        /* DECLARATION */

        36, 37, 38, 39,


        /* FINAL */

        55, 56

    ],




    /* =========================================================
    PARTNERSHIP
    ========================================================= */

    "Partnership": [

        /* BUSINESS */

        8,

        27, 57,

        // 28, //panfile

        21, 22, 26,
        // 23, // doi

        13,

        // 5, 

        24,


        /* SIGNATORY 1 */

        1, 2,
        3, 4,
        9,
        // 10, 
        // 15,

        // 6,

        // 11, 12, 14,

        // 16, 
        // 17,
        // 18,


        7, // add signatory 2


        /* SIGNATORY 2 */

        41, // Phone
        43, // Email

        45, // PAN + digilocker
        // 46, // PAN Verify
        // 49, // PAN Upload

        // 40, // Name

        // 47, // Aadhaar
        // 48, // Aadhaar OTP
        // 50, // Aadhaar Upload

        // 52, // Photo & signature
        // 53, // Signature

        /* BANK */

        19, 20,

        /* DOCUMENTS */

        29, // all documents
        // 30, // - skip declaration

        // 32, // Board Resolution
        // 34, // BO List
        // 35, // Rent Agreement



        /* DECLARATION */

        36, 37, 38, 39,


        /* FINAL */

        55, 56

    ],




    /* =========================================================
    LLP
    ========================================================= */

    "LLP": [

        /* BUSINESS */

        8,

        27, 57,

        // 28,

        21, 22, 26,
        // 23, // doi

        13,

        // 5,

        24,


        /* SIGNATORY 1 */
        1, 2,
        3, 4,

        9,
        // 10, 15,

        // 6,

        // 11, 12, 14,

        // 16, 
        // 17,
        // 18,


        7, // add signatory 2


        /* SIGNATORY 2 */

        41,
        43,

        45,

        // 46, 49,

        // 40,

        // 47, 48, 50,

        // 52,
        // 53,
        /* BANK */

        19, 20,

        /* DOCUMENTS */

        29, // all documents

        // 29, // COI
        // 30, // MOA - skip declaration
        // 31, // AOA
        // 34, // BO
        // 35, // Rent



        /* DECLARATION */

        36, 37, 38, 39,


        /* FINAL */

        55, 56

    ],




    /* =========================================================
    PRIVATE LIMITED
    ========================================================= */

    "Pvt. Ltd.": [

        /* BUSINESS */

        8,

        27, 57,

        // 28,

        21, 22, 26,
        // 23, // doi

        13,

        // 5,

        24,


        /* SIGNATORY 1 */
        1, 2,
        3, 4,

        9,
        // 10, 15,

        // 6,

        // 11, 12, 14,

        // 16, 
        // 17,
        // 18,


        7, // add signatory 2


        /* SIGNATORY 2 */

        41,
        43,

        45,
        // 46, 49,

        // 40,

        // 47, 48, 50,

        // 52,
        // 53,

        /* BANK */

        19, 20,

        /* DOCUMENTS */

        29, // all documents

        // 29, // COI
        // 30, // MOA - skip declaration
        // 31, // AOA
        // 32, // Board Resolution
        // 34, // BO
        // 35, // Rent





        /* DECLARATION */

        36, 37, 38, 39,


        /* FINAL */

        55, 56

    ],

     /* =========================================================
     TRUST
    ========================================================= */

    "Trust": [

        /* BUSINESS */

        8,

        27, 57,

        // 28,

        21, 22, 26,
        // 23, // doi

        13,

        // 5,

        24,


        /* SIGNATORY 1 */
        1, 2,
        3, 4,

        9,
        // 10, 15,

        // 6,

        // 11, 12, 14,

        // 16, 
        // 17,
        // 18,


        7, // add signatory 2


        /* SIGNATORY 2 */

        41,
        43,

        45,
        // 46, 49,

        // 40,

        // 47, 48, 50,

        // 52,
        // 53,

        /* BANK */

        19, 20,

        /* DOCUMENTS */

        29, // all documents

        // 29, // COI
        // 30, // MOA - skip declaration
        // 31, // AOA
        // 32, // Board Resolution
        // 34, // BO
        // 35, // Rent





        /* DECLARATION */

        36, 37, 38, 39,


        /* FINAL */

        55, 56

    ],


    /* =========================================================
    PUBLIC LIMITED
    ========================================================= */

    "Public Ltd.": [

        /* BUSINESS */

        8,

        27, 57,

        // 28,

        21, 22, 26,
        // 23, // doi

        13,

        // 5,

        24,


        /* SIGNATORY 1 */
        1, 2,
        3, 4,

        9,
        // 10, 15,

        // 6,

        // 11, 12, 14,

        // 16, 
        // 17,
        // 18,


        7, // add signatory 2


        /* SIGNATORY 2 */

        41,
        43,

        45,
        // 46, 49,

        // 40,

        // 47, 48, 50,

        // 52,
        // 53,

        /* DOCUMENTS */

        29, // all documents

        // 29,
        // 30, // skip for declaration
        // 31,
        // 32,
        // 34,
        // 35,

        /* BANK */

        19, 20,





        /* DECLARATION */

        36, 37, 38, 39,


        /* FINAL */

        55, 56

    ]

}

// //ddd////

const stepFieldMap = {

    /* BASIC */
    1: ["personalemail"],
    3: ["number"],
    5: ["url"],
    6: ["applicantname"],
    8: ["entity"],

    /* PERSONAL */
    9: ["kyc_status_auth1"],
    // 11: ["aadhaarnumber"],

    /* CATEGORY */
    13: ["businesscategory", "businesssubcategory"],

    /* PERSONAL FILES */
    // 14: ["aadhaarfile"],
    // 15: ["personalpanfile"],
    // 16: ["addressfile"],
    17: ["photograph", "signatorysignfile"],

    /* BANK */
    19: ["accountname", "accountnumber", "ifsccode", "bankname", "branchname", "accounttype"],
    20: ["cancelledchequefile"],

    /* BUSINESS */
    21: ["gstin"],
    22: ["doi"],
    23: ["businessname"],
    24: ["registeredbsuiness","operatingaddress"],

    /* CONTACT */
    25: ["businessnumber", "supportemail"],

    /* BUSINESS DOC */
    // 26: ["gstinfile"],
    27: ["pan"],
    // 28: ["businesspanfile"],

    /* 🔥 ALL DOCUMENTS */
    29: ["coifile", "moafile", "aoafile", "brfile", "bofile", "rentfile", "trustdeedfile"],

    /* COMPANY DOCS (backup validation) */
    30: ["moafile"],
    31: ["aoafile"],
    32: ["brfile"],
    33: ["udyamfile"],
    34: ["bofile"],
    35: ["rentfile"],

    /* ANNEXURE */
    39: ["annexurebfile"],

    /* SIGNATORY 2 */
    40: ["fullnameadn"],
    // 41: ["numberadn"],
    // 43: ["personalemailadn"],
    // 45: ["kyc_status_auth2"],
    // 47: ["aadhaarnumberadn"],

    /* SIGNATORY 2 DOCS */
    // 49: ["personalpanadnfile"],
    // 50: ["aadhaaradnfile"],
    51: ["addressadnfile"]
    // 52: ["signatoryphotoadnfile", "signatorysignadnfile"]
};


// -------------------

const fieldLabelMap = {

    personalemail: "Email",
    number: "Mobile Number",
    url: "Website URL",
    applicantname: "Applicant Name",
    entity: "Business Type",

    kyc_status_auth1: "Complete Signtory 1 KYC",
    aadhaarnumber: "Aadhaar Number",

    businesscategory: "Business Category",
    businesssubcategory: "Business Subcategory",

    aadhaarfile: "Aadhaar Document",
    personalpanfile: "PAN Document",
    addressfile: "Address Proof",
    photograph: "Photograph",
    signatorysignfile: "Signature",

    accountname: "Account Holder Name",
    accountnumber: "Account Number",
    ifsccode: "IFSC Code",
    bankname: "Bank Name",
    branchname: "Branch Name",
    accounttype: "Account Type",
    cancelledchequefile: "Cancelled Cheque",

    gstin: "GSTIN",
    doi: "Date of Incorporation",
    businessname: "Business Name",
    registeredbsuiness : "Registered Address",
    operatingaddress: "Business Address",
    pan: "Business PAN",

    gstinfile: "GST Certificate",
    businesspanfile: "Business PAN Document",

    moafile: "MOA Document",
    aoafile: "AOA Document",
    brfile: "Board Resolution",
    udyamfile: "Udyam Certificate",
    bofile: "Beneficial Owner Document",
    rentfile: "Rent Agreement",

    annexurebfile: "Annexure B (Declarations)",
    trustdeedfile : "Trust Deed (Declarations)",

    fullnameadn: "Director Name",
    numberadn: "Director Mobile",
    personalemailadn: "Director Email",
    // kyc_status_auth2: "Complete Signtaory 2 KYC",
    aadhaarnumberadn: "Director Aadhaar",

    personalpanadnfile: "Director PAN Document",
    aadhaaradnfile: "Director Aadhaar Document",
    addressadnfile: "Director Address Proof",
    signatoryphotoadnfile: "Director Photograph",
    signatorysignadnfile: "Director Signature",

    businessnumber: "Business Contact Number",
    supportemail: "Support Email"
};

// Flow step JS ///

async function goNext(currentStep) {

    //     let emailVerified = kycData.email_verified == 1;
    // let phoneVerified = kycData.phone_verified == 1;

    // 🚀 AUTO SKIP LOGIC

    if (currentStep == 1 && isEmailVerified()) {
        return nextStepUI(3); // skip step 2
    }

    if (currentStep == 2 && isEmailVerified()) {
        return nextStepUI(3);
    }

    if (currentStep == 3 && isPhoneVerified()) {
        return nextStepUI(9); // skip step 4
    }

    if (currentStep == 4 && isPhoneVerified()) {
        return nextStepUI(9);
    }


    /* 🔥 STEP 20 — Cancelled cheque required ONLY if bank not verified
       (later penny-drop API → bankverification=verified → cheque optional) */
    if (currentStep == 20) {
        const bankStatus = (document.getElementById('bankverification_status')?.value || '')
            .toLowerCase().trim();

        if (bankStatus !== 'verified') {
            const preview = document.getElementById('cancelledchequepreview');
            const hasFile = preview && preview.innerHTML.trim() !== '';
            const msg = document.getElementById('ChequeMsg');

            if (!hasFile) {
                if (msg) {
                    msg.innerText = '⚠ Please upload a cancelled cheque to continue';
                    msg.scrollIntoView({ behavior: 'smooth', block: 'center' });
                }
                return false;
            } else {
                if (msg) msg.innerText = '';
            }
        }
        /* if bank verified → no check, proceed normally */
    }


    let isOnline = await checkInternetStatus(false);

    if (!isOnline) {
        await checkInternetStatus(true);
        return false;
    }

    let entity = document.getElementById("entity").value;

    if (!entity || !flowMap[entity]) {
        console.warn("❌ Invalid entity");
        return false;
    }

    let flow = flowMap[entity];
    let index = flow.indexOf(currentStep);

    if (index === -1) {
        console.warn("Step not in flow:", currentStep);
        return false;
    }

    // 🔥 default next
    let nextStep = flow[index + 1];

    if (!nextStep) {
        console.warn("❌ No next step");
        return false;
    }

    let application_id = document.getElementById("application_id").value;

    let isVerified = false;

    // 🔥 ONLY CHECK REQUIRED STEPS
    // 🔥 expected next step
    let expectedStep = flow[index + 1];

    // console.log(nextStep);

    // 🔥 check on expected step ALSO
    // 🔥 SIMPLE DIRECT LOGIC (ONLY THIS)
    if (currentStep == 21 || nextStep == 21) {

        let application_id = document.getElementById("application_id").value;
        let isVerified = await getGSTVerified(application_id);

        if (isVerified) {

            let forcedStep = flow[index + 4];

            nextStepUI(forcedStep);
            updateSidebar(forcedStep);
            saveFlowStep(forcedStep);

            return false; // 🔥 stop further execution
        }
    }

    if (currentStep == 22) {
        let businessvalue = document.getElementById("businessname").value;
        let errorDiv = document.getElementById("businessError");

        if (businessvalue == '') {

            errorDiv.classList.remove("d-none");

            errorDiv.innerText = "Business name is required";

            return false;

        }

        else {

            errorDiv.classList.add("d-none");

        }
    }

    // 🔒 REAL STEP CHECK
    let active = document.querySelector(".step-section.active");
    let realCurrent = active ? parseInt(active.id.replace("step", "")) : null;

    if (realCurrent !== currentStep) {
        console.warn("🚫 Console manipulation detected");
        return false;
    }

    // 🔥 STRICT VALIDATION (ALLOW SKIP IF VERIFIED)
    let allowedNext = flow[index + 1];

    if (!isVerified && nextStep !== allowedNext) {
        console.warn("🚫 Invalid step jump blocked:", nextStep);
        return false;
    }

    if (nextStep == 7 || nextStep == 6 || nextStep == 17) {
        showToast("Generating preview...");
        setTimeout(() => {
            loadKycPreview();
            successToast("Preview ready");
        }, 800);

    }

    if (nextStep == 9) {
        if (isKycVerified) {
            // console.log("go");
            fireworksInBox(); // 🔥 NOW WILL RUN
        }

    }
    if (nextStep == 45) {
        if (isKycVerified2) {
            fireworksInBox2(); // 🔥 NOW WILL RUN
        }
    }

    // 🔥 SPECIAL STEP
    if (nextStep == 55) {
        showToast("Generating preview...");
        setTimeout(() => {
            // loadKycPreview();
            successToast("Preview ready");
        }, 800);
    }

    // 🔥 FINAL MOVE
    nextStepUI(nextStep);
    updateSidebar(nextStep);
    saveFlowStep(nextStep);
}

// 



// Flow for previous steps ////
async function goPrev(currentStep) {

    let entity = document.getElementById("entity").value;
    if (!entity || !flowMap[entity]) return;

    if (
        currentStep == 9 &&
        (
            isPhoneVerified() ||
            document.getElementById("number")?.value === document.getElementById("registered_mobile")?.value
        )
    ) {
        return nextStepUI(3);
    }

    let flow = flowMap[entity];
    let index = flow.indexOf(currentStep);
    if (index === -1) return;

    let prevStep = flow[index - 1]; // default



    if (currentStep == 3 && isEmailVerified()) {
        return nextStepUI(1);
    }


    // 🔥 ONLY THESE STEPS NEED CHECK
    if ([13, 26, 22, 21].includes(currentStep) && entity != "Proprietorship") {

        let application_id = document.getElementById("application_id").value;
        let isVerified = await getGSTVerified(application_id);



        if (isVerified) {

            let jumpBackMap = {
                13: 4,
                26: 3,
                22: 2,
                21: 1
            };

            let jump = jumpBackMap[currentStep] || 1;

            prevStep = flow[index - jump];
        }
    }

    if (!prevStep) return;

    nextStepUI(prevStep);
    updateSidebar(prevStep);
}


function isEmailVerified() {
    return Number(document.getElementById("email_verified")?.value) === 1;
}

function isPhoneVerified() {
    return Number(document.getElementById("phone_verified")?.value) === 1;
}

// kyc process

async function startKYC() {

    let btn = document.getElementById("startKycBtn");
    let appId = document.getElementById("application_id").value;

    let actionBox = document.getElementById("kyc-action-box");
    let loader = document.getElementById("kyc-loader");

    if (!appId) {
        alert("Application ID missing");
        return;
    }

    btn.disabled = true;
    btn.innerText = "Starting KYC...";

    if (actionBox) actionBox.style.display = "none";
    if (loader) loader.classList.remove("d-none");

    try {

        let res = await fetch("ajax/kyc/kyc_auth1.php", {
            method: "POST",
            headers: {
                "Content-Type": "application/x-www-form-urlencoded"
            },
            body: "application_id=" + encodeURIComponent(appId)
        });

        let text = await res.text();

        // console.log("🔥 RAW:", text);

        let data = JSON.parse(text);

        if (data.status === "success") {

            saveFlowStep(9);
            window.location.href = data.url;

        } else {
            throw new Error(data.message || "KYC failed");
        }

    } catch (err) {

        console.error(err);

        if (loader) loader.classList.add("d-none");
        if (actionBox) actionBox.style.display = "block";

        btn.disabled = false;
        btn.innerText = "Start KYC";

        alert(err.message);
    }
}

async function startKYCadn() {

    let btn = document.getElementById("startKycBtn2");
    let appId = document.getElementById("application_id").value;

    let actionBox = document.getElementById("kyc-action-box2");
    let loader = document.getElementById("kyc-loader");

    if (!appId) {
        alert("Application ID missing");
        return;
    }

    btn.disabled = true;
    btn.innerText = "Starting KYC...";

    if (actionBox) actionBox.style.display = "none";
    if (loader) loader.classList.remove("d-none");

    try {

        let res = await fetch("ajax/kyc/kyc_auth2.php", {
            method: "POST",
            headers: {
                "Content-Type": "application/x-www-form-urlencoded"
            },
            body: "application_id=" + encodeURIComponent(appId)
        });

        let text = await res.text();

        // console.log("🔥 RAW:", text);

        let data = JSON.parse(text);

        if (data.status === "success") {

            saveFlowStep(45);
            window.location.href = data.url;
            // saveFlowStep(9);

        } else {
            throw new Error(data.message || "KYC failed");
        }

    } catch (err) {

        console.error(err);

        if (loader) loader.classList.add("d-none");
        if (actionBox) actionBox.style.display = "block";

        btn.disabled = false;
        btn.innerText = "Start KYC for Signatory 2";

        alert(err.message);
    }
}

// same as registered email
document.getElementById("sameAsRegistered").addEventListener("change", function () {

    let emailInput = document.getElementById("personalemail")
    let registeredEmail = document.getElementById("registered_email").value

    if (this.checked) {

        emailInput.value = registeredEmail
        emailInput.setAttribute("readonly", true)

        // optional: error clear
        document.getElementById("personalemail-error")?.classList.add("d-none")
        document.getElementById("email-otp-error")?.classList.add("d-none")

    } else {

        emailInput.removeAttribute("readonly")

        // optional: clear field
        emailInput.value = ""
    }

})

// same as regstered phone
document.getElementById("sameAsRegisteredMobile").addEventListener("change", function () {

    let phoneInput = document.getElementById("number")
    let registeredMobile = document.getElementById("registered_mobile").value

    if (this.checked) {

        phoneInput.value = registeredMobile
        phoneInput.setAttribute("readonly", true)

        // error clear
        document.getElementById("number-error")?.classList.add("d-none")

    } else {

        phoneInput.removeAttribute("readonly")
        phoneInput.value = ""
    }

})


function handleKYCReturn() {

    const params = new URLSearchParams(window.location.search);

    let status = params.get("status");
    let kycId = params.get("kyc_id");

    if (!status) return;

    // console.log("KYC RETURN:", status, kycId);

    if (status === "success") {

        showToast("KYC Completed, fetching data...");

        pollKYCStatus(); // 🔥 direct poll

    }

    if (status === "failed") {

        document.getElementById("kyc-loader").classList.add("d-none");
        document.getElementById("kyc-action-box").style.display = "block";

        showToast("KYC Failed. Try again.");
    }
}

async function continueKYC(isLocked) {

    let appId = document.getElementById("application_id").value;

    // 🔒 already locked
    if (isLocked === true || isLocked === "true") {
        goNext(9);
        return;
    }

    try {

        let res = await fetch("ajax/kyc/lock_kyc_auth1.php", {
            method: "POST",
            headers: {
                "Content-Type": "application/x-www-form-urlencoded"
            },
            body: "application_id=" + encodeURIComponent(appId)
        });

        let data = await res.json();

        if (data.status === "success") {

            let toast = document.getElementById("kycToast");
            let text = document.getElementById("toastText");
            // 🔴 SHOW WARNING
            text.innerText = "Please select business type first";
            toast.classList.remove("d-none", "hide", "success");

            showToast("KYC locked successfully");

            text.innerText = "Best of Luck!";
            toast.classList.add("success");

            /* 🔥 remove not you button text after 2 sec */

    setTimeout(() => {

        let notYouBtn = document.getElementById("notYouBtn");

        if(notYouBtn){

            notYouBtn.innerHTML = '';

        }

    }, 2000);

            // ⏳ WAIT (show success)
            setTimeout(() => {

                // 🔽 HIDE ANIMATION
                toast.classList.add("hide");

                setTimeout(() => {
                    toast.classList.add("d-none");
                    toast.classList.remove("hide", "success");
                }, 300);

            }, 1200); // success visible time


            goNext(9);

        } else {
            alert(data.message || "Lock failed");
        }

    } catch (err) {
        console.error(err);
        alert("Server error");
    }
}

async function continueKYCadn(isLocked2) {

    let appId = document.getElementById("application_id").value;

    // 🔒 already locked
    if (isLocked2 === true || isLocked2 === "true") {
        goNext(45);
        return;
    }

    try {

        let res = await fetch("ajax/kyc/lock_kyc_auth2.php", {
            method: "POST",
            headers: {
                "Content-Type": "application/x-www-form-urlencoded"
            },
            body: "application_id=" + encodeURIComponent(appId)
        });

        let data = await res.json();

        if (data.status === "success") {

            let toast = document.getElementById("kycToast");
            let text = document.getElementById("toastText");
            // 🔴 SHOW WARNING
            text.innerText = "Please select business type first";
            toast.classList.remove("d-none", "hide", "success");

            showToast("KYC locked successfully");

            text.innerText = "Best of Luck!";
            toast.classList.add("success");

            // ⏳ WAIT (show success)
            setTimeout(() => {

                // 🔽 HIDE ANIMATION
                toast.classList.add("hide");

                setTimeout(() => {
                    toast.classList.add("d-none");
                    toast.classList.remove("hide", "success");
                }, 300);

            }, 1200); // success visible time


            goNext(45);

        } else {
            alert(data.message || "Lock failed");
        }

    } catch (err) {
        console.error(err);
        alert("Server error");
    }
}
async function resetKYC() {

    let confirmReset = confirm("Are you sure you want to redo KYC?");
    if (!confirmReset) return;

    let appId = document.getElementById("application_id").value;

    try {

        let res = await fetch("ajax/kyc/reset_kyc_auth1.php", {
            method: "POST",
            headers: {
                "Content-Type": "application/x-www-form-urlencoded"
            },
            body: "application_id=" + encodeURIComponent(appId)
        });

        let data = await res.json();

        if (data.status === "success") {

            showToast("KYC reset successfully");

            location.reload();

        } else {
            alert(data.message || "Reset failed");
        }

    } catch (err) {
        console.error(err);
        alert("Server error");
    }
}

async function resetKYCadn() {

    let confirmReset = confirm("Are you sure you want to redo KYC?");
    if (!confirmReset) return;

    let appId = document.getElementById("application_id").value;

    try {

        let res = await fetch("ajax/kyc/reset_kyc_auth2.php", {
            method: "POST",
            headers: {
                "Content-Type": "application/x-www-form-urlencoded"
            },
            body: "application_id=" + encodeURIComponent(appId)
        });

        let data = await res.json();

        if (data.status === "success") {

            showToast("KYC reset successfully");

            location.reload();

        } else {
            alert(data.message || "Reset failed");
        }

    } catch (err) {
        console.error(err);
        alert("Server error");
    }
}

function checkKYCStatusOnLoad() {

    let appId = document.getElementById("application_id").value;

    fetch("ajax/kyc/check_kyc_status.php", {
        method: "POST",
        headers: {
            "Content-Type": "application/x-www-form-urlencoded"
        },
        body: "application_id=" + appId
    })
        .then(res => res.json())
        .then(data => {

            if (data.status === "started") {

                document.getElementById("kyc-status-title").innerText = "⏳ Fetching KYC Data...";
                document.getElementById("kyc-status-text").innerText = "Please wait...";

                pollKYCStatus();

            }

            if (data.status === "completed") {

                showKYCResult(data);

            }

        });

}

function pollKYCStatus() {

    let appId = document.getElementById("application_id").value;

    let interval = setInterval(() => {

        fetch("ajax/kyc/check_kyc_status.php", {
            method: "POST",
            headers: {
                "Content-Type": "application/x-www-form-urlencoded"
            },
            body: "application_id=" + appId
        })
            .then(res => res.json())
            .then(data => {

                if (data.status === "completed") {

                    clearInterval(interval);

                    showKYCResult(data);

                }

            });

    }, 3000);

}


function showKYCResult(data) {

    document.getElementById("kyc-loader").classList.add("d-none");

    document.getElementById("kyc-result").classList.remove("d-none");

    document.getElementById("kyc-name").innerText = data.name || "-";
    document.getElementById("kyc-aadhaar").innerText = data.aadhaar || "-";

    document.getElementById("kyc-status-title").innerText = "Verification Completed";
    document.getElementById("kyc-status-text").innerText = "Your identity has been successfully verified";

}

// Essentials Function need to run onload/////
document.addEventListener("DOMContentLoaded", function () {

    toggleSignatoryStep();
    // goNext(8);

});

// ////

// kyc toast 
function showToast(message) {
    let toast = document.getElementById("kycToast");
    let text = document.getElementById("toastText");

    text.innerText = message;

    toast.classList.remove("d-none", "success", "hide");
}

function successToast(message) {
    let toast = document.getElementById("kycToast");
    let text = document.getElementById("toastText");
    text.innerText = message;
    toast.classList.add("success");
    setTimeout(() => {
        toast.classList.add("hide");
        setTimeout(() => {
            toast.classList.add("d-none");
        }, 300);
    }, 1500);
}

function isEmailWithoutPlus(email) {
    return /^[^\s@+]+@[^\s@]+\.[^\s@]+$/.test((email || "").trim());
}

function showEmailError(errorEl, email) {
    if (!errorEl) return;

    errorEl.classList.remove("d-none");
    errorEl.innerText = (email || "").includes("+")
        ? "Email address cannot contain +"
        : "Please enter a valid email address";
}


async function saveAndNext(currentStep, nextStep) {

    let stepDiv = document.getElementById("step" + currentStep);
    let input = stepDiv.querySelector("input, select, textarea");

    if (!input) return;

    let field = input.id;
    let value = input.value.trim();
    let application_id = document.getElementById("application_id").value;

    let registeredEmail = document.getElementById("registered_email")?.value;
    let registeredMobile = document.getElementById("registered_mobile")?.value;

    // 🔥 FIX 2: EMPTY FIELD BLOCK (VERY IMPORTANT)
    if (!value) {
        let errorEl = document.getElementById(field + "-error");
        if (errorEl) {
            errorEl.classList.remove("d-none");
            errorEl.innerText = "This field is required";
        }
        return; // ❌ STOP HERE
    }

    // 🔥 STEP BASED OTP CONTROL
    /* =========================
      🔥 EMAIL STEP
   ========================= */
    if (currentStep == 1) {

        if (!isEmailWithoutPlus(value)) {
            let errorEl = document.getElementById("personalemail-error");
            showEmailError(errorEl, value);
            return;
        }

        // 🔥 MATCH → SKIP OTP
        if (value === registeredEmail) {

            saveFlowStep(1);

            document.getElementById("email_verified").value = 1;


        } else {

            let otpSent = await sendEmailOtp(value);
            if (!otpSent) return;

        }
    }

    /* =========================
       🔥 PHONE STEP
    ========================= */
    else if (currentStep == 3) {

        // 🔥 MATCH → SKIP OTP
        if (value === registeredMobile) {

            saveFlowStep(9);

            document.getElementById("phone_verified").value = 1;

        } else {

            let otpSent = await sendPhoneOtp(value);
            if (!otpSent) return;

        }
    }

    /* =========================
       🔥 AADHAAR (same)
    ========================= */
    else if (currentStep == 11) {

        let otpSent = await sendAadhaarOtp(value)

        if (!otpSent) return  // ❌ STOP HERE

    }
    else if (currentStep == 41) {

        let phone = document.getElementById("numberadn").value.trim();
        let errorEl = document.getElementById("numberadn-error");

        // reset error
        errorEl.classList.add("d-none");

        // ✅ if empty → allowed
        if (phone === "") {
            // skip validation
        }
        // ❌ if filled but not valid
        else if (!/^[6-9][0-9]{9}$/.test(phone)) {
            errorEl.classList.remove("d-none");
            errorEl.innerText = "Enter valid 10-digit mobile number";
            return; // STOP आगे नहीं जाएगा
        }

        // ✅ valid hai to next step
    }

    else if (currentStep == 43) {

        let email = document.getElementById("personalemailadn").value.trim();
        let errorEl = document.getElementById("personalemailadn-error");

        // reset error
        errorEl.classList.add("d-none");

        // ✅ empty allowed
        if (email === "") {
            // skip
        }
        // ❌ invalid email
        else if (!isEmailWithoutPlus(email)) {
            showEmailError(errorEl, email);
            return; // STOP
        }

        // ✅ valid → आगे बढ़ो
    }

    // 🔥 FIX 3: BUTTON DOUBLE CLICK STOP
    let btn = stepDiv.querySelector("button");
    if (btn) btn.disabled = true;

    // 🔥 ONLY IF OTP SUCCESS → SAVE FIELD
    fetch("ajax/update_field.php", {
        method: "POST",
        headers: {
            "Content-Type": "application/x-www-form-urlencoded"
        },
        body:
            "application_id=" + application_id +
            "&field=" + field +
            "&value=" + encodeURIComponent(value)
    })
        .then(res => res.json())
        .then(data => {

            if (data.status === "success") {

                if (field === "applicantname") {
                    updateApplicantName(value)
                }

                goNext(currentStep)   // ✅ NOW SAFE

            } else {
                alert(data.message)
            }

        }).catch(err => {
            console.error(err);
        })
        .finally(() => {

            // 🔥 FIX 5: BUTTON RE-ENABLE
            if (btn) btn.disabled = false;

        });

    updatePreview(field, value)
}

// check gst verification



async function getGSTVerified(application_id) {


    if (gstVerifiedCache !== null) {
        return gstVerifiedCache;
    }

    let res = await fetch("ajax/check_gst_verification.php", {
        method: "POST",
        headers: {
            "Content-Type": "application/x-www-form-urlencoded"
        },
        body: "application_id=" + application_id
    });

    let data = await res.json();

    gstVerifiedCache = data.verified;

    return gstVerifiedCache;
}

// validate links
function validateLink(input, errorId) {

    // console.log("validateLink running...");

    let errorBox = document.getElementById(errorId);

    if (!errorBox) {
        // console.error("❌ errorBox missing:", errorId);
        return;
    }

    let url = input.value.trim();
    // console.log("URL VALUE:", url);

    // 🔥 FORCE SHOW
    // errorBox.style.display = "block";

    // reset
    errorBox.innerText = "";

    if (!url) {
        errorBox.innerText = "URL required";
        errorBox.style.color = "red";
        return;
    }

    errorBox.classList.remove("d-none");

    // ❌ protocol missing
    if (!url.startsWith("http://") && !url.startsWith("https://")) {
        errorBox.innerText = "URL must start with http:// or https://";
        errorBox.style.color = "red";
        return;
    }

    errorBox.classList.add("text-danger");
    errorBox.innerText = "Checking...";
    // errorBox.style.color = "orange";

    fetch("ajax/check_url.php", {
        method: "POST",
        headers: {
            "Content-Type": "application/x-www-form-urlencoded"
        },
        body: "url=" + encodeURIComponent(url)
    })
        .then(res => res.json())
        .then(data => {

            errorBox.classList.remove("d-none");

            if (data.status === "success") {
                errorBox.classList.remove("text-danger");
                errorBox.classList.add("text-success");
                errorBox.innerText = "✔ Valid link";
            } else {
                errorBox.classList.remove("text-success");
                errorBox.classList.add("text-danger");
                errorBox.innerText = "✖ " + (data.message || "Could not verify this URL");
            }

        })
        .catch(() => {
            errorBox.innerText = "Server error";
            errorBox.style.color = "red";
        });
}
// send email otp
// -------------

function sendEmailOtp(email) {
    // console.log("hhhhhhkjkk");

    let errorDiv = document.getElementById("email-otp-error")

    errorDiv.classList.remove("d-none")
    errorDiv.innerText = ""

    // 🔒 EMAIL VALIDATION (STRONG)
    let emailRegex = /^[^\s@+]+@[^\s@]+\.[^\s@]+$/

    if (!email || !emailRegex.test(email)) {

        errorDiv.innerText = email.includes("+")
            ? "Email address cannot contain +"
            : "Enter valid email address"
        errorDiv.classList.remove("d-none")

        return Promise.resolve(false)  // ❌ stop API call
    }

    return fetch("ajax/send_email_otp.php", {
        method: "POST",
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: "email=" + encodeURIComponent(email)
    })
        .then(res => res.json())
        .then(data => {

            if (data.status === "success") {

                return true   // ✅ success
            } else {
                errorDiv.innerText = data.message || "OTP failed"
                errorDiv.classList.remove("d-none")
                return false  // ❌ fail
            }

        })
        .catch(() => {
            errorDiv.innerText = "Server error"
            errorDiv.classList.remove("d-none")
            return false
        })

}
// update appplicant name

function updateApplicantName(name) {

    let el = document.getElementById("sidebarApplicantName")

    if (!name || name.trim() == "") {
        el.innerText = "Onboarding"
    } else {
        el.innerText = name
    }

}


// send aadhaar otp

async function sendAadhaarOtp(aadhaar) {

    let errorDiv = document.getElementById("aadhaarnumber-error")

    errorDiv.classList.add("d-none")

    // ❌ validation
    if (!aadhaar || aadhaar.length !== 12) {
        errorDiv.innerText = "Enter valid Aadhaar number"
        errorDiv.classList.remove("d-none")
        return false
    }

    try {

        let res = await fetch("ajax/send_aadhaar_otp.php", {
            method: "POST",
            headers: {
                "Content-Type": "application/x-www-form-urlencoded"
            },
            body: "aadhaar=" + encodeURIComponent(aadhaar)
        })

        let data = await res.json()

        if (data.status === "success") {

            return true   // ✅ allow next step

        } else {

            errorDiv.innerText = data.message || "Failed to send OTP"
            errorDiv.classList.remove("d-none")

            return false
        }

    } catch (err) {

        console.error(err)

        errorDiv.innerText = "Server error"
        errorDiv.classList.remove("d-none")

        return false
    }
}

function nextStepUI(step, updateProg = true) {
    const nxttab = document.getElementById("step" + step)

    if (step == 10) {
        fetchPanName();
    }

    // if (step == 22) {
    //     fetchGSTInfo();
    // }

    if (step == 42) {
        sendAuth2Otp();
    }

    if (step == 44) {
        sendAuth2EmailOtp();
    }

    if (step == 46) { // pan fetch auth2
        // savePanAdnAndNext();
    }
    if (step == 48) {
        sendAadhaarAdnOtp();
    }

    if (step == 45) {
        if (isKycVerified2) {
            fireworksInBox2(); // 🔥 NOW WILL RUN
        }

    }

    if (step == 9) {
        if (isKycVerified) {
            fireworksInBox(); // 🔥 NOW WILL RUN
        }

    }

    currentStep = step;   // ⭐ ye line important hai

    document.querySelectorAll(".step-section")
        .forEach(el => el.classList.remove("active"))

    document.getElementById("step" + step)
        .classList.add("active")

    updateProgress(step)

    /* STEP 19 BANK DETAILS */

    // if (step == 19) {

    //     return validateBankFields();
    // }
    /* update progress only when needed */


    /* scroll container top */
    let scrollBox = document.getElementById("scrollBox");

    if (scrollBox) {
        scrollBox.scrollTop = 0
    } else {
        window.scrollTo(0, 0)
    }
    if (step == 22) {

        if (!document.getElementById("doi")._flatpickr) {

            flatpickr("#doi", {
                dateFormat: "Y-m-d",
                maxDate: "today",
                allowInput: true,
                onChange: function (selectedDates, dateStr) {

                    let d = new Date(dateStr)

                    let formatted = d.toLocaleDateString("en-GB", {
                        day: "2-digit",
                        month: "short",
                        year: "numeric"
                    })

                    document.getElementById("doiPreview").innerText = formatted
                }
            })

        }

    }

}

/* =========================
   🔥 REAL-TIME BANK VALIDATION
========================= */

function validateBankFields() {

    let name = document.getElementById("accountname").value.trim();
    let acc = document.getElementById("accountnumber").value.trim();
    let ifscInput = document.getElementById("ifsccode");
    let ifsc = ifscInput.value.trim().toUpperCase();
    let bank = document.getElementById("bankname").value.trim();
    let branch = document.getElementById("branchname").value.trim();
    let type = document.getElementById("accounttype").value;

    // 🔥 force uppercase
    ifscInput.value = ifsc;

    let valid = true;

    /* 🔹 ACCOUNT HOLDER NAME */
    if (name === "" || name.length < 3) {
        showError("accountname-error", "Enter valid account holder name");
        valid = false;
    } else {
        hideError("accountname-error");
    }

    /* 🔹 ACCOUNT NUMBER */
    if (!/^[0-9]{9,18}$/.test(acc)) {
        showError("accountnumber-error", "Account number must be 9–18 digits");
        valid = false;
    } else {
        hideError("accountnumber-error");
    }

    /* 🔹 IFSC CODE */
    let ifscRegex = /^[A-Z]{4}0[A-Z0-9]{6}$/;

    if (!ifscRegex.test(ifsc)) {
        showError("ifsccode-error", "Invalid IFSC (e.g. SBIN0001234)");
        valid = false;
    } else {
        hideError("ifsccode-error");
    }

    /* 🔹 BANK NAME */
    if (bank === "" || bank.length < 3) {
        showError("bankname-error", "Enter valid bank name");
        valid = false;
    } else {
        hideError("bankname-error");
    }

    /* 🔹 BRANCH NAME */
    if (branch === "" || branch.length < 2) {
        showError("branchname-error", "Enter valid branch name");
        valid = false;
    } else {
        hideError("branchname-error");
    }

    /* 🔹 ACCOUNT TYPE */
    if (!type || type === "--Select--") {
        showError("accounttype-error", "Select account type");
        valid = false;
    } else {
        hideError("accounttype-error");
    }

    return valid;
}


/* =========================
   🔥 EVENT BINDING (REAL TIME)
========================= */

document.addEventListener("DOMContentLoaded", function () {

    let fields = [
        "accountname",
        "accountnumber",
        "ifsccode",
        "bankname",
        "branchname"
    ];

    fields.forEach(id => {
        let el = document.getElementById(id);
        if (el) {
            el.addEventListener("input", validateBankFields);
        }
    });

    let typeField = document.getElementById("accounttype");
    if (typeField) {
        typeField.addEventListener("change", validateBankFields);
    }

});



function goBack(step) {
    nextStepUI(step)
}

function skipSection() {

    let entity = document.getElementById("entity").value
    let flow = flowMap[entity]

    let active = document.querySelector(".step-section.active")

    if (!active) return

    let current = parseInt(active.id.replace("step", ""))

    let index = flow.indexOf(current)

    let next = null

    for (let i = index + 1; i < flow.length; i++) {

        let s = flow[i]

        /* skip signatory2 */

        if ([40, 41, 43, 45, 46, 47, 48, 49, 50, 52].includes(s)) {
            continue
        }

        next = s
        break

    }

    if (next) {

        nextStepUI(next)
        updateSidebar(next)

    }

}


// auto move otp JS

const otpInputs = document.querySelectorAll(".otp-input");

otpInputs.forEach((input, index) => {

    // 🔤 INPUT (single typing)
    input.addEventListener("input", function () {

        this.value = this.value.replace(/[^0-9]/g, '');

        if (this.value.length === 1 && otpInputs[index + 1]) {
            otpInputs[index + 1].focus();
        }

    });

    // ⌫ BACKSPACE
    input.addEventListener("keydown", function (e) {

        if (e.key === "Backspace" && this.value === "" && otpInputs[index - 1]) {
            otpInputs[index - 1].focus();
        }

    });

    // 📋 PASTE SUPPORT (MAIN MAGIC 🔥)
    input.addEventListener("paste", function (e) {

        e.preventDefault();

        let pasteData = (e.clipboardData || window.clipboardData).getData("text");
        pasteData = pasteData.replace(/[^0-9]/g, '');

        if (!pasteData) return;

        // fill all inputs
        otpInputs.forEach((input, i) => {
            input.value = pasteData[i] || "";
        });

        // focus last filled input
        let lastIndex = pasteData.length - 1;
        if (otpInputs[lastIndex]) {
            otpInputs[lastIndex].focus();
        }

        // 🔥 OPTIONAL: auto verify
        if (pasteData.length === 6) {
            verifyOTP()
        }
    });

});

// collect otp value
function getOTP() {
    let otp = "";
    document.querySelectorAll(".otp-input").forEach(input => {
        otp += input.value
    })
    return otp
}


// resend otp
let otpTimerphone = null

function startPhoneTimer() {

    let btn = document.querySelector(".otp-phoneresend")
    let time = 60

    btn.innerText = "Resend in " + time + "s"
    btn.classList.add("disabled")

    otpTimerphone = setInterval(() => {

        time--
        btn.innerText = "Resend in " + time + "s"

        if (time <= 0) {
            clearInterval(otpTimerphone)
            btn.innerText = "Resend OTP"
            btn.classList.remove("disabled")
        }

    }, 1000)
}

// verify otp
function verifyOTP() {

    let otp = getOTP()
    let application_id = document.getElementById("application_id").value

    let errorDiv = document.getElementById("otp-error")

    // reset
    errorDiv.classList.add("d-none")

    // ❌ EMPTY CHECK
    if (otp.length !== 6) {
        errorDiv.innerText = "Please enter valid 6 digit OTP"
        errorDiv.classList.remove("d-none")
        return
    }

    fetch("ajax/verify_otp.php", {
        method: "POST",
        headers: {
            "Content-Type": "application/x-www-form-urlencoded"
        },
        body:
            "application_id=" + application_id +
            "&otp=" + encodeURIComponent(otp)
    })
        .then(res => res.json())
        .then(data => {

            if (data.status === "success") {

                document.getElementById("email_verified").value = 1;
                errorDiv.classList.add("d-none")
                goNext(2)

            } else {

                errorDiv.innerText = data.message || "Invalid OTP"
                errorDiv.classList.remove("d-none")

            }

        })
        .catch(err => {

            console.error(err)

            errorDiv.innerText = "Server error. Please try again."
            errorDiv.classList.remove("d-none")

        })

}

// update review field

function updatePreview(field, value) {
    let el = document.getElementById("preview_" + field)
    if (el) {
        el.innerText = value
    }
}


// business type
function selectEntity(btn, value, step) {

    document.querySelectorAll(".biz-card").forEach(el => {
        el.classList.remove("active")
    })

    btn.classList.add("active")

    document.getElementById("entity").value = value
    loadEntityDocuments()



    let oldEntity = localStorage.getItem("entity")

    /* entity changed */
    if (oldEntity && oldEntity !== value) {

        localStorage.removeItem("currentStep")

    }

    localStorage.setItem("entity", value)

    /* button active */
    document.querySelectorAll(".biz-btn")
        .forEach(el => el.classList.remove("active"))

    btn.classList.add("active")

    let application_id = document.getElementById("application_id").value
    // 🔥 LOADING START
    let originalText = btn.innerHTML;
    btn.innerHTML = "Saving...";
    btn.disabled = true;
    btn.style.opacity = "0.7";
    btn.style.cursor = "not-allowed";

    fetch("ajax/update_field.php", {
        method: "POST",
        headers: { "Content-Type": "application/x-www-form-urlencoded" },
        body:
            "application_id=" + application_id +
            "&field=entity" +
            "&value=" + encodeURIComponent(value)
    })
        .then(res => res.json())
        .then(data => {

            if (data.status === "success") {

                btn.innerHTML = "Reloading...";


                setTimeout(() => {
                    btn.innerHTML = "Reloading...";
                    toggleSignatoryStep();
                    saveFlowStep(step);
                    window.location.reload();
                    // goNext(step);


                }, 1200); // 1.2 sec delay

                // goNext(step)

            } else {
                alert(data.message)
            }

        }).catch(() => {
            alert("Something went wrong");
        })
        .finally(() => {

            // 🔥 LOADING END (restore button)
            btn.innerHTML = originalText;
            btn.disabled = false;
            btn.style.opacity = "1";
            btn.style.cursor = "pointer";

        });

}

// reload entity on window load
document.addEventListener("DOMContentLoaded", function () {
    localStorage.removeItem("entity");
    let savedEntity = localStorage.getItem("entity")
    // console.log(savedEntity);
    if (savedEntity) {
        let entityInput = document.getElementById("entity")
        if (entityInput) {
            entityInput.value = savedEntity
        }
    }
})

document.addEventListener("DOMContentLoaded", function () {
    let saved = document.getElementById("entity")?.value;
    if (!saved) return;
    document.querySelectorAll(".biz-btn").forEach(btn => {
        if (btn.dataset.value === saved) {
            btn.classList.add("active");
        }
    });
});


// personal pan
function savePanAndNext() {

    let panEl = document.getElementById("pannumber");
    let errorBox = document.getElementById("error-pannumber");
    let btn = document.querySelector("#step9 button");

    let pan = panEl.value.trim().toUpperCase();
    let application_id = document.getElementById("application_id").value;

    // reset error
    errorBox.classList.add("d-none");
    errorBox.innerText = "";

    // 🔒 PAN format validation
    let panRegex = /^[A-Z]{5}[0-9]{4}[A-Z]{1}$/;

    if (!panRegex.test(pan)) {
        errorBox.innerText = "Invalid PAN format (ABCDE1234F)";
        errorBox.classList.remove("d-none");
        return;
    }

    // 🔥 PERSONAL PAN CHECK (4th letter must be P)
    if (pan[3] !== "P") {
        errorBox.innerText = "Only Personal PAN is allowed (4th letter must be P)";
        errorBox.classList.remove("d-none");
        return;
    }

    // 🔥 BUTTON LOADING START
    btn.disabled = true;
    btn.innerHTML = `
        <span class="spinner-border spinner-border-sm me-2"></span>
        Fetching PAN info...
    `;

    fetch("ajax/send_pan.php", {
        method: "POST",
        headers: {
            "Content-Type": "application/x-www-form-urlencoded"
        },
        body:
            "application_id=" + application_id +
            "&pan=" + encodeURIComponent(pan)
    })
        .then(res => res.json())
        .then(res => {

            if (res.status === "success") {

                // ✅ update preview
                document.getElementById("preview_pan_name").innerText = res.name;
                document.getElementById("preview_pan_number").innerText = pan;

                btn.disabled = false;

                // success state
                btn.innerHTML = "✔ Verified";
                btn.innerHTML = `
        <span class=""></span>
        Continue
    `;

                setTimeout(() => {
                    goNext(9);
                }, 600);

            } else {

                errorBox.innerText = res.message || "PAN verification failed";
                errorBox.classList.remove("d-none");

                btn.disabled = false;
                btn.innerHTML = "Continue";
            }

        })
        .catch(() => {

            errorBox.innerText = "Server error. Try again.";
            errorBox.classList.remove("d-none");

            btn.disabled = false;
            btn.innerHTML = "Continue";
        });
}

function openNextStepFromEntity() {
    let entity = document.getElementById("entity").value;
    if (entity === "Proprietorship") {
        goNext(9);
        loadPanPreview();   // ← yaha call
        window.scrollTo(0, 0);
    }
    else if (entity === "Partnership" || entity === "LLP") {
        goNext(9);
        window.scrollTo(0, 0);
    }
    else {
        goNext(9);
        window.scrollTo(0, 0);
    }

}
function loadPanPreview() {

    let pan = document.getElementById("pannumber").value;
    document.getElementById("preview_pan_number").innerText = pan;

}

function fetchPanName() {
    let pan = document.getElementById("pannumber").value;
    fetch("ajax/fetch_pan.php", {
        method: "POST",
        headers: {
            "Content-Type": "application/x-www-form-urlencoded"
        },
        body: "pan=" + pan
    })
        .then(res => res.json())
        .then(data => {
            if (data.status === "success") {
                document.getElementById("preview_pan_name").innerText = data.name;
            }
        });
}

function confirmPANName() {
    let name = document.getElementById("preview_pan_name").innerText;
    let application_id =
        document.getElementById("application_id").value;
    fetch("ajax/update_field.php", {
        method: "POST",
        headers: {
            "Content-Type": "application/x-www-form-urlencoded"
        },
        body:
            "application_id=" + application_id +
            "&field=fullname" +
            "&value=" + encodeURIComponent(name)
    })
        .then(res => res.json())
        .then(data => {
            if (data.status === "success") {
                goNext(10);
            }
        });
}

// verify aadhaar
async function verifyAadhaarOTP() {

    let otp = "";
    document.querySelectorAll(".otp-inputaadhaar").forEach(i => {
        otp += i.value.trim();
    });

    let errorDiv = document.getElementById("aadhaar-otp-error")

    // reset
    errorDiv.classList.add("d-none")

    // ❌ validation
    if (otp.length !== 6) {
        errorDiv.innerText = "Please enter valid 6 digit OTP"
        errorDiv.classList.remove("d-none")
        return
    }

    try {

        let res = await fetch("ajax/verify_aadhaar_otp.php", {
            method: "POST",
            headers: {
                "Content-Type": "application/x-www-form-urlencoded"
            },
            body: "otp=" + encodeURIComponent(otp)
        })

        let data = await res.json()

        if (data.status === "success") {

            errorDiv.classList.add("d-none")

            clearOTP(".otp-inputaadhaar")

            goNext(12)

        } else {

            errorDiv.innerText = data.message || "Invalid OTP"
            errorDiv.classList.remove("d-none")

        }

    } catch (err) {

        console.error(err)

        errorDiv.innerText = "Server error. Please try again."
        errorDiv.classList.remove("d-none")

    }
}

// aut move aadhaar otp

const aadhaarOtpInputs = document.querySelectorAll(".otp-inputaadhaar");

aadhaarOtpInputs.forEach((input, index) => {

    // 🔤 INPUT (only number + auto move)
    input.addEventListener("input", function () {

        this.value = this.value.replace(/[^0-9]/g, '');

        if (this.value.length === 1 && aadhaarOtpInputs[index + 1]) {
            aadhaarOtpInputs[index + 1].focus();
        }

    });

    // ⌫ BACKSPACE MOVE
    input.addEventListener("keydown", function (e) {

        if (e.key === "Backspace" && this.value === "" && aadhaarOtpInputs[index - 1]) {
            aadhaarOtpInputs[index - 1].focus();
        }

    });

    // 📋 PASTE SUPPORT (🔥 important)
    input.addEventListener("paste", function (e) {

        e.preventDefault();

        let pasteData = (e.clipboardData || window.clipboardData).getData("text");

        // only numbers
        pasteData = pasteData.replace(/[^0-9]/g, '');

        if (!pasteData) return;

        // fill all boxes
        aadhaarOtpInputs.forEach((box, i) => {
            box.value = pasteData[i] || "";
        });

        // focus last filled input
        let lastIndex = pasteData.length - 1;
        if (aadhaarOtpInputs[lastIndex]) {
            aadhaarOtpInputs[lastIndex].focus();
        }

        // 🔥 OPTIONAL: auto verify
        if (pasteData.length === 6) {
            verifyAadhaarOTP()
        }

    });

});

// sub-category
const subCategoryMap = {

    ecommerce: [
        "Online Retail",
        "Dropshipping",
        "D2C Brand",
        "Digital Products",
        "Subscription Commerce"
    ],

    education: [
        "Online Courses",
        "Coaching Classes",
        "EdTech Platform",
        "Skill Training",
        "School Fees"
    ],

    financial: [
        "Insurance Services",
        "Loan Services",
        "Investment Advisory",
        "Tax Consultancy"
    ],

    gaming: [
        "Online Gaming",
        "Fantasy Sports",
        "E-sports",
        "In-game Purchases"
    ],

    healthcare: [
        "Clinics",
        "Pharmacy",
        "Diagnostics",
        "Telemedicine"
    ],

    hospitality: [
        "Hotel Booking",
        "Restaurants",
        "Food Delivery",
        "Cloud Kitchen"
    ],

    it_services: [
        "Web Development",
        "Mobile App Development",
        "IT Consulting",
        "Software Development"
    ],

    logistics: [
        "Courier Services",
        "Freight Services",
        "Supply Chain"
    ],

    marketplace: [
        "Multi Vendor Marketplace",
        "B2B Marketplace",
        "C2C Marketplace"
    ],

    media: [
        "Digital Media",
        "Streaming",
        "Advertising"
    ],

    professional: [
        "Legal Services",
        "Consulting",
        "Accounting"
    ],

    retail: [
        "Offline Retail",
        "Omnichannel Retail"
    ],

    saas: [
        "SaaS Subscription",
        "Cloud Software",
        "Productivity Tools"
    ],

    travel: [
        "Travel Booking",
        "Tour Operators",
        "Ticket Booking"
    ]

};


document.addEventListener("DOMContentLoaded", function () {
    let cat = document.getElementById("businesscategory").value;
    if (cat) loadSubCategories();


});


function loadSubCategories() {

    if (typeof businessMap === 'undefined') {
        console.warn("businessMap not ready yet");
        return;
    }

    let category = document.getElementById("businesscategory").value
    let sub = document.getElementById("businesssubcategory")
    let savedInput = document.getElementById("saved_subcategory")
    let saved = savedInput?.value

    sub.innerHTML = '<option value="">Select Sub Category</option>'

    if (!businessMap[category]) return

    let exists = false

    businessMap[category].forEach(item => {

        let opt = document.createElement("option")

        opt.value = item
        opt.textContent = item

        if (saved && saved === item) {
            opt.selected = true
            exists = true
        }

        sub.appendChild(opt)

    })

    // 🔥 CORE FIX: category change detect karo
    let lastCategory = sub.getAttribute("data-last-category")

    if (lastCategory && lastCategory !== category) {
        // ❌ category change → saved hata do
        if (savedInput) savedInput.value = ""
        saved = null
    }

    // 🔥 only show saved if SAME category
    if (saved && !exists) {

        let opt = document.createElement("option")
        opt.value = saved
        opt.textContent = saved + " (Saved)"
        opt.selected = true

        sub.appendChild(opt)
    }

    // 🔥 update last category
    sub.setAttribute("data-last-category", category)

    document.getElementById("subcategory-wrapper").style.display = "block"
}

// resend otp

function validateAndSaveCategory() {

    let cat = document.getElementById("businesscategory").value.trim();
    let sub = document.getElementById("businesssubcategory").value.trim();

    let catErr = document.getElementById("businesscategory-error");
    let subErr = document.getElementById("businesssubcategory-error");

    let valid = true;

    // category check
    if (!cat) {
        catErr.innerText = "Please select Business Category";
        catErr.classList.remove("d-none");
        valid = false;
    } else {
        catErr.classList.add("d-none");
    }

    // subcategory check
    if (!sub) {
        subErr.innerText = "Please select Business Sub Category";
        subErr.classList.remove("d-none");
        valid = false;
    } else {
        subErr.classList.add("d-none");
    }

    if (!valid) return;

    // 🔥 BUTTON LOADING
    let btn = event.target;
    let originalText = btn.innerHTML;



    // ✅ continue
    saveCategoryAndPlatform();
    btn.disabled = true;

    btn.innerHTML = `
    <span class="spinner-border spinner-border-sm me-2"></span>
    Saving...
`;

    setTimeout(() => {
        btn.disabled = false;
        btn.innerHTML = `Continue`;
    }, 3000);
}


function resendEmailOtp() {

    let btn = document.querySelector(".otp-resend")

    // prevent spam click
    if (btn.classList.contains("disabled")) return

    let email = document.getElementById("personalemail").value.trim()
    let errorDiv = document.getElementById("email-otp-error")

    if (!isEmailWithoutPlus(email)) {
        if (errorDiv) {
            errorDiv.classList.remove("d-none")
            errorDiv.innerText = email.includes("+")
                ? "Email address cannot contain +"
                : "Enter valid email address"
        }
        return
    }

    fetch("ajax/send_email_otp.php", {
        method: "POST",
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: "email=" + encodeURIComponent(email)
    })
        .then(res => res.json())
        .then(data => {

            if (data.status === "success") {

                startTimer()   // 🔥 IMPORTANT

            } else {
                alert(data.message || "Failed to resend OTP")
            }

        })
        .catch((err) => {
            console.error("ERROR:", err)

            alert("Server error: " + err)
        })
}


// start timer for resend email otp
let otpTimer = null

function startTimer() {

    let btn = document.querySelector(".otp-resend")
    let time = 60

    if (otpTimer) clearInterval(otpTimer)

    btn.classList.add("disabled")

    otpTimer = setInterval(() => {

        btn.innerText = "Resend in " + time + "s"
        time--

        if (time < 0) {

            clearInterval(otpTimer)

            btn.innerText = "Resend OTP"
            btn.classList.remove("disabled")

        }

    }, 1000)
}

// phone otp verify
async function verifyphoneOTP() {

    let otp = "";
    document.querySelectorAll(".otp-phoneinput").forEach(i => {
        otp += i.value.trim();
    });

    let errorDiv = document.getElementById("phone-verify-error")
    let btn = document.querySelector(".verify-phone-btn")

    errorDiv.classList.add("d-none")

    if (otp.length !== 6) {
        errorDiv.innerText = "Please enter valid 6 digit OTP"
        errorDiv.classList.remove("d-none")
        return
    }

    try {

        let res = await fetch("ajax/verify_phone_otp.php", {
            method: "POST",
            headers: {
                "Content-Type": "application/x-www-form-urlencoded"
            },
            body: "otp=" + encodeURIComponent(otp)
        })

        let data = await res.json()

        if (data.status === "success") {

            document.getElementById("phone_verified").value = 1;
            clearOTP(".otp-phoneinput")
            goNext(4)

        } else {

            errorDiv.innerText = data.message || "Invalid OTP"
            errorDiv.classList.remove("d-none")

        }

    } catch (err) {

        errorDiv.innerText = "Server error"
        errorDiv.classList.remove("d-none")

    }
}

// 


// auto move
const phoneOtpInputs = document.querySelectorAll(".otp-phoneinput");

phoneOtpInputs.forEach((input, index) => {

    // 🔤 INPUT (only numbers + auto move)
    input.addEventListener("input", function () {

        this.value = this.value.replace(/[^0-9]/g, '');

        if (this.value.length === 1 && phoneOtpInputs[index + 1]) {
            phoneOtpInputs[index + 1].focus();
        }

    });

    // ⌫ BACKSPACE MOVE
    input.addEventListener("keydown", function (e) {

        if (e.key === "Backspace" && this.value === "" && phoneOtpInputs[index - 1]) {
            phoneOtpInputs[index - 1].focus();
        }

    });

    // 📋 PASTE SUPPORT (🔥 main feature)
    input.addEventListener("paste", function (e) {

        e.preventDefault();

        let pasteData = (e.clipboardData || window.clipboardData).getData("text");

        // only numbers
        pasteData = pasteData.replace(/[^0-9]/g, '');

        if (!pasteData) return;

        // fill all boxes
        phoneOtpInputs.forEach((box, i) => {
            box.value = pasteData[i] || "";
        });

        // focus last filled
        let lastIndex = pasteData.length - 1;
        if (phoneOtpInputs[lastIndex]) {
            phoneOtpInputs[lastIndex].focus();
        }
        // OPTIONAL: auto verify
        if (pasteData.length === 6) {
            verifyphoneOTP()
        }

    });

});

// resend phone otp

async function resendPhoneOtp() {

    let btn = document.querySelector(".otp-phoneresend")
    let errorDiv = document.getElementById("phone-otp-error")
    let phone = document.getElementById("number").value.trim()

    // reset error
    errorDiv.classList.add("d-none")

    // prevent spam click
    if (btn.classList.contains("disabled")) return

    // validation
    const phoneRegex = /^[6-9]\d{9}$/

    if (!phoneRegex.test(phone)) {
        errorDiv.innerText = "Enter valid mobile number"
        errorDiv.classList.remove("d-none")
        return
    }

    try {

        let res = await fetch("ajax/send_phone_otp.php", {
            method: "POST",
            headers: {
                "Content-Type": "application/x-www-form-urlencoded"
            },
            body: "phone=" + encodeURIComponent(phone)
        })

        let data = await res.json()

        if (data.status === "success") {

            startPhoneTimer()   // 🔥 timer start

        } else {

            errorDiv.innerText = data.message || "Failed to resend OTP"
            errorDiv.classList.remove("d-none")

        }

    } catch (err) {

        console.error(err)

        errorDiv.innerText = "Server error. Please try again."
        errorDiv.classList.remove("d-none")

    }

}

// phone otp time
let phoneTimerInterval = null

function startPhoneTimer() {

    let btn = document.querySelector(".otp-phoneresend")
    let timer = document.getElementById("phoneOtpTimer")

    let time = 60

    // clear old timer
    if (phoneTimerInterval) clearInterval(phoneTimerInterval)

    btn.classList.add("disabled")
    btn.style.pointerEvents = "none"

    timer.innerText = "Resend in " + time + "s"

    phoneTimerInterval = setInterval(() => {

        time--

        timer.innerText = "Resend in " + time + "s"

        if (time <= 0) {

            clearInterval(phoneTimerInterval)

            timer.innerText = ""

            btn.classList.remove("disabled")
            btn.style.pointerEvents = "auto"

        }

    }, 1000)

}

// send phone otp -
async function sendPhoneOtp(phone) {

    let errorDiv = document.getElementById("number-error")

    errorDiv.classList.add("d-none")

    const phoneRegex = /^[6-9]\d{9}$/

    if (phone === "") {
        errorDiv.innerText = "Please enter mobile number"
        errorDiv.classList.remove("d-none")
        return false
    }

    if (!phoneRegex.test(phone)) {
        errorDiv.innerText = "Invalid mobile number"
        errorDiv.classList.remove("d-none")
        return false
    }

    try {

        let res = await fetch("ajax/send_phone_otp.php", {
            method: "POST",
            headers: {
                "Content-Type": "application/x-www-form-urlencoded"
            },
            body: "phone=" + encodeURIComponent(phone)
        })

        let text = await res.text()
        // console.log("PHONE RAW:", text)

        let data = JSON.parse(text)

        if (data.status === "success") {

            startPhoneTimer()

            return true   // ✅ IMPORTANT

        } else {

            errorDiv.innerText = data.message || "Failed to send OTP"
            errorDiv.classList.remove("d-none")

            return false
        }

    } catch (err) {

        console.error(err)

        errorDiv.innerText = "Server error"
        errorDiv.classList.remove("d-none")

        return false
    }
}

// save website links
function savePlatformLinks() {
    let application_id = document.getElementById("application_id").value;
    let website = document.getElementById("url").value;
    let android = document.getElementById("appurl1").value;
    let ios = document.getElementById("appurl2").value;
    let other = document.getElementById("otherurl").value;
    fetch("ajax/update_platform_links.php", {
        method: "POST",
        headers: {
            "Content-Type": "application/x-www-form-urlencoded"
        },
        body:
            "application_id=" + application_id +
            "&url=" + encodeURIComponent(website) +
            "&appurl1=" + encodeURIComponent(android) +
            "&appurl2=" + encodeURIComponent(ios) +
            "&otherurl=" + encodeURIComponent(other)
    })
        .then(res => res.json())
        .then(data => {
            if (data.status === "success") {
                updatePreview("url", website);
                updatePreview("appurl1", android);
                updatePreview("appurl2", ios);
                updatePreview("otherurl", other);
                goNext(5);
            } else {
                alert(data.message);
            }
        });
}



function renderCategories() {
    let box = document.getElementById("category-list");
    box.innerHTML = "";
    Object.keys(businessMap).forEach(cat => {
        let el = document.createElement("div");
        el.className = "chip";
        el.innerText = cat;
        el.onclick = () => selectCategory(el, cat);
        box.appendChild(el);
    });
}

function selectCategory(el, cat) {
    document.querySelectorAll("#category-list .chip").forEach(c => c.classList.remove("active"));
    el.classList.add("active");
    document.getElementById("businesscategory").value = cat;
    let subBox = document.getElementById("subcategory-box");
    let list = document.getElementById("subcategory-list");
    list.innerHTML = "";
    businessMap[cat].forEach(sub => {
        let chip = document.createElement("div");
        chip.className = "chip";
        chip.innerText = sub;
        chip.onclick = () => selectSubCategory(chip, sub);
        list.appendChild(chip);
    });
    subBox.style.display = "block";
}

function selectSubCategory(el, sub) {
    document.querySelectorAll("#subcategory-list .chip").forEach(c => c.classList.remove("active"));
    el.classList.add("active");
    document.getElementById("businesssubcategory").value = sub;
}

function saveBusinessCategory() {
    let cat = document.getElementById("businesscategory").value;
    let sub = document.getElementById("businesssubcategory").value;
    let id = document.getElementById("application_id").value;

    fetch("ajax/update_field.php", {
        method: "POST", headers: { "Content-Type": "application/x-www-form-urlencoded" },
        body: "application_id=" + id + "&field=businesscategory&value=" + encodeURIComponent(cat)
    })
        .then(() => fetch("ajax/update_field.php", {
            method: "POST", headers: { "Content-Type": "application/x-www-form-urlencoded" },
            body: "application_id=" + id + "&field=businesssubcategory&value=" + encodeURIComponent(sub)
        }))
        .then(() => goNext(13));
}


// docs uploada

function uploadDoc(input, field) {
    let file = input.files[0];
    if (!file) return;
    let id = document.getElementById("application_id").value;
    let fd = new FormData();
    fd.append("application_id", id);
    fd.append(field, file);
    fetch("ajax/upload_document.php", {
        method: "POST",
        body: fd
    })
        .then(r => r.json())
        .then(res => {
            if (res.status === "success") {
                document.getElementById(field + "_msg").innerHTML =
                    '<span class="text-success">Uploaded</span>';
            }
            else {
                alert(res.message);
            }

        });
}

async function previewAndUpload(input, previewId, field) {

    let file = input.files[0];
    if (!file) return;

    let preview = document.getElementById(previewId);

    // 🔥 show loading instead of local preview
    preview.innerHTML = `<div class="upload-card">
    <div class="upload-left">
        <div class="upload-spinner"></div>
        <div class="upload-info">
            <div class="upload-title">${file.name.split('.').slice(0, -1).join('.').substring(0, 3)}...${file.name.split('.').pop()}</div>
            <div class="upload-status">Uploading...</div>
        </div>
    </div>
    <div class="upload-right">
        <span class="upload-percent">0%</span>
    </div>
</div>`;

    let percentEl = preview.querySelector(".upload-percent");

    let progress = 0;

    let interval = setInterval(() => {
        progress += Math.random() * 15;

        if (progress >= 90) {
            progress = 90;
            clearInterval(interval);
        }

        percentEl.innerText = Math.floor(progress) + "%";
    }, 200);

    let id = document.getElementById("application_id").value;

    let fd = new FormData();
    fd.append("application_id", id);
    fd.append(field, file);

    try {

        let res = await fetch("ajax/upload_document.php", {
            method: "POST",
            body: fd
        });

        let data = await res.json();

        if (data.status === "success") {

            let fileUrl = data.files[field];

            if (fileUrl) {

                // 🔥 IMPORTANT: decrypt if encrypted
                if (!fileUrl.startsWith("http")) {
                    fileUrl = await getDecryptedUrl(fileUrl);
                }

                // ✅ final preview (server file)
                updatePreviewFile(previewId, fileUrl);
                updatePreviewFile(previewId + "_file", fileUrl);

                // 🔥 refresh preview panel
                setTimeout(() => {
                    loadKycPreview();
                }, 300);
            }

        } else {

            preview.innerHTML = `<div style="color:red">${data.message}</div>`;
        }

    } catch (err) {

        console.error(err);
        preview.innerHTML = `<div style="color:red">Upload failed</div>`;
    }
}

function getDecryptedUrl(encValue) {

    return fetch("ajax/decrypt_file.php", {
        method: "POST",
        headers: {
            "Content-Type": "application/x-www-form-urlencoded"
        },
        body: "value=" + encodeURIComponent(encValue)
    })
        .then(res => res.json())
        .then(data => {

            if (data.status === "success") {
                return data.url;
            } else {
                return null;
            }

        })
        .catch(() => null);
}
// update preview file
function updatePreviewFile(id, url) {

    let el = document.getElementById(id);

    if (!el) {
        console.error("Element not found:", id);
        return;
    }

    if (!url) {
        el.innerHTML = `<span style="color:#999">No file</span>`;
        return;
    }

    let ext = url.split('.').pop().toLowerCase();

    // 🔥 cache break
    let noCacheUrl = url + "?t=" + new Date().getTime();

    /* IMAGE */
    if (['jpg', 'jpeg', 'png', 'webp'].includes(ext)) {

        el.innerHTML = `
            <img src="${noCacheUrl}" 
                 style="height:70px;border-radius:6px;object-fit:cover">
            <div style="font-size:11px;margin-top:4px;">
                ${url.split('/').pop()}
            </div>
        `;

    }

    /* PDF */
    else if (ext === "pdf") {

        el.innerHTML = `
            <div>📄</div>
            <a href="${noCacheUrl}" target="_blank">
                ${url.split('/').pop()}
            </a>
        `;
    }

    /* OTHER */
    else {

        el.innerHTML = `
            <a href="${noCacheUrl}" target="_blank">
                View Document
            </a>
        `;
    }
}

// fetch IFSC Code — with loading status pill
function _ifscStatusSingle(state, text) {
    const errEl = document.getElementById("ifscerror");
    const okEl  = document.getElementById("ifscsuccess");
    if (!okEl || !errEl) return;
    if (state === "loading") {
        errEl.innerText = "";
        okEl.innerHTML  = '<i class="bx bx-loader-alt bx-spin" style="vertical-align:-2px;margin-right:4px"></i>'
                        + '<span style="color:#1d4ed8;font-weight:600">' + (text || "Fetching bank details…") + '</span>';
    } else if (state === "ok") {
        errEl.innerText = "";
        okEl.innerHTML  = '<i class="bx bx-check-circle" style="vertical-align:-2px;margin-right:4px;color:#16a34a"></i>'
                        + '<span style="color:#15803d;font-weight:600">' + (text || "Bank detected") + '</span>';
    } else if (state === "err") {
        okEl.innerHTML  = "";
        errEl.innerText = text || "Invalid IFSC";
    } else {
        okEl.innerHTML  = "";
        errEl.innerText = "";
    }
}

let _ifscPendingSingle = "";

function fetchIFSC(input) {
    let ifsc = input.value.trim().toUpperCase();
    document.getElementById("ifsccode").value = ifsc;
    if (ifsc.length !== 11) {
        _ifscStatusSingle("err", "Invalid IFSC format");
        return;
    }
    if (_ifscPendingSingle === ifsc) return;
    _ifscPendingSingle = ifsc;

    _ifscStatusSingle("loading", "Fetching bank details…");

    const ifscEndpoint = window.location.pathname.includes("/merchants/")
        ? "../ifsc-validate/ajax_validate.php"
        : "ifsc-validate/ajax_validate.php";

    fetch(ifscEndpoint + "?ifsc=" + encodeURIComponent(ifsc))
        .then(res => {
            if (!res.ok) {
                throw new Error("Invalid IFSC");
            }
            return res.json();
        })
        .then(data => {
            let bank = document.getElementById("bankname");
            let branch = document.getElementById("branchname");
            bank.value   = (data.BANK   || "").toString().toUpperCase();
            branch.value = (data.BRANCH || data.BRANCH_CODE || "").toString().toUpperCase();
            _ifscStatusSingle("ok", "Bank detected · " + (bank.value || "—"));
            setTimeout(() => { _ifscStatusSingle("clear"); }, 4000);
            /* auto save */
            saveField(document.getElementById("ifsccode"));
            saveField(bank);
            saveField(branch);
        })
        .catch(err => {
            _ifscStatusSingle("err", "Could not fetch bank details — check the IFSC code");
        })
        .finally(() => { _ifscPendingSingle = ""; });
}

// save data in DB for bank account

function saveField(input) {

    let field = input.id;
    let value = input.value;
    let application_id = document.getElementById("application_id").value;

    fetch("ajax/update_field.php", {
        method: "POST",
        headers: { "Content-Type": "application/x-www-form-urlencoded" },
        body:
            "application_id=" + application_id +
            "&field=" + field +
            "&value=" + encodeURIComponent(value)
    })
        .then(res => res.json())
        .then(data => {
            if (data.status !== "success") {
                console.error(data.message);
            }
        });
    updatePreview(field, value);
}

// gst details
function saveGSTIN() {

    let gst = document.getElementById("gstin").value.trim();
    if (gst.length !== 15) {
        document.getElementById("gstin-error").classList.remove("d-none");
        return;
    }
    document.getElementById("gstin-error").classList.add("d-none");
    /* save using existing system */
    let application_id = document.getElementById("application_id").value;
    fetch("ajax/update_field.php", {
        method: "POST",
        headers: { "Content-Type": "application/x-www-form-urlencoded" },
        body:
            "application_id=" + application_id +
            "&field=gstin" +
            "&value=" + encodeURIComponent(gst)
    });

}

// fetch company name by gstin number

function fetchGSTInfo() {

    let gst = document.getElementById("gstin").value;
    fetch("ajax/fetch_gstin.php", {
        method: "POST",
        headers: { "Content-Type": "application/x-www-form-urlencoded" },
        body: "gstin=" + gst
    })
        .then(res => res.json())
        .then(data => {
            if (data.status === "success") {
                document.getElementById("businessname").value = data.name;
                document.getElementById("gststatus").value = data.status;
            }
        });
}

// date DOI

function formatDOI() {

    let date = document.getElementById("doi").value;
    if (!date) return;
    let d = new Date(date);
    let options = { day: '2-digit', month: 'short', year: 'numeric' };
    let formatted = d.toLocaleDateString('en-GB', options);
    document.getElementById("doiPreview").innerText = formatted;
}

// save annexure
function saveAnnexure(step, nextStep) {

    let application_id = document.getElementById("application_id").value;

    let stepDiv = document.getElementById("step" + step);

    if (!stepDiv) {
        // console.log("Step not found:", step);
        return;
    }

    let inputs = stepDiv.querySelectorAll("input[name],select[name]");

    let body = "application_id=" + encodeURIComponent(application_id);

    inputs.forEach(el => {
        body += "&" + el.name + "=" + encodeURIComponent(el.value);
    });

    fetch("ajax/save_annexure.php", {
        method: "POST",
        headers: {
            "Content-Type": "application/x-www-form-urlencoded"
        },
        body: body
    })
        .then(res => res.text())
        .then(data => {

            // console.log("SERVER RESPONSE:", data);

            let json;

            try {
                json = JSON.parse(data);
            } catch (e) {
                alert("PHP error – check console");
                return;
            }

            if (json.status === "success") {
                goNext(step);
            } else {
                alert(json.message);
            }

        })
        .catch(err => console.log(err));

}

// otp for authorized
function sendAuth2Otp() {
    let mobile = document.getElementById("numberadn").value;
    if (mobile.length !== 10) {
        alert("Enter valid mobile number");
        return;
    }
    fetch("ajax/send_auth2_otp.php", {
        method: "POST",
        headers: {
            "Content-Type": "application/x-www-form-urlencoded"
        },
        body: "mobile=" + mobile
    })
        .then(res => res.json())
        .then(data => {
            if (data.status === "success") {
                // saveAndNext(41, 42);
            }
        });
}

// otp auto move

document.addEventListener("DOMContentLoaded", function () {
    let otpInputs = document.querySelectorAll(".otp-auth2");
    otpInputs.forEach((input, index) => {
        input.addEventListener("input", function () {
            if (this.value.length === 1 && otpInputs[index + 1]) {
                otpInputs[index + 1].focus();
            }
        });
        input.addEventListener("keydown", function (e) {
            if (e.key === "Backspace" && this.value === "" && otpInputs[index - 1]) {
                otpInputs[index - 1].focus();
            }
        });
    });
});

// verify otp 

function verifyAuth2Otp() {
    let otp = "";
    document.querySelectorAll(".otp-auth2").forEach(i => {
        otp += i.value;
    });
    let mobile = document.getElementById("numberadn").value;
    let application_id = document.getElementById("application_id").value;
    fetch("ajax/verify_auth2_otp.php", {
        method: "POST",
        headers: {
            "Content-Type": "application/x-www-form-urlencoded"
        },
        body:
            "otp=" + otp +
            "&mobile=" + mobile +
            "&application_id=" + application_id
    })
        .then(res => res.json())
        .then(data => {
            if (data.status === "success") {
                goNext(42);
                clearOTP(".otp-auth2")
            } else {
                alert(data.message);
            }
        });
}



// verify email otp
function sendAuth2EmailOtp() {
    let email = document.getElementById("personalemailadn").value.trim();
    let errorEl = document.getElementById("personalemailadn-error");

    if (!isEmailWithoutPlus(email)) {
        showEmailError(errorEl, email);
        return;
    }

    fetch("ajax/send_auth2_email_otp.php", {
        method: "POST",
        headers: {
            "Content-Type": "application/x-www-form-urlencoded"
        },
        body: "email=" + email
    })
        .then(res => res.json())
        .then(data => {
            if (data.status === "success") {
                saveAndNext(43, 44);
            }
        });
}

// verify otp

function verifyAuth2EmailOtp() {

    let otp = "";
    document.querySelectorAll(".otp-emailadn").forEach(i => {
        otp += i.value;
    });
    let email = document.getElementById("personalemailadn").value;
    let application_id = document.getElementById("application_id").value;
    fetch("ajax/verify_auth2_email_otp.php", {
        method: "POST",
        headers: {
            "Content-Type": "application/x-www-form-urlencoded"
        },
        body:
            "otp=" + otp +
            "&email=" + email +
            "&application_id=" + application_id
    })
        .then(res => res.json())
        .then(data => {
            if (data.status === "success") {
                goNext(44);
                clearOTP(".otp-emailadn")
            } else {
                alert("Invalid OTP");
            }
        });
}

// auto move

document.addEventListener("DOMContentLoaded", function () {
    let inputs = document.querySelectorAll(".otp-emailadn");
    inputs.forEach((input, index) => {
        input.addEventListener("input", function () {
            this.value = this.value.replace(/[^0-9]/g, '');
            if (this.value.length === 1 && inputs[index + 1]) {
                inputs[index + 1].focus();
            }
        });
        input.addEventListener("keydown", function (e) {
            if (e.key === "Backspace" && this.value === "" && inputs[index - 1]) {
                inputs[index - 1].focus();
            }
        });
    });
});

// if user paste 11111 at once
document.querySelector(".otp-emailadn")?.addEventListener("paste", function (e) {
    let paste = e.clipboardData.getData("text").trim();
    if (paste.length === 6) {
        let inputs = document.querySelectorAll(".otp-emailadn");
        inputs.forEach((box, i) => {
            box.value = paste[i] || "";
        });
    }
});



// send pan request for auth 2
function verifyPanAdn() {

    let panEl = document.getElementById("pannumberadn");
    let errorBox = document.getElementById("error-pannumberadn");
    let btn = document.querySelector("#step45 button");

    let pan = panEl.value.trim().toUpperCase();

    errorBox.classList.add("d-none");
    errorBox.innerText = "";

    // 🔒 format check
    let regex = /^[A-Z]{5}[0-9]{4}[A-Z]{1}$/;

    if (!regex.test(pan)) {
        errorBox.innerText = "Invalid PAN format (ABCDE1234F)";
        errorBox.classList.remove("d-none");
        return;
    }

    // 🔥 PERSONAL PAN ONLY (4th letter must be P)
    if (pan[3] !== "P") {
        errorBox.innerText = "Only Personal PAN allowed (Individual PAN)";
        errorBox.classList.remove("d-none");
        return;
    }

    // 🔥 loading
    btn.disabled = true;
    btn.innerHTML = `
        <span class="spinner-border spinner-border-sm me-2"></span>
        Verifying PAN...
    `;

    // 🔥 dummy API (same as business, change later to Digio)
    fetch("ajax/fetch_pan_adn.php", {
        method: "POST",
        headers: {
            "Content-Type": "application/x-www-form-urlencoded"
        },
        body: "pan=" + encodeURIComponent(pan)
    })
        .then(res => res.json())
        .then(data => {

            if (data.status === "success") {

                document.getElementById("preview_pan_adn_name").innerText = data.name;
                document.getElementById("preview_pan_adn_number").innerText = pan;

                btn.disabled = false;
                btn.innerHTML = `
        <span class="">Continue</span>
    `;

                setTimeout(() => {
                    goNext(45);
                }, 500);

            } else {

                errorBox.innerText = data.message || "PAN verification failed";
                errorBox.classList.remove("d-none");

                btn.disabled = true;
                btn.innerHTML = "Continue";
            }

        })
        .catch(() => {

            errorBox.innerText = "Server error";
            errorBox.classList.remove("d-none");

            btn.disabled = false;
            btn.innerHTML = "Continue";
        });
}
// confirm PAN auth 2
function confirmPanAdnName() {
    let pan = document.getElementById("pannumberadn").value;
    let application_id = document.getElementById("application_id").value;
    fetch("ajax/save_pan_adn.php", {
        method: "POST",
        headers: {
            "Content-Type": "application/x-www-form-urlencoded"
        },
        body:
            "pan=" + pan +
            "&application_id=" + application_id
    })
        .then(res => res.json())
        .then(data => {
            if (data.status === "success") {
                goNext(46);
            } else {
                alert("Error saving PAN");
            }
        });
}

function sendAadhaarAdnOtp() {
    let aadhaar = document.getElementById("aadhaarnumberadn").value;
    if (aadhaar.length !== 12) {
        alert("Enter valid Aadhaar");
        return;
    }
    // nextStepUI(48);
}

// verify adhaar otp
function verifyAadhaarAdnOtp() {
    let otp = "";
    document.querySelectorAll(".otp-aadhaaradn").forEach(i => {
        otp += i.value;
    });
    let aadhaar = document.getElementById("aadhaarnumberadn").value;
    let application_id = document.getElementById("application_id").value;
    fetch("ajax/verify_aadhaar_adn_otp.php", {
        method: "POST",
        headers: {
            "Content-Type": "application/x-www-form-urlencoded"
        },
        body:
            "otp=" + otp +
            "&aadhaar=" + aadhaar +
            "&application_id=" + application_id
    })
        .then(res => res.json())
        .then(data => {
            if (data.status === "success") {
                goNext(48)
                clearOTP(".otp-emailadn")
            } else {
                alert("Invalid OTP");
            }
        });
}

// auto move aadhaar 2
document.addEventListener("DOMContentLoaded", function () {

    const inputs = document.querySelectorAll(".otp-aadhaaradn");

    inputs.forEach((input, index) => {

        // 🔤 INPUT (only number + auto move)
        input.addEventListener("input", function () {

            this.value = this.value.replace(/[^0-9]/g, '');

            if (this.value.length === 1 && inputs[index + 1]) {
                inputs[index + 1].focus();
            }

        });

        // ⌫ BACKSPACE MOVE
        input.addEventListener("keydown", function (e) {

            if (e.key === "Backspace" && this.value === "" && inputs[index - 1]) {
                inputs[index - 1].focus();
            }

        });

        // 📋 PASTE SUPPORT (🔥 main fix)
        input.addEventListener("paste", function (e) {

            e.preventDefault();

            let pasteData = (e.clipboardData || window.clipboardData).getData("text");

            // only numbers
            pasteData = pasteData.replace(/[^0-9]/g, '');

            if (!pasteData) return;

            // fill all boxes
            inputs.forEach((box, i) => {
                box.value = pasteData[i] || "";
            });

            // focus last filled
            let lastIndex = pasteData.length - 1;
            if (inputs[lastIndex]) {
                inputs[lastIndex].focus();
            }

            // 🔥 OPTIONAL: auto verify
            if (pasteData.length === 6) {
                verifyAadhaarAdnOtp()
            }

        });

    });

});

// save business contact info
function saveBusinessContact() {
    let application_id = document.getElementById("application_id").value;
    let businessnumber = document.getElementById("businessnumber").value;
    let alternnumber = document.getElementById("alternnumber").value;
    let supportemail = document.getElementById("supportemail").value.trim();
    let supportEmailError = document.getElementById("supportemail-error");

    if (!isEmailWithoutPlus(supportemail)) {
        showEmailError(supportEmailError, supportemail);
        return;
    }

    supportEmailError?.classList.add("d-none");

    fetch("ajax/save_business_contacts.php", {
        method: "POST",
        headers: {
            "Content-Type": "application/x-www-form-urlencoded"
        },
        body:
            "application_id=" + application_id +
            "&businessnumber=" + encodeURIComponent(businessnumber) +
            "&alternnumber=" + encodeURIComponent(alternnumber) +
            "&supportemail=" + encodeURIComponent(supportemail)
    })
        .then(res => res.json())
        .then(data => {
            if (data.status === "success") {
                goNext(54);
            } else {
                alert(data.message);
            }
        });
}

// date ui
flatpickr("#doi", {
    dateFormat: "Y-m-d",
    maxDate: "today",
    allowInput: true,

    appendTo: document.body,   // ⭐ IMPORTANT FIX

    onChange: function (selectedDates, dateStr) {

        let d = new Date(dateStr)

        let formatted = d.toLocaleDateString("en-GB", {
            day: "2-digit",
            month: "short",
            year: "numeric"
        })

        document.getElementById("doiPreview").innerText = formatted
    }
});


document.addEventListener("DOMContentLoaded", function () {

    flatpickr("#doi", {
        dateFormat: "Y-m-d",
        maxDate: "today",
        allowInput: true,

        onChange: function (selectedDates, dateStr) {

            let d = new Date(dateStr)

            let formatted = d.toLocaleDateString("en-GB", {
                day: "2-digit",
                month: "short",
                year: "numeric"
            })

            document.getElementById("doiPreview").innerText = formatted

        }

    })

});

// progress bar js

function updateSidebar(step) {




    step = parseInt(step)

    if ([40, 41, 43, 45, 46, 47, 48, 49, 50, 52].includes(step)) {
        stepper3.to(2)
    }

    else if ([19, 20].includes(step)) {
        stepper3.to(3)
    }

    else if ([29, 30, 31, 32, 33, 34, 35].includes(step)) {
        stepper3.to(4)
    }

    else if ([36, 37, 38, 39].includes(step)) {
        stepper3.to(5)
    }

    else if ([55, 56].includes(step)) {
        stepper3.to(6)
        // 🔥 show loading toast
        showToast("Generating preview...");

        // 🔥 slight delay for smooth UX
        setTimeout(() => {

            loadKycPreview();

            // 🔥 success state
            successToast("Preview ready");

        }, 600);
    }

    else {
        stepper3.to(1)
    }

}

// show authorized panel ..

function toggleSignatoryStep() {

    let value = document.getElementById("entity").value;
    let step = document.getElementById("signatoryStepauth");

    let skipBtn = document.querySelector(".skipBtn");
    let addBtn = document.querySelector(".addSignatoryBtn");
    let ctnbtn = document.querySelector(".ctnbtn");


    if (!step) return;

    if (value === "Proprietorship" || value === "Individual") {

        step.classList.remove("step-visible");
        step.classList.add("step-hidden");

        setTimeout(() => {
            step.style.display = "none";
        }, 300);

        if (skipBtn) {
            skipBtn.style.display = "none";
        }
        if (addBtn) {
            addBtn.style.display = "none";
        }
        if (ctnbtn) {
            ctnbtn.style.display = "none";
        }
        if (ctnbtn) {
            ctnbtn.style.display = "inline-block";
        }

    }
    else {

        step.style.display = "flex";

        setTimeout(() => {
            step.classList.remove("step-hidden");
            step.classList.add("step-visible");
        }, 50);

        if (skipBtn) skipBtn.style.display = "inline-block";
        if (addBtn) addBtn.style.display = "inline-block";
        if (ctnbtn) {
            ctnbtn.style.display = "none";
        }
    }

}



// tab panel open
function openSection(section) {


    let toast = document.getElementById("kycToast");
    let text = document.getElementById("toastText");

    let entity = entityInput.value;

    if (!entity) {

        // 🔴 SHOW WARNING
        text.innerText = "Please select business type first";
        toast.classList.remove("d-none", "hide", "success");


        // 🔁 CONTINUOUS WATCH
        let interval = setInterval(() => {

            let currentValue = entityInput.value;

            if (currentValue) {

                clearInterval(interval); // stop loop

                // 🟢 SHOW SUCCESS
                text.innerText = "Best of Luck!";
                toast.classList.add("success");

                // ⏳ WAIT (show success)
                setTimeout(() => {

                    // 🔽 HIDE ANIMATION
                    toast.classList.add("hide");

                    setTimeout(() => {
                        toast.classList.add("d-none");
                        toast.classList.remove("hide", "success");
                    }, 300);

                }, 1200); // success visible time

            }

            nextStepUI(8);
            updateSidebar(8);

            return false;

        }, 300);

    }

    let flow = flowMap[entity]
    let targetStep = null

    /* BUSINESS */
    if (section === "business") {
        targetStep = flow.find(step =>
            step == 1 ||
            step == 2 ||
            step == 3 ||
            step == 4 ||
            step == 8 ||
            step == 27 ||
            step == 57 ||
            step == 28 ||
            step == 21 ||
            step == 22 ||
            step == 26 ||
            step == 13 ||
            // step == 5 ||
            step == 24 ||
            step == 9 ||
            step == 10 ||
            step == 15 ||
            step == 6 ||
            step == 11 ||
            step == 12 ||
            step == 14 ||
            // step == 16 ||
            step == 17 ||
            // step == 18 ||
            step == 7
            // step == 23
        )
    }

    /* SIGNATORY 2 */
    else if (section === "signatory") {
        targetStep = flow.find(step => step >= 40 && step <= 52)
    }

    /* BANK */
    else if (section === "bank") {
        targetStep = flow.find(step => step === 19 || step === 20)
    }

    /* DOCUMENTS */
    else if (section === "documents") {
        targetStep = flow.find(step => step >= 29 && step <= 35)
    }

    /* DECLARATION */
    else if (section === "declaration") {
        targetStep = flow.find(step => step >= 36 && step <= 39)
    }

    /* FINAL */
    else if (section === "finalsubmission") {
        targetStep = flow.find(step => step >= 55 && step <= 56)
        // loadKycPreview();
        // console.log("opened");
    }



    if (targetStep) {
        nextStepUI(targetStep, false)
        updateSidebar(targetStep)
    }
}



// progressbar
function updateProgress(step) {

    let entity = document.getElementById("entity").value

    if (!entity) return

    let flow = flowMap[entity]

    let totalSteps = flow.length

    let index = flow.indexOf(step)

    if (index === -1) return

    let percent = ((index + 1) / totalSteps) * 100

    let bar = document.getElementById("stepProgressBar")

    if (bar) {
        bar.style.width = percent + "%"
    }

    /* optional color change */

    if (percent < 30) {
        bar.style.background = "#1098e1"
    }
    else if (percent < 60) {
        bar.style.background = "#f6c23e"
    }
    else if (percent < 90) {
        bar.style.background = "#36b9cc"
    }
    else {
        bar.style.background = "#1cc88a"
    }

}

// cleAr OTP 
function clearOTP(selector) {

    let inputs = document.querySelectorAll(selector)

    inputs.forEach(input => {
        input.value = ""
    })

    if (inputs[0]) {
        inputs[0].focus()
    }

}

function updatePlace(el) {

    document.getElementById("placevalue").innerText = el.value;

}



// validate all steps
function validateAllStepsDB() {

    let entity = document.getElementById("entity").value;

    if (!entity || !flowMap[entity]) {
        return ["Please select Business Type"];
    }

    let flow = flowMap[entity];
    let errors = [];

    // console.log("🚀 ENTITY:", entity);

    flow.forEach(step => {

        let fields = stepFieldMap[step];

        if (!fields) return;

        fields.forEach(field => {



            // 🔥 GST FILE SKIP
            if (field === "gstinfile") return;
            // 🔥 STEP 29 KO SKIP KARO (handle separately)'
            if(field == "gstin" && entity == "Proprietorship") return;
            if (step == 29) return;

            // 🏦 CHEQUE SKIP — agar bank already verified hai to cancelled cheque optional
            if (field === "cancelledchequefile") {
                /* check multiple sources to be safe */
                const fromDom = (document.getElementById('bankverification_status')?.value || '').toString().toLowerCase().trim();
                const fromKyc = (kycData.bankverification || '').toString().toLowerCase().trim();
                if (fromDom === 'verified' || fromKyc === 'verified') return;
            }

            let value = kycData[field];

            if (
                value === undefined ||
                value === null ||
                value === "" ||
                value === "null"
            ) {
                errors.push(fieldLabelMap[field] || field);
            }

        });

    });

    /* 🔥 STEP 29 SPECIAL VALIDATION (ENTITY BASED) */

    let docErrors = validateDocsByEntity(entity);

    errors = errors.concat(docErrors);

    return [...new Set(errors)];
}

function validateDocsByEntity(entity) {

    let errors = [];

    function check(field) {

        let value = kycData[field];

        if (
            value === undefined ||
            value === null ||
            value === "" ||
            value === "null"
        ) {
            errors.push(fieldLabelMap[field] || field);
        }
    }



    /* 🔥 ENTITY BASED LOGIC */

    if (entity === "Proprietorship") {

        check("udyamfile");
        check("rentfile");

    }

    else if (entity === "Partnership") {

        check("brfile");
        check("bofile");
        check("rentfile");

    }

    else if (
        entity === "LLP" ||
        entity === "Pvt. Ltd." ||
        entity === "Public Ltd."
    ) {

        check("coifile");
        check("moafile");
        check("aoafile");
        check("bofile");
        check("rentfile");
        check('annexurebfile');

    }

    else if(entity === "Trust"){
        check("bofile");
        check("rentfile");
        check('annexurebfile');
        check('trustdeedfile');
    }

    return errors;
}


// Final Submission
async function submitFinal() {

    // console.log("🔥 Submit clicked");

    let btn = document.getElementById("finalSubmitBtn");
    let errorBox = document.getElementById("submitErrorBox");

    // 🔥 LOADING START
    btn.disabled = true;
    let originalText = btn.innerHTML;

    btn.innerHTML = `
        <span class="spinner-border spinner-border-sm me-2"></span>
        Submitting...
    `;

    errorBox.classList.add("d-none");
    errorBox.innerHTML = "";

    try {

        /* STEP 1: FETCH DATA */
        await loadKycPreview();

        /* STEP 2: VALIDATE */
        let stepErrors = validateAllStepsDB();

        if (stepErrors.length > 0) {

            errorBox.innerHTML =
                "⚠️ Please complete required fields:<br><br>" +
                stepErrors.map(e => "• " + e).join("<br>");

            errorBox.classList.remove("d-none");

            try { merchantLogEvent('FINAL_SUBMIT_BLOCKED_REQUIRED_FIELDS', { errors: stepErrors }); } catch(e){}

            // ❌ STOP + RESET BUTTON
            btn.disabled = false;
            btn.innerHTML = originalText;
            return;
        }

        /* STEP 3: DECLARATION CHECK */
        let terms = document.getElementById("termsCheckbox");
        let privacy = document.getElementById("privacyCheckbox");
        let marketing = document.getElementById("marketingCheckbox");
        let placeInput = document.querySelector('[name="placevalue"]');

        let place = placeInput.value.trim();

        if (!terms.checked || !privacy.checked || !marketing.checked) {

            errorBox.innerHTML = "⚠️ Please accept all declarations";
            errorBox.classList.remove("d-none");

            try { merchantLogEvent('FINAL_SUBMIT_BLOCKED_DECLARATIONS', {
                terms: terms.checked, privacy: privacy.checked, marketing: marketing.checked
            }); } catch(e){}

            btn.disabled = false;
            btn.innerHTML = originalText;
            return;
        }

        if (place === "") {

            errorBox.innerHTML = "⚠️ Please enter Place";
            errorBox.classList.remove("d-none");

            try { merchantLogEvent('FINAL_SUBMIT_BLOCKED_PLACE_EMPTY', {}); } catch(e){}

            btn.disabled = false;
            btn.innerHTML = originalText;
            return;
        }

        /* STEP 4: FINAL API */
        let appId = document.getElementById("application_id").value;

        let res = await fetch("ajax/final_submit.php", {
            method: "POST",
            headers: {
                "Content-Type": "application/x-www-form-urlencoded"
            },
            body: "application_id=" + appId + "&place=" + encodeURIComponent(place)
        });

        let data = await res.json();
        // console.log("RAW RESPONSE:", data);

        /* Always log the final-submit outcome (success or error) with the
           full response body — admin can review in Application Logs. */
        try { merchantLogEvent('FINAL_SUBMIT_RESPONSE', {
            http_status: res.status,
            response:    data
        }); } catch(e){}

        if (data.status === "success") {

            console.log("submitted");
            btn.innerHTML = "Submitted";
            goNext(55);
            celebrateSuccess();
            btn.innerHTML = "Redirecting to Dashboard...";

            /* 🔇 SILENT: generate the application PDF (same engine as
               pgonboard) in a hidden iframe and save it to app_url via
               ajax/save_app_pdf.php. Redirect waits for it (60s cap). */
            (function () {
                let done = false;
                const finish = function () {
                    if (done) return;
                    done = true;
                    window.location.href = "dashboard.php";
                };
                try {
                    const ifr = document.createElement('iframe');
                    ifr.style.cssText = 'position:absolute;width:1200px;height:1px;left:-9999px;opacity:0';
                    ifr.src = 'merchants/merchant_application.php?id=' +
                              encodeURIComponent(appId) + '&auto_pdf_upload=2';
                    window.addEventListener('message', function h(ev) {
                        const m = ev.data || {};
                        if (m.type !== 'kyc_pdf_uploaded') return;
                        window.removeEventListener('message', h);
                        try { ifr.remove(); } catch (e) {}
                        try { merchantLogEvent('APP_PDF_SAVED', { status: m.status, url: m.url || '' }); } catch (e) {}
                        setTimeout(finish, 500);
                    });
                    document.body.appendChild(ifr);
                    setTimeout(finish, 60000);   /* safety cap — never block forever */
                } catch (e) {
                    setTimeout(finish, 3000);    /* fallback = original behaviour */
                }
            })();



        } else {

            errorBox.innerHTML = "❌ Submission failed";
            errorBox.classList.remove("d-none");

            btn.disabled = false;
            btn.innerHTML = originalText;
        }

    } catch (err) {

        console.error(err);

        errorBox.innerHTML = "❌ Something went wrong";
        errorBox.classList.remove("d-none");

        try { merchantLogEvent('FINAL_SUBMIT_NETWORK_ERROR', {
            error: (err && err.message) || String(err)
        }); } catch(e){}

        btn.disabled = false;
        btn.innerHTML = originalText;
    }
}


function loadSuccess(appId) {

    fetch("ajax/get_application_status.php", {
        method: "POST",
        headers: {
            "Content-Type": "application/x-www-form-urlencoded"
        },
        body: "application_id=" + appId
    })
        .then(res => res.json())
        .then(data => {

            document.getElementById("success_app_id").innerText = data.application_id
            document.getElementById("success_status").innerText = data.status

        })

}
// business pan verify

function verifyBusinessPAN() {

    let panEl = document.getElementById("pan");
    let errorBox = document.getElementById("error-businesspan");
    let btn = document.querySelector("#step27 button");

    let pan = panEl.value.trim().toUpperCase();
    document.getElementById("panPreviewText").innerText = pan;

    errorBox.classList.add("d-none");
    errorBox.innerText = "";

    // 🔒 PAN format check
    // 🔒 PAN format
    let panRegex = /^[A-Z]{5}[0-9]{4}[A-Z]{1}$/;

    if (!panRegex.test(pan)) {
        errorBox.innerText = "Invalid PAN format (ABCDE1234F)";
        errorBox.classList.remove("d-none");
        return;
    }

    // 🔥 ENTITY TYPE CHECK (4th letter)
    let type = pan[3];

    // allowed business types
    let allowedTypes = ['C', 'F', 'H', 'A', 'T', 'L'];

    if (!allowedTypes.includes(type)) {
        errorBox.innerText = "Only Business PAN allowed (Company / Firm / LLP)";
        errorBox.classList.remove("d-none");
        return;
    }

    // 🔥 EXTRA SMART CHECK (5th char must be letter)
    if (!/^[A-Z]$/.test(pan[4])) {
        errorBox.innerText = "Invalid PAN structure";
        errorBox.classList.remove("d-none");
        return;
    }

    // 🔥 OPTIONAL (prevent dummy patterns)
    let first5 = pan.substring(0, 5);
    if (/^(AAAAA|ABCDE|XXXXX|ZZZZZ)$/.test(first5)) {
        errorBox.innerText = "Invalid PAN (looks dummy)";
        errorBox.classList.remove("d-none");
        return;
    }

    // 🔥 BUSINESS PAN CHECK (4th letter must NOT be P)
    if (pan[3] === "P") {
        errorBox.innerText = "Personal PAN not allowed. Enter Business PAN";
        errorBox.classList.remove("d-none");
        return;
    }

    // 🔥 LOADING BUTTON
    btn.disabled = true;
    btn.innerHTML = `
        <span class="spinner-border spinner-border-sm me-2"></span>
        Verifying PAN...
    `;
    document.getElementById("panLoaderOverlay").style.display = "flex";
    let applicationId = document.getElementById("application_id").value;

    fetch("ajax/fetch_business_pan.php", {
        method: "POST",
        headers: {
            "Content-Type": "application/x-www-form-urlencoded"
        },
        body: "pan=" + encodeURIComponent(pan) + "&application_id=" + encodeURIComponent(applicationId)
    })
        .then(res => res.json())
        .then(data => {
            // console.log("DATA:", data);

            if (data.status === "success") {


                document.getElementById("preview_business_pan_name").innerText = data.name;
                document.getElementById("preview_business_pan_number").innerText = pan;
                // document.getElementById("preview_business_pan_status").innerText = data.panstatus;
                // console.log("DATA:", data.panstatus);
                btn.disabled = false;
                btn.innerHTML = `
        <span class=""></span>
        Continue
    `;
                document.getElementById("panLoaderOverlay").style.display = "none";

                setTimeout(() => {
                    nextStepUI(57);
                    // ✅ PAN UPDATE (masked)
                    let maskedPan = pan.substring(0, 5) + "****" + pan.slice(-1);
                    document.getElementById("preview_business_pan_number").innerHTML =
                        maskedPan + ' - <span class="text-success">VALID</span>';
                }, 500);

            } else {
                document.getElementById("panLoaderOverlay").style.display = "none";
                errorBox.innerText = data.message || "PAN verification failed";
                errorBox.classList.remove("d-none");

                btn.disabled = false;
                btn.innerHTML = "Continue";
            }

        })
        .catch(() => {
            document.getElementById("panLoaderOverlay").style.display = "none";
            errorBox.innerText = "Server error. Try again.";
            errorBox.classList.remove("d-none");

            btn.disabled = false;
            btn.innerHTML = "Continue";
        });
}
// confirm save business pan

function confirmBusinessPAN() {

    let application_id = document.getElementById("application_id").value
    let pan = document.getElementById("pan").value
    let confirmbtn = document.getElementById("confirmbtn");

    /* ⚡ loading state IMMEDIATELY on click (not after the server responds) */
    confirmbtn.disabled = true;
    confirmbtn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Saving...';

    fetch("ajax/save_business_pan.php", {
        method: "POST",
        headers: {
            "Content-Type": "application/x-www-form-urlencoded"
        },
        body: "application_id=" + application_id + "&pan=" + pan
    })
        .then(res => res.json())
        .then(data => {

            if (data.status == "success") {

                // 🔥 UI CHANGE (LOCK MODE)
                let stepBox = document.getElementById("step27_box");

                if (stepBox) {

                    stepBox.innerHTML = `
        <div class="pan-verified-card text-center p-4">

            <div class="verified-icon mb-3">✔</div>

            <h4>PAN Verified</h4>

            <div class="pan-number-box">
                ${pan.substring(0, 5)}****${pan.slice(-1)}
            </div>

            <p class="text-muted small">
                This PAN is verified. You cannot edit it.
            </p>

            <button class="btn btn-primary w-100" onclick="goNext(27)">
                Continue
            </button>

        </div>
    `;

                    confirmbtn.innerHTML = "Saved ✓";
                    goNext(57);
                    location.reload();
                } else {
                    // 🔥 fallback → direct continue
                    goNext(57);

                }

            } else {
                /* error from server — show message + restore button */
                confirmbtn.disabled = false;
                confirmbtn.innerHTML = "Yes, Confirm";
                alert(data.message || "Could not save PAN. Please try again.");
            }

        })
        .catch(() => {
            confirmbtn.disabled = false;
            confirmbtn.innerHTML = "Yes, Confirm";
            alert("Network error. Please try again.");
        })

}

// copy register address
function copyRegisteredAddress(el) {

    let reg = document.getElementById("registeredbsuiness").value
    let op = document.getElementById("operatingaddress")

    if (el.checked) {

        op.value = reg
        op.readOnly = true

    } else {

        op.readOnly = false

    }

}

// save registered address and business address

function saveBusinessAddress() {

    let reg = document.getElementById("registeredbsuiness").value
    let op = document.getElementById("operatingaddress").value
    let appId = document.getElementById("application_id").value

     /* error div */

    let errorDiv = document.getElementById("operatingaddress-error");

    /* 🔥 required validation */

    if (reg == '') {

        errorDiv.classList.remove("d-none");

        errorDiv.innerText = "Registered business address is required";

        return false;

    }

    fetch("ajax/save_business_address.php", {
        method: "POST",
        headers: {
            "Content-Type": "application/x-www-form-urlencoded"
        },
        body: "application_id=" + appId +
            "&registeredbsuiness=" + encodeURIComponent(reg) +
            "&operatingaddress=" + encodeURIComponent(op)
    })
        .then(res => res.json())
        .then(data => {

            if (data.status == "success") {

                goNext(24)

            }

        })

}

// update preview in review confirm me

// function updatePreviewFile(id, url) {

//     let el = document.getElementById(id)

//     if (!el) return

//     let ext = url.split('.').pop().toLowerCase()

//     if (ext == "jpg" || ext == "jpeg" || ext == "png" || ext == "webp") {

//         el.innerHTML = `<img src="${url}" style="height:60px;border-radius:6px">`

//     }

//     else if (ext == "pdf") {

//         el.innerHTML = `<a href="${url}" target="_blank">View Document</a>`

//     }

//     else {

//         el.innerHTML = "Uploaded"

//     }

// }

// resume onboarding
function saveFlowStep(step) {

    let application_id = document.getElementById("application_id").value

    // console.log("Saving Step:", step)
    // console.log("Application:", application_id)

    fetch("ajax/save_flow_step.php", {

        method: "POST",
        headers: {
            "Content-Type": "application/x-www-form-urlencoded"
        },

        body:
            "application_id=" + application_id +
            "&step=" + step

    })
        .then(res => res.json())
        .then(data => {
            // console.log("Response:", data)
        })

}

// fetch gstin

function saveGSTIN() {

    let gstin = document.getElementById("gstin").value;
    let application_id = document.getElementById("application_id").value;

    let btn = document.getElementById("gstBtn");
    let loader = document.getElementById("gstLoader");
    let errorBox = document.getElementById("gstErrorBox");

    // reset UI
    errorBox.classList.add("d-none");
    errorBox.innerText = "";

    if (gstin.length !== 15) {
        errorBox.innerText = "Enter valid GSTIN";
        errorBox.classList.remove("d-none");
        return;
    }

    // 🔥 LOADING START
    btn.disabled = true;
    btn.innerText = "Fetching...";
    loader.classList.remove("d-none");

    fetch("ajax/fetch_gst_details.php", {
        method: "POST",
        headers: {
            "Content-Type": "application/x-www-form-urlencoded"
        },
        body: "gstin=" + gstin + "&application_id=" + application_id
    })
        .then(res => res.json())
        .then(data => {

            // console.log(data);

            if (data.status === "success") {

                fetch("ajax/save_gst_returns.php", {
                    method: "POST",
                    headers: {
                        "Content-Type": "application/x-www-form-urlencoded"
                    },
                    body: "gstin=" + gstin + "&application_id=" + application_id
                });

                // fill data
                document.getElementById("businessname").value = data.businessname;
                document.getElementById("gststatus").value = data.gststatus;
                document.getElementById("registeredbsuiness").value = data.address;
                document.getElementById("doi").value = data.doi;
                document.getElementById("nob").value = data.nob;


                // preview bhi update karo
                if (data.doi) {
                    let date = new Date(data.doi);
                    let formatted = date.toLocaleDateString("en-GB", {
                        day: "2-digit",
                        month: "short",
                        year: "numeric"
                    });

                    document.getElementById("doiPreview").innerText = formatted;
                }

                // reset button
                btn.innerText = "Continue";
                btn.disabled = false;
                loader.classList.add("d-none");

                goNext(21);

            } else {

                throw new Error(data.message);

            }

        })
        .catch(err => {

            // 🔥 ERROR UI
            errorBox.innerText = err.message || "Something went wrong";
            errorBox.classList.remove("d-none");

            btn.innerText = "Try Again";
            btn.disabled = false;
            loader.classList.add("d-none");

        });

}

// ////////

function saveBusinessDetails() {

    let application_id = document.getElementById("application_id").value;

    let businessname = document.getElementById("businessname").value;
    let gststatus = document.getElementById("gststatus").value;
    let doi = document.getElementById("doi").value;


    fetch("ajax/update_gst_verified.php", {

        method: "POST",

        headers: {
            "Content-Type": "application/x-www-form-urlencoded"
        },

        body:
            "application_id=" + application_id +
            "&businessname=" + encodeURIComponent(businessname) +
            "&gststatus=" + encodeURIComponent(gststatus) +
            "&doi=" + encodeURIComponent(doi)

    })
        .then(res => res.json())
        .then(data => {

            // console.log("raw RESPONSE:", data);
            if (data.status === "success") {

                lockGSTUI();

                nextStepUI(13)

            }
            else {

                alert(data.message)

            }

        })

}

function savePropBusinessDetails() {

    let application_id = document.getElementById("application_id").value;

    let businessname = document.getElementById("businessname").value;
    let gststatus = document.getElementById("gststatus").value;
    let doi = document.getElementById("doi").value;


    fetch("ajax/update_prop_gst_verified.php", {

        method: "POST",

        headers: {
            "Content-Type": "application/x-www-form-urlencoded"
        },

        body:
            "application_id=" + application_id +
            "&businessname=" + encodeURIComponent(businessname) +
            "&gststatus=" + encodeURIComponent(gststatus) +
            "&doi=" + encodeURIComponent(doi)

    })
        .then(res => res.json())
        .then(data => {

            // console.log("raw RESPONSE:", data);
            if (data.status === "success") {

                goNext(22)

            }
            else {

                alert(data.message)

            }

        })

}


function lockGSTUI() {

    let gstEl = document.getElementById("gstin");
    let box = document.getElementById("gstin_box");
    let box2 = document.getElementById("confirm_box");
    let box3 = document.getElementById("gst_upload_box");

    let gst = gstEl ? gstEl.value : '';

    // 🔒 safe masking
    let maskedGST = gst ? gst.substring(0, 10) + "*****" : "***************";

    if (box) {
        box.innerHTML = `
            <div class="gst-verified-card text-center p-4">

                <div class="verified-icon mb-3">✔</div>

                <h4 class="mb-2">GST Verified</h4>

                <div class="gst-number-box mb-2">
                    ${maskedGST}
                </div>

                <p class="text-muted small mb-4">
                    You are verified and locked. You can't edit this.
                </p>

                <button class="btn btn-primary w-100" onclick="goNext(21)">
                    Continue
                </button>

            </div>
        `;

        if (box2) {
            box2.innerHTML = ` <div class="gst-verified-card text-center p-4">

                <div class="verified-icon mb-3">✔</div>

                <h4 class="mb-2">GST Verified</h4>

                <div class="gst-number-box mb-2">
                    ${maskedGST}
                </div>

                <p class="text-muted small mb-4">
                    You are verified and locked. You can't edit this.
                </p>

                <button class="btn btn-primary w-100" onclick="goNext(22)">
                    Continue
                </button>

            </div>`;
        }

        if (box3) {
            box3.innerHTML = `<div class="gst-verified-card text-center p-4">

                <div class="verified-icon mb-3">✔</div>

                <h4 class="mb-2">GST Verified</h4>

                <div class="gst-number-box mb-2">
                    ${maskedGST}
                </div>

                <p class="text-muted small mb-4">
                    You are verified and locked. You can't edit this.
                </p>

                <button class="btn btn-primary w-100" onclick="goNext(26)">
                    Continue
                </button>

            </div>`;
        }

    } else {
        // 🔥 fallback → direct next
        goNext(21);
    }
}


// save cat & sub-cat and platform links

function saveCategoryAndPlatform() {

    let application_id = document.getElementById("application_id").value

    let businesscategory = document.getElementById("businesscategory").value
    let businesssubcategory = document.getElementById("businesssubcategory").value

    let url = document.getElementById("url").value
    let appurl1 = document.getElementById("appurl1").value
    let appurl2 = document.getElementById("appurl2").value
    let otherurl = document.getElementById("otherurl").value


    fetch("ajax/save_category_platform.php", {

        method: "POST",

        headers: {
            "Content-Type": "application/x-www-form-urlencoded"
        },

        body:
            "application_id=" + application_id +
            "&businesscategory=" + encodeURIComponent(businesscategory) +
            "&businesssubcategory=" + encodeURIComponent(businesssubcategory) +
            "&url=" + encodeURIComponent(url) +
            "&appurl1=" + encodeURIComponent(appurl1) +
            "&appurl2=" + encodeURIComponent(appurl2) +
            "&otherurl=" + encodeURIComponent(otherurl)

    })

        .then(res => res.json())

        .then(data => {

            if (data.status === "success") {
                goNext(13)

            } else {

                alert(data.message)

            }

        })

}




document.getElementById("entity").addEventListener("change", loadEntityDocuments);

// entity based document shown

function loadEntityDocuments() {

    let entityEl = document.getElementById("entity");
    if (!entityEl) return;

    let entity = entityEl.value.trim();

    // agar entity select nahi hai to kuch hide mat karo
    if (!entity) return;

    let docs = {
        coi: false,
        moa: false,
        aoa: false,
        br: false,
        udyam: false,
        bo: false,
        rent: false,
        trustdeed:false
    };

    if (entity === "Proprietorship") {

        docs.udyam = true;
        docs.rent = true;

    }

    else if (entity === "Partnership") {

        docs.br = true;
        docs.bo = true;
        docs.rent = true;

    }

    else if (entity === "LLP" || entity === "Pvt. Ltd." || entity === "Public Ltd." ) {

        docs.br = true;
        docs.coi = true;
        docs.moa = true;
        docs.aoa = true;
        docs.bo = true;
        docs.rent = true;

    }

    else if (entity === "Trust"){

        
        docs.coi = true;
        docs.bo = true;
        docs.rent = true;
        docs.trustdeed = true;
    }
    

    Object.keys(docs).forEach(function (d) {

        let el = document.getElementById("doc_" + d);
        if (!el) return;

        el.style.display = docs[d] ? "block" : "none";

    });

}

// required functions

function nextFromStep29() {

    if (!validateStep29Docs()) {
        return
    }

    goNext(29)

}

// for documents required
function validateStep29Docs() {

    let entity = document.getElementById("entity").value
    let valid = true

    const fields = {
        coifile: "CoiMsg",
        moafile: "MoaMsg",
        aoafile: "AoaMsg",
        brfile: "BrMsg",
        udyamfile: "UdyamMsg",
        bofile: "BoMsg",
        rentfile: "RentMsg",
        trustdeedfile : "TrustdeedMsg"
    }

    /* clear old errors */

    Object.values(fields).forEach(id => {
        let el = document.getElementById(id)
        if (el) el.innerText = ""
    })

    function check(field) {

        let input = document.getElementById(field)
        let db = document.getElementById("db_" + field)

        let newFile = input && input.files.length > 0
        let oldFile = db && db.value.trim() !== ""

        if (!newFile && !oldFile) {

            valid = false

            let msg = document.getElementById(fields[field])
            if (msg) {
                msg.innerText = "Please upload this document"
            }

        }

    }



    /* entity based rules */

    if (entity === "Proprietorship") {

        check("udyamfile")
        check("rentfile")

    }

    else if (entity === "Partnership") {

        check("brfile")
        check("bofile")
        check("rentfile")

    }

    else if (entity === "LLP" || entity === "Pvt. Ltd." || entity === "Public Ltd.") {

        // check("brfile")
        check("coifile")
        check("moafile")
        check("aoafile")
        check("bofile")
        check("rentfile")

    }

    else if(entity === "Trust"){
        check("bofile")
        check("rentfile")
        check("coifile")
        check("trustdeedfile")
    }

    return valid

}

// for business entity
function showError(id, msg) {

    let el = document.getElementById(id)

    if (!el) return

    el.innerText = msg
    el.classList.remove("d-none")

    /* Audit log the validation failure so admin can see in Application Logs.
       Throttled to once per unique (id+msg) per 2s — avoids flooding when a
       blur fires repeatedly. */
    try {
        if (typeof merchantLogEvent === 'function') {
            window.__obErrSeen = window.__obErrSeen || {};
            const key  = id + '|' + msg;
            const now  = Date.now();
            const last = window.__obErrSeen[key] || 0;
            if (now - last > 2000) {
                window.__obErrSeen[key] = now;
                merchantLogEvent('ONBOARDING_VALIDATION_ERROR', { field: id, msg: msg });
            }
        }
    } catch (e) { /* silent */ }
}

function hideError(id) {

    let el = document.getElementById(id)

    if (!el) return

    el.classList.add("d-none")

}


// required validation check for business details , Bank Details , 

// function validateAllStepsDB() {

//     let errors = [];

//     function check(field, label) {
//         if (!kycData[field] || kycData[field].toString().trim() === "") {
//             errors.push(label);
//         }
//     }

//     /* ================= BUSINESS ================= */

//     check("personalemail", "Email");
//     check("number", "Mobile Number");
//     check("url", "Website / App URL");
//     check("applicantname", "Applicant Name");
//     check("entity", "Business Entity Type");

//     check("businesscategory", "Business Category");
//     check("businesssubcategory", "Business Subcategory");

//     check("gstin", "GSTIN");
//     check("doi", "Date of Incorporation");
//     check("businessname", "Business Name");

//     check("registeredbsuiness", "Registered Address");
//     check("operatingaddress", "Operating Address");

//     check("businessnumber", "Business Contact Number");
//     check("supportemail", "Support Email");

//     /* ================= SIGNATORY 1 ================= */

//     check("fullname", "Signatory Name");
//     check("designation", "Designation");
//     check("personalemail", "Personal Email");
//     check("aadhaarnumber", "Aadhaar Number");
//     check("pannumber", "PAN Number");

//     /* ================= SIGNATORY 2 ================= */

//     check("fullnameadn", "Director Name");
//     check("designationadn", "Director Designation");
//     check("numberadn", "Director Mobile");
//     check("personalemailadn", "Director Email");
//     check("aadhaarnumberadn", "Director Aadhaar");
//     check("pannumberadn", "Director PAN");

//     /* ================= BANK ================= */

//     check("accountname", "Account Holder Name");
//     check("accountnumber", "Account Number");
//     check("ifsccode", "IFSC Code");
//     check("bankname", "Bank Name");
//     check("branchname", "Branch Name");
//     check("accounttype", "Account Type");

//     /* ================= DOCUMENTS ================= */

//     check("aadhaarfile", "Aadhaar Document");
//     check("personalpanfile", "PAN Document");
//     check("photograph", "Photograph");
//     check("signatorysignfile", "Signature");
//     check("addressfile", "Address Proof");

//     check("cancelledchequefile", "Cancelled Cheque");

//     check("coifile", "COI Document");
//     check("moafile", "MOA Document");
//     check("aoafile", "AOA Document");
//     check("brfile", "Board Resolution");
//     check("udyamfile", "Udyam Certificate");
//     check("gstinfile", "GST Certificate");
//     check("businesspanfile", "Business PAN Document");
//     check("bofile", "Beneficial Owner List");
//     check("rentfile", "Rent Agreement");
//     check("annexurebfile", "Annexure B");

//     /* ================= SIGNATORY 2 DOC ================= */

//     check("aadhaaradnfile", "Director Aadhaar Doc");
//     check("personalpanadnfile", "Director PAN Doc");
//     check("signatoryphotoadnfile", "Director Photo");
//     check("signatorysignadnfile", "Director Signature");
//     check("addressadnfile", "Director Address");

//     /* ================= ANNEXURE ================= */

//     check("totalvolume", "Total Volume");
//     check("numberofusers", "Number of Users");
//     check("sixmonthprojectionamount", "6 Month Projection Amount");
//     check("sixmonthprojectionuser", "6 Month Projection Users");
//     check("numoftransactions", "Transactions Count");
//     check("disbursedamount", "Disbursed Amount");
//     check("mintransaction", "Min Transaction");
//     check("maxtransaction", "Max Transaction");
//     check("thresholdlimit", "Threshold Limit");

//     return [...new Set(errors)];
// }

// bank account


// document.addEventListener("DOMContentLoaded", function () {

//     loadKycPreview();

// });

async function loadKycPreview() {

    let appId = document.getElementById("application_id").value;

    try {

        let res = await fetch("ajax/fetch_kyc_preview.php", {
            method: "POST",
            headers: {
                "Content-Type": "application/x-www-form-urlencoded"
            },
            body: "id=" + appId
        });

        let response = await res.json();

        if (response.status !== "success") {
            console.log("❌ Error loading preview");
            return false;
        }

        let data = response.data;

        // console.log("🔥 FINAL DB DATA:", data);

        // ⭐ IMPORTANT (merge safe)
        kycData = { ...kycData, ...data };

        // console.log("FINAL DATA:", kycData);

        /* ================= DATE ================= */
        let doi = data.doi;
        if (doi) {
            let d = new Date(doi);
            let formattedDate = d.toLocaleDateString('en-GB', {
                day: 'numeric',
                month: 'short',
                year: 'numeric'
            });
            document.getElementById("doivalue").innerText = formattedDate;
        } else {
            document.getElementById("doivalue").innerText = "-";
        }



        let dob = data.dob_auth1;

        if (dob && dob.includes("/")) {

            let parts = dob.split("/"); // [dd, mm, yyyy]

            let formatted = new Date(parts[2], parts[1] - 1, parts[0])
                .toLocaleDateString("en-GB", {
                    day: "2-digit",
                    month: "short",
                    year: "numeric"
                });

            document.getElementById("dob_auth1value").innerText = formatted;

        } else {

            document.getElementById("dob_auth1value").innerText = "-";
        }


        let dob2 = data.dob_auth2;

        if (dob2 && dob2.includes("/")) {

            let parts = dob2.split("/"); // [dd, mm, yyyy]

            let formatted = new Date(parts[2], parts[1] - 1, parts[0])
                .toLocaleDateString("en-GB", {
                    day: "2-digit",
                    month: "short",
                    year: "numeric"
                });

            document.getElementById("dob_auth2value").innerText = formatted;

        } else {

            document.getElementById("dob_auth2value").innerText = "-";
        }

        /* ================= BUSINESS ================= */
        document.getElementById("businessnamevalue").innerText = data.businessname || "-";
        document.getElementById("entityvalue").innerText = data.entity || "-";
        document.getElementById("nobvalue").innerText = data.nob || "-";
        document.getElementById("businesscategoryvalue").innerText = data.businesscategory || "-";
        document.getElementById("businesssubcategoryvalue").innerText = data.businesssubcategory || "-";
        document.getElementById("gstinvalue").innerText = data.gstin || "-";
        document.getElementById("businesspanvalue").innerText = data.pan || "-";
        document.getElementById("business_pan_namevalue").innerText = data.business_pan_name || "-";
        document.getElementById("registeredbsuinessvalue").innerText = data.registeredbsuiness || "-";
        document.getElementById("operatingaddressvalue").innerText = data.operatingaddress || "-";
        document.getElementById("urlvalue").innerText = data.url || "-";
        document.getElementById("applicantnamevalue").innerText = data.applicantname || "-";
        document.getElementById("businessnumbervalue").innerText = data.businessnumber || "-";
        document.getElementById("supportemailvalue").innerText = data.supportemail || "-";
        document.getElementById("appurl1value").innerText = data.appurl1 || "-";
        document.getElementById("appurl2value").innerText = data.appurl2 || "-";
        document.getElementById("otherurlvalue").innerText = data.otherurl || "-";

        /* ================= SIGNATORY 1 ================= */
        document.getElementById("fullnamevalue").innerText = data.fullname || "-";
        document.getElementById("designationvalue").innerText = data.designation || "-";
        document.getElementById("numbervalue").innerText = data.number || "-";
        document.getElementById("personalemailvalue").innerText = data.personalemail || "-";
        document.getElementById("aadhaarnumbervalue").innerText = data.aadhaarnumber || "-";
        // document.getElementById("dob_auth1value").innerText = data.dob_auth1 || "-";
        document.getElementById("pannumbervalue").innerText = data.pannumber || "-";
        document.getElementById("address_auth1value").innerText = data.address_auth1 || "-";

        /* ================= SIGNATORY 2 ================= */
        document.getElementById("fullnameadnvalue").innerText = data.fullnameadn || "-";
        document.getElementById("designationadnvalue").innerText = data.designationadn || "-";
        document.getElementById("numberadnvalue").innerText = data.numberadn || "-";
        document.getElementById("personalemailadnvalue").innerText = data.personalemailadn || "-";
        document.getElementById("aadhaarnumberadnvalue").innerText = data.aadhaarnumberadn || "-";
        // document.getElementById("dob_auth2value").innerText = data.dob_auth2 || "-";
        document.getElementById("pannumberadnvalue").innerText = data.pannumberadn || "-";
        document.getElementById("address_auth2value").innerText = data.address_auth2 || "-";

        /* ================= BANK ================= */
        document.getElementById("accountnamevalue").innerText = data.accountname || "-";
        document.getElementById("banknamevalue").innerText = data.bankname || "-";
        document.getElementById("branchnamevalue").innerText = data.branchname || "-";
        document.getElementById("accountnumbervalue").innerText = data.accountnumber || "-";
        document.getElementById("ifsccodevalue").innerText = data.ifsccode || "-";
        document.getElementById("accounttypevalue").innerText = data.accounttype || "-";

        /* ================= ANNEXURE ================= */
        document.getElementById("totalvolumevalue").innerText = data.totalvolume || "-";
        document.getElementById("numberofusersvalue").innerText = data.numberofusers || "-";
        document.getElementById("sixmonthprojectionamountvalue").innerText = data.sixmonthprojectionamount || "-";
        document.getElementById("sixmonthprojectionuservalue").innerText = data.sixmonthprojectionuser || "-";
        document.getElementById("numoftransactionsvalue").innerText = data.numoftransactions || "-";
        document.getElementById("disbursedamountvalue").innerText = data.disbursedamount || "-";
        document.getElementById("mintransactionvalue").innerText = data.mintransaction || "-";
        document.getElementById("maxtransactionvalue").innerText = data.maxtransaction || "-";
        document.getElementById("thresholdlimitvalue").innerText = data.thresholdlimit || "-";
        document.getElementById("placevalue").innerText = data.place || "-";

        document.getElementById("preview_pannumber").innerText = data.pannumber || "-";
        document.getElementById("preview_applicantname").innerText = data.applicantname || "-";
        document.getElementById("preview_aadhaarnumber").innerText = data.aadhaarnumber || "-";


        /* ================= FILE PREVIEW ================= */
        loadFilePreview("aadhaarpreview_file", data.aadhaarfile);
        loadFilePreview("panpreview_file", data.personalpanfile);
        loadFilePreview("photographpreview_file", data.photograph);
        loadFilePreview("signatorysignfilepreview_file", data.signatorysignfile);
        loadFilePreview("addressfilepreview_file", data.addressfile);
        loadFilePreview("cancelledchequefile_file", data.cancelledchequefile);

        loadFilePreview("aadhaaradnfilepreview_file", data.aadhaaradnfile);
        loadFilePreview("personalpanadnfilepreview_file", data.personalpanadnfile);
        loadFilePreview("signatoryphotoadnfilepreview_file", data.signatoryphotoadnfile);
        loadFilePreview("signatorysignadnfilepreview_file", data.signatorysignadnfile);
        loadFilePreview("addressadnfilepreview_file", data.addressadnfile);

        loadFilePreview("coifilepreview_file", data.coifile);
        loadFilePreview("moafilepreview_file", data.moafile);
        loadFilePreview("aoafilepreview_file", data.aoafile);
        loadFilePreview("brfilepreview_file", data.brfile);
        loadFilePreview("udyamfilepreview_file", data.udyamfile);
        loadFilePreview("gstinfilepreview_file", data.gstinfile);
        loadFilePreview("businesspanfile_file", data.businesspanfile);
        loadFilePreview("bofilepreview_file", data.bofile);
        loadFilePreview("rentfilepreview_file", data.rentfile);
        loadFilePreview("annexurebfilepreview_file", data.annexurebfile);
        loadFilePreview("trustdeedfilepreview_file", data.trustdeedfile);


        loadFilePreview("signphoto1_file", data.photograph);
        loadFilePreview("sign1_file", data.signatorysignfile);
        loadFilePreview("signphoto2_file", data.signatoryphotoadnfile);
        loadFilePreview("sign2_file", data.signatorysignadnfile);

        loadFilePreview("preview_panfile", data.personalpanfile);
        loadFilePreview("preview_aadhaarfile", data.aadhaarfile);
        loadFilePreview("preview_addressfile", data.addressfile);
        loadFilePreview("preview_photo", data.photograph);
        loadFilePreview("preview_signature", data.signatorysignfile);

        return true;

    } catch (err) {

        // console.error("❌ loadKycPreview error:", err);
        return false;

    }
}


/* FILE PREVIEW */

function loadFilePreview(container, file) {

    let el = document.getElementById(container)
    // console.log(el)
    // console.log(container)
    // console.log(file)

    if (!el) return

    if (!file || file.trim() == "") {
        el.innerHTML = "<span style='color:#888'>No file uploaded</span>"
        return
    }

    let ext = file.split('.').pop().toLowerCase()

    /* IMAGE */

    if (ext == "jpg" || ext == "jpeg" || ext == "png" || ext == "webp") {

        el.innerHTML = `
<img src="${file}"
style="border:1px solid #ddd;border-radius:6px">
`

        // el.innerHTML = 'hellpow'

    }

    /* PDF */

    else if (ext == "pdf") {

        el.innerHTML = `
<iframe src="${file}"
width="280"
height="220"
style="border:1px solid #ddd;border-radius:6px">
</iframe>
<br>
<a href="${file}" target="_blank">Open PDF</a>
`

    }

    /* OTHER FILE */

    else {

        el.innerHTML = `
<a href="${file}" target="_blank">
View Document
</a>
`

    }

}


// geolocation
function getLocation() {



    const btn = document.getElementById("fetchPlaceBtn");
    const placeInput = document.getElementById("placefield"); // input field
    const placeLabel = document.getElementById("placevalue"); // label/span

    // 🔥 clear old msg
    showLocationMsg("", "success");
    document.getElementById("locationMsg").classList.add("d-none");

    let originalText = btn.innerHTML;

    btn.innerHTML = `Fetching <span class="spinner-border spinner-border-sm"></span>`;
    btn.disabled = true;

    if (!navigator.geolocation) {
        placeInput.value = "Geolocation not supported";
        if (placeLabel) placeLabel.innerText = "Geolocation not supported";
        return;
    }

    placeInput.value = "Fetching location...";
    if (placeLabel) placeLabel.innerText = "Fetching location...";

    navigator.geolocation.getCurrentPosition(
        async function (position) {

            const lat = position.coords.latitude;
            const lon = position.coords.longitude;

            try {
                const res = await fetch(`https://nominatim.openstreetmap.org/reverse?format=json&lat=${lat}&lon=${lon}`);
                const data = await res.json();

                const addr = data.address;

                const fullPlace = [
                    addr.city,
                    addr.town,
                    addr.village,
                    addr.suburb,
                    addr.state,
                    addr.country
                ].filter(Boolean).join(", ");

                // ✅ input me set
                placeInput.value = fullPlace;
                showLocationMsg("Location fetched successfully", "success");

                // ✅ label me bhi set
                placeLabel.innerHTML = fullPlace;

            } catch (err) {
                placeInput.value = "Location fetch failed";
                if (placeLabel) placeLabel.innerText = "Location fetch failed";
                showLocationMsg(" Failed to fetch location");
            }
            btn.innerHTML = originalText;
            btn.disabled = false;

        },
        function (error) {
            placeInput.value = "Permission denied";
            if (placeLabel) placeLabel.innerText = "Permission denied";
            placeInput.value = "";
            if (placeLabel) placeLabel.innerText = "";
            btn.innerHTML = originalText;
            btn.disabled = false;
            showLocationMsg(
                " Permission denied. Please allow location from browser settings."
            );
        }
    );
}

function showLocationMsg(msg, type = "error") {

    let box = document.getElementById("locationMsg");

    box.classList.remove("d-none");

    box.className = "mt-2 small"; // reset

    if (type === "error") {
        box.classList.add("text-danger");
    } else {
        box.classList.add("text-success");
    }

    box.innerText = msg;
}
