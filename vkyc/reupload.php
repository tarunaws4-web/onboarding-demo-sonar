<?php
/** Re-upload retained (encrypted) recording + captures that failed to reach S3.
 *  Called automatically when the report/agent panel opens (and on demand). Agent-only. */
define('VKYC_JSON', 1);
require_once __DIR__ . '/_guard.php';
header('Content-Type: application/json');

$actor = vkyc_actor();
if (!$actor || $actor['type'] !== 'agent') vkyc_deny();

$room  = trim((string)($_GET['room'] ?? $_POST['room'] ?? ''));
$appId = trim((string)($_GET['application_id'] ?? $_POST['application_id'] ?? ''));
/* resolve latest session room from application_id when room not given (eye-click) */
if ($room === '' && $appId !== '') {
    if ($rs = $mysqli->prepare("SELECT room_id FROM vkyc_sessions WHERE application_id=? ORDER BY id DESC LIMIT 1")) {
        $rs->bind_param('s', $appId); $rs->execute();
        $rr = $rs->get_result()->fetch_assoc(); $rs->close();
        if ($rr) $room = (string)$rr['room_id'];
    }
}
$sess = vkyc_session($mysqli, $room);
if (!$sess) { echo json_encode(['ok' => false, 'message' => 'no session']); exit; }

try {
    if (!isset($s3) || !isset($bucket)) { require __DIR__ . '/../auth/aws_config.php'; }
} catch (\Throwable $e) {}
if (!isset($s3, $bucket)) { echo json_encode(['ok' => false, 'message' => 'S3 not configured']); exit; }

$folder = $_ENV['AWS_BUCKET_FOLDER'] ?? '';
$base   = $_ENV['AWS_BASE_URL'] ?? '';
$recDone = false; $capDone = 0; $errs = [];

/* ---- recording ---- */
$recS3   = (string)($sess['rec_s3_key'] ?? '');
$recLocal= (string)($sess['rec_local'] ?? '');
if ($recS3 === '' && $recLocal !== '' && is_file($recLocal)) {
    try {
        $cipher = (string)file_get_contents($recLocal);
        $key = $folder . basename($recLocal);
        $s3->putObject(['Bucket' => $bucket, 'Key' => $key, 'Body' => $cipher, 'ContentType' => 'application/octet-stream', 'ServerSideEncryption' => 'AES256']);
        $store = $base . $key;
        if ($u = $mysqli->prepare("UPDATE vkyc_sessions SET recording_path=?, rec_s3_key=?, rec_local=NULL, rec_s3_err=NULL WHERE room_id=? LIMIT 1")) {
            $u->bind_param('sss', $store, $key, $room); $u->execute(); $u->close();
        }
        @unlink($recLocal);
        $recDone = true;
    } catch (\Throwable $e) {
        $errs[] = 'recording: ' . $e->getMessage();
        $em = substr($e->getMessage(), 0, 250);
        if ($ue = $mysqli->prepare("UPDATE vkyc_sessions SET rec_s3_err=? WHERE room_id=? LIMIT 1")) { $ue->bind_param('ss', $em, $room); $ue->execute(); $ue->close(); }
    }
} elseif ($recS3 !== '') {
    $recDone = true; /* already on S3 */
}

/* ---- captures (this room) ---- */
if ($q = $mysqli->prepare("SELECT id, local_path FROM vkyc_captures WHERE room_id=? AND (s3_key IS NULL OR s3_key='') AND local_path IS NOT NULL AND local_path<>''")) {
    $q->bind_param('s', $room); $q->execute(); $rs = $q->get_result();
    $rows = [];
    while ($r = $rs->fetch_assoc()) { $rows[] = $r; }
    $q->close();
    foreach ($rows as $r) {
        $lp = (string)$r['local_path'];
        if (!is_file($lp)) continue;
        try {
            $cipher = (string)file_get_contents($lp);
            $key = $folder . basename($lp);
            $s3->putObject(['Bucket' => $bucket, 'Key' => $key, 'Body' => $cipher, 'ContentType' => 'application/octet-stream', 'ServerSideEncryption' => 'AES256']);
            $store = $base . $key;
            $cid = (int)$r['id'];
            if ($u = $mysqli->prepare("UPDATE vkyc_captures SET path=?, s3_key=?, local_path=NULL WHERE id=? LIMIT 1")) {
                $u->bind_param('ssi', $store, $key, $cid); $u->execute(); $u->close();
            }
            @unlink($lp);
            $capDone++;
        } catch (\Throwable $e) { $errs[] = 'capture#' . $r['id'] . ': ' . $e->getMessage(); }
    }
}

echo json_encode(['ok' => true, 'recording' => $recDone, 'captures' => $capDone, 'errors' => $errs]);
