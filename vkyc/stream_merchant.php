<?php
/**
 * SSE — merchant VKYC ring stream. Admin jab call trigger kare (vkyc_sessions
 * status='ringing') tabhi 'ring' event push; call khatam/cancel pe 'clear'.
 * Koi constant polling nahi — connection khuli rehti hai, activity pe hi signal.
 */

require_once __DIR__ . '/_guard.php';   // session_start + $mysqli + vkyc_actor()
$actor = vkyc_actor();
$appId = ($actor && $actor['type'] === 'merchant') ? (string)$actor['app'] : '';
@session_write_close();                 // 🔑 SSE long-lived — session lock chhodo

/* SSE headers + anti-buffering (Apache gzip stream ko rok deta hai) */
@apache_setenv('no-gzip', '1');
@ini_set('zlib.output_compression', '0');
@ini_set('output_buffering', 'off');
@ini_set('implicit_flush', '1');
header('Content-Type: text/event-stream; charset=utf-8');
header('Cache-Control: no-cache, no-transform');
header('Connection: keep-alive');
header('Content-Encoding: none');
header('X-Accel-Buffering: no');
while (ob_get_level() > 0) { @ob_end_flush(); }
echo "retry: 5000\n";
echo ": " . str_repeat(' ', 2048) . "\n\n";
@flush();

if ($appId === '') { echo "event: end\ndata: no-session\n\n"; @flush(); exit; }

$st = $mysqli->prepare("SELECT room_id, started_by FROM vkyc_sessions WHERE application_id = ? AND status='ringing' ORDER BY id DESC LIMIT 1");
if (!$st) { echo "event: end\ndata: db-error\n\n"; @flush(); exit; }
$st->bind_param('s', $appId);

$lastRoom = '';
$start = time();
while (true) {
    if (connection_aborted()) break;
    if (time() - $start > 110) break;          // ~110s baad browser reconnect

    $st->execute();
    $res = $st->get_result();
    $r   = $res ? $res->fetch_assoc() : null;
    if ($res) $res->free();
    $room = $r ? (string)$r['room_id'] : '';

    if ($room !== $lastRoom) {                  // sirf state-change pe event bhejo
        $lastRoom = $room;
        if ($room !== '') {
            echo "event: ring\n";
            echo "data: " . json_encode(['ringing' => true, 'room' => $room, 'agent' => ($r['started_by'] ?? '')]) . "\n\n";
        } else {
            echo "event: clear\n";
            echo "data: {\"ringing\":false}\n\n";
        }
    } else {
        echo ": keep-alive\n\n";
    }
    @flush();
    sleep(2);
}
$st->close();
