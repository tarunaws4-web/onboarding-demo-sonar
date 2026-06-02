<?php
/* ============================================================
   🏦 verify_bank.php

   Step 19 Continue → bank account verification
   Placeholder for penny-drop API (plug real one later)

   Input  (POST):  application_id, accountname, accountnumber,
                   ifsccode, bankname, branchname, accounttype
   Output (JSON):  { status: 'verified' / 'failed',
                     message, holder_name (if matched) }
============================================================ */

session_start();
header('Content-Type: application/json');

require_once '../db.php';
include '../auth/kms/kms_config.php';
include '../auth/kms/kms_helper.php';

/* ── session ── */
$application_id = $_SESSION['merchant_info']['application_id'] ?? '';
if (empty($application_id) && !empty($_POST['application_id'])) {
    $application_id = $_POST['application_id'];
}
if (empty($application_id)) {
    echo json_encode(['status' => 'failed', 'message' => 'Application ID missing']);
    exit;
}

/* ── input ── */
$accountname   = trim($_POST['accountname']   ?? '');
$accountnumber = trim($_POST['accountnumber'] ?? '');
$ifsccode      = strtoupper(trim($_POST['ifsccode'] ?? ''));
$bankname      = trim($_POST['bankname']      ?? '');
$branchname    = trim($_POST['branchname']    ?? '');
$accounttype   = trim($_POST['accounttype']   ?? '');

/* ============================================================
   🔎 BASIC FORMAT VALIDATION
============================================================ */
$errors = [];

if ($accountname === '' || strlen($accountname) < 3) {
    $errors[] = 'Account holder name too short';
}
if ($accountnumber === '' || !preg_match('/^[0-9]{9,18}$/', $accountnumber)) {
    $errors[] = 'Invalid account number (must be 9–18 digits)';
}
if ($ifsccode === '' || !preg_match('/^[A-Z]{4}0[A-Z0-9]{6}$/', $ifsccode)) {
    $errors[] = 'Invalid IFSC code format';
}
if ($bankname === '') {
    $errors[] = 'Bank name required';
}
if ($branchname === '') {
    $errors[] = 'Branch name required';
}
if (!in_array($accounttype, ['Saving Account', 'Current Account'], true)) {
    $errors[] = 'Invalid account type';
}

if (!empty($errors)) {
    echo json_encode([
        'status'  => 'failed',
        'message' => 'Validation failed: ' . implode(', ', $errors),
        'errors'  => $errors
    ]);
    exit;
}

/* ============================================================
   📍 Step checkpoint — request reached bank-verify, mark step 3
   regardless of whether verification ultimately passes. Idempotent
   via GREATEST so a later step (4/5) can't be overwritten back.
============================================================ */
try {
    $stStep = $mysqli->prepare("
        UPDATE business_applications
           SET onboarding_step = GREATEST(COALESCE(onboarding_step,0), 3)
         WHERE id = ?
         LIMIT 1
    ");
    if ($stStep) {
        $stStep->bind_param("s", $application_id);
        $stStep->execute();
        $stStep->close();
    }
} catch (\Throwable $e) {
    /* silent — step update failure must not break the verify flow */
    error_log('[VERIFY-BANK step3] ' . $e->getMessage());
}


/* ============================================================
   🚧 PENNY-DROP API CALL (PLACEHOLDER)

   TODO: replace with real penny-drop / Cashfree / Karza / Signzy
   ⮕ POST account+ifsc → returns matched holder name + 'valid'/'invalid'

   For now: stub. Returns success if all format checks pass.
   Later integration sample:

       $apiResponse = callPennyDrop($accountnumber, $ifsccode);
       if ($apiResponse['status'] !== 'success') { return failed }
       $matchedHolder = $apiResponse['account_holder_name'];

============================================================ */
$matchedHolder = $accountname;  // placeholder: assume match
$isVerified    = false;          // placeholder: stub success

if (!$isVerified) {
    echo json_encode([
        'status'  => 'failed',
        'message' => 'Bank account could not be verified. Please upload cancelled cheque.'
    ]);
    exit;
}


/* ============================================================
   💾 SAVE TO DB — KMS encrypted bank verification status
============================================================ */
try {
    $encBankVer = encryptData('verified');

    /* also save bank details (encrypted) — re-save in case page-onload didn't yet */
    $encAcctName   = encryptData($accountname);
    $encAcctNumber = encryptData($accountnumber);
    $encIfsc       = encryptData($ifsccode);
    $encBankName   = encryptData($bankname);
    $encBranchName = encryptData($branchname);
    $encAcctType   = encryptData($accounttype);

    $stmt = $mysqli->prepare("
        UPDATE business_applications SET
            accountname      = ?,
            accountnumber    = ?,
            ifsccode         = ?,
            bankname         = ?,
            branchname       = ?,
            accounttype      = ?,
            bankverification = ?,
            bankcomment      = NULL,
            onboarding_step  = GREATEST(COALESCE(onboarding_step,0), 3)
        WHERE id = ?
    ");

    if (!$stmt) {
        throw new \RuntimeException('DB prepare failed: ' . $mysqli->error);
    }

    $stmt->bind_param(
        "ssssssss",
        $encAcctName,
        $encAcctNumber,
        $encIfsc,
        $encBankName,
        $encBranchName,
        $encAcctType,
        $encBankVer,
        $application_id
    );

    if (!$stmt->execute()) {
        throw new \RuntimeException('DB update failed: ' . $stmt->error);
    }
    $stmt->close();

    echo json_encode([
        'status'      => 'verified',
        'message'     => 'Bank account verified successfully',
        'holder_name' => $matchedHolder
    ]);

} catch (\Throwable $e) {
    error_log('[VERIFY-BANK] ' . $e->getMessage());
    echo json_encode([
        'status'  => 'failed',
        'message' => 'Server error: ' . $e->getMessage()
    ]);
}
