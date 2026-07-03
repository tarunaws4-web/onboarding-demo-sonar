<?php
/**
 * SSE live stream — merchant chat (WebSocket jaisा real-time, pure PHP).
 * Sirf "naya message aaya" signal bhejta hai; actual fetch+render frontend
 * ka load() karta hai (single source of truth). Session lock turant release
 * karte hain taaki baaki chat AJAX (send/fetch) block na ho.
 */

session_start();
$appId = (string)($_SESSION['merchant_info']['application_id'] ?? '');
session_write_close();                       // 🔑 SSE long-lived hai — session lock chhodo

/* SSE headers + anti-buffering (Apache gzip/mod_deflate stream ko rok deta hai) */
@apache_setenv('no-gzip', '1');
@ini_set('zlib.output_compression', '0');
@ini_set('output_buffering', 'off');
@ini_set('implicit_flush', '1');
header('Content-Type: text/event-stream; charset=utf-8');
header('Cache-Control: no-cache, no-transform');
header('Connection: keep-alive');
header('Content-Encoding: none');            // gzip mat karo (SSE stream break hoti hai)
header('X-Accel-Buffering: no');             // nginx: buffering off
while (ob_get_level() > 0) { @ob_end_flush(); }
echo "retry: 5000\n";                        // reconnect gap
echo ": " . str_repeat(' ', 2048) . "\n\n";  // padding — kuch proxies flush karne ke liye
@flush();

if ($appId === '') { echo "event: end\ndata: no-session\n\n"; @flush(); exit; }

require __DIR__ . '/../db.php';

$last = (int)($_GET['after'] ?? 0);
if (!empty($_SERVER['HTTP_LAST_EVENT_ID']) && ctype_digit($_SERVER['HTTP_LAST_EVENT_ID'])) {
    $last = max($last, (int)$_SERVER['HTTP_LAST_EVENT_ID']);
}

$stmt = $mysqli->prepare("SELECT MAX(id) FROM chat_messages WHERE application_id = ? AND id > ?");
if (!$stmt) { echo "event: end\ndata: db-error\n\n"; @flush(); exit; }
$stmt->bind_param('si', $appId, $last);      // by-reference: $last badalne pe naya value use hoga

$start = time();
while (true) {
    if (connection_aborted()) break;
    if (time() - $start > 110) break;        // ~110s (kam reconnect = kam requests)

    $stmt->execute();
    $res   = $stmt->get_result();
    $row   = $res ? $res->fetch_row() : null;
    if ($res) $res->free();
    $maxId = (int)($row[0] ?? 0);

    if ($maxId > $last) {
        $last = $maxId;                       // bound-ref update → agli query naye $last se
        echo "id: {$last}\n";
        echo "event: message\n";
        echo "data: {\"new\":true,\"max_id\":{$last}}\n\n";
    } else {
        echo ": keep-alive\n\n";              // comment ping (connection zinda rahe)
    }
    @flush();
    sleep(2);
}
$stmt->close();
