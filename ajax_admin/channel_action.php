<?php
/**
 * ============================================================================
 *  Admin channel actions — make/unmake/manage channels + unlink sub-merchants.
 *
 *  Actions (POST):
 *    action=make_channel       app_id   [code]
 *    action=set_channel_status app_id   status=active|suspended
 *    action=unlink_submerchant merchant_id   reason
 *    action=summary            app_id        (channel detail + sub-merchant list)
 *
 *  Gates:
 *    - logged-in staff
 *    - admin OR has the relevant act_* perm per action
 * ============================================================================ */

session_start();
header('Content-Type: application/json');
header('Cache-Control: no-store, no-cache, must-revalidate');
ini_set('display_errors', '0');
error_reporting(E_ALL);

$__done = false;
register_shutdown_function(function () {
    global $__done;
    if ($__done) return;
    $e = error_get_last();
    if ($e && in_array($e['type'], [E_ERROR, E_CORE_ERROR, E_COMPILE_ERROR, E_PARSE, E_USER_ERROR], true)) {
        if (!headers_sent()) { http_response_code(500); header('Content-Type: application/json'); }
        echo json_encode(['ok' => false, 'message' => 'Server fatal: ' . $e['message']]);
    }
});

try {

    require_once __DIR__ . '/../db.php';
    require_once __DIR__ . '/../auth/kms/kms_config.php';
    require_once __DIR__ . '/../auth/kms/kms_helper.php';
    require_once __DIR__ . '/../audit/audit_helper.php';
    require_once __DIR__ . '/../lib/permissions_helper.php';
    require_once __DIR__ . '/../lib/channel_helper.php';
    perm_ensure_schema();
    chc_ensure_schema($mysqli);

    if (!isset($_SESSION['user']) || !is_array($_SESSION['user'])) {
        echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
        $__done = true; exit;
    }

    $actor  = strtolower(trim((string)($_SESSION['user']['email'] ?? 'staff')));
    $action = strtolower(trim((string)($_POST['action'] ?? '')));

    /* Resolve target merchant_id — accepts merchant_id directly, or a
       legacy app_id (business_applications.id) which is mapped via
       merchant_info.application_id. ALL channel state keys on merchant_id. */
    function chcx_resolve_mid(mysqli $mysqli): int
    {
        $mid = (int)($_POST['merchant_id'] ?? 0);
        if ($mid > 0) return $mid;
        $appId = trim((string)($_POST['app_id'] ?? ''));
        if ($appId === '') return 0;
        /* app_id → merchant_id via application_id (authoritative mapping) */
        $st = $mysqli->prepare("SELECT merchant_id FROM merchant_info WHERE application_id = ? LIMIT 1");
        if ($st) {
            $st->bind_param("s", $appId);
            $st->execute();
            $st->bind_result($m);
            $found = $st->fetch();
            $st->close();
            if ($found) return (int)$m;
        }
        /* last resort: app_id may already be a merchant_id */
        if (ctype_digit($appId)) {
            $st = $mysqli->prepare("SELECT merchant_id FROM merchant_info WHERE merchant_id = ? LIMIT 1");
            if ($st) {
                $i = (int)$appId;
                $st->bind_param("i", $i);
                $st->execute(); $st->store_result();
                $hit = $st->num_rows > 0;
                $st->close();
                if ($hit) return $i;
            }
        }
        return 0;
    }

    /* ── make_channel ────────────────────────────────────────────────────
       Admin OR perm-holder may initiate, but the request MUST carry the
       actor's own login password (verified via password_verify in
       chc_make_channel → chc_verify_actor_password). */
    if ($action === 'make_channel') {
        if (!is_admin_session() && !has_perm('act_make_channel')) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'message' => 'Admin or act_make_channel required']);
            $__done = true; exit;
        }
        $mid    = chcx_resolve_mid($mysqli);
        $code   = trim((string)($_POST['code']     ?? ''));
        $pwd    =       (string)($_POST['password'] ?? '');
        $reason = trim((string)($_POST['reason']   ?? ''));
        if ($mid <= 0) {
            echo json_encode(['ok' => false, 'message' => 'Merchant not found (merchant_id/app_id required)']);
            $__done = true; exit;
        }
        if ($pwd === '') {
            echo json_encode(['ok' => false, 'message' => 'Password required to confirm channel enable']);
            $__done = true; exit;
        }
        if (strlen($reason) < 5) {
            echo json_encode(['ok' => false, 'message' => 'Reason is required (min 5 chars) — why is this merchant being made a channel?']);
            $__done = true; exit;
        }
        $r = chc_make_channel($mysqli, $mid, $actor, $code, $pwd, $reason);
        echo json_encode($r);
        $__done = true; exit;
    }

    /* ── set_channel_status (active / suspended) ────────────────────────
       Per business rule: once a channel is enabled, only the admin role
       (role=admin) can modify it. Non-admins with perms cannot. */
    if ($action === 'set_channel_status') {
        if (!is_admin_session()) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'message' => 'Admin role required — once a channel is enabled, only admins can update it.']);
            $__done = true; exit;
        }
        $mid    = chcx_resolve_mid($mysqli);
        $status = trim((string)($_POST['status'] ?? ''));
        $reason = trim((string)($_POST['reason'] ?? ''));
        if ($mid <= 0 || $status === '') {
            echo json_encode(['ok' => false, 'message' => 'merchant_id + status required']);
            $__done = true; exit;
        }
        if (strlen($reason) < 5) {
            echo json_encode(['ok' => false, 'message' => 'Reason is required (min 5 chars) for status change.']);
            $__done = true; exit;
        }
        $r = chc_set_channel_status($mysqli, $mid, $status, $actor, $reason);
        echo json_encode($r);
        $__done = true; exit;
    }

    /* ── unlink_submerchant (escape hatch) — admin role only ──────────── */
    if ($action === 'unlink_submerchant') {
        if (!is_admin_session()) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'message' => 'Admin role required to unlink a sub-merchant.']);
            $__done = true; exit;
        }
        $mid    = (int)($_POST['merchant_id'] ?? 0);
        $reason = trim((string)($_POST['reason'] ?? ''));
        if ($mid <= 0) {
            echo json_encode(['ok' => false, 'message' => 'merchant_id required']);
            $__done = true; exit;
        }
        $r = chc_unlink_admin($mysqli, $mid, $actor, $reason);
        echo json_encode($r);
        $__done = true; exit;
    }

    /* ── summary (for Manage modal: counts + sub-merchant rows) ───────── */
    if ($action === 'summary') {
        if (!is_admin_session() && !has_perm('view_channels') && !has_perm('act_make_channel')) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'message' => 'Insufficient permission']);
            $__done = true; exit;
        }
        $mid = chcx_resolve_mid($mysqli);
        if ($mid <= 0) {
            echo json_encode(['ok' => false, 'message' => 'merchant_id required']);
            $__done = true; exit;
        }
        $row = chc_fetch_merchant_row($mysqli, $mid);
        if (!$row || (int)($row['is_channel'] ?? 0) !== 1) {
            echo json_encode(['ok' => false, 'message' => 'Not a channel']);
            $__done = true; exit;
        }

        /* Sub-merchant list — parent_channel_id = this merchant's merchant_id.
           Rich fields for the eye-popup; PII decrypted server-side (admin UI). */
        $subs = [];
        $st = $mysqli->prepare("
            SELECT mi.merchant_id, mi.application_id, mi.channel_locked_at,
                   mi.parent_channel_code,
                   mi.username AS mi_username, mi.email AS mi_email, mi.phone AS mi_phone,
                   ba.businessname, ba.fullname, ba.status, ba.created_at
              FROM merchant_info mi
              LEFT JOIN business_applications ba ON ba.id = mi.application_id
             WHERE mi.parent_channel_id = ?
             ORDER BY mi.channel_locked_at DESC
             LIMIT 200
        ");
        if ($st) {
            $st->bind_param("i", $mid);
            $st->execute();
            $res = $st->get_result();
            while ($r = $res->fetch_assoc()) {
                $subs[] = [
                    'merchant_id'    => (int) $r['merchant_id'],
                    'application_id' => (string) ($r['application_id'] ?? ''),
                    'business_name'  => chc_clean_name(chc_safe_decrypt($r['businessname'] ?? '')),
                    'signatory'      => chc_clean_name(chc_safe_decrypt($r['fullname'] ?? '')),
                    'username'       => chc_clean_name(chc_safe_decrypt($r['mi_username'] ?? '')),
                    'email'          => chc_safe_decrypt($r['mi_email'] ?? ''),
                    'phone'          => chc_safe_decrypt($r['mi_phone'] ?? ''),
                    'status'         => (string) ($r['status'] ?? ''),
                    'channel_code'   => (string) ($r['parent_channel_code'] ?? ''),
                    'linked_at'      => $r['channel_locked_at'],
                    'created_at'     => $r['created_at'],
                ];
            }
            $st->close();
        }

        /* Live-derive display name from businessname (rejecting any value
           that still looks like ciphertext). Falls back to stored
           channel_display_name only as last resort. */
        $dispName = chc_clean_name(chc_safe_decrypt($row['ba_businessname'] ?? ''));
        if ($dispName === '') $dispName = chc_clean_name(chc_safe_decrypt($row['ba_business_pan_name'] ?? ''));
        if ($dispName === '') $dispName = chc_clean_name(chc_safe_decrypt($row['ba_fullname'] ?? ''));
        if ($dispName === '') $dispName = chc_clean_name(chc_safe_decrypt($row['channel_display_name'] ?? ''));
        if ($dispName === '') $dispName = 'Channel ' . (string)$row['channel_code'];

        echo json_encode([
            'ok'      => true,
            'channel' => [
                'id'                   => $mid,
                'merchant_id'          => $mid,
                'application_id'       => (string) ($row['application_id'] ?? ''),
                'code'                 => (string) $row['channel_code'],
                'display_name'         => $dispName,
                'status'               => (string) ($row['channel_status'] ?? 'active'),
                'enabled_at'           => $row['channel_enabled_at'],
                'enabled_by'           => chc_safe_decrypt($row['channel_enabled_by'] ?? ''),
                'enable_reason'        => chc_safe_decrypt($row['channel_enable_reason'] ?? ''),
                'status_changed_at'    => $row['channel_status_changed_at'] ?? null,
                'status_changed_by'    => chc_safe_decrypt($row['channel_status_changed_by'] ?? ''),
                'status_reason'        => chc_safe_decrypt($row['channel_status_reason'] ?? ''),
                'submerchant_count'    => count($subs),
            ],
            'sub_merchants' => $subs,
        ]);
        $__done = true; exit;
    }

    echo json_encode(['ok' => false, 'message' => 'Unknown action']);
    $__done = true;

} catch (\Throwable $e) {
    $__done = true;
    if (!headers_sent()) { http_response_code(500); header('Content-Type: application/json'); }
    echo json_encode([
        'ok'      => false,
        'message' => 'Server error: ' . $e->getMessage(),
        'where'   => basename($e->getFile()) . ':' . $e->getLine(),
    ]);
}
