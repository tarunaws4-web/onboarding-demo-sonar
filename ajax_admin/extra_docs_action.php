<?php
/**
 * ============================================================================
 *  Additional Documents — admin actions.
 *
 *  POST action=
 *    request   app_id  titles[]  notes[]    → create N pending rows
 *    summary   app_id                        → list all rows
 *    accept    doc_id                        → mark accepted
 *    reject    doc_id  note                  → mark rejected (re-request)
 *    delete    doc_id                        → remove a request
 *
 *  Gate: admin OR act_request_documents.
 * ============================================================================ */

session_start();
header('Content-Type: application/json');
ini_set('display_errors', '0');

$__done = false;
register_shutdown_function(function () {
    global $__done;
    if ($__done) return;
    $e = error_get_last();
    if ($e && in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        if (!headers_sent()) { http_response_code(500); header('Content-Type: application/json'); }
        echo json_encode(['ok' => false, 'message' => 'Server fatal: ' . $e['message']]);
    }
});

try {
    require_once '../db.php';
    require_once '../auth/kms/kms_config.php';
    require_once '../auth/kms/kms_helper.php';
    require_once '../audit/audit_helper.php';
    require_once '../lib/permissions_helper.php';
    require_once '../lib/extra_docs_helper.php';
    perm_ensure_schema();
    xd_ensure_schema($mysqli);

    if (!isset($_SESSION['user']) || !is_array($_SESSION['user'])) {
        echo json_encode(['ok' => false, 'message' => 'Unauthorized']); $__done = true; exit;
    }
    if (!is_admin_session() && !has_perm('act_request_documents')) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'message' => 'Permission required (act_request_documents)']); $__done = true; exit;
    }

    $actor  = strtolower(trim((string)($_SESSION['user']['email'] ?? 'staff')));
    $action = strtolower(trim((string)($_POST['action'] ?? '')));

    /* ── request: add N pending rows ── */
    if ($action === 'request') {
        $appId  = trim((string)($_POST['app_id'] ?? ''));
        $titles = $_POST['titles'] ?? [];
        $notes  = $_POST['notes']  ?? [];
        if ($appId === '' || !preg_match('/^[a-zA-Z0-9_\-]+$/', $appId)) {
            echo json_encode(['ok' => false, 'message' => 'app_id required']); $__done = true; exit;
        }
        if (!is_array($titles)) $titles = [$titles];
        $added = 0;
        $ins = $mysqli->prepare("
            INSERT INTO merchant_extra_docs (application_id, title, instructions, status, requested_by, requested_at)
            VALUES (?, ?, ?, 'pending', ?, NOW())
        ");
        foreach ($titles as $i => $t) {
            $title = trim((string)$t);
            if ($title === '') continue;
            if (strlen($title) > 180) $title = substr($title, 0, 180);
            $note = trim((string)($notes[$i] ?? ''));
            if (strlen($note) > 400) $note = substr($note, 0, 400);
            $ins->bind_param("ssss", $appId, $title, $note, $actor);
            if ($ins->execute()) $added++;
        }
        $ins->close();
        if ($added === 0) { echo json_encode(['ok' => false, 'message' => 'No valid document titles provided']); $__done = true; exit; }
        if (function_exists('createAuditLog')) {
            createAuditLog($mysqli, $appId, $actor, 'EXTRA_DOCS_REQUEST', 'merchant_extra_docs', 'request', '', $added . ' document(s) requested');
        }
        echo json_encode(['ok' => true, 'message' => $added . ' document request(s) sent to merchant']); $__done = true; exit;
    }

    /* ── summary ── */
    if ($action === 'summary') {
        $appId = trim((string)($_POST['app_id'] ?? ''));
        if ($appId === '') { echo json_encode(['ok' => false, 'message' => 'app_id required']); $__done = true; exit; }

        $docs = xd_list($mysqli, $appId);

        /* email → username map (users.email/username are KMS-encrypted; xd_decrypt
           returns the value as-is if it isn't an envelope). Lets us show WHO
           requested and WHO accepted/rejected each document. */
        $emap = [];
        if ($ures = @mysqli_query($mysqli, "SELECT username, email FROM users")) {
            while ($u = mysqli_fetch_assoc($ures)) {
                $em = strtolower(trim((string) xd_decrypt($u['email'] ?? '')));
                if ($em !== '') $emap[$em] = trim((string) xd_decrypt($u['username'] ?? ''));
            }
        }
        foreach ($docs as &$d) {
            $rb = strtolower(trim((string)($d['reviewed_by']  ?? '')));
            $qb = strtolower(trim((string)($d['requested_by'] ?? '')));
            $d['reviewed_by_email']  = $rb;
            $d['reviewed_by_name']   = $rb !== '' ? ($emap[$rb] ?? '') : '';
            $d['requested_by_email'] = $qb;
            $d['requested_by_name']  = $qb !== '' ? ($emap[$qb] ?? '') : '';
        }
        unset($d);

        echo json_encode(['ok' => true, 'docs' => $docs]); $__done = true; exit;
    }

    /* ── accept / reject / delete (by doc_id) ── */
    if (in_array($action, ['accept', 'reject', 'delete'], true)) {
        $docId = (int)($_POST['doc_id'] ?? 0);
        if ($docId <= 0) { echo json_encode(['ok' => false, 'message' => 'doc_id required']); $__done = true; exit; }

        if ($action === 'delete') {
            $st = $mysqli->prepare("DELETE FROM merchant_extra_docs WHERE id = ? LIMIT 1");
            $st->bind_param("i", $docId); $ok = $st->execute(); $st->close();
            echo json_encode(['ok' => (bool)$ok, 'message' => $ok ? 'Request removed' : 'Failed']); $__done = true; exit;
        }

        $newStatus = $action === 'accept' ? 'accepted' : 'rejected';
        $note = trim((string)($_POST['note'] ?? ''));
        if (strlen($note) > 400) $note = substr($note, 0, 400);
        /* accept/reject works on uploaded OR submitted rows */
        $st = $mysqli->prepare("UPDATE merchant_extra_docs SET status = ?, reviewed_by = ?, reviewed_at = NOW(), review_note = ? WHERE id = ? AND status IN ('uploaded','submitted') LIMIT 1");
        $st->bind_param("sssi", $newStatus, $actor, $note, $docId);
        $ok = $st->execute(); $st->close();
        if (function_exists('createAuditLog')) {
            createAuditLog($mysqli, 'DOC_' . $docId, $actor, 'EXTRA_DOC_' . strtoupper($newStatus), 'merchant_extra_docs', 'status', '', $newStatus . ($note !== '' ? ' · ' . $note : ''));
        }
        echo json_encode(['ok' => (bool)$ok, 'message' => $ok ? ('Document ' . $newStatus) : 'Failed']); $__done = true; exit;
    }

    echo json_encode(['ok' => false, 'message' => 'Unknown action']);
    $__done = true;

} catch (\Throwable $e) {
    $__done = true;
    if (!headers_sent()) { http_response_code(500); header('Content-Type: application/json'); }
    echo json_encode(['ok' => false, 'message' => 'Server error: ' . $e->getMessage()]);
}
