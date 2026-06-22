<?php
/** Save the full call recording (.webm) — KMS-encrypted.
 *  Uploaded in SMALL CHUNKS (so large recordings never hit a proxy size limit / 502).
 *  Server appends chunks → on the last chunk: encrypt → store LOCALLY + record in DB.
 *  The S3 push happens separately via reupload.php (kept out of this request so it
 *  can never 502). The recording is therefore never lost. */
define('VKYC_JSON', 1);
require_once __DIR__ . '/_guard.php';
@set_time_limit(0);
header('Content-Type: application/json');

$actor = vkyc_actor();
if (!$actor || $actor['type'] !== 'agent') vkyc_deny();

$room = trim((string)($_POST['room'] ?? ''));
$sess = vkyc_session($mysqli, $room);
if (!$sess) { echo json_encode(['ok' => false, 'room' => $room, 'message' => 'room not found']); exit; }
$appId = (string)$sess['application_id'];

$dir = vkyc_dir('recordings');
$idx   = isset($_POST['idx'])   ? (int)$_POST['idx']   : -1;
$total = isset($_POST['total']) ? (int)$_POST['total'] : -1;

/* SOURCE file to encrypt — we NEVER load the whole recording into memory
   (a 180 MB file + GCM in RAM = memory_limit blow → 500). Instead we keep a
   path and stream-encrypt it block-by-block (AES-256-CTR). */
$srcPath = '';
$cleanupSrc = false;

if ($idx >= 0 && $total > 0) {
    /* ---- chunked mode ---- */
    $partKey = preg_replace('/[^A-Za-z0-9]/', '', $room);
    $part    = $dir . '/.part_' . $partKey;
    if ($idx === 0) { @unlink($part); }   /* fresh start */
    if (!isset($_FILES['chunk']) || $_FILES['chunk']['error'] !== UPLOAD_ERR_OK) { echo json_encode(['ok' => false, 'message' => 'chunk upload error']); exit; }
    $fh = @fopen($part, 'ab');
    if (!$fh) { echo json_encode(['ok' => false, 'message' => 'cannot open part file (check /vkyc/recordings permissions)']); exit; }
    /* stream the uploaded chunk into the part file (no big in-memory copy) */
    $cin = @fopen($_FILES['chunk']['tmp_name'], 'rb');
    if (!$cin) { fclose($fh); echo json_encode(['ok' => false, 'message' => 'chunk read failed']); exit; }
    stream_copy_to_stream($cin, $fh); fclose($cin); fclose($fh);
    if ($idx < $total - 1) { echo json_encode(['ok' => true, 'partial' => true, 'idx' => $idx]); exit; }   /* more chunks coming */
    if (!is_file($part) || filesize($part) < 100) { @unlink($part); echo json_encode(['ok' => false, 'message' => 'assembled file empty']); exit; }
    $srcPath = $part; $cleanupSrc = true;
} else {
    /* ---- legacy single-shot mode ---- */
    $uerr = ['1'=>'exceeds upload_max_filesize','2'=>'exceeds MAX_FILE_SIZE','3'=>'partial upload','6'=>'no temp dir','7'=>'cannot write to disk','8'=>'stopped by extension'];
    if (!isset($_FILES['recording'])) { echo json_encode(['ok' => false, 'message' => 'No recording received']); exit; }
    if ($_FILES['recording']['error'] !== UPLOAD_ERR_OK) { echo json_encode(['ok' => false, 'message' => 'Upload error: ' . ($uerr[(string)$_FILES['recording']['error']] ?? ('code ' . $_FILES['recording']['error']))]); exit; }
    if (($_FILES['recording']['size'] ?? 0) < 100) { echo json_encode(['ok' => false, 'message' => 'Empty recording']); exit; }
    $srcPath = $_FILES['recording']['tmp_name'];   // already on disk → encrypt straight from here
}

/* stream-encrypt (CTR) src → local .enc + record in DB (S3 handled later by reupload.php) */
$name     = $appId . '_recordings_1.webm.enc';
$recLocal = $dir . '/' . $name;
$enc = vkyc_blob_encrypt_file($srcPath, $recLocal);
if ($cleanupSrc) { @unlink($srcPath); }
if ($enc === null) { echo json_encode(['ok' => false, 'message' => 'Encryption failed (KMS / disk).']); exit; }
if (!is_file($recLocal)) { echo json_encode(['ok' => false, 'message' => 'Could not write recording to disk']); exit; }

$durSec = null;
if (!empty($sess['accepted_at'])) { $durSec = max(0, time() - strtotime((string)$sess['accepted_at'])); }

if ($u = $mysqli->prepare("UPDATE vkyc_sessions SET recording_path='', rec_enc_meta=?, rec_s3_key=NULL, rec_local=?, rec_s3_err='cloud upload pending', duration_sec=COALESCE(duration_sec, ?) WHERE room_id=? LIMIT 1")) {
    $u->bind_param('ssis', $enc['meta'], $recLocal, $durSec, $room); $u->execute(); $u->close();
}

$by = $actor['email'] ?? 'unknown';
if (function_exists('createAuditLog')) createAuditLog($mysqli, $appId, $by, 'VKYC_RECORDING_SAVED', 'vkyc_sessions', $room, '', 'local');

echo json_encode([
    'ok'      => true,
    'partial' => false,
    'storage' => 'local',
    'needs_reupload' => true,
    'url'     => 'media.php?type=recording&room=' . urlencode($room),
]);
