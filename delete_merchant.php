<?php
session_start();



header('Content-Type: application/json');

require_once 'db.php';
include 'auth/kms/kms_config.php';
include 'auth/kms/kms_helper.php';
include 'audit/audit_helper.php';


ob_start();

/* must be logged-in staff */
if (!isset($_SESSION['user']) || !is_array($_SESSION['user'])) {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit;
}
require_once __DIR__ . '/lib/permissions_helper.php';
perm_ensure_schema();
if (!has_perm('act_delete_merchant')) {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => "You don't have permission to delete merchants."]);
    exit;
}

$merchant_id = trim($_POST['merchant_id'] ?? '');
$password    = trim($_POST['password']    ?? '');

$adminId    = (int)($_SESSION['user']['id']    ?? 0);
$adminEmail = $_SESSION['user']['email']       ?? 'unknown';

if ($merchant_id === '' || $password === '') {
    echo json_encode(['status' => 'error', 'message' => 'Merchant ID and password required']);
    exit;
}

/* verify admin password */
$stmt = $mysqli->prepare("SELECT password FROM users WHERE id = ? LIMIT 1");
$stmt->bind_param("i", $adminId);
$stmt->execute();
$u = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$u || empty($u['password']) || !password_verify($password, $u['password'])) {
    echo json_encode(['status' => 'error', 'message' => 'Incorrect password']);
    exit;
}

/* snapshot merchant_info */
$snapStmt = $mysqli->prepare("SELECT merchant_id, username, email, phone, application_id, date FROM merchant_info WHERE merchant_id = ? LIMIT 1");
$snapStmt->bind_param("s", $merchant_id);
$snapStmt->execute();
$snap = $snapStmt->get_result()->fetch_assoc();
$snapStmt->close();

if (!$snap) {
    echo json_encode(['status' => 'error', 'message' => 'Merchant not found']);
    exit;
}

/* 🚫 CHANNEL GUARD — a channel partner merchant can NEVER be deleted.
   Channel state lives on merchant_info; deleting the row would orphan
   every sub-merchant linked via parent_channel_id. */
$chk = $mysqli->prepare("
    SELECT mi.is_channel,
           (SELECT COUNT(*) FROM merchant_info s WHERE s.parent_channel_id = mi.merchant_id) AS sub_count
      FROM merchant_info mi WHERE mi.merchant_id = ? LIMIT 1
");
if ($chk) {
    $chk->bind_param("s", $merchant_id);
    $chk->execute();
    $chRow = $chk->get_result()->fetch_assoc();
    $chk->close();
    if ($chRow && (int)($chRow['is_channel'] ?? 0) === 1) {
        echo json_encode([
            'status'  => 'error',
            'message' => 'This merchant is a CHANNEL PARTNER (' . (int)$chRow['sub_count'] . ' sub-merchants linked). Channel merchants cannot be deleted. Suspend the channel instead.'
        ]);
        exit;
    }
}

$application_id = $snap['application_id'];

$snapDecoded = [
    'merchant_id'    => $snap['merchant_id'],
    'username'       => $snap['username'],
    'email'          => $snap['email'],
    'phone'          => $snap['phone'],
    'application_id' => $snap['application_id'],
    'created_at'     => $snap['date']
];

$mysqli->begin_transaction();
try {

    /* delete merchant_info */
    $d1 = $mysqli->prepare("DELETE FROM merchant_info WHERE merchant_id = ?");
    $d1->bind_param("s", $merchant_id);
    $d1->execute();
    $d1->close();

    /* delete user_sessions for this merchant */
    $d2 = $mysqli->prepare("DELETE FROM user_sessions WHERE merchant_id = ?");
    $d2->bind_param("s", $merchant_id);
    $d2->execute();
    $d2->close();

    /* mark application as rejected (NOT deleted) + record who deleted */
    if (!empty($application_id)) {
        require_once __DIR__ . '/lib/secondary_bank_helper.php';
        sb_ensure_columns($mysqli);

        $encAdminEmail = encryptData($adminEmail);
        $plainActor    = strtolower(trim($adminEmail));
        $u3 = $mysqli->prepare("
            UPDATE business_applications
            SET rejected_application = 'yes',
                rejected_by_admin    = ?,
                rejected_at          = NOW(),
                deleted_by           = ?,
                deleted_at           = NOW()
            WHERE id = ?
        ");
        $u3->bind_param("sss", $encAdminEmail, $plainActor, $application_id);
        $u3->execute();
        $u3->close();
    }

    /* audit log */
    try {
        createAuditLog(
            $mysqli,
            $application_id ?: ('MERCHANT_' . $merchant_id),
            $adminEmail,
            'MERCHANT_DELETE',
            'merchant_info',
            '__row__',
            json_encode($snapDecoded, JSON_UNESCAPED_UNICODE),
            ''
        );
    } catch (\Throwable $e) {
        error_log('[MERCHANT-DELETE audit] ' . $e->getMessage());
    }

    $mysqli->commit();
    echo json_encode([
        'status'  => 'success',
        'message' => 'Merchant deleted. Application marked as rejected.'
    ]);

} catch (\Throwable $e) {
    $mysqli->rollback();
    /* F-66: never leak the underlying exception to the client */
    error_log('[delete_merchant] ' . $e->getMessage());
    echo json_encode(['status' => 'error', 'message' => 'Delete failed. Please try again.']);
}
