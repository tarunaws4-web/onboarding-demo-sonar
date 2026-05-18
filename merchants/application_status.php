<style>
    /* ===== VERIFICATION CARDS ===== */
.verification-card {
    margin-top: 20px;
    background: #ffffff;
    border-radius: 20px;
    padding: 18px;
    display: flex;
    flex-direction:row; 
    align-items: center;
    gap: 15px;
    border: 1px solid #ececec;
    box-shadow: 0 8px 25px rgba(0,0,0,0.04);
    transition: 0.25s ease;
}

.verification-card:hover {
    margin-top: 10px ;
    transform: translateY(-4px);
    box-shadow: 0 15px 35px rgba(0,0,0,0.08);
}

/* ICON */
.verification-icon {
    width: 45px;
    height: 45px;
    border-radius: 14px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 22px;
    background: #f3f4f6;
}

/* TEXT */
.verification-title {
    font-weight: 600;
    font-size: 14px;
    color: #111827;
}

.verification-status {
    font-size: 13px;
    margin-top: 4px;
    font-weight: 500;
}

/* STATUS COLORS */
.verification-card.success .verification-icon {
    background: rgba(34,197,94,0.1);
    color: #16a34a;
}

.verification-card.info .verification-icon {
    background: rgba(59,130,246,0.1);
    color: #2563eb;
}

.verification-card.warning .verification-icon {
    background: rgba(245,158,11,0.1);
    color: #d97706;
}
</style> 
 
 <div class="row g-3 verification-boxes">

<?php
function renderVerificationBox($title, $value) {

    $statusText = "Under Review";
    $badgeClass = "warning";
    $icon = "bx-time";

    if ($value == "success" || $value == "Verified") {
        $statusText = "Completed";
        $badgeClass = "success";
        $icon = "bx-check-circle";
    }
    elseif ($value == "Pending") {
        $statusText = "Pending";
        $badgeClass = "info";
        $icon = "bx-loader-circle";
    }
    elseif ($value == "Not Completed") {
                $status = "Not Completed";
                $class = "info";
                $icon = "bx-loader-circle";
            }
    elseif($value == "") {
        $statusText = "Not Onboarded";
        $badgeClass = "info";
        // $icon = "bx-loader-circle";
    }

    echo '
    <div class="col-md-4 section4">
        <div class="verification-card '.$badgeClass.'">
            <div class="verification-icon">
                <i class="bx '.$icon.'"></i>
            </div>
            <div class="verification-content">
                <div class="verification-title">'.$title.'</div>
                <div class="verification-status">'.$statusText.'</div>
            </div>
        </div>
    </div>';
}

renderVerificationBox("KYC Verification", $appData['kycverification']);
renderVerificationBox("Business Docs", $appData['documentsverification']);
renderVerificationBox("Bank Account", $appData['bankverification']);
?>

</div>