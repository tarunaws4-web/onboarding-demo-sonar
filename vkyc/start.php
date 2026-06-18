<?php
/** Admin starts a VKYC call for an application → creates/returns a ringing room. */
define('VKYC_JSON', 1);
require_once __DIR__ . '/_guard.php';
header('Content-Type: application/json');

$actor = vkyc_actor();
if (!$actor || $actor['type'] !== 'agent') vkyc_deny();
if (!vkyc_on('vkyc_enabled')) { echo json_encode(['ok' => false, 'message' => 'Video KYC is turned off in Settings.']); exit; }

$appId = trim((string)($_POST['application_id'] ?? $_GET['application_id'] ?? ''));
if ($appId === '') { echo json_encode(['ok' => false, 'message' => 'application_id required']); exit; }

/* application must exist */
$chk = $mysqli->prepare("SELECT id FROM business_applications WHERE id = ? LIMIT 1");
$chk->bind_param('s', $appId); $chk->execute();
if (!$chk->get_result()->fetch_assoc()) { $chk->close(); echo json_encode(['ok'=>false,'message'=>'Application not found']); exit; }
$chk->close();

$now = date('Y-m-d H:i:s');
$by  = $actor['email'] ?? 'unknown';

/* reuse an existing active room for this app, else make one — but ALWAYS (re)set it
   to 'ringing' so the merchant's dashboard shows the incoming call. */
$room = '';
if ($e = $mysqli->prepare("SELECT room_id FROM vkyc_sessions WHERE application_id = ? AND status IN ('ringing','live') ORDER BY id DESC LIMIT 1")) {
    $e->bind_param('s', $appId); $e->execute();
    $r = $e->get_result()->fetch_assoc(); $e->close();
    if ($r) $room = $r['room_id'];
}
if ($room !== '') {
    /* re-ring the existing room (clear any stale live/accept state) */
    $u = $mysqli->prepare("UPDATE vkyc_sessions SET status='ringing', accepted_at=NULL, ended_at=NULL, started_by=?, created_at=? WHERE room_id=?");
    $u->bind_param('sss', $by, $now, $room); $u->execute(); $u->close();
} else {
    $room = vkyc_new_room();
    $ins = $mysqli->prepare("INSERT INTO vkyc_sessions (room_id, application_id, status, started_by, created_at) VALUES (?,?, 'ringing', ?, ?)");
    $ins->bind_param('ssss', $room, $appId, $by, $now);
    $ins->execute(); $ins->close();
}
if (function_exists('createAuditLog')) createAuditLog($mysqli, $appId, $by, 'VKYC_CALL_STARTED', 'vkyc_sessions', $room, '', 'ringing');

echo json_encode(['ok' => true, 'room' => $room, 'agent_url' => 'agent.php?room=' . urlencode($room)]);
