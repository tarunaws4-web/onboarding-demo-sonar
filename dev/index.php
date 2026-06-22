<?php
require_once __DIR__ . '/_guard.php';

/* list test merchants */
$tests = [];
$q = @mysqli_query($mysqli, "SELECT ba.id, ba.status, ba.merchant_on_pg, ba.created_at, mi.username, mi.email, mi.phone
                               FROM business_applications ba
                               LEFT JOIN merchant_info mi ON mi.application_id = ba.id
                              WHERE ba.is_test = 1 ORDER BY ba.created_at DESC, ba.id DESC LIMIT 100");
if ($q) { while ($r = mysqli_fetch_assoc($q)) {
    $tests[] = [
        'id'     => $r['id'],
        'name'   => dev_decrypt($r['username'] ?? '') ?: '—',
        'email'  => dev_decrypt($r['email'] ?? '') ?: '—',
        'phone'  => dev_decrypt($r['phone'] ?? '') ?: '—',
        'status' => $r['status'] ?? '',
        'pg'     => $r['merchant_on_pg'] ?? '',
        'at'     => $r['created_at'] ?? '',
    ];
}}
$actor = htmlspecialchars($DEV_ACTOR);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Developer Tools — iMoneyPG</title>
<link href="https://cdn.jsdelivr.net/npm/boxicons@2.1.4/css/boxicons.min.css" rel="stylesheet">
<style>
  *{box-sizing:border-box}
  body{margin:0;font-family:-apple-system,BlinkMacSystemFont,'Inter','Segoe UI',sans-serif;background:#f4f6fb;color:#0f172a;}
  .wrap{max-width:1080px;margin:0 auto;padding:26px 22px 60px;}
  .top{display:flex;align-items:center;gap:13px;margin-bottom:6px;}
  .top .ic{width:42px;height:42px;border-radius:12px;background:linear-gradient(135deg,#0ea5e9,#6366f1);display:grid;place-items:center;font-size:22px;color:#fff;box-shadow:0 8px 20px -6px rgba(99,102,241,.5);}
  h1{font-size:21px;font-weight:800;margin:0;letter-spacing:-.3px;color:#0f172a;}
  .sub{color:#64748b;font-size:12.5px;margin:2px 0 0;}
  .warn{margin:16px 0 22px;background:#fffbeb;border:1px solid #fde68a;color:#92400e;border-radius:12px;padding:11px 14px;font-size:12.5px;}
  .card{background:#fff;border:1px solid #e8ecf3;border-radius:16px;padding:18px 18px 20px;margin-bottom:18px;box-shadow:0 4px 18px -8px rgba(15,23,42,.08);}
  .card h2{font-size:14px;font-weight:700;margin:0 0 14px;display:flex;align-items:center;gap:8px;color:#0f172a;}
  .card h2 i{color:#0ea5e9;}
  .grid{display:grid;grid-template-columns:1fr 1fr;gap:12px;}
  @media(max-width:640px){.grid{grid-template-columns:1fr;}}
  label{display:block;font-size:10.5px;font-weight:700;letter-spacing:.5px;text-transform:uppercase;color:#64748b;margin-bottom:6px;}
  input,textarea,select{width:100%;background:#fff;border:1px solid #dfe5ee;border-radius:10px;color:#0f172a;font-size:13px;padding:10px 12px;font-family:inherit;outline:none;}
  input:focus,textarea:focus,select:focus{border-color:#0ea5e9;box-shadow:0 0 0 3px rgba(14,165,233,.14);}
  textarea{resize:vertical;min-height:150px;font-family:ui-monospace,Menlo,monospace;font-size:12px;line-height:1.5;}
  .btn{display:inline-flex;align-items:center;gap:7px;border:none;border-radius:10px;font-size:13px;font-weight:700;padding:10px 18px;cursor:pointer;transition:.15s;}
  .btn-pri{background:linear-gradient(135deg,#0ea5e9,#6366f1);color:#fff;box-shadow:0 8px 18px -8px rgba(99,102,241,.55);}
  .btn-pri:hover{filter:brightness(1.05);}
  .btn-ghost{background:#eef2f8;color:#475569;}
  .btn-ghost:hover{background:#e2e8f0;}
  .btn-red{background:#fff;color:#dc2626;border:1px solid #fecaca;}
  .btn-red:hover{background:#fef2f2;}
  .btn:disabled{opacity:.55;cursor:not-allowed;}
  .row-actions{display:flex;gap:8px;margin-top:16px;flex-wrap:wrap;align-items:center;}
  table{width:100%;border-collapse:collapse;font-size:12.5px;}
  th{text-align:left;color:#94a3b8;font-size:10px;text-transform:uppercase;letter-spacing:.5px;padding:8px 10px;border-bottom:1px solid #eef2f7;}
  td{padding:10px;border-bottom:1px solid #f1f5f9;vertical-align:middle;}
  tr:last-child td{border-bottom:none;}
  .chip{font-size:10px;font-weight:800;padding:2px 9px;border-radius:99px;}
  .chip.ok{background:#dcfce7;color:#15803d;} .chip.no{background:#f3e8ff;color:#7c3aed;} .chip.err{background:#fee2e2;color:#b91c1c;} .chip.na{background:#f1f5f9;color:#64748b;}
  .idchip{font-family:ui-monospace,monospace;font-size:11px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:6px;padding:2px 7px;color:#334155;}
  .muted{color:#94a3b8;}
  .toggle{display:inline-flex;align-items:center;gap:8px;font-size:12.5px;color:#475569;cursor:pointer;user-select:none;font-weight:600;}
  .toggle input{width:auto;}
  pre.out{background:#0f172a;border:1px solid #1e293b;border-radius:10px;padding:13px;font-size:11.5px;line-height:1.5;overflow:auto;max-height:360px;white-space:pre-wrap;word-break:break-word;color:#86efac;margin:12px 0 0;}
  .empty{color:#94a3b8;font-size:12.5px;padding:18px;text-align:center;}
  .msgline{font-size:12px;margin-top:10px;font-weight:600;min-height:16px;}
  .msgline.ok{color:#15803d;} .msgline.err{color:#dc2626;}
  .back{color:#64748b;text-decoration:none;font-size:12.5px;}
  .back:hover{color:#0f172a;}
</style>
</head>
<body>
<div class="wrap">
  <a class="back" href="../user.php"><i class='bx bx-arrow-back'></i> Back to admin</a>
  <div class="top" style="margin-top:12px;">
    <div class="ic"><i class='bx bx-code-block'></i></div>
    <div><h1>Developer Tools</h1><p class="sub">Testing sandbox · signed in as <?= $actor ?></p></div>
  </div>
  <div class="warn"><i class='bx bx-error-circle'></i> Test environment. Merchants created here are flagged <b>is_test</b>; only those can be deleted from this page. PG pushes can hit the real gateway — keep <b>Dry run</b> ON unless you mean to send.</div>

  <!-- CREATE -->
  <div class="card">
    <h2><i class='bx bx-user-plus'></i> Create test merchant (no OTP)</h2>
    <div class="grid">
      <div><label>Full name</label><input id="cName" placeholder="Test Merchant"></div>
      <div><label>Email</label><input id="cEmail" type="email" placeholder="test@example.com"></div>
      <div><label>Phone</label><input id="cPhone" placeholder="9999999999"></div>
      <div><label>Password</label><input id="cPass" placeholder="Password123"></div>
    </div>
    <div class="row-actions">
      <button class="btn btn-pri" id="btnCreate"><i class='bx bx-plus'></i> Create merchant</button>
      <label class="toggle"><input type="checkbox" id="autoPush"> Auto dry-run push after create</label>
      <span class="msgline" id="createMsg"></span>
    </div>
    <pre class="out" id="createOut" style="display:none;"></pre>
  </div>

  <!-- TEST MERCHANTS -->
  <div class="card">
    <h2><i class='bx bx-list-ul'></i> Test merchants (<?= count($tests) ?>)</h2>
    <?php if (!$tests): ?>
      <div class="empty">No test merchants yet — create one above.</div>
    <?php else: ?>
    <table>
      <thead><tr><th>Application</th><th>Name / Email</th><th>Status</th><th>PG</th><th style="text-align:right">Actions</th></tr></thead>
      <tbody>
      <?php foreach ($tests as $t):
        $pg = strtolower((string)$t['pg']);
        $pgc = $pg === 'success' ? 'ok' : ($pg === 'error' ? 'err' : 'na');
      ?>
        <tr data-app="<?= htmlspecialchars($t['id']) ?>">
          <td><span class="idchip"><?= htmlspecialchars($t['id']) ?></span></td>
          <td><b><?= htmlspecialchars($t['name']) ?></b><div class="muted"><?= htmlspecialchars($t['email']) ?> · <?= htmlspecialchars($t['phone']) ?></div></td>
          <td><span class="chip na"><?= htmlspecialchars($t['status'] ?: '—') ?></span></td>
          <td><span class="chip <?= $pgc ?>"><?= $pg ? htmlspecialchars(strtoupper($pg)) : '—' ?></span></td>
          <td style="text-align:right;white-space:nowrap;">
            <button class="btn btn-ghost js-push" data-app="<?= htmlspecialchars($t['id']) ?>" data-name="<?= htmlspecialchars($t['name']) ?>" style="padding:7px 12px;"><i class='bx bx-rocket'></i> Push</button>
            <button class="btn btn-red js-del" data-app="<?= htmlspecialchars($t['id']) ?>" data-name="<?= htmlspecialchars($t['name']) ?>" style="padding:7px 12px;"><i class='bx bx-trash'></i></button>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
  </div>

  <!-- PUSH TESTER -->
  <div class="card">
    <h2><i class='bx bx-rocket'></i> Tech-payload PG push tester</h2>
    <div class="grid">
      <div>
        <label>Application ID</label>
        <input id="pApp" placeholder="IMONEYxxxxx — pick 'Push' on a row, or type one">
      </div>
      <div>
        <label>Push type</label>
        <select id="pKind">
          <option value="tech">Tech merchant-create — 2nd push (IMONEYPG_MERCHANT_CREATE)</option>
          <option value="auth">Auth registration — 1st push (IMONEYPG_CALLBACK_URL)</option>
        </select>
      </div>
    </div>
    <div style="margin-top:14px;">
      <label>Payload (JSON) — leave blank to auto-build from the application's saved data</label>
      <textarea id="pJson" placeholder='{
  "emp_id": "IMONEYxxxxx",
  "email": "test@example.com",
  "first_name": "Test",
  "last_name": "Merchant",
  "contact_no": "9999999999",
  "password": "Password123",
  "user_type": "merchant",
  "business_name": "Test Biz",
  "mpin": "1234",
  "gst_no": "",
  "is_prepaid": false,
  "service_slugs": [9819, 7314]
}'></textarea>
    </div>
    <div class="row-actions">
      <button class="btn btn-pri" id="btnPush"><i class='bx bx-send'></i> Send</button>
      <button class="btn btn-ghost" id="btnPrefill"><i class='bx bx-download'></i> Prefill default payload</button>
      <label class="toggle"><input type="checkbox" id="dryRun" checked> Dry run (don't hit PG)</label>
      <span class="msgline" id="pushMsg"></span>
    </div>
    <pre class="out" id="pushOut" style="display:none;"></pre>
  </div>
</div>

<script>
(function(){
  function esc(s){var d=document.createElement('div');d.textContent=s==null?'':String(s);return d.innerHTML;}
  function post(url, data){ var fd=new FormData(); Object.keys(data).forEach(k=>fd.append(k,data[k]));
    return fetch(url,{method:'POST',body:fd,credentials:'same-origin'}).then(r=>r.text().then(t=>{try{return JSON.parse(t)}catch(e){throw new Error('Bad JSON: '+t.slice(0,200))}})); }

  /* CREATE */
  var btnCreate=document.getElementById('btnCreate'), cMsg=document.getElementById('createMsg');
  btnCreate.addEventListener('click',function(){
    var d={name:cName.value.trim(),email:cEmail.value.trim(),phone:cPhone.value.trim(),password:cPass.value.trim()};
    if(!d.name||!d.email||!d.phone||!d.password){ cMsg.className='msgline err'; cMsg.textContent='All four fields required.'; return; }
    btnCreate.disabled=true; cMsg.className='msgline'; cMsg.textContent='Creating…';
    var cOut=document.getElementById('createOut');
    post('create.php',d).then(function(j){
      btnCreate.disabled=false;
      cOut.style.display='block'; cOut.textContent=JSON.stringify(j,null,2);
      if(j.status==='success'){
        cMsg.className='msgline ok'; cMsg.textContent='Created '+j.application_id+' (merchant_id '+j.merchant_id+').';
        if(document.getElementById('autoPush').checked){
          pApp.value=j.application_id; pJson.value=''; document.getElementById('dryRun').checked=true; doPush();
        }
        cMsg.textContent += '  (reload the page to see it in the list below)';
      } else { cMsg.className='msgline err'; cMsg.textContent=j.message||'Failed'; }
    }).catch(e=>{ btnCreate.disabled=false; cMsg.className='msgline err'; cMsg.textContent=e.message; });
  });

  /* row buttons */
  document.querySelectorAll('.js-push').forEach(b=>b.addEventListener('click',function(){
    pApp.value=b.dataset.app; pJson.value=''; document.getElementById('pushOut').style.display='none';
    window.scrollTo({top:document.body.scrollHeight,behavior:'smooth'});
  }));
  document.querySelectorAll('.js-del').forEach(b=>b.addEventListener('click',function(){
    if(!confirm('Delete test merchant '+b.dataset.app+' ("'+b.dataset.name+'")?\nThis permanently removes the application, merchant, documents and chat.')) return;
    b.disabled=true;
    post('delete.php',{application_id:b.dataset.app}).then(function(j){
      if(j.status==='success'){ b.closest('tr').remove(); } else { alert(j.message||'Failed'); b.disabled=false; }
    }).catch(e=>{ alert(e.message); b.disabled=false; });
  }));

  /* PREFILL default payload (dry run fetch) */
  document.getElementById('btnPrefill').addEventListener('click',function(){
    if(!pApp.value.trim()){ pushMsg.className='msgline err'; pushMsg.textContent='Enter an Application ID first.'; return; }
    post('push_test.php',{application_id:pApp.value.trim(),dry_run:'1',payload_json:'',kind:document.getElementById('pKind').value}).then(function(j){
      if(j.status==='success'){ pJson.value=JSON.stringify(j.payload_plain||j.payload,null,2); pushMsg.className='msgline ok'; pushMsg.textContent='Default '+(j.push_kind||'')+' payload loaded.'; }
      else { pushMsg.className='msgline err'; pushMsg.textContent=j.message||'Failed'; }
    }).catch(e=>{ pushMsg.className='msgline err'; pushMsg.textContent=e.message; });
  });

  /* SEND */
  var pushMsg=document.getElementById('pushMsg'), pushOut=document.getElementById('pushOut'), btnPush=document.getElementById('btnPush');
  function doPush(){
    var app=pApp.value.trim(); if(!app){ pushMsg.className='msgline err'; pushMsg.textContent='Application ID required.'; return; }
    var dry=document.getElementById('dryRun').checked;
    if(!dry && !confirm('LIVE push to the real PG for '+app+'?\nThis actually sends the payload.')) return;
    btnPush.disabled=true; pushMsg.className='msgline'; pushMsg.textContent= dry?'Building payload…':'Sending to PG…';
    post('push_test.php',{application_id:app,dry_run:dry?'1':'0',payload_json:pJson.value.trim(),kind:document.getElementById('pKind').value}).then(function(j){
      btnPush.disabled=false; pushOut.style.display='block'; pushOut.textContent=JSON.stringify(j,null,2);
      if(j.status==='success'){ pushMsg.className='msgline ok'; pushMsg.textContent= j.dry_run?('Dry run OK ('+(j.push_kind||'')+') — nothing sent.'):('PG '+(j.pg_status||'')+' · HTTP '+(j.http_code||'')); }
      else { pushMsg.className='msgline err'; pushMsg.textContent=j.message||'Failed'; }
    }).catch(e=>{ btnPush.disabled=false; pushMsg.className='msgline err'; pushMsg.textContent=e.message; });
  }
  btnPush.addEventListener('click',doPush);
})();
</script>
</body>
</html>
