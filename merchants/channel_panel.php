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
require_once __DIR__ . '/../lib/channel_helper.php';
require_once __DIR__ . '/../lib/settings_helper.php';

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
if ((int)($me['cp_submerchant_allowed'] ?? 0) !== 1) {
    echo json_encode(['status' => 'error', 'message' => 'Sub-merchant access is not enabled for your account yet. Please contact the admin.']); exit;
}

$dec = function ($v) { return trim((string) chc_safe_decrypt((string)($v ?? ''))); };
$action = $_GET['action'] ?? $_POST['action'] ?? 'list';

/* ───────────────────────── LIST ───────────────────────── */
if ($action === 'list') {
    $out = [];
    $st = $mysqli->prepare("
        SELECT mi.merchant_id, mi.username, mi.email, mi.phone, mi.application_id,
               mi.is_channel, mi.channel_code, mi.merchant_create_pg,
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
