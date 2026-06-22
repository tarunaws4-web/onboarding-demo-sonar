<?php
/** Store an OCR result (PAN / Business PAN / Aadhaar) into the session.
 *  ocr_data holds PAN/Aadhaar → KMS-encrypted at rest. Agent-only. */
define('VKYC_JSON', 1);
require_once __DIR__ . '/_guard.php';
header('Content-Type: application/json');

$actor = vkyc_actor();
if (!$actor || $actor['type'] !== 'agent') vkyc_deny();

$room = trim((string)($_POST['room'] ?? ''));
$sess = vkyc_session($mysqli, $room);
if (!$sess) { echo json_encode(['ok' => false, 'message' => 'room not found']); exit; }

$type = strtolower(trim((string)($_POST['type'] ?? '')));
if (!in_array($type, ['pan', 'bpan', 'aadhaar'], true)) { echo json_encode(['ok' => false, 'message' => 'bad type']); exit; }

$payload = json_decode((string)($_POST['payload'] ?? ''), true);
if (!is_array($payload)) { echo json_encode(['ok' => false, 'message' => 'bad payload']); exit; }

/* keep only known compact keys */
$keep = ['src','pan','dob','aadhaar4','name','db_pan','db_dob','db_aadhaar4','pan_match','dob_match','aadhaar_match','raw'];
$row = [];
foreach ($keep as $k) { if (isset($payload[$k])) $row[$k] = is_bool($payload[$k]) ? $payload[$k] : substr((string)$payload[$k], 0, 400); }
$row['at'] = date('Y-m-d H:i:s');

$existing = [];
if (!empty($sess['ocr_data'])) { $j = vkyc_decrypt((string)$sess['ocr_data']); $d = json_decode($j, true); if (is_array($d)) $existing = $d; }
$existing[$type] = $row;

$store = function_exists('encryptData') ? (string)encryptData(json_encode($existing)) : json_encode($existing);
if ($u = $mysqli->prepare("UPDATE vkyc_sessions SET ocr_data=? WHERE room_id=? LIMIT 1")) {
    $u->bind_param('ss', $store, $room); $u->execute(); $u->close();
}

$by = $actor['email'] ?? 'unknown';
if (function_exists('createAuditLog')) createAuditLog($mysqli, (string)$sess['application_id'], $by, 'VKYC_OCR', 'vkyc_sessions', $room, '', strtoupper($type));

echo json_encode(['ok' => true]);
