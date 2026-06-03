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

    /* Ensure app_settings table exists with the SAME schema settings.php
       expects (category + updated_by columns) — settings.php's INSERT will
       fail if these columns are absent. */
    @mysqli_query($mysqli, "
        CREATE TABLE IF NOT EXISTS app_settings (
            setting_key   VARCHAR(120) PRIMARY KEY,
            setting_value LONGTEXT NULL,
            category      VARCHAR(60) NULL,
            updated_at    DATETIME NULL,
            updated_by    VARCHAR(160) NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    /* Defensive: if the table already existed without category/updated_by
       (older deployments), add them in. NOT NULL is avoided so existing
       rows from settings.php remain valid. */
    foreach ([['category','VARCHAR(60) NULL'], ['updated_by','VARCHAR(160) NULL']] as [$col, $ty]) {
        $r = @mysqli_query($mysqli, "SHOW COLUMNS FROM app_settings LIKE '$col'");
        if ($r) {
            if (mysqli_num_rows($r) === 0) {
                @mysqli_query($mysqli, "ALTER TABLE app_settings ADD COLUMN `$col` $ty");
            }
            mysqli_free_result($r);
        }
    }

    $saved      = [];
    $errors     = [];
    $verifyVals = [];   /* read-back to prove DB actually has them */

    /* Delete-then-insert pattern — bulletproof against missing UNIQUE
       constraint on setting_key. settings.php's ON DUPLICATE KEY UPDATE
       silently inserts duplicates if PK/UNIQUE isn't present. */
    foreach ($keys as $k => $meta) {
        if (!array_key_exists($k, $_POST)) continue;
        $v   = (string) $_POST[$k];
        $cat = 'health_check';

        try {
            /* purge any existing row(s) for this key */
            $del = $mysqli->prepare("DELETE FROM app_settings WHERE setting_key = ?");
            if ($del) { $del->bind_param("s", $k); $del->execute(); $del->close(); }

            $st = $mysqli->prepare("
                INSERT INTO app_settings (setting_key, setting_value, category, updated_at, updated_by)
                VALUES (?, ?, ?, NOW(), ?)
            ");
            if (!$st) { $errors[] = ['key' => $k, 'prepare_err' => $mysqli->error]; continue; }
            $st->bind_param("ssss", $k, $v, $cat, $actor);
            $ok = $st->execute();
            if (!$ok) $errors[] = ['key' => $k, 'execute_err' => $st->error];
            $st->close();
            if ($ok) $saved[] = $k;
        } catch (\Throwable $e) {
            $errors[] = ['key' => $k, 'exception' => $e->getMessage()];
        }
    }

    /* Read-back verification — proves the row is actually in DB right now */
    if (!empty($saved)) {
        $in = "'" . implode("','", array_map(function($k) use ($mysqli) {
            return mysqli_real_escape_string($mysqli, $k);
        }, $saved)) . "'";
        $r = @mysqli_query($mysqli, "SELECT setting_key, setting_value FROM app_settings WHERE setting_key IN ($in)");
        if ($r) {
            while ($row = mysqli_fetch_assoc($r)) {
                $verifyVals[$row['setting_key']] = $row['setting_value'];
            }
            mysqli_free_result($r);
        }
    }

    try {
        if (function_exists('createAuditLog')) {
            createAuditLog($mysqli, 'HEALTH', $actor, 'HEALTH_CONFIG_SAVE',
                'app_settings', '',
                json_encode(['saved_keys' => $saved, 'errors' => $errors], JSON_UNESCAPED_UNICODE),
                '');
        }
    } catch (\Throwable $e) {}

    echo json_encode([
        'status'   => empty($errors) ? 'success' : 'partial',
        'message'  => empty($errors) ? 'Config saved.' : 'Saved with errors — see errors[]',
        'saved'    => $saved,
        'errors'   => $errors,
        'verified' => $verifyVals,   /* the actual values stored in DB right now */
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $__hc_done = true; exit;
}

/* ─── CONFIG: inspect (admin diagnostic — shows raw hc_* rows from DB) ─── */
if ($action === 'config_inspect') {
    require_once __DIR__ . '/../lib/settings_helper.php';
    $keys = hc_config_keys();
    $rows = [];
    $r = @mysqli_query($mysqli, "SELECT setting_key, setting_value, category, updated_at, updated_by FROM app_settings WHERE setting_key LIKE 'hc\\_%' ORDER BY setting_key");
    if ($r) {
        while ($row = mysqli_fetch_assoc($r)) $rows[] = $row;
        mysqli_free_result($r);
    }
    /* What setting() actually returns RIGHT NOW for each known key */
    $live = [];
    foreach ($keys as $k => $meta) {
        $live[$k] = (string) setting($k, '');
    }
    echo json_encode([
        'status'              => 'success',
        'app_settings_rows'   => $rows,
        'live_setting_values' => $live,
        'note'                => 'Compare app_settings_rows[].setting_value vs live_setting_values[].'
                                . ' If rows are missing → save did not persist.'
                                . ' If rows present but live values empty → settings_helper cache stale.',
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
