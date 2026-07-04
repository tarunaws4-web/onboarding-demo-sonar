<?php
/**
 * ============================================================================
 *  Settings helper — reads app_settings table once per request (cached).
 *
 *  Usage:
 *      require_once __DIR__ . '/lib/settings_helper.php';
 *      if (setting_is_on('maintenance_mode')) { ... }
 *      $max = (int) setting('upload_max_size_mb', '5');
 *
 *  Requires: $mysqli already in scope (caller includes db.php first).
 * ============================================================================ */

if (!function_exists('settings_all')) {

    /**
     * Returns an associative array of all settings, merged with defaults.
     * Cached for the lifetime of the request.
     */
    function settings_all() {
        static $cache = null;
        if ($cache !== null) return $cache;

        $defaults = [
            'maintenance_mode'          => 'off',
            'registration_open'         => 'on',
            'app_name'                  => 'iMoneyPG',
            'support_email'             => 'support@imoneypg.com',
            'support_phone'             => '',
            'entity_enabled'            => 'Pvt Ltd,Public Ltd,LLP,Proprietorship,Partnership,HUF,Trust,Society,OPC',
            'pan_verification_required' => 'on',
            'gst_verification_required' => 'on',
            'pep_screening_enabled'     => 'on',
            'bank_verification_method'  => 'penny_drop',
            'pan_gstin_match_strict'    => 'strict',
            'auto_flag_pep_review'      => 'on',
            'auto_push_application'     => 'on',
            'auto_push_merchant_tech'   => 'on',
            'auto_retry_failed_push'    => 'off',
            'auto_retry_max_attempts'   => '3',
            'admin_session_timeout'     => '30',
            'merchant_session_timeout'  => '30',
            'failed_login_lockout'      => '5',
            'failed_login_lockout_mins' => '30',
            'admin_2fa_required'        => 'off',
            'force_https'               => 'on',
            'export_show_users'         => 'on',
            'welcome_email_enabled'     => 'on',
            'successful_kyc_sms_enabled' => 'on',
            'verified_notify_enabled'   => 'on',
            'admin_daily_digest'        => 'off',
            'admin_alert_email'         => '',
            'otp_validity_seconds'      => '300',
            'upload_max_size_mb'        => '5',
            'upload_allowed_types'      => 'pdf,jpg,jpeg,png',
        ];

        global $mysqli;
        $cache = $defaults;

        if (isset($mysqli) && $mysqli instanceof mysqli) {
            try {
                $rs = @mysqli_query($mysqli, "SELECT setting_key, setting_value FROM app_settings");
                if ($rs) {
                    while ($row = mysqli_fetch_assoc($rs)) {
                        $cache[$row['setting_key']] = $row['setting_value'];
                    }
                }
            } catch (\Throwable $e) {
                /* table may not exist yet — silently fall back to defaults */
            }
        }
        return $cache;
    }

    /** Get a single setting value with optional default. */
    function setting($key, $default = '') {
        $all = settings_all();
        return $all[$key] ?? $default;
    }

    /** True if the setting value is "on". */
    function setting_is_on($key) {
        return strtolower(trim((string) setting($key, ''))) === 'on';
    }

    /** Returns entity_enabled as a clean array. */
    function settings_enabled_entities() {
        $raw = setting('entity_enabled', '');
        if ($raw === '') return [];
        return array_values(array_filter(array_map('trim', explode(',', $raw))));
    }
}
