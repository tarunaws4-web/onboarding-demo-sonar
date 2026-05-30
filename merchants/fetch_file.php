<?php
/**
 * SECURE PROXY — fetches S3 files (CORS bypass for PDF generation).
 *
 * Hardening:
 *  - Session required (merchant or admin)
 *  - Only allow specific S3 / CDN hosts (no SSRF)
 *  - Block file:// gopher:// dict:// data:// etc.
 *  - Block private / internal IPs
 *  - Strict URL parse
 */

session_start();

/* 🔐 SESSION CHECK */
if (
    (!isset($_SESSION['merchant_info']) || empty($_SESSION['merchant_info']['username']))
    && !isset($_SESSION['user'])
) {
    http_response_code(401);
    exit('Unauthorized');
}

/* 📥 INPUT */
if (!isset($_GET['url']) || empty($_GET['url'])) {
    http_response_code(400);
    exit('Missing url');
}

$url = $_GET['url'];

/* 🔒 VALIDATE URL */
if (!filter_var($url, FILTER_VALIDATE_URL)) {
    http_response_code(400);
    exit('Invalid url');
}

$parts = parse_url($url);
if (!$parts || empty($parts['scheme']) || empty($parts['host'])) {
    http_response_code(400);
    exit('Malformed url');
}

/* 🔒 SCHEME WHITELIST — only https */
if (!in_array(strtolower($parts['scheme']), ['https'], true)) {
    http_response_code(400);
    exit('Only https allowed');
}

/* 🔒 HOST WHITELIST — F-49: bare hostnames only (no schemes/paths).
   The earlier 'http://...' entries were dead code AND signalled that http
   was acceptable; both removed. The scheme guard above is now the single
   source of truth (https-only). */
$allowedHosts = [
    'imoneypg-uat-static-onboarding.s3.ap-south-1.amazonaws.com',
<<<<<<< HEAD
    'https://kyc.imoneypg.com/',
    'https://kyc.imoneypg.com/onboarding-data/',
    'https://kyc.imoneypg.com/onboarding-data',
'https://kyc.imoneypg.com/onboarding-data/',
=======
>>>>>>> master
    'imoneypg-uat-static-onboarding.s3.amazonaws.com',
    'kyc.imoneypg.com',
    'uat-static.imoneypg.com',
    'static.imoneypg.com',
];

$host = strtolower($parts['host']);
if (!in_array($host, $allowedHosts, true)) {
    http_response_code(403);
    exit('Host not allowed');
}

/* 🔒 RESOLVE + BLOCK PRIVATE / LOOPBACK IPs (defence-in-depth) */
$ip = gethostbyname($host);
if (!$ip || $ip === $host) {
    http_response_code(403);
    exit('Cannot resolve host');
}
if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
    http_response_code(403);
    exit('Private / reserved IP blocked');
}

/* 🚀 FETCH via cURL (better timeout/redirect control than file_get_contents) */
$ch = curl_init();
curl_setopt_array($ch, [
    CURLOPT_URL            => $url,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_FOLLOWLOCATION => false,            /* no redirects → no redirect-based SSRF */
    CURLOPT_TIMEOUT        => 30,
    CURLOPT_CONNECTTIMEOUT => 8,
    CURLOPT_SSL_VERIFYPEER => true,
    CURLOPT_SSL_VERIFYHOST => 2,
    CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS,  /* extra safety */
    CURLOPT_USERAGENT      => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/125.0 Safari/537.36',
    CURLOPT_HTTPHEADER     => [
        'Accept: image/avif,image/webp,image/apng,image/svg+xml,image/*,application/pdf,*/*;q=0.8',
        'Accept-Language: en-US,en;q=0.9',
    ],
]);

$body = curl_exec($ch);
$code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$ct   = curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
$err  = curl_error($ch);
curl_close($ch);

if ($body === false || $code >= 400) {
    error_log("[fetch_file] upstream failed code=$code err=$err url=$url");
    http_response_code(502);
    exit('Upstream fetch failed');
}

header("Content-Type: " . ($ct ?: 'application/octet-stream'));
echo $body;
