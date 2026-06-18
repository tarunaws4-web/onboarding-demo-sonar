<?php
require_once __DIR__ . '/_guard.php';
$actor = vkyc_actor();
if (!$actor || $actor['type'] !== 'agent') vkyc_deny();

$room = trim((string)($_GET['room'] ?? ''));
$sess = vkyc_session($mysqli, $room);
if (!$sess) { header('Location: ../merchants-list.php'); exit; }
$appId = (string)$sess['application_id'];

$info = ['business'=>'','name'=>'','email'=>'','phone'=>'','pan'=>'','gstin'=>'','kyc'=>''];
if ($st = $mysqli->prepare("SELECT ba.businessname, ba.fullname, ba.pan, ba.gstin, ba.kycverification, mi.username, mi.email, mi.phone
                              FROM business_applications ba LEFT JOIN merchant_info mi ON mi.application_id = ba.id
                             WHERE ba.id = ? LIMIT 1")) {
    $st->bind_param('s', $appId); $st->execute();
    $r = $st->get_result()->fetch_assoc(); $st->close();
    if ($r) {
        $info['business'] = vkyc_decrypt($r['businessname'] ?? '');
        $info['name']     = vkyc_decrypt($r['fullname'] ?? '') ?: vkyc_decrypt($r['username'] ?? '');
        $info['email']    = vkyc_decrypt($r['email'] ?? '');
        $info['phone']    = vkyc_decrypt($r['phone'] ?? '');
        $info['pan']      = vkyc_decrypt($r['pan'] ?? '');
        $info['gstin']    = vkyc_decrypt($r['gstin'] ?? '');
        $info['kyc']      = (string)($r['kycverification'] ?? '');
    }
}
function ev($v){ return htmlspecialchars((string)$v, ENT_QUOTES); }
?>
<!DOCTYPE html><html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Video KYC — Agent</title>
<link href="https://cdn.jsdelivr.net/npm/boxicons@2.1.4/css/boxicons.min.css" rel="stylesheet">
<style>
  *{box-sizing:border-box} body{margin:0;font-family:-apple-system,BlinkMacSystemFont,'Inter',sans-serif;background:#070c16;color:#e7ecf3;height:100vh;overflow:hidden;}
  .wrap{display:grid;grid-template-columns:1fr 372px;height:100vh;}
  /* stage */
  .stage{position:relative;background:#05080f;overflow:hidden;}
  #remote{width:100%;height:100%;object-fit:contain;background:#05080f;}
  #local{position:absolute;right:18px;top:18px;width:172px;height:118px;object-fit:cover;border-radius:14px;border:2px solid rgba(255,255,255,.18);box-shadow:0 12px 30px rgba(0,0,0,.55);background:#111;}
  .topbar{position:absolute;top:0;left:0;right:0;padding:16px 20px;background:linear-gradient(180deg,rgba(0,0,0,.6),transparent);display:flex;align-items:center;gap:10px;z-index:3;}
  .topbar .dot{width:9px;height:9px;border-radius:50%;background:#f59e0b;box-shadow:0 0 0 4px rgba(245,158,11,.18);} .topbar .dot.live{background:#22c55e;box-shadow:0 0 0 4px rgba(34,197,94,.18);}
  .topbar b{font-size:15px;font-weight:700;} .topbar .s{font-size:12px;color:#aeb9c9;}
  .recpill{margin-left:auto;display:none;align-items:center;gap:7px;background:rgba(220,38,38,.92);padding:5px 13px;border-radius:99px;font-size:12px;font-weight:800;}
  .recpill.on{display:inline-flex;} .recpill .rd{width:9px;height:9px;border-radius:50%;background:#fff;animation:rb 1s infinite;} @keyframes rb{50%{opacity:.25}}
  /* control dock */
  .dock{position:absolute;left:50%;bottom:24px;transform:translateX(-50%);display:flex;align-items:center;gap:12px;background:rgba(12,18,30,.72);backdrop-filter:blur(16px);border:1px solid rgba(255,255,255,.1);padding:11px 14px;border-radius:60px;z-index:4;box-shadow:0 18px 50px rgba(0,0,0,.5);}
  .cbtn{height:50px;border-radius:30px;border:none;cursor:pointer;display:inline-flex;align-items:center;gap:8px;font-size:13.5px;font-weight:700;color:#fff;padding:0 18px;transition:.15s;background:rgba(255,255,255,.1);}
  .cbtn:hover{background:rgba(255,255,255,.2);}
  .cbtn.round{width:50px;padding:0;justify-content:center;font-size:21px;}
  .cbtn.off{background:#475569;}
  .cbtn.cap{background:linear-gradient(135deg,#0ea5e9,#0284c7);} .cbtn.cap:hover{filter:brightness(1.08);}
  .cbtn.rec{background:linear-gradient(135deg,#ef4444,#dc2626);} .cbtn.rec.recording{background:#1f2937;border:1px solid #ef4444;color:#fca5a5;}
  .cbtn.end{background:linear-gradient(135deg,#ef4444,#b91c1c);}
  /* side */
  .side{background:#0c1424;border-left:1px solid #1a2741;display:flex;flex-direction:column;height:100vh;}
  .side .scroll{flex:1;overflow-y:auto;padding:16px 18px 90px;}
  .statwrap{display:flex;gap:8px;margin-bottom:14px;}
  .stat{flex:1;display:flex;align-items:center;gap:8px;background:#0a1322;border:1px solid #1a2741;border-radius:11px;padding:9px 11px;font-size:11.5px;font-weight:600;}
  .stat .ico{width:8px;height:8px;border-radius:50%;background:#64748b;flex:0 0 auto;}
  .stat.ok .ico{background:#22c55e;} .stat.warn .ico{background:#f59e0b;} .stat.busy .ico{background:#0ea5e9;animation:rb 1s infinite;} .stat.err .ico{background:#ef4444;}
  .stat .tx{color:#cdd6e4;}
  h3.sec{font-size:11.5px;text-transform:uppercase;letter-spacing:.6px;color:#7e8aa0;margin:18px 0 10px;display:flex;align-items:center;gap:7px;}
  h3.sec:first-child{margin-top:0;}
  .kv{display:flex;justify-content:space-between;gap:10px;padding:7px 0;border-bottom:1px solid #14203a;font-size:12.5px;}
  .kv .k{color:#7e8aa0;} .kv .v{font-weight:600;text-align:right;word-break:break-word;}
  /* captures */
  .caps{display:grid;grid-template-columns:repeat(3,1fr);gap:8px;}
  .cap-tile{position:relative;aspect-ratio:1;border-radius:10px;overflow:hidden;border:1px solid #1a2741;background:#0a1322;cursor:pointer;}
  .cap-tile img{width:100%;height:100%;object-fit:cover;}
  .cap-tile .ov{position:absolute;inset:0;display:flex;align-items:center;justify-content:center;font-size:20px;}
  .cap-tile .ov.busy{background:rgba(2,6,23,.55);color:#fff;} .cap-tile .ov.ok{background:rgba(22,163,74,.0);color:#22c55e;top:auto;bottom:4px;right:4px;inset:auto;} .cap-tile .ov.err{background:rgba(220,38,38,.4);color:#fff;}
  .caps-empty{grid-column:1/-1;color:#64748b;font-size:12px;padding:8px 0;}
  /* checklist */
  .fi{margin:11px 0;} .fi label{display:block;font-size:10.5px;color:#7e8aa0;font-weight:700;text-transform:uppercase;letter-spacing:.4px;margin-bottom:5px;}
  .fi input[type=text],.fi select,.fi textarea{width:100%;background:#0a1322;border:1px solid #233351;border-radius:9px;color:#e7ecf3;font-size:13px;padding:9px 11px;font-family:inherit;outline:none;}
  .fi input:focus,.fi select:focus,.fi textarea:focus{border-color:#0ea5e9;box-shadow:0 0 0 3px rgba(14,165,233,.16);}
  .fi .hint{font-size:10.5px;color:#5eead4;margin-top:4px;}
  .checks{display:grid;gap:8px;margin:12px 0;}
  .checks label{display:flex;align-items:center;gap:9px;font-size:12.5px;color:#cdd6e4;cursor:pointer;background:#0a1322;border:1px solid #1a2741;border-radius:9px;padding:9px 11px;}
  .checks input{width:17px;height:17px;accent-color:#16a34a;}
  /* sticky decision footer */
  .decide{flex:0 0 auto;border-top:1px solid #1a2741;background:#0c1424;padding:14px 18px;}
  .decide textarea{width:100%;background:#0a1322;border:1px solid #233351;border-radius:9px;color:#e7ecf3;font-size:12.5px;padding:9px;min-height:46px;font-family:inherit;margin-bottom:10px;}
  .drow{display:flex;gap:9px;}
  .btn{flex:1;border:none;border-radius:10px;padding:12px;font-weight:800;font-size:13.5px;cursor:pointer;display:inline-flex;align-items:center;justify-content:center;gap:6px;}
  .btn-ok{background:linear-gradient(135deg,#16a34a,#15803d);color:#fff;} .btn-no{background:linear-gradient(135deg,#ef4444,#dc2626);color:#fff;} .btn:disabled{opacity:.5;cursor:not-allowed;}
  .decMsg{font-size:12px;margin-top:9px;font-weight:600;min-height:14px;} .decMsg.ok{color:#4ade80;} .decMsg.err{color:#fca5a5;}
  /* in-call chat */
  .vchat{position:absolute;left:18px;bottom:96px;width:300px;max-width:40vw;background:rgba(10,16,30,.86);backdrop-filter:blur(12px);border:1px solid #233351;border-radius:14px;display:none;flex-direction:column;overflow:hidden;z-index:4;}
  .vchat.show{display:flex;} .vchat .body{max-height:200px;overflow-y:auto;padding:11px;display:flex;flex-direction:column;gap:6px;}
  .vchat .m{font-size:12.5px;padding:7px 11px;border-radius:12px;max-width:86%;}
  .vchat .m.me{align-self:flex-end;background:#1d4ed8;color:#fff;} .vchat .m.them{align-self:flex-start;background:#1f2a44;color:#e7ecf3;}
  .vchat .in{display:flex;border-top:1px solid #233351;} .vchat .in input{flex:1;background:transparent;border:none;color:#fff;font-size:13px;padding:10px 12px;outline:none;} .vchat .in button{border:none;background:#1d4ed8;color:#fff;padding:0 15px;cursor:pointer;}
  #lb{position:fixed;inset:0;background:rgba(0,0,0,.92);z-index:9999;display:none;align-items:center;justify-content:center;padding:24px;cursor:zoom-out;} #lb.show{display:flex;} #lb img{max-width:94vw;max-height:94vh;border-radius:10px;}
  @media(max-width:980px){.wrap{grid-template-columns:1fr;} .side{height:auto;}}
</style></head><body>
<div class="wrap">
  <div class="stage">
    <video id="remote" autoplay playsinline></video>
    <video id="local" autoplay playsinline muted></video>
    <div class="topbar"><span class="dot" id="dot"></span><b>Video KYC</b><span class="s" id="state">Waiting for merchant…</span>
      <span class="recpill" id="recPill"><span class="rd"></span> REC <span id="recTime">0:00</span></span></div>
    <div class="vchat" id="vchat"><div class="body" id="vchatBody"></div>
      <div class="in"><input id="vchatInput" placeholder="Message merchant…"><button id="vchatSend"><i class='bx bx-send'></i></button></div></div>
    <div class="dock">
      <button class="cbtn cap" id="capBtn"><i class='bx bx-camera'></i> Capture</button>
      <button class="cbtn rec" id="recBtn"><i class='bx bx-circle'></i> Record</button>
      <button class="cbtn round" id="chatBtn" title="Chat"><i class='bx bx-message-rounded'></i></button>
      <button class="cbtn round" id="micBtn" title="Mute"><i class='bx bxs-microphone'></i></button>
      <button class="cbtn round" id="camBtn" title="Camera"><i class='bx bxs-video'></i></button>
      <button class="cbtn end" id="endBtn"><i class='bx bx-phone-off'></i> End</button>
    </div>
  </div>

  <div class="side">
    <div class="scroll">
      <div class="statwrap">
        <div class="stat" id="connStat"><span class="ico"></span><span class="tx">Connecting…</span></div>
        <div class="stat" id="recStat"><span class="ico"></span><span class="tx">Not recording</span></div>
      </div>

      <h3 class="sec"><i class='bx bx-id-card'></i> Merchant &amp; Application</h3>
      <div class="kv"><span class="k">Application</span><span class="v">#<?= ev($appId) ?></span></div>
      <div class="kv"><span class="k">Business</span><span class="v"><?= ev($info['business'] ?: '—') ?></span></div>
      <div class="kv"><span class="k">Name</span><span class="v"><?= ev($info['name'] ?: '—') ?></span></div>
      <div class="kv"><span class="k">Email</span><span class="v"><?= ev($info['email'] ?: '—') ?></span></div>
      <div class="kv"><span class="k">Phone</span><span class="v"><?= ev($info['phone'] ?: '—') ?></span></div>
      <div class="kv"><span class="k">PAN</span><span class="v"><?= ev($info['pan'] ?: '—') ?></span></div>
      <div class="kv"><span class="k">GSTIN</span><span class="v"><?= ev($info['gstin'] ?: '—') ?></span></div>
      <div class="kv"><span class="k">KYC</span><span class="v" id="kycVal"><?= ev($info['kyc'] ?: '—') ?></span></div>

      <h3 class="sec"><i class='bx bx-images'></i> Captures <span id="capCount" style="color:#5eead4;font-weight:700;"></span></h3>
      <div class="caps" id="caps"><div class="caps-empty">No screenshots yet — click <b>Capture</b> during the call.</div></div>

      <h3 class="sec"><i class='bx bx-list-check'></i> Verification checklist</h3>
      <div class="fi"><label>ID document shown</label>
        <select id="ckDocType"><option value="">-- select --</option><option>Aadhaar Card</option><option>PAN Card</option><option>Passport</option><option>Driving License</option><option>Voter ID</option></select></div>
      <div class="fi"><label>Name on document (as seen)</label><input type="text" id="ckDocName" placeholder="Type the name shown on the ID"><div class="hint">In records: <?= ev($info['name'] ?: '—') ?></div></div>
      <div class="fi"><label>ID / document number (as seen)</label><input type="text" id="ckDocNo" placeholder="e.g. Aadhaar last 4 / PAN"><div class="hint">PAN in records: <?= ev($info['pan'] ?: '—') ?></div></div>
      <div class="checks">
        <label><input type="checkbox" id="ckFace"> Face matches the document photo</label>
        <label><input type="checkbox" id="ckLive"> Person is live &amp; responsive</label>
        <label><input type="checkbox" id="ckPan"> PAN matches our records</label>
        <label><input type="checkbox" id="ckDocsClear"> Documents clear &amp; valid</label>
      </div>
      <div class="fi"><label>Address / extra notes</label><input type="text" id="ckExtra" placeholder="Optional"></div>
    </div>
    <div class="decide">
      <textarea id="note" placeholder="Verification note (optional)"></textarea>
      <div class="drow"><button class="btn btn-ok" id="approveBtn"><i class='bx bx-check'></i> Approve</button><button class="btn btn-no" id="rejectBtn"><i class='bx bx-x'></i> Reject</button></div>
      <div class="decMsg" id="decMsg"></div>
    </div>
  </div>
</div>
<div id="lb"><img src="" alt=""></div>
<script src="assets/vkyc.js"></script>
<script>
  var ROOM = <?= json_encode($room) ?>, micOn=true, camOn=true, recording=false, recT=null, recSec=0, capN=0, ended=false;
  function api(url,data){ var fd=new FormData(); fd.append('room',ROOM); Object.keys(data||{}).forEach(k=>fd.append(k,data[k])); return fetch(url,{method:'POST',body:fd,credentials:'same-origin'}).then(r=>r.json()); }
  function setStat(el,cls,tx){ el.className='stat '+cls; el.querySelector('.tx').textContent=tx; }
  var connStat=document.getElementById('connStat'), recStat=document.getElementById('recStat');

  function addChat(o){ var b=document.getElementById('vchatBody'); var d=document.createElement('div'); d.className='m '+(o.mine?'me':'them'); d.textContent=o.text; b.appendChild(d); b.scrollTop=b.scrollHeight; if(!o.mine) document.getElementById('vchat').classList.add('show'); }

  var ctrl = startVKYC({
    room:ROOM, role:'agent', isInitiator:false,
    localVideo:document.getElementById('local'), remoteVideo:document.getElementById('remote'),
    onChat:addChat,
    onState:function(st,msg){
      var s=document.getElementById('state'), dot=document.getElementById('dot');
      if(st==='connected'){ s.textContent='Live — connected'; dot.classList.add('live'); setStat(connStat,'ok','Connected');
        setTimeout(function(){ if(!recording && !ended) startRec(); }, 1000); }   /* auto-record the whole call */
      else if(st==='waiting'){ s.textContent='Waiting for merchant…'; setStat(connStat,'warn','Waiting…'); }
      else if(st==='error'){ s.textContent=msg||'Camera/mic blocked'; setStat(connStat,'err','Camera/mic blocked'); }
      else if(st==='ended'||st==='dropped'){ onEnded(msg); }
    }
  });

  /* ---- capture ---- */
  document.getElementById('capBtn').onclick=function(){
    var img=ctrl.capture(); if(!img){ flashStat(recStat,'err','No video frame yet'); return; }
    var caps=document.getElementById('caps'); var e=caps.querySelector('.caps-empty'); if(e) e.remove();
    var tile=document.createElement('div'); tile.className='cap-tile';
    tile.innerHTML='<img src="'+img+'"><div class="ov busy"><i class="bx bx-loader-alt bx-spin"></i></div>'; caps.prepend(tile);
    api('capture.php',{image:img}).then(function(j){
      var ov=tile.querySelector('.ov');
      if(j&&j.ok){ tile.querySelector('img').src=j.url; ov.className='ov ok'; ov.innerHTML='<i class="bx bxs-check-circle"></i>'; tile.dataset.u=j.url; tile.onclick=function(){ var lb=document.getElementById('lb'); lb.querySelector('img').src=j.url; lb.classList.add('show'); }; capN++; document.getElementById('capCount').textContent='('+capN+' saved)';
        if(j.storage!=='s3'){ tile.title='Saved locally — S3 failed: '+(j.s3_error||'unknown'); flashStat(recStat,'warn','Capture saved local — S3: '+(j.s3_error||'?')); } }
      else { var msg=(j&&j.message)||'Save failed'; ov.className='ov err'; ov.innerHTML='<i class="bx bx-error-circle"></i>'; tile.title=msg; flashStat(recStat,'err','Capture failed: '+msg); }
    }).catch(function(){ var ov=tile.querySelector('.ov'); ov.className='ov err'; ov.innerHTML='<i class="bx bx-error-circle"></i>'; tile.title='Network error'; flashStat(recStat,'err','Capture: network error'); });
  };

  /* ---- record ---- */
  function fmtT(s){ var m=Math.floor(s/60); return m+':'+('0'+(s%60)).slice(-2); }
  function startRec(){
    if(recording||ended) return false;
    var b=document.getElementById('recBtn');
    if(ctrl.startRecording()){ recording=true; recSec=0; b.classList.add('recording'); b.innerHTML="<i class='bx bx-stop'></i> Stop";
      document.getElementById('recPill').classList.add('on'); setStat(recStat,'err','● Recording 0:00');
      recT=setInterval(function(){ recSec++; document.getElementById('recTime').textContent=fmtT(recSec); recStat.querySelector('.tx').textContent='● Recording '+fmtT(recSec); },1000);
      return true;
    }
    return false;
  }
  document.getElementById('recBtn').onclick=function(){ if(!recording){ if(!startRec()) flashStat(recStat,'err','Connect the call first'); } else { stopRecording(); } };
  function stopRecording(){
    if(!recording) return; recording=false; clearInterval(recT);
    var b=document.getElementById('recBtn'); b.classList.remove('recording'); b.disabled=true; b.innerHTML="<i class='bx bx-loader-alt bx-spin'></i> Saving";
    document.getElementById('recPill').classList.remove('on'); setStat(recStat,'busy','Uploading recording…');
    ctrl.stopRecording().then(function(blob){
      if(!blob){ setStat(recStat,'err','Recording failed'); b.disabled=false; b.innerHTML="<i class='bx bx-circle'></i> Record"; return; }
      var fd=new FormData(); fd.append('room',ROOM); fd.append('recording',blob,'rec.webm');
      var mb=(blob.size/1048576).toFixed(1);
      var xhr=new XMLHttpRequest(); xhr.open('POST','save_recording.php',true); xhr.withCredentials=true;
      if(xhr.upload){ xhr.upload.onprogress=function(e){ if(e.lengthComputable){ var p=Math.round(e.loaded/e.total*100); setStat(recStat,'busy','Uploading to cloud… '+p+'% ('+mb+' MB)'); } }; }
      xhr.onload=function(){ b.disabled=false; b.innerHTML="<i class='bx bx-circle'></i> Record"; var j={}; try{j=JSON.parse(xhr.responseText);}catch(e){}
        if(j&&j.ok){ if(j.storage==='s3'){ setStat(recStat,'ok','Recording saved ✓ (S3)'); } else { setStat(recStat,'warn','Saved local — S3 failed: '+(j.s3_error||'?')); recStat.title=j.s3_error||''; } } else { var m=(j&&j.message)||('HTTP '+xhr.status); setStat(recStat,'err','Upload failed: '+m); recStat.title=m; } };
      xhr.onerror=function(){ b.disabled=false; b.innerHTML="<i class='bx bx-circle'></i> Record"; setStat(recStat,'err','Upload failed: network error'); };
      xhr.send(fd);
    });
  }
  function flashStat(el,cls,tx){ var o=el.className, ot=el.querySelector('.tx').textContent; setStat(el,cls,tx); setTimeout(()=>{ el.className=o; el.querySelector('.tx').textContent=ot; },2000); }

  document.getElementById('chatBtn').onclick=function(){ document.getElementById('vchat').classList.toggle('show'); };
  document.getElementById('micBtn').onclick=function(){ micOn=!micOn; ctrl.toggleMic(micOn); this.classList.toggle('off',!micOn); this.innerHTML=micOn?"<i class='bx bxs-microphone'></i>":"<i class='bx bxs-microphone-off'></i>"; };
  document.getElementById('camBtn').onclick=function(){ camOn=!camOn; ctrl.toggleCam(camOn); this.classList.toggle('off',!camOn); this.innerHTML=camOn?"<i class='bx bxs-video'></i>":"<i class='bx bxs-video-off'></i>"; };
  document.getElementById('endBtn').onclick=function(){ if(recording) stopRecording(); ctrl.hangup(); onEnded(); };
  function onEnded(reason){ if(ended) return; ended=true; if(recording) stopRecording();
    var txt = (reason==='declined') ? 'Merchant declined the call' : 'Call ended';
    document.getElementById('recPill').classList.remove('on'); document.getElementById('state').textContent=txt;
    document.getElementById('dot').classList.remove('live'); setStat(connStat,'err',txt);
    /* disable in-call controls once the call is over (capture/record/chat make no sense) */
    ['capBtn','recBtn','micBtn','camBtn','chatBtn','vchatSend','vchatInput'].forEach(function(id){ var el=document.getElementById(id); if(el){ el.disabled=true; el.style.opacity=.45; el.style.pointerEvents='none'; } });
  }

  document.getElementById('vchatSend').onclick=function(){ var i=document.getElementById('vchatInput'); ctrl.sendChat(i.value); i.value=''; };
  document.getElementById('vchatInput').addEventListener('keydown',function(e){ if(e.key==='Enter'){ ctrl.sendChat(this.value); this.value=''; } });
  document.getElementById('lb').addEventListener('click',function(){ this.classList.remove('show'); this.querySelector('img').src=''; });

  function gv(id){ return (document.getElementById(id).value||'').trim(); } function gc(id){ return document.getElementById(id).checked; }
  function buildChecklist(){ return { doc_type:gv('ckDocType'), doc_name:gv('ckDocName'), db_name:<?= json_encode($info['name']) ?>, doc_number:gv('ckDocNo'), db_pan:<?= json_encode($info['pan']) ?>, db_gstin:<?= json_encode($info['gstin']) ?>, face_match:gc('ckFace'), live_person:gc('ckLive'), pan_match:gc('ckPan'), docs_clear:gc('ckDocsClear'), extra:gv('ckExtra') }; }
  function decide(d){
    var note=document.getElementById('note').value.trim(), m=document.getElementById('decMsg');
    if(d==='reject' && !note){ m.className='decMsg err'; m.textContent='Add a reason to reject.'; return; }
    if(d==='approve' && !gv('ckDocName')){ m.className='decMsg err'; m.textContent='Fill the name shown on the ID first.'; return; }
    api('status.php',{action:'decide',decision:d,note:note,checklist:JSON.stringify(buildChecklist())}).then(function(j){
      if(j.ok){ m.className='decMsg ok'; m.textContent='KYC '+j.kyc+'. Saved + audit-logged.'; document.getElementById('kycVal').textContent=j.kyc; }
      else { m.className='decMsg err'; m.textContent=j.message||'Failed'; }
    });
  }
  document.getElementById('approveBtn').onclick=function(){ decide('approve'); };
  document.getElementById('rejectBtn').onclick=function(){ decide('reject'); };
  window.addEventListener('beforeunload', function(){ try{ctrl.cleanup();}catch(e){} });
</script>
</body></html>
