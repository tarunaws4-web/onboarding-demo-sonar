<?php
/**
 * ============================================================================
 *  Channel partner — sub-merchant panel data (merchant-side).
 *
 *  Used by merchants/dashboard.php so a CHANNEL PARTNER merchant can view its
 *  own sub-merchants, each sub-merchant's full info, and (if the sub-merchant
 *  has an application) that application's dashboard.
 *
 *  Auth: a logged-in MERCHANT session that is itself a channel
 *  (merchant_info.is_channel = 1). Every target row must belong to this
 *  channel (parent_channel_id === caller's merchant_id) — no cross-channel.
 *
 *  Actions (GET/POST `action`):
 *    list                 → this channel's sub-merchants
 *    info  &mid=<id>       → one sub-merchant's full merchant_info
 *    app   &app_id=<id>    → one sub-merchant's application dashboard
 * ============================================================================ */

session_start();
header('Content-Type: application/json');
header('Cache-Control: no-store');

/* keep JSON clean — never let a notice/warning corrupt the body; surface fatals as JSON */
ini_set('display_errors', '0');
error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING & ~E_DEPRECATED);
register_shutdown_function(function () {
    $e = error_get_last();
    if ($e && in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        if (!headers_sent()) header('Content-Type: application/json');
        echo json_encode(['status' => 'error', 'message' => 'Server error: ' . $e['message']]);
    }
});

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../auth/kms/kms_config.php';
require_once __DIR__ . '/../auth/kms/kms_helper.php';   /* so chc_safe_encrypt uses the standard envelope (login-compatible) */
require_once __DIR__ . '/../lib/channel_helper.php';
require_once __DIR__ . '/../lib/settings_helper.php';
@require_once __DIR__ . '/../audit/audit_helper.php';

/* channel-partner view settings */
$cpOn = function ($k) { return setting_is_on($k); };   // default off if unknown
/* treat unknown/legacy as ON so nothing silently disappears before admin configures */
$cp = function ($k) {
    $v = strtolower(trim((string) setting($k, 'on')));
    return $v === '' ? true : ($v === 'on');
};

/* ── auth: merchant session + must be a channel ── */
if (empty($_SESSION['merchant_info']) || empty($_SESSION['merchant_info']['merchant_id'])) {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']); exit;
}
$callerMid = (int) $_SESSION['merchant_info']['merchant_id'];

$me = chc_fetch_merchant_row($mysqli, $callerMid);
if (!$me || (int)($me['is_channel'] ?? 0) !== 1) {
    echo json_encode(['status' => 'error', 'message' => 'Not a channel partner']); exit;
}
/* master switch — admin can disable sub-merchant viewing entirely */
if (!$cp('cp_view_submerchants')) {
    echo json_encode(['status' => 'error', 'message' => 'Sub-merchant view is disabled by admin']); exit;
}
/* per-channel allow — admin must explicitly enable THIS channel partner */
@mysqli_query($mysqli, "ALTER TABLE merchant_info ADD COLUMN cp_submerchant_allowed TINYINT(1) NOT NULL DEFAULT 0");
@mysqli_query($mysqli, "ALTER TABLE merchant_info ADD COLUMN onboard_reason TEXT NULL");
if ((int)($me['cp_submerchant_allowed'] ?? 0) !== 1) {
    echo json_encode(['status' => 'error', 'message' => 'Sub-merchant access is not enabled for your account yet. Please contact the admin.']); exit;
}

$dec = function ($v) { try { return trim((string) chc_safe_decrypt((string)($v ?? ''))); } catch (\Throwable $e) { return ''; } };
$action = $_GET['action'] ?? $_POST['action'] ?? 'list';

/* ───────────────────────── ADD SUB-MERCHANT (no-OTP) ───────────────────────── */
if ($action === 'add') {
    if (!$cp('cp_allow_add_submerchant')) { echo json_encode(['status' => 'error', 'message' => 'Adding sub-merchants is currently disabled.']); exit; }
    @mysqli_query($mysqli, "ALTER TABLE merchant_info ADD COLUMN created_by_name TEXT NULL");
    @mysqli_query($mysqli, "ALTER TABLE merchant_info ADD COLUMN created_by_email TEXT NULL");
    @mysqli_query($mysqli, "ALTER TABLE merchant_info ADD COLUMN onboard_reason TEXT NULL");

    $channelCode = trim((string)($me['channel_code'] ?? ''));
    if ($channelCode === '') { echo json_encode(['status' => 'error', 'message' => 'Your channel code is missing.']); exit; }

    $name     = trim((string)($_POST['name'] ?? ''));
    $email    = strtolower(trim((string)($_POST['email'] ?? '')));
    $phone    = trim((string)($_POST['phone'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    $reason   = trim((string)($_POST['reason'] ?? ''));

    if ($name === '' || $email === '' || $phone === '' || $password === '') { echo json_encode(['status' => 'error', 'message' => 'All fields are required.']); exit; }
    if (strlen($name) < 3 || !preg_match('/[a-zA-Z]/', $name) || preg_match('/[^a-zA-Z ]/', $name)) { echo json_encode(['status' => 'error', 'message' => 'Name must be 3+ characters, alphabets & spaces only.']); exit; }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { echo json_encode(['status' => 'error', 'message' => 'Please enter a valid email address.']); exit; }
    if (!preg_match('/^[6-9]\d{9}$/', $phone)) { echo json_encode(['status' => 'error', 'message' => 'Enter a valid 10-digit mobile number (starts 6-9).']); exit; }
    if (strlen($password) < 12 || !preg_match('/[A-Z]/', $password) || !preg_match('/[0-9]/', $password) || !preg_match('/[!@#$%^&*(),.?":{}|<>]/', $password)) { echo json_encode(['status' => 'error', 'message' => 'Password needs 12+ chars incl. an uppercase letter, a number and a special character.']); exit; }
    if (mb_strlen($reason) < 3) { echo json_encode(['status' => 'error', 'message' => 'Please add a reason to onboard.']); exit; }
    if (mb_strlen($reason) > 1000) $reason = mb_substr($reason, 0, 1000);

    $kmsId     = $_ENV['AWS_KMS_KEY_ID'] ?? '';
    $emailHash = hash_hmac('sha256', $email, $kmsId);
    $phoneHash = hash_hmac('sha256', $phone, $kmsId);

    if ($st = $mysqli->prepare("SELECT merchant_id FROM merchant_info WHERE email_hash = ? OR phone_hash = ? LIMIT 1")) {
        $st->bind_param('ss', $emailHash, $phoneHash); $st->execute(); $st->store_result();
        $dupExists = $st->num_rows > 0; $st->close();
        if ($dupExists) { echo json_encode(['status' => 'error', 'message' => 'This email or phone is already registered.']); exit; }
    }
    $phoneDigits = preg_replace('/\D/', '', $phone);
    if ($res = @mysqli_query($mysqli, "SELECT personalemail, number FROM business_applications ORDER BY id DESC LIMIT 150")) {
        while ($r = mysqli_fetch_assoc($res)) {
            if (!empty($r['personalemail']) && strtolower($dec($r['personalemail'])) === $email) { mysqli_free_result($res); echo json_encode(['status' => 'error', 'message' => 'This email or phone is already registered.']); exit; }
            if (!empty($r['number']) && preg_replace('/\D/', '', $dec($r['number'])) === $phoneDigits) { mysqli_free_result($res); echo json_encode(['status' => 'error', 'message' => 'This email or phone is already registered.']); exit; }
        }
        mysqli_free_result($res);
    }

    /* dup #3: users (staff/admin) — small table, decrypt-scan */
    if ($res = @mysqli_query($mysqli, "SELECT email FROM users")) {
        while ($r = mysqli_fetch_assoc($res)) {
            if (!empty($r['email']) && strtolower($dec($r['email'])) === $email) { mysqli_free_result($res); echo json_encode(['status' => 'error', 'message' => 'This email or phone is already registered.']); exit; }
        }
        mysqli_free_result($res);
    }

    $cpName = $dec($me['username']); if ($cpName === '') $cpName = (string)($me['channel_display_name'] ?? 'Channel Partner');
    $cpEmail = strtolower($dec($me['email']));

    $uName = chc_safe_encrypt($name);
    $uEmail = chc_safe_encrypt($email);
    $uPhone = chc_safe_encrypt($phone);
    $uPass = chc_safe_encrypt($password);
    $uByNm = chc_safe_encrypt($cpName !== '' ? $cpName : 'Channel Partner');
    $uByEm = chc_safe_encrypt($cpEmail !== '' ? $cpEmail : 'channel');
    $uReason = chc_safe_encrypt($reason);

    $ins = $mysqli->prepare("INSERT INTO merchant_info(username,email,phone,password,email_hash,phone_hash,created_by_name,created_by_email,onboard_reason) VALUES(?,?,?,?,?,?,?,?,?)");
    if (!$ins) { echo json_encode(['status' => 'error', 'message' => 'DB error: ' . $mysqli->error]); exit; }
    $ins->bind_param('sssssssss', $uName, $uEmail, $uPhone, $uPass, $emailHash, $phoneHash, $uByNm, $uByEm, $uReason);
    if (!$ins->execute()) { $insErr = $ins->error; $ins->close(); echo json_encode(['status' => 'error', 'message' => 'Could not create merchant: ' . $insErr]); exit; }
    $newMid = (int)$mysqli->insert_id; $ins->close();

    $linkMsg = '';
    $lookup = chc_lookup($mysqli, $channelCode);
    if (!empty($lookup['ok'])) {
        $lr = chc_link_at_register($mysqli, $newMid, (int)$lookup['channel_id'], $channelCode, ($cpEmail ?: ('mid:' . $callerMid)));
        $linkMsg = $lr['message'] ?? '';
    }
    if (function_exists('createAuditLog')) {
        try { createAuditLog($mysqli, 'MID_' . $newMid, ($cpEmail ?: ('channel:' . $callerMid)), 'SUBMERCHANT_ADDED_BY_CHANNEL', 'merchant_info', 'merchant_id', '', $name . ' (' . $email . ') under ' . $channelCode); } catch (\Throwable $e) {}
    }
    echo json_encode(['status' => 'success', 'message' => 'Sub-merchant added successfully.', 'merchant_id' => $newMid, 'channel_code' => $channelCode, 'link' => $linkMsg]); exit;
}

/* ───────────────────────── LIST ───────────────────────── */
if ($action === 'list') {
  $out = [];
  try {
    $st = $mysqli->prepare("
        SELECT mi.merchant_id, mi.username, mi.email, mi.phone, mi.application_id,
               mi.is_channel, mi.channel_code, mi.merchant_create_pg, mi.onboard_reason,
               ba.status AS app_status, ba.businessname AS biz, ba.created_at AS app_created,
               s.status AS sess_status, s.ip_address AS sess_ip, s.location AS sess_loc,
               s.device AS sess_dev, s.last_activity AS sess_last
          FROM merchant_info mi
          LEFT JOIN user_sessions s ON s.id = (
                SELECT id FROM user_sessions WHERE merchant_id = mi.merchant_id
              ORDER BY last_activity DESC LIMIT 1)
          LEFT JOIN business_applications ba ON ba.id = mi.application_id
         WHERE mi.parent_channel_id = ?
      ORDER BY mi.merchant_id DESC");
    if ($st) {
        $st->bind_param("i", $callerMid);
        $st->execute();
        $res = $st->get_result();
        while ($r = $res->fetch_assoc()) {
            $sStat = strtolower(trim((string)($r['sess_status'] ?? '')));
            $last  = $r['sess_last'] ?? null;
            /* stale active → treat as idle */
            $isActive = ($sStat === 'active' && $last && (time() - strtotime($last)) < 1800);
            $out[] = [
                'merchant_id'    => (int)$r['merchant_id'],
                'name'           => $dec($r['username']),
                'email'          => $cp('cp_m_email') ? $dec($r['email']) : '',
                'phone'          => $cp('cp_m_phone') ? $dec($r['phone']) : '',
                'application_id' => $cp('cp_m_application_id') ? (string)($r['application_id'] ?? '') : '',
                'is_channel'     => (int)($r['is_channel'] ?? 0) === 1,
                'channel_code'   => $cp('cp_m_channel_code') ? (string)($r['channel_code'] ?? '') : '',
                'business'       => chc_clean_name($dec($r['biz'])),
                'app_status'     => (string)($r['app_status'] ?? ''),
                'pg_status'      => $cp('cp_m_pg') ? strtolower(trim((string)($r['merchant_create_pg'] ?? ''))) : '',
                'sess'           => $sStat === '' ? 'never' : ($isActive ? 'active' : ($sStat === 'active' ? 'idle' : $sStat)),
                'ip'             => $cp('cp_m_ip') ? (string)($r['sess_ip'] ?? '') : '',
                'location'       => $cp('cp_m_location') ? (string)($r['sess_loc'] ?? '') : '',
                'device'         => $cp('cp_m_device') ? (string)($r['sess_dev'] ?? '') : '',
                'last_active'    => $cp('cp_m_last_active') && $last ? date('d M, h:i A', strtotime($last)) : '',
                'created_at'     => !empty($r['app_created']) ? date('d M Y', strtotime($r['app_created'])) : '',
                'reason'         => $dec($r['onboard_reason']),
            ];
        }
        $st->close();
    }
    /* which columns the channel may see — used by the table to hide whole columns */
    $fields = [
        'application_id' => $cp('cp_m_application_id'),
        'pg'             => $cp('cp_m_pg'),
        'device'         => $cp('cp_m_device'),
        'location'       => $cp('cp_m_location'),
        'ip'             => $cp('cp_m_ip'),
    ];
    echo json_encode(['status' => 'success', 'count' => count($out), 'rows' => $out, 'fields' => $fields], JSON_UNESCAPED_UNICODE);
    exit;
  } catch (\Throwable $e) {
    if (!headers_sent()) { http_response_code(200); header('Content-Type: application/json'); }
    echo json_encode(['status' => 'success', 'count' => count($out), 'rows' => $out, 'fields' => [], 'note' => 'partial: ' . $e->getMessage()]);
    exit;
  }
}

/* ───────────────────────── INFO (one sub-merchant) ───────────────────────── */
if ($action === 'info') {
    $mid = (int)($_GET['mid'] ?? $_POST['mid'] ?? 0);
    $st = $mysqli->prepare("
        SELECT mi.*,
               s.status AS sess_status, s.ip_address AS sess_ip, s.location AS sess_loc,
               s.device AS sess_dev, s.last_activity AS sess_last
          FROM merchant_info mi
          LEFT JOIN user_sessions s ON s.id = (
                SELECT id FROM user_sessions WHERE merchant_id = mi.merchant_id
              ORDER BY last_activity DESC LIMIT 1)
         WHERE mi.merchant_id = ? AND mi.parent_channel_id = ? LIMIT 1");
    $st->bind_param("ii", $mid, $callerMid);
    $st->execute();
    $row = $st->get_result()->fetch_assoc();
    $st->close();
    if (!$row) { echo json_encode(['status' => 'error', 'message' => 'Sub-merchant not found']); exit; }

    $blocked = strtolower((string)($row['merchant_blocked'] ?? '')) === 'yes';
    $sStat   = strtolower(trim((string)($row['sess_status'] ?? '')));
    $last    = $row['sess_last'] ?? null;
    $isActive= ($sStat === 'active' && $last && (time() - strtotime($last)) < 1800);
    $sessTxt = $sStat === '' ? 'Never' : ($isActive ? 'Active' : ($sStat === 'active' ? 'Idle' : ucwords(str_replace('_',' ',$sStat))));

    $account = ['Username' => $dec($row['username'] ?? '')];   /* name always shown */
    if ($cp('cp_m_merchant_id'))    $account['Merchant ID']    = (string)$row['merchant_id'];
    if ($cp('cp_m_email'))          $account['Email']          = $dec($row['email'] ?? '');
    if ($cp('cp_m_phone'))          $account['Phone']          = $dec($row['phone'] ?? '');
    if ($cp('cp_m_application_id')) $account['Application ID']  = (string)($row['application_id'] ?? '—');
    if ($cp('cp_m_registered'))     $account['Registered On']  = !empty($row['date']) ? date('d M Y, h:i A', strtotime($row['date'])) : '—';

    $security = [];
    if ($cp('cp_m_channel_code')) $security['Channel Code'] = (string)($row['channel_code'] ?? '') ?: '—';
    $security['Is Channel'] = ((int)($row['is_channel'] ?? 0) === 1) ? 'Yes' : 'No';
    if ($cp('cp_m_ip'))          $security['IP Address']  = (string)($row['sess_ip'] ?? '') ?: '—';
    if ($cp('cp_m_location'))    $security['Location']    = (string)($row['sess_loc'] ?? '') ?: '—';
    if ($cp('cp_m_device'))      $security['Device']      = trim((string)($row['sess_dev'] ?? '')) ?: '—';
    if ($cp('cp_m_last_active')) $security['Last Active'] = $last ? date('d M Y, h:i A', strtotime($last)) : '—';

    $out = [
        'status'      => 'success',
        'name'        => $dec($row['username'] ?? '') ?: ('Merchant #'.$row['merchant_id']),
        'email'       => $dec($row['email'] ?? ''),
        'acct_status' => $blocked ? 'Blocked' : 'Active',
        'sess'        => $sessTxt,
        'pg_status'   => strtolower(trim((string)($row['merchant_create_pg'] ?? ''))),
        'account'     => $account,
        'security'    => $security,
    ];
    if ($cp('cp_m_pg')) {
        $out['pg'] = [
            'PG Create' => (string)($row['merchant_create_pg'] ?? '') ?: '—',
            'Pushed At' => !empty($row['merchant_create_pg_at']) ? date('d M Y, h:i A', strtotime($row['merchant_create_pg_at'])) : '—',
            'Response'  => (string)($row['merchant_create_pg_msg'] ?? '') ?: '—',
        ];
    }
    echo json_encode($out, JSON_UNESCAPED_UNICODE);
    exit;
}

/* ───────────────────────── APPLICATION (dashboard) ───────────────────────── */
if ($action === 'app') {
    $appId = trim((string)($_GET['app_id'] ?? $_POST['app_id'] ?? ''));
    if ($appId === '') { echo json_encode(['status' => 'error', 'message' => 'app_id required']); exit; }

    /* the sub-merchant owning this application must be a child of the caller */
    $ck = $mysqli->prepare("SELECT merchant_id FROM merchant_info WHERE application_id = ? AND parent_channel_id = ? LIMIT 1");
    $ck->bind_param("si", $appId, $callerMid);
    $ck->execute();
    $owns = $ck->get_result()->fetch_assoc();
    $ck->close();
    if (!$owns) { echo json_encode(['status' => 'error', 'message' => 'Not your sub-merchant application']); exit; }

    $st = $mysqli->prepare("SELECT * FROM business_applications WHERE id = ? LIMIT 1");
    $st->bind_param("s", $appId);
    $st->execute();
    $ba = $st->get_result()->fetch_assoc();
    $st->close();
    if (!$ba) { echo json_encode(['status' => 'error', 'message' => 'Application not found']); exit; }

    $g = function ($k) use ($ba, $dec) { return $dec($ba[$k] ?? ''); };

    /* business_documents — which key docs are present */
    $docs = [];
    $dq = $mysqli->prepare("SELECT * FROM business_documents WHERE application_id = ? LIMIT 1");
    $dq->bind_param("s", $appId);
    $dq->execute();
    $docRow = $dq->get_result()->fetch_assoc();
    $dq->close();
    if ($docRow) {
        foreach ($docRow as $k => $v) {
            if ($k === 'application_id' || $k === 'id') continue;
            if (substr($k, -4) === 'file') $docs[$k] = (trim((string)$v) !== '');
        }
    }

    $identity = [];
    if ($cp('cp_a_business'))     $identity['Business Name']  = chc_clean_name($g('businessname'));
    if ($cp('cp_a_entity'))       $identity['Entity Type']    = $g('entity');
    if ($cp('cp_a_signatory'))    $identity['Signatory']      = $g('fullname');
    if ($cp('cp_a_pan'))          $identity['PAN']            = $g('pannumber') ?: $g('pan');
    if ($cp('cp_a_business_pan')) $identity['PAN (business)'] = $g('business_pan_name');
    if ($cp('cp_a_gstin'))        $identity['GSTIN']          = $g('gstin');
    if ($cp('cp_a_address'))      $identity['Operating Addr'] = $g('operatingaddress');

    $resp = [
        'application_id' => $appId,
        'allow_pdf'      => $cp('cp_allow_pdf'),
        'identity'       => $identity,
        'onboarding'     => (int)($ba['onboarding_step'] ?? 0),
        'submitted_at'   => !empty($ba['submitted_at']) && $ba['submitted_at'] !== '0000-00-00 00:00:00'
                         ? date('d M Y, h:i A', strtotime($ba['submitted_at'])) : '',
    ];
    if ($cp('cp_a_bank')) {
        $resp['bank'] = [
            'Account Name'   => $g('accountname'),
            'Account Number' => $g('accountnumber'),
            'IFSC'           => $g('ifsccode'),
            'Bank'           => $g('bankname'),
            'Branch'         => $g('branchname'),
        ];
    }
    if ($cp('cp_a_verify')) {
        $resp['verify'] = [
            'Application' => $g('status'),
            'KYC'         => $g('kycverification'),
            'Documents'   => $g('documentsverification'),
            'Bank'        => $g('bankverification'),
            'Email'       => ((string)$g('email_verified') === '1') ? 'Verified' : 'Pending',
            'Phone'       => ((string)$g('phone_verified') === '1') ? 'Verified' : 'Pending',
            'GST'         => $g('gststatus') ?: $g('gst_verified'),
            'PAN'         => $g('pan_status') ?: $g('pan_confirmation'),
        ];
    }
    if ($cp('cp_a_documents')) $resp['docs'] = $docs;

    echo json_encode(['status' => 'success', 'app' => $resp], JSON_UNESCAPED_UNICODE);
    exit;
}

echo json_encode(['status' => 'error', 'message' => 'Unknown action']);
