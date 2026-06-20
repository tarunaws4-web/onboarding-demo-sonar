<?php
/** Store the auto face-match result + a snapshot of the live face at match time
 *  (KMS-encrypted, deterministic name so it overwrites — no bloat). Agent-only. */
define('VKYC_JSON', 1);
require_once __DIR__ . '/_guard.php';
header('Content-Type: application/json');

$actor = vkyc_actor();
if (!$actor || $actor['type'] !== 'agent') vkyc_deny();

$room = trim((string)($_POST['room'] ?? ''));
$sess = vkyc_session($mysqli, $room);
if (!$sess) { echo json_encode(['ok' => false, 'message' => 'room not found']); exit; }
$appId = (string)$sess['application_id'];

$sig   = strtolower(trim((string)($_POST['sig'] ?? 'none')));
if (!in_array($sig, ['sig1', 'sig2', 'none'], true)) $sig = 'none';
$score = (string)(int)($_POST['score'] ?? 0);
$now   = date('Y-m-d H:i:s');

if ($u = $mysqli->prepare("UPDATE vkyc_sessions SET face_sig=?, face_score=?, face_at=? WHERE room_id=? LIMIT 1")) {
    $u->bind_param('ssss', $sig, $score, $now, $room); $u->execute(); $u->close();
}

/* optional live-face snapshot (PNG data URL) → encrypt + store (S3, local fallback) */
$liveImg = (string)($_POST['live_img'] ?? '');
if ($liveImg !== '') {
    if (strpos($liveImg, 'base64,') !== false) $liveImg = substr($liveImg, strpos($liveImg, 'base64,') + 7);
    $bin = base64_decode($liveImg, true);
    if ($bin !== false && strlen($bin) > 100) {
        $enc = vkyc_blob_encrypt($bin);
        if ($enc !== null) {
            $name = preg_replace('/[^A-Za-z0-9]/', '', $appId) . '_facematch.png.enc';
            $s3Key = ''; $localPath = '';
            try {
                if (!isset($s3) || !isset($bucket)) { require __DIR__ . '/../auth/aws_config.php'; }
                if (isset($s3, $bucket)) {
                    $key = ($_ENV['AWS_BUCKET_FOLDER'] ?? '') . $name;
                    $s3->putObject(['Bucket' => $bucket, 'Key' => $key, 'Body' => $enc['cipher'], 'ContentType' => 'application/octet-stream', 'ServerSideEncryption' => 'AES256']);
                    $s3Key = $key;
                }
            } catch (\Throwable $e) {}
            if ($s3Key === '') { $localPath = vkyc_dir('captures') . '/' . $name; @file_put_contents($localPath, $enc['cipher']); }
            if ($lu = $mysqli->prepare("UPDATE vkyc_sessions SET face_live_meta=?, face_live_key=?, face_live_local=? WHERE room_id=? LIMIT 1")) {
                $lu->bind_param('ssss', $enc['meta'], $s3Key, $localPath, $room); $lu->execute(); $lu->close();
            }
        }
    }
}

echo json_encode(['ok' => true]);
