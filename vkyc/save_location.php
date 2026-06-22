<?php
/** Merchant shares where they joined the call from (geolocation). Stored on the
 *  session and shown to the agent / report / PDF. Merchant (or shared-link guest) only. */
define('VKYC_JSON', 1);
require_once __DIR__ . '/_guard.php';
header('Content-Type: application/json');

$actor = vkyc_actor();
if (!$actor || $actor['type'] !== 'merchant') { echo json_encode(['ok' => false]); exit; }

$room = trim((string)($_POST['room'] ?? ''));
$sess = vkyc_session($mysqli, $room);
if (!$sess || (string)$sess['application_id'] !== (string)($actor['app'] ?? '')) { echo json_encode(['ok' => false, 'message' => 'not your session']); exit; }

$lat = (string)($_POST['lat'] ?? '');
$lng = (string)($_POST['lng'] ?? '');
if (!is_numeric($lat) || !is_numeric($lng)) { echo json_encode(['ok' => false, 'message' => 'bad coords']); exit; }
$lat = number_format((float)$lat, 6, '.', '');
$lng = number_format((float)$lng, 6, '.', '');
$now = date('Y-m-d H:i:s');

/* reverse-geocode to a human address (free OpenStreetMap Nominatim; best-effort) */
$addr = '';
try {
    $url = 'https://nominatim.openstreetmap.org/reverse?format=json&zoom=16&addressdetails=0&lat=' . urlencode($lat) . '&lon=' . urlencode($lng);
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_FOLLOWLOCATION=>true, CURLOPT_SSL_VERIFYPEER=>false, CURLOPT_TIMEOUT=>8, CURLOPT_USERAGENT=>'iMoneyPay-VKYC/1.0 (kyc@imoneypg.com)', CURLOPT_HTTPHEADER=>['Accept-Language: en']]);
    $resp = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    if ($code == 200 && $resp) { $j = json_decode($resp, true); if (is_array($j) && !empty($j['display_name'])) $addr = (string)$j['display_name']; }
} catch (\Throwable $e) {}

if ($u = $mysqli->prepare("UPDATE vkyc_sessions SET merchant_lat=?, merchant_lng=?, merchant_addr=?, merchant_loc_at=? WHERE room_id=? LIMIT 1")) {
    $u->bind_param('sssss', $lat, $lng, $addr, $now, $room); $u->execute(); $u->close();
}
echo json_encode(['ok' => true, 'addr' => $addr]);
