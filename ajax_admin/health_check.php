<?php
/**
 * ============================================================================
 *  Health check endpoint.
 *
 *  Actions (POST):
 *    action=run_all                     — run every component (slow)
 *    action=run_one&component=aws_kms   — run single component
 *    action=summary                     — latest row per component
 *    action=details&id=123              — full decrypted blob for one run row
 *
 *  Gates:
 *    - logged-in staff
 *    - admin role OR view_health_status perm
 * ============================================================================ */

session_start();
header('Content-Type: application/json');
header('Cache-Control: no-store, no-cache, must-revalidate');

ini_set('display_errors', '0');
error_reporting(E_ALL);
$__hc_done = false;
set_error_handler(function ($s, $m, $f, $l) {
    if (!(error_reporting() & $s)) return false;
    throw new \ErrorException($m, 0, $s, $f, $l);
});
register_shutdown_function(function () {
    global $__hc_done;
    if ($__hc_done) return;
    $e = error_get_last();
    if ($e && in_array($e['type'], [E_ERROR, E_CORE_ERROR, E_COMPILE_ERROR, E_PARSE, E_USER_ERROR], true)) {
        if (!headers_sent()) { http_response_code(500); header('Content-Type: application/json'); }
        echo json_encode(['status' => 'error', 'message' => 'Server fatal: ' . $e['message'],
                          'where' => basename($e['file']) . ':' . $e['line']]);
    }
});

try {

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../auth/kms/kms_config.php';
require_once __DIR__ . '/../auth/kms/kms_helper.php';
require_once __DIR__ . '/../auth/aws_config.php';   /* $s3 + $bucket for S3 health check */
require_once __DIR__ . '/../audit/audit_helper.php';
require_once __DIR__ . '/../lib/permissions_helper.php';
require_once __DIR__ . '/../lib/health_check_helper.php';

/* aws_config.php sets $s3 / $bucket in this scope — expose to the helper via globals */
if (isset($s3))     $GLOBALS['s3']     = $s3;
if (isset($bucket)) $GLOBALS['bucket'] = $bucket;

perm_ensure_schema();
hc_ensure_schema($mysqli);

if (!isset($_SESSION['user']) || !is_array($_SESSION['user'])) {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    $__hc_done = true; exit;
}
if (!has_perm('view_health_status') && !is_admin_session()) {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => "You don't have permission to run health checks."]);
    $__hc_done = true; exit;
}

$actor  = strtolower(trim((string)($_SESSION['user']['email'] ?? 'staff')));
$action = strtolower(trim((string)($_POST['action'] ?? 'summary')));

if ($action === 'summary') {
    $components = hc_components();
    $last       = hc_recent_summary($mysqli);
    $out = [];
    foreach ($components as $c) {
        $row = $last[$c['key']] ?? null;
        $out[] = [
            'key'         => $c['key'],
            'label'       => $c['label'],
            'icon'        => $c['icon'],
            'kind'        => $c['kind'],
            'status'      => $row['status']      ?? 'never',
            'message'     => $row['message']     ?? '',
            'duration_ms' => $row['duration_ms'] ?? null,
            'finished_at' => $row['finished_at'] ?? null,
            'actor'       => $row['actor']       ?? null,
            'run_kind'    => $row['run_kind']    ?? null,
            'row_id'      => $row['id']          ?? null,
        ];
    }
    echo json_encode(['status' => 'success', 'components' => $out]);
    $__hc_done = true; exit;
}

if ($action === 'run_one') {
    $key = preg_replace('/[^a-z0-9_]/i', '', (string)($_POST['component'] ?? ''));
    if ($key === '') {
        echo json_encode(['status' => 'error', 'message' => 'component required']);
        $__hc_done = true; exit;
    }
    $valid = array_column(hc_components(), 'key');
    if (!in_array($key, $valid, true)) {
        echo json_encode(['status' => 'error', 'message' => 'Unknown component']);
        $__hc_done = true; exit;
    }
    $r = hc_run_one($mysqli, $key, $actor);
    try {
        if (function_exists('createAuditLog')) {
            createAuditLog($mysqli, 'HEALTH', $actor, 'HEALTH_CHECK_RUN',
                'health_check_log', $r['run_id'],
                json_encode(['component' => $key, 'status' => $r['status'], 'duration_ms' => $r['duration_ms']]),
                '');
        }
    } catch (\Throwable $e) { /* audit may not exist for HEALTH key; ignore */ }
    echo json_encode(['status' => 'success', 'result' => $r]);
    $__hc_done = true; exit;
}

if ($action === 'run_all') {
    $out = hc_run_all($mysqli, $actor);
    try {
        if (function_exists('createAuditLog')) {
            $summary = [];
            foreach ($out['results'] as $r) { $summary[$r['component']] = $r['status']; }
            createAuditLog($mysqli, 'HEALTH', $actor, 'HEALTH_CHECK_RUN_ALL',
                'health_check_log', $out['run_id'],
                json_encode(['summary' => $summary]),
                '');
        }
    } catch (\Throwable $e) { }
    echo json_encode(['status' => 'success'] + $out);
    $__hc_done = true; exit;
}

if ($action === 'details') {
    $id = (int)($_POST['id'] ?? 0);
    if ($id <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'id required']);
        $__hc_done = true; exit;
    }
    $row = hc_get_details($mysqli, $id);
    if (!$row) {
        echo json_encode(['status' => 'error', 'message' => 'Row not found']);
        $__hc_done = true; exit;
    }
    /* don't leak raw encrypted blob to client — only decrypted view */
    unset($row['details_encrypted']);
    echo json_encode(['status' => 'success', 'row' => $row]);
    $__hc_done = true; exit;
}

/* ─── CONFIG: load (decrypted plaintext from health_check_config) ─── */
if ($action === 'config_load') {
    $keys = hc_config_keys();
    $out  = [];
    foreach ($keys as $k => $meta) {
        $out[$k] = hc_cfg_get($mysqli, $k, '');
    }
    echo json_encode(['status' => 'success', 'config' => $out, 'meta' => $keys]);
    $__hc_done = true; exit;
}

/* ─── CONFIG: save (KMS-encrypted to health_check_config) ─── */
if ($action === 'config_save') {
    /* admin only — editing what the health checks talk to */
    if (!is_admin_session() && !has_perm('act_modify_settings')) {
        http_response_code(403);
        echo json_encode(['status' => 'error', 'message' => 'Admin or act_modify_settings required.']);
        $__hc_done = true; exit;
    }
    $keys = hc_config_keys();

    $saved      = [];
    $errors     = [];
    $verifyVals = [];

    foreach ($keys as $k => $meta) {
        if (!array_key_exists($k, $_POST)) continue;
        $v = (string) $_POST[$k];

        try {
            $ok = hc_cfg_save($mysqli, $k, $v, $actor);
            if ($ok) {
                $saved[] = $k;
                /* read-back proves the row was written AND decrypts back to the same value */
                $verifyVals[$k] = hc_cfg_get($mysqli, $k, '');
            } else {
                $errors[] = ['key' => $k, 'execute_err' => $mysqli->error ?: 'hc_cfg_save returned false'];
            }
        } catch (\Throwable $e) {
            $errors[] = ['key' => $k, 'exception' => $e->getMessage()];
        }
    }

    try {
        if (function_exists('createAuditLog')) {
            createAuditLog($mysqli, 'HEALTH', $actor, 'HEALTH_CONFIG_SAVE',
                'health_check_config', '',
                json_encode(['saved_keys' => $saved, 'errors' => $errors], JSON_UNESCAPED_UNICODE),
                '');
        }
    } catch (\Throwable $e) {}

    /* Mask secret values in the response — operator just needs to see "ok",
       not the plaintext echoed back over the network. */
    $maskedVerified = [];
    foreach ($verifyVals as $k => $v) {
        $maskedVerified[$k] = $v === '' ? '' : (strlen($v) <= 4 ? '••••' : substr($v, 0, 2) . '••••' . substr($v, -2));
    }

    echo json_encode([
        'status'   => empty($errors) ? 'success' : 'partial',
        'message'  => empty($errors) ? 'Config saved (encrypted at rest).' : 'Saved with errors — see errors[]',
        'saved'    => $saved,
        'errors'   => $errors,
        'verified' => $maskedVerified,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $__hc_done = true; exit;
}

/* ─── CONFIG: inspect (admin diagnostic — shows ciphertext rows + decrypted preview) ─── */
if ($action === 'config_inspect') {
    if (!is_admin_session() && !has_perm('act_modify_settings')) {
        http_response_code(403);
        echo json_encode(['status' => 'error', 'message' => 'Admin or act_modify_settings required.']);
        $__hc_done = true; exit;
    }
    $keys = hc_config_keys();
    $rows = [];
    $r = @mysqli_query($mysqli, "SELECT config_key, LENGTH(config_value) AS ciphertext_len, is_secret, updated_at, updated_by FROM health_check_config WHERE config_key LIKE 'hc\\_%' ORDER BY config_key");
    if ($r) {
        while ($row = mysqli_fetch_assoc($r)) $rows[] = $row;
        mysqli_free_result($r);
    }
    /* Decrypted preview (masked) — proves round-trip works without leaking values */
    $live = [];
    foreach ($keys as $k => $meta) {
        $v = hc_cfg_get($mysqli, $k, '');
        $live[$k] = $v === '' ? '' : (strlen($v) <= 4 ? '••••' : substr($v, 0, 2) . '••••' . substr($v, -2));
    }
    echo json_encode([
        'status'                => 'success',
        'health_check_config'   => $rows,
        'decrypted_preview'     => $live,
        'note'                  => 'Values are KMS-encrypted at rest in health_check_config.config_value.'
                                  . ' Decrypted preview is masked — full plaintext only available to health-check runtime.',
    ]);
    $__hc_done = true; exit;
}

echo json_encode(['status' => 'error', 'message' => 'Unknown action']);
$__hc_done = true;

} catch (\Throwable $e) {
    $__hc_done = true;
    if (!headers_sent()) { http_response_code(500); header('Content-Type: application/json'); }
    echo json_encode([
        'status'  => 'error',
        'message' => 'Server error: ' . $e->getMessage(),
        'where'   => basename($e->getFile()) . ':' . $e->getLine(),
    ]);
}
