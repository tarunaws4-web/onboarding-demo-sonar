<?php
/**
 * view_pdf.php
 * Fetches the KYC media (PDF) from Digio API and either
 * shows it in browser (inline) or lets user download it.
 *
 * Usage:
 *   view_pdf.php                -> shows PDF inline in browser
 *   view_pdf.php?download=1     -> forces download (Save As)
 */

// ---------- CONFIG ----------
$url = 'https://ext.digio.in:444/client/kyc/v2/media/RID260402114520290D4ATVP5CH6DPRH?doc_type=PAN&pdf=true';
$authHeader = 'Basic QUNLMjYwMzIzMTgyNjA2NzYxS1FEQjdUWU9NVklLUUM6SjlOVkc4UUxBMU5CNEI1WlFQRDhPTk1PTVFJUktSOTY=';
$filename = 'kyc_document.pdf'; // name used when downloading
// -----------------------------

$ch = curl_init();

curl_setopt_array($ch, [
    CURLOPT_URL            => $url,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER     => [
        'accept: */*',
        'Authorization: ' . $authHeader,
    ],
    CURLOPT_SSL_VERIFYPEER => true,
    CURLOPT_TIMEOUT        => 60,
]);

$response  = curl_exec($ch);
$httpCode  = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curlError = curl_error($ch);
curl_close($ch);

// ---------- ERROR HANDLING ----------
if ($response === false) {
    http_response_code(500);
    echo 'cURL Error: ' . htmlspecialchars($curlError);
    exit;
}

if ($httpCode !== 200) {
    http_response_code($httpCode);
    echo 'API returned HTTP ' . $httpCode . "\n";
    echo htmlspecialchars($response);
    exit;
}

// Basic sanity check: PDF files start with %PDF
if (substr($response, 0, 4) !== '%PDF') {
    http_response_code(502);
    echo 'Response is not a valid PDF. Raw response below:' . "\n\n";
    echo htmlspecialchars($response);
    exit;
}

// ---------- OUTPUT PDF ----------
$forceDownload = isset($_GET['download']) && $_GET['download'] === '1';

header('Content-Type: application/pdf');
header('Content-Length: ' . strlen($response));

if ($forceDownload) {
    header('Content-Disposition: attachment; filename="' . $filename . '"');
} else {
    header('Content-Disposition: inline; filename="' . $filename . '"');
}

echo $response;
exit;