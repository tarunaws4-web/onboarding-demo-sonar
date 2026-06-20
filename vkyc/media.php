<?php
/**
 * VKYC media decrypt-proxy.
 *   media.php?type=capture&id=<capture id>
 *   media.php?type=recording&room=<room_id>
 *
 * Everything is KMS-encrypted at rest (S3 object = AES-256-GCM ciphertext,
 * envelope meta in DB). This endpoint is the ONLY way to view a capture or
 * recording: it fetches the ciphertext (S3 first, retained local fallback),
 * decrypts with KMS, and streams it. Agent-only.
 *
 * Legacy rows (created before encryption) store a plain public URL and have
 * no enc_meta → we 302-redirect to that URL so old data keeps working.
 */
require_once __DIR__ . '/_guard.php';

$actor = vkyc_actor();
if (!$actor || $actor['type'] !== 'agent') { http_response_code(403); exit('No access'); }

$type = strtolower(trim((string)($_GET['type'] ?? '')));

$cipherKey = '';   // S3 key
$encMeta   = '';   // envelope
$local     = '';   // retained local ciphertext path
$legacyUrl = '';   // pre-encryption public URL
$ctype     = 'application/octet-stream';
$fname     = 'vkyc';

if ($type === 'capture') {
    $id = (int)($_GET['id'] ?? 0);
    if ($id <= 0) { http_response_code(400); exit('bad id'); }
    if ($st = $mysqli->prepare("SELECT path, enc_meta, s3_key, local_path FROM vkyc_captures WHERE id=? LIMIT 1")) {
        $st->bind_param('i', $id); $st->execute();
        $r = $st->get_result()->fetch_assoc(); $st->close();
        if (!$r) { http_response_code(404); exit('not found'); }
        $encMeta = (string)($r['enc_meta'] ?? '');
        $cipherKey = (string)($r['s3_key'] ?? '');
        $local = (string)($r['local_path'] ?? '');
        if ($encMeta === '') $legacyUrl = (string)($r['path'] ?? '');
        $ctype = 'image/png'; $fname = 'capture_' . $id . '.png';
    }
} elseif ($type === 'recording') {
    $room = trim((string)($_GET['room'] ?? ''));
    if ($room === '') { http_response_code(400); exit('bad room'); }
    if ($st = $mysqli->prepare("SELECT recording_path, rec_enc_meta, rec_s3_key, rec_local FROM vkyc_sessions WHERE room_id=? LIMIT 1")) {
        $st->bind_param('s', $room); $st->execute();
        $r = $st->get_result()->fetch_assoc(); $st->close();
        if (!$r) { http_response_code(404); exit('not found'); }
        $encMeta = (string)($r['rec_enc_meta'] ?? '');
        $cipherKey = (string)($r['rec_s3_key'] ?? '');
        $local = (string)($r['rec_local'] ?? '');
        if ($encMeta === '') $legacyUrl = (string)($r['recording_path'] ?? '');
        $ctype = 'video/webm'; $fname = 'recording_' . preg_replace('/[^A-Za-z0-9]+/', '', $room) . '.webm';
    }
} elseif ($type === 'face') {
    $room = trim((string)($_GET['room'] ?? ''));
    if ($room === '') { http_response_code(400); exit('bad room'); }
    if ($st = $mysqli->prepare("SELECT face_live_meta, face_live_key, face_live_local FROM vkyc_sessions WHERE room_id=? LIMIT 1")) {
        $st->bind_param('s', $room); $st->execute();
        $r = $st->get_result()->fetch_assoc(); $st->close();
        if (!$r) { http_response_code(404); exit('not found'); }
        $encMeta = (string)($r['face_live_meta'] ?? '');
        $cipherKey = (string)($r['face_live_key'] ?? '');
        $local = (string)($r['face_live_local'] ?? '');
        $ctype = 'image/png'; $fname = 'facematch.png';
    }
} else {
    http_response_code(400); exit('bad type');
}

/* Legacy unencrypted asset → just send them to the stored URL. */
if ($encMeta === '' && $legacyUrl !== '') {
    if (stripos($legacyUrl, 'http') === 0) { header('Location: ' . $legacyUrl); exit; }
    /* relative local legacy path */
    $fp = __DIR__ . '/../' . ltrim($legacyUrl, '/');
    if (is_file($fp)) { header('Content-Type: ' . $ctype); readfile($fp); exit; }
    http_response_code(404); exit('asset missing');
}

/* Pull the ciphertext: S3 first, retained local fallback. */
$cipher = null;
if ($cipherKey !== '') {
    try {
        if (!isset($s3) || !isset($bucket)) { require __DIR__ . '/../auth/aws_config.php'; }
        if (isset($s3, $bucket)) {
            $res = $s3->getObject(['Bucket' => $bucket, 'Key' => $cipherKey]);
            $cipher = (string)$res['Body'];
        }
    } catch (\Throwable $e) { error_log('[vkyc/media] S3 get failed: ' . $e->getMessage()); }
}
if ($cipher === null && $local !== '' && is_file($local)) {
    $cipher = (string)@file_get_contents($local);
}
if ($cipher === null || $cipher === '') { http_response_code(404); exit('cipher missing'); }

$plain = vkyc_blob_decrypt($cipher, $encMeta);
if ($plain === null) { http_response_code(500); exit('decrypt failed'); }

/* Stream with Range support (lets <video> seek). */
$len = strlen($plain);
header('Content-Type: ' . $ctype);
header('Accept-Ranges: bytes');
header('Cache-Control: private, max-age=0, no-store');
header('Content-Disposition: inline; filename="' . $fname . '"');

$range = $_SERVER['HTTP_RANGE'] ?? '';
if ($range !== '' && preg_match('/bytes=(\d*)-(\d*)/', $range, $m)) {
    $start = ($m[1] === '') ? 0 : (int)$m[1];
    $end   = ($m[2] === '') ? $len - 1 : (int)$m[2];
    if ($start > $end || $start >= $len) { http_response_code(416); header("Content-Range: bytes */$len"); exit; }
    $end = min($end, $len - 1);
    $chunk = $end - $start + 1;
    http_response_code(206);
    header("Content-Range: bytes $start-$end/$len");
    header('Content-Length: ' . $chunk);
    echo substr($plain, $start, $chunk);
} else {
    header('Content-Length: ' . $len);
    echo $plain;
}
exit;
