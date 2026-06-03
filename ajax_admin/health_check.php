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
require_once __DIR__ . '/../audit/audit_helper.php';
require_once __DIR__ . '/../lib/permissions_helper.php';
require_once __DIR__ . '/../lib/health_check_helper.php';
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

/* ─── CONFIG: load (returns current per-component config from app_settings) ─── */
if ($action === 'config_load') {
    /* allow-list of keys we manage from this UI */
    $keys = hc_config_keys();
    require_once __DIR__ . '/../lib/settings_helper.php';
    $out  = [];
    foreach ($keys as $k => $meta) {
        $out[$k] = (string) setting($k, '');
    }
    echo json_encode(['status' => 'success', 'config' => $out, 'meta' => $keys]);
    $__hc_done = true; exit;
}

/* ─── CONFIG: save (upserts allow-listed keys to app_settings) ─── */
if ($action === 'config_save') {
    /* admin only — editing what the health checks talk to */
    if (!is_admin_session() && !has_perm('act_modify_settings')) {
        http_response_code(403);
        echo json_encode(['status' => 'error', 'message' => 'Admin or act_modify_settings required.']);
        $__hc_done = true; exit;
    }
    $keys = hc_config_keys();

    /* Ensure app_settings table exists (matches settings.php pattern) */
    @mysqli_query($mysqli, "
        CREATE TABLE IF NOT EXISTS app_settings (
            setting_key   VARCHAR(120) PRIMARY KEY,
            setting_value LONGTEXT NULL,
            updated_at    DATETIME NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $saved = [];
    foreach ($keys as $k => $meta) {
        if (!array_key_exists($k, $_POST)) continue;
        $v = (string) $_POST[$k];
        $st = $mysqli->prepare("
            INSERT INTO app_settings (setting_key, setting_value, updated_at)
            VALUES (?, ?, NOW())
            ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = NOW()
        ");
        if ($st) {
            $st->bind_param("ss", $k, $v);
            $st->execute();
            $st->close();
            $saved[] = $k;
        }
    }
    /* bust per-request cache so changes show up immediately */
    unset($GLOBALS['__settings_cache']);
    try {
        if (function_exists('createAuditLog')) {
            createAuditLog($mysqli, 'HEALTH', $actor, 'HEALTH_CONFIG_SAVE',
                'app_settings', '', json_encode(['saved_keys' => $saved]), '');
        }
    } catch (\Throwable $e) {}
    echo json_encode(['status' => 'success', 'message' => 'Config saved.', 'saved' => $saved]);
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
