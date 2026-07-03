<?php
/**
 * ============================================================================
 *  PEP screening — view + recheck  (merchants-list.php ke S1/S2 eye button)
 *
 *  POST params:
 *    id     = business_applications.id  (internal)
 *    sig    = 1 | 2                      (signatory)
 *    action = view | recheck
 *
 *  view    → DB me stored PEP result (decrypted) + parsed response return.
 *  recheck → Digio AML /user/screen dobara call, result save, response return.
 *
 *  Columns:  sig1 → merchant_pep_*        sig2 → merchant_pep_*_adn
 *  Auth: logged-in staff. recheck ke liye act_edit_merchant / admin.
 * ============================================================================ */

session_start();
date_default_timezone_set('Asia/Kolkata');
header('Content-Type: application/json');
header('Cache-Control: no-store');

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../auth/kms/kms_config.php';
if (!function_exists('encryptData')) { require_once __DIR__ . '/../auth/kms/kms_helper.php'; }
require_once __DIR__ . '/../lib/permissions_helper.php';
@require_once __DIR__ . '/../audit/audit_helper.php';
@perm_ensure_schema();

/* ── auth ── */
if (!isset($_SESSION['user']) || !is_array($_SESSION['user'])) {
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit;
}
$__isAdmin = function_exists('is_admin_session') ? is_admin_session() : false;

/* ── input ── */
$appId  = trim((string)($_POST['id'] ?? ''));         /* business_applications.id (varchar, e.g. IMONEY93921) */
$sig    = (int)($_POST['sig'] ?? 1);
$action = strtolower(trim($_POST['action'] ?? 'view'));
if ($sig !== 1 && $sig !== 2) $sig = 1;

if ($appId === '' || !preg_match('/^[A-Za-z0-9_\-]+$/', $appId)) {
    echo json_encode(['status' => 'error', 'message' => 'Application id missing or invalid']);
    exit;
}

/* sig2 → _adn suffix on all pep columns */
$sfx = $sig === 2 ? '_adn' : '';

/* ── decrypt helper (KMS envelope → plain, warna as-is) ── */
$safeDec = function ($v) use (&$safeDec) {
    global $kmsClient;
    if ($v === null || $v === '') return '';
    if (!is_string($v)) return $v;
    $decoded = json_decode(base64_decode($v), true);
    if (!is_array($decoded) || !isset($decoded['key'], $decoded['ciphertext'], $decoded['iv'], $decoded['tag'])) {
        return $v;
    }
    try {
        $r   = $kmsClient->decrypt(['CiphertextBlob' => base64_decode($decoded['key'])]);
        $out = openssl_decrypt(
            base64_decode($decoded['ciphertext']), 'aes-256-gcm', $r['Plaintext'],
            OPENSSL_RAW_DATA, base64_decode($decoded['iv']), base64_decode($decoded['tag'])
        );
        return $out !== false ? $out : '';
    } catch (\Throwable $e) { return $v; }
};
$asArr = function ($s) { $p = is_string($s) ? json_decode($s, true) : null; return is_array($p) ? $p : ($s === '' ? null : $s); };

/* logged-in staff email (audit ke liye) — encrypted ho to decrypt */
$actor = strtolower(trim((string)$safeDec($_SESSION['user']['email'] ?? '')));
if ($actor === '') $actor = 'staff';

/* recheck history: kitni baar, kisne, kab (audit_logs se) */
$pep_history = function ($mysqli, $appId, $sig) use ($safeDec) {
    $field = "signatory_$sig";
    $out = ['count' => 0, 'items' => []];

    $cq = $mysqli->prepare("SELECT COUNT(*) FROM audit_logs WHERE application_id = ? AND action_type = 'PEP_RECHECK' AND field_name = ?");
    if ($cq) {
        $cq->bind_param("ss", $appId, $field);
        $cq->execute();
        $cq->bind_result($cnt);
        $cq->fetch();
        $cq->close();
        $out['count'] = (int)$cnt;
    }

    $lq = $mysqli->prepare("SELECT admin_email, new_value, created_at FROM audit_logs
                            WHERE application_id = ? AND action_type = 'PEP_RECHECK' AND field_name = ?
                            ORDER BY created_at DESC, id DESC LIMIT 20");
    if ($lq) {
        $lq->bind_param("ss", $appId, $field);
        $lq->execute();
        $res = $lq->get_result();
        while ($r = $res->fetch_assoc()) {
            $out['items'][] = [
                'by'     => strtolower(trim((string)$safeDec($r['admin_email'] ?? ''))),
                'at'     => (string)($r['created_at'] ?? ''),
                'detail' => (string)($r['new_value'] ?? ''),
            ];
        }
        $lq->close();
    }
    return $out;
};

/* ── load row ── */
$st = $mysqli->prepare("SELECT * FROM business_applications WHERE id = ? LIMIT 1");
$st->bind_param("s", $appId);
$st->execute();
$row = $st->get_result()->fetch_assoc();
$st->close();

if (!$row) {
    echo json_encode(['status' => 'error', 'message' => 'Application not found']);
    exit;
}

/* current stored PEP snapshot for this signatory */
function pep_snapshot($row, $sfx, $safeDec, $asArr) {
    /* saari PEP values KMS-encrypted hain → decrypt (checked_at plain datetime hai) */
    $flag = strtolower(trim((string)$safeDec($row["merchant_pep_flag$sfx"] ?? '')));
    return [
        'screened'   => $flag !== '',
        'flag'       => $flag,
        'found'      => (string)$safeDec($row["merchant_pep_found$sfx"]  ?? ''),
        'risk'       => (string)$safeDec($row["merchant_pep_risk$sfx"]   ?? ''),
        'alerts'     => (string)$safeDec($row["merchant_pep_alerts$sfx"] ?? ''),
        'score'      => (string)$safeDec($row["merchant_pep_score$sfx"]  ?? ''),
        'client_id'  => (string)$safeDec($row["merchant_pep_client_id$sfx"] ?? ''),
        'checked_at' => (string)($row["merchant_pep_checked_at$sfx"] ?? ''),
        'response'   => $asArr($safeDec($row["merchant_pep_response$sfx"] ?? '')),
    ];
}

/* ============================================================
   VIEW — sirf stored data dikhao
============================================================ */
if ($action === 'view') {
    $snap = pep_snapshot($row, $sfx, $safeDec, $asArr);
    echo json_encode(array_merge(
        ['status' => 'success', 'action' => 'view', 'sig' => $sig, 'request' => null],
        $snap,
        ['history' => $pep_history($mysqli, $appId, $sig)]
    ));
    exit;
}

/* ============================================================
   RECHECK — Digio AML dobara call
============================================================ */
if ($action === 'recheck') {

    if (!$__isAdmin) {
        http_response_code(403);
        echo json_encode(['status' => 'error', 'message' => 'Only an admin can run a recheck']);
        exit;
    }

    /* name / pan / dob / gender — pehle digio raw KYC se, warna column fallback */
    $rawKyc = $asArr($safeDec($row["digio_raw_response$sig"] ?? ''));
    $name = $pan = $dob = $gender = '';

    if (is_array($rawKyc)) {
        foreach (($rawKyc['actions'] ?? []) as $act) {
            $det = $act['details'] ?? [];
            if (!empty($det['aadhaar']['name']))   $name   = $det['aadhaar']['name'];
            if (!empty($det['aadhaar']['dob']))    $dob    = $det['aadhaar']['dob'];
            if (!empty($det['aadhaar']['gender'])) $gender = $det['aadhaar']['gender'];
            if (!empty($det['pan']['id_number']))  $pan    = $det['pan']['id_number'];
        }
    }
    /* fallback → stored columns */
    if ($name   === '') $name   = $safeDec($row[$sig === 2 ? 'fullnameadn'  : 'fullname'] ?? '');
    if ($pan    === '') $pan    = $safeDec($row[$sig === 2 ? 'pannumberadn' : 'pannumber'] ?? '');
    if ($dob    === '') $dob    = (string)($row["dob_auth$sig"] ?? '');
    if ($gender === '') $gender = (string)($row["gender_auth$sig"] ?? '');

    $name = strtoupper(trim($name));
    $pan  = strtoupper(trim($pan));

    if ($name === '' || $pan === '') {
        echo json_encode(['status' => 'error', 'message' => "Signatory $sig KYC has no name/PAN — recheck not possible"]);
        exit;
    }

    $clientId = $appId . random_int(100000, 999999);
    $dobTs   = $dob !== '' ? strtotime($dob) : false;
    $dobNorm = $dobTs !== false ? date('d-m-Y', $dobTs) : '';

    $userDetails = ['client_id' => (string)$clientId, 'name' => $name, 'pan' => $pan, 'nationality' => 'INDIA'];
    if ($dobNorm !== '')       $userDetails['dob']    = $dobNorm;
    if (trim($gender) !== '')  $userDetails['gender'] = strtoupper(trim($gender));

    $payload = [
        'screening_mode' => 'SCREENING',
        'screening_settings' => [
            'lists' => ['PEP'], 'risk_thresholds' => 'LOW', 'enable_monitoring' => false,
            'screening_type' => 'SCREEN_AND_RAISE_ALERT', 'response_mode' => 'DETAILED', 'cut_off_threshold' => 20,
        ],
        'user_details'  => $userDetails,
        'rules'         => [],
        'screeningtype' => 'SCREEN_AND_RAISE_ALERT',
    ];

    $url = $_ENV['DIGIO_BASE_URL'] . '/digio-aml/case-manager/client/v1/user/screen';
    $ch  = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL            => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($payload),
        CURLOPT_HTTPHEADER     => [
            'accept: application/json',
            'content-type: application/json',
            'Authorization: Basic ' . $_ENV['PEP_KEY'],
        ],
        CURLOPT_TIMEOUT        => 25,
    ]);
    $resp = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err  = curl_error($ch);
    curl_close($ch);

    /* request block (panel me "kya gaya") — PAN masked */
    $reqShown = $payload;
    $reqShown['user_details']['pan'] = $pan !== '' ? (substr($pan, 0, 3) . 'XXXX' . substr($pan, -1)) : '';

    if ($code < 200 || $code >= 300 || !$resp) {
        echo json_encode([
            'status'    => 'error',
            'action'    => 'recheck',
            'sig'       => $sig,
            'message'   => "Digio AML error (HTTP $code)" . ($err ? " — $err" : ''),
            'http_code' => $code,
            'error'     => $err,
            'request'   => ['url' => $url, 'payload' => $reqShown],
            'response'  => $asArr($resp),
        ]);
        exit;
    }

    $data = json_decode($resp, true) ?: [];
    $found  = !empty($data['found']);
    $risk   = strtoupper(trim((string)($data['risk_level'] ?? 'LOW')));
    $total  = (int)($data['total_alerts'] ?? 0);
    $high   = (int)($data['high_severity_alerts'] ?? 0);
    $score  = (float)($data['top_match_score'] ?? 0);

    $isPEP = $found === true || $risk === 'HIGH' || $high > 0;
    $flag  = $isPEP ? 'flagged' : ($total > 0 ? 'under_review' : 'safe');

    /* save (sig2 → _adn columns) */
    $up = $mysqli->prepare("
        UPDATE business_applications SET
            merchant_pep_client_id$sfx  = ?,
            merchant_pep_found$sfx       = ?,
            merchant_pep_risk$sfx        = ?,
            merchant_pep_alerts$sfx      = ?,
            merchant_pep_score$sfx       = ?,
            merchant_pep_response$sfx    = ?,
            merchant_pep_flag$sfx        = ?,
            merchant_pep_checked_at$sfx  = NOW()
        WHERE id = ?
    ");
    if ($up) {
        $c1 = encryptData((string)$clientId);
        $c2 = encryptData($found ? 'yes' : 'no');
        $c3 = encryptData($risk);
        $c4 = encryptData((string)$total);
        $c5 = encryptData((string)$score);
        $c6 = encryptData((string)$resp);
        $c7 = encryptData($flag);
        $up->bind_param("ssssssss", $c1, $c2, $c3, $c4, $c5, $c6, $c7, $appId);
        $up->execute();
        $up->close();
    }

    /* 📝 AUDIT — kisne recheck kiya (admin_email), kya result aaya */
    if (function_exists('createAuditLog')) {
        @createAuditLog(
            $mysqli,
            $appId,                                   /* application_id */
            $actor,                                   /* admin_email — kisne kiya */
            'PEP_RECHECK',                            /* action_type */
            'business_applications',                  /* table */
            "signatory_$sig",                         /* field_name — kis signatory ka */
            '',                                       /* old_value */
            "flag=$flag; risk=$risk; found=" . ($found ? 'yes' : 'no') . "; alerts=$total; http=$code"
        );
    }
    error_log("[PEP-RECHECK] appId=$appId sig=$sig by=$actor flag=$flag risk=$risk found=" . ($found ? 1 : 0));

    echo json_encode([
        'status'     => 'success',
        'action'     => 'recheck',
        'sig'        => $sig,
        'message'    => 'Recheck complete',
        'http_code'  => $code,
        'flag'       => $flag,
        'found'      => $found ? 'yes' : 'no',
        'risk'       => $risk,
        'alerts'     => (string)$total,
        'score'      => (string)$score,
        'client_id'  => (string)$clientId,
        'checked_at' => date('Y-m-d H:i:s'),
        'rechecked_by' => $actor,
        'request'    => ['url' => $url, 'payload' => $reqShown],
        'response'   => $data,
        'history'    => $pep_history($mysqli, $appId, $sig),
    ]);
    exit;
}

echo json_encode(['status' => 'error', 'message' => 'Unknown action']);
