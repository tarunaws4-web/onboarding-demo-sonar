<?php
/** Save a VKYC screenshot → S3 (AES256). Local temp first, deleted after upload. */
define('VKYC_JSON', 1);
require_once __DIR__ . '/_guard.php';
header('Content-Type: application/json');

$actor = vkyc_actor();
if (!$actor || $actor['type'] !== 'agent') vkyc_deny();

$room = trim((string)($_POST['room'] ?? ''));
$sess = vkyc_session($mysqli, $room);
if (!$sess) { echo json_encode(['ok' => false, 'message' => 'room not found']); exit; }
$appId = (string)$sess['application_id'];

$data = (string)($_POST['image'] ?? '');
if (strpos($data, 'base64,') !== false) $data = substr($data, strpos($data, 'base64,') + 7);
$bin = base64_decode($data, true);
if ($bin === false || strlen($bin) < 100) { echo json_encode(['ok' => false, 'message' => 'no image']); exit; }

$dir  = vkyc_dir('captures');
$name = $appId . '_vkyc_' . date('Ymd_His') . '_' . random_int(100, 999) . '.png';
$tmp  = $dir . '/' . $name;
if (@file_put_contents($tmp, $bin) === false) {
    $e = error_get_last();
    echo json_encode(['ok' => false, 'message' => 'Temp write failed: ' . ($e['message'] ?? 'unknown')]); exit;
}

/* upload to S3; local temp is ALWAYS deleted (no clutter). S3 fail = error, no DB row. */
$store = ''; $s3err = '';
try {
    if (!isset($s3) || !isset($bucket)) { require __DIR__ . '/../auth/aws_config.php'; }
    if (isset($s3, $bucket)) {
        $key = ($_ENV['AWS_BUCKET_FOLDER'] ?? '') . $name;
        $s3->putObject(['Bucket' => $bucket, 'Key' => $key, 'SourceFile' => $tmp, 'ContentType' => 'image/png', 'ServerSideEncryption' => 'AES256']);
        $store = ($_ENV['AWS_BASE_URL'] ?? '') . $key;
    } else { $s3err = 'aws_config did not provide $s3/$bucket'; }
} catch (\Throwable $e) { $s3err = $e->getMessage(); }

@unlink($tmp);   /* delete the local temp regardless of S3 outcome */

if ($store === '') { echo json_encode(['ok' => false, 'message' => 'Not uploaded to cloud (S3): ' . ($s3err ?: 'unknown')]); exit; }

$by  = $actor['email'] ?? 'unknown';
$now = date('Y-m-d H:i:s');
$st = $mysqli->prepare("INSERT INTO vkyc_captures (room_id, application_id, path, captured_by, created_at) VALUES (?,?,?,?,?)");
$st->bind_param('sssss', $room, $appId, $store, $by, $now); $st->execute(); $st->close();

if (function_exists('createAuditLog')) createAuditLog($mysqli, $appId, $by, 'VKYC_CAPTURE', 'vkyc_captures', $room, '', $store);
echo json_encode(['ok' => true, 'storage' => 's3', 'url' => $store]);
