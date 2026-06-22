<?php
/**
 * ============================================================================
 *  Update Signatory Designation (staff only) — used by the "View Full Info"
 *  panel on merchant_application.php.
 *
 *  - Staff session (role user/admin) with act_edit_merchant OR admin.
 *  - Value must be one of a FIXED dropdown list (no free text).
 *  - Once set, the field LOCKS: only an admin can change it again.
 *  - Every change is audit-logged (who / email / time).
 *
 *  POST: app_id, which (1|2), value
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
    if (function_exists('mysqli_report')) { @mysqli_report(MYSQLI_REPORT_OFF); }   // PHP 8.1+ silent mode
    require_once '../auth/kms/kms_config.php';
    require_once '../auth/kms/kms_helper.php';
    require_once '../audit/audit_helper.php';
    require_once '../lib/permissions_helper.php';
    perm_ensure_schema();

    /* one-time schema add for the lock/stamp columns.
       PHP 8.1+ mysqli throws on duplicate-column; @ does NOT suppress exceptions,
       so each ALTER is wrapped in try/catch (column may already exist — that's fine). */
    if (empty($_SESSION['__desig_schema_ok'])) {
        $__desigAlters = [
            "ALTER TABLE business_applications ADD COLUMN `designation_by` VARCHAR(190) NULL",
            "ALTER TABLE business_applications ADD COLUMN `designationadn_by` VARCHAR(190) NULL",
            "ALTER TABLE business_applications ADD COLUMN `designation_at` DATETIME NULL",
            "ALTER TABLE business_applications ADD COLUMN `designationadn_at` DATETIME NULL",
        ];
        foreach ($__desigAlters as $__q) { try { @mysqli_query($mysqli, $__q); } catch (\Throwable $e) { /* already exists */ } }
        $_SESSION['__desig_schema_ok'] = 1;
    }

    if (!isset($_SESSION['user']) || !is_array($_SESSION['user'])) {
        echo json_encode(['ok' => false, 'message' => 'Unauthorized']); $__done = true; exit;
    }
    $isAdmin = is_admin_session();
    if (!$isAdmin && !has_perm('act_edit_merchant')) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'message' => 'You do not have permission to update this.']); $__done = true; exit;
    }

    $actorEmail = strtolower(trim((string)($_SESSION['user']['email'] ?? 'staff')));
    $actorName  = trim((string)($_SESSION['user']['username'] ?? '')) ?: $actorEmail;

    $appId = trim((string)($_POST['app_id'] ?? ''));
    $which = trim((string)($_POST['which'] ?? ''));
    $value = trim((string)($_POST['value'] ?? ''));

    if ($appId === '' || !preg_match('/^[A-Za-z0-9_\-]+$/', $appId)) {
        echo json_encode(['ok' => false, 'message' => 'Invalid application id']); $__done = true; exit;
    }

    /* FIXED designation list — server-side source of truth */
    $ALLOWED = [
        'Proprietor', 'Partner', 'Designated Partner', 'Director', 'Managing Director',
        'Authorized Signatory', 'Trustee', 'Managing Trustee', 'Karta', 'Secretary',
        'President', 'Chairman', 'CEO', 'CFO', 'Treasurer', 'Member',
    ];
    if (!in_array($value, $ALLOWED, true)) {
        echo json_encode(['ok' => false, 'message' => 'Please pick a designation from the list']); $__done = true; exit;
    }

    if ($which === '1') {
        $field = 'designation'; $byCol = 'designation_by'; $atCol = 'designation_at';
    } elseif ($which === '2') {
        $field = 'designationadn'; $byCol = 'designationadn_by'; $atCol = 'designationadn_at';
    } else {
        echo json_encode(['ok' => false, 'message' => 'Invalid signatory']); $__done = true; exit;
    }

    /* read current lock + old value */
    $st = $mysqli->prepare("SELECT `$field` AS f, `$byCol` AS b FROM business_applications WHERE id = ? LIMIT 1");
    $st->bind_param("s", $appId);
    $st->execute();
    $cur = $st->get_result()->fetch_assoc();
    $st->close();
    if (!$cur) { echo json_encode(['ok' => false, 'message' => 'Application not found']); $__done = true; exit; }

    $lockedBy = trim((string)($cur['b'] ?? ''));
    if ($lockedBy !== '' && !$isAdmin) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'message' => 'Already set and locked — only an admin can change it.']); $__done = true; exit;
    }

    $oldVal = '';
    if (!empty($cur['f'])) { $oldVal = function_exists('decryptData') ? (string)decryptData($cur['f']) : ''; }

    $enc = encryptData($value);
    $now = date('Y-m-d H:i:s');
    $u = $mysqli->prepare("UPDATE business_applications SET `$field` = ?, `$byCol` = ?, `$atCol` = ? WHERE id = ? LIMIT 1");
    $u->bind_param("ssss", $enc, $actorEmail, $now, $appId);
    $ok = $u->execute();
    $u->close();

    if (!$ok) { echo json_encode(['ok' => false, 'message' => 'Database update failed']); $__done = true; exit; }

    if (function_exists('createAuditLog')) {
        createAuditLog($mysqli, $appId, $actorEmail, 'UPDATE_DESIGNATION', 'business_applications', $field, $oldVal, $value);
    }

    echo json_encode([
        'ok'       => true,
        'message'  => 'Designation updated',
        'value'    => $value,
        'by_name'  => $actorName,
        'by_email' => $actorEmail,
        'at'       => date('d M Y, h:i A', strtotime($now)),
    ]);
    $__done = true;

} catch (\Throwable $e) {
    $__done = true;
    if (!headers_sent()) { http_response_code(500); header('Content-Type: application/json'); }
    echo json_encode(['ok' => false, 'message' => 'Server error: ' . $e->getMessage()]);
}
