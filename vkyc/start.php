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

/* once Video KYC is marked done (latest session locked), only an admin can
   re-do it. Non-admin staff are blocked from starting a fresh call. */
$isAdmin = function_exists('is_admin_session') ? is_admin_session() : false;
if (!$isAdmin) {
    if ($dchk = $mysqli->prepare("SELECT locked_email FROM vkyc_sessions WHERE application_id=? ORDER BY id DESC LIMIT 1")) {
        $dchk->bind_param('s', $appId); $dchk->execute();
        $drow = $dchk->get_result()->fetch_assoc(); $dchk->close();
        if ($drow && !empty($drow['locked_email'])) {
            echo json_encode(['ok' => false, 'message' => 'Video KYC already done — only an admin can re-do it.']); exit;
        }
    }
    /* a Verified application is locked for non-admins UNLESS an admin has Allowed it */
    $isVerified = false;
    if ($vst = $mysqli->prepare("SELECT status FROM business_applications WHERE id=? LIMIT 1")) {
        $vst->bind_param('s', $appId); $vst->execute();
        $vrow = $vst->get_result()->fetch_assoc(); $vst->close();
        $isVerified = $vrow && strtolower(trim((string)($vrow['status'] ?? ''))) === 'verified';
    }
    if ($isVerified) {
        @mysqli_query($mysqli, "CREATE TABLE IF NOT EXISTS vkyc_allow (application_id VARCHAR(64) NOT NULL PRIMARY KEY, allowed_by VARCHAR(190) NULL, allowed_at DATETIME NULL)");
        $allowed = false;
        if ($ac = $mysqli->prepare("SELECT 1 FROM vkyc_allow WHERE application_id=? LIMIT 1")) {
            $ac->bind_param('s', $appId); $ac->execute(); $allowed = (bool)$ac->get_result()->fetch_row(); $ac->close();
        }
        if (!$allowed) {
            echo json_encode(['ok' => false, 'message' => 'Application is Verified — ask an admin to Allow Video KYC.']); exit;
        }
    }
}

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
/* clean slate: drop any stale signals from earlier attempts in this room so the
   fresh offer/answer isn't confused with old ones (and no stale 'bye' replays). */
if ($ds = $mysqli->prepare("DELETE FROM vkyc_signals WHERE room_id = ?")) { $ds->bind_param('s', $room); $ds->execute(); $ds->close(); }

if (function_exists('createAuditLog')) createAuditLog($mysqli, $appId, $by, 'VKYC_CALL_STARTED', 'vkyc_sessions', $room, '', 'ringing');

echo json_encode(['ok' => true, 'room' => $room, 'agent_url' => 'agent.php?room=' . urlencode($room)]);
