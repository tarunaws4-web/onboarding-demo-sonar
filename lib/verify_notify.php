<?php
/**
 * ============================================================================
 *  Verified-merchant notification — SMS + Email.
 *
 *  Jab kisi application ka status "Verified" hota hai (admin quick-status se
 *  ya successful manual PG push ke baad), merchant ko:
 *     • Onboarding/congrats SMS (Fast2SMS DLT — same as final_submit)
 *     • Congratulations Email (ZeptoMail template)
 *  dono bhejte hain.
 *
 *  - Gated by Settings toggle: verified_notify_enabled (default ON).
 *  - Har attempt audit_logs me record hota hai (VERIFY_NOTIFY).
 *  - NEVER throws — caller ka flow kabhi break nahi hota.
 *
 *  Returns:
 *    [
 *      'enabled' => bool,
 *      'sms'     => ['ok' => bool, 'note' => string],
 *      'email'   => ['ok' => bool, 'note' => string],
 *    ]
 *
 *  Requires (caller ne pehle include kiye ho): db.php, kms_config.php,
 *  kms_helper.php (encryptData), audit_helper.php.
 * ============================================================================ */

require_once __DIR__ . '/settings_helper.php';

if (!function_exists('vn_kms_decrypt')) {
    /** KMS-aware decrypt; plain value ho to waisa hi return (idempotent). */
    function vn_kms_decrypt($val) {
        if (empty($val) || !is_string($val)) return is_string($val) ? $val : '';
        global $kmsClient;
        $decoded = json_decode(base64_decode($val), true);
        if (!is_array($decoded) || !isset($decoded['key'], $decoded['ciphertext'], $decoded['iv'], $decoded['tag'])) return $val;
        if (!isset($kmsClient)) return '';
        try {
            $r = $kmsClient->decrypt(['CiphertextBlob' => base64_decode($decoded['key'])]);
            return openssl_decrypt(
                base64_decode($decoded['ciphertext']), 'aes-256-gcm', $r['Plaintext'],
                OPENSSL_RAW_DATA, base64_decode($decoded['iv']), base64_decode($decoded['tag'])
            ) ?: '';
        } catch (\Throwable $e) { return ''; }
    }
}

if (!function_exists('notify_merchant_verified')) {
    /**
     * @param array $channels  which channels to send — subset of ['sms','email'].
     *                         Default both. Used by the panel "Resend" buttons.
     */
    function notify_merchant_verified(mysqli $mysqli, string $application_id, string $adminEmail = 'system', array $channels = ['sms','email'], bool $force = false): array {
        $doSms   = in_array('sms', $channels, true);
        $doEmail = in_array('email', $channels, true);
        $out = [
            'enabled' => true,
            'sms'     => ['ok' => false, 'note' => $doSms ? 'not attempted' : 'not requested'],
            'email'   => ['ok' => false, 'note' => $doEmail ? 'not attempted' : 'not requested'],
        ];

        /* ── master toggle (admin resend can $force past it) ── */
        if (!$force && !setting_is_on('verified_notify_enabled')) {
            $out['enabled'] = false;
            $out['sms']['note'] = $out['email']['note'] = 'skipped — disabled in Settings';
            vn_audit($mysqli, $application_id, $adminEmail, 'skipped — verified_notify_enabled=off');
            return $out;
        }

        /* ── gather recipient data (phone / name / email) ── */
        $name = 'Merchant'; $phone = ''; $email = ''; $businessName = '';
        $sg = $mysqli->prepare("
            SELECT ba.number AS bnum, ba.fullname AS bname, ba.businessname AS biz,
                   ba.personalemail AS bemail, mi.phone AS mphone, mi.email AS memail
              FROM business_applications ba
              LEFT JOIN merchant_info mi ON mi.application_id = ba.id
             WHERE ba.id = ? LIMIT 1");
        if ($sg) {
            $sg->bind_param('s', $application_id);
            $sg->execute();
            $r = $sg->get_result()->fetch_assoc();
            $sg->close();
            if ($r) {
                $phone = preg_replace('/\D+/', '', vn_kms_decrypt($r['bnum'] ?? ''));
                if ($phone === '') $phone = preg_replace('/\D+/', '', vn_kms_decrypt($r['mphone'] ?? ''));
                $nm = trim((string) vn_kms_decrypt($r['bname'] ?? ''));
                if ($nm !== '') $name = $nm;
                $businessName = trim((string) vn_kms_decrypt($r['biz'] ?? ''));
                $email = strtolower(trim((string) vn_kms_decrypt($r['memail'] ?? '')));
                if ($email === '') $email = strtolower(trim((string) vn_kms_decrypt($r['bemail'] ?? '')));
            }
        }

        /* ── SMS ── */
        try {
            if (!$doSms) {
                /* channel not requested — leave 'not requested' note */
            } elseif ($phone === '') {
                $out['sms']['note'] = 'skipped — no phone on record';
            } elseif (($_ENV['FAST2SMS'] ?? '') === '' || ($_ENV['FAST_SMS_URL'] ?? '') === '') {
                $out['sms']['note'] = 'skipped — Fast2SMS env missing';
            } else {
                $GLOBALS['FAST2SMS'] = $_ENV['FAST2SMS'] ?? ($GLOBALS['FAST2SMS'] ?? '');
                require_once __DIR__ . '/../ajax/send_onboarding_sms.php';   // sendOnboardingSMS()
                if (function_exists('sendOnboardingSMS')) {
                    $resp = sendOnboardingSMS($phone, $name);   // decryptValue is idempotent on plain
                    $respStr = is_string($resp) ? $resp : json_encode($resp);
                    $rj = json_decode((string)$respStr, true);
                    $ok = (is_array($rj) && !empty($rj['return'])) || (is_string($respStr) && stripos($respStr, '"return":true') !== false);
                    $out['sms']['ok']   = $ok;
                    $out['sms']['note'] = ($ok ? 'sent to ' : 'gateway responded for ') . $phone . ' · ' . mb_strimwidth((string)$respStr, 0, 240, '…');
                } else {
                    $out['sms']['note'] = 'skipped — sendOnboardingSMS() unavailable';
                }
            }
        } catch (\Throwable $e) {
            $out['sms']['note'] = 'error — ' . $e->getMessage();
        }

        /* ── EMAIL (ZeptoMail congratulations template) ── */
        try {
            $tplKey = $_ENV['ZEPTO_VERIFIED_EMAIL'] ?? '';
            if (!$doEmail) {
                /* channel not requested */
            } elseif ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $out['email']['note'] = 'skipped — no valid email on record';
            } elseif ($tplKey === '') {
                $out['email']['note'] = 'skipped — ZEPTO_VERIFIED_EMAIL template not set';
            } elseif (($_ENV['ZEPTO_MAIL'] ?? '') === '' || ($_ENV['ZEPTO_MAIL_URL'] ?? '') === '') {
                $out['email']['note'] = 'skipped — Zepto env missing';
            } else {
                $curl = curl_init();
                $data = [
                    'template_key' => $tplKey,
                    'from' => ['address' => 'no-reply@imoneypg.com', 'name' => 'iMoneyPG'],
                    'to'   => [['email_address' => ['address' => $email, 'name' => $name]]],
                    'merge_info' => [
                        'NAME'           => $name,
                        'BUSINESS_NAME'  => $businessName !== '' ? $businessName : $name,
                        'APPLICATION_ID' => $application_id,
                    ],
                ];
                include __DIR__ . '/../merchants/curl_mail_zepto.php';   // uses $curl,$data → sets $response
                if (isset($curl)) {
                    if (curl_errno($curl)) { $out['email']['note'] = 'curl error — ' . curl_error($curl); }
                    curl_close($curl);
                }
                $res = json_decode((string)($response ?? ''), true);
                $code = $res['data'][0]['code'] ?? '';
                $ok = ($code === 'EM_104') || (is_array($res) && !empty($res['data']));
                $out['email']['ok']   = $ok;
                $out['email']['note'] = ($ok ? 'sent to ' : 'send failed for ') . $email . ($code !== '' ? ' · ' . $code : '');
                if (!$ok) error_log('[verify-notify email] ' . json_encode($res));
            }
        } catch (\Throwable $e) {
            $out['email']['note'] = 'error — ' . $e->getMessage();
        }

        /* ── audit both outcomes ── */
        vn_audit($mysqli, $application_id, $adminEmail,
            'SMS: ' . $out['sms']['note'] . ' || EMAIL: ' . $out['email']['note']);

        return $out;
    }
}

if (!function_exists('vn_audit')) {
    function vn_audit(mysqli $mysqli, string $application_id, string $adminEmail, string $note): void {
        try {
            if (function_exists('createAuditLog')) {
                createAuditLog($mysqli, $application_id, $adminEmail, 'VERIFY_NOTIFY',
                    'business_applications', $application_id, '', $note);
            }
        } catch (\Throwable $e) { error_log('[verify-notify audit] ' . $e->getMessage()); }
    }
}
