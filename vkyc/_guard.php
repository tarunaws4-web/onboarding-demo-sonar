<?php
/**
 * ============================================================================
 *  Video KYC (VKYC) — shared bootstrap.
 *
 *  Self-contained, isolated in /vkyc. Live video over WebRTC; signaling is
 *  done with plain PHP polling (no Node / WebSocket daemon). STUN only for
 *  local/LAN; add a TURN server later for cross-network production calls.
 *
 *  Two actor types:
 *    - staff   → $_SESSION['user']  (admin or view_vkyc permission)
 *    - merchant→ $_SESSION['merchant_info'] (locked to its own application)
 *
 *  For AJAX endpoints define VKYC_JSON before including.
 * ============================================================================ */

if (session_status() === PHP_SESSION_NONE) session_start();
date_default_timezone_set('Asia/Kolkata');

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../auth/kms/kms_config.php';
if (!function_exists('encryptData')) { require_once __DIR__ . '/../auth/kms/kms_helper.php'; }
require_once __DIR__ . '/../lib/permissions_helper.php';
require_once __DIR__ . '/../audit/audit_helper.php';
require_once __DIR__ . '/../lib/settings_helper.php';
require_once __DIR__ . '/_vlib.php';
perm_ensure_schema();

/* VKYC enhancement schema (lock / encryption-meta / corrections / location / share)
   — re-runs whenever this version bumps so newly-added columns get created. */
if (($_SESSION['__vkyc_schema_ver'] ?? 0) < 10) {
    vkyc_ensure_schema($mysqli);
    $_SESSION['__vkyc_schema_ver'] = 10;
}

/* VKYC feature toggles (DB-driven via Settings; default ON if unset) */
function vkyc_on(string $key): bool {
    return !function_exists('setting') || setting($key, 'on') === 'on';
}

/* ---------------- schema (once per session) ---------------- */
if (empty($_SESSION['__vkyc_schema_ok2'])) {
    @mysqli_query($mysqli, "
        CREATE TABLE IF NOT EXISTS vkyc_sessions (
            id             INT AUTO_INCREMENT PRIMARY KEY,
            room_id        VARCHAR(64) NOT NULL,
            application_id VARCHAR(64) NOT NULL,
            status         VARCHAR(20) NOT NULL DEFAULT 'ringing',
            started_by     VARCHAR(190) NULL,
            decision       VARCHAR(20) NULL,
            decision_note  TEXT NULL,
            decided_by     VARCHAR(190) NULL,
            decided_at     DATETIME NULL,
            recording_path TEXT NULL,
            created_at     DATETIME NOT NULL,
            accepted_at    DATETIME NULL,
            ended_at       DATETIME NULL,
            UNIQUE KEY uniq_room (room_id),
            INDEX idx_app (application_id), INDEX idx_status (status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    @mysqli_query($mysqli, "
        CREATE TABLE IF NOT EXISTS vkyc_signals (
            id         INT AUTO_INCREMENT PRIMARY KEY,
            room_id    VARCHAR(64) NOT NULL,
            sender     VARCHAR(10) NOT NULL,   /* agent | merchant */
            type       VARCHAR(12) NOT NULL,   /* offer|answer|ice|bye */
            payload    MEDIUMTEXT NULL,
            created_at DATETIME NOT NULL,
            INDEX idx_room (room_id, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    /* additive columns for existing installs */
    foreach (["ADD COLUMN checklist MEDIUMTEXT NULL", "ADD COLUMN duration_sec INT NULL"] as $alt) {
        try { @mysqli_query($mysqli, "ALTER TABLE vkyc_sessions $alt"); } catch (\Throwable $e) {}
    }
    @mysqli_query($mysqli, "
        CREATE TABLE IF NOT EXISTS vkyc_captures (
            id             INT AUTO_INCREMENT PRIMARY KEY,
            room_id        VARCHAR(64) NOT NULL,
            application_id VARCHAR(64) NOT NULL,
            path           TEXT NULL,
            captured_by    VARCHAR(190) NULL,
            created_at     DATETIME NOT NULL,
            INDEX idx_room (room_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    $_SESSION['__vkyc_schema_ok2'] = 1;
}

/* ---------------- actor resolution ---------------- */
function vkyc_actor(): ?array
{
    if (isset($_SESSION['user']) && is_array($_SESSION['user'])) {
        $isStaff = is_admin_session() || has_perm('view_vkyc');
        if ($isStaff) {
            return ['type' => 'agent', 'label' => (string)($_SESSION['user']['username'] ?? $_SESSION['user']['email'] ?? 'Agent'),
                    'email' => strtolower((string)($_SESSION['user']['email'] ?? 'unknown'))];
        }
    }
    if (isset($_SESSION['merchant_info']) && !empty($_SESSION['merchant_info']['application_id'])) {
        return ['type' => 'merchant', 'label' => (string)($_SESSION['merchant_info']['username'] ?? 'Merchant'),
                'app' => (string)$_SESSION['merchant_info']['application_id']];
    }
    /* guest merchant joined via a shared link (token validated in merchant.php). */
    if (isset($_SESSION['vkyc_guest']) && !empty($_SESSION['vkyc_guest']['application_id'])) {
        return ['type' => 'merchant', 'label' => 'Merchant (link)',
                'app' => (string)$_SESSION['vkyc_guest']['application_id']];
    }
    return null;
}

function vkyc_deny()
{
    if (defined('VKYC_JSON')) { header('Content-Type: application/json'); http_response_code(403); echo json_encode(['ok' => false, 'message' => 'No access']); }
    else { header('Location: ../merchants-list.php'); }
    exit;
}

/* room id generator */
function vkyc_new_room(): string { return 'VK' . date('ymdHis') . strtoupper(bin2hex(random_bytes(3))); }

/* local storage dirs (switch to S3 later) */
function vkyc_dir(string $sub): string {
    $d = __DIR__ . '/' . $sub;
    if (!is_dir($d)) @mkdir($d, 0777, true);
    @chmod($d, 0777);
    return $d;
}

/* KMS-aware decrypt for showing merchant info on the agent screen */
if (!function_exists('vkyc_decrypt')) {
    function vkyc_decrypt($val): string {
        if (!is_string($val) || $val === '') return (string)$val;
        global $kmsClient;
        $raw = base64_decode($val, true);
        if ($raw === false || ($raw[0] ?? '') !== '{') return $val;
        $d = json_decode($raw, true);
        if (!is_array($d) || !isset($d['key'],$d['ciphertext'],$d['iv'],$d['tag'])) return $val;
        if (!$kmsClient) return '';
        try { $r = $kmsClient->decrypt(['CiphertextBlob' => base64_decode($d['key'])]);
            $o = openssl_decrypt(base64_decode($d['ciphertext']),'aes-256-gcm',$r['Plaintext'],OPENSSL_RAW_DATA,base64_decode($d['iv']),base64_decode($d['tag']));
            return $o === false ? '' : $o; } catch (\Throwable $e) { return ''; }
    }
}

/* verify the actor is allowed in this room; returns session row or null */
function vkyc_session(mysqli $mysqli, string $roomId): ?array
{
    if ($roomId === '') return null;
    $st = $mysqli->prepare("SELECT * FROM vkyc_sessions WHERE room_id = ? LIMIT 1");
    $st->bind_param('s', $roomId); $st->execute();
    $row = $st->get_result()->fetch_assoc(); $st->close();
    return $row ?: null;
}
