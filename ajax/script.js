// cancelled dialogue
function closeSaveDialog() {
    document.getElementById("saveDialog").style.display = "none";
    document.getElementById("saveDialogSignatory").style.display = "none";
    document.getElementById("saveDialogBank").style.display = "none";
    document.getElementById("saveDialogDocuments").style.display = "none";

}

// save business profile

function confirmSaveBusiness() {

    const errorBox = document.getElementById("formErrors");
    let empty = false;

    // check blank fields
    document.querySelectorAll("#test-vl-1 input, #test-vl-1 select").forEach(field => {

        if (field.type !== "file" && field.value.trim() === "") {
            empty = true;
        }

    });

    if (empty) {
        errorBox.innerHTML = "⚠ Please fill all the fields.";
        errorBox.classList.add("show");
        errorBox.scrollIntoView({
            behavior: "smooth",
            block: "center"
        });
        return;
    }


    // check invalid fields
    const invalidField = document.querySelector(".is-invalid");

    if (invalidField) {
        errorBox.innerHTML = "⚠ Please correct the highlighted fields.";
        errorBox.classList.add("show");
        invalidField.scrollIntoView({
            behavior: "smooth",
            block: "center"
        });
        invalidField.focus();
        return;

    }


    // all valid
    errorBox.classList.remove("show");

    document.getElementById("saveDialog").style.display = "flex";

}


function saveBusiness() {

    const formData = new FormData();

    formData.append("application_id", document.getElementById("application_id").value);


    // ALL BUSINESS DETAILS FIELDS

    formData.append("entity", document.querySelector('[name="entity"]').value);
    formData.append("gstin", document.querySelector('[name="gstin"]').value);
    formData.append("doi", document.querySelector('[name="doi"]').value);
    formData.append("nob", document.querySelector('[name="nob"]').value);

    formData.append("businesscategory", document.querySelector('[name="businesscategory"]').value);
    formData.append("businesssubcategory", document.querySelector('[name="businesssubcategory"]').value);

    formData.append("businessname", document.querySelector('[name="businessname"]').value);
    formData.append("pan", document.querySelector('[name="pan"]').value);

    formData.append("registeredbsuiness", document.querySelector('[name="registeredbsuiness"]').value);
    formData.append("operatingaddress", document.querySelector('[name="operatingaddress"]').value);

    formData.append("url", document.querySelector('[name="url"]').value);

    formData.append("applicantname", document.querySelector('[name="applicantname"]').value);

    formData.append("businessnumber", document.querySelector('[name="businessnumber"]').value);
    formData.append("alternnumber", document.querySelector('[name="alternnumber"]').value);

    formData.append("supportemail", document.querySelector('[name="supportemail"]').value);



    fetch("./ajax/save_business.php", {
        method: "POST",
        body: formData
    })
        .then(res => res.json())
        .then(data => {

            if (data.status === "success") {

                document.getElementById("saveDialog").style.display = "none";

                stepper3.next();

            } else {

                alert(data.message);

            }

        })
        .catch(err => {
            console.error(err);
        });

}

// authorized signatory

function confirmSaveSignatory() {
    const errorBox = document.getElementById("formErrors2");
    let empty = false;

    // check empty fields
    document.querySelectorAll("#test-vl-2 input").forEach(field => {

        if (field.value.trim() === "") {
            empty = true;
        }

    });

    if (empty) {
        errorBox.innerHTML = "⚠ Please fill all the fields.";
        errorBox.classList.add("show");
        errorBox.scrollIntoView({
            behavior: "smooth",
            block: "center"
        });

        return;
    }

    // invalid fields check
    const invalidField = document.querySelector("#test-vl-2 .is-invalid");
    if (invalidField) {
        errorBox.innerHTML = "⚠ Please correct the highlighted fields.";
        errorBox.classList.add("show");
        invalidField.focus();
        return;

    }

    // valid
    errorBox.classList.remove("show");
    document.getElementById("saveDialogSignatory").style.display = "flex";
}

function saveSignatory() {

    const formData = new FormData();
    formData.append("application_id", document.getElementById("application_id").value);


    // director 1
    formData.append("fullname", document.querySelector('[name="fullname"]').value);
    formData.append("designation", document.querySelector('[name="designation"]').value);
    formData.append("number", document.querySelector('[name="number"]').value);
    formData.append("personalemail", document.querySelector('[name="personalemail"]').value);
    formData.append("aadhaarnumber", document.querySelector('[name="aadhaarnumber"]').value);
    formData.append("pannumber", document.querySelector('[name="pannumber"]').value);


    // director 2
    formData.append("fullnameadn", document.querySelector('[name="fullnameadn"]').value);
    formData.append("designationadn", document.querySelector('[name="designationadn"]').value);
    formData.append("numberadn", document.querySelector('[name="numberadn"]').value);
    formData.append("personalemailadn", document.querySelector('[name="personalemailadn"]').value);
    formData.append("aadhaarnumberadn", document.querySelector('[name="aadhaarnumberadn"]').value);
    formData.append("pannumberadn", document.querySelector('[name="pannumberadn"]').value);


    fetch("./ajax/save_signatory.php", {
        method: "POST",
        body: formData
    })
        .then(res => res.json())
        .then(data => {

            if (data.status === "success") {
                document.getElementById("saveDialogSignatory").style.display = "none";
                stepper3.next();

            } else {

                alert(data.message);

            }

        })
        .catch(err => {
            console.error(err);
        });

}

// Bank Details

// ================= VALIDATE BANK STEP =================

function confirmSaveBank() {

    const errorBox = document.getElementById("formErrors3");

    let empty = false;

    // check normal fields
    document.querySelectorAll("#test-vl-3 input, #test-vl-3 select").forEach(field => {

        if (field.type !== "file" && field.value.trim() === "") {
            empty = true;
        }

    });

    // check cheque file
    const cheque = document.querySelector('[name="cancelledchequefile"]');

    if (!cheque.files.length) {
        empty = true;
    }

    if (empty) {

        errorBox.innerHTML = "⚠ Please fill all the fields.";
        errorBox.classList.add("show");

        return;

    }

    // invalid fields
    const invalidField = document.querySelector("#test-vl-3 .is-invalid");

    if (invalidField) {

        errorBox.innerHTML = "⚠ Please correct the highlighted fields.";
        errorBox.classList.add("show");

        invalidField.focus();

        return;

    }

    errorBox.classList.remove("show");

    document.getElementById("saveDialogBank").style.display = "flex";

}

// ================= SAVE BANK DETAILS =================

function saveBankDetails() {

    console.log("Saving bank details...");

    const formData = new FormData();

    formData.append("application_id", document.getElementById("application_id").value);

    formData.append("accountname", document.querySelector('[name="accountname"]').value);
    formData.append("ifsccode", document.querySelector('[name="ifsccode"]').value);
    formData.append("bankname", document.querySelector('[name="bankname"]').value);
    formData.append("branchname", document.querySelector('[name="branchname"]').value);
    formData.append("accountnumber", document.querySelector('[name="accountnumber"]').value);
    formData.append("accounttype", document.querySelector('[name="accounttype"]').value);


    // cancelled cheque
    const chequeFile = document.querySelector('[name="cancelledchequefile"]').files[0];

    if (chequeFile) {
        formData.append("cancelledchequefile", chequeFile);
    }


    fetch("ajax/save_bank.php", {
        method: "POST",
        body: formData
    })
        .then(res => res.text())
        .then(data => {

            console.log("SERVER RESPONSE:", data);

            try {
                data = JSON.parse(data);
            } catch (e) {
                console.error("Invalid JSON:", data);
                return;
            }

            if (data.status === "success") {

                document.getElementById("saveDialogBank").style.display = "none";

                stepper3.next();

            } else {

                alert(data.message);

            }

        })
        .catch(err => console.error(err));

}


// Documents upload
function confirmSaveDocuments() {

    const errorBox = document.getElementById("formErrors4");

    let empty = false;

    // check all file inputs
    document.querySelectorAll("#test-vl-4 input[type='file']").forEach(file => {

        if (!file.files.length) {
            empty = true;
        }

    });

    if (empty) {

        errorBox.innerHTML = "⚠ Please upload all required documents.";
        errorBox.classList.add("show");

        return;
    }

    errorBox.classList.remove("show");

    document.getElementById("saveDialogDocuments").style.display = "flex";

}

// save document
function saveDocuments() {

    const formData = new FormData();

    formData.append("application_id", document.getElementById("application_id").value);


    // collect all files
    document.querySelectorAll("#test-vl-4 input[type='file']").forEach(file => {

        if (file.files[0]) {
            formData.append(file.name, file.files[0]);
        }

    });


    fetch("ajax/save_documents.php", {

        method: "POST",
        body: formData

    })
        .then(res => res.json())
        .then(data => {

            if (data.status === "success") {

                document.getElementById("saveDialogDocuments").style.display = "none";

                stepper3.next();

            } else {

                alert(data.message);

            }

        })
        .catch(err => console.error(err));

}
// /////////---------

// resume step
window.addEventListener("DOMContentLoaded", function () {

    let step = document.body.dataset.step;

    if (!step) return;

    step = parseInt(step);

    if (step > 0) {

        setTimeout(function () {

            stepper3.to(step + 1);

        }, 200);

    }

});

// ----
