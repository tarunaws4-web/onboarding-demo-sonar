<?php
/** Save a VKYC screenshot — KMS-encrypted (AES-256-GCM) → S3 ciphertext.
 *  S3 fail = keep encrypted copy locally (served later via media.php / re-upload). */
define('VKYC_JSON', 1);
require_once __DIR__ . '/_guard.php';
header('Content-Type: application/json');

$actor = vkyc_actor();
if (!$actor || $actor['type'] !== 'agent') vkyc_deny();

$room = trim((string)($_POST['room'] ?? ''));
$sess = vkyc_session($mysqli, $room);
if (!$sess) { echo json_encode(['ok' => false, 'message' => 'room not found']); exit; }
$appId = (string)$sess['application_id'];

/* lock guard — only the lock holder may capture once a session is locked */
$lock = vkyc_lock_state($mysqli, $room);
if (!vkyc_actor_can_edit($lock, (string)($actor['email'] ?? ''))) {
    echo json_encode(['ok' => false, 'message' => 'Locked by ' . $lock['by'] . ' — read only.']); exit;
}

$data = (string)($_POST['image'] ?? '');
if (strpos($data, 'base64,') !== false) $data = substr($data, strpos($data, 'base64,') + 7);
$bin = base64_decode($data, true);
if ($bin === false || strlen($bin) < 100) { echo json_encode(['ok' => false, 'message' => 'no image']); exit; }

/* encrypt */
$enc = vkyc_blob_encrypt($bin);
if ($enc === null) { echo json_encode(['ok' => false, 'message' => 'Encryption failed (KMS).']); exit; }
$cipher = $enc['cipher'];
$meta   = $enc['meta'];

/* sequential name per application → re-KYC overwrites _1,_2,_3 (no S3 bloat).
   seq = (#captures already in this room) + 1 */
$seq = 1;
if ($cq = $mysqli->prepare("SELECT COUNT(*) AS n FROM vkyc_captures WHERE room_id=?")) {
    $cq->bind_param('s', $room); $cq->execute();
    $cr = $cq->get_result()->fetch_assoc(); $cq->close();
    $seq = (int)($cr['n'] ?? 0) + 1;
}
$name  = preg_replace('/[^A-Za-z0-9]/', '', $appId) . '_captures_' . $seq . '.png.enc';
$s3Key = ''; $localPath = ''; $store = ''; $s3err = '';

/* try S3 (object body = ciphertext) */
try {
    if (!isset($s3) || !isset($bucket)) { require __DIR__ . '/../auth/aws_config.php'; }
    if (isset($s3, $bucket)) {
        $key = ($_ENV['AWS_BUCKET_FOLDER'] ?? '') . $name;
        $s3->putObject(['Bucket' => $bucket, 'Key' => $key, 'Body' => $cipher, 'ContentType' => 'application/octet-stream', 'ServerSideEncryption' => 'AES256']);
        $s3Key = $key;
        $store = ($_ENV['AWS_BASE_URL'] ?? '') . $key;
    } else { $s3err = 'aws_config did not provide $s3/$bucket'; }
} catch (\Throwable $e) { $s3err = $e->getMessage(); }

/* S3 failed → retain the ENCRYPTED bytes locally so nothing is lost */
if ($s3Key === '') {
    $dir = vkyc_dir('captures');
    $localPath = $dir . '/' . $name;
    @file_put_contents($localPath, $cipher);
    if (!is_file($localPath)) { echo json_encode(['ok' => false, 'message' => 'S3 failed and local retain failed: ' . ($s3err ?: 'unknown')]); exit; }
}

$by  = $actor['email'] ?? 'unknown';
$now = date('Y-m-d H:i:s');
$st = $mysqli->prepare("INSERT INTO vkyc_captures (room_id, application_id, path, enc_meta, s3_key, local_path, captured_by, created_at) VALUES (?,?,?,?,?,?,?,?)");
$st->bind_param('ssssssss', $room, $appId, $store, $meta, $s3Key, $localPath, $by, $now);
$st->execute();
$capId = $st->insert_id;
$st->close();

if (function_exists('createAuditLog')) createAuditLog($mysqli, $appId, $by, 'VKYC_CAPTURE', 'vkyc_captures', $room, '', ($s3Key !== '' ? 's3' : 'local'));

echo json_encode([
    'ok'       => true,
    'id'       => $capId,
    'url'      => 'media.php?type=capture&id=' . $capId,
    'storage'  => $s3Key !== '' ? 's3' : 'local',
    's3_error' => $s3Key !== '' ? '' : $s3err,
]);
