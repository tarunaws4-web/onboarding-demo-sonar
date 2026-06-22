<?php
/**
 * VKYC session status control.
 *  action = get | accept | decline | end | decide
 *   accept/decline → merchant; decide(approve/reject) → agent; end → either.
 */
define('VKYC_JSON', 1);
require_once __DIR__ . '/_guard.php';
header('Content-Type: application/json');

$actor = vkyc_actor();
if (!$actor) vkyc_deny();

$room = trim((string)($_GET['room'] ?? $_POST['room'] ?? ''));
$sess = vkyc_session($mysqli, $room);
if (!$sess) { echo json_encode(['ok' => false, 'message' => 'room not found']); exit; }
if ($actor['type'] === 'merchant' && (string)$sess['application_id'] !== (string)($actor['app'] ?? '')) {
    http_response_code(403); echo json_encode(['ok' => false, 'message' => 'not your session']); exit;
}

$action = strtolower(trim((string)($_POST['action'] ?? $_GET['action'] ?? 'get')));
$appId  = (string)$sess['application_id'];
$now    = date('Y-m-d H:i:s');

if ($action === 'get') {
    echo json_encode(['ok' => true, 'status' => $sess['status'], 'decision' => $sess['decision'] ?? '']); exit;
}

if ($action === 'accept' && $actor['type'] === 'merchant') {
    $u = $mysqli->prepare("UPDATE vkyc_sessions SET status='live', accepted_at=? WHERE room_id=? AND status='ringing'");
    $u->bind_param('ss', $now, $room); $u->execute(); $u->close();
    if (function_exists('createAuditLog')) createAuditLog($mysqli, $appId, $actor['label'], 'VKYC_ACCEPTED', 'vkyc_sessions', $room, 'ringing', 'live');
    echo json_encode(['ok' => true, 'status' => 'live']); exit;
}

if ($action === 'decline' && $actor['type'] === 'merchant') {
    $u = $mysqli->prepare("UPDATE vkyc_sessions SET status='declined', ended_at=? WHERE room_id=?");
    $u->bind_param('ss', $now, $room); $u->execute(); $u->close();
    /* let the agent know immediately (their poll sees this) */
    $b = $mysqli->prepare("INSERT INTO vkyc_signals (room_id, sender, type, payload, created_at) VALUES (?, 'merchant','bye','declined',?)");
    $b->bind_param('ss', $room, $now); $b->execute(); $b->close();
    if (function_exists('createAuditLog')) createAuditLog($mysqli, $appId, $actor['label'], 'VKYC_DECLINED', 'vkyc_sessions', $room, 'ringing', 'declined');
    echo json_encode(['ok' => true, 'status' => 'declined']); exit;
}

if ($action === 'end') {
    $u = $mysqli->prepare("UPDATE vkyc_sessions SET status='ended', ended_at=? WHERE room_id=? AND status IN ('ringing','live')");
    $u->bind_param('ss', $now, $room); $u->execute(); $u->close();
    /* tell the peer to hang up */
    $b = $mysqli->prepare("INSERT INTO vkyc_signals (room_id, sender, type, payload, created_at) VALUES (?,?, 'bye','',?)");
    $sender = $actor['type']; $b->bind_param('sss', $room, $sender, $now); $b->execute(); $b->close();
    echo json_encode(['ok' => true, 'status' => 'ended']); exit;
}

if ($action === 'decide' && $actor['type'] === 'agent') {
    /* lock guard — only the lock holder (or admin) may record a decision */
    $lk = vkyc_lock_state($mysqli, $room);
    if (!vkyc_actor_can_edit($lk, (string)($actor['email'] ?? ''))) {
        echo json_encode(['ok' => false, 'message' => 'Locked by ' . $lk['by'] . ' — read only.']); exit;
    }
    $decision = strtolower(trim((string)($_POST['decision'] ?? '')));   // approve | reject
    $note     = trim((string)($_POST['note'] ?? ''));
    $checklistJson = trim((string)($_POST['checklist'] ?? ''));          // JSON from agent panel
    if (!in_array($decision, ['approve','reject'], true)) { echo json_encode(['ok'=>false,'message'=>'bad decision']); exit; }
    $kyc = $decision === 'approve' ? 'Verified' : 'Rejected';
    $by  = $actor['email'] ?? 'unknown';

    /* checklist (PII like names/ID numbers) → KMS-encrypted at rest */
    $encChecklist = null;
    if ($checklistJson !== '' && function_exists('encryptData')) { $encChecklist = encryptData($checklistJson); }

    /* call duration from accept → now */
    $durSec = null;
    if (!empty($sess['accepted_at'])) { $durSec = max(0, time() - strtotime((string)$sess['accepted_at'])); }

    $u = $mysqli->prepare("UPDATE vkyc_sessions SET status='ended', decision=?, decision_note=?, checklist=?, duration_sec=?, decided_by=?, decided_at=?, ended_at=? WHERE room_id=?");
    $u->bind_param('sssissss', $decision, $note, $encChecklist, $durSec, $by, $now, $now, $room); $u->execute(); $u->close();

    /* reflect on the application's KYC status */
    $k = $mysqli->prepare("UPDATE business_applications SET kycverification=? WHERE id=? LIMIT 1");
    $k->bind_param('ss', $kyc, $appId); $k->execute(); $k->close();

    /* consume any admin "allow VKYC" grant for this application — it was one-shot */
    @mysqli_query($mysqli, "CREATE TABLE IF NOT EXISTS vkyc_allow (application_id VARCHAR(64) NOT NULL PRIMARY KEY, allowed_by VARCHAR(190) NULL, allowed_at DATETIME NULL)");
    if ($da = $mysqli->prepare("DELETE FROM vkyc_allow WHERE application_id=?")) { $da->bind_param('s', $appId); $da->execute(); $da->close(); }

    /* a decision = Video KYC done → LOCK the session to the deciding agent
       (only an admin can reopen / re-do afterwards) */
    if (!$lk['locked']) {
        $lblA = (string)($actor['label'] ?? $by); $emA = strtolower((string)$by);
        if ($ll = $mysqli->prepare("UPDATE vkyc_sessions SET locked_by=?, locked_email=?, locked_at=? WHERE room_id=? LIMIT 1")) {
            $ll->bind_param('ssss', $lblA, $emA, $now, $room); $ll->execute(); $ll->close();
        }
    }

    if (function_exists('createAuditLog')) createAuditLog($mysqli, $appId, $by, 'VKYC_DECISION', 'business_applications', 'kycverification', '', $kyc . ($note !== '' ? ' — ' . $note : ''));
    echo json_encode(['ok' => true, 'status' => 'ended', 'decision' => $decision, 'kyc' => $kyc, 'locked' => true]); exit;
}

echo json_encode(['ok' => false, 'message' => 'unknown action']);
