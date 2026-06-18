<?php
/**
 * Developer: hard-delete a TEST merchant (only is_test=1 rows).
 * Wipes business_applications + merchant_info + business_documents + chat.
 */
define('DEV_JSON', 1);
require_once __DIR__ . '/_guard.php';
header('Content-Type: application/json');

$application_id = trim((string)($_POST['application_id'] ?? ''));
if ($application_id === '') { echo json_encode(['status' => 'error', 'message' => 'application_id required']); exit; }

/* safety: only TEST merchants created from this tool can be deleted here */
$isTest = 0;
if ($c = $mysqli->prepare("SELECT is_test FROM business_applications WHERE id = ? LIMIT 1")) {
    $c->bind_param('s', $application_id); $c->execute();
    $r = $c->get_result()->fetch_assoc(); $c->close();
    if (!$r) { echo json_encode(['status' => 'error', 'message' => 'Application not found']); exit; }
    $isTest = (int)($r['is_test'] ?? 0);
}
if ($isTest !== 1) {
    echo json_encode(['status' => 'error', 'message' => 'Refused — this is not a test merchant. The developer tool can only delete merchants it created.']); exit;
}

$esc = $mysqli->real_escape_string($application_id);
@$mysqli->query("DELETE FROM chat_messages   WHERE application_id = '$esc'");
@$mysqli->query("DELETE FROM chat_threads    WHERE application_id = '$esc'");
@$mysqli->query("DELETE FROM business_documents WHERE application_id = '$esc'");
@$mysqli->query("DELETE FROM merchant_info    WHERE application_id = '$esc'");
$ok = @$mysqli->query("DELETE FROM business_applications WHERE id = '$esc' AND is_test = 1");

if (function_exists('createAuditLog')) {
    createAuditLog($mysqli, $application_id, $DEV_ACTOR, 'DEV_TEST_MERCHANT_DELETED', 'business_applications', $application_id, $application_id, 'deleted');
}

echo json_encode(['status' => $ok ? 'success' : 'error', 'message' => $ok ? 'Test merchant deleted.' : 'Delete failed.']);
