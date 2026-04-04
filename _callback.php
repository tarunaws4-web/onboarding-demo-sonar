<?php

echo "<h2>🔥 CALLBACK HIT</h2>";

echo "<pre>";
print_r($_GET);

/*
Example:
status=success
digio_doc_id=KIDxxxxx
*/

/* request id nikaalo */
$request_id = $_GET['digio_doc_id'] ?? '';

if (!$request_id) {
    die("No request id");
}

/* NEXT STEP */
echo "<br><br>";
echo "<a href='fetch_kyc.php?request_id=$request_id'>👉 CLICK TO FETCH KYC DATA</a>";