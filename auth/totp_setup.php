<?php
/** TOTP enrollment — show QR, confirm a code, enable 2FA + issue backup codes.
 *  Works in two modes:
 *    (a) login flow  — user passed password, 2FA mandatory, must enrol to finish login.
 *    (b) logged-in   — a signed-in user turning 2FA on for their own account. */
session_start();
require_once __DIR__ . '/../db.php';
if (function_exists('mysqli_report')) @mysqli_report(MYSQLI_REPORT_OFF);
require_once __DIR__ . '/kms/kms_config.php';
require_once __DIR__ . '/kms/kms_helper.php';
require_once __DIR__ . '/totp_lib.php';
require_once __DIR__ . '/staff_session_grant.php';
totp_ensure_schema($mysqli);

$loggedUid  = isset($_SESSION['user']['id']) ? (int) $_SESSION['user']['id'] : 0;
$pending    = $_SESSION['totp_pending'] ?? null;
$pendingUid = (is_array($pending) && !empty($pending['id'])) ? (int) $pending['id'] : 0;
$uid        = $loggedUid ?: $pendingUid;
$email      = $loggedUid ? (string)($_SESSION['user']['email'] ?? '') : (string)(is_array($pending) ? ($pending['email'] ?? '') : '');
$isLoginFlow = ($loggedUid === 0 && $pendingUid > 0);
if ($uid <= 0) { header('Location: ../admin_login.php'); exit; }

/* one secret per setup attempt (kept in session so a refresh keeps the same QR) */
if (empty($_SESSION['totp_setup_secret'])) { $_SESSION['totp_setup_secret'] = totp_new_secret(); }
$secret = (string) $_SESSION['totp_setup_secret'];

/* ---- AJAX: confirm the code → enable 2FA ---- */
if (($_POST['action'] ?? '') === 'confirm') {
    header('Content-Type: application/json');
    $code = trim((string)($_POST['code'] ?? ''));
    if (!totp_verify($secret, $code)) { echo json_encode(['status' => 'error', 'message' => 'Code did not match — check the time on your phone and try again.']); exit; }

    list($plainCodes, $backupBlob) = totp_make_backup_codes(10);
    $encSecret = function_exists('encryptData') ? encryptData($secret) : $secret;
    $now = date('Y-m-d H:i:s');
    if ($u = $mysqli->prepare("UPDATE users SET totp_secret = ?, totp_enabled = 1, totp_backup = ?, totp_setup_at = ? WHERE id = ? LIMIT 1")) {
        $u->bind_param('sssi', $encSecret, $backupBlob, $now, $uid); $u->execute(); $u->close();
    }
    unset($_SESSION['totp_setup_secret']);

    $redirect = '';
    if ($isLoginFlow) { $redirect = staff_grant_session($mysqli, $uid, $email); }   // finish the login
    echo json_encode(['status' => 'success', 'backup_codes' => $plainCodes, 'redirect' => $redirect]);
    exit;
}

$uri = totp_uri($secret, $email !== '' ? $email : ('user' . $uid), 'iMoneyPG Admin');
?>
<!DOCTYPE html><html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Set up Two-Factor Authentication · iMoneyPG</title>
<link href="https://cdn.jsdelivr.net/npm/boxicons@2.1.4/css/boxicons.min.css" rel="stylesheet">
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<style>
  *{box-sizing:border-box} body{margin:0;font-family:-apple-system,BlinkMacSystemFont,'Inter','Segoe UI',sans-serif;background:linear-gradient(135deg,#0f172a,#1e293b);min-height:100vh;display:flex;align-items:center;justify-content:center;padding:24px;color:#0f172a;}
  .card{background:#fff;border-radius:20px;max-width:440px;width:100%;padding:30px;box-shadow:0 30px 80px rgba(0,0,0,.4);}
  .ic{width:46px;height:46px;border-radius:13px;background:linear-gradient(135deg,#4f46e5,#2563eb);color:#fff;display:grid;place-items:center;font-size:24px;margin-bottom:14px;}
  h2{margin:0 0 4px;font-size:20px;font-weight:800;} .sub{color:#64748b;font-size:13px;margin-bottom:18px;line-height:1.5;}
  .qrbox{display:flex;justify-content:center;padding:14px;background:#f8fafc;border:1px solid #eef2f7;border-radius:14px;margin:6px 0 12px;}
  .secret{font-family:monospace;font-size:13px;background:#f1f5f9;border-radius:9px;padding:9px 12px;text-align:center;letter-spacing:1px;color:#334155;word-break:break-all;}
  .step{font-size:12.5px;color:#475569;margin:14px 0 6px;font-weight:600;}
  input.code{width:100%;font-size:22px;letter-spacing:8px;text-align:center;padding:13px;border:1.6px solid #cbd5e1;border-radius:12px;outline:none;font-family:monospace;}
  input.code:focus{border-color:#4f46e5;}
  .btn{width:100%;margin-top:14px;border:none;background:linear-gradient(135deg,#4f46e5,#2563eb);color:#fff;font-size:15px;font-weight:700;padding:13px;border-radius:12px;cursor:pointer;}
  .btn:disabled{opacity:.6;cursor:not-allowed;}
  .err{color:#dc2626;font-size:12.5px;margin-top:9px;min-height:16px;text-align:center;}
  .codes{display:grid;grid-template-columns:1fr 1fr;gap:8px;margin:10px 0 4px;}
  .codes .c{font-family:monospace;font-size:14px;background:#f1f5f9;border-radius:8px;padding:9px;text-align:center;letter-spacing:1px;}
  .warn{background:#fffbeb;border:1px solid #fde68a;color:#854d0e;font-size:12px;border-radius:10px;padding:10px 12px;margin:10px 0;}
  .muted{font-size:11.5px;color:#94a3b8;text-align:center;margin-top:10px;}
</style></head>
<body>
  <div class="card" id="card">
    <div class="ic"><i class="bx bx-shield-quarter"></i></div>
    <h2>Set up Two-Factor Authentication</h2>
    <div class="sub">Scan the QR with <b>Google Authenticator</b>, <b>Authy</b> or <b>Microsoft Authenticator</b>, then enter the 6-digit code to confirm.</div>

    <div class="qrbox"><div id="qr"></div></div>
    <div class="step">Can't scan? Enter this key manually:</div>
    <div class="secret"><?= htmlspecialchars($secret) ?></div>

    <div class="step">Enter the 6-digit code from the app:</div>
    <input class="code" id="code" inputmode="numeric" maxlength="6" placeholder="••••••" autocomplete="one-time-code">
    <button class="btn" id="confirm">Verify &amp; enable</button>
    <div class="err" id="err"></div>
    <div class="muted">iMoneyPG · Admin security</div>
  </div>

<script>
  new QRCode(document.getElementById('qr'), { text: <?= json_encode($uri) ?>, width: 188, height: 188, correctLevel: QRCode.CorrectLevel.M });
  var card=document.getElementById('card'), code=document.getElementById('code'), btn=document.getElementById('confirm'), err=document.getElementById('err');
  code.addEventListener('input',function(){ this.value=this.value.replace(/\D/g,'').slice(0,6); });
  function esc(s){return String(s==null?'':s).replace(/[&<>"]/g,function(c){return{'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c];});}
  btn.onclick=function(){
    var c=code.value.trim(); if(c.length<6){ err.textContent='Enter the 6-digit code.'; return; }
    btn.disabled=true; err.textContent='';
    var fd=new FormData(); fd.append('action','confirm'); fd.append('code',c);
    fetch('totp_setup.php',{method:'POST',body:fd,credentials:'same-origin'}).then(r=>r.json()).then(function(d){
      btn.disabled=false;
      if(d.status!=='success'){ err.textContent=(d&&d.message)||'Failed'; return; }
      /* show one-time backup codes, then continue */
      var html='<div class="ic" style="background:linear-gradient(135deg,#16a34a,#22c55e)"><i class="bx bx-check"></i></div>'
        +'<h2>2FA enabled ✓</h2><div class="sub">Save these <b>backup codes</b> somewhere safe. Each works once if you lose your phone.</div>'
        +'<div class="warn"><i class="bx bx-error"></i> These are shown only once.</div><div class="codes">'
        + (d.backup_codes||[]).map(function(x){return '<div class="c">'+esc(x)+'</div>';}).join('')
        +'</div><button class="btn" id="done">'+(d.redirect?'Continue to dashboard':'Done')+'</button>';
      card.innerHTML=html;
      document.getElementById('done').onclick=function(){ window.location.href = d.redirect ? ('../'+d.redirect) : '../admin_dashboard.php'; };
    }).catch(function(){ btn.disabled=false; err.textContent='Network error'; });
  };
  code.addEventListener('keydown',function(e){ if(e.key==='Enter') btn.click(); });
</script>
</body></html>
