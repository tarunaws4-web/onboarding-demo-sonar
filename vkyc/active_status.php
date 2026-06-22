<?php
/** Returns currently active VKYC sessions (ringing|live) → { application_id: status }.
 *  Used by merchants-list to show a live status badge on each row. Agent-only. */
define('VKYC_JSON', 1);
require_once __DIR__ . '/_guard.php';
header('Content-Type: application/json');

$actor = vkyc_actor();
if (!$actor || $actor['type'] !== 'agent') { echo json_encode(['ok' => false]); exit; }

/* Self-heal: end any 'ringing'/'live' session that hasn't signalled for a while
   (agent closed tab / never connected) so stale badges don't linger forever. */
@mysqli_query($mysqli, "
    UPDATE vkyc_sessions s
       SET s.status = 'ended', s.ended_at = NOW()
     WHERE s.status IN ('ringing','live')
       AND GREATEST(
             s.created_at,
             COALESCE(s.accepted_at, s.created_at),
             COALESCE((SELECT MAX(g.created_at) FROM vkyc_signals g WHERE g.room_id = s.room_id), s.created_at)
           ) < (NOW() - INTERVAL 120 SECOND)
");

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
