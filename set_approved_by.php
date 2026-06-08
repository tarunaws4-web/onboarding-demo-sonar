<?php
/* ============================================================================
 *  TEMP UTILITY — set business_applications.approved_by manually.
 *  Enter an Application ID + email, submit → email is written to approved_by.
 *  Admin-session only. DELETE THIS FILE after use.
 * ========================================================================== */

include __DIR__ . '/middleware.php';
include __DIR__ . '/db.php';
require_once __DIR__ . '/lib/permissions_helper.php';
perm_ensure_schema();

if (!is_admin_session()) {
    http_response_code(403);
    exit('Admin only.');
}

/* ensure column exists */
$c = @mysqli_query($mysqli, "SHOW COLUMNS FROM business_applications LIKE 'approved_by'");
if ($c) {
    if (mysqli_num_rows($c) === 0) {
        @mysqli_query($mysqli, "ALTER TABLE business_applications ADD COLUMN `approved_by` VARCHAR(190) NULL");
    }
    mysqli_free_result($c);
}

$msg = ''; $ok = false; $appId = ''; $email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $appId = trim((string)($_POST['application_id'] ?? ''));
    $email = trim((string)($_POST['email'] ?? ''));

    if ($appId === '' || $email === '') {
        $msg = 'Application ID and email are both required.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $msg = 'Enter a valid email address.';
    } else {
        /* check the application exists */
        $chk = $mysqli->prepare("SELECT id, status FROM business_applications WHERE id = ? LIMIT 1");
        $chk->bind_param("s", $appId);
        $chk->execute();
        $found = $chk->get_result()->fetch_assoc();
        $chk->close();

        if (!$found) {
            $msg = "No application found with ID #{$appId}.";
        } else {
            $u = $mysqli->prepare("UPDATE business_applications SET approved_by = ? WHERE id = ? LIMIT 1");
            $u->bind_param("ss", $email, $appId);
            $u->execute();
            $aff = $u->affected_rows;
            $u->close();
            $ok = true;
            $msg = "Done. approved_by for #{$appId} (status: " . htmlspecialchars((string)$found['status']) . ") set to {$email}."
                 . ($aff === 0 ? ' (value was already the same)' : '');
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Set Approved By</title>
<style>
    * { box-sizing: border-box; }
    body { font-family: ui-sans-serif, system-ui, -apple-system, "Segoe UI", sans-serif;
           background: #f1f5f9; margin: 0; padding: 40px 16px; color: #0f172a; }
    .card { max-width: 460px; margin: 0 auto; background: #fff; border: 1px solid #e2e8f0;
            border-radius: 14px; padding: 26px; box-shadow: 0 6px 24px rgba(15,23,42,.06); }
    h1 { font-size: 17px; margin: 0 0 4px; }
    p.sub { margin: 0 0 20px; font-size: 12.5px; color: #64748b; }
    label { display: block; font-size: 12px; font-weight: 600; color: #334155; margin: 14px 0 6px; }
    input[type=text], input[type=email] {
        width: 100%; padding: 11px 13px; border: 1px solid #cbd5e1; border-radius: 9px;
        font-size: 14px; outline: none; transition: .15s; }
    input:focus { border-color: #6366f1; box-shadow: 0 0 0 3px rgba(99,102,241,.15); }
    button { margin-top: 20px; width: 100%; padding: 12px; border: none; border-radius: 9px;
             background: #4f46e5; color: #fff; font-size: 14px; font-weight: 600; cursor: pointer; }
    button:hover { background: #4338ca; }
    .alert { margin-top: 18px; padding: 12px 14px; border-radius: 9px; font-size: 13px; line-height: 1.4; }
    .alert.ok  { background: #ecfdf5; color: #065f46; border: 1px solid #a7f3d0; }
    .alert.err { background: #fef2f2; color: #991b1b; border: 1px solid #fecaca; }
    .note { margin-top: 18px; font-size: 11px; color: #94a3b8; text-align: center; }
</style>
</head>
<body>
    <div class="card">
        <h1>Set Approved By</h1>
        <p class="sub">Application ID daalo aur email — submit pe <code>approved_by</code> column me set ho jayega.</p>

        <form method="post" autocomplete="off">
            <label for="application_id">Application ID</label>
            <input type="text" id="application_id" name="application_id" placeholder="e.g. 1024"
                   value="<?= htmlspecialchars($appId, ENT_QUOTES) ?>" autofocus required>

            <label for="email">Approved-by Email</label>
            <input type="email" id="email" name="email" placeholder="name@imoneypg.com"
                   value="<?= htmlspecialchars($email, ENT_QUOTES) ?>" required>

            <button type="submit">Set approved_by</button>
        </form>

        <?php if ($msg !== ''): ?>
            <div class="alert <?= $ok ? 'ok' : 'err' ?>"><?= htmlspecialchars($msg) ?></div>
        <?php endif; ?>

        <div class="note">Temporary tool — use ke baad is file ko delete kar dena.</div>
    </div>
</body>
</html>
