<?php
/** Saved in-call chat for a room (from vkyc_signals, type='chat'). Agent-only.
 *  GET: application_id (latest room) OR room */
define('VKYC_JSON', 1);
require_once __DIR__ . '/_guard.php';
header('Content-Type: application/json');

$actor = vkyc_actor();
if (!$actor || $actor['type'] !== 'agent') vkyc_deny();

$room  = trim((string)($_GET['room'] ?? ''));
$appId = trim((string)($_GET['application_id'] ?? ''));

if ($room === '' && $appId !== '') {
    if ($st = $mysqli->prepare("SELECT room_id FROM vkyc_sessions WHERE application_id=? ORDER BY id DESC LIMIT 1")) {
        $st->bind_param('s', $appId); $st->execute();
        $r = $st->get_result()->fetch_assoc(); $st->close();
        if ($r) $room = (string)$r['room_id'];
    }
}
if ($room === '') { echo json_encode(['ok' => true, 'chat' => [], 'count' => 0]); exit; }

$chat = [];
if ($st = $mysqli->prepare("SELECT sender, payload, created_at FROM vkyc_signals WHERE room_id=? AND type='chat' ORDER BY id ASC")) {
    $st->bind_param('s', $room); $st->execute();
    $rs = $st->get_result();
    while ($row = $rs->fetch_assoc()) {
        $text = '';
        $p = json_decode((string)$row['payload'], true);
        if (is_array($p) && isset($p['text'])) $text = (string)$p['text'];
        elseif (is_string($p))                 $text = $p;
        else                                    $text = (string)$row['payload'];
        if (trim($text) === '') continue;
        $chat[] = ['sender' => (string)$row['sender'], 'text' => $text, 'at' => (string)$row['created_at']];
    }
    $st->close();
}
echo json_encode(['ok' => true, 'room' => $room, 'chat' => $chat, 'count' => count($chat)]);
