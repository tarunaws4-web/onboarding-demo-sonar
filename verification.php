<?php
/**
 * ============================================================================
 *  Verification (MAKER view) — maker-checker workflow.
 *
 *  Ye page ab merchants-list.php ka hi FILTERED view hai:
 *  same UI, same stat cards, same action buttons (Status / eye / push /
 *  edit / bank+ …) — har button apni permission se khud gate hota hai.
 *  Difference sirf itna: yahan ONLY checker-passed applications dikhti
 *  hain (business_applications.checker_status = 'passed') aur page gate
 *  view_verification perm hai (view_merchants zaroori nahi).
 * ============================================================================ */

$_GET['view'] = 'verification';
include __DIR__ . '/merchants-list.php';
