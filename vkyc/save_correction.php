<?php
/** Save agent-entered "correct" values for an application. Stored SEPARATELY in
 *  vkyc_corrections (KMS-encrypted). The real application fields are NEVER touched.
 *  POST: room, payload = JSON array of { section, field, db_value, value } */
define('VKYC_JSON', 1);
require_once __DIR__ . '/_guard.php';
header('Content-Type: application/json');

$actor = vkyc_actor();
if (!$actor || $actor['type'] !== 'agent') vkyc_deny();

$room = trim((string)($_POST['room'] ?? ''));
$sess = vkyc_session($mysqli, $room);
if (!$sess) { echo json_encode(['ok' => false, 'message' => 'room not found']); exit; }
$appId = (string)$sess['application_id'];
$by    = (string)($actor['email'] ?? 'unknown');

/* lock guard */
$lock = vkyc_lock_state($mysqli, $room);
if (!vkyc_actor_can_edit($lock, $by)) {
    echo json_encode(['ok' => false, 'message' => 'Locked by ' . $lock['by'] . ' — read only.']); exit;
}

$payload = json_decode((string)($_POST['payload'] ?? ''), true);
if (!is_array($payload)) { echo json_encode(['ok' => false, 'message' => 'bad payload']); exit; }

$allowedSections = ['business', 'sig1', 'sig2', 'location'];
$saved = 0; $skipped = 0;
foreach ($payload as $item) {
    if (!is_array($item)) { $skipped++; continue; }
    $section = strtolower(trim((string)($item['section'] ?? '')));
    $field   = trim((string)($item['field'] ?? ''));
    $value   = (string)($item['value'] ?? '');
    $dbVal   = (string)($item['db_value'] ?? '');
    if (!in_array($section, $allowedSections, true) || $field === '') { $skipped++; continue; }
    $field = preg_replace('/[^a-zA-Z0-9_]/', '', $field);
    if ($field === '') { $skipped++; continue; }
    if (vkyc_save_correction($mysqli, $appId, $room, $section, $field, $dbVal, $value, $by)) $saved++;
    else $skipped++;
}

if (function_exists('createAuditLog')) createAuditLog($mysqli, $appId, $by, 'VKYC_CORRECTION_SAVED', 'vkyc_corrections', $room, '', (string)$saved . ' fields');

echo json_encode(['ok' => true, 'saved' => $saved, 'skipped' => $skipped]);
