<?php
/** Save the full call recording (.webm) → S3 (AES256). Local temp first, deleted after upload. */
define('VKYC_JSON', 1);
require_once __DIR__ . '/_guard.php';
header('Content-Type: application/json');

$actor = vkyc_actor();
if (!$actor || $actor['type'] !== 'agent') vkyc_deny();

$room = trim((string)($_POST['room'] ?? ''));
$sess = vkyc_session($mysqli, $room);
// if (!$sess) { echo json_encode(['ok' => false, 'message' => 'room not found']); exit; }
if(!$sess){

    error_log("ROOM NOT FOUND=".$room);

    $q = mysqli_query($mysqli,

        "SELECT room_id,status FROM vkyc_sessions ORDER BY id DESC LIMIT 10"

    );

    while($r = mysqli_fetch_assoc($q)){

        error_log(print_r($r,true));

    }

    echo json_encode([

        'ok'=>false,

        'room'=>$room,

        'message'=>'room not found'

    ]);

    exit;

}
$appId = (string)$sess['application_id'];

$uerr = ['1'=>'exceeds upload_max_filesize','2'=>'exceeds MAX_FILE_SIZE','3'=>'partial upload','6'=>'no temp dir','7'=>'cannot write to disk','8'=>'stopped by extension'];
if (!isset($_FILES['recording'])) { echo json_encode(['ok' => false, 'message' => 'No recording received (too large? raise post_max_size / upload_max_filesize)']); exit; }
if ($_FILES['recording']['error'] !== UPLOAD_ERR_OK) {
    echo json_encode(['ok' => false, 'message' => 'Upload error: ' . ($uerr[(string)$_FILES['recording']['error']] ?? ('code ' . $_FILES['recording']['error']))]); exit;
}

$dir  = vkyc_dir('recordings');
/* deterministic name per session (room) → one file per merchant call, re-upload overwrites */
$name = $appId . '_vkyc_' . $room . '.webm';
$tmp  = $dir . '/' . $name;
if (!@move_uploaded_file($_FILES['recording']['tmp_name'], $tmp) && !@copy($_FILES['recording']['tmp_name'], $tmp)) {
    $e = error_get_last();
    echo json_encode(['ok' => false, 'message' => 'Temp save failed: ' . ($e['message'] ?? 'move/copy failed')]); exit;
}

$store = ''; $s3err = '';
try {
    if (!isset($s3) || !isset($bucket)) { require __DIR__ . '/../auth/aws_config.php'; }
    if (isset($s3, $bucket)) {
        $key = ($_ENV['AWS_BUCKET_FOLDER'] ?? '') . $name;
        $s3->putObject(['Bucket' => $bucket, 'Key' => $key, 'SourceFile' => $tmp, 'ContentType' => 'video/webm', 'ServerSideEncryption' => 'AES256']);
        $store = ($_ENV['AWS_BASE_URL'] ?? '') . $key;
    } else { $s3err = 'aws_config did not provide $s3/$bucket'; }
} catch (\Throwable $e) { $s3err = $e->getMessage(); }

@unlink($tmp);   /* delete local temp regardless of S3 outcome */

if ($store === '') { echo json_encode(['ok' => false, 'message' => 'Not uploaded to cloud (S3): ' . ($s3err ?: 'unknown')]); exit; }

$u = $mysqli->prepare("UPDATE vkyc_sessions SET recording_path=? WHERE room_id=? LIMIT 1");
$u->bind_param('ss', $store, $room); $u->execute(); $u->close();

$by = $actor['email'] ?? 'unknown';
if (function_exists('createAuditLog')) createAuditLog($mysqli, $appId, $by, 'VKYC_RECORDING_SAVED', 'vkyc_sessions', $room, '', $store);
echo json_encode(['ok' => true, 'storage' => 's3', 'path' => $store]);
