<?php
/** VKYC report for an application — latest session + checklist (decrypted) + captures + recording. */
define('VKYC_JSON', 1);
require_once __DIR__ . '/_guard.php';
header('Content-Type: application/json');

$actor = vkyc_actor();
if (!$actor || $actor['type'] !== 'agent') vkyc_deny();

$appId = trim((string)($_GET['application_id'] ?? $_POST['application_id'] ?? ''));
if ($appId === '') { echo json_encode(['ok' => false, 'message' => 'application_id required']); exit; }

$sess = null;
if ($st = $mysqli->prepare("SELECT * FROM vkyc_sessions WHERE application_id = ? ORDER BY id DESC LIMIT 1")) {
    $st->bind_param('s', $appId); $st->execute();
    $sess = $st->get_result()->fetch_assoc(); $st->close();
}
if (!$sess) { echo json_encode(['ok' => true, 'has' => false]); exit; }

$room = $sess['room_id'];
$checklist = null;
if (!empty($sess['checklist'])) { $j = vkyc_decrypt($sess['checklist']); $checklist = json_decode($j, true); }

/* path is either a full S3 URL (http…) or a root-relative local path (vkyc/…);
   the report opens from a root page so both are used as-is. */
$webUrl = function ($p) { $p = (string)$p; return (stripos($p, 'http') === 0) ? $p : $p; };

$caps = [];
if ($c = $mysqli->prepare("SELECT path, created_at FROM vkyc_captures WHERE room_id = ? ORDER BY id ASC")) {
    $c->bind_param('s', $room); $c->execute(); $r = $c->get_result();
    while ($row = $r->fetch_assoc()) { $caps[] = ['url' => $webUrl($row['path']), 'at' => $row['created_at']]; }
    $c->close();
}

echo json_encode([
    'ok'   => true, 'has' => true,
    'room' => $room,
    'application_id' => $appId,
    'status'    => $sess['status'],
    'decision'  => $sess['decision'] ?? '',
    'note'      => $sess['decision_note'] ?? '',
    'decided_by'=> $sess['decided_by'] ?? '',
    'started_by'=> $sess['started_by'] ?? '',
    'created_at'  => $sess['created_at'] ?? '',
    'accepted_at' => $sess['accepted_at'] ?? '',
    'ended_at'    => $sess['ended_at'] ?? '',
    'duration_sec'=> $sess['duration_sec'] ?? null,
    'recording'   => !empty($sess['recording_path']) ? $webUrl($sess['recording_path']) : '',
    'checklist'   => $checklist,
    'captures'    => $caps,
]);
