<?php
/**
 * VKYC signaling over PHP polling.
 *  GET  ?action=poll&room=..&after=ID   → new signals from the OTHER peer
 *  POST  action=send room type payload  → push a signal (offer/answer/ice/bye)
 */
define('VKYC_JSON', 1);
require_once __DIR__ . '/_guard.php';
header('Content-Type: application/json');

$actor = vkyc_actor();
if (!$actor) vkyc_deny();

$room = trim((string)($_GET['room'] ?? $_POST['room'] ?? ''));
$sess = vkyc_session($mysqli, $room);
if (!$sess) { echo json_encode(['ok' => false, 'message' => 'room not found']); exit; }

/* merchant can only touch its own application's room */
if ($actor['type'] === 'merchant' && (string)$sess['application_id'] !== (string)($actor['app'] ?? '')) {
    http_response_code(403); echo json_encode(['ok' => false, 'message' => 'not your session']); exit;
}

$role   = $actor['type'];   // agent | merchant
$action = strtolower(trim((string)($_GET['action'] ?? $_POST['action'] ?? 'poll')));

/* presence heartbeat — record that THIS side is alive right now. Lets the peer
   tell a quick refresh (resumes polling in a few seconds) apart from a closed
   tab (stops polling for good). */
$__seenCol = ($role === 'agent') ? 'seen_agent' : 'seen_merchant';
@$mysqli->query("UPDATE vkyc_sessions SET `$__seenCol` = '" . date('Y-m-d H:i:s') . "' WHERE room_id = '" . $mysqli->real_escape_string($room) . "'");

if ($action === 'send') {
    $type    = strtolower(trim((string)($_POST['type'] ?? '')));
    $payload = (string)($_POST['payload'] ?? '');
    if (!in_array($type, ['offer','answer','ice','bye','chat'], true)) { echo json_encode(['ok'=>false,'message'=>'bad type']); exit; }
    if (strlen($payload) > 200000) { echo json_encode(['ok'=>false,'message'=>'payload too large']); exit; }
    $now = date('Y-m-d H:i:s');
    $st = $mysqli->prepare("INSERT INTO vkyc_signals (room_id, sender, type, payload, created_at) VALUES (?,?,?,?,?)");
    $st->bind_param('sssss', $room, $role, $type, $payload, $now);
    $st->execute(); $st->close();
    echo json_encode(['ok' => true]); exit;
}

/* poll — signals from the OTHER peer only */
$after = (int)($_GET['after'] ?? $_POST['after'] ?? 0);
$out = [];
if ($st = $mysqli->prepare("SELECT id, sender, type, payload FROM vkyc_signals WHERE room_id = ? AND sender <> ? AND id > ? ORDER BY id ASC LIMIT 100")) {
    $st->bind_param('ssi', $room, $role, $after);
    $st->execute(); $res = $st->get_result();
    while ($r = $res->fetch_assoc()) { $out[] = ['id'=>(int)$r['id'],'type'=>$r['type'],'payload'=>$r['payload']]; }
    $st->close();
}

/* how long since the OTHER peer was last seen (null = never). The client uses
   this to detect a closed tab (peer_age keeps growing) vs a refresh (resets). */
$peerCol = ($role === 'agent') ? 'seen_merchant' : 'seen_agent';
$peerAge = null;
if ($ps = $mysqli->prepare("SELECT `$peerCol` AS seen FROM vkyc_sessions WHERE room_id = ? LIMIT 1")) {
    $ps->bind_param('s', $room); $ps->execute();
    $pr = $ps->get_result()->fetch_assoc(); $ps->close();
    if ($pr && !empty($pr['seen'])) $peerAge = max(0, time() - strtotime((string)$pr['seen'])); /* IST-consistent */
}

echo json_encode(['ok' => true, 'status' => $sess['status'], 'signals' => $out, 'peer_age' => $peerAge]);
