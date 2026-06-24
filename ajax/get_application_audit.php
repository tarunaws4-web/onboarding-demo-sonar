<?php
/**
 * ============================================================================
 *  Return the full activity / audit trail for ONE application, for embedding
 *  into the downloaded KYC PDF as a separate "Activity & Audit Log" page.
 *
 *  STAFF-ONLY. Merchants must never see the internal edit history, so this is
 *  gated to logged-in admin-panel users (`$_SESSION['user']`). It returns:
 *    - download_history : every KYC PDF download (who / when / from where)
 *    - download_count   : how many times the PDF has been downloaded
 *    - audit            : every other audit_logs row (edits, status changes…)
 * ============================================================================ */

session_start();
header('Content-Type: application/json');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

require_once __DIR__ . '/../db.php';
@include __DIR__ . '/../auth/kms/kms_config.php';
@include __DIR__ . '/../auth/kms/kms_helper.php';
if (function_exists('mysqli_report')) { @mysqli_report(MYSQLI_REPORT_OFF); }

/* decrypt KMS-encrypted values (checker email / comment). Guarded copy. */
if (!function_exists('decryptData')) {
    function decryptData($val)
    {
        if (empty($val)) return '';
        if (!is_string($val)) return $val;
        global $kmsClient;
        $decoded = json_decode(base64_decode($val), true);
        if (!is_array($decoded) || !isset($decoded['key'])) return $val;
        try {
            $result   = $kmsClient->decrypt(['CiphertextBlob' => base64_decode($decoded['key'])]);
            $plainKey = $result['Plaintext'];
            return openssl_decrypt(
                base64_decode($decoded['ciphertext']), 'aes-256-gcm', $plainKey,
                OPENSSL_RAW_DATA, base64_decode($decoded['iv']), base64_decode($decoded['tag'])
            ) ?: '';
        } catch (\Throwable $e) { return ''; }
    }
}

/* staff-only — merchants are not allowed to read internal audit history */
if (empty($_SESSION['user']) || !is_array($_SESSION['user'])) {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => 'Staff only']);
    exit;
}

$application_id = trim((string)($_POST['application_id'] ?? $_GET['application_id'] ?? ''));
if ($application_id === '') {
    echo json_encode(['status' => 'error', 'message' => 'application_id missing']);
    exit;
}

/* Turn a raw audit row into ONE short, readable change line. Status-update
   JSON blobs are collapsed to "Status: X -> Y"; long values are trimmed. */
function audit_change_line(array $r): string
{
    $old = trim((string)($r['old_value'] ?? ''));
    $new = trim((string)($r['new_value'] ?? ''));

    /* status-update payloads stored as JSON ({"before":{"status":..},"after":{"status":..}}) */
    foreach ([$new, $old] as $blob) {
        if ($blob === '' || ($blob[0] !== '{' && $blob[0] !== '[')) continue;
        $j = json_decode($blob, true);
        if (is_array($j) && (isset($j['before']) || isset($j['after']))) {
            $b = (string)($j['before']['status'] ?? '');
            $a = (string)($j['after']['status'] ?? '');
            if ($a !== '' || $b !== '') {
                return 'Status: ' . ($b !== '' ? $b : '—') . ' → ' . ($a !== '' ? $a : '—');
            }
        }
    }

    $field = trim((string)($r['field_name'] ?? ''));
    /* field that is just the application id is noise — drop it */
    if ($field !== '' && stripos($field, 'IMONEY') === 0) $field = '';

    $shorten = static function (string $s): string {
        $s = trim($s);
        return mb_strlen($s) > 70 ? (mb_substr($s, 0, 70) . '…') : $s;
    };

    if ($old !== '' || $new !== '') {
        return ($field !== '' ? $field . ': ' : '')
             . ($old !== '' ? $shorten($old) : '—') . ' → ' . ($new !== '' ? $shorten($new) : '—');
    }
    return $field;
}

$downloads = [];
$audit     = [];

try {
    $stmt = $mysqli->prepare(
        "SELECT admin_email, action_type, table_name, field_name, old_value, new_value, ip_address, created_at
           FROM audit_logs
          WHERE application_id = ?
          ORDER BY created_at ASC"
    );
    if ($stmt) {
        $stmt->bind_param('s', $application_id);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $when = !empty($row['created_at']) ? date('d M Y, h:i A', strtotime($row['created_at'])) : '';
            if (stripos((string)($row['action_type'] ?? ''), 'DOWNLOAD') !== false) {
                $ip = trim((string)($row['ip_address'] ?? ''));
                if ($ip === '::1' || $ip === '0:0:0:0:0:0:0:1') $ip = '127.0.0.1 (localhost)';
                $downloads[] = [
                    'by'   => (string)$row['admin_email'],
                    'when' => $when,
                    'ip'   => $ip,
                    'note' => (string)($row['new_value'] ?? ''),
                ];
            } else {
                $actLabel = ucwords(strtolower(str_replace('_', ' ', (string)$row['action_type'])));
                $audit[] = [
                    'by'     => (string)$row['admin_email'],
                    'action' => $actLabel,
                    'change' => audit_change_line($row),
                    'when'   => $when,
                ];
            }
        }
        $stmt->close();
    }
} catch (\Throwable $e) {
    error_log('[get_application_audit] ' . $e->getMessage());
}

/* ── full current verification / status summary (from business_applications) ── */
$summary = ['has' => false];
try {
    $st = $mysqli->prepare("SELECT * FROM business_applications WHERE id = ? LIMIT 1");
    if ($st) {
        $st->bind_param('s', $application_id);
        $st->execute();
        $ba = $st->get_result()->fetch_assoc();
        $st->close();
        if ($ba) {
            $g = static function ($k) use ($ba) { return trim((string)($ba[$k] ?? '')); };
            /* some flag / PEP fields are stored KMS-encrypted — decrypt safely
               (decryptData returns plain values untouched). */
            $dv = static function ($k) use ($g) { $v = $g($k); return $v !== '' ? (string)decryptData($v) : ''; };

            $checkBy = $g('checker_by');
            if ($checkBy !== '') $checkBy = (string)decryptData($checkBy);
            $checkComment = $g('checker_comment');
            if ($checkComment !== '') $checkComment = (string)decryptData($checkComment);

            $chk = [];
            $cj  = $g('checker_checklist');
            if ($cj !== '') { $tmp = json_decode($cj, true); if (is_array($tmp)) $chk = $tmp; }

            $checkAt = $g('checker_at');
            $checkAt = ($checkAt !== '' && strpos($checkAt, '0000') !== 0) ? date('d M Y, h:i A', strtotime($checkAt)) : '';

            /* maker decision — who verified/rejected, when, + delay reason */
            $apprBy = $g('approved_by');
            if ($apprBy !== '') $apprBy = (string)decryptData($apprBy);
            $apprAt = $g('approved_at');
            $apprAt = ($apprAt !== '' && strpos($apprAt, '0000') !== 0) ? date('d M Y, h:i A', strtotime($apprAt)) : '';

            /* who pushed to PG + when + result */
            $pushBy = $g('merchant_on_pg_by');
            if ($pushBy !== '') $pushBy = (string)decryptData($pushBy);
            $pushAt = $g('pushed_at');
            $pushAt = ($pushAt !== '' && strpos($pushAt, '0000') !== 0) ? date('d M Y, h:i A', strtotime($pushAt)) : '';

            $fmtChk = static function ($v) {
                $v = trim((string)$v);
                return ($v !== '' && strpos($v, '0000') !== 0) ? date('d M Y, h:i A', strtotime($v)) : '';
            };

            $summary = [
                'has'             => true,
                'app_status'      => $g('status'),
                'kyc_status'      => $g('kycverification'),
                'doc_status'      => $g('documentsverification'),
                'bank_status'     => $g('bankverification'),
                'app_comment'     => $g('coment'),
                'kyc_comment'     => $g('kyccomment'),
                'doc_comment'     => $g('documentscomment'),
                'bank_comment'    => $g('bankcomment'),
                'kyc1_status'     => $g('kyc_status_auth1'),
                'kyc1_locked'     => $g('kyc_locked_auth1'),
                'kyc2_status'     => $g('kyc_status_auth2'),
                'kyc2_locked'     => $g('kyc_locked_auth2'),
                'checker_status'  => $g('checker_status'),
                'checker_by'      => $checkBy,
                'checker_at'      => $checkAt,
                'checker_comment' => $checkComment,
                'checklist'       => $chk,
                'flag'            => $dv('merchant_flag'),
                'approved_by'     => $apprBy,
                'approved_at'     => $apprAt,
                'delay_reason'    => $g('delay_reason'),
                /* PG push */
                'pg_on'           => $g('merchant_on_pg'),
                'pg_status'       => $g('pg_status'),
                'pg_merchant_id'  => $g('pg_merchant_id'),
                'pushed_by'       => $pushBy,
                'pushed_at'       => $pushAt,
                /* PEP screening — signatory 1 & 2 */
                'pep1'            => [
                    'flag'  => $dv('merchant_pep_flag'),
                    'risk'  => $dv('merchant_pep_risk'),
                    'alerts' => $dv('merchant_pep_alerts'),
                    'score' => $dv('merchant_pep_score'),
                    'at'    => $fmtChk($g('merchant_pep_checked_at')),
                ],
                'pep2'            => [
                    'flag'  => $dv('merchant_pep_flag_adn'),
                    'risk'  => $dv('merchant_pep_risk_adn'),
                    'alerts' => $dv('merchant_pep_alerts_adn'),
                    'score' => $dv('merchant_pep_score_adn'),
                    'at'    => $fmtChk($g('merchant_pep_checked_at_adn')),
                ],
            ];
        }
    }
} catch (\Throwable $e) {
    error_log('[get_application_audit summary] ' . $e->getMessage());
}

/* ── API fetch hits (every /api/v1/application call for this merchant) ── */
$apiHits = [];
try {
    require_once __DIR__ . '/../lib/api_fetch_log.php';
    api_fetch_log_ensure_schema($mysqli);
    $pgId = (string)($summary['pg_merchant_id'] ?? '');
    $h = $mysqli->prepare(
        "SELECT ip, status_code, result, message, req_app_id, response_enc, created_at
           FROM api_fetch_log
          WHERE application_id = ? OR pg_merchant_id = ? OR req_app_id = ?
          ORDER BY created_at DESC LIMIT 200"
    );
    if ($h) {
        $p = $pgId !== '' ? $pgId : '~';
        $h->bind_param('sss', $application_id, $p, $p);
        $h->execute();
        $rs = $h->get_result();
        while ($r = $rs->fetch_assoc()) {
            $resp = (string)($r['response_enc'] ?? '');
            if ($resp !== '') $resp = (string)decryptData($resp);
            $j = json_decode($resp, true);
            if (is_array($j)) $resp = json_encode($j, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            $apiHits[] = [
                'when'        => !empty($r['created_at']) ? date('d M Y, h:i:s A', strtotime($r['created_at'])) : '',
                'ip'          => (string)$r['ip'],
                'status_code' => (int)$r['status_code'],
                'result'      => (string)$r['result'],
                'message'     => (string)$r['message'],
                'req_app_id'  => (string)$r['req_app_id'],
                'response'    => $resp,
            ];
        }
        $h->close();
    }
} catch (\Throwable $e) {
    error_log('[get_application_audit api_hits] ' . $e->getMessage());
}

echo json_encode([
    'status'           => 'success',
    'application_id'   => $application_id,
    'status_summary'   => $summary,
    'api_hits'         => $apiHits,
    'download_history' => $downloads,
    'download_count'   => count($downloads),
    'audit'            => $audit,
    'generated_by'     => (string)($_SESSION['user']['email'] ?? 'staff'),
    'generated_at'     => date('d M Y, h:i A'),
]);
