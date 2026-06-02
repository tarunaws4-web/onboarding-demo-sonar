<?php
/**
 * ============================================================================
 *  Secondary-bank endpoint — admin-side flows for an approved merchant.
 *
 *  POST  action=save     fields=… reason   → saves draft secondary bank
 *  POST  action=verify                     → runs verify (stub penny-drop)
 *  POST  action=continue                   → final-continue, locks edits
 *  POST  action=unlock                     → admin unlocks for re-edit
 *  POST  action=eject    target=1|2  reason=…  → flip eject yes/no + reason
 *  POST  action=fetch                      → returns current row + lock state
 *
 *  Every mutating action is audit-logged. All bank PII is KMS-encrypted.
 *  Feature is double-gated:
 *      1. setting `secondary_bank_enabled` must be ON
 *      2. caller must have perm `act_secondary_bank`
 * ============================================================================ */

session_start();
header('Content-Type: application/json');
header('Cache-Control: no-store, no-cache, must-revalidate');

/* ── Hard error envelope: no matter what blows up downstream, the client
   gets a clean JSON body instead of an empty 500. ─────────────────────── */
ini_set('display_errors', '0');
error_reporting(E_ALL);
$__sb_done = false;
set_error_handler(function ($severity, $message, $file, $line) {
    if (!(error_reporting() & $severity)) return false;
    throw new \ErrorException($message, 0, $severity, $file, $line);
});
register_shutdown_function(function () {
    global $__sb_done;
    if ($__sb_done) return;
    $e = error_get_last();
    if ($e && in_array($e['type'], [E_ERROR, E_CORE_ERROR, E_COMPILE_ERROR, E_PARSE, E_USER_ERROR], true)) {
        if (!headers_sent()) {
            http_response_code(500);
            header('Content-Type: application/json');
        }
        echo json_encode([
            'status'  => 'error',
            'message' => 'Server fatal: ' . $e['message'],
            'where'   => basename($e['file']) . ':' . $e['line'],
        ]);
    }
});

try {

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../auth/kms/kms_config.php';
require_once __DIR__ . '/../auth/kms/kms_helper.php';
require_once __DIR__ . '/../audit/audit_helper.php';
require_once __DIR__ . '/../lib/permissions_helper.php';
require_once __DIR__ . '/../lib/settings_helper.php';
require_once __DIR__ . '/../lib/secondary_bank_helper.php';
require_once __DIR__ . '/../lib/pg_push_helper.php';
perm_ensure_schema();
sb_ensure_columns($mysqli);

/* one-shot schema verify — if any secondary-bank column is missing the prepare()
   below would return false and crash silently. Force-recheck even if the
   per-session memo says we're done (cheap: 1 SHOW COLUMNS). */
$__needCols = ['banknameadn','accountnameadn','bank_locked_adn','bank_reason_adn','bank_added_by_adn','bank_added_at_adn'];
foreach ($__needCols as $__c) {
    $__r = @mysqli_query($mysqli, "SHOW COLUMNS FROM business_applications LIKE '$__c'");
    if (!$__r || mysqli_num_rows($__r) === 0) {
        if ($__r) mysqli_free_result($__r);
        unset($_SESSION['__sb_cols_ok']);
        sb_ensure_columns($mysqli);
        break;
    }
    if ($__r) mysqli_free_result($__r);
}

/* ----- gate ----- */
if (!isset($_SESSION['user']) || !is_array($_SESSION['user'])) {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit;
}
if (!sb_is_enabled()) {
    echo json_encode(['status' => 'error', 'message' => 'Secondary bank feature is disabled by admin (Settings → Security).']);
    exit;
}
if (!has_perm('act_secondary_bank')) {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => "You don't have permission to manage secondary bank accounts."]);
    exit;
}

$adminEmail     = strtolower(trim((string)($_SESSION['user']['email'] ?? 'unknown')));
$action         = strtolower(trim((string)($_POST['action'] ?? '')));
$application_id = trim((string)($_POST['application_id'] ?? ''));

if ($application_id === '') {
    echo json_encode(['status' => 'error', 'message' => 'application_id required']);
    exit;
}

/* helper — safe-decrypt (passes plain through). */
function sb_dec($val) {
    if ($val === null || $val === '') return '';
    if (!is_string($val))             return $val;
    global $kmsClient;
    $decoded = json_decode(base64_decode($val), true);
    if (!is_array($decoded) || !isset($decoded['key'])) return $val;
    try {
        $r = $kmsClient->decrypt(['CiphertextBlob' => base64_decode($decoded['key'])]);
        $out = openssl_decrypt(
            base64_decode($decoded['ciphertext']), 'aes-256-gcm', $r['Plaintext'],
            OPENSSL_RAW_DATA, base64_decode($decoded['iv']), base64_decode($decoded['tag'])
        );
        return ($out === false) ? '' : $out;
    } catch (\Throwable $e) { return ''; }
}

/* ─── ACTION: fetch (read current state for modal pre-populate) ─── */
if ($action === 'fetch') {
    /* chequefileadn lives on business_documents (sits next to every other
       *_file column). LEFT JOIN keeps it optional — first save will create
       the documents row separately. */
    $st = $mysqli->prepare("
        SELECT
            ba.banknameadn, ba.branchnameadn, ba.accountnumberadn, ba.ifsccodeadn,
            ba.accounttypeadn, ba.accountnameadn, ba.bankverificationadn,
            ba.bank_reason_adn, ba.bank_added_at_adn, ba.bank_added_by_adn,
            ba.bank_verify_at_adn, ba.bank_verify_resp_adn, ba.bank_locked_adn,
            ba.bankejectadn, ba.bank_eject_r2,
            ba.bankeject, ba.bank_eject_r1,
            bd.chequefileadn
        FROM business_applications ba
        LEFT JOIN business_documents bd ON bd.application_id = ba.id
        WHERE ba.id = ? LIMIT 1
    ");
    if (!$st) { echo json_encode(['status' => 'error', 'message' => 'DB prep failed']); exit; }
    $st->bind_param("s", $application_id);
    $st->execute();
    $r = $st->get_result()->fetch_assoc();
    $st->close();
    if (!$r) { echo json_encode(['status' => 'error', 'message' => 'Application not found']); exit; }

    /* decrypt friendly text fields */
    $decryptable = ['banknameadn','branchnameadn','accountnumberadn','ifsccodeadn',
                    'accounttypeadn','accountnameadn','bank_reason_adn',
                    'bank_eject_r2','bank_eject_r1','chequefileadn'];
    foreach ($decryptable as $k) {
        if (isset($r[$k])) $r[$k] = sb_dec($r[$k]);
    }
    echo json_encode([
        'status'  => 'success',
        'locked'  => strtolower(trim((string)($r['bank_locked_adn'] ?? ''))) === 'yes',
        'data'    => $r,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/* ─── ACTION: save (draft / pre-verify save) ─── */
if ($action === 'save' || $action === 'continue') {

    /* Lock check (only admin can write while locked, and only via 'unlock' first) */
    if (sb_is_locked($mysqli, $application_id)) {
        echo json_encode(['status' => 'error', 'message' => 'Secondary bank is locked. Ask an admin to unlock before editing.']);
        exit;
    }

    $accountname   = strtoupper(trim((string)($_POST['accountname']   ?? '')));
    $accountnumber = trim((string)($_POST['accountnumber'] ?? ''));
    $ifsccode      = strtoupper(trim((string)($_POST['ifsccode']      ?? '')));
    $bankname      = strtoupper(trim((string)($_POST['bankname']      ?? '')));
    $branchname    = strtoupper(trim((string)($_POST['branchname']    ?? '')));
    $accounttype   = trim((string)($_POST['accounttype']   ?? ''));
    $reason        = trim((string)($_POST['reason']        ?? ''));

    /* validation */
    $errors = [];
    if ($reason === '' || strlen($reason) < 6)            $errors[] = 'Reason required (min 6 chars)';
    if ($accountname === '' || strlen($accountname) < 3)  $errors[] = 'Account holder name too short';
    if (!preg_match('/^[0-9]{9,18}$/', $accountnumber))    $errors[] = 'Account number must be 9–18 digits';
    if (!preg_match('/^[A-Z]{4}0[A-Z0-9]{6}$/', $ifsccode)) $errors[] = 'Invalid IFSC code';
    if ($bankname === '')                                  $errors[] = 'Bank name required';
    if ($branchname === '')                                $errors[] = 'Branch name required';
    if (!in_array($accounttype, ['Saving Account','Current Account'], true)) $errors[] = 'Account type';

    if (!empty($errors)) {
        echo json_encode(['status' => 'error', 'message' => 'Validation: ' . implode(', ', $errors)]);
        exit;
    }

    /* encrypt */
    $encName   = encryptData($accountname);
    $encNumber = encryptData($accountnumber);
    $encIfsc   = encryptData($ifsccode);
    $encBank   = encryptData($bankname);
    $encBranch = encryptData($branchname);
    $encType   = encryptData($accounttype);
    $encReason = encryptData($reason);
    $newStatus = ($action === 'continue') ? 'In Review' : 'Pending';
    $lockFlag  = ($action === 'continue') ? 'yes' : 'no';

    /* fetch existing for audit before */
    $oldRow = [];
    $st0 = $mysqli->prepare("SELECT banknameadn, accountnumberadn, ifsccodeadn, bankverificationadn, bank_locked_adn FROM business_applications WHERE id = ? LIMIT 1");
    if ($st0) {
        $st0->bind_param("s", $application_id);
        $st0->execute();
        $oldRow = $st0->get_result()->fetch_assoc() ?: [];
        $st0->close();
    }
    if (empty($oldRow)) {
        echo json_encode(['status' => 'error', 'message' => 'Application not found']);
        exit;
    }

    /* is this the first time secondary is being added? — keep bank_added_* immutable */
    $isFirstAdd = empty($oldRow['banknameadn']);

    if ($isFirstAdd) {
        $sql = "UPDATE business_applications SET
                  accountnameadn=?, accountnumberadn=?, ifsccodeadn=?,
                  banknameadn=?, branchnameadn=?, accounttypeadn=?,
                  bank_reason_adn=?, bankverificationadn=?, bank_locked_adn=?,
                  bank_added_at_adn=NOW(), bank_added_by_adn=?
                WHERE id = ? LIMIT 1";
        $u = $mysqli->prepare($sql);
        if (!$u) {
            echo json_encode(['status' => 'error', 'message' => 'DB prepare failed (firstAdd): ' . $mysqli->error]);
            $__sb_done = true; exit;
        }
        $u->bind_param("sssssssssss",
            $encName, $encNumber, $encIfsc,
            $encBank, $encBranch, $encType,
            $encReason, $newStatus, $lockFlag,
            $adminEmail, $application_id);
    } else {
        $sql = "UPDATE business_applications SET
                  accountnameadn=?, accountnumberadn=?, ifsccodeadn=?,
                  banknameadn=?, branchnameadn=?, accounttypeadn=?,
                  bank_reason_adn=?, bankverificationadn=?, bank_locked_adn=?
                WHERE id = ? LIMIT 1";
        $u = $mysqli->prepare($sql);
        if (!$u) {
            echo json_encode(['status' => 'error', 'message' => 'DB prepare failed (edit): ' . $mysqli->error]);
            $__sb_done = true; exit;
        }
        $u->bind_param("ssssssssss",
            $encName, $encNumber, $encIfsc,
            $encBank, $encBranch, $encType,
            $encReason, $newStatus, $lockFlag,
            $application_id);
    }
    if (!$u->execute()) {
        $err = $u->error;
        $u->close();
        echo json_encode(['status' => 'error', 'message' => 'Save failed: ' . $err]);
        $__sb_done = true; exit;
    }
    $u->close();

    try {
        createAuditLog($mysqli, $application_id, $adminEmail,
            ($action === 'continue') ? 'SECONDARY_BANK_FINAL_CONTINUE' : 'SECONDARY_BANK_DRAFT_SAVE',
            'business_applications', $application_id,
            json_encode([
                'reason'    => $reason,
                'masked_no' => substr($accountnumber, 0, 4) . '••••' . substr($accountnumber, -4),
                'ifsc'      => $ifsccode,
                'bank'      => $bankname,
                'status'    => $newStatus,
                'locked'    => $lockFlag,
                'first_add' => $isFirstAdd,
            ], JSON_UNESCAPED_UNICODE),
            ''
        );
    } catch (\Throwable $e) { error_log('[sb save audit] ' . $e->getMessage()); }

    echo json_encode([
        'status' => 'success',
        'message' => ($action === 'continue')
            ? 'Saved and locked. Admin unlock required to re-edit.'
            : 'Draft saved. You can run Verify next.',
        'locked' => ($lockFlag === 'yes'),
        'status_value' => $newStatus,
    ]);
    exit;
}

/* ─── ACTION: verify (stub penny-drop, captures full response) ─── */
if ($action === 'verify') {

    if (sb_is_locked($mysqli, $application_id)) {
        echo json_encode(['status' => 'error', 'message' => 'Locked. Unlock first to re-verify.']);
        exit;
    }

    /* pull current secondary fields */
    $st = $mysqli->prepare("SELECT accountnumberadn, ifsccodeadn, banknameadn, accountnameadn FROM business_applications WHERE id = ? LIMIT 1");
    if (!$st) { echo json_encode(['status' => 'error', 'message' => 'DB prep']); exit; }
    $st->bind_param("s", $application_id);
    $st->execute();
    $row = $st->get_result()->fetch_assoc();
    $st->close();
    if (!$row || empty($row['accountnumberadn'])) {
        echo json_encode(['status' => 'error', 'message' => 'Save secondary bank details first.']);
        exit;
    }
    $accountnumber = sb_dec($row['accountnumberadn']);
    $ifsccode      = sb_dec($row['ifsccodeadn']);
    $bankname      = sb_dec($row['banknameadn']);
    $accountname   = sb_dec($row['accountnameadn']);

    /* === STUB penny-drop — replace with real API call. Same pattern as verify_bank.php. === */
    $startedAt  = microtime(true);
    $isVerified = false;     /* stub default: fail → forces cheque upload */
    $apiBody    = [
        'account_number' => $accountnumber,
        'ifsc'           => $ifsccode,
        'name'           => $accountname,
    ];
    $apiCode    = 200;
    $apiBodyResp = json_encode([
        'status'              => $isVerified ? 'success' : 'failed',
        'message'             => $isVerified ? 'Account verified' : 'Stub verifier — upload cancelled cheque #2 to proceed',
        'account_holder_name' => $accountname,
        'matched'             => $isVerified,
    ]);
    $durSec     = round(microtime(true) - $startedAt, 3);
    $parsed     = json_decode($apiBodyResp, true);

    $newStatus = $isVerified ? 'Verified' : 'Failed';

    /* Full blob (same shape as pg_build_full_blob) */
    $blob = pg_build_full_blob(
        $apiCode, '', $durSec,
        '(stub) penny-drop secondary',
        'application/json',
        [],
        (string) $apiBodyResp,
        $parsed
    );

    $up = $mysqli->prepare("
        UPDATE business_applications
           SET bankverificationadn = ?,
               bank_verify_resp_adn = ?,
               bank_verify_at_adn   = NOW()
         WHERE id = ? LIMIT 1
    ");
    if (!$up) { echo json_encode(['status' => 'error', 'message' => 'DB prep failed']); exit; }
    $up->bind_param("sss", $newStatus, $blob, $application_id);
    $up->execute();
    $up->close();

    try {
        createAuditLog($mysqli, $application_id, $adminEmail,
            'SECONDARY_BANK_VERIFY',
            'business_applications', $application_id,
            json_encode(['status' => $newStatus, 'duration_s' => $durSec], JSON_UNESCAPED_UNICODE),
            ''
        );
    } catch (\Throwable $e) { error_log('[sb verify audit] ' . $e->getMessage()); }

    echo json_encode([
        'status'         => 'success',
        'verified'       => $isVerified,
        'status_value'   => $newStatus,
        'message'        => $isVerified ? 'Verified successfully.' : 'Verification failed. Upload cancelled cheque #2 to proceed.',
        'saved_response' => $blob,
        'duration_s'     => $durSec,
    ]);
    exit;
}

/* ─── ACTION: unlock (admin reopens for re-edit) ─── */
if ($action === 'unlock') {
    /* Only ADMIN role can unlock — non-admins denied even with perm */
    if (!is_admin_session()) {
        http_response_code(403);
        echo json_encode(['status' => 'error', 'message' => 'Only admins can unlock secondary bank for re-edit.']);
        exit;
    }
    $note = trim((string)($_POST['note'] ?? ''));
    $no   = 'no';
    $up   = $mysqli->prepare("UPDATE business_applications SET bank_locked_adn = ? WHERE id = ? LIMIT 1");
    $up->bind_param("ss", $no, $application_id);
    $up->execute();
    $up->close();

    try {
        createAuditLog($mysqli, $application_id, $adminEmail,
            'SECONDARY_BANK_UNLOCK', 'business_applications', $application_id,
            json_encode(['note' => $note], JSON_UNESCAPED_UNICODE), ''
        );
    } catch (\Throwable $e) { error_log('[sb unlock] ' . $e->getMessage()); }

    echo json_encode(['status' => 'success', 'message' => 'Unlocked.']);
    exit;
}

/* ─── ACTION: eject (flip yes/no on primary or secondary + reason) ─── */
if ($action === 'eject') {
    if (!is_admin_session()) {
        http_response_code(403);
        echo json_encode(['status' => 'error', 'message' => 'Only admins can eject a bank account.']);
        exit;
    }
    $target = (string)($_POST['target'] ?? '');
    $flag   = strtolower(trim((string)($_POST['flag'] ?? 'yes')));    /* yes / no */
    $reason = trim((string)($_POST['reason'] ?? ''));
    if (!in_array($target, ['1','2'], true)) {
        echo json_encode(['status' => 'error', 'message' => 'target must be 1 (primary) or 2 (secondary)']);
        exit;
    }
    if (!in_array($flag, ['yes','no'], true)) $flag = 'yes';
    if ($flag === 'yes' && strlen($reason) < 6) {
        echo json_encode(['status' => 'error', 'message' => 'Eject reason required (min 6 chars)']);
        exit;
    }
    $encReason = $reason === '' ? null : encryptData($reason);

    if ($target === '1') {
        $sql = "UPDATE business_applications SET bankeject = ?, bank_eject_r1 = ? WHERE id = ? LIMIT 1";
    } else {
        $sql = "UPDATE business_applications SET bankejectadn = ?, bank_eject_r2 = ? WHERE id = ? LIMIT 1";
    }
    $u = $mysqli->prepare($sql);
    $u->bind_param("sss", $flag, $encReason, $application_id);
    $u->execute();
    $u->close();

    try {
        createAuditLog($mysqli, $application_id, $adminEmail,
            'BANK_EJECT_TOGGLE', 'business_applications', $application_id,
            json_encode(['target' => $target, 'flag' => $flag, 'reason' => $reason], JSON_UNESCAPED_UNICODE), ''
        );
    } catch (\Throwable $e) { error_log('[sb eject] ' . $e->getMessage()); }

    echo json_encode(['status' => 'success', 'message' => 'Eject flag updated.']);
    exit;
}

echo json_encode(['status' => 'error', 'message' => 'Unknown action']);
$__sb_done = true;

} catch (\Throwable $e) {
    $__sb_done = true;
    if (!headers_sent()) { http_response_code(500); header('Content-Type: application/json'); }
    echo json_encode([
        'status'  => 'error',
        'message' => 'Server error: ' . $e->getMessage(),
        'where'   => basename($e->getFile()) . ':' . $e->getLine(),
    ]);
}
