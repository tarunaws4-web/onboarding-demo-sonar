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

/* ---- SALVAGE: an interrupted recording upload leaves a .part file with the bytes
   that did reach the server. If nothing was finalized, encrypt+keep that partial so
   it isn't lost (a truncated webm still plays up to the cut). Runs before S3. ---- */
$__part = vkyc_dir('recordings') . '/.part_' . preg_replace('/[^A-Za-z0-9]/', '', $room);
if (empty($sess['rec_s3_key']) && empty($sess['rec_local']) && empty($sess['rec_enc_meta']) && is_file($__part) && filesize($__part) > 2000) {
    $raw = @file_get_contents($__part);
    if ($raw !== false && strlen($raw) > 2000) {
        $enc = vkyc_blob_encrypt($raw);
        if ($enc !== null) {
            $rl = vkyc_dir('recordings') . '/' . (string)$sess['application_id'] . '_recordings_1.webm.enc';
            if (@file_put_contents($rl, $enc['cipher']) !== false) {
                $dur = null; if (!empty($sess['accepted_at'])) $dur = max(0, time() - strtotime((string)$sess['accepted_at']));
                if ($su = $mysqli->prepare("UPDATE vkyc_sessions SET rec_enc_meta=?, rec_local=?, rec_s3_err='recovered from interrupted upload', duration_sec=COALESCE(duration_sec,?) WHERE room_id=? LIMIT 1")) {
                    $su->bind_param('ssis', $enc['meta'], $rl, $dur, $room); $su->execute(); $su->close();
                }
                @unlink($__part);
                $sess['rec_local'] = $rl; $sess['rec_s3_key'] = ''; $sess['rec_enc_meta'] = $enc['meta'];
            }
        }
    }
}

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
