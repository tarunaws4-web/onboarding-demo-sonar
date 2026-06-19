<?php
/** VKYC session lock — one agent "owns" the session; others are read-only.
 *  action = state | lock | unlock
 *  Rule: once locked, ONLY an admin (or the agent who locked it) can unlock. */
define('VKYC_JSON', 1);
require_once __DIR__ . '/_guard.php';
header('Content-Type: application/json');

$actor = vkyc_actor();
if (!$actor || $actor['type'] !== 'agent') vkyc_deny();

$room = trim((string)($_GET['room'] ?? $_POST['room'] ?? ''));
$sess = vkyc_session($mysqli, $room);
if (!$sess) { echo json_encode(['ok' => false, 'message' => 'room not found']); exit; }

$action = strtolower(trim((string)($_POST['action'] ?? $_GET['action'] ?? 'state')));
$email  = strtolower((string)($actor['email'] ?? ''));
$label  = (string)($actor['label'] ?? $email);
$isAdmin = function_exists('is_admin_session') ? is_admin_session() : false;
$appId  = (string)$sess['application_id'];

$lock = vkyc_lock_state($mysqli, $room);

if ($action === 'state') {
    echo json_encode(['ok' => true, 'lock' => $lock, 'me' => $email, 'is_admin' => $isAdmin,
        'can_edit' => vkyc_actor_can_edit($lock, $email), 'can_unlock' => ($lock['locked'] && ($isAdmin || strtolower($lock['email']) === $email)),
        'mloc' => ['lat' => (string)($sess['merchant_lat'] ?? ''), 'lng' => (string)($sess['merchant_lng'] ?? ''), 'addr' => (string)($sess['merchant_addr'] ?? '')]]);
    exit;
}

if ($action === 'lock') {
    if ($lock['locked'] && strtolower($lock['email']) !== $email) {
        echo json_encode(['ok' => false, 'message' => 'Already locked by ' . $lock['by'], 'lock' => $lock]); exit;
    }
    $now = date('Y-m-d H:i:s');
    if ($u = $mysqli->prepare("UPDATE vkyc_sessions SET locked_by=?, locked_email=?, locked_at=? WHERE room_id=? LIMIT 1")) {
        $u->bind_param('ssss', $label, $email, $now, $room); $u->execute(); $u->close();
    }
    if (function_exists('createAuditLog')) createAuditLog($mysqli, $appId, $email, 'VKYC_LOCKED', 'vkyc_sessions', $room, '', $label);
    echo json_encode(['ok' => true, 'lock' => vkyc_lock_state($mysqli, $room)]); exit;
}

if ($action === 'unlock') {
    if (!$lock['locked']) { echo json_encode(['ok' => true, 'lock' => $lock]); exit; }
    if (!($isAdmin || strtolower($lock['email']) === $email)) {
        echo json_encode(['ok' => false, 'message' => 'Only an admin (or the locking agent) can unlock.']); exit;
    }
    if ($u = $mysqli->prepare("UPDATE vkyc_sessions SET locked_by=NULL, locked_email=NULL, locked_at=NULL WHERE room_id=? LIMIT 1")) {
        $u->bind_param('s', $room); $u->execute(); $u->close();
    }
    if (function_exists('createAuditLog')) createAuditLog($mysqli, $appId, $email, 'VKYC_UNLOCKED', 'vkyc_sessions', $room, $lock['by'], '');
    echo json_encode(['ok' => true, 'lock' => vkyc_lock_state($mysqli, $room)]); exit;
}

echo json_encode(['ok' => false, 'message' => 'unknown action']);
