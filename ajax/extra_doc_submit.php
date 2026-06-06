<?php
/**
 * ============================================================================
 *  Additional Documents — merchant FINAL submit (lock).
 *  Locks all uploaded extra-doc rows of the merchant's application:
 *  status 'uploaded' → 'submitted'. After this the merchant cannot
 *  re-edit (upload endpoint refuses 'submitted'). Admin can still
 *  accept / reject; reject unlocks that single row for re-upload.
 * ============================================================================ */

session_start();
header('Content-Type: application/json');

include '../db.php';
require_once '../lib/extra_docs_helper.php';
xd_ensure_schema($mysqli);

$appId = (string)($_SESSION['merchant_info']['application_id'] ?? '');
if ($appId === '') { echo json_encode(['status' => 'error', 'message' => 'Unauthorized']); exit; }

/* must have no still-open (pending/rejected) rows, and at least 1 uploaded */
$pending = 0; $uploaded = 0;
if ($st = $mysqli->prepare("SELECT
        SUM(status IN ('pending','rejected')) AS p,
        SUM(status = 'uploaded') AS u
      FROM merchant_extra_docs WHERE application_id = ?")) {
    $st->bind_param("s", $appId);
    $st->execute();
    $st->bind_result($pending, $uploaded);
    $st->fetch();
    $st->close();
}
if ((int)$pending > 0) {
    echo json_encode(['status' => 'error', 'message' => 'Please upload every requested document before submitting.']);
    exit;
}
if ((int)$uploaded === 0) {
    echo json_encode(['status' => 'error', 'message' => 'Nothing new to submit.']);
    exit;
}

$u = $mysqli->prepare("UPDATE merchant_extra_docs SET status = 'submitted' WHERE application_id = ? AND status = 'uploaded'");
$u->bind_param("s", $appId);
$ok = $u->execute();
$n = $u->affected_rows;
$u->close();

echo json_encode(['status' => $ok ? 'success' : 'error',
    'message' => $ok ? ($n . ' document(s) submitted for review') : 'Could not submit']);
