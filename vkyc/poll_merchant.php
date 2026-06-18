<?php
/** Merchant dashboard poller — is there an incoming (ringing) VKYC call for me? */
define('VKYC_JSON', 1);
require_once __DIR__ . '/_guard.php';
header('Content-Type: application/json');

$actor = vkyc_actor();
if (!$actor || $actor['type'] !== 'merchant') { echo json_encode(['ok' => false]); exit; }

$appId = (string)$actor['app'];
$out = ['ok' => true, 'ringing' => false];
if ($st = $mysqli->prepare("SELECT room_id, started_by FROM vkyc_sessions WHERE application_id = ? AND status = 'ringing' ORDER BY id DESC LIMIT 1")) {
    $st->bind_param('s', $appId); $st->execute();
    $r = $st->get_result()->fetch_assoc(); $st->close();
    if ($r) { $out['ringing'] = true; $out['room'] = $r['room_id']; $out['agent'] = $r['started_by']; }
}
echo json_encode($out);
