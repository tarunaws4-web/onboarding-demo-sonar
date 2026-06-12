<?php

$t = time();
/* Photo: signatory 1 → fall back to signatory 2 → (else initial-letter avatar below) */
$photograph = getSignedUrl($docData['photograph'] ?? '');
if (empty($photograph)) {
    $photograph = getSignedUrl($docData['signatoryphotoadnfile'] ?? '');
}
$statusBadge = "warning";
$statusText = htmlspecialchars($appData['status']);

$onboardingStep = $appData['onboarding_step'] ?? 0;

/* application is "done" if submitted (step 5) OR already Verified/Approved by admin */
$__statLc = strtolower(trim((string)($appData['status'] ?? '')));
$appDone  = ((int)$onboardingStep >= 5) || in_array($__statLc, ['verified','approved'], true);

if (!$appDone) {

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

    $hasSubmitted = !empty($appData["submitted_at"]) && $appData["submitted_at"] !== '0000-00-00 00:00:00';
    $submitted    = $hasSubmitted
        ? date("d M Y, h:i A", strtotime($appData["submitted_at"]))
        : '';

    $businessName = !empty($appData["businessname"]) ? htmlspecialchars($appData["businessname"]) : 'Unnamed Business';
    $gstinDisplay = !empty($appData["gstin"]) ? htmlspecialchars($appData["gstin"]) : '— not provided —';

    /* ── extra info from DB ── */
    $entityVal   = !empty($appData["entity"]) ? htmlspecialchars($appData["entity"]) : '—';

    $categoryRaw = !empty($appData["businesscategory"]) ? $appData["businesscategory"]
                 : (!empty($appData["nob"]) ? $appData["nob"] : '');
    $categoryVal = $categoryRaw !== '' ? htmlspecialchars($categoryRaw) : '—';

    $panRaw      = strtoupper(trim($appData["pan"] ?? ''));
    $panMasked   = (strlen($panRaw) >= 10)
                    ? substr($panRaw, 0, 5) . '••••' . substr($panRaw, -1)
                    : ($panRaw !== '' ? $panRaw : '—');

    $startedOn   = (!empty($appData["started_at"]) && $appData["started_at"] !== '0000-00-00 00:00:00')
                    ? date('d M Y', strtotime($appData["started_at"]))
                    : '—';

    $supportEmail = !empty($appData["supportemail"]) ? htmlspecialchars($appData["supportemail"]) : '';
    $bizContact   = !empty($appData["businessnumber"]) ? htmlspecialchars($appData["businessnumber"]) : '';

    /* days since started */
    $daysSince = '';
    if (!empty($appData["started_at"]) && $appData["started_at"] !== '0000-00-00 00:00:00') {
        $diff = (time() - strtotime($appData["started_at"])) / 86400;
        $daysSince = floor($diff);
    }

    echo '
<div class="onboard-card">

    <div class="onboard-left">
        <div class="onboard-meta">
            <span class="app-id">Application ID: <b>#' . htmlspecialchars($application_id) . '</b></span>
        </div>

        <h3 class="business-name" style="max-width:350px">' . $businessName . '</h3>
        <p class="gstin">GSTIN: ' . $gstinDisplay . '</p>

        <div class="info-grid">

            <div class="info-item">
                <div class="ic-mini"><i class="bx bx-buildings"></i></div>
                <div class="info-text">
                    <small>Entity</small>
                    <b title="' . $entityVal . '">' . $entityVal . '</b>
                </div>
            </div>

            <div class="info-item green">
                <div class="ic-mini"><i class="bx bx-category"></i></div>
                <div class="info-text">
                    <small>Category</small>
                    <b title="' . $categoryVal . '">' . $categoryVal . '</b>
                </div>
            </div>

            <div class="info-item amber">
                <div class="ic-mini"><i class="bx bx-id-card"></i></div>
                <div class="info-text">
                    <small>PAN</small>
                    <b>' . $panMasked . '</b>
                </div>
            </div>

            <div class="info-item purple">
                <div class="ic-mini"><i class="bx bx-calendar"></i></div>
                <div class="info-text">
                    <small>Started</small>
                    <b>' . $startedOn . ($daysSince !== '' ? ' <span style="color:#94a3b8;font-weight:500">· ' . $daysSince . 'd ago</span>' : '') . '</b>
                </div>
            </div>

        </div>

        <div class="onboard-footer">';

    if ($hasSubmitted) {
        echo '<small style="color:#64748b;display:block;margin-bottom:6px">
                <i class="bx bx-time-five" style="vertical-align:middle"></i> Submitted on ' . $submitted . '
              </small>';
    }

    echo '  <span class="status-badge ' . $statusBadge . '">' . $statusText . '</span>
        </div>
    </div>

    <div class="onboard-right">
        <div class="photo-wrapper">
';

    if (!empty($photograph)) {

        echo '<img src="' . $photograph . '" alt="Applicant">';

    } else {

        /* 🔥 clean initial-based placeholder (no more cat video) */
        $initial = !empty($appData["fullname"])
            ? strtoupper(substr(trim($appData["fullname"]), 0, 1))
            : (!empty($appData["businessname"]) ? strtoupper(substr(trim($appData["businessname"]), 0, 1)) : '?');

        echo '
    <div style="
        width:100%; height:100%;
        background: linear-gradient(135deg, #3b82f6, #1d4ed8);
        display:grid; place-items:center;
        color:#fff; font-size:32px; font-weight:700;
        letter-spacing:-1px;
        box-shadow: inset 0 0 30px rgba(255,255,255,.15);
    ">' . htmlspecialchars($initial) . '</div>';
    }

    echo '
</div>
        <div class="applicant-name">' . htmlspecialchars($appData["fullname"]) . '</div>
    </div>

</div>

<div class="mt-3">
    <a target="_blank"
       href="' . (!$appDone
        ? '../index.php?t=' . time()
        : 'merchant_application.php?id=' . urlencode($id) . '&gstin=' . urlencode($gstin) . '&pan=' . urlencode($pan) . '&t=' . time()) . '"
       class="btn-primary-modern">

       ' . (!$appDone ? 'Complete Application' : 'View Application') . '
       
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