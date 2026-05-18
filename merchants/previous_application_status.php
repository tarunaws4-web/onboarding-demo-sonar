<?php

$t = time();
$photograph = getSignedUrl($docData['photograph']);
$statusBadge = "warning";
$statusText = htmlspecialchars($appData['status']);

$onboardingStep = $appData['onboarding_step'] ?? 0;

// $statusBadge = "warning";
// $statusText  = htmlspecialchars($appData["status"]);

if ($onboardingStep < 5) {

    $statusBadge = "warning";
    $statusText = "Finish Your Application";

} else {

    if ($status == "Approved" || $status == "Verified" )
        $statusBadge = "success";
    elseif ($status == "Pending")
        $statusBadge = "info";
    elseif ($status == "Rejected" || $status == "Cancelled")
        $statusBadge = "danger";
}

// $onboardingStep = $appData['onboarding_step'] ?? 0;

if ($application_id != '' && $status != "Cancelled" && $merchant_trash != "y") {

    $submitted = !empty($appData["submitted_at"])
        ? date("d M Y, h:i A", strtotime($appData["submitted_at"]))
        : '-';

    echo '
<div class="onboard-card">

    <div class="onboard-left">
        <div class="onboard-meta">
            <span class="app-id">Application ID: <b>#' . $application_id . '</b></span>
        </div>

        <h3 class="business-name" style="max-width:350px">' . htmlspecialchars($appData["businessname"]) . '</h3>
        <p class="gstin">GSTIN: ' . htmlspecialchars($appData["gstin"]) . '</p>

        <div class="onboard-footer">
           <small>
Submitted on : ' . $submitted . '
</small><br>
            <span class="status-badge ' . $statusBadge . '">' . $statusText . '</span>
        </div>
    </div>

    <div class="onboard-right">
        <div class="photo-wrapper">
';

    if (!empty($photograph)) {

        echo '<img src="' . $photograph . '" alt="Applicant">';

    } else {

        echo '
    <video autoplay muted loop playsinline style="width:100%; height:100%; object-fit:cover; border-radius:10px;">
        <source src="../assets/images/cat1.mp4" type="video/mp4">
    </video>';
    }

    echo '
</div>
        <div class="applicant-name">' . htmlspecialchars($appData["fullname"]) . '</div>
    </div>

</div>

<div class="mt-3">
    <a target="_blank"
       href="' . (($appData["onboarding_step"] ?? 0) < 5
        ? '../index.php?t=' . time()
        : 'merchant_application.php?id=' . urlencode($id) . '&gstin=' . urlencode($gstin) . '&pan=' . urlencode($pan) . '&t=' . time()) . '"
       class="btn-primary-modern">
       
       ' . (($appData["onboarding_step"] ?? 0) < 5 ? 'Complete Application' : 'View Application') . '
       
       <i class="bx bx-right-arrow-alt"></i>
    </a>
</div>
';

} elseif ($status == "Cancelled" && $merchant_trash != "y") {

    echo '
<div class="onboard-empty danger">

    <i class="bx bx-x-circle"></i>
    <h5>Application Declined</h5>
    <p>Your previous application <b>#' . htmlspecialchars($id) . '</b> was cancelled.<br>
    Reason: <b>"' . htmlspecialchars($coment) . '"</b></p>

    <a href="../index.php" class="btn-primary-modern">
        Start Fresh Application
    </a>
</div>
';

} else {

    echo '
<div class="onboard-empty">

    <i class="bx bx-time-five"></i>
    <h5>Onboarding Not Started</h5>
    <p>You haven’t submitted your application yet. Begin now to activate your merchant account.</p>

    <a href="../index.php" class="btn-primary-modern">
        Begin Onboarding
    </a>
</div>
';

}
?>