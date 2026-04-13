<?php

/* 🔥 NO OUTPUT BEFORE HEADER */
// error_reporting(E_ALL);
// ini_set('display_errors', 1);

/* 🔥 GET PARAMS */
$status      = $_GET['status'] ?? '';
$request_id  = $_GET['digio_doc_id'] ?? '';
$message     = $_GET['message'] ?? '';

/* 🔥 LOG (VERY IMPORTANT) */
file_put_contents("callback_log.txt",
    date("Y-m-d H:i:s") . " => " . json_encode($_GET) . "\n",
    FILE_APPEND
);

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