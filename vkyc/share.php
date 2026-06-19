<?php
/** Agent → get a shareable join link for the merchant. The merchant opens the
 *  link (no login needed) and the video starts. Agent-only. */
define('VKYC_JSON', 1);
require_once __DIR__ . '/_guard.php';
header('Content-Type: application/json');

try {
    $actor = vkyc_actor();
    if (!$actor || $actor['type'] !== 'agent') { http_response_code(403); echo json_encode(['ok' => false, 'message' => 'No access']); exit; }

    $room = trim((string)($_GET['room'] ?? $_POST['room'] ?? ''));
    $sess = vkyc_session($mysqli, $room);
    if (!$sess) { echo json_encode(['ok' => false, 'message' => 'Room not found']); exit; }

    /* self-heal: make sure the column exists (migration flag may be stale) */
    @mysqli_query($mysqli, "ALTER TABLE vkyc_sessions ADD COLUMN share_token VARCHAR(40) NULL");

    $token = (string)($sess['share_token'] ?? '');
    if ($token === '') {
        $token = bin2hex(random_bytes(16));
        if ($u = $mysqli->prepare("UPDATE vkyc_sessions SET share_token=? WHERE room_id=? LIMIT 1")) {
            $u->bind_param('ss', $token, $room); $u->execute(); $u->close();
        }
    }

    $scheme = (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') ? 'https' : 'http';
    $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $dir    = rtrim(str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? ''))), '/');   /* .../vkyc */
    $url    = $scheme . '://' . $host . $dir . '/merchant.php?room=' . urlencode($room) . '&token=' . urlencode($token);

    echo json_encode(['ok' => true, 'url' => $url, 'token' => $token]);
} catch (\Throwable $e) {
    error_log('[vkyc/share] ' . $e->getMessage());
    echo json_encode(['ok' => false, 'message' => 'Server error: ' . $e->getMessage()]);
}
