<?php
/* ============================================================================
 *  Get full merchant info for admin view popup (excludes password).
 *  Returns decrypted merchant_info row + linked business_applications snapshot
 *  + latest user_sessions row. Admin-only.
 * ============================================================================ */

session_start();
header('Content-Type: application/json');
header('Cache-Control: no-store, no-cache, must-revalidate');

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../auth/kms/kms_config.php';
require_once __DIR__ . '/../auth/kms/kms_helper.php';

if (!isset($_SESSION['user'])) {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit;
}
require_once __DIR__ . '/../lib/permissions_helper.php';
perm_ensure_schema();
if (!has_perm('act_view_merchant_info')) {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => "You don't have permission to view merchant info."]);
    exit;
}

$merchant_id = trim($_POST['merchant_id'] ?? $_GET['merchant_id'] ?? '');
if ($merchant_id === '') {
    echo json_encode(['status' => 'error', 'message' => 'merchant_id required']);
    exit;
}

/* small cached safe-decrypt — same pattern as the rest of the codebase */
function gmi_safe($val) {
    static $kms = [], $cache = [];
    if (is_null($val)) return '';
    if (!is_string($val)) return $val;
    if (isset($cache[$val])) return $cache[$val];
    global $kmsClient;
    $decoded = json_decode(base64_decode($val), true);
    if (!is_array($decoded) || !isset($decoded['key'])) { $cache[$val] = $val; return $val; }
    try {
        $kh = $decoded['key'];
        if (isset($kms[$kh])) $plainKey = $kms[$kh];
        else {
            $r = $kmsClient->decrypt(['CiphertextBlob' => base64_decode($decoded['key'])]);
            $plainKey = $r['Plaintext'];
            $kms[$kh] = $plainKey;
        }
        $p = openssl_decrypt(
            base64_decode($decoded['ciphertext']), 'aes-256-gcm', $plainKey,
            OPENSSL_RAW_DATA, base64_decode($decoded['iv']), base64_decode($decoded['tag'])
        );
        $cache[$val] = $p !== false ? $p : '';
        return $cache[$val];
    } catch (\Throwable $e) { return ''; }
}

/* ensure newer columns exist (safe no-op if already there) */
@mysqli_query($mysqli, "ALTER TABLE merchant_info ADD COLUMN created_by_name TEXT NULL");
@mysqli_query($mysqli, "ALTER TABLE merchant_info ADD COLUMN created_by_email TEXT NULL");
@mysqli_query($mysqli, "ALTER TABLE merchant_info ADD COLUMN onboard_reason TEXT NULL");

/* ============ Merchant row ============ */
$stmt = $mysqli->prepare("
    SELECT merchant_id, application_id, username, email, phone,
           email_hash, phone_hash, date,
           created_by_name, created_by_email, onboard_reason,
           merchant_create_pg, merchant_create_pg_msg, merchant_create_pg_at,
           merchant_blocked, blocked_by_admin, blocked_at, block_reason, unblocked_at,
           failed_login_attempts, login_lockout_until, last_failed_login_at, last_failed_login_ip
      FROM merchant_info
     WHERE merchant_id = ?
     LIMIT 1
");
$stmt->bind_param("s", $merchant_id);
$stmt->execute();
$m = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$m) {
    echo json_encode(['status' => 'error', 'message' => 'Merchant not found']);
    exit;
}

/* decrypt the encrypted fields (password column is NOT selected — never returned) */
$m['username']             = gmi_safe($m['username']);
$m['email']                = gmi_safe($m['email']);
$m['phone']                = gmi_safe($m['phone']);
$m['created_by_name']      = gmi_safe($m['created_by_name'] ?? '');
$m['created_by_email']     = gmi_safe($m['created_by_email'] ?? '');
$m['onboard_reason']       = gmi_safe($m['onboard_reason'] ?? '');
$m['merchant_create_pg_msg'] = gmi_safe($m['merchant_create_pg_msg']);
$m['blocked_by_admin']     = gmi_safe($m['blocked_by_admin']);
$m['block_reason']         = gmi_safe($m['block_reason']);
$m['last_failed_login_ip'] = gmi_safe($m['last_failed_login_ip']);

/* ============ Linked application snapshot ============ */
$app = null;
if (!empty($m['application_id'])) {
    $s2 = $mysqli->prepare("
        SELECT id, businessname, fullname, entity, gstin, pan,
               status, onboarding_step, kycverification, bankverification, documentsverification,
               gst_verified, pan_status, pan_confirmation,
               application_create_pg, application_create_pg_at,
               merchant_on_pg, merchant_on_pg_at,
               rejected_application, rejected_at,
               created_at, submitted_at
          FROM business_applications
         WHERE id = ?
         LIMIT 1
    ");
    $s2->bind_param("s", $m['application_id']);
    $s2->execute();
    $app = $s2->get_result()->fetch_assoc();
    $s2->close();

    if ($app) {
        foreach (['businessname','fullname','entity','gstin','pan','status',
                  'kycverification','bankverification','documentsverification',
                  'gst_verified','pan_status','pan_confirmation'] as $f) {
            $app[$f] = gmi_safe($app[$f] ?? '');
        }
    }
}

/* ============ Latest session ============ */
$session = null;
$s3 = $mysqli->prepare("
    SELECT device, browser, location, ip_address, status, last_activity, created_at
      FROM user_sessions
     WHERE merchant_id = ?
     ORDER BY last_activity DESC, id DESC
     LIMIT 1
");
$s3->bind_param("s", $merchant_id);
$s3->execute();
$session = $s3->get_result()->fetch_assoc();
$s3->close();

/* ============ Reply ============ */
echo json_encode([
    'status'   => 'success',
    'merchant' => $m,
    'application' => $app,
    'last_session' => $session
], JSON_UNESCAPED_UNICODE);
