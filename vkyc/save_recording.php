<?php
/** Save the full call recording (.webm) — KMS-encrypted (AES-256-GCM).
 *  RELIABILITY: we write the encrypted copy LOCALLY and record it in the DB FIRST,
 *  THEN try S3. So even if the S3 upload is slow / times out / 502s, the recording is
 *  never lost — it stays in /recordings and the panel shows it + an upload button. */
define('VKYC_JSON', 1);
require_once __DIR__ . '/_guard.php';
@set_time_limit(0);   /* large recordings: don't let PHP kill the encrypt/upload */
header('Content-Type: application/json');

$actor = vkyc_actor();
if (!$actor || $actor['type'] !== 'agent') vkyc_deny();

$room = trim((string)($_POST['room'] ?? ''));
$sess = vkyc_session($mysqli, $room);
if (!$sess) { echo json_encode(['ok' => false, 'room' => $room, 'message' => 'room not found']); exit; }
$appId = (string)$sess['application_id'];

$uerr = ['1'=>'exceeds upload_max_filesize','2'=>'exceeds MAX_FILE_SIZE','3'=>'partial upload','6'=>'no temp dir','7'=>'cannot write to disk','8'=>'stopped by extension'];
if (!isset($_FILES['recording'])) { echo json_encode(['ok' => false, 'message' => 'No recording received (raise post_max_size / upload_max_filesize)']); exit; }
if ($_FILES['recording']['error'] !== UPLOAD_ERR_OK) {
    echo json_encode(['ok' => false, 'message' => 'Upload error: ' . ($uerr[(string)$_FILES['recording']['error']] ?? ('code ' . $_FILES['recording']['error']))]); exit;
}

$raw = @file_get_contents($_FILES['recording']['tmp_name']);
if ($raw === false || strlen($raw) < 100) { echo json_encode(['ok' => false, 'message' => 'Empty recording']); exit; }

/* encrypt the whole blob */
$enc = vkyc_blob_encrypt($raw);
if ($enc === null) { echo json_encode(['ok' => false, 'message' => 'Encryption failed (KMS).']); exit; }
$cipher = $enc['cipher'];
$meta   = $enc['meta'];

/* deterministic name PER APPLICATION → re-KYC overwrites the same object (no bloat) */
$name = $appId . '_recordings_1.webm.enc';

/* duration (accept → now), IST */
$durSec = null;
if (!empty($sess['accepted_at'])) { $durSec = max(0, time() - strtotime((string)$sess['accepted_at'])); }

/* ---- STEP 1: write encrypted copy locally + record it NOW (never lose it) ---- */
$dir = vkyc_dir('recordings');
$recLocal = $dir . '/' . $name;
if (@file_put_contents($recLocal, $cipher) === false || !is_file($recLocal)) {
    echo json_encode(['ok' => false, 'message' => 'Could not write recording to disk (check /vkyc/recordings permissions)']); exit;
}
if ($u = $mysqli->prepare("UPDATE vkyc_sessions SET recording_path='', rec_enc_meta=?, rec_s3_key=NULL, rec_local=?, rec_s3_err=NULL, duration_sec=COALESCE(duration_sec, ?) WHERE room_id=? LIMIT 1")) {
    $u->bind_param('ssis', $meta, $recLocal, $durSec, $room); $u->execute(); $u->close();
}

/* ---- STEP 2: try S3. On success, point to S3 + delete local. On fail, keep local + store reason ---- */
$s3Key = ''; $store = ''; $s3err = '';
try {
    if (!isset($s3) || !isset($bucket)) { require __DIR__ . '/../auth/aws_config.php'; }
    if (isset($s3, $bucket)) {
        $key = ($_ENV['AWS_BUCKET_FOLDER'] ?? '') . $name;
        $s3->putObject(['Bucket' => $bucket, 'Key' => $key, 'Body' => $cipher, 'ContentType' => 'application/octet-stream', 'ServerSideEncryption' => 'AES256']);
        $s3Key = $key;
        $store = ($_ENV['AWS_BASE_URL'] ?? '') . $key;
    } else { $s3err = 'aws_config did not provide $s3/$bucket'; }
} catch (\Throwable $e) { $s3err = $e->getMessage(); }

if ($s3Key !== '') {
    if ($u2 = $mysqli->prepare("UPDATE vkyc_sessions SET recording_path=?, rec_s3_key=?, rec_local=NULL, rec_s3_err=NULL WHERE room_id=? LIMIT 1")) {
        $u2->bind_param('sss', $store, $s3Key, $room); $u2->execute(); $u2->close();
    }
    @unlink($recLocal);
} else {
    $errShort = substr($s3err ?: 'cloud unreachable', 0, 250);
    if ($u3 = $mysqli->prepare("UPDATE vkyc_sessions SET rec_s3_err=? WHERE room_id=? LIMIT 1")) {
        $u3->bind_param('ss', $errShort, $room); $u3->execute(); $u3->close();
    }
}

$by = $actor['email'] ?? 'unknown';
if (function_exists('createAuditLog')) createAuditLog($mysqli, $appId, $by, 'VKYC_RECORDING_SAVED', 'vkyc_sessions', $room, '', ($s3Key !== '' ? 's3' : 'local-pending'));

echo json_encode([
    'ok'       => true,
    'storage'  => $s3Key !== '' ? 's3' : 'local',
    'needs_reupload' => $s3Key === '',
    'url'      => 'media.php?type=recording&room=' . urlencode($room),
    's3_error' => $s3Key !== '' ? '' : $s3err,
]);
