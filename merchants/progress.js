/* =====================================
🔥 REAL FLOW BASED PROGRESS (FINAL)
===================================== */

document.addEventListener("DOMContentLoaded", function () {

    if (typeof APP_DATA === "undefined") {
        console.warn("APP_DATA missing");
        return;
    }

    calculateProgress(APP_DATA);

});


/* =====================================
🔥 STEP COMPLETE CHECK
===================================== */

function isStepComplete(step, data) {

    let fields = stepFieldMap[step];

    // agar step ka koi field hi nahi → skip
    if (!fields || fields.length === 0) return true;

    for (let field of fields) {

        let val = data[field];

        if (
            val === undefined ||
            val === null ||
            val === "" ||
            val === "null"
        ) {
            return false;
        }
    }

    return true;
}


/* =====================================
🔥 MAIN PROGRESS CALCULATION
===================================== */

function calculateProgress(data) {

    let entity = data.entity;

    if (!entity || !flowMap[entity]) {
        console.warn("Invalid entity");
        return;
    }

    let flow = flowMap[entity];

    let completed = 0;

    flow.forEach(step => {

        // 🔥 FINAL SUBMIT HANDLE
        if (step == 55 || step == 56) {

            if (data.status === "submitted" || data.final_submit == "1") {
                completed++;
                return;
            }
        }

        if (isStepComplete(step, data)) {
            completed++;
        }

    });

    let percent = Math.round((completed / flow.length) * 100);

    // 🔥 FINAL OVERRIDE
    if (data.status === "submitted" || data.final_submit == "1") {
        percent = 100;
    }

    renderUI(percent, flow, data);

}


/* =====================================
🔥 UI UPDATE (STEP BASED)
===================================== */

function renderUI(percent, flow, data) {

    // % text
    let percentEl = document.querySelector(".progress-percent");
    if (percentEl) percentEl.innerText = percent + "%";

    // progress bar
    let fill = document.querySelector(".progress-fill");
    if (fill) fill.style.width = percent + "%";

    /* =====================================
    🔥 SECTION GROUPING (AUTO)
    ===================================== */

    let sectionMap = {
        "Business Details": [],
        "KYC Details": [],
        "Bank Details": [],
        "Documents": [],
        "Declarations": [],
        "Submit": []
    };

    flow.forEach(step => {

        if ([8,13,24,21,27].includes(step)) {
            sectionMap["Business Details"].push(step);
        }
        else if ([1,3,9,11,6,40,41,45,47].includes(step)) {
            sectionMap["KYC Details"].push(step);
        }
        else if ([19,20].includes(step)) {
            sectionMap["Bank Details"].push(step);
        }
        else if ([29,30,31,32,33,34,35].includes(step)) {
            sectionMap["Documents"].push(step);
        }
        else if ([36,37,38,39].includes(step)) {
            sectionMap["Declarations"].push(step);
        }
        else if ([55,56].includes(step)) {
            sectionMap["Submit"].push(step);
        }

    });

    /* =====================================
    🔥 SECTION STATUS
    ===================================== */

    let sectionStatus = {};

    Object.keys(sectionMap).forEach(section => {

        let steps = sectionMap[section];

        if (steps.length === 0) {
            sectionStatus[section] = false;
            return;
        }

        let done = steps.every(step => {

            if (step == 55 || step == 56) {
                return data.status === "submitted" || data.final_submit == "1";
            }

            return isStepComplete(step, data);

        });

        sectionStatus[section] = done;

    });

    /* =====================================
    🔥 UPDATE UI STEPS
    ===================================== */

    let stepEls = document.querySelectorAll(".progress-steps .step");

    stepEls.forEach(stepEl => {

        let name = stepEl.querySelector("small")?.innerText.trim();

        if (sectionStatus[name]) {
            stepEl.classList.add("done");
        } else {
            stepEl.classList.remove("done");
        }

    });

}