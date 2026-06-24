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
    if (stripos($legacyUrl, 'http') === 0) {
        /* dl=1 → stream the bytes server-side (same-origin, no browser CORS)
           so the KYC PDF generator can embed the capture image. */
        if (!empty($_GET['dl'])) {
            $ch = curl_init($legacyUrl);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_TIMEOUT        => 30,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_USERAGENT      => 'Mozilla/5.0',
            ]);
            $b  = curl_exec($ch);
            $c  = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $ct = (string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
            curl_close($ch);
            if ($b !== false && $c < 400) {
                header('Content-Type: ' . ($ct ?: $ctype));
                header('Cache-Control: private, max-age=0, no-store');
                echo $b; exit;
            }
        }
        header('Location: ' . $legacyUrl); exit;
    }
    /* relative local legacy path */
    $fp = __DIR__ . '/../' . ltrim($legacyUrl, '/');
    if (is_file($fp)) { header('Content-Type: ' . $ctype); readfile($fp); exit; }
    http_response_code(404); exit('asset missing');
}

/* Open the envelope once (KMS-decrypt the data key). */
$open = vkyc_meta_open($encMeta);
if ($open === null) { http_response_code(500); exit('decrypt key failed'); }

/* ============================================================
 *  STREAMING path (AES-256-CTR) — for large recordings. We pull only the
 *  requested byte range (S3 Range / local fseek) and decrypt block-by-block,
 *  so memory stays ~1 MiB and <video> seeking works. Ciphertext length ==
 *  plaintext length, so the cipher size is the content length.
 * ============================================================ */
if (($open['mode'] ?? 'gcm') === 'ctr') {
    @set_time_limit(0);
    /* total length = ciphertext size */
    $total = null; $srcType = '';
    if ($cipherKey !== '') {
        try {
            if (!isset($s3) || !isset($bucket)) { require __DIR__ . '/../auth/aws_config.php'; }
            if (isset($s3, $bucket)) { $h = $s3->headObject(['Bucket' => $bucket, 'Key' => $cipherKey]); $total = (int)$h['ContentLength']; $srcType = 's3'; }
        } catch (\Throwable $e) { error_log('[vkyc/media] head failed: ' . $e->getMessage()); }
    }
    if ($total === null && $local !== '' && is_file($local)) { $total = (int)filesize($local); $srcType = 'local'; }
    if ($total === null || $total <= 0) { http_response_code(404); exit('cipher missing'); }

    $start = 0; $end = $total - 1; $isRange = false;
    $range = $_SERVER['HTTP_RANGE'] ?? '';
    if ($range !== '' && preg_match('/bytes=(\d*)-(\d*)/', $range, $m)) {
        $start = ($m[1] === '') ? 0 : (int)$m[1];
        $end   = ($m[2] === '') ? $total - 1 : (int)$m[2];
        if ($start > $end || $start >= $total) { http_response_code(416); header("Content-Range: bytes */$total"); exit; }
        $end = min($end, $total - 1); $isRange = true;
    }
    $alignedStart = $start - ($start % 16);   // CTR needs a 16-byte aligned start
    $outLen = $end - $start + 1;

    header('Content-Type: ' . $ctype);
    header('Accept-Ranges: bytes');
    header('Cache-Control: private, max-age=0, no-store');
    header('Content-Disposition: inline; filename="' . $fname . '"');
    if ($isRange) { http_response_code(206); header("Content-Range: bytes $start-$end/$total"); }
    header('Content-Length: ' . $outLen);
    while (ob_get_level() > 0) { @ob_end_clean(); }

    $plainKey = $open['plainKey']; $iv = $open['iv'];
    $BLOCK = 1048576; $pos = $alignedStart; $skip = $start - $alignedStart; $remaining = $outLen;

    /* a reader that yields the next ciphertext bytes from [alignedStart..end] */
    $fh = null; $body = null;
    if ($srcType === 'local') { $fh = @fopen($local, 'rb'); if (!$fh) { exit; } fseek($fh, $alignedStart); }
    else { try { $res = $s3->getObject(['Bucket' => $bucket, 'Key' => $cipherKey, 'Range' => "bytes=$alignedStart-$end"]); $body = $res['Body']; if (method_exists($body, 'rewind')) { try { $body->rewind(); } catch (\Throwable $e) {} } } catch (\Throwable $e) { error_log('[vkyc/media] s3 range failed: ' . $e->getMessage()); exit; } }

    $acc = '';        // accumulator → only decrypt 16-aligned blocks (S3 stream may under-read)
    $eof = false;
    while ($remaining > 0) {
        while (!$eof && strlen($acc) < $BLOCK) {
            $r = ($srcType === 'local') ? @fread($fh, $BLOCK) : ($body->eof() ? '' : $body->read($BLOCK));
            if ($r === '' || $r === false) { $eof = true; break; }
            $acc .= $r;
        }
        if ($acc === '') break;
        $take = $eof ? strlen($acc) : strlen($acc) - (strlen($acc) % 16);
        if ($take <= 0) break;
        $cbuf = substr($acc, 0, $take); $acc = substr($acc, $take);
        $ctr  = vkyc_ctr_add($iv, intdiv($pos, 16));
        $pbuf = openssl_decrypt($cbuf, 'aes-256-ctr', $plainKey, OPENSSL_RAW_DATA, $ctr);
        if ($pbuf === false) break;
        $pos += strlen($cbuf);
        if ($skip > 0) { if (strlen($pbuf) <= $skip) { $skip -= strlen($pbuf); continue; } $pbuf = substr($pbuf, $skip); $skip = 0; }
        if (strlen($pbuf) > $remaining) $pbuf = substr($pbuf, 0, $remaining);
        echo $pbuf; @flush();
        $remaining -= strlen($pbuf);
    }
    if ($fh) fclose($fh);
    exit;
}

/* ============================================================
 *  LEGACY GCM path (captures, face snapshots, pre-CTR recordings) — small
 *  assets, whole-file decrypt is fine. Bump memory just in case.
 * ============================================================ */
@ini_set('memory_limit', '512M');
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
