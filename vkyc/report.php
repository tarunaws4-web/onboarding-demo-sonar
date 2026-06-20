<?php
/** VKYC report for an application — latest session + checklist + captures + recording
 *  + application data (business / signatory 1&2 / bank / final+location), agent
 *  corrections, provided documents, lock state, and chat count. All media is
 *  served through media.php (KMS-decrypt proxy). Agent-only. */
define('VKYC_JSON', 1);
require_once __DIR__ . '/_guard.php';
header('Content-Type: application/json');

$actor = vkyc_actor();
if (!$actor || $actor['type'] !== 'agent') vkyc_deny();

$appId = trim((string)($_GET['application_id'] ?? $_POST['application_id'] ?? ''));
if ($appId === '') { echo json_encode(['ok' => false, 'message' => 'application_id required']); exit; }

$sess = null;
if ($st = $mysqli->prepare("SELECT * FROM vkyc_sessions WHERE application_id = ? ORDER BY id DESC LIMIT 1")) {
    $st->bind_param('s', $appId); $st->execute();
    $sess = $st->get_result()->fetch_assoc(); $st->close();
}

/* application data is useful even with no VKYC session yet */
$appData     = vkyc_fetch_application($mysqli, $appId);
$documents   = vkyc_fetch_documents($mysqli, $appId);
$corrections = vkyc_get_corrections($mysqli, $appId);

if (!$sess) {
    echo json_encode([
        'ok' => true, 'has' => false, 'application_id' => $appId,
        'app' => $appData, 'documents' => $documents, 'corrections' => $corrections,
    ]);
    exit;
}

$room = (string)$sess['room_id'];

$checklist = null;
if (!empty($sess['checklist'])) { $checklist = json_decode(vkyc_decrypt($sess['checklist']), true); }

/* captures → media-proxy urls (+ which ones are still local-only / pending S3) */
$caps = []; $capsPending = 0;
if ($c = $mysqli->prepare("SELECT id, created_at, s3_key, local_path FROM vkyc_captures WHERE room_id = ? ORDER BY id ASC")) {
    $c->bind_param('s', $room); $c->execute(); $r = $c->get_result();
    while ($row = $r->fetch_assoc()) {
        $pend = (empty($row['s3_key']) && !empty($row['local_path']));
        if ($pend) $capsPending++;
        $caps[] = ['url' => 'media.php?type=capture&id=' . (int)$row['id'], 'at' => $row['created_at'], 'pending' => $pend];
    }
    $c->close();
}

$hasRec      = !empty($sess['rec_enc_meta']) || !empty($sess['recording_path']) || !empty($sess['rec_local']);
$recPending  = empty($sess['rec_s3_key']) && !empty($sess['rec_local']);
$lock        = vkyc_lock_state($mysqli, $room);
$meEmail     = strtolower((string)($actor['email'] ?? ''));
$isAdmin     = function_exists('is_admin_session') ? is_admin_session() : false;

/* chat count (for the "see conversation" button) */
$chatCount = 0;
if ($cc = $mysqli->prepare("SELECT COUNT(*) AS n FROM vkyc_signals WHERE room_id=? AND type='chat'")) {
    $cc->bind_param('s', $room); $cc->execute();
    $crow = $cc->get_result()->fetch_assoc(); $cc->close();
    $chatCount = (int)($crow['n'] ?? 0);
}

echo json_encode([
    'ok'   => true, 'has' => true,
    'room' => $room,
    'application_id' => $appId,
    'status'    => $sess['status'],
    'decision'  => $sess['decision'] ?? '',
    'note'      => $sess['decision_note'] ?? '',
    'decided_by'=> $sess['decided_by'] ?? '',
    'started_by'=> $sess['started_by'] ?? '',
    'created_at'  => $sess['created_at'] ?? '',
    'accepted_at' => $sess['accepted_at'] ?? '',
    'ended_at'    => $sess['ended_at'] ?? '',
    'duration_sec'=> $sess['duration_sec'] ?? null,
    'recording'   => $hasRec ? ('media.php?type=recording&room=' . urlencode($room)) : '',
    'rec_pending' => $recPending,
    'rec_err'     => (string)($sess['rec_s3_err'] ?? ''),
    'caps_pending'=> $capsPending,
    'pending_uploads' => ($recPending ? 1 : 0) + $capsPending,
    'checklist'   => $checklist,
    'captures'    => $caps,
    'chat_count'  => $chatCount,
    'lock'        => $lock,
    'can_edit'    => vkyc_actor_can_edit($lock, $meEmail),
    'can_unlock'  => ($lock['locked'] && ($isAdmin || strtolower($lock['email']) === $meEmail)),
    'is_admin'    => $isAdmin,
    'app'         => $appData,
    'documents'   => $documents,
    'corrections' => $corrections,
    'face'        => (function () use ($sess, $documents, $room) {
        $fs = (string)($sess['face_sig'] ?? '');
        $refUrl = '';
        $order = $fs === 'sig1' ? ['photograph','aadhaarfile'] : ($fs === 'sig2' ? ['signatoryphotoadnfile','aadhaaradnfile'] : []);
        foreach ($order as $k) { foreach ($documents as $dd) { if (($dd['key'] ?? '') === $k) { $refUrl = (string)$dd['url']; break 2; } } }
        return [
            'sig'      => $fs,
            'score'    => (string)($sess['face_score'] ?? ''),
            'at'       => (string)($sess['face_at'] ?? ''),
            'ref_url'  => $refUrl,
            'live_url' => !empty($sess['face_live_meta']) ? ('media.php?type=face&room=' . urlencode($room)) : '',
        ];
    })(),
    'ocr'         => (function () use ($sess) {
        if (empty($sess['ocr_data'])) return null;
        $d = json_decode(vkyc_decrypt((string)$sess['ocr_data']), true);
        return is_array($d) ? $d : null;
    })(),
    'mloc'        => [
        'lat'  => (string)($sess['merchant_lat'] ?? ''),
        'lng'  => (string)($sess['merchant_lng'] ?? ''),
        'addr' => (string)($sess['merchant_addr'] ?? ''),
        'at'   => (string)($sess['merchant_loc_at'] ?? ''),
    ],
]);
