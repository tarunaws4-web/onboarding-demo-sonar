<?php
/**
 * ============================================================================
 *  Merchant login / logout history.
 *  Returns the merchant's user_sessions rows (each row ≈ one login session;
 *  status flips active → logged_out on logout) plus a small summary.
 *  Permission-guarded (same as "view merchant info").
 * ============================================================================ */

session_start();
header('Content-Type: application/json');
header('Cache-Control: no-store, no-cache, must-revalidate');

require_once __DIR__ . '/../db.php';

if (!isset($_SESSION['user'])) {
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit;
}
require_once __DIR__ . '/../lib/permissions_helper.php';
perm_ensure_schema();
if (!has_perm('act_view_merchant_info')) {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => "You don't have permission to view this."]);
    exit;
}

$merchant_id = trim((string)($_POST['merchant_id'] ?? $_GET['merchant_id'] ?? ''));
if ($merchant_id === '') {
    echo json_encode(['status' => 'error', 'message' => 'merchant_id required']);
    exit;
}

/* discover which columns exist (schema varies across environments) */
$cols = [];
if ($rs = @mysqli_query($mysqli, "SHOW COLUMNS FROM user_sessions")) {
    while ($c = mysqli_fetch_assoc($rs)) { $cols[strtolower($c['Field'])] = true; }
    mysqli_free_result($rs);
}
$has = function (string $c) use ($cols) { return isset($cols[$c]); };

/* a "login time" column if one exists, else fall back to last_activity */
$loginTimeCol = $has('created_at') ? 'created_at'
    : ($has('login_time') ? 'login_time'
    : ($has('login_at') ? 'login_at' : null));

$select = ['id', 'status', 'last_activity'];
foreach (['ip_address', 'device', 'browser', 'location', 'user_agent'] as $c) { if ($has($c)) $select[] = $c; }
if ($loginTimeCol) $select[] = $loginTimeCol;
$select = array_values(array_unique($select));
$selectSql = implode(', ', $select);

$rows = [];
$total = 0; $active = 0; $loggedOut = 0;
if ($st = $mysqli->prepare("SELECT $selectSql FROM user_sessions WHERE merchant_id = ? ORDER BY id DESC LIMIT 300")) {
    $st->bind_param('s', $merchant_id);
    $st->execute();
    $res = $st->get_result();
    while ($r = $res->fetch_assoc()) {
        $statusVal = strtolower((string)($r['status'] ?? ''));
        $total++;
        if ($statusVal === 'active') $active++; else $loggedOut++;
        $rows[] = [
            'id'            => (int)($r['id'] ?? 0),
            'status'        => $statusVal,
            'login_time'    => $loginTimeCol ? ($r[$loginTimeCol] ?? null) : null,
            'last_activity' => $r['last_activity'] ?? null,
            'ip'            => $r['ip_address'] ?? '',
            'device'        => $r['device'] ?? '',
            'browser'       => $r['browser'] ?? '',
            'location'      => $r['location'] ?? '',
        ];
    }
    $st->close();
}

/* how far back this merchant's session data goes (oldest record we still store) */
$oldest = null; $spanDays = null;
$tcol = $loginTimeCol ?: 'last_activity';
if ($os = $mysqli->prepare("SELECT MIN($tcol) AS oldest FROM user_sessions WHERE merchant_id = ?")) {
    $os->bind_param('s', $merchant_id); $os->execute();
    $orow = $os->get_result()->fetch_assoc(); $os->close();
    if (!empty($orow['oldest'])) {
        $oldest = (string)$orow['oldest'];
        $spanDays = (int) floor((time() - strtotime($oldest)) / 86400);
    }
}

echo json_encode([
    'status'  => 'success',
    'summary' => ['total' => $total, 'active' => $active, 'logged_out' => $loggedOut],
    'oldest'  => $oldest,
    'span_days' => $spanDays,
    'rows'    => $rows,
]);
