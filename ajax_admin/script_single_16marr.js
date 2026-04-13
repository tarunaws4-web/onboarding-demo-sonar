// Flow


window.addEventListener("load", function () {

    setTimeout(function () {

        document.getElementById("splashScreen").style.opacity = "0"

        setTimeout(() => {
            document.getElementById("splashScreen").style.display = "none"
        }, 400)

    }, 2000)

})

/* ================================
ENTITY BASED FLOW MAP
================================ */

// let currentStep = 1;   // global step tracker

document.addEventListener("DOMContentLoaded", function () {



    setTimeout(() => {

        let name = document.getElementById("applicantname")?.value
        let stepInput = document.getElementById("saved_step")

        if (name) {
            updateApplicantName(name)
        }

        if (!stepInput) return

        let step = parseInt(stepInput.value)

        if (!step) return

        console.log("Resume step:", step)

        updateSidebar(step)
        nextStepUI(step)

    }, 500)

})

window.addEventListener("DOMContentLoaded", function () {
    loadEntityDocuments();
});


const flowMap = {




    /* =========================================================
    PROPRIETORSHIP
    ========================================================= */

    "Proprietorship": [

        /* BUSINESS */

        8, // Business Entity

        13, // Business Category

        // 5, // Website / App

        24, // Registered Address & // Operating Address


        /* SIGNATORY 1 */
        1, // Email
        2, // Email OTP

        3, // Phone
        4, // Phone OTP

        9, // Personal PAN
        10, // PAN Verify
        15, // PAN Upload

        6, // Name

        11, // Aadhaar
        12, // Aadhaar OTP
        14, // Aadhaar Upload

        // 16, // Address Proof
        17, // Photograph
        // 18, // Signature


        /* PREVIEW */

        7, // Review

        /* BANK */

        19, // Bank Details
        20, // Cancelled Cheque

        /* DOCUMENTS */

        33, // Udyam Certificate
        35, // Rent Agreement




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

        27, 57, 28,

        21, 22, 26,
        // 23, // doi

        13,

        // 5, 

        24,


        /* SIGNATORY 1 */

        1, 2,
        3, 4,
        9, 10, 15,

        6,

        11, 12, 14,

        // 16, 
        17,
        // 18,


        7,


        /* SIGNATORY 2 */

        41, // Phone
        43, // Email

        45, // PAN
        46, // PAN Verify
        49, // PAN Upload

        40, // Name

        47, // Aadhaar
        48, // Aadhaar OTP
        50, // Aadhaar Upload

        52, // Photo & signature
        // 53, // Signature

        /* BANK */

        19, 20,

        /* DOCUMENTS */

        32, // Board Resolution
        34, // BO List
        35, // Rent Agreement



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

        27, 57, 28,

        21, 22, 26,
        // 23, // doi

        13,

        // 5,

        24,


        /* SIGNATORY 1 */
        1, 2,
        3, 4,

        9, 10, 15,

        6,

        11, 12, 14,

        // 16, 
        17,
        // 18,


        7,


        /* SIGNATORY 2 */

        41,
        43,

        45, 46, 49,

        40,

        47, 48, 50,

        52,
        // 53,
        /* BANK */

        19, 20,

        /* DOCUMENTS */

        29, // COI
        30, // MOA
        31, // AOA
        34, // BO
        35, // Rent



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

        27, 57, 28,

        21, 22, 26,
        // 23, // doi

        13,

        // 5,

        24,


        /* SIGNATORY 1 */
        1, 2,
        3, 4,

        9, 10, 15,

        6,

        11, 12, 14,

        // 16, 
        17,
        // 18,


        7,


        /* SIGNATORY 2 */

        41,
        43,

        45, 46, 49,

        40,

        47, 48, 50,

        52,
        // 53,

        /* BANK */

        19, 20,

        /* DOCUMENTS */

        29, // COI
        30, // MOA
        31, // AOA
        32, // Board Resolution
        34, // BO
        35, // Rent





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

        27, 57, 28,

        21, 22, 26,
        // 23, // doi

        13,

        // 5,

        24,


        /* SIGNATORY 1 */
        1, 2,
        3, 4,

        9, 10, 15,

        6,

        11, 12, 14,

        // 16, 
        17,
        // 18,


        7,


        /* SIGNATORY 2 */

        41,
        43,

        45, 46, 49,

        40,

        47, 48, 50,

        52,
        // 53,

        /* DOCUMENTS */

        29,
        30,
        31,
        32,
        34,
        35,

        /* BANK */

        19, 20,





        /* DECLARATION */

        36, 37, 38, 39,


        /* FINAL */

        55, 56

    ]

}

// Flow step JS ///

function goNext(currentStep) {

    /* always go to step 8 from step 7 */

    // if (currentStep === 7) {
    //     nextStepUI(8)
    //     return
    // }

    /* steps before entity selection */
    // if (currentStep < 4) {
    //     nextStepUI(currentStep + 1)
    //     return
    // }


    let entity = document.getElementById("entity").value
    // console.log(entity);
    if (!entity) {
        alert("Please select business type")
        return
    }
    let flow = flowMap[entity]
    let index = flow.indexOf(currentStep)

    if (index === -1) {
        console.warn("Step not in flow:", currentStep)
        return
    }

    let nextStep = flow[index + 1]
    //     console.log("Current:", currentStep)
    // console.log("Flow:", flow)
    // console.log("Index:", index)
    // console.log("Next:", nextStep)

    if (nextStep) {
        nextStepUI(nextStep);
        updateSidebar(nextStep);
        loadKycPreview();
        saveFlowStep(nextStep);
    }

    /* PREVIEW LOAD ONLY ON STEP 55 */

    if (nextStep == 55) {
        // loadKycPreview()
    }


}

// 



// Flow for previous steps ////
function goPrev(currentStep) {

    if (currentStep <= 4) {
        nextStepUI(currentStep - 1)
        return
    }
    let entity = document.getElementById("entity").value
    let flow = flowMap[entity]
    let index = flow.indexOf(currentStep)
    let prevStep = flow[index - 1]
    if (prevStep) {
        nextStepUI(prevStep)
        updateSidebar(prevStep)
    }
}


// Essentials Function need to run onload/////
document.addEventListener("DOMContentLoaded", function () {

    toggleSignatoryStep();

});

// ////


function saveAndNext(currentStep, nextStep) {

    let stepDiv = document.getElementById("step" + currentStep);
    /* FIX */
    let input = stepDiv.querySelector("input, select, textarea");
    if (!input) {
        console.error("No input/select found in step:", currentStep);
        return;
    }
    let field = input.id;   // ✅ id ko field bana diya
    let value = input.value;
    let application_id = document.getElementById("application_id").value;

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

                goNext(currentStep)

            } else {
                alert(data.message)
            }

        })

    updatePreview(field, value)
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


function nextStepUI(step, updateProg = true) {
    const nxttab = document.getElementById("step" + step)

    if (step == 10) {
        fetchPanName();
    }

    if (step == 22) {
        fetchGSTInfo();
    }

    if (step == 42) {
        sendAuth2Otp();
    }

    if (step == 44) {
        sendAuth2EmailOtp();
    }

    if (step == 46) { // pan fetch auth2
        savePanAdnAndNext();
    }
    if (step == 48) {
        sendAadhaarAdnOtp();
    }

    currentStep = step;   // ⭐ ye line important hai

    document.querySelectorAll(".step-section")
        .forEach(el => el.classList.remove("active"))

    document.getElementById("step" + step)
        .classList.add("active")

    updateProgress(step)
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
    input.addEventListener("input", function () {
        if (this.value.length === 1) {
            if (otpInputs[index + 1]) {
                otpInputs[index + 1].focus()
            }
        }
    })
    input.addEventListener("keydown", function (e) {
        if (e.key === "Backspace" && this.value === "") {
            if (otpInputs[index - 1]) {
                otpInputs[index - 1].focus()
            }
        }
    })
})

// collect otp value
function getOTP() {
    let otp = "";
    document.querySelectorAll(".otp-input").forEach(input => {
        otp += input.value
    })
    return otp
}

// verify otp
function verifyOTP() {
    let otp = getOTP()
    let application_id =
        document.getElementById("application_id").value
    fetch("ajax/verify_otp.php", {
        method: "POST",
        headers: {
            "Content-Type": "application/x-www-form-urlencoded"
        },
        body:
            "application_id=" + application_id +
            "&otp=" + otp
    })
        .then(res => res.json())
        .then(data => {
            if (data.status === "success") {
                goNext(2)
            } else {
                alert("Invalid OTP")
            }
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

                toggleSignatoryStep()

                goNext(step)

            } else {
                alert(data.message)
            }

        })

}

// reload entity on window load
document.addEventListener("DOMContentLoaded", function () {
    let savedEntity = localStorage.getItem("entity")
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

    let pan = document.getElementById("pannumber");
    let field = pan.id;
    let value = pan.value;
    let application_id = document.getElementById("application_id").value;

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
                updatePreview(field, value);
                openNextStepFromEntity();
            } else {
                alert(data.message)
            }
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
            "&field=businessname" +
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
function verifyAadhaarOTP() {
    let otp = "";
    document.querySelectorAll(".otp-inputaadhaar").forEach(i => {
        otp += i.value.trim();
    });
    console.log("OTP:", otp);
    fetch("ajax/verify_aadhaar_otp.php", {
        method: "POST",
        headers: {
            "Content-Type": "application/x-www-form-urlencoded"
        },
        body: "otp=" + encodeURIComponent(otp)
    })
        .then(res => res.text())
        .then(data => {
            console.log("SERVER:", data);
            try {
                data = JSON.parse(data);
                if (data.status === "success") {
                    // renderCategories();
                    goNext(12);
                    clearOTP(".otp-inputaadhaar")

                } else {
                    alert(data.message);
                }
            } catch (e) {
                console.error("Invalid JSON:", data);
            }
        });
}

// aut move aadhaar otp

document.querySelectorAll(".otp-inputaadhaar").forEach((input, index, arr) => {
    input.addEventListener("input", function () {
        if (this.value.length === 1 && arr[index + 1]) {
            arr[index + 1].focus();
        }
    });
    input.addEventListener("keydown", function (e) {
        if (e.key === "Backspace" && !this.value && arr[index - 1]) {
            arr[index - 1].focus();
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

// function loadSubCategories() {
//     let category = document.getElementById("businesscategory").value;
//     let subSelect = document.getElementById("businesssubcategory");
//     subSelect.innerHTML = '<option value="">Select Sub-Category</option>';
//     if (!subCategoryMap[category]) return;
//     subCategoryMap[category].forEach(sub => {
//         let opt = document.createElement("option");
//         opt.value = sub;
//         opt.textContent = sub;
//         subSelect.appendChild(opt);
//     });
// }

document.addEventListener("DOMContentLoaded", function () {
    let cat = document.getElementById("businesscategory").value;
    if (cat) loadSubCategories();
});

// function loadSubCategories() {
//     let cat = document.getElementById("businesscategory").value;
//     if (!cat) return;
//     fetch("ajax/get_subcategories.php", { method: "POST", headers: { "Content-Type": "application/x-www-form-urlencoded" }, body: "category=" + cat })
//         .then(res => res.text())
//         .then(data => {
//             let sub = document.getElementById("businesssubcategory");
//             sub.innerHTML = '<option value="">Select Sub Category</option>' + data;
//             document.getElementById("subcategory-wrapper").style.display = "block";
//             let saved = "<?= $appData['businesssubcategory']?>";
//             if (saved) sub.value = saved;
//         });
// }

function loadSubCategories() {

    let category = document.getElementById("businesscategory").value
    let sub = document.getElementById("businesssubcategory")

    sub.innerHTML = '<option value="">Select Sub Category</option>'

    if (!businessMap[category]) return

    businessMap[category].forEach(item => {

        let opt = document.createElement("option")

        opt.value = item
        opt.textContent = item

        sub.appendChild(opt)

    })

    document.getElementById("subcategory-wrapper").style.display = "block"

}


function verifyphoneOTP() {

    let otp = "";
    document.querySelectorAll(".otp-phoneinput").forEach(i => {
        otp += i.value.trim();
    });
    if (otp.length !== 6) {
        alert("Please enter valid 6 digit OTP");
        return;
    }
    fetch("ajax/verify_phone_otp.php", {
        method: "POST",
        headers: {
            "Content-Type": "application/x-www-form-urlencoded"
        },
        body: "otp=" + encodeURIComponent(otp)
    })
        .then(res => res.json())
        .then(data => {
            if (data.status === "success") {
                goNext(4);   // next step open
                clearOTP(".otp-phoneinput")
            } else {
                alert(data.message || "Invalid OTP");
            }
        })
        .catch(err => {
            console.error(err);
            alert("OTP verification failed");
        });
}


// auto move
document.querySelectorAll(".otp-phoneinput").forEach((input, index, arr) => {
    input.addEventListener("input", function () {
        this.value = this.value.replace(/[^0-9]/g, '');
        if (this.value.length === 1 && arr[index + 1]) {
            arr[index + 1].focus();
        }
    });
    input.addEventListener("keydown", function (e) {
        if (e.key === "Backspace" && !this.value && arr[index - 1]) {
            arr[index - 1].focus();
        }
    });
});

// send phone otp - need to add later

function sendPhoneOTP() {
    let phone = document.getElementById("businessnumber").value;
    fetch("ajax/send_phone_otp.php", {
        method: "POST",
        headers: {
            "Content-Type": "application/x-www-form-urlencoded"
        },
        body: "phone=" + phone
    });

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

function previewAndUpload(input, previewId, field) {
    let file = input.files[0];
    if (!file) return;
    let preview = document.getElementById(previewId);
    let ext = file.name.split('.').pop().toLowerCase();
    /* preview */
    if (['jpg', 'jpeg', 'png', 'webp'].includes(ext)) {
        let url = URL.createObjectURL(file);
        preview.innerHTML =
            '<img src="' + url + '">' +
            '<div>' + file.name + '</div>';
    } else {
        preview.innerHTML =
            '<div>📄 ' + file.name + '</div>';
    }
    /* upload */
    let id = document.getElementById("application_id").value;
    let fd = new FormData();
    fd.append("application_id", id);
    fd.append(field, file);
    fetch("ajax/upload_document.php", {
        method: "POST",
        body: fd
    })
        .then(res => res.json())
        .then(data => {
            if (data.status === "success") {
                document.getElementById("AadhaarMsg").innerHTML =
                    '<span class="text-success">Document uploaded successfully</span>';
                if (data.files.personalpanfile)
                    updatePreviewFile("preview_panfile", data.files.personalpanfile)

                if (data.files.aadhaarfile)
                    updatePreviewFile("preview_aadhaarfile", data.files.aadhaarfile)

                if (data.files.addressfile)
                    updatePreviewFile("preview_addressfile", data.files.addressfile)

                if (data.files.photograph)
                    updatePreviewFile("preview_photo", data.files.photograph)

                if (data.files.signatorysignfile)
                    updatePreviewFile("preview_signature", data.files.signatorysignfile)


            } else {
                document.getElementById("AadhaarMsg").innerText = data.message;
            }

        })
        .catch(err => {
            console.error(err);
            document.getElementById("AadhaarMsg").innerText = "Upload failed";
        });
}


// fetch IFSC Code
function fetchIFSC(input) {
    let ifsc = input.value.trim().toUpperCase();
    document.getElementById("ifsccode").value = ifsc;
    if (ifsc.length !== 11) {
        document.getElementById("ifscerror").innerText = "Invalid IFSC format";
        return;
    }
    fetch("https://ifsc.razorpay.com/" + ifsc)
        .then(res => {
            if (!res.ok) {
                throw new Error("Invalid IFSC");
            }
            return res.json();
        })
        .then(data => {
            let bank = document.getElementById("bankname");
            let branch = document.getElementById("branchname");
            bank.value = data.BANK;
            branch.value = data.BRANCH;
            /* clear error */
            document.getElementById("ifscerror").innerText = "";
            document.getElementById("ifscsuccess").innerText = "Bank detected";
            /* auto save */
            saveField(document.getElementById("ifsccode"));
            saveField(bank);
            saveField(branch);
        })
        .catch(err => {
            // console.log(err);
            // document.getElementById("ifscerror").innerText = "Invalid IFSC Code";
            document.getElementById("ifscsuccess").innerText = "";
        });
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
        console.log("Step not found:", step);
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

            console.log("SERVER RESPONSE:", data);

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

// send email otp

function sendAuth2EmailOtp() {
    let email = document.getElementById("personalemailadn").value;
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
            }
        });
}

// verify email otp
function sendAuth2EmailOtp() {
    let email = document.getElementById("personalemailadn").value;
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

// save pan & fetch
function savePanAdnAndNext() {
    let pan = document.getElementById("pannumberadn").value;
    let application_id = document.getElementById("application_id").value;
    fetch("ajax/fetch_pan_adn.php", {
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
                document.getElementById("preview_pan_adn_name").innerText = data.name;
                document.getElementById("preview_pan_adn_number").innerText = pan;
                // nextStepUI(46);
            } else {
                alert(data.message);
            }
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

// auto move
document.addEventListener("DOMContentLoaded", function () {
    let inputs = document.querySelectorAll(".otp-aadhaaradn");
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

// save business contact info
function saveBusinessContact() {
    let application_id = document.getElementById("application_id").value;
    let businessnumber = document.getElementById("businessnumber").value;
    let alternnumber = document.getElementById("alternnumber").value;
    let supportemail = document.getElementById("supportemail").value;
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

    let entity = document.getElementById("entity").value

    if (!entity) {
        alert("Please select business type first")
        nextStepUI(8)
        updateSidebar(8)
        return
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

// Final Submission
function submitFinal() {

    let terms = document.getElementById("termsCheckbox").checked
    let privacy = document.getElementById("privacyCheckbox").checked
    let marketing = document.getElementById("marketingCheckbox").checked
    let place = document.querySelector('[name="placevalue"]').value.trim()

    let errorBox = document.getElementById("submitErrorBox")

    errorBox.classList.add("d-none")
    errorBox.innerHTML = ""

    /* validation */

    if (!terms || !privacy || !marketing) {
        errorBox.innerHTML = "⚠️ Please accept all declarations before submitting."
        errorBox.classList.remove("d-none")
        return
    }

    if (place == "") {
        errorBox.innerHTML = "⚠️ Please enter Place before submitting."
        errorBox.classList.remove("d-none")
        return
    }

    let appId = document.getElementById("application_id").value

    fetch("ajax/final_submit.php", {
        method: "POST",
        headers: {
            "Content-Type": "application/x-www-form-urlencoded"
        },
        body: "application_id=" + appId + "&place=" + encodeURIComponent(place)
    })
        .then(res => res.json())
        .then(data => {

            if (data.status == "success") {

                goNext(55)

                setTimeout(() => {
                    celebrateSuccess()
                }, 300)

            }

        })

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

    let pan = document.getElementById("pan").value.trim()

    if (pan.length != 10) {
        alert("Enter valid PAN")
        return
    }

    fetch("ajax/fetch_business_pan.php", {
        method: "POST",
        headers: {
            "Content-Type": "application/x-www-form-urlencoded"
        },
        body: "pan=" + pan
    })
        .then(res => res.json())
        .then(data => {

            if (data.status == "success") {

                document.getElementById("preview_business_pan_name").innerText = data.name
                document.getElementById("preview_business_pan_number").innerText = pan

                nextStepUI(57)   // ⭐ step57 open

            } else {

                alert("PAN verification failed")

            }

        })

}
// confirm save business pan

function confirmBusinessPAN() {

    let application_id = document.getElementById("application_id").value
    let pan = document.getElementById("pan").value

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

                goNext(57)

            }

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

function updatePreviewFile(id, url) {

    let el = document.getElementById(id)

    if (!el) return

    let ext = url.split('.').pop().toLowerCase()

    if (ext == "jpg" || ext == "jpeg" || ext == "png" || ext == "webp") {

        el.innerHTML = `<img src="${url}" style="height:60px;border-radius:6px">`

    }

    else if (ext == "pdf") {

        el.innerHTML = `<a href="${url}" target="_blank">View Document</a>`

    }

    else {

        el.innerHTML = "Uploaded"

    }

}

// resume onboarding
function saveFlowStep(step) {

    let application_id = document.getElementById("application_id").value

    console.log("Saving Step:", step)
    console.log("Application:", application_id)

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
            console.log("Response:", data)
        })

}

// ////////

function saveBusinessDetails() {

    let application_id = document.getElementById("application_id").value;

    let businessname = document.getElementById("businessname").value;
    let gststatus = document.getElementById("gststatus").value;
    let doi = document.getElementById("doi").value;


    fetch("ajax/save_business_details.php", {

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

            // console.log("SERVER RESPONSE:", data);
            if (data.status === "success") {

                goNext(22)

            }
            else {

                alert(data.message)

            }

        })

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

// entity based document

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
        rent: false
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

    else if (entity === "LLP" || entity === "Pvt. Ltd.") {

        docs.coi = true;
        docs.moa = true;
        docs.aoa = true;
        docs.bo = true;
        docs.rent = true;

    }

    Object.keys(docs).forEach(function(d) {

        let el = document.getElementById("doc_" + d);
        if (!el) return;

        el.style.display = docs[d] ? "block" : "none";

    });

}