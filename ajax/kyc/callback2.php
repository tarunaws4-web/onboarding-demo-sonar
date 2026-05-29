<?php

/* 🔥 NO OUTPUT BEFORE HEADER */
// error_reporting(E_ALL);
// ini_set('display_errors', 1);

/* 🔥 GET PARAMS */
$status      = $_GET['status'] ?? '';
$request_id  = $_GET['digio_doc_id'] ?? '';
$message     = $_GET['message'] ?? '';

/* 🔥 LOG (F-57: out of webroot via error_log) */
error_log('[DIGIO-CALLBACK2] ' . json_encode($_GET, JSON_UNESCAPED_SLASHES));

/* ❌ FAIL CASE */
if ($status !== "success" || !$request_id) {

    echo "<h3>❌ KYC Failed</h3>";
    echo "<p>Status: $status</p>";
    echo "<p>Message: $message</p>";
    exit;
}

/* ✅ SUCCESS → FETCH DATA */
header("Location: fetch_kyc2.php?request_id=" . urlencode($request_id));
exit;