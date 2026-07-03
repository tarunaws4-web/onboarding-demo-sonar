<?php
/**
 * SSE live stream — admin chat (open thread ka real-time signal).
 * ?app_id=<application_id> chahiye. Sirf "naya message aaya" batata hai;
 * actual fetch+render frontend ka loadThread() karta hai. Session lock turant
 * release taaki baaki admin AJAX block na ho.
 */

session_start();
$isAuthed = isset($_SESSION['user']) && is_array($_SESSION['user']);
$appId = trim((string)($_GET['app_id'] ?? ''));
session_write_close();                       // 🔑 SSE long-lived — session lock chhodo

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

if (!$isAuthed) { echo "event: end\ndata: unauthorized\n\n"; @flush(); exit; }
/* app_id diya → us thread ka signal; app_id nahi → GLOBAL (kisi bhi thread me activity) */

require __DIR__ . '/../db.php';

$last = (int)($_GET['after'] ?? 0);
if (!empty($_SERVER['HTTP_LAST_EVENT_ID']) && ctype_digit($_SERVER['HTTP_LAST_EVENT_ID'])) {
    $last = max($last, (int)$_SERVER['HTTP_LAST_EVENT_ID']);
}

if ($appId !== '') {
    $stmt = $mysqli->prepare("SELECT MAX(id) FROM chat_messages WHERE application_id = ? AND id > ?");
    if ($stmt) $stmt->bind_param('si', $appId, $last);
} else {
    $stmt = $mysqli->prepare("SELECT MAX(id) FROM chat_messages WHERE id > ?");   /* global */
    if ($stmt) $stmt->bind_param('i', $last);
}
if (!$stmt) { echo "event: end\ndata: db-error\n\n"; @flush(); exit; }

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
        $last = $maxId;
        echo "id: {$last}\n";
        echo "event: message\n";
        echo "data: {\"new\":true,\"max_id\":{$last}}\n\n";
    } else {
        echo ": keep-alive\n\n";
    }
    @flush();
    sleep(2);
}
$stmt->close();
