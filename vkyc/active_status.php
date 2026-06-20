<?php
/** Returns currently active VKYC sessions (ringing|live) → { application_id: status }.
 *  Used by merchants-list to show a live status badge on each row. Agent-only. */
define('VKYC_JSON', 1);
require_once __DIR__ . '/_guard.php';
header('Content-Type: application/json');

$actor = vkyc_actor();
if (!$actor || $actor['type'] !== 'agent') { echo json_encode(['ok' => false]); exit; }

$out = [];
$sql = "SELECT t.application_id AS aid, t.status AS st
          FROM vkyc_sessions t
          JOIN (SELECT application_id, MAX(id) AS mid FROM vkyc_sessions GROUP BY application_id) m
            ON m.application_id = t.application_id AND m.mid = t.id
         WHERE t.status IN ('ringing','live')";
if ($r = @mysqli_query($mysqli, $sql)) {
    while ($row = mysqli_fetch_assoc($r)) { $out[(string)$row['aid']] = (string)$row['st']; }
    mysqli_free_result($r);
}
echo json_encode(['ok' => true, 'active' => $out]);
