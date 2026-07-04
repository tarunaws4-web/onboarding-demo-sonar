<?php
/**
 * PG push attempt history for the response-viewer panel.
 * kind = app       → audit action PUSH_APPLICATION_TO_PG
 *        merchant  → audit action PUSH_MERCHANT_TECH_TO_PG
 * Returns each attempt: when, by (admin), pg_status, pg_msg, http_code.
 */

session_start();
header('Content-Type: application/json');
header('Cache-Control: no-store, no-cache, must-revalidate');

if (!isset($_SESSION['user']) || !is_array($_SESSION['user'])) {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => 'Not authorized']);
    exit;
}

require_once __DIR__ . '/../db.php';
if (function_exists('mysqli_report')) { @mysqli_report(MYSQLI_REPORT_OFF); }

$application_id = trim((string)($_POST['application_id'] ?? ''));
$kind          = strtolower(trim((string)($_POST['kind'] ?? 'app')));
if ($application_id === '') {
    echo json_encode(['status' => 'error', 'message' => 'application_id required']);
    exit;
}

$action = ($kind === 'merchant') ? 'PUSH_MERCHANT_TECH_TO_PG' : 'PUSH_APPLICATION_TO_PG';

$rows = [];
/* NOTE: the push endpoints store the JSON in old_value (7th arg), new_value is ''. */
if ($st = $mysqli->prepare("SELECT admin_email, old_value, new_value, created_at FROM audit_logs WHERE application_id = ? AND action_type = ? ORDER BY created_at DESC, id DESC LIMIT 30")) {
    $st->bind_param('ss', $application_id, $action);
    $st->execute();
    $res = $st->get_result();
    while ($r = $res->fetch_assoc()) {
        $raw = (string)($r['old_value'] ?? '');
        if ($raw === '' || $raw === null) $raw = (string)($r['new_value'] ?? '');
        $d = json_decode($raw, true);
        $pgStatus = is_array($d) ? (string)($d['pg_status'] ?? '') : '';
        $pgMsg    = is_array($d) ? (string)($d['pg_msg'] ?? '')    : $raw;
        $http     = is_array($d) ? ($d['http_code'] ?? '')          : '';
        $rows[] = [
            'when'      => $r['created_at'] ? date('d M Y, h:i A', strtotime((string)$r['created_at'])) : '',
            'by'        => (string)($r['admin_email'] ?? ''),
            'pg_status' => $pgStatus,
            'pg_msg'    => $pgMsg,
            'http_code' => (string)$http,
        ];
    }
    $st->close();
}

echo json_encode([
    'status'  => 'success',
    'kind'    => $kind,
    'count'   => count($rows),
    'history' => $rows,
], JSON_UNESCAPED_UNICODE);
