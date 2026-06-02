// Flow

/* ================================
ENTITY BASED FLOW MAP
================================ */

const flowMap = {

    "Proprietorship": [
        1, 2, 3, 4, 5, 6, 7, 8,
        9, 10, 11, 12, 13,
        14, 15, 16, 17, 18,
        19, 20,
        36, 37, 38, 39
    ],

    "Partnership": [
        1, 2, 3, 4, 5, 6, 7, 8,
        11, 12, 13,
        14, 15, 16, 17, 18,
        19, 20,
        27, 28,
        36, 37, 38, 39
    ],

    "LLP": [
        1, 2, 3, 4, 5, 6, 7, 8,
        21, 22, 23, 24, 25,
        14, 15, 16, 17, 18,
        19, 20,
        27, 28, 29,
        36, 37, 38, 39
    ],

    "Pvt. Ltd.": [
        1, 2, 3, 4, 5, 6, 7, 8,
        21, 22, 23, 24, 25,
        40, 41, 42, 43, 44,
        45, 46, 47, 48,
        49, 50, 51, 52, 53,
        14, 15, 16, 17, 18,
        19, 20,
        27, 28,
        29, 30, 31, 32,
        36, 37, 38, 39
    ],

    "Public Ltd.": [
        1, 2, 3, 4, 5, 6, 7, 8,
        21, 22, 23, 24, 25,
        40, 41, 42, 43, 44,
        45, 46, 47, 48,
        49, 50, 51, 52, 53,
        14, 15, 16, 17, 18,
        19, 20,
        27, 28,
        29, 30, 31, 32,
        36, 37, 38, 39
    ]

}

// Flow step JS ///

function goNext(currentStep) {

    /* steps before entity selection */

    if (currentStep < 8) {
        nextStepUI(currentStep + 1)
        return
    }

    /* entity based flow */

    let entity = document.getElementById("entity").value

    if (!entity) {
        alert("Please select business type")
        return
    }

    let flow = flowMap[entity]

    let index = flow.indexOf(currentStep)

    let nextStep = flow[index + 1]

    if (nextStep) {
        nextStepUI(nextStep)
    }

}

// Flow for previous steps ////
function goPrev(currentStep) {

    if (currentStep <= 8) {
        nextStepUI(currentStep - 1)
        return
    }

    let entity = document.getElementById("entity").value

    let flow = flowMap[entity]

    let index = flow.indexOf(currentStep)

    let prevStep = flow[index - 1]

    if (prevStep) {
        nextStepUI(prevStep)
    }

}


// /////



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
                nextStepUI(nextStep)
            } else {
                alert(data.message)
            }
        })

    updatePreview(field, value)
}

function nextStepUI(step) {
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

    document.querySelectorAll(".step-section")
        .forEach(el => el.classList.remove("active"))
    document.getElementById("step" + step)
        .classList.add("active")
    window.scrollTo(0, 0)

}

function goBack(step) {
    nextStepUI(step)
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
                nextStepUI(3)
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
function selectEntity(btn, value, nextStep) {
    /* set entity value */
    document.getElementById("entity").value = value;
    /* active state */
    document.querySelectorAll(".biz-btn")
        .forEach(el => el.classList.remove("active"));
    btn.classList.add("active");
    /* application id */
    let application_id = document.getElementById("application_id").value;
    /* save in db */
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
                /* step logic */
                if (value === "Proprietorship") {
                    nextStepUI(9);
                } else {
                    nextStepUI(nextStep);
                }
            } else {
                alert(data.message);
            }
        });
}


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
        nextStepUI(10);
        loadPanPreview();   // ← yaha call
        window.scrollTo(0, 0);
    }
    else if (entity === "Partnership" || entity === "LLP") {
        nextStepUI(11);
        window.scrollTo(0, 0);
    }
    else {
        nextStepUI(12);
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
                nextStepUI(11);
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
                    nextStepUI(13);
                    renderCategories();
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

function loadSubCategories() {
    let cat = document.getElementById("businesscategory").value;
    if (!cat) return;
    fetch("ajax/get_subcategories.php", { method: "POST", headers: { "Content-Type": "application/x-www-form-urlencoded" }, body: "category=" + cat })
        .then(res => res.text())
        .then(data => {
            let sub = document.getElementById("businesssubcategory");
            sub.innerHTML = '<option value="">Select Sub Category</option>' + data;
            document.getElementById("subcategory-wrapper").style.display = "block";
            let saved = "<?= $appData['businesssubcategory']?>";
            if (saved) sub.value = saved;
        });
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
                nextStepUI(5);   // next step open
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
                nextStepUI(6);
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
        .then(() => nextStepUI(14));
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
            } else {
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
/* small helper — show a status pill below the IFSC input */
function _ifscStatus(state, text) {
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

/* re-entrancy guard — don't fire two parallel fetches for the same code */
let _ifscPending = "";

function fetchIFSC(input) {
    let ifsc = input.value.trim().toUpperCase();
    document.getElementById("ifsccode").value = ifsc;
    if (ifsc.length !== 11) {
        _ifscStatus("err", "Invalid IFSC format");
        return;
    }
    if (_ifscPending === ifsc) return;   /* already fetching this code */
    _ifscPending = ifsc;

    _ifscStatus("loading", "Fetching bank details…");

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
            bank.value   = (data.BANK   || '').toString().toUpperCase();
            branch.value = (data.BRANCH || '').toString().toUpperCase();
            _ifscStatus("ok", "Bank detected · " + (bank.value || "—"));
            /* auto save */
            saveField(document.getElementById("ifsccode"));
            saveField(bank);
            saveField(branch);
        })
        .catch(err => {
            _ifscStatus("err", "Could not fetch bank details — check the IFSC code");
        })
        .finally(() => { _ifscPending = ""; });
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
                nextStepUI(nextStep);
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
                nextStepUI(14);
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
                nextStepUI(45);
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
                nextStepUI(47);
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
                nextStepUI(49)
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
                nextStepUI(55);
            } else {
                alert(data.message);
            }
        });
}


