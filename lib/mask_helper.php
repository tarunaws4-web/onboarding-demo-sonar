<?php
/**
 * ============================================================================
 *  PII masking helpers — F-69.
 *
 *  mask_aadhaar('1234 5678 9012')  → 'XXXX-XXXX-9012'
 *  mask_pan('ABCDE1234F')          → 'XXXXX1234X'
 *  mask_phone('9876543210')        → 'XXXXXX3210'
 *  mask_email('foo@bar.com')       → 'f***@bar.com'
 *  mask_account('1234567890123')   → 'XXXXXXXXX0123'
 * ============================================================================ */

if (!function_exists('mask_aadhaar')) {

    function mask_aadhaar($a): string {
        $digits = preg_replace('/\D/', '', (string)$a);
        if (strlen($digits) < 4) return '';
        return 'XXXX-XXXX-' . substr($digits, -4);
    }

    function mask_pan($p): string {
        $p = strtoupper(trim((string)$p));
        if (strlen($p) !== 10) return '';
        return 'XXXXX' . substr($p, 5, 4) . 'X';
    }

    function mask_phone($ph): string {
        $d = preg_replace('/\D/', '', (string)$ph);
        if (strlen($d) < 4) return '';
        return str_repeat('X', max(0, strlen($d) - 4)) . substr($d, -4);
    }

    function mask_email($e): string {
        $e = (string)$e;
        $parts = explode('@', $e, 2);
        if (count($parts) !== 2 || $parts[0] === '') return '';
        $local = $parts[0];
        $masked = substr($local, 0, 1) . str_repeat('*', max(1, strlen($local) - 1));
        return $masked . '@' . $parts[1];
    }

    function mask_account($acc): string {
        $d = preg_replace('/\D/', '', (string)$acc);
        if (strlen($d) < 4) return '';
        return str_repeat('X', max(0, strlen($d) - 4)) . substr($d, -4);
    }
}
