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

if ($u = $mysqli->prepare("UPDATE vkyc_sessions SET merchant_lat=?, merchant_lng=?, merchant_loc_at=? WHERE room_id=? LIMIT 1")) {
    $u->bind_param('ssss', $lat, $lng, $now, $room); $u->execute(); $u->close();
}
echo json_encode(['ok' => true]);
