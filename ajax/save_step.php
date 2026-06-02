<?php
/**
 * ============================================================================
 *  Generic onboarding_step setter — called from client when a checkpoint
 *  is reached on the multi-step onboarding form.
 *
 *  Usage (JS):
 *      const fd = new FormData();
 *      fd.append('step', 2);                  // required, 0..5
 *      fetch('ajax/save_step.php', { method:'POST', body:fd, credentials:'same-origin' });
 *
 *  Rules:
 *    - merchant session required (application_id pulled from session — NEVER
 *      trusted from the client)
 *    - $step must be int 0..5
 *    - only writes if the new step is STRICTLY GREATER than current — never
 *      regresses the funnel (so a back-button click can't undo progress)
 *
 *  Plain int column, no KMS.
 * ============================================================================ */

session_start();
header('Content-Type: application/json');
header('Cache-Control: no-store, no-cache, must-revalidate');

require_once __DIR__ . '/../db.php';

if (!isset($_SESSION['merchant_info']) || empty($_SESSION['merchant_info']['application_id'])) {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit;
}

$application_id = (string) $_SESSION['merchant_info']['application_id'];
$step = isset($_POST['step']) ? (int) $_POST['step'] : -1;

if ($step < 0 || $step > 5) {
    echo json_encode(['status' => 'error', 'message' => 'Invalid step']);
    exit;
}

try {
    /* Read current step so we never regress. */
    $cur = 0;
    $sel = $mysqli->prepare("SELECT onboarding_step FROM business_applications WHERE id = ? LIMIT 1");
    if ($sel) {
        $sel->bind_param("s", $application_id);
        $sel->execute();
        $sel->bind_result($curRaw);
        $sel->fetch();
        $sel->close();
        $cur = (int) ($curRaw ?? 0);
    }

    if ($step <= $cur) {
        /* no-op — current is already at or beyond requested. */
        echo json_encode([
            'status'        => 'success',
            'message'       => 'No change',
            'current_step'  => $cur,
            'requested'     => $step,
            'updated'       => false,
        ]);
        exit;
    }

    $u = $mysqli->prepare("UPDATE business_applications SET onboarding_step = ? WHERE id = ? LIMIT 1");
    if (!$u) {
        echo json_encode(['status' => 'error', 'message' => 'DB prepare failed']);
        exit;
    }
    $u->bind_param("is", $step, $application_id);
    $u->execute();
    $affected = $u->affected_rows;
    $u->close();

    echo json_encode([
        'status'       => 'success',
        'message'      => 'Step saved',
        'current_step' => $step,
        'previous'     => $cur,
        'updated'      => $affected > 0,
    ]);
} catch (\Throwable $e) {
    error_log('[save_step] ' . $e->getMessage());
    echo json_encode(['status' => 'error', 'message' => 'Save failed']);
}
