<?php
/** Same-origin proxy for an uploaded KYC document image (so Tesseract.js can OCR it
 *  without CORS taint). Agent-only. ?app=<id>&key=<doc column> */
require_once __DIR__ . '/_guard.php';
$actor = vkyc_actor();
if (!$actor || $actor['type'] !== 'agent') { http_response_code(403); exit('No access'); }

$app = trim((string)($_GET['app'] ?? ''));
$key = trim((string)($_GET['key'] ?? ''));
$allowed = ['personalpanfile','personalpanadnfile','businesspanfile','aadhaarfile','aadhaaradnfile','photograph','signatoryphotoadnfile','addressfile','addressadnfile'];
if ($app === '' || !in_array($key, $allowed, true)) { http_response_code(400); exit('bad request'); }

$docs = vkyc_fetch_documents($mysqli, $app);
$url = '';
foreach ($docs as $d) { if (($d['key'] ?? '') === $key) { $url = (string)$d['url']; break; } }
if ($url === '') { http_response_code(404); exit('not found'); }

$ext = strtolower(pathinfo(parse_url($url, PHP_URL_PATH) ?: $url, PATHINFO_EXTENSION));
$ctype = ($ext === 'png') ? 'image/png' : (($ext === 'pdf') ? 'application/pdf' : 'image/jpeg');

$bin = false;
if (stripos($url, 'http') === 0) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_FOLLOWLOCATION=>true, CURLOPT_SSL_VERIFYPEER=>false, CURLOPT_TIMEOUT=>20, CURLOPT_USERAGENT=>'Mozilla/5.0']);
    $r = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    if ($code == 200 && $r) $bin = $r;
} else { $fp = __DIR__ . '/../' . ltrim($url, '/'); if (is_file($fp)) $bin = @file_get_contents($fp); }

if ($bin === false) { http_response_code(404); exit('fetch failed'); }
header('Content-Type: ' . $ctype);
header('Cache-Control: private, max-age=120');
echo $bin;
