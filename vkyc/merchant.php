<?php
require_once __DIR__ . '/_guard.php';

$room  = trim((string)($_GET['room'] ?? ''));
$token = trim((string)($_GET['token'] ?? ''));
$sess  = $room !== '' ? vkyc_session($mysqli, $room) : null;

/* shared-link join: a valid token grants a guest merchant session for THIS app
   (no login needed). The merchant just opens the link and the video starts. */
if ($sess && $token !== '' && !empty($sess['share_token']) && hash_equals((string)$sess['share_token'], $token)) {
    $_SESSION['vkyc_guest'] = ['application_id' => (string)$sess['application_id'], 'room' => $room];
}

$actor = vkyc_actor();
if (!$actor || $actor['type'] !== 'merchant') { header('Location: ../merchants/dashboard.php'); exit; }

if (!$sess || (string)$sess['application_id'] !== (string)$actor['app']) { header('Location: ../merchants/dashboard.php'); exit; }

/* call is over (agent ended / declined / decided) → don't re-join, go to dashboard.
   Only an active 'ringing' or 'live' room may be opened. */
$__st = strtolower((string)($sess['status'] ?? ''));
if (!in_array($__st, ['ringing', 'live'], true)) { header('Location: ../merchants/dashboard.php?vkyc=ended'); exit; }

@$mysqli->query("UPDATE vkyc_sessions SET status='live', accepted_at='" . $mysqli->real_escape_string(date('Y-m-d H:i:s')) . "' WHERE room_id='" . $mysqli->real_escape_string($room) . "' AND status='ringing'");
?>
<!DOCTYPE html><html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no">
<title>Video KYC</title>
<link href="https://cdn.jsdelivr.net/npm/boxicons@2.1.4/css/boxicons.min.css" rel="stylesheet">
<style>
  *{box-sizing:border-box} html,body{margin:0;height:100%;}
  body{font-family:-apple-system,BlinkMacSystemFont,'Inter',sans-serif;background:#05080f;color:#fff;overflow:hidden;}
  .stage{position:relative;height:100vh;height:100dvh;}
  #self{width:100%;height:100%;object-fit:cover;background:#05080f;}
  #agent{position:absolute;right:14px;top:14px;width:118px;height:166px;object-fit:cover;border-radius:16px;border:2px solid rgba(255,255,255,.22);box-shadow:0 12px 30px rgba(0,0,0,.55);background:#111;z-index:3;}
  .top{position:absolute;top:0;left:0;right:0;padding:16px 18px;background:linear-gradient(180deg,rgba(0,0,0,.55),transparent);display:flex;align-items:center;gap:9px;z-index:3;}
  .top .dot{width:9px;height:9px;border-radius:50%;background:#22c55e;box-shadow:0 0 0 4px rgba(34,197,94,.2);animation:vkPulse 1.8s ease-in-out infinite;}
  @keyframes vkPulse{0%,100%{box-shadow:0 0 0 3px rgba(34,197,94,.30);}50%{box-shadow:0 0 0 9px rgba(34,197,94,0);}}
  .top b{font-size:15px;font-weight:700;} .top .s{font-size:11.5px;color:#cbd5e1;}
  .selflbl{position:absolute;left:14px;bottom:120px;background:rgba(0,0,0,.45);backdrop-filter:blur(6px);padding:5px 12px;border-radius:99px;font-size:11.5px;color:#e2e8f0;z-index:3;}
  .hint{position:absolute;top:0;left:0;right:0;bottom:0;display:flex;align-items:center;justify-content:center;text-align:center;color:#94a3b8;font-size:14px;padding:24px;z-index:2;}
  /* dock */
  .dock{position:absolute;left:50%;bottom:26px;transform:translateX(-50%);display:flex;gap:16px;z-index:4;}
  .cbtn{width:58px;height:58px;border-radius:50%;border:none;cursor:pointer;display:grid;place-items:center;font-size:25px;color:#fff;background:rgba(20,28,44,.7);backdrop-filter:blur(14px);position:relative;box-shadow:0 8px 22px rgba(0,0,0,.4);}
  .cbtn.off{background:#475569;} .cbtn.end{background:#ef4444;}
  .cbtn .badge{position:absolute;top:-2px;right:-2px;min-width:19px;height:19px;border-radius:10px;background:#ef4444;font-size:11px;font-weight:800;display:none;align-items:center;justify-content:center;padding:0 5px;}
  /* chat panel */
  .chat{position:absolute;left:14px;bottom:100px;width:330px;max-width:calc(100vw - 28px);background:rgba(8,13,24,.94);backdrop-filter:blur(14px);border:1px solid #1f2a44;border-radius:18px;display:none;flex-direction:column;overflow:hidden;max-height:320px;z-index:5;box-shadow:0 14px 40px rgba(0,0,0,.5);}
  .chat.show{display:flex;}
  .chat .hd{padding:11px 15px;font-size:13px;font-weight:700;border-bottom:1px solid #1f2a44;display:flex;align-items:center;gap:8px;color:#cbd5e1;}
  .chat .hd .x{margin-left:auto;cursor:pointer;color:#94a3b8;font-size:20px;}
  .chat .body{flex:1;overflow-y:auto;padding:12px;display:flex;flex-direction:column;gap:7px;}
  .chat .m{font-size:14px;padding:9px 13px;border-radius:15px;max-width:80%;line-height:1.35;}
  .chat .m.me{align-self:flex-end;background:#1d4ed8;color:#fff;border-bottom-right-radius:5px;} .chat .m.them{align-self:flex-start;background:#1c2742;color:#e7ecf3;border-bottom-left-radius:5px;}
  .chat .in{display:flex;border-top:1px solid #1f2a44;align-items:center;}
  .chat .in input{flex:1;background:transparent;border:none;color:#fff;font-size:15px;padding:14px;outline:none;} .chat .in button{border:none;background:#1d4ed8;color:#fff;width:46px;height:46px;border-radius:12px;margin:6px;font-size:19px;}
  .ended{position:absolute;inset:0;display:none;align-items:center;justify-content:center;flex-direction:column;gap:14px;background:rgba(5,8,15,.96);text-align:center;padding:24px;z-index:9;}
  .ended.show{display:flex;} .ended a{color:#38bdf8;text-decoration:none;font-weight:700;font-size:14px;}
</style></head><body>
<div class="stage">
  <video id="self" autoplay playsinline muted></video>
  <video id="agent" autoplay playsinline></video>
  <div class="top"><span class="dot"></span><b>Video KYC</b><span class="s" id="state">Connecting…</span></div>
  <div class="hint" id="hint">Connecting to the verification agent…</div>
  <span class="selflbl">You · show your documents clearly</span>

  <div class="chat" id="chat">
    <div class="hd"><i class='bx bx-message-rounded-dots'></i> Agent chat <span class="x" id="chatX">&times;</span></div>
    <div class="body" id="chatBody"></div>
    <div class="in"><input id="chatInput" placeholder="Reply to agent…"><button id="chatSend"><i class='bx bx-send'></i></button></div>
  </div>

  <div class="dock">
    <button class="cbtn" id="chatBtn"><i class='bx bx-message-rounded'></i><span class="badge" id="chatBadge"></span></button>
    <button class="cbtn" id="micBtn"><i class='bx bxs-microphone'></i></button>
    <button class="cbtn" id="camBtn"><i class='bx bxs-video'></i></button>
    <button class="cbtn" id="flipBtn" title="Switch camera"><i class='bx bx-refresh'></i></button>
    <button class="cbtn end" id="endBtn"><i class='bx bx-phone-off'></i></button>
  </div>

  <div class="ended" id="endedBox"><i class='bx bx-check-circle' style="font-size:48px;color:#22c55e"></i><div>The video KYC call has ended.</div><a href="../merchants/dashboard.php">← Back to dashboard</a></div>
</div>
<script src="assets/vkyc.js"></script>
<script>
  var micOn=true, camOn=true, chatOpen=false, unread=0;
  /* capture where the merchant joined from (best-effort; needs their permission) */
  (function(){
    if(!navigator.geolocation) return;
    navigator.geolocation.getCurrentPosition(function(pos){
      var fd=new FormData(); fd.append('room', <?= json_encode($room) ?>);
      fd.append('lat', pos.coords.latitude); fd.append('lng', pos.coords.longitude);
      fetch('save_location.php',{method:'POST',body:fd,credentials:'same-origin'}).catch(function(){});
    }, function(){}, {enableHighAccuracy:true, timeout:10000, maximumAge:0});
  })();
  function addChat(o){ var b=document.getElementById('chatBody'); var d=document.createElement('div'); d.className='m '+(o.mine?'me':'them'); d.textContent=o.text; b.appendChild(d); b.scrollTop=b.scrollHeight;
    if(!o.mine && !chatOpen){ unread++; var bd=document.getElementById('chatBadge'); bd.textContent=unread; bd.style.display='flex'; } }
  var ctrl = startVKYC({
    room:<?= json_encode($room) ?>, role:'merchant', isInitiator:true,
    localVideo:document.getElementById('self'), remoteVideo:document.getElementById('agent'),
    onChat:addChat,
    onState:function(st,msg){ var s=document.getElementById('state'), hint=document.getElementById('hint');
      if(st==='connected'){ s.textContent='Connected'; hint.style.display='none'; window.vkLive=true; }
      else if(st==='waiting'){ s.textContent='Waiting for agent…'; }
      else if(st==='error'){ s.textContent='Camera/mic blocked'; hint.textContent=msg||'Please allow camera & microphone access.'; }
      else if(st==='reconnecting'){ s.textContent='Reconnecting…'; hint.style.display='flex'; hint.textContent='Reconnecting… please wait (don\'t close this screen).'; }
      else if(st==='ended'){ endNow(); } }
  });
  var redirected=false;
  function endNow(){ if(redirected) return; redirected=true; window.vkLive=false; document.getElementById('endedBox').classList.add('show');
    setTimeout(function(){ window.location.href='../merchants/dashboard.php'; }, 3000); }
  function openChat(o){ chatOpen=o; document.getElementById('chat').classList.toggle('show',o); if(o){ unread=0; document.getElementById('chatBadge').style.display='none'; setTimeout(()=>document.getElementById('chatInput').focus(),120); } }
  document.getElementById('chatBtn').onclick=function(){ openChat(!chatOpen); };
  document.getElementById('chatX').onclick=function(){ openChat(false); };
  document.getElementById('chatSend').onclick=function(){ var i=document.getElementById('chatInput'); ctrl.sendChat(i.value); i.value=''; };
  document.getElementById('chatInput').addEventListener('keydown',function(e){ if(e.key==='Enter'){ ctrl.sendChat(this.value); this.value=''; } });
  document.getElementById('micBtn').onclick=function(){ micOn=!micOn; ctrl.toggleMic(micOn); this.classList.toggle('off',!micOn); this.innerHTML=micOn?"<i class='bx bxs-microphone'></i>":"<i class='bx bxs-microphone-off'></i>"; };
  document.getElementById('camBtn').onclick=function(){ camOn=!camOn; ctrl.toggleCam(camOn); this.classList.toggle('off',!camOn); this.innerHTML=camOn?"<i class='bx bxs-video'></i>":"<i class='bx bxs-video-off'></i>"; };
  document.getElementById('flipBtn').onclick=function(){ var b=this; b.style.opacity=.5; Promise.resolve(ctrl.switchCamera()).then(function(){ b.style.opacity=1; }); };
  document.getElementById('endBtn').onclick=function(){ try{ var fd=new FormData(); fd.append('room', <?= json_encode($room) ?>); fd.append('action','end'); fetch('status.php',{method:'POST',body:fd,credentials:'same-origin'}).catch(function(){}); }catch(e){} ctrl.hangup(); endNow(); };
  /* Warn while the call is live; on refresh/close DON'T hang up (that would end the call) —
     just stop local media; reloading re-offers & reconnects to the same room. */
  window.addEventListener('beforeunload', function(e){
    if(window.vkLive){ e.preventDefault(); e.returnValue='Your Video KYC is in progress. Don\'t close this screen.'; return e.returnValue; }
    try{ctrl.cleanup();}catch(e2){}
  });
</script>
</body></html>
