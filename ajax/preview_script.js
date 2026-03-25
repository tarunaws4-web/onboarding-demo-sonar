function validateStep(step) {

    /* STEP 1 EMAIL */

    if (step == 1) {

        let email = document.getElementById("personalemail").value.trim()

        if (email == "") {

            showError("personalemail-error", "Email is required")

            return false
        }

        hideError("personalemail-error")

    }


    /* STEP 3 PHONE */

    if (step == 3) {

        let phone = document.getElementById("number").value.trim()

        if (phone.length != 10) {

            showError("number-error", "Enter valid 10 digit mobile")

            return false
        }

        hideError("number-error")

    }


    /* STEP 6 NAME */

    if (step == 6) {

        let name = document.getElementById("applicantname").value.trim()

        if (name == "") {

            showError("applicantname-error", "Name is required")

            return false
        }

        hideError("applicantname-error")

    }


    /* STEP 9 PERSONAL PAN */

    if (step == 9) {

        let pan = document.getElementById("pannumber").value.trim()

        if (pan == "") {

            showError("pannumber-error", "PAN number required")

            return false
        }

        hideError("pannumber-error")

    }


    /* STEP 11 AADHAAR */

    if (step == 11) {

        let ad = document.getElementById("aadhaarnumber").value.trim()

        if (ad.length != 12) {

            showError("aadhaarnumber-error", "Enter valid Aadhaar number")

            return false
        }

        hideError("aadhaarnumber-error")

    }


    /* STEP 13 BUSINESS CATEGORY */

    if (step == 13) {

        let cat = document.getElementById("businesscategory").value
        let sub = document.getElementById("businesssubcategory").value

        if (cat == "") {

            showError("businesscategory-error", "Select business category")

            return false
        }

        hideError("businesscategory-error")

        if (sub == "") {

            showError("businesssubcategory-error", "Select business sub category")

            return false
        }

        hideError("businesssubcategory-error")

    }


    /* STEP 21 GST */

    if (step == 21) {

        let gst = document.getElementById("gstin").value.trim()

        if (gst.length != 15) {

            showError("gstin-error", "Enter valid GSTIN")

            return false
        }

        hideError("gstin-error")

    }


    /* STEP 22 BUSINESS DETAILS */

    if (step == 22) {

        let doi = document.getElementById("doi").value.trim()

        if (doi == "") {

            showError("doi-error", "Date of incorporation required")

            return false
        }

        hideError("doi-error")

    }


    /* STEP 24 BUSINESS ADDRESS */

    if (step == 24) {

        let op = document.getElementById("operatingaddress").value.trim()

        if (op == "") {

            showError("operatingaddress-error", "Operating address required")

            return false
        }

        hideError("operatingaddress-error")

    }


    /* STEP 27 BUSINESS PAN */

    if (step == 27) {

        let pan = document.getElementById("pan").value.trim()

        if (pan == "") {

            showError("pan-error", "Business PAN required")

            return false
        }

        hideError("pan-error")

    }


    /* STEP 28 BUSINESS PAN FILE */

    if (step == 28) {

        let file = document.querySelector("#businesspanfilepreview img")

        if (!file) {

            document.getElementById("BusinessPanMsg").innerText = "Upload business PAN document"

            return false

        } else {

            document.getElementById("BusinessPanMsg").innerText = ""

        }

    }


    /* STEP 26 GST FILE */

    if (step == 26) {

        let file = document.querySelector("#gstinfilepreview img")

        if (!file) {

            document.getElementById("GstinMsg").innerText = "Upload GST certificate"

            return false

        } else {

            document.getElementById("GstinMsg").innerText = ""

        }

    }


    /* STEP 15 PERSONAL PAN FILE */

    if (step == 15) {

        let file = document.querySelector("#panpreview img")

        if (!file) {

            document.getElementById("PanMsg").innerText = "Upload PAN card"

            return false

        } else {

            document.getElementById("PanMsg").innerText = ""

        }

    }


    /* STEP 14 AADHAAR FILE */

    if (step == 14) {

        let file = document.querySelector("#aadhaarpreview img")

        if (!file) {

            document.getElementById("AadhaarMsg").innerText = "Upload Aadhaar card"

            return false

        } else {

            document.getElementById("AadhaarMsg").innerText = ""

        }

    }


    /* STEP 16 ADDRESS FILE */

    if (step == 16) {

        let file = document.querySelector("#addressfilepreview img")

        if (!file) {

            document.getElementById("AddressMsg").innerText = "Upload address proof"

            return false

        } else {

            document.getElementById("AddressMsg").innerText = ""

        }

    }

    /* STEP 17 PHOTO + SIGN */

    if (step == 17) {

        let photo = document.querySelector("#photographpreview img")
        let sign = document.querySelector("#signatorysignfilepreview img")

        if (!photo) {

            document.getElementById("PhotoMsg").innerText = "Upload photograph"

            return false

        } else {

            document.getElementById("PhotoMsg").innerText = ""

        }

        if (!sign) {

            document.getElementById("signatorysignMsg").innerText = "Upload signature"

            return false

        } else {

            document.getElementById("signatorysignMsg").innerText = ""

        }

    }

    /* STEP 19 BANK DETAILS */

    if (step == 19) {

        let name = document.getElementById("accountname").value.trim()
        let acc = document.getElementById("accountnumber").value.trim()
        let ifsc = document.getElementById("ifsccode").value.trim()
        let bank = document.getElementById("bankname").value.trim()
        let branch = document.getElementById("branchname").value.trim()
        let type = document.getElementById("accounttype").value


        if (name == "") {

            showError("accountname-error", "Account holder name required")
            return false
        } else hideError("accountname-error")


        if (acc == "") {

            showError("accountnumber-error", "Account number required")
            return false
        } else hideError("accountnumber-error")


        if (ifsc.length != 11) {

            showError("ifsccode-error", "Enter valid IFSC code")
            return false
        } else hideError("ifsccode-error")


        if (bank == "") {

            showError("bankname-error", "Bank name required")
            return false
        } else hideError("bankname-error")


        if (branch == "") {

            showError("branchname-error", "Branch name required")
            return false
        } else hideError("branchname-error")


        if (type == "" || type == "--Select--") {

            showError("accounttype-error", "Select account type")
            return false
        } else hideError("accounttype-error")

    }

    /* STEP 20 CANCELLED CHEQUE */

    if (step == 20) {

        let cheque = document.querySelector("#cancelledchequepreview img")

        if (!cheque) {

            document.getElementById("ChequeMsg").innerText = "Upload cancelled cheque"

            return false

        } else {

            document.getElementById("ChequeMsg").innerText = ""

        }

    }

    /* SIGNATORY 2 VALIDATION */


    /* STEP 40 NAME */

    if (step == 40) {

        let name = document.getElementById("fullnameadn").value.trim()

        if (name == "") {

            showError("fullnameadn-error", "Full name required")

            return false

        } else hideError("fullnameadn-error")

    }


    /* STEP 41 MOBILE */

    if (step == 41) {

        let phone = document.getElementById("numberadn").value.trim()

        if (phone.length != 10) {

            showError("numberadn-error", "Enter valid mobile number")

            return false

        } else hideError("numberadn-error")

    }


    /* STEP 43 EMAIL */

    if (step == 43) {

        let email = document.getElementById("personalemailadn").value.trim()

        if (email == "") {

            showError("personalemailadn-error", "Email required")

            return false

        } else hideError("personalemailadn-error")

    }


    /* STEP 45 PAN */

    if (step == 45) {

        let pan = document.getElementById("pannumberadn").value.trim()

        if (pan == "") {

            showError("pannumberadn-error", "PAN required")

            return false

        } else hideError("pannumberadn-error")

    }


    /* STEP 47 AADHAAR */

    if (step == 47) {

        let ad = document.getElementById("aadhaarnumberadn").value.trim()

        if (ad.length != 12) {

            showError("aadhaarnumberadn-error2", "Enter valid Aadhaar")

            return false

        } else hideError("aadhaarnumberadn-error2")

    }


    /* STEP 49 PAN FILE */

    if (step == 49) {

        let panfile = document.querySelector("#personalpanadnfilepreview img")

        if (!panfile) {

            document.getElementById("PanadnMsg").innerText = "Upload PAN card"

            return false

        } else {

            document.getElementById("PanadnMsg").innerText = ""

        }

    }


    /* STEP 50 AADHAAR FILE */

    if (step == 50) {

        let adfile = document.querySelector("#aadhaaradnfilepreview img")

        if (!adfile) {

            document.getElementById("AadhaaradnMsg").innerText = "Upload Aadhaar card"

            return false

        } else {

            document.getElementById("AadhaaradnMsg").innerText = ""

        }

    }



    /* STEP 52 PHOTO + SIGN */

    if (step == 52) {

        let photo = document.querySelector("#signatoryphotoadnfilepreview img")

        let sign = document.querySelector("#signatorysignadnfilepreview img")

        if (!photo) {

            document.getElementById("signatoryphotoadnMsg").innerText = "Upload photo"

            return false

        } else {

            document.getElementById("signatoryphotoadnMsg").innerText = ""

        }

        if (!sign) {

            document.getElementById("signatorysignadnMsg").innerText = "Upload signature"

            return false

        } else {

            document.getElementById("signatorysignadnMsg").innerText = ""

        }

    }

    /* STEP 39 ANNEXURE B FILE */

    if (step == 39) {

        let annexure = document.querySelector("#annexurebfilepreview img")
        let annexurepdf = document.querySelector("#annexurebfilepreview a")

        if (!annexure && !annexurepdf) {

            document.getElementById("UploadtMsg").innerText = "Please upload signed Annexure B"

            return false

        } else {

            document.getElementById("UploadtMsg").innerText = ""

        }

    }

    return true

}